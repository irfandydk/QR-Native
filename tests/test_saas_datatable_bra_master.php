<?php
/**
 * QR-SAR - Automated Test: SaaS Modern Data Table (BRA SAR & Master Data)
 * Memverifikasi format tanggal ringkas BRA (20 Nov 2026), endpoint bulk PDF ZIP
 * (tanpa bulk delete), batch infinite scroll (15 BRA / 10 Master), sorting,
 * highlight, floating bulk bar, mobile card view, dan runtime render bersih.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

echo "=== TEST SAAS MODERN DATA TABLE (BRA SAR & MASTER DATA) ===\n\n";

$passed = 0;
$failed = 0;

function assertSdt(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

// 1. Unit Test BraHelper::formatShortDate()
echo "--- 1. Format Tanggal Ringkas BRA SAR ---\n";
$d1 = BraHelper::formatShortDate('Jumat, 20 November 2026', '2026-11-20 06:34:44');
$d2 = BraHelper::formatShortDate('Minggu, 15 November 2026', '2026-11-15 09:05:57');
$d3 = BraHelper::formatShortDate('', '2026-08-05 14:22:00');
$d4 = BraHelper::formatShortDate(null, null);

assertSdt($d1['label'] === '20 Nov 2026', 'Jumat, 20 November 2026 -> 20 Nov 2026', $d1['label']);
assertSdt($d2['label'] === '15 Nov 2026', 'Minggu, 15 November 2026 -> 15 Nov 2026', $d2['label']);
assertSdt($d1['timestamp'] > $d2['timestamp'] && $d2['timestamp'] > 0, 'Sort timestamp kronologis 20 Nov > 15 Nov');
assertSdt($d3['label'] === '5 Agu 2026', 'Fallback created_at 2026-08-05 -> 5 Agu 2026', $d3['label']);
assertSdt($d4['label'] === '-' && $d4['timestamp'] === 0, 'Tanggal kosong mengembalikan "-" dan timestamp 0');

// 2. Kontrak Backend Bulk PDF ZIP (tanpa Bulk Delete)
echo "\n--- 2. Kontrak Endpoint Bulk PDF ZIP & Keamanan ---\n";
$braCtrl = (string)file_get_contents(ROOT_DIR . '/controllers/BraController.php');
assertSdt(str_contains($braCtrl, "\$action === 'bulk_pdf'"), 'BraController mendaftarkan rute action=bulk_pdf');
assertSdt(str_contains($braCtrl, 'protected function bulkPdf()'), 'BraController menyediakan method bulkPdf()');
assertSdt(str_contains($braCtrl, 'validateCsrf(') && str_contains($braCtrl, 'new ZipArchive()'), 'bulkPdf() memvalidasi CSRF dan mengemas arsip ZipArchive');
assertSdt(str_contains($braCtrl, 'BRA-SAR-BATCH-') && str_contains($braCtrl, 'application/zip'), 'bulkPdf() menyertakan header arsip ZIP resmi');
assertSdt(!str_contains($braCtrl, 'bulk_delete'), 'BraController tidak menambahkan bulk_delete sesuai keputusan desain');

// 3. Kontrak UI SaaS Data Table (BRA SAR & Master Data)
echo "\n--- 3. Kontrak UI BRA SAR & Master Data ---\n";
$braList = (string)file_get_contents(ROOT_DIR . '/views/bra/list.php');
$opsTabBra = (string)file_get_contents(ROOT_DIR . '/views/operasi/partials/tab_bra.php');
$tabAlut = (string)file_get_contents(ROOT_DIR . '/views/master/partials/tab_alut.php');
$tabTim = (string)file_get_contents(ROOT_DIR . '/views/master/partials/tab_potensi.php');
$tabPej = (string)file_get_contents(ROOT_DIR . '/views/master/partials/tab_pejabat.php');
$sdtJs = (string)file_get_contents(ROOT_DIR . '/assets/js/saas_datatable.js');
$styleCss = (string)file_get_contents(ROOT_DIR . '/assets/css/style.css');
$footerView = (string)file_get_contents(ROOT_DIR . '/views/layout/footer.php');

assertSdt(
    str_contains($braList, 'data-sdt-batch="15"')
        && str_contains($braList, 'data-sdt-selectable="true"')
        && str_contains($braList, 'id="braBulkActionBar"')
        && str_contains($braList, 'data-sdt-bulk-pdf')
        && str_contains($braList, 'data-sdt-bulk-clear')
        && str_contains($braList, 'BraHelper::formatShortDate(')
        && str_contains($braList, 'command="--sort"')
        && str_contains($braList, 'sdt-mobile-cards'),
    'views/bra/list.php menerapkan batch 15, kolom Tanggal BRA, sorting, multi-select, floating bulk PDF ZIP, & mobile cards'
);
assertSdt(
    !str_contains($braList, 'data-sdt-bulk-delete') && !str_contains($braList, 'action=bulk_delete'),
    'Floating bulk bar BRA SAR bebas dari aksi bulk delete'
);
assertSdt(
    str_contains($opsTabBra, 'data-sdt-batch="15"')
        && str_contains($opsTabBra, 'BraHelper::formatShortDate(')
        && str_contains($opsTabBra, 'sdt-mobile-cards'),
    'views/operasi/partials/tab_bra.php selaras memakai SaaS Data Table batch 15 + kolom Tanggal BRA'
);
assertSdt(
    str_contains($tabAlut, 'data-sdt-batch="10"')
        && str_contains($tabAlut, 'data-sdt-cat-pill="ALL"')
        && str_contains($tabAlut, 'command="--sort"')
        && str_contains($tabAlut, 'sdt-mobile-cards')
        && str_contains($tabAlut, 'id="btnOpenAddAlut"')
        && str_contains($tabAlut, '<dialog id="modalAddAlut"'),
    'tab_alut.php menerapkan SaaS Data Table full-width batch 10 + filter kategori + sort + mobile cards + modal Tambah Alut'
);
assertSdt(
    str_contains($tabTim, 'data-sdt-batch="10"')
        && str_contains($tabTim, 'command="--sort"')
        && str_contains($tabTim, 'sdt-mobile-cards')
        && str_contains($tabTim, 'id="btnOpenAddTim"')
        && str_contains($tabTim, '<dialog id="modalAddTim"'),
    'tab_potensi.php menerapkan SaaS Data Table full-width batch 10 + sort + mobile cards + modal Tambah Potensi'
);
assertSdt(
    str_contains($tabPej, 'data-sdt-batch="10"')
        && str_contains($tabPej, 'command="--sort"')
        && str_contains($tabPej, 'sdt-mobile-cards')
        && str_contains($tabPej, 'id="btnOpenAddPejabat"')
        && str_contains($tabPej, '<dialog id="modalAddPejabat"'),
    'tab_pejabat.php menerapkan SaaS Data Table full-width batch 10 + sort + mobile cards + modal Tambah Pejabat'
);
assertSdt(
    str_contains($sdtJs, 'IntersectionObserver')
        && str_contains($sdtJs, 'Intl.Collator')
        && str_contains($sdtJs, 'mark.sdt-hl')
        && str_contains($styleCss, '.sdt-bulk-bar')
        && str_contains($styleCss, '@media (max-width: 767.98px)')
        && str_contains($footerView, 'assets/js/saas_datatable.js'),
    'Engine saas_datatable.js, gaya .sdt-* responsif < 768px, dan pemuatan di footer.php lengkap'
);

// 4. Runtime Render Smoke Test (0 warnings/notices)
echo "\n--- 4. Runtime Render Smoke Test ---\n";
$_SESSION['user'] = ['id' => 'USR-ADMIN', 'username' => 'admin', 'nama' => 'Admin Uji', 'role' => 'ADMIN'];
$_SESSION['user_id'] = 'USR-ADMIN';
$_SESSION['role'] = 'ADMIN';

$renderErrors = [];
set_error_handler(static function (int $severity, string $msg, string $file, int $line) use (&$renderErrors): bool {
    $renderErrors[] = "[{$severity}] {$msg} ({$file}:{$line})";
    return true;
});

try {
    ob_start();
    require ROOT_DIR . '/views/bra/list.php';
    $braHtml = (string)ob_get_clean();
    assertSdt(strlen($braHtml) > 1000 && str_contains($braHtml, 'bra-search-input'), 'Runtime render views/bra/list.php berhasil');

    $masterAlut = MasterModel::getAlut();
    $masterTim = MasterModel::getTim();
    $pejabatList = MasterModel::getPejabat();
    $searchQ = '';

    foreach (['alut' => 'tab_alut.php', 'tim' => 'tab_potensi.php', 'pejabat' => 'tab_pejabat.php'] as $k => $file) {
        ob_start();
        require ROOT_DIR . '/views/master/partials/' . $file;
        $mHtml = (string)ob_get_clean();
        assertSdt(strlen($mHtml) > 800 && str_contains($mHtml, 'data-sdt-batch="10"'), "Runtime render views/master/partials/{$file} berhasil");
    }
} finally {
    restore_error_handler();
    $_SESSION = [];
}

assertSdt(empty($renderErrors), 'Seluruh render runtime bebas dari PHP Warning/Notice', implode('; ', $renderErrors));

echo "\n--- HASIL TEST SAAS MODERN DATA TABLE ---\n";
echo "Lulus (PASS): {$passed}\n";
echo "Gagal (FAIL): {$failed}\n";
exit($failed === 0 ? 0 : 1);
