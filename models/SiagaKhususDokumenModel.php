<?php
/**
 * QR-SAR - Model Dokumen Laporan Harian Siaga SAR Khusus (berversi: DRAF / TERBIT / DIGANTIKAN)
 * Mengadopsi pola RenopsDokumenModel dengan optimistic lock (rev) dan token QR unik.
 */

declare(strict_types=1);

class SiagaKhususDokumenModel {
    private const SAFE_PREFIXES = ['uploads/siaga_khusus_dokumen/', 'uploads/siaga_khusus/', 'uploads/operasi_dokumentasi/'];

    public const ALLOWED_FONTS = [
        'Arial' => 'Arial, Helvetica, sans-serif',
        'Times New Roman' => "'Times New Roman', Times, serif",
        'Calibri' => "Calibri, 'Segoe UI', Arial, sans-serif",
        'Georgia' => 'Georgia, serif',
        'Tahoma' => 'Tahoma, Geneva, sans-serif',
        'Verdana' => 'Verdana, Geneva, sans-serif',
        'Courier New' => "'Courier New', Courier, monospace",
    ];

    /**
     * Sanitasi ketat properti gaya tipografi (whitelist) agar bebas injeksi CSS/XSS di halaman publik & PDF.
     */
    public static function sanitizeStyleProps(array $raw, bool $isGlobal = false): array {
        $out = [];
        if (isset($raw['fontFamily']) && is_string($raw['fontFamily'])) {
            $ff = trim($raw['fontFamily']);
            if (array_key_exists($ff, self::ALLOWED_FONTS)) {
                $out['fontFamily'] = $ff;
            }
        }
        if (isset($raw['fontSizePt']) && is_numeric($raw['fontSizePt'])) {
            $pt = round(max(6.5, min(20.0, (float)$raw['fontSizePt'])), 1);
            $out['fontSizePt'] = $pt;
        }
        if (isset($raw['lineHeight']) && is_numeric($raw['lineHeight'])) {
            $lh = round(max(1.0, min(2.2, (float)$raw['lineHeight'])), 2);
            $out['lineHeight'] = $lh;
        }
        if (!$isGlobal) {
            if (isset($raw['fontWeight']) && is_string($raw['fontWeight'])) {
                $fw = strtolower(trim($raw['fontWeight']));
                if (in_array($fw, ['normal', 'bold'], true)) {
                    $out['fontWeight'] = $fw;
                }
            }
            if (isset($raw['fontStyle']) && is_string($raw['fontStyle'])) {
                $fs = strtolower(trim($raw['fontStyle']));
                if (in_array($fs, ['normal', 'italic'], true)) {
                    $out['fontStyle'] = $fs;
                }
            }
            if (isset($raw['textDecoration']) && is_string($raw['textDecoration'])) {
                $td = strtolower(trim($raw['textDecoration']));
                if (in_array($td, ['none', 'underline'], true)) {
                    $out['textDecoration'] = $td;
                }
            }
            if (isset($raw['textAlign']) && is_string($raw['textAlign'])) {
                $ta = strtolower(trim($raw['textAlign']));
                if (in_array($ta, ['left', 'center', 'right', 'justify'], true)) {
                    $out['textAlign'] = $ta;
                }
            }
        }
        return $out;
    }

    /**
     * Sanitasi struktur gaya dokumen lengkap { global: {}, elements: {} }.
     */
    public static function sanitizeStyles(array $raw): array {
        $global = self::sanitizeStyleProps(is_array($raw['global'] ?? null) ? $raw['global'] : [], true);
        $elements = [];
        $rawEls = is_array($raw['elements'] ?? null) ? $raw['elements'] : [];
        $count = 0;
        foreach ($rawEls as $key => $props) {
            if ($count >= 250) {
                break;
            }
            $k = (string)$key;
            if (!is_array($props) || !preg_match('/^[a-zA-Z0-9_\-:]{1,80}$/', $k)) {
                continue;
            }
            $clean = self::sanitizeStyleProps($props, false);
            if (!empty($clean)) {
                $elements[$k] = $clean;
                $count++;
            }
        }
        return [
            'global' => $global,
            'elements' => $elements,
        ];
    }

