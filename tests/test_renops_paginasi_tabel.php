<?php
/**
 * Test statis: paginasi tabel panjang dokumen RENOPS (SMEAC) — tabel mengisi sisa ruang lembar
 * berjalan lalu lanjut ke lembar berikutnya (header kolom/thead diulang, tanpa caption lanjutan);
 * F (Jaring Komunikasi) & Struktur Organisasi tetap lembar terpisah; editor draf mengenali
 * bagian lanjutan [data-sec-cont] untuk simpan/tambah/hapus baris.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$ok = 0; $total = 0;
function assertCondition(bool $c, string $m): void {
    global $ok, $total;
    $total++; $ok += $c ? 1 : 0;
    echo ($c ? ' [PASS] ' : ' [FAIL] ') . $m . "\n";
}

echo "=== TEST RENOPS PAGINASI TABEL LINTAS LEMBAR ===\n\n";

$partial = (string)file_get_contents(ROOT_DIR . '/views/operasi/partials/renops_smeac_doc.php');
$js = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/renops_dokumen.js');

// 1. Paginator punya pemecah tabel
foreach (['fillBlocksAcrossSheets', 'splitBlockToFit', 'restoreSplitTails', 'buildSplitTail', 'collectTableRows', 'blockHasSplittableTable', 'rollbackSplitTo'] as $fn) {
    assertCondition(str_contains($partial, $fn), "Paginator memuat helper {$fn}");
}
assertCondition(str_contains($partial, "tail.setAttribute('data-split-clone', '1')") && str_contains($partial, "tail.setAttribute('data-sec-cont', secKey)"),
    'Blok lanjutan tabel ditandai data-split-clone + data-sec-cont');
assertCondition(str_contains($partial, "tag === 'COLGROUP' || tag === 'THEAD'"), 'Lembar lanjutan mengulang thead + colgroup tabel');
$tailStart = strpos($partial, 'function buildSplitTail');
$tailEnd = strpos($partial, 'function rollbackSplitTo');
$tailBody = (string)substr($partial, (int)$tailStart, (int)$tailEnd - (int)$tailStart);
assertCondition($tailStart !== false && $tailEnd !== false && !str_contains($tailBody, 'cap-tabel') && !str_contains($tailBody, 'lanjutan'),
    'Tanpa caption tabel lanjutan pada klon lanjutan (Opsi 2)');
assertCondition(str_contains($partial, "if (blockRect.bottom <= limitY + 0.5) return false;") && str_contains($partial, "tailBody.insertBefore(rows[keep], tailBody.firstChild);"),
    'Pemotongan baris diverifikasi terhadap tinggi blok aktual (termasuk margin/kontrol setelah tabel)');

// 2. Urutan pemanggilan di paginateRenopsSheets: pulihkan -> lepas conts lama -> ukur -> isi -> kelompokkan
$pPos = strpos($partial, 'window.paginateRenopsSheets = function () {');
$seg = (string)substr($partial, (int)$pPos, 4000);
$pRestore = strpos($seg, 'restoreSplitTails();');
$pUnwrap = strpos($seg, 'var oldConts = parent.querySelectorAll');
$pFill = strpos($seg, 'fillBlocksAcrossSheets(doc, maxContentH);');
$pItems = strpos($seg, 'var items = [];');
assertCondition($pRestore !== false && $pUnwrap !== false && $pRestore < $pUnwrap, 'Pulihkan pecahan tabel dijalankan sebelum membongkar lembar .renops-cont lama');
assertCondition($pFill !== false && $pItems !== false && $pFill < $pItems, 'Pemecahan tabel dijalankan sesudah ukur tinggi konten, sebelum pengelompokan lembar');

// 3. Idempoten: nodes asli dipindah (bukan disalin) dan dicatat untuk dipulihkan
assertCondition(str_contains($partial, 'recordMovedNodes') && str_contains($partial, 'splitRecords.pop()') && str_contains($partial, 'par.insertBefore(nodes[i], ref);'),
    'Baris/sibling asli dicatat & dipulihkan tiap paginasi ulang (idempoten, tanpa kehilangan data)');
assertCondition(str_contains($partial, "cloneNode(false)") && str_contains($partial, "'data-col', 'data-row', 'data-style-key'"),
    'Klon kerangka membersihkan atribut sunting (data-col/data-row/data-style-key) agar tidak menggandakan bagian editor');

// 4. Ruang lingkup: hanya batang tubuh A–E (#renopsSmeacDoc) yang dipaginasi; F & struktur artikel sendiri
assertCondition(str_contains($partial, "if (el.classList.contains('renops-watermark') || el.classList.contains('sheet-hdr') || el.classList.contains('sheet-ftr')) continue;")
    && str_contains($partial, 'table.table-dinas'),
    'Hanya blok konten ber-tabel di dalam #renopsSmeacDoc yang dipotong');
assertCondition(str_contains($partial, 'hal-jaring') && str_contains($partial, '.page-sheet.renops-smeac.hal-jaring { break-before: page;')
    && str_contains($partial, 'lanskap') && str_contains($partial, '.page-sheet.renops-smeac.lanskap { width: 297mm;'),
    'F (Jaring komunikasi) dan Struktur Organisasi tetap lembar terpisah (break-before page, landscape)');

// 5. Editor draf mengenali bagian lanjutan tabel
assertCondition(str_contains($js, 'const secRoots = (sec) =>') && str_contains($js, '[data-sec-cont="${key}"]'), 'Editor: secRoots mengumpulkan root asli + lanjutan [data-sec-cont]');
assertCondition(str_contains($js, "if (k === 'table') {\n      let out = [];\n      secRoots(sec).forEach((root) => { out = out.concat($$('[data-col]:not([hidden])', root)); });"),
    'Editor: sel tabel lanjutan di-arm (editables melintasi secRoots)');
assertCondition(str_contains($js, 'function sectionRows(sec)') && str_contains($js, 'return sectionRows(sec).map((tr) => {'),
    'Editor: collect() tabel (simpan draf) membaca baris dari semua root bagian');
assertCondition(str_contains($js, "const sc = ev.target.closest && ev.target.closest('[data-sec-cont]');") && str_contains($js, 'if (sc) { dirty.add(sc.dataset.secCont); syncUnsavedUi(); }')
    && str_contains($js, 'if (sc && ev.target.isContentEditable) lastFocus[sc.dataset.secCont] = ev.target;'),
    'Editor: input/fokus di sel lanjutan menandai bagian kotor & mengingat baris terpilih');
assertCondition(str_contains($js, "secRoots(sec).forEach((root) => { bodies.push(...$$('tbody', root)); });")
    && str_contains($js, "if (!tr || !secRoots(sec).some((root) => root.contains(tr))) return;")
    && str_contains($js, 'sectionRows(sec).forEach((tr, i) => { const c = tr.firstElementChild; if (c && !c.dataset.col) c.textContent = String(i + 1); });'),
    'Editor: tambah/hapus/renumber baris bekerja lintas lembar (termasuk baris di lembar lanjutan)');
assertCondition(str_contains($js, "if (el.dataset && el.dataset.renopsArmed === '1') return;"),
    'Editor: arm() idempoten (sel yang sudah aktif tidak dipasangi listener ganda)');

echo "\nHasil: {$ok}/{$total} lulus.\n";
exit($ok === $total ? 0 : 1);
