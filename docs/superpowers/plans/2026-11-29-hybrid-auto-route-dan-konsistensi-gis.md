# Jalur Otomatis Hybrid (Darat & Laut) ke LKP dan Konsistensi Perhitungan GIS — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun fitur pembuatan jalur otomatis hybrid (darat mengikuti jalan via proxy OSRM/Valhalla + laut menghindari daratan Sultra via A* lokal) khusus di Form Laporan Awal dengan penyimpanan polyline kompak di `GisRoute`, sekaligus menstandardisasi akurasi jarak (SSOT 2 desimal), memperbaiki radial Start→End di Plotting GIS, dan menghilangkan tooltip koordinat waypoint perantara saat edit jalur manual GIS.

**Architecture:** Satu sumber kebenaran geodesi (`R = 6371.0088 km`, `1 NM = 1.852 km` eksak, penjumlahan raw tanpa pembulatan per segmen, Google Encoded Polyline presisi 5) dibagi identik di PHP (`helpers/GeoHelper.php`) dan JS (`assets/js/gis/geodesy.js`). Backend menyediakan `services/SeaRouterService.php` (bitmask Sultra `0.003°` + Weighted A* + Supercover LOS) dan `services/AutoRouteService.php` (OSRM/Valhalla + disk cache + orkestrasi hybrid Opsi A via `POST /api/gis/auto-route`). Geometri jalur otomatis disimpan kompak pada kolom `GisRoute.route_geometry` & `route_meta` sementara `GisRoutePoint` tetap hanya menyimpan 2–3 titik jangkar, lalu dirender seragam di Laporan Awal, GIS Plotting, Detail Operasi, RENOPS, dan ekspor KML.

**Tech Stack:** PHP 8.5 (PDO/MySQL, cURL/streams, zlib), Vanilla JS + Leaflet (lokal, zero CDN), Tailwind CSS (lokal), Node.js built-in test runner (`node --test`), Python 3 (generator mask sekali jalan).

