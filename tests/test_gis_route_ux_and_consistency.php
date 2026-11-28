<?php
/**
 * QR-SAR - GIS Plotting Distance SSOT, Start->End Bearing, Manual Edit Waypoint UX & Route Geometry Test Suite
 * Verifies Task 6 across gis_master.js, gis.js, operasi_detail.js, renops_form.js, and export.js.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;

function assertGisFix(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== GIS ROUTE CONSISTENCY & UX FIX TEST SUITE ===\n";

$root = dirname(__DIR__);
$gisMaster = (string)file_get_contents($root . '/assets/js/gis_master.js');
$gisDetail = (string)file_get_contents($root . '/assets/js/gis.js');
$opsDetail = (string)file_get_contents($root . '/assets/js/pages/operasi_detail.js');
$renopsForm = (string)file_get_contents($root . '/assets/js/pages/renops_form.js');
$exportJs = (string)file_get_contents($root . '/assets/js/gis/export.js');

// 1. gis_master.js: recalcRouteMetrics uses SSOT calculateRouteMetrics & direct Start->End bearing (NOT per-leg lastBearing overwrite!)
assertGisFix(
    str_contains($gisMaster, 'calculateRouteMetrics(') && !str_contains($gisMaster, 'lastBearing = res.bearing;'),
    'gis_master.js recalcRouteMetrics uses SSOT calculateRouteMetrics and no longer overwrites bearing with last leg'
);

// 2. gis_master.js: renderSavedRoutesList uses SSOT calculateRouteMetrics(getRoutePathPoints(rt)) instead of distNm * 1.852 drift
assertGisFix(
    str_contains($gisMaster, 'getRoutePathPoints(') &&
    !str_contains($gisMaster, 'formatDynamicDistance(distNm, distNm * 1.852)'),
    'gis_master.js saved route card uses SSOT raw km/nm instead of summing rounded .nm * 1.852'
);

// 3. gis_master.js: updateMeasureVisual suppresses intermediate waypoint coordinate tooltips (only Start A & End B!)
assertGisFix(
    !str_contains($gisMaster, 'marker.bindTooltip(`WP-${idx + 1} (${dmsP})`') &&
    !str_contains($gisMaster, 'marker.setTooltipContent(`WP-${idx + 1} (${newDms})`)'),
    'gis_master.js no longer binds permanent coordinate tooltips on intermediate waypoints (WP-X)'
);
assertGisFix(
    str_contains($gisMaster, 'if (isStart || isEnd)') && str_contains($gisMaster, 'Titik Belok #'),
    'gis_master.js binds coordinate tooltips exclusively for Start (A) and End (B) and uses clean non-DMS handle for intermediate bends'
);

// 4. gis_master.js: preserves route_geometry & route_meta on edit/save and clears with toast on manual point modification
assertGisFix(
    str_contains($gisMaster, 'currentActiveRouteGeometry') && str_contains($gisMaster, 'currentActiveRouteMeta'),
    'gis_master.js tracks active route_geometry and route_meta during editRoute/performSaveRoute'
);
assertGisFix(
    str_contains($gisMaster, 'buildRouteLayerGroup('),
    'gis_master.js supports dual-style Land (solid) / Sea (dashed) rendering via buildRouteLayerGroup'
);

// 5. gis.js (Detail Operasi): decodes route_geometry & shows anchor-only markers + 2-decimal distance
assertGisFix(
    str_contains($gisDetail, 'getRoutePathPoints(') && str_contains($gisDetail, 'calculateRouteMetrics('),
    'assets/js/gis.js decodes route_geometry and computes SSOT route distance on Detail Operasi map'
);

// 6. operasi_detail.js: displays 2-decimal accurate route distance
assertGisFix(
    str_contains($opsDetail, 'toFixed(2)') && str_contains($opsDetail, 'totalDistanceKm'),
    'assets/js/pages/operasi_detail.js displays 2-decimal NM and KM route distances'
);

// 7. renops_form.js: passes route object (supporting route_geometry) to RenopsImport.routeLengthNm
assertGisFix(
    str_contains($renopsForm, 'RenopsImport.routeLengthNm(r)'),
    'assets/js/pages/renops_form.js passes full route object to RenopsImport.routeLengthNm'
);

// 8. export.js: decodes route_geometry and exports qrsar:routeMode
assertGisFix(
    str_contains($exportJs, 'getRoutePathPoints(') && str_contains($exportJs, 'qrsar:routeMode'),
    'assets/js/gis/export.js decodes route_geometry and writes qrsar:routeMode ExtendedData'
);

// 9. gis_master.js: Studio Capture fitComponentsIntoCaptureBox uses full decoded route geometry (not only 2-3 anchor points)
$fitBoxPos = strpos($gisMaster, 'function fitComponentsIntoCaptureBox()');
$fitBoxSlice = $fitBoxPos !== false ? substr($gisMaster, $fitBoxPos, 1800) : '';
assertGisFix(
    $fitBoxSlice !== '' &&
    str_contains($fitBoxSlice, 'getRoutePathPointsSSOT(rt)') &&
    !str_contains($fitBoxSlice, 'rt.points.forEach(pt => coords.push'),
    'gis_master.js fitComponentsIntoCaptureBox fits full decoded auto-route geometry via getRoutePathPointsSSOT(rt)'
);

echo "Passed: {$passed}, Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
