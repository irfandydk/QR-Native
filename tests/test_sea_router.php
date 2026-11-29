<?php
/**
 * QR-SAR - Local Sulawesi Tenggara Maritime A* + Supercover LOS Router Test Suite
 * Verifies Task 3: binary sea mask loading, land/sea detection, island avoidance,
 * zero land-cell crossings, performance budget, and out-of-bounds fallback.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/app.php';

$passed = 0;
$failed = 0;

function assertSea(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== SULTRA SEA ROUTER TEST SUITE ===\n";

if (!class_exists('SeaRouterService')) {
    echo "  [FAIL] Class SeaRouterService not found\n";
    exit(1);
}

// 1. Land vs Sea classification checks
assertSea(SeaRouterService::isInBounds(-4.037857, 122.486653), 'Kantor SAR Kendari is inside Sultra bounds');
assertSea(!SeaRouterService::isInBounds(-6.0, 107.0), 'Jakarta/Java Sea is outside Sultra bounds');

assertSea(!SeaRouterService::isSea(-4.037857, 122.486653), 'Kantor SAR Kendari is LAND');
assertSea(!SeaRouterService::isSea(-4.110000, 123.100000), 'Pulau Wawonii interior is LAND');
assertSea(!SeaRouterService::isSea(-4.950000, 122.550000), 'Pulau Muna interior is LAND');
assertSea(!SeaRouterService::isSea(-5.250000, 122.900000), 'Pulau Buton interior is LAND');

assertSea(SeaRouterService::isSea(-3.975000, 122.615000), 'Teluk Kendari Luar / Alur Pelayaran is SEA');
assertSea(SeaRouterService::isSea(-4.650000, 122.380000), 'Selat Tiworo is SEA');
assertSea(SeaRouterService::isSea(-5.450000, 122.580000), 'Selat Buton is SEA');
assertSea(SeaRouterService::isSea(-4.150000, 121.450000), 'Teluk Bone (Kolaka) is SEA');
assertSea(SeaRouterService::isSea(-5.320000, 123.420000), 'Perairan Wakatobi is SEA');

// Helper: verify NO interior segment crosses a LAND cell (sampling every ~150m)
$assertNoLandCrossing = static function (array $points, string $routeName): void {
    $landHits = 0;
    $n = count($points);
    for ($i = 0; $i < $n - 1; $i++) {
        $lat1 = (float)$points[$i]['lat'];
        $lng1 = (float)$points[$i]['lng'];
        $lat2 = (float)$points[$i + 1]['lat'];
        $lng2 = (float)$points[$i + 1]['lng'];
        $distKm = GeoHelper::calculateDistanceHaversine($lat1, $lng1, $lat2, $lng2)['kmRaw'];
        $steps = max(4, (int)ceil($distKm / 0.15));
        // Skip very first/last 500m where route attaches to coastal Dermaga/Pos SAR anchor
        for ($s = 1; $s < $steps; $s++) {
            $t = $s / $steps;
            $lat = $lat1 + ($lat2 - $lat1) * $t;
            $lng = $lng1 + ($lng2 - $lng1) * $t;
            // Ignore first/last 1.0 km around coastal pier anchor
            $dStart = GeoHelper::calculateDistanceHaversine($points[0]['lat'], $points[0]['lng'], $lat, $lng)['kmRaw'];
            $dEnd = GeoHelper::calculateDistanceHaversine($points[$n - 1]['lat'], $points[$n - 1]['lng'], $lat, $lng)['kmRaw'];
            if ($dStart < 1.0 || $dEnd < 1.0) {
                continue;
            }
            if (!SeaRouterService::isSea($lat, $lng)) {
                $landHits++;
            }
        }
    }
    assertSea($landHits === 0, "{$routeName}: 0 land-cell crossings along smoothed sea segments", "landHits={$landHits}");
};

// 2. Dermaga Utama Kendari -> Timur Pulau Wawonii (must go AROUND Wawonii, not straight across it!)
$rWawonii = SeaRouterService::route(-3.977483, 122.596069, -4.100000, 123.300000);
assertSea($rWawonii['success'] === true && $rWawonii['degraded'] === false, 'Dermaga Kendari -> Timur Wawonii succeeds without degradation', 'warning=' . ($rWawonii['warning'] ?? 'none'));
assertSea(count($rWawonii['points']) >= 3 && count($rWawonii['points']) < 40, 'Wawonii route is compactly smoothed (3..39 points)', 'pts=' . count($rWawonii['points']));
$directWawonii = GeoHelper::calculateDistanceHaversine(-3.977483, 122.596069, -4.100000, 123.300000)['kmRaw'];
$seaWawonii = GeoHelper::calculateRouteMetrics($rWawonii['points'])['totalKmRaw'];
assertSea($seaWawonii > $directWawonii * 1.03, 'Wawonii sea route detours around island (longer than straight line through land)', "sea={$seaWawonii} direct={$directWawonii}");
assertSea($rWawonii['elapsedMs'] < 250.0, 'Wawonii sea route executes fast (< 250ms)', "elapsedMs={$rWawonii['elapsedMs']}");
$assertNoLandCrossing($rWawonii['points'], 'Dermaga Kendari -> Timur Wawonii');

// 3. Dermaga Utama Kendari -> Perairan Baubau / Selat Buton
$rBaubau = SeaRouterService::route(-3.977483, 122.596069, -5.470000, 122.580000);
assertSea($rBaubau['success'] === true && $rBaubau['degraded'] === false, 'Dermaga Kendari -> Selat Buton (Baubau) succeeds', 'warning=' . ($rBaubau['warning'] ?? 'none'));
assertSea($rBaubau['elapsedMs'] < 400.0, 'Kendari -> Baubau executes under 400ms', "elapsedMs={$rBaubau['elapsedMs']}");
$assertNoLandCrossing($rBaubau['points'], 'Dermaga Kendari -> Selat Buton');

// 4. Dermaga Utama Kendari -> Perairan Wakatobi (Laut Wangi-Wangi)
$rWakatobi = SeaRouterService::route(-3.977483, 122.596069, -5.320000, 123.420000);
assertSea($rWakatobi['success'] === true && $rWakatobi['degraded'] === false, 'Dermaga Kendari -> Perairan Wakatobi succeeds', 'warning=' . ($rWakatobi['warning'] ?? 'none'));
assertSea($rWakatobi['elapsedMs'] < 400.0, 'Kendari -> Wakatobi executes under 400ms', "elapsedMs={$rWakatobi['elapsedMs']}");
$assertNoLandCrossing($rWakatobi['points'], 'Dermaga Kendari -> Wakatobi');

// 5. Pos SAR Kolaka -> Teluk Bone
$rKolaka = SeaRouterService::route(-4.065494, 121.608327, -4.350000, 121.300000);
assertSea($rKolaka['success'] === true && $rKolaka['degraded'] === false, 'Pos SAR Kolaka -> Teluk Bone succeeds', 'warning=' . ($rKolaka['warning'] ?? 'none'));
$assertNoLandCrossing($rKolaka['points'], 'Pos SAR Kolaka -> Teluk Bone');

// 5b. Long cross-peninsula Sultra maritime route: Dermaga Kendari -> Pos SAR Kolaka (must NOT hit MAX_NODES and cut across mainland!)
$rKendariKolaka = SeaRouterService::route(-3.977483, 122.596069, -4.065494, 121.608327);
assertSea(
    $rKendariKolaka['success'] === true && $rKendariKolaka['degraded'] === false,
    'Cross-peninsula Dermaga Kendari -> Pos SAR Kolaka routes by sea without MAX_NODES degradation',
    'warning=' . ($rKendariKolaka['warning'] ?? 'none') . ' nodes=' . ($rKendariKolaka['nodesExpanded'] ?? '?')
);
$assertNoLandCrossing($rKendariKolaka['points'], 'Dermaga Kendari -> Pos SAR Kolaka');

// 6. Review Focus #4: Out-of-bounds graceful fallback (no exception)
$rOob = SeaRouterService::route(-6.0, 107.0, -5.5, 108.0);
assertSea($rOob['success'] === true && $rOob['degraded'] === true && !empty($rOob['warning']), 'out-of-bounds sea route degrades gracefully to straight line with warning');
assertSea(count($rOob['points']) === 2, 'out-of-bounds fallback returns 2-point straight line');

// 7. Identical start & end returns 0 km cleanly
$rSame = SeaRouterService::route(-3.978, 122.608, -3.978, 122.608);
assertSea($rSame['success'] === true && count($rSame['points']) === 2 && GeoHelper::calculateRouteMetrics($rSame['points'])['totalKm'] === 0.0, 'identical coordinates return 0 km cleanly');

// 8. Coastal transition finder from inland Kendari toward sea LKP
$coast = SeaRouterService::findNearestLandCoastPoint(-4.037857, 122.486653, -4.460000, 122.480000, 50.0);
assertSea($coast !== null && isset($coast['lat'], $coast['lng'], $coast['seaLat'], $coast['seaLng']), 'findNearestLandCoastPoint locates navigable coastal launch point');

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
