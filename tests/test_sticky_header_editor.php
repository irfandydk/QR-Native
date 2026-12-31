<?php
/**
 * Test statis: sticky header editor RENOPS & Siaga SAR Khusus.
 *
 * Layout aplikasi (.app-container/.main-content) dulu memakai `overflow-x: hidden`, yang membuat
 * keduanya menjadi scroll container sendiri sehingga `position: sticky` header editor mati
 * (header ikut ter-scroll; user harus scroll ke atas untuk menekan Simpan). Perbaikan: tambah
 * `overflow-x: clip` (tanpa membentuk scroll container) setelah fallback `overflow-x: hidden`.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$ok = 0; $total = 0;
function assertCondition(bool $c, string $m): void {
    global $ok, $total;
    $total++; $ok += $c ? 1 : 0;
    echo ($c ? ' [PASS] ' : ' [FAIL] ') . $m . "\n";
}

echo "=== TEST STICKY HEADER EDITOR RENOPS & SIAGA SAR KHUSUS ===\n\n";

$css = (string)file_get_contents(ROOT_DIR . '/assets/css/style.css');
$renops = (string)file_get_contents(ROOT_DIR . '/views/operasi/renops_dokumen.php');
$siaga = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/dokumen.php');

// 1. Ancestor shell tidak lagi membentuk scroll container: overflow-x: clip (setelah fallback hidden).
foreach (['.app-container' => 'app-container', '.main-content' => 'main-content'] as $sel => $label) {
    $okBlock = false;
    if (preg_match('/(?:^|\n)\s*' . preg_quote($sel, '/') . '\s*\{([^}]*)\}/s', $css, $m)) {
        $body = $m[1];
        $hiddenPos = strpos($body, 'overflow-x: hidden');
        $clipPos = strpos($body, 'overflow-x: clip');
        $okBlock = $clipPos !== false && ($hiddenPos === false || $clipPos > $hiddenPos);
        assertCondition($okBlock, "CSS {$sel}: memakai overflow-x: clip (fallback hidden bila ada) agar position: sticky anak bekerja");
    } else {
        assertCondition(false, "CSS blok {$sel} ditemukan");
    }
}

// 2. Editor RENOPS punya command bar sticky (tablet/desktop ≥768px) berisi tombol simpan/terbit.
assertCondition((bool)preg_match('/\.rdoc-bar\s*\{[^}]*position:\s*relative;/s', $renops)
    && (bool)preg_match('/@media \(min-width:\s*768px\)\s*\{\s*\.rdoc-bar\s*\{[^}]*position:\s*sticky;[^}]*top:\s*4\.5rem;/s', $renops),
    'Editor RENOPS: .rdoc-bar sticky di bawah navbar (top 4.5rem, ≥768px)');
assertCondition(str_contains($renops, 'id="renopsCommandBar"') && str_contains($renops, 'id="btnSimpanDraf"') && str_contains($renops, 'id="btnTerbitkan"'),
    'Editor RENOPS: command bar memuat tombol Simpan Draf & Terbitkan');

// 3. Editor Siaga SAR Khusus: header sticky top-16 (4rem, tinggi navbar) berisi tombol simpan.
assertCondition(str_contains($siaga, 'class="sticky top-16 z-20') && str_contains($siaga, 'id="btnSkSaveDraft"'),
    'Editor Siaga SAR Khusus: header sticky top-16 memuat tombol Simpan Draf');

// 4. Tidak ada lagi aturan overflow-x:hidden terakhir yang menimpa clip di shell layout.
assertCondition(!preg_match('/\.app-container\s*\{[^}]*overflow-x:\s*clip;[^}]*overflow-x:\s*hidden/s', $css)
    && !preg_match('/\.main-content\s*\{[^}]*overflow-x:\s*clip;[^}]*overflow-x:\s*hidden/s', $css),
    'Tidak ada deklarasi overflow-x: hidden yang menimpa overflow-x: clip setelahnya');

echo "\nHasil: {$ok}/{$total} lulus.\n";
exit($ok === $total ? 0 : 1);