**Spec:** [2026-11-29-hybrid-auto-route-dan-konsistensi-gis-design.md](file:///Users/irfandydk/antigravity/QR-SAR/docs/superpowers/specs/2026-11-29-hybrid-auto-route-dan-konsistensi-gis-design.md)

## Global Constraints

- **Offline-first & Zero External CDN:** Nol dependensi JS/CSS/font eksternal di klien (`test_gelombang1_security_hardening.php` G2-7). Panggilan HTTP ke OSRM/Valhalla hanya dari server PHP dengan timeout 4 detik, disk cache 24 jam, dan fallback aman (`degraded: true`).
- **Ruang Lingkup UI Auto-Route:** Kontrol pembuatan jalur otomatis hanya ada di Form Laporan Awal (`views/operasi/form.php` & `assets/js/pages/operasi_form.js`), tidak menambah UI auto-route atau input kecepatan kedua di `views/gis.php`.
- **Database Kompak (Zero Bloat):** `GisRoutePoint` untuk rute otomatis maksimal 2 baris (`auto_land`/`auto_sea`) atau 3 baris (`auto_hybrid`: Origin, Titik Alih Moda, LKP); tidak pernah menyimpan titik belokan sebagai baris `GisRoutePoint`.
- **Standar Geodesi SSOT:** `R = 6371.0088 km`, `1 NM = 1.852 km` eksak (`nm = km / 1.852`), penjumlahan raw tanpa pembulatan per segmen, pembulatan tunggal 2 angka desimal (`0.01`) pada tampilan akhir di Form Laporan Awal, Kartu GIS, dan Edit GIS.
- **Keselamatan Database Uji:** Seluruh pengujian PHP dijalankan dengan prefix `DB_DATABASE=qrsar_test`, tidak pernah menyentuh database produksi/dev `qrsar`.
- **Kompatibilitas Mundur & Backup Restore:** Kolom baru `GisRoute.route_geometry` & `GisRoute.route_meta` bertipe nullable, hadir di migrasi SQL dan `GisModel::ensureSchemaUpdated(true)`; rute lama dengan `route_geometry = NULL` tetap bekerja tanpa perubahan.
- **Graphify Rule:** Setelah mengubah berkas kode, jalankan `graphify update .`.

## Review Focus

1. **Kesetaraan numerik PHP vs JS pada rute padat (100+ segmen pendek):** Penjumlahan raw di `GeoHelper::calculateRouteMetrics()` dan `QrSarGis.Geodesy.calculateRouteMetrics()` atas hasil dekode polyline yang sama harus menghasilkan angka tampilan 2 desimal (`km` dan `nm`) identik di Laporan Awal, Kartu GIS, dan Edit GIS (dipin pada Task 1 & Task 6).
2. **Normalisasi bearing dekat Utara sejati (`359.6°–360.0°`):** Nilai sudut yang dibulatkan ke `360` harus dinormalisasi menjadi `0` (`0° (Utara)` / `000°`), tidak pernah `360°` (dipin pada Task 1).
3. **Data `route_geometry` atau `route_meta` korup/terpotong di DB atau payload POST:** `GisModel::getRoutes()`, `GisModel::syncOperasiRoute()`, dan `Geodesy.getRoutePathPoints()` harus jatuh aman ke `points` tanpa exception atau crash JS (dipin pada Task 2 & Task 6).
4. **Origin identik dengan LKP (jarak 0 km) atau koordinat di luar bounding box Sultra (`[-6.60,-2.40] × [120.40,125.60]`):** `AutoRouteService` & `POST /api/gis/auto-route` harus mengembalikan respons valid tanpa pembagian nol, tanpa HTTP 500, dan tanpa panggilan eksternal yang tidak perlu (dipin pada Task 3 & Task 4).
5. **Race condition request async & proteksi ketikan manual jarak di Laporan Awal:** Penggeseran LKP cepat membatalkan/mengabaikan respons `/api/gis/auto-route` usang via `AbortController` + nomor urut, dan hasil async tidak menimpa `#jarak_angka` yang sudah diketik manual oleh operator kecuali tombol *Terapkan ke Form* ditekan (dipin pada Task 5).

---

## File Structure Map

| File | Aksi | Tanggung Jawab |
|---|---|---|
| `helpers/GeoHelper.php` | Modifikasi | SSOT geodesi PHP: `R = 6371.0088`, `/ 1.852`, `calculateRouteMetrics()`, `encodePolyline()`, `decodePolyline()`, `simplifyPolyline()` |
| `assets/js/gis/geodesy.js` | Modifikasi | SSOT geodesi JS: cerminan 100% `GeoHelper` + `calculateRouteEtaMinutes()` + `getRoutePathPoints()` |
| `assets/js/renops_import.js` | Modifikasi | Penyelarasan `routeLengthNm()` ke `R = 6371.0088 / 1.852` + dukungan `route_geometry` |
| `database/migrations/2026_11_29_add_route_geometry_to_gis_route.sql` | Buat | Tambah kolom `route_geometry` (`MEDIUMTEXT NULL`) dan `route_meta` (`TEXT NULL`) pada `GisRoute` |
| `models/GisModel.php` | Modifikasi | Auto-heal kolom baru di `ensureSchemaUpdated(true)`, persistensi di `saveRoute()` & `syncOperasiRoute()`, hidrasi `totalDistanceKm`/`totalDistanceNm`/`route_meta` di `getRoutes()` |
| `scripts/build_sultra_sea_mask.py` | Buat | Generator reprodusibel bitmask darat/laut Sultra `0.003°` dari poligon pantai OSM + verifikasi konektivitas selat |
| `storage/geodata/sultra_sea_mask.bin.gz` | Buat | Aset biner terkompresi masker darat/laut Sulawesi Tenggara (~40–65 KB) |
| `services/SeaRouterService.php` | Buat | Loader bitmask Sultra, `isSea()`, `findNearestSeaCell()`, Weighted A* 8-arah + Supercover Bresenham LOS smoother |
| `services/AutoRouteService.php` | Buat | Proxy OSRM + fallback Valhalla + disk cache 24j + orkestrator hybrid Opsi A (`Dermaga SAR` default + `coastal_near_lkp`) |
| `api/controllers/GisApiController.php` | Modifikasi | Endpoint `POST /api/gis/auto-route` dengan auth, `session_write_close()`, dan validasi koordinat |
| `views/layout/footer.php` | Modifikasi | Memuat `assets/js/gis/geodesy.js` pada rute `operasi_form` |
| `views/operasi/form.php` | Modifikasi | Toggle 3 mode (`Garis Lurus`, `Jalur Otomatis`, `Jalur Manual`), panel profil/alih moda, kecepatan darat kondisional (Hybrid), hidden input `route_geometry` & `route_meta_json` |
| `assets/js/pages/operasi_form.js` | Modifikasi | Delegasi geodesi ke `QrSarGis.Geodesy` (2 desimal), klien `/api/gis/auto-route` (`AbortController` + debounce), render 2-gaya Darat/Laut, submit guard, hidrasi edit |
| `assets/js/gis_master.js` | Modifikasi | Konsistensi jarak/ETA SSOT di kartu/edit/snapshot, perbaikan bearing Start→End, penghapusan tooltip koordinat waypoint perantara saat edit, render & edit `route_geometry` |
| `assets/js/gis.js` | Modifikasi | Render multi-segmen `route_geometry` & marker jangkar utama + jarak akurat pada peta Detail Operasi |
| `assets/js/pages/operasi_detail.js` | Modifikasi | Tampilkan jarak 2 desimal akurat dan mode rute di riwayat plotting Detail Operasi |
| `assets/js/pages/renops_form.js` | Modifikasi | Baca `totalDistanceNm` / dekode `route_geometry` saat impor rute ke SRU RENOPS |
| `assets/js/gis/export.js` | Modifikasi | Ekspor KML 1 `<LineString>` penuh dari `getRoutePathPoints(rt)`, jarak/ETA SSOT, dan `qrsar:routeMode` |

---

### Task 1: Geodesy SSOT — PHP (`GeoHelper.php`) & JS (`geodesy.js`, `renops_import.js`)

**Files:**
- Modify: `helpers/GeoHelper.php:58-89`
- Modify: `assets/js/gis/geodesy.js:122-161`
- Modify: `assets/js/renops_import.js:54-71`
- Test: `tests/test_geodesy_ssot.php` (Create)
- Test: `tests/js/geodesy_ssot.test.js` (Create)

**Interfaces:**
- Consumes: none (foundation layer)
- Produces:
  - PHP `GeoHelper::EARTH_RADIUS_KM = 6371.0088`, `GeoHelper::KM_PER_NM = 1.852`
  - PHP `GeoHelper::calculateDistanceHaversine(float $lat1, float $lon1, float $lat2, float $lon2): array` → `['km' => float, 'nm' => float, 'kmRaw' => float, 'nmRaw' => float, 'bearing' => int, 'headingName' => string]`
  - PHP `GeoHelper::calculateRouteMetrics(array $points): array` → `['totalKmRaw' => float, 'totalNmRaw' => float, 'totalKm' => float, 'totalNm' => float, 'bearing' => int, 'headingName' => string]`
  - PHP `GeoHelper::encodePolyline(array $points, int $precision = 5): string`
  - PHP `GeoHelper::decodePolyline(string $encoded, int $precision = 5): array` → `array<int, array{lat: float, lng: float}>`
  - PHP `GeoHelper::simplifyPolyline(array $points, float $toleranceDeg = 0.0001): array`
  - JS `window.QrSarGis.Geodesy.EARTH_RADIUS_KM = 6371.0088`, `KM_PER_NM = 1.852`
  - JS `Geodesy.calculateDistanceHaversine(lat1, lon1, lat2, lon2)` → `{ km, nm, kmRaw, nmRaw, bearing, headingName }`
  - JS `Geodesy.calculateRouteMetrics(points)` → `{ totalKmRaw, totalNmRaw, totalKm, totalNm, bearing, headingName }`
  - JS `Geodesy.calculateRouteEtaMinutes(routeOrMetrics, fallbackSpeedKnots = 25, fallbackSpeedUnit = 'knot')` → `number`
  - JS `Geodesy.encodePolyline(points, precision = 5)` → `string`
  - JS `Geodesy.decodePolyline(encoded, precision = 5)` → `Array<{lat: number, lng: number}>`
  - JS `Geodesy.getRoutePathPoints(route)` → `Array<{lat: number, lng: number}>`

- [ ] **Step 1: Tulis test PHP & Node.js yang gagal untuk SSOT geodesi, polyline, dan Review Focus #1–#2**

Buat `tests/test_geodesy_ssot.php` dengan asersi:
- 100 segmen mikro (~87 m per segmen, total ~8,71 km): `GeoHelper::calculateRouteMetrics($pts)['totalKm']` sesuai jumlah raw (bukan drift pembulatan per segmen `round($legKm, 2)`), dan `abs($m['totalKmRaw'] / $m['totalNmRaw'] - 1.852) < 1e-12`.
- Bearing rute zig-zag 5 titik `A → WP1 → WP2 → WP3 → B`: `calculateRouteMetrics($pts)['bearing']` sama persis dengan bearing langsung `A → B`, bukan `WP3 → B`.
- Bearing mendekati Utara sejati (`lat1=-4.0, lon1=122.5, lat2=-3.0, lon2=122.499999`): `bearing === 0` dan `headingName === 'Utara'` (tidak pernah `360`).
- Roundtrip `encodePolyline()` → `decodePolyline()` untuk koordinat negatif/positif (Sultra) akurat `< 0.00001°` dan string korup/kosong mengembalikan `[]` tanpa exception.
- `simplifyPolyline()` mengurangi titik kolinear sambil mempertahankan tepat titik pertama dan terakhir.

Buat `tests/js/geodesy_ssot.test.js` (memakai `node:test` & `node:assert/strict`) yang memuat `assets/js/gis/geodesy.js` dan menguji:
- Semua asersi di atas identik di JS, PLUS memverifikasi kesetaraan eksak (`totalKm` dan `totalNm` hingga 2 desimal) dengan keluaran PHP `GeoHelper::calculateRouteMetrics` pada rute padat 120 titik yang sama.
- `calculateRouteEtaMinutes()` untuk rute tunggal (Knots, Km/j, m/s) dan rute Hybrid (`route_meta = { mode: 'auto_hybrid', landKm: 14.23, seaKm: 18.45, landSpeedKmh: 50, seaSpeedKnots: 25 }` → `(14.23/50 + 18.45/(25*1.852))*60 ≈ 40.96` menit).
- `getRoutePathPoints()` memilih `decodePolyline(route.route_geometry)` bila valid, jatuh aman ke `route.points` bila `route_geometry` kosong/korup.

- [ ] **Step 2: Jalankan kedua test baru dan pastikan gagal**

Run: `DB_DATABASE=qrsar_test php tests/test_geodesy_ssot.php && node --test tests/js/geodesy_ssot.test.js`
Expected: FAIL (method `calculateRouteMetrics`, `encodePolyline`, `decodePolyline` belum ada).

- [ ] **Step 3: Implementasikan SSOT di `helpers/GeoHelper.php`, `assets/js/gis/geodesy.js`, dan `assets/js/renops_import.js`**

- Di `helpers/GeoHelper.php`:
  - Definisikan `public const EARTH_RADIUS_KM = 6371.0088;` dan `public const KM_PER_NM = 1.852;`.
  - Perbarui `calculateDistanceHaversine()` memakai `self::EARTH_RADIUS_KM`, `$nm = $km / self::KM_PER_NM`, `$bearing = ((int)round($brng)) % 360;`, dan tambahkan `'kmRaw' => $km`, `'nmRaw' => $nm`.
  - Implementasikan `calculateRouteMetrics(array $points): array`, `encodePolyline(array $points, int $precision = 5): string`, `decodePolyline(string $encoded, int $precision = 5): array` (dengan guard panjang byte agar input korup aman mengembalikan `[]`), dan `simplifyPolyline(array $points, float $toleranceDeg = 0.0001): array` (Ramer-Douglas-Peucker berbasis jarak tegak lurus titik-ke-segmen).
- Di `assets/js/gis/geodesy.js`:
  - Perbarui `calculateDistanceHaversine()` memakai `6371.0088`, `nm = km / 1.852`, `bearing = Math.round(brng) % 360`, dan mengembalikan `kmRaw` & `nmRaw`.
  - Perbarui `calculatePolygonSphericalArea()` L257–259 untuk menjumlahkan `kmRaw` dan mengonversi `perimeterNm = perimeterKm / 1.852`.
  - Tambahkan `calculateRouteMetrics(points)`, `calculateRouteEtaMinutes(routeOrMetrics, fallbackSpeedKnots, fallbackSpeedUnit)`, `encodePolyline(points, precision = 5)`, `decodePolyline(encoded, precision = 5)`, dan `getRoutePathPoints(route)`.
- Di `assets/js/renops_import.js`:
  - Perbarui `routeLengthNm(pointsOrRoute)` memakai `R_KM = 6371.0088` dan `/ 1.852` (bila argumen adalah objek rute dengan `route_geometry` dan `global.QrSarGis?.Geodesy?.getRoutePathPoints` tersedia, pakai path lengkap).

- [ ] **Step 4: Jalankan test baru dan test regresi geodesi yang ada**

Run:
```bash
DB_DATABASE=qrsar_test php tests/test_geodesy_ssot.php
DB_DATABASE=qrsar_test php tests/test_audit_modul_6_gis_plotting.php
DB_DATABASE=qrsar_test php tests/test_phase5_gis_modular.php
DB_DATABASE=qrsar_test php tests/test_gis_dynamic_units_and_badges.php
node --test tests/js/geodesy_ssot.test.js tests/js/renops_import.test.js
```
Expected: semua PASS (0 fail).

- [ ] **Step 5: Commit**

```bash
git add helpers/GeoHelper.php assets/js/gis/geodesy.js assets/js/renops_import.js tests/test_geodesy_ssot.php tests/js/geodesy_ssot.test.js
git commit -m "feat(gis): standarisasi SSOT geodesi jarak, bearing, ETA, dan polyline"
```

---

### Task 2: Migrasi Skema Kompak `GisRoute` & Persistensi di `GisModel`

**Files:**
- Create: `database/migrations/2026_11_29_add_route_geometry_to_gis_route.sql`
- Modify: `models/GisModel.php:57-74, 620-730, 996-1075`
- Test: `tests/test_gis_route_compact_storage.php` (Create)

**Interfaces:**
- Consumes: `GeoHelper::calculateRouteMetrics()`, `GeoHelper::decodePolyline()`, `GeoHelper::encodePolyline()` (Task 1)
- Produces:
  - DB Columns on `GisRoute`: `route_geometry MEDIUMTEXT NULL DEFAULT NULL`, `route_meta TEXT NULL DEFAULT NULL`
  - `GisModel::saveRoute(array $data): string` — menerima opsional `route_geometry` (string|null) dan `route_meta` (array|string|null); saat kunci ada dan bernilai `null`/kosong, membersihkan kolom agar konversi ke rute manual bersih.
  - `GisModel::getRoutes(?int $idOperasi = null, bool $includeGlobal = true): array` — tiap elemen kini selalu menyertakan `route_geometry` (?string), `route_meta` (?array), `totalDistanceKm` (float, 2 desimal), `totalDistanceNm` (float, 2 desimal), `bearing` (int), `headingName` (string).
  - `GisModel::syncOperasiRoute(int $idOperasi, array $data): ?string` — membaca `route_geometry` & `route_meta_json` dari payload form Laporan Awal, memvalidasi polyline via `GeoHelper::decodePolyline()`, menyimpan hanya 2–3 baris titik jangkar di `GisRoutePoint`, dan mengosongkan `route_geometry`/`route_meta` bila form disubmit dalam mode `direct`/`manual`.

- [ ] **Step 1: Tulis test integrasi DB yang gagal untuk penyimpanan kompak & Review Focus #3**

Buat `tests/test_gis_route_compact_storage.php` dengan asersi:
- Setelah migrasi, kolom `route_geometry` dan `route_meta` ada di tabel `GisRoute` dan pulih via `GisModel::ensureSchemaUpdated(true)` bila dihapus (simulasi restore backup lama).
- `GisModel::syncOperasiRoute()` dengan 3 titik jangkar (Origin, Dermaga, LKP) + `route_geometry` hasil encode 150 titik belokan + `route_meta_json` valid:
  - Jumlah baris `GisRoutePoint` untuk rute tersebut tepat **3** (bukan 150!).
  - `GisModel::getRoutes()` mengembalikan `route_geometry` utuh, `route_meta` ter-parse sebagai array, dan `totalDistanceKm` / `totalDistanceNm` cocok dengan panjang 150-titik polyline (bukan jarak garis lurus 3 jangkar).
- Update operasi yang sama kembali ke `Garis Lurus` (2 titik, `route_geometry = ''`): `route_geometry` dan `route_meta` menjadi `NULL`, `GisRoutePoint` menyusut menjadi 2 baris.
- **Review Focus #3:** Simpan baris `GisRoute` dengan `route_geometry = '!!!korup!!!'` atau `route_meta = '{bad json'`; `GisModel::getRoutes()` tidak throw, `route_meta` menjadi `null`, dan `totalDistanceKm`/`totalDistanceNm` jatuh aman menghitung dari `points`.

- [ ] **Step 2: Jalankan test dan pastikan gagal**

Run: `DB_DATABASE=qrsar_test php tests/test_gis_route_compact_storage.php`
Expected: FAIL (kolom `route_geometry` belum ada).

- [ ] **Step 3: Buat migrasi SQL, jalankan di `qrsar_test` & dev DB, dan perbarui `models/GisModel.php`**

- Buat `database/migrations/2026_11_29_add_route_geometry_to_gis_route.sql`:
  ```sql
  ALTER TABLE `GisRoute`
    ADD COLUMN `route_geometry` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
    ADD COLUMN `route_meta` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;
  ```
- Di `models/GisModel.php`:
  - Tambahkan `['GisRoute', 'route_geometry', 'MEDIUMTEXT NULL DEFAULT NULL']` dan `['GisRoute', 'route_meta', 'TEXT NULL DEFAULT NULL']` pada daftar auto-heal `ensureSchemaUpdated(true)`.
  - Perbarui `getRoutes()`: `SELECT` eksplisit tetap bekerja (karena sudah `SELECT *`), parse `route_meta` aman via `json_decode` (non-array → `null`), tentukan `$pathPoints` (dekode `route_geometry` bila valid & `count >= 2`, else `$r['points']`), hitung metrik via `GeoHelper::calculateRouteMetrics($pathPoints)`, pasang `totalDistanceKm`, `totalDistanceNm`, `bearing`, `headingName`, `route_geometry`, `route_meta`.
  - Perbarui `saveRoute()`: normalisasi `route_geometry` (maks 250.000 karakter, kosong → `null`; bila dikirim non-kosong namun gagal didekode ≥ 2 titik, set `null`) dan `route_meta` (array di-`json_encode`, string divalidasi JSON object, invalid → `null`). Sertakan pada `INSERT ... ON DUPLICATE KEY UPDATE`: jika payload membawa kunci `route_geometry`/`route_meta` (termasuk `null`), perbarui nilainya; jika payload lama tidak menyertakan kunci tersebut sama sekali (mis. caller lama/impor KML lama), pertahankan nilai existing via `IF(:has_geom = 1, VALUES(route_geometry), route_geometry)` — atau perbarui saat eksplisit dikirim dari form/API.
  - Perbarui `syncOperasiRoute()`: baca `$data['route_geometry'] ?? null` dan `$data['route_meta_json'] ?? ($data['route_meta'] ?? null)` dan kirim eksplisit ke `self::saveRoute()` (termasuk `null` bila kosong, agar perpindahan dari Auto → Garis Lurus / Manual membersihkan geometri lama).
- Jalankan migrasi pada `qrsar_test` (dan `qrsar` lokal):
  `DB_DATABASE=qrsar_test php database/migrate.php`

- [ ] **Step 4: Jalankan test baru dan seluruh test DB terkait**

Run:
```bash
DB_DATABASE=qrsar_test php tests/test_gis_route_compact_storage.php
DB_DATABASE=qrsar_test php tests/test_lkp_routing.php
DB_DATABASE=qrsar_test php tests/test_optimasi_skema.php
DB_DATABASE=qrsar_test php tests/test_crud_audit_end_to_end.php
DB_DATABASE=qrsar_test php tests/test_audit_modul_4_delete_cascade.php
```
Expected: semua PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_11_29_add_route_geometry_to_gis_route.sql models/GisModel.php tests/test_gis_route_compact_storage.php
git commit -m "feat(gis): tambah skema route_geometry & route_meta kompak pada GisRoute"
```

---

### Task 3: Bitmask Maritim Sulawesi Tenggara & `SeaRouterService.php` (A* + Supercover LOS Lokal)

**Files:**
- Create: `scripts/build_sultra_sea_mask.py`
- Create: `storage/geodata/sultra_sea_mask.bin.gz`
- Create: `services/SeaRouterService.php`
- Test: `tests/test_sea_router.php` (Create)

**Interfaces:**
- Consumes: `GeoHelper::calculateRouteMetrics()`, `GeoHelper::calculateDistanceHaversine()` (Task 1)
- Produces:
  - Binary format `storage/geodata/sultra_sea_mask.bin.gz`: gzip of `[magic "QRSM" (4B), version uint16 (2B), flags uint16 (2B), minLat float32 (4B), maxLat float32 (4B), minLng float32 (4B), maxLng float32 (4B), step float32 (4B), rows uint16 (2B), cols uint16 (2B)]` (32-byte little-endian header) followed by packed bitfield (`bit = 1` means navigable SEA, `bit = 0` means LAND; row 0 = `minLat`, col 0 = `minLng`).
  - `SeaRouterService::isInBounds(float $lat, float $lng): bool`
  - `SeaRouterService::isSea(float $lat, float $lng): bool`
  - `SeaRouterService::findNearestSeaPoint(float $lat, float $lng, int $maxRadiusCells = 8): ?array` → `?['lat' => float, 'lng' => float, 'row' => int, 'col' => int, 'distanceKm' => float]`
  - `SeaRouterService::findNearestLandCoastPoint(float $fromLat, float $fromLng, float $towardLat, float $towardLng, float $maxRadiusKm = 40.0): ?array` → `?['lat' => float, 'lng' => float, 'seaLat' => float, 'seaLng' => float, 'distanceKm' => float]` (mencari tepi pantai bersebelahan dengan laut untuk alih moda pesisir)
  - `SeaRouterService::route(float $startLat, float $startLng, float $endLat, float $endLng, int $snapRadiusCells = 8): array` → `['success' => bool, 'points' => array<int, array{lat:float,lng:float}>, 'degraded' => bool, 'warning' => ?string, 'elapsedMs' => float, 'nodesExpanded' => int]`

- [ ] **Step 1: Tulis generator bitmask Sultra (`scripts/build_sultra_sea_mask.py`) dan hasilkan `storage/geodata/sultra_sea_mask.bin.gz`**

- Sumber data: ambil poligon daratan/garis pantai OpenStreetMap Sulawesi Tenggara (bbox `-6.60..-2.40, 120.40..125.60`) via Overpass API (`natural=coastline` ways dirakit menjadi ring tertutup + poligon pulau, dengan fallback Natural Earth 10m jika Overpass sementara sibuk — verifikasi secara eksplisit bahwa poligon Teluk Kendari, Pulau Bungkutoko, Pulau Wawonii, Muna, Buton, Kabaena, dan Wakatobi ter-raster akurat!).
- Rasterisasi pada resolusi `step = 0.003°` (~330 m/sel, `rows = 1400`, `cols = 1734`), simpan ke `storage/geodata/sultra_sea_mask.bin.gz` (target ukuran file terkompresi < 80 KB).
- Sertakan self-check langsung di akhir skrip Python untuk memastikan:
  - Daratan pasti `LAND (0)`: Kantor SAR Kendari (`-4.03786, 122.48665`), pusat Kota Kendari, pedalaman Pulau Wawonii (`-4.10, 123.10`), pedalaman Pulau Muna (`-4.95, 122.55`), pedalaman Pulau Buton (`-5.25, 122.90`).
  - Laut pasti `SEA (1)`: mulut Teluk Kendari (`-3.978, 122.605`), perairan di sebelah Dermaga Utama Basarnas Kendari (dalam radius ≤ 3 sel), Selat Wawonii, Selat Tiworo, Selat Buton, Laut Banda, Teluk Bone (lepas pantai Kolaka), perairan Wakatobi.

- [ ] **Step 2: Tulis test PHP yang gagal untuk `SeaRouterService` (`tests/test_sea_router.php`)**

Uji skenario nyata KPP Kendari:
1. `isSea()` mengembalikan `false` untuk Kantor SAR Kendari (`-4.03786, 122.48665`) dan pedalaman Wawonii/Muna/Buton; `true` untuk Teluk Kendari luar, Selat Tiworo, Selat Buton, Teluk Bone, dan perairan Wakatobi.
2. **Dermaga Utama Kendari (`-3.97748, 122.59607`) → LKP Timur Pulau Wawonii (`-4.10, 123.30`)**: `degraded === false`, jalur memutari Pulau Wawonii (bukan garis lurus menembus pulau!), 0 sel daratan terpotong sepanjang semua segmen hasil smoothing, waktu eksekusi < 150 ms, dan jumlah titik hasil smoothing ringkas (< 40 titik).
3. **Dermaga Utama Kendari → Perairan Baubau / Selat Buton (`-5.47, 122.58`)**: `degraded === false`, jalur melewati selat dengan mulus tanpa menembus daratan Muna/Buton.
4. **Dermaga Utama Kendari → Perairan Wakatobi (`-5.32, 123.58`)**: `degraded === false`, jalur ditemukan dalam < 250 ms.
5. **Pos SAR Kolaka (`-4.06549, 121.60833`) → Perairan Teluk Bone (`-4.35, 121.30`)**: `degraded === false`.
6. **Review Focus #4:** Koordinat di luar bbox Sultra (mis. Laut Jawa `-6.0, 107.0` → `-5.5, 108.0`) mengembalikan `degraded === true` dengan fallback garis lurus 2 titik dan `warning` informatif (tidak throw).
7. Titik identik (`start === end`) mengembalikan `points` 2 titik yang sama dengan 0 km tanpa error.

- [ ] **Step 3: Jalankan test dan pastikan gagal**

Run: `DB_DATABASE=qrsar_test php tests/test_sea_router.php`
Expected: FAIL (`Class "SeaRouterService" not found`).

- [ ] **Step 4: Implementasikan `services/SeaRouterService.php`**

- Static lazy-loader (`gzdecode` + validasi magic `"QRSM"` dan panjang bitfield).
- 8-direction Weighted A* (`w = 1.15`, heuristik octile, `SplPriorityQueue` atau array binary heap agar super cepat di PHP 8.5, penalti `+0.15` pada sel laut yang bertetangga 4-arah dengan sel darat, batas `MAX_NODES = 80000`).
- Supercover Bresenham Line-of-Sight string-pulling (`hasLineOfSight(r1, c1, r2, c2)` mengecek seluruh sel termasuk sudut diagonal agar 100% mustahil memotong ujung daratan).
- Kembalikan titik asli awal/akhir disambung titik-titik hasil LOS smoothing.

- [ ] **Step 5: Jalankan `tests/test_sea_router.php` dan pastikan semua lulus**

Run: `DB_DATABASE=qrsar_test php tests/test_sea_router.php`
Expected: semua PASS, 0 land crossings, latency < 150 ms untuk rute antar pulau Sultra.

- [ ] **Step 6: Commit**

```bash
git add scripts/build_sultra_sea_mask.py storage/geodata/sultra_sea_mask.bin.gz services/SeaRouterService.php tests/test_sea_router.php
git commit -m "feat(gis): tambah bitmask maritim Sultra dan SeaRouterService A* lokal"
```

---

### Task 4: `AutoRouteService.php` (Hybrid Opsi A) & Endpoint `POST /api/gis/auto-route`

**Files:**
- Create: `services/AutoRouteService.php`
- Modify: `api/controllers/GisApiController.php:27-85` (daftarkan handler `/gis/auto-route`)
- Test: `tests/test_auto_route_service.php` (Create)

**Interfaces:**
- Consumes: `GeoHelper::calculateRouteMetrics()`, `GeoHelper::encodePolyline()`, `GeoHelper::decodePolyline()`, `GeoHelper::simplifyPolyline()` (Task 1); `SeaRouterService::isSea()`, `SeaRouterService::route()`, `SeaRouterService::findNearestSeaPoint()`, `SeaRouterService::findNearestLandCoastPoint()` (Task 3); `GisModel::getPoints(null, true)`
- Produces:
  - `AutoRouteService::calculate(array $request, ?callable $httpFetcher = null): array`
    - `$request`: `['origin' => ['lat','lng','name','category'?], 'destination' => ['lat','lng','name'?], 'preference' => 'auto'|'land'|'sea'|'hybrid', 'transition_point_id' => ?string]`
    - Returns payload JSON persis sesuai kontrak Section 5.4.D spec (`success`, `mode`, `mode_label`, `encoded_polyline`, `anchors`, `segments`, `split_index`, `transition_point`, `available_transitions`, `metrics`, `provider`, `degraded`, `warning`).
  - HTTP Endpoint: `POST /api/gis/auto-route` (CSRF + auth required, `session_write_close()` sebelum HTTP eksternal).

- [ ] **Step 1: Tulis test unit & integrasi yang gagal (`tests/test_auto_route_service.php`)**

Menggunakan mock `$httpFetcher` (zero ketergantungan jaringan saat CI/test) untuk memverifikasi seluruh cabang logika & Review Focus #4:
1. **Darat → Darat (`auto_land`):** Kantor SAR Kendari → Kota Unaaha (mock OSRM mengembalikan rute jalan 120 titik) → hasil `mode === 'auto_land'`, `count(anchors) === 2`, `encoded_polyline` ter-simplifikasi dan jarak `metrics.total_km` sama persis dengan `GeoHelper::calculateRouteMetrics(GeoHelper::decodePolyline($res['encoded_polyline']))['totalKm']`.
2. **Valhalla fallback:** Mock OSRM timeout/null, mock Valhalla mengembalikan `trip.legs[0].shape` (polyline6) → berhasil `mode === 'auto_land'`, `provider === 'valhalla'`, `degraded === false`.
3. **Offline fallback:** Mock OSRM & Valhalla keduanya gagal pada rute darat → `success === true`, `degraded === true`, `warning` tidak kosong, garis lurus tetap tersedia.
4. **Laut → Laut (`auto_sea`):** Dermaga Utama Kendari → LKP Teluk Kendari luar (`-3.96, 122.75`) → `mode === 'auto_sea'`, `count(anchors) === 2`, 0 panggilan HTTP eksternal.
5. **Hybrid default Opsi A (`auto_hybrid`):** Kantor SAR Kendari → LKP laut lepas pantai Torobulu (`-4.46, 122.48`) dengan `transition_point_id = null` → default memilih **Dermaga Utama Basarnas Kawasan Timur** (pola KN SAR/RIB), `count(anchors) === 3`, `split_index > 0`, `segments` terdiri dari `land` + `sea`, dan `available_transitions` menyertakan Dermaga Utama serta opsi `id === 'coastal_near_lkp'`.
6. **Hybrid `transition_point_id = 'coastal_near_lkp'`:** Kantor SAR Kendari → LKP laut lepas pantai Torobulu → memilih titik pesisir daratan utama terdekat LKP (segmen darat lebih panjang, segmen laut pendek), `count(anchors) === 3`.
7. **Hybrid Pulau Terpisah (`Land → Sea → straight Land`):** Kantor SAR Kendari → LKP daratan Pulau Wawonii (`-4.10, 123.10`, mock OSRM darat langsung `NoRoute`) → `mode === 'auto_hybrid'`, `count(anchors) === 3` (Origin, Dermaga, LKP), `segments` berisi `[land, sea, land]` dengan segmen ke-3 lurus tanpa panggilan OSRM tambahan.
8. **Override ekstrem:**
   - `preference = 'sea'` dari Kantor SAR Kendari (inland) → otomatis eskalasi ke `auto_hybrid` dengan `warning` informatif.
   - `preference = 'land'` ke LKP tengah laut → `degraded === true` dengan `warning` informatif.
9. **Review Focus #4:**
   - Origin identik dengan LKP → `success === true`, `metrics.total_km === 0.0`, 0 panggilan HTTP.
   - Koordinat tidak valid (`lat = 95`) → dilempar `InvalidArgumentException` (dan endpoint mengembalikan HTTP 400).
   - Koordinat di luar bbox Sultra → respons valid tanpa crash (`degraded === true` untuk laut).
10. **Disk cache:** Panggilan kedua untuk koordinat yang sama tidak memanggil `$httpFetcher` lagi (terhitung 1 hit).

- [ ] **Step 2: Jalankan test dan pastikan gagal**

Run: `DB_DATABASE=qrsar_test php tests/test_auto_route_service.php`
Expected: FAIL (`Class "AutoRouteService" not found`).

- [ ] **Step 3: Implementasikan `services/AutoRouteService.php` dan endpoint di `api/controllers/GisApiController.php`**

- Di `services/AutoRouteService.php`:
  - Implementasikan HTTP client berbasis `stream_context_create` / `curl` dengan timeout ketat `4` detik, `User-Agent: QRSAR-Basarnas/2.5`, tanpa `CURLOPT_FOLLOWLOCATION` tak terbatas, plus cache file di `storage/cache/routes/{sha256}.json` (TTL 86400 detik, kunci koordinat dibulatkan 4 desimal).
  - Implementasikan penemuan kandidat alih moda dari `GisModel::getPoints(null, true)` (`category === 'Dermaga SAR'` atau `pointType IN ('dermaga','pelabuhan')` atau `POS SAR`/`Unit Siaga SAR` dalam ≤ 1 km dari sel laut dan < 60 km dari Origin), prioritaskan **Opsi A** (Dermaga SAR / pelabuhan terdekat Origin), dan selalu sertakan opsi `coastal_near_lkp` di `available_transitions`.
  - Implementasikan `simplifyPolyline` per segmen sehingga titik Origin, Titik Alih Moda (`split_index`), dan LKP tidak pernah bergeser/hilang.
  - Hitung semua angka metrik (`total_km`, `total_nm`, `bearing`, `heading_name`, serta `distance_km`/`distance_nm` tiap segmen) lewat `GeoHelper::calculateRouteMetrics()` pada titik hasil dekode `encoded_polyline` (menjamin kesamaan bit-for-bit dengan klien).
- Di `api/controllers/GisApiController.php`:
  - Daftarkan `if ($path === '/gis/auto-route' && $method === 'POST')` di `handle()`: panggil `self::requireAuth()`, `if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }`, validasi `origin.lat/lng` & `destination.lat/lng` numerik finite dalam rentang `[-90,90]` / `[-180,180]`, panggil `AutoRouteService::calculate($input)`, dan kembalikan `self::json($result)`.

- [ ] **Step 4: Jalankan test dan pastikan semua lulus**

Run:
```bash
php -l services/AutoRouteService.php api/controllers/GisApiController.php
DB_DATABASE=qrsar_test php tests/test_auto_route_service.php
```
Expected: semua PASS.

- [ ] **Step 5: Commit**

```bash
git add services/AutoRouteService.php api/controllers/GisApiController.php tests/test_auto_route_service.php
git commit -m "feat(api): tambah AutoRouteService hybrid darat-laut dan endpoint POST /api/gis/auto-route"
```

---

### Task 5: Form Laporan Awal — UI Jalur Otomatis Hybrid, ETA Ganda & Konsistensi 2 Desimal

**Files:**
- Modify: `views/layout/footer.php:8-48`
- Modify: `views/operasi/form.php:509-644, 1061-1104`
- Modify: `assets/js/pages/operasi_form.js` (delegasi geodesi, 2 desimal, auto-route client, render 2-segmen, submit guard, edit hydration)
- Test: `tests/test_laporan_awal_auto_route_ui.php` (Create)

**Interfaces:**
- Consumes: `window.QrSarGis.Geodesy` (`calculateRouteMetrics`, `calculateRouteEtaMinutes`, `decodePolyline`, `getRoutePathPoints`) (Task 1); `POST /api/gis/auto-route` (Task 4); `GisModel::syncOperasiRoute` menerima `route_geometry`, `route_meta_json`, `manual_route_json` (Task 2)
- Produces:
  - Hidden form fields: `#route_geometry` (`name="route_geometry"`), `#route_meta_json` (`name="route_meta_json"`), `#manual_route_json` (2–3 titik jangkar saat mode `auto`)
  - UI controls in inline card & fullscreen modal: `#btn-mode-auto`, `#map-modal-btn-mode-auto`, `#auto-route-controls`, `#auto-route-profile`, `#auto-route-transition`, `#btn-recalc-auto-route`, `#auto-route-status-line`, `#auto-route-warning-banner`, `#hybrid-land-speed-wrap`, `#input_land_speed_kmh`

