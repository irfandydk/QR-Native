<?php
/**
 * QR-SAR - Admin Tab Partial: Backup & Restore Basis Data (SQL)
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$statItems = [
    ['Operasi SAR', (int)($dbStats['total_operasi'] ?? 0)],
    ['Data Korban', (int)($dbStats['total_korban'] ?? 0)],
    ['Dokumen BRA', (int)($dbStats['total_bra_sar'] ?? 0)],
    ['Renops SAR', (int)($dbStats['total_renops'] ?? 0)],
    ['Laporan Harian', (int)($dbStats['total_laporan_harian'] ?? 0)],
    ['Master Alut', (int)($dbStats['total_master_alut'] ?? 0)],
    ['Master Potensi', (int)($dbStats['total_master_tim'] ?? 0)],
    ['Pangkalan SAR', (int)($dbStats['total_sar_units'] ?? 0)],
    ['Pejabat & SMC', (int)($dbStats['total_pejabat'] ?? 0)],
    ['Titik GIS Map', (int)($dbStats['total_gis_points'] ?? 0)],
    ['Polygon Area', (int)($dbStats['total_gis_polygons'] ?? 0)],
    ['Rute Jarak GIS', (int)($dbStats['total_gis_routes'] ?? 0)],
];
$totalEntities = 0;
foreach ($statItems as [, $cnt]) {
    $totalEntities += $cnt;
}
?>
<div class="space-y-5">

  <!-- Database Statistics Panel -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <div class="flex items-start gap-3 min-w-0">
        <span class="adm-sec-icon adm-sec-icon--emerald" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg>
        </span>
        <div class="min-w-0">
          <h2 class="text-sm font-bold text-slate-900 dark:text-white">Statistik Basis Data Aktif</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Ringkasan seluruh entitas operasional yang tersimpan pada server MySQL.</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <span class="inline-flex items-center px-2.5 py-1 rounded-lg font-mono adm-num text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700/70">
          <?= number_format($totalEntities) ?> Total Entitas
        </span>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg font-mono text-[11px] font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
          <span>Tersinkron</span>
        </span>
      </div>
    </div>

    <dl class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
      <?php foreach ($statItems as [$label, $val]): ?>
        <div class="adm-subcard rounded-xl px-3.5 py-3">
          <dt class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate"><?= e($label) ?></dt>
          <dd class="text-xl font-bold font-mono adm-num text-slate-900 dark:text-white mt-1 leading-none"><?= number_format($val) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </section>

  <!-- Export & Restore Actions Row (SQL Only) -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-stretch">

    <!-- Card 1: Ekspor SQL -->
    <section class="adm-panel rounded-2xl p-5 sm:p-6 flex flex-col justify-between gap-5">
      <div class="space-y-4">
        <div class="flex items-start justify-between gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
          <div class="flex items-start gap-3 min-w-0">
            <span class="adm-sec-icon adm-sec-icon--sky" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
            </span>
            <div class="min-w-0">
              <h3 class="text-sm font-bold text-slate-900 dark:text-white">Ekspor Dump Basis Data (.sql)</h3>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Cadangan penuh struktur DDL dan seluruh data DML 23 tabel.</p>
            </div>
          </div>
          <span class="font-mono text-[11px] font-bold px-2.5 py-0.5 rounded-lg bg-sky-500/10 text-sky-700 dark:text-sky-300 border border-sky-500/25 shrink-0">.SQL</span>
        </div>

        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
          Berkas dump SQL kompatibel langsung untuk migrasi MySQL / MariaDB via phpMyAdmin, CLI mysql, maupun pemulihan pada halaman ini. Lakukan pencadangan berkala sebelum pembaruan sistem.
        </p>

        <ul class="adm-subcard rounded-xl p-3.5 space-y-2 text-[11.5px] text-slate-600 dark:text-slate-300">
          <li class="flex items-center gap-2">
            <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Mencakup skema lengkap DDL &amp; seluruh baris data operasional</span>
          </li>
          <li class="flex items-center gap-2">
            <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Nama berkas otomatis dilengkapi tanggal dan jam ekspor (WITA)</span>
          </li>
          <li class="flex items-center gap-2">
            <svg class="w-3.5 h-3.5 text-emerald-500 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
            <span>Tercatat otomatis pada jejak audit keamanan sistem</span>
          </li>
        </ul>
      </div>

      <div class="pt-2 border-t border-slate-100 dark:border-slate-800/80">
        <a href="<?= BASE_URL ?>/admin.php?action=export_sql" class="adm-accent-btn inline-flex items-center justify-center gap-2 w-full h-10 px-4 rounded-xl font-bold text-xs transition no-underline">
          <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
          <span>Unduh Cadangan SQL</span>
        </a>
      </div>
    </section>

    <!-- Card 2: Pemulihan SQL -->
    <section class="adm-panel rounded-2xl p-5 sm:p-6 flex flex-col justify-between gap-5">
      <div class="space-y-4">
        <div class="flex items-start justify-between gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
          <div class="flex items-start gap-3 min-w-0">
            <span class="adm-sec-icon adm-sec-icon--amber" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
            </span>
            <div class="min-w-0">
              <h3 class="text-sm font-bold text-slate-900 dark:text-white">Pemulihan Basis Data (Restore SQL)</h3>
              <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pulihkan seluruh data sistem dari berkas cadangan SQL.</p>
            </div>
          </div>
          <span class="font-mono text-[10.5px] font-bold px-2.5 py-0.5 rounded-lg bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25 shrink-0">HATI-HATI</span>
        </div>

        <div class="rounded-xl bg-amber-500/10 border border-amber-500/25 px-3.5 py-3 flex items-start gap-2.5 text-[11.5px] text-amber-900 dark:text-amber-200 leading-relaxed">
          <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
          <div>
            <strong class="font-bold">Perhatian:</strong> Pemulihan akan menimpa tabel saat ini. Pastikan Anda sudah mengunduh cadangan terbaru sebelum melanjutkan.
          </div>
        </div>

        <form id="formRestoreSql" action="<?= BASE_URL ?>/admin.php?action=restore_sql" method="POST" enctype="multipart/form-data" class="space-y-4" data-confirm="Apakah Anda yakin ingin memulihkan seluruh basis data sistem dari berkas SQL yang dipilih? Tindakan ini akan menimpa data yang ada saat ini." data-confirm-title="Konfirmasi Pemulihan SQL" data-confirm-btn="Ya, Pulihkan Sekarang">
          <?= csrfInput() ?>
          <div class="space-y-1.5">
            <label for="backupSqlFileInput" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Berkas Cadangan (.sql) <span class="text-rose-500">*</span>
            </label>
            <input id="backupSqlFileInput" type="file" name="backup_file" accept=".sql" required class="w-full px-3 py-2.5 rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/60 text-slate-900 dark:text-white text-xs file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-white file:text-slate-800 dark:file:bg-slate-800 dark:file:text-slate-200 hover:border-amber-500/60 transition cursor-pointer" />
          </div>

          <div class="pt-2 border-t border-slate-100 dark:border-slate-800/80">
            <button type="submit" class="w-full h-10 inline-flex items-center justify-center gap-2 px-4 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs transition cursor-pointer shadow-xs">
              <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
              <span>Pulihkan Database dari SQL</span>
            </button>
          </div>
        </form>
      </div>
    </section>

  </div>

</div>
