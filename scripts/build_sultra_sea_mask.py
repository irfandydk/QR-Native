#!/usr/bin/env python3
"""
QR-SAR - Sulawesi Tenggara Maritime Land/Sea Binary Bitmask Builder
Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas

Generates storage/geodata/sultra_sea_mask.bin.gz from OpenStreetMap natural=coastline
data using CCW boundary closure (standard osmcoastline geometry) and exact scanline
polygon rasterization.

Binary format (inside gzip):
  Header (32 bytes, little-endian):
    - magic   : 4s ("QRSM")
    - version : H  (1)
    - flags   : H  (0)
    - minLat  : f  (-6.60)
    - maxLat  : f  (-2.40)
    - minLng  : f  (120.40)
    - maxLng  : f  (125.60)
    - step    : f  (0.003)
    - rows    : H  (1400)
    - cols    : H  (1734)
  Payload:
    - ceil(rows * cols / 8) bytes, LSB-first bitfield
    - bit = 1 => navigable SEA
    - bit = 0 => LAND
    - cell (r, c) center => lat = minLat + (r + 0.5) * step, lng = minLng + (c + 0.5) * step
"""

import collections
import gzip
import json
import math
import os
import struct
import sys
import urllib.parse
import urllib.request

MIN_LAT = -6.60
MAX_LAT = -2.40
MIN_LNG = 120.40
MAX_LNG = 125.60
STEP = 0.003
ROWS = int(round((MAX_LAT - MIN_LAT) / STEP))  # 1400
COLS = int(round((MAX_LNG - MIN_LNG) / STEP))  # 1734

# Slightly padded query bbox so coastlines crossing target bbox are fully captured
PAD = 0.25
Q_MIN_LAT = MIN_LAT - PAD
Q_MAX_LAT = MAX_LAT + PAD
Q_MIN_LNG = MIN_LNG - PAD
Q_MAX_LNG = MAX_LNG + PAD

OVERPASS_ENDPOINTS = [
    "https://overpass-api.de/api/interpreter",
    "https://overpass.kumi.systems/api/interpreter",
    "https://lz4.overpass-api.de/api/interpreter",
]

CACHE_JSON = "/tmp/qrsar_sultra_osm_coastline.json"
REPO_ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUTPUT_PATH = os.path.join(REPO_ROOT, "storage", "geodata", "sultra_sea_mask.bin.gz")


def fetch_overpass_coastline() -> dict:
    if os.path.exists(CACHE_JSON) and os.path.getsize(CACHE_JSON) > 10000:
        print(f"[INFO] Using cached Overpass coastline JSON: {CACHE_JSON}")
        with open(CACHE_JSON, "r", encoding="utf-8") as f:
            return json.load(f)

    query = (
        f"[out:json][timeout:90];"
        f'(way["natural"="coastline"]({Q_MIN_LAT},{Q_MIN_LNG},{Q_MAX_LAT},{Q_MAX_LNG}););'
        f"out body;>;out skel qt;"
    )
    data = urllib.parse.urlencode({"data": query}).encode("utf-8")

    last_err = None
    for url in OVERPASS_ENDPOINTS:
        try:
            print(f"[INFO] Fetching OSM coastline for Sulawesi Tenggara from {url} ...")
            req = urllib.request.Request(
                url,
                data=data,
                headers={
                    "User-Agent": "QRSAR-Basarnas-MaskBuilder/1.0",
                    "Content-Type": "application/x-www-form-urlencoded",
                },
            )
            with urllib.request.urlopen(req, timeout=100) as resp:
                raw = resp.read().decode("utf-8")
            parsed = json.loads(raw)
            if "elements" in parsed and len(parsed["elements"]) > 100:
                with open(CACHE_JSON, "w", encoding="utf-8") as f:
                    f.write(raw)
                print(f"[OK] Downloaded {len(parsed['elements'])} OSM elements.")
                return parsed
        except Exception as exc:
            print(f"[WARN] Endpoint {url} failed: {exc}")
            last_err = exc

    raise RuntimeError(f"Failed to download OSM coastline from all Overpass mirrors: {last_err}")


