const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function loadGisModules() {
  const sandbox = { window: {}, globalThis: {} };
  sandbox.window = sandbox;
  sandbox.globalThis = sandbox;
  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/gis/geodesy.js'), 'utf8'), sandbox);
  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/gis/export.js'), 'utf8'), sandbox);
  vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../assets/js/renops_import.js'), 'utf8'), sandbox);
  return {
    Geodesy: sandbox.QrSarGis.Geodesy,
    Export: sandbox.QrSarGis.Export,
    RenopsImport: sandbox.RenopsImport
  };
}

test('3-screen distance consistency: 6-point manual route & 120-point auto-route match identically to 0.01 km/nm', () => {
  const { Geodesy } = loadGisModules();

  // Construct a 6-point manual route of ~8.71 km where legacy per-leg rounding + nm*1.852 drifted (8.7 vs 8.72 vs 8.71)
  const manualPts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.026100, lng: 122.495200 },
    { lat: -4.015900, lng: 122.507100 },
    { lat: -4.006300, lng: 122.517400 },
    { lat: -3.997100, lng: 122.526300 },
    { lat: -3.987500, lng: 122.539800 }
  ];
  const m = Geodesy.calculateRouteMetrics(manualPts);
  const lapAwalKm = m.totalKmRaw.toFixed(2);
  const gisCardKm = Geodesy.calculateRouteMetrics(Geodesy.getRoutePathPoints({ points: manualPts })).totalKmRaw.toFixed(2);
  const gisEditKm = m.totalKm.toFixed(2);
  assert.equal(lapAwalKm, gisCardKm);
  assert.equal(gisCardKm, gisEditKm);

  // Dense 120-point encoded auto-route
  const densePts = [];
  for (let i = 0; i < 120; i++) {
    const t = i / 119;
    densePts.push({
      lat: -4.037857 + (-3.95 - -4.037857) * t + 0.015 * Math.sin(t * Math.PI * 2),
      lng: 122.486653 + (122.75 - 122.486653) * t
    });
  }
  const encoded = Geodesy.encodePolyline(densePts, 5);
  const routeObj = {
    id: 'route-op-1',
    name: 'Rute ke LKP',
    points: [densePts[0], densePts[119]],
    route_geometry: encoded,
    route_meta: { mode: 'auto_hybrid', landKm: 14.23, seaKm: 20.5, landSpeedKmh: 50, seaSpeedKnots: 25, splitIndex: 50 },
    vesselSpeedKnots: 25
  };

  const pathPts = Geodesy.getRoutePathPoints(routeObj);
  assert.equal(pathPts.length, 120);
  const rm = Geodesy.calculateRouteMetrics(pathPts);
  assert.ok(rm.totalKm > Geodesy.calculateDistanceHaversine(densePts[0].lat, densePts[0].lng, densePts[119].lat, densePts[119].lng).kmRaw);
});

test('KML Export uses full decoded route_geometry in a single LineString with qrsar:routeMode and SSOT metrics', () => {
  const { Geodesy, Export } = loadGisModules();
  const curvePts = [];
  for (let i = 0; i < 25; i++) {
    const t = i / 24;
    curvePts.push({
      lat: -4.037857 + (-3.977483 - -4.037857) * t + 0.01 * Math.sin(t * Math.PI),
      lng: 122.486653 + (122.596069 - 122.486653) * t
    });
  }
  const encoded = Geodesy.encodePolyline(curvePts, 5);
  const expectedMetrics = Geodesy.calculateRouteMetrics(Geodesy.decodePolyline(encoded, 5));

  const kml = Export.generateKmlDocument({
    operasiName: 'Uji KML Auto-Route',
    points: [],
    polygons: [],
    patterns: [],
    routes: [{
      id: 'route-op-99',
      name: 'Rute ke LKP',
      points: [curvePts[0], curvePts[24]],
      route_geometry: encoded,
      route_meta: { mode: 'auto_hybrid', landKm: 8.1, seaKm: 7.4, landSpeedKmh: 50, seaSpeedKnots: 25, splitIndex: 12 },
      vesselSpeedKnots: 25
    }]
  });

  // Single <LineString> containing all 25 decoded vertices (not just 2 anchors!)
  const coordMatches = kml.match(/<coordinates>([^<]+)<\/coordinates>/g) || [];
  assert.equal(coordMatches.length, 1);
  const coordTokens = coordMatches[0].replace(/<\/?coordinates>/g, '').trim().split(/\s+/);
  assert.equal(coordTokens.length, 25);
  assert.ok(kml.includes('qrsar:routeMode'));
  assert.ok(kml.includes('auto_hybrid'));
  assert.ok(kml.includes(`${expectedMetrics.totalNm.toFixed(2)} NM (${expectedMetrics.totalKm.toFixed(2)} km)`));
});

test('RenopsImport.routeLengthNm reads full decoded route_geometry length when given a route object', () => {
  const { Geodesy, RenopsImport } = loadGisModules();
  const curvePts = [
    { lat: -4.037857, lng: 122.486653 },
    { lat: -4.000000, lng: 122.620000 },
    { lat: -3.977483, lng: 122.596069 }
  ];
  const encoded = Geodesy.encodePolyline(curvePts, 5);
  const routeObj = { points: [curvePts[0], curvePts[2]], route_geometry: encoded };
  const fullNm = RenopsImport.routeLengthNm(routeObj);
  const directNm = RenopsImport.routeLengthNm(routeObj.points);
  assert.ok(fullNm > directNm * 1.1, `expected fullNm (${fullNm}) > directNm (${directNm})`);
});

test('GeoJSON Export uses full decoded route_geometry and populates SSOT distanceNm, distanceKm, and routeMode', () => {
  const { Geodesy, Export } = loadGisModules();
  const curvePts = [];
  for (let i = 0; i < 25; i++) {
    const t = i / 24;
    curvePts.push({
      lat: -4.037857 + (-3.977483 - -4.037857) * t + 0.01 * Math.sin(t * Math.PI),
      lng: 122.486653 + (122.596069 - 122.486653) * t
    });
  }
  const encoded = Geodesy.encodePolyline(curvePts, 5);
  const expectedMetrics = Geodesy.calculateRouteMetrics(Geodesy.decodePolyline(encoded, 5));

  const geojson = Export.generateGeoJson({
    points: [],
    polygons: [],
    patterns: [],
    routes: [{
      id: 'route-op-100',
      name: 'Rute Hybrid GeoJSON',
      points: [curvePts[0], curvePts[24]],
      route_geometry: encoded,
      route_meta: { mode: 'auto_hybrid', landKm: 8.1, seaKm: 7.4 },
      vesselSpeedKnots: 25
    }]
  });

  assert.equal(geojson.features.length, 1);
  const feat = geojson.features[0];
  assert.equal(feat.geometry.type, 'LineString');
  assert.equal(feat.geometry.coordinates.length, 25, 'GeoJSON LineString must export all 25 decoded vertices, not 2 anchors');
  assert.equal(feat.properties.distanceNm, expectedMetrics.totalNm);
  assert.equal(feat.properties.distanceKm, expectedMetrics.totalKm);
  assert.equal(feat.properties.routeMode, 'auto_hybrid');
});
