<?php
/**
 * QR-SAR - AutoRouteService & /api/gis/auto-route Test Suite
 * Verifies Task 4: OSRM primary, Valhalla fallback, offline degraded fallback,
 * auto_land, auto_sea, auto_hybrid (Opsi A default Dermaga & coastal_near_lkp),
 * island 3-segment straight connector, explicit override handling, disk cache, and Review Focus #4.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../helpers/GeoHelper.php';

$passed = 0;
$failed = 0;

function assertAuto(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== AUTO ROUTE SERVICE TEST SUITE ===\n";

if (!class_exists('AutoRouteService')) {
    echo "  [FAIL] Class AutoRouteService not found\n";
    exit(1);
}

// Isolate test disk cache in /tmp so unit tests NEVER poison production storage/cache/routes/
$prodCacheDir = (defined('STORAGE_DIR') ? STORAGE_DIR : (dirname(__DIR__) . '/storage')) . '/cache/routes';
$tmpCacheDir = sys_get_temp_dir() . '/qrsar_test_route_cache_' . getmypid();
if (is_dir($tmpCacheDir)) {
    foreach (glob($tmpCacheDir . '/*.json') ?: [] as $f) {
        @unlink($f);
    }
}
$hasCacheOverride = method_exists('AutoRouteService', 'setCacheDirOverride');
assertAuto($hasCacheOverride, 'AutoRouteService exposes setCacheDirOverride() for isolated test caching');
if ($hasCacheOverride) {
    AutoRouteService::setCacheDirOverride($tmpCacheDir);
}

register_shutdown_function(static function () use ($tmpCacheDir, $hasCacheOverride): void {
    if ($hasCacheOverride) {
        AutoRouteService::setCacheDirOverride(null);
    }
    if (is_dir($tmpCacheDir)) {
        foreach (glob($tmpCacheDir . '/*.json') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpCacheDir);
    }
});

// Helper to synthesize a realistic curved road polyline between two coordinates
$makeMockRoad = static function (float $lat1, float $lng1, float $lat2, float $lng2, int $pts = 120): array {
    $out = [];
    for ($i = 0; $i < $pts; $i++) {
        $t = $i / max(1, $pts - 1);
        $out[] = [
            'lat' => $lat1 + ($lat2 - $lat1) * $t + 0.008 * sin($t * M_PI * 2),
            'lng' => $lng1 + ($lng2 - $lng1) * $t + 0.004 * cos($t * M_PI),
        ];
    }
    $out[0] = ['lat' => $lat1, 'lng' => $lng1];
    $out[$pts - 1] = ['lat' => $lat2, 'lng' => $lng2];
    return $out;
};

// Mock OSRM responder
$makeOsrmResp = static function (array $pts, ?array $snapStart = null, ?array $snapEnd = null): string {
    $s0 = $snapStart ?? $pts[0];
    $s1 = $snapEnd ?? $pts[count($pts) - 1];
    return json_encode([
        'code' => 'Ok',
        'routes' => [[
            'distance' => GeoHelper::calculateRouteMetrics($pts)['totalKmRaw'] * 1000.0,
            'duration' => 1800.0,
            'geometry' => GeoHelper::encodePolyline($pts, 5),
        ]],
        'waypoints' => [
            ['location' => [$s0['lng'], $s0['lat']], 'distance' => 15.0],
            ['location' => [$s1['lng'], $s1['lat']], 'distance' => 20.0],
        ],
    ]);
};

// 1. Land -> Land (Kantor SAR Kendari -> Kota Unaaha) via OSRM
$osrmHits = 0;
$unaahaRoad = $makeMockRoad(-4.037857, 122.486653, -3.850000, 122.030000, 120);
$landFetcher = static function (string $url) use (&$osrmHits, $unaahaRoad, $makeOsrmResp): ?string {
    $osrmHits++;
    if (str_contains($url, 'router.project-osrm.org')) {
        return $makeOsrmResp($unaahaRoad);
    }
    return null;
};

$rLand = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -3.850000, 'lng' => 122.030000, 'name' => 'LKP Unaaha'],
    'preference' => 'auto',
], $landFetcher);

assertAuto($rLand['success'] === true && $rLand['mode'] === 'auto_land', 'Land->Land detects auto_land', 'mode=' . ($rLand['mode'] ?? 'null'));
assertAuto(count($rLand['anchors'] ?? []) === 2, 'auto_land returns strictly 2 anchors');
assertAuto($rLand['degraded'] === false && $rLand['provider'] === 'osrm', 'auto_land uses OSRM without degradation');
$decodedLand = GeoHelper::decodePolyline((string)$rLand['encoded_polyline'], 5);
$recalcLand = GeoHelper::calculateRouteMetrics($decodedLand);
assertAuto(count($decodedLand) < 120 && count($decodedLand) >= 4, 'RDP simplifies 120-pt road geometry compactly', 'pts=' . count($decodedLand));
assertAuto(abs((float)$rLand['metrics']['total_km'] - $recalcLand['totalKm']) < 0.001, 'metrics.total_km matches decoded polyline SSOT exactly');

// 10. Disk Cache verification: second call with identical coords makes 0 additional HTTP calls
$hitsBefore = $osrmHits;
$rLandCached = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari'],
    'destination' => ['lat' => -3.850000, 'lng' => 122.030000, 'name' => 'LKP Unaaha'],
    'preference' => 'auto',
], $landFetcher);
assertAuto($osrmHits === $hitsBefore, 'second identical land query hits disk cache (0 extra HTTP calls)', "before={$hitsBefore} after={$osrmHits}");
assertAuto($rLandCached['encoded_polyline'] === $rLand['encoded_polyline'], 'cached response returns identical polyline');

// 2. Valhalla fallback when OSRM fails
$valRoad = $makeMockRoad(-4.037857, 122.486653, -3.990000, 122.515000, 40);
$valFetcher = static function (string $url, string $method = 'GET') use ($valRoad): ?string {
    if (str_contains($url, 'valhalla1.openstreetmap.de')) {
        return json_encode([
            'trip' => [
                'legs' => [[
                    'shape' => GeoHelper::encodePolyline($valRoad, 6),
                    'summary' => ['length' => 7.5],
                ]],
            ],
        ]);
    }
    return null;
};
$rVal = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari'],
    'destination' => ['lat' => -3.990000, 'lng' => 122.515000, 'name' => 'LKP Kota Kendari'],
    'preference' => 'auto',
], $valFetcher);
assertAuto($rVal['mode'] === 'auto_land' && $rVal['provider'] === 'valhalla' && $rVal['degraded'] === false, 'Valhalla fallback succeeds with precision-6 decode', 'provider=' . ($rVal['provider'] ?? 'null'));

// 3. Offline fallback when BOTH OSRM & Valhalla fail
$offlineFetcher = static fn(string $url): ?string => null;
$rOffline = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari'],
    'destination' => ['lat' => -3.920000, 'lng' => 122.420000, 'name' => 'LKP Darat Offline'],
    'preference' => 'auto',
], $offlineFetcher);
assertAuto($rOffline['success'] === true && $rOffline['degraded'] === true && !empty($rOffline['warning']), 'offline land fallback degrades safely with warning');

// 4. Sea -> Sea (Dermaga Utama Kendari -> Perairan Luar Teluk Kendari): 0 HTTP calls
$seaHttpCalls = 0;
$seaFetcher = static function (string $url) use (&$seaHttpCalls): ?string {
    $seaHttpCalls++;
    return null;
};
$rSea = AutoRouteService::calculate([
    'origin' => ['lat' => -3.977483, 'lng' => 122.596069, 'name' => 'Dermaga Utama Basarnas Kawasan Timur', 'category' => 'Dermaga SAR'],
    'destination' => ['lat' => -4.100000, 'lng' => 123.300000, 'name' => 'LKP Timur Wawonii'],
    'preference' => 'auto',
], $seaFetcher);
assertAuto($rSea['mode'] === 'auto_sea' && $rSea['degraded'] === false, 'Dermaga SAR -> Sea LKP produces auto_sea', 'mode=' . ($rSea['mode'] ?? 'null'));
assertAuto(count($rSea['anchors'] ?? []) === 2, 'auto_sea returns strictly 2 anchors');
assertAuto($seaHttpCalls === 0, 'auto_sea makes 0 external HTTP calls (100% local offline)', "calls={$seaHttpCalls}");

// 5. Hybrid Default Opsi A (Kantor SAR Kendari -> LKP Lepas Pantai Torobulu -4.46, 122.48)
$hybridFetcher = static function (string $url) use ($makeMockRoad, $makeOsrmResp): ?string {
    if (preg_match('#driving/([0-9.\-]+),([0-9.\-]+);([0-9.\-]+),([0-9.\-]+)#', $url, $m)) {
        $pts = $makeMockRoad((float)$m[2], (float)$m[1], (float)$m[4], (float)$m[3], 50);
        return $makeOsrmResp($pts);
    }
    return null;
};
$rHybrid = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.460000, 'lng' => 122.480000, 'name' => 'LKP Perairan Torobulu'],
    'preference' => 'auto',
], $hybridFetcher);

assertAuto($rHybrid['mode'] === 'auto_hybrid' && $rHybrid['degraded'] === false, 'Kantor SAR Kendari -> Sea LKP triggers auto_hybrid', 'mode=' . ($rHybrid['mode'] ?? 'null'));
assertAuto(count($rHybrid['anchors'] ?? []) === 3, 'auto_hybrid returns strictly 3 anchors (Origin, Transition, LKP)');
assertAuto(stripos((string)($rHybrid['transition_point']['label'] ?? ''), 'Dermaga') !== false, 'Opsi A default picks Dermaga Utama Basarnas Kawasan Timur', 'trans=' . ($rHybrid['transition_point']['label'] ?? 'none'));
assertAuto(($rHybrid['split_index'] ?? 0) > 0 && count($rHybrid['segments'] ?? []) === 2, 'auto_hybrid has valid split_index and 2 segments [land, sea]');
$hasNearLkpOpt = false;
foreach ($rHybrid['available_transitions'] ?? [] as $tr) {
    if (($tr['id'] ?? '') === 'coastal_near_lkp') {
        $hasNearLkpOpt = true;
    }
}
assertAuto($hasNearLkpOpt, 'available_transitions always includes coastal_near_lkp option');

// 6. Hybrid with transition_point_id = 'coastal_near_lkp' (Rubber Boat via Darat)
$rNearLkp = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.460000, 'lng' => 122.480000, 'name' => 'LKP Perairan Torobulu'],
    'preference' => 'auto',
    'transition_point_id' => 'coastal_near_lkp',
], $hybridFetcher);
assertAuto($rNearLkp['mode'] === 'auto_hybrid' && count($rNearLkp['anchors'] ?? []) === 3, 'coastal_near_lkp produces valid 3-anchor hybrid route');
$landDefaultKm = (float)($rHybrid['segments'][0]['distance_km'] ?? 0);
$landNearKm = (float)($rNearLkp['segments'][0]['distance_km'] ?? 0);
$seaDefaultKm = (float)($rHybrid['segments'][1]['distance_km'] ?? 0);
$seaNearKm = (float)($rNearLkp['segments'][1]['distance_km'] ?? 0);
assertAuto($landNearKm > $landDefaultKm && $seaNearKm < $seaDefaultKm, 'coastal_near_lkp drives farther by land and sails shorter sea leg', "default=({$landDefaultKm}L,{$seaDefaultKm}S) nearLkp=({$landNearKm}L,{$seaNearKm}S)");

// 7. Hybrid Separate Island (Kantor SAR Kendari -> Pulau Wawonii interior -4.11, 123.10; OSRM returns NoRoute directly)
$islandFetcher = static function (string $url) use ($makeMockRoad, $makeOsrmResp): ?string {
    if (preg_match('#driving/([0-9.\-]+),([0-9.\-]+);([0-9.\-]+),([0-9.\-]+)#', $url, $m)) {
        $destLng = (float)$m[3];
        if ($destLng > 122.90) {
            return json_encode(['code' => 'NoRoute', 'routes' => []]);
        }
        $pts = $makeMockRoad((float)$m[2], (float)$m[1], (float)$m[4], (float)$m[3], 40);
        return $makeOsrmResp($pts);
    }
    return null;
};
$rIsland = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.110000, 'lng' => 123.100000, 'name' => 'LKP Pulau Wawonii'],
    'preference' => 'auto',
], $islandFetcher);
assertAuto($rIsland['mode'] === 'auto_hybrid', 'Separate island inland LKP escalates from NoRoute to auto_hybrid', 'mode=' . ($rIsland['mode'] ?? 'null'));
assertAuto(count($rIsland['anchors'] ?? []) === 3, 'Island hybrid still stores strictly 3 anchors in GisRoutePoint');
assertAuto(count($rIsland['segments'] ?? []) === 3 && ($rIsland['segments'][2]['type'] ?? '') === 'land', 'Island hybrid has 3 segments [land, sea, straight land connector]');

// 8. Extreme overrides
$rForceSeaInland = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.460000, 'lng' => 122.480000, 'name' => 'LKP Laut'],
    'preference' => 'sea',
], $hybridFetcher);
assertAuto($rForceSeaInland['mode'] === 'auto_hybrid' && !empty($rForceSeaInland['warning']), 'preference=sea from inland base escalates to auto_hybrid with warning');

$rForceLandSea = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.460000, 'lng' => 122.480000, 'name' => 'LKP Laut'],
    'preference' => 'land',
], $offlineFetcher);
assertAuto($rForceLandSea['degraded'] === true && !empty($rForceLandSea['warning']), 'preference=land to open sea returns degraded warning');

// 9. Review Focus #4: Identical coordinates, invalid coordinates, out-of-bounds
$sameCalls = 0;
$rSame = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari'],
    'destination' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'LKP'],
    'preference' => 'auto',
], static function () use (&$sameCalls) { $sameCalls++; return null; });
assertAuto($rSame['success'] === true && (float)$rSame['metrics']['total_km'] === 0.0 && $sameCalls === 0, 'identical Origin & LKP returns 0 km with 0 HTTP calls');

$threwInvalid = false;
try {
    AutoRouteService::calculate([
        'origin' => ['lat' => 95.0, 'lng' => 122.48],
        'destination' => ['lat' => -4.0, 'lng' => 122.5],
    ], $offlineFetcher);
} catch (InvalidArgumentException $e) {
    $threwInvalid = true;
}
assertAuto($threwInvalid, 'invalid coordinate (lat=95) throws InvalidArgumentException');

$rOob = AutoRouteService::calculate([
    'origin' => ['lat' => -6.0, 'lng' => 107.0, 'name' => 'Jakarta'],
    'destination' => ['lat' => -5.5, 'lng' => 108.0, 'name' => 'Laut Jawa'],
    'preference' => 'sea',
], $offlineFetcher);
assertAuto($rOob['success'] === true && $rOob['degraded'] === true, 'out-of-bounds coordinates degrade gracefully without crashing');

// 11. Verify GisApiController wires /gis/auto-route with auth + session_write_close
$apiSrc = file_get_contents(dirname(__DIR__) . '/api/controllers/GisApiController.php');
assertAuto(str_contains((string)$apiSrc, "'/gis/auto-route'"), 'GisApiController registers /gis/auto-route endpoint');

// 12. Fix A: Mock $httpFetcher without cacheDirOverride MUST NEVER write to production storage/cache/routes/
if ($hasCacheOverride) {
    AutoRouteService::setCacheDirOverride(null);
}
$prodBefore = is_dir($prodCacheDir) ? (glob($prodCacheDir . '/*.json') ?: []) : [];
$mockUniqueRoad = $makeMockRoad(-4.037857, 122.486653, -3.912345, 122.412345, 30);
AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari'],
    'destination' => ['lat' => -3.912345, 'lng' => 122.412345, 'name' => 'LKP Mock Isolation'],
    'preference' => 'land',
], static fn(string $url): ?string => str_contains($url, 'router.project-osrm.org') ? $makeOsrmResp($mockUniqueRoad) : null);
$prodAfter = is_dir($prodCacheDir) ? (glob($prodCacheDir . '/*.json') ?: []) : [];
assertAuto(
    count($prodAfter) === count($prodBefore),
    'Mock $httpFetcher never writes poisoned entries into production storage/cache/routes/',
    'before=' . count($prodBefore) . ' after=' . count($prodAfter)
);
if ($hasCacheOverride) {
    AutoRouteService::setCacheDirOverride($tmpCacheDir);
}

// 13. Fix B: OSRM ferry detection (steps=true) escalates auto -> auto_hybrid & warns on explicit land
$ferryRoadPts = $makeMockRoad(-4.037857, 122.486653, -4.09189, 123.25679, 80);
$makeFerryOsrmResp = static function (array $pts, float $ferryLat, float $ferryLng, string $ferryName): string {
    $s0 = $pts[0];
    $s1 = $pts[count($pts) - 1];
    return json_encode([
        'code' => 'Ok',
        'routes' => [[
            'distance' => GeoHelper::calculateRouteMetrics($pts)['totalKmRaw'] * 1000.0,
            'duration' => 7200.0,
            'geometry' => GeoHelper::encodePolyline($pts, 5),
            'legs' => [[
                'steps' => [
                    ['mode' => 'driving', 'distance' => 20000.0, 'name' => 'Jl. Bypass', 'maneuver' => ['location' => [$s0['lng'], $s0['lat']]]],
                    ['mode' => 'ferry', 'distance' => 47750.0, 'name' => $ferryName, 'maneuver' => ['location' => [$ferryLng, $ferryLat]]],
                    ['mode' => 'driving', 'distance' => 30000.0, 'name' => 'Jl. Poros Wawonii', 'maneuver' => ['location' => [$s1['lng'], $s1['lat']]]],
                ],
            ]],
        ]],
        'waypoints' => [
            ['location' => [$s0['lng'], $s0['lat']], 'distance' => 10.0],
            ['location' => [$s1['lng'], $s1['lat']], 'distance' => 15.0],
        ],
    ]);
};

$ferryAwareFetcher = static function (string $url) use ($makeMockRoad, $makeOsrmResp, $makeFerryOsrmResp, $ferryRoadPts): ?string {
    if (!str_contains($url, 'router.project-osrm.org')) {
        return null;
    }
    if (preg_match('#driving/([0-9.\-]+),([0-9.\-]+);([0-9.\-]+),([0-9.\-]+)#', $url, $m)) {
        $lat1 = (float)$m[2];
        $lng1 = (float)$m[1];
        $lat2 = (float)$m[4];
        $lng2 = (float)$m[3];
        // Route crossing from mainland Kendari (lng < 122.90) to Wawonii (lng > 122.95) uses ferry!
        if ($lng1 < 122.90 && $lng2 > 122.95) {
            return $makeFerryOsrmResp($ferryRoadPts, -3.97266, 122.579249, 'Kendari - Wawonii (Langara)');
        }
        // Route crossing from mainland Kendari to Muna (lat < -4.55) uses Amolengo ferry!
        if ($lat1 > -4.40 && $lat2 < -4.55) {
            $munaPts = $makeMockRoad($lat1, $lng1, $lat2, $lng2, 70);
            return $makeFerryOsrmResp($munaPts, -4.424624, 122.851883, 'Amolengo - Labuan');
        }
        // Pure non-ferry road leg (mainland or intra-island)
        return $makeOsrmResp($makeMockRoad($lat1, $lng1, $lat2, $lng2, 35));
    }
    return null;
};

$rFerryAuto = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.09189, 'lng' => 123.25679, 'name' => 'LKP Wawonii'],
    'preference' => 'auto',
], $ferryAwareFetcher);
assertAuto(
    $rFerryAuto['mode'] === 'auto_hybrid' && count($rFerryAuto['segments'] ?? []) >= 2,
    'OSRM ferry step in preference=auto escalates to auto_hybrid instead of false auto_land',
    'mode=' . ($rFerryAuto['mode'] ?? 'null')
);

$rFerryLandExplicit = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.09189, 'lng' => 123.25679, 'name' => 'LKP Wawonii'],
    'preference' => 'land',
], $ferryAwareFetcher);
assertAuto(
    $rFerryLandExplicit['mode'] === 'auto_land' && stripos((string)($rFerryLandExplicit['warning'] ?? ''), 'feri') !== false,
    'Explicit preference=land flags ferry crossing with clear operational warning',
    'warning=' . ($rFerryLandExplicit['warning'] ?? 'none')
);

// 14. Fix B2: coastal_near_lkp redirects off unreachable island onto mainland ferry entry port (Amolengo)
$rCoastMuna = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.75000, 'lng' => 122.85000, 'name' => 'LKP Perairan Muna Utara'],
    'preference' => 'hybrid',
    'transition_point_id' => 'coastal_near_lkp',
], $ferryAwareFetcher);
$trLat = (float)($rCoastMuna['transition_point']['lat'] ?? 0);
$trLng = (float)($rCoastMuna['transition_point']['lng'] ?? 0);
assertAuto(
    $rCoastMuna['mode'] === 'auto_hybrid' &&
    abs($trLat - (-4.424624)) < 0.01 &&
    abs($trLng - 122.851883) < 0.01 &&
    (float)($rCoastMuna['segments'][1]['distance_km'] ?? 0) > 10.0,
    'coastal_near_lkp re-targets mainland port (Amolengo) when island coast requires ferry, keeping sea leg over water',
    sprintf('tr=(%.5f,%.5f) seaKm=%.2f', $trLat, $trLng, (float)($rCoastMuna['segments'][1]['distance_km'] ?? 0))
);

// 15. Fix C: Hybrid Leg 3 (Darat -> Laut -> Darat) uses real road route when destination-side road exists
$rHybridLeg3Road = AutoRouteService::calculate([
    'origin' => ['lat' => -4.037857, 'lng' => 122.486653, 'name' => 'Kantor SAR Kendari', 'category' => 'Kantor SAR'],
    'destination' => ['lat' => -4.110000, 'lng' => 123.100000, 'name' => 'LKP Pedalaman Wawonii'],
    'preference' => 'hybrid',
], $ferryAwareFetcher);
$leg3Seg = $rHybridLeg3Road['segments'][2] ?? null;
$leg3VertexCount = is_array($leg3Seg) ? (((int)$leg3Seg['end_index'] - (int)$leg3Seg['start_index']) + 1) : 0;
assertAuto(
    $rHybridLeg3Road['mode'] === 'auto_hybrid' &&
    count($rHybridLeg3Road['segments'] ?? []) === 3 &&
    ($leg3Seg['type'] ?? '') === 'land' &&
    $leg3VertexCount > 2,
    'Hybrid Leg 3 follows local road geometry (>2 vertices) when road exists at destination',
    'leg3Vertices=' . $leg3VertexCount
);

// 16. Part A & C: New Dermaga SAR / Pelabuhan in GisPoint auto-appears in getMasterBases()
//     AND coastal Pos SAR (like POS SAR WAKATOBI at 287m from sea) prioritizes official Dermaga SAR (Hybrid) instead of bypassing to auto_sea!
$db = getDB();
$tmpPierId = 'pt-test-dermaga-waka-' . getmypid();
$tmpJettyId = 'pt-test-jetty-wanci-' . getmypid();
try {
    GisModel::savePoint([
        'id' => $tmpPierId,
        'id_operasi' => null,
        'label' => 'Dermaga RIB Wakatobi',
        'category' => 'Dermaga SAR',
        'pointType' => 'custom_upload',
        'lat' => -5.323791,
        'lng' => 123.532385,
        'description' => 'Dermaga RIB Wakatobi',
    ]);
    GisModel::savePoint([
        'id' => $tmpJettyId,
        'id_operasi' => null,
        'label' => 'Tambatan RIB Wanci', // Intentionally has NO 'Dermaga'/'SAR'/'Pos' keyword in label!
        'category' => 'Dermaga SAR',
        'pointType' => 'custom_upload',
        'lat' => -5.318000,
        'lng' => 123.528000,
        'description' => 'Tambatan RIB',
    ]);

    $masterBases = GisModel::getMasterBases();
    $masterIds = array_column($masterBases, 'id');
    assertAuto(
        in_array($tmpPierId, $masterIds, true) && in_array($tmpJettyId, $masterIds, true),
        'GisModel::getMasterBases() includes new Dermaga SAR points even without keyword in label',
        'foundIds=' . implode(',', array_intersect([$tmpPierId, $tmpJettyId], $masterIds))
    );

    // POS SAR WAKATOBI (-5.353917, 123.551500, 287m from sea) -> Perairan Wakatobi (-5.32, 123.42)
    $wakaFetcher = static function (string $url) use ($makeMockRoad, $makeOsrmResp): ?string {
        if (preg_match('#driving/([0-9.\-]+),([0-9.\-]+);([0-9.\-]+),([0-9.\-]+)#', $url, $m)) {
            return $makeOsrmResp($makeMockRoad((float)$m[2], (float)$m[1], (float)$m[4], (float)$m[3], 30));
        }
        return null;
    };
    $rWakaPosAuto = AutoRouteService::calculate([
        'origin' => ['lat' => -5.353917, 'lng' => 123.551500, 'name' => 'POS SAR WAKATOBI', 'category' => 'POS SAR'],
        'destination' => ['lat' => -5.320000, 'lng' => 123.420000, 'name' => 'LKP Perairan Wakatobi'],
        'preference' => 'auto',
    ], $wakaFetcher);
    assertAuto(
        $rWakaPosAuto['mode'] === 'auto_hybrid' &&
        ($rWakaPosAuto['transition_point']['id'] ?? '') === $tmpPierId &&
        ($rWakaPosAuto['transition_point']['label'] ?? '') === 'Dermaga RIB Wakatobi',
        'POS SAR WAKATOBI (coastal land base) routes Hybrid via nearest official Dermaga RIB Wakatobi instead of bypassing to auto_sea',
        'mode=' . ($rWakaPosAuto['mode'] ?? 'null') . ' trans=' . ($rWakaPosAuto['transition_point']['label'] ?? 'none')
    );

    $wakaTransIds = array_column($rWakaPosAuto['available_transitions'] ?? [], 'id');
    assertAuto(
        in_array($tmpPierId, $wakaTransIds, true) && !in_array('pt-pos-wakatobi', $wakaTransIds, true),
        'available_transitions lists Dermaga RIB Wakatobi and excludes origin POS SAR WAKATOBI itself',
        'transIds=' . implode(',', $wakaTransIds)
    );

    // Selecting Dermaga RIB Wakatobi directly as Origin -> pure auto_sea (0 road leg)
    $rWakaPierAuto = AutoRouteService::calculate([
        'origin' => ['lat' => -5.323791, 'lng' => 123.532385, 'name' => 'Dermaga RIB Wakatobi', 'category' => 'Dermaga SAR'],
        'destination' => ['lat' => -5.320000, 'lng' => 123.420000, 'name' => 'LKP Perairan Wakatobi'],
        'preference' => 'auto',
    ], $wakaFetcher);
    assertAuto(
        $rWakaPierAuto['mode'] === 'auto_sea',
        'Dermaga RIB Wakatobi selected as Origin produces direct auto_sea',
        'mode=' . ($rWakaPierAuto['mode'] ?? 'null')
    );
} finally {
    GisModel::deletePoint($tmpPierId);
    GisModel::deletePoint($tmpJettyId);
}

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