def stitch_coastline_ways(osm: dict):
    nodes = {}
    ways = []
    for el in osm.get("elements", []):
        t = el.get("type")
        if t == "node":
            nodes[el["id"]] = (float(el["lat"]), float(el["lon"]))
        elif t == "way" and el.get("nodes"):
            ways.append(el["nodes"])

    print(f"[INFO] Loaded {len(nodes)} nodes and {len(ways)} coastline ways.")

    # Map start_node -> list of way indices
    by_start = collections.defaultdict(list)
    used = [False] * len(ways)
    for idx, nds in enumerate(ways):
        if len(nds) >= 2:
            by_start[nds[0]].append(idx)

    chains = []
    for idx, nds in enumerate(ways):
        if used[idx] or len(nds) < 2:
            continue
        used[idx] = True
        chain = list(nds)

        # Extend forward
        while chain[0] != chain[-1]:
            nxt_list = by_start.get(chain[-1], [])
            nxt_idx = None
            for cand in nxt_list:
                if not used[cand]:
                    nxt_idx = cand
                    break
            if nxt_idx is None:
                break
            used[nxt_idx] = True
            chain.extend(ways[nxt_idx][1:])

        chains.append(chain)

    # Also merge chains whose end matches another open chain's start
    merged = True
    while merged:
        merged = False
        start_map = {}
        for i, ch in enumerate(chains):
            if ch and ch[0] != ch[-1]:
                start_map.setdefault(ch[0], []).append(i)
        for i, ch in enumerate(chains):
            if not ch or ch[0] == ch[-1]:
                continue
            candidates = start_map.get(ch[-1], [])
            for j in candidates:
                if j != i and chains[j]:
                    chains[i] = ch + chains[j][1:]
                    chains[j] = []
                    merged = True
                    break
            if merged:
                break
        chains = [c for c in chains if c]

    closed_rings = []
    open_chains = []
    for ch in chains:
        coords = [nodes[nid] for nid in ch if nid in nodes]
        if len(coords) < 2:
            continue
        if ch[0] == ch[-1] and len(coords) >= 4:
            closed_rings.append(coords)
        else:
            open_chains.append(coords)

    print(f"[INFO] Stitched {len(closed_rings)} closed island rings and {len(open_chains)} open boundary chains.")
    return closed_rings, open_chains


def clip_polyline_to_box(coords, min_lat, max_lat, min_lng, max_lng):
    """Clip a polyline to the target rectangle, returning segments inside the box with exact border crossings."""
    def inside(pt):
        return min_lat <= pt[0] <= max_lat and min_lng <= pt[1] <= max_lng

    def intersect_segment(p1, p2):
        # Liang-Barsky parametric clipping in (x=lng, y=lat)
        y1, x1 = p1
        y2, x2 = p2
        dx = x2 - x1
        dy = y2 - y1
        t0, t1 = 0.0, 1.0
        checks = [
            (-dx, x1 - min_lng),
            (dx, max_lng - x1),
            (-dy, y1 - min_lat),
            (dy, max_lat - y1),
        ]
        for p, q in checks:
            if abs(p) < 1e-15:
                if q < 0:
                    return None
            else:
                r = q / p
                if p < 0:
                    if r > t1:
                        return None
                    if r > t0:
                        t0 = r
                else:
                    if r < t0:
                        return None
                    if r < t1:
                        t1 = r
        q1 = (y1 + t0 * dy, x1 + t0 * dx)
        q2 = (y1 + t1 * dy, x1 + t1 * dx)
        return (q1, q2, t0, t1)

    segments = []
    current = []
    for i in range(len(coords) - 1):
        res = intersect_segment(coords[i], coords[i + 1])
        if res is None:
            if len(current) >= 2:
                segments.append(current)
            current = []
            continue
        q1, q2, t0, t1 = res
        if not current:
            current = [q1, q2]
        else:
            if abs(current[-1][0] - q1[0]) > 1e-9 or abs(current[-1][1] - q1[1]) > 1e-9:
                if len(current) >= 2:
                    segments.append(current)
                current = [q1, q2]
            else:
                current.append(q2)
        if t1 < 1.0 - 1e-12:
            if len(current) >= 2:
                segments.append(current)
            current = []
    if len(current) >= 2:
        segments.append(current)
    return segments


