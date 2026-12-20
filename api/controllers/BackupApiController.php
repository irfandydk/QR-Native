<?php
/**
 * BackupApiController - REST API untuk Statistik Media/DB, Unggah Chunk 4 MB,
 * Analisis Konflik Dry-Run, serta Non-Destructive Merge & Full-Replace Restore.
 */

class BackupApiController extends BaseApiController {
    public static function handle(string $path, string $method, array $input): bool {
        if ($path === '/backup/stats' && $method === 'GET') {
            self::getStats();
            return true;
        }
        if ($path === '/backup/upload/init' && $method === 'POST') {
            self::initUpload($input);
            return true;
        }
        if ($path === '/backup/upload/chunk' && $method === 'POST') {
            self::uploadChunk();
            return true;
        }
        if ($path === '/backup/upload/complete' && $method === 'POST') {
            self::completeUpload($input);
            return true;
        }
        if ($path === '/backup/upload/cancel' && $method === 'POST') {
            self::cancelUpload($input);
            return true;
        }
        if ($path === '/backup/analyze' && $method === 'POST') {
            self::analyze($input);
            return true;
        }
        if ($path === '/backup/restore' && $method === 'POST') {
            self::restore($input);
            return true;
        }
        if ($path === '/backup/orphans' && $method === 'GET') {
            self::scanOrphans();
            return true;
        }
        if ($path === '/backup/orphans/cleanup' && $method === 'POST') {
            self::cleanupOrphans($input);
            return true;
        }
        return false;
    }