- [ ] **Step 1: Tulis test verifikasi UI & alur Laporan Awal (`tests/test_laporan_awal_auto_route_ui.php`)**

Uji:
- `views/layout/footer.php` memuat `assets/js/gis/geodesy.js` ketika `$currentRoute === 'operasi_form'`.
- `views/operasi/form.php` memiliki tombol `#btn-mode-auto`, `#map-modal-btn-mode-auto`, kontrol `#auto-route-profile`, `#auto-route-transition`, `#input_land_speed_kmh`, serta hidden inputs `name="route_geometry"` dan `name="route_meta_json"`.
- `assets/js/pages/operasi_form.js` mendelegasikan Haversine/metrik ke `window.QrSarGis.Geodesy`, memformat tampilan jarak ke `.toFixed(2)` (bukan `.toFixed(1)`), menggunakan `AbortController` dan `autoRouteRequestSeq` (Review Focus #5), memiliki pelacakan `jarakManuallyEdited` (Review Focus #5), dan menyimpan hanya 2–3 anchor di `manual_route_json` saat mode `auto`.
- Tes end-to-end `OperasiModel::create()` + `OperasiModel::update()` menyertakan `route_geometry` + `route_meta_json` + 3 anchor `manual_route_json` → memverifikasi `GisRoutePoint` hanya 3 baris dan `GisModel::getRoutes()` mengembalikan `totalDistanceKm` 2 desimal yang akurat.

- [ ] **Step 2: Jalankan test baru dan pastikan gagal**

Run: `DB_DATABASE=qrsar_test php tests/test_laporan_awal_auto_route_ui.php`
Expected: FAIL (kontrol `#btn-mode-auto`, `route_geometry`, `.toFixed(2)` belum diterapkan).

- [ ] **Step 3: Terapkan perubahan pada `views/layout/footer.php`, `views/operasi/form.php`, dan `assets/js/pages/operasi_form.js`**

- **Catatan UI:** Konsultasikan skill `modern-web-guidance` sebelum mengedit markup/JS UI agar aksesibilitas (`aria-live="polite"` untuk status loading/warning rute, tombol `type="button"`, fokus/kontras) sesuai standar web modern.
- Di `views/layout/footer.php`: muat `assets/js/gis/geodesy.js` bila `$requiresTacticalGis || ($currentRoute ?? '') === 'operasi_form'`.
- Di `views/operasi/form.php`:
  - Tambah hidden inputs `route_geometry` (pre-filled `$existingRoute['route_geometry'] ?? ''`) dan `route_meta_json` (pre-filled JSON `$existingRoute['route_meta']` bila ada).
  - Perluas toggle metode rute di kartu inline dan modal fullscreen menjadi 3 tombol: `Garis Lurus`, `Jalur Otomatis`, `Jalur Manual` (tetap pertahankan ID lama `#btn-mode-direct`, `#btn-mode-manual`, `#input_vessel_speed_num`, `#select_speed_unit` demi kompatibilitas `test_lkp_routing.php`).
  - Tambah panel ringkas `#auto-route-controls` (tampil hanya saat mode `auto`): dropdown profil (`Otomatis`, `Khusus Darat`, `Khusus Laut`, `Hybrid`), dropdown `Titik Alih Moda` (tampil saat Hybrid), tombol `Hitung Ulang`, baris ringkasan segmen, dan banner peringatan (`role="status"` / `aria-live="polite"`) bila `degraded === true` atau ada `warning`.
  - Tambah input kondisional `#hybrid-land-speed-wrap` (`#input_land_speed_kmh`, default `50`) yang tampil hanya saat `route_meta.mode === 'auto_hybrid'`.
- Di `assets/js/pages/operasi_form.js`:
  - Perbarui `calculateDistanceAndBearing()` agar mendelegasikan ke `window.QrSarGis.Geodesy.calculateDistanceHaversine()` (fallback identik `R = 6371.0088`, `/ 1.852`) dan perbarui `recalculateTacticalMetrics()` memakai `Geodesy.calculateRouteMetrics()` & `Geodesy.calculateRouteEtaMinutes()` dengan tampilan seragam **2 desimal (`toFixed(2)`)** di inline summary, minimized strip, modal summary, feedback teks, `#jarak_angka`, dan toast.
  - Perbarui `handleJarakUnitChange()` agar menjaga 2 desimal (tetap memakai faktor `val * 1.852` & `val / 1.852` sesuai `test_lkp_routing.php` L274, dan memanfaatkan angka raw `tacticalState` bila input belum diubah manual agar toggle NM↔KM tidak drift).
  - Lacak `jarakManuallyEdited` pada event `input` pengguna di `#jarak_angka` (direset ke `false` saat pengguna menekan *Terapkan ke Form*, mengganti Pangkalan Asal, atau klik *Hitung Jarak & Radial*).
  - Implementasikan `requestAutoRoute({ autoApply, immediate })` dengan `AbortController` + counter `autoRouteSeq` + debounce 500 ms:
    - Panggil `POST ${BASE_URL}/api/gis/auto-route` dengan CSRF header (`X-CSRF-Token` dari `window.CSRF_TOKEN` atau `<input name="csrf_token">`).
    - Simpan `tacticalState.autoRoute = { encodedPolyline, meta, anchors, segments, splitIndex, transitionPoint, availableTransitions, warning, degraded }`.
    - Render garis 2-gaya (Darat solid `#ea580c` weight 4, Laut putus-putus `#0284c7` `dashArray: '8, 6'` weight 3.5) dan pin `Titik Alih Moda` pada inline map & modal map.
    - Tulis `manual_route_json` berisi hanya 2–3 anchor (`anchors`), `route_geometry` berisi `encodedPolyline`, `route_meta_json` berisi JSON `meta` (termasuk `landSpeedKmh` & `seaSpeedKnots` terbaru).
    - Saat ganti mode ke `direct` atau `manual`: bersihkan `tacticalState.autoRoute`, `#route_geometry`, `#route_meta_json`, dan layer segmen kedua/pin transisi.
  - Pada handler `submit` form: jika `autoRouteInFlightPromise` masih berjalan, cegah submit sesaat (`preventDefault`), tunggu promise selesai maks 3 detik (`Promise.race`), sinkronkan hidden inputs, lalu submit kembali.
  - Pada `initLkpTacticalMap()` (mode Edit): jika `opsFormCfg.existingRoute?.route_geometry` ada, pulihkan `tacticalState.routingMode = 'auto'`, dekode polyline + `route_meta` + `landSpeedKmh`, dan render tanpa memanggil API eksternal.

- [ ] **Step 4: Jalankan test baru & regresi Laporan Awal**

Run:
```bash
php -l views/layout/footer.php views/operasi/form.php
DB_DATABASE=qrsar_test php tests/test_laporan_awal_auto_route_ui.php
DB_DATABASE=qrsar_test php tests/test_lkp_routing.php
DB_DATABASE=qrsar_test php tests/test_gis_ssot_and_map_rendering.php
```
Expected: semua PASS.

- [ ] **Step 5: Commit**

```bash
git add views/layout/footer.php views/operasi/form.php assets/js/pages/operasi_form.js tests/test_laporan_awal_auto_route_ui.php
git commit -m "feat(operasi): tambah jalur otomatis hybrid dan konsistensi jarak 2 desimal di Laporan Awal"
```

---

### Task 6: Perbaikan GIS Plotting (Jarak SSOT, Radial Start→End, Hapus Koordinat Waypoint Edit) & Render `route_geometry` Lintas Modul

**Files:**
- Modify: `assets/js/gis_master.js:5391-5500, 5818-6260, 7660-7675, 8125-8181, 8650-8715`
- Modify: `assets/js/gis.js:531-576`
- Modify: `assets/js/pages/operasi_detail.js:152-163, 260-282`
- Modify: `assets/js/pages/renops_form.js:1524-1532`
- Modify: `assets/js/gis/export.js:385-450`
- Test: `tests/js/gis_route_consistency.test.js` (Create)
- Test: `tests/test_gis_route_ux_and_consistency.php` (Create)

**Interfaces:**
- Consumes: `QrSarGis.Geodesy` (`calculateRouteMetrics`, `calculateRouteEtaMinutes`, `getRoutePathPoints`) (Task 1); `GisRoute.route_geometry`, `route_meta`, `totalDistanceKm`, `totalDistanceNm` (Task 2)
- Produces:
  - Di `gis_master.js`: state `currentActiveRouteGeometry` (?string) & `currentActiveRouteMeta` (?object) yang dipertahankan saat edit nama/gaya/kecepatan, dan dilepas (`null`) + toast saat titik rute digeser/ditambah/di-undo/di-reset.
  - Konsistensi 100% angka jarak 2 desimal di Kartu GIS, Form Edit GIS, Snapshot 16:9, Detail Operasi, RENOPS, dan KML Export.
  - Radial di `gis_master.js` selalu Start (`points[0]`) → End (`points[last]`).
  - Waypoint perantara saat edit jalur manual GIS tidak menampilkan tooltip koordinat DMS.

- [ ] **Step 1: Tulis test Node.js & PHP yang gagal untuk 3 perbaikan GIS + dukungan `route_geometry`**

Buat `tests/js/gis_route_consistency.test.js` yang menguji:
- Rute contoh 6 titik (dengan total aktual `~8.71 km`) maupun rute otomatis terenkode 120 titik:
  - Perhitungan jarak dari `Geodesy.calculateRouteMetrics(Geodesy.getRoutePathPoints(rt))` (dipakai Laporan Awal, Kartu GIS, dan Edit GIS) menghasilkan string KM & NM 2 desimal **identik 100%** (membuktikan tidak ada lagi `8.7` vs `8.72` vs `8.71`).
  - `Export.generateKmlDocument({ routes: [autoRoute] })` mengekspor seluruh koordinat hasil dekode `route_geometry` dalam 1 `<LineString>`, menyertakan `qrsar:routeMode` di `<ExtendedData>`, dan menulis jarak/ETA SSOT yang konsisten.
  - `RenopsImport.routeLengthNm(autoRoute)` membaca panjang penuh dari `route_geometry` (bukan garis lurus 2–3 anchor).

Buat `tests/test_gis_route_ux_and_consistency.php` yang memeriksa kontrak kode `gis_master.js`, `gis.js`, `operasi_detail.js`, `renops_form.js`, dan `export.js`:
- `gis_master.js` `recalcRouteMetrics()` memakai `calculateRouteMetrics()` (tidak lagi menimpa `lastBearing = res.bearing` dalam loop segmen!).
- `gis_master.js` `renderSavedRoutesList()` memakai `calculateRouteMetrics(getRoutePathPoints(rt))` (tidak lagi menjumlahkan `.nm` per segmen lalu mengali `distNm * 1.852`!).
- `gis_master.js` `updateMeasureVisual()` hanya memanggil `bindTooltip` / `setTooltipContent` ketika `isStart || isEnd` (bukan pada waypoint perantara!), dan popup waypoint perantara bebas dari variabel `dmsP` / `newDms`.
- `gis_master.js` mempertahankan `route_geometry` & `route_meta` saat simpan edit gaya/nama/kecepatan dan melepasnya saat titik diubah manual.
- `gis.js` merender rute dari `getRoutePathPoints(r)` dan hanya meletakkan marker pada titik jangkar (`r.points`, dan jika manual > 3 titik cukup A & B).

- [ ] **Step 2: Jalankan test baru dan pastikan gagal**

Run:
```bash
node --test tests/js/gis_route_consistency.test.js
DB_DATABASE=qrsar_test php tests/test_gis_route_ux_and_consistency.php
```
Expected: FAIL.

- [ ] **Step 3: Implementasikan perbaikan pada 5 file JS GIS/Detail/RENOPS/Export**

- Di `assets/js/gis_master.js`:
  - Tambah helper `buildRouteLayerGroup(routeOrOpts, pathPoints, routeMeta, strokeColor, strokeWeight, strokeOpacity)`: jika `routeMeta` punya segmen Darat & Laut (`splitIndex` atau `segments`), kembalikan `L.featureGroup` berisi polyline segmen Darat (solid, `strokeColor`) dan polyline segmen Laut (putus-putus `dashArray: '8, 6'`, warna `#0284c7` bila `strokeColor` default `#ea580c`, atau `strokeColor` bila dikustomisasi pengguna). Jika 1 segmen, kembalikan `L.polyline`.
  - Perbarui `recalcRouteMetrics(points)`: pakai `getActiveRoutePathPoints()` (hasil dekode `currentActiveRouteGeometry` bila aktif, else `points`) → panggil `Geodesy.calculateRouteMetrics(pathPoints)` → ambil `totalKm = m.totalKmRaw`, `totalNm = m.totalNmRaw`, **`directBearing = m.bearing`, `directHeading = m.headingName`** (selalu Start→End!), dan ETA via `Geodesy.calculateRouteEtaMinutes()` (hormat pada `currentActiveRouteMeta` hybrid).
  - Perbarui `updateMeasureVisual()`:
    - Render `measurePolyline` memakai `buildRouteLayerGroup(...)` bila `currentActiveRouteGeometry` aktif, else `L.polyline(measurePoints)`.
    - Untuk marker `measurePoints`:
      - Jika `isStart` atau `isEnd`: marker 22px (`A` hijau / `B` merah), permanent tooltip `${labelText} (${dmsP})`, popup memuat `Titik Awal (A)` / `Titik Akhir (B)` + DMS, dan `dragend` memperbarui tooltip.
      - Jika waypoint perantara (`!isStart && !isEnd`): marker bulat kecil **14×14 px** (`#0ea5e9`, border putih 2px, tanpa angka/teks di dalam atau dot kecil bersih), **TANPA `bindTooltip` koordinat**, popup sederhana tanpa DMS (`Titik Belok #${idx} — Geser titik ini pada peta untuk menyesuaikan jalur`).
    - Pada `drag` / `dragend` / `addMeasurePoint` / `undoLastMeasurePoint` / `resetMeasureLine`: jika `currentActiveRouteGeometry` sebelumnya terisi, set `currentActiveRouteGeometry = null; currentActiveRouteMeta = null;` dan tampilkan toast info sekali (`"Titik rute diubah manual — jalur otomatis beralih ke mode manual."`).
  - Perbarui `editRoute(id)`: muat `currentActiveRouteGeometry = rt.route_geometry || null` dan `currentActiveRouteMeta = rt.route_meta || null`; jika `route_meta?.mode === 'auto_land'`, otomatis set `#measureSpeedUnit` ke `'kmh'`; gunakan `Geodesy.getRoutePathPoints(rt)` untuk `map.fitBounds` (termasuk di `focusRoute()` L7663–7669).
  - Perbarui `performSaveRoute()`: kirim `route_geometry: currentActiveRouteGeometry` dan `route_meta: updatedMeta` (bila hybrid & user mengubah kecepatan di GIS, perbarui `seaSpeedKnots` di `updatedMeta` sambil menjaga `landSpeedKmh`).
  - Perbarui `renderSavedRoutes()`, `renderSavedRoutesList()`, deteksi Snapshot (`captureDetectedData` L8125–8181), dan gambar kanvas Snapshot 16:9 (L8650–8715): pakai `Geodesy.getRoutePathPoints(rt)`, `buildRouteLayerGroup()`, `Geodesy.calculateRouteMetrics()`, dan `Geodesy.calculateRouteEtaMinutes()` (render solid untuk Darat dan dashed `ctx.setLineDash([8, 6])` untuk segmen Laut bila hybrid).
- Di `assets/js/gis.js` (L531–576):
  - Render rute menggunakan `Geodesy.getRoutePathPoints(r)` (dengan segmen solid/dashed bila `r.route_meta` hybrid, dibungkus `L.featureGroup`).
  - Marker hanya dirender untuk titik jangkar utama: Titik Awal (`A`), Titik Alih Moda bila hybrid, dan Titik Akhir (`B`) — tidak membanjiri peta Detail Operasi dengan puluhan nomor waypoint.
  - Popup menampilkan jarak 2 desimal (`r.totalDistanceNm` / `r.totalDistanceKm` atau fallback `Geodesy.calculateRouteMetrics`).
- Di `assets/js/pages/operasi_detail.js`: tampilkan jarak 2 desimal (`Number(r.totalDistanceNm).toFixed(2) NM / ${Number(r.totalDistanceKm).toFixed(2)} km`) dan badge mode (Otomatis/Hybrid bila ada `route_meta`).
- Di `assets/js/pages/renops_form.js` (L1526): pakai `r.totalDistanceNm || RenopsImport.routeLengthNm(r)` agar rute dengan `route_geometry` menghitung panjang penuh.
- Di `assets/js/gis/export.js` (L385–450): ambil koordinat dari `Geodesy.getRoutePathPoints(rt)` untuk `<LineString>`, hitung jarak lewat `Geodesy.calculateRouteMetrics(pathPoints)` dan ETA lewat `Geodesy.calculateRouteEtaMinutes(rt)`, dan tambahkan `['qrsar:routeMode', rt.route_meta?.mode || '']` ke `<ExtendedData>`.

- [ ] **Step 4: Jalankan test baru dan seluruh test GIS & KML**

Run:
```bash
node --test tests/js/gis_route_consistency.test.js tests/js/kml_roundtrip.test.js tests/js/renops_import.test.js
DB_DATABASE=qrsar_test php tests/test_gis_route_ux_and_consistency.php
DB_DATABASE=qrsar_test php tests/test_gis_consistency_and_esar_arrows.php
DB_DATABASE=qrsar_test php tests/test_gis_kml_import_export.php
DB_DATABASE=qrsar_test php tests/test_document_map_snapshot.php
```
Expected: semua PASS.

- [ ] **Step 5: Commit**

```bash
git add assets/js/gis_master.js assets/js/gis.js assets/js/pages/operasi_detail.js assets/js/pages/renops_form.js assets/js/gis/export.js tests/js/gis_route_consistency.test.js tests/test_gis_route_ux_and_consistency.php
git commit -m "fix(gis): konsistensi jarak SSOT, radial Start-End, hapus koordinat waypoint edit, dan dukungan route_geometry"
```

---

### Task 7: Verifikasi Menyeluruh, Build Aset CSS, & Pembaruan Graphify

**Files:**
- Potentially rebuild: `assets/css/tailwind.css` (jika ada utility class Tailwind baru di `views/operasi/form.php`)
- Update: `graphify-out/` (via `graphify update .`)

- [ ] **Step 1: Rebuild Tailwind CSS jika ada kelas baru dan verifikasi git diff**

Run: `npm run build:css` (cek `package.json` untuk nama skrip tepat) lalu periksa `git status`.

- [ ] **Step 2: Jalankan PHP syntax lint pada seluruh berkas PHP yang dibuat/diubah**

Run:
```bash
php -l helpers/GeoHelper.php models/GisModel.php services/SeaRouterService.php services/AutoRouteService.php api/controllers/GisApiController.php views/layout/footer.php views/operasi/form.php
```
Expected: `No syntax errors detected` untuk semua berkas.

- [ ] **Step 3: Jalankan seluruh test suite PHP (`qrsar_test`) dan Node.js**

Run:
```bash
DB_DATABASE=qrsar_test php tests/run_all.php
DB_DATABASE=qrsar_test php tests/test_gelombang1_security_hardening.php
node --test tests/js/*.test.js
```
Expected: seluruh suite PASS (0 failed), termasuk verifikasi zero external CDN dan keamanan CSRF/auth.

- [ ] **Step 4: Perbarui knowledge graph Graphify**

Run: `graphify update .`
Expected: selesai tanpa error.

- [ ] **Step 5: Commit akhir (jika ada pembaruan CSS)**

```bash
git status
```
Commit hanya file relevan (tidak menyertakan `.agents/`, `docs/audit-*.md`, atau file untracked di luar ruang lingkup).
