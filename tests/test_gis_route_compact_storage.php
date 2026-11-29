<?php
/**
 * QR-SAR - Compact GisRoute Geometry Storage & Schema Resilience Test Suite
 * Verifies Task 2: route_geometry & route_meta columns, 2-3 anchor row limit,
 * auto-heal via ensureSchemaUpdated(true), canonical metrics hydration, and Review Focus #3.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../models/GisModel.php';
require_once __DIR__ . '/../helpers/GeoHelper.php';

$passed = 0;
$failed = 0;

function assertCompact(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== GIS ROUTE COMPACT STORAGE TEST SUITE ===\n";

$db = getDB();
$hasCol = static function (string $col) use ($db): bool {
    return !empty($db->query("SHOW COLUMNS FROM GisRoute LIKE " . $db->quote($col))->fetchAll());
};

$testOpsId = 88991;
$routeId = "route-op-{$testOpsId}";
$hadGeomBefore = $hasCol('route_geometry');
$hadMetaBefore = $hasCol('route_meta');

try {
    // Cleanup prior run
    $db->prepare("DELETE FROM GisRoutePoint WHERE routeId = ?")->execute([$routeId]);
    $db->prepare("DELETE FROM GisRoute WHERE id = ?")->execute([$routeId]);

    // 1. Columns exist
    assertCompact($hasCol('route_geometry'), 'GisRoute has column route_geometry');
    assertCompact($hasCol('route_meta'), 'GisRoute has column route_meta');

    if (!$hasCol('route_geometry') || !$hasCol('route_meta')) {
        echo "Passed: {$passed}, Failed: {$failed}\n";
        exit(1);
    }

    // 2. Build a 150-point curved hybrid route (significantly longer than straight 3-anchor path)
    $curvePts = [];
    for ($i = 0; $i < 150; $i++) {
        $t = $i / 149.0;
        $curvePts[] = [
            'lat' => -4.037857 + (-3.950000 - (-4.037857)) * $t + 0.03 * sin($t * M_PI * 2),
            'lng' => 122.486653 + (122.800000 - 122.486653) * $t,
        ];
    }
    $encoded = GeoHelper::encodePolyline($curvePts, 5);
    $expectedMetrics = GeoHelper::calculateRouteMetrics(GeoHelper::decodePolyline($encoded, 5));

    $anchors = [
        ['lat' => $curvePts[0]['lat'], 'lng' => $curvePts[0]['lng'], 'label' => 'Kantor SAR Kendari'],
        ['lat' => -3.977483, 'lng' => 122.596069, 'label' => 'Dermaga Utama Basarnas Kawasan Timur'],
        ['lat' => $curvePts[149]['lat'], 'lng' => $curvePts[149]['lng'], 'label' => 'LKP'],
    ];
    $meta = [
        'mode' => 'auto_hybrid',
        'landKm' => 14.23,
        'seaKm' => 25.10,
        'landSpeedKmh' => 50,
        'seaSpeedKnots' => 25,
        'splitIndex' => 60,
        'transition' => ['lat' => -3.977483, 'lng' => 122.596069, 'label' => 'Dermaga Utama Basarnas Kawasan Timur', 'source' => 'dermaga_sar'],
    ];

    $savedId = GisModel::syncOperasiRoute($testOpsId, [
        'nama_operasi' => 'Uji Rute Hybrid Kompak',
        'manual_route_json' => json_encode($anchors),
        'route_geometry' => $encoded,
        'route_meta_json' => json_encode($meta),
        'vessel_speed_knots' => 25.0,
    ]);
    assertCompact($savedId === $routeId, 'syncOperasiRoute returns deterministic route ID');

    // Verify DB row count in GisRoutePoint === 3 (ZERO turn-vertex rows!)
    $ptCount = (int)$db->query("SELECT COUNT(*) FROM GisRoutePoint WHERE routeId = " . $db->quote($routeId))->fetchColumn();
    assertCompact($ptCount === 3, 'GisRoutePoint stores strictly 3 anchor rows (not 150 vertices)', "count={$ptCount}");

    // Verify getRoutes hydrates route_geometry, parsed route_meta, and exact 150-point metrics
    $routes = GisModel::getRoutes($testOpsId, false);
    assertCompact(count($routes) === 1, 'getRoutes returns saved route');
    $rt = $routes[0] ?? [];
    assertCompact(($rt['route_geometry'] ?? null) === $encoded, 'getRoutes preserves route_geometry');
    assertCompact(is_array($rt['route_meta'] ?? null) && ($rt['route_meta']['mode'] ?? '') === 'auto_hybrid', 'getRoutes parses route_meta as array');
    assertCompact(abs((float)($rt['totalDistanceKm'] ?? 0) - $expectedMetrics['totalKm']) < 0.001, 'totalDistanceKm matches decoded 150-point polyline', "got=" . ($rt['totalDistanceKm'] ?? 'null') . " exp={$expectedMetrics['totalKm']}");
    assertCompact(abs((float)($rt['totalDistanceNm'] ?? 0) - $expectedMetrics['totalNm']) < 0.001, 'totalDistanceNm matches decoded 150-point polyline');
    assertCompact((int)($rt['bearing'] ?? -1) === $expectedMetrics['bearing'], 'bearing matches Start->End');

    // 3. Updating style/name via saveRoute without route_geometry key preserves existing route_geometry & route_meta
    GisModel::saveRoute([
        'id' => $routeId,
        'id_operasi' => $testOpsId,
        'name' => 'Rute ke LKP (Edit Warna)',
        'strokeColor' => '#8b5cf6',
        'vesselSpeedKnots' => 22.0,
        'points' => $anchors,
    ]);
    $rtAfterStyleEdit = GisModel::getRoutes($testOpsId, false)[0] ?? [];
    assertCompact(($rtAfterStyleEdit['route_geometry'] ?? null) === $encoded, 'saveRoute without route_geometry key preserves existing route_geometry');
    assertCompact(($rtAfterStyleEdit['route_meta']['mode'] ?? '') === 'auto_hybrid', 'saveRoute without route_meta key preserves existing route_meta');

    // 4. Switching back to direct route clears route_geometry & route_meta and shrinks GisRoutePoint to 2 rows
    GisModel::syncOperasiRoute($testOpsId, [
        'nama_operasi' => 'Uji Rute Hybrid Kompak',
        'manual_route_json' => json_encode([$anchors[0], $anchors[2]]),
        'route_geometry' => '',
        'route_meta_json' => '',
        'vessel_speed_knots' => 25.0,
    ]);
    $ptCountDirect = (int)$db->query("SELECT COUNT(*) FROM GisRoutePoint WHERE routeId = " . $db->quote($routeId))->fetchColumn();
    $rtDirect = GisModel::getRoutes($testOpsId, false)[0] ?? [];
    assertCompact($ptCountDirect === 2, 'switching to direct shrinks GisRoutePoint to 2 rows', "count={$ptCountDirect}");
    assertCompact(($rtDirect['route_geometry'] ?? null) === null && ($rtDirect['route_meta'] ?? null) === null, 'switching to direct clears route_geometry and route_meta to NULL');

    // 5. Review Focus #3: Corrupted route_geometry / route_meta in DB falls back safely to points without throwing
    $db->prepare("UPDATE GisRoute SET route_geometry = '~~~corrupt~~~', route_meta = '{bad-json' WHERE id = ?")->execute([$routeId]);
    $rtCorrupt = GisModel::getRoutes($testOpsId, false)[0] ?? [];
    $anchorMetrics = GeoHelper::calculateRouteMetrics([$anchors[0], $anchors[2]]);
    assertCompact(array_key_exists('route_meta', $rtCorrupt) && $rtCorrupt['route_meta'] === null, 'corrupt route_meta safely resolves to null');
    assertCompact(abs((float)($rtCorrupt['totalDistanceKm'] ?? 0) - $anchorMetrics['totalKm']) < 0.001, 'corrupt route_geometry safely falls back to anchor points distance');

    // 6. Backup-restore resilience: dropping columns -> ensureSchemaUpdated(true) heals them
    $db->exec("ALTER TABLE GisRoute DROP COLUMN route_geometry, DROP COLUMN route_meta");
    $script = 'require ' . var_export(__DIR__ . '/bootstrap.php', true) . '; require_once ' . var_export(dirname(__DIR__) . '/models/GisModel.php', true) . '; GisModel::ensureSchemaUpdated(true);';
    shell_exec('DB_DATABASE=' . escapeshellarg((string)getenv('DB_DATABASE')) . ' ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1');
    assertCompact($hasCol('route_geometry') && $hasCol('route_meta'), 'ensureSchemaUpdated(true) restores dropped route_geometry & route_meta columns');

    // 7. Unmigrated-DB resilience: saveRoute/syncOperasiRoute auto-heals missing columns on 42S22 without losing route
    $db->exec("ALTER TABLE GisRoute DROP COLUMN route_geometry, DROP COLUMN route_meta");
    $healedRouteId = GisModel::syncOperasiRoute($testOpsId, [
        'nama_operasi' => 'Uji Auto-Heal Tanpa Migrasi',
        'manual_route_json' => json_encode($anchors),
        'route_geometry' => $encoded,
        'route_meta_json' => json_encode($meta),
        'vessel_speed_knots' => 25.0,
    ]);
    $rtHealed = GisModel::getRoutes($testOpsId, false)[0] ?? [];
    assertCompact(
        $healedRouteId === $routeId &&
        $hasCol('route_geometry') &&
        $hasCol('route_meta') &&
        ($rtHealed['route_geometry'] ?? null) === $encoded &&
        ($rtHealed['route_meta']['mode'] ?? '') === 'auto_hybrid',
        'saveRoute auto-heals missing route_geometry/route_meta columns on unmigrated DB and persists full route'
    );
} finally {
    if ($hadGeomBefore && !$hasCol('route_geometry')) {
        $db->exec("ALTER TABLE GisRoute ADD COLUMN route_geometry MEDIUMTEXT NULL DEFAULT NULL");
    }
    if ($hadMetaBefore && !$hasCol('route_meta')) {
        $db->exec("ALTER TABLE GisRoute ADD COLUMN route_meta TEXT NULL DEFAULT NULL");
    }
    $db->prepare("DELETE FROM GisRoutePoint WHERE routeId = ?")->execute([$routeId]);
    $db->prepare("DELETE FROM GisRoute WHERE id = ?")->execute([$routeId]);
}

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
