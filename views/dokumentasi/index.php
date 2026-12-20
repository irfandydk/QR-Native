<?php
/**
 * QR-SAR - Halaman Pusat Arsip Kronologis Dokumentasi Umum & Operasi SAR
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Menampilkan seluruh kolase foto & video (baik Dokumentasi Umum maupun Dokumentasi Operasi SAR)
 * tersusun rapi berdasarkan waktu pembuatannya (per Bulan & Tahun).
 * Dapat diedit ulang penuh oleh seluruh pengguna login; tombol Hapus dikunci khusus Administrator.
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$countAll = (int)($stats['total'] ?? 0);
$countUmum = (int)($stats['umum'] ?? 0);
$countOperasi = (int)($stats['operasi'] ?? 0);
$countImage = (int)($stats['image'] ?? 0);
$countVideo = (int)($stats['video'] ?? 0);
$totalFiltered = count($items ?? []);
$canDelete = AuthHelper::canDelete('dokumentasi');

$hasActiveFilter = ($scopeFilter !== 'all') || ($mediaFilter !== '') || ($monthFilter !== '') || ($searchQuery !== '');

$buildScopeHref = static function (string $targetScope) use ($mediaFilter, $monthFilter, $searchQuery): string {
    $params = ['scope' => $targetScope];
    if ($mediaFilter !== '') {
        $params['media_type'] = $mediaFilter;
    }
    if ($monthFilter !== '') {
        $params['month'] = $monthFilter;
    }
    if ($searchQuery !== '') {
        $params['q'] = $searchQuery;
    }
    return BASE_URL . '/dokumentasi.php?' . http_build_query($params);
};

$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return $bytes . ' B';
};

$sortIconSvg = '<span class="sdt-sort-icon" aria-hidden="true">'
    . '<svg class="sdt-arrow-up w-2.5 h-2.5 -mb-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 2.2 10 7.5H2z"/></svg>'
    . '<svg class="sdt-arrow-down w-2.5 h-2.5 -mt-0.5" fill="currentColor" viewBox="0 0 12 12"><path d="M6 9.8 2 4.5h8z"/></svg>'
    . '</span>';
?>

<style>
  .dokp-accent-btn { background-color: var(--primary); color: #fff !important; border: 1px solid transparent; }
  .dokp-accent-btn:hover { background-color: var(--primary-hover); color: #fff !important; }
  .dokp-accent-soft { background-color: color-mix(in srgb, var(--primary) 10%, transparent); color: var(--m-accent-text, var(--primary)) !important; border: 1px solid color-mix(in srgb, var(--primary) 26%, transparent); }
  .dokp-accent-soft:hover { background-color: var(--primary); color: #fff !important; border-color: transparent; }
  .dokp-accent-text { color: var(--m-accent-text, var(--primary)); }
  .dokp-ghost-btn { background-color: var(--bg-card); color: var(--text-main); border: 1px solid var(--border-color); }
  .dokp-ghost-btn:hover { background-color: var(--bg-card-subtle); }
  .dokp-panel { background-color: var(--bg-card); border: 1px solid var(--border-color); }
  .dokp-metric-item { position: relative; display: block; border-radius: 0.5rem; transition: color 160ms ease; }
  .dokp-metric-item[data-active="true"] .dokp-metric-label,
  .dokp-metric-item[data-active="true"] .dokp-metric-val { color: var(--m-accent-text, var(--primary)); }
  .dokp-metric-item[data-active="true"]::after { content: ""; position: absolute; left: 0; right: 0; bottom: -14px; height: 2px; background-color: var(--primary); border-radius: 2px; }
  .dokp-card { transition: border-color 160ms ease, box-shadow 160ms ease; }
  .dokp-card:hover { border-color: color-mix(in srgb, var(--primary) 42%, var(--border-color)); }
</style>

<div class="max-w-7xl mx-auto space-y-5">
  <h1 class="sr-only">Pusat Arsip Dokumentasi Umum dan Operasi SAR</h1>

  <!-- 1. Ringkasan 4 Metrik & Filter Cakupan Cepat -->
  <section aria-label="Ringkasan kategori dokumentasi kolase" class="pb-3.5 border-b border-slate-200 dark:border-slate-800">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-y-3 gap-x-5 lg:gap-x-0 lg:divide-x lg:divide-slate-200 dark:lg:divide-slate-800">

      <div class="lg:pr-5">
        <a href="<?= e($buildScopeHref('all')) ?>"
           data-active="<?= $scopeFilter === 'all' ? 'true' : 'false' ?>"
           class="dokp-metric-item no-underline">
          <div class="dokp-metric-label text-[11px] font-medium text-slate-500 dark:text-slate-400">Semua Dokumentasi</div>
          <div class="mt-0.5 flex items-baseline gap-2">
            <span id="dok-stat-total" class="dokp-metric-val text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countAll ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">arsip</span>
          </div>
        </a>
      </div>

      <div class="lg:px-5">
        <a href="<?= e($buildScopeHref('umum')) ?>"
           data-active="<?= $scopeFilter === 'umum' ? 'true' : 'false' ?>"
           class="dokp-metric-item no-underline">
          <div class="dokp-metric-label text-[11px] font-medium text-slate-500 dark:text-slate-400">Dokumentasi Umum</div>
          <div class="mt-0.5 flex items-baseline gap-2">
            <span id="dok-stat-umum" class="dokp-metric-val text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countUmum ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">tanpa operasi</span>
          </div>
        </a>
      </div>

      <div class="lg:px-5">
        <a href="<?= e($buildScopeHref('operasi')) ?>"
           data-active="<?= $scopeFilter === 'operasi' ? 'true' : 'false' ?>"
           class="dokp-metric-item no-underline">
          <div class="dokp-metric-label text-[11px] font-medium text-slate-500 dark:text-slate-400">Operasi SAR</div>
          <div class="mt-0.5 flex items-baseline gap-2">
            <span id="dok-stat-operasi" class="dokp-metric-val text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countOperasi ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">terkait operasi</span>
          </div>
        </a>
      </div>

      <div class="lg:pl-5">
        <div class="dokp-metric-item">
          <div class="dokp-metric-label text-[11px] font-medium text-slate-500 dark:text-slate-400">Komposisi Media</div>
          <div class="mt-0.5 flex items-baseline gap-2.5">
            <span id="dok-stat-image" class="text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countImage ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">foto</span>
            <span class="text-slate-300 dark:text-slate-700">&bull;</span>
            <span id="dok-stat-video" class="text-xl sm:text-2xl font-bold font-mono tracking-tight text-slate-900 dark:text-white leading-none"><?= $countVideo ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">video</span>
          </div>
        </div>
      </div>

    </div>
  </section>

  <!-- 2. Tabel Daftar Arsip Dokumentasi (SaasDataTable gaya BRA SAR) -->
  <?php if (empty($items)): ?>
    <section class="dokp-panel rounded-2xl p-10 text-center space-y-3">
      <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center mx-auto border border-slate-200 dark:border-slate-700">
        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
      </div>
      <div class="max-w-md mx-auto space-y-1">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">
          <?= $hasActiveFilter ? 'Tidak Ada Arsip Dokumentasi yang Sesuai Filter' : 'Belum Ada Arsip Dokumentasi Kolase' ?>
        </h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
          <?= $hasActiveFilter
              ? 'Coba ubah kata kunci pencarian, periode bulan, atau cakupan dokumentasi untuk menampilkan arsip lainnya.'
              : 'Buat kolase foto atau video berformat resmi KPP Kelas A Kendari untuk kegiatan umum kantor maupun operasi SAR aktif.' ?>
        </p>
      </div>
      <div class="pt-1 flex items-center justify-center gap-2">
        <?php if ($hasActiveFilter): ?>
          <a href="<?= BASE_URL ?>/dokumentasi.php" class="dokp-ghost-btn inline-flex items-center h-9 px-4 rounded-xl font-semibold text-xs transition no-underline">
            Tampilkan Semua Arsip
          </a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/dokumentasi.php?action=create" class="dokp-accent-btn inline-flex items-center gap-1.5 h-9 px-4 rounded-xl font-semibold text-xs transition no-underline">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
          <span>Buat Dokumentasi Baru</span>
        </a>
      </div>
    </section>
  <?php else: ?>
    <section
      id="dok-container-list"
      class="sdt-card rounded-2xl overflow-hidden"
      data-sdt-root
      data-sdt-batch="15"
    >
      <!-- Smart Toolbar -->
      <div class="px-4 sm:px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 space-y-3">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
          <!-- Kiri: Pencarian Instan, Jumlah Data, Filter Media & Bulan -->
          <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-0">
            <div class="relative flex-1 min-w-[220px] xl:max-w-sm">
              <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              <input type="text"
                     id="dokSearchInput"
                     name="q"
                     data-sdt-search
                     value="<?= e($searchQuery) ?>"
                     placeholder="Cari tanggal, nama dokumentasi, kategori, atau operasi..."
                     aria-label="Cari tanggal, nama dokumentasi, kategori, atau operasi"
                     class="control control-sm w-full placeholder:text-slate-400 dark:placeholder:text-slate-500 pl-9 pr-8 text-xs" />
              <button type="button"
                      id="btn-clear-dok-search"
                      data-sdt-search-clear
                      aria-label="Hapus pencarian"
                      class="<?= $searchQuery === '' ? 'hidden' : '' ?> absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                      title="Hapus Pencarian">
                <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
              </button>
            </div>

            <form id="dokFilterForm" method="GET" action="<?= BASE_URL ?>/dokumentasi.php" class="flex flex-wrap items-center gap-2">
              <input type="hidden" name="scope" value="<?= e($scopeFilter) ?>" />
              <input type="hidden" name="q" id="dokFilterQueryHidden" value="<?= e($searchQuery) ?>" />

              <select name="media_type"
                      aria-label="Filter jenis media"
                      onchange="document.getElementById('dokFilterQueryHidden').value = document.getElementById('dokSearchInput')?.value || ''; this.form.submit();"
                      class="control control-sm text-xs font-semibold w-auto min-w-[126px] cursor-pointer">
                <option value="" <?= $mediaFilter === '' ? 'selected' : '' ?>>Semua Media</option>
                <option value="image" <?= $mediaFilter === 'image' ? 'selected' : '' ?>>Foto Kolase</option>
                <option value="video" <?= $mediaFilter === 'video' ? 'selected' : '' ?>>Video Kolase</option>
              </select>

              <select name="month"
                      aria-label="Filter bulan pembuatan"
                      onchange="document.getElementById('dokFilterQueryHidden').value = document.getElementById('dokSearchInput')?.value || ''; this.form.submit();"
                      class="control control-sm text-xs font-semibold w-auto min-w-[148px] cursor-pointer">
                <option value="" <?= $monthFilter === '' ? 'selected' : '' ?>>Semua Periode</option>
                <?php foreach ($availableMonths as $ym): ?>
                  <option value="<?= e($ym) ?>" <?= $monthFilter === $ym ? 'selected' : '' ?>>
                    <?= e(DokumentasiController::formatMonthYearIndo($ym)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </form>

            <span data-sdt-result-count class="sdt-num inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-mono font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/80 whitespace-nowrap">
              <?= $totalFiltered ?> data
            </span>

            <?php if ($hasActiveFilter): ?>
              <a href="<?= BASE_URL ?>/dokumentasi.php" class="dokp-accent-text text-[11px] font-semibold hover:underline whitespace-nowrap">Reset Filter</a>
            <?php endif; ?>
          </div>

          <!-- Kanan: CTA Buat Dokumentasi & Dashboard -->
          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="<?= BASE_URL ?>/dokumentasi.php?action=create"
               class="dokp-accent-btn inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition whitespace-nowrap no-underline">
              <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
              <span>Buat Dokumentasi</span>
            </a>

            <a href="<?= BASE_URL ?>/index.php" class="text-[11px] text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-semibold pl-1 whitespace-nowrap transition-colors">
              &larr; Dashboard
            </a>
          </div>
        </div>
      </div>

      <!-- Accessible Scrollable Sticky-Header Table Container -->
      <div tabindex="0" role="region" aria-labelledby="dokArchiveTableCaption" class="sdt-scroll">
        <table id="dokArchiveTable" class="sdt-table sdt-mobile-cards min-w-[720px] text-left">
          <caption id="dokArchiveTableCaption" class="sr-only">Daftar arsip dokumentasi kegiatan umum dan Operasi SAR</caption>
          <thead>
            <tr>
              <th scope="col" data-type="date" style="width: 17%;">
                <button type="button" class="sdt-sort-btn" commandfor="dokArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Tanggal</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text">
                <button type="button" class="sdt-sort-btn" commandfor="dokArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Nama</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" data-type="text" style="width: 21%;">
                <button type="button" class="sdt-sort-btn" commandfor="dokArchiveTable" command="--sort" aria-description="Sortable">
                  <span>Kategori</span>
                  <?= $sortIconSvg ?>
                </button>
              </th>
              <th scope="col" class="px-4 py-2.5 text-right" style="width: 22%;">Aksi</th>
            </tr>
          </thead>
          <tbody class="text-xs">
            <?php foreach ($items as $dok):
              $dokId = (int)$dok['id_dokumentasi'];
              $idOps = ($dok['id_operasi'] ?? null) !== null ? (int)$dok['id_operasi'] : 0;
              $isUmum = ($idOps <= 0);
              $isVideo = ($dok['media_type'] ?? 'image') === 'video';
              $fileUrl = BASE_URL . '/' . ltrim((string)$dok['file_path'], '/');
              $ext = pathinfo((string)$dok['file_path'], PATHINFO_EXTENSION) ?: ($isVideo ? 'webm' : 'jpg');
              $downloadName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', (string)($dok['judul'] ?: ($isUmum ? 'DOK_KEGIATAN' : 'DOK_SAR'))) . '.' . $ext;
              $dateMeta = DokumentasiController::formatShortDateIndo($dok['created_at'] ?? null);
              $editUrl = BASE_URL . '/dokumentasi.php?action=edit&id=' . $dokId;
              $katLabel = $isUmum
                  ? 'UMUM • ' . (string)($dok['hari_ke'] ?: 'KEGIATAN')
                  : 'OPS #' . $idOps . ' • ' . (string)($dok['hari_ke'] ?: 'H1');
              $searchDataStr = strtolower(
                  $dateMeta['label'] . ' ' .
                  $dateMeta['time'] . ' ' .
                  (string)($dok['judul'] ?? '') . ' ' .
                  $katLabel . ' ' .
                  (string)($dok['nama_operasi'] ?? '') . ' ' .
                  (string)($dok['tanggal_label'] ?? '') . ' ' .
                  ($isVideo ? 'video' : 'foto')
              );
            ?>
              <tr class="dok-item-row sdt-row"
                  data-dok-id="<?= $dokId ?>"
                  data-dok-scope="<?= $isUmum ? 'umum' : 'operasi' ?>"
                  data-dok-media="<?= $isVideo ? 'video' : 'image' ?>"
                  data-search="<?= e($searchDataStr) ?>">
                <!-- 1. Tanggal -->
                <td class="whitespace-nowrap font-mono sdt-num text-[11.5px] font-medium text-slate-600 dark:text-slate-300" data-label="Tanggal" data-value="<?= (int)$dateMeta['timestamp'] ?>">
                  <div data-sdt-hl><?= e($dateMeta['label']) ?></div>
                  <?php if ($dateMeta['time'] !== ''): ?>
                    <div class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5"><?= e($dateMeta['time']) ?></div>
                  <?php endif; ?>
                </td>

                <!-- 2. Nama -->
                <td class="sdt-cell-primary" data-label="Nama" data-value="<?= e((string)($dok['judul'] ?? '')) ?>">
                  <button type="button"
                          onclick="openDokArchiveModal(this.dataset.url, this.dataset.type, this.dataset.title)"
                          data-url="<?= e($fileUrl) ?>"
                          data-type="<?= $isVideo ? 'video' : 'image' ?>"
                          data-title="<?= e((string)$dok['judul']) ?>"
                          class="text-left font-semibold text-slate-900 dark:text-white hover:underline block leading-snug cursor-pointer">
                    <span data-sdt-hl><?= e((string)$dok['judul']) ?></span>
                  </button>
                  <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[10.5px] text-slate-500 dark:text-slate-400">
                    <span class="inline-flex items-center px-1.5 py-0.2 rounded font-bold uppercase tracking-wider <?= $isVideo ? 'bg-slate-900 text-orange-300 dark:bg-slate-700' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' ?>">
                      <?= $isVideo ? 'VIDEO' : 'FOTO' ?>
                    </span>
                    <span class="font-mono"><?= e((string)($dok['aspect_ratio'] ?? '2:3')) ?> &bull; <?= (int)($dok['slot_count'] ?? 6) ?> Slot</span>
                    <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                    <span class="font-mono"><?= $formatBytes((int)($dok['file_size'] ?? 0)) ?></span>
                  </div>
                </td>

                <!-- 3. Kategori -->
                <td class="whitespace-nowrap" data-label="Kategori" data-value="<?= e($katLabel) ?>">
                  <?php if ($isUmum): ?>
                    <span data-sdt-hl class="inline-flex items-center px-2.5 py-0.5 text-[10.5px] font-bold rounded-lg border font-mono bg-emerald-500/12 text-emerald-700 dark:text-emerald-400 border-emerald-500/25">
                      <?= e($katLabel) ?>
                    </span>
                  <?php else: ?>
                    <a href="<?= BASE_URL ?>/operasi_detail.php?id=<?= $idOps ?>&tab=dokumentasi"
                       title="<?= e((string)($dok['nama_operasi'] ?? 'Buka Detail Operasi SAR')) ?>"
                       data-sdt-hl
                       class="inline-flex items-center px-2.5 py-0.5 text-[10.5px] font-bold rounded-lg border font-mono bg-orange-500/12 hover:bg-orange-500/20 text-orange-700 dark:text-orange-400 border-orange-500/25 no-underline transition">
                      <?= e($katLabel) ?>
                    </a>
                  <?php endif; ?>
                </td>

                <!-- 4. Aksi: Lihat, Edit, Unduh, dan Hapus (Khusus Admin) -->
                <td class="text-right whitespace-nowrap">
                  <div class="inline-flex items-center gap-1.5">
                    <button type="button"
                            onclick="openDokArchiveModal(this.dataset.url, this.dataset.type, this.dataset.title)"
                            data-url="<?= e($fileUrl) ?>"
                            data-type="<?= $isVideo ? 'video' : 'image' ?>"
                            data-title="<?= e((string)$dok['judul']) ?>"
                            class="dokp-accent-soft inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg font-semibold text-xs transition cursor-pointer"
                            title="Lihat Dokumentasi">
                      <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/><circle cx="12" cy="12" r="3"/></svg>
                      <span>Lihat</span>
                    </button>

                    <a href="<?= e($editUrl) ?>"
                       class="dokp-ghost-btn inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg font-semibold text-xs transition no-underline"
                       title="Edit ulang kolase dokumentasi ini di Studio">
                      <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 7.125L18 8.625"/></svg>
                      <span>Edit</span>
                    </a>

                    <a href="<?= e($fileUrl) ?>"
                       download="<?= e($downloadName) ?>"
                       class="dokp-ghost-btn inline-flex items-center gap-1.5 h-8 px-2.5 rounded-lg font-semibold text-xs transition no-underline"
                       title="Unduh Berkas Dokumentasi">
                      <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                      <span>Unduh</span>
                    </a>

                    <?php if (AuthHelper::canDelete('dokumentasi')): ?>
                      <button type="button"
                              onclick="deleteDokumentasiArsip(<?= $dokId ?>, this)"
                              class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:border-rose-200 dark:hover:border-rose-900 transition cursor-pointer"
                              aria-label="Hapus arsip dokumentasi"
                              title="Hapus Arsip Dokumentasi (Khusus Admin)">
                        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>

            <!-- Empty Search Result Row -->
            <tr class="sdt-empty-row hidden">
              <td colspan="4" class="py-10 text-center text-slate-400 text-xs">
                Tidak ada arsip dokumentasi yang cocok dengan kata kunci pencarian Anda.
              </td>
            </tr>

            <!-- Infinite Scroll Skeleton Loader Row -->
            <tr class="sdt-skeleton-row hidden" aria-hidden="true">
              <td colspan="4" class="px-4 py-4">
                <div class="grid grid-cols-12 gap-3 items-center">
                  <div class="col-span-2 sdt-skeleton-bar"></div>
                  <div class="col-span-5 sdt-skeleton-bar"></div>
                  <div class="col-span-2 sdt-skeleton-bar"></div>
                  <div class="col-span-3 sdt-skeleton-bar"></div>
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
          <button type="button" data-sdt-load-more class="hidden dokp-ghost-btn h-7 px-2.5 rounded-lg text-[11px] font-semibold cursor-pointer transition">
            Muat 15 berikutnya
          </button>
        </div>
      </div>

      <div data-sdt-live-status role="status" class="sdt-sr-status"></div>
    </section>
  <?php endif; ?>
</div>

<!-- Lightbox Pratinjau Arsip Dokumentasi -->
<div id="dok-archive-lightbox" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/85 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-label="Pratinjau Arsip Dokumentasi" onclick="if(event.target===this) closeDokArchiveModal()">
  <div class="w-full max-w-4xl bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">
    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
      <h3 id="dok-archive-lightbox-title" class="text-xs sm:text-sm font-bold text-slate-900 dark:text-white truncate">Pratinjau Dokumentasi</h3>
      <button type="button" onclick="closeDokArchiveModal()" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700 cursor-pointer" aria-label="Tutup pratinjau">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>
    </div>
    <div id="dok-archive-lightbox-stage" class="p-4 bg-slate-950 flex-1 overflow-auto flex items-center justify-center min-h-[280px]"></div>
  </div>
</div>

<script>
window.openDokArchiveModal = function(url, type, title) {
  const modal = document.getElementById('dok-archive-lightbox');
  const stage = document.getElementById('dok-archive-lightbox-stage');
  const titleEl = document.getElementById('dok-archive-lightbox-title');
  if (!modal || !stage) return;
  if (titleEl) titleEl.textContent = title || 'Pratinjau Dokumentasi Kolase';
  stage.innerHTML = '';
  if (type === 'video') {
    const vid = document.createElement('video');
    vid.src = url;
    vid.controls = true;
    vid.autoplay = true;
    vid.playsInline = true;
    vid.className = 'max-h-[75vh] max-w-full rounded-xl shadow-lg bg-black';
    stage.appendChild(vid);
  } else {
    const img = document.createElement('img');
    img.src = url;
    img.alt = title || 'Dokumentasi Kolase';
    img.className = 'max-h-[75vh] max-w-full object-contain rounded-xl shadow-lg';
    stage.appendChild(img);
  }
  modal.classList.remove('hidden');
  modal.classList.add('flex');
};

window.closeDokArchiveModal = function() {
  const modal = document.getElementById('dok-archive-lightbox');
  const stage = document.getElementById('dok-archive-lightbox-stage');
  if (!modal) return;
  if (stage) {
    const vid = stage.querySelector('video');
    if (vid) vid.pause();
    stage.innerHTML = '';
  }
  modal.classList.add('hidden');
  modal.classList.remove('flex');
};

document.addEventListener('keydown', function(ev) {
  if (ev.key === 'Escape') {
    window.closeDokArchiveModal();
  }
});

<?php if ($canDelete): ?>
window.deleteDokumentasiArsip = async function(docId, btnEl) {
  let confirmed = false;
  if (typeof Swal !== 'undefined') {
    const res = await Swal.fire({
      title: 'Hapus Arsip Dokumentasi?',
      text: 'Berkas kolase foto/video beserta aset proyeknya akan dihapus permanen dari sistem.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#e11d48',
      confirmButtonText: 'Ya, Hapus Permanen',
      cancelButtonText: 'Batal'
    });
    confirmed = !!res.isConfirmed;
  } else {
    confirmed = window.confirm('Hapus arsip dokumentasi ini secara permanen?');
  }
  if (!confirmed) return;

  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : (window.CSRF_TOKEN || '');
  const baseUrl = window.BASE_URL || '';
  if (btnEl) btnEl.disabled = true;

  try {
    const resp = await fetch(`${baseUrl}/api/index.php?path=/dokumentasi/${docId}`, {
      method: 'DELETE',
      credentials: 'same-origin',
      headers: {
        'X-CSRF-Token': csrfToken,
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    const data = await resp.json();
    if (!resp.ok || !data.success) {
      throw new Error(data.error || data.message || 'Gagal menghapus arsip dokumentasi.');
    }

    const row = document.querySelector(`tr.dok-item-row[data-dok-id="${docId}"]`);
    const decStat = (id) => {
      const el = document.getElementById(id);
      if (!el) return;
      const next = Math.max(0, (parseInt(el.textContent || '0', 10) || 0) - 1);
      el.textContent = String(next);
    };
    if (row) {
      const scope = row.getAttribute('data-dok-scope') || '';
      const media = row.getAttribute('data-dok-media') || '';
      const inst = window.SaasDataTable && typeof window.SaasDataTable.getInstance === 'function'
        ? window.SaasDataTable.getInstance('dokArchiveTable')
        : null;
      if (inst && typeof inst.removeRow === 'function') {
        inst.removeRow(row);
      } else {
        row.remove();
      }
      decStat('dok-stat-total');
      if (scope === 'umum') decStat('dok-stat-umum');
      else if (scope === 'operasi') decStat('dok-stat-operasi');
      if (media === 'video') decStat('dok-stat-video');
      else if (media === 'image') decStat('dok-stat-image');
    }

    const remainingAll = document.querySelectorAll('tr.dok-item-row').length;
    if (typeof showToast === 'function') showToast('Arsip dokumentasi berhasil dihapus.', 'success');
    if (remainingAll === 0) window.location.reload();
  } catch (err) {
    if (btnEl) btnEl.disabled = false;
    if (typeof showToast === 'function') showToast(err.message || 'Gagal menghapus arsip.', 'error');
  }
};
<?php endif; ?>
</script>
