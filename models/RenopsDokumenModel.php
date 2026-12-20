<?php
/**
 * QR-SAR - Renops Dokumen Model
 * Dokumen Rencana Operasi SAR berversi: satu DRAF (versi 0, hanya suntingan) dan
 * versi TERBIT/DIGANTIKAN (salinan beku + token QR). Penerbitan ada di service terpisah.
 */

declare(strict_types=1);

class RenopsDokumenModel {
    private const SAFE_PREFIXES = ['uploads/renops_dokumen/', 'uploads/renops_foto/'];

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
            $pt = round(max(7.0, min(20.0, (float)$raw['fontSizePt'])), 1);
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
     * Render properti gaya global menjadi CSS custom properties pada wrapper dokumen.
     */
    public static function globalStylesToCssVars(array $global): string {
        $clean = self::sanitizeStyleProps($global, true);
        $parts = [];
        if (isset($clean['fontFamily'])) {
            $parts[] = '--renops-font-family:' . self::ALLOWED_FONTS[$clean['fontFamily']] . ';';
        }
        if (isset($clean['fontSizePt'])) {
            $parts[] = '--renops-font-size:' . rtrim(rtrim(number_format((float)$clean['fontSizePt'], 1, '.', ''), '0'), '.') . 'pt;';
        }
        if (isset($clean['lineHeight'])) {
            $parts[] = '--renops-line-height:' . rtrim(rtrim(number_format((float)$clean['lineHeight'], 2, '.', ''), '0'), '.') . ';';
        }
        return implode('', $parts);
    }

    /**
     * Render properti gaya elemen menjadi CSS custom properties + data-s-* markers agar bisa
     * menimpa gaya dasar .page-sheet.renops-smeac dan fallback html2pdf tanpa merusak properti lain.
     *
     * @return array{style: string, attrs: array<string, string>}
     */
    public static function stylePropsToCssVars(array $props): array {
        $clean = self::sanitizeStyleProps($props, false);
        $styleParts = [];
        $attrs = [];
        if (isset($clean['fontFamily'])) {
            $styleParts[] = '--el-ff:' . self::ALLOWED_FONTS[$clean['fontFamily']] . ';';
            $attrs['data-s-ff'] = '1';
        }
        if (isset($clean['fontSizePt'])) {
            $styleParts[] = '--el-fs:' . rtrim(rtrim(number_format((float)$clean['fontSizePt'], 1, '.', ''), '0'), '.') . 'pt;';
            $attrs['data-s-fs'] = '1';
        }
        if (isset($clean['lineHeight'])) {
            $styleParts[] = '--el-lh:' . rtrim(rtrim(number_format((float)$clean['lineHeight'], 2, '.', ''), '0'), '.') . ';';
            $attrs['data-s-lh'] = '1';
        }
        if (isset($clean['fontWeight'])) {
            $styleParts[] = '--el-fw:' . ($clean['fontWeight'] === 'bold' ? '700' : '400') . ';';
            $attrs['data-s-fw'] = '1';
        }
        if (isset($clean['fontStyle'])) {
            $styleParts[] = '--el-fst:' . $clean['fontStyle'] . ';';
            $attrs['data-s-fst'] = '1';
        }
        if (isset($clean['textDecoration'])) {
            $styleParts[] = '--el-td:' . $clean['textDecoration'] . ';';
            $attrs['data-s-td'] = '1';
        }
        if (isset($clean['textAlign'])) {
            $styleParts[] = '--el-ta:' . $clean['textAlign'] . ';';
            $attrs['data-s-ta'] = $clean['textAlign'];
            if ($clean['textAlign'] === 'justify') {
                $styleParts[] = 'text-justify:inter-word;';
            }
        }
        return [
            'style' => implode('', $styleParts),
            'attrs' => $attrs,
        ];
    }

    private static function hydrate($row): ?array {
        if (!$row) {
            return null;
        }
        $row['konten'] = json_decode((string)$row['konten_json'], true) ?: [];
        $row['rev'] = (int)$row['rev'];
        return $row;
    }

    private static function fetchOne(string $where, array $params): ?array {
        $stmt = getDB()->prepare("SELECT * FROM RenopsDokumen WHERE {$where} LIMIT 1");
        $stmt->execute($params);
        return self::hydrate($stmt->fetch(PDO::FETCH_ASSOC));
    }

    public static function getDraft(int $idRenops): ?array {
        return self::fetchOne("id_renops = :r AND status = 'DRAF'", [':r' => $idRenops]);
    }

    public static function getLatestTerbit(int $idRenops): ?array {
        return self::fetchOne("id_renops = :r AND status = 'TERBIT' ORDER BY versi DESC", [':r' => $idRenops]);
    }

    public static function findByToken(string $token): ?array {
        return self::fetchOne("token = :t", [':t' => $token]);
    }

