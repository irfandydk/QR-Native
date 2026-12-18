<?php
/**
 * Test Suite: Pemindai Berkas Yatim Fail-Closed, Active-Only Backup Export,
 * dan Pembersihan Berkas Yatim Tanpa Pernah Menyentuh Data/File Terbit maupun Aktif.
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses Ditolak: hanya CLI.' . PHP_EOL);
}

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$total = 0;

function assertOm(bool $cond, string $msg): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo " [PASS] {$msg}\n";
    } else {
        echo " [FAIL] {$msg}\n";
    }
}

echo "=== TEST BACKUP ORPHAN MEDIA SCAN, ACTIVE-ONLY & CLEANUP ===\n\n";

$db = getDB();
$token = bin2hex(random_bytes(3));
$createdFiles = [];
$tmpArtifacts = [];
$backupDir = STORAGE_DIR . '/backups';
$preExistingSnapshots = array_flip(glob($backupDir . '/*.sql') ?: []);
$initialSqlDump = BackupService::generateSQLDump();

$makeFile = static function (string $rel, string $bytes, ?int $mtime = null) use (&$createdFiles): string {
    $abs = ROOT_DIR . '/' . $rel;
    @mkdir(dirname($abs), 0775, true);
    file_put_contents($abs, $bytes);
    if ($mtime !== null) {
        @touch($abs, $mtime);
    }
    $createdFiles[] = $abs;
    return $abs;
};

$cleanup = static function () use (&$createdFiles, &$tmpArtifacts, $backupDir, $preExistingSnapshots, $initialSqlDump): void {
    if ($initialSqlDump !== '') {
        try {
            BackupService::restoreFromSQL($initialSqlDump);
        } catch (Throwable) {
        }
    }
    foreach ($createdFiles as $abs) {
        if (is_file($abs)) @unlink($abs);
    }
    foreach ($tmpArtifacts as $p) {
        if (is_file($p)) @unlink($p);
    }
    if (is_dir($backupDir)) {
        foreach (glob($backupDir . '/*.sql') ?: [] as $f) {
            if (!isset($preExistingSnapshots[$f])) @unlink($f);
        }
    }
};

try {
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (BackupService::MANAGED_TABLES as $tbl) {
        $db->exec("TRUNCATE TABLE `{$tbl}`");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS=1');

    // 1. Berkas Aktif / Terbit / Terlindungi (TIDAK BOLEH pernah dianggap yatim)
    $oldTs = time() - 172800; // 2 hari lalu pada disk (menguji bahwa referensi DB tetap melindungi meski file lama)
    $actRenopsTerbit = "uploads/renops_dokumen/test_terbit_{$token}.png";
    $actRenopsDigantikan = "uploads/renops_dokumen/test_digantikan_{$token}.png";
    $actRenopsDraf = "uploads/renops_dokumen/test_draf_{$token}.png";
    $actRenopsFoto = "uploads/renops_foto/test_act_foto_{$token}.jpg";
    $actDokRender = "uploads/operasi_dokumentasi/dok_1_20261101_080000_{$token}.mp4";
    $actDokThumb = "uploads/operasi_dokumentasi/thumb_1_{$token}.jpg";
    $actDokSrcEdit = "uploads/operasi_dokumentasi/src_1_20261101_080000_{$token}.jpg";
    $actSnap = "uploads/map_snapshots/snap_op1_{$token}.png";
    $actLogo = "uploads/satker_logo_{$token}.png";
    $actAvatar = "uploads/avatars/avatar_1700000000_{$token}.png";
    $actBraLogo = "uploads/satker_logo_bra_{$token}.png";
    $actSarUnitIcon = "uploads/satker_logo_unit_{$token}.png";
    $actGisPointIcon = "uploads/satker_logo_gispt_{$token}.png";
    $actIconGallery = "uploads/icons/icon_gallery_{$token}.svg"; // Tanpa baris GisCustomIcon tetap harus terlindungi!
    $actRenderJobSrc = "uploads/operasi_dokumentasi/src_1_20261101_090000_job_{$token}.mp4";
    $recentStudioDraft = 'uploads/operasi_dokumentasi/src_0_' . date('Ymd_His') . "_{$token}.jpg";

    $makeFile($actRenopsTerbit, 'TERBIT_FROZEN_MAP', $oldTs);
    $makeFile($actRenopsDigantikan, 'REPLACED_FROZEN_MAP', $oldTs);
    $makeFile($actRenopsDraf, 'DRAF_FROZEN_MAP', $oldTs);
    $makeFile($actRenopsFoto, 'ACTIVE_RENOPS_PHOTO', $oldTs);
    $makeFile($actDokRender, 'ACTIVE_DOK_VIDEO', $oldTs);
    $makeFile($actDokThumb, 'ACTIVE_DOK_THUMB', $oldTs);
    $makeFile($actDokSrcEdit, 'ACTIVE_STUDIO_EDIT_SOURCE', $oldTs);
    $makeFile($actSnap, 'ACTIVE_SNAPSHOT', $oldTs);
    $makeFile($actLogo, 'ACTIVE_SATKER_LOGO', $oldTs);
    $makeFile($actAvatar, 'ACTIVE_AVATAR', $oldTs);
    $makeFile($actBraLogo, 'ACTIVE_BRA_LOGO', $oldTs);
    $makeFile($actSarUnitIcon, 'ACTIVE_SAR_UNIT', $oldTs);
    $makeFile($actGisPointIcon, 'ACTIVE_GIS_POINT', $oldTs);
    $makeFile($actIconGallery, '<svg viewBox="0 0 16 16"><circle cx="8" cy="8" r="6"/></svg>', $oldTs);
    $makeFile($actRenderJobSrc, 'JOB_RENDER_IN_PROGRESS', $oldTs);
    $makeFile($recentStudioDraft, 'RECENT_24H_DRAFT', time());

    // 2. Berkas Yatim Terverifikasi (> grace period & tidak dirujuk DB mana pun)
    $orpOldSrcVideo = "uploads/operasi_dokumentasi/src_0_20261125_112320_orp_{$token}.mp4"; // mtime sekarang tapi nama tgl 25 Nov
    $orpOldDokPng = "uploads/operasi_dokumentasi/dok_0_20261125_120000_orp_{$token}.png";
    $orpMapSnap = "uploads/map_snapshots/snap_op999_orp_{$token}.png";
    $orpDocPdfImg = "uploads/renops_dokumen/orphan_doc_{$token}.png";
    $orpBecomeActive = "uploads/satker_logo_rebound_{$token}.png"; // Nanti direferensikan sebelum cleanup -> harus batal terhapus

    $makeFile($orpOldSrcVideo, str_repeat('ORPHAN_MP4_', 100), time());
    $makeFile($orpOldDokPng, 'ORPHAN_DOK_PNG_DATA', time());
    $makeFile($orpMapSnap, 'ORPHAN_MAP_SNAPSHOT', $oldTs);
    $makeFile($orpDocPdfImg, 'ORPHAN_RENOPS_DOC_IMG', $oldTs);
    $makeFile($orpBecomeActive, 'REBOUND_TO_ACTIVE_LOGO', $oldTs);

    // Masukkan referensi aktif ke berbagai tabel
    $db->prepare("INSERT INTO `AppSettings` (`id`, `satker_kode`, `satker_nama`, `logo_url`) VALUES (1, 'KDI', 'Basarnas Kendari', ?)")->execute(['https://app.qrsar.my.id/' . $actLogo]);
    $db->prepare("INSERT INTO `Users` (`id`, `username`, `password_hash`, `nama`, `avatar_url`, `role`, `is_active`, `created_at`, `updated_at`) VALUES ('usr_admin', 'admin', 'h', 'Admin', ?, 'admin', 1, NOW(), NOW())")->execute([$actAvatar]);
    $db->prepare("INSERT INTO `SarUnit` (`id_unit`, `nama_unit`, `jenis_unit`, `wilayah`, `latitude`, `longitude`, `koordinat_dms`, `customIconUrl`) VALUES (1, 'Pos Uji', 'Pos SAR', 'Kendari', -4.0, 122.5, '04 00 00 S / 122 30 00 E', ?)")->execute([$actSarUnitIcon]);
    $db->prepare("INSERT INTO `Operasi` (`id_operasi`, `nama_operasi`, `jenis_kejadian`, `nama_pelapor`, `hubungan_pelapor`, `no_telp_pelapor`, `waktu_kejadian`, `waktu_lapor`, `waktu_berangkat`, `tim_berangkat`, `eta_tiba`, `lokasi_kejadian`, `koordinat`, `jarak`, `eta_lokasi`, `kronologi`, `jumlah_pob`, `unsur_terlibat`, `alut_palsar`, `faktor_penghambat`, `cuaca`, `gelombang`, `angin`, `status`, `full_text_wa`) VALUES (1, 'OPS UJI', 'Kapal', 'A', 'B', '081', NOW(), NOW(), NOW(), 'T1', NOW(), 'Kendari', '-4,122', '10', '30m', 'K', 2, 'U', 'A', '-', 'Cerah', 'Rendah', '5kt', 'AKTIF', 'WA')")->execute();
    $db->prepare("INSERT INTO `Renops` (`id_renops`, `id_operasi`, `hari_ke`, `tanggal_laporan`, `waktu_mulai_ops`, `cuaca`, `unsur_text`, `alut_text`, `full_text_wa`) VALUES (10, 1, '1', '2026-12-01', '2026-12-01 08:00:00', 'Cerah', 'U', 'A', 'WA')")->execute();
    $db->prepare("INSERT INTO `RenopsFoto` (`id_foto`, `id_renops`, `path`, `keterangan`) VALUES (1, 10, ?, 'Foto aktif')")->execute([$actRenopsFoto]);

    // Seluruh status RenopsDokumen (DRAF, DIGANTIKAN, TERBIT) harus terlindungi!
    $db->prepare("INSERT INTO `RenopsDokumen` (`id_dokumen`, `id_renops`, `id_operasi`, `versi`, `status`, `rev`, `konten_json`, `token`) VALUES
        (1, 10, 1, 0, 'DRAF', 1, ?, NULL),
        (2, 10, 1, 1, 'DIGANTIKAN', 0, ?, 'TOK_GANTI_000001'),
        (3, 10, 1, 2, 'TERBIT', 0, ?, 'TOK_TERBIT_00002')")->execute([
            json_encode(['peta' => ['path' => $actRenopsDraf]], JSON_UNESCAPED_SLASHES),
            json_encode(['peta' => ['path' => $actRenopsDigantikan]], JSON_UNESCAPED_SLASHES),
            json_encode(['peta' => ['path' => $actRenopsTerbit]], JSON_UNESCAPED_SLASHES),
        ]);

    // OperasiDokumentasi render, thumb, dan project_json lintas-domain
    $db->prepare("INSERT INTO `OperasiDokumentasi` (`id_dokumentasi`, `id_operasi`, `judul`, `media_type`, `file_path`, `thumb_path`, `project_json`) VALUES (1, 1, 'Kolase Video', 'video', ?, ?, ?)")->execute([
        $actDokRender,
        $actDokThumb,
        json_encode(['slots' => [['src' => 'https://app.qrsar.my.id/' . $actDokSrcEdit]]], JSON_UNESCAPED_SLASHES)
    ]);

    $db->prepare("INSERT INTO `DokumenPetaSnapshot` (`id_snapshot`, `id_operasi`, `jenis_dokumen`, `id_referensi`, `image_path`) VALUES (1, 1, 'renops', 10, ?)")->execute([$actSnap]);
    $db->prepare("INSERT INTO `BraSar` (`id_bra`, `kategori`, `no_bra`, `nomor_urut`, `satker_kode`, `bulan_tahun`, `id_operasi`, `nama_operasi`, `derajat`, `dari`, `aksi`, `perihal`, `tanggal_waktu`, `twu`, `twb`, `pengirim`, `nama_smc`, `pangkat_smc`, `jabatan_smc`, `logo_url`, `created_at`) VALUES (1, 'KEJADIAN', 'BRA-UJI-1', 1, 'KDI', 'XII/2026', 1, 'OPS UJI', 'SEGERA', 'KDI', 'ALL', 'Perihal', '01', '01', '01', 'KDI', 'SMC', 'P', 'J', ?, '2026-12-01 08:00:00')")->execute([$actBraLogo]);
    $db->prepare("INSERT INTO `GisPoint` (`id`, `lat`, `lng`, `label`, `pointType`, `description`, `customIconUrl`, `id_operasi`) VALUES ('pt_1', -4.0, 122.5, 'P1', 'custom', 'Deskripsi P1', ?, 1)")->execute([$actGisPointIcon]);

    // Job render FFmpeg aktif di storage/tmp_dok_jobs
    $jobsDir = STORAGE_DIR . '/tmp_dok_jobs';
    @mkdir($jobsDir, 0775, true);
    $jobJsonPath = $jobsDir . "/test_job_{$token}.json";
    $tmpArtifacts[] = $jobJsonPath;
    file_put_contents($jobJsonPath, json_encode(['status' => 'running', 'sources' => [$actRenderJobSrc]]));

    // 3. Jalankan scanOrphans()
    $scan = BackupOrphanMediaService::scanOrphans();
    $orphanPaths = array_column($scan['orphans'], 'path');
    $orphanMap = [];
    foreach ($scan['orphans'] as $o) $orphanMap[$o['path']] = $o;

    $mustBeProtected = [
        $actRenopsTerbit, $actRenopsDigantikan, $actRenopsDraf,
        $actRenopsFoto, $actDokRender, $actDokThumb, $actDokSrcEdit,
        $actSnap, $actLogo, $actAvatar, $actBraLogo, $actSarUnitIcon,
        $actGisPointIcon, $actIconGallery, $actRenderJobSrc, $recentStudioDraft,
    ];
    $anyFalsePositive = false;
    foreach ($mustBeProtected as $pp) {
        if (in_array($pp, $orphanPaths, true)) {
            $anyFalsePositive = true;
            echo "   [DEBUG FALSE POSITIVE] {$pp}\n";
        }
    }
    assertOm(!$anyFalsePositive, 'Seluruh 16 berkas aktif/terbit/galeri ikon/job aktif/<24j TIDAK PERNAH masuk daftar yatim');
    assertOm(
        isset($orphanMap[$orpOldSrcVideo], $orphanMap[$orpOldDokPng], $orphanMap[$orpMapSnap], $orphanMap[$orpDocPdfImg]),
        'Keempat berkas yatim terverifikasi terdeteksi akurat (termasuk src_20261125 ber-mtime baru)'
    );
    assertOm(($orphanMap[$orpDocPdfImg]['default_selected'] ?? true) === false, 'Item yatim di folder renops_dokumen berstatus default_selected=false demi kehati-hatian ekstra');
    assertOm(($orphanMap[$orpOldSrcVideo]['default_selected'] ?? false) === true, 'Item yatim src_* lama berstatus default_selected=true');

    // 4. Uji Active-Only Backup Export
    $activeZipPath = sys_get_temp_dir() . "/qrsar_active_only_{$token}.zip";
    $tmpArtifacts[] = $activeZipPath;
    $activeZipRes = BackupArchiveService::createBackupArchive('full', $activeZipPath, true);
    $za = new ZipArchive();
    $za->open($activeZipPath);
    $zipHasTerbit = ($za->locateName('files/' . $actRenopsTerbit) !== false);
    $zipHasEditSrc = ($za->locateName('files/' . $actDokSrcEdit) !== false);
    $zipHasIcon = ($za->locateName('files/' . $actIconGallery) !== false);
    $zipExcludesOrphan = ($za->locateName('files/' . $orpOldSrcVideo) === false) && ($za->locateName('files/' . $orpOldDokPng) === false);
    $za->close();
    assertOm($zipHasTerbit && $zipHasEditSrc && $zipHasIcon, 'Ekspor active_only=true tetap menyertakan 100% berkas aktif, dokumen terbit, sumber edit, dan galeri ikon');
    assertOm($zipExcludesOrphan && ($activeZipRes['manifest']['excluded_orphans']['count'] ?? 0) >= 4, 'Ekspor active_only=true mengecualikan berkas yatim dari paket ZIP');

    // 5. Uji cleanupOrphans(): menolak path berbahaya, aktif, ikon, dan berkas yang baru direferensikan (live re-check)
    $db->prepare("UPDATE `AppSettings` SET `logo_url_2` = ? WHERE `id` = 1")->execute([$orpBecomeActive]);

    $cleanupRes = BackupOrphanMediaService::cleanupOrphans([
        $orpOldSrcVideo,
        $orpOldDokPng,
        $orpMapSnap,
        $orpBecomeActive,        // Harus dilewati oleh live re-scan!
        $actRenopsTerbit,        // Harus ditolak!
        $actDokSrcEdit,          // Harus ditolak!
        $actIconGallery,         // Harus ditolak!
        $recentStudioDraft,      // Harus ditolak (< 24h)!
        'uploads/../config/app.php', // Harus ditolak!
        'uploads/index.php',     // Harus ditolak!
    ]);

    assertOm(
        $cleanupRes['deleted_count'] === 3 &&
        !is_file(ROOT_DIR . '/' . $orpOldSrcVideo) &&
        !is_file(ROOT_DIR . '/' . $orpOldDokPng) &&
        !is_file(ROOT_DIR . '/' . $orpMapSnap),
        'cleanupOrphans menghapus hanya 3 berkas yatim yang sah dan disetujui'
    );
    assertOm(
        $cleanupRes['skipped_count'] === 7 &&
        is_file(ROOT_DIR . '/' . $orpBecomeActive) &&
        is_file(ROOT_DIR . '/' . $actRenopsTerbit) &&
        is_file(ROOT_DIR . '/' . $actDokSrcEdit) &&
        is_file(ROOT_DIR . '/' . $actIconGallery) &&
        is_file(ROOT_DIR . '/' . $recentStudioDraft) &&
        is_file(ROOT_DIR . '/uploads/index.php'),
        'cleanupOrphans menolak seluruh path aktif, terbit, ikon, draf <24j, traversal, maupun yatim yang baru saja tertaut ke DB'
    );
    assertOm($cleanupRes['freed_bytes'] > 1000, 'cleanupOrphans melaporkan total byte yang dihemat dengan akurat');
} finally {
    $cleanup();
}

echo "\nRingkasan: {$passed}/{$total} lulus.\n";
exit($passed === $total ? 0 : 1);
