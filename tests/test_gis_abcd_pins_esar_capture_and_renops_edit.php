<?php
/**
 * QR-SAR - Automated Test Suite:
 * 1. Persistent Teardrop Pin Markers (A, B, C, D) on Polygon & Rectangle Search Areas
 * 2. Capture 16:9 E-SAR Parallel Unidirectional Lanes + Baseline + 65% Forward Arrows
 * 3. Always-Editable Luas Area, Pola Pencarian, Total Sapuan & Non-Destructive Route/E-SAR Import in RENOPS
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$totalAssertions = 0;
$passedAssertions = 0;

function assertTrue(bool $condition, string $msg): void {
    global $totalAssertions, $passedAssertions;
    $totalAssertions++;
    if ($condition) {
        $passedAssertions++;
        echo " [PASS] {$msg}\n";
    } else {
        echo " [FAIL] {$msg}\n";
    }
}

echo "\n=== TEST SUITE: PIN MARKERS ABCD, E-SAR CAPTURE 16:9 & RENOPS EDITABLE IMPORT ===\n\n";

$rootDir = realpath(__DIR__ . '/..');
$markersJs = file_get_contents($rootDir . '/assets/js/gis/markers.js');
$gisMasterJs = file_get_contents($rootDir . '/assets/js/gis_master.js');
$gisJs = file_get_contents($rootDir . '/assets/js/gis.js');
$renopsView = file_get_contents($rootDir . '/views/operasi/renops_form.php');
$renopsJs = file_get_contents($rootDir . '/assets/js/pages/renops_form.js');

// -------------------------------------------------------------------------
// 1. PIN MARKER ABCD PERSISTEN (POLIGON & PERSEGI)
// -------------------------------------------------------------------------
echo "[1] Verifikasi Pin Marker ABCD (markers.js, gis_master.js, gis.js)...\n";

assertTrue(
    str_contains($markersJs, 'createVertexBadgeHtml(letter, color') &&
    str_contains($markersJs, '<path d="M${cx} ${tipY}') &&
    str_contains($markersJs, 'fill="${safeColor}" stroke="#ffffff"'),
    "markers.js createVertexBadgeHtml merender SVG pin marker teardrop berujung lancip"
);

assertTrue(
    str_contains($gisMasterJs, 'let savedPolygonVertexMarkersMap = new Map();') &&
    str_contains($gisMasterJs, "className: 'sar-saved-vertex-pin'") &&
    str_contains($gisMasterJs, 'savedPolygonVertexMarkersMap.set(poly.id, vertexMarkers)'),
    "gis_master.js renderSavedPolygons() merender & melacak pin marker sudut A, B, C, D secara persisten"
);

assertTrue(
    str_contains($gisMasterJs, 'iconSize: [28, 36]') &&
    str_contains($gisMasterJs, 'iconAnchor: [14, 34]'),
    "gis_master.js menggunakan jangkar ujung bawah pin [14, 34] untuk marker sudut"
);

assertTrue(
    str_contains($gisMasterJs, 'if (editingPolygonId && String(poly.id) === String(editingPolygonId)) return;') &&
    str_contains($gisMasterJs, 'const wasEditing = !!editingPolygonId;') &&
    str_contains($gisMasterJs, 'if (wasEditing) {' . "\n" . '      renderSavedPolygons();'),
    "gis_master.js menyembunyikan pin tersimpan saat edit dan memulihkannya saat batal/simpan"
);

assertTrue(
    str_contains($gisMasterJs, 'function drawCanvasPinBadge(ctx, x, y, char, bgHex)') &&
    str_contains($gisMasterJs, 'drawCanvasPinBadge(ctx, pt.x, pt.y, cornerLetter, strokeColor)'),
    "gis_master.js Capture 16:9 menggambar pin marker teardrop untuk sudut poligon/persegi"
);

assertTrue(
    str_contains($gisJs, 'createVertexBadgeHtml(letter, strokeColor, false)') &&
    str_contains($gisJs, 'iconSize: [28, 36]') &&
    str_contains($gisJs, 'iconAnchor: [14, 34]'),
    "gis.js Detail Operasi memakai pin marker teardrop yang konsisten untuk sudut poligon/persegi"
);

// -------------------------------------------------------------------------
// 2. CAPTURE 16:9 POLA E-SAR SEARAH BERBANJAR
// -------------------------------------------------------------------------
echo "\n[2] Verifikasi Render Pola E-SAR di Capture 16:9...\n";

assertTrue(
    str_contains($gisMasterJs, "const isEsar = (patType === 'e_sar' || patType === 'sector_search');") &&
    str_contains($gisMasterJs, 'const step = isEsar ? 2 : 1;'),
    "detectComponentsInCaptureBox menghitung jarak cadangan E-SAR dengan langkah i += 2 (tanpa garis balik)"
);

assertTrue(
    str_contains($gisMasterJs, "const isEsar = (rawType === 'e_sar' || rawType === 'sector_search' || rawType === 'esar');") &&
    str_contains($gisMasterJs, 'for (let i = 0; i < cWps.length - 1; i += 2)') &&
    str_contains($gisMasterJs, 'lanes.push([p1, p2]);') &&
    str_contains($gisMasterJs, 'baseline.push(p1);') &&
    str_contains($gisMasterJs, 'p1.x + (p2.x - p1.x) * 0.65'),
    "Canvas Capture 16:9 merender E-SAR sebagai lajur paralel terpisah (i += 2), garis pangkal baseline, dan panah 65% searah"
);

// -------------------------------------------------------------------------
// 3. EKSEKUSI FUNGSIONAL NODE.JS UNTUK FORM RENOPS
// -------------------------------------------------------------------------
echo "\n[3] Verifikasi Fungsional Form RENOPS (Editable Fields & E-SAR/Route Import)...\n";

assertTrue(
    str_contains($renopsView, 'id="renops-pola-pencarian-list"') &&
    !str_contains($renopsView, 'expanding_square'),
    "views/operasi/renops_form.php memiliki datalist pola standar tanpa expanding_square"
);

$nodeScript = <<< 'NODE'
const fs = require('fs');
const assert = require('node:assert/strict');
const renopsImportCode = fs.readFileSync('assets/js/renops_import.js', 'utf8');
const renopsFormCode = fs.readFileSync('assets/js/pages/renops_form.js', 'utf8');

let renderedCards = [];
let toastCalls = [];

global.BASE_URL = '';
global.QrSarUtils = {
  escapeHtml: (s) => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'),
  formatDmsPair: (lat, lng) => `${Number(lat).toFixed(4)}, ${Number(lng).toFixed(4)}`
};
global.showToast = (msg, type) => toastCalls.push({ msg, type });

const sruContainer = {
  set innerHTML(val) { if (val === '') renderedCards = []; },
  get innerHTML() { return renderedCards.map((c) => c.innerHTML).join('\n'); },
  appendChild: (child) => { renderedCards.push(child); }
};

global.window = {
  addEventListener: () => {},
  QrSarUtils: global.QrSarUtils,
  __RENOPS_PAGE_CONFIG__: {
    idOperasi: 38,
    satuanJarak: 'KM',
    initialSrus: [
      {
        nama_sru: 'SRU 1',
        koordinat_area: 'Sektor: SRU 1 (2.54 KM²)',
        luas_area: '2.54 KM²',
        pola_pencarian: 'Pola Pencarian E-SAR',
        total_sapuan: '10 Personel E-SAR (Spasi: 185 m, Total: 13.8 km)',
        id_polygon: 'poly-1'
      }
    ],
    gisBundle: {
      id_operasi: 38,
      polygons: [
        {
          id: 'poly-1',
          id_operasi: 38,
          name: 'SRU 1',
          shapeType: 'polygon',
          areaNm2: 0.74,
          points: [
            { lat: -4.37, lng: 122.06, label: 'Titik A' },
            { lat: -4.37, lng: 122.08, label: 'Titik B' },
            { lat: -4.39, lng: 122.08, label: 'Titik C' },
            { lat: -4.39, lng: 122.06, label: 'Titik D' }
          ]
        }
      ],
      searchPatterns: [
        {
          id: 'pat-esar-1',
          id_operasi: 38,
          name: 'SRU 1 E-SAR',
          polygonId: 'poly-1',
          polygonName: 'SRU 1',
          patternType: 'e_sar',
          trackSpacingNm: 0.1,
          legsCount: 10,
          totalDistanceNm: 7.47,
          waypoints: new Array(20).fill(0).map((_, i) => ({ lat: -4.37 - i * 0.001, lng: 122.07 }))
        }
      ],
      routes: [
        {
          id: 'route-1',
          id_operasi: 38,
          name: 'korban dilihat',
          totalDistanceNm: 0.59,
          vesselSpeedKnots: 21.6, // ~40 km/jam
          points: [
            { lat: -4.3676, lng: 122.0738, label: 'Titik A' },
            { lat: -4.3780, lng: 122.0730, label: 'Titik B' }
          ]
        }
      ],
      points: []
    }
  }
};

global.document = {
  body: { style: {} },
  getElementById: (id) => (id === 'sru-container' ? sruContainer : null),
  createElement: () => ({ innerHTML: '', className: '', appendChild: () => {} }),
  querySelector: () => null,
  querySelectorAll: () => [],
  addEventListener: () => {}
};

eval(renopsImportCode);
global.RenopsImport = global.window.RenopsImport;
eval(renopsFormCode);

// 1) Render linked GIS SRU and verify all 3 inputs exist & are editable
renderSruList();
const html1 = sruContainer.innerHTML;
assert.ok(html1.includes('name="srus[0][luas_area]"'), 'luas_area input exists');
assert.ok(html1.includes('name="srus[0][pola_pencarian]"'), 'pola_pencarian input exists');
assert.ok(html1.includes('name="srus[0][total_sapuan]"'), 'total_sapuan input exists');
assert.ok(html1.includes('Auto GIS'), 'Auto GIS badge shown without locking');
assert.ok(html1.includes('list="renops-pola-pencarian-list"'), 'pola_pencarian uses datalist');

// 2) Menyisipkan rute (21.6 Knots / 40 km/jam) ke SRU 1 yang memakai E-SAR tidak boleh menimpa pola maupun total_sapuan
importRouteToSru('route-1', 0);
const srus = window.RENOPS_FORM.getCurrentSrus();
assert.equal(srus[0].pola_pencarian, 'Pola Pencarian E-SAR', 'Pola E-SAR tetap utuh setelah sisip rute');
assert.equal(srus[0].total_sapuan, '10 Personel E-SAR (Spasi: 185 m, Total: 13.8 km)', 'Total sapuan E-SAR tidak tertimpa 40 km/jam');
assert.ok(srus[0].koordinat_area.includes('Jalur/Rute: korban dilihat'), 'Rute tetap disisipkan ke deskripsi tugas');

// 3) Mengedit manual ketiga label walaupun terhubung ke Sektor GIS harus bertahan saat render ulang
setSruManualLuas(0, '1.80 KM²');
setSruManualPola(0, 'Pola Pencarian E-SAR (Modifikasi)');
setSruManualSapuan(0, '8 Personel E-SAR (Spasi: 100 m)');
renderSruList();
assert.equal(srus[0].luas_area, '1.80 KM²');
assert.equal(srus[0].pola_pencarian, 'Pola Pencarian E-SAR (Modifikasi)');
assert.equal(srus[0].total_sapuan, '8 Personel E-SAR (Spasi: 100 m)');

// 4) Membuat SRU baru dari rute tidak memaksa Track Line Search & tidak memasukkan 40 km/jam ke total_sapuan
importRouteToSru('route-1', -1);
assert.equal(srus.length, 2);
assert.equal(srus[1].pola_pencarian, '', 'SRU baru dari rute tidak dipaksa Track Line Search');
assert.ok(!srus[1].total_sapuan.includes('40 km/jam'), 'total_sapuan tidak berisi kecepatan 40 km/jam');
assert.ok(!srus[1].total_sapuan.includes('Track Line'), 'total_sapuan tidak berisi label Track Line');

// 5) Menerapkan pola E-SAR ke SRU 1 mengembalikan pola & sapuan E-SAR
importPatternToSru('pat-esar-1', 0);
assert.equal(srus[0].pola_pencarian, 'Pola Pencarian E-SAR');
assert.match(srus[0].total_sapuan, /^10 Personel E-SAR/);

console.log('NODE_E2E_OK');
NODE;

$nodeTmp = sys_get_temp_dir() . '/test_gis_abcd_esar_renops.js';
file_put_contents($nodeTmp, $nodeScript);
$nodeOutput = trim((string)shell_exec('node ' . escapeshellarg($nodeTmp) . ' 2>&1'));
@unlink($nodeTmp);

assertTrue($nodeOutput === 'NODE_E2E_OK', "Simulasi fungsional Node.js renops_form.js lulus (" . $nodeOutput . ")");

echo "\nHasil: {$passedAssertions}/{$totalAssertions} lulus.\n";
exit($passedAssertions === $totalAssertions ? 0 : 1);
