<?php
/**
 * QR-SAR - Tab Berita Radio SAR (BRA) - Daftar Ringkas SaaS Data Table
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 */
$opsBraList = is_array($operasi['bra_sar'] ?? null) ? $operasi['bra_sar'] : [];
$opsBraTotal = count($opsBraList);
$opsSortIconSvg = '<span class="sdt-sort-icon" aria-hidden="true">'
    . '<svg class="sdt-arrow-up w-2.5 h-2.5 -mb-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 2.2 10 7.5H2z"/></svg>'
    . '<svg class="sdt-arrow-down w-2.5 h-2.5 -mt-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 9.8 2 4.5h8z"/></svg>'
    . '</span>';
?>
<div id="tab-content-bra" class="tab-pane space-y-3.5" style="display: <?= $activeTab === 'bra' ? 'block' : 'none' ?>;">
  <?php if (empty($opsBraList)): ?>
    <div class="opsd-panel p-10 text-center rounded-2xl space-y-3">
      <div class="w-11 h-11 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center mx-auto border border-slate-200 dark:border-slate-700">
        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="2"/><path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/></svg>
      </div>
      <div class="max-w-sm mx-auto space-y-1">
        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Belum Ada Berita Radio SAR (BRA)</h3>
        <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
          Terbitkan naskah telegram resmi Basarnas untuk dikirimkan ke pimpinan dan Senkom.
        </p>
      </div>
      <div class="pt-1">
        <a href="<?= BASE_URL ?>/bra.php?action=create&id_operasi=<?= $id ?>&from=laporan_awal&return_to=operasi_bra&return_op=<?= (int)$id ?>" class="opsd-accent-btn inline-flex items-center gap-1.5 h-9 px-4 rounded-xl font-semibold text-xs transition no-underline">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
          <span>Buat BRA SAR Baru</span>
        </a>
      </div>
    </div>
  <?php else: ?>
    <section class="sdt-card rounded-2xl overflow-hidden" data-sdt-root data-sdt-batch="15">
      <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <h3 id="opsBraTableCaption" class="text-sm font-bold text-slate-900 dark:text-white">Daftar Berita Radio SAR</h3>
          <span data-sdt-result-count class="sdt-num px-2 py-0.5 rounded-lg font-mono text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700/70">
            <?= $opsBraTotal ?> data
          </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <div class="relative flex-1 sm:w-52">
            <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="text" data-sdt-search placeholder="Cari BRA..." aria-label="Cari BRA dalam operasi ini" class="control control-sm w-full pl-8 pr-7 text-xs" />
            <button type="button" data-sdt-search-clear aria-label="Hapus pencarian" class="hidden absolute right-1.5 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer">
              <svg class="w-3 h-3" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
          </div>
          <a href="<?= BASE_URL ?>/bra.php?action=create&id_operasi=<?= $id ?>&from=laporan_awal&return_to=operasi_bra&return_op=<?= (int)$id ?>" class="opsd-accent-btn inline-flex items-center gap-1.5 h-8 px-3.5 rounded-lg font-semibold text-xs transition shrink-0 no-underline no-print">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
            <span>Buat BRA SAR Baru</span>
          </a>
        </div>
      </div>

      <div tabindex="0" role="region" aria-labelledby="opsBraTableCaption" class="sdt-scroll">
        <table id="opsBraTable" class="sdt-table sdt-mobile-cards min-w-[680px] text-left text-xs">
          <caption class="sr-only">Daftar Berita Radio SAR pada operasi ini</caption>
          <thead>
            <tr>
              <th scope="col" data-type="text" style="width: 21%;">
                <button type="button" class="sdt-sort-btn" commandfor="opsBraTable" command="--sort" aria-description="Sortable">
                  <span>No BRA SAR</span>
                  <?= $opsSortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="date" style="width: 15%;">
                <button type="button" class="sdt-sort-btn" commandfor="opsBraTable" command="--sort" aria-description="Sortable">
                  <span>Tanggal</span>
                  <?= $opsSortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text" style="width: 16%;">
                <button type="button" class="sdt-sort-btn" commandfor="opsBraTable" command="--sort" aria-description="Sortable">
                  <span>Kategori</span>
                  <?= $opsSortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text">
                <button type="button" class="sdt-sort-btn" commandfor="opsBraTable" command="--sort" aria-description="Sortable">
                  <span>Perihal</span>
                  <?= $opsSortIconSvg ?>
                </button>
              </th>
              <th scope="col" class="px-4 py-2.5 text-right no-print" style="width: 20%;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($opsBraList as $bra):
              $katBra = strtoupper((string)($bra['kategori'] ?? ''));
              $katLabel = in_array($katBra, ['SAR_UMUM', 'OPERASI_SAR'], true)
                  ? 'BRA OPS SAR'
                  : ($katBra === 'PERGERAKAN_KAPAL' ? 'BRA KAPAL' : 'BRA MAPEL');
              $katBadgeClass = match ($katLabel) {
                  'BRA KAPAL' => 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/25',
                  'BRA MAPEL' => 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-slate-700',
                  default => 'opsd-accent-text bg-orange-500/10 border-orange-500/25',
              };
              $dateMeta = BraHelper::formatShortDate($bra['tanggal_waktu'] ?? null, $bra['created_at'] ?? null);
              $opsBraSearch = strtolower(($bra['no_bra'] ?? '') . ' ' . $dateMeta['label'] . ' ' . $katLabel . ' ' . ($bra['perihal'] ?? ''));
            ?>
            <tr class="sdt-row" data-search="<?= e($opsBraSearch) ?>">
              <td class="sdt-num whitespace-nowrap font-mono font-bold opsd-accent-text" data-label="No BRA SAR" data-value="<?= e($bra['no_bra'] ?? '') ?>">
                <span data-sdt-hl><?= e($bra['no_bra'] ?: '-') ?></span>
              </td>
              <td class="sdt-num whitespace-nowrap font-mono text-[11.5px] text-slate-600 dark:text-slate-300" data-label="Tanggal" data-value="<?= (int)$dateMeta['timestamp'] ?>">
                <span data-sdt-hl><?= e($dateMeta['label']) ?></span>
              </td>
              <td class="whitespace-nowrap" data-label="Kategori" data-value="<?= e($katLabel) ?>">
                <span data-sdt-hl class="inline-flex items-center px-2.5 py-0.5 rounded-lg border font-mono font-bold text-[10.5px] <?= $katBadgeClass ?>">
                  <?= $katLabel ?>
                </span>
              </td>
              <td class="sdt-cell-primary" data-label="Perihal" data-value="<?= e($bra['perihal'] ?? '') ?>">
                <a href="<?= BASE_URL ?>/bra.php?view=<?= (int)$bra['id_bra'] ?>&return_to=operasi_bra&return_op=<?= (int)$id ?>" data-sdt-hl class="font-semibold text-slate-900 dark:text-white hover:underline block leading-snug">
                  <?= e($bra['perihal'] ?: 'Naskah Berita Radio SAR') ?>
                </a>
              </td>
              <td class="text-right whitespace-nowrap no-print">
                <div class="inline-flex items-center gap-1.5">
                  <a href="<?= BASE_URL ?>/bra.php?view=<?= (int)$bra['id_bra'] ?>&return_to=operasi_bra&return_op=<?= (int)$id ?>" class="opsd-accent-soft inline-flex items-center h-8 px-2.5 rounded-lg font-semibold text-xs transition no-underline">
                    <span>Lihat Dokumen</span>
                  </a>
                  <a href="<?= BASE_URL ?>/bra.php?action=edit&id=<?= (int)$bra['id_bra'] ?>&return_to=operasi_bra&return_op=<?= (int)$id ?>" class="opsd-ghost-btn inline-flex items-center h-8 px-2.5 rounded-lg font-semibold text-xs transition no-underline">
                    <span>Edit</span>
                  </a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <tr class="sdt-empty-row hidden">
              <td colspan="5" class="py-9 text-center text-slate-400 text-xs">Tidak ada BRA SAR yang cocok dengan pencarian.</td>
            </tr>
            <tr class="sdt-skeleton-row hidden" aria-hidden="true">
              <td colspan="5" class="px-4 py-4">
                <div class="grid grid-cols-12 gap-3"><div class="col-span-3 sdt-skeleton-bar"></div><div class="col-span-2 sdt-skeleton-bar"></div><div class="col-span-2 sdt-skeleton-bar"></div><div class="col-span-5 sdt-skeleton-bar"></div></div>
              </td>
            </tr>
          </tbody>
        </table>
        <div data-sdt-sentinel class="h-1 w-full" aria-hidden="true"></div>
      </div>

      <div class="sdt-footer">
        <div data-sdt-footer-range class="sdt-num font-medium text-slate-600 dark:text-slate-300">
          Menampilkan 1&ndash;<?= min(15, $opsBraTotal) ?> dari <?= $opsBraTotal ?> data
        </div>
        <div class="flex items-center gap-2">
          <span data-sdt-footer-hint class="text-[11px] text-slate-400"></span>
          <button type="button" data-sdt-load-more class="hidden opsd-ghost-btn h-7 px-2.5 rounded-lg text-[11px] font-semibold cursor-pointer transition">Muat 15 berikutnya</button>
        </div>
      </div>
      <div data-sdt-live-status role="status" class="sdt-sr-status"></div>
    </section>
  <?php endif; ?>
</div>
