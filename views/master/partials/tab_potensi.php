<?php
/**
 * QR-SAR - Master Data Tab Partial: Potensi SAR & Tim Penyelamat (Full-Width SaaS Data Table, 10/batch + On-Demand Add Modal)
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$isAdmin = AuthHelper::isAdmin();
$timRows = is_array($masterTim ?? null) ? $masterTim : [];
$timTotal = count($timRows);
$mstSortIconSvg = '<span class="sdt-sort-icon" aria-hidden="true">'
    . '<svg class="sdt-arrow-up w-2.5 h-2.5 -mb-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 2.2 10 7.5H2z"/></svg>'
    . '<svg class="sdt-arrow-down w-2.5 h-2.5 -mt-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 9.8 2 4.5h8z"/></svg>'
    . '</span>';
?>
<div class="space-y-4">
  <!-- Full-Width Modern SaaS Tim Data Table -->
  <section class="sdt-card rounded-2xl overflow-hidden" data-sdt-root data-sdt-batch="10">
    <!-- Smart Toolbar -->
    <div class="px-4 sm:px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <h2 id="tableMasterTimCaption" class="text-sm font-bold text-slate-900 dark:text-white truncate">Daftar Tim &amp; Potensi SAR</h2>
        <span data-sdt-result-count class="sdt-num font-mono text-[11px] font-semibold px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/80 whitespace-nowrap">
          <?= $timTotal ?> data
        </span>
        <?php if (!$isAdmin): ?>
          <span class="inline-flex items-center px-2 py-0.5 rounded-md font-mono font-semibold text-[10.5px] bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70">
            Mode Baca
          </span>
        <?php endif; ?>
      </div>

      <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 shrink-0">
        <div class="relative w-full sm:w-64">
          <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="text" id="filterMasterTim" value="<?= e($searchQ ?? '') ?>" data-sdt-search placeholder="Cari nama potensi atau instansi..." aria-label="Cari nama potensi" onkeyup="filterTable('filterMasterTim', 'tableMasterTim')" class="control control-sm w-full pl-8 pr-7 text-xs">
          <button type="button" data-sdt-search-clear aria-label="Hapus pencarian" class="<?= empty($searchQ) ? 'hidden' : '' ?> absolute right-1.5 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
          </button>
        </div>

        <?php if ($isAdmin): ?>
          <button type="button" id="btnOpenAddTim" class="mst-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            <span>Tambah Potensi</span>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="tableMasterTimCaption" class="sdt-scroll">
      <table class="sdt-table sdt-mobile-cards min-w-[440px] text-left text-xs" id="tableMasterTim">
        <caption class="sr-only">Daftar Tim dan Instansi Potensi SAR</caption>
        <thead>
          <tr>
            <th scope="col" data-type="number" style="width: 72px;">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterTim" command="--sort" aria-description="Sortable">
                <span>No</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <th scope="col" data-type="text">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterTim" command="--sort" aria-description="Sortable">
                <span>Nama Tim / Instansi Potensi</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <?php if ($isAdmin): ?>
              <th scope="col" class="px-4 py-2.5 text-right" style="width: 108px;">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($timRows as $idx => $t):
            $timSearch = strtolower(($idx + 1) . ' ' . ($t['nama_tim'] ?? ''));
          ?>
            <tr class="sdt-row" data-search="<?= e($timSearch) ?>">
              <td class="text-slate-400 font-mono sdt-num whitespace-nowrap" data-label="No" data-value="<?= $idx + 1 ?>">
                <?= $idx + 1 ?>
              </td>
              <td class="sdt-cell-primary font-semibold text-slate-900 dark:text-white" data-label="Nama Tim / Instansi" data-value="<?= e($t['nama_tim']) ?>">
                <span data-sdt-hl><?= e($t['nama_tim']) ?></span>
              </td>
              <?php if ($isAdmin): ?>
                <td class="text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5 justify-end">
                    <button type="button"
                            data-id="<?= (int)$t['id_tim'] ?>"
                            data-nama="<?= e($t['nama_tim']) ?>"
                            onclick="openEditTimModal(this)"
                            aria-label="Edit tim potensi SAR"
                            class="mst-ghost-btn inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition cursor-pointer"
                            title="Edit Tim / Potensi SAR">
                      <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                    </button>
                    <form method="POST" action="<?= BASE_URL ?>/master.php?action=delete_tim" class="inline-flex" data-confirm="Apakah Anda yakin ingin menghapus &quot;<?= e($t['nama_tim']) ?>&quot; dari master data?" data-confirm-title="Hapus Master Tim" data-confirm-btn="Ya, Hapus" data-confirm-danger="true">
                      <?= csrfInput() ?>
                      <input type="hidden" name="id" value="<?= (int)$t['id_tim'] ?>">
                      <button type="submit" aria-label="Hapus tim potensi" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:border-rose-200 dark:hover:border-rose-900 transition cursor-pointer" title="Hapus Tim / Potensi">
                        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      </button>
                    </form>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>

          <tr class="sdt-empty-row <?= empty($timRows) ? '' : 'hidden' ?>">
            <td colspan="<?= $isAdmin ? 3 : 2 ?>" class="py-10 text-center text-slate-400 text-xs">
              <?= empty($timRows) ? 'Belum ada data Potensi SAR.' : 'Tidak ada Tim / Potensi SAR yang cocok dengan kata kunci pencarian.' ?>
            </td>
          </tr>

          <tr class="sdt-skeleton-row hidden" aria-hidden="true">
            <td colspan="<?= $isAdmin ? 3 : 2 ?>" class="px-4 py-4">
              <div class="grid grid-cols-12 gap-3"><div class="col-span-2 sdt-skeleton-bar"></div><div class="col-span-8 sdt-skeleton-bar"></div><div class="col-span-2 sdt-skeleton-bar"></div></div>
            </td>
          </tr>
        </tbody>
      </table>
      <div data-sdt-sentinel class="h-1 w-full" aria-hidden="true"></div>
    </div>

    <!-- Compact Footer Status Bar -->
    <div class="sdt-footer">
      <div data-sdt-footer-range class="sdt-num font-medium text-slate-600 dark:text-slate-300">
        Menampilkan <?= $timTotal > 0 ? '1&ndash;' . min(10, $timTotal) : '0' ?> dari <?= $timTotal ?> data
      </div>
      <div class="flex items-center gap-2">
        <span data-sdt-footer-hint class="text-[11px] text-slate-400"></span>
        <button type="button" data-sdt-load-more class="hidden mst-ghost-btn h-7 px-2.5 rounded-lg text-[11px] font-semibold cursor-pointer transition">Muat 10 berikutnya</button>
      </div>
    </div>
    <div data-sdt-live-status role="status" class="sdt-sr-status"></div>
  </section>
</div>

<?php if ($isAdmin): ?>
<!-- Native Modal: Tambah Tim / Potensi SAR (Hanya muncul saat tombol Tambah Potensi diklik) -->
<dialog id="modalAddTim" class="adm-dialog adm-dialog--sm" closedby="any" aria-labelledby="modalAddTimTitle">
  <div class="flex flex-col max-h-[min(90dvh,560px)] overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
        </span>
        <div class="min-w-0">
          <h1 id="modalAddTimTitle" class="text-sm font-bold text-slate-900 dark:text-white truncate">Tambah Tim / Potensi SAR</h1>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tambahkan unsur potensi atau instansi SAR gabungan baru.</p>
        </div>
      </div>
      <button type="button" data-close-add-tim class="adm-dialog-close" aria-label="Tutup jendela tambah potensi SAR">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <form id="formAddTim" method="POST" action="<?= BASE_URL ?>/master.php?action=add_tim" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <?= csrfInput() ?>
      <div class="p-5 space-y-4 overflow-y-auto flex-1">
        <div class="space-y-1.5">
          <label for="addTimNama" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nama Tim Penyelamat / Potensi SAR <span class="text-rose-500">*</span></label>
          <input id="addTimNama" type="text" name="nama_tim" required placeholder="Contoh: Tim Rescue KPP Kendari / Polairud" class="control control-sm w-full font-medium">
        </div>
      </div>

      <div class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50 flex items-center justify-end gap-2.5 shrink-0">
        <button type="button" data-close-add-tim class="mst-ghost-btn inline-flex items-center justify-center h-9 px-4 rounded-xl text-xs font-semibold transition cursor-pointer">
          Batal
        </button>
        <button type="submit" class="mst-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-5 rounded-xl font-bold text-xs transition cursor-pointer">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
          <span>Simpan ke Master Tim</span>
        </button>
      </div>
    </form>
  </div>
</dialog>

<script>
(function() {
  const dlg = document.getElementById('modalAddTim');
  const openBtn = document.getElementById('btnOpenAddTim');
  const form = document.getElementById('formAddTim');
  const firstInput = document.getElementById('addTimNama');
  if (!dlg || !openBtn) return;

  if (!('closedBy' in HTMLDialogElement.prototype)) {
    let outsideDown = false;
    const isOut = (e) => { const r = dlg.getBoundingClientRect(); return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom; };
    dlg.addEventListener('pointerdown', (e) => { outsideDown = isOut(e); });
    dlg.addEventListener('pointerup', (e) => { if (outsideDown && isOut(e)) dlg.close(); });
  }

  openBtn.addEventListener('click', function() {
    if (form) form.reset();
    if (typeof dlg.showModal === 'function') { if (!dlg.open) dlg.showModal(); } else { dlg.setAttribute('open', ''); }
    if (firstInput) firstInput.focus();
  });

  dlg.querySelectorAll('[data-close-add-tim]').forEach(function(btn) {
    btn.addEventListener('click', function() {
      if (typeof dlg.close === 'function') dlg.close(); else dlg.removeAttribute('open');
    });
  });

  dlg.addEventListener('close', function() { dlg.returnValue = ''; });
})();
</script>
<?php endif; ?>
