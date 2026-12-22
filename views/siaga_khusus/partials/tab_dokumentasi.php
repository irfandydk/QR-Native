<?php
/**
 * QR-SAR - Sub-Halaman / Tab Khusus Dokumentasi Siaga SAR Khusus
 * Mengikuti konsep Tab Dokumentasi Operasi SAR (galeri kartu utuh, lightbox, unggah manual,
 * pilih dari Studio Foto, dan pintas buat kolase di Studio Dokumentasi).
 *
 * Variabel dari views/siaga_khusus/index.php:
 * $activePeriode, $activeId, $selectedDate, $labelHari, $poskos, $allLaporan, $docPreview, $activeTab
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$dokCountInitial = count($docPreview['bagian_d'] ?? []);
$canModifyDocDate = isset($canModifySelectedDate)
    ? (bool)$canModifySelectedDate
    : SiagaKhususModel::canModifyDate((string)$selectedDate);
$returnToRel = '/siaga_khusus.php?id_periode=' . (int)$activeId . '&tanggal=' . rawurlencode($selectedDate) . '&tab=dokumentasi';
$judulDefaultStudio = trim('Dok Giat Siaga SAR Khusus ' . ($labelHari !== '' ? $labelHari : 'H') . ' ' . ($activePeriode['nama_periode'] ?? ''));
$firstPoskoId = !empty($poskos[0]['id_posko']) ? (int)$poskos[0]['id_posko'] : 0;
$studioCreateParams = [
    'action' => 'create',
    'mode' => 'gabungan',
    'tanggal' => $selectedDate,
    'hari' => $labelHari !== '' ? $labelHari : 'SIAGA',
    'judul' => $judulDefaultStudio,
    'return_to' => $returnToRel,
    'sk_id_periode' => (int)$activeId,
    'sk_tanggal' => $selectedDate,
];
if ($firstPoskoId > 0) {
    $studioCreateParams['sk_id_posko'] = $firstPoskoId;
}
$studioCreateUrl = BASE_URL . '/dokumentasi.php?' . http_build_query($studioCreateParams);
?>
<div data-tab-panel="dokumentasi" class="<?= ($activeTab ?? 'laporan') === 'dokumentasi' ? '' : 'hidden' ?> p-4 sm:p-5 space-y-4">
    <!-- Header Sub-Halaman Dokumentasi -->
    <div class="rounded-xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/40 p-4 space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Galeri Dokumentasi Siaga SAR Khusus</h3>
                    <span id="skDokTabCountBadge" class="inline-flex items-center px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-300 font-mono text-[11px] font-bold">
                        <?= $dokCountInitial ?> berkas
                    </span>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    Unggah kolase manual, pilih dari Studio Foto, atau buat kolase gabungan baru. Seluruh item otomatis tersinkron ke laporan regu dan bagian <strong>D. DOKUMENTASI</strong> PDF/QR.
                </p>
            </div>
            <?php if ($canModifyDocDate): ?>
                <a id="btnSkDokTabCreateStudio"
                   href="<?= e($studioCreateUrl) ?>"
                   data-base-studio-url="<?= e(BASE_URL . '/dokumentasi.php') ?>"
                   data-hari="<?= e($labelHari !== '' ? $labelHari : 'SIAGA') ?>"
                   data-judul="<?= e($judulDefaultStudio) ?>"
                   data-return-to="<?= e($returnToRel) ?>"
                   class="inline-flex items-center gap-1.5 h-8 px-3.5 rounded-xl bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold shadow-sm transition no-underline shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                    <span>Buat Kolase di Studio</span>
                </a>
            <?php endif; ?>
        </div>

        <?php if ($canModifyDocDate): ?>
            <!-- Bar Kontrol Tambah Dokumentasi (Target Posko + Regu + Unggah Manual + Pilih Studio) -->
            <div class="pt-3 border-t border-slate-200 dark:border-slate-700/80 grid grid-cols-1 lg:grid-cols-12 gap-2.5 items-end text-xs">
                <div class="lg:col-span-3">
                    <label for="skDokTabPoskoSelect" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Target Tim / Posko</label>
                    <select id="skDokTabPoskoSelect" class="w-full h-10 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100">
                        <?php foreach ($poskos as $pk): ?>
                            <option value="<?= (int)$pk['id_posko'] ?>" data-lokasi="<?= e((string)($pk['lokasi_default'] ?: $pk['nama_unit_wa'])) ?>" data-unit="<?= e((string)$pk['nama_unit_wa']) ?>">
                                <?= e(SiagaKhususComposerService::toRoman((int)$pk['urutan_wa']) . '. ' . $pk['nama_unit_wa']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="skDokTabShiftSelect" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Regu / Laporan Target</label>
                    <select id="skDokTabShiftSelect" class="w-full h-10 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100">
                        <option value="0">Laporan Baru (otomatis)</option>
                    </select>
                </div>
                <div class="lg:col-span-3">
                    <label for="skDokTabLokasiInput" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">Keterangan Lokasi (Opsional)</label>
                    <input type="text" id="skDokTabLokasiInput" placeholder="Otomatis dari lokasi posko..." class="w-full h-10 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs text-slate-900 dark:text-slate-100">
                </div>
                <div class="lg:col-span-4 flex flex-wrap sm:flex-nowrap items-center gap-2">
                    <label class="flex-1 inline-flex items-center justify-center gap-1.5 h-10 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer transition whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5"/></svg>
                        <span>Unggah Manual</span>
                        <input type="file" id="skDokTabUploadInput" accept="image/jpeg,image/png,image/webp" multiple class="sr-only">
                    </label>
                    <button type="button" id="btnSkDokTabPickStudio" class="flex-1 inline-flex items-center justify-center gap-1.5 h-10 px-3 rounded-xl border border-violet-300 dark:border-violet-500/50 bg-violet-50 dark:bg-violet-500/15 hover:bg-violet-100 dark:hover:bg-violet-500/25 text-violet-800 dark:text-violet-200 text-xs font-bold cursor-pointer transition whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 19.5h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z"/></svg>
                        <span>Pilih dari Studio</span>
                    </button>
                </div>
            </div>
        <?php else: ?>
            <div class="pt-3 border-t border-slate-200 dark:border-slate-700/80 text-xs text-amber-800 dark:text-amber-200 font-medium">
                Mode Lihat Saja: Dokumentasi pada hari yang sudah berlalu tidak dapat ditambah, diubah, atau dihapus oleh akun selain Administrator. Tombol <strong>Lihat</strong> dan <strong>Unduh</strong> tetap tersedia.
            </div>
        <?php endif; ?>
    </div>

    <!-- Bar Filter Posko -->
    <div id="skDokTabFilterBar" class="flex flex-wrap items-center gap-1.5"></div>

    <!-- Daftar (List) Dokumentasi Ringkas: Lihat, Edit, Unduh, Hapus -->
    <div id="skDokTabGrid" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 divide-y divide-slate-200 dark:divide-slate-800 overflow-hidden"></div>

    <!-- Empty State -->
    <div id="skDokTabEmpty" class="hidden rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-900/40 p-10 text-center space-y-2.5">
        <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto border border-slate-200 dark:border-slate-700">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 15-3.086-3.086a2 2 0 00-2.828 0L6 21"/></svg>
        </div>
        <h4 class="text-sm font-bold text-slate-900 dark:text-white">Belum Ada Dokumentasi pada Filter Ini</h4>
        <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
            Pilih Tim/Posko di atas lalu klik <strong>Unggah Manual</strong>, <strong>Pilih dari Studio</strong>, atau <strong>Buat Kolase di Studio</strong> untuk menambahkan dokumentasi.
        </p>
    </div>
</div>
