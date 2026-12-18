<?php
/**
 * BackupChunkUploadService - Unggah Berkas Backup Berpotongan (4 MB Chunks)
 * Memecah unggahan .zip/.sql besar (400 MB+) agar lolos limit body Cloudflare Tunnel (100 MB)
 * dan Nginx (200 MB), dengan validasi sesi, SHA-256 per-potongan, serta pembersihan otomatis.
 */

class BackupChunkUploadService {
    public const CHUNK_SIZE_BYTES = 4194304; // 4 MB
    public const MAX_ARCHIVE_BYTES = 2147483648; // 2 GB
    public const MAX_CHUNKS = 1024;
    public const SESSION_TTL_SECONDS = 7200; // 2 jam

    private static function getBaseDir(): string {
        $storageDir = defined('STORAGE_DIR') ? rtrim((string)STORAGE_DIR, '/\\') : dirname(__DIR__) . '/storage';
        $dir = $storageDir . '/tmp_backup_uploads';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public static function validateSessionId(string $sessionId): string {
        if (!preg_match('/^[a-f0-9]{24,64}$/', $sessionId)) {
            throw new InvalidArgumentException('ID sesi unggah backup tidak valid.');
        }
        return $sessionId;
    }

    private static function getSessionDir(string $sessionId): string {
        return self::getBaseDir() . '/' . self::validateSessionId($sessionId);
    }

    /**
     * Memulai sesi unggah chunked baru untuk file .zip atau .sql.
     */
    public static function initSession(string $filename, int $totalSize, int $totalChunks, string $userId = ''): array {
        self::pruneExpired();

        $baseName = basename(trim($filename));
        $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['zip', 'sql'], true)) {
            throw new InvalidArgumentException('Format berkas tidak didukung. Gunakan file .zip atau .sql.');
        }
        if ($totalSize <= 0 || $totalSize > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidArgumentException('Ukuran berkas melebihi batas maksimal 2 GB atau kosong.');
        }
        if ($totalChunks < 1 || $totalChunks > self::MAX_CHUNKS) {
            throw new InvalidArgumentException('Jumlah potongan unggahan tidak valid.');
        }

        $sessionId = bin2hex(random_bytes(16));
        $sessionDir = self::getBaseDir() . '/' . $sessionId;
        $chunksDir = $sessionDir . '/chunks';
        if (!@mkdir($chunksDir, 0775, true)) {
            throw new RuntimeException('Gagal membuat direktori sesi unggah sementara.');
        }

        $now = time();
        $meta = [
            'session_id' => $sessionId,
            'filename' => preg_replace('/[^A-Za-z0-9_.\-]/', '_', $baseName) ?: ('backup.' . $ext),
            'ext' => $ext,
            'total_size' => $totalSize,
            'total_chunks' => $totalChunks,
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'user_id' => $userId,
            'status' => 'uploading',
            'received_chunks' => [],
            'assembled_path' => null,
            'sha256' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        self::writeMeta($sessionDir, $meta);

        return [
            'session_id' => $sessionId,
            'filename' => $meta['filename'],
            'ext' => $ext,
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'total_chunks' => $totalChunks,
            'expires_at' => date('c', $now + self::SESSION_TTL_SECONDS),
        ];
    }

