const test = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const geodesyPath = path.resolve(__dirname, '../../assets/js/gis/geodesy.js');
const sandbox = { window: {}, globalThis: {} };
sandbox.window = sandbox;
sandbox.globalThis = sandbox;
vm.runInNewContext(fs.readFileSync(geodesyPath, 'utf8'), sandbox);
const Geodesy = sandbox.QrSarGis.Geodesy;

test('Geodesy SSOT constants and exact IHO NM conversion', () => {
  assert.equal(Geodesy.EARTH_RADIUS_KM, 6371.0088);
  assert.equal(Geodesy.KM_PER_NM, 1.852);
  const seg = Geodesy.calculateDistanceHaversine(-4.037857, 122.486653, -3.977483, 122.596069);
  assert.equal(typeof seg.kmRaw, 'number');
  assert.equal(typeof seg.nmRaw, 'number');
  assert.ok(Math.abs(seg.kmRaw / seg.nmRaw - 1.852) < 1e-12);
});

test('Review Focus #1: PHP GeoHelper and JS Geodesy produce identical 2-decimal km/nm on dense 120-point encoded polyline', () => {
  const pts = [];
  for (let i = 0; i <= 120; i++) {
    const t = i / 120;
    pts.push({
      lat: -4.037857 + (-3.960000 - -4.037857) * t + 0.0025 * Math.sin(t * Math.PI * 3),
      lng: 122.486653 + (122.580000 - 122.486653) * t
    });
  }
  const encoded = Geodesy.encodePolyline(pts, 5);
  const decoded = Geodesy.decodePolyline(encoded, 5);
  assert.equal(decoded.length, pts.length);

  const jsMetrics = Geodesy.calculateRouteMetrics(decoded);
  const phpCmd = `require '${path.resolve(__dirname, '../../helpers/GeoHelper.php')}';
    $dec = GeoHelper::decodePolyline(${JSON.stringify(encoded)}, 5);
    echo json_encode(GeoHelper::calculateRouteMetrics($dec));`;
  const phpJson = execFileSync('php', ['-r', phpCmd], { encoding: 'utf8' });
  const phpMetrics = JSON.parse(phpJson);

  assert.equal(jsMetrics.totalKm.toFixed(2), Number(phpMetrics.totalKm).toFixed(2));
  assert.equal(jsMetrics.totalNm.toFixed(2), Number(phpMetrics.totalNm).toFixed(2));
  assert.equal(jsMetrics.bearing, phpMetrics.bearing);
  assert.equal(jsMetrics.headingName, phpMetrics.headingName);
});

test('Review Focus #2: Bearing near 360 normalizes to 0 (Utara), and zig-zag bearing uses Start -> End', () => {
  const northWrap = Geodesy.calculateDistanceHaversine(-4.0, 122.5, -3.0, 122.499999);
  assert.equal(northWrap.bearing, 0);
  assert.equal(northWrap.headingName, 'Utara');

  const zigzag = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.010000, lng: 122.520000 },
    { lat: -3.950000, lng: 122.590000 },
    { lat: -3.977483, lng: 122.596069 }
  ];
  const m = Geodesy.calculateRouteMetrics(zigzag);
  const direct = Geodesy.calculateDistanceHaversine(zigzag[0].lat, zigzag[0].lng, zigzag[3].lat, zigzag[3].lng);
  const lastLeg = Geodesy.calculateDistanceHaversine(zigzag[2].lat, zigzag[2].lng, zigzag[3].lat, zigzag[3].lng);
  assert.equal(m.bearing, direct.bearing);
  assert.notEqual(m.bearing, lastLeg.bearing);
});

test('calculateRouteEtaMinutes supports single-speed (knot, kmh, ms) and Hybrid dual-speed route_meta', () => {
  const singleKnot = Geodesy.calculateRouteEtaMinutes({ totalKmRaw: 18.52, totalNmRaw: 10 }, 20, 'knot');
  assert.ok(Math.abs(singleKnot - 30) < 1e-6);

  const singleKmh = Geodesy.calculateRouteEtaMinutes({ totalKmRaw: 25, totalNmRaw: 25 / 1.852 }, 50, 'kmh');
  assert.ok(Math.abs(singleKmh - 30) < 1e-6);

  const hybridRoute = {
    route_meta: {
      mode: 'auto_hybrid',
      landKm: 14.23,
      seaKm: 18.45,
      landSpeedKmh: 50,
      seaSpeedKnots: 25
    },
    vesselSpeedKnots: 25
  };
  const expectedHybridMins = ((14.23 / 50) + (18.45 / (25 * 1.852))) * 60;
  const hybridMins = Geodesy.calculateRouteEtaMinutes(hybridRoute, 25, 'knot');
  assert.ok(Math.abs(hybridMins - expectedHybridMins) < 0.01);
});

test('getRoutePathPoints prefers valid route_geometry and falls back safely to points on corrupt input', () => {
  const rawPts = [
    { lat: -4.03786, lng: 122.48665 },
    { lat: -4.00000, lng: 122.54000 },
    { lat: -3.97748, lng: 122.59607 }
  ];
  const encoded = Geodesy.encodePolyline(rawPts, 5);
  const anchors = [rawPts[0], rawPts[2]];

  const fromGeom = Geodesy.getRoutePathPoints({ route_geometry: encoded, points: anchors });
  assert.equal(fromGeom.length, 3);

  const fromCorrupt = Geodesy.getRoutePathPoints({ route_geometry: '~~~', points: anchors });
  assert.equal(fromCorrupt.length, 2);
  assert.equal(fromCorrupt[0].lat, anchors[0].lat);
});