    private static function getStats(): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            self::json([
                'db' => BackupService::getDbStats(),
                'media' => BackupArchiveService::getMediaStats(),
            ]);
        } catch (Throwable $e) {
            self::error('Gagal mengambil statistik backup: ' . $e->getMessage(), 500, 'BACKUP_STATS_ERROR');
        }
    }

    private static function initUpload(array $input): void {
        self::requireAdmin();
        $user = AuthHelper::getCurrentUser();
        $userId = (string)($user['id'] ?? $user['username'] ?? '');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            $filename = (string)($input['filename'] ?? '');
            $totalSize = (int)($input['total_size'] ?? 0);
            $totalChunks = (int)($input['total_chunks'] ?? 0);
            $session = BackupChunkUploadService::initSession($filename, $totalSize, $totalChunks, $userId);
            self::json(['session' => $session]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_UPLOAD_INIT');
        } catch (Throwable $e) {
            self::error('Gagal menginisialisasi sesi unggah: ' . $e->getMessage(), 500, 'UPLOAD_INIT_ERROR');
        }
    }

    private static function uploadChunk(): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            $sessionId = (string)($_POST['session_id'] ?? '');
            $chunkIndex = isset($_POST['chunk_index']) ? (int)$_POST['chunk_index'] : -1;
            $sha256 = isset($_POST['sha256']) ? (string)$_POST['sha256'] : null;

            if (!isset($_FILES['chunk']) || !is_array($_FILES['chunk'])) {
                throw new InvalidArgumentException('Potongan berkas (field chunk) tidak ditemukan.');
            }
            $file = $_FILES['chunk'];
            if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
                throw new InvalidArgumentException('Gagal mengunggah potongan berkas (kode error: ' . (int)($file['error'] ?? -1) . ').');
            }

            $res = BackupChunkUploadService::storeChunk($sessionId, $chunkIndex, (string)$file['tmp_name'], $sha256);
            self::json(['chunk' => $res]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_CHUNK');
        } catch (Throwable $e) {
            self::error('Gagal menyimpan potongan unggahan: ' . $e->getMessage(), 500, 'CHUNK_STORE_ERROR');
        }
    }

    private static function completeUpload(array $input): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            @set_time_limit(0);
            $sessionId = (string)($input['session_id'] ?? '');
            $meta = BackupChunkUploadService::completeSession($sessionId);
            self::json([
                'session' => [
                    'session_id' => $meta['session_id'],
                    'filename' => $meta['filename'],
                    'ext' => $meta['ext'],
                    'actual_size' => $meta['actual_size'] ?? $meta['total_size'],
                    'sha256' => $meta['sha256'] ?? '',
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_UPLOAD_COMPLETE');
        } catch (Throwable $e) {
            self::error('Gagal merakit arsip unggahan: ' . $e->getMessage(), 500, 'UPLOAD_COMPLETE_ERROR');
        }
    }

    private static function cancelUpload(array $input): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $sessionId = (string)($input['session_id'] ?? '');
        $ok = $sessionId !== '' ? BackupChunkUploadService::cleanupSession($sessionId) : false;
        self::json(['cancelled' => $ok]);
    }

    private static function analyze(array $input): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            @set_time_limit(0);
            $sessionId = (string)($input['session_id'] ?? '');
            $meta = BackupChunkUploadService::getAssembledArchive($sessionId);
            $payload = BackupArchiveService::loadBackupPayload((string)$meta['assembled_path']);
            $analysis = BackupMergeService::analyzeArchive($payload);
            self::json([
                'session_id' => $sessionId,
                'analysis' => $analysis,
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_ARCHIVE_ANALYSIS');
        } catch (Throwable $e) {
            if (class_exists('LogService')) {
                LogService::logException($e, 'BACKUP_ANALYZE_FAILED');
            }
            self::error('Gagal menganalisis paket backup: ' . $e->getMessage(), 500, 'ANALYZE_ERROR');
        }
    }

    private static function restore(array $input): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            @set_time_limit(0);
            $sessionId = (string)($input['session_id'] ?? '');
            $mode = (string)($input['mode'] ?? 'merge');
            $resolutions = isset($input['resolutions']) && is_array($input['resolutions']) ? $input['resolutions'] : [];

            $meta = BackupChunkUploadService::getAssembledArchive($sessionId);
            $payload = BackupArchiveService::loadBackupPayload((string)$meta['assembled_path']);

            if ($mode === 'full_replace') {
                $phrase = trim((string)($input['confirm_phrase'] ?? ''));
                if ($phrase !== 'TIMPA SEMUA') {
                    throw new InvalidArgumentException('Konfirmasi tidak valid. Ketik "TIMPA SEMUA" untuk menjalankan Full Replace.');
                }
                $result = BackupMergeService::executeFullReplace($payload);
            } else {
                $result = BackupMergeService::executeMergeRestore($payload, $resolutions);
            }

            BackupChunkUploadService::cleanupSession($sessionId);

            self::json([
                'mode' => $mode,
                'result' => $result,
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_RESTORE_REQUEST');
        } catch (Throwable $e) {
            if (class_exists('LogService')) {
                LogService::logException($e, 'BACKUP_RESTORE_FAILED');
            }
            self::error('Pemulihan backup gagal (perubahan telah di-rollback aman): ' . $e->getMessage(), 500, 'RESTORE_FAILED');
        }
    }

    private static function scanOrphans(): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            @set_time_limit(0);
            self::json(['scan' => BackupOrphanMediaService::scanOrphans()]);
        } catch (Throwable $e) {
            self::error('Gagal memindai berkas yatim (dibatalkan demi keamanan): ' . $e->getMessage(), 500, 'ORPHAN_SCAN_ERROR');
        }
    }

    private static function cleanupOrphans(array $input): void {
        self::requireAdmin();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            @set_time_limit(0);
            $phrase = trim((string)($input['confirm_phrase'] ?? ''));
            if ($phrase !== 'HAPUS YATIM') {
                throw new InvalidArgumentException('Konfirmasi tidak valid. Ketik "HAPUS YATIM" untuk menghapus berkas yatim terpilih.');
            }
            $paths = $input['paths'] ?? [];
            if (!is_array($paths) || empty($paths)) {
                throw new InvalidArgumentException('Pilih minimal satu berkas yatim yang akan dibersihkan.');
            }
            $result = BackupOrphanMediaService::cleanupOrphans($paths);
            self::json(['cleanup' => $result]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400, 'INVALID_ORPHAN_CLEANUP');
        } catch (Throwable $e) {
            self::error('Pembersihan berkas yatim dibatalkan demi keamanan: ' . $e->getMessage(), 500, 'ORPHAN_CLEANUP_ERROR');
        }
    }
}
