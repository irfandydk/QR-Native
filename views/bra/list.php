<?php
/**
 * QR-SAR - Arsip Berita Radio SAR (BRA SAR)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Modern SaaS Data Table: Instant Search + Highlight, Sortable Headers,
 * Kolom Tanggal Ringkas (20 Nov 2026), Sticky Header, Infinite Scroll (15/batch),
 * Multiple Selection + Floating Dark Bulk PDF ZIP Bar, & Auto Mobile Card View.
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$kategoriFilter = strtoupper($_GET['kategori'] ?? 'SEMUA');
if ($kategoriFilter !== 'SEMUA') {
    $kategoriFilter = BraHelper::normalizeCategory($kategoriFilter);
}
$searchQuery = trim($_GET['q'] ?? '');

// Ringkasan jumlah per kategori dalam 1 kueri agregasi
$braStats = BraModel::getStats();
$countAll = (int)($braStats['total'] ?? 0);
$countMapel = (int)($braStats['mapel'] ?? 0);
$countOperasiSar = (int)($braStats['operasi_sar'] ?? $braStats['sar_umum'] ?? 0);
$countKapal = (int)($braStats['kapal'] ?? 0);

// Daftar BRA tersaring tanpa N+1 section query
$katParam = ($kategoriFilter !== 'SEMUA') ? $kategoriFilter : null;
$braList = BraModel::getAll($katParam, $searchQuery !== '' ? $searchQuery : null, false);
$totalFiltered = count($braList);
$csrfTokenVal = csrfToken();

$sortIconSvg = '<span class="sdt-sort-icon" aria-hidden="true">'
    . '<svg class="sdt-arrow-up w-2.5 h-2.5 -mb-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 2.2 10 7.5H2z"/></svg>'
    . '<svg class="sdt-arrow-down w-2.5 h-2.5 -mt-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 9.8 2 4.5h8z"/></svg>'
    . '</span>';
?>

<style>
  .bra-accent-btn { background-color: var(--primary); color: #fff !important; border: 1px solid transparent; }
  .bra-accent-btn:hover { background-color: var(--primary-hover); color: #fff !important; }
  .bra-accent-soft { background-color: color-mix(in srgb, var(--primary) 10%, transparent); color: var(--m-accent-text, var(--primary)) !important; border: 1px solid color-mix(in srgb, var(--primary) 26%, transparent); }
  .bra-accent-soft:hover { background-color: var(--primary); color: #fff !important; border-color: transparent; }
  .bra-accent-text { color: var(--m-accent-text, var(--primary)); }
  .bra-ghost-btn { background-color: var(--bg-card); color: var(--text-main); border: 1px solid var(--border-color); }
  .bra-ghost-btn:hover { background-color: var(--bg-card-subtle); }
  .bra-metric-item { position: relative; display: block; border-radius: 0.75rem; padding: 0.7rem 0.9rem; border: 1px solid var(--border-color); background-color: var(--bg-card); transition: border-color 160ms ease, background-color 160ms ease; }
  .bra-metric-item:hover { border-color: color-mix(in srgb, var(--primary) 35%, var(--border-color)); }
  .bra-metric-item[data-active="true"] { border-color: var(--primary); background-color: color-mix(in srgb, var(--primary) 6%, var(--bg-card)); }
  .bra-metric-item[data-active="true"] .bra-metric-label,
  .bra-metric-item[data-active="true"] .bra-metric-val { color: var(--m-accent-text, var(--primary)); }
  .bra-accent-btn:focus-visible, .bra-accent-soft:focus-visible, .bra-ghost-btn:focus-visible, .bra-metric-item:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
  @media (prefers-reduced-motion: reduce) { .bra-accent-btn, .bra-accent-soft, .bra-ghost-btn, .bra-metric-item { transition: none !important; } }
</style>

<div class="max-w-7xl mx-auto space-y-4">
  <h1 class="sr-only">Arsip Berita Radio SAR (BRA SAR)</h1>

  <!-- ======================================================== -->
  <!-- 1. 4-METRIC INTERACTIVE CATEGORY RAIL                    -->
  <!-- ======================================================== -->
  <section aria-label="Ringkasan kategori dokumen BRA SAR" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <a href="<?= BASE_URL ?>/bra.php?kategori=SEMUA<?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>"
       data-active="<?= $kategoriFilter === 'SEMUA' ? 'true' : 'false' ?>"
       class="bra-metric-item no-underline">
      <div class="bra-metric-label text-[11px] font-semibold text-slate-500 dark:text-slate-400">Semua Telegram</div>
      <div class="mt-1 flex items-baseline gap-2">
        <span class="bra-metric-val sdt-num text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countAll ?></span>
        <span class="text-[11px] text-slate-500 dark:text-slate-400">dokumen</span>
      </div>
    </a>

    <a href="<?= BASE_URL ?>/bra.php?kategori=MAPEL<?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>"
       data-active="<?= $kategoriFilter === 'MAPEL' ? 'true' : 'false' ?>"
       class="bra-metric-item no-underline">
      <div class="bra-metric-label text-[11px] font-semibold text-slate-500 dark:text-slate-400">BRA Mapel</div>
      <div class="mt-1 flex items-baseline gap-2">
        <span class="bra-metric-val sdt-num text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countMapel ?></span>
        <span class="text-[11px] text-slate-500 dark:text-slate-400">dokumen</span>
      </div>
    </a>

    <a href="<?= BASE_URL ?>/bra.php?kategori=OPERASI_SAR<?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>"
       data-active="<?= $kategoriFilter === 'OPERASI_SAR' ? 'true' : 'false' ?>"
       class="bra-metric-item no-underline">
      <div class="bra-metric-label text-[11px] font-semibold text-slate-500 dark:text-slate-400">BRA Ops SAR</div>
      <div class="mt-1 flex items-baseline gap-2">
        <span class="bra-metric-val sdt-num text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countOperasiSar ?></span>
        <span class="text-[11px] text-slate-500 dark:text-slate-400">dokumen</span>
      </div>
    </a>

    <a href="<?= BASE_URL ?>/bra.php?kategori=PERGERAKAN_KAPAL<?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>"
       data-active="<?= $kategoriFilter === 'PERGERAKAN_KAPAL' ? 'true' : 'false' ?>"
       class="bra-metric-item no-underline">
      <div class="bra-metric-label text-[11px] font-semibold text-slate-500 dark:text-slate-400">BRA Kapal</div>
      <div class="mt-1 flex items-baseline gap-2">
        <span class="bra-metric-val sdt-num text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countKapal ?></span>
        <span class="text-[11px] text-slate-500 dark:text-slate-400">dokumen</span>
      </div>
    </a>
  </section>

  <!-- ======================================================== -->
  <!-- 2. MODERN SAAS DATA TABLE CARD (TOOLBAR + TABLE + FOOTER)-->
  <!-- ======================================================== -->
  <?php if (empty($braList)): ?>
    <section class="sdt-card rounded-2xl overflow-hidden">
      <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
          <?php if ($kategoriFilter !== 'SEMUA'): ?>
            <span>Kategori: <strong class="bra-accent-text"><?= e($kategoriFilter) ?></strong></span>
            <a href="<?= BASE_URL ?>/bra.php" class="bra-accent-text font-semibold hover:underline">Reset</a>
          <?php else: ?>
            <span>Arsip Berita Radio SAR</span>
          <?php endif; ?>
        </div>
        <a href="<?= BASE_URL ?>/index.php" class="text-xs text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-medium transition-colors">
          &larr; Dashboard
        </a>
      </div>
      <div class="p-10 sm:p-12 text-center space-y-3">
        <div class="w-11 h-11 mx-auto rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center border border-slate-200 dark:border-slate-700">
          <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><circle cx="12" cy="12" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/></svg>
        </div>
        <div class="max-w-sm mx-auto space-y-1">
          <h2 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Tidak Ada Naskah BRA Ditemukan</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
            <?= $searchQuery ? 'Tidak ada hasil untuk pencarian "' . htmlspecialchars($searchQuery) . '".' : 'Belum ada dokumen Berita Radio SAR yang tersimpan pada kategori ini.' ?>
          </p>
        </div>
        <div class="pt-1">
          <a href="<?= BASE_URL ?>/bra.php?action=create&kategori=<?= $kategoriFilter === 'SEMUA' ? 'OPERASI_SAR' : $kategoriFilter ?>" class="bra-accent-btn inline-flex items-center gap-1.5 h-9 px-4 text-xs font-bold rounded-xl transition no-underline">
            <span>Buat Naskah BRA Baru</span>
          </a>
        </div>
      </div>
    </section>
  <?php else: ?>
    <section
      id="bra-container-list"
      class="sdt-card rounded-2xl overflow-hidden"
      data-sdt-root
      data-sdt-batch="15"
      data-sdt-selectable="true"
      data-sdt-bulk-bar="braBulkActionBar"
      data-sdt-bulk-pdf-url="<?= e(BASE_URL . '/bra.php?action=bulk_pdf') ?>"
      data-sdt-csrf="<?= e($csrfTokenVal) ?>"
    >
      <!-- Smart Toolbar -->
      <div class="px-4 sm:px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 space-y-3">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
          <!-- Left: Instant Search + Live Count Indicator -->
          <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-0">
            <div class="relative flex-1 min-w-[220px] xl:max-w-md">
              <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              <input type="text"
                     id="bra-search-input"
                     name="q"
                     data-sdt-search
                     value="<?= htmlspecialchars($searchQuery) ?>"
                     placeholder="Cari nomor BRA, tanggal, kategori, perihal, SMC..."
                     aria-label="Cari nomor BRA, tanggal, kategori, perihal, atau SMC"
                     class="control control-sm w-full placeholder:text-slate-400 dark:placeholder:text-slate-500 pl-9 pr-8 text-xs" />
              <button type="button"
                      id="btn-clear-bra-search"
                      data-sdt-search-clear
                      onclick="clearBraSearch()"
                      aria-label="Hapus pencarian"
                      class="<?= empty($searchQuery) ? 'hidden' : '' ?> absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                      title="Hapus Pencarian">
                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
              </button>
            </div>

            <span data-sdt-result-count class="sdt-num inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-mono font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/80 whitespace-nowrap">
              <?= $totalFiltered ?> data
            </span>

            <?php if ($kategoriFilter !== 'SEMUA'): ?>
              <a href="<?= BASE_URL ?>/bra.php" class="bra-accent-text text-[11px] font-semibold hover:underline whitespace-nowrap">Reset Kategori</a>
            <?php endif; ?>
          </div>

          <!-- Right: Create Actions + Back Link -->
          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="<?= BASE_URL ?>/bra.php?action=create&kategori=OPERASI_SAR"
               class="bra-accent-btn inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition whitespace-nowrap no-underline">
              <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
              <span>BRA Ops SAR</span>
            </a>

            <a href="<?= BASE_URL ?>/bra.php?action=create&kategori=MAPEL"
               class="bra-ghost-btn inline-flex items-center gap-1.5 h-9 px-3 rounded-xl text-xs font-semibold transition whitespace-nowrap no-underline">
              <svg class="w-3.5 h-3.5 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
              <span>BRA Mapel</span>
            </a>

            <a href="<?= BASE_URL ?>/bra.php?action=create&kategori=PERGERAKAN_KAPAL"
               class="bra-ghost-btn inline-flex items-center gap-1.5 h-9 px-3 rounded-xl text-xs font-semibold transition whitespace-nowrap no-underline">
              <svg class="w-3.5 h-3.5 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
              <span>BRA Kapal</span>
            </a>

            <a href="<?= BASE_URL ?>/index.php" class="text-[11px] text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-semibold pl-1 whitespace-nowrap transition-colors">
              &larr; Dashboard
            </a>
          </div>
        </div>

        <!-- Mobile-only Select All helper (since thead hides < 768px) -->
        <div class="flex md:hidden items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800/80 text-xs">
          <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer select-none">
            <input type="checkbox" class="sdt-check" data-sdt-select-all aria-label="Pilih semua dokumen BRA yang tampil" />
            <span>Pilih semua yang tampil</span>
          </label>
          <span class="text-[11px] text-slate-400">Centang untuk unduh PDF</span>
        </div>
      </div>

      <!-- Accessible Scrollable Sticky-Header Table Container -->
      <div tabindex="0" role="region" aria-labelledby="braArchiveTableCaption" class="sdt-scroll">
        <table id="braArchiveTable" class="sdt-table sdt-mobile-cards min-w-[780px] text-left">
          <caption id="braArchiveTableCaption" class="sr-only">Daftar arsip Berita Radio SAR (BRA SAR)</caption>
          <thead>
            <tr>
              <th scope="col" class="px-3 py-2.5 text-center" style="width: 48px;">
                <label class="sdt-check-wrap mx-auto" title="Pilih semua dokumen BRA">
                  <input type="checkbox" id="bra-select-all" class="sdt-check" data-sdt-select-all aria-label="Pilih semua dokumen BRA SAR" />
                </label>
              </th>
              <th scope="col" data-type="text" style="width: 21%;">
                <button type="button" class="sdt-sort-btn" commandfor="braArchiveTable" command="--sort" aria-description="Sortable">
                  <span>No BRA SAR</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="date" style="width: 14%;">
                <button type="button" class="sdt-sort-btn" commandfor="braArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Tanggal</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text" style="width: 15%;">
                <button type="button" class="sdt-sort-btn" commandfor="braArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Kategori</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text">
                <button type="button" class="sdt-sort-btn" commandfor="braArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Perihal</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" class="px-4 py-2.5 text-right" style="width: 15%;">Aksi</th>
            </tr>
          </thead>
          <tbody class="text-xs">
            <?php foreach ($braList as $bra): ?>
              <?php
                $idBra = (int)$bra['id_bra'];
                $kategori = strtoupper($bra['kategori'] ?? 'MAPEL');
                $badgeClass = match($kategori) {
                    'MAPEL' => 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-slate-700',
                    'PERGERAKAN_KAPAL' => 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/25',
                    default => 'bra-accent-text bg-orange-500/10 border-orange-500/25',
                };
                $kategoriLabel = match($kategori) {
                    'MAPEL' => 'BRA MAPEL',
                    'PERGERAKAN_KAPAL' => 'BRA KAPAL',
                    default => 'BRA OPS SAR',
                };
                $dateMeta = BraHelper::formatShortDate($bra['tanggal_waktu'] ?? null, $bra['created_at'] ?? null);
                $searchDataStr = strtolower(
                    ($bra['no_bra'] ?? '') . ' ' .
                    $dateMeta['label'] . ' ' .
                    $kategoriLabel . ' ' .
                    ($bra['perihal'] ?? '') . ' ' .
                    ($bra['nama_smc'] ?? '') . ' ' .
                    ($bra['pengirim'] ?? '') . ' ' .
                    ($bra['nama_operasi'] ?? '')
                );
              ?>
              <tr class="bra-item-row sdt-row" data-bra-id="<?= $idBra ?>" data-search="<?= htmlspecialchars($searchDataStr) ?>">
                <!-- 0. Checkbox Pilih -->
                <td class="text-center whitespace-nowrap" data-label="Pilih">
                  <label class="sdt-check-wrap">
                    <input type="checkbox" class="sdt-check sdt-row-check" value="<?= $idBra ?>" aria-label="Pilih BRA <?= e($bra['no_bra'] ?? (string)$idBra) ?>" />
                  </label>
                </td>

                <!-- 1. No BRA SAR -->
                <td class="whitespace-nowrap" data-label="No BRA SAR" data-value="<?= e($bra['no_bra'] ?? '') ?>">
                  <div class="inline-flex items-center gap-1.5 font-mono sdt-num font-bold bra-accent-text">
                    <span data-sdt-hl><?= htmlspecialchars($bra['no_bra'] ?? '-') ?></span>
                    <button type="button"
                            data-no-bra="<?= e($bra['no_bra'] ?? '') ?>"
                            onclick="copyBraNo(this.dataset.noBra, this)"
                            aria-label="Salin nomor dokumen"
                            title="Salin Nomor Dokumen"
                            class="p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer shrink-0">
                      <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="13" height="13" x="9" y="9" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                    </button>
                  </div>
                </td>

                <!-- 2. Tanggal BRA SAR -->
                <td class="whitespace-nowrap font-mono sdt-num text-[11.5px] font-medium text-slate-600 dark:text-slate-300" data-label="Tanggal" data-value="<?= (int)$dateMeta['timestamp'] ?>">
                  <span data-sdt-hl><?= e($dateMeta['label']) ?></span>
                </td>

                <!-- 3. Kategori -->
                <td class="whitespace-nowrap" data-label="Kategori" data-value="<?= e($kategoriLabel) ?>">
                  <span data-sdt-hl class="inline-flex items-center px-2.5 py-0.5 text-[10.5px] font-bold rounded-lg border font-mono <?= $badgeClass ?>">
                    <?= $kategoriLabel ?>
                  </span>
                </td>

                <!-- 4. Perihal -->
                <td class="sdt-cell-primary" data-label="Perihal" data-value="<?= e($bra['perihal'] ?? '') ?>">
                  <a href="<?= BASE_URL ?>/bra.php?view=<?= $idBra ?>" data-sdt-hl class="font-semibold text-slate-900 dark:text-white hover:underline block leading-snug">
                    <?= htmlspecialchars($bra['perihal'] ?? 'Naskah Berita Radio SAR') ?>
                  </a>
                </td>

                <!-- 5. Aksi Cepat -->
                <td class="text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <a href="<?= BASE_URL ?>/bra.php?view=<?= $idBra ?>"
                       class="bra-accent-soft inline-flex items-center h-8 px-2.5 rounded-lg font-semibold text-xs transition no-underline"
                       title="Lihat Dokumen">
                      Lihat
                    </a>

                    <a href="<?= BASE_URL ?>/bra.php?action=edit&id=<?= $idBra ?>"
                       class="bra-ghost-btn inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition"
                       aria-label="Edit naskah BRA"
                       title="Koreksi / Edit Naskah">
                      <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                    </a>

                    <?php if (AuthHelper::canDelete()): ?>
                      <form method="POST" action="<?= BASE_URL ?>/bra.php?action=delete" class="inline-flex" data-confirm="Apakah Anda yakin ingin menghapus naskah Berita Radio SAR <?= htmlspecialchars($bra['no_bra']) ?>? Tindakan ini tidak dapat dibatalkan." data-confirm-title="Hapus Dokumen BRA SAR" data-confirm-btn="Ya, Hapus" data-confirm-danger="true">
                        <?= csrfInput() ?>
                        <input type="hidden" name="id" value="<?= $idBra ?>">
                        <button type="submit" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:border-rose-200 dark:hover:border-rose-900 transition cursor-pointer" aria-label="Hapus dokumen BRA" title="Hapus Dokumen">
                          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>

            <!-- Empty Search Result Row -->
            <tr class="sdt-empty-row hidden">
              <td colspan="6" class="py-10 text-center text-slate-400 text-xs">
                Tidak ada dokumen BRA SAR yang cocok dengan kata kunci pencarian Anda.
              </td>
            </tr>

            <!-- Infinite Scroll Skeleton Loader Row -->
            <tr class="sdt-skeleton-row hidden" aria-hidden="true">
              <td colspan="6" class="px-4 py-4">
                <div class="grid grid-cols-12 gap-3 items-center">
                  <div class="col-span-3 sdt-skeleton-bar"></div>
                  <div class="col-span-2 sdt-skeleton-bar"></div>
                  <div class="col-span-2 sdt-skeleton-bar"></div>
                  <div class="col-span-5 sdt-skeleton-bar"></div>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div data-sdt-sentinel class="h-1 w-full" aria-hidden="true"></div>
      </div>

      <!-- Compact Footer Status Bar -->
      <div class="sdt-footer">
        <div data-sdt-footer-range class="sdt-num font-medium text-slate-600 dark:text-slate-300">
          Menampilkan 1&ndash;<?= min(15, $totalFiltered) ?> dari <?= $totalFiltered ?> data
        </div>
        <div class="flex items-center gap-2.5">
          <span data-sdt-footer-hint class="text-[11px] text-slate-400"></span>
          <button type="button" data-sdt-load-more class="hidden bra-ghost-btn h-7 px-2.5 rounded-lg text-[11px] font-semibold cursor-pointer transition">
            Muat 15 berikutnya
          </button>
        </div>
      </div>

      <div data-sdt-live-status role="status" class="sdt-sr-status"></div>
    </section>

    <!-- ======================================================== -->
    <!-- 3. FLOATING DARK BULK ACTION BAR (PDF / ZIP DOWNLOAD)    -->
    <!-- ======================================================== -->
    <div id="braBulkActionBar" class="sdt-bulk-bar no-print" role="region" aria-label="Aksi massal dokumen BRA terpilih" aria-hidden="true">
      <div class="sdt-bulk-count">
        <span class="sdt-bulk-dot" aria-hidden="true"></span>
        <span data-sdt-bulk-count>0 dipilih</span>
      </div>

      <div class="flex items-center gap-2">
        <button type="button" data-sdt-bulk-pdf class="sdt-bulk-btn-primary">
          <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
          <span data-sdt-bulk-pdf-label>Unduh PDF</span>
        </button>

        <button type="button" data-sdt-bulk-clear class="sdt-bulk-btn-ghost">
          <span>Batal Pilih</span>
        </button>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
function copyBraNo(noBra, btnEl) {
  if (!navigator.clipboard) {
    const tempInput = document.createElement('input');
    tempInput.value = noBra;
    document.body.appendChild(tempInput);
    tempInput.select();
    document.execCommand('copy');
    document.body.removeChild(tempInput);
    if (typeof showToast === 'function') {
      showToast(`Nomor dokumen ${noBra} disalin!`, 'success');
    }
    return;
  }
  navigator.clipboard.writeText(noBra).then(() => {
    if (typeof showToast === 'function') {
      showToast(`Nomor dokumen ${noBra} disalin!`, 'success');
    }
  });
}

function clearBraSearch() {
  const input = document.getElementById('bra-search-input');
  if (input) {
    input.value = '';
    const inst = window.SaasDataTable && window.SaasDataTable.getInstance('braArchiveTable');
    if (inst) {
      inst.applyFilter('');
    }
    input.focus();
  }
}
</script>
