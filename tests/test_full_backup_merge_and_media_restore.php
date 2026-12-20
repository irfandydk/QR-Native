<?php
/**
 * Test Suite: Full Portable Backup (.zip Full & Lite), Chunked Upload,
 * Security Validation, Self-Healing Media & Non-Destructive Merge Restore.
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses Ditolak: hanya CLI.' . PHP_EOL);
}

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$total = 0;

function assertBk(bool $cond, string $msg): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo " [PASS] {$msg}\n";
    } else {
        echo " [FAIL] {$msg}\n";
    }
}

echo "=== TEST FULL BACKUP MEDIA & NON-DESTRUCTIVE MERGE RESTORE ===\n\n";

$db = getDB();
$tmpArtifacts = [];
$createdUploadFiles = [];
$backupDir = STORAGE_DIR . '/backups';
$preExistingSnapshots = array_flip(glob($backupDir . '/*.sql') ?: []);
$initialSqlDump = BackupService::generateSQLDump();

$cleanup = static function () use (&$tmpArtifacts, &$createdUploadFiles, $backupDir, $preExistingSnapshots, $initialSqlDump): void {
    if ($initialSqlDump !== '') {
        try {
            BackupService::restoreFromSQL($initialSqlDump);
        } catch (Throwable) {
        }
    }
    foreach ($createdUploadFiles as $abs) {
        if (is_file($abs)) @unlink($abs);
    }
    foreach ($tmpArtifacts as $p) {
        if (is_file($p)) @unlink($p);
        elseif (is_dir($p)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($p);
        }
    }
    if (is_dir($backupDir)) {
        foreach (glob($backupDir . '/*.sql') ?: [] as $f) {
            if (!isset($preExistingSnapshots[$f])) {
                @unlink($f);
            }
        }
    }
};

$insertTestOp = static function (PDO $pdo, int $id, string $nama, string $jenis, string $waktu, string $status): void {
    $pdo->prepare("INSERT INTO `Operasi` (`id_operasi`, `nama_operasi`, `jenis_kejadian`, `nama_pelapor`, `hubungan_pelapor`, `no_telp_pelapor`, `waktu_kejadian`, `waktu_lapor`, `waktu_berangkat`, `tim_berangkat`, `eta_tiba`, `lokasi_kejadian`, `koordinat`, `jarak`, `eta_lokasi`, `kronologi`, `jumlah_pob`, `unsur_terlibat`, `alut_palsar`, `faktor_penghambat`, `cuaca`, `gelombang`, `angin`, `status`, `full_text_wa`)
        VALUES (?, ?, ?, 'Pelapor Uji', 'Keluarga', '081234567890', ?, ?, ?, 'Tim Alpha', ?, 'Perairan Kendari', '-4.0000, 122.5000', '12 NM', '30 Menit', 'Kronologi uji', 5, 'Basarnas', 'KN SAR', 'Nihil', 'Cerah', 'Rendah', '10 kt', ?, 'WA Test')")
        ->execute([$id, $nama, $jenis, $waktu, $waktu, $waktu, $waktu, $status]);
};

$insertTestRenops = static function (PDO $pdo, int $idRenops, int $idOp, string $hariKe, string $tgl): void {
    $pdo->prepare("INSERT INTO `Renops` (`id_renops`, `id_operasi`, `hari_ke`, `tanggal_laporan`, `waktu_mulai_ops`, `cuaca`, `unsur_text`, `alut_text`, `full_text_wa`)
        VALUES (?, ?, ?, ?, ?, 'Cerah', 'Basarnas', 'KN SAR', 'WA Renops')")
        ->execute([$idRenops, $idOp, $hariKe, $tgl, $tgl . ' 08:00:00']);
};

$insertTestBra = static function (PDO $pdo, int $idBra, string $noBra, int $idOp, string $namaOp, string $perihal): void {
    $pdo->prepare("INSERT INTO `BraSar` (`id_bra`, `kategori`, `no_bra`, `nomor_urut`, `satker_kode`, `bulan_tahun`, `id_operasi`, `nama_operasi`, `derajat`, `dari`, `aksi`, `perihal`, `tanggal_waktu`, `twu`, `twb`, `pengirim`, `nama_smc`, `pangkat_smc`, `jabatan_smc`, `created_at`)
        VALUES (?, 'KEJADIAN', ?, 1, 'KDI', 'XII/2026', ?, ?, 'SEGERA', 'KANSAR KDI', 'ALL', ?, '180800', '180000', '180800', 'KANSAR KDI', 'SMC UJI', 'Pembina', 'Kepala KPP', '2026-12-18 08:00:00')")
        ->execute([$idBra, $noBra, $idOp, $namaOp, $perihal]);
};

try {
    // 1. Cross-Engine DDL Normalization (MySQL 8/26 <-> MariaDB 11.4)
    $rawDdl = "CREATE TABLE `TestTbl` (`id` INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb4_uca1400_ai_ci /*!80016 DEFAULT ENCRYPTION='N' */";
    $normDdl = BackupService::normalizeCrossEngineDdl($rawDdl);
    assertBk(!str_contains($normDdl, 'utf8mb4_uca1400_ai_ci') && !str_contains($normDdl, 'DEFAULT ENCRYPTION'), 'normalizeCrossEngineDdl menghapus kolasi MariaDB 11.4 & enkripsi MySQL 8');
    $mysql8Ddl = "CREATE TABLE `TestTbl2` (`id` INT) COLLATE=utf8mb4_0900_ai_ci";
    assertBk(str_contains(BackupService::normalizeCrossEngineDdl($mysql8Ddl), 'utf8mb4_unicode_ci'), 'normalizeCrossEngineDdl menormalkan utf8mb4_0900_ai_ci ke utf8mb4_unicode_ci');

    // 1b. Cross-Engine getInsertableColumns: MySQL DEFAULT_GENERATED dipertahankan, STORED/VIRTUAL GENERATED dikecualikan
    $lapCols = BackupService::getInsertableColumns($db, 'LaporanHarian');
    $opCols = BackupService::getInsertableColumns($db, 'Operasi');
    $renDokCols = BackupService::getInsertableColumns($db, 'RenopsDokumen');
    $skDokCols = BackupService::getInsertableColumns($db, 'SiagaKhususDokumen');
    assertBk(in_array('waktu_laporan', $lapCols, true) && in_array('created_at', $opCols, true), 'getInsertableColumns mempertahankan kolom DEFAULT_GENERATED (waktu_laporan, created_at)');
    assertBk(!in_array('draf_lock', $renDokCols, true) && !in_array('terbit_lock', $renDokCols, true)
        && !in_array('draf_lock', $skDokCols, true) && !in_array('terbit_lock', $skDokCols, true),
        'getInsertableColumns tetap mengecualikan kolom komputasi STORED GENERATED (draf_lock, terbit_lock)');

    // 2. Normalisasi URL Media Lintas-Host & Nested JSON
    assertBk(
        BackupArchiveService::normalizeUploadPath('http://127.0.0.1:8000/uploads/satker_logo_1.png?t=123') === 'uploads/satker_logo_1.png',
        'normalizeUploadPath menghapus origin localhost dan query string'
    );
    assertBk(
        BackupArchiveService::normalizeUploadPath('https://app.qrsar.my.id/subpath/uploads/icons/helipad.svg') === 'uploads/icons/helipad.svg',
        'normalizeUploadPath menghapus domain produksi dan subpath menjadi uploads/...'
    );
    assertBk(
        BackupArchiveService::normalizeUploadPath('assets/images/logo_basarnas.svg') === 'assets/images/logo_basarnas.svg',
        'normalizeUploadPath mempertahankan aset non-uploads'
    );

    $nestedJson = json_encode([
        'slots' => [
            ['src' => 'https://app.qrsar.my.id/uploads/renops_foto/slot1.jpg'],
            ['src' => 'http://127.0.0.1:8000/uploads/map_snapshots/snap1.png'],
        ],
    ], JSON_UNESCAPED_SLASHES);
    $normJson = BackupArchiveService::normalizeJsonUploadPaths($nestedJson);
    assertBk(
        str_contains((string)$normJson, '"uploads/renops_foto/slot1.jpg"') && !str_contains((string)$normJson, 'app.qrsar.my.id'),
        'normalizeJsonUploadPaths menormalkan URL uploads di dalam JSON bersarang'
    );

    // 3. Keamanan Path, Symlink ZIP, Zip Slip & XSS SVG
    assertBk(!BackupArchiveService::isSafeRelativeUploadPath('uploads/../config/app.php'), 'isSafeRelativeUploadPath menolak traversal ..');
    assertBk(!BackupArchiveService::isSafeRelativeUploadPath('uploads/shell.php'), 'isSafeRelativeUploadPath menolak ekstensi .php');
    assertBk(!BackupArchiveService::isSafeRelativeUploadPath('/etc/passwd'), 'isSafeRelativeUploadPath menolak path absolut');
    assertBk(BackupArchiveService::isSafeRelativeUploadPath('uploads/icons/helipad.svg'), 'isSafeRelativeUploadPath menerima path .svg sah');
    assertBk(!BackupArchiveService::validateSvgContent('<svg onload="alert(1)"><script>evil()</script></svg>'), 'validateSvgContent menolak XSS pada SVG');
    assertBk(BackupArchiveService::validateSvgContent('<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg>'), 'validateSvgContent menerima SVG bersih');

    // Uji ZIP berbahaya (Zip Slip, .php, symlink, SVG XSS)
    $evilZipPath = sys_get_temp_dir() . '/qrsar_evil_backup_' . bin2hex(random_bytes(4)) . '.zip';
    $tmpArtifacts[] = $evilZipPath;
    $ez = new ZipArchive();
    $ez->open($evilZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $ez->addFromString('manifest.json', json_encode(['format' => BackupArchiveService::ARCHIVE_FORMAT_VERSION, 'files' => []]));
    $ez->addFromString('data.json', json_encode(['format' => BackupArchiveService::ARCHIVE_FORMAT_VERSION, 'tables' => []]));
    $ez->addFromString('files/../outside.txt', 'bad');
    $ez->addFromString('files/uploads/backdoor.php', '<?php system($_GET["c"]);');
    $ez->addFromString('files/uploads/icons/xss_test.svg', '<svg><script>alert(1)</script></svg>');
    $ez->addFromString('files/uploads/symlink.png', '/etc/passwd');
    $symIdx = $ez->locateName('files/uploads/symlink.png');
    if ($symIdx !== false) {
        $ez->setExternalAttributesIndex($symIdx, ZipArchive::OPSYS_UNIX, (0120000 | 0777) << 16);
    }
    $ez->close();

    $evilPayload = BackupArchiveService::loadBackupPayload($evilZipPath);
    assertBk(count($evilPayload['rejected_entries']) >= 3, 'loadBackupPayload menolak Zip Slip, .php, dan entri symlink');
    assertBk(empty($evilPayload['media_entries']['uploads/backdoor.php']), 'File .php tidak pernah masuk daftar media_entries');

    $svgRejected = false;
    try {
        BackupArchiveService::extractSafeMediaFile($evilZipPath, 'uploads/icons/xss_test.svg');
    } catch (InvalidArgumentException) {
        $svgRejected = true;
    }
    assertBk($svgRejected && !is_file(ROOT_DIR . '/uploads/icons/xss_test.svg'), 'extractSafeMediaFile memblokir ekstraksi SVG berisi script XSS');

    // 4. Persiapan Data & File Uji Terisolasi di qrsar_test
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (BackupService::MANAGED_TABLES as $tbl) {
        $db->exec("TRUNCATE TABLE `{$tbl}`");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS=1');

    // Pastikan direktori media ada & buat berkas uji
    $testTokenSuffix = bin2hex(random_bytes(3));
    $relLogo = "uploads/satker_logo_test_{$testTokenSuffix}.png";
    $relFotoShared = "uploads/renops_foto/test_shared_{$testTokenSuffix}.jpg";
    $relFotoHeal = "uploads/renops_foto/test_heal_{$testTokenSuffix}.jpg";
    $relDokVideo = "uploads/operasi_dokumentasi/test_vid_{$testTokenSuffix}.mp4";
    $relDokImg = "uploads/operasi_dokumentasi/test_kolase_{$testTokenSuffix}.jpg";
    $relSnap = "uploads/map_snapshots/test_snap_{$testTokenSuffix}.png";
    $relPdf = "uploads/renops_dokumen/test_renops_{$testTokenSuffix}.pdf";
    $relIcon = "uploads/icons/test_icon_{$testTokenSuffix}.svg";
    $relAvatar = "uploads/avatars/test_avatar_{$testTokenSuffix}.png";
    $relSkFoto = "uploads/siaga_khusus/test_sk_{$testTokenSuffix}.jpg";
    $relSkDokFrozen = "uploads/siaga_khusus_dokumen/test_sk_dok_{$testTokenSuffix}.jpg";
    $relSkHeal = "uploads/siaga_khusus/test_sk_heal_{$testTokenSuffix}.jpg";

    $makeMedia = static function (string $rel, string $content) use (&$createdUploadFiles): void {
        $abs = ROOT_DIR . '/' . $rel;
        @mkdir(dirname($abs), 0775, true);
        file_put_contents($abs, $content);
        $createdUploadFiles[] = $abs;
    };

    $makeMedia($relLogo, 'PNG_LOGO_REMOTE');
    $makeMedia($relFotoShared, 'REMOTE_PHOTO_BYTES_V2');
    $makeMedia($relFotoHeal, 'HEALED_PHOTO_BYTES_12345');
    $makeMedia($relDokVideo, str_repeat('MP4VIDEO', 1024));
    $makeMedia($relDokImg, 'KOLASE_IMAGE_BYTES');
    $makeMedia($relSnap, 'MAP_SNAPSHOT_BYTES');
    $makeMedia($relPdf, '%PDF-1.4 TEST');
    $makeMedia($relIcon, '<svg viewBox="0 0 16 16"><rect width="16" height="16"/></svg>');
    $makeMedia($relAvatar, 'AVATAR_PNG_BYTES');
    $makeMedia($relSkFoto, 'SK_REMOTE_PHOTO_V2');
    $makeMedia($relSkDokFrozen, 'SK_FROZEN_DOK_BYTES');
    $makeMedia($relSkHeal, 'SK_HEAL_PHOTO_BYTES');

    // Bangun Data Sumber Remote lalu ekspor ke Full & Lite ZIP
    $db->prepare("INSERT INTO `AppSettings` (`id`, `satker_kode`, `satker_nama`, `logo_url`) VALUES (1, 'KDI', 'Basarnas Remote Server', ?)")->execute(['https://app.qrsar.my.id/' . $relLogo]);
    $db->prepare("INSERT INTO `Users` (`id`, `username`, `password_hash`, `nama`, `email`, `avatar_url`, `role`, `is_active`, `created_at`, `updated_at`) VALUES ('usr_admin', 'admin', 'hash_remote', 'Admin Remote', 'remote@qrsar.my.id', ?, 'admin', 1, NOW(), NOW())")->execute([$relAvatar]);
    $db->prepare("INSERT INTO `MasterAlut` (`id_alut`, `nama_alut`, `satuan`, `kategori`) VALUES (1, 'KN SAR Pacitan', 'Unit', 'Laut')")->execute();
    $db->prepare("INSERT INTO `Pejabat` (`id`, `nama`, `nip`, `pangkat`, `jabatan`, `is_default_smc`) VALUES ('pej-test-001', 'Pejabat Remote', '199001012020121001', 'Pembina', 'Kepala KPP', 1)")->execute();
    $db->prepare("INSERT INTO `GisCustomIcon` (`id`, `name`, `url`, `createdAt`) VALUES ('ico_1', 'Helipad Test', ?, NOW())")->execute(['https://app.qrsar.my.id/' . $relIcon]);

    // Operasi 1 (Akan Konflik di Lokal), Operasi 2 (Baru di Lokal), Operasi 3 (Duplikat tapi file disk lokal hilang -> uji self-healing)
    $insertTestOp($db, 1, 'OPS SAR KONFLIK TEST', 'Kecelakaan Kapal', '2026-12-10 08:00:00', 'AKTIF');
    $insertTestOp($db, 2, 'OPS SAR REMOTE BARU', 'Orang Hilang', '2026-12-15 10:00:00', 'SELESAI');
    $insertTestOp($db, 3, 'OPS SAR HEAL MEDIA', 'Banjir', '2026-12-16 09:00:00', 'AKTIF');
    $db->exec("INSERT INTO `Korban` (`id_korban`, `id_operasi`, `nama_korban`, `umur`, `jk`, `alamat`, `status_korban`) VALUES
        (1, 1, 'Korban Remote Satu', '30', 'L', 'Kendari', 'Selamat'),
        (2, 2, 'Korban Baru Dua', '25', 'P', 'Konawe', 'MD')");
    $insertTestRenops($db, 10, 1, '1', '2026-12-10');
    $insertTestRenops($db, 20, 2, '1', '2026-12-15');
    $insertTestRenops($db, 30, 3, '1', '2026-12-16');
    $db->exec("INSERT INTO `RenopsSRU` (`id_sru`, `id_renops`, `nama_sru`, `koordinat_area`, `luas_area`, `pola_pencarian`) VALUES
        (100, 10, 'SRU Alpha Remote', '-4.0, 122.5', '10 NM2', 'E-SAR'),
        (200, 20, 'SRU Bravo Baru', '-4.1, 122.6', '12 NM2', 'Parallel Track')");
    $db->exec("INSERT INTO `RenopsDokumen` (`id_dokumen`, `id_renops`, `id_operasi`, `versi`, `status`, `rev`, `konten_json`, `token`) VALUES
        (1, 10, 1, 1, 'DRAF', 1, '{}', 'tok_konflik_dr01'),
        (2, 20, 2, 1, 'TERBIT', 1, '{}', 'tok_baru_terbit1')");
    $db->prepare("INSERT INTO `RenopsFoto` (`id_foto`, `id_renops`, `path`, `keterangan`) VALUES
        (1, 10, ?, 'Foto Remote Op 1'),
        (2, 30, ?, 'Foto Heal Op 3')")->execute(['https://app.qrsar.my.id/' . $relFotoShared, $relFotoHeal]);
    $db->prepare("INSERT INTO `OperasiDokumentasi` (`id_dokumentasi`, `id_operasi`, `judul`, `media_type`, `file_path`, `project_json`) VALUES
        (1, 2, 'Video Lapangan', 'video', ?, ?)")->execute([
            $relDokVideo,
            json_encode(['cover' => 'http://127.0.0.1:8000/' . $relDokImg], JSON_UNESCAPED_SLASHES)
        ]);
    $db->prepare("INSERT INTO `DokumenPetaSnapshot` (`id_snapshot`, `id_operasi`, `jenis_dokumen`, `id_referensi`, `image_path`) VALUES (1, 2, 'renops', 20, ?)")->execute([$relSnap]);
    $db->exec("INSERT INTO `LaporanHarian` (`id_laporan`, `id_operasi`, `hari_ke`, `jenis_laporan`, `isi_laporan`, `full_text_wa`, `waktu_laporan`) VALUES (1, 2, 'H.1', 'LAPBANG', 'Isi laporan remote', 'WA Lapbang', '2026-11-11 19:25:00')");
    $db->exec("INSERT INTO `GisPolygon` (`id`, `name`, `strokeColor`, `strokeWeight`, `fillColor`, `fillOpacity`, `shapeType`, `id_operasi`) VALUES ('poly_rem_1', 'Search Area Op 1', '#f97316', 2, '#f97316', 0.2, 'polygon', 1), ('poly_rem_2', 'Search Area Op 2', '#3b82f6', 2, '#3b82f6', 0.2, 'box', 2)");
    $db->exec("INSERT INTO `GisPolygonPoint` (`id`, `polygonId`, `lat`, `lng`, `label`) VALUES (1, 'poly_rem_1', -4.0, 122.5, 'A'), (2, 'poly_rem_2', -4.1, 122.6, 'B')");
    $insertTestBra($db, 1, 'BRA-TEST-001', 1, 'OPS SAR KONFLIK TEST', 'Perihal Versi Remote');
    $db->exec("INSERT INTO `BraSection` (`id`, `id_bra`, `kode`, `isi`) VALUES (1, 1, 'A', 'Isi BRA Remote')");
    $db->exec("INSERT INTO `AuditLog` (`id`, `username`, `role`, `action`, `target_type`, `target_id`, `description`, `ip_address`, `created_at`) VALUES
        (1, 'admin', 'admin', 'LOGIN', 'Users', '1', 'Login sama', '127.0.0.1', '2026-12-10 08:00:00'),
        (2, 'admin', 'admin', 'CREATE_OP', 'Operasi', '2', 'Log baru dari remote', '127.0.0.1', '2026-12-15 10:05:00')");

    // Seed Siaga SAR Khusus (Periode 1 Konflik, Periode 2 Baru, Periode 3 Duplikat + heal media)
    $db->exec("INSERT INTO `SiagaKhususPeriode` (`id_periode`, `nama_periode`, `judul_dokumen`, `tanggal_mulai`, `tanggal_selesai`, `is_active`) VALUES
        (1, 'Siaga Nataru Konflik', 'Siaga SAR Khusus Nataru', '2026-12-18', '2027-01-05', 1),
        (2, 'Siaga Lebaran Baru', 'Siaga SAR Khusus Lebaran', '2027-03-10', '2027-03-25', 0),
        (3, 'Siaga Heal Media', 'Siaga Heal', '2026-11-01', '2026-11-05', 0)");
    $db->exec("INSERT INTO `SiagaKhususPosko` (`id_posko`, `id_periode`, `urutan_wa`, `nama_unit_wa`, `grup_pdf_no`, `grup_pdf_nama`) VALUES
        (10, 1, 1, 'KPP Kendari', 1, 'Kantor SAR Kendari'),
        (20, 2, 1, 'Pos SAR Baubau', 2, 'Pos SAR Baubau'),
        (30, 3, 1, 'USS Kolaka', 3, 'Unit Siaga SAR Kolaka')");
    $db->exec("INSERT INTO `SiagaKhususRegu` (`id_regu`, `id_periode`, `id_posko`, `grup_hadir_no`, `grup_hadir_nama`, `nama_regu`, `anggota_json`) VALUES
        (100, 1, 10, 1, 'Kantor SAR Kendari', 'Regu A', '[\"Budi\",\"Andi\"]'),
        (200, 2, 20, 2, 'Pos SAR Baubau', 'Regu B', '[\"Sari\"]')");
    $db->prepare("INSERT INTO `SiagaKhususLaporan` (`id_laporan`, `id_periode`, `id_posko`, `tanggal`, `shift_ke`, `shift_label`, `dokumentasi_json`, `hasil_kegiatan`) VALUES
        (1000, 1, 10, '2026-12-18', 1, 'Shift 1', ?, 'Laporan Remote Nataru'),
        (2000, 2, 20, '2027-03-10', 1, 'Shift 1', '[]', 'Laporan Lebaran Baru'),
        (3000, 3, 30, '2026-11-01', 1, 'Shift 1', ?, 'Laporan Heal Sama')")
        ->execute([
            json_encode([['path' => 'https://app.qrsar.my.id/' . $relSkFoto, 'judul' => 'Pelabuhan']], JSON_UNESCAPED_SLASHES),
            json_encode([['path' => $relSkHeal, 'judul' => 'Heal Doc']], JSON_UNESCAPED_SLASHES),
        ]);
    $db->prepare("INSERT INTO `SiagaKhususDokumen` (`id_dokumen`, `id_periode`, `tanggal`, `versi`, `status`, `rev`, `konten_json`, `token`) VALUES
        (10, 1, '2026-12-18', 0, 'DRAF', 1, '{\"sections\":{}}', NULL),
        (11, 1, '2026-12-18', 1, 'TERBIT', 0, ?, 'ABCDEF1234567890'),
        (20, 2, '2027-03-10', 1, 'TERBIT', 0, '{\"meta\":{\"id_periode\":2},\"bagian_d\":[]}', '1234567890ABCDEF')")
        ->execute([
            json_encode(['meta' => ['id_periode' => 1], 'bagian_d' => [['path' => $relSkDokFrozen, 'judul' => 'Beku']]], JSON_UNESCAPED_SLASHES),
        ]);
    $db->exec("INSERT INTO `SiagaKhususJadwal` (`id_jadwal`, `id_periode`, `id_regu`, `tanggal`, `kode_tugas`, `lokasi_tugas`) VALUES
        (1, 1, 100, '2026-12-18', 'SK', 'Bandara Haluoleo'),
        (2, 2, 200, '2027-03-10', 'SK', 'Pelabuhan Murhum')");
    $db->exec("INSERT INTO `SiagaKhususKehadiran` (`id_kehadiran`, `id_periode`, `tanggal`, `id_regu`, `grup_hadir_no`, `nama_personil`, `status`) VALUES
        (1, 1, '2026-12-18', 100, 1, 'Budi', 'HADIR'),
        (2, 2, '2027-03-10', 200, 2, 'Sari', 'HADIR')");

    // Ekspor arsip FULL dan LITE
    $fullZipOut = sys_get_temp_dir() . '/qrsar_test_full_' . $testTokenSuffix . '.zip';
    $liteZipOut = sys_get_temp_dir() . '/qrsar_test_lite_' . $testTokenSuffix . '.zip';
    $tmpArtifacts[] = $fullZipOut;
    $tmpArtifacts[] = $liteZipOut;

    $fullRes = BackupArchiveService::createBackupArchive('full', $fullZipOut);
    $liteRes = BackupArchiveService::createBackupArchive('lite', $liteZipOut);

    assertBk(is_file($fullZipOut) && $fullRes['manifest']['format'] === BackupArchiveService::ARCHIVE_FORMAT_VERSION, 'createBackupArchive(full) menghasilkan ZIP qrsar-backup-v2 yang valid');
    $fullZipContents = [];
    $zf = new ZipArchive();
    $zf->open($fullZipOut);
    for ($i = 0; $i < $zf->numFiles; $i++) $fullZipContents[] = $zf->getNameIndex($i);
    $manifestRaw = $zf->getFromName('manifest.json');
    $dataRaw = $zf->getFromName('data.json');
    $zf->close();

    assertBk(!str_contains((string)$manifestRaw, (string)APP_KEY), 'manifest.json tidak pernah mengekspos plaintext APP_KEY');
    assertBk(in_array('files/' . $relDokVideo, $fullZipContents, true) && in_array('files/' . $relPdf, $fullZipContents, true)
        && in_array('files/' . $relSkFoto, $fullZipContents, true) && in_array('files/' . $relSkDokFrozen, $fullZipContents, true),
        'Full Backup mengemas video dokumentasi, PDF RENOPS, serta lampiran/dokumen beku Siaga SAR Khusus');
    assertBk(str_contains((string)$dataRaw, '"uploads/') && !str_contains((string)$dataRaw, 'app.qrsar.my.id'), 'data.json pada arsip menggunakan path relatif uploads/ tanpa domain asal');

    $zl = new ZipArchive();
    $zl->open($liteZipOut);
    $liteHasVideo = ($zl->locateName('files/' . $relDokVideo) !== false);
    $liteHasPhoto = ($zl->locateName('files/' . $relFotoShared) !== false);
    $zl->close();
    assertBk(!$liteHasVideo && $liteHasPhoto && ($liteRes['manifest']['excluded_videos']['count'] ?? 0) >= 1, 'Lite Backup mengecualikan video dokumentasi namun tetap menyertakan foto & PDF');

    // 5. Simulasi Unggah Berpotongan (4 MB Chunk Upload) terhadap file Full Backup (atau payload > 4MB)
    $chunkTestSrc = sys_get_temp_dir() . '/qrsar_chunk_src_' . $testTokenSuffix . '.zip';
    $tmpArtifacts[] = $chunkTestSrc;
    // Tambahkan padding aman sebagai entri non-files dengan CM_STORE agar ukuran ZIP > 4.2 MB
    copy($fullZipOut, $chunkTestSrc);
    $zc = new ZipArchive();
    $zc->open($chunkTestSrc);
    $zc->addFromString('chunk_padding.bin', random_bytes(4300000));
    if (defined('ZipArchive::CM_STORE')) {
        $zc->setCompressionName('chunk_padding.bin', ZipArchive::CM_STORE);
    }
    $zc->close();
    clearstatcache(true, $chunkTestSrc);
    $chunkFileSize = (int)filesize($chunkTestSrc);
    $chunkSize = BackupChunkUploadService::CHUNK_SIZE_BYTES;
    $totalChunks = (int)ceil($chunkFileSize / $chunkSize);
    assertBk($totalChunks >= 2, "Simulasi file ZIP uji berukuran > 4 MB ({$totalChunks} potongan)");

    $sess = BackupChunkUploadService::initSession('remote_full.zip', $chunkFileSize, $totalChunks, 'admin');
    $sessId = $sess['session_id'];

    // Uji deteksi mismatch SHA-256 chunk
    $partTmp = sys_get_temp_dir() . '/qrsar_part_' . $testTokenSuffix . '.bin';
    $tmpArtifacts[] = $partTmp;
    $fhSrc = fopen($chunkTestSrc, 'rb');
    file_put_contents($partTmp, fread($fhSrc, min(1024, $chunkFileSize)));
    $badShaCaught = false;
    try {
        BackupChunkUploadService::storeChunk($sessId, 0, $partTmp, str_repeat('0', 64));
    } catch (RuntimeException) {
        $badShaCaught = true;
    }
    assertBk($badShaCaught, 'BackupChunkUploadService menolak potongan dengan SHA-256 tidak cocok');

    // Unggah semua potongan valid
    rewind($fhSrc);
    for ($idx = 0; $idx < $totalChunks; $idx++) {
        $bytes = fread($fhSrc, $chunkSize);
        file_put_contents($partTmp, $bytes);
        BackupChunkUploadService::storeChunk($sessId, $idx, $partTmp, hash_file('sha256', $partTmp));
    }
    fclose($fhSrc);

    $completedMeta = BackupChunkUploadService::completeSession($sessId);
    assertBk($completedMeta['status'] === 'completed' && hash_equals(hash_file('sha256', $chunkTestSrc), (string)$completedMeta['sha256']), 'completeSession merakit ulang seluruh potongan dengan SHA-256 identik');

    // 6. Simulasikan DB Lokal berbeda pada qrsar_test sebelum Dry-Run & Merge
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (BackupService::MANAGED_TABLES as $tbl) {
        $db->exec("TRUNCATE TABLE `{$tbl}`");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS=1');

    // Isi Data Lokal (memiliki konflik + 1 foto hilang di disk + lokal eksklusif yang tak boleh terhapus!)
    $db->prepare("INSERT INTO `AppSettings` (`id`, `satker_kode`, `satker_nama`, `logo_url`) VALUES (1, 'KDI', 'Basarnas Lokal Mac', ?)")->execute(['http://127.0.0.1:8000/' . $relLogo]);
    $db->prepare("INSERT INTO `Users` (`id`, `username`, `password_hash`, `nama`, `email`, `avatar_url`, `role`, `is_active`, `created_at`, `updated_at`) VALUES ('usr_admin', 'admin', 'hash_local_stays', 'Admin Lokal', 'local@kppkendari.id', ?, 'admin', 1, NOW(), NOW())")->execute([$relAvatar]);
    $db->exec("INSERT INTO `MasterAlut` (`id_alut`, `nama_alut`, `satuan`, `kategori`) VALUES (1, 'KN SAR Pacitan', 'Unit', 'Laut'), (9, 'RIB Lokal Khusus', 'Unit', 'Laut')");
    $db->exec("INSERT INTO `Pejabat` (`id`, `nama`, `nip`, `pangkat`, `jabatan`, `is_default_smc`) VALUES ('pej-test-001', 'Pejabat Lokal', '199001012020121001', 'Penata', 'Kepala KPP', 1)");

    // Lokal Op 1 konflik dengan Remote Op 1, Lokal Op 3 identik dengan Remote Op 3, Lokal Op 99 hanya di Lokal!
    $insertTestOp($db, 1, 'OPS SAR KONFLIK TEST', 'Kecelakaan Kapal', '2026-12-10 08:00:00', 'SELESAI');
    $insertTestOp($db, 3, 'OPS SAR HEAL MEDIA', 'Banjir', '2026-12-16 09:00:00', 'AKTIF');
    $insertTestOp($db, 99, 'OPS SAR LOKAL EKSKLUSIF', 'Tanah Longsor', '2026-12-17 07:00:00', 'AKTIF');
    $db->exec("INSERT INTO `Korban` (`id_korban`, `id_operasi`, `nama_korban`, `umur`, `jk`, `alamat`, `status_korban`) VALUES (50, 1, 'Korban Lokal Asli', '32', 'L', 'Kendari', 'Selamat')");
    $insertTestRenops($db, 10, 1, '1', '2026-12-10');
    $insertTestRenops($db, 30, 3, '1', '2026-12-16');
    $db->exec("INSERT INTO `RenopsDokumen` (`id_dokumen`, `id_renops`, `id_operasi`, `versi`, `status`, `rev`, `konten_json`, `token`) VALUES (1, 10, 1, 1, 'DRAF', 1, '{}', 'tok_konflik_dr01')");
    $db->prepare("INSERT INTO `RenopsFoto` (`id_foto`, `id_renops`, `path`, `keterangan`) VALUES
        (1, 10, ?, 'Foto Lokal Op 1'),
        (2, 30, ?, 'Foto Heal Op 3')")->execute([$relFotoShared, $relFotoHeal]);
    $insertTestBra($db, 1, 'BRA-TEST-001', 1, 'OPS SAR KONFLIK TEST', 'Perihal Versi Lokal');
    $insertTestBra($db, 88, 'BRA-LOKAL-999', 99, 'OPS SAR LOKAL EKSKLUSIF', 'BRA Lokal Tak Terganggu');
    $db->exec("INSERT INTO `BraSection` (`id`, `id_bra`, `kode`, `isi`) VALUES (1, 1, 'A', 'Isi BRA Lokal')");
    $db->exec("INSERT INTO `AuditLog` (`id`, `username`, `role`, `action`, `target_type`, `target_id`, `description`, `ip_address`, `created_at`) VALUES (1, 'admin', 'admin', 'LOGIN', 'Users', '1', 'Login sama', '127.0.0.1', '2026-12-10 08:00:00')");

    // Seed Lokal Siaga SAR Khusus: Periode 1 Konflik, Periode 3 Duplikat (file hilang -> heal), Periode 99 Lokal Eksklusif
    $db->exec("INSERT INTO `SiagaKhususPeriode` (`id_periode`, `nama_periode`, `judul_dokumen`, `tanggal_mulai`, `tanggal_selesai`, `is_active`) VALUES
        (1, 'Siaga Nataru Konflik', 'Siaga SAR Khusus Nataru', '2026-12-18', '2027-01-05', 1),
        (3, 'Siaga Heal Media', 'Siaga Heal', '2026-11-01', '2026-11-05', 0),
        (99, 'Siaga Lokal Eksklusif', 'Siaga Lokal', '2026-12-01', '2026-12-05', 0)");
    $db->exec("INSERT INTO `SiagaKhususPosko` (`id_posko`, `id_periode`, `urutan_wa`, `nama_unit_wa`, `grup_pdf_no`, `grup_pdf_nama`) VALUES
        (10, 1, 1, 'KPP Kendari', 1, 'Kantor SAR Kendari'),
        (30, 3, 1, 'USS Kolaka', 3, 'Unit Siaga SAR Kolaka'),
        (990, 99, 1, 'Pos Lokal', 1, 'Pos Lokal')");
    $db->prepare("INSERT INTO `SiagaKhususLaporan` (`id_laporan`, `id_periode`, `id_posko`, `tanggal`, `shift_ke`, `shift_label`, `dokumentasi_json`, `hasil_kegiatan`) VALUES
        (1000, 1, 10, '2026-12-18', 1, 'Shift 1', ?, 'Laporan Lokal Nataru'),
        (3000, 3, 30, '2026-11-01', 1, 'Shift 1', ?, 'Laporan Heal Sama')")
        ->execute([
            json_encode([['path' => $relSkFoto, 'judul' => 'Pelabuhan Lokal']], JSON_UNESCAPED_SLASHES),
            json_encode([['path' => $relSkHeal, 'judul' => 'Heal Doc']], JSON_UNESCAPED_SLASHES),
        ]);

    // Ubah isi foto shared lokal & hapus foto heal + video/pdf remote untuk menguji keep_both suffix & self-healing!
    file_put_contents(ROOT_DIR . '/' . $relFotoShared, 'LOCAL_ORIGINAL_PHOTO_DO_NOT_OVERWRITE');
    file_put_contents(ROOT_DIR . '/' . $relSkFoto, 'LOCAL_SK_ORIGINAL_DO_NOT_OVERWRITE');
    @unlink(ROOT_DIR . '/' . $relFotoHeal);
    @unlink(ROOT_DIR . '/' . $relDokVideo);
    @unlink(ROOT_DIR . '/' . $relPdf);
    @unlink(ROOT_DIR . '/' . $relSnap);
    @unlink(ROOT_DIR . '/' . $relSkHeal);
    @unlink(ROOT_DIR . '/' . $relSkDokFrozen);

    // 7. Dry-Run Analysis dari hasil chunked assembly
    $assembledMeta = BackupChunkUploadService::getAssembledArchive($sessId);
    $loadedPayload = BackupArchiveService::loadBackupPayload((string)$assembledMeta['assembled_path']);
    $analysis = BackupMergeService::analyzeArchive($loadedPayload);

    $itemByKey = [];
    foreach ($analysis['items'] as $it) $itemByKey[$it['key']] = $it;

    assertBk(($itemByKey['app_settings:1']['status'] ?? '') === 'conflict' && ($itemByKey['app_settings:1']['default_action'] ?? '') === 'keep_existing', 'Dry-Run mendeteksi konflik AppSettings dengan default aman keep_existing');
    assertBk(($itemByKey['users:admin']['status'] ?? '') === 'conflict' && ($itemByKey['users:admin']['default_action'] ?? '') === 'keep_existing', 'Dry-Run mendeteksi konflik Users dengan default aman keep_existing');
    assertBk(($itemByKey['operasi:1']['status'] ?? '') === 'conflict', 'Dry-Run mendeteksi konflik Operasi #1');
    assertBk(($itemByKey['operasi:2']['status'] ?? '') === 'new', 'Dry-Run mendeteksi Operasi #2 sebagai data baru');
    assertBk(($itemByKey['operasi:3']['status'] ?? '') === 'duplicate' && (int)($itemByKey['operasi:3']['missing_local_media_count'] ?? 0) >= 1, 'Dry-Run mendeteksi Operasi #3 sebagai duplikat beserta media hilang untuk self-healing');
    assertBk(($itemByKey['bra_sar:1']['status'] ?? '') === 'conflict', 'Dry-Run mendeteksi konflik BraSar #1 (BRA-TEST-001)');
    assertBk(($itemByKey['siaga_khusus:1']['status'] ?? '') === 'conflict', 'Dry-Run mendeteksi konflik SiagaKhusus #1');
    assertBk(($itemByKey['siaga_khusus:2']['status'] ?? '') === 'new', 'Dry-Run mendeteksi SiagaKhusus #2 sebagai data baru');
    assertBk(($itemByKey['siaga_khusus:3']['status'] ?? '') === 'duplicate' && (int)($itemByKey['siaga_khusus:3']['missing_local_media_count'] ?? 0) >= 1, 'Dry-Run mendeteksi SiagaKhusus #3 duplikat beserta media hilang untuk self-healing');
    assertBk(($itemByKey['pejabat:pej-test-001']['status'] ?? '') === 'conflict', 'Dry-Run mendeteksi konflik Pejabat #pej-test-001');
    assertBk((int)($analysis['summary']['audit_new_count'] ?? 0) === 1 && (int)($analysis['summary']['audit_duplicate_count'] ?? 0) === 1, 'Dry-Run menghitung AuditLog baru (1) dan duplikat (1)');
    assertBk((int)$db->query("SELECT COUNT(*) FROM `Operasi`")->fetchColumn() === 3, 'Dry-Run sama sekali tidak memodifikasi database lokal');

    // 8. Eksekusi Non-Destructive Merge Restore:
    // - AppSettings & Users: biarkan default (keep_existing)
    // - Operasi #1 & BraSar #1: keep_both
    $resolutions = [
        'pejabat:pej-test-001' => 'keep_both',
        'operasi:1' => 'keep_both',
        'bra_sar:1' => 'keep_both',
        'siaga_khusus:1' => 'keep_both',
    ];
    $mergeStats = BackupMergeService::executeMergeRestore($loadedPayload, $resolutions);
    BackupChunkUploadService::cleanupSession($sessId);

    // Verifikasi hasil Merge Restore
    $localSettings = $db->query("SELECT satker_nama FROM `AppSettings` WHERE id = 1")->fetchColumn();
    $localAdminHash = $db->query("SELECT password_hash FROM `Users` WHERE username = 'admin'")->fetchColumn();
    assertBk($localSettings === 'Basarnas Lokal Mac' && $localAdminHash === 'hash_local_stays', 'Users dan AppSettings konflik dipertahankan (keep_existing)');

    $opCount = (int)$db->query("SELECT COUNT(*) FROM `Operasi`")->fetchColumn();
    $op99Exists = (int)$db->query("SELECT COUNT(*) FROM `Operasi` WHERE id_operasi = 99")->fetchColumn();
    $op2Exists = (int)$db->query("SELECT COUNT(*) FROM `Operasi` WHERE id_operasi = 2")->fetchColumn();
    assertBk($opCount === 5 && $op99Exists === 1 && $op2Exists === 1, 'Merge menjaga Operasi lokal (1,3,99), menyisipkan Operasi baru (2), dan menggandakan Operasi konflik (1 -> copy baru)');

    // Pastikan Pejabat keep_both membuat ID string baru pej-... tanpa error default value
    $pejRows = $db->query("SELECT id, nama FROM `Pejabat`")->fetchAll(PDO::FETCH_ASSOC);
    $pejCopyOk = false;
    foreach ($pejRows as $pr) {
        if ($pr['id'] !== 'pej-test-001' && str_starts_with((string)$pr['id'], 'pej-') && $pr['nama'] === 'Pejabat Remote') {
            $pejCopyOk = true;
        }
    }
    assertBk(count($pejRows) === 2 && $pejCopyOk, 'Pejabat keep_both menyisipkan salinan baru ber-ID string pej-... tanpa gagal');

    // Pastikan timestamp LaporanHarian historis dipertahankan dan re-analyze tidak memicu konflik palsu
    $op2LapWaktu = (string)$db->query("SELECT waktu_laporan FROM `LaporanHarian` WHERE id_operasi = 2 LIMIT 1")->fetchColumn();
    $postMergeAnalysis = BackupMergeService::analyzeArchive($loadedPayload);
    $postMergeByKey = [];
    foreach ($postMergeAnalysis['items'] as $it) $postMergeByKey[$it['key']] = $it;
    assertBk($op2LapWaktu === '2026-11-11 19:25:00' && ($postMergeByKey['operasi:2']['status'] ?? '') === 'duplicate',
        'LaporanHarian.waktu_laporan historis dipertahankan lintas-engine sehingga re-analyze menandai operasi:2 duplicate (bukan konflik palsu)');

    // Pastikan foto shared lokal TIDAK tertimpa dan salinan keep_both memakai nama file baru
    $localFotoBytes = @file_get_contents(ROOT_DIR . '/' . $relFotoShared);
    $allFotoPaths = $db->query("SELECT path FROM `RenopsFoto` ORDER BY id_foto ASC")->fetchAll(PDO::FETCH_COLUMN);
    $dupFotoPath = '';
    foreach ($allFotoPaths as $fp) {
        if (str_contains((string)$fp, '_dup_')) $dupFotoPath = (string)$fp;
    }
    if ($dupFotoPath !== '') $createdUploadFiles[] = ROOT_DIR . '/' . $dupFotoPath;
    assertBk($localFotoBytes === 'LOCAL_ORIGINAL_PHOTO_DO_NOT_OVERWRITE', 'keep_both tidak menimpa file foto lokal eksisting di disk');
    assertBk($dupFotoPath !== '' && is_file(ROOT_DIR . '/' . $dupFotoPath) && @file_get_contents(ROOT_DIR . '/' . $dupFotoPath) === 'REMOTE_PHOTO_BYTES_V2', 'keep_both mengekstrak file media salinan dengan suffix unik _dup_ dan menautkannya ke DB');

    // Pastikan self-healing memulihkan foto Op 3 & video/snapshot Op 2 terekstrak
    assertBk(is_file(ROOT_DIR . '/' . $relFotoHeal) && @file_get_contents(ROOT_DIR . '/' . $relFotoHeal) === 'HEALED_PHOTO_BYTES_12345', 'Self-healing memulihkan file foto fisik milik entri duplikat yang hilang di disk');
    assertBk(is_file(ROOT_DIR . '/' . $relDokVideo) && is_file(ROOT_DIR . '/' . $relSnap), 'Media operasi baru (video dokumentasi & snapshot peta) terekstrak ke disk');

    // Pastikan FK anak & token unik & no_bra unik untuk keep_both
    $braCount = (int)$db->query("SELECT COUNT(*) FROM `BraSar`")->fetchColumn();
    $braDupExists = (int)$db->query("SELECT COUNT(*) FROM `BraSar` WHERE no_bra LIKE 'BRA-TEST-001-B%'")->fetchColumn();
    $dokTokens = $db->query("SELECT COUNT(DISTINCT token) FROM `RenopsDokumen` WHERE token IS NOT NULL")->fetchColumn();
    $dokTotal = $db->query("SELECT COUNT(*) FROM `RenopsDokumen`")->fetchColumn();
    assertBk($braCount === 3 && $braDupExists === 1, 'BraSar keep_both menghasilkan nomor BRA unik dan mempertahankan BraSar lokal');
    assertBk((int)$dokTokens === (int)$dokTotal && (int)$dokTotal === 3, 'Token RenopsDokumen hasil keep_both diregenerasi unik tanpa bentrok');

    // Pastikan Operasi #3 duplikat tidak beranak-pinak dan AuditLog ter-append non-destruktif
    $op3Count = (int)$db->query("SELECT COUNT(*) FROM `Operasi` WHERE id_operasi = 3 OR nama_operasi = 'OPS SAR HEAL MEDIA'")->fetchColumn();
    $auditCount = (int)$db->query("SELECT COUNT(*) FROM `AuditLog`")->fetchColumn();
    assertBk($op3Count === 1, 'Operasi duplikat otomatis di-skip tanpa duplikasi baris DB');
    assertBk($auditCount >= 2, 'AuditLog baru tergabung non-destruktif sambil melewati log duplikat');

    // Verifikasi hasil Merge Restore Siaga SAR Khusus (all 7 tables + media + uppercase 16-char token)
    $skPeriodeCount = (int)$db->query("SELECT COUNT(*) FROM `SiagaKhususPeriode`")->fetchColumn();
    $sk99Still = (int)$db->query("SELECT COUNT(*) FROM `SiagaKhususPeriode` WHERE id_periode = 99")->fetchColumn();
    $skBackupCopy = (int)$db->query("SELECT COUNT(*) FROM `SiagaKhususPeriode` WHERE nama_periode LIKE 'Siaga Nataru Konflik (Backup%'")->fetchColumn();
    $skDokTokens = $db->query("SELECT token FROM `SiagaKhususDokumen` WHERE token IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $allTokensValidUpper = count($skDokTokens) === count(array_unique($skDokTokens))
        && count(array_filter($skDokTokens, static fn($t) => (bool)preg_match('/^[0-9A-F]{16}$/', (string)$t))) === count($skDokTokens);
    assertBk($skPeriodeCount === 5 && $sk99Still === 1 && $skBackupCopy === 1, 'SiagaKhusus merge menjaga lokal (1,3,99), menyisipkan baru (2), & menggandakan konflik (1 -> Backup)');
    assertBk($allTokensValidUpper && count($skDokTokens) === 2, 'Token SiagaKhususDokumen hasil merge & keep_both unik dan berformat 16-hex huruf besar');
    assertBk(@file_get_contents(ROOT_DIR . '/' . $relSkFoto) === 'LOCAL_SK_ORIGINAL_DO_NOT_OVERWRITE', 'SiagaKhusus keep_both tidak menimpa berkas foto lokal di disk');
    assertBk(is_file(ROOT_DIR . '/' . $relSkHeal) && @file_get_contents(ROOT_DIR . '/' . $relSkHeal) === 'SK_HEAL_PHOTO_BYTES', 'Self-healing memulihkan berkas foto SiagaKhusus duplikat yang hilang');
    assertBk(is_file(ROOT_DIR . '/' . $relSkDokFrozen) && (int)$db->query("SELECT COUNT(*) FROM `SiagaKhususJadwal`")->fetchColumn() === 2 && (int)$db->query("SELECT COUNT(*) FROM `SiagaKhususKehadiran`")->fetchColumn() === 2,
        'Media beku SiagaKhususDokumen serta jadwal/kehadiran hasil merge tersimpan utuh');
    $dupSkJson = (string)$db->query("SELECT dokumentasi_json FROM `SiagaKhususLaporan` WHERE hasil_kegiatan = 'Laporan Remote Nataru'")->fetchColumn();
    if (preg_match('#uploads/siaga_khusus/[^"]+_dup_[^"]+#', $dupSkJson, $skDupM)) {
        $createdUploadFiles[] = ROOT_DIR . '/' . $skDupM[0];
    }

    // 9. Uji Fallback Legacy .sql Merge & Parser
    $sqlDump = BackupService::generateSQLDump();
    $legacySqlFile = sys_get_temp_dir() . '/qrsar_legacy_' . $testTokenSuffix . '.sql';
    $tmpArtifacts[] = $legacySqlFile;
    file_put_contents($legacySqlFile, $sqlDump);
    $legacyPayload = BackupArchiveService::loadBackupPayload($legacySqlFile);
    $legacyAnalysis = BackupMergeService::analyzeArchive($legacyPayload);
    assertBk($legacyPayload['source_type'] === 'sql' && (int)($legacyAnalysis['summary']['duplicate_count'] ?? 0) >= 3, 'loadBackupPayload & analyzeArchive mendukung berkas .sql legacy untuk deteksi duplikat/konflik');

    // 10. Uji Overwrite terisolasi pada 1 BraSar tanpa menghapus data lain
    $db->prepare("UPDATE `BraSar` SET `perihal` = 'Diubah Lokal' WHERE `no_bra` = 'BRA-TEST-001'")->execute();
    $ovAnalysis = BackupMergeService::analyzeArchive($loadedPayload);
    $ovStats = BackupMergeService::executeMergeRestore($loadedPayload, [
        'bra_sar:1' => 'overwrite',
    ]);
    $bra1Perihal = $db->query("SELECT perihal FROM `BraSar` WHERE no_bra = 'BRA-TEST-001'")->fetchColumn();
    $braLokal999Still = (int)$db->query("SELECT COUNT(*) FROM `BraSar` WHERE no_bra = 'BRA-LOKAL-999'")->fetchColumn();
    assertBk($bra1Perihal === 'Perihal Versi Remote' && $braLokal999Still === 1, 'Resolusi overwrite menimpa entitas konflik terpilih secara terisolasi tanpa menghapus BRA lokal lain');

    // 10b. Uji Overwrite Operasi dengan bentrokan PK anak lintas-Operasi (RenopsSRU, RenopsFoto, Korban)
    $insertTestRenops($db, 99, 99, '1', '2026-12-17');
    $db->exec("INSERT INTO `Korban` (`id_korban`, `id_operasi`, `nama_korban`, `umur`, `jk`, `alamat`, `status_korban`) VALUES (1, 99, 'Korban Op99 Untouched', '40', 'P', 'Baubau', 'Selamat')");
    $db->exec("INSERT INTO `RenopsSRU` (`id_sru`, `id_renops`, `nama_sru`, `koordinat_area`, `luas_area`, `pola_pencarian`) VALUES (100, 99, 'SRU Op99 Untouched', '-5.0, 123.0', '5 NM2', 'Sector')");
    $db->exec("UPDATE `RenopsFoto` SET `id_renops` = 99, `keterangan` = 'Foto Op99 Untouched' WHERE `id_foto` = 1");

    $fullZipPayload = BackupArchiveService::loadBackupPayload($fullZipOut);
    $ovOpStats = BackupMergeService::executeMergeRestore($fullZipPayload, [
        'operasi:1' => 'overwrite',
    ]);
    $op1StatusAfter = (string)$db->query("SELECT status FROM `Operasi` WHERE id_operasi = 1")->fetchColumn();
    $op1KorbanRemote = (int)$db->query("SELECT COUNT(*) FROM `Korban` WHERE id_operasi = 1 AND nama_korban = 'Korban Remote Satu' AND id_korban <> 1")->fetchColumn();
    $op1SruRemote = (int)$db->query("SELECT COUNT(*) FROM `RenopsSRU` s JOIN `Renops` r ON r.id_renops = s.id_renops WHERE r.id_operasi = 1 AND s.nama_sru = 'SRU Alpha Remote' AND s.id_sru <> 100")->fetchColumn();
    $op1FotoRemote = (int)$db->query("SELECT COUNT(*) FROM `RenopsFoto` f JOIN `Renops` r ON r.id_renops = f.id_renops WHERE r.id_operasi = 1 AND f.keterangan = 'Foto Remote Op 1' AND f.id_foto <> 1")->fetchColumn();
    $op99KorbanIntact = (int)$db->query("SELECT COUNT(*) FROM `Korban` WHERE id_korban = 1 AND id_operasi = 99 AND nama_korban = 'Korban Op99 Untouched'")->fetchColumn();
    $op99SruIntact = (int)$db->query("SELECT COUNT(*) FROM `RenopsSRU` WHERE id_sru = 100 AND id_renops = 99 AND nama_sru = 'SRU Op99 Untouched'")->fetchColumn();
    $op99FotoIntact = (int)$db->query("SELECT COUNT(*) FROM `RenopsFoto` WHERE id_foto = 1 AND id_renops = 99 AND keterangan = 'Foto Op99 Untouched'")->fetchColumn();
    assertBk(
        ($ovOpStats['overwritten'] ?? 0) === 1
        && $op1StatusAfter === 'AKTIF'
        && $op1KorbanRemote === 1 && $op1SruRemote === 1 && $op1FotoRemote === 1
        && $op99KorbanIntact === 1 && $op99SruIntact === 1 && $op99FotoIntact === 1,
        'Overwrite Operasi aman terhadap bentrokan PK anak lintas-Operasi (Korban, RenopsSRU, RenopsFoto) tanpa menghapus data Operasi lain'
    );

    // 10c. Uji Full Replace statements_executed & return bool restoreFromSQL()
    $fullRepStats = BackupMergeService::executeFullReplace($fullZipPayload);
    $sqlRestoreOk = BackupService::restoreFromSQL($sqlDump);
    assertBk(
        ($fullRepStats['statements_executed'] ?? 0) > 0
        && $sqlRestoreOk === true
        && BackupService::getLastExecutedStatementCount() > 0,
        'executeFullReplace melaporkan statements_executed > 0 dan restoreFromSQL tetap mengembalikan bool true'
    );

    // Pastikan statistik media & DB berfungsi
    $dbStats = BackupService::getDbStats();
    $mediaStats = BackupArchiveService::getMediaStats();
    assertBk(isset($dbStats['total_dokumentasi'], $dbStats['total_peta_snapshots'], $dbStats['total_users'], $dbStats['total_siaga_khusus_periode'], $dbStats['total_siaga_khusus_dokumen']), 'BackupService::getDbStats() mengembalikan key statistik tambahan lengkap termasuk Siaga SAR Khusus');
    assertBk(isset($mediaStats['categories']['operasi_dokumentasi'], $mediaStats['categories']['siaga_khusus'], $mediaStats['categories']['siaga_khusus_dokumen'], $mediaStats['app_key_fingerprint']) && $mediaStats['app_key_fingerprint'] !== (string)APP_KEY, 'BackupArchiveService::getMediaStats() melaporkan inventaris kategori lengkap (termasuk Siaga SAR Khusus) dan fingerprint non-rahasia');
} finally {
    $cleanup();
}

echo "\nRingkasan: {$passed}/{$total} lulus.\n";
exit($passed === $total ? 0 : 1);
