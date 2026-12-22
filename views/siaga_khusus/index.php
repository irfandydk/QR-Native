<?php
/**
 * QR-SAR - Halaman Utama Modul Siaga SAR Khusus
 * Dashboard manajemen periode, matriks shift Posko (I-VII), Smart Parse WA,
 * pratinjau WA Gabungan & ringkasan dokumen resmi A-C.
 *
 * Variabel dari SiagaKhususController::index():
 * $periodes, $activePeriode, $selectedDate, $labelHari, $poskos, $allLaporan,
 * $waGabungan, $docPreview, $latestTerbit, $statusMap, $masterAlut, $pejabatList, $studioCollages
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$activeId = $activePeriode ? (int)$activePeriode['id_periode'] : 0;
$totalPosko = count($poskos);
$laporanByPosko = [];
$waUnits = [];
foreach ($allLaporan as $lap) {
    $pid = (int)$lap['id_posko'];
    $laporanByPosko[$pid][] = $lap;
    foreach ($poskos as $pk) {
        if ((int)$pk['id_posko'] === $pid && $activePeriode) {
            $waUnits[(int)$lap['id_laporan']] = SiagaKhususComposerService::formatWaUnit($activePeriode, $pk, $lap);
            break;
        }
    }
}
$filledPosko = 0;
foreach ($poskos as $pk) {
    if (!empty($laporanByPosko[(int)$pk['id_posko']])) {
        $filledPosko++;
    }
}
$pct = $totalPosko > 0 ? (int)round(($filledPosko / $totalPosko) * 100) : 0;
$dokumenUrl = $activePeriode
    ? BASE_URL . '/siaga_khusus.php?action=dokumen&id_periode=' . $activeId . '&tanggal=' . rawurlencode($selectedDate)
    : '#';

$prevDate = date('Y-m-d', strtotime($selectedDate . ' -1 day'));
$nextDate = date('Y-m-d', strtotime($selectedDate . ' +1 day'));
$periodeMinDate = (string)($activePeriode['tanggal_mulai'] ?? '');
$periodeMaxDate = (string)($activePeriode['tanggal_selesai'] ?? '');
$canPrevDate = ($periodeMinDate === '' || $prevDate >= $periodeMinDate);
$canNextDate = ($periodeMaxDate === '' || $nextDate <= $periodeMaxDate);
$dateClampedNotice = isset($dateClampedNotice) ? (string)$dateClampedNotice : '';
$isAdmin = AuthHelper::isAdmin();
$todayDate = SiagaKhususModel::todayDate();
$canDeletePublishedDoc = SiagaKhususModel::canDeletePublishedDocument($isAdmin);
$canModifySelectedDate = SiagaKhususModel::canModifyDate($selectedDate, $isAdmin, $todayDate);
$isReadOnlyPastDate = !$canModifySelectedDate;
$lapMinDate = (!$isAdmin && ($periodeMinDate === '' || $todayDate > $periodeMinDate)) ? $todayDate : $periodeMinDate;
$defaultDasar = SiagaKhususModel::defaultDasarKegiatan();
$defaultFooter = SiagaKhususModel::defaultFooter();

$validTabs = ['laporan', 'wa', 'kehadiran', 'jadwal', 'dokumentasi', 'ringkasan'];
$rawGetTab = isset($_GET['tab']) ? strtolower(trim((string)$_GET['tab'])) : '';
$activeTab = ($rawGetTab !== '' && in_array($rawGetTab, $validTabs, true)) ? $rawGetTab : 'laporan';
$dokCountTotal = count($docPreview['bagian_d'] ?? []);
$jadwalReguCount = count($jadwalMatrix['regus'] ?? []);
$tabSuffix = $activeTab !== 'laporan' ? '&tab=' . rawurlencode($activeTab) : '';
$totalShiftsCount = count($allLaporan);
$missingPosko = max(0, $totalPosko - $filledPosko);
$attHadirTop = (int)($dailyAttendance['summary']['total_hadir'] ?? 0);
$attTotalTop = (int)($dailyAttendance['summary']['total_terjadwal'] ?? 0);

$bootstrapPayload = [
    'baseUrl' => BASE_URL,
    'activePeriode' => $activePeriode,
    'periodes' => $periodes,
    'selectedDate' => $selectedDate,
    'activeTab' => $activeTab,
    'poskos' => $poskos,
    'allLaporan' => $allLaporan,
    'waUnits' => $waUnits,
    'waGabungan' => $waGabungan,
    'masterAlut' => $masterAlut,
    'pejabatList' => $pejabatList,
    'studioCollages' => $studioCollages,
    'defaultDasar' => $defaultDasar,
    'defaultFooter' => $defaultFooter,
    'dailyAttendance' => $dailyAttendance ?? ['groups' => [], 'by_posko' => [], 'summary' => ['total_terjadwal' => 0, 'total_hadir' => 0, 'total_tidak_hadir' => 0]],
    'waKehadiran' => (string)($waKehadiran ?? ''),
    'jadwalMatrix' => $jadwalMatrix ?? ['dates' => [], 'regus' => [], 'cells' => []],
    'aiStatus' => $aiStatus ?? ['configured' => false, 'provider' => '', 'provider_label' => '', 'model' => ''],
    'isAdmin' => $isAdmin,
    'todayDate' => $todayDate,
    'canDeletePublishedDoc' => $canDeletePublishedDoc,
    'canModifyDate' => $canModifySelectedDate,
];
?>

<style>
    .skp-root {
        --skp-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 12px 28px -20px rgba(15, 23, 42, 0.14);
    }
    html.dark .skp-root, html[data-theme="dark"] .skp-root {
        --skp-shadow: 0 1px 2px rgba(2, 6, 23, 0.45), 0 16px 34px -20px rgba(2, 6, 23, 0.72), inset 0 1px 0 rgba(255, 255, 255, 0.05);
    }
    .skp-panel {
        background-color: var(--bg-card);
        border: 1px solid var(--border-color);
        box-shadow: var(--skp-shadow);
    }
    .skp-num { font-variant-numeric: tabular-nums; }
    .skp-accent-btn {
        background-color: var(--primary);
        color: #fff !important;
        border: 1px solid transparent;
    }
    .skp-accent-btn:hover { background-color: var(--primary-hover); color: #fff !important; }
    .skp-ghost-btn {
        background-color: var(--bg-card);
        color: var(--text-main);
        border: 1px solid var(--border-color);
    }
    .skp-ghost-btn:hover {
        background-color: var(--bg-card-subtle);
        border-color: color-mix(in srgb, var(--primary) 32%, var(--border-color));
    }
    .skp-tabs {
        scrollbar-width: none;
        gap: 0.125rem;
    }
    .skp-tabs::-webkit-scrollbar { display: none; }
    .skp-tabs .sk-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.7rem 0.9rem;
        font-size: 0.75rem;
        font-weight: 600;
        white-space: nowrap;
        border-bottom: 2px solid transparent;
        color: var(--text-muted);
        background: transparent;
        cursor: pointer;
        transition: color 150ms ease, background-color 150ms ease, border-color 150ms ease;
    }
    .skp-tabs .sk-tab-btn:hover {
        color: var(--text-main);
        background: color-mix(in srgb, var(--bg-card-subtle) 55%, transparent);
    }
    .skp-tabs .sk-tab-btn.is-active {
        color: var(--m-accent-text, var(--primary));
        border-bottom-color: var(--primary);
        font-weight: 700;
    }
    .skp-tab-count {
        font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
        font-variant-numeric: tabular-nums;
        font-size: 0.65rem;
        font-weight: 700;
        padding: 0.08rem 0.42rem;
        border-radius: 9999px;
        background: var(--bg-card-subtle);
        color: var(--text-muted);
    }
    .skp-tabs .sk-tab-btn.is-active .skp-tab-count {
        background: color-mix(in srgb, var(--primary) 14%, transparent);
        color: var(--m-accent-text, var(--primary));
    }
    .skp-root :is(button, a, select, input, summary):focus-visible {
        outline: 2px solid var(--primary);
        outline-offset: 2px;
    }
    details#skSettingsMenu > summary::-webkit-details-marker { display: none; }
    details#skSettingsMenu > summary { list-style: none; }
    /* Daftar Hadir: komponen kebal override palet/tema & baris ramping */
    .skp-check {
        width: 1rem;
        height: 1rem;
        min-height: 0 !important;
        border-radius: 0.25rem;
        border: 1.5px solid color-mix(in srgb, var(--text-muted) 55%, transparent);
        accent-color: var(--primary);
        cursor: pointer;
        vertical-align: middle;
    }
    .skp-att-scroll {
        max-height: 440px;
        overflow-y: auto;
        overflow-x: auto;
    }
    .skp-att-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background-color: var(--bg-card-subtle);
    }
    .skp-att-table input[type="text"],
    .skp-att-table select {
        min-height: 32px !important;
        height: 32px;
        padding-top: 0.25rem;
        padding-bottom: 0.25rem;
    }
    .skp-filter-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        padding: 0.28rem 0.65rem;
        border-radius: 9999px;
        font-size: 0.6875rem;
        font-weight: 600;
        line-height: 1.25;
        background-color: var(--bg-card-subtle);
        color: var(--text-main);
        border: 1px solid var(--border-color);
        cursor: pointer;
        transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
        white-space: nowrap;
    }
    .skp-filter-pill:hover {
        border-color: color-mix(in srgb, var(--primary) 42%, var(--border-color));
    }
    .skp-filter-pill.is-active {
        background-color: #0f172a;
        border-color: #0f172a;
        color: #ffffff;
        font-weight: 700;
    }
    html.dark .skp-filter-pill.is-active, html[data-theme="dark"] .skp-filter-pill.is-active {
        background-color: var(--primary);
        border-color: var(--primary);
        color: #ffffff;
    }
    .skp-badge-sesuai {
        background-color: #f0fdfa;
        border: 1px solid #99f6e4;
        color: #115e59;
    }
    html.dark .skp-badge-sesuai, html[data-theme="dark"] .skp-badge-sesuai {
        background-color: rgba(20, 184, 166, 0.16);
        border-color: rgba(45, 212, 191, 0.32);
        color: #5eead4;
    }
    .skp-badge-lintas {
        background-color: #f0f9ff;
        border: 1px solid #bae6fd;
        color: #075985;
    }
    html.dark .skp-badge-lintas, html[data-theme="dark"] .skp-badge-lintas {
        background-color: rgba(14, 165, 233, 0.16);
        border-color: rgba(56, 189, 248, 0.32);
        color: #7dd3fc;
    }
    .skp-badge-pengganti {
        background-color: #fffbeb;
        border: 1px solid #fde68a;
        color: #92400e;
    }
    html.dark .skp-badge-pengganti, html[data-theme="dark"] .skp-badge-pengganti {
        background-color: rgba(245, 158, 11, 0.16);
        border-color: rgba(251, 191, 36, 0.32);
        color: #fcd34d;
    }
    .skp-badge-belum {
        background-color: #fff1f2;
        border: 1px solid #fecdd3;
        color: #be123c;
    }
    html.dark .skp-badge-belum, html[data-theme="dark"] .skp-badge-belum {
        background-color: rgba(244, 63, 94, 0.16);
        border-color: rgba(251, 113, 133, 0.32);
        color: #fda4af;
    }
    .skp-search-input {
        min-height: 34px !important;
        height: 34px;
    }
    @media (prefers-reduced-motion: reduce) {
        .skp-tabs .sk-tab-btn, .skp-accent-btn, .skp-ghost-btn,
        .skp-filter-pill { transition: none !important; }
    }
