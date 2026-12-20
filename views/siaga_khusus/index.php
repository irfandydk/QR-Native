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
$defaultDasar = SiagaKhususModel::defaultDasarKegiatan();
$defaultFooter = SiagaKhususModel::defaultFooter();

$activeTab = in_array($activeTab ?? 'wa', ['wa', 'ringkasan', 'kehadiran', 'dokumentasi'], true)
    ? ($activeTab ?? 'wa')
    : 'wa';
$dokCountTotal = count($docPreview['bagian_d'] ?? []);
$tabSuffix = $activeTab !== 'wa' ? '&tab=' . rawurlencode($activeTab) : '';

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
];
?>

<div class="space-y-5 pb-12" id="skAppRoot">
    <!-- Datalist Alut -->
    <datalist id="skMasterAlutList">
        <?php foreach ($masterAlut as $al): ?>
            <option value="<?= e((string)($al['nama_alut'] ?? '')) ?>" data-satuan="<?= e((string)($al['satuan'] ?? 'Unit')) ?>"></option>
        <?php endforeach; ?>
    </datalist>

    <?php if (!$activePeriode): ?>
        <!-- EMPTY STATE -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 p-8 sm:p-12 text-center shadow-sm max-w-2xl mx-auto mt-6">
            <div class="w-16 h-16 rounded-2xl bg-orange-500/10 text-orange-600 dark:text-orange-400 border border-orange-500/20 flex items-center justify-center mx-auto mb-5">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z"/></svg>
            </div>
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">Belum Ada Periode Siaga SAR Khusus</h2>
            <p class="text-sm text-slate-600 dark:text-slate-400 mt-2 max-w-lg mx-auto">
                Buat periode siaga (contoh: <strong>Nataru 2026/2027</strong>). Sistem otomatis menyiapkan <strong>7 Posko resmi KPP Kendari</strong> lengkap dengan pemetaan WA Gabungan (I&ndash;VII) dan format Laporan Harian PDF/QR A4.
            </p>
            <div class="mt-6">
                <button type="button" id="btnSkCreateFirstPeriode" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-orange-600 hover:bg-orange-500 text-white text-sm font-bold shadow-sm transition cursor-pointer">
                    + Buat Periode Nataru / Siaga Khusus
                </button>
            </div>
        </div>
    <?php else: ?>
        <!-- TOP BAR: PERIODE, TANGGAL, H-LABEL, AKSI CEPAT -->
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 p-4 sm:p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                    <label for="skPeriodeSelect" class="sr-only">Pilih Periode</label>
                    <select id="skPeriodeSelect" class="rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-sm font-semibold text-slate-900 dark:text-slate-100 focus:ring-2 focus:ring-orange-500 max-w-xs">
                        <?php foreach ($periodes as $pr): ?>
                            <option value="<?= (int)$pr['id_periode'] ?>" <?= (int)$pr['id_periode'] === $activeId ? 'selected' : '' ?>>
                                <?= e((string)$pr['nama_periode']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="btnSkNewPeriode" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 transition cursor-pointer">
                        + Periode
                    </button>
                    <button type="button" id="btnSkEditPeriode" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 transition cursor-pointer">
                        Pengaturan Periode
                    </button>
                    <button type="button" id="btnSkManagePosko" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 transition cursor-pointer">
                        Kelola Posko (<?= $totalPosko ?>)
                    </button>
                </div>

                <!-- Navigasi Tanggal + Badge H -->
                <div class="flex flex-wrap items-center gap-2">
                    <a href="<?= e(BASE_URL . '/siaga_khusus.php?id_periode=' . $activeId . '&tanggal=' . rawurlencode($prevDate) . $tabSuffix) ?>" class="p-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200" title="Hari sebelumnya" aria-label="Hari sebelumnya">&#9664;</a>
                    <input type="date" id="skDateInput" value="<?= e($selectedDate) ?>" class="rounded-xl border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-3 py-1.5 text-sm font-semibold text-slate-900 dark:text-slate-100">
                    <a href="<?= e(BASE_URL . '/siaga_khusus.php?id_periode=' . $activeId . '&tanggal=' . rawurlencode($nextDate) . $tabSuffix) ?>" class="p-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200" title="Hari berikutnya" aria-label="Hari berikutnya">&#9654;</a>
                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl bg-orange-600 text-white text-sm font-black tracking-wide shadow-sm">
                        <?= e($labelHari) ?>
                    </span>
                    <?php if ($latestTerbit): ?>
                        <span class="inline-flex items-center rounded-xl bg-emerald-100 dark:bg-emerald-500/20 overflow-hidden">
                            <span class="px-2.5 py-1.5 text-emerald-800 dark:text-emerald-300 text-xs font-bold">
                                TERBIT v<?= (int)$latestTerbit['versi'] ?>
                            </span>
                            <button type="button"
                                    id="btnSkDelLatestTerbit"
                                    data-id-dokumen="<?= (int)$latestTerbit['id_dokumen'] ?>"
                                    data-versi="<?= (int)$latestTerbit['versi'] ?>"
                                    class="inline-flex items-center justify-center px-2 py-1.5 border-l border-emerald-300 dark:border-emerald-500/40 text-rose-600 dark:text-rose-400 hover:bg-rose-100 dark:hover:bg-rose-500/20 transition cursor-pointer"
                                    title="Hapus dokumen terbit v<?= (int)$latestTerbit['versi'] ?>"
                                    aria-label="Hapus dokumen terbit v<?= (int)$latestTerbit['versi'] ?>">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                            </button>
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center px-2.5 py-1.5 rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 text-xs font-bold">
                            Belum Terbit
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Progress + CTA Utama -->
            <div class="pt-3 border-t border-slate-200 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-4">
                <div class="flex-1 min-w-[220px]">
                    <div class="flex items-center justify-between text-xs font-semibold mb-1.5">
                        <span class="text-slate-600 dark:text-slate-300">Kelengkapan Laporan Posko &bull; <?= e(SiagaKhususComposerService::formatTanggalIndo($selectedDate)) ?></span>
                        <span class="text-orange-600 dark:text-orange-400 font-bold"><?= $filledPosko ?> / <?= $totalPosko ?> Posko (<?= $pct ?>%)</span>
                    </div>
                    <div class="h-2.5 w-full rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                        <div class="h-full rounded-full bg-orange-500 transition-all duration-300" style="width: <?= $pct ?>%;"></div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="btnSkOpenSmartParse" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold shadow-sm transition cursor-pointer">
                        &#9889; Smart Parse WA
                    </button>
                    <button type="button" id="btnSkGoDokTab" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-violet-600 hover:bg-violet-500 text-white text-xs font-bold shadow-sm transition cursor-pointer">
                        Dokumentasi (<span id="skDokTopBtnCount"><?= $dokCountTotal ?></span>)
                    </button>
                    <button type="button" id="btnSkCopyWaTop" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-sm transition cursor-pointer">
                        Salin WA Gabungan
                    </button>
                    <a href="<?= e($dokumenUrl) ?>" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm transition">
                        Draf &amp; Terbitkan PDF/QR
                    </a>
                </div>
            </div>
        </div>

        <!-- MATRIKS POSKO (I - VII) -->
        <section class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Matriks Laporan Shift Posko (I &ndash; <?= e(SiagaKhususComposerService::toRoman(max(1, $totalPosko))) ?>)</h2>
                <button type="button" id="btnSkAddShiftGeneric" class="text-xs font-bold text-orange-600 dark:text-orange-400 hover:underline cursor-pointer">+ Input Laporan Shift</button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3.5">
                <?php foreach ($poskos as $pk): ?>
                    <?php
                      $pid = (int)$pk['id_posko'];
                      $shifts = $laporanByPosko[$pid] ?? [];
                      $hasShift = !empty($shifts);
                      $rom = SiagaKhususComposerService::toRoman((int)$pk['urutan_wa']);
                    ?>
                    <article class="rounded-2xl border <?= $hasShift ? 'border-emerald-300 dark:border-emerald-500/40' : 'border-slate-200 dark:border-slate-700/80' ?> bg-white dark:bg-slate-900 p-4 shadow-sm flex flex-col justify-between gap-3">
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-900 text-white dark:bg-slate-700 text-[11px] font-black"><?= e($rom) ?></span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300 text-[10px] font-bold">PDF #<?= (int)$pk['grup_pdf_no'] ?></span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 text-[10px] font-semibold uppercase"><?= e((string)$pk['tipe_update']) ?></span>
                                    </div>
                                    <h3 class="text-sm font-bold text-slate-900 dark:text-white leading-snug"><?= e((string)$pk['nama_unit_wa']) ?></h3>
                                    <?php if (!empty($pk['lokasi_default'])): ?>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5"><?= e((string)$pk['lokasi_default']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <span class="shrink-0 w-2.5 h-2.5 rounded-full mt-1 <?= $hasShift ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' ?>" title="<?= $hasShift ? 'Sudah ada laporan' : 'Belum ada laporan' ?>"></span>
                            </div>

                            <!-- Shift Chips -->
                            <?php if ($hasShift): ?>
                                <div class="space-y-1.5 pt-1">
                                    <?php foreach ($shifts as $sh): ?>
                                        <?php $lid = (int)$sh['id_laporan']; ?>
                                        <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/70 px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <div class="font-bold text-slate-800 dark:text-slate-100 truncate">
                                                    <?= e((string)$sh['shift_label']) ?> &bull; <?= e((string)$sh['waktu_mulai']) ?>&ndash;<?= e((string)$sh['waktu_selesai']) ?>
                                                </div>
                                                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                    <?= count($sh['potensi'] ?? []) ?> potensi &bull; <?= count($sh['alut'] ?? []) ?> alut &bull; <?= count($sh['dokumentasi'] ?? []) ?> kolase
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button type="button" class="sk-btn-copy-unit px-2 py-1 rounded-lg bg-emerald-100 hover:bg-emerald-200 dark:bg-emerald-500/20 dark:hover:bg-emerald-500/30 text-emerald-800 dark:text-emerald-300 text-[10px] font-bold cursor-pointer" data-id="<?= $lid ?>" title="Salin teks WA Unit">WA</button>
                                                <button type="button" class="sk-btn-edit-shift px-2 py-1 rounded-lg bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-[10px] font-bold cursor-pointer" data-id="<?= $lid ?>">Edit</button>
                                                <button type="button" class="sk-btn-del-shift px-2 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 dark:bg-rose-500/20 dark:hover:bg-rose-500/30 text-rose-700 dark:text-rose-300 text-[10px] font-bold cursor-pointer" data-id="<?= $lid ?>" title="Hapus Shift">&times;</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-xs italic text-slate-400 dark:text-slate-500 pt-1">Belum ada shift masuk untuk tanggal ini.</p>
                            <?php endif; ?>
                        </div>

                        <button type="button" class="sk-btn-add-posko-shift w-full py-2 rounded-xl border border-dashed border-orange-400/70 hover:bg-orange-50 dark:hover:bg-orange-500/10 text-xs font-bold text-orange-600 dark:text-orange-400 transition cursor-pointer" data-posko-id="<?= $pid ?>">
                            + Tambah Shift
                        </button>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- PREVIEW TABS: WA GABUNGAN & RINGKASAN BAGIAN A-C -->
        <section class="rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
            <div class="border-b border-slate-200 dark:border-slate-700/80 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70 dark:bg-slate-800/50">
                <div class="flex flex-wrap items-center gap-2" role="tablist">
                    <button type="button" data-tab-btn="wa" class="sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold <?= $activeTab === 'wa' ? 'bg-orange-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' ?> cursor-pointer">
                        WA Gabungan (I&ndash;<?= e(SiagaKhususComposerService::toRoman(max(1, $totalPosko))) ?>)
                    </button>
                    <button type="button" data-tab-btn="ringkasan" class="sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold <?= $activeTab === 'ringkasan' ? 'bg-orange-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' ?> cursor-pointer">
                        Ringkasan Dokumen A&ndash;D
                    </button>
                    <button type="button" data-tab-btn="kehadiran" class="sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold <?= $activeTab === 'kehadiran' ? 'bg-orange-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' ?> cursor-pointer">
                        Daftar Hadir &amp; Jadwal (<?= (int)(($dailyAttendance['summary']['total_hadir'] ?? 0)) ?>/<?= (int)(($dailyAttendance['summary']['total_terjadwal'] ?? 0)) ?>)
                    </button>
                    <button type="button" data-tab-btn="dokumentasi" class="sk-tab-btn px-3.5 py-1.5 rounded-xl text-xs font-bold <?= $activeTab === 'dokumentasi' ? 'bg-orange-600 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700' ?> cursor-pointer">
                        Dokumentasi (<span id="skDokTabBtnCount"><?= $dokCountTotal ?></span>)
                    </button>
                </div>
                <button type="button" id="btnSkCopyWaPanel" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                    Salin Teks WA
                </button>
            </div>

            <div data-tab-panel="wa" class="<?= $activeTab === 'wa' ? '' : 'hidden' ?> p-4">
                <pre id="skWaGabunganPre" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-200 p-4 text-xs font-mono whitespace-pre-wrap leading-relaxed max-h-[520px] overflow-y-auto"><?= e($waGabungan) ?></pre>
            </div>

            <div data-tab-panel="ringkasan" class="<?= $activeTab === 'ringkasan' ? '' : 'hidden' ?> p-4 space-y-5">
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
                                                <tr>
                                                    <td class="px-3 py-2 font-semibold"><?= e((string)$gc['kategori']) ?></td>
                                                    <td class="px-3 py-2"><?= e((string)$op['nama_operasi']) ?> (H.<?= (int)$op['hari_ke'] ?>)</td>
                                                    <td class="px-3 py-2 text-center"><?= (int)($op['korban']['jml'] ?? 0) ?></td>
                                                    <td class="px-3 py-2 text-center font-bold"><?= e((string)$op['siaga_khusus']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div id="skRingkasanDokWrap">
                        <div class="flex items-center justify-between mb-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">D. Kolase Dokumentasi (<span id="skRingkasanDokCount"><?= count($docPreview['bagian_d'] ?? []) ?></span> halaman terlampir)</h3>
                            <button type="button" id="btnSkRingkasanManageDok" class="text-xs font-bold text-violet-600 dark:text-violet-400 hover:underline cursor-pointer">Kelola Dokumentasi &rarr;</button>
                        </div>
                        <div id="skRingkasanDokGrid">
                        <?php if (empty($docPreview['bagian_d'])): ?>
                            <p class="text-xs italic text-slate-400">Belum ada kolase terlampir dari laporan shift tanggal ini.</p>
                        <?php else: ?>
                            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                                <?php foreach ($docPreview['bagian_d'] as $dk): ?>
                                    <?php $dkUrl = BASE_URL . '/' . ltrim((string)$dk['path'], '/'); ?>
                                    <button type="button"
                                            data-ringkasan-preview-url="<?= e($dkUrl) ?>"
                                            data-ringkasan-preview-title="<?= e((string)($dk['judul'] ?: $dk['lokasi'])) ?>"
                                            data-ringkasan-preview-sub="<?= e((string)$dk['lokasi']) ?>"
                                            class="sk-ringkasan-dok-card text-left rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden bg-white dark:bg-slate-900 hover:border-orange-400 transition cursor-pointer group">
                                        <div class="aspect-[3/4] w-full bg-slate-100 dark:bg-slate-950 p-1.5 flex items-center justify-center">
                                            <img src="<?= e($dkUrl) ?>" alt="<?= e((string)$dk['lokasi']) ?>" loading="lazy" class="w-full h-full object-contain group-hover:scale-[1.02] transition-transform duration-200">
                                        </div>
                                        <p class="px-2.5 py-2 text-[11px] font-semibold truncate border-t border-slate-100 dark:border-slate-800 text-slate-800 dark:text-slate-100"><?= e((string)$dk['lokasi']) ?></p>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- TAB 3: DAFTAR HADIR & JADWAL -->
            <div data-tab-panel="kehadiran" class="<?= $activeTab === 'kehadiran' ? '' : 'hidden' ?> p-4 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 font-bold text-slate-700 dark:text-slate-200">
                            Terjadwal: <span id="skAttTotal"><?= (int)($dailyAttendance['summary']['total_terjadwal'] ?? 0) ?></span>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-100 dark:bg-emerald-500/20 font-bold text-emerald-800 dark:text-emerald-300">
                            Hadir: <span id="skAttHadir"><?= (int)($dailyAttendance['summary']['total_hadir'] ?? 0) ?></span>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-500/20 font-bold text-amber-800 dark:text-amber-300">
                            Sakit/Cuti/Izin/DL: <span id="skAttAbsen"><?= (int)($dailyAttendance['summary']['total_tidak_hadir'] ?? 0) ?></span>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <button type="button" id="btnSkSeedNataru" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 font-semibold cursor-pointer">
                            Muat Preset Nataru 2026/2027
                        </button>
                        <button type="button" id="btnSkOpenJadwal" class="px-3 py-1.5 rounded-lg border border-indigo-300 dark:border-indigo-500/50 bg-indigo-50 dark:bg-indigo-500/15 text-indigo-800 dark:text-indigo-200 font-semibold cursor-pointer">
                            Kelola Matriks Jadwal &amp; Regu
                        </button>
                        <button type="button" id="btnSkOpenImportJadwal" class="px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white font-bold cursor-pointer">
                            &#10024; Impor Jadwal via AI
                        </button>
                        <button type="button" id="btnSkSaveKehadiran" class="px-3.5 py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-white font-bold cursor-pointer">
                            Simpan Kehadiran
                        </button>
                    </div>
                </div>

                <div id="skKehadiranContainer" class="space-y-3 text-xs"></div>

                <div class="border-t border-slate-200 dark:border-slate-700 pt-4 space-y-2">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Pratinjau WA Rekap Kehadiran Personil</h3>
                        <button type="button" id="btnSkCopyWaKehadiran" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                            Salin WA Kehadiran
                        </button>
                    </div>
                    <pre id="skWaKehadiranPre" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-200 p-4 text-xs font-mono whitespace-pre-wrap leading-relaxed max-h-[420px] overflow-y-auto"><?= e((string)($waKehadiran ?? '')) ?></pre>
                </div>
            </div>

            <!-- TAB 4: SUB-HALAMAN KHUSUS DOKUMENTASI -->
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
                        <input type="text" id="skPoskoSubWa" placeholder="POSKO : BANDARA HALUOLEO KENDARI" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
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

<!-- MODAL 3: INPUT / EDIT LAPORAN SHIFT + SMART PARSE WA -->
<div id="skModalLaporan" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="skModalLaporanTitle">
    <div class="w-full max-w-4xl max-h-[92vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 z-10 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalLaporanTitle" class="text-base font-bold text-slate-900 dark:text-white">Input Laporan Shift Posko</h3>
            <button type="button" data-close-modal="skModalLaporan" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>

        <form id="skFormLaporan" class="p-5 space-y-5 text-xs">
            <input type="hidden" id="skLapId" value="0">

            <!-- PANEL SMART PARSE TEKS WA -->
            <div class="rounded-xl border border-amber-400/60 bg-amber-50/70 dark:bg-amber-500/10 p-3.5 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-amber-900 dark:text-amber-300">&#9889; Smart Parse Teks WhatsApp Lapangan</span>
                        <?php if (!empty($aiStatus['configured'])): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-300 text-[10px] font-bold">
                                AI Aktif: <?= e((string)$aiStatus['provider_label']) ?>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300 text-[10px] font-semibold">
                                AI Belum Diatur (Fallback Regex)
                            </span>
                        <?php endif; ?>
                    </div>
                    <button type="button" id="btnSkCopyPrev" class="px-3 py-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">
                        Salin Pola Kemarin
                    </button>
                </div>
                <label for="skRawWaText" class="sr-only">Teks laporan WA lapangan</label>
                <textarea id="skRawWaText" rows="4" placeholder="Tempel laporan WA dari Posko/KN/USS di sini, lalu pilih Ekstrak Cepat (Lokal) atau Ekstrak Cerdas AI..." class="w-full rounded-lg border border-amber-300 dark:border-amber-500/40 bg-white dark:bg-slate-900 p-2.5 font-mono text-[11px]"></textarea>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-700 dark:text-slate-300 cursor-pointer select-none">
                        <input type="checkbox" id="skParseAllowChangePosko" class="rounded border-slate-400 text-orange-600 focus:ring-orange-500">
                        <span>Izinkan ubah posko otomatis dari teks WA</span>
                    </label>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btnSkRunParse" class="px-3.5 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold cursor-pointer">
                            &#9889; Ekstrak Cepat (Lokal)
                        </button>
                        <button type="button" id="btnSkRunParseAi" class="px-3.5 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-500 text-white font-bold cursor-pointer">
                            &#10024; Ekstrak Cerdas AI
                        </button>
                    </div>
                </div>
                <div id="skParseFeedback" class="text-[11px] text-amber-800 dark:text-amber-300"></div>
            </div>

            <!-- IDENTITAS SHIFT -->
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
                    <input type="date" id="skLapTanggal" required value="<?= e($selectedDate) ?>" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapShiftKe">Shift Ke</label>
                    <input type="number" id="skLapShiftKe" min="1" value="1" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapShiftLabel">Label Shift</label>
                    <input type="text" id="skLapShiftLabel" placeholder="Shift 1 / Pagi" value="Shift 1" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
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
                <div class="sm:col-span-2">
                    <label class="block font-bold mb-1" for="skLapTempat">Tempat / Lokasi Posko</label>
                    <input type="text" id="skLapTempat" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold mb-1" for="skLapPatroli">Keterangan Patroli (Tabel A)</label>
                    <input type="text" id="skLapPatroli" placeholder="Patroli Ke Pelabuhan..." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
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

            <!-- REGU & PERSONIL -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div>
                    <label class="block font-bold mb-1" for="skLapRegu">Regu / Tim</label>
                    <input type="text" id="skLapRegu" placeholder="Regu A / Tim Rescue" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold mb-1" for="skLapCuaca">Cuaca</label>
                    <input type="text" id="skLapCuaca" value="Cerah" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
                </div>
                <div class="sm:col-span-2">
                    <div class="flex items-center justify-between mb-1">
                        <label class="block font-bold" for="skLapPersonilNama">Daftar Nama Personil (1 nama per baris)</label>
                        <button type="button" id="btnSkLoadRosterToday" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">
                            Muat Petugas Terjadwal Hari Ini
                        </button>
                    </div>
                    <textarea id="skLapPersonilNama" rows="3" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5"></textarea>
                </div>
            </div>

            <!-- UPDATE ADAPTIF -->
            <div class="space-y-3 border-t border-slate-200 dark:border-slate-700 pt-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="skLapUpdateMode" class="font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Update Situasi Lapangan</label>
                    <select id="skLapUpdateMode" class="rounded-lg border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-2.5 py-1 font-semibold">
                        <option value="bandara">Bandara (Pesawat/Penumpang)</option>
                        <option value="pelabuhan">Pelabuhan (Daftar Kapal)</option>
                        <option value="terminal">Terminal (Narasi)</option>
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
                <button type="submit" id="btnSkSaveLaporan" class="px-5 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold cursor-pointer">Simpan Laporan Shift</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: KELOLA MATRIKS JADWAL & REGU -->
<div id="skModalJadwal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-3 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="skModalJadwalTitle">
    <div class="w-full max-w-6xl max-h-[92vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 z-10 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalJadwalTitle" class="text-base font-bold text-slate-900 dark:text-white">Kelola Matriks Jadwal &amp; Regu Personil</h3>
            <button type="button" data-close-modal="skModalJadwal" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <div class="p-5 space-y-5 text-xs">
            <p class="text-slate-600 dark:text-slate-400">Klik sel tanggal untuk mengganti kode piket (kosong &rarr; <strong>SK</strong> &rarr; <strong>SK1</strong> &rarr; <strong>SK2</strong> &rarr; <strong>SK3</strong> &rarr; <strong>SK4</strong> &rarr; kosong), lalu klik <strong>Simpan Matriks</strong>.</p>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700 max-h-[42vh]" id="skJadwalMatrixWrap"></div>
            <div class="flex justify-end">
                <button type="button" id="btnSkSaveJadwalMatrix" class="px-4 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-bold cursor-pointer">Simpan Matriks</button>
            </div>

            <form id="skFormRegu" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 p-4 space-y-3">
                <div class="font-bold text-slate-800 dark:text-slate-100" id="skFormReguHeading">Tambah / Edit Regu Personil</div>
                <input type="hidden" id="skReguId" value="0">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label for="skReguGrupNo" class="block font-bold mb-1">No. Grup WA Hadir</label>
                        <input type="number" id="skReguGrupNo" min="0" max="20" value="1" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="skReguGrupNama" class="block font-bold mb-1">Nama Grup *</label>
                        <input type="text" id="skReguGrupNama" required placeholder="Kantor SAR Kendari" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label for="skReguNama" class="block font-bold mb-1">Nama Regu *</label>
                        <input type="text" id="skReguNama" required placeholder="ALFA" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="skReguSub" class="block font-bold mb-1">Sub-Satuan</label>
                        <input type="text" id="skReguSub" placeholder="KPP Kendari / RB. 307" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="skReguPosko" class="block font-bold mb-1">Tautkan ke Posko (Auto-fill Shift)</label>
                        <select id="skReguPosko" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                            <option value="">-- Tanpa Tautan Posko --</option>
                            <?php foreach ($poskos as $pk): ?>
                                <option value="<?= (int)$pk['id_posko'] ?>"><?= e((string)$pk['nama_unit_wa']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-4">
                        <label for="skReguAnggota" class="block font-bold mb-1">Anggota (1 baris per orang, opsional: <code>Nama | Peran</code>)</label>
                        <textarea id="skReguAnggota" rows="3" placeholder="Soerajab, S.T | Korlap&#10;Uzi Sampe A., S.E. | Kom" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 p-2"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" id="btnSkResetReguForm" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 cursor-pointer">Reset</button>
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer">Simpan Regu</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 5: IMPOR JADWAL VIA AI (PDF / TEKS) -->
<div id="skModalImportJadwal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="skModalImportJadwalTitle">
    <div class="w-full max-w-2xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-2xl">
        <div class="sticky top-0 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-5 py-3.5 flex items-center justify-between">
            <h3 id="skModalImportJadwalTitle" class="text-base font-bold text-slate-900 dark:text-white">&#10024; Impor Jadwal Siaga via AI</h3>
            <button type="button" data-close-modal="skModalImportJadwal" class="text-slate-500 hover:text-slate-900 dark:hover:text-white text-xl leading-none cursor-pointer">&times;</button>
        </div>
        <div class="p-5 space-y-4 text-xs">
            <p class="text-slate-600 dark:text-slate-400">Untuk periode berikutnya (mis. Lebaran 2027), unggah berkas <strong>PDF jadwal</strong> (maks 10 MB) atau tempel teks/tabel jadwal. Sistem menggunakan API Key AI yang aktif di menu Pengaturan.</p>
            <div>
                <label for="skImportPdfFile" class="block font-bold mb-1">Berkas PDF Jadwal (Opsional, direkomendasikan dengan Gemini)</label>
                <input type="file" id="skImportPdfFile" accept="application/pdf" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 py-2">
            </div>
            <div>
                <label for="skImportRawText" class="block font-bold mb-1">Atau Tempel Teks / Catatan Tambahan Jadwal</label>
                <textarea id="skImportRawText" rows="5" placeholder="Tempel teks tabel jadwal di sini..." class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 p-2.5 font-mono text-[11px]"></textarea>
            </div>
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" id="skImportReplace" class="rounded border-slate-400 text-orange-600">
                <span>Timpa jadwal regu lama pada periode ini saat menerapkan hasil impor</span>
            </label>
            <div id="skImportPreviewBox" class="hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 p-3 max-h-52 overflow-y-auto"></div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                <button type="button" data-close-modal="skModalImportJadwal" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 font-semibold cursor-pointer">Tutup</button>
                <button type="button" id="btnSkPreviewImportAi" class="px-4 py-2 rounded-xl bg-violet-600 hover:bg-violet-500 text-white font-bold cursor-pointer">Analisis Jadwal (AI)</button>
                <button type="button" id="btnSkApplyImportAi" disabled class="px-4 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 disabled:opacity-40 text-white font-bold cursor-pointer">Terapkan ke Jadwal</button>
            </div>
        </div>
    </div>
</div>

<script id="skBootstrapData" type="application/json"><?= jsonSafe($bootstrapPayload) ?></script>
