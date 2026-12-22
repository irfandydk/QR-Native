<?php
/**
 * QR-SAR - Editor DRAF & Penerbitan Dokumen Resmi Siaga SAR Khusus (A4 Portrait).
 *
 * Variabel: $periode, $idPeriode, $tanggal, $doc, $rev, $terbit, $versions, $belumTerbit, $verifyUrl, $publicUrl
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$meta = $doc['meta'] ?? [];
$badgeText = $terbit ? 'TERBIT v' . (int)$terbit['versi'] : 'DRAF';
$isAdmin = AuthHelper::isAdmin();
$todayDate = SiagaKhususModel::todayDate();
$canDeletePublishedDoc = SiagaKhususModel::canDeletePublishedDocument($isAdmin);
$canModifyDate = SiagaKhususModel::canModifyDate($tanggal, $isAdmin, $todayDate);
$isReadOnlyPastDate = !$canModifyDate;
$backIndexUrl = BASE_URL . '/siaga_khusus.php?id_periode=' . (int)$idPeriode . '&tanggal=' . rawurlencode($tanggal);
$printDraftUrl = BASE_URL . '/siaga_khusus.php?action=print&id_periode=' . (int)$idPeriode . '&tanggal=' . rawurlencode($tanggal) . '&draf=1';
$printFinalUrl = BASE_URL . '/siaga_khusus.php?action=print&id_periode=' . (int)$idPeriode . '&tanggal=' . rawurlencode($tanggal);
$downloadDraftUrl = $printDraftUrl . '&format=pdf';
$downloadFinalUrl = $printFinalUrl . '&format=pdf';
?>

<div class="space-y-4 pb-24"
     id="skDokEditorRoot"
     data-id-periode="<?= (int)$idPeriode ?>"
     data-tanggal="<?= e($tanggal) ?>"
     data-rev="<?= (int)$rev ?>"
     data-can-modify-date="<?= $canModifyDate ? '1' : '0' ?>"
     data-verify-url="<?= e((string)($verifyUrl ?? '')) ?>"
     data-public-url="<?= e((string)($publicUrl ?? '')) ?>"
     data-siaga-map='<?= jsonSafe($doc['siaga_khusus_map'] ?? []) ?>'>
<?php
$dsRaw = is_array($draftSections ?? null) ? $draftSections : [];
$docStylesRaw = is_array($doc['styles'] ?? null) ? $doc['styles'] : [];
?>
<script id="skDokBootstrap" type="application/json"><?= jsonSafe([
    'baseUrl' => BASE_URL,
    'waGabungan' => (string)($waGabungan ?? ''),
    'poskos' => $poskos ?? [],
    'allLaporan' => $allLaporan ?? [],
    'studioCollages' => $studioCollages ?? [],
    'isAdmin' => $isAdmin,
    'todayDate' => $todayDate,
    'canDeletePublishedDoc' => $canDeletePublishedDoc,
    'canModifyDate' => $canModifyDate,
    'sections' => [
        'catatan_penutup_map' => (object)(is_array($dsRaw['catatan_penutup_map'] ?? null) ? $dsRaw['catatan_penutup_map'] : []),
        'text_overrides' => (object)(is_array($dsRaw['text_overrides'] ?? null) ? $dsRaw['text_overrides'] : []),
    ],
    'styles' => [
        'global' => (object)(is_array($docStylesRaw['global'] ?? null) ? $docStylesRaw['global'] : []),
        'elements' => (object)(is_array($docStylesRaw['elements'] ?? null) ? $docStylesRaw['elements'] : []),
    ],
]) ?></script>

    <!-- Sticky Toolbar -->
    <div class="sticky top-16 z-20 rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-white/95 dark:bg-slate-900/95 backdrop-blur px-4 py-3 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a href="<?= e($backIndexUrl) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 transition">
                    <svg class="w-4 h-4 text-orange-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                    <span>Kembali</span>
                </a>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span id="skStatusBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= $terbit ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300' ?>">
                            <?= e($badgeText) ?>
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-orange-100 text-orange-800 dark:bg-orange-500/20 dark:text-orange-300 text-[11px] font-bold">
                            <?= e((string)($meta['label_hari'] ?? 'H')) ?>
                        </span>
                        <?php if ($belumTerbit): ?>
                            <span id="skDirtyBadge" class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300 text-[11px] font-semibold">
                                Ada perubahan belum terbit
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 truncate mt-0.5">
                        <?= e((string)($meta['nama_periode'] ?? 'Siaga SAR Khusus')) ?> &bull; <?= e((string)($meta['tanggal_indo'] ?? $tanggal)) ?>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <?php if ($canModifyDate): ?>
                    <span id="skInlineDirtyBadge" class="hidden items-center px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 text-[11px] font-bold">
                        Perubahan kertas belum disimpan
                    </span>
                    <button type="button" id="btnSkToggleDokPanel" class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-violet-600 hover:bg-violet-500 text-white text-xs font-semibold transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 15-3.086-3.086a2 2 0 00-2.828 0L6 21"/></svg>
                        <span>Dokumentasi (<span class="tabular-nums"><?= count($doc['bagian_d'] ?? []) ?></span>)</span>
                    </button>
                    <button type="button" id="btnSkSaveDraft" class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-semibold text-slate-800 dark:text-slate-100 transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                        <span>Simpan Draf</span>
                    </button>
                    <button type="button" id="btnSkPublish" class="inline-flex items-center gap-1.5 h-9 px-4 rounded-xl bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold shadow-sm transition cursor-pointer">
                        <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 013.75 9.375v-4.5zM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 01-1.125-1.125v-4.5zM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0113.5 9.375v-4.5z"/><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 14.625h2.25v2.25H13.5v-2.25zm4.5 0h2.25v2.25H18v-2.25zm-4.5 4.5h2.25v2.25H13.5v-2.25zm4.5 0h2.25v2.25H18v-2.25z"/></svg>
                        <span>Terbitkan QR</span>
                    </button>
                <?php endif; ?>
                <a id="btnSkPrintDoc" href="<?= e($terbit ? $printFinalUrl : $printDraftUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold transition no-underline">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z"/></svg>
                    <span>Cetak Dokumen</span>
                </a>
                <div class="relative" id="skDownloadWrap">
                    <button type="button" id="btnSkDownloadToggle" aria-haspopup="menu" aria-expanded="false" class="inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition cursor-pointer">
                        <span>Unduh</span>
                        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
                    </button>
                    <div id="skDownloadMenu" role="menu" class="hidden absolute right-0 mt-1.5 w-52 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-lg py-1.5 z-30">
                        <a id="btnSkDownloadDraft" href="<?= e($downloadDraftUrl) ?>" target="_blank" rel="noopener" role="menuitem" class="block px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                            <div class="text-xs font-bold text-slate-800 dark:text-slate-100">Unduh Draf (PDF)</div>
                            <div class="text-[10.5px] text-slate-500 dark:text-slate-400">Pratinjau draf terbaru</div>
                        </a>
                        <?php if ($terbit): ?>
                            <a id="btnSkDownloadFinal" href="<?= e($downloadFinalUrl) ?>" target="_blank" rel="noopener" role="menuitem" class="block px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                                <div class="text-xs font-bold text-emerald-700 dark:text-emerald-300">Unduh Final (PDF)</div>
                                <div class="text-[10.5px] text-slate-500 dark:text-slate-400">Resmi terbit v<?= (int)$terbit['versi'] ?> + QR</div>
                            </a>
                        <?php else: ?>
                            <button type="button" id="btnSkDownloadFinal" disabled role="menuitem" class="w-full text-left block px-3.5 py-2 opacity-50 cursor-not-allowed">
                                <div class="text-xs font-bold text-slate-600 dark:text-slate-400">Unduh Final (PDF)</div>
                                <div class="text-[10.5px] text-slate-400 dark:text-slate-500">Terbitkan QR terlebih dahulu</div>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($isReadOnlyPastDate): ?>
            <div id="skDokPastLockedBanner" role="status" class="mt-2.5 pt-2.5 border-t border-amber-300/80 dark:border-amber-500/35 flex items-center gap-2 text-xs text-amber-900 dark:text-amber-200 font-medium">
                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                <span><strong>Mode Lihat Saja (Hari Berlalu):</strong> Dokumen tanggal <strong><?= e($tanggal) ?></strong> terkunci bagi akun selain Administrator. Anda tetap dapat melihat, mencetak, dan mengunduh PDF.</span>
            </div>
        <?php endif; ?>

        <?php if (!empty($versions)): ?>
            <div class="mt-2.5 pt-2.5 border-t border-slate-200 dark:border-slate-700/80 flex flex-wrap items-center gap-2 text-xs">
                <span class="text-slate-500 dark:text-slate-400 font-semibold">Riwayat Versi:</span>
                <?php foreach ($versions as $v): ?>
                    <?php
                      $vUrl = SiagaKhususPublisherService::publicUrl((string)$v['token']);
                      $isCur = (($v['status'] ?? '') === 'TERBIT');
                      $vId = (int)$v['id_dokumen'];
                      $vNo = (int)$v['versi'];
                      $vStatus = (string)$v['status'];
                    ?>
                    <span class="inline-flex items-center rounded-md border overflow-hidden <?= $isCur ? 'border-emerald-400 bg-emerald-50 dark:bg-emerald-500/15' : 'border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800' ?>">
                        <a href="<?= e($vUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center px-2.5 py-1 text-[11px] font-mono tabular-nums <?= $isCur ? 'text-emerald-800 dark:text-emerald-300 hover:bg-emerald-100/70 dark:hover:bg-emerald-500/25' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700' ?>">
                            v<?= $vNo ?> (<?= e($vStatus) ?>)
                        </a>
                        <?php if ($canDeletePublishedDoc): ?>
                            <button type="button"
                                    class="sk-btn-del-version inline-flex items-center justify-center px-1.5 py-1 border-l <?= $isCur ? 'border-emerald-300 dark:border-emerald-500/40' : 'border-slate-200 dark:border-slate-600' ?> text-rose-600 dark:text-rose-400 hover:bg-rose-100 dark:hover:bg-rose-500/20 cursor-pointer"
                                    data-id-dokumen="<?= $vId ?>"
                                    data-versi="<?= $vNo ?>"
                                    data-status="<?= e($vStatus) ?>"
                                    title="Hapus dokumen terbit v<?= $vNo ?>"
                                    aria-label="Hapus dokumen terbit v<?= $vNo ?>">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/></svg>
                            </button>
                        <?php endif; ?>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canModifyDate): ?>
        <!-- Panel Kelola Dokumentasi Bagian D per Tim / Regu (Layar Saja, Tidak Ikut Cetak) -->
        <section id="skDokBagianDPanel" class="no-print hidden rounded-2xl border border-violet-300/80 dark:border-violet-500/40 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 bg-violet-50/70 dark:bg-violet-500/10 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Kelola Dokumentasi Bagian D (Per Tim / Regu)</h2>
                    <p class="text-[11px] text-slate-600 dark:text-slate-400">Unggah kolase baru atau pilih dari Studio Dokumentasi langsung per Tim/Posko &amp; Regu. Perubahan otomatis tersinkron ke laporan regu dan halaman <strong>D. DOKUMENTASI</strong>.</p>
                </div>
                <button type="button" id="btnSkCloseDokPanel" class="px-3 py-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">Tutup Panel</button>
            </div>
            <div id="skDokPerTimList" class="p-4 space-y-3 text-xs"></div>
        </section>
    <?php endif; ?>

    <div class="rounded-2xl border border-slate-200 dark:border-slate-700/80 bg-slate-100 dark:bg-slate-950/60 p-3 sm:p-5 overflow-x-auto">
        <p class="text-xs text-slate-600 dark:text-slate-400 mb-3 text-center">
            <?php if ($canModifyDate): ?>
                Klik teks mana saja di kertas (kop, metadata, <strong>Tabel A &amp; B</strong>, catatan penutup, blok TTD, hingga lokasi <strong>Dokumentasi</strong>) untuk mengedit langsung, lalu gunakan <strong>toolbar format melayang</strong> di bawah layar untuk mengatur font, ukuran, perataan, dan undo/redo.
            <?php else: ?>
                Pratinjau dokumen terkunci (<strong>Mode Lihat Saja</strong>) untuk tanggal yang sudah berlalu.
            <?php endif; ?>
        </p>
        <?php
          $mode = $canModifyDate ? 'editor' : ($terbit ? 'final' : 'pratinjau');
          $qrUrl = $verifyUrl;
          $versiLabel = $badgeText;
          include __DIR__ . '/partials/dokumen_sheet.php';
        ?>
    </div>

    <?php if ($canModifyDate): ?>
        <!-- Floating Format & Undo/Redo Toolbar (Layar Saja, Non-Intrusif) -->
    <div id="skFloatingFormatBar"
         class="no-print fixed bottom-3 left-1/2 -translate-x-1/2 z-40 max-w-[96vw] rounded-2xl border border-slate-300/90 dark:border-slate-600/90 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-xl px-2.5 py-1.5 flex flex-nowrap items-center gap-1 overflow-x-auto text-slate-700 dark:text-slate-200"
         role="toolbar"
         aria-label="Toolbar format dokumen Siaga SAR Khusus">
        <!-- Undo / Redo -->
        <button type="button" id="btnSkFmtUndo" disabled title="Undo (Ctrl+Z)" aria-label="Undo"
                class="sk-fmt-btn inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/></svg>
        </button>
        <button type="button" id="btnSkFmtRedo" disabled title="Redo (Ctrl+Y / Ctrl+Shift+Z)" aria-label="Redo"
                class="sk-fmt-btn inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 15l6-6m0 0l-6-6m6 6H9a6 6 0 000 12h3"/></svg>
        </button>

        <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

        <!-- Scope Toggle & Target Label -->
        <button type="button" id="btnSkFmtScope" title="Ganti cakupan format: Sel aktif vs Seluruh dokumen" aria-label="Cakupan format"
                class="sk-fmt-btn inline-flex items-center gap-1 px-2 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-[11px] font-bold cursor-pointer shrink-0">
            <span id="skFmtScopeText">Sel</span>
        </button>
        <span id="skFmtTargetLabel" class="hidden lg:inline-block max-w-[130px] truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400 px-1 shrink-0" title="Elemen aktif">Seluruh Dok.</span>

        <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

        <!-- Font Family -->
        <select id="skFmtFont" title="Jenis Font" aria-label="Jenis Font"
                class="h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1.5 text-[11px] font-medium text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-orange-500 cursor-pointer shrink-0">
            <option value="Arial">Arial</option>
            <option value="Times New Roman">Times New Roman</option>
            <option value="Calibri">Calibri</option>
            <option value="Georgia">Georgia</option>
            <option value="Tahoma">Tahoma</option>
            <option value="Verdana">Verdana</option>
            <option value="Courier New">Courier New</option>
        </select>

        <!-- Font Size Stepper -->
        <div class="inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 overflow-hidden shrink-0">
            <button type="button" id="btnSkFmtSizeDec" title="Perkecil Ukuran Teks" aria-label="Perkecil ukuran teks"
                    class="sk-fmt-btn px-1.5 h-7 text-[11px] font-bold hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">A&minus;</button>
            <span id="skFmtSizeVal" class="px-1.5 text-[10.5px] font-mono font-bold text-slate-700 dark:text-slate-200 min-w-[40px] text-center select-none">8.5pt</span>
            <button type="button" id="btnSkFmtSizeInc" title="Perbesar Ukuran Teks" aria-label="Perbesar ukuran teks"
                    class="sk-fmt-btn px-1.5 h-7 text-[11px] font-bold hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">A+</button>
        </div>

        <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

        <!-- B / I / U -->
        <button type="button" id="btnSkFmtBold" title="Tebal (Ctrl+B)" aria-label="Tebal" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs font-extrabold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">B</button>
        <button type="button" id="btnSkFmtItalic" title="Miring (Ctrl+I)" aria-label="Miring" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs italic font-serif font-bold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">I</button>
        <button type="button" id="btnSkFmtUnderline" title="Garis Bawah (Ctrl+U)" aria-label="Garis bawah" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs underline font-bold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">U</button>

        <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

        <!-- Align -->
        <button type="button" id="btnSkFmtAlignLeft" data-align="left" title="Rata Kiri" aria-label="Rata kiri" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-align sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M3 10h12M3 14h18M3 18h10"/></svg>
        </button>
        <button type="button" id="btnSkFmtAlignCenter" data-align="center" title="Rata Tengah" aria-label="Rata tengah" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-align sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M6 10h12M3 14h18M7 18h10"/></svg>
        </button>
        <button type="button" id="btnSkFmtAlignRight" data-align="right" title="Rata Kanan" aria-label="Rata kanan" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-align sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M9 10h12M3 14h18M11 18h10"/></svg>
        </button>
        <button type="button" id="btnSkFmtAlignJustify" data-align="justify" title="Rata Kiri-Kanan (Justify)" aria-label="Rata kiri-kanan" aria-pressed="false"
                class="sk-fmt-btn sk-fmt-align sk-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M3 10h18M3 14h18M3 18h18"/></svg>
        </button>

        <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

        <!-- Line Height -->
        <select id="skFmtLineHeight" title="Spasi Baris" aria-label="Spasi baris"
                class="h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1 text-[11px] font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-orange-500 cursor-pointer shrink-0">
            <option value="1">1.0</option>
            <option value="1.15">1.15</option>
            <option value="1.25">1.25</option>
            <option value="1.4">1.4</option>
            <option value="1.5">1.5</option>
            <option value="1.75">1.75</option>
        </select>

        <!-- Reset Format -->
        <button type="button" id="btnSkFmtReset" title="Reset format sel/dokumen ke bawaan" aria-label="Reset format"
                class="sk-fmt-btn inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-500/15 hover:text-rose-600 dark:hover:text-rose-400 cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182"/></svg>
        </button>

        <!-- Minimize Bar -->
        <button type="button" id="btnSkFmtMinimize" title="Sembunyikan toolbar format" aria-label="Sembunyikan toolbar format"
                class="sk-fmt-btn inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 cursor-pointer shrink-0">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
        </button>
    </div>

    <!-- Tombol Pil Kecil saat Toolbar Format Disembunyikan -->
    <button type="button" id="skFloatingFormatExpand"
            class="no-print hidden fixed bottom-4 right-4 z-40 items-center gap-1.5 px-3 py-2 rounded-full border border-slate-300 dark:border-slate-600 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-lg text-xs font-bold text-slate-800 dark:text-slate-100 hover:border-orange-400 cursor-pointer"
            title="Tampilkan toolbar format teks"
            aria-label="Tampilkan toolbar format teks">
        <span class="font-serif font-extrabold text-orange-600 dark:text-orange-400">Aa</span>
        <span>Format</span>
    </button>
    <?php endif; ?>
</div>
<script src="<?= assetUrl('assets/vendor/qrcode/qrcode.min.js') ?>"></script>