</style>

<div class="skp-root max-w-7xl mx-auto pb-12 space-y-4" id="skAppRoot">
    <!-- Datalist Alut -->
    <datalist id="skMasterAlutList">
        <?php foreach ($masterAlut as $al): ?>
            <option value="<?= e((string)($al['nama_alut'] ?? '')) ?>" data-satuan="<?= e((string)($al['satuan'] ?? 'Unit')) ?>"></option>
        <?php endforeach; ?>
    </datalist>

    <?php if (!$activePeriode): ?>
        <!-- EMPTY STATE -->
        <div class="skp-panel rounded-2xl p-8 sm:p-12 text-center max-w-2xl mx-auto mt-6">
            <div class="w-16 h-16 rounded-2xl bg-orange-500/10 text-orange-600 dark:text-orange-400 border border-orange-500/20 flex items-center justify-center mx-auto mb-5">
                <svg class="w-8 h-8" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z"/></svg>
            </div>
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">Belum Ada Periode Siaga SAR Khusus</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400 mt-2 max-w-lg mx-auto">
                Buat periode siaga (contoh: <strong>Nataru 2026/2027</strong>). Sistem otomatis menyiapkan <strong>7 Posko resmi KPP Kendari</strong> lengkap dengan pemetaan WA Gabungan (I&ndash;VII) dan format Laporan Harian PDF/QR A4.
            </p>
            <div class="mt-6">
                <button type="button" id="btnSkCreateFirstPeriode" class="skp-accent-btn inline-flex items-center gap-2 px-5 py-3 rounded-xl text-sm font-bold shadow-sm transition cursor-pointer">
                    <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                    <span>Buat Periode Nataru / Siaga Khusus</span>
                </button>
            </div>
        </div>
    <?php else: ?>
        <!-- UNIFIED COMMAND PANEL + FLUSH UNDERLINE TAB RAIL -->
        <section aria-label="Kontrol periode, status harian, dan navigasi modul Siaga SAR Khusus" class="skp-panel rounded-2xl overflow-visible">
            <!-- Baris 1: Periode + Pengaturan Popover | Tanggal & Status Terbit | 2 Aksi Utama -->
            <div class="px-4 sm:px-5 pt-4 pb-3.5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <!-- Kiri: Periode + Popover Pengaturan -->
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <label for="skPeriodeSelect" class="sr-only">Pilih Periode</label>
                    <select id="skPeriodeSelect" class="h-9 rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-3 text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 max-w-[260px] sm:max-w-xs truncate">
                        <?php foreach ($periodes as $pr): ?>
                            <option value="<?= (int)$pr['id_periode'] ?>" <?= (int)$pr['id_periode'] === $activeId ? 'selected' : '' ?>>
                                <?= e((string)$pr['nama_periode']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <details id="skSettingsMenu" class="relative">
                        <summary class="skp-ghost-btn inline-flex items-center gap-1.5 h-9 px-3 rounded-xl text-xs font-semibold cursor-pointer select-none transition">
                            <svg class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.343 3.94c.09-.542.56-.94 1.11-.94h1.093c.55 0 1.02.398 1.11.94l.149.894c.07.424.384.764.78.93.398.164.855.142 1.205-.108l.737-.527a1.125 1.125 0 0 1 1.45.12l.773.774c.39.389.44 1.002.12 1.45l-.527.737c-.25.35-.272.806-.107 1.204.165.397.505.71.93.78l.893.15c.543.09.94.559.94 1.109v1.094c0 .55-.397 1.02-.94 1.11l-.894.149c-.424.07-.764.383-.929.78-.165.398-.143.854.107 1.204l.527.738c.32.447.269 1.06-.12 1.45l-.774.773a1.125 1.125 0 0 1-1.449.12l-.738-.527c-.35-.25-.806-.272-1.203-.107-.398.165-.71.505-.781.929l-.149.894c-.09.542-.56.94-1.11.94h-1.094c-.55 0-1.019-.398-1.11-.94l-.148-.894c-.071-.424-.384-.764-.781-.93-.398-.164-.854-.142-1.204.108l-.738.527c-.447.32-1.06.269-1.45-.12l-.773-.774a1.125 1.125 0 0 1-.12-1.45l.527-.737c.25-.35.272-.806.108-1.204-.165-.397-.506-.71-.93-.78l-.894-.15c-.542-.09-.94-.56-.94-1.109v-1.094c0-.55.398-1.02.94-1.11l.894-.149c.424-.07.765-.383.93-.78.165-.398.143-.854-.108-1.204l-.526-.738a1.125 1.125 0 0 1 .12-1.45l.773-.773a1.125 1.125 0 0 1 1.45-.12l.737.527c.35.25.807.272 1.204.107.397-.165.71-.505.78-.929l.15-.894Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                            <span>Pengaturan</span>
                            <svg class="w-3 h-3 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <div class="absolute left-0 mt-1.5 w-52 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xl py-1.5 z-30 text-xs">
                            <button type="button" id="btnSkNewPeriode" class="w-full px-3.5 py-2 text-left font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2 cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-orange-500" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                                <span>Periode Baru</span>
                            </button>
                            <button type="button" id="btnSkEditPeriode" class="w-full px-3.5 py-2 text-left font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2 cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931Z"/></svg>
                                <span>Pengaturan Periode</span>
                            </button>
                            <button type="button" id="btnSkManagePosko" class="w-full px-3.5 py-2 text-left font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center gap-2 cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/></svg>
                                <span>Kelola Posko (<?= $totalPosko ?>)</span>
                            </button>
                        </div>
                    </details>
                </div>

                <!-- Tengah: Segmented Date Switcher + Badge Hari H + Status Terbit -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 overflow-hidden h-9">
                        <?php if ($canPrevDate): ?>
                            <a href="<?= e(BASE_URL . '/siaga_khusus.php?id_periode=' . $activeId . '&tanggal=' . rawurlencode($prevDate) . $tabSuffix) ?>"
                               class="inline-flex items-center justify-center w-8 h-full text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition border-r border-slate-300 dark:border-slate-600"
                               title="Hari sebelumnya" aria-label="Hari sebelumnya">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                            </a>
                        <?php else: ?>
                            <span aria-disabled="true"
                                  class="inline-flex items-center justify-center w-8 h-full text-slate-400 dark:text-slate-600 opacity-40 cursor-not-allowed select-none border-r border-slate-300 dark:border-slate-600"
                                  title="Batas awal periode (<?= e($periodeMinDate) ?>)" aria-label="Batas awal periode">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                            </span>
                        <?php endif; ?>
                        <label for="skDateInput" class="sr-only">Tanggal Laporan</label>
                        <input type="date" id="skDateInput" value="<?= e($selectedDate) ?>" min="<?= e($periodeMinDate) ?>" max="<?= e($periodeMaxDate) ?>" class="bg-transparent border-0 px-2.5 h-full text-xs sm:text-sm font-semibold text-slate-900 dark:text-slate-100 focus:ring-0">
                        <?php if ($canNextDate): ?>
                            <a href="<?= e(BASE_URL . '/siaga_khusus.php?id_periode=' . $activeId . '&tanggal=' . rawurlencode($nextDate) . $tabSuffix) ?>"
                               class="inline-flex items-center justify-center w-8 h-full text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-slate-700 transition border-l border-slate-300 dark:border-slate-600"
                               title="Hari berikutnya" aria-label="Hari berikutnya">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                            </a>
                        <?php else: ?>
                            <span aria-disabled="true"
                                  class="inline-flex items-center justify-center w-8 h-full text-slate-400 dark:text-slate-600 opacity-40 cursor-not-allowed select-none border-l border-slate-300 dark:border-slate-600"
                                  title="Batas akhir periode (<?= e($periodeMaxDate) ?>)" aria-label="Batas akhir periode">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
                            </span>
                        <?php endif; ?>
                    </div>

                    <span class="skp-num inline-flex items-center h-9 px-3 rounded-xl bg-orange-600 text-white text-xs font-black tracking-wide">
                        <?= e($labelHari) ?>
                    </span>

                    <?php if ($latestTerbit): ?>
                        <span class="inline-flex items-center h-9 rounded-xl bg-emerald-500/15 border border-emerald-500/25 overflow-hidden">
                            <span class="px-2.5 text-emerald-700 dark:text-emerald-300 text-xs font-bold whitespace-nowrap">
                                TERBIT v<?= (int)$latestTerbit['versi'] ?>
                            </span>
                            <?php if ($canDeletePublishedDoc): ?>
                                <button type="button"
                                        id="btnSkDelLatestTerbit"
                                        data-id-dokumen="<?= (int)$latestTerbit['id_dokumen'] ?>"
                                        data-versi="<?= (int)$latestTerbit['versi'] ?>"
                                        class="inline-flex items-center justify-center w-8 h-full border-l border-emerald-500/25 text-rose-600 dark:text-rose-400 hover:bg-rose-500/15 transition cursor-pointer"
                                        title="Hapus dokumen terbit v<?= (int)$latestTerbit['versi'] ?>"
                                        aria-label="Hapus dokumen terbit v<?= (int)$latestTerbit['versi'] ?>">
                                    <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                </button>
                            <?php endif; ?>
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center h-9 px-2.5 rounded-xl bg-amber-500/15 border border-amber-500/25 text-amber-700 dark:text-amber-300 text-xs font-bold whitespace-nowrap">
                            Draf
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Kanan: 2 Aksi Utama -->
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <?php if ($canModifySelectedDate): ?>
                        <button type="button" id="btnSkOpenSmartParse" class="skp-accent-btn inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition cursor-pointer whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            <span>Smart Ekstrak WA</span>
                        </button>
                    <?php endif; ?>
                    <a href="<?= e($dokumenUrl) ?>" class="skp-ghost-btn inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition whitespace-nowrap no-underline">
                        <svg class="w-3.5 h-3.5 text-indigo-500" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                        <span><?= $isReadOnlyPastDate ? 'Lihat A4 &amp; PDF/QR' : 'Editor A4 &amp; PDF/QR' ?></span>
                    </a>
                </div>
            </div>

            <!-- Baris 2: Strip Progress & Statistik Ringkas (Hairline) -->
            <div class="px-4 sm:px-5 py-2.5 border-t border-slate-100 dark:border-slate-800/80 bg-slate-50/70 dark:bg-slate-950/35 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex flex-wrap items-center gap-3 flex-1 min-w-[240px]">
                    <span class="font-semibold text-slate-700 dark:text-slate-200 whitespace-nowrap">
                        <?= e(SiagaKhususComposerService::formatTanggalIndo($selectedDate)) ?>
                    </span>
                    <?php if ($periodeMinDate !== '' && $periodeMaxDate !== ''): ?>
                        <span class="skp-num inline-flex items-center px-2 py-0.5 rounded-md bg-slate-200/70 dark:bg-slate-800 text-[10.5px] font-mono font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                            Rentang: <?= e($periodeMinDate) ?> s.d. <?= e($periodeMaxDate) ?>
                        </span>
                    <?php endif; ?>
                    <div class="flex items-center gap-2.5 flex-1 min-w-[160px] max-w-xs">
                        <div class="h-2 flex-1 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Kelengkapan laporan posko">
                            <div class="h-full rounded-full bg-orange-500 transition-all duration-300" style="width: <?= $pct ?>%;"></div>
                        </div>
                        <span class="skp-num font-mono text-[11px] font-bold text-orange-600 dark:text-orange-400 whitespace-nowrap">
                            <?= $filledPosko ?>/<?= $totalPosko ?> Posko (<?= $pct ?>%)
                        </span>
                    </div>
                </div>
                <div class="skp-num flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                    <span><strong class="font-mono text-slate-800 dark:text-slate-200"><?= $totalShiftsCount ?></strong> laporan masuk</span>
                    <span><strong id="skTopBarHadirCount" class="font-mono text-slate-800 dark:text-slate-200"><?= $attHadirTop ?></strong> personil hadir</span>
                    <span><strong class="font-mono text-slate-800 dark:text-slate-200"><?= $dokCountTotal ?></strong> dokumentasi</span>
                </div>
            </div>

            <?php if ($dateClampedNotice !== ''): ?>
                <div role="status" class="px-4 sm:px-5 py-2 border-t border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-200 text-xs font-medium">
                    <?= e($dateClampedNotice) ?>
                </div>
            <?php endif; ?>

            <?php if ($isReadOnlyPastDate): ?>
                <div id="skPastDateLockedBanner" role="status" class="px-4 sm:px-5 py-2.5 border-t border-amber-300/80 dark:border-amber-500/35 bg-amber-50 dark:bg-amber-500/10 text-amber-900 dark:text-amber-200 text-xs font-medium flex items-center gap-2">
                    <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                    <span><strong>Mode Lihat Saja (Hari Berlalu):</strong> Laporan pada tanggal <strong><?= e($selectedDate) ?></strong> sudah berlalu dan tidak dapat ditambah, diubah, atau dihapus oleh akun selain Administrator. Anda tetap dapat melihat data, menyalin teks WA, serta mencetak/mengunduh PDF.</span>
                </div>
            <?php endif; ?>

            <!-- Baris 3: Integrated Flush Underline Tab Rail -->
            <nav aria-label="Navigasi area kerja Siaga SAR Khusus" role="tablist" class="skp-tabs border-t border-slate-200/80 dark:border-slate-800 px-2 sm:px-3 flex items-center overflow-x-auto">
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'laporan' ? 'true' : 'false' ?>" data-tab-btn="laporan" class="sk-tab-btn <?= $activeTab === 'laporan' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25"/></svg>
                    <span>Laporan Posko</span>
                    <span class="skp-tab-count"><?= $totalShiftsCount ?></span>
                </button>
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'wa' ? 'true' : 'false' ?>" data-tab-btn="wa" class="sk-tab-btn <?= $activeTab === 'wa' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    <span>Teks WA</span>
                    <span class="skp-tab-count">I&ndash;<?= e(SiagaKhususComposerService::toRoman(max(1, $totalPosko))) ?></span>
                </button>
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'kehadiran' ? 'true' : 'false' ?>" data-tab-btn="kehadiran" class="sk-tab-btn <?= $activeTab === 'kehadiran' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>
                    <span>Daftar Hadir</span>
                    <span id="skTabHadCount" class="skp-tab-count"><?= $attHadirTop ?>/<?= $attTotalTop ?></span>
                </button>
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'jadwal' ? 'true' : 'false' ?>" data-tab-btn="jadwal" class="sk-tab-btn <?= $activeTab === 'jadwal' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <span>Jadwal &amp; Regu</span>
                    <span id="skTabJadwalCount" class="skp-tab-count"><?= $jadwalReguCount ?></span>
                </button>
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'dokumentasi' ? 'true' : 'false' ?>" data-tab-btn="dokumentasi" class="sk-tab-btn <?= $activeTab === 'dokumentasi' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 15-3.086-3.086a2 2 0 00-2.828 0L6 21"/></svg>
                    <span>Dokumentasi</span>
                    <span id="skDokTabBtnCount" class="skp-tab-count"><?= $dokCountTotal ?></span>
                </button>
                <button type="button" role="tab" aria-selected="<?= $activeTab === 'ringkasan' ? 'true' : 'false' ?>" data-tab-btn="ringkasan" class="sk-tab-btn <?= $activeTab === 'ringkasan' ? 'is-active' : '' ?>">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12"/></svg>
                    <span>Ringkasan Dokumen A&ndash;C</span>
                </button>
            </nav>
        </section>

        <!-- AREA KONTEN TERKELOMPOK (1 TAB AKTIF PER WAKTU) -->
        <section class="skp-panel rounded-2xl overflow-hidden">

            <!-- TAB 1: LAPORAN POSKO (INPUT & KELOLA PER REGU) -->
            <div data-tab-panel="laporan" class="<?= $activeTab === 'laporan' ? '' : 'hidden' ?> p-4 sm:p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2.5">
                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter status laporan posko">
                        <button type="button" data-posko-filter="all" class="sk-posko-filter-btn px-3 py-1 rounded-full text-xs font-bold bg-slate-900 text-white dark:bg-orange-600 cursor-pointer transition">
                            Semua (<?= $totalPosko ?>)
                        </button>
                        <button type="button" data-posko-filter="filled" class="sk-posko-filter-btn px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer transition">
                            Sudah Lapor (<?= $filledPosko ?>)
                        </button>
                        <button type="button" data-posko-filter="empty" class="sk-posko-filter-btn px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer transition">
                            Belum Lapor (<?= $missingPosko ?>)
                        </button>
                    </div>
                    <?php if ($canModifySelectedDate): ?>
                        <button type="button" id="btnSkAddShiftGeneric" class="skp-ghost-btn inline-flex items-center gap-1.5 h-8 px-3 rounded-xl text-xs font-bold text-orange-600 dark:text-orange-400 cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                            <span>Input Laporan Regu</span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5" id="skPoskoGrid">
                    <?php foreach ($poskos as $pk): ?>
                        <?php
                          $pid = (int)$pk['id_posko'];
                          $shifts = $laporanByPosko[$pid] ?? [];
                          $hasShift = !empty($shifts);
                          $rom = SiagaKhususComposerService::toRoman((int)$pk['urutan_wa']);
                          $tipePosko = strtolower((string)($pk['tipe_update'] ?? 'pelabuhan'));
                          $tipeBadgeClass = $tipePosko === 'wisata'
                              ? 'bg-teal-50 text-teal-700 border border-teal-200 dark:bg-teal-500/15 dark:text-teal-300 dark:border-teal-500/30'
                              : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';
                        ?>
                        <article data-posko-card data-posko-has-shift="<?= $hasShift ? '1' : '0' ?>"
                                 class="rounded-xl border <?= $hasShift ? 'border-emerald-300/80 dark:border-emerald-500/35' : 'border-slate-200 dark:border-slate-700/80' ?> bg-white dark:bg-slate-900/80 p-3.5 flex flex-col justify-between gap-3">
                            <div class="space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-900 text-white dark:bg-slate-700 text-[10px] font-black font-mono"><?= e($rom) ?></span>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 text-[10px] font-bold">PDF #<?= (int)$pk['grup_pdf_no'] ?></span>
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded <?= $tipeBadgeClass ?> text-[10px] font-semibold uppercase"><?= e(SiagaKhususModel::updateModeBadgeLabel($tipePosko)) ?></span>
                                        </div>
                                        <h3 class="text-xs sm:text-[13px] font-bold text-slate-900 dark:text-white leading-snug"><?= e((string)$pk['nama_unit_wa']) ?></h3>
                                        <?php if (!empty($pk['lokasi_default'])): ?>
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5"><?= e((string)$pk['lokasi_default']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <span class="shrink-0 w-2.5 h-2.5 rounded-full mt-1 <?= $hasShift ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' ?>" title="<?= $hasShift ? 'Sudah ada laporan' : 'Belum ada laporan' ?>"></span>
                                </div>

                                <?php if ($hasShift): ?>
                                    <div class="rounded-lg border border-slate-200/80 dark:border-slate-700/70 bg-slate-50/80 dark:bg-slate-800/40 divide-y divide-slate-200/80 dark:divide-slate-700/70 overflow-hidden">
                                        <?php foreach ($shifts as $sh): ?>
                                            <?php
                                              $lid = (int)$sh['id_laporan'];
                                              $reguDisplay = SiagaKhususModel::resolveReguLabel($sh);
                                              $shMode = strtolower((string)($sh['update_mode'] ?? 'pelabuhan'));
                                              $wKep = $shMode === 'wisata' ? SiagaKhususModel::normalizeWisataKepadatan((string)($sh['update']['kepadatan'] ?? 'Normal')) : '';
                                              $wKepClass = match ($wKep) {
                                                  'Sepi' => 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200',
                                                  'Normal' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300',
                                                  'Ramai' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300',
                                                  'Padat' => 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300',
                                                  default => '',
                                              };
                                              $shTempat = trim((string)($sh['tempat'] ?? ''));
                                              $metaParts = [];
                                              if ($shTempat !== '') $metaParts[] = $shTempat;
                                              $metaParts[] = count($sh['potensi'] ?? []) . ' potensi';
                                              $metaParts[] = count($sh['alut'] ?? []) . ' alut';
                                              $metaParts[] = count($sh['dokumentasi'] ?? []) . ' kolase';
                                            ?>
                                            <div class="px-2.5 py-2 flex items-center justify-between gap-2 text-xs">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-1.5 font-bold text-slate-800 dark:text-slate-100">
                                                        <span class="truncate"><?= e($reguDisplay) ?></span>
                                                        <span class="skp-num font-mono font-semibold text-[11px] text-slate-500 dark:text-slate-400">&bull; <?= e((string)$sh['waktu_mulai']) ?>&ndash;<?= e((string)$sh['waktu_selesai']) ?></span>
                                                        <?php if ($wKep !== ''): ?>
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold <?= $wKepClass ?>"><?= e($wKep) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="text-[10.5px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                                        <?= e(implode(' • ', $metaParts)) ?>
                                                    </div>
                                                </div>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <button type="button" class="sk-btn-preview-unit inline-flex items-center gap-1 h-7 px-2 rounded-md bg-emerald-500/15 hover:bg-emerald-600 text-emerald-700 dark:text-emerald-300 hover:text-white text-[10px] font-bold transition cursor-pointer" data-id="<?= $lid ?>" title="Pratinjau &amp; Salin WA Unit">
                                                        <svg class="w-3 h-3 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        <span>WA</span>
                                                    </button>
                                                    <?php if ($canModifySelectedDate): ?>
                                                        <button type="button" class="sk-btn-edit-shift inline-flex items-center gap-1 h-7 px-2 rounded-md bg-slate-200/80 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-[10px] font-bold transition cursor-pointer" data-id="<?= $lid ?>">
                                                            <svg class="w-3 h-3 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L18 8.625"/></svg>
                                                            <span>Edit</span>
                                                        </button>
                                                        <button type="button" class="sk-btn-del-shift inline-flex items-center justify-center w-7 h-7 rounded-md text-rose-600 dark:text-rose-400 hover:bg-rose-500/15 transition cursor-pointer" data-id="<?= $lid ?>" title="Hapus Laporan" aria-label="Hapus laporan <?= e($reguDisplay) ?>">
                                                            <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-[11px] italic text-slate-400 dark:text-slate-500">Belum ada laporan regu untuk tanggal ini.</p>
                                <?php endif; ?>
                            </div>

                            <?php if ($canModifySelectedDate): ?>
                                <button type="button" class="sk-btn-add-posko-shift w-full h-8 rounded-lg border border-dashed border-orange-400/70 hover:bg-orange-50 dark:hover:bg-orange-500/10 text-xs font-bold text-orange-600 dark:text-orange-400 transition cursor-pointer inline-flex items-center justify-center gap-1" data-posko-id="<?= $pid ?>">
                                    <svg class="w-3 h-3" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                                    <span>Tambah Laporan Regu</span>
                                </button>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- TAB 2: PUSAT TEKS WHATSAPP -->
            <div data-tab-panel="wa" class="<?= $activeTab === 'wa' ? '' : 'hidden' ?> p-4 sm:p-5">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                    <!-- Kiri: WA Gabungan -->
                    <div class="lg:col-span-8 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">WA Gabungan Posko (I&ndash;<?= e(SiagaKhususComposerService::toRoman(max(1, $totalPosko))) ?>)</h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Siap salin ke grup pimpinan; otomatis tergabung dari seluruh laporan regu masuk.</p>
                            </div>
                            <button type="button" id="btnSkCopyWaPanel" class="inline-flex items-center gap-1.5 h-8 px-3.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition cursor-pointer">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="13" height="13" x="9" y="9" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                <span>Salin WA Gabungan</span>
                            </button>
                        </div>
                        <pre id="skWaGabunganPre" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-200 p-4 text-xs font-mono whitespace-pre-wrap leading-relaxed max-h-[600px] overflow-y-auto"><?= e($waGabungan) ?></pre>
                    </div>

                    <!-- Kanan: Salin Cepat WA per Unit & Kehadiran -->
                    <aside class="lg:col-span-4 space-y-3">
                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 p-3.5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">WA Rekap Kehadiran</h3>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" id="btnSkOpenWaKehadiranFromWaTab" class="inline-flex items-center gap-1 h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition cursor-pointer">
                                        Pratinjau
                                    </button>
                                    <button type="button" id="btnSkCopyWaKehadiranFromWaTab" class="inline-flex items-center gap-1 h-7 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold transition cursor-pointer">
                                        Salin
                                    </button>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                Format absensi tanpa gelar akademik (<span id="skWaTabHadirCount" class="skp-num font-mono font-semibold"><?= $attHadirTop ?></span> hadir dari <span id="skWaTabTotalCount" class="skp-num font-mono font-semibold"><?= $attTotalTop ?></span> tercatat).
                            </p>
                        </div>

                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 overflow-hidden">
                            <div class="px-3.5 py-2.5 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50">
                                <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">WA per Unit / Regu</h3>
                            </div>
                            <?php if (empty($allLaporan)): ?>
                                <p class="px-3.5 py-4 text-xs italic text-slate-400">Belum ada laporan regu masuk hari ini.</p>
                            <?php else: ?>
                                <div class="divide-y divide-slate-200 dark:divide-slate-800 max-h-[460px] overflow-y-auto">
                                    <?php foreach ($poskos as $pk): ?>
                                        <?php
                                            $pid = (int)$pk['id_posko'];
                                            $shifts = $laporanByPosko[$pid] ?? [];
                                            if (empty($shifts)) continue;
                                            $rom = SiagaKhususComposerService::toRoman((int)$pk['urutan_wa']);
                                        ?>
                                        <?php foreach ($shifts as $sh): ?>
                                            <?php
                                                $reguWa = SiagaKhususModel::resolveReguLabel($sh);
                                                $tempatWa = trim((string)($sh['tempat'] ?? ''));
                                                $subWa = $reguWa . ($tempatWa !== '' && strcasecmp($tempatWa, $reguWa) !== 0 ? ' • ' . $tempatWa : '');
                                            ?>
                                            <div class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                                <div class="min-w-0">
                                                    <div class="font-semibold text-slate-800 dark:text-slate-100 truncate">
                                                        <span class="font-mono text-orange-600 dark:text-orange-400 mr-1"><?= e($rom) ?>.</span><?= e((string)$pk['nama_unit_wa']) ?>
                                                    </div>
                                                    <div class="text-[10.5px] text-slate-500 dark:text-slate-400 truncate">
                                                        <?= e($subWa) ?> &bull; <?= e((string)$sh['waktu_mulai']) ?>&ndash;<?= e((string)$sh['waktu_selesai']) ?>
                                                    </div>
                                                </div>
                                                <div class="flex items-center gap-1.5 shrink-0">
                                                    <button type="button" class="sk-btn-preview-unit inline-flex items-center gap-1 h-7 px-2.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-[11px] font-semibold transition cursor-pointer" data-id="<?= (int)$sh['id_laporan'] ?>">
                                                        Pratinjau
                                                    </button>
                                                    <button type="button" class="sk-btn-copy-unit h-7 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-[11px] font-bold transition cursor-pointer" data-id="<?= (int)$sh['id_laporan'] ?>">
                                                        Salin
                                                    </button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </aside>
                </div>
            </div>

            <!-- TAB 3: RINGKASAN DOKUMEN A-C -->
            <div data-tab-panel="ringkasan" class="<?= $activeTab === 'ringkasan' ? '' : 'hidden' ?> p-4 sm:p-5 space-y-5">
                <div class="rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/50 dark:bg-indigo-950/20 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div class="text-indigo-900 dark:text-indigo-200">
                        Ringkasan isi Bagian <strong>A</strong> (Mobile Rescue Team) dan <strong>C</strong> (Pelaksanaan Operasi SAR). Dokumentasi dikelola di tab <strong>Dokumentasi</strong>, dan tata letak Bagian A&ndash;D disunting di Editor A4.
                    </div>
                    <a href="<?= e($dokumenUrl) ?>" class="inline-flex items-center gap-1.5 h-8 px-3.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-bold transition no-underline shrink-0">
                        <span>Buka Editor A4 / PDF</span>
                    </a>
                </div>

                <?php if ($docPreview): ?>
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-2">A. Mobile Rescue Team (<?= count($docPreview['bagian_a'] ?? []) ?> Grup PDF)</h3>
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <table class="w-full text-xs">
                                <thead class="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                    <tr>
                                        <th class="px-3 py-2 text-left">No</th>
                                        <th class="px-3 py-2 text-left">Lokasi</th>
                                        <th class="px-3 py-2 text-left">ATD&ndash;ATA</th>
                                        <th class="px-3 py-2 text-left">Alut</th>
                                        <th class="px-3 py-2 text-left">Personil</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-700/80">
                                    <?php foreach (($docPreview['bagian_a'] ?? []) as $ra): ?>
                                        <tr>
                                            <td class="px-3 py-2 font-bold"><?= (int)$ra['no'] ?></td>
                                            <td class="px-3 py-2 font-semibold"><?= e((string)$ra['lokasi']) ?></td>
                                            <td class="px-3 py-2"><?= e((string)$ra['atd_ata']) ?></td>
                                            <td class="px-3 py-2"><?= count($ra['alut'] ?? []) ?> item</td>
                                            <td class="px-3 py-2"><?= !empty($ra['personil']) ? e(implode(', ', $ra['personil'])) : '-' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">C. Pelaksanaan Operasi SAR (Otomatis dari DB)</h3>
                            <a href="<?= e($dokumenUrl) ?>" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Atur YA/TDK di Editor &rarr;</a>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <table class="w-full text-xs">
                                <thead class="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Kategori</th>
                                        <th class="px-3 py-2 text-left">Operasi</th>
                                        <th class="px-3 py-2 text-center">Korban</th>
                                        <th class="px-3 py-2 text-center">Siaga Khusus</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 dark:divide-slate-700/80">
                                    <?php foreach (($docPreview['bagian_c'] ?? []) as $gc): ?>
                                        <?php if (empty($gc['items'])): ?>
                                            <tr>
                                                <td class="px-3 py-2 font-semibold"><?= e((string)$gc['kategori']) ?></td>
                                                <td colspan="3" class="px-3 py-2 italic text-slate-400">NIHIL</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($gc['items'] as $op): ?>
                                                <?php
                                                    $kbOp = is_array($op['korban'] ?? null) ? $op['korban'] : [];
                                                    $kbBadges = [];
                                                    if ((int)($kbOp['s'] ?? 0) > 0) $kbBadges[] = 'S:' . (int)$kbOp['s'];
                                                    if ((int)($kbOp['md'] ?? 0) > 0) $kbBadges[] = 'MD:' . (int)$kbOp['md'];
                                                    if ((int)($kbOp['dp'] ?? 0) > 0) $kbBadges[] = 'DP:' . (int)$kbOp['dp'];
                                                    if ((int)($kbOp['h'] ?? 0) > 0) $kbBadges[] = 'H:' . (int)$kbOp['h'];
                                                ?>
                                                <tr>
                                                    <td class="px-3 py-2 font-semibold"><?= e((string)$gc['kategori']) ?></td>
                                                    <td class="px-3 py-2"><?= e((string)$op['nama_operasi']) ?> (H.<?= (int)$op['hari_ke'] ?>)</td>
                                                    <td class="px-3 py-2 text-center">
                                                        <div class="font-bold"><?= (int)($kbOp['jml'] ?? 0) ?></div>
                                                        <?php if (!empty($kbBadges)): ?>
                                                            <div class="mt-0.5 flex flex-wrap justify-center gap-1 text-[10px] font-mono">
                                                                <?php foreach ($kbBadges as $bdg): ?>
                                                                    <?php
                                                                        $bdgCls = str_starts_with($bdg, 'S:')
                                                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                                            : (str_starts_with($bdg, 'MD:')
                                                                                ? 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300'
                                                                                : (str_starts_with($bdg, 'H:')
                                                                                    ? 'bg-slate-200 text-slate-800 dark:bg-slate-700 dark:text-slate-200'
                                                                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'));
                                                                    ?>
                                                                    <span class="px-1.5 py-0.5 rounded font-bold <?= $bdgCls ?>"><?= e($bdg) ?></span>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="px-3 py-2 text-center font-bold"><?= e((string)$op['siaga_khusus']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TAB 4: DAFTAR HADIR & ACUAN JADWAL -->
            <div data-tab-panel="kehadiran" class="<?= $activeTab === 'kehadiran' ? '' : 'hidden' ?> p-4 sm:p-5 space-y-3.5">
                <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 p-3 flex flex-col gap-3">
                    <div class="skp-num flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span id="skAttSourceBadge" class="px-2.5 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-500/20 font-bold text-indigo-800 dark:text-indigo-300">
                            <?= (($dailyAttendance['source_mode'] ?? 'kosong') === 'laporan') ? 'Sumber: Laporan Regu' : 'Sumber: Jadwal Piket' ?>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-bold text-slate-700 dark:text-slate-200">
                            Tercatat: <span id="skAttTotal"><?= $attTotalTop ?></span>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-100 dark:bg-emerald-500/20 font-bold text-emerald-800 dark:text-emerald-300">
                            Hadir: <span id="skAttHadir"><?= $attHadirTop ?></span>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-500/20 font-bold text-amber-800 dark:text-amber-300">
                            Sakit/Cuti/Izin/DL: <span id="skAttAbsen"><?= (int)($dailyAttendance['summary']['total_tidak_hadir'] ?? 0) ?></span>
                        </span>
                        <span id="skAttAuditWrap" class="<?= (int)($dailyAttendance['summary']['total_jadwal_seharusnya'] ?? 0) > 0 ? 'inline-flex' : 'hidden' ?> flex-wrap items-center gap-1.5">
                            <span class="skp-badge-sesuai px-2.5 py-1 rounded-lg font-semibold">
                                Sesuai Jadwal: <span id="skAttSesuai"><?= (int)($dailyAttendance['summary']['total_sesuai_jadwal'] ?? 0) ?></span>
                            </span>
                            <span class="skp-badge-pengganti px-2.5 py-1 rounded-lg font-semibold">
                                Pengganti: <span id="skAttPengganti"><?= (int)($dailyAttendance['summary']['total_pengganti'] ?? 0) ?></span>
                            </span>
                            <button type="button" id="btnSkJumpScheduleRef" class="skp-badge-belum px-2.5 py-1 rounded-lg font-semibold cursor-pointer transition hover:opacity-90">
                                Jadwal Belum Tercatat/Berhalangan: <span id="skAttBelum"><?= (int)($dailyAttendance['summary']['total_belum_tercatat'] ?? 0) ?></span>
                            </button>
                        </span>
                    </div>

                    <div class="pt-2.5 border-t border-slate-200/80 dark:border-slate-700/80 flex flex-wrap items-center gap-2 text-xs">
                        <?php if ($canModifySelectedDate): ?>
                            <button type="button" id="btnSkAddPersonil" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-slate-900 hover:bg-slate-800 dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 font-bold cursor-pointer transition">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                                <span>Tambah Personil</span>
                            </button>
                        <?php endif; ?>
                        <button type="button" id="btnSkOpenWaKehadiranModal" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                            <span>Lihat Laporan WA</span>
                        </button>
                        <span class="hidden sm:inline-block w-px h-5 bg-slate-300 dark:bg-slate-700 mx-0.5" aria-hidden="true"></span>
                        <button type="button" id="btnSkOpenJadwal" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-indigo-300 dark:border-indigo-500/50 bg-white dark:bg-slate-900 hover:bg-indigo-50 dark:hover:bg-indigo-500/15 text-indigo-700 dark:text-indigo-200 font-semibold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>Matriks Jadwal &amp; Regu</span>
                        </button>
                        <button type="button" id="btnSkOpenImportJadwal" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-violet-300 dark:border-violet-500/50 bg-white dark:bg-slate-900 hover:bg-violet-50 dark:hover:bg-violet-500/15 text-violet-700 dark:text-violet-200 font-semibold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                            <span>Smart Analis Jadwal</span>
                        </button>
                        <?php if ($canModifySelectedDate): ?>
                            <button type="button" id="btnSkReconcileAttendance" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-violet-600 hover:bg-violet-500 text-white font-semibold cursor-pointer transition">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                                <span>Smart Analis &amp; Rapikan</span>
                            </button>
                            <button type="button" id="btnSkSaveKehadiran" class="skp-accent-btn sm:ml-auto inline-flex items-center gap-1.5 h-8 px-3.5 rounded-lg font-bold cursor-pointer transition">
                                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                                <span>Simpan Kehadiran</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Bilah Filter Satuan / Pos & Pencarian Cepat -->
                <div id="skAttToolbarBar" class="flex flex-wrap items-center justify-between gap-2.5 text-xs">
                    <div id="skAttCategoryFilterBar" class="flex flex-wrap items-center gap-2">
                        <label for="skAttUnitFilter" class="font-bold text-slate-600 dark:text-slate-300 whitespace-nowrap">Satuan / Pos:</label>
                        <select id="skAttUnitFilter" aria-label="Filter satuan atau pos daftar hadir" class="skp-search-input rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100 min-w-[220px] max-w-full">
                            <option value="ALL">Semua Satuan / Pos</option>
                        </select>
                    </div>
                    <div class="relative w-full sm:w-64">
                        <svg class="w-3.5 h-3.5 text-slate-400 pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3"/></svg>
                        <label for="skAttSearchInput" class="sr-only">Cari nama personil atau regu</label>
                        <input type="search" id="skAttSearchInput" placeholder="Cari nama personil atau regu..." class="skp-search-input w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 pl-8 pr-3 text-xs text-slate-900 dark:text-slate-100">
                    </div>
                </div>

                <!-- Bilah Aksi Bulk Delete (Muncul saat >= 1 personil dipilih) -->
                <div id="skAttBulkBar" class="hidden rounded-xl border border-rose-200 dark:border-rose-500/35 bg-rose-50 dark:bg-rose-500/10 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs" role="status">
                    <span class="font-bold text-rose-800 dark:text-rose-200">
                        <span id="skAttBulkCount" class="skp-num font-mono">0</span> personil dipilih
                    </span>
                    <div class="flex items-center gap-2">
                        <button type="button" id="btnSkBulkClearAtt" class="h-7 px-3 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer transition hover:bg-slate-100 dark:hover:bg-slate-800">
                            Batal Pilih
                        </button>
                        <button type="button" id="btnSkBulkDeleteAtt" class="inline-flex items-center gap-1.5 h-7 px-3 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                            <span>Hapus Terpilih</span>
                        </button>
                    </div>
                </div>

                <div class="space-y-3">
                    <div id="skKehadiranContainer" class="space-y-3 text-xs"></div>
                    <div id="skScheduleRefContainer" class="space-y-2 text-xs"></div>
                </div>
            </div>

            <!-- TAB 4: JADWAL, REGU & MONITORING SHIFT -->
            <?php include __DIR__ . '/partials/tab_jadwal.php'; ?>

            <!-- TAB 5: SUB-HALAMAN KHUSUS DOKUMENTASI -->
            <?php include __DIR__ . '/partials/tab_dokumentasi.php'; ?>
        </section>
    <?php endif; ?>
</div>

<!-- MODAL 1: BUAT / EDIT PERIODE -->
<div id="skModalPeriode" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalPeriodeTitle">
    <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xl">
        <div class="sticky top-0 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalPeriodeTitle" class="text-base font-bold text-slate-900 dark:text-white">Periode Siaga SAR Khusus</h3>
            <button type="button" data-close-modal="skModalPeriode" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <form id="skFormPeriode" class="p-5 space-y-4 text-sm">
            <input type="hidden" name="id_periode" id="skPerId" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerNama">Nama Periode *</label>
                    <input type="text" id="skPerNama" name="nama_periode" required placeholder="Siaga SAR Khusus Nataru 2026/2027" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerJudul">Judul Dokumen PDF (Huruf Kapital)</label>
                    <input type="text" id="skPerJudul" name="judul_dokumen" placeholder="SIAGA SAR KHUSUS NATAL 2026 DAN TAHUN BARU 2027" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerMulai">Tanggal Mulai *</label>
                    <input type="date" id="skPerMulai" name="tanggal_mulai" required class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerSelesai">Tanggal Selesai *</label>
                    <input type="date" id="skPerSelesai" name="tanggal_selesai" required class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerPuncak">Tanggal Puncak / Hari H (untuk label H-7, H, H+2)</label>
                    <input type="date" id="skPerPuncak" name="tanggal_puncak" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerDasar">Dasar Kegiatan (1 poin per baris)</label>
                    <textarea id="skPerDasar" name="dasar_kegiatan" rows="3" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2 text-xs"></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerPejabatPreset">Pilih Pejabat Penandatangan (dari Master Pejabat)</label>
                    <select id="skPerPejabatPreset" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-xs">
                        <option value="">-- Pilih / Isi Manual di Bawah --</option>
                        <?php foreach ($pejabatList as $pj): ?>
                            <option value="<?= e((string)$pj['id']) ?>"
                                data-nama="<?= e((string)($pj['nama'] ?? '')) ?>"
                                data-pangkat="<?= e((string)($pj['pangkat'] ?? '')) ?>"
                                data-jabatan="<?= e((string)($pj['jabatan'] ?? '')) ?>">
                                <?= e((string)($pj['nama'] ?? '')) ?> (<?= e((string)($pj['jabatan'] ?? '')) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerPejNama">Nama Kakansar / Penandatangan</label>
                    <input type="text" id="skPerPejNama" name="pejabat_nama" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerPejPangkat">Pangkat / Golongan</label>
                    <input type="text" id="skPerPejPangkat" name="pejabat_pangkat" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold mb-1 text-slate-700 dark:text-slate-300" for="skPerPejJabatan">Jabatan Penandatangan</label>
                    <input type="text" id="skPerPejJabatan" name="pejabat_jabatan" placeholder="Kepala Kantor Pencarian dan Pertolongan Kendari" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
            </div>
            <div class="pt-3 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2">
                <button type="button" data-close-modal="skModalPeriode" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-semibold cursor-pointer">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold cursor-pointer">Simpan Periode</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: KELOLA POSKO -->
<div id="skModalPosko" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/60 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalPoskoTitle">
    <div class="w-full max-w-4xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-xl">
        <div class="sticky top-0 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalPoskoTitle" class="text-base font-bold text-slate-900 dark:text-white">Kelola Posko &amp; Pemetaan Grup PDF</h3>
            <button type="button" data-close-modal="skModalPosko" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <div class="p-5 space-y-5 text-xs">
            <p class="text-slate-500 dark:text-slate-400">Posko dengan <strong>No. Grup PDF</strong> sama (contoh: KPP Kendari &amp; KN. SAR Pacitan sama-sama <strong>#1</strong>) tampil terpisah di WA Gabungan namun digabung dalam 1 baris pada Tabel A &amp; B PDF resmi.</p>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <table class="w-full">
                    <thead class="bg-slate-100 dark:bg-slate-800">
                        <tr>
                            <th class="px-2.5 py-2 text-left">WA</th>
                            <th class="px-2.5 py-2 text-left">Nama Unit WA</th>
                            <th class="px-2.5 py-2 text-center">PDF #</th>
                            <th class="px-2.5 py-2 text-left">Tipe</th>
                            <th class="px-2.5 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="skPoskoTableBody" class="divide-y divide-slate-200 dark:divide-slate-700/80"></tbody>
                </table>
            </div>

            <form id="skFormPosko" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 p-4 space-y-3">
                <div class="font-bold text-slate-800 dark:text-slate-100" id="skFormPoskoHeading">Tambah Posko Baru</div>
                <input type="hidden" id="skPoskoId" value="0">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block font-bold mb-1" for="skPoskoUrutan">Urutan WA</label>
                        <input type="number" id="skPoskoUrutan" min="1" value="1" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold mb-1" for="skPoskoNamaWa">Nama Unit WA *</label>
                        <input type="text" id="skPoskoNamaWa" required class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="block font-bold mb-1" for="skPoskoTipe">Tipe Update</label>
                        <select id="skPoskoTipe" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                            <option value="bandara">Bandara</option>
                            <option value="pelabuhan" selected>Pelabuhan</option>
                            <option value="terminal">Terminal</option>
                            <option value="wisata">Objek Wisata / Pantai Wisata</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1" for="skPoskoGrupNo">No. Grup PDF</label>
                        <input type="number" id="skPoskoGrupNo" min="1" value="1" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold mb-1" for="skPoskoGrupNama">Nama Grup PDF</label>
                        <input type="text" id="skPoskoGrupNama" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="block font-bold mb-1" for="skPoskoLabelPers">Label Personil PDF</label>
                        <input type="text" id="skPoskoLabelPers" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold mb-1" for="skPoskoLokasi">Lokasi Default</label>
                        <input type="text" id="skPoskoLokasi" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-bold mb-1" for="skPoskoPatroli">Keterangan Patroli Default</label>
                        <input type="text" id="skPoskoPatroli" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-4">
                        <label class="block font-bold mb-1" for="skPoskoSubWa">Sub-judul WA (Opsional)</label>
                        <input type="text" id="skPoskoSubWa" placeholder="Opsional (catatan internal posko)" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" id="btnSkResetPoskoForm" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 cursor-pointer">Reset</button>
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-white font-bold cursor-pointer">Simpan Posko</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 3: INPUT / EDIT LAPORAN REGU + SMART EKSTRAK WA -->
<div id="skModalLaporan" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="skModalLaporanTitle">
    <div class="w-full max-w-4xl max-h-[92vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 z-10 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalLaporanTitle" class="text-base font-bold text-slate-900 dark:text-white">Input Laporan Regu / Posko</h3>
            <button type="button" data-close-modal="skModalLaporan" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>

        <form id="skFormLaporan" class="p-5 space-y-5 text-xs">
            <input type="hidden" id="skLapId" value="0">
            <input type="hidden" id="skLapShiftKe" value="0">

            <!-- PANEL SMART PARSE TEKS WA -->
            <div class="rounded-xl border border-amber-400/60 bg-amber-50/70 dark:bg-amber-500/10 p-3.5 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 font-bold text-amber-900 dark:text-amber-300">
                            <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            <span>Smart Ekstrak Teks WhatsApp Lapangan</span>
                        </span>
                        <?php if (!empty($aiStatus['configured'])): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-300 text-[10px] font-bold">
                                Smart Analis Aktif: <?= e((string)$aiStatus['provider_label']) ?>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300 text-[10px] font-semibold">
                                Mode Cepat Lokal (Regex)
                            </span>
                        <?php endif; ?>
                    </div>
                    <button type="button" id="btnSkCopyPrev" class="px-3 py-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">
                        Salin Pola Kemarin
                    </button>
                </div>
                <label for="skRawWaText" class="sr-only">Teks laporan WA lapangan</label>
                <textarea id="skRawWaText" rows="4" placeholder="Tempel laporan WA dari Posko/KN/USS di sini, lalu pilih Ekstrak Cepat (Lokal) atau Smart Ekstrak..." class="w-full rounded-lg border border-amber-300 dark:border-amber-500/40 bg-white dark:bg-slate-900 p-2.5 font-mono text-[11px]"></textarea>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-700 dark:text-slate-300 cursor-pointer select-none">
                        <input type="checkbox" id="skParseAllowChangePosko" class="rounded border-slate-400 text-orange-600 focus:ring-orange-500">
                        <span>Izinkan ubah posko otomatis dari teks WA</span>
                    </label>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btnSkRunParse" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            <span>Ekstrak Cepat (Lokal)</span>
                        </button>
                        <button type="button" id="btnSkRunParseAi" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white font-bold cursor-pointer transition">
                            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                            <span>Smart Ekstrak</span>
                        </button>
                    </div>
                </div>
                <div id="skParseFeedback" class="text-[11px] text-amber-800 dark:text-amber-300"></div>
            </div>

            <!-- IDENTITAS LAPORAN -->
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <div class="sm:col-span-2">
                    <label class="block font-bold mb-1" for="skLapPosko">Posko / Unit *</label>
                    <select id="skLapPosko" required class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                        <?php foreach ($poskos as $pk): ?>
                            <option value="<?= (int)$pk['id_posko'] ?>" data-tipe="<?= e((string)$pk['tipe_update']) ?>" data-lokasi="<?= e((string)$pk['lokasi_default']) ?>" data-patroli="<?= e((string)$pk['patroli_default']) ?>">
                                <?= e(SiagaKhususComposerService::toRoman((int)$pk['urutan_wa']) . '. ' . $pk['nama_unit_wa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapTanggal">Tanggal *</label>
                    <input type="date" id="skLapTanggal" required value="<?= e($selectedDate) ?>" min="<?= e($lapMinDate) ?>" max="<?= e($periodeMaxDate) ?>" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                    <?php if ($periodeMinDate !== '' && $periodeMaxDate !== ''): ?>
                        <p class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">Batas periode: <?= e($periodeMinDate) ?> s.d. <?= e($periodeMaxDate) ?></p>
                    <?php endif; ?>
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapRegu">Regu / Tim</label>
                    <input type="text" id="skLapRegu" placeholder="ALFA / BRAVO / Tim Rescue" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapMulai">Jam Mulai</label>
                    <input type="text" id="skLapMulai" value="08.00" placeholder="08.00" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapSelesai">Jam Selesai</label>
                    <input type="text" id="skLapSelesai" value="16.00" placeholder="16.00" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapRenops">Status Renops</label>
                    <input type="text" id="skLapRenops" value="Sesuai" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapCuaca">Cuaca</label>
                    <input type="text" id="skLapCuaca" value="Cerah" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold mb-1" for="skLapTempat">Tempat / Lokasi Posko</label>
                    <input type="text" id="skLapTempat" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold mb-1" for="skLapPatroli">Keterangan Patroli (Tabel A)</label>
                    <input type="text" id="skLapPatroli" placeholder="Patroli Ke Pelabuhan / Pantai Wisata..." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
            </div>

            <!-- TIMELINE -->
            <div class="space-y-2 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Timeline Kegiatan</span>
                    <button type="button" id="btnSkAddTimeline" class="text-orange-600 dark:text-orange-400 font-bold cursor-pointer">+ Tambah Baris</button>
                </div>
                <div id="skTimelineList" class="space-y-1.5"></div>
            </div>

            <!-- POTENSI -->
            <div class="space-y-2 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Potensi Yang Terlibat</span>
                    <button type="button" id="btnSkAddPotensi" class="text-orange-600 dark:text-orange-400 font-bold cursor-pointer">+ Tambah Instansi</button>
                </div>
                <div id="skPotensiList" class="space-y-1.5"></div>
            </div>

            <!-- PERSONIL -->
            <div class="border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex items-center justify-between mb-1">
                    <label class="block font-bold" for="skLapPersonilNama">Daftar Nama Personil (1 nama per baris)</label>
                    <button type="button" id="btnSkLoadRosterToday" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">
                        Muat Petugas Terjadwal Hari Ini
                    </button>
                </div>
                <textarea id="skLapPersonilNama" rows="3" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5"></textarea>
            </div>

            <!-- UPDATE ADAPTIF -->
            <div class="space-y-3 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="skLapUpdateMode" class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Update Situasi Lapangan</label>
                    <select id="skLapUpdateMode" class="rounded-lg border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-2.5 py-1 font-semibold">
                        <option value="bandara">Bandara (Pesawat/Penumpang)</option>
                        <option value="pelabuhan">Pelabuhan (Daftar Kapal)</option>
                        <option value="terminal">Terminal (Narasi)</option>
                        <option value="wisata">Objek Wisata / Pantai Wisata (Kepadatan)</option>
                    </select>
                </div>

                <!-- Mode Bandara -->
                <div id="skUpdBandara" class="hidden grid-cols-2 sm:grid-cols-3 gap-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3">
                    <div><label for="skBdrDatangPes" class="block font-semibold mb-1">Datang Pesawat</label><input type="text" id="skBdrDatangPes" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div><label for="skBdrDatangPnp" class="block font-semibold mb-1">Datang Penumpang</label><input type="text" id="skBdrDatangPnp" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div><label for="skBdrExtraPes" class="block font-semibold mb-1">Extra Pesawat</label><input type="text" id="skBdrExtraPes" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div><label for="skBdrBrktPes" class="block font-semibold mb-1">Berangkat Pesawat</label><input type="text" id="skBdrBrktPes" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div><label for="skBdrBrktPnp" class="block font-semibold mb-1">Berangkat Penumpang</label><input type="text" id="skBdrBrktPnp" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div><label for="skBdrExtraPnp" class="block font-semibold mb-1">Extra Penumpang</label><input type="text" id="skBdrExtraPnp" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                    <div class="col-span-2 sm:col-span-3"><label for="skBdrCatatan" class="block font-semibold mb-1">Catatan</label><input type="text" id="skBdrCatatan" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5"></div>
                </div>

                <!-- Mode Pelabuhan -->
                <div id="skUpdPelabuhan" class="space-y-2 rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3">
                    <div class="flex justify-between items-center">
                        <span class="font-semibold">Daftar Kapal Tiba / Berangkat</span>
                        <button type="button" id="btnSkAddKapal" class="text-orange-600 dark:text-orange-400 font-bold cursor-pointer">+ Tambah Kapal</button>
                    </div>
                    <div id="skKapalList" class="space-y-2"></div>
                    <div>
                        <label for="skPlbCatatan" class="block font-semibold mb-1">Catatan Pelabuhan</label>
                        <input type="text" id="skPlbCatatan" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                </div>

                <!-- Mode Terminal -->
                <div id="skUpdTerminal" class="hidden rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3">
                    <label for="skTrmNarasi" class="block font-semibold mb-1">Narasi Situasi Terminal / Darat</label>
                    <textarea id="skTrmNarasi" rows="3" placeholder="Arus lalu lintas terpantau normal, aman dan terkendali." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 p-2.5"></textarea>
                </div>

                <!-- Mode Objek Wisata / Pantai Wisata -->
                <div id="skUpdWisata" class="hidden space-y-3 rounded-xl bg-slate-50 dark:bg-slate-800/50 p-3">
                    <div>
                        <span class="block font-semibold mb-1.5">Tingkat Kepadatan Pengunjung</span>
                        <input type="hidden" id="skWstKepadatan" value="Normal">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2" role="radiogroup" aria-label="Tingkat kepadatan pengunjung">
                            <?php foreach (SiagaKhususModel::WISATA_KEPADATAN_LEVELS as $lvl): ?>
                                <button type="button" data-wisata-kepadatan="<?= e($lvl) ?>" role="radio" aria-checked="<?= $lvl === 'Normal' ? 'true' : 'false' ?>"
                                        class="sk-wst-level-btn h-9 rounded-lg border text-xs font-bold transition cursor-pointer">
                                    <?= e($lvl) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div>
                        <label for="skWstKeterangan" class="block font-semibold mb-1">Keterangan Pemantauan (Opsional)</label>
                        <textarea id="skWstKeterangan" rows="2" placeholder="Aktivitas pengunjung terpantau aman, imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 p-2.5"></textarea>
                        <p class="mt-1 text-[10.5px] text-slate-500 dark:text-slate-400">Kosongkan untuk memakai keterangan standar otomatis sesuai tingkat kepadatan.</p>
                    </div>
                </div>
            </div>

            <!-- ALUT -->
            <div class="space-y-2 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Alut &amp; Palsar</span>
                    <button type="button" id="btnSkAddAlut" class="text-orange-600 dark:text-orange-400 font-bold cursor-pointer">+ Tambah Alut</button>
                </div>
                <div id="skAlutList" class="space-y-1.5"></div>
            </div>

            <!-- HASIL & KESEHATAN -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div>
                    <label class="block font-bold mb-1" for="skLapHasil">Hasil Kegiatan</label>
                    <textarea id="skLapHasil" rows="2" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5"></textarea>
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapKesehatan">Kondisi Kesehatan</label>
                    <textarea id="skLapKesehatan" rows="2" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5">Personil PAM dalam keadaan baik dan sehat.</textarea>
                </div>
            </div>

            <!-- DOKUMENTASI KOLASE -->
            <div class="space-y-2.5 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Dokumentasi Kolase (Bagian D PDF)</span>
                    <div class="flex items-center gap-2">
                        <label class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">
                            <span>Unggah Gambar</span>
                            <input type="file" id="skKolaseFileInput" accept="image/jpeg,image/png,image/webp" class="sr-only">
                        </label>
                        <button type="button" id="btnSkToggleStudioPicker" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 font-semibold cursor-pointer">
                            Pilih dari Studio Dokumentasi
                        </button>
                    </div>
                </div>
                <div id="skDokAttachedList" class="space-y-1.5"></div>
            </div>

            <div class="sticky bottom-0 bg-white dark:bg-slate-900 pt-3 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2">
                <button type="button" data-close-modal="skModalLaporan" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 font-semibold cursor-pointer">Batal</button>
                <button type="submit" id="btnSkSaveLaporan" class="px-5 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold cursor-pointer">Simpan Laporan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: SMART ANALIS JADWAL (PDF / TEKS) -->
<div id="skModalImportJadwal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalImportJadwalTitle">
    <div class="w-full max-w-3xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 z-10 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalImportJadwalTitle" class="inline-flex items-center gap-2 text-base font-bold text-slate-900 dark:text-white">
                <svg class="w-4 h-4 text-violet-600 dark:text-violet-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                <span>Smart Analis Jadwal (PDF / Teks)</span>
            </h3>
            <button type="button" data-close-modal="skModalImportJadwal" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <div class="p-5 space-y-4 text-xs">
            <p class="text-slate-600 dark:text-slate-400">Untuk periode baru atau pembaruan jadwal, unggah berkas <strong>PDF jadwal</strong> (maks 10 MB) atau tempel teks/tabel jadwal. Periksa pratinjau daftar tanggal per regu sebelum menekan <strong>Terapkan ke Jadwal</strong>.</p>
            <div>
                <label for="skImportPdfFile" class="block font-bold mb-1">Berkas PDF Jadwal (Opsional, direkomendasikan)</label>
                <input type="file" id="skImportPdfFile" accept="application/pdf" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
            </div>
            <div>
                <label for="skImportRawText" class="block font-bold mb-1">Atau Tempel Teks / Catatan Tambahan Jadwal</label>
                <textarea id="skImportRawText" rows="5" placeholder="Tempel teks tabel jadwal di sini..." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5 font-mono text-[11px]"></textarea>
            </div>
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" id="skImportReplace" class="rounded border-slate-400 text-orange-600">
                <span>Timpa jadwal regu lama pada periode ini saat menerapkan hasil Smart Analis</span>
            </label>
            <div id="skImportPreviewBox" class="hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-3 max-h-72 overflow-y-auto space-y-2"></div>
            <div class="flex flex-wrap justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                <button type="button" data-close-modal="skModalImportJadwal" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 font-semibold cursor-pointer">Tutup</button>
                <button type="button" id="btnSkPreviewImportAi" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-violet-600 hover:bg-violet-500 text-white font-bold cursor-pointer transition">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                    <span>Smart Analis Jadwal</span>
                </button>
                <button type="button" id="btnSkApplyImportAi" disabled class="px-4 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 disabled:opacity-40 text-white font-bold cursor-pointer transition">Terapkan ke Jadwal</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 6: PRATINJAU LAPORAN WA REKAP KEHADIRAN -->
<div id="skModalWaKehadiran" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalWaKehadiranTitle">
    <div class="w-full max-w-2xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 id="skModalWaKehadiranTitle" class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Laporan WA Rekap Kehadiran</h3>
                <p id="skWaKehadiranMeta" class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                    <?= e(SiagaKhususComposerService::formatTanggalIndo($selectedDate)) ?> &bull; <?= $attHadirTop ?> hadir dari <?= $attTotalTop ?> tercatat (tanpa gelar akademik)
                </p>
            </div>
            <button type="button" data-close-modal="skModalWaKehadiran" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-2xl leading-none px-1 cursor-pointer" aria-label="Tutup pratinjau WA">&times;</button>
        </div>
        <div class="p-4 sm:p-5 flex-1 overflow-y-auto bg-slate-50/60 dark:bg-slate-950/60">
            <pre id="skWaKehadiranPre" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 p-4 text-xs font-mono whitespace-pre-wrap leading-relaxed"><?= e((string)($waKehadiran ?? '')) ?></pre>
        </div>
        <div class="px-5 py-3 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2 bg-white dark:bg-slate-900">
            <button type="button" data-close-modal="skModalWaKehadiran" class="h-9 px-4 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer transition">Tutup</button>
            <button type="button" id="btnSkCopyWaKehadiran" class="inline-flex items-center gap-1.5 h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer transition">
                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="13" height="13" x="9" y="9" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <span>Salin WA Kehadiran</span>
            </button>
        </div>
    </div>
</div>

<!-- MODAL 6B: PRATINJAU LAPORAN WA PER UNIT / REGU -->
<div id="skModalWaUnit" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalWaUnitTitle">
    <div class="w-full max-w-2xl max-h-[90vh] flex flex-col rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
            <div class="min-w-0">
                <h3 id="skModalWaUnitTitle" class="text-sm sm:text-base font-bold text-slate-900 dark:text-white truncate">Laporan WA per Unit</h3>
                <p id="skWaUnitMeta" class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                    Format standar WA siap impor ulang via Smart Ekstrak
                </p>
            </div>
            <button type="button" data-close-modal="skModalWaUnit" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-2xl leading-none px-1 cursor-pointer" aria-label="Tutup pratinjau WA Unit">&times;</button>
        </div>
        <div class="p-4 sm:p-5 flex-1 overflow-y-auto bg-slate-50/60 dark:bg-slate-950/60">
            <pre id="skWaUnitPre" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 p-4 text-xs font-mono whitespace-pre-wrap leading-relaxed"></pre>
        </div>
        <div class="px-5 py-3 border-t border-slate-200 dark:border-slate-700 flex items-center justify-end gap-2 bg-white dark:bg-slate-900">
            <button type="button" data-close-modal="skModalWaUnit" class="h-9 px-4 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer transition">Tutup</button>
            <button type="button" id="btnSkCopyWaUnitModal" class="inline-flex items-center gap-1.5 h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer transition">
                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="13" height="13" x="9" y="9" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <span>Salin WA Unit</span>
            </button>
        </div>
    </div>
</div>

<!-- MODAL 7: TAMBAH PERSONIL DAFTAR HADIR (PENGAWAS / TERLEWAT) -->
<div id="skModalAddPersonil" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalAddPersonilTitle">
    <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between gap-3">
            <div>
                <h3 id="skModalAddPersonilTitle" class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Tambah Personil Daftar Hadir</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Tambahkan personil yang terlewat saat input laporan (mis. Pengawas, Humas, Pilot Drone).</p>
            </div>
            <button type="button" data-close-modal="skModalAddPersonil" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-2xl leading-none px-1 cursor-pointer" aria-label="Tutup form tambah personil">&times;</button>
        </div>
        <form id="skFormAddPersonil" class="p-5 space-y-3.5 text-xs">
            <datalist id="skAddAttRosterDatalist"></datalist>
            <div>
                <label for="skAddAttGrup" class="block font-bold mb-1 text-slate-700 dark:text-slate-300">Grup / Satuan *</label>
                <select id="skAddAttGrup" required class="w-full h-9 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100">
                    <option value="0">0. Pengawas, Humas &amp; Pilot Drone</option>
                    <option value="1">1. Kantor SAR Kendari</option>
                    <option value="2">2. KN SAR Pacitan</option>
                    <option value="3">3. Pos SAR Kolaka dan ABK RB 307</option>
                    <option value="4">4. Pos SAR BauBau dan RB 210</option>
                    <option value="5">5. Pos SAR Wakatobi</option>
                    <option value="6">6. Pos SAR Konawe Utara</option>
                    <option value="7">7. Unit Siaga SAR Muna</option>
                </select>
            </div>
            <div id="skAddAttQuickChipsWrap" class="hidden rounded-xl border border-indigo-200 dark:border-indigo-500/30 bg-indigo-50/50 dark:bg-indigo-950/25 p-2.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-bold text-indigo-800 dark:text-indigo-200">Terjadwal belum tercatat (pilih 1 atau lebih):</span>
                        <span id="skAddAttSelCount" class="skp-num inline-flex items-center px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px] font-bold">0 dipilih</span>
                    </div>
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-indigo-800 dark:text-indigo-200 cursor-pointer select-none">
                        <input type="checkbox" id="skAddAttSelectAll" class="skp-check">
                        <span>Pilih semua</span>
                    </label>
                </div>
                <div id="skAddAttQuickChips" class="max-h-48 overflow-y-auto divide-y divide-indigo-200/70 dark:divide-indigo-500/20 rounded-lg border border-indigo-200/80 dark:border-indigo-500/30 bg-white dark:bg-slate-900"></div>
                <div id="skAddAttCrossSummary" class="hidden flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] text-indigo-800 dark:text-indigo-200">
                    <span id="skAddAttCrossSummaryText" class="font-semibold"></span>
                    <button type="button" id="btnSkAddClearChecked" class="text-[11px] font-bold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">Bersihkan Pilihan</button>
                </div>
            </div>
            <div>
                <label for="skAddAttNama" class="block font-bold mb-1 text-slate-700 dark:text-slate-300">Atau Ketik Nama Manual (Opsional jika memilih dari daftar jadwal di atas)</label>
                <input type="text" id="skAddAttNama" list="skAddAttRosterDatalist" placeholder="Ketik atau pilih nama personil..." class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-xs text-slate-900 dark:text-slate-100">
            </div>
            <div>
                <label for="skAddAttPeran" class="block font-bold mb-1 text-slate-700 dark:text-slate-300">Peran / Regu (Opsional)</label>
                <input type="text" id="skAddAttPeran" placeholder="Pengawas / Humas / Pilot Drone" class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-xs text-slate-900 dark:text-slate-100">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="skAddAttStatus" class="block font-bold mb-1 text-slate-700 dark:text-slate-300">Status Kehadiran</label>
                    <select id="skAddAttStatus" class="w-full h-9 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100">
                        <option value="HADIR">HADIR</option>
                        <option value="SAKIT">SAKIT</option>
                        <option value="CUTI">CUTI</option>
                        <option value="IZIN">IZIN</option>
                        <option value="DINAS_LUAR">DINAS LUAR</option>
                        <option value="TIDAK_HADIR">TIDAK HADIR</option>
                    </select>
                </div>
                <div>
                    <label for="skAddAttKet" class="block font-bold mb-1 text-slate-700 dark:text-slate-300">Keterangan (Opsional)</label>
                    <input type="text" id="skAddAttKet" placeholder="mis. piket siang, cuti..." class="w-full rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-xs text-slate-900 dark:text-slate-100">
                </div>
            </div>
            <div id="skAddAttLoadingBanner" class="hidden rounded-xl border border-indigo-200 dark:border-indigo-500/35 bg-indigo-50 dark:bg-indigo-500/15 px-3 py-2 flex items-center gap-2 text-xs font-semibold text-indigo-800 dark:text-indigo-200" role="status" aria-live="polite">
                <svg class="w-4 h-4 animate-spin shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                <span id="skAddAttLoadingText">Sedang menambahkan personil...</span>
            </div>
            <div class="pt-3 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2">
                <button type="button" id="btnSkCancelAddPersonil" data-close-modal="skModalAddPersonil" class="h-9 px-4 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-semibold cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">Batal</button>
                <button type="submit" id="btnSkSubmitAddPersonil" class="skp-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-xl text-xs font-bold cursor-pointer disabled:opacity-70 disabled:cursor-not-allowed">Tambahkan ke Daftar Hadir</button>
            </div>
        </form>
    </div>
</div>

<script id="skBootstrapData" type="application/json"><?= jsonSafe($bootstrapPayload) ?></script>
