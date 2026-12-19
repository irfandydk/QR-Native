<?php
/**
 * BackupArchiveService - Portable Backup ZIP & Media Asset Bundler (`qrsar-backup-v2`)
 * Menangani normalisasi path media lintas-host, inventarisasi aset uploads,
 * pengemasan ZIP (manifest + data.json + database.sql + files/uploads/...),
 * serta ekstraksi & parsing aman untuk arsip .zip maupun .sql legacy.
 */

class BackupArchiveService {
    public const ARCHIVE_FORMAT_VERSION = 'qrsar-backup-v2';

    public const ALLOWED_MEDIA_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'ico',
        'mp4', 'webm', 'mov', 'mkv', 'avi', 'm4v',
        'pdf', 'doc', 'docx', 'txt', 'csv', 'json'
    ];

    public const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'mkv', 'avi', 'm4v'];

    public const STORE_COMPRESSION_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'docx',
        'mp4', 'webm', 'mov', 'mkv', 'avi', 'm4v'
    ];

    public const MEDIA_URL_COLUMNS = [
        'AppSettings' => ['logo_url', 'logo_url_2', 'logo_url_3'],
        'SarUnit' => ['customIconUrl'],
        'RenopsFoto' => ['path'],
        'OperasiDokumentasi' => ['file_path', 'thumb_path'],
        'BraSar' => ['logo_url'],
        'GisPoint' => ['customIconUrl'],
        'GisCustomIcon' => ['url'],
        'DokumenPetaSnapshot' => ['image_path'],
        'Users' => ['avatar_url'],
    ];

    public const MEDIA_JSON_COLUMNS = [
        'AppSettings' => ['ai_config_json'],
        'Renops' => ['detail_unsur', 'detail_alut', 'doc_metadata'],
        'RenopsDokumen' => ['konten_json'],
        'OperasiDokumentasi' => ['project_json'],
        'LaporanHarian' => ['detail_unsur', 'detail_alut'],
        'DokumenPetaSnapshot' => ['komponen_json'],
        'GisRoute' => ['route_meta'],
        'SiagaKhususLaporan' => ['dokumentasi_json'],
        'SiagaKhususDokumen' => ['konten_json'],
    ];

    public const MEDIA_CATEGORIES = [
        'operasi_dokumentasi' => 'Dokumentasi Operasi (Foto/Kolase/Video)',
        'renops_dokumen' => 'Dokumen RENOPS (PDF)',
        'siaga_khusus' => 'Dokumentasi Siaga SAR Khusus',
        'siaga_khusus_dokumen' => 'Dokumen Siaga SAR Khusus (Beku)',
        'map_snapshots' => 'Snapshot Peta Operasi',
        'renops_foto' => 'Foto Lampiran RENOPS',
        'satker_logo' => 'Logo Satker & Instansi',
        'avatars' => 'Avatar Pengguna',
        'icons' => 'Ikon Kustom GIS',
        'other' => 'Berkas Unggahan Lainnya',
    ];

    /**
     * Menghasilkan fingerprint non-rahasia (12 karakter awal SHA-256) dari APP_KEY.
     * Tidak pernah mengekspos plaintext APP_KEY.
     */
    public static function getAppKeyFingerprint(): string {
        $key = defined('APP_KEY') ? (string)APP_KEY : '';
        if ($key === '') {
            return '';
        }
        return substr(hash('sha256', $key), 0, 12);
    }

    /**
     * Normalisasi URL media absolut/relatif menjadi path portabel `uploads/...` jika menunjuk folder uploads.
     * Asset non-uploads (mis. `assets/img/...` atau `data:`) dipertahankan apa adanya.
     */
    public static function normalizeUploadPath(string $value): string {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        $slashNormalized = str_replace('\\', '/', $trimmed);

        if (preg_match('~^(?:https?://[^/\s"\'<>]+(?:/[^?#\s"\'<>]*)?/|/|\./)?(uploads/[^\s"\'<>?#]+)(?:\?[^#\s"\']*)?(?:#.*)?$~i', $slashNormalized, $m)) {
            $rel = preg_replace('~/{2,}~', '/', (string)$m[1]);
            $rel = preg_replace('~^uploads/~i', 'uploads/', (string)$rel);
            if ($rel === null || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
                return '';
            }
            return ltrim($rel, '/');
        }

        return $trimmed;
    }

    /**
     * Memvalidasi apakah path relatif uploads aman dan berekstensi terwhitelist.
     */
    public static function isSafeRelativeUploadPath(string $relPath): bool {
        if ($relPath === '' || strpos($relPath, "\0") !== false || strpos($relPath, '\\') !== false) {
            return false;
        }
        if (str_starts_with($relPath, '/') || preg_match('/^[A-Za-z]:/', $relPath) || str_contains($relPath, '://')) {
            return false;
        }
        $normalized = preg_replace('~/{2,}~', '/', $relPath);
        if ($normalized === null || !str_starts_with($normalized, 'uploads/')) {
            return false;
        }

        $parts = explode('/', $normalized);
        foreach ($parts as $idx => $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
            if ($idx > 0 && str_starts_with($part, '.')) {
                return false;
            }
        }

        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_MEDIA_EXTENSIONS, true)) {
            return false;
        }

        return true;
    }

    /**
     * Menolak konten SVG yang membawa skrip atau vector XSS berbahaya.
     */
    public static function validateSvgContent(string $content): bool {
        return preg_match(
            '/<\s*script\b|javascript:|data\s*:\s*text\/html|\bon[a-z]+\s*=|<\s*(?:iframe|embed|object|foreignobject)\b/i',
            $content
        ) !== 1;
    }

    /**
     * Menentukan kategori aset media berdasarkan prefix folder.
     */
    public static function classifyMediaCategory(string $relPath): string {
        $lower = strtolower($relPath);
        if (str_starts_with($lower, 'uploads/operasi_dokumentasi/')) return 'operasi_dokumentasi';
        if (str_starts_with($lower, 'uploads/renops_dokumen/')) return 'renops_dokumen';
        if (str_starts_with($lower, 'uploads/siaga_khusus_dokumen/')) return 'siaga_khusus_dokumen';
        if (str_starts_with($lower, 'uploads/siaga_khusus/')) return 'siaga_khusus';
        if (str_starts_with($lower, 'uploads/map_snapshots/')) return 'map_snapshots';
        if (str_starts_with($lower, 'uploads/renops_foto/')) return 'renops_foto';
        if (str_starts_with($lower, 'uploads/avatars/')) return 'avatars';
        if (str_starts_with($lower, 'uploads/icons/')) return 'icons';
        if (str_starts_with($lower, 'uploads/satker_logo')) return 'satker_logo';
        return 'other';
    }

    /**
     * Menormalkan semua URL `uploads/...` di dalam payload JSON bersarang.
     */
    public static function normalizeJsonUploadPaths(?string $jsonStr): ?string {
        if ($jsonStr === null || trim($jsonStr) === '') {
            return $jsonStr;
        }

        $decoded = json_decode($jsonStr, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return $jsonStr;
        }

        $walk = static function (mixed $node) use (&$walk): mixed {
            if (is_array($node)) {
                $out = [];
                foreach ($node as $k => $v) {
                    $out[$k] = $walk($v);
                }
                return $out;
            }
            if (is_string($node)) {
                $normalizedDirect = self::normalizeUploadPath($node);
                if ($normalizedDirect !== $node && str_starts_with($normalizedDirect, 'uploads/')) {
                    return $normalizedDirect;
                }
                if (stripos($node, 'uploads/') !== false) {
                    return (string)preg_replace_callback(
                        '~(?:https?://[^/\s"\'<>\\\\]+(?:/[^?\s"\'<>\\\\]*)?/|(?<![A-Za-z0-9_])(?:\./|/))?(uploads/[A-Za-z0-9_.\-/]+)(?:\?[^"\'\s<>]*)?~i',
                        static function (array $m): string {
                            $clean = self::normalizeUploadPath($m[0]);
                            return $clean !== '' ? $clean : $m[1];
                        },
                        $node
                    );
                }
                return $node;
            }
            return $node;
        };

        $normalized = $walk($decoded);
        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : $jsonStr;
    }

    /**
     * Menormalkan satu baris tabel agar portabel saat ekspor maupun perbandingan konflik.
     */
    public static function normalizeRowForExport(string $table, array $row): array {
        $urlCols = self::MEDIA_URL_COLUMNS[$table] ?? [];
        foreach ($urlCols as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && $row[$col] !== '') {
                $row[$col] = self::normalizeUploadPath($row[$col]);
            }
        }

        $jsonCols = self::MEDIA_JSON_COLUMNS[$table] ?? [];
        foreach ($jsonCols as $col) {
            if (isset($row[$col]) && is_string($row[$col]) && $row[$col] !== '') {
                $row[$col] = self::normalizeJsonUploadPaths($row[$col]);
            }
        }

        return $row;
    }

    /**
     * Mengumpulkan daftar path relatif `uploads/...` yang direferensikan di dalam nilai/JSON.
     *
     * @return string[]
     */
    public static function extractUploadRefsFromValue(mixed $value): array {
        $refs = [];
        $collectFromString = static function (string $str) use (&$refs): void {
            if ($str === '' || stripos($str, 'uploads/') === false) {
                return;
            }
            $direct = self::normalizeUploadPath($str);
            if ($direct !== '' && str_starts_with($direct, 'uploads/') && self::isSafeRelativeUploadPath($direct)) {
                $refs[$direct] = true;
                return;
            }
            if (preg_match_all('~(?:uploads/[A-Za-z0-9_.\-/]+)~i', str_replace(['\\/', '\\'], '/', $str), $matches)) {
                foreach ($matches[0] as $raw) {
                    $clean = self::normalizeUploadPath($raw);
                    if ($clean !== '' && self::isSafeRelativeUploadPath($clean)) {
                        $refs[$clean] = true;
                    }
                }
            }
        };

        $walk = static function (mixed $node) use (&$walk, $collectFromString): void {
            if (is_array($node)) {
                foreach ($node as $item) {
                    $walk($item);
                }
                return;
            }
            if (is_string($node)) {
                $trimmed = trim($node);
                if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                    $decoded = json_decode($trimmed, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $walk($decoded);
                        return;
                    }
                }
                $collectFromString($node);
            }
        };

        $walk($value);
        return array_keys($refs);
    }

    /**
     * Mengumpulkan seluruh referensi `uploads/...` dari satu baris tabel.
     *
     * @return string[]
     */
    public static function extractUploadRefsFromRow(string $table, array $row): array {
        $refs = [];
        $cols = array_unique(array_merge(
            self::MEDIA_URL_COLUMNS[$table] ?? [],
            self::MEDIA_JSON_COLUMNS[$table] ?? []
        ));
        foreach ($cols as $col) {
            if (!isset($row[$col]) || $row[$col] === null || $row[$col] === '') {
                continue;
            }
            foreach (self::extractUploadRefsFromValue($row[$col]) as $ref) {
                $refs[$ref] = true;
            }
        }
        return array_keys($refs);
    }

    /**
     * Memindai seluruh file media terwhitelist pada UPLOADS_DIR.
     * Profile `full` mengemas semua file; `lite` mengecualikan video pada `uploads/operasi_dokumentasi/`.
     * Jika $activeOnly = true, hanya berkas yang aktif dilindungi DB / job / uploads/icons yang dikemas.
     */
    public static function collectMediaFiles(string $profile = 'full', bool $computeHash = true, bool $activeOnly = false): array {
        $uploadsDir = defined('UPLOADS_DIR') ? rtrim((string)UPLOADS_DIR, '/\\') : '';
        $files = [];
        $excludedVideosCount = 0;
        $excludedVideosBytes = 0;
        $excludedOrphansCount = 0;
        $excludedOrphansBytes = 0;
        $byCategory = [];
        foreach (array_keys(self::MEDIA_CATEGORIES) as $cat) {
            $byCategory[$cat] = ['count' => 0, 'bytes' => 0];
        }

        if ($uploadsDir === '' || !is_dir($uploadsDir)) {
            return [
                'files' => [],
                'by_category' => $byCategory,
                'total_files' => 0,
                'total_bytes' => 0,
                'excluded_videos_count' => 0,
                'excluded_videos_bytes' => 0,
                'excluded_orphans_count' => 0,
                'excluded_orphans_bytes' => 0,
            ];
        }

        $protected = $activeOnly ? BackupOrphanMediaService::collectProtectedPaths() : null;

        $totalBytes = 0;
        $baseLen = strlen($uploadsDir) + 1;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $fileInfo) {
            /** @var SplFileInfo $fileInfo */
            if (!$fileInfo->isFile() || $fileInfo->isLink()) {
                continue;
            }

            $absPath = $fileInfo->getPathname();
            $subRel = str_replace('\\', '/', substr($absPath, $baseLen));
            $relPath = 'uploads/' . ltrim($subRel, '/');

            if (!self::isSafeRelativeUploadPath($relPath)) {
                continue;
            }

            $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
            if ($ext === 'svg') {
                $svgRaw = @file_get_contents($absPath);
                if (!is_string($svgRaw) || !self::validateSvgContent($svgRaw)) {
                    continue;
                }
            }

            $size = (int)$fileInfo->getSize();
            $category = self::classifyMediaCategory($relPath);

            if ($protected !== null && !BackupOrphanMediaService::isPathProtected($relPath, $protected)) {
                $excludedOrphansCount++;
                $excludedOrphansBytes += $size;
                continue;
            }

            if ($profile === 'lite' && $category === 'operasi_dokumentasi' && in_array($ext, self::VIDEO_EXTENSIONS, true)) {
                $excludedVideosCount++;
                $excludedVideosBytes += $size;
                continue;
            }

            $sha256 = $computeHash ? (string)(@hash_file('sha256', $absPath) ?: '') : '';
            $files[] = [
                'path' => $relPath,
                'abs_path' => $absPath,
                'category' => $category,
                'ext' => $ext,
                'size' => $size,
                'sha256' => $sha256,
                'mtime' => (int)$fileInfo->getMTime(),
            ];

            $totalBytes += $size;
            $byCategory[$category]['count']++;
            $byCategory[$category]['bytes'] += $size;
        }

        usort($files, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));

        return [
            'files' => $files,
            'by_category' => $byCategory,
            'total_files' => count($files),
            'total_bytes' => $totalBytes,
            'excluded_videos_count' => $excludedVideosCount,
            'excluded_videos_bytes' => $excludedVideosBytes,
            'excluded_orphans_count' => $excludedOrphansCount,
            'excluded_orphans_bytes' => $excludedOrphansBytes,
        ];
    }

    /**
     * Menghitung statistik lengkap file media fisik + deteksi referensi DB yang hilang di disk.
     */
    public static function getMediaStats(): array {
        $fullScan = self::collectMediaFiles('full', false);
        $existingSet = [];
        $videoCount = 0;
        $videoBytes = 0;

        foreach ($fullScan['files'] as $f) {
            $existingSet[$f['path']] = true;
            if ($f['category'] === 'operasi_dokumentasi' && in_array($f['ext'], self::VIDEO_EXTENSIONS, true)) {
                $videoCount++;
                $videoBytes += $f['size'];
            }
        }

        $missingDbRefs = [];
        try {
            $db = getDB();
            $tablesToScan = array_unique(array_merge(array_keys(self::MEDIA_URL_COLUMNS), array_keys(self::MEDIA_JSON_COLUMNS)));
            foreach ($tablesToScan as $table) {
                if (!self::tableExists($db, $table)) {
                    continue;
                }
                $cols = array_unique(array_merge(self::MEDIA_URL_COLUMNS[$table] ?? [], self::MEDIA_JSON_COLUMNS[$table] ?? []));
                $validCols = array_values(array_intersect($cols, self::getExistingColumnNames($db, $table)));
                if (empty($validCols)) {
                    continue;
                }
                $colSql = implode(', ', array_map(static fn($c) => "`{$c}`", $validCols));
                $rows = $db->query("SELECT {$colSql} FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    foreach (self::extractUploadRefsFromRow($table, $row) as $ref) {
                        if (!isset($existingSet[$ref])) {
                            $missingDbRefs[$ref] = ($missingDbRefs[$ref] ?? 0) + 1;
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Non-fatal saat statistik dibuka
        }

        $categorySummary = [];
        foreach (self::MEDIA_CATEGORIES as $key => $label) {
            $stat = $fullScan['by_category'][$key] ?? ['count' => 0, 'bytes' => 0];
            $categorySummary[$key] = [
                'key' => $key,
                'label' => $label,
                'count' => (int)$stat['count'],
                'bytes' => (int)$stat['bytes'],
            ];
        }

        $dbVersion = 'unknown';
        try {
            $dbVersion = (string)getDB()->query('SELECT VERSION()')->fetchColumn();
        } catch (Throwable) {
        }

        $orphanStats = [
            'active_files_count' => $fullScan['total_files'],
            'active_bytes' => $fullScan['total_bytes'],
            'active_lite_files_count' => max(0, $fullScan['total_files'] - $videoCount),
            'active_lite_bytes' => max(0, $fullScan['total_bytes'] - $videoBytes),
            'orphan_files_count' => 0,
            'orphan_bytes' => 0,
            'recent_guarded_files_count' => 0,
            'recent_guarded_bytes' => 0,
        ];
        try {
            $orphanScan = BackupOrphanMediaService::scanOrphans();
            $sm = $orphanScan['summary'];
            $activeOnlyLite = self::collectMediaFiles('lite', false, true);
            $activeOnlyFull = self::collectMediaFiles('full', false, true);
            $orphanStats = [
                'active_files_count' => (int)$activeOnlyFull['total_files'],
                'active_bytes' => (int)$activeOnlyFull['total_bytes'],
                'active_lite_files_count' => (int)$activeOnlyLite['total_files'],
                'active_lite_bytes' => (int)$activeOnlyLite['total_bytes'],
                'orphan_files_count' => (int)$sm['orphan_files'],
                'orphan_bytes' => (int)$sm['orphan_bytes'],
                'recent_guarded_files_count' => (int)$sm['recent_guarded_files'],
                'recent_guarded_bytes' => (int)$sm['recent_guarded_bytes'],
            ];
        } catch (Throwable) {
            // Non-fatal saat statistik dibuka
        }

        return [
            'categories' => $categorySummary,
            'total_files' => $fullScan['total_files'],
            'total_bytes' => $fullScan['total_bytes'],
            'video_count' => $videoCount,
            'video_bytes' => $videoBytes,
            'lite_files' => max(0, $fullScan['total_files'] - $videoCount),
            'lite_bytes' => max(0, $fullScan['total_bytes'] - $videoBytes),
            'active_files_count' => $orphanStats['active_files_count'],
            'active_bytes' => $orphanStats['active_bytes'],
            'active_lite_files_count' => $orphanStats['active_lite_files_count'],
            'active_lite_bytes' => $orphanStats['active_lite_bytes'],
            'orphan_files_count' => $orphanStats['orphan_files_count'],
            'orphan_bytes' => $orphanStats['orphan_bytes'],
            'recent_guarded_files_count' => $orphanStats['recent_guarded_files_count'],
            'recent_guarded_bytes' => $orphanStats['recent_guarded_bytes'],
            'missing_db_refs_count' => count($missingDbRefs),
            'missing_db_refs_sample' => array_slice(array_keys($missingDbRefs), 0, 15),
            'app_key_fingerprint' => self::getAppKeyFingerprint(),
            'db_version' => $dbVersion,
            'zip_supported' => class_exists('ZipArchive'),
        ];
    }

    /**
     * Mengekspor seluruh data 30 tabel MANAGED_TABLES dengan normalisasi path media.
     */
    public static function exportTableData(): array {
        $db = getDB();
        $tablesData = [];
        $tableCounts = [];

        foreach (BackupService::MANAGED_TABLES as $table) {
            if (!self::tableExists($db, $table)) {
                $tablesData[$table] = [];
                $tableCounts[$table] = 0;
                continue;
            }
            $insertCols = BackupService::getInsertableColumns($db, $table);
            if (empty($insertCols)) {
                $tablesData[$table] = [];
                $tableCounts[$table] = 0;
                continue;
            }
            $colSql = implode(', ', array_map(static fn($c) => "`{$c}`", $insertCols));
            $rows = $db->query("SELECT {$colSql} FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            $normalizedRows = [];
            foreach ($rows as $row) {
                $normalizedRows[] = self::normalizeRowForExport($table, $row);
            }
            $tablesData[$table] = $normalizedRows;
            $tableCounts[$table] = count($normalizedRows);
        }

        return [
            'tables' => $tablesData,
            'table_counts' => $tableCounts,
        ];
    }

    /**
     * Membuat file arsip backup portabel (.zip) berisi manifest.json, data.json, database.sql, dan files/uploads/...
     */
    public static function createBackupArchive(string $profile = 'full', ?string $outputPath = null, bool $activeOnly = false): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia pada server ini.');
        }

        $profile = ($profile === 'lite') ? 'lite' : 'full';
        $backupDir = defined('STORAGE_DIR') ? STORAGE_DIR . '/backups' : ROOT_DIR . '/storage/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0775, true);
        }

        $timestamp = date('Y-m-d_His');
        $suffix = $profile === 'lite' ? 'LITE' : 'FULL';
        $filename = "BACKUP_QRSAR_{$suffix}_{$timestamp}.zip";
        $zipPath = $outputPath ?? ($backupDir . '/' . $filename);
        $tempZipPath = $zipPath . '.tmp.' . bin2hex(random_bytes(4));

        $exported = self::exportTableData();
        $sqlDump = BackupService::generateSQLDump();
        $mediaScan = self::collectMediaFiles($profile, true, $activeOnly);

        $dbVersion = 'unknown';
        try {
            $dbVersion = (string)getDB()->query('SELECT VERSION()')->fetchColumn();
        } catch (Throwable) {
        }

        $manifestFiles = [];
        foreach ($mediaScan['files'] as $f) {
            $manifestFiles[] = [
                'path' => $f['path'],
                'category' => $f['category'],
                'size' => $f['size'],
                'sha256' => $f['sha256'],
            ];
        }

        $manifest = [
            'format' => self::ARCHIVE_FORMAT_VERSION,
            'profile' => $profile,
            'active_only' => $activeOnly,
            'created_at' => date('c'),
            'app_version' => defined('APP_VERSION') ? APP_VERSION : '1.0',
            'app_key_fingerprint' => self::getAppKeyFingerprint(),
            'source_host' => (string)($_SERVER['HTTP_HOST'] ?? php_uname('n')),
            'db_version' => $dbVersion,
            'table_counts' => $exported['table_counts'],
            'total_records' => array_sum($exported['table_counts']),
            'media_total_files' => $mediaScan['total_files'],
            'media_total_bytes' => $mediaScan['total_bytes'],
            'excluded_videos' => [
                'count' => $mediaScan['excluded_videos_count'],
                'bytes' => $mediaScan['excluded_videos_bytes'],
            ],
            'excluded_orphans' => [
                'count' => $mediaScan['excluded_orphans_count'],
                'bytes' => $mediaScan['excluded_orphans_bytes'],
            ],
            'files' => $manifestFiles,
        ];

        $dataPayload = [
            'format' => self::ARCHIVE_FORMAT_VERSION,
            'generated_at' => $manifest['created_at'],
            'tables' => $exported['tables'],
        ];

        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $dataJson = json_encode($dataPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($manifestJson === false || $dataJson === false) {
            throw new RuntimeException('Gagal mengodekan manifest/data JSON untuk arsip backup.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuka berkas ZIP sementara untuk penulisan backup.');
        }

        try {
            $zip->addFromString('manifest.json', $manifestJson);
            $zip->addFromString('data.json', $dataJson);
            $zip->addFromString('database.sql', $sqlDump);

            foreach ($mediaScan['files'] as $f) {
                $entryName = 'files/' . $f['path'];
                if ($zip->addFile($f['abs_path'], $entryName)) {
                    if (in_array($f['ext'], self::STORE_COMPRESSION_EXTENSIONS, true) && defined('ZipArchive::CM_STORE')) {
                        $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
                    }
                }
            }

            if (!$zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan penulisan arsip ZIP backup.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($tempZipPath);
            throw $e;
        }

        if (!@rename($tempZipPath, $zipPath)) {
            @unlink($tempZipPath);
            throw new RuntimeException('Gagal memindahkan arsip ZIP backup ke lokasi tujuan.');
        }

        return [
            'path' => $zipPath,
            'filename' => basename($zipPath),
            'size' => (int)(@filesize($zipPath) ?: 0),
            'manifest' => $manifest,
        ];
    }

    /**
     * Memuat payload dari arsip `.zip` (`qrsar-backup-v2`) atau berkas `.sql` legacy
     * menjadi struktur seragam untuk Dry-Run Analyze & Merge Restore.
     */
    public static function loadBackupPayload(string $filePath): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Berkas backup tidak ditemukan atau tidak dapat dibaca.');
        }

        $fh = fopen($filePath, 'rb');
        $magic = $fh ? fread($fh, 4) : '';
        if ($fh) {
            fclose($fh);
        }

        $isZip = ($magic === "PK\x03\x04") || strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'zip';
        if ($isZip) {
            return self::loadZipArchivePayload($filePath);
        }

        $sqlContent = @file_get_contents($filePath);
        if (!is_string($sqlContent) || trim($sqlContent) === '') {
            throw new InvalidArgumentException('Berkas SQL backup kosong atau tidak valid.');
        }

        $parsed = self::parseSqlDumpToTables($sqlContent);
        $tableCounts = [];
        foreach (BackupService::MANAGED_TABLES as $t) {
            $tableCounts[$t] = count($parsed['tables'][$t] ?? []);
        }

        return [
            'source_type' => 'sql',
            'archive_path' => null,
            'manifest' => [
                'format' => 'legacy-sql',
                'profile' => 'sql_only',
                'created_at' => date('c', (int)(@filemtime($filePath) ?: time())),
                'app_key_fingerprint' => '',
                'source_host' => 'SQL Dump',
                'table_counts' => $tableCounts,
                'total_records' => array_sum($tableCounts),
                'media_total_files' => 0,
                'media_total_bytes' => 0,
                'files' => [],
            ],
            'tables' => $parsed['tables'],
            'sql' => $sqlContent,
            'media_entries' => [],
            'rejected_entries' => [],
        ];
    }

    /**
     * Membuka & memvalidasi arsip ZIP v2.
     */
    private static function loadZipArchivePayload(string $zipPath): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new InvalidArgumentException('Berkas ZIP korup atau bukan arsip ZIP yang valid.');
        }

        try {
            $manifestRaw = $zip->getFromName('manifest.json');
            $dataRaw = $zip->getFromName('data.json');
            if (!is_string($manifestRaw) || !is_string($dataRaw)) {
                throw new InvalidArgumentException('Arsip ZIP bukan paket backup QR-SAR v2 (manifest.json/data.json tidak ditemukan).');
            }

            $manifest = json_decode($manifestRaw, true);
            $dataPayload = json_decode($dataRaw, true);
            if (!is_array($manifest) || ($manifest['format'] ?? '') !== self::ARCHIVE_FORMAT_VERSION) {
                throw new InvalidArgumentException('Format manifest backup tidak didukung.');
            }
            if (!is_array($dataPayload) || !isset($dataPayload['tables']) || !is_array($dataPayload['tables'])) {
                throw new InvalidArgumentException('Struktur data.json pada arsip backup tidak valid.');
            }

            $allowedSet = array_flip(BackupService::MANAGED_TABLES);
            $tables = [];
            foreach (BackupService::MANAGED_TABLES as $t) {
                $tables[$t] = [];
            }
            foreach ($dataPayload['tables'] as $tableName => $rows) {
                if (!isset($allowedSet[$tableName])) {
                    throw new InvalidArgumentException("Tabel tidak dikenal di data.json: {$tableName}");
                }
                if (is_array($rows)) {
                    $cleanRows = [];
                    foreach ($rows as $row) {
                        if (is_array($row)) {
                            $cleanRows[] = self::normalizeRowForExport($tableName, $row);
                        }
                    }
                    $tables[$tableName] = $cleanRows;
                }
            }

            $manifestHashMap = [];
            foreach (($manifest['files'] ?? []) as $mf) {
                if (is_array($mf) && isset($mf['path'])) {
                    $manifestHashMap[(string)$mf['path']] = (string)($mf['sha256'] ?? '');
                }
            }

            $mediaEntries = [];
            $rejectedEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    continue;
                }
                $entryName = (string)($stat['name'] ?? '');
                if ($entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }

                if (str_contains($entryName, '..') || str_contains($entryName, '\\') || str_contains($entryName, "\0") || str_starts_with($entryName, '/')) {
                    $rejectedEntries[] = "Path traversal ditolak: {$entryName}";
                    continue;
                }

                // Tolak symlink ZIP (Unix mode 0120000)
                $opsys = 0;
                $extAttr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $extAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
                    if ((($extAttr >> 16) & 0170000) === 0120000) {
                        $rejectedEntries[] = "Symlink ditolak: {$entryName}";
                        continue;
                    }
                }

                if (!str_starts_with($entryName, 'files/')) {
                    continue;
                }

                $relPath = substr($entryName, 6);
                if (!self::isSafeRelativeUploadPath($relPath)) {
                    $rejectedEntries[] = "Path/ekstensi media ditolak: {$entryName}";
                    continue;
                }

                $mediaEntries[$relPath] = [
                    'path' => $relPath,
                    'zip_entry' => $entryName,
                    'category' => self::classifyMediaCategory($relPath),
                    'size' => (int)($stat['size'] ?? 0),
                    'expected_sha256' => $manifestHashMap[$relPath] ?? '',
                ];
            }

            $sqlContent = $zip->getFromName('database.sql');
            return [
                'source_type' => 'zip',
                'archive_path' => $zipPath,
                'manifest' => $manifest,
                'tables' => $tables,
                'sql' => is_string($sqlContent) ? $sqlContent : '',
                'media_entries' => $mediaEntries,
                'rejected_entries' => $rejectedEntries,
            ];
        } finally {
            @$zip->close();
        }
    }

    /**
     * Mengekstrak satu berkas media secara aman dari arsip ZIP ke lokasi target relatif `uploads/...`.
     */
    public static function extractSafeMediaFile(
        string $archivePath,
        string $relPath,
        ?string $targetRelPath = null,
        ?string $expectedSha256 = null
    ): array {
        if (!self::isSafeRelativeUploadPath($relPath)) {
            throw new InvalidArgumentException("Path sumber media tidak aman: {$relPath}");
        }
        $destRel = $targetRelPath ?? $relPath;
        if (!self::isSafeRelativeUploadPath($destRel)) {
            throw new InvalidArgumentException("Path tujuan media tidak aman: {$destRel}");
        }

        $rootDir = defined('ROOT_DIR') ? rtrim((string)ROOT_DIR, '/\\') : dirname(__DIR__);
        $targetAbs = $rootDir . '/' . $destRel;
        $uploadsBase = defined('UPLOADS_DIR') ? realpath((string)UPLOADS_DIR) : realpath($rootDir . '/uploads');
        if ($uploadsBase === false) {
            @mkdir($rootDir . '/uploads', 0775, true);
            $uploadsBase = realpath($rootDir . '/uploads');
        }
        if ($uploadsBase === false) {
            throw new RuntimeException('Direktori uploads tidak tersedia.');
        }

        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('Gagal membuka arsip ZIP untuk ekstraksi media.');
        }

        try {
            $entryName = 'files/' . $relPath;
            $idx = $zip->locateName($entryName);
            if ($idx === false) {
                throw new RuntimeException("Berkas {$entryName} tidak ada dalam arsip.");
            }
            $opsys = 0;
            $extAttr = 0;
            if ($zip->getExternalAttributesIndex($idx, $opsys, $extAttr) && $opsys === ZipArchive::OPSYS_UNIX) {
                if ((($extAttr >> 16) & 0170000) === 0120000) {
                    throw new InvalidArgumentException("Entri symlink ditolak: {$entryName}");
                }
            }

            $parentDir = dirname($targetAbs);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0775, true)) {
                throw new RuntimeException("Gagal membuat direktori tujuan: {$parentDir}");
            }

            $resolvedParent = realpath($parentDir);
            if ($resolvedParent === false || !str_starts_with($resolvedParent, $uploadsBase)) {
                throw new InvalidArgumentException("Pelanggaran batas direktori uploads pada: {$destRel}");
            }

            $stream = $zip->getStream($entryName);
            if (!$stream) {
                throw new RuntimeException("Gagal membaca stream ZIP untuk {$entryName}");
            }

            $tempFile = $targetAbs . '.tmp.' . bin2hex(random_bytes(4));
            $out = @fopen($tempFile, 'wb');
            if (!$out) {
                fclose($stream);
                throw new RuntimeException("Gagal menulis berkas sementara: {$tempFile}");
            }

            $hashCtx = hash_init('sha256');
            $ext = strtolower(pathinfo($destRel, PATHINFO_EXTENSION));
            $svgBuffer = ($ext === 'svg') ? '' : null;
            $bytesWritten = 0;

            while (!feof($stream)) {
                $chunk = fread($stream, 1048576);
                if ($chunk === false) {
                    break;
                }
                if ($chunk !== '') {
                    fwrite($out, $chunk);
                    hash_update($hashCtx, $chunk);
                    $bytesWritten += strlen($chunk);
                    if ($svgBuffer !== null && strlen($svgBuffer) < 2097152) {
                        $svgBuffer .= $chunk;
                    }
                }
            }
            fclose($stream);
            fclose($out);

            $actualHash = hash_final($hashCtx);
            if ($expectedSha256 !== null && $expectedSha256 !== '' && !hash_equals($expectedSha256, $actualHash)) {
                @unlink($tempFile);
                throw new RuntimeException("Checksum SHA-256 tidak cocok untuk {$relPath}");
            }

            if ($svgBuffer !== null && !self::validateSvgContent($svgBuffer)) {
                @unlink($tempFile);
                throw new InvalidArgumentException("Berkas SVG {$relPath} mengandung skrip tidak aman.");
            }

            if (!@rename($tempFile, $targetAbs)) {
                @unlink($tempFile);
                throw new RuntimeException("Gagal menyimpan berkas media ke {$destRel}");
            }

            return [
                'path' => $destRel,
                'bytes' => $bytesWritten,
                'sha256' => $actualHash,
            ];
        } finally {
            @$zip->close();
        }
    }

    /**
     * Mem-parsing berkas SQL dump tervalidasi menjadi map baris per tabel.
     */
    public static function parseSqlDumpToTables(string $sqlContent): array {
        $tables = [];
        foreach (BackupService::MANAGED_TABLES as $t) {
            $tables[$t] = [];
        }
        $ddlColumns = [];
        $statements = BackupService::splitSqlStatements($sqlContent);

        foreach ($statements as $rawStmt) {
            $validated = BackupService::validateSqlStatement($rawStmt);
            if ($validated === null) {
                continue;
            }

            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([A-Za-z0-9_]+)`\s*\((.*)\)\s*(?:ENGINE|DEFAULT|CHARSET|COLLATE|COMMENT|;|$)/is', $validated, $cm)) {
                $tName = $cm[1];
                $ddlColumns[$tName] = self::extractColumnsFromCreateBody($cm[2]);
                continue;
            }

            if (preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+`([A-Za-z0-9_]+)`\s*(?:\(([^)]*)\))?\s*VALUES\s*(.+)$/is', $validated, $im)) {
                $tName = $im[1];
                if (!array_key_exists($tName, $tables)) {
                    continue;
                }

                $cols = [];
                if (trim((string)($im[2] ?? '')) !== '') {
                    foreach (explode(',', (string)$im[2]) as $cRaw) {
                        $c = trim($cRaw, " \t\r\n`\"");
                        if ($c !== '') {
                            $cols[] = $c;
                        }
                    }
                } elseif (!empty($ddlColumns[$tName])) {
                    $cols = $ddlColumns[$tName];
                } else {
                    try {
                        $cols = BackupService::getInsertableColumns(getDB(), $tName);
                    } catch (Throwable) {
                        $cols = [];
                    }
                }

                $tuples = self::parseSqlValueTuples((string)$im[3]);
                foreach ($tuples as $tupleVals) {
                    if (empty($cols) || count($tupleVals) !== count($cols)) {
                        continue;
                    }
                    $row = array_combine($cols, $tupleVals);
                    if (is_array($row)) {
                        $tables[$tName][] = self::normalizeRowForExport($tName, $row);
                    }
                }
            }
        }

        return ['tables' => $tables, 'ddl_columns' => $ddlColumns];
    }

    private static function extractColumnsFromCreateBody(string $body): array {
        $cols = [];
        $lines = preg_split('/\r?\n/', $body) ?: [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '' || preg_match('/^(?:PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FULLTEXT|SPATIAL)\b/i', $trim)) {
                continue;
            }
            if (preg_match('/^`([A-Za-z0-9_]+)`\s+(.+)$/', $trim, $m)) {
                if (stripos($m[2], 'GENERATED ALWAYS') !== false) {
                    continue;
                }
                $cols[] = $m[1];
            }
        }
        return $cols;
    }

    /**
     * Parser state-machine untuk `VALUES (...), (...)` MySQL/MariaDB.
     *
     * @return array<int, array<int, mixed>>
     */
    private static function parseSqlValueTuples(string $valuesClause): array {
        $len = strlen($valuesClause);
        $tuples = [];
        $i = 0;

        $skipWs = static function () use (&$i, $len, $valuesClause): void {
            while ($i < $len && ctype_space($valuesClause[$i])) {
                $i++;
            }
        };

        while ($i < $len) {
            $skipWs();
            if ($i >= $len) break;
            if ($valuesClause[$i] === ',' || $valuesClause[$i] === ';') {
                $i++;
                continue;
            }
            if ($valuesClause[$i] !== '(') {
                $i++;
                continue;
            }

            $i++; // '('
            $row = [];
            while ($i < $len) {
                $skipWs();
                if ($i >= $len) break;
                if ($valuesClause[$i] === ')') {
                    $i++;
                    break;
                }

                $ch = $valuesClause[$i];
                if ($ch === '\'' || $ch === '"') {
                    $quote = $ch;
                    $i++;
                    $val = '';
                    while ($i < $len) {
                        $c = $valuesClause[$i];
                        if ($c === '\\' && $i + 1 < $len) {
                            $next = $valuesClause[$i + 1];
                            $val .= match ($next) {
                                'n' => "\n",
                                'r' => "\r",
                                't' => "\t",
                                '0' => "\0",
                                'Z' => "\x1A",
                                'b' => "\x08",
                                default => $next,
                            };
                            $i += 2;
                            continue;
                        }
                        if ($c === $quote) {
                            if ($i + 1 < $len && $valuesClause[$i + 1] === $quote) {
                                $val .= $quote;
                                $i += 2;
                                continue;
                            }
                            $i++;
                            break;
                        }
                        $val .= $c;
                        $i++;
                    }
                    $row[] = $val;
                } else {
                    $token = '';
                    while ($i < $len && $valuesClause[$i] !== ',' && $valuesClause[$i] !== ')') {
                        $token .= $valuesClause[$i];
                        $i++;
                    }
                    $tokenTrim = trim($token);
                    if (strcasecmp($tokenTrim, 'NULL') === 0) {
                        $row[] = null;
                    } elseif (is_numeric($tokenTrim)) {
                        $row[] = str_contains($tokenTrim, '.') ? $tokenTrim : (int)$tokenTrim;
                    } else {
                        $row[] = $tokenTrim;
                    }
                }

                $skipWs();
                if ($i < $len && $valuesClause[$i] === ',') {
                    $i++;
                }
            }
            $tuples[] = $row;
        }

        return $tuples;
    }

    private static function tableExists(PDO $db, string $table): bool {
        try {
            $stmt = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
            $stmt->execute([$table]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private static function getExistingColumnNames(PDO $db, string $table): array {
        try {
            $rows = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            return array_values(array_filter(array_map(static fn($r) => (string)($r['Field'] ?? ''), $rows)));
        } catch (Throwable) {
            return [];
        }
    }
}