    /**
     * Menyimpan satu potongan berkas secara idempoten dengan lock metadata.
     */
    public static function storeChunk(string $sessionId, int $chunkIndex, string $sourceTmpPath, ?string $expectedSha256 = null): array {
        $sessionDir = self::getSessionDir($sessionId);
        if (!is_dir($sessionDir)) {
            throw new InvalidArgumentException('Sesi unggah tidak ditemukan atau sudah kedaluwarsa.');
        }
        if (!is_file($sourceTmpPath) || !is_readable($sourceTmpPath)) {
            throw new InvalidArgumentException('Berkas potongan unggahan tidak terbaca.');
        }

        $meta = self::readMeta($sessionDir);
        if (($meta['status'] ?? '') !== 'uploading') {
            throw new InvalidArgumentException('Sesi unggah sudah selesai atau dibatalkan.');
        }
        $totalChunks = (int)($meta['total_chunks'] ?? 0);
        if ($chunkIndex < 0 || $chunkIndex >= $totalChunks) {
            throw new InvalidArgumentException("Indeks potongan di luar batas ({$chunkIndex}).");
        }

        if ($expectedSha256 !== null && $expectedSha256 !== '') {
            $actualHash = hash_file('sha256', $sourceTmpPath);
            if (!is_string($actualHash) || !hash_equals(strtolower($expectedSha256), strtolower($actualHash))) {
                throw new RuntimeException("Checksum potongan #{$chunkIndex} tidak cocok.");
            }
        }

        $chunkSize = (int)(@filesize($sourceTmpPath) ?: 0);
        if ($chunkSize <= 0 || $chunkSize > (self::CHUNK_SIZE_BYTES + 1048576)) {
            throw new InvalidArgumentException("Ukuran potongan #{$chunkIndex} tidak valid.");
        }

        $chunkDest = sprintf('%s/chunks/part_%06d.bin', $sessionDir, $chunkIndex);
        $tmpDest = $chunkDest . '.tmp.' . bin2hex(random_bytes(3));
        if (!@copy($sourceTmpPath, $tmpDest) || !@rename($tmpDest, $chunkDest)) {
            @unlink($tmpDest);
            throw new RuntimeException("Gagal menyimpan potongan #{$chunkIndex}.");
        }

        $updated = self::withMetaLock($sessionDir, static function (array $current) use ($chunkIndex, $chunkSize): array {
            if (!isset($current['received_chunks']) || !is_array($current['received_chunks'])) {
                $current['received_chunks'] = [];
            }
            $current['received_chunks'][(string)$chunkIndex] = $chunkSize;
            $current['updated_at'] = time();
            return $current;
        });

        return [
            'session_id' => $sessionId,
            'chunk_index' => $chunkIndex,
            'chunk_size' => $chunkSize,
            'received_count' => count($updated['received_chunks']),
            'total_chunks' => $totalChunks,
        ];
    }

