<?php
/**
 * QR-SAR - Master Data Tab Partial: Pejabat Berwenang & Penandatangan SMC (Full-Width SaaS Data Table, 10/batch + On-Demand Add Modal)
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$isAdmin = AuthHelper::isAdmin();
$pejabatRows = is_array($pejabatList ?? null) ? $pejabatList : [];
$pejabatTotal = count($pejabatRows);
$mstSortIconSvg = '<span class="sdt-sort-icon" aria-hidden="true">'
    . '<svg class="sdt-arrow-up w-2.5 h-2.5 -mb-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 2.2 10 7.5H2z"/></svg>'
    . '<svg class="sdt-arrow-down w-2.5 h-2.5 -mt-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 9.8 2 4.5h8z"/></svg>'
    . '</span>';
?>
<div class="space-y-4">
  <!-- Full-Width Modern SaaS Pejabat Data Table -->
  <section class="sdt-card rounded-2xl overflow-hidden" data-sdt-root data-sdt-batch="10">
    <!-- Smart Toolbar -->
    <div class="px-4 sm:px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <h2 id="tableMasterPejabatCaption" class="text-sm font-bold text-slate-900 dark:text-white truncate">Daftar Pejabat &amp; SMC</h2>
        <span data-sdt-result-count class="sdt-num font-mono text-[11px] font-semibold px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/80 whitespace-nowrap">
          <?= $pejabatTotal ?> data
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
          <input type="text" id="filterMasterPejabat" value="<?= e($searchQ ?? '') ?>" data-sdt-search placeholder="Cari nama, jabatan, NIP..." aria-label="Cari nama pejabat" onkeyup="filterTable('filterMasterPejabat', 'tableMasterPejabat')" class="control control-sm w-full pl-8 pr-7 text-xs">
          <button type="button" data-sdt-search-clear aria-label="Hapus pencarian" class="<?= empty($searchQ) ? 'hidden' : '' ?> absolute right-1.5 top-1/2 -translate-y-1/2 p-1 rounded text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
          </button>
        </div>

        <?php if ($isAdmin): ?>
          <button type="button" id="btnOpenAddPejabat" class="mst-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            <span>Tambah Pejabat</span>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="tableMasterPejabatCaption" class="sdt-scroll">
      <table class="sdt-table sdt-mobile-cards min-w-[600px] text-left text-xs" id="tableMasterPejabat">
        <caption class="sr-only">Daftar Pejabat Berwenang dan Penandatangan SMC</caption>
        <thead>
          <tr>
            <th scope="col" data-type="number" style="width: 64px;">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterPejabat" command="--sort" aria-description="Sortable">
                <span>No</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <th scope="col" data-type="text">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterPejabat" command="--sort" aria-description="Sortable">
                <span>Pejabat &amp; Jabatan</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <th scope="col" data-type="text" style="width: 26%;">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterPejabat" command="--sort" aria-description="Sortable">
                <span>NIP / Pangkat</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <th scope="col" data-type="text" style="width: 17%;">
              <button type="button" class="sdt-sort-btn" commandfor="tableMasterPejabat" command="--sort" aria-description="Sortable">
                <span>Status SMC</span>
                <?= $mstSortIconSvg ?>
              </button>
            </th>
            <?php if ($isAdmin): ?>
              <th scope="col" class="px-4 py-2.5 text-right" style="width: 108px;">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pejabatRows as $idx => $p):
            $isSmc = !empty($p['is_default_smc']);
            $pejSearch = strtolower(($idx + 1) . ' ' . ($p['nama'] ?? '') . ' ' . ($p['jabatan'] ?? '') . ' ' . ($p['pangkat'] ?? '') . ' ' . ($p['nip'] ?? '') . ($isSmc ? ' default smc' : ''));
          ?>
            <tr class="sdt-row" data-search="<?= e($pejSearch) ?>">
              <td class="text-slate-400 font-mono sdt-num whitespace-nowrap" data-label="No" data-value="<?= $idx + 1 ?>">
                <?= $idx + 1 ?>
              </td>
              <td class="sdt-cell-primary" data-label="Pejabat & Jabatan" data-value="<?= e($p['nama'] ?? '') ?>">
                <div data-sdt-hl class="font-semibold text-slate-900 dark:text-white"><?= e($p['nama']) ?></div>
                <div data-sdt-hl class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5"><?= e($p['jabatan']) ?></div>
              </td>
              <td class="text-slate-600 dark:text-slate-300 font-mono sdt-num text-[11px] whitespace-nowrap" data-label="NIP / Pangkat" data-value="<?= e(($p['pangkat'] ?? '') . ' ' . ($p['nip'] ?? '')) ?>">
                <div data-sdt-hl><?= e($p['pangkat'] ?: '-') ?></div>
                <div data-sdt-hl class="text-slate-400 dark:text-slate-500">NIP <?= e($p['nip'] ?: '-') ?></div>
              </td>
              <td class="whitespace-nowrap" data-label="Status SMC" data-value="<?= $isSmc ? '0_DEFAULT' : '1_REGULER' ?>">
                <?php if ($isSmc): ?>
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg border border-emerald-500/25 text-[10.5px] font-mono font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                    DEFAULT SMC
                  </span>
                <?php elseif ($isAdmin): ?>
                  <form method="POST" action="<?= BASE_URL ?>/master.php?action=toggle_smc" class="inline-flex">
                    <?= csrfInput() ?>
                    <input type="hidden" name="id" value="<?= e((string)$p['id']) ?>">
                    <button type="submit" class="mst-ghost-btn px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer" title="Jadikan default SMC">
                      Set Default
                    </button>
                  </form>
                <?php else: ?>
                  <span class="text-slate-400 text-[11px]">-</span>
                <?php endif; ?>
              </td>
              <?php if ($isAdmin): ?>
                <td class="text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5 justify-end">
                    <button type="button"
                            data-id="<?= e((string)$p['id']) ?>"
                            data-nama="<?= e($p['nama']) ?>"
                            data-jabatan="<?= e($p['jabatan']) ?>"
                            data-pangkat="<?= e($p['pangkat'] ?? '') ?>"
                            data-nip="<?= e($p['nip'] ?? '') ?>"
                            data-is-default-smc="<?= $isSmc ? '1' : '0' ?>"
                            onclick="openEditPejabatModal(this)"
                            aria-label="Edit pejabat"
                            class="mst-ghost-btn inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition cursor-pointer"
                            title="Edit Pejabat">
                      <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                    </button>
                    <form method="POST" action="<?= BASE_URL ?>/master.php?action=delete_pejabat" class="inline-flex" data-confirm="Apakah Anda yakin ingin menghapus pejabat &quot;<?= e($p['nama']) ?>&quot;?" data-confirm-title="Hapus Pejabat" data-confirm-btn="Ya, Hapus" data-confirm-danger="true">
                      <?= csrfInput() ?>
                      <input type="hidden" name="id" value="<?= e((string)$p['id']) ?>">
                      <button type="submit" aria-label="Hapus pejabat" class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:border-rose-200 dark:hover:border-rose-900 transition cursor-pointer" title="Hapus Pejabat">
                        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      </button>
                    </form>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>

          <tr class="sdt-empty-row <?= empty($pejabatRows) ? '' : 'hidden' ?>">
            <td colspan="<?= $isAdmin ? 5 : 4 ?>" class="py-10 text-center text-slate-400 text-xs">
              <?= empty($pejabatRows) ? 'Belum ada data Pejabat.' : 'Tidak ada data Pejabat & SMC yang cocok dengan pencarian.' ?>
            </td>
          </tr>

          <tr class="sdt-skeleton-row hidden" aria-hidden="true">
            <td colspan="<?= $isAdmin ? 5 : 4 ?>" class="px-4 py-4">
              <div class="grid grid-cols-12 gap-3"><div class="col-span-1 sdt-skeleton-bar"></div><div class="col-span-5 sdt-skeleton-bar"></div><div class="col-span-3 sdt-skeleton-bar"></div><div class="col-span-3 sdt-skeleton-bar"></div></div>
            </td>
          </tr>
        </tbody>
      </table>
      <div data-sdt-sentinel class="h-1 w-full" aria-hidden="true"></div>
    </div>

    <!-- Compact Footer Status Bar -->
    <div class="sdt-footer">
      <div data-sdt-footer-range class="sdt-num font-medium text-slate-600 dark:text-slate-300">
        Menampilkan <?= $pejabatTotal > 0 ? '1&ndash;' . min(10, $pejabatTotal) : '0' ?> dari <?= $pejabatTotal ?> data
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
<!-- Native Modal: Tambah Pejabat Baru (Hanya muncul saat tombol Tambah Pejabat diklik) -->
<dialog id="modalAddPejabat" class="adm-dialog adm-dialog--md" closedby="any" aria-labelledby="modalAddPejabatTitle">
  <div class="flex flex-col max-h-[min(90dvh,680px)] overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
        </span>
        <div class="min-w-0">
          <h1 id="modalAddPejabatTitle" class="text-sm font-bold text-slate-900 dark:text-white truncate">Tambah Pejabat Baru</h1>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Tambahkan pejabat penandatangan resmi atau SMC dokumen SAR.</p>
        </div>
      </div>
      <button type="button" data-close-add-pejabat class="adm-dialog-close" aria-label="Tutup jendela tambah pejabat">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <form id="formAddPejabat" method="POST" action="<?= BASE_URL ?>/master.php?action=add_pejabat" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <?= csrfInput() ?>
      <div class="p-5 space-y-4 overflow-y-auto flex-1">
        <div class="space-y-1.5">
          <label for="addPejabatNama" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nama Lengkap Pejabat <span class="text-rose-500">*</span></label>
          <input id="addPejabatNama" type="text" name="nama" required placeholder="Contoh: AMIRUDDIN AS, S.Sos." class="control control-sm w-full font-medium">
        </div>

        <div class="space-y-1.5">
          <label for="addPejabatJabatan" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Jabatan Resmi <span class="text-rose-500">*</span></label>
          <input id="addPejabatJabatan" type="text" name="jabatan" required placeholder="Contoh: KEPALA KANTOR / SMC KPP KENDARI" class="control control-sm w-full font-medium">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label for="addPejabatPangkat" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Pangkat / Golongan</label>
            <input id="addPejabatPangkat" type="text" name="pangkat" placeholder="PEMBINA (IV/a)" class="control control-sm w-full font-medium">
          </div>
          <div class="space-y-1.5">
            <label for="addPejabatNip" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">NIP</label>
            <input id="addPejabatNip" type="text" name="nip" placeholder="197405101998031002" class="control control-sm w-full font-mono sdt-num">
          </div>
        </div>

        <label class="adm-subcard rounded-xl px-3.5 py-2.5 flex items-center gap-2.5 cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200 select-none">
          <input type="checkbox" name="is_default_smc" value="1" class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-orange-600 shrink-0">
          <span>Tetapkan sebagai Default SMC dokumen BRA</span>
        </label>
      </div>

      <div class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50 flex items-center justify-end gap-2.5 shrink-0">
        <button type="button" data-close-add-pejabat class="mst-ghost-btn inline-flex items-center justify-center h-9 px-4 rounded-xl text-xs font-semibold transition cursor-pointer">
          Batal
        </button>
        <button type="submit" class="mst-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-5 rounded-xl font-bold text-xs transition cursor-pointer">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
          <span>Simpan Data Pejabat</span>
        </button>
      </div>
    </form>
  </div>
</dialog>

<script>
(function() {
  const dlg = document.getElementById('modalAddPejabat');
  const openBtn = document.getElementById('btnOpenAddPejabat');
  const form = document.getElementById('formAddPejabat');
  const firstInput = document.getElementById('addPejabatNama');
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

  dlg.querySelectorAll('[data-close-add-pejabat]').forEach(function(btn) {
    btn.addEventListener('click', function() {
      if (typeof dlg.close === 'function') dlg.close(); else dlg.removeAttribute('open');
    });
  });

  dlg.addEventListener('close', function() { dlg.returnValue = ''; });
})();
</script>
<?php endif; ?>