def perimeter_pos(pt, min_lat, max_lat, min_lng, max_lng):
    """Map a point on the box boundary to CCW perimeter distance [0, 2*(W+H)).
    CCW order:
      Bottom (lat=min_lat): lng min->max   [0 .. W]
      Right  (lng=max_lng): lat min->max   [W .. W+H]
      Top    (lat=max_lat): lng max->min   [W+H .. 2W+H]
      Left   (lng=min_lng): lat max->min   [2W+H .. 2W+2H]
    """
    W = max_lng - min_lng
    H = max_lat - min_lat
    lat, lng = pt
    d_bot = abs(lat - min_lat)
    d_right = abs(lng - max_lng)
    d_top = abs(lat - max_lat)
    d_left = abs(lng - min_lng)
    m = min(d_bot, d_right, d_top, d_left)
    if m == d_bot:
        return max(0.0, min(W, lng - min_lng))
    if m == d_right:
        return W + max(0.0, min(H, lat - min_lat))
    if m == d_top:
        return W + H + max(0.0, min(W, max_lng - lng))
    return 2 * W + H + max(0.0, min(H, max_lat - lat))


def perimeter_walk_ccw(p_start, p_end, min_lat, max_lat, min_lng, max_lng):
    """Return corner vertices walking CCW along the bbox perimeter from p_start to p_end."""
    W = max_lng - min_lng
    H = max_lat - min_lat
    P = 2 * (W + H)
    corners = [
        (0.0, (min_lat, min_lng)),
        (W, (min_lat, max_lng)),
        (W + H, (max_lat, max_lng)),
        (2 * W + H, (max_lat, min_lng)),
    ]
    t1 = perimeter_pos(p_start, min_lat, max_lat, min_lng, max_lng)
    t2 = perimeter_pos(p_end, min_lat, max_lat, min_lng, max_lng)
    pts = []
    dist = (t2 - t1) % P
    if dist < 1e-12:
        return pts
    # Collect corners strictly between t1 and t1 + dist along CCW perimeter
    ordered = []
    for c_pos, c_pt in corners:
        rel = (c_pos - t1) % P
        if 1e-12 < rel < dist - 1e-12:
            ordered.append((rel, c_pt))
    ordered.sort(key=lambda x: x[0])
    return [c_pt for _, c_pt in ordered]


def close_open_chains_ccw(open_chains, min_lat, max_lat, min_lng, max_lng):
    """Clip open coastline chains to target box and close them along CCW bbox perimeter (land on left)."""
    clipped = []
    for ch in open_chains:
        segs = clip_polyline_to_box(ch, min_lat, max_lat, min_lng, max_lng)
        for seg in segs:
            # Keep only chains that start and end on the bbox boundary
            p0, p1 = seg[0], seg[-1]
            on_border = lambda p: (
                abs(p[0] - min_lat) < 1e-5
                or abs(p[0] - max_lat) < 1e-5
                or abs(p[1] - min_lng) < 1e-5
                or abs(p[1] - max_lng) < 1e-5
            )
            if on_border(p0) and on_border(p1):
                clipped.append(seg)

    if not clipped:
        return []

    W = max_lng - min_lng
    H = max_lat - min_lat
    P = 2 * (W + H)

    # Sort all entry points along CCW perimeter so each exit connects to the next entry CCW
    entries = []
    for idx, seg in enumerate(clipped):
        t_in = perimeter_pos(seg[0], min_lat, max_lat, min_lng, max_lng)
        t_out = perimeter_pos(seg[-1], min_lat, max_lat, min_lng, max_lng)
        entries.append((t_in, idx, t_out))

    used = [False] * len(clipped)
    rings = []

    for start_idx in range(len(clipped)):
        if used[start_idx]:
            continue
        ring = []
        curr = start_idx
        guard = 0
        while not used[curr] and guard <= len(clipped) + 2:
            guard += 1
            used[curr] = True
            seg = clipped[curr]
            ring.extend(seg)
            p_exit = seg[-1]
            t_exit = perimeter_pos(p_exit, min_lat, max_lat, min_lng, max_lng)

            # Find next entry CCW from t_exit (could be start_idx to close the ring!)
            best_idx = None
            best_dist = P + 1.0
            for t_in, cand_idx, _ in entries:
                if cand_idx != start_idx and used[cand_idx]:
                    continue
                d = (t_in - t_exit) % P
                if d < best_dist:
                    best_dist = d
                    best_idx = cand_idx
            if best_idx is None:
                break
            p_next_in = clipped[best_idx][0]
            ring.extend(perimeter_walk_ccw(p_exit, p_next_in, min_lat, max_lat, min_lng, max_lng))
            if best_idx == start_idx:
                ring.append(ring[0])
                break
            curr = best_idx

        if len(ring) >= 4:
            rings.append(ring)

    print(f"[INFO] Closed {len(clipped)} clipped boundary chains into {len(rings)} landmass polygon(s).")
    return rings


