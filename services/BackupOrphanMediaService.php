<?php
/**
 * BackupOrphanMediaService - Pemindai & Pembersih Berkas Media Yatim (Fail-Closed)
 * Menjamin berkas yang masih dirujuk oleh salah satu dari 30 tabel DB terkelola
 * (termasuk seluruh versi RenopsDokumen TERBIT/DIGANTIKAN/DRAF, sumber edit project_json,
 * ikon kustom GIS, job render aktif, serta unggahan baru dalam masa tenggang) TIDAK PERNAH dihapus.
 */

class BackupOrphanMediaService {
    public const DEFAULT_SRC_GRACE_SECONDS = 86400;   // 24 jam untuk draf Studio (src_*)
    public const DEFAULT_OTHER_GRACE_SECONDS = 300;   // 5 menit untuk berkas non-src baru

    public const PROTECTED_PREFIXES = [
        'uploads/icons/',
    ];

    /**
     * Mengumpulkan seluruh path relatif `uploads/...` yang wajib dilindungi dari penghapusan.
     * Bersifat FAIL-CLOSED: kegagalan membaca DB melempar RuntimeException agar pembersihan dibatalkan.
     *
     * @return array{
     *   paths: array<string, string[]>,
     *   renops_tokens: array<string, true>,
     *   protected_prefixes: string[],
     *   stats: array<string, int>
     * }
     */
    public static function collectProtectedPaths(): array {
        $db = getDB();
        $protectedPaths = [];
        $renopsTokens = [];
        $renopsDocPaths = [];
        $activeJobPaths = [];

        foreach (BackupService::MANAGED_TABLES as $table) {
            if ($table === 'AuditLog') {
                continue;
            }
            try {
                $colStmt = $db->query("SHOW COLUMNS FROM `{$table}`");
                if ($colStmt === false) {
                    throw new RuntimeException("Gagal membaca skema kolom tabel {$table}");
                }
                $colsMeta = $colStmt->fetchAll(PDO::FETCH_ASSOC);
                $cols = [];
                foreach ($colsMeta as $cm) {
                    $field = (string)($cm['Field'] ?? '');
                    $type = strtolower((string)($cm['Type'] ?? ''));
                    if ($field === '') {
                        continue;
                    }
                    // Hanya pindai kolom teks/varchar/json/char yang dapat menyimpan path atau JSON
                    if (
                        str_contains($type, 'char') ||
                        str_contains($type, 'text') ||
                        str_contains($type, 'json')
                    ) {
                        $cols[] = $field;
                    }
                }
                if (empty($cols)) {
                    continue;
                }

                $colSql = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $cols));
                $rowStmt = $db->query("SELECT {$colSql} FROM `{$table}`");
                if ($rowStmt === false) {
                    throw new RuntimeException("Gagal memindai isi tabel {$table}");
                }
                while (($row = $rowStmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                    if (($table === 'RenopsDokumen' || $table === 'SiagaKhususDokumen' || $table === 'DokumenToken') && !empty($row['token'])) {
                        $renopsTokens[(string)$row['token']] = true;
                    }
                    foreach ($row as $colName => $val) {
                        if (!is_string($val) || $val === '' || stripos($val, 'uploads') === false) {
                            continue;
                        }
                        foreach (BackupArchiveService::extractUploadRefsFromValue($val) as $ref) {
                            $sourceTag = "{$table}.{$colName}";
                            $protectedPaths[$ref][$sourceTag] = true;
                            if ($table === 'RenopsDokumen' || $table === 'SiagaKhususDokumen') {
                                $renopsDocPaths[$ref] = true;
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                throw new RuntimeException(
                    "Pemindaian fail-closed dibatalkan pada tabel {$table}: " . $e->getMessage(),
                    0,
                    $e
                );
            }
        }

        // Lindungi berkas yang sedang dipakai oleh antrean render FFmpeg aktif/tertunda
        $storageDir = defined('STORAGE_DIR') ? rtrim((string)STORAGE_DIR, '/\\') : dirname(__DIR__) . '/storage';
        $jobsDir = $storageDir . '/tmp_dok_jobs';
        if (is_dir($jobsDir)) {
            $jobFiles = glob($jobsDir . '/*.json');
            if ($jobFiles === false) {
                throw new RuntimeException('Gagal membaca direktori antrean render video.');
            }
            foreach ($jobFiles as $jf) {
                if (!is_file($jf)) {
                    continue;
                }
                $raw = @file_get_contents($jf);
                if ($raw === false) {
                    throw new RuntimeException('Gagal membaca payload antrean render: ' . basename($jf));
                }
                if (stripos($raw, 'uploads') === false) {
                    continue;
                }
                foreach (BackupArchiveService::extractUploadRefsFromValue($raw) as $ref) {
                    $protectedPaths[$ref]['active_render_job'] = true;
                    $activeJobPaths[$ref] = true;
                }
            }
        }

        $normalized = [];
        foreach ($protectedPaths as $relPath => $sourcesMap) {
            $normalized[$relPath] = array_keys($sourcesMap);
        }

        return [
            'paths' => $normalized,
            'renops_tokens' => $renopsTokens,
            'protected_prefixes' => self::PROTECTED_PREFIXES,
            'stats' => [
                'db_unique_refs_count' => count($normalized),
                'renops_dokumen_protected_count' => count($renopsDocPaths),
                'active_job_refs_count' => count($activeJobPaths),
            ],
        ];
    }

    /**
     * Memeriksa apakah berkas dilindungi oleh daftar referensi DB / job / prefix galeri ikon.
     */
    public static function isPathProtected(string $relPath, array $protected): bool {
        if (isset($protected['paths'][$relPath])) {
            return true;
        }
        $lower = strtolower($relPath);
        foreach (($protected['protected_prefixes'] ?? self::PROTECTED_PREFIXES) as $prefix) {
            if (str_starts_with($lower, strtolower($prefix))) {
                return true;
            }
        }
        if ((str_starts_with($lower, 'uploads/renops_dokumen/') || str_starts_with($lower, 'uploads/siaga_khusus_dokumen/')) && !empty($protected['renops_tokens'])) {
            $base = basename($relPath);
            foreach (array_keys($protected['renops_tokens']) as $tok) {
                if ($tok !== '' && str_contains($base, (string)$tok)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Memindai seluruh berkas media di `uploads/` dan memisahkan berkas aktif, baru/masa tenggang, dan yatim.
     */
    public static function scanOrphans(
        int $srcGraceSeconds = self::DEFAULT_SRC_GRACE_SECONDS,
        int $otherGraceSeconds = self::DEFAULT_OTHER_GRACE_SECONDS
    ): array {
        $protected = self::collectProtectedPaths();
        $mediaScan = BackupArchiveService::collectMediaFiles('full', false);

        $activeFiles = 0;
        $activeBytes = 0;
        $recentFiles = 0;
        $recentBytes = 0;
        $iconsProtectedCount = 0;
        $orphans = [];
        $byCategory = [];

        foreach (BackupArchiveService::MEDIA_CATEGORIES as $key => $label) {
            $byCategory[$key] = [
                'key' => $key,
                'label' => $label,
                'active_count' => 0,
                'active_bytes' => 0,
                'orphan_count' => 0,
                'orphan_bytes' => 0,
            ];
        }

        $now = time();
        foreach ($mediaScan['files'] as $f) {
            $relPath = (string)$f['path'];
            $absPath = (string)$f['abs_path'];
            $category = (string)$f['category'];
            $size = (int)$f['size'];

            if (self::isPathProtected($relPath, $protected)) {
                $activeFiles++;
                $activeBytes += $size;
                if (isset($byCategory[$category])) {
                    $byCategory[$category]['active_count']++;
                    $byCategory[$category]['active_bytes'] += $size;
                }
                if ($category === 'icons') {
                    $iconsProtectedCount++;
                }
                continue;
            }

            $graceInfo = self::evaluateGracePeriod($relPath, $absPath, $now, $srcGraceSeconds, $otherGraceSeconds);
            if ($graceInfo['protected']) {
                $recentFiles++;
                $recentBytes += $size;
                if (isset($byCategory[$category])) {
                    $byCategory[$category]['active_count']++;
                    $byCategory[$category]['active_bytes'] += $size;
                }
                continue;
            }

            if (isset($byCategory[$category])) {
                $byCategory[$category]['orphan_count']++;
                $byCategory[$category]['orphan_bytes'] += $size;
            }

            $base = basename($relPath);
            $reason = str_starts_with($base, 'src_')
                ? 'Berkas sumber kolase (> 24 jam) tidak tercantum di arsip Dokumentasi Operasi mana pun'
                : 'Berkas tidak dirujuk oleh 30 tabel database, versi RENOPS terbit/arsip, maupun antrean render';

            $orphans[] = [
                'path' => $relPath,
                'filename' => $base,
                'category' => $category,
                'category_label' => BackupArchiveService::MEDIA_CATEGORIES[$category] ?? 'Lainnya',
                'size' => $size,
                'mtime' => (int)$f['mtime'],
                'created_ts' => $graceInfo['effective_ts'],
                'age_seconds' => $graceInfo['age_seconds'],
                'age_label' => self::formatAge($graceInfo['age_seconds']),
                'reason' => $reason,
                'default_selected' => !in_array($category, ['renops_dokumen', 'siaga_khusus_dokumen'], true),
            ];
        }

        usort($orphans, static fn(array $a, array $b): int => ($b['size'] <=> $a['size']));

        $orphanBytes = array_sum(array_column($orphans, 'size'));

        return [
            'scanned_at' => date('c', $now),
            'summary' => [
                'total_scanned_files' => $mediaScan['total_files'],
                'total_scanned_bytes' => $mediaScan['total_bytes'],
                'active_files' => $activeFiles,
                'active_bytes' => $activeBytes,
                'recent_guarded_files' => $recentFiles,
                'recent_guarded_bytes' => $recentBytes,
                'orphan_files' => count($orphans),
                'orphan_bytes' => (int)$orphanBytes,
                'by_category' => array_values($byCategory),
            ],
            'protected_guarantees' => [
                'db_unique_refs_count' => $protected['stats']['db_unique_refs_count'],
                'renops_dokumen_protected_count' => $protected['stats']['renops_dokumen_protected_count'],
                'active_job_refs_count' => $protected['stats']['active_job_refs_count'],
                'icons_library_protected_count' => $iconsProtectedCount,
                'src_grace_seconds' => $srcGraceSeconds,
                'other_grace_seconds' => $otherGraceSeconds,
            ],
            'orphans' => $orphans,
        ];
    }

    /**
     * Menghapus berkas yatim terpilih setelah memindai ulang kondisi DB & disk di dalam mutex lock.
     */
    public static function cleanupOrphans(
        array $requestedPaths,
        int $srcGraceSeconds = self::DEFAULT_SRC_GRACE_SECONDS,
        int $otherGraceSeconds = self::DEFAULT_OTHER_GRACE_SECONDS
    ): array {
        $lockHandle = self::acquireMaintenanceLock();
        try {
            // Re-scan live di dalam lock agar tidak menghapus berkas yang baru saja dipakai
            $liveScan = self::scanOrphans($srcGraceSeconds, $otherGraceSeconds);
            $liveOrphanMap = [];
            foreach ($liveScan['orphans'] as $item) {
                $liveOrphanMap[(string)$item['path']] = $item;
            }

            $rootDir = defined('ROOT_DIR') ? rtrim((string)ROOT_DIR, '/\\') : dirname(__DIR__);
            $uploadsBase = defined('UPLOADS_DIR') ? realpath((string)UPLOADS_DIR) : realpath($rootDir . '/uploads');
            if ($uploadsBase === false) {
                throw new RuntimeException('Direktori uploads tidak tersedia.');
            }

            $uniqueRequested = [];
            foreach ($requestedPaths as $raw) {
                if (is_string($raw) && trim($raw) !== '') {
                    $uniqueRequested[trim($raw)] = true;
                }
            }

            $deletedPaths = [];
            $freedBytes = 0;
            $skipped = [];

            foreach (array_keys($uniqueRequested) as $relPath) {
                if (!BackupArchiveService::isSafeRelativeUploadPath($relPath)) {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Path tidak lolos validasi keamanan uploads/'];
                    continue;
                }
                if (str_starts_with(strtolower($relPath), 'uploads/icons/')) {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Folder uploads/icons/ dilindungi permanen'];
                    continue;
                }
                if (!isset($liveOrphanMap[$relPath])) {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Tidak termasuk daftar yatim aktif (dilindungi atau sudah hilang)'];
                    continue;
                }

                $absPath = $rootDir . '/' . $relPath;
                if (!is_file($absPath) || is_link($absPath)) {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Berkas tidak ditemukan atau berupa symlink'];
                    continue;
                }

                $resolvedAbs = realpath($absPath);
                if ($resolvedAbs === false || !str_starts_with($resolvedAbs, $uploadsBase . DIRECTORY_SEPARATOR)) {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Di luar batas direktori uploads'];
                    continue;
                }

                $size = (int)($liveOrphanMap[$relPath]['size'] ?? @filesize($resolvedAbs) ?: 0);
                if (@unlink($resolvedAbs)) {
                    $deletedPaths[] = $relPath;
                    $freedBytes += $size;
                } else {
                    $skipped[] = ['path' => $relPath, 'reason' => 'Gagal menghapus berkas dari disk'];
                }
            }

            if (class_exists('AuditHelper')) {
                AuditHelper::ensureTableExists(true);
                AuditHelper::log(
                    'ORPHAN_MEDIA_CLEANUP',
                    sprintf(
                        'Pembersihan %d berkas media yatim membebaskan %s (dilewati: %d)',
                        count($deletedPaths),
                        number_format($freedBytes / 1048576, 2) . ' MB',
                        count($skipped)
                    ),
                    'System',
                    '0'
                );
            }

            return [
                'deleted_count' => count($deletedPaths),
                'freed_bytes' => $freedBytes,
                'deleted_paths' => $deletedPaths,
                'skipped_count' => count($skipped),
                'skipped' => $skipped,
            ];
        } finally {
            self::releaseMaintenanceLock($lockHandle);
        }
    }

    /**
     * Mengevaluasi masa tenggang berkas (utamanya draf Studio src_* < 24 jam).
     *
     * @return array{protected: bool, effective_ts: int, age_seconds: int}
     */
    private static function evaluateGracePeriod(
        string $relPath,
        string $absPath,
        int $now,
        int $srcGraceSeconds,
        int $otherGraceSeconds
    ): array {
        $mtime = @filemtime($absPath);
        if ($mtime === false) {
            return ['protected' => true, 'effective_ts' => $now, 'age_seconds' => 0];
        }

        $base = basename($relPath);
        $isSrc = str_starts_with($base, 'src_');
        $effectiveTs = (int)$mtime;
        $tz = new DateTimeZone('Asia/Makassar');

        if ($isSrc && preg_match('/^src_\d+_(\d{8})_(\d{6})_/', $base, $m)) {
            $dt = DateTimeImmutable::createFromFormat('Ymd_His', $m[1] . '_' . $m[2], $tz);
            if ($dt instanceof DateTimeImmutable) {
                $effectiveTs = $dt->getTimestamp();
            }
        } elseif (preg_match('/^dok_\d+_(\d{8})_(\d{6})_/', $base, $m)) {
            $dt = DateTimeImmutable::createFromFormat('Ymd_His', $m[1] . '_' . $m[2], $tz);
            if ($dt instanceof DateTimeImmutable) {
                $effectiveTs = $dt->getTimestamp();
            }
        } elseif (preg_match('/(?:^avatar_|^satker_logo_|^snap_.*_)(\d{10})_/', $base, $m)) {
            $parsedTs = (int)$m[1];
            if ($parsedTs > 1700000000) {
                $effectiveTs = $parsedTs;
            }
        }

        $age = max(0, $now - $effectiveTs);
        $requiredGrace = $isSrc ? $srcGraceSeconds : $otherGraceSeconds;

        return [
            'protected' => $age < $requiredGrace,
            'effective_ts' => $effectiveTs,
            'age_seconds' => $age,
        ];
    }

    private static function formatAge(int $seconds): string {
        if ($seconds >= 86400) {
            return floor($seconds / 86400) . ' hari lalu';
        }
        if ($seconds >= 3600) {
            return floor($seconds / 3600) . ' jam lalu';
        }
        if ($seconds >= 60) {
            return floor($seconds / 60) . ' menit lalu';
        }
        return $seconds . ' detik lalu';
    }

    private static function acquireMaintenanceLock() {
        $backupDir = defined('STORAGE_DIR') ? STORAGE_DIR . '/backups' : dirname(__DIR__) . '/storage/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0775, true);
        }
        $fp = @fopen($backupDir . '/.restore.lock', 'c+');
        if ($fp && !flock($fp, LOCK_EX)) {
            fclose($fp);
            throw new RuntimeException('Proses pemulihan atau pemeliharaan backup lain sedang berlangsung.');
        }
        return $fp;
    }

    private static function releaseMaintenanceLock($fp): void {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }
}
