<?php
/**
 * QR-SAR - Form Laporan Awal Auto-Route Hybrid UI & 2-Decimal Consistency Test Suite
 * Verifies Task 5: footer geodesy load, 3-way routing mode UI, hybrid land-speed input,
 * hidden geometry/meta fields, AbortController + sequence guard, manual jarak dirty flag,
 * 2-decimal precision, and end-to-end OperasiModel create/update compact GIS sync.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../models/OperasiModel.php';
require_once __DIR__ . '/../models/GisModel.php';
require_once __DIR__ . '/../helpers/GeoHelper.php';

$passed = 0;
$failed = 0;

function assertUi(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== LAPORAN AWAL AUTO-ROUTE UI & E2E TEST SUITE ===\n";

$footerSrc = (string)file_get_contents(dirname(__DIR__) . '/views/layout/footer.php');
$formSrc = (string)file_get_contents(dirname(__DIR__) . '/views/operasi/form.php');
$jsSrc = (string)file_get_contents(dirname(__DIR__) . '/assets/js/pages/operasi_form.js');

// 1. Footer loads geodesy.js on operasi_form
assertUi(
    str_contains($footerSrc, "assets/js/gis/geodesy.js") &&
    (str_contains($footerSrc, "=== 'operasi_form'") && str_contains($footerSrc, '$requiresGeodesy')),
    'views/layout/footer.php loads assets/js/gis/geodesy.js on operasi_form'
);

// 2. views/operasi/form.php UI elements & hidden fields
assertUi(str_contains($formSrc, 'id="btn-mode-auto"'), 'form.php has inline Jalur Otomatis button (#btn-mode-auto)');
assertUi(str_contains($formSrc, 'id="map-modal-btn-mode-auto"'), 'form.php has modal Jalur Otomatis button (#map-modal-btn-mode-auto)');
assertUi(str_contains($formSrc, 'id="auto-route-controls"'), 'form.php has auto-route controls container (#auto-route-controls)');
assertUi(str_contains($formSrc, 'id="auto-route-profile"'), 'form.php has profile override selector (#auto-route-profile)');
assertUi(str_contains($formSrc, 'id="auto-route-transition"'), 'form.php has transition/Dermaga selector (#auto-route-transition)');
assertUi(str_contains($formSrc, 'id="btn-recalc-auto-route"'), 'form.php has Recalculate button (#btn-recalc-auto-route)');
assertUi(str_contains($formSrc, 'id="auto-route-warning-banner"'), 'form.php has accessible warning banner (#auto-route-warning-banner)');
assertUi(str_contains($formSrc, 'id="hybrid-land-speed-wrap"') && str_contains($formSrc, 'id="input_land_speed_kmh"'), 'form.php has conditional hybrid land speed input (#input_land_speed_kmh)');
assertUi(str_contains($formSrc, 'id="hybrid-metrics-breakdown"') && str_contains($formSrc, 'id="map-modal-hybrid-breakdown"'), 'form.php has Hybrid per-mode breakdown containers (#hybrid-metrics-breakdown & #map-modal-hybrid-breakdown)');
assertUi(str_contains($formSrc, 'id="label_vessel_speed"'), 'form.php has dynamic speed label (#label_vessel_speed)');
assertUi(
    str_contains($formSrc, "vesselSpeedKnots'] ?? '20'") &&
    str_contains($formSrc, "landSpeedKmh'] ?? '50'") &&
    str_contains($jsSrc, 'vesselSpeedKnots: 20.0') &&
    str_contains($jsSrc, 'landSpeedKmh: 50.0'),
    'Form Laporan Awal defaults sea speed to 20 Knot and land speed to 50 Km/jam'
);
assertUi(str_contains($formSrc, 'name="route_geometry"') && str_contains($formSrc, 'id="route_geometry"'), 'form.php includes hidden input route_geometry');
assertUi(str_contains($formSrc, 'name="route_meta_json"') && str_contains($formSrc, 'id="route_meta_json"'), 'form.php includes hidden input route_meta_json');
assertUi(str_contains($formSrc, 'data-name="<?= e($name) ?>"'), 'form.php origin_base_select exposes clean data-name without DMS coordinates');
assertUi(str_contains($formSrc, 'aria-pressed='), 'route mode toggle buttons expose aria-pressed accessibility state');

// 3. operasi_form.js SSOT geodesy, 2-decimal precision, AbortController + seq + manual dirty tracking
assertUi(str_contains($jsSrc, 'QrSarGis.Geodesy') && str_contains($jsSrc, 'calculateRouteMetrics'), 'operasi_form.js delegates route metrics to QrSarGis.Geodesy');
assertUi(
    str_contains($jsSrc, '${totalNm.toFixed(2)} NM') &&
    str_contains($jsSrc, '(${totalKm.toFixed(2)} KM)') &&
    !str_contains($jsSrc, '${totalNm.toFixed(1)} NM') &&
    !str_contains($jsSrc, '(${totalKm.toFixed(1)} KM)'),
    'operasi_form.js formats tactical distances uniformly to 2 decimal places (no .toFixed(1) truncation)'
);
assertUi(str_contains($jsSrc, 'new AbortController') && str_contains($jsSrc, 'autoRouteRequestSeq'), 'operasi_form.js uses AbortController + sequence counter to drop stale async responses (Review Focus #5)');
assertUi(str_contains($jsSrc, 'jarakManuallyEdited'), 'operasi_form.js tracks manual distance edits to avoid clobbering user input (Review Focus #5)');
assertUi(str_contains($jsSrc, '/api/gis/auto-route'), 'operasi_form.js calls POST /api/gis/auto-route');
assertUi(str_contains($jsSrc, 'autoRouteInFlightPromise'), 'operasi_form.js guards form submission while auto-route fetch is in-flight');

// 4. End-to-end OperasiModel create & update with compact auto-route geometry
$curvePts = [];
for ($i = 0; $i < 90; $i++) {
    $t = $i / 89.0;
    $curvePts[] = [
        'lat' => -4.037857 + (-4.460000 - (-4.037857)) * $t + 0.02 * sin($t * M_PI),
        'lng' => 122.486653 + (122.480000 - 122.486653) * $t + 0.05 * sin($t * M_PI),
    ];
}
$encoded = GeoHelper::encodePolyline($curvePts, 5);
$expectedMetrics = GeoHelper::calculateRouteMetrics(GeoHelper::decodePolyline($encoded, 5));
$anchors = [
    ['lat' => $curvePts[0]['lat'], 'lng' => $curvePts[0]['lng'], 'label' => 'Kantor SAR Kendari'],
    ['lat' => -3.977483, 'lng' => 122.596069, 'label' => 'Dermaga Utama Basarnas Kawasan Timur'],
    ['lat' => $curvePts[89]['lat'], 'lng' => $curvePts[89]['lng'], 'label' => 'LKP'],
];
$meta = [
    'mode' => 'auto_hybrid',
    'landKm' => 14.23,
    'seaKm' => round($expectedMetrics['totalKmRaw'] - 14.23, 2),
    'landSpeedKmh' => 50,
    'seaSpeedKnots' => 20,
    'splitIndex' => 30,
];
$expectedHybridBd = GeoHelper::calculateHybridBreakdown($meta);

$createdId = 0;
try {
    $createdId = OperasiModel::create([
        'nama_operasi' => 'Uji E2E Laporan Awal Auto-Route Hybrid',
        'nama_pelapor' => 'Bpk. Penguji',
        'hubungan_pelapor' => 'Saksi',
        'no_telp_pelapor' => '081200000001',
        'waktu_kejadian' => date('Y-m-d H:i:s'),
        'waktu_lapor' => date('Y-m-d H:i:s'),
        'waktu_berangkat' => date('Y-m-d H:i:s'),
        'tim_berangkat' => 'Tim Rescue Kansar Kendari',
        'eta_tiba' => date('Y-m-d H:i:s', time() + 3600),
        'lokasi_kejadian' => 'Perairan Torobulu',
        'koordinat' => '04° 27\' 36" S - 122° 28\' 48" E',
        'jarak' => number_format($expectedMetrics['totalKm'], 2, '.', '') . ' KM',
        'radial' => $expectedMetrics['bearing'] . '°',
        'eta_lokasi' => $expectedHybridBd['totalEtaStr'],
        'kronologi' => 'Uji integrasi penyimpanan jalur otomatis hybrid kompak.',
        'jumlah_pob' => 1,
        'lkp_lat' => -4.460000,
        'lkp_lng' => 122.480000,
        'vessel_speed_knots' => 20.0,
        'manual_route_json' => json_encode($anchors),
        'route_geometry' => $encoded,
        'route_meta_json' => json_encode($meta),
    ]);
    assertUi($createdId > 0, "OperasiModel::create succeeded (ID={$createdId})");

    $db = getDB();
    $wpCount = (int)$db->query("SELECT COUNT(*) FROM GisRoutePoint WHERE routeId = 'route-op-{$createdId}'")->fetchColumn();
    $routes = GisModel::getRoutes($createdId, false);
    assertUi($wpCount === 3, 'GisRoutePoint contains strictly 3 anchor rows after OperasiModel::create', "wpCount={$wpCount}");
    assertUi(count($routes) === 1 && ($routes[0]['route_geometry'] ?? '') === $encoded, 'GisRoute persisted full encoded polyline');
    assertUi(abs((float)($routes[0]['totalDistanceKm'] ?? 0) - $expectedMetrics['totalKm']) < 0.001, 'Persisted GisRoute totalDistanceKm matches Laporan Awal 2-decimal KM exactly');

    $savedOp = OperasiModel::getById($createdId);
    $savedWa = (string)($savedOp['full_text_wa'] ?? '');
    assertUi(
        str_contains($savedWa, '14.23 KM (Darat) +') &&
        str_contains($savedWa, 'NM (Laut), Total') &&
        str_contains($savedWa, 'Estimasi waktu tempuh :') &&
        str_contains($savedWa, '(Darat ') &&
        str_contains($savedWa, '+ Laut '),
        'Persisted Operasi.full_text_wa includes Hybrid distance & ETA breakdown'
    );
    assertUi(
        !str_contains($savedWa, 'Knot') && !str_contains($savedWa, 'Km/jam') && !str_contains($savedWa, 'km/jam'),
        'Persisted Operasi.full_text_wa omits speed values per user requirement'
    );
} finally {
    if ($createdId > 0) {
        OperasiModel::delete($createdId);
    }
}

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