def close_mainland_chains(open_chains):
    """
    Close open OSM coastline chains (mainland Sulawesi crossing the N/W bbox edges)
    into clean CCW polygons outside the target bbox so scanline rasterization has
    zero edge-clipping artifacts.
    In OSM, land is strictly on the LEFT of natural=coastline ways.
    """
    rings = []
    for ch in open_chains:
        if len(ch) < 4:
            continue
        p_start = ch[0]
        p_end = ch[-1]
        # Mainland Sulawesi runs South-West -> North (start ~ -5.59, 120.12; end ~ -2.15, 121.54)
        # Closing CCW around the far NW exterior (lat = max+0.5, lng = 119.0) encloses mainland on the LEFT.
        top_lat = max(p_end[0], MAX_LAT) + 0.5
        west_lng = min(p_start[1], p_end[1], MIN_LNG) - 1.0
        ring = list(ch) + [
            (top_lat, p_end[1]),
            (top_lat, west_lng),
            (p_start[0], west_lng),
            p_start,
        ]
        rings.append(ring)
    print(f"[INFO] Closed {len(open_chains)} open mainland chain(s) into {len(rings)} CCW polygon(s).")
    return rings


def rasterize_scanline_grid(land_polygons, rows, cols, step):
    """Rasterize land polygons onto a (rows x cols) bitfield where bit=1 => SEA, bit=0 => LAND."""
    row_crossings = [[] for _ in range(rows)]

    for poly in land_polygons:
        n = len(poly)
        if n < 3:
            continue
        lats = [p[0] for p in poly]
        lngs = [p[1] for p in poly]
        if max(lats) < MIN_LAT or min(lats) > MAX_LAT or max(lngs) < MIN_LNG or min(lngs) > MAX_LNG:
            continue

        for i in range(n):
            y1, x1 = poly[i]
            y2, x2 = poly[(i + 1) % n]
            if y1 == y2:
                continue
            if y1 < y2:
                ymin, ymax = y1, y2
                wind = 1
            else:
                ymin, ymax = y2, y1
                wind = -1

            r_start = max(0, int(math.ceil((ymin - MIN_LAT) / step - 0.5)))
            r_end = min(rows - 1, int(math.floor((ymax - MIN_LAT) / step - 0.5)))
            if r_start > r_end:
                continue

            inv_dy = 1.0 / (y2 - y1)
            for r in range(r_start, r_end + 1):
                y_r = MIN_LAT + (r + 0.5) * step
                if y_r < ymin or y_r >= ymax:
                    continue
                x_int = x1 + (y_r - y1) * (x2 - x1) * inv_dy
                row_crossings[r].append((x_int, wind))

    total_bits = rows * cols
    buf = bytearray((total_bits + 7) // 8)
    for i in range(len(buf)):
        buf[i] = 0xFF

    for r in range(rows):
        xs = row_crossings[r]
        if not xs:
            continue
        xs.sort(key=lambda item: item[0])
        wind_sum = 0
        prev_x = None
        row_base = r * cols
        for x_int, w in xs:
            if wind_sum != 0 and prev_x is not None:
                c_start = max(0, int(math.ceil((prev_x - MIN_LNG) / step - 0.5)))
                c_end = min(cols - 1, int(math.floor((x_int - MIN_LNG) / step - 0.5)))
                for c in range(c_start, c_end + 1):
                    bit_idx = row_base + c
                    buf[bit_idx >> 3] &= ~(1 << (bit_idx & 7))
            wind_sum += w
            prev_x = x_int

    return buf


def rasterize_polygons_to_sea_mask(land_polygons):
    """
    2x2 supersampled scanline rasterization (0.0015 deg -> 0.003 deg) so narrow
    navigable harbor channels (~350-500m like Teluk Kendari mouth & Selat Buton)
    are not pinched closed by single-point aliasing, followed by main-ocean
    connected-component pruning to remove isolated inland puddles.
    """
    fine_rows = ROWS * 2
    fine_cols = COLS * 2
    fine_step = STEP / 2.0
    print(f"[INFO] Rasterizing at 2x supersampling ({fine_rows}x{fine_cols}, step={fine_step:.4f} deg)...")
    fine = rasterize_scanline_grid(land_polygons, fine_rows, fine_cols, fine_step)

    total_bits = ROWS * COLS
    buf = bytearray((total_bits + 7) // 8)
    for r in range(ROWS):
        r0 = r * 2
        r1 = r0 + 1
        row_base = r * COLS
        fbase0 = r0 * fine_cols
        fbase1 = r1 * fine_cols
        for c in range(COLS):
            c0 = c * 2
            c1 = c0 + 1
            i00 = fbase0 + c0
            i01 = fbase0 + c1
            i10 = fbase1 + c0
            i11 = fbase1 + c1
            sea_sub = (
                ((fine[i00 >> 3] >> (i00 & 7)) & 1)
                + ((fine[i01 >> 3] >> (i01 & 7)) & 1)
                + ((fine[i10 >> 3] >> (i10 & 7)) & 1)
                + ((fine[i11 >> 3] >> (i11 & 7)) & 1)
            )
            # Mark cell SEA if >= 2 of 4 sub-cells (>= 50% area) are open water
            if sea_sub >= 2:
                idx = row_base + c
                buf[idx >> 3] |= 1 << (idx & 7)

    # Keep ONLY the main navigable ocean connected component (BFS from Banda Sea -4.50, 123.50)
    # so rescue vessels never snap into tiny isolated coastal fishponds/lagoons.
    seed_r = int(math.floor((-4.50 - MIN_LAT) / STEP))
    seed_c = int(math.floor((123.50 - MIN_LNG) / STEP))
    ocean = bytearray(len(buf))
    q = collections.deque([(seed_r, seed_c)])
    s_idx = seed_r * COLS + seed_c
    ocean[s_idx >> 3] |= 1 << (s_idx & 7)
    ocean_count = 1
    while q:
        r, c = q.popleft()
        for dr, dc in ((-1, 0), (1, 0), (0, -1), (0, 1)):
            nr, nc = r + dr, c + dc
            if 0 <= nr < ROWS and 0 <= nc < COLS:
                ni = nr * COLS + nc
                if ((buf[ni >> 3] >> (ni & 7)) & 1) and not ((ocean[ni >> 3] >> (ni & 7)) & 1):
                    ocean[ni >> 3] |= 1 << (ni & 7)
                    ocean_count += 1
                    q.append((nr, nc))

    land_cells = total_bits - ocean_count
    print(f"[INFO] Final navigable mask {ROWS}x{COLS} ({total_bits} cells): {land_cells} LAND ({100*land_cells/total_bits:.1f}%), {ocean_count} SEA ({100*ocean_count/total_bits:.1f}%).")
    return ocean


def is_sea_bit(buf, lat, lng):
    r = int(math.floor((lat - MIN_LAT) / STEP))
    c = int(math.floor((lng - MIN_LNG) / STEP))
    if r < 0 or r >= ROWS or c < 0 or c >= COLS:
        return False
    idx = r * COLS + c
    return bool((buf[idx >> 3] >> (idx & 7)) & 1)


def find_nearest_sea(buf, lat, lng, max_r=6):
    r0 = int(math.floor((lat - MIN_LAT) / STEP))
    c0 = int(math.floor((lng - MIN_LNG) / STEP))
    for rad in range(0, max_r + 1):
        for dr in range(-rad, rad + 1):
            for dc in range(-rad, rad + 1):
                if abs(dr) != rad and abs(dc) != rad:
                    continue
                r, c = r0 + dr, c0 + dc
                if 0 <= r < ROWS and 0 <= c < COLS:
                    idx = r * COLS + c
                    if (buf[idx >> 3] >> (idx & 7)) & 1:
                        return (r, c)
    return None


def verify_mask(buf):
    must_be_land = [
        ("Kantor SAR Kendari", -4.037857, 122.486653),
        ("Kota Kendari Pusat", -3.990000, 122.515000),
        ("Unaaha Konawe", -3.850000, 122.030000),
        ("Pedalaman Pulau Wawonii", -4.110000, 123.100000),
        ("Pedalaman Pulau Muna", -4.950000, 122.550000),
        ("Pedalaman Pulau Buton", -5.250000, 122.900000),
        ("Pedalaman Pulau Kabaena", -5.250000, 121.930000),
        ("Pos SAR Konawe Utara", -3.529081, 122.131683),
    ]
    must_be_sea = [
        ("Teluk Kendari Luar / Alur Pelayaran", -3.975000, 122.615000),
        ("Perairan Luar Teluk Kendari", -3.960000, 122.720000),
        ("Selat Wawonii", -4.060000, 122.850000),
        ("Timur Pulau Wawonii (Laut Banda)", -4.100000, 123.350000),
        ("Selat Tiworo", -4.650000, 122.380000),
        ("Selat Buton (Baubau)", -5.450000, 122.580000),
        ("Perairan Wakatobi (Laut Wangi-Wangi)", -5.320000, 123.420000),
        ("Teluk Bone (Kolaka)", -4.150000, 121.450000),
        ("Perairan Konawe Utara", -3.450000, 122.350000),
    ]

    ok = True
    for name, lat, lng in must_be_land:
        val = is_sea_bit(buf, lat, lng)
        status = "PASS" if not val else "FAIL"
        if val:
            ok = False
        print(f"  [{status}] LAND check: {name} ({lat}, {lng}) => {'SEA' if val else 'LAND'}")

    for name, lat, lng in must_be_sea:
        val = is_sea_bit(buf, lat, lng)
        status = "PASS" if val else "FAIL"
        if not val:
            ok = False
        print(f"  [{status}] SEA  check: {name} ({lat}, {lng}) => {'SEA' if val else 'LAND'}")

    # Verify ALL 5 coastal SAR bases snap cleanly to the connected main ocean within <= 3 cells
    coastal_bases = [
        ("Dermaga Utama Basarnas Kendari", -3.977483, 122.596069),
        ("Pos SAR Baubau", -5.511978, 122.560300),
        ("Pos SAR Kolaka", -4.065494, 121.608327),
        ("Pos SAR Wakatobi", -5.353917, 123.551500),
        ("Unit Siaga SAR Muna", -4.844167, 122.725833),
    ]
    for bname, blat, blng in coastal_bases:
        snapped = find_nearest_sea(buf, blat, blng, max_r=3)
        if snapped is None:
            print(f"  [FAIL] {bname} has NO navigable ocean cell within 3 cells!")
            ok = False
        else:
            print(f"  [PASS] {bname} snapped to navigable ocean cell {snapped}")

    if not ok:
        raise RuntimeError("Sultra sea mask self-verification FAILED!")


def main():
    osm = fetch_overpass_coastline()
    closed_rings, open_chains = stitch_coastline_ways(osm)
    boundary_polys = close_mainland_chains(open_chains)

    all_land_polys = closed_rings + boundary_polys
    buf = rasterize_polygons_to_sea_mask(all_land_polys)
    verify_mask(buf)

    os.makedirs(os.path.dirname(OUTPUT_PATH), exist_ok=True)
    header = struct.pack(
        "<4sHHfffffHH",
        b"QRSM",
        1,
        0,
        MIN_LAT,
        MAX_LAT,
        MIN_LNG,
        MAX_LNG,
        STEP,
        ROWS,
        COLS,
    )
    assert len(header) == 32, f"Expected 32-byte header, got {len(header)}"

    raw_bytes = header + bytes(buf)
    gz_bytes = gzip.compress(raw_bytes, compresslevel=9)
    with open(OUTPUT_PATH, "wb") as f:
        f.write(gz_bytes)

    print(
        f"[OK] Written {OUTPUT_PATH}: raw={len(raw_bytes):,} bytes, gzip={len(gz_bytes):,} bytes "
        f"({len(gz_bytes)/1024:.1f} KB)."
    )


if __name__ == "__main__":
    main()
