<?php
$stats = $dbStats ?? BackupService::getDbStats();
$media = $mediaStats ?? BackupArchiveService::getMediaStats();
$managedTableCount = count(BackupService::MANAGED_TABLES);

$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
};
?>

<div class="space-y-6" id="backupWorkspace" data-chunk-size="<?= BackupChunkUploadService::CHUNK_SIZE_BYTES ?>">

    <?php if ((int)($media['missing_db_refs_count'] ?? 0) > 0): ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 dark:border-amber-500/40 dark:bg-amber-950/30 dark:text-amber-200">
        <div class="flex items-start gap-3">
            <svg class="w-5 h-5 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <div class="text-sm space-y-1">
                <p class="font-bold">Terdeteksi <?= (int)$media['missing_db_refs_count'] ?> Referensi Berkas Media yang Belum Ada di Disk Lokal</p>
                <p class="text-xs leading-relaxed opacity-90">
                    Database mencatat berkas unggahan (foto RENOPS, dokumentasi, snapshot peta, ikon, atau logo) yang belum tersedia di folder <code>uploads/</code> server ini.
                    Unggah paket <strong>Full Backup (.zip)</strong> dari server sumber lalu jalankan <strong>Merge Restore</strong> untuk memulihkan berkas yang hilang secara otomatis tanpa menimpa data yang sudah ada.
                </p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 1. STATISTIK DATABASE & MEDIA LENGKAP -->
    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <!-- Database Stats Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700/70 dark:bg-slate-800/80">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Ringkasan Data Database (<?= (int)$managedTableCount ?> Tabel Terkelola)</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Engine DB: <span class="font-mono font-semibold"><?= e((string)($media['db_version'] ?? '-')) ?></span></p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-orange-100 text-orange-700 dark:bg-orange-500/20 dark:text-orange-300">PORTABEL MySQL ↔ MariaDB</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                <?php
                $dbCards = [
                    ['Operasi SAR', $stats['total_operasi'] ?? 0],
                    ['Korban', $stats['total_korban'] ?? 0],
                    ['RENOPS & SRU', $stats['total_renops'] ?? 0],
                    ['Dokumen PDF', $stats['total_renops_dokumen'] ?? 0],
                    ['Laporan Harian', $stats['total_laporan_harian'] ?? 0],
                    ['BRA SAR', $stats['total_bra_sar'] ?? 0],
                    ['Dokumentasi Ops', $stats['total_dokumentasi'] ?? 0],
                    ['Foto RENOPS', $stats['total_renops_foto'] ?? 0],
                    ['Snapshot Peta', $stats['total_peta_snapshots'] ?? 0],
                    ['GIS Titik / Area', (int)($stats['total_gis_points'] ?? 0) + (int)($stats['total_gis_polygons'] ?? 0)],
                    ['GIS Rute / Pola', (int)($stats['total_gis_routes'] ?? 0) + (int)($stats['total_gis_patterns'] ?? 0)],
                    ['Master ALUT / Tim', (int)($stats['total_master_alut'] ?? 0) + (int)($stats['total_master_tim'] ?? 0)],
                    ['Unit SAR / Pejabat', (int)($stats['total_sar_units'] ?? 0) + (int)($stats['total_pejabat'] ?? 0)],
                    ['Ikon Kustom GIS', $stats['total_gis_custom_icons'] ?? 0],
                    ['Siaga SAR Khusus', (int)($stats['total_siaga_khusus_laporan'] ?? $stats['total_siaga_khusus'] ?? 0)],
                    ['Dok. Siaga Khusus', $stats['total_siaga_khusus_dokumen'] ?? 0],
                    ['Akun & Log Audit', (int)($stats['total_users'] ?? 0) + (int)($stats['total_audit_logs'] ?? 0)],
                ];
                foreach ($dbCards as [$label, $val]):
                ?>
                <div class="rounded-lg border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-700/60 dark:bg-slate-900/50">
                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate"><?= e($label) ?></div>
                    <div class="text-base font-bold text-slate-900 dark:text-white"><?= number_format((int)$val) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Media Files Inventory Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700/70 dark:bg-slate-800/80">
            <div class="flex items-center justify-between gap-3 mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Inventaris Berkas Media Fisik (<code>uploads/</code>)</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        APP_KEY Fingerprint: <code class="font-mono font-semibold text-slate-700 dark:text-slate-200"><?= e((string)($media['app_key_fingerprint'] ?: '-')) ?></code>
                    </p>
                </div>
                <div class="text-right">
                    <div class="text-base font-bold text-slate-900 dark:text-white"><?= number_format((int)($media['total_files'] ?? 0)) ?> berkas</div>
                    <div class="text-xs font-semibold text-orange-600 dark:text-orange-400"><?= e($formatBytes((int)($media['total_bytes'] ?? 0))) ?></div>
                </div>
            </div>

            <div class="space-y-2">
                <?php foreach (($media['categories'] ?? []) as $cat): ?>
                    <?php if ((int)$cat['count'] === 0 && $cat['key'] === 'other') continue; ?>
                    <div class="flex items-center justify-between rounded-lg border border-slate-200/80 bg-slate-50/70 px-3 py-2 text-xs dark:border-slate-700/60 dark:bg-slate-900/50">
                        <span class="font-medium text-slate-700 dark:text-slate-200"><?= e($cat['label']) ?></span>
                        <span class="font-mono text-slate-600 dark:text-slate-300">
                            <strong><?= number_format((int)$cat['count']) ?></strong> berkas • <?= e($formatBytes((int)$cat['bytes'])) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 2. EKSPOR BACKUP PORTABEL -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700/70 dark:bg-slate-800/80 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Ekspor Backup Sistem (Lokal ↔ Homeserver)</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Paket <strong>.zip (qrsar-backup-v2)</strong> menormalkan URL lintas domain secara otomatis dan membawa seluruh data <?= (int)$managedTableCount ?> tabel beserta berkas fisiknya.
                </p>
            </div>
            <label class="inline-flex items-center gap-2.5 rounded-lg border border-emerald-300/80 bg-emerald-50/70 px-3 py-2 text-xs font-semibold text-emerald-900 cursor-pointer dark:border-emerald-500/40 dark:bg-emerald-950/30 dark:text-emerald-200">
                <input type="checkbox" id="chkExportActiveOnly" checked class="rounded border-emerald-400 text-emerald-600 focus:ring-emerald-500">
                <span>Hanya kemas berkas aktif terpakai (abaikan <?= number_format((int)($media['orphan_files_count'] ?? 0)) ?> berkas yatim / <?= e($formatBytes((int)($media['orphan_bytes'] ?? 0))) ?>)</span>
            </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <!-- Full Backup ZIP -->
            <div class="rounded-xl border-2 border-orange-500/40 bg-orange-50/60 p-4 flex flex-col justify-between dark:bg-orange-950/20">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="font-bold text-sm text-slate-900 dark:text-white">Full Backup (.zip)</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-orange-600 text-white">REKOMENDASI</span>
                    </div>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed mb-3">
                        Mencakup seluruh <?= (int)$managedTableCount ?> tabel database, <code>data.json</code>, <code>database.sql</code>, serta berkas media aktif (<strong id="exportFullCountLabel" data-active-count="<?= number_format((int)($media['active_files_count'] ?? $media['total_files'] ?? 0)) ?>" data-all-count="<?= number_format((int)($media['total_files'] ?? 0)) ?>"><?= number_format((int)($media['active_files_count'] ?? $media['total_files'] ?? 0)) ?></strong> berkas termasuk video &amp; seluruh dokumen terbit).
                    </p>
                    <p class="text-[11px] font-mono text-orange-700 dark:text-orange-300 mb-3">
                        Estimasi ukuran: <span id="exportFullSizeLabel" data-active-size="<?= e($formatBytes((int)($media['active_bytes'] ?? $media['total_bytes'] ?? 0))) ?>" data-all-size="<?= e($formatBytes((int)($media['total_bytes'] ?? 0))) ?>">~<?= e($formatBytes((int)($media['active_bytes'] ?? $media['total_bytes'] ?? 0))) ?></span>
                    </p>
                </div>
                <a id="btnExportFullZip" href="admin.php?action=export_archive&amp;profile=full&amp;active_only=1"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-orange-600 hover:bg-orange-700 text-white text-xs font-bold transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Unduh Full Backup (.zip)
                </a>
            </div>

            <!-- Lite Backup ZIP -->
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col justify-between dark:border-slate-700 dark:bg-slate-900/50">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="font-bold text-sm text-slate-900 dark:text-white">Lite Backup (.zip)</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">TANPA VIDEO</span>
                    </div>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed mb-3">
                        Database lengkap + foto, PDF RENOPS, snapshot peta, logo, avatar, dan ikon GIS (<strong id="exportLiteCountLabel" data-active-count="<?= number_format((int)($media['active_lite_files_count'] ?? $media['lite_files'] ?? 0)) ?>" data-all-count="<?= number_format((int)($media['lite_files'] ?? 0)) ?>"><?= number_format((int)($media['active_lite_files_count'] ?? $media['lite_files'] ?? 0)) ?></strong> berkas, mengecualikan video operasi).
                    </p>
                    <p class="text-[11px] font-mono text-sky-700 dark:text-sky-300 mb-3">
                        Estimasi ukuran: <span id="exportLiteSizeLabel" data-active-size="<?= e($formatBytes((int)($media['active_lite_bytes'] ?? $media['lite_bytes'] ?? 0))) ?>" data-all-size="<?= e($formatBytes((int)($media['lite_bytes'] ?? 0))) ?>">~<?= e($formatBytes((int)($media['active_lite_bytes'] ?? $media['lite_bytes'] ?? 0))) ?></span>
                    </p>
                </div>
                <a id="btnExportLiteZip" href="admin.php?action=export_archive&amp;profile=lite&amp;active_only=1"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition-colors dark:bg-slate-700 dark:hover:bg-slate-600">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Unduh Lite Backup (.zip)
                </a>
            </div>

            <!-- Legacy SQL Only -->
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 flex flex-col justify-between dark:border-slate-700 dark:bg-slate-900/50">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="font-bold text-sm text-slate-900 dark:text-white">Database SQL Saja (.sql)</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-300">LEGACY</span>
                    </div>
                    <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed mb-3">
                        Hanya mengekspor struktur & data SQL (tanpa file fisik <code>uploads/</code>). Berguna untuk inspeksi cepat skema atau cadangan teks SQL murni.
                    </p>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mb-3">Tidak menyertakan foto, PDF, dan video.</p>
                </div>
                <a href="admin.php?action=export_sql"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-bold transition-colors dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                    Unduh Dump SQL (.sql)
                </a>
            </div>
        </div>
    </div>

    <!-- 2B. PEMINDAIAN & PEMBERSIHAN BERKAS YATIM (ORPHAN CLEANUP FAIL-CLOSED) -->
    <div id="orphanCleanupCard" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700/70 dark:bg-slate-800/80 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Pemindai &amp; Pembersih Berkas Media Yatim (Orphan Cleanup)</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Terdeteksi <strong><?= number_format((int)($media['active_files_count'] ?? 0)) ?></strong> berkas aktif terlindungi (<?= e($formatBytes((int)($media['active_bytes'] ?? 0))) ?>)
                    dan <strong><?= number_format((int)($media['orphan_files_count'] ?? 0)) ?></strong> berkas yatim tak terpakai (<strong><?= e($formatBytes((int)($media['orphan_bytes'] ?? 0))) ?></strong>).
                </p>
            </div>
            <button type="button" id="btnScanOrphans"
                    class="px-4 py-2.5 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold transition-colors dark:bg-slate-700 dark:hover:bg-slate-600 shrink-0">
                Pindai &amp; Pratinjau Berkas Yatim
            </button>
        </div>

        <div class="rounded-lg border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-xs text-sky-900 dark:border-sky-500/30 dark:bg-sky-950/30 dark:text-sky-200">
            <strong>Perlindungan Fail-Closed:</strong> Pemindai memeriksa seluruh <?= (int)$managedTableCount ?> tabel database aktif (termasuk seluruh versi dokumen RENOPS &amp; Siaga SAR Khusus <code>TERBIT</code>, <code>DIGANTIKAN</code>, <code>DRAF</code>, lampiran Siaga SAR Khusus, berkas sumber edit kolase <code>project_json</code>, foto RENOPS, snapshot peta, BRA, avatar, logo satker), galeri <code>uploads/icons/</code>, antrean render video aktif, serta masa tenggang <strong>24 jam</strong> untuk unggahan Studio baru. Berkas aktif tidak pernah bisa dipilih atau terhapus.
        </div>

        <div id="orphanPreviewContainer" class="hidden space-y-3 pt-1">
            <div id="orphanGuaranteeBanner" class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-950/30 dark:text-emerald-200"></div>

            <div id="orphanCategoryToolbar" class="flex flex-wrap items-center justify-between gap-2 border-y border-slate-200 dark:border-slate-700 py-2.5 text-xs"></div>

            <div id="orphanItemsList" class="space-y-2 max-h-[380px] overflow-y-auto pr-1"></div>

            <div id="orphanCleanupConfirmBar" class="hidden rounded-xl border border-rose-200 dark:border-rose-500/30 bg-rose-50/50 dark:bg-rose-950/20 p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                    <span class="font-bold text-rose-900 dark:text-rose-200" id="orphanSelectedSummary">0 berkas dipilih</span>
                    <span class="text-[11px] text-rose-700 dark:text-rose-300">Verifikasi ulang live berjalan otomatis di server saat eksekusi untuk mencegah hapus berkas aktif.</span>
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                    <input type="text" id="inputConfirmOrphanDelete" placeholder='Ketik "HAPUS YATIM" untuk menghapus berkas yatim terpilih'
                           class="flex-1 rounded-lg border border-rose-300 dark:border-rose-500/50 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-mono text-slate-900 dark:text-white">
                    <button type="button" id="btnExecuteOrphanCleanup" disabled
                            class="px-4 py-2 rounded-lg bg-rose-600 text-white text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed hover:bg-rose-700 transition-colors">
                        Bersihkan Berkas Yatim Terpilih
                    </button>
                </div>
            </div>
        </div>

        <div id="orphanResultBox" class="hidden rounded-xl border border-emerald-300 dark:border-emerald-500/40 bg-emerald-50/70 dark:bg-emerald-950/30 p-4 text-xs"></div>
    </div>

    <!-- 3. RESTORE NON-DESTRUKTIF (2-TAHAP: UNGGAH CHUNK -> ANALISIS DRY-RUN -> EKSEKUSI) -->
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700/70 dark:bg-slate-800/80 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Restore Non-Destruktif & Resolusi Konflik</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Unggah berkas <code>.zip</code> atau <code>.sql</code> secara bertahap (potongan 4 MB, lolos limit proxy Cloudflare/Nginx). Sistem menganalisis seluruh konflik dulu sebelum mengubah data apa pun.
                </p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 shrink-0">
                AMAN: DATA EKSISTING TIDAK OTOMATIS DIHAPUS
            </span>
        </div>

        <!-- Step 1: Dropzone / File Selection + Chunk Progress -->
        <div id="backupDropzone" class="rounded-xl border-2 border-dashed border-slate-300 dark:border-slate-600 bg-slate-50/70 dark:bg-slate-900/40 p-6 text-center transition-colors">
            <input type="file" id="backupArchiveInput" accept=".zip,.sql" class="hidden">
            <div class="space-y-2">
                <svg class="w-10 h-10 mx-auto text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                <div class="text-sm font-bold text-slate-800 dark:text-slate-100">Pilih atau Jatuhkan Berkas Backup (<code>.zip</code> atau <code>.sql</code>)</div>
                <p class="text-xs text-slate-500 dark:text-slate-400">Mendukung arsip berukuran besar (&gt; 400 MB) lewat unggah 4 MB per potongan &amp; pemindaian konflik Dry-Run.</p>
                <div class="pt-2">
                    <button type="button" id="btnChooseBackupFile" class="px-4 py-2 rounded-lg bg-orange-600 hover:bg-orange-700 text-white text-xs font-bold transition-colors">
                        Pilih Berkas &amp; Mulai Analisis
                    </button>
                </div>
            </div>
        </div>

        <!-- Upload Progress Panel -->
        <div id="backupUploadProgress" class="hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/60 p-4 space-y-2.5">
            <div class="flex items-center justify-between gap-2 text-xs">
                <div>
                    <span class="font-bold text-slate-800 dark:text-white" id="uploadFilenameLabel">-</span>
                    <span class="ml-2 text-slate-500 dark:text-slate-400" id="uploadStageLabel">Menyiapkan unggahan...</span>
                </div>
                <div class="flex items-center gap-3">
                    <span class="font-mono font-bold text-orange-600 dark:text-orange-400" id="uploadPercentLabel">0%</span>
                    <button type="button" id="btnCancelBackupUpload" class="text-xs font-semibold text-rose-600 hover:underline">Batalkan</button>
                </div>
            </div>
            <div class="w-full h-2.5 rounded-full bg-slate-200 dark:bg-slate-700 overflow-hidden">
                <div id="uploadProgressBar" class="h-full bg-orange-600 transition-all duration-200" style="width: 0%"></div>
            </div>
            <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400" id="uploadChunkDetail">-</div>
        </div>

        <!-- Step 2: Dry-Run Preview & Conflict Resolution -->
        <div id="backupAnalysisPanel" class="hidden space-y-4">
            <div id="analysisManifestBox" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/80 dark:bg-slate-900/50 p-4 text-xs space-y-2"></div>

            <div id="analysisWarningsBox" class="hidden space-y-2"></div>

            <!-- Summary Counters -->
            <div id="analysisSummaryCounters" class="grid grid-cols-2 sm:grid-cols-5 gap-2.5"></div>

            <!-- Filter & Global Conflict Quick Actions -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 border-y border-slate-200 dark:border-slate-700 py-3">
                <div class="flex flex-wrap items-center gap-1.5" id="analysisFilterTabs">
                    <button type="button" data-filter="all" class="analysis-filter-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-800 text-white dark:bg-slate-200 dark:text-slate-900">Semua</button>
                    <button type="button" data-filter="conflict" class="analysis-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200">Konflik Saja</button>
                    <button type="button" data-filter="new" class="analysis-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200">Data Baru</button>
                    <button type="button" data-filter="duplicate" class="analysis-filter-btn px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200">Duplikat (Auto-Skip)</button>
                </div>

                <div id="globalConflictActions" class="hidden flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi Massal Konflik:</span>
                    <button type="button" data-bulk-action="keep_existing" class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-slate-700">Pertahankan Lokal</button>
                    <button type="button" data-bulk-action="keep_both" class="px-2.5 py-1.5 rounded-lg border border-indigo-300 dark:border-indigo-500/50 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 text-xs font-semibold hover:bg-indigo-100">Simpan Keduanya</button>
                    <button type="button" data-bulk-action="overwrite" class="px-2.5 py-1.5 rounded-lg border border-rose-300 dark:border-rose-500/50 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 text-xs font-semibold hover:bg-rose-100">Timpa Lokal</button>
                </div>
            </div>

            <!-- Items List -->
            <div id="analysisItemsContainer" class="space-y-2.5 max-h-[520px] overflow-y-auto pr-1"></div>

            <!-- Action Execution Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-slate-200 dark:border-slate-700">
                <div class="text-xs text-slate-600 dark:text-slate-300" id="mergePlanSummaryText">Siap menjalankan Merge Restore non-destruktif.</div>
                <div class="flex items-center gap-2">
                    <button type="button" id="btnResetAnalysis" class="px-3.5 py-2.5 rounded-lg border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700">
                        Unggah Berkas Lain
                    </button>
                    <button type="button" id="btnExecuteMergeRestore" class="px-5 py-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors">
                        Jalankan Merge Restore (Aman)
                    </button>
                </div>
            </div>

            <!-- Gated Advanced Full Replace Option -->
            <details class="rounded-xl border border-rose-200 dark:border-rose-500/30 bg-rose-50/50 dark:bg-rose-950/20 p-4">
                <summary class="cursor-pointer text-xs font-bold text-rose-700 dark:text-rose-300 select-none">
                    Opsi Lanjutan: Full Replace Mode (Hapus &amp; Ganti Total Database Saat Ini)
                </summary>
                <div class="mt-3 space-y-3 text-xs text-rose-900 dark:text-rose-200">
                    <p class="leading-relaxed">
                        <strong>PERINGATAN KERAS:</strong> Mode ini menjalankan ulang <code>database.sql</code> dan menimpa seluruh data lokal yang belum masuk di arsip backup.
                        Snapshot pra-restore tetap disimpan di server sebelum eksekusi.
                    </p>
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <input type="text" id="inputConfirmFullReplace" placeholder='Ketik "TIMPA SEMUA" untuk membuka tombol'
                               class="flex-1 rounded-lg border border-rose-300 dark:border-rose-500/50 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-mono text-slate-900 dark:text-white">
                        <button type="button" id="btnExecuteFullReplace" disabled
                                class="px-4 py-2 rounded-lg bg-rose-600 text-white text-xs font-bold disabled:opacity-40 disabled:cursor-not-allowed hover:bg-rose-700 transition-colors">
                            Eksekusi Full Replace
                        </button>
                    </div>
                </div>
            </details>
        </div>

        <!-- Step 3: Post-Restore Summary -->
        <div id="backupResultPanel" class="hidden rounded-xl border border-emerald-300 dark:border-emerald-500/40 bg-emerald-50/70 dark:bg-emerald-950/30 p-5 space-y-3"></div>
    </div>

    <!-- Fallback Legacy SQL Direct Form -->
    <details class="rounded-xl border border-slate-200 dark:border-slate-700/70 bg-white dark:bg-slate-800/60 p-4">
        <summary class="cursor-pointer text-xs font-semibold text-slate-600 dark:text-slate-300 select-none">
            Fallback Form Klasik: Pulihkan Langsung File .sql Kecil (&lt; 50 MB, Mode Ganti Penuh)
        </summary>
        <form id="formRestoreSql" method="POST" action="admin.php?action=restore_sql" enctype="multipart/form-data" class="mt-4 space-y-3">
            <?= csrfInput() ?>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                Hanya gunakan form klasik ini bila browser tidak mengizinkan JavaScript atau berkas <code>.sql</code> berukuran kecil dan memang ingin menimpa seluruh isi database.
            </p>
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <input type="file" name="sql_file" accept=".sql" required class="text-xs text-slate-700 dark:text-slate-200">
                <button type="submit" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-800 text-white text-xs font-bold">
                    Restore SQL Klasik
                </button>
            </div>
        </form>
    </details>
</div>