    /**
     * Render properti gaya elemen menjadi deklarasi inline CSS aman.
     */
    public static function stylePropsToCss(array $props): string {
        $clean = self::sanitizeStyleProps($props, false);
        $parts = [];
        if (isset($clean['fontFamily'])) {
            $parts[] = 'font-family:' . self::ALLOWED_FONTS[$clean['fontFamily']] . ';';
        }
        if (isset($clean['fontSizePt'])) {
            $parts[] = 'font-size:' . rtrim(rtrim(number_format((float)$clean['fontSizePt'], 1, '.', ''), '0'), '.') . 'pt;';
        }
        if (isset($clean['lineHeight'])) {
            $parts[] = 'line-height:' . rtrim(rtrim(number_format((float)$clean['lineHeight'], 2, '.', ''), '0'), '.') . ';';
        }
        if (isset($clean['fontWeight'])) {
            $parts[] = 'font-weight:' . ($clean['fontWeight'] === 'bold' ? '700' : '400') . ';';
        }
        if (isset($clean['fontStyle'])) {
            $parts[] = 'font-style:' . $clean['fontStyle'] . ';';
        }
        if (isset($clean['textDecoration'])) {
            $parts[] = 'text-decoration:' . $clean['textDecoration'] . ';';
        }
        if (isset($clean['textAlign'])) {
            $parts[] = 'text-align:' . $clean['textAlign'] . ';';
            if ($clean['textAlign'] === 'justify') {
                $parts[] = 'text-justify:inter-word;';
            }
        }
        return implode('', $parts);
    }

    /**
     * Render properti gaya global menjadi CSS custom properties pada wrapper dokumen.
     */
    public static function globalStylesToCssVars(array $global): string {
        $clean = self::sanitizeStyleProps($global, true);
        $parts = [];
        if (isset($clean['fontFamily'])) {
            $parts[] = '--sk-font-family:' . self::ALLOWED_FONTS[$clean['fontFamily']] . ';';
        }
        if (isset($clean['fontSizePt'])) {
            $parts[] = '--sk-font-size:' . rtrim(rtrim(number_format((float)$clean['fontSizePt'], 1, '.', ''), '0'), '.') . 'pt;';
        }
        if (isset($clean['lineHeight'])) {
            $parts[] = '--sk-line-height:' . rtrim(rtrim(number_format((float)$clean['lineHeight'], 2, '.', ''), '0'), '.') . ';';
        }
        return implode('', $parts);
    }

    private static function sanitizeStringMap(mixed $raw): array {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        $count = 0;
        foreach ($raw as $key => $val) {
            if ($count >= 250) {
                break;
            }
            $k = (string)$key;
            if (!preg_match('/^[a-zA-Z0-9_\-:]{1,80}$/', $k)) {
                continue;
            }
            if (is_scalar($val) || $val === null) {
                $out[$k] = (string)($val ?? '');
                $count++;
            }
        }
        return $out;
    }

    private static function hydrate($row): ?array {
        if (!$row) {
            return null;
        }
        $row['id_dokumen'] = (int)$row['id_dokumen'];
        $row['id_periode'] = (int)$row['id_periode'];
        $row['versi'] = (int)$row['versi'];
        $row['rev'] = (int)$row['rev'];
        $row['konten'] = json_decode((string)$row['konten_json'], true) ?: [];
        return $row;
    }

    private static function fetchOne(string $where, array $params): ?array {
        $stmt = getDB()->prepare("SELECT * FROM SiagaKhususDokumen WHERE {$where} LIMIT 1");
        $stmt->execute($params);
        return self::hydrate($stmt->fetch(PDO::FETCH_ASSOC));
    }

    public static function getDraft(int $idPeriode, string $tanggal): ?array {
        return self::fetchOne("id_periode = :p AND tanggal = :t AND status = 'DRAF'", [':p' => $idPeriode, ':t' => $tanggal]);
    }

    public static function getLatestTerbit(int $idPeriode, string $tanggal): ?array {
        return self::fetchOne("id_periode = :p AND tanggal = :t AND status = 'TERBIT' ORDER BY versi DESC", [':p' => $idPeriode, ':t' => $tanggal]);
    }

    public static function findByToken(string $token): ?array {
        return self::fetchOne('token = :t', [':t' => $token]);
    }