    /** @return array<int, array{terbit_versi: ?int}> */
    public static function statusByOperasi(int $idOperasi): array {
        try {
            $stmt = getDB()->prepare("SELECT id_renops, MAX(versi) AS v FROM RenopsDokumen
                WHERE id_operasi = :o AND status = 'TERBIT' GROUP BY id_renops");
            $stmt->execute([':o' => $idOperasi]);
        } catch (PDOException $e) {
            if (self::tabelBelumAda($e)) {
                return [];
            }
            throw $e;
        }
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['id_renops']] = ['terbit_versi' => (int)$r['v']];
        }
        return $out;
    }

    /**
     * Simpan suntingan draf (digabung per kunci; nilai null = hapus suntingan kunci).
     * Mengembalikan rev baru, atau null bila rev usang (bentrok).
     */
    public static function saveDraft(int $idRenops, int $idOperasi, array $sections, int $expectedRev, ?array $styles = null): ?int {
        $db = getDB();
        $ownTx = !$db->inTransaction();
        if ($ownTx) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare("SELECT id_dokumen, rev, konten_json FROM RenopsDokumen
                WHERE id_renops = :r AND status = 'DRAF' FOR UPDATE");
            $stmt->execute([':r' => $idRenops]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $existingKonten = $row ? (json_decode((string)$row['konten_json'], true) ?: []) : [];
            $current = is_array($existingKonten['sections'] ?? null) ? $existingKonten['sections'] : [];
            foreach ($sections as $key => $val) {
                if ($val === null) {
                    unset($current[$key]);
                } else {
                    $current[$key] = $val;
                }
            }
            $payload = ['sections' => (object)$current];
            $nextStyles = $styles !== null
                ? self::sanitizeStyles($styles)
                : (is_array($existingKonten['styles'] ?? null) ? self::sanitizeStyles($existingKonten['styles']) : ['global' => [], 'elements' => []]);
            if (!empty($nextStyles['global']) || !empty($nextStyles['elements'])) {
                $payload['styles'] = [
                    'global' => (object)$nextStyles['global'],
                    'elements' => (object)$nextStyles['elements'],
                ];
            }
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            if (!$row) {
                if ($expectedRev !== 0) {
                    $newRev = null;
                } else {
                    $db->prepare("INSERT INTO RenopsDokumen (id_renops, id_operasi, versi, status, rev, konten_json)
                        VALUES (:r, :o, 0, 'DRAF', 1, :k)")->execute([':r' => $idRenops, ':o' => $idOperasi, ':k' => $json]);
                    $newRev = 1;
                }
            } else {
                $upd = $db->prepare("UPDATE RenopsDokumen SET rev = rev + 1, konten_json = :k
                    WHERE id_dokumen = :id AND rev = :rev");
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
            // Insert pertama bentrok dengan draf lain (uq_renopsdok_draf) atau deadlock (1213, transaksi sudah
            // di-rollback server; hanya bila transaksi milik sendiri) = konflik, bukan error.
            $code = $e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0;
            if ($code === 1062 || ($code === 1213 && $ownTx)) {
                return null;
            }
            throw $e;
        }
    }

    /** @return list<string> */
    public static function collectFilePaths(int $idRenops): array {
        $db = getDB();
        $paths = [];
        try {
            $stmt = $db->prepare("SELECT konten_json FROM RenopsDokumen WHERE id_renops = :r AND status IN ('TERBIT','DIGANTIKAN')");
            $stmt->execute([':r' => $idRenops]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
                $k = json_decode((string)$json, true) ?: [];
                $paths[] = $k['peta']['path'] ?? null;
                $paths[] = $k['peta_rencana']['path'] ?? null;
                foreach ($k['foto'] ?? [] as $f) {
                    $paths[] = $f['path'] ?? null;
                }
            }
            $stmt = $db->prepare("SELECT path FROM RenopsFoto WHERE id_renops = :r");
            $stmt->execute([':r' => $idRenops]);
            $paths = array_merge($paths, $stmt->fetchAll(PDO::FETCH_COLUMN));
        } catch (PDOException $e) {
            if (!self::tabelBelumAda($e)) {
                throw $e;
            }
        }
        return array_values(array_unique(array_filter($paths, fn($p) => is_string($p) && $p !== '')));
    }

    /**
     * Tabel RenopsDokumen/RenopsFoto belum dibuat (migrasi 2026_11_06 belum dijalankan) = belum ada dokumen/foto.
     * Hanya untuk jalur baca status & daftar berkas; editor/terbit tetap melempar agar migrasi yang terlewat terlihat.
     */
    private static function tabelBelumAda(PDOException $e): bool {
        return $e->getCode() === '42S02';
    }

    /** @return list<string> */
    public static function collectFilePathsForOperasi(int $idOperasi): array {
        $stmt = getDB()->prepare("SELECT id_renops FROM Renops WHERE id_operasi = :o");
        $stmt->execute([':o' => $idOperasi]);
        $paths = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $idRenops) {
            $paths = array_merge($paths, self::collectFilePaths((int)$idRenops));
        }
        return array_values(array_unique($paths));
    }

    /** Hapus berkas di disk; panggil hanya setelah penghapusan DB ter-commit. */
    public static function deleteFiles(array $paths): void {
        foreach ($paths as $p) {
            if (!is_string($p) || str_contains($p, '..')) {
                continue;
            }
            foreach (self::SAFE_PREFIXES as $prefix) {
                if (str_starts_with($p, $prefix)) {
                    $abs = ROOT_DIR . '/' . $p;
                    if (is_file($abs)) {
                        @unlink($abs);
                    }
                    break;
                }
            }
        }
    }
}
