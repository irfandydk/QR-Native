<?php
/**
 * QR-SAR - Model Modul Siaga SAR Khusus
 * KPP Kelas A Kendari - Basarnas
 *
 * Mengelola Periode Siaga (Nataru/Lebaran/Event), Konfigurasi Posko (I-VII & grup PDF),
 * Laporan Shift Harian (multi-shift), unggahan kolase, serta referensi Studio Dokumentasi.
 */

declare(strict_types=1);

class SiagaKhususModel {
    public const UPLOAD_REL_DIR = 'uploads/siaga_khusus';
    public const ALLOWED_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];
    public const MAX_IMAGE_BYTES = 15728640; // 15 MB
    public const VALID_UPDATE_MODES = ['bandara', 'pelabuhan', 'terminal', 'wisata'];
    public const WISATA_KEPADATAN_LEVELS = ['Sepi', 'Normal', 'Ramai', 'Padat'];

    private static bool $schemaChecked = false;

    public static function normalizeWisataKepadatan(string $raw): string {
        $trim = trim($raw);
        foreach (self::WISATA_KEPADATAN_LEVELS as $lvl) {
            if (strcasecmp($trim, $lvl) === 0) {
                return $lvl;
            }
        }
        if (preg_match('/\b(?:padat|membludak|penuh|sangat\s+ramai|crowded)\b/iu', $trim)) {
            return 'Padat';
        }
        if (preg_match('/\b(?:ramai|meningkat|cukup\s+ramai|banyak)\b/iu', $trim)) {
            return 'Ramai';
        }
        if (preg_match('/\b(?:sepi|lengang|sedikit|minim|kosong)\b/iu', $trim)) {
            return 'Sepi';
        }
        return 'Normal';
    }

    public static function isGenericShiftLabel(string $label): bool {
        $trim = trim($label);
        return $trim === '' || (bool)preg_match('/^shift(?:\s*\d+)?$/iu', $trim);
    }

    public static function resolveReguLabel(array $lap): string {
        $regu = trim((string)($lap['personil_regu'] ?? ''));
        if ($regu !== '') {
            return $regu;
        }
        $shiftLabel = trim((string)($lap['shift_label'] ?? ''));
        if (!self::isGenericShiftLabel($shiftLabel)) {
            return $shiftLabel;
        }
        $tempat = trim((string)($lap['tempat'] ?? ''));
        if ($tempat !== '') {
            return $tempat;
        }
        return 'Regu Siaga';
    }

    public static function updateModeLabel(string $mode): string {
        return match (strtolower(trim($mode))) {
            'bandara' => 'Bandara',
            'pelabuhan' => 'Pelabuhan',
            'terminal' => 'Terminal',
            'wisata' => 'Objek Wisata / Pantai Wisata',
            default => 'Pelabuhan',
        };
    }

    public static function updateModeBadgeLabel(string $mode): string {
        return match (strtolower(trim($mode))) {
            'bandara' => 'BANDARA',
            'pelabuhan' => 'PELABUHAN',
            'terminal' => 'TERMINAL',
            'wisata' => 'OBJ. WISATA',
            default => 'PELABUHAN',
        };
    }

    public static function todayDate(?string $nowDate = null): string {
        if ($nowDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}\z/', $nowDate)) {
            return $nowDate;
        }
        return date('Y-m-d');
    }

    public static function isPastDate(string $tanggal, ?string $today = null): bool {
        $tgl = trim($tanggal);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}\z/', $tgl)) {
            return false;
        }
        return $tgl < self::todayDate($today);
    }

    public static function canModifyDate(string $tanggal, ?bool $isAdmin = null, ?string $today = null): bool {
        $admin = $isAdmin ?? (class_exists('AuthHelper') && AuthHelper::isAdmin());
        if ($admin) {
            return true;
        }
        return !self::isPastDate($tanggal, $today);
    }

    public static function canDeletePublishedDocument(?bool $isAdmin = null): bool {
        return $isAdmin ?? (class_exists('AuthHelper') && AuthHelper::isAdmin());
    }

    public static function ensureSchemaUpdated(bool $force = false): void {
        if (!$force) {
            return;
        }
        if (self::$schemaChecked) {
            return;
        }
        $db = getDB();
        if ($db->inTransaction()) {
            return;
        }

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususPeriode` (
            `id_periode` INT AUTO_INCREMENT PRIMARY KEY,
            `nama_periode` VARCHAR(191) NOT NULL,
            `judul_dokumen` VARCHAR(255) NOT NULL,
            `tanggal_mulai` DATE NOT NULL,
            `tanggal_selesai` DATE NOT NULL,
            `tanggal_puncak` DATE NULL DEFAULT NULL,
            `dasar_kegiatan_json` TEXT NULL,
            `pejabat_nama` VARCHAR(191) NOT NULL DEFAULT '',
            `pejabat_pangkat` VARCHAR(191) NOT NULL DEFAULT '',
            `pejabat_jabatan` VARCHAR(255) NOT NULL DEFAULT '',
            `footer_json` TEXT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_by` VARCHAR(64) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_skp_active` (`is_active`, `tanggal_mulai`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususPosko` (
            `id_posko` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `id_unit` INT NULL DEFAULT NULL,
            `urutan_wa` INT NOT NULL DEFAULT 1,
            `nama_unit_wa` VARCHAR(191) NOT NULL,
            `sub_posko_wa` VARCHAR(191) NOT NULL DEFAULT '',
            `grup_pdf_no` INT NOT NULL DEFAULT 1,
            `grup_pdf_nama` VARCHAR(191) NOT NULL,
            `label_personil_pdf` VARCHAR(191) NOT NULL DEFAULT '',
            `lokasi_default` VARCHAR(255) NOT NULL DEFAULT '',
            `tipe_update` VARCHAR(30) NOT NULL DEFAULT 'pelabuhan',
            `patroli_default` VARCHAR(255) NOT NULL DEFAULT '',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            KEY `idx_skposko_periode` (`id_periode`, `urutan_wa`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususLaporan` (
            `id_laporan` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `id_posko` INT NOT NULL,
            `tanggal` DATE NOT NULL,
            `shift_ke` INT NOT NULL DEFAULT 1,
            `shift_label` VARCHAR(100) NOT NULL DEFAULT 'Shift 1',
            `waktu_mulai` VARCHAR(20) NOT NULL DEFAULT '08.00',
            `waktu_selesai` VARCHAR(20) NOT NULL DEFAULT '16.00',
            `tempat` VARCHAR(255) NOT NULL DEFAULT '',
            `patroli_keterangan` TEXT NULL,
            `renops_status` VARCHAR(50) NOT NULL DEFAULT 'Sesuai',
            `timeline_json` LONGTEXT NULL,
            `potensi_json` LONGTEXT NULL,
            `personil_regu` VARCHAR(191) NOT NULL DEFAULT '',
            `personil_sub_unit_json` TEXT NULL,
            `personil_nama_json` TEXT NULL,
            `update_mode` VARCHAR(30) NOT NULL DEFAULT 'pelabuhan',
            `update_json` LONGTEXT NULL,
            `alut_json` LONGTEXT NULL,
            `cuaca` VARCHAR(100) NOT NULL DEFAULT 'Cerah',
            `hasil_kegiatan` TEXT NULL,
            `kondisi_kesehatan` VARCHAR(255) NOT NULL DEFAULT 'Personil PAM dalam keadaan baik dan sehat.',
            `dokumentasi_json` LONGTEXT NULL,
            `raw_wa_import` LONGTEXT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'TERKIRIM',
            `created_by` VARCHAR(64) NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY `idx_sklap_periode_tgl` (`id_periode`, `tanggal`),
            KEY `idx_sklap_posko_tgl` (`id_posko`, `tanggal`, `shift_ke`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususDokumen` (
            `id_dokumen` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `tanggal` DATE NOT NULL,
            `versi` INT NOT NULL DEFAULT 0,
            `status` VARCHAR(12) NOT NULL DEFAULT 'DRAF',
            `rev` INT NOT NULL DEFAULT 0,
            `konten_json` LONGTEXT NOT NULL,
            `content_hash` VARCHAR(64) NULL DEFAULT NULL,
            `token` VARCHAR(16) NULL DEFAULT NULL,
            `issued_at` DATETIME NULL DEFAULT NULL,
            `issued_by` VARCHAR(64) NULL DEFAULT NULL,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `draf_lock` TINYINT(1) GENERATED ALWAYS AS (IF(`status` = 'DRAF', 1, NULL)) STORED,
            `terbit_lock` TINYINT(1) GENERATED ALWAYS AS (IF(`status` = 'TERBIT', 1, NULL)) STORED,
            UNIQUE KEY `uq_skdok_token` (`token`),
            UNIQUE KEY `uq_skdok_draf` (`id_periode`, `tanggal`, `draf_lock`),
            UNIQUE KEY `uq_skdok_terbit` (`id_periode`, `tanggal`, `terbit_lock`),
            KEY `idx_skdok_lookup` (`id_periode`, `tanggal`, `status`, `versi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususRegu` (
            `id_regu` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `id_posko` INT NULL DEFAULT NULL,
            `grup_hadir_no` INT NOT NULL DEFAULT 1,
            `grup_hadir_nama` VARCHAR(191) NOT NULL,
            `sub_satuan` VARCHAR(100) NOT NULL DEFAULT '',
            `nama_regu` VARCHAR(64) NOT NULL,
            `anggota_json` LONGTEXT NULL,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            KEY `idx_skr_periode` (`id_periode`, `grup_hadir_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususJadwal` (
            `id_jadwal` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `id_regu` INT NOT NULL,
            `tanggal` DATE NOT NULL,
            `kode_tugas` VARCHAR(32) NOT NULL DEFAULT 'SK',
            `lokasi_tugas` VARCHAR(191) NOT NULL DEFAULT '',
            UNIQUE KEY `uq_skj_regu_tgl` (`id_periode`, `id_regu`, `tanggal`),
            KEY `idx_skj_tgl` (`id_periode`, `tanggal`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `SiagaKhususKehadiran` (
            `id_kehadiran` INT AUTO_INCREMENT PRIMARY KEY,
            `id_periode` INT NOT NULL,
            `tanggal` DATE NOT NULL,
            `id_regu` INT NULL DEFAULT NULL,
            `grup_hadir_no` INT NOT NULL,
            `nama_personil` VARCHAR(191) NOT NULL,
            `status` VARCHAR(24) NOT NULL DEFAULT 'HADIR',
            `keterangan` VARCHAR(191) NOT NULL DEFAULT '',
            `is_included` TINYINT(1) NOT NULL DEFAULT 1,
            `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `uq_skh_unique` (`id_periode`, `tanggal`, `grup_hadir_no`, `nama_personil`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        self::$schemaChecked = true;
    }

    public static function defaultDasarKegiatan(): array {
        return [
            'Surat Dir Kesiapsiagaan Nomor : B/6915/KSG.02.01/XII/BSN-2026 Tentang Direktif Siaga SAR Khusus Nataru 2026/2027;',
            'Surat Perintah Kepala Kantor Pencarian dan Pertolongan Kelas A Kendari Nomor SPRIN-408/KSG.02.01/XII/SARKDI-2026 Tentang Petugas Siaga SAR Khusus Natal 2026 Dan Tahun Baru 2027;',
        ];
    }

    public static function defaultFooter(): array {
        $s = class_exists('SettingsModel') ? SettingsModel::getSettings() : [];
        return [
            'alamat' => (string)($s['alamat'] ?? 'Jl. Kapt. Piere Tendean No. 91 Baruga, Kota Kendari, Sultra 93116'),
            'telp' => (string)($s['no_telp'] ?? '(0401) 3196557'),
            'fax' => '(0401) 3196558',
            'wa' => (string)($s['no_wa'] ?? '+62811-4034-115'),
            'emergency' => '115',
            'website' => 'www.kendari.basarnas.go.id',
            'email' => (string)($s['email'] ?? 'Sar304kendari@gmail.com'),
            'medsos' => '@basarnaskendari',
        ];
    }

    public static function hydratePeriode(?array $row): ?array {
        if (!$row) {
            return null;
        }
        $row['id_periode'] = (int)$row['id_periode'];
        $row['is_active'] = (int)($row['is_active'] ?? 1);
        $dasar = json_decode((string)($row['dasar_kegiatan_json'] ?? '[]'), true);
        $row['dasar_kegiatan'] = is_array($dasar) ? array_values(array_filter(array_map('strval', $dasar))) : self::defaultDasarKegiatan();
        $footer = json_decode((string)($row['footer_json'] ?? '{}'), true);
        $row['footer'] = is_array($footer) ? array_merge(self::defaultFooter(), $footer) : self::defaultFooter();
        return $row;
    }

    public static function getPeriodes(): array {
        $rows = getDB()->query('SELECT * FROM SiagaKhususPeriode ORDER BY is_active DESC, tanggal_mulai DESC, id_periode DESC')->fetchAll(PDO::FETCH_ASSOC);
        return array_values(array_filter(array_map([self::class, 'hydratePeriode'], $rows)));
    }

    public static function getPeriodeById(int $idPeriode): ?array {
        if ($idPeriode <= 0) {
            return null;
        }
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususPeriode WHERE id_periode = ? LIMIT 1');
        $stmt->execute([$idPeriode]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydratePeriode($row) : null;
    }

    /**
     * Cek apakah tanggal YYYY-MM-DD berada dalam rentang [tanggal_mulai, tanggal_selesai] periode.
     */
    public static function isDateInPeriode(array $periode, string $tanggal): bool {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}\z/', $tanggal)) {
            return false;
        }
        $start = trim((string)($periode['tanggal_mulai'] ?? ''));
        $end = trim((string)($periode['tanggal_selesai'] ?? ''));
        if ($start === '' || $end === '') {
            return true;
        }
        return $tanggal >= $start && $tanggal <= $end;
    }

    /**
     * Batasi (clamp) tanggal ke rentang [tanggal_mulai, tanggal_selesai] periode.
     */
    public static function clampDateToPeriode(array $periode, string $tanggal): string {
        $start = trim((string)($periode['tanggal_mulai'] ?? ''));
        $end = trim((string)($periode['tanggal_selesai'] ?? ''));
        if ($start === '' || $end === '') {
            return $tanggal;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}\z/', $tanggal) || $tanggal < $start) {
            return $start;
        }
        if ($tanggal > $end) {
            return $end;
        }
        return $tanggal;
    }

    /**
     * Validasi ketat format tanggal & pastikan berada dalam rentang periode aktif.
     */
    public static function assertDateWithinPeriode(int $idPeriode, string $tanggal, string $context = 'Tanggal laporan'): array {
        $tanggal = self::validDate($tanggal, $context);
        $periode = self::getPeriodeById($idPeriode);
        if (!$periode) {
            throw new InvalidArgumentException('Periode Siaga SAR Khusus tidak ditemukan.');
        }
        $start = (string)($periode['tanggal_mulai'] ?? '');
        $end = (string)($periode['tanggal_selesai'] ?? '');
        if (!self::isDateInPeriode($periode, $tanggal)) {
            throw new InvalidArgumentException("{$context} ({$tanggal}) di luar rentang periode {$periode['nama_periode']} ({$start} s.d. {$end}).");
        }
        return $periode;
    }

    public static function savePeriode(array $data, ?string $userId = null): int {
        $db = getDB();
        $id = (int)($data['id_periode'] ?? 0);
        $nama = trim((string)($data['nama_periode'] ?? ''));
        if ($nama === '') {
            throw new InvalidArgumentException('Nama periode Siaga SAR Khusus wajib diisi.');
        }
        $judulDok = trim((string)($data['judul_dokumen'] ?? ''));
        if ($judulDok === '') {
            $judulDok = mb_strtoupper($nama);
        }
        $tglMulai = self::validDate((string)($data['tanggal_mulai'] ?? date('Y-m-d')), 'Tanggal mulai');
        $tglSelesai = self::validDate((string)($data['tanggal_selesai'] ?? $tglMulai), 'Tanggal selesai');
        if ($tglSelesai < $tglMulai) {
            throw new InvalidArgumentException('Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        }
        $rawPuncak = trim((string)($data['tanggal_puncak'] ?? ''));
        $tglPuncak = $rawPuncak !== '' ? self::validDate($rawPuncak, 'Tanggal puncak (H)') : null;
        if ($tglPuncak !== null && ($tglPuncak < $tglMulai || $tglPuncak > $tglSelesai)) {
            throw new InvalidArgumentException("Tanggal puncak / Hari H ({$tglPuncak}) harus berada dalam rentang periode ({$tglMulai} s.d. {$tglSelesai}).");
        }

        $dasarArr = $data['dasar_kegiatan'] ?? self::defaultDasarKegiatan();
        if (is_string($dasarArr)) {
            $dasarArr = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $dasarArr) ?: [])));
        }
        $dasarJson = json_encode(array_values(array_filter(array_map('strval', (array)$dasarArr))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $footerIn = is_array($data['footer'] ?? null) ? $data['footer'] : [];
        $footerJson = json_encode(array_merge(self::defaultFooter(), $footerIn), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $pejNama = trim((string)($data['pejabat_nama'] ?? ''));
        $pejPangkat = trim((string)($data['pejabat_pangkat'] ?? ''));
        $pejJabatan = trim((string)($data['pejabat_jabatan'] ?? ''));
        if ($pejNama === '' && class_exists('PejabatModel')) {
            $pej = PejabatModel::getDefaultSmc();
            if ($pej) {
                $pejNama = (string)($pej['nama'] ?? '');
                $pejPangkat = (string)($pej['pangkat'] ?? '');
                $pejJabatan = (string)($pej['jabatan'] ?? '');
            }
        }
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        if ($id > 0) {
            $stmt = $db->prepare('UPDATE SiagaKhususPeriode SET
                nama_periode = ?, judul_dokumen = ?, tanggal_mulai = ?, tanggal_selesai = ?, tanggal_puncak = ?,
                dasar_kegiatan_json = ?, pejabat_nama = ?, pejabat_pangkat = ?, pejabat_jabatan = ?, footer_json = ?, is_active = ?
                WHERE id_periode = ?');
            $stmt->execute([$nama, $judulDok, $tglMulai, $tglSelesai, $tglPuncak, $dasarJson, $pejNama, $pejPangkat, $pejJabatan, $footerJson, $isActive, $id]);
            return $id;
        }

        $stmt = $db->prepare('INSERT INTO SiagaKhususPeriode
            (nama_periode, judul_dokumen, tanggal_mulai, tanggal_selesai, tanggal_puncak, dasar_kegiatan_json, pejabat_nama, pejabat_pangkat, pejabat_jabatan, footer_json, is_active, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$nama, $judulDok, $tglMulai, $tglSelesai, $tglPuncak, $dasarJson, $pejNama, $pejPangkat, $pejJabatan, $footerJson, $isActive, $userId]);
        $newId = (int)$db->lastInsertId();

        if (!empty($data['seed_default_poskos'] ?? true)) {
            self::seedDefaultPoskos($newId);
        }
        return $newId;
    }

    public static function seedDefaultPoskos(int $idPeriode): void {
        $db = getDB();
        $chk = $db->prepare('SELECT COUNT(*) FROM SiagaKhususPosko WHERE id_periode = ?');
        $chk->execute([$idPeriode]);
        if ((int)$chk->fetchColumn() > 0) {
            return;
        }

        $units = $db->query('SELECT id_unit, nama_unit FROM SarUnit')->fetchAll(PDO::FETCH_ASSOC);
        $findUnitId = static function (string $keyword) use ($units): ?int {
            foreach ($units as $u) {
                if (stripos((string)$u['nama_unit'], $keyword) !== false) {
                    return (int)$u['id_unit'];
                }
            }
            return null;
        };

        $defaults = [
            [
                'urutan_wa' => 1,
                'id_unit' => $findUnitId('Kansar'),
                'nama_unit_wa' => 'KANTOR PENCARIAN DAN PERTOLONGAN KENDARI',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 1,
                'grup_pdf_nama' => 'Kantor Pencarian dan Pertolongan Kendari',
                'label_personil_pdf' => 'KPP Kendari',
                'lokasi_default' => 'Bandara Halu Oleo Kendari',
                'tipe_update' => 'bandara',
                'patroli_default' => 'Patroli Ke Bandara Haluoleo Kendari',
            ],
            [
                'urutan_wa' => 2,
                'id_unit' => $findUnitId('Kolaka'),
                'nama_unit_wa' => 'POS SAR KOLAKA & RESCUE BOAT 307',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 2,
                'grup_pdf_nama' => 'Pos SAR Kolaka',
                'label_personil_pdf' => 'Pos SAR Kolaka',
                'lokasi_default' => 'Pelabuhan Fery ASDP Kolaka',
                'tipe_update' => 'pelabuhan',
                'patroli_default' => 'Patroli Ke Pelabuhan Fery Kab. Kolaka',
            ],
            [
                'urutan_wa' => 3,
                'id_unit' => $findUnitId('Baubau'),
                'nama_unit_wa' => 'POS SAR BAU-BAU',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 3,
                'grup_pdf_nama' => 'Pos SAR Bau-Bau',
                'label_personil_pdf' => 'Pos SAR Bau Bau',
                'lokasi_default' => 'Pelabuhan Murhum Baubau',
                'tipe_update' => 'pelabuhan',
                'patroli_default' => 'Patroli Ke Pelabuhan Murhum Baubau',
            ],
            [
                'urutan_wa' => 4,
                'id_unit' => $findUnitId('Konawe Utara'),
                'nama_unit_wa' => 'POS SAR KONAWE UTARA',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 4,
                'grup_pdf_nama' => 'Pos SAR Konawe Utara',
                'label_personil_pdf' => 'Pos SAR Konawe Utara',
                'lokasi_default' => 'Terminal Lahimbua Kec. Andowia Kab. Konawe Utara',
                'tipe_update' => 'terminal',
                'patroli_default' => 'Patroli Ke Terminal Lahimbua',
            ],
            [
                'urutan_wa' => 5,
                'id_unit' => $findUnitId('Muna'),
                'nama_unit_wa' => 'Unit Siaga SAR Muna',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 5,
                'grup_pdf_nama' => 'Unit Siaga SAR Muna',
                'label_personil_pdf' => 'Unit Siaga SAR Muna',
                'lokasi_default' => 'Pelabuhan Nusantara Raha',
                'tipe_update' => 'pelabuhan',
                'patroli_default' => 'Patroli Ke Pelabuhan Nusantara Raha',
            ],
            [
                'urutan_wa' => 6,
                'id_unit' => $findUnitId('Dermaga'),
                'nama_unit_wa' => 'KN. SAR PACITAN',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 1,
                'grup_pdf_nama' => 'Kantor Pencarian dan Pertolongan Kendari',
                'label_personil_pdf' => 'KN. SAR Pacitan',
                'lokasi_default' => 'Pelabuhan Nusantara Kendari',
                'tipe_update' => 'pelabuhan',
                'patroli_default' => 'Patroli Ke Pelabuhan Nusantara Kendari',
            ],
            [
                'urutan_wa' => 7,
                'id_unit' => $findUnitId('Wakatobi'),
                'nama_unit_wa' => 'POS SAR WAKATOBI',
                'sub_posko_wa' => '',
                'grup_pdf_no' => 6,
                'grup_pdf_nama' => 'Pos SAR Wakatobi',
                'label_personil_pdf' => 'Pos SAR Wakatobi',
                'lokasi_default' => 'Pelabuhan Rakyat Wanci Kab. Wakatobi',
                'tipe_update' => 'pelabuhan',
                'patroli_default' => 'Patroli Ke Pelabuhan Wanci Kab. Wakatobi',
            ],
        ];

        $ins = $db->prepare('INSERT INTO SiagaKhususPosko
            (id_periode, id_unit, urutan_wa, nama_unit_wa, sub_posko_wa, grup_pdf_no, grup_pdf_nama, label_personil_pdf, lokasi_default, tipe_update, patroli_default, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
        foreach ($defaults as $d) {
            $ins->execute([
                $idPeriode, $d['id_unit'], $d['urutan_wa'], $d['nama_unit_wa'], $d['sub_posko_wa'],
                $d['grup_pdf_no'], $d['grup_pdf_nama'], $d['label_personil_pdf'], $d['lokasi_default'],
                $d['tipe_update'], $d['patroli_default'],
            ]);
        }
    }

    public static function getPoskos(int $idPeriode, bool $activeOnly = true): array {
        $sql = 'SELECT * FROM SiagaKhususPosko WHERE id_periode = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY urutan_wa ASC, id_posko ASC';
        $stmt = getDB()->prepare($sql);
        $stmt->execute([$idPeriode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id_posko'] = (int)$r['id_posko'];
            $r['id_periode'] = (int)$r['id_periode'];
            $r['id_unit'] = $r['id_unit'] !== null ? (int)$r['id_unit'] : null;
            $r['urutan_wa'] = (int)$r['urutan_wa'];
            $r['grup_pdf_no'] = (int)$r['grup_pdf_no'];
            $r['is_active'] = (int)$r['is_active'];
        }
        return $rows;
    }

    public static function savePosko(array $data): int {
        $db = getDB();
        $id = (int)($data['id_posko'] ?? 0);
        $idPeriode = (int)($data['id_periode'] ?? 0);
        if ($idPeriode <= 0) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }
        $namaWa = trim((string)($data['nama_unit_wa'] ?? ''));
        if ($namaWa === '') {
            throw new InvalidArgumentException('Nama unit WA wajib diisi.');
        }
        $tipe = strtolower(trim((string)($data['tipe_update'] ?? 'pelabuhan')));
        if (!in_array($tipe, self::VALID_UPDATE_MODES, true)) {
            $tipe = 'pelabuhan';
        }
        $grupNo = max(1, (int)($data['grup_pdf_no'] ?? 1));
        $grupNama = trim((string)($data['grup_pdf_nama'] ?? $namaWa));
        $labelPers = trim((string)($data['label_personil_pdf'] ?? $namaWa));
        $urutan = max(1, (int)($data['urutan_wa'] ?? 1));
        $idUnit = !empty($data['id_unit']) ? (int)$data['id_unit'] : null;
        $subPosko = trim((string)($data['sub_posko_wa'] ?? ''));
        $lokasi = trim((string)($data['lokasi_default'] ?? ''));
        $patroli = trim((string)($data['patroli_default'] ?? ''));
        $isActive = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        if ($id > 0) {
            $stmt = $db->prepare('UPDATE SiagaKhususPosko SET
                id_unit = ?, urutan_wa = ?, nama_unit_wa = ?, sub_posko_wa = ?, grup_pdf_no = ?, grup_pdf_nama = ?,
                label_personil_pdf = ?, lokasi_default = ?, tipe_update = ?, patroli_default = ?, is_active = ?
                WHERE id_posko = ? AND id_periode = ?');
            $stmt->execute([$idUnit, $urutan, $namaWa, $subPosko, $grupNo, $grupNama, $labelPers, $lokasi, $tipe, $patroli, $isActive, $id, $idPeriode]);
            return $id;
        }

        $stmt = $db->prepare('INSERT INTO SiagaKhususPosko
            (id_periode, id_unit, urutan_wa, nama_unit_wa, sub_posko_wa, grup_pdf_no, grup_pdf_nama, label_personil_pdf, lokasi_default, tipe_update, patroli_default, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$idPeriode, $idUnit, $urutan, $namaWa, $subPosko, $grupNo, $grupNama, $labelPers, $lokasi, $tipe, $patroli, $isActive]);
        return (int)$db->lastInsertId();
    }

    public static function deletePosko(int $idPosko): bool {
        $stmt = getDB()->prepare('DELETE FROM SiagaKhususPosko WHERE id_posko = ?');
        $stmt->execute([$idPosko]);
        return $stmt->rowCount() > 0;
    }

    public static function hydrateLaporan(?array $row): ?array {
        if (!$row) {
            return null;
        }
        $row['id_laporan'] = (int)$row['id_laporan'];
        $row['id_periode'] = (int)$row['id_periode'];
        $row['id_posko'] = (int)$row['id_posko'];
        $row['shift_ke'] = (int)$row['shift_ke'];
        $row['timeline'] = self::decodeJsonArray($row['timeline_json'] ?? '[]');
        $row['potensi'] = self::decodeJsonArray($row['potensi_json'] ?? '[]');
        $row['personil_sub_unit'] = self::decodeJsonArray($row['personil_sub_unit_json'] ?? '[]');
        $row['personil_nama'] = self::decodeJsonArray($row['personil_nama_json'] ?? '[]');
        $upd = json_decode((string)($row['update_json'] ?? '{}'), true);
        $row['update'] = is_array($upd) ? $upd : [];
        $row['alut'] = self::decodeJsonArray($row['alut_json'] ?? '[]');
        $row['dokumentasi'] = self::decodeJsonArray($row['dokumentasi_json'] ?? '[]');
        return $row;
    }

    public static function getLaporanByTanggal(int $idPeriode, string $tanggal): array {
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususLaporan WHERE id_periode = ? AND tanggal = ? ORDER BY id_posko ASC, shift_ke ASC, id_laporan ASC');
        $stmt->execute([$idPeriode, $tanggal]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_values(array_filter(array_map([self::class, 'hydrateLaporan'], $rows)));
    }

    public static function getLaporanById(int $idLaporan): ?array {
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususLaporan WHERE id_laporan = ? LIMIT 1');
        $stmt->execute([$idLaporan]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydrateLaporan($row) : null;
    }

    public static function saveLaporan(array $data, ?string $userId = null): int {
        $db = getDB();
        $id = (int)($data['id_laporan'] ?? 0);
        $idPeriode = (int)($data['id_periode'] ?? 0);
        $idPosko = (int)($data['id_posko'] ?? 0);
        if ($idPeriode <= 0 || $idPosko <= 0) {
            throw new InvalidArgumentException('Periode dan Posko wajib dipilih.');
        }
        $tanggal = self::validDate((string)($data['tanggal'] ?? ''), 'Tanggal laporan');
        self::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal laporan');

        $shiftKe = (int)($data['shift_ke'] ?? 0);
        if ($shiftKe <= 0) {
            $maxStmt = $db->prepare('SELECT COALESCE(MAX(shift_ke), 0) FROM SiagaKhususLaporan WHERE id_periode = ? AND id_posko = ? AND tanggal = ?');
            $maxStmt->execute([$idPeriode, $idPosko, $tanggal]);
            $shiftKe = ((int)$maxStmt->fetchColumn()) + 1;
        }
        $waktuMulai = trim((string)($data['waktu_mulai'] ?? '08.00'));
        $waktuSelesai = trim((string)($data['waktu_selesai'] ?? '16.00'));
        $tempat = trim((string)($data['tempat'] ?? ''));
        $patroli = trim((string)($data['patroli_keterangan'] ?? ''));
        $renopsStatus = trim((string)($data['renops_status'] ?? 'Sesuai')) ?: 'Sesuai';
        $cuaca = trim((string)($data['cuaca'] ?? 'Cerah')) ?: 'Cerah';
        $hasil = trim((string)($data['hasil_kegiatan'] ?? ''));
        $kesehatan = trim((string)($data['kondisi_kesehatan'] ?? 'Personil PAM dalam keadaan baik dan sehat.'));
        $personilRegu = trim((string)($data['personil_regu'] ?? ''));
        $rawShiftLabel = trim((string)($data['shift_label'] ?? ''));
        if (self::isGenericShiftLabel($rawShiftLabel)) {
            $shiftLabel = $personilRegu !== '' ? $personilRegu : ($tempat !== '' ? $tempat : 'Regu Siaga');
        } else {
            $shiftLabel = $rawShiftLabel;
        }
        $rawWa = isset($data['raw_wa_import']) ? (string)$data['raw_wa_import'] : null;

        $updateMode = strtolower(trim((string)($data['update_mode'] ?? 'pelabuhan')));
        if (!in_array($updateMode, self::VALID_UPDATE_MODES, true)) {
            $updateMode = 'pelabuhan';
        }

        $timeline = self::cleanTimeline($data['timeline'] ?? []);
        $potensi = self::cleanPotensi($data['potensi'] ?? []);
        $personilSubUnit = self::cleanSubUnits($data['personil_sub_unit'] ?? []);
        $personilNama = self::cleanStringList($data['personil_nama'] ?? []);
        $updatePayload = self::cleanUpdatePayload($updateMode, is_array($data['update'] ?? null) ? $data['update'] : []);
        $alut = self::cleanAlut($data['alut'] ?? []);
        $dokumentasi = self::cleanDokumentasi($data['dokumentasi'] ?? []);

        $params = [
            $idPeriode, $idPosko, $tanggal, $shiftKe, $shiftLabel,
            $waktuMulai, $waktuSelesai, $tempat, $patroli, $renopsStatus,
            json_encode($timeline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($potensi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $personilRegu,
            json_encode($personilSubUnit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($personilNama, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $updateMode,
            json_encode($updatePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($alut, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $cuaca, $hasil, $kesehatan,
            json_encode($dokumentasi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $rawWa,
            'TERKIRIM',
        ];

        if ($id > 0) {
            $params[] = $id;
            $stmt = $db->prepare('UPDATE SiagaKhususLaporan SET
                id_periode = ?, id_posko = ?, tanggal = ?, shift_ke = ?, shift_label = ?,
                waktu_mulai = ?, waktu_selesai = ?, tempat = ?, patroli_keterangan = ?, renops_status = ?,
                timeline_json = ?, potensi_json = ?, personil_regu = ?, personil_sub_unit_json = ?, personil_nama_json = ?,
                update_mode = ?, update_json = ?, alut_json = ?, cuaca = ?, hasil_kegiatan = ?, kondisi_kesehatan = ?,
                dokumentasi_json = ?, raw_wa_import = ?, status = ?
                WHERE id_laporan = ?');
            $stmt->execute($params);
            return $id;
        }

        $params[] = $userId;
        $stmt = $db->prepare('INSERT INTO SiagaKhususLaporan (
            id_periode, id_posko, tanggal, shift_ke, shift_label,
            waktu_mulai, waktu_selesai, tempat, patroli_keterangan, renops_status,
            timeline_json, potensi_json, personil_regu, personil_sub_unit_json, personil_nama_json,
            update_mode, update_json, alut_json, cuaca, hasil_kegiatan, kondisi_kesehatan,
            dokumentasi_json, raw_wa_import, status, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute($params);
        return (int)$db->lastInsertId();
    }

    public static function deleteLaporan(int $idLaporan): bool {
        $stmt = getDB()->prepare('DELETE FROM SiagaKhususLaporan WHERE id_laporan = ?');
        $stmt->execute([$idLaporan]);
        return $stmt->rowCount() > 0;
    }

    public static function getLatestPreviousLaporan(int $idPeriode, int $idPosko, string $beforeDate): ?array {
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususLaporan WHERE id_periode = ? AND id_posko = ? AND tanggal < ? ORDER BY tanggal DESC, shift_ke ASC LIMIT 1');
        $stmt->execute([$idPeriode, $idPosko, $beforeDate]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydrateLaporan($row) : null;
    }

    /**
     * Unggah gambar kolase langsung ke uploads/siaga_khusus/ dengan validasi ketat MIME & ukuran.
     */
    public static function storeKolaseUpload(array $file): array {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new InvalidArgumentException('Berkas gambar kolase tidak valid atau gagal diunggah.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('Ukuran gambar kolase maksimal 15 MB.');
        }

        $tmp = (string)$file['tmp_name'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmp);
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($extMap[$mime])) {
            throw new InvalidArgumentException('Format kolase harus berupa gambar JPG, PNG, atau WebP.');
        }
        if (@getimagesize($tmp) === false) {
            throw new InvalidArgumentException('Isi berkas bukan citra gambar yang sah.');
        }

        $ext = $extMap[$mime];
        $dir = ROOT_DIR . '/' . self::UPLOAD_REL_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new RuntimeException('Gagal membuat direktori penyimpanan kolase Siaga Khusus.');
        }
        $guard = $dir . '/index.php';
        if (!is_file($guard)) {
            @file_put_contents($guard, "<?php\nhttp_response_code(403);\nexit('Akses Ditolak.');\n");
        }

        $filename = 'sk_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $dir . '/' . $filename;
        $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $dest) : @copy($tmp, $dest);
        if (!$moved) {
            throw new RuntimeException('Gagal menyimpan berkas kolase ke disk.');
        }

        return [
            'path' => self::UPLOAD_REL_DIR . '/' . $filename,
            'size' => (int)(@filesize($dest) ?: $size),
            'mime' => $mime,
        ];
    }

    /**
     * Ambil seluruh daftar kolase gambar dari Studio Dokumentasi QR-SAR untuk dilampirkan ke Bagian D.
     *
     * @param int|null $limit null atau <= 0 berarti muat seluruh dokumentasi gambar tanpa batas.
     */
    public static function getStudioDokumentasiOptions(?int $limit = null): array {
        try {
            $sql = "SELECT d.id_dokumentasi, d.id_operasi, o.nama_operasi, d.judul, d.tanggal_label, d.file_path, d.created_at
                FROM OperasiDokumentasi d
                LEFT JOIN Operasi o ON o.id_operasi = d.id_operasi
                WHERE d.media_type = 'image' AND d.file_path IS NOT NULL AND d.file_path != ''
                ORDER BY d.id_dokumentasi DESC";
            if ($limit !== null && $limit > 0) {
                $sql .= ' LIMIT ' . (int)$limit;
            }
            $rows = getDB()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            $out = [];
            foreach ($rows as $r) {
                $path = BackupArchiveService::normalizeUploadPath((string)($r['file_path'] ?? ''));
                if ($path === '' || !BackupArchiveService::isSafeRelativeUploadPath($path)) {
                    continue;
                }
                $r['id_dokumentasi'] = (int)$r['id_dokumentasi'];
                $r['id_operasi'] = $r['id_operasi'] !== null ? (int)$r['id_operasi'] : null;
                $r['nama_operasi'] = (string)($r['nama_operasi'] ?? '');
                $r['path'] = $path;
                $r['file_exists'] = is_file(ROOT_DIR . '/' . $path);
                $out[] = $r;
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Kelola lampiran kolase dokumentasi per Tim/Posko & Shift langsung dari Editor DRAF.
     *
     * @param string $op 'attach' | 'update' | 'remove'
     * @return array{id_laporan:int, id_posko:int, dokumentasi:array}
     */
    public static function manageLaporanDokumentasi(
        int $idPeriode,
        string $tanggal,
        int $idPosko,
        ?int $idLaporan,
        string $op,
        array $payload,
        ?string $userId = null
    ): array {
        if ($idPeriode <= 0 || $idPosko <= 0) {
            throw new InvalidArgumentException('Periode dan Tim/Posko wajib valid.');
        }
        $tanggal = self::validDate($tanggal, 'Tanggal laporan');
        self::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal dokumentasi');
        $op = strtolower(trim($op));
        if (!in_array($op, ['attach', 'update', 'remove'], true)) {
            throw new InvalidArgumentException('Aksi dokumentasi tidak valid.');
        }

        $path = BackupArchiveService::normalizeUploadPath((string)($payload['path'] ?? ''));
        if ($path === '' || !BackupArchiveService::isSafeRelativeUploadPath($path)) {
            throw new InvalidArgumentException('Jalur berkas kolase tidak valid atau tidak aman.');
        }

        $poskos = self::getPoskos($idPeriode, false);
        $posko = null;
        foreach ($poskos as $p) {
            if ((int)$p['id_posko'] === $idPosko) {
                $posko = $p;
                break;
            }
        }
        if (!$posko) {
            throw new InvalidArgumentException('Tim/Posko tidak ditemukan pada periode ini.');
        }

        $laporan = null;
        if ($idLaporan !== null && $idLaporan > 0) {
            $cand = self::getLaporanById($idLaporan);
            if ($cand && (int)$cand['id_periode'] === $idPeriode && (int)$cand['id_posko'] === $idPosko && (string)$cand['tanggal'] === $tanggal) {
                $laporan = $cand;
            } else {
                throw new InvalidArgumentException('Laporan regu target tidak cocok dengan periode/posko/tanggal.');
            }
        } else {
            $all = self::getLaporanByTanggal($idPeriode, $tanggal);
            foreach ($all as $row) {
                if ((int)$row['id_posko'] === $idPosko) {
                    $laporan = $row;
                    break;
                }
            }
        }

        if ($laporan === null) {
            if ($op !== 'attach') {
                throw new InvalidArgumentException('Laporan regu belum tersedia untuk diubah/dihapus dokumentasinya.');
            }
            $newId = self::saveLaporan([
                'id_laporan' => 0,
                'id_periode' => $idPeriode,
                'id_posko' => $idPosko,
                'tanggal' => $tanggal,
                'shift_ke' => 1,
                'shift_label' => (string)($posko['lokasi_default'] ?: $posko['nama_unit_wa'] ?: 'Regu Siaga'),
                'waktu_mulai' => '08.00',
                'waktu_selesai' => '16.00',
                'tempat' => (string)($posko['lokasi_default'] ?: $posko['nama_unit_wa']),
                'patroli_keterangan' => (string)($posko['patroli_default'] ?? ''),
                'renops_status' => 'Sesuai',
                'update_mode' => (string)($posko['tipe_update'] ?? 'pelabuhan'),
                'dokumentasi' => [],
            ], $userId);
            $laporan = self::getLaporanById($newId);
        }

        $dok = is_array($laporan['dokumentasi'] ?? null) ? array_values($laporan['dokumentasi']) : [];
        $defaultLokasi = trim((string)($laporan['tempat'] ?: ($posko['lokasi_default'] ?? $posko['nama_unit_wa'])));

        if ($op === 'attach') {
            $exists = false;
            foreach ($dok as $d) {
                if (BackupArchiveService::normalizeUploadPath((string)($d['path'] ?? '')) === $path) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $lokasi = trim((string)($payload['lokasi'] ?? ''));
                $newDokItem = [
                    'path' => $path,
                    'lokasi' => $lokasi !== '' ? $lokasi : $defaultLokasi,
                    'judul' => trim((string)($payload['judul'] ?? '')),
                    'source' => trim((string)($payload['source'] ?? 'upload')) ?: 'upload',
                ];
                $dokIdOpt = (int)($payload['id_dokumentasi'] ?? 0);
                if ($dokIdOpt > 0) {
                    $newDokItem['id_dokumentasi'] = $dokIdOpt;
                }
                $dok[] = $newDokItem;
            }
        } elseif ($op === 'update') {
            $found = false;
            foreach ($dok as &$d) {
                if (BackupArchiveService::normalizeUploadPath((string)($d['path'] ?? '')) === $path) {
                    if (array_key_exists('lokasi', $payload)) {
                        $d['lokasi'] = trim((string)$payload['lokasi']);
                    }
                    if (array_key_exists('judul', $payload)) {
                        $d['judul'] = trim((string)$payload['judul']);
                    }
                    $found = true;
                    break;
                }
            }
            unset($d);
            if (!$found) {
                throw new InvalidArgumentException('Lampiran dokumentasi tidak ditemukan pada laporan ini.');
            }
        } else { // remove (jangan pernah hapus file di disk agar dokumen Studio & versi terbit aman)
            $dok = array_values(array_filter(
                $dok,
                static fn(array $d): bool => BackupArchiveService::normalizeUploadPath((string)($d['path'] ?? '')) !== $path
            ));
        }

        $laporan['dokumentasi'] = $dok;
        $savedId = self::saveLaporan($laporan, $userId);
        return [
            'id_laporan' => $savedId,
            'id_posko' => $idPosko,
            'dokumentasi' => $dok,
        ];
    }

    /**
     * Lampirkan otomatis hasil kolase dari Studio Dokumentasi ke laporan shift Siaga SAR Khusus.
     * Aman dipanggil idempoten: jika path sudah terpasang, tidak membuat duplikat.
     *
     * @return array{id_laporan:int, id_posko:int, dokumentasi:array}|null
     */
    public static function attachFromStudioSave(array $skCtx, array $savedDoc, ?string $userId = null): ?array {
        $idPeriode = (int)($skCtx['sk_id_periode'] ?? $skCtx['id_periode'] ?? 0);
        $tanggal = trim((string)($skCtx['sk_tanggal'] ?? $skCtx['tanggal'] ?? ''));
        if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}\z/', $tanggal)) {
            return null;
        }
        if (!self::getPeriodeById($idPeriode)) {
            return null;
        }
        $poskos = self::getPoskos($idPeriode, true);
        if (empty($poskos)) {
            return null;
        }

        $requestedPosko = (int)($skCtx['sk_id_posko'] ?? $skCtx['id_posko'] ?? 0);
        $idPosko = (int)$poskos[0]['id_posko'];
        if ($requestedPosko > 0) {
            foreach ($poskos as $pk) {
                if ((int)$pk['id_posko'] === $requestedPosko) {
                    $idPosko = $requestedPosko;
                    break;
                }
            }
        }

        $validIdLaporan = null;
        $requestedLap = (int)($skCtx['sk_id_laporan'] ?? $skCtx['id_laporan'] ?? 0);
        if ($requestedLap > 0) {
            $cand = self::getLaporanById($requestedLap);
            if ($cand
                && (int)$cand['id_periode'] === $idPeriode
                && (int)$cand['id_posko'] === $idPosko
                && (string)$cand['tanggal'] === $tanggal
            ) {
                $validIdLaporan = $requestedLap;
            }
        }

        $mediaType = strtolower(trim((string)($savedDoc['media_type'] ?? 'image')));
        $filePath = trim((string)($savedDoc['file_path'] ?? ''));
        $thumbPath = trim((string)($savedDoc['thumb_path'] ?? ''));
        $attachPath = ($mediaType === 'image')
            ? $filePath
            : ($thumbPath !== '' ? $thumbPath : $filePath);
        if ($attachPath === '') {
            return null;
        }

        $lokasi = trim((string)($skCtx['sk_lokasi'] ?? $skCtx['lokasi'] ?? ''));
        if ($lokasi === '') {
            $skMode = strtolower(trim((string)($skCtx['sk_mode'] ?? '')));
            if ($skMode === '' && !empty($savedDoc['project_json'])) {
                $pj = is_string($savedDoc['project_json'])
                    ? json_decode($savedDoc['project_json'], true)
                    : (is_array($savedDoc['project_json']) ? $savedDoc['project_json'] : null);
                if (is_array($pj)) {
                    $skMode = strtolower(trim((string)($pj['collageMode'] ?? '')));
                }
            }
            if ($skMode === 'gabungan') {
                $lokasi = 'Seluruh Posko Siaga SAR Khusus';
            }
        }

        return self::manageLaporanDokumentasi(
            $idPeriode,
            $tanggal,
            $idPosko,
            $validIdLaporan,
            'attach',
            [
                'path' => $attachPath,
                'lokasi' => $lokasi,
                'judul' => trim((string)($savedDoc['judul'] ?? '')),
                'source' => 'studio',
                'id_dokumentasi' => (int)($savedDoc['id_dokumentasi'] ?? 0),
            ],
            $userId
        );
    }

    private static function validDate(string $val, string $label): string {
        $d = trim($val);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            throw new InvalidArgumentException("{$label} harus berformat YYYY-MM-DD.");
        }
        [$y, $m, $day] = array_map('intval', explode('-', $d));
        if (!checkdate($m, $day, $y)) {
            throw new InvalidArgumentException("{$label} tidak valid.");
        }
        return $d;
    }

    private static function decodeJsonArray(string $json): array {
        $d = json_decode($json, true);
        return is_array($d) ? $d : [];
    }

    private static function cleanTimeline(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            if (!is_array($it)) continue;
            $jam = trim((string)($it['jam'] ?? ''));
            $uraian = trim((string)($it['uraian'] ?? ''));
            if ($jam === '' && $uraian === '') continue;
            $out[] = ['jam' => $jam, 'uraian' => $uraian];
        }
        return $out;
    }

    private static function cleanPotensi(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            if (!is_array($it)) continue;
            $instansi = trim((string)($it['instansi'] ?? ''));
            if ($instansi === '') continue;
            $jumlah = max(0, (int)($it['jumlah'] ?? 0));
            $out[] = ['instansi' => $instansi, 'jumlah' => $jumlah];
        }
        return $out;
    }

    private static function cleanSubUnits(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            if (!is_array($it)) continue;
            $nama = trim((string)($it['nama'] ?? ''));
            if ($nama === '') continue;
            $out[] = ['nama' => $nama, 'jumlah' => max(0, (int)($it['jumlah'] ?? 0))];
        }
        return $out;
    }

    private static function cleanStringList(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            $s = trim((string)$it);
            if ($s !== '') $out[] = $s;
        }
        return $out;
    }

    private static function cleanAlut(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            if (!is_array($it)) continue;
            $nama = trim((string)($it['nama'] ?? ''));
            if ($nama === '') continue;
            $satuan = trim((string)($it['satuan'] ?? 'Unit'));
            $jumlah = max(0, (int)($it['jumlah'] ?? 1));
            $out[] = ['nama' => $nama, 'jumlah' => $jumlah, 'satuan' => $satuan !== '' ? $satuan : 'Unit'];
        }
        return $out;
    }

    private static function cleanUpdatePayload(string $mode, array $raw): array {
        if ($mode === 'bandara') {
            return [
                'kedatangan_pesawat' => trim((string)($raw['kedatangan_pesawat'] ?? '')),
                'kedatangan_penumpang' => trim((string)($raw['kedatangan_penumpang'] ?? '')),
                'keberangkatan_pesawat' => trim((string)($raw['keberangkatan_pesawat'] ?? '')),
                'keberangkatan_penumpang' => trim((string)($raw['keberangkatan_penumpang'] ?? '')),
                'extra_pesawat' => trim((string)($raw['extra_pesawat'] ?? '')),
                'extra_penumpang' => trim((string)($raw['extra_penumpang'] ?? '')),
                'catatan' => trim((string)($raw['catatan'] ?? '')),
            ];
        }
        if ($mode === 'terminal') {
            return [
                'narasi' => trim((string)($raw['narasi'] ?? '')),
            ];
        }
        if ($mode === 'wisata') {
            return [
                'kepadatan' => self::normalizeWisataKepadatan((string)($raw['kepadatan'] ?? 'Normal')),
                'keterangan' => trim((string)($raw['keterangan'] ?? ($raw['narasi'] ?? ($raw['catatan'] ?? '')))),
            ];
        }
        $kapal = [];
        foreach ((array)($raw['kapal'] ?? []) as $k) {
            if (!is_array($k)) continue;
            $nama = trim((string)($k['nama'] ?? ''));
            if ($nama === '') continue;
            $kapal[] = [
                'nama' => $nama,
                'status' => trim((string)($k['status'] ?? 'Berangkat')),
                'jam' => trim((string)($k['jam'] ?? '')),
                'rute' => trim((string)($k['rute'] ?? '')),
                'naik' => trim((string)($k['naik'] ?? '')),
                'turun' => trim((string)($k['turun'] ?? '')),
                'lanjut' => trim((string)($k['lanjut'] ?? '')),
                'kendaraan' => trim((string)($k['kendaraan'] ?? '')),
            ];
        }
        return [
            'kapal' => $kapal,
            'catatan' => trim((string)($raw['catatan'] ?? '')),
        ];
    }

    private static function cleanDokumentasi(mixed $items): array {
        $out = [];
        foreach ((array)$items as $it) {
            if (!is_array($it)) continue;
            $path = BackupArchiveService::normalizeUploadPath((string)($it['path'] ?? ''));
            if ($path === '' || !BackupArchiveService::isSafeRelativeUploadPath($path)) continue;
            $item = [
                'path' => $path,
                'lokasi' => trim((string)($it['lokasi'] ?? '')),
                'judul' => trim((string)($it['judul'] ?? '')),
                'source' => trim((string)($it['source'] ?? 'upload')),
            ];
            $dokIdOpt = (int)($it['id_dokumentasi'] ?? 0);
            if ($dokIdOpt > 0) {
                $item['id_dokumentasi'] = $dokIdOpt;
            }
            if (!empty($it['judul_cleared'])) {
                $item['judul_cleared'] = true;
            }
            $out[] = $item;
        }
        return $out;
    }
}