    public static function listVersions(int $idPeriode, string $tanggal): array {
        $stmt = getDB()->prepare("SELECT id_dokumen, id_periode, tanggal, versi, status, rev, content_hash, token, issued_at, issued_by, updated_at
            FROM SiagaKhususDokumen
            WHERE id_periode = :p AND tanggal = :t AND status IN ('TERBIT', 'DIGANTIKAN')
            ORDER BY versi DESC");
        $stmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Map status publikasi per tanggal untuk indikator di papan monitoring periode.
     * @return array<string, array{terbit_versi: int, token: string}>
     */
    public static function statusMapByPeriode(int $idPeriode): array {
        $stmt = getDB()->prepare("SELECT tanggal, versi, token FROM SiagaKhususDokumen
            WHERE id_periode = :p AND status = 'TERBIT'");
        $stmt->execute([':p' => $idPeriode]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string)$r['tanggal']] = [
                'terbit_versi' => (int)$r['versi'],
                'token' => (string)($r['token'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Simpan suntingan draf secara merge per key dengan optimistic locking (rev).
     * Mengembalikan rev baru, atau null bila terjadi bentrok rev.
     */
    public static function saveDraft(int $idPeriode, string $tanggal, array $patch, int $expectedRev): ?int {
        if (class_exists('SiagaKhususModel')) {
            SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal draf dokumen');
        }
        $db = getDB();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare("SELECT id_dokumen, rev, konten_json FROM SiagaKhususDokumen
                WHERE id_periode = :p AND tanggal = :t AND status = 'DRAF' FOR UPDATE");
            $stmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $current = $row ? (json_decode((string)$row['konten_json'], true) ?: []) : [];
            $sections = is_array($current['sections'] ?? null) ? $current['sections'] : [];
            $siagaMap = is_array($current['siaga_khusus_map'] ?? null) ? $current['siaga_khusus_map'] : [];
            $styles = self::sanitizeStyles(is_array($current['styles'] ?? null) ? $current['styles'] : []);

            if (isset($patch['sections']) && is_array($patch['sections'])) {
                foreach ($patch['sections'] as $key => $val) {
                    if ($val === null) {
                        unset($sections[$key]);
                    } elseif (($key === 'catatan_penutup_map' || $key === 'text_overrides') && is_array($val)) {
                        $sections[$key] = (object)self::sanitizeStringMap($val);
                    } else {
                        $sections[$key] = $val;
                    }
                }
            }
            if (isset($patch['siaga_khusus_map']) && is_array($patch['siaga_khusus_map'])) {
                foreach ($patch['siaga_khusus_map'] as $opId => $val) {
                    $clean = strtoupper(trim((string)$val));
                    $siagaMap[(string)(int)$opId] = ($clean === 'YA') ? 'YA' : 'TDK';
                }
            }
            if (array_key_exists('styles', $patch) && is_array($patch['styles'])) {
                $styles = self::sanitizeStyles($patch['styles']);
            }

            $payload = [
                'sections' => (object)$sections,
                'siaga_khusus_map' => (object)$siagaMap,
                'styles' => [
                    'global' => (object)$styles['global'],
                    'elements' => (object)$styles['elements'],
                ],
            ];
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            if (!$row) {
                if ($expectedRev !== 0) {
                    $newRev = null;
                } else {
                    $db->prepare("INSERT INTO SiagaKhususDokumen (id_periode, tanggal, versi, status, rev, konten_json)
                        VALUES (:p, :t, 0, 'DRAF', 1, :k)")->execute([':p' => $idPeriode, ':t' => $tanggal, ':k' => $json]);
                    $newRev = 1;
                }
            } else {
                $upd = $db->prepare('UPDATE SiagaKhususDokumen SET rev = rev + 1, konten_json = :k WHERE id_dokumen = :id AND rev = :rev');
                $upd->execute([':k' => $json, ':id' => (int)$row['id_dokumen'], ':rev' => $expectedRev]);
                $newRev = $upd->rowCount() === 1 ? $expectedRev + 1 : null;
            }

            if ($ownTx) {
                $db->commit();
            }
            return $newRev;
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof PDOException && in_array($e->errorInfo[1] ?? 0, [1062, 1213], true)) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Hapus dokumen terbit/digantikan secara transaksional.
     * Bila versi aktif TERBIT dihapus, versi DIGANTIKAN tertinggi (jika ada) dipromosikan kembali ke TERBIT.
     * Berkas salinan beku di uploads/siaga_khusus_dokumen/ hanya dihapus setelah commit dan jika tidak dipakai versi lain.
     */
    public static function deletePublishedVersion(int $idDokumen): ?array {
        if ($idDokumen <= 0) {
            return null;
        }
        $db = getDB();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        $filesToDelete = [];
        try {
            $stmt = $db->prepare("SELECT id_dokumen, id_periode, tanggal, versi, status, token, konten_json
                FROM SiagaKhususDokumen
                WHERE id_dokumen = :id AND status IN ('TERBIT', 'DIGANTIKAN')
                FOR UPDATE");
            $stmt->execute([':id' => $idDokumen]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                if ($ownTx) {
                    $db->rollBack();
                }
                return null;
            }

            $idPeriode = (int)$row['id_periode'];
            $tanggal = (string)$row['tanggal'];
            $status = (string)$row['status'];
            $konten = json_decode((string)$row['konten_json'], true) ?: [];

            $candidateFiles = [];
            foreach ((array)($konten['bagian_d'] ?? []) as $dk) {
                if (!is_array($dk)) {
                    continue;
                }
                $clean = ltrim(str_replace('\\', '/', (string)($dk['path'] ?? '')), '/');
                if ($clean !== '' && str_starts_with($clean, 'uploads/siaga_khusus_dokumen/') && !str_contains($clean, '..')) {
                    $candidateFiles[$clean] = true;
                }
            }

            $db->prepare('DELETE FROM SiagaKhususDokumen WHERE id_dokumen = :id')->execute([':id' => $idDokumen]);

            $promotedVersi = null;
            if ($status === 'TERBIT') {
                $prevStmt = $db->prepare("SELECT id_dokumen, versi
                    FROM SiagaKhususDokumen
                    WHERE id_periode = :p AND tanggal = :t AND status = 'DIGANTIKAN'
                    ORDER BY versi DESC
                    LIMIT 1
                    FOR UPDATE");
                $prevStmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
                $prev = $prevStmt->fetch(PDO::FETCH_ASSOC);
                if ($prev) {
                    $db->prepare("UPDATE SiagaKhususDokumen SET status = 'TERBIT' WHERE id_dokumen = :prevId")
                        ->execute([':prevId' => (int)$prev['id_dokumen']]);
                    $promotedVersi = (int)$prev['versi'];
                }
            }

            if (!empty($candidateFiles)) {
                $stillUsed = [];
                $remStmt = $db->prepare("SELECT konten_json
                    FROM SiagaKhususDokumen
                    WHERE id_periode = :p AND tanggal = :t AND status IN ('TERBIT', 'DIGANTIKAN')");
                $remStmt->execute([':p' => $idPeriode, ':t' => $tanggal]);
                foreach ($remStmt->fetchAll(PDO::FETCH_COLUMN) as $remJson) {
                    $rk = json_decode((string)$remJson, true) ?: [];
                    foreach ((array)($rk['bagian_d'] ?? []) as $dk) {
                        if (!is_array($dk)) {
                            continue;
                        }
                        $clean = ltrim(str_replace('\\', '/', (string)($dk['path'] ?? '')), '/');
                        if ($clean !== '') {
                            $stillUsed[$clean] = true;
                        }
                    }
                }
                foreach (array_keys($candidateFiles) as $rel) {
                    if (!isset($stillUsed[$rel])) {
                        $filesToDelete[] = $rel;
                    }
                }
            }

            if ($ownTx) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if (!empty($filesToDelete)) {
            self::deleteFiles($filesToDelete);
        }

        return [
            'id_dokumen' => (int)$row['id_dokumen'],
            'id_periode' => (int)$row['id_periode'],
            'tanggal' => (string)$row['tanggal'],
            'versi' => (int)$row['versi'],
            'status' => (string)$row['status'],
            'token' => (string)($row['token'] ?? ''),
            'promoted_versi' => $promotedVersi,
            'deleted_files' => count($filesToDelete),
        ];
    }

    /**
     * Hapus daftar berkas salinan beku secara aman di dalam uploads/siaga_khusus_dokumen/.
     */
    public static function deleteFiles(array $relPaths): void {
        $baseDir = realpath(ROOT_DIR . '/uploads/siaga_khusus_dokumen');
        if ($baseDir === false) {
            return;
        }
        foreach ($relPaths as $rel) {
            $clean = ltrim(str_replace('\\', '/', (string)$rel), '/');
            $allowed = false;
            foreach (self::SAFE_PREFIXES as $prefix) {
                if (str_starts_with($clean, 'uploads/siaga_khusus_dokumen/')) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed || str_contains($clean, '..')) {
                continue;
            }
            $abs = realpath(ROOT_DIR . '/' . $clean);
            if ($abs !== false && str_starts_with($abs, $baseDir . DIRECTORY_SEPARATOR) && is_file($abs)) {
                @unlink($abs);
            }
        }
    }
}