    /**
     * Menggabungkan seluruh potongan menjadi berkas arsip utuh dan memvalidasi magic header.
     */
    public static function completeSession(string $sessionId): array {
        $sessionDir = self::getSessionDir($sessionId);
        if (!is_dir($sessionDir)) {
            throw new InvalidArgumentException('Sesi unggah tidak ditemukan.');
        }

        $meta = self::readMeta($sessionDir);
        if (($meta['status'] ?? '') === 'completed' && !empty($meta['assembled_path']) && is_file((string)$meta['assembled_path'])) {
            return $meta;
        }

        $totalChunks = (int)($meta['total_chunks'] ?? 0);
        $ext = (string)($meta['ext'] ?? 'zip');
        $assembledPath = $sessionDir . '/assembled.' . $ext;
        $tempPath = $assembledPath . '.tmp.' . bin2hex(random_bytes(4));

        $out = @fopen($tempPath, 'wb');
        if (!$out) {
            throw new RuntimeException('Gagal membuat berkas gabungan backup.');
        }

        $hashCtx = hash_init('sha256');
        $totalWritten = 0;

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = sprintf('%s/chunks/part_%06d.bin', $sessionDir, $i);
                if (!is_file($partPath)) {
                    throw new RuntimeException("Potongan unggahan #{$i} belum lengkap.");
                }
                $in = @fopen($partPath, 'rb');
                if (!$in) {
                    throw new RuntimeException("Gagal membaca potongan #{$i}.");
                }
                while (!feof($in)) {
                    $buf = fread($in, 1048576);
                    if ($buf === false) break;
                    if ($buf !== '') {
                        fwrite($out, $buf);
                        hash_update($hashCtx, $buf);
                        $totalWritten += strlen($buf);
                    }
                }
                fclose($in);
            }
            fclose($out);
        } catch (Throwable $e) {
            if (is_resource($out)) fclose($out);
            @unlink($tempPath);
            throw $e;
        }

        if ($totalWritten !== (int)($meta['total_size'] ?? 0)) {
            @unlink($tempPath);
            throw new RuntimeException('Ukuran berkas hasil penggabungan tidak sesuai ukuran asli.');
        }

        $fh = @fopen($tempPath, 'rb');
        $magic = $fh ? fread($fh, 16) : '';
        if ($fh) fclose($fh);

        if ($ext === 'zip' && !str_starts_with((string)$magic, "PK\x03\x04")) {
            @unlink($tempPath);
            throw new InvalidArgumentException('Berkas hasil unggahan bukan arsip ZIP yang valid.');
        }
        if ($ext === 'sql' && str_contains((string)$magic, "\0")) {
            @unlink($tempPath);
            throw new InvalidArgumentException('Berkas SQL mengandung byte biner tidak valid.');
        }

        if (!@rename($tempPath, $assembledPath)) {
            @unlink($tempPath);
            throw new RuntimeException('Gagal memfinalisasi berkas backup.');
        }

        // Hapus chunks untuk menghemat ruang disk setelah tergabung utuh
        for ($i = 0; $i < $totalChunks; $i++) {
            @unlink(sprintf('%s/chunks/part_%06d.bin', $sessionDir, $i));
        }

        $sha256 = hash_final($hashCtx);
        return self::withMetaLock($sessionDir, static function (array $current) use ($assembledPath, $sha256, $totalWritten): array {
            $current['status'] = 'completed';
            $current['assembled_path'] = $assembledPath;
            $current['sha256'] = $sha256;
            $current['actual_size'] = $totalWritten;
            $current['updated_at'] = time();
            return $current;
        });
    }

    /**
     * Mengambil metadata sesi yang sudah selesai dirakit.
     */
    public static function getAssembledArchive(string $sessionId): array {
        $sessionDir = self::getSessionDir($sessionId);
        if (!is_dir($sessionDir)) {
            throw new InvalidArgumentException('Sesi arsip tidak ditemukan atau sudah kedaluwarsa.');
        }
        $meta = self::readMeta($sessionDir);
        $path = (string)($meta['assembled_path'] ?? '');
        if (($meta['status'] ?? '') !== 'completed' || $path === '' || !is_file($path)) {
            throw new InvalidArgumentException('Arsip backup belum selesai dirakit.');
        }
        if (time() - (int)($meta['updated_at'] ?? 0) > self::SESSION_TTL_SECONDS) {
            self::cleanupSession($sessionId);
            throw new InvalidArgumentException('Sesi unggah sudah kedaluwarsa. Silakan unggah ulang.');
        }
        return $meta;
    }

    /**
     * Menghapus direktori sesi beserta seluruh berkas sementara.
     */
    public static function cleanupSession(string $sessionId): bool {
        try {
            $sessionDir = self::getSessionDir($sessionId);
        } catch (InvalidArgumentException) {
            return false;
        }
        if (!is_dir($sessionDir)) {
            return false;
        }
        self::removeDirRecursive($sessionDir);
        return true;
    }

    /**
     * Membersihkan sesi unggah sementara yang kedaluwarsa.
     */
    public static function pruneExpired(int $maxAgeSeconds = self::SESSION_TTL_SECONDS): int {
        $baseDir = self::getBaseDir();
        $entries = @scandir($baseDir);
        if (!is_array($entries)) {
            return 0;
        }
        $removed = 0;
        $now = time();
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $dir = $baseDir . '/' . $entry;
            if (!is_dir($dir)) continue;
            $mtime = (int)(@filemtime($dir . '/meta.json') ?: @filemtime($dir) ?: 0);
            if ($now - $mtime > $maxAgeSeconds) {
                self::removeDirRecursive($dir);
                $removed++;
            }
        }
        return $removed;
    }

    private static function readMeta(string $sessionDir): array {
        $metaFile = $sessionDir . '/meta.json';
        $raw = @file_get_contents($metaFile);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            throw new RuntimeException('Metadata sesi unggah rusak atau tidak ditemukan.');
        }
        return $decoded;
    }

    private static function writeMeta(string $sessionDir, array $meta): void {
        $metaFile = $sessionDir . '/meta.json';
        $json = json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Gagal mengodekan metadata sesi.');
        }
        $tmp = $metaFile . '.tmp.' . bin2hex(random_bytes(3));
        if (@file_put_contents($tmp, $json) === false || !@rename($tmp, $metaFile)) {
            @unlink($tmp);
            throw new RuntimeException('Gagal menulis metadata sesi.');
        }
    }

    private static function withMetaLock(string $sessionDir, callable $mutator): array {
        $lockPath = $sessionDir . '/meta.lock';
        $lockFp = @fopen($lockPath, 'c+');
        if (!$lockFp) {
            throw new RuntimeException('Gagal memperoleh lock sesi unggah.');
        }
        try {
            if (!flock($lockFp, LOCK_EX)) {
                throw new RuntimeException('Gagal mengunci sesi unggah.');
            }
            $meta = self::readMeta($sessionDir);
            $next = $mutator($meta);
            self::writeMeta($sessionDir, $next);
            return $next;
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    private static function removeDirRecursive(string $dir): void {
        if (!is_dir($dir)) return;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
