<?php
/**
 * QR-SAR - Geodesy SSOT Unit Test Suite
 * Verifies WGS84 Haversine raw-sum accuracy, exact IHO 1.852 km/NM factor,
 * Start->End bearing normalization (360->0), polyline encode/decode, and RDP simplification.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../helpers/GeoHelper.php';

$passed = 0;
$failed = 0;

function assertEq(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== GEODESY SSOT PHP TEST SUITE ===\n";

// 1. Constants
assertEq(defined('GeoHelper::EARTH_RADIUS_KM') && abs(GeoHelper::EARTH_RADIUS_KM - 6371.0088) < 1e-9, 'EARTH_RADIUS_KM === 6371.0088');
assertEq(defined('GeoHelper::KM_PER_NM') && abs(GeoHelper::KM_PER_NM - 1.852) < 1e-12, 'KM_PER_NM === 1.852');

// 2. Dense 100-segment route (~8.71 km total, ~87m per segment): no per-leg rounding drift
$densePoints = [];
$startLat = -4.037857;
$startLng = 122.486653;
$endLat = -3.980000;
$endLng = 122.540000;
for ($i = 0; $i <= 100; $i++) {
    $t = $i / 100.0;
    // Slight smooth S-curve so polyline length is ~8.71 km
    $densePoints[] = [
        'lat' => $startLat + ($endLat - $startLat) * $t + 0.002 * sin($t * M_PI * 2),
        'lng' => $startLng + ($endLng - $startLng) * $t,
    ];
}

$metrics = GeoHelper::calculateRouteMetrics($densePoints);
$perLegRoundedSum = 0.0;
$rawSumCheck = 0.0;
for ($i = 0; $i < count($densePoints) - 1; $i++) {
    $seg = GeoHelper::calculateDistanceHaversine(
        $densePoints[$i]['lat'],
        $densePoints[$i]['lng'],
        $densePoints[$i + 1]['lat'],
        $densePoints[$i + 1]['lng']
    );
    $perLegRoundedSum += $seg['km'];
    $rawSumCheck += $seg['kmRaw'];
}

assertEq(isset($metrics['totalKmRaw'], $metrics['totalNmRaw'], $metrics['totalKm'], $metrics['totalNm']), 'calculateRouteMetrics returns raw and rounded km/nm');
assertEq(abs($metrics['totalKmRaw'] - $rawSumCheck) < 1e-9, 'totalKmRaw equals exact unrounded segment sum', "got={$metrics['totalKmRaw']} expected={$rawSumCheck}");
assertEq(abs(($metrics['totalKmRaw'] / $metrics['totalNmRaw']) - 1.852) < 1e-12, 'exact IHO ratio totalKmRaw / totalNmRaw === 1.852');
assertEq(abs($metrics['totalKm'] - round($rawSumCheck, 2)) < 1e-9, 'totalKm rounds once at end (avoids per-leg rounding drift)', "totalKm={$metrics['totalKm']} perLegRounded={$perLegRoundedSum}");
assertEq(abs($perLegRoundedSum - $metrics['totalKmRaw']) > 0.05, 'dense 100-segment route demonstrably proves per-leg rounding causes >0.05 km drift', "drift=" . abs($perLegRoundedSum - $metrics['totalKmRaw']));

// 3. Zig-zag 5-point route bearing must equal direct Start -> End bearing (NOT last leg)
$zigzag = [
    ['lat' => -4.037857, 'lng' => 122.486653], // A
    ['lat' => -4.010000, 'lng' => 122.520000], // WP1
    ['lat' => -4.020000, 'lng' => 122.580000], // WP2
    ['lat' => -3.950000, 'lng' => 122.590000], // WP3 (north of B)
    ['lat' => -3.977483, 'lng' => 122.596069], // B (south-east of WP3, but NE of A!)
];
$zigMetrics = GeoHelper::calculateRouteMetrics($zigzag);
$directAB = GeoHelper::calculateDistanceHaversine($zigzag[0]['lat'], $zigzag[0]['lng'], $zigzag[4]['lat'], $zigzag[4]['lng']);
$lastLeg = GeoHelper::calculateDistanceHaversine($zigzag[3]['lat'], $zigzag[3]['lng'], $zigzag[4]['lat'], $zigzag[4]['lng']);
assertEq($zigMetrics['bearing'] === $directAB['bearing'], 'zig-zag route bearing matches direct A->B', "got={$zigMetrics['bearing']} direct={$directAB['bearing']} lastLeg={$lastLeg['bearing']}");
assertEq($zigMetrics['bearing'] !== $lastLeg['bearing'], 'zig-zag route bearing differs from last leg bearing');

// 4. Review Focus #2: Bearing near True North (359.6..360.0) normalizes to 0 (Utara), never 360
$northWrap = GeoHelper::calculateDistanceHaversine(-4.0, 122.5, -3.0, 122.499999);
assertEq($northWrap['bearing'] === 0 && $northWrap['headingName'] === 'Utara', 'bearing near 360 normalizes to 0 (Utara)', "got={$northWrap['bearing']} ({$northWrap['headingName']})");

// 5. Polyline encode/decode roundtrip (precision 5 & 6) + corrupt input safety
$samplePts = [
    ['lat' => -4.037857, 'lng' => 122.486653],
    ['lat' => -3.977483, 'lng' => 122.596069],
    ['lat' => -4.102345, 'lng' => 123.154321],
    ['lat' => 0.123450,  'lng' => -73.985660],
];
$enc5 = GeoHelper::encodePolyline($samplePts, 5);
$dec5 = GeoHelper::decodePolyline($enc5, 5);
assertEq(count($dec5) === count($samplePts), 'decodePolyline restores exact point count');
$maxErr = 0.0;
foreach ($samplePts as $idx => $p) {
    $maxErr = max($maxErr, abs($dec5[$idx]['lat'] - $p['lat']), abs($dec5[$idx]['lng'] - $p['lng']));
}
assertEq($maxErr < 0.00001, 'precision-5 roundtrip error < 0.00001 deg', "maxErr={$maxErr}");
assertEq(GeoHelper::decodePolyline('') === [], 'empty polyline returns empty array');
assertEq(GeoHelper::decodePolyline('~~~') === [], 'truncated/corrupt polyline returns empty array safely');

// 6. RDP simplification reduces collinear vertices while keeping exact start, bend & end
$collinear = [];
for ($i = 0; $i <= 25; $i++) {
    $t = $i / 25.0;
    $collinear[] = ['lat' => -4.0 + $t * 0.06, 'lng' => 122.5 + $t * 0.05];
}
for ($i = 1; $i <= 25; $i++) {
    $t = $i / 25.0;
    $collinear[] = ['lat' => -3.94 + $t * 0.04, 'lng' => 122.55 + $t * 0.05];
}
$simplified = GeoHelper::simplifyPolyline($collinear, 0.0001);
assertEq(count($simplified) === 3, 'simplifyPolyline keeps start, bend, and end (3 points from 51)', 'count=' . count($simplified));
assertEq($simplified[0]['lat'] === $collinear[0]['lat'] && $simplified[count($simplified) - 1]['lng'] === $collinear[50]['lng'], 'simplifyPolyline preserves exact start and end coordinates');

// 7. Hybrid breakdown & duration formatting SSOT (exact arithmetic total = landEta + seaEta, default 20kt / 50kmh)
$hasHybridHelper = method_exists('GeoHelper', 'calculateHybridBreakdown') && method_exists('GeoHelper', 'formatDurationIndo');
assertEq($hasHybridHelper, 'GeoHelper exposes calculateHybridBreakdown() and formatDurationIndo()');
if ($hasHybridHelper) {
    assertEq(GeoHelper::formatDurationIndo(0) === '0 Menit', 'formatDurationIndo(0) === 0 Menit');
    assertEq(GeoHelper::formatDurationIndo(45) === '45 Menit', 'formatDurationIndo(45) === 45 Menit');
    assertEq(GeoHelper::formatDurationIndo(60) === '1 Jam', 'formatDurationIndo(60) === 1 Jam');
    assertEq(GeoHelper::formatDurationIndo(120) === '2 Jam', 'formatDurationIndo(120) === 2 Jam');
    assertEq(GeoHelper::formatDurationIndo(135) === '2 Jam 15 Menit', 'formatDurationIndo(135) === 2 Jam 15 Menit');

    // User exact scenario: 30 km @ 30 km/jam (1 Jam) + 15 NM (27.78 km) @ 15 Knot (1 Jam) => 57.78 KM / 31.20 NM, Total 2 Jam
    $bd = GeoHelper::calculateHybridBreakdown([
        'mode' => 'auto_hybrid',
        'landKm' => 30.0,
        'seaKm' => 15.0 * 1.852,
        'landSpeedKmh' => 30.0,
        'seaSpeedKnots' => 15.0,
    ]);
    assertEq(
        is_array($bd) &&
        abs($bd['landKm'] - 30.0) < 0.001 &&
        abs($bd['seaNm'] - 15.0) < 0.001 &&
        abs($bd['totalKm'] - 57.78) < 0.001 &&
        abs($bd['totalNm'] - 31.20) < 0.001 &&
        $bd['landEtaMins'] === 60 &&
        $bd['seaEtaMins'] === 60 &&
        $bd['totalEtaMins'] === 120 &&
        $bd['landEtaStr'] === '1 Jam' &&
        $bd['seaEtaStr'] === '1 Jam' &&
        $bd['totalEtaStr'] === '2 Jam',
        'calculateHybridBreakdown matches 30 km @ 30 km/j + 15 NM @ 15 kt => 57.78 KM (31.20 NM), Total 2 Jam',
        json_encode($bd)
    );

    // Review Focus #1: Zero off-by-1 rounding drift (28.6m -> 29m, 30.7m -> 31m => total must be 60m = 1 Jam, not 59m)
    $bdRound = GeoHelper::calculateHybridBreakdown([
        'mode' => 'auto_hybrid',
        'landKm' => (28.6 / 60.0) * 50.0,
        'seaKm' => (30.7 / 60.0) * 20.0 * 1.852,
    ]);
    assertEq(
        is_array($bdRound) &&
        $bdRound['landSpeedKmh'] === 50.0 &&
        $bdRound['seaSpeedKnots'] === 20.0 &&
        $bdRound['landEtaMins'] === 29 &&
        $bdRound['seaEtaMins'] === 31 &&
        $bdRound['totalEtaMins'] === 60 &&
        $bdRound['totalEtaStr'] === '1 Jam',
        'Hybrid breakdown defaults to 20 Knot / 50 Km/j and sums rounded leg minutes cleanly (29 + 31 = 60 = 1 Jam)',
        json_encode($bdRound)
    );

    assertEq(GeoHelper::calculateHybridBreakdown(['mode' => 'auto_land', 'landKm' => 10.0]) === null, 'Non-hybrid mode returns null from calculateHybridBreakdown');
}

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
