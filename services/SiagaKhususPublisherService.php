<?php
/**
 * QR-SAR - Publisher & PDF Generator Dokumen Laporan Harian Siaga SAR Khusus
 * Membekukan kolase Bagian D ke uploads/siaga_khusus_dokumen/, menerbitkan token QR HMAC 16-karakter,
 * menandai versi sebelumnya sebagai DIGANTIKAN, serta mencetak PDF A4 Portrait via ChromePdfService.
 */

declare(strict_types=1);

require_once __DIR__ . '/ChromePdfService.php';

class SiagaKhususPublisherService {
    private const FROZEN_DIR = 'uploads/siaga_khusus_dokumen';
    private const FROZEN_EXT = ['png', 'jpg', 'jpeg', 'webp'];

    public static function publish(int $idPeriode, string $tanggal, ?string $userId, int $expectedRev): ?array {
        if (class_exists('SiagaKhususModel')) {
            SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal penerbitan dokumen');
        }
        $db = getDB();
        $copies = [];
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT rev FROM SiagaKhususDokumen WHERE id_periode = :p AND tanggal = :t AND status = 'DRAF' FOR UPDATE");
            $stmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
            $rev = $stmt->fetchColumn();
            if (($rev === false ? 0 : (int)$rev) !== $expectedRev) {
                $db->rollBack();
                return null;
            }

            $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
            if ($doc === null) {
                throw new InvalidArgumentException('Periode Siaga SAR Khusus tidak ditemukan.');
            }

            if ($rev === false) {
                $db->prepare("INSERT INTO SiagaKhususDokumen (id_periode, tanggal, versi, status, rev, konten_json)
                    VALUES (:p, :t, 0, 'DRAF', 0, '{\"sections\":{},\"siaga_khusus_map\":{},\"styles\":{\"global\":{},\"elements\":{}}}')")->execute([':p' => $idPeriode, ':t' => $tanggal]);
            }

            $terbit = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tanggal);
            if ($terbit !== null && ($terbit['konten']['meta']['source_hash'] ?? null) === ($doc['meta']['source_hash'] ?? null)) {
                $db->commit();
                return self::formatHasil($terbit, false);
            }

            // Bekukan gambar kolase Bagian D agar arsip TERBIT abadi & tidak ikut berubah
            foreach ($doc['bagian_d'] as $i => $dItem) {
                $doc['bagian_d'][$i]['path'] = self::freezeFile((string)($dItem['path'] ?? ''), $copies);
            }

            $json = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $hash = hash('sha256', $json);

            $vStmt = $db->prepare('SELECT COALESCE(MAX(versi), 0) + 1 FROM SiagaKhususDokumen WHERE id_periode = :p AND tanggal = :t');
            $vStmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
            $versi = (int)$vStmt->fetchColumn();
            $token = strtoupper(substr(hash_hmac('sha256', "SIAGA_KHUSUS_DOC:{$idPeriode}:{$tanggal}:{$versi}:{$hash}", APP_KEY), 0, 16));

            $db->prepare("UPDATE SiagaKhususDokumen SET status = 'DIGANTIKAN' WHERE id_periode = :p AND tanggal = :t AND status = 'TERBIT'")
                ->execute([':p' => $idPeriode, ':t' => $tanggal]);
            $db->prepare("INSERT INTO SiagaKhususDokumen (id_periode, tanggal, versi, status, rev, konten_json, content_hash, token, issued_at, issued_by)
                VALUES (:p, :t, :v, 'TERBIT', 0, :k, :h, :tok, NOW(), :by)")
                ->execute([
                    ':p' => $idPeriode, ':t' => $tanggal, ':v' => $versi,
                    ':k' => $json, ':h' => $hash, ':tok' => $token, ':by' => $userId,
                ]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            SiagaKhususDokumenModel::deleteFiles($copies);
            if ($e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1062, 1213], true)) {
                return null;
            }
            throw $e;
        }

        return self::formatHasil([
            'id_periode' => $idPeriode,
            'tanggal' => $tanggal,
            'versi' => $versi,
            'token' => $token,
        ], true);
    }

    public static function hasUnpublishedChanges(int $idPeriode, string $tanggal): bool {
        $terbit = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tanggal);
        $current = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
        if ($current === null) {
            return false;
        }
        return $terbit === null
            || ($current['meta']['source_hash'] ?? null) !== ($terbit['konten']['meta']['source_hash'] ?? null);
    }

    public static function verifyUrl(array $versi): string {
        return BASE_URL . '/siaga_khusus.php?' . http_build_query([
            'action' => 'verify',
            'token' => (string)$versi['token'],
        ]);
    }

    public static function publicUrl(string $token): string {
        return BASE_URL . '/siaga_khusus.php?' . http_build_query([
            'action' => 'publik',
            'token' => $token,
        ]);
    }

    private static function formatHasil(array $row, bool $baru): array {
        $token = (string)$row['token'];
        return [
            'versi' => (int)$row['versi'],
            'token' => $token,
            'verify_url' => self::verifyUrl($row),
            'public_url' => self::publicUrl($token),
            'baru' => $baru,
        ];
    }

    private static function freezeFile(string $rel, array &$copies): string {
        if ($rel === '') {
            return '';
        }
        $clean = BackupArchiveService::normalizeUploadPath($rel);
        $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
        if (!str_starts_with($clean, 'uploads/') || str_contains($clean, '..') || !in_array($ext, self::FROZEN_EXT, true)) {
            throw new RuntimeException('Berkas kolase tidak sah: ' . $rel);
        }
        $srcAbs = ROOT_DIR . '/' . $clean;
        if (!is_file($srcAbs)) {
            throw new RuntimeException('Berkas kolase sumber tidak ditemukan di disk: ' . $clean);
        }
        self::ensureFrozenDir();
        $newRel = self::FROZEN_DIR . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $copies[] = $newRel;
        if (!@copy($srcAbs, ROOT_DIR . '/' . $newRel)) {
            throw new RuntimeException('Gagal membekukan berkas kolase: ' . $clean);
        }
        return $newRel;
    }

    private static function ensureFrozenDir(): void {
        $dir = ROOT_DIR . '/' . self::FROZEN_DIR;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $guard = $dir . '/index.php';
        if (is_dir($dir) && !is_file($guard)) {
            @file_put_contents($guard, "<?php\nhttp_response_code(403);\nexit('Akses Ditolak.');\n");
        }
    }

    private static function printOverrideStyle(): string {
        return '<style>'
            . '@page { size: A4 portrait; margin: 10mm 10mm; }'
            . 'html, body { background: #ffffff !important; background-image: none !important; }'
            . '.no-print, .no-print * { display: none !important; }'
            . '.doc-scroll { overflow: visible !important; padding: 0 !important; }'
            . '.sk-sheet { zoom: 1 !important; box-shadow: none !important; margin: 0 auto !important; }'
            . '</style>';
    }

    public static function renderHtmlToPdf(string $html): ?string {
        return ChromePdfService::renderHtmlToPdf($html, self::printOverrideStyle(), 'qrsar_siaga_');
    }
}
