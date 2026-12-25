<?php
/**
 * Test Suite: Modul Siaga SAR Khusus (Pendekatan A)
 * - Schema & seed 7 posko (KPP Kendari + KN. SAR Pacitan -> PDF #1)
 * - Smart Parse WA (terminal, bandara, pelabuhan)
 * - Multi-shift aggregation (max potensi/alut, sum bandara, append kapal, dedup kolase)
 * - Composer WA Unit, WA Gabungan (I-VII, *H-7*), resolveDocument() Bagian A-D + auto-pull Operasi/Korban
 * - Draft optimistic lock (rev), publish v1 -> v2 (DIGANTIKAN), frozen collages & HMAC token
 * - Proteksi berkas terbit pada BackupOrphanMediaService::scanOrphans()
 * - Render HTML Partial A4 Portrait + Smoke PDF Chromium (jika tersedia)
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses Ditolak: hanya CLI.' . PHP_EOL);
}

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$total = 0;

function assertSk(bool $cond, string $msg): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo " [PASS] {$msg}\n";
    } else {
        echo " [FAIL] {$msg}\n";
    }
}

echo "=== TEST MODUL SIAGA SAR KHUSUS ===\n\n";

$db = getDB();
SiagaKhususModel::ensureSchemaUpdated(true);
$initialSqlDump = BackupService::generateSQLDump();
$createdFiles = [];
$backupDir = STORAGE_DIR . '/backups';
$preSnapshots = array_flip(glob($backupDir . '/*.sql') ?: []);
$skDocDir = ROOT_DIR . '/uploads/siaga_khusus_dokumen';
$preFrozen = array_flip(glob($skDocDir . '/*') ?: []);
$skUpDir = ROOT_DIR . '/uploads/siaga_khusus';
$preUploads = array_flip(glob($skUpDir . '/*') ?: []);

$makeTinyPng = static function (string $rel) use (&$createdFiles): string {
    $abs = ROOT_DIR . '/' . $rel;
    @mkdir(dirname($abs), 0755, true);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    file_put_contents($abs, $png);
    $createdFiles[] = $abs;
    return $rel;
};

try {
    // 1. Periode & Seed 7 Posko
    $idPeriode = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Siaga SAR Khusus Nataru 2026/2027',
        'judul_dokumen' => 'SIAGA SAR KHUSUS NATAL 2026 DAN TAHUN BARU 2027',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-04',
        'tanggal_puncak' => '2026-12-25',
        'pejabat_nama' => 'Amiruddin A.S., S.Sos.',
        'pejabat_pangkat' => 'Pembina (IV/a)',
        'pejabat_jabatan' => 'Kepala Kantor Pencarian dan Pertolongan Kendari',
    ], 'test_user');
    assertSk($idPeriode > 0, 'Periode Siaga Khusus berhasil dibuat');

    $poskos = SiagaKhususModel::getPoskos($idPeriode, true);
    assertSk(count($poskos) === 7, 'Seed default membuat tepat 7 posko KPP Kendari');

    $kpp = $poskos[0] ?? [];
    $pacitan = $poskos[5] ?? [];
    assertSk(
        (int)($kpp['grup_pdf_no'] ?? 0) === 1 && (int)($pacitan['grup_pdf_no'] ?? 0) === 1,
        'KPP Kendari (I) dan KN. SAR Pacitan (VI) sama-sama memetakan ke grup_pdf_no = 1'
    );

    // 2. Smart Parse WA: Terminal, Bandara, Pelabuhan
    $waTerminal = <<<TXT
LAP. KEGIATAN Siaga SAR Khusus Nataru 2026/2027
(POS SAR KONAWE UTARA)
Kamis, 18 Desember 2026
Tempat : Terminal Lahimbua Kec. Andowia Kab. Konawe Utara
Waktu : 08.00 - 16.00 WITA
Kegiatan :
1. 08.00: Apel pagi dan pengecekan peralatan
2. 10.30: Patroli area terminal
Potensi Yang Terlibat :
1. Basarnas : 5 Org
2. TNI : 2 Org
UPDATE :
Arus lalu lintas terpantau lancar dan terkendali.
Regu / Tim : Regu Alfa
- Budi Santoso
- Andi Wijaya
ALUT DAN PALSAR YANG DIGUNAKAN :
1. Rescue Car : 1 Unit
Cuaca : Cerah Berawan
TXT;
    $pTerm = SiagaKhususWaParserService::parse($waTerminal, $poskos);
    assertSk(($pTerm['update_mode'] ?? '') === 'terminal', 'Parser mengenali mode terminal');
    assertSk((int)($pTerm['matched_posko_id'] ?? 0) === (int)($poskos[3]['id_posko'] ?? -1), 'Parser mencocokkan Pos SAR Konawe Utara');
    assertSk(count($pTerm['timeline'] ?? []) >= 2 && count($pTerm['potensi'] ?? []) >= 2, 'Parser mengekstrak timeline & potensi terminal');

    $waBandara = <<<TXT
(KANTOR PENCARIAN DAN PERTOLONGAN KENDARI)
POSKO : BANDARA HALUOLEO KENDARI
Kamis, 18 Desember 2026
Waktu : 08.00 - 14.00 WITA
UPDATE :
KEDATANGAN :
Pesawat : 5 Unit
Penumpang : 620 Org
KEBERANGKATAN :
Pesawat : 4 Unit
Penumpang : 510 Org
EXTRA FLIGHT :
Pesawat : -
Penumpang : -
Potensi Yang Terlibat :
1. Basarnas : 6 Org
TXT;
    $pBand = SiagaKhususWaParserService::parse($waBandara, $poskos);
    assertSk(($pBand['update_mode'] ?? '') === 'bandara', 'Parser mengenali mode bandara');
    assertSk(
        (string)($pBand['update']['kedatangan_pesawat'] ?? '') === '5'
        && (string)($pBand['update']['keberangkatan_penumpang'] ?? '') === '510',
        'Parser mengekstrak jumlah pesawat & penumpang bandara'
    );

    $waPelabuhan = <<<TXT
(KN. SAR PACITAN)
Waktu : 08.00 - 15.00 WITA
UPDATE :
> Jumlah Kapal Tiba & Berangkat : 1 Unit
- KM. Jetliner (Kendari - Raha)
Berangkat : 10.00 WITA
Penumpang naik : 150 orang
Penumpang turun : 40 orang
Kendaraan : 12 unit
Potensi Yang Terlibat :
1. Basarnas : 8 Org
ALUT DAN PALSAR YANG DIGUNAKAN :
1. KN. SAR Pacitan : 1 Unit
TXT;
    $pPel = SiagaKhususWaParserService::parse($waPelabuhan, $poskos);
    assertSk(($pPel['update_mode'] ?? '') === 'pelabuhan', 'Parser mengenali mode pelabuhan');
    assertSk(count($pPel['update']['kapal'] ?? []) === 1, 'Parser mengekstrak baris kapal pelabuhan');

    // 3. Simpan Multi-Shift untuk KPP Kendari (Bandara) + KN. SAR Pacitan + Kolaka + Konut
    $relKolase1 = $makeTinyPng('uploads/siaga_khusus/test_kolase_1_' . bin2hex(random_bytes(3)) . '.png');
    $relKolase2 = $makeTinyPng('uploads/siaga_khusus/test_kolase_2_' . bin2hex(random_bytes(3)) . '.png');

    $tgl = '2026-12-18';
    $lapKpp1 = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $kpp['id_posko'],
        'tanggal' => $tgl,
        'shift_ke' => 1,
        'shift_label' => 'Shift Pagi',
        'waktu_mulai' => '08.00',
        'waktu_selesai' => '14.00',
        'tempat' => 'Bandara Halu Oleo Kendari',
        'timeline' => [['jam' => '08.00', 'uraian' => 'Apel pagi']],
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 6], ['instansi' => 'Avsec', 'jumlah' => 4]],
        'update_mode' => 'bandara',
        'update' => ['kedatangan_pesawat' => '5', 'kedatangan_penumpang' => '600', 'keberangkatan_pesawat' => '4', 'keberangkatan_penumpang' => '450'],
        'alut' => [['nama' => 'Rescue Truck', 'jumlah' => 1, 'satuan' => 'Unit']],
        'dokumentasi' => [['path' => $relKolase1, 'lokasi' => 'Bandara Halu Oleo', 'judul' => 'Kolase Bandara']],
    ], 'test_user');

    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $kpp['id_posko'],
        'tanggal' => $tgl,
        'shift_ke' => 2,
        'shift_label' => 'Shift Sore',
        'waktu_mulai' => '14.00',
        'waktu_selesai' => '20.00',
        'tempat' => 'Bandara Halu Oleo Kendari',
        'timeline' => [['jam' => '15.00', 'uraian' => 'Pemantauan sore']],
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 6], ['instansi' => 'Avsec', 'jumlah' => 5]],
        'update_mode' => 'bandara',
        'update' => ['kedatangan_pesawat' => '3', 'kedatangan_penumpang' => '320', 'keberangkatan_pesawat' => '2', 'keberangkatan_penumpang' => '210'],
        'alut' => [['nama' => 'Rescue Truck', 'jumlah' => 1, 'satuan' => 'Unit']],
        'dokumentasi' => [['path' => $relKolase1, 'lokasi' => 'Bandara Halu Oleo', 'judul' => 'Kolase Bandara']], // duplikat path
    ], 'test_user');

    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $pacitan['id_posko'],
        'tanggal' => $tgl,
        'shift_ke' => 1,
        'shift_label' => 'Shift 1',
        'waktu_mulai' => '08.30',
        'waktu_selesai' => '17.00',
        'tempat' => 'Pelabuhan Nusantara Kendari',
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 8]],
        'update_mode' => 'pelabuhan',
        'update' => ['kapal' => [['nama' => 'KM. Jetliner', 'status' => 'Berangkat', 'jam' => '10.00', 'rute' => 'Kendari-Raha', 'naik' => '120']]],
        'alut' => [['nama' => 'KN. SAR Pacitan', 'jumlah' => 1, 'satuan' => 'Unit']],
        'dokumentasi' => [['path' => $relKolase2, 'lokasi' => 'Pelabuhan Nusantara', 'judul' => 'Kolase Pacitan']],
    ], 'test_user');

    $allLap = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tgl);
    $kppShifts = array_values(array_filter($allLap, static fn($r) => (int)$r['id_posko'] === (int)$kpp['id_posko']));
    $aggKpp = SiagaKhususComposerService::aggregatePoskoShifts($kpp, $kppShifts);

    assertSk($aggKpp !== null && (int)$aggKpp['shift_count'] === 2, 'Aggregate menggabungkan 2 shift KPP Kendari');
    assertSk((string)$aggKpp['update']['kedatangan_pesawat'] === '8' && (string)$aggKpp['update']['kedatangan_penumpang'] === '920', 'Mode bandara menjumlah pesawat & penumpang lintas shift');
    assertSk((int)$aggKpp['basarnas_count'] === 6, 'Potensi Basarnas memakai nilai MAX (6, bukan 12 ganda)');
    assertSk(count($aggKpp['dokumentasi']) === 1, 'Kolase dengan path sama di-deduplikasi');

    // 4. WA Unit & WA Gabungan
    $periode = SiagaKhususModel::getPeriodeById($idPeriode);
    $waUnit = SiagaKhususComposerService::formatWaUnit($periode, $kpp, SiagaKhususModel::getLaporanById($lapKpp1));
    $waGab = SiagaKhususComposerService::formatWaGabungan($periode, $tgl, $poskos, $allLap);
    assertSk(
        str_contains($waUnit, 'LAPORAN KEGIATAN')
        && stripos($waUnit, 'BANDARA') !== false
        && !str_contains($waUnit, 'Yth : Ka. Basarnas'),
        'WA Unit memakai format standar siap impor tanpa header formal Ka. Basarnas'
    );
    assertSk(
        str_contains($waGab, '*H-7*') && str_contains($waGab, '*I. ') && str_contains($waGab, '*VII. '),
        'WA Gabungan memuat label *H-7* dan blok Romawi I sampai VII'
    );

    // 5. Operasi aktif + Korban untuk Bagian C
    $db->prepare("INSERT INTO Operasi (
            nama_operasi, jenis_kejadian, nama_pelapor, hubungan_pelapor, no_telp_pelapor,
            waktu_kejadian, waktu_lapor, waktu_berangkat, tim_berangkat, eta_tiba,
            lokasi_kejadian, koordinat, jarak, eta_lokasi, kronologi, jumlah_pob,
            unsur_terlibat, alut_palsar, faktor_penghambat, cuaca, gelombang, angin, status, full_text_wa
        ) VALUES (?, ?, 'Pelapor Test', 'Warga', '08123', '2026-12-17 09:00:00', '2026-12-17 10:00:00', '2026-12-17 10:15:00', 'Tim Rescue', '2026-12-17 11:00:00', ?, '-4.0,122.5', '10 NM', '45 Menit', 'Test kronologi', 2, 'Basarnas', 'RB 307', 'Nihil', 'Cerah', 'Tenang', 'Tenang', 'OPEN', 'Test WA')")
        ->execute(['OPS TEST SIAGA', 'KECELAKAAN KAPAL', 'Perairan Kendari']);
    $opId = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO Korban (id_operasi, nama_korban, umur, jk, alamat, status_korban) VALUES (?, 'Korban A', '30', 'L', 'Kendari', 'SELAMAT'), (?, 'Korban B', '25', 'L', 'Kendari', 'HILANG')")
        ->execute([$opId, $opId]);

    $docBefore = SiagaKhususComposerService::resolveDocument($idPeriode, $tgl);
    assertSk(count($docBefore['bagian_a']) === 6, 'PDF Tabel A mengelompokkan 7 posko menjadi 6 baris (KPP + KN Pacitan = No. 1)');
    assertSk(count($docBefore['bagian_b'][0]['sub_posko']) === 2, 'PDF Tabel B No. 1 memiliki 2 sub-posko (Bandara + Pacitan)');
    assertSk(count($docBefore['bagian_d']) === 2, 'PDF Bagian D mengumpulkan 2 kolase unik');

    $foundOp = false;
    foreach ($docBefore['bagian_c'] as $grpC) {
        if ($grpC['kategori'] === 'KECELAKAAN KAPAL') {
            foreach ($grpC['items'] as $it) {
                if ((int)$it['id_operasi'] === $opId && (int)$it['korban']['s'] === 1 && (int)$it['korban']['h'] === 1) {
                    $foundOp = true;
                }
            }
        }
    }
    assertSk($foundOp, 'Bagian C otomatis menarik Operasi aktif & hitungan Korban (S/H)');

    // 6. Draft Optimistic Lock (rev)
    $rev1 = SiagaKhususDokumenModel::saveDraft($idPeriode, $tgl, [
        'sections' => ['catatan_tambahan' => 'Catatan evaluasi H-7'],
        'siaga_khusus_map' => [(string)$opId => 'YA'],
    ], 0);
    assertSk($rev1 === 1, 'Simpan draf pertama menaikkan rev ke 1');

    $stale = SiagaKhususDokumenModel::saveDraft($idPeriode, $tgl, ['sections' => ['catatan_tambahan' => 'Stale']], 0);
    assertSk($stale === null, 'Simpan draf dengan rev usang ditolak (optimistic lock)');

    // 7. Publish v1 -> Frozen Collages -> v2 (v1 DIGANTIKAN)
    $pub1 = SiagaKhususPublisherService::publish($idPeriode, $tgl, 'test_user', 1);
    assertSk(
        is_array($pub1) && (int)$pub1['versi'] === 1 && preg_match('/^[0-9A-F]{16}$/', (string)$pub1['token']) === 1,
        'Terbit v1 menghasilkan token HMAC 16-hex huruf besar'
    );
    $v1Row = SiagaKhususDokumenModel::findByToken((string)$pub1['token']);
    assertSk($v1Row !== null && ($v1Row['status'] ?? '') === 'TERBIT', 'v1 berstatus TERBIT dan dapat dicari via token');
    $frozenPath1 = (string)($v1Row['konten']['bagian_d'][0]['path'] ?? '');
    assertSk(
        str_starts_with($frozenPath1, 'uploads/siaga_khusus_dokumen/') && is_file(ROOT_DIR . '/' . $frozenPath1),
        'Kolase Bagian D dibekukan ke uploads/siaga_khusus_dokumen/'
    );
    assertSk(!SiagaKhususPublisherService::hasUnpublishedChanges($idPeriode, $tgl), 'hasUnpublishedChanges() false tepat setelah terbit');

    // Simpan perubahan draf lalu cek dirty flag & terbit v2
    $rev2 = SiagaKhususDokumenModel::saveDraft($idPeriode, $tgl, ['sections' => ['catatan_tambahan' => 'Revisi H-7 v2']], 1);
    assertSk($rev2 === 2 && SiagaKhususPublisherService::hasUnpublishedChanges($idPeriode, $tgl), 'Perubahan draf memicu hasUnpublishedChanges() = true');

    $pub2 = SiagaKhususPublisherService::publish($idPeriode, $tgl, 'test_user', 2);
    $v1After = SiagaKhususDokumenModel::findByToken((string)$pub1['token']);
    $v2Row = SiagaKhususDokumenModel::findByToken((string)$pub2['token']);
    assertSk(
        (int)($pub2['versi'] ?? 0) === 2 && ($v1After['status'] ?? '') === 'DIGANTIKAN' && ($v2Row['status'] ?? '') === 'TERBIT',
        'Terbit v2 otomatis menandai v1 sebagai DIGANTIKAN'
    );

    // 8. BackupOrphanMediaService melindungi berkas terbit SiagaKhususDokumen
    $orphanRel = $makeTinyPng('uploads/siaga_khusus_dokumen/deadbeef000011112222333344445555.png');
    $scan = BackupOrphanMediaService::scanOrphans(0, 0);
    $orphanPaths = array_column($scan['orphans'] ?? [], 'path');
    assertSk(!in_array($frozenPath1, $orphanPaths, true), 'Orphan scanner MELINDUNGI kolase beku dokumen terbit Siaga Khusus');
    $dummyItem = null;
    foreach (($scan['orphans'] ?? []) as $it) {
        if (($it['path'] ?? '') === $orphanRel) {
            $dummyItem = $it;
            break;
        }
    }
    assertSk(
        $dummyItem !== null && ($dummyItem['default_selected'] ?? true) === false,
        'Berkas tak ter-referensi di siaga_khusus_dokumen berstatus default_selected = false (fail-closed)'
    );

    // 9. Render partial dokumen_sheet.php tanpa warning/error
    $doc = $v2Row['konten'];
    $mode = 'final';
    $qrUrl = SiagaKhususPublisherService::verifyUrl($v2Row);
    $versiLabel = 'v2';
    ob_start();
    include VIEWS_DIR . '/siaga_khusus/partials/dokumen_sheet.php';
    $renderedHtml = (string)ob_get_clean();
    assertSk(
        str_contains($renderedHtml, 'A. Mobile Rescue Team')
        && str_contains($renderedHtml, 'B. Posko Siaga SAR')
        && str_contains($renderedHtml, 'C. Pelaksanaan Operasi SAR')
        && str_contains($renderedHtml, 'D. DOKUMENTASI')
        && str_contains($renderedHtml, 'H-7'),
        'Partial dokumen_sheet.php merender lengkap Bagian A-D dan label H-7'
    );
    assertSk(str_contains($renderedHtml, 'data-qr-url='), 'Blok tanda tangan menampilkan QR Code verifikasi tanpa upload TTD');

    // 10. Smoke test PDF Chromium (jika tersedia)
    $pdfBytes = SiagaKhususPublisherService::renderHtmlToPdf('<!doctype html><html><body>' . $renderedHtml . '</body></html>');
    if ($pdfBytes !== null) {
        assertSk(str_starts_with($pdfBytes, '%PDF-') && strlen($pdfBytes) > 5000, 'ChromePdfService menghasilkan PDF A4 Portrait valid');
    } else {
        echo " [SKIP] Chrome binary tidak tersedia di CLI untuk smoke PDF.\n";
    }

    // === V2 REVIEW ENHANCEMENTS TESTS ===
    // 11. Urutan Logo Kop (#1), Tabel Metadata 3-Baris Putih Polos (#2), Bullet UL (#7)
    $leftLogoPos = strpos($renderedHtml, getAppLogo2DataUri());
    $rightLogoPos = strpos($renderedHtml, getAppLogoDataUri());
    assertSk(
        $leftLogoPos !== false && $rightLogoPos !== false && $leftLogoPos < $rightLogoPos,
        'V2 #1: Logo kop biru (getAppLogo2DataUri) di kiri, logo kuning (getAppLogoDataUri) di kanan'
    );
    $metaTblHtml = '';
    if (preg_match('/<table class="sk-meta-tbl">[\s\S]*?<\/table>/', $renderedHtml, $mm)) {
        $metaTblHtml = $mm[0];
    }
    assertSk(
        $metaTblHtml !== ''
        && str_contains($metaTblHtml, 'LAPORAN HARIAN')
        && str_contains($metaTblHtml, 'HARI/ TANGGAL')
        && str_contains($metaTblHtml, 'KANTOR SAR')
        && !str_contains($metaTblHtml, 'STATUS NASKAH')
        && !str_contains($metaTblHtml, '#fff7ed'),
        'V2 #2: Tabel metadata 3 baris polos putih tanpa STATUS NASKAH & tanpa warna latar'
    );
    assertSk(
        str_contains($renderedHtml, 'list-style-type: disc !important'),
        'V2 #7: CSS ul.sk-list memuat override list-style-type: disc !important'
    );

    // 12. Smart Parse Posko tidak tertipu rute kapal Bau-Bau pada laporan KN. SAR Pacitan (#4)
    $waPacitanWithBaubauRoute = <<<TXT
(KN. SAR PACITAN)
Waktu : 08.00 - 16.00 WITA
UPDATE :
Expres cantika 168
Berangkat Dari Pelabuhan Nusantara kendari: 08:00 wita
Tujuan: Raha-Bau"
Penumpang naik: 401 orang
Expres pricilia 88
Tujuan: Raha-Bau"
Penumpang naik: 172 orang
Regu / Tim : Alfa
- Heriyanto Patabang (Hadir)
- Jimat Gustiman (Cuti)
TXT;
    $pPac = SiagaKhususWaParserService::parse($waPacitanWithBaubauRoute, $poskos);
    assertSk(
        (int)($pPac['matched_posko_id'] ?? 0) === (int)$pacitan['id_posko'],
        'V2 #4: Laporan KN. SAR Pacitan berisi rute "Tujuan: Raha-Bau" tetap terdeteksi sebagai KN. SAR Pacitan'
    );
    assertSk(
        count($pPac['personil_kehadiran'] ?? []) === 2 && ($pPac['personil_kehadiran'][1]['status'] ?? '') === 'CUTI',
        'V2 #8: Parser mengekstrak status kehadiran (Cuti) dari daftar personil WA'
    );

    // 13. Smart Parse AI dengan mock HTTP client + fallback regex saat gagal (#5)
    AiHelper::setHttpClient(static function (string $url, array $headers, array $payload): array {
        return [
            'http_code' => 200,
            'error' => '',
            'body' => json_encode([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'matched_posko_id' => 999,
                    'tanggal' => '2026-12-18',
                    'tempat' => 'Pelabuhan Nusantara Kendari',
                    'update_mode' => 'pelabuhan',
                    'cuaca' => 'Berawan',
                ])]]]]],
                'choices' => [['message' => ['content' => json_encode([
                    'matched_posko_id' => 999,
                    'tanggal' => '2026-12-18',
                    'tempat' => 'Pelabuhan Nusantara Kendari',
                    'update_mode' => 'pelabuhan',
                    'cuaca' => 'Berawan',
                ])]]],
            ]),
        ];
    });
    $aiParse = AiHelper::parseSiagaKhususWa($waPacitanWithBaubauRoute, $poskos, (int)$pacitan['id_posko']);
    assertSk(
        (int)($aiParse['parsed']['matched_posko_id'] ?? 0) === (int)$pacitan['id_posko'],
        'V2 #5: AiHelper::parseSiagaKhususWa menghormati locked_posko_id'
    );
    AiHelper::setHttpClient(static fn(): array => ['http_code' => 500, 'body' => '', 'error' => 'timeout']);
    $aiFallback = AiHelper::parseSiagaKhususWa($waPacitanWithBaubauRoute, $poskos, (int)$pacitan['id_posko']);
    assertSk(
        ($aiFallback['engine'] ?? '') === 'regex_fallback' && (int)($aiFallback['parsed']['matched_posko_id'] ?? 0) === (int)$pacitan['id_posko'],
        'V2 #5: AiHelper::parseSiagaKhususWa otomatis fallback ke regex lokal bila API gagal'
    );
    AiHelper::setHttpClient(null);

    // 14. Sinkronisasi 2-Arah Editor Kertas -> Laporan Shift -> WA Gabungan (#3)
    $syncRes = SiagaKhususComposerService::applyInlineDocumentEdits($idPeriode, $tgl, [
        ['id_posko' => (int)$pacitan['id_posko'], 'field' => 'alut', 'value' => "- KN. SAR Pacitan (1 Unit)\n- Rubber Boat (2 Unit)"],
        ['id_posko' => (int)$pacitan['id_posko'], 'field' => 'potensi', 'value' => "- Basarnas: 12 Org\n- KSOP: 5 Org"],
    ], 'test_user');
    assertSk(
        in_array((int)$pacitan['id_posko'], $syncRes['synced_posko_ids'], true)
        && str_contains($syncRes['wa_gabungan'], 'Rubber Boat 2 Unit')
        && str_contains($syncRes['wa_gabungan'], 'KSOP : 5 Orang'),
        'V2 #3: Suntingan langsung di dokumen kertas otomatis memperbarui WA Gabungan'
    );

    // 15. Jadwal Nataru 2026/2027 Preset & Rekap WA Kehadiran (#8)
    $seedRes = SiagaKhususJadwalService::seedNataru2026Preset($idPeriode, true);
    assertSk(
        !empty($seedRes['seeded']) && (int)$seedRes['regu_count'] === 44 && (int)$seedRes['jadwal_count'] === 431,
        'V2 #8: Preset Nataru 2026/2027 memuat 44 regu & 431 entri piket'
    );
    $daily18 = SiagaKhususJadwalService::getDailyAttendance($idPeriode, '2026-12-18');
    $groupsByNo = [];
    foreach ($daily18['groups'] as $dg) {
        $groupsByNo[(int)$dg['grup_hadir_no']] = $dg;
    }
    assertSk(
        isset($groupsByNo[2]) && count($groupsByNo[2]['items']) === 12
        && in_array('ALFA', $groupsByNo[2]['regus_active'], true)
        && in_array('BRAVO', $groupsByNo[2]['regus_active'], true)
        && in_array('CHARLIE', $groupsByNo[2]['regus_active'], true),
        'V2 #8: Tanggal 2026-12-18 otomatis menampilkan 12 crew KN. SAR Pacitan (ALFA, BRAVO, CHARLIE)'
    );
    // Override status sakit & matikan 1 regu KPP
    SiagaKhususJadwalService::saveAttendanceBulk($idPeriode, '2026-12-18', [
        ['grup_hadir_no' => 1, 'nama' => 'Muhammad Abid Mujetahid', 'status' => 'SAKIT', 'keterangan' => 'sakit', 'is_included' => true],
        ['grup_hadir_no' => 2, 'nama' => 'Jimat Gustiman', 'status' => 'CUTI', 'keterangan' => 'Cuti', 'is_included' => true],
    ]);
    $daily18After = SiagaKhususJadwalService::getDailyAttendance($idPeriode, '2026-12-18');
    $waHad = SiagaKhususJadwalService::formatWaKehadiran($periode, '2026-12-18', $daily18After);
    $posKantor = strpos($waHad, '*I. KANTOR SAR*');
    $posPos = strpos($waHad, '*II. POS SAR*');
    $posUnit = strpos($waHad, '*III. UNIT SIAGA SAR*');
    assertSk(
        $posKantor !== false && $posPos !== false && $posUnit !== false
        && $posKantor < $posPos && $posPos < $posUnit
        && str_contains($waHad, 'Muhammad Abid Mujetahid❌ (sakit)')
        && str_contains($waHad, 'Jimat Gustiman❌ (Cuti)')
        && str_contains($waHad, '✅')
        && !str_contains($waHad, '☑️')
        && str_contains($waHad, '*2. KN SAR Pacitan (ALFA, BRAVO, CHARLIE) :*')
        && str_contains($waHad, 'Demikian Sebagai Laporan, Terima Kasih.'),
        'V2 #8: WA Rekap Kehadiran terkategorisasi (KANTOR/POS/UNIT) & merender status hadir ✅ / absen ❌ (keterangan)'
    );

    // 16. Impor Jadwal via applyImportedSchedule (#8)
    $impRes = SiagaKhususJadwalService::applyImportedSchedule($idPeriode, [
        'regus' => [[
            'grup_hadir_no' => 8,
            'grup_hadir_nama' => 'Pos Tambahan Uji',
            'sub_satuan' => 'Pos Uji',
            'nama_regu' => 'TEST1',
            'anggota' => [['nama' => 'Petugas Uji', 'peran' => 'Rescuer']],
            'jadwal' => [['tanggal' => '2026-12-18', 'kode_tugas' => 'SK']],
        ]],
    ], false);
    assertSk(
        (int)($impRes['regu_saved'] ?? 0) === 1 && (int)($impRes['jadwal_saved'] ?? 0) === 1,
        'V2 #8: applyImportedSchedule menyimpan regu & tanggal hasil impor AI'
    );

    // 17. Tipografi konsisten, justify pada keterangan, dan bebas newline bloat di dalam .sk-editable
    $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tgl);
    $mode = 'editor';
    $qrUrl = null;
    $versiLabel = 'DRAF';
    ob_start();
    include VIEWS_DIR . '/siaga_khusus/partials/dokumen_sheet.php';
    $editorHtml = (string)ob_get_clean();
    $hasBloatInEditable = false;
    if (preg_match_all('/<div[^>]*sk-editable[^>]*>([\s\S]*?)<\/div>/i', $editorHtml, $edMatches)) {
        foreach ($edMatches[1] as $inner) {
            if (str_contains($inner, "\n")) {
                $hasBloatInEditable = true;
                break;
            }
        }
    }
    assertSk(
        !$hasBloatInEditable
        && str_contains($editorHtml, '--sk-font-family: Arial, Helvetica, sans-serif;')
        && str_contains($editorHtml, '--sk-font-size: 8.5pt;')
        && str_contains($editorHtml, '--sk-line-height: 1.25;')
        && str_contains($editorHtml, 'text-align: justify')
        && str_contains($editorHtml, 'class="sk-j"'),
        'V3: Editor bebas newline bloat di .sk-editable, default CSS vars 8.5pt/1.25 Arial, & kolom Keterangan justify'
    );

    // 18. Multi-line "Cuaca :\nCerah Berawan" tidak bocor ke alut
    $waCuacaMultiline = <<<TXT
(KN. SAR PACITAN)
ALUT DAN PALSAR YANG DIGUNAKAN :
1. D-MAX KN.SAR PACITAN : 1 Unit
Cuaca :
Cerah Berawan
HASIL KEGIATAN :
Berjalan lancar.
TXT;
    $pCuaca = SiagaKhususWaParserService::parse($waCuacaMultiline, $poskos);
    $alutNames = array_map(static fn($a) => strtolower((string)($a['nama'] ?? '')), $pCuaca['alut'] ?? []);
    assertSk(
        ($pCuaca['cuaca'] ?? '') === 'Cerah Berawan'
        && !in_array('cuaca :', $alutNames, true)
        && !in_array('cerah berawan', $alutNames, true)
        && count($alutNames) === 1,
        'V3: Multi-line Cuaca terekstrak rapi dan tidak bocor ke daftar Alut'
    );

    // 19. getStudioDokumentasiOptions(null) memuat seluruh gambar + nama_operasi & menyaring video
    $imgStudioRel = $makeTinyPng('uploads/operasi_dokumentasi/test_studio_img_' . bin2hex(random_bytes(3)) . '.png');
    $db->prepare("INSERT INTO OperasiDokumentasi (id_operasi, judul, tanggal_label, media_type, file_path) VALUES (?, 'Kolase Uji List', 'Jumat, 18 Des 2026', 'image', ?)")
        ->execute([$opId, $imgStudioRel]);
    $db->prepare("INSERT INTO OperasiDokumentasi (id_operasi, judul, tanggal_label, media_type, file_path) VALUES (?, 'Video Uji Skip', 'Jumat, 18 Des 2026', 'video', 'uploads/operasi_dokumentasi/fake_video.mp4')")
        ->execute([$opId]);
    $studioAll = SiagaKhususModel::getStudioDokumentasiOptions(null);
    $foundImg = false;
    $foundVid = false;
    foreach ($studioAll as $st) {
        if (($st['path'] ?? '') === $imgStudioRel && ($st['nama_operasi'] ?? '') === 'OPS TEST SIAGA') {
            $foundImg = true;
        }
        if (str_contains((string)($st['path'] ?? ''), 'fake_video.mp4')) {
            $foundVid = true;
        }
    }
    assertSk($foundImg && !$foundVid, 'V4 #1: getStudioDokumentasiOptions(null) mengembalikan gambar + nama_operasi & melewati video');

    // 20. manageLaporanDokumentasi() per Tim/Shift (auto-create shift 1, dedup, update, remove tanpa hapus file disk)
    $emptyPoskoId = (int)$poskos[6]['id_posko']; // Pos SAR Wakatobi (belum ada shift pada $tgl)
    $att1 = SiagaKhususModel::manageLaporanDokumentasi($idPeriode, $tgl, $emptyPoskoId, null, 'attach', [
        'path' => $imgStudioRel,
        'lokasi' => 'Pelabuhan Wanci',
        'judul' => 'Kolase Uji Wanci',
        'source' => 'studio',
    ], 'test_user');
    $attDedup = SiagaKhususModel::manageLaporanDokumentasi($idPeriode, $tgl, $emptyPoskoId, (int)$att1['id_laporan'], 'attach', [
        'path' => $imgStudioRel,
        'lokasi' => 'Pelabuhan Wanci Duplikat',
        'source' => 'studio',
    ], 'test_user');
    assertSk(
        (int)$att1['id_laporan'] > 0 && count($attDedup['dokumentasi']) === 1,
        'V4 #2: Attach pada posko kosong membuat Shift 1 otomatis & menduplikasi path dengan aman'
    );
    $updRes = SiagaKhususModel::manageLaporanDokumentasi($idPeriode, $tgl, $emptyPoskoId, (int)$att1['id_laporan'], 'update', [
        'path' => $imgStudioRel,
        'lokasi' => 'Pelabuhan Wanci Baru',
        'judul' => 'Kolase Revisi',
    ], 'test_user');
    $docAfterAtt = SiagaKhususComposerService::resolveDocument($idPeriode, $tgl);
    $foundInBagD = false;
    foreach (($docAfterAtt['bagian_d'] ?? []) as $bd) {
        if (($bd['path'] ?? '') === $imgStudioRel && ($bd['lokasi'] ?? '') === 'Pelabuhan Wanci Baru') {
            $foundInBagD = true;
        }
    }
    assertSk($foundInBagD, 'V4 #2: Update lokasi/judul dokumentasi dari editor tercermin langsung di Bagian D');
    $rmRes = SiagaKhususModel::manageLaporanDokumentasi($idPeriode, $tgl, $emptyPoskoId, (int)$att1['id_laporan'], 'remove', [
        'path' => $imgStudioRel,
    ], 'test_user');
    assertSk(
        count($rmRes['dokumentasi']) === 0 && is_file(ROOT_DIR . '/' . $imgStudioRel),
        'V4 #2: Remove melepas lampiran dari shift tanpa menghapus berkas asli Studio di disk'
    );

    // === V5 EDITABLE PAPER TEXT + FLOATING FORMAT TOOLBAR & STYLE SANITIZER ===
    // 1. Sanitasi style whitelist & blokir XSS/CSS injection
    $sanitized = SiagaKhususDokumenModel::sanitizeStyles([
        'global' => [
            'fontFamily' => 'Times New Roman',
            'fontSizePt' => 999,
            'lineHeight' => 1.4,
            'fontWeight' => 'bold', // harus dibuang di global
        ],
        'elements' => [
            'b_penutup_' . $kpp['id_posko'] => [
                'fontFamily' => 'Georgia',
                'fontSizePt' => 9.5,
                'fontWeight' => 'bold',
                'fontStyle' => 'italic',
                'textDecoration' => 'underline',
                'textAlign' => 'justify',
                'lineHeight' => 1.5,
            ],
            'evil;drop' => ['fontFamily' => 'Arial'],
            'xss_test' => [
                'fontFamily' => 'Arial; background:url(javascript:alert(1))',
                'textAlign' => 'expression(alert(1))',
                'fontWeight' => '900;color:red',
            ],
        ],
    ]);
    $penutupStyleKey = 'b_penutup_' . $kpp['id_posko'];
    assertSk(
        ($sanitized['global']['fontFamily'] ?? '') === 'Times New Roman'
        && (float)($sanitized['global']['fontSizePt'] ?? 0) === 20.0
        && !isset($sanitized['global']['fontWeight'])
        && ($sanitized['elements'][$penutupStyleKey]['fontFamily'] ?? '') === 'Georgia'
        && ($sanitized['elements'][$penutupStyleKey]['textAlign'] ?? '') === 'justify'
        && !isset($sanitized['elements']['evil;drop'])
        && !isset($sanitized['elements']['xss_test']),
        'V5 #1: sanitizeStyles meloloskan gaya whitelist, clamp fontSizePt, dan menolak injeksi CSS/XSS'
    );
    $safeCss = SiagaKhususDokumenModel::stylePropsToCss($sanitized['elements'][$penutupStyleKey]);
    assertSk(
        str_contains($safeCss, "font-family:Georgia, serif;")
        && str_contains($safeCss, 'font-size:9.5pt;')
        && str_contains($safeCss, 'font-weight:700;')
        && str_contains($safeCss, 'font-style:italic;')
        && str_contains($safeCss, 'text-decoration:underline;')
        && str_contains($safeCss, 'text-align:justify;')
        && str_contains($safeCss, 'text-justify:inter-word;'),
        'V5 #1: stylePropsToCss menghasilkan deklarasi CSS inline yang aman & lengkap'
    );

    // 2. Simpan override teks (catatan_penutup_map + text_overrides) & styles ke Draf -> resolveDocument -> TERBIT
    $draftCur = SiagaKhususDokumenModel::getDraft($idPeriode, $tgl);
    $revBeforeV5 = $draftCur ? (int)$draftCur['rev'] : 0;
    $customPenutup = 'Kegiatan PAM Khusus Nataru Berjalan Aman, Lancar, dan Terkendali (Suntingan Uji).';
    $revV5 = SiagaKhususDokumenModel::saveDraft($idPeriode, $tgl, [
        'sections' => [
            'catatan_penutup_map' => [
                (string)$kpp['id_posko'] => $customPenutup,
                (string)$pacitan['id_posko'] => '', // uji clear menjadi kosong (tidak fallback)
            ],
            'text_overrides' => [
                'kop_sub1' => 'SIAGA KHUSUS UJI EDIT',
                'meta_hari' => 'H-7 REV',
                'pen_nama' => 'Pejabat Uji Langsung',
                'a_personil_1' => "• Tim Rescue A (5 Org)\n- Tim Rescue B (4 Org)",
            ],
        ],
        'styles' => $sanitized,
    ], $revBeforeV5);
    assertSk($revV5 === $revBeforeV5 + 1, 'V5 #2: saveDraft menyimpan catatan_penutup_map, text_overrides, dan styles');

    // 3. Sinkronisasi 2-arah edit langsung Bagian D (dok_lokasi & dok_judul)
    $syncD = SiagaKhususComposerService::applyInlineDocumentEdits($idPeriode, $tgl, [
        [
            'id_posko' => (int)$kpp['id_posko'],
            'path' => $relKolase1,
            'field' => 'dok_lokasi',
            'value' => 'LOKASI : Terminal Bandara Halu Oleo Baru',
        ],
        [
            'id_posko' => (int)$kpp['id_posko'],
            'path' => $relKolase1,
            'field' => 'dok_judul',
            'value' => 'Keterangan Uji Kolase 1',
        ],
        [
            'id_posko' => (int)$pacitan['id_posko'],
            'path' => $relKolase2,
            'field' => 'dok_judul',
            'value' => '',
        ],
    ], 'test_user');
    assertSk(
        in_array((int)$kpp['id_posko'], $syncD['synced_posko_ids'], true)
        && in_array((int)$pacitan['id_posko'], $syncD['synced_posko_ids'], true),
        'V5 #3: applyInlineDocumentEdits menyinkronkan dok_lokasi & dok_judul ke laporan shift'
    );

    $docV5 = SiagaKhususComposerService::resolveDocument($idPeriode, $tgl);
    $foundKppPenutup = '';
    $foundPacPenutup = 'SENTINEL';
    foreach (($docV5['bagian_b'][0]['sub_posko'] ?? []) as $sp) {
        if ((int)$sp['id_posko'] === (int)$kpp['id_posko']) $foundKppPenutup = (string)$sp['catatan_penutup'];
        if ((int)$sp['id_posko'] === (int)$pacitan['id_posko']) $foundPacPenutup = (string)$sp['catatan_penutup'];
    }
    $dok1 = null;
    $dok2 = null;
    foreach (($docV5['bagian_d'] ?? []) as $bd) {
        if (($bd['path'] ?? '') === $relKolase1) $dok1 = $bd;
        if (($bd['path'] ?? '') === $relKolase2) $dok2 = $bd;
    }
    assertSk(
        $foundKppPenutup === $customPenutup
        && $foundPacPenutup === ''
        && ($docV5['kop']['sub1'] ?? '') === 'SIAGA KHUSUS UJI EDIT'
        && ($docV5['meta']['label_hari'] ?? '') === 'H-7 REV'
        && ($docV5['penandatangan']['nama'] ?? '') === 'Pejabat Uji Langsung'
        && count($docV5['bagian_a'][0]['personil'] ?? []) === 2
        && ($docV5['bagian_a'][0]['personil'][0] ?? '') === 'Tim Rescue A (5 Org)'
        && $dok1 !== null && ($dok1['lokasi'] ?? '') === 'Terminal Bandara Halu Oleo Baru'
        && ($dok1['judul'] ?? '') === 'Keterangan Uji Kolase 1'
        && $dok2 !== null && ($dok2['judul'] ?? '') === '',
        'V5 #4: resolveDocument menerapkan seluruh override teks, catatan penutup, clear judul, & lokasi Bagian D'
    );

    // 4. Render dokumen_sheet.php mode editor & final (cek contenteditable, tanpa atribut ganda, tanpa newline bloat, style tersimpan)
    $doc = $docV5;
    $mode = 'editor';
    $qrUrl = null;
    $versiLabel = 'DRAF';
    ob_start();
    include VIEWS_DIR . '/siaga_khusus/partials/dokumen_sheet.php';
    $editorHtml = (string)ob_get_clean();

    $dupClass = preg_match('/<[^>]*\bclass="[^"]*"[^>]*\bclass="/', $editorHtml);
    $dupStyle = preg_match('/<[^>]*\bstyle="[^"]*"[^>]*\bstyle="/', $editorHtml);
    $penutupTagOk = (bool)preg_match('/<div[^>]*data-style-key="' . preg_quote($penutupStyleKey, '/') . '"[^>]*>([^<]*)<\/div>/', $editorHtml, $pm)
        && trim($pm[1]) === $customPenutup && !str_starts_with($pm[1], "\n");
    $dokLokasiTagOk = (bool)preg_match('/<p[^>]*data-field="dok_lokasi"[^>]*>([^<]*)<\/p>/', $editorHtml, $lm)
        && str_starts_with($lm[1], 'LOKASI : Terminal Bandara Halu Oleo Baru') && !str_starts_with($lm[1], "\n");

    assertSk(
        !$dupClass && !$dupStyle
        && str_contains($editorHtml, '--sk-font-family:')
        && str_contains($editorHtml, 'data-style-key="' . $penutupStyleKey . '"')
        && str_contains($editorHtml, 'data-field="dok_lokasi"')
        && str_contains($editorHtml, 'data-field="dok_judul"')
        && str_contains($editorHtml, 'contenteditable="plaintext-only"')
        && $penutupTagOk
        && $dokLokasiTagOk,
        'V5 #5: dokumen_sheet.php (editor) bebas atribut ganda, tanpa newline bloat, & seluruh target editable aktif'
    );

    // Publish v3 & verifikasi style/override ikut terbawa di snapshot TERBIT
    $pubV5 = SiagaKhususPublisherService::publish($idPeriode, $tgl, 'test_user', $revV5);
    $v5Row = SiagaKhususDokumenModel::findByToken((string)$pubV5['token']);
    $doc = $v5Row['konten'];
    $mode = 'final';
    $qrUrl = SiagaKhususPublisherService::verifyUrl($v5Row);
    $versiLabel = 'v' . (int)$pubV5['versi'];
    ob_start();
    include VIEWS_DIR . '/siaga_khusus/partials/dokumen_sheet.php';
    $finalHtmlV5 = (string)ob_get_clean();
    assertSk(
        str_contains($finalHtmlV5, 'font-family:Georgia, serif;')
        && str_contains($finalHtmlV5, '--sk-font-family:')
        && str_contains($finalHtmlV5, $customPenutup)
        && str_contains($finalHtmlV5, 'LOKASI : Terminal Bandara Halu Oleo Baru')
        && !str_contains($finalHtmlV5, 'contenteditable="plaintext-only"'),
        'V5 #6: Snapshot TERBIT & render final mempertahankan gaya CSS aman + override teks tanpa contenteditable'
    );

    // === V6 ALIGNED TABEL B (ROWSPAN) & DELETE PUBLISHED DOCUMENT ===
    $dupClassV6 = preg_match('/<[^>]*\bclass="[^"]*"[^>]*\bclass="/', $editorHtml);
    $dupStyleV6 = preg_match('/<[^>]*\bstyle="[^"]*"[^>]*\bstyle="/', $editorHtml);
    $hasBloatV6 = false;
    if (preg_match_all('/<div[^>]*sk-editable[^>]*>([\s\S]*?)<\/div>/i', $editorHtml, $edV6)) {
        foreach ($edV6[1] as $inner) {
            if (str_contains($inner, "\n")) {
                $hasBloatV6 = true;
                break;
            }
        }
    }
    $hasRowspan2 = str_contains($editorHtml, 'rowspan="2"') && str_contains($finalHtmlV5, 'rowspan="2"');
    $bagBRowsG1 = 0;
    if (preg_match('/B\.\s*Posko Siaga SAR[\s\S]*?<tbody>([\s\S]*?)<\/tbody>/i', $editorHtml, $bm)) {
        $bagBRowsG1 = preg_match_all('/<tr\b/i', $bm[1]);
    }
    // 6 grup PDF; grup 1 punya 2 sub-posko => total 7 <tr> pada <tbody> Bagian B
    assertSk(
        $hasRowspan2 && $bagBRowsG1 === 7 && !$dupClassV6 && !$dupStyleV6 && !$hasBloatV6,
        'V6 #1: Tabel B mensejajarkan sub-posko per <tr> dengan rowspan="2", bebas atribut ganda & newline bloat'
    );

    // 2. Uji hapus dokumen terbit (tolak DRAF, hapus TERBIT -> promosi DIGANTIKAN -> hapus sisa -> kembali DRAF)
    $draftRow = SiagaKhususDokumenModel::getDraft($idPeriode, $tgl);
    $refuseDraftDel = SiagaKhususDokumenModel::deletePublishedVersion((int)($draftRow['id_dokumen'] ?? 0));
    assertSk($refuseDraftDel === null, 'V6 #2: deletePublishedVersion menolak menghapus baris berstatus DRAF');

    $v3Row = SiagaKhususDokumenModel::findByToken((string)$pubV5['token']);
    $v3FrozenPaths = array_filter(array_map(static fn($d) => (string)($d['path'] ?? ''), (array)($v3Row['konten']['bagian_d'] ?? [])));
    $delV3 = SiagaKhususDokumenModel::deletePublishedVersion((int)$v3Row['id_dokumen']);
    $v3AfterDel = SiagaKhususDokumenModel::findByToken((string)$pubV5['token']);
    $latestAfterV3Del = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tgl);
    $v3FilesRemoved = true;
    foreach ($v3FrozenPaths as $fp) {
        if (is_file(ROOT_DIR . '/' . $fp)) {
            $v3FilesRemoved = false;
        }
    }
    assertSk(
        is_array($delV3)
        && (int)($delV3['versi'] ?? 0) === 3
        && (int)($delV3['promoted_versi'] ?? 0) === 2
        && $v3AfterDel === null
        && $latestAfterV3Del !== null
        && (int)$latestAfterV3Del['versi'] === 2
        && $v3FilesRemoved
        && is_file(ROOT_DIR . '/' . $relKolase1)
        && is_file(ROOT_DIR . '/' . $relKolase2),
        'V6 #3: Hapus TERBIT v3 mempromosikan v2 -> TERBIT, menghapus salinan beku v3, dan menjaga berkas sumber'
    );

    // Hapus sisa versi v2 lalu v1
    $remVersions = SiagaKhususDokumenModel::listVersions($idPeriode, $tgl);
    foreach ($remVersions as $rv) {
        SiagaKhususDokumenModel::deletePublishedVersion((int)$rv['id_dokumen']);
    }
    assertSk(
        SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tgl) === null
        && count(SiagaKhususDokumenModel::listVersions($idPeriode, $tgl)) === 0
        && SiagaKhususDokumenModel::getDraft($idPeriode, $tgl) !== null,
        'V6 #4: Setelah semua versi terbit dihapus, dokumen kembali ke status DRAF tanpa merusak DRAF'
    );

    // === V7 MULTI-LOKASI KPP KENDARI, PERSONIL FALLBACK, RIBUAN INDO, UNIT KAPAL & JAM PARSER ===
    $tglV7 = '2026-12-19';
    $lapV7Wawonii = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $kpp['id_posko'],
        'tanggal' => $tglV7,
        'shift_ke' => 1,
        'shift_label' => 'Tim Hotel',
        'waktu_mulai' => '08.00',
        'waktu_selesai' => '15.30',
        'tempat' => 'Pelabuhan Ferry Kendari-Wawonii',
        'patroli_keterangan' => '',
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 7], ['instansi' => 'KPLP', 'jumlah' => 8]],
        'update_mode' => 'pelabuhan',
        'update' => ['kapal' => [['nama' => 'KMP BAHTERAMAS', 'status' => 'Berangkat', 'jam' => '09.00', 'rute' => 'Kendari-Langara', 'naik' => '167 Orang', 'turun' => '-']]],
        'alut' => [['nama' => 'Tas Medis', 'jumlah' => 1, 'satuan' => 'Set'], ['nama' => 'Life Jacket', 'jumlah' => 6, 'satuan' => 'Buah'], ['nama' => 'Ring boy', 'jumlah' => 1, 'satuan' => 'Buah']],
    ], 'test_user');
    $lapV7Torobulu = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $kpp['id_posko'],
        'tanggal' => $tglV7,
        'shift_ke' => 2,
        'shift_label' => 'Tim Foxtrot',
        'waktu_mulai' => '07.30',
        'waktu_selesai' => '16.00',
        'tempat' => 'Pelabuhan Torobulu',
        'patroli_keterangan' => '',
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 7], ['instansi' => 'KSOP', 'jumlah' => 4]],
        'update_mode' => 'pelabuhan',
        'update' => ['kapal' => [
            ['nama' => 'KMP. Tunu Pratama Jaya', 'status' => 'Berangkat', 'jam' => '07.30', 'rute' => 'Torobulu-Tampo', 'naik' => '74', 'turun' => '-', 'kendaraan' => '59'],
            ['nama' => 'KMP. Pulau Rubiah', 'status' => 'Berangkat', 'jam' => '13.30', 'rute' => 'Torobulu-Tampo', 'naik' => '225', 'turun' => '250', 'kendaraan' => '60'],
            ['nama' => 'KMP. Cendrawasih', 'status' => 'Berangkat', 'jam' => '14.30', 'rute' => 'Torobulu-Baubau', 'naik' => '194', 'turun' => '175', 'kendaraan' => '50'],
        ]],
        'alut' => [['nama' => 'Tas Medis', 'jumlah' => 1, 'satuan' => 'Set'], ['nama' => 'Life Jacket', 'jumlah' => 6, 'satuan' => 'Buah'], ['nama' => 'Ringboy', 'jumlah' => 1, 'satuan' => 'Buah']],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $kpp['id_posko'],
        'tanggal' => $tglV7,
        'shift_ke' => 3,
        'shift_label' => 'Tim Echo',
        'waktu_mulai' => '08.00',
        'waktu_selesai' => '16.30',
        'tempat' => 'Bandara Haluoleo Kendari',
        'patroli_keterangan' => '',
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 7], ['instansi' => 'Avsec', 'jumlah' => 3]],
        'update_mode' => 'bandara',
        'update' => ['kedatangan_pesawat' => '7', 'kedatangan_penumpang' => '914', 'keberangkatan_pesawat' => '8', 'keberangkatan_penumpang' => '1.246'],
        'alut' => [['nama' => 'Tas Medis', 'jumlah' => 1, 'satuan' => 'Set']],
    ], 'test_user');

    // KN. SAR Pacitan tanpa Basarnas di potensi, 13 nama di personil_nama, 1 CUTI di SiagaKhususKehadiran
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPeriode,
        'id_posko' => $pacitan['id_posko'],
        'tanggal' => $tglV7,
        'shift_ke' => 1,
        'shift_label' => 'Shift 1',
        'waktu_mulai' => '06.45',
        'waktu_selesai' => '15.15',
        'tempat' => 'Pelabuhan Nusantara Kendari',
        'potensi' => [['instansi' => 'TNI AL', 'jumlah' => 3], ['instansi' => 'KSOP', 'jumlah' => 10]],
        'personil_nama' => ['P1', 'P2', 'P3', 'P4', 'Jimat Gustiman, A.Md', 'P6', 'P7', 'P8', 'P9', 'P10', 'P11', 'P12', 'P13'],
        'update_mode' => 'pelabuhan',
        'update' => ['kapal' => [['nama' => 'Expres Bahari 5E', 'status' => 'Berangkat', 'jam' => '08.00', 'rute' => 'Kendari-Raha', 'naik' => '400']]],
        'alut' => [['nama' => 'D-MAX KN.SAR PACITAN', 'jumlah' => 1, 'satuan' => 'Unit']],
    ], 'test_user');
    SiagaKhususJadwalService::saveAttendanceBulk($idPeriode, $tglV7, [
        ['grup_hadir_no' => 1, 'nama_personil' => 'Jimat Gustiman, A.Md', 'status' => 'CUTI', 'keterangan' => 'Cuti'],
    ]);

    $docV7 = SiagaKhususComposerService::resolveDocument($idPeriode, $tglV7);
    $subsV7 = $docV7['bagian_b'][0]['sub_posko'] ?? [];
    $wawLines = implode("\n", (array)($subsV7[0]['update_lines'] ?? []));
    $bdrLines = implode("\n", (array)($subsV7[2]['update_lines'] ?? []));
    assertSk(
        count($subsV7) === 4
        && ($subsV7[0]['nama_lokasi'] ?? '') === 'Pelabuhan Ferry Kendari-Wawonii'
        && ($subsV7[0]['update_mode'] ?? '') === 'pelabuhan'
        && str_contains($wawLines, 'KMP BAHTERAMAS')
        && str_contains($wawLines, 'Penumpang naik : 167 orang')
        && !stripos($wawLines, 'orang orang')
        && !str_contains($wawLines, '- orang')
        && ($subsV7[1]['nama_lokasi'] ?? '') === 'Pelabuhan Torobulu'
        && ($subsV7[2]['nama_lokasi'] ?? '') === 'Bandara Haluoleo Kendari'
        && ($subsV7[2]['update_mode'] ?? '') === 'bandara'
        && str_contains($bdrLines, 'Penumpang : 1246 Org')
        && ($subsV7[3]['nama_lokasi'] ?? '') === 'Pelabuhan Nusantara Kendari',
        'V7 #1: Multi-lokasi KPP Kendari terpisah menjadi 4 baris sejajar, ribuan 1.246 jadi 1246 Org, & unit kapal bersih'
    );

    $alutByKeyV7 = [];
    foreach (($docV7['bagian_a'][0]['alut'] ?? []) as $al) {
        $alutByKeyV7[strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$al['nama']))] = (int)$al['jumlah'];
    }
    $ketV7Str = implode(' | ', (array)($docV7['bagian_a'][0]['keterangan'] ?? []));
    assertSk(
        in_array('KPP Kendari (21 Personil)', $docV7['bagian_a'][0]['personil'] ?? [], true)
        && in_array('KN. SAR Pacitan (12 Personil)', $docV7['bagian_a'][0]['personil'] ?? [], true)
        && ($alutByKeyV7['tasmedis'] ?? 0) === 3
        && ($alutByKeyV7['lifejacket'] ?? 0) === 12
        && ($alutByKeyV7['ringboy'] ?? 0) === 2
        && stripos($ketV7Str, 'Wawonii') !== false
        && stripos($ketV7Str, 'Torobulu') !== false
        && stripos($ketV7Str, 'Haluoleo') !== false
        && stripos($ketV7Str, 'Nusantara Kendari') !== false,
        'V7 #2: Tabel A menjumlah KPP (21), fallback Pacitan (12 = 13-1 Cuti), jumlah Alut lintas lokasi, & lengkap keterangan patroli'
    );

    $allLapV7 = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tglV7);
    $waGabV7 = SiagaKhususComposerService::formatWaGabungan($periode, $tglV7, $poskos, $allLapV7);
    assertSk(
        str_contains($waGabV7, 'KMP BAHTERAMAS')
        && str_contains($waGabV7, 'KMP. Tunu Pratama Jaya')
        && str_contains($waGabV7, '1246 Org')
        && str_contains($waGabV7, '*A. Pelabuhan Ferry Kendari-Wawonii*')
        && str_contains($waGabV7, '*C. Bandara Haluoleo Kendari*'),
        'V7 #3: WA Gabungan menampilkan seluruh lokasi KPP Kendari (Wawonii, Torobulu, Bandara) secara terpisah'
    );

    // Edit inline terarah dengan laporan_ids (hanya ubah Torobulu, Wawonii & Bandara tidak ikut berubah)
    SiagaKhususComposerService::applyInlineDocumentEdits($idPeriode, $tglV7, [
        [
            'id_posko' => (int)$kpp['id_posko'],
            'laporan_ids' => [$lapV7Torobulu],
            'field' => 'waktu',
            'value' => '07.00 - 17.00 Wita',
        ],
    ], 'test_user');
    $wCheckWaw = SiagaKhususModel::getLaporanById($lapV7Wawonii);
    $wCheckTor = SiagaKhususModel::getLaporanById($lapV7Torobulu);
    assertSk(
        ($wCheckWaw['waktu_mulai'] ?? '') === '08.00'
        && ($wCheckTor['waktu_mulai'] ?? '') === '07.00'
        && ($wCheckTor['waktu_selesai'] ?? '') === '17.00',
        'V7 #4: applyInlineDocumentEdits dengan laporan_ids hanya mengubah lokasi target (Torobulu)'
    );

    // Render editor HTML dengan rowspan="4"
    $doc = $docV7;
    $mode = 'editor';
    $qrUrl = null;
    $versiLabel = 'DRAF';
    ob_start();
    include VIEWS_DIR . '/siaga_khusus/partials/dokumen_sheet.php';
    $htmlV7 = (string)ob_get_clean();
    $dupClassV7 = preg_match('/<[^>]*\bclass="[^"]*"[^>]*\bclass="/', $htmlV7);
    $dupStyleV7 = preg_match('/<[^>]*\bstyle="[^"]*"[^>]*\bstyle="/', $htmlV7);
    $hasBloatV7 = false;
    if (preg_match_all('/<div[^>]*sk-editable[^>]*>([\s\S]*?)<\/div>/i', $htmlV7, $edV7)) {
        foreach ($edV7[1] as $inner) {
            if (str_contains($inner, "\n")) { $hasBloatV7 = true; break; }
        }
    }
    assertSk(
        str_contains($htmlV7, 'rowspan="4"')
        && str_contains($htmlV7, 'data-laporan-ids="' . $lapV7Torobulu . '"')
        && !$dupClassV7 && !$dupStyleV7 && !$hasBloatV7,
        'V7 #5: Render dokumen_sheet.php menghasilkan rowspan="4" untuk Grup 1, tanpa atribut ganda/newline bloat'
    );

    // Parser: ribuan "1.246" dan jam "Berangkat : 08.00 WITA"
    $pV7Bdr = SiagaKhususWaParserService::parse("UPDATE :\nKEDATANGAN :\nPesawat : 7\nPenumpang : 914\nKEBERANGKATAN :\nPesawat : 8\nPenumpang : 1.246\n", $poskos);
    $pV7Pel = SiagaKhususWaParserService::parse("UPDATE :\n- Expres Bahari 5E (Kendari-Raha)\nBerangkat : 08.00 WITA\nPenumpang naik : 400 orang\n", $poskos);
    assertSk(
        ($pV7Bdr['update']['keberangkatan_penumpang'] ?? '') === '1246'
        && ($pV7Pel['update']['kapal'][0]['jam'] ?? '') === '08.00',
        'V7 #6: Parser menormalisasi ribuan "1.246" -> "1246" dan mengekstrak jam "Berangkat : 08.00 WITA"'
    );

    // === V8 KATEGORISASI WA DAFTAR HADIR (KANTOR / POS / UNIT) TANPA PRESET JADWAL ===
    $idPerNoRegu = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Siaga Uji Tanpa Jadwal',
        'judul_dokumen' => 'SIAGA UJI TANPA JADWAL',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2026-12-25',
    ], 'test_user');
    $poskosV8 = SiagaKhususModel::getPoskos($idPerNoRegu, true);
    $findPoskoV8 = static function (string $kw) use ($poskosV8): array {
        foreach ($poskosV8 as $pk) {
            if (stripos((string)$pk['nama_unit_wa'], $kw) !== false) return $pk;
        }
        return [];
    };
    $pKppV8 = $findPoskoV8('KANTOR PENCARIAN');
    $pPacV8 = $findPoskoV8('PACITAN');
    $pKolV8 = $findPoskoV8('KOLAKA');
    $pMunV8 = $findPoskoV8('Muna');
    $tglV8 = '2026-12-19';

    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerNoRegu, 'id_posko' => $pKppV8['id_posko'], 'tanggal' => $tglV8, 'shift_ke' => 1,
        'shift_label' => 'Tim Hotel', 'tempat' => 'Pelabuhan Ferry Kendari-Wawonii',
        'personil_regu' => 'Tim Hotel', 'personil_nama' => ['Irham Herman', 'Viola Aprilia'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerNoRegu, 'id_posko' => $pKppV8['id_posko'], 'tanggal' => $tglV8, 'shift_ke' => 2,
        'shift_label' => 'Tim Echo', 'tempat' => 'Bandara Haluoleo Kendari',
        'personil_regu' => 'Shift Echo', 'personil_nama' => ['Dedi S.I.P', 'Dewi Sartika (Kom)'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerNoRegu, 'id_posko' => $pPacV8['id_posko'], 'tanggal' => $tglV8, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Nusantara Kendari',
        'personil_regu' => 'ALFA, BRAVO, DELTA', 'personil_nama' => ['Herianto Patabang, S.Ip.', 'Jimat Gustiman, A.Md'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerNoRegu, 'id_posko' => $pKolV8['id_posko'], 'tanggal' => $tglV8, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan ASDP',
        'personil_regu' => 'Regu Delta', 'personil_nama' => ['abd rahim•', 'juhasmin S. Sos'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerNoRegu, 'id_posko' => $pMunV8['id_posko'], 'tanggal' => $tglV8, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Nusantara Raha',
        'personil_regu' => 'Regu Bravo', 'personil_nama' => ['Laode Hambali', 'Isradjiman S'],
    ], 'test_user');

    // Simulasi baris override lama yang terlanjur tersimpan dengan grup_hadir_no = 1
    SiagaKhususJadwalService::saveAttendanceBulk($idPerNoRegu, $tglV8, [
        ['grup_hadir_no' => 1, 'nama_personil' => 'Jimat Gustiman, A.Md', 'status' => 'CUTI', 'keterangan' => 'Cuti'],
    ]);

    $perV8 = SiagaKhususModel::getPeriodeById($idPerNoRegu);
    $daV8 = SiagaKhususJadwalService::getDailyAttendance($idPerNoRegu, $tglV8);
    $waV8 = SiagaKhususJadwalService::formatWaKehadiran($perV8, $tglV8, $daV8);
    $idxK = strpos($waV8, '*I. KANTOR SAR*');
    $idxP = strpos($waV8, '*II. POS SAR*');
    $idxU = strpos($waV8, '*III. UNIT SIAGA SAR*');
    assertSk(
        $idxK !== false && $idxP !== false && $idxU !== false && $idxK < $idxP && $idxP < $idxU
        && str_contains($waV8, '*Personil Team Hotel (Pelabuhan Ferry Kendari-Wawonii) :*')
        && str_contains($waV8, '*Personil Team Echo (Bandara Haluoleo Kendari) :*')
        && !str_contains($waV8, 'Team Tim ')
        && !str_contains($waV8, 'Team Tambahan')
        && str_contains($waV8, 'Dewi Sartika (Kom)✅')
        && str_contains($waV8, 'Jimat Gustiman❌ (Cuti)')
        && !str_contains($waV8, 'A.Md')
        && substr_count($waV8, 'Jimat Gustiman') === 1
        && str_contains($waV8, 'abd rahim✅')
        && !str_contains($waV8, '•✅')
        && !str_contains($waV8, '☑️')
        && str_contains($waV8, '*1. Pos SAR Kolaka dan ABK RB 307*')
        && str_contains($waV8, '*1. Unit Siaga SAR Muna*'),
        'V8 #1: Tanpa preset jadwal, WA Daftar Hadir tetap terkelompok KANTOR/POS/UNIT tanpa duplikat, tanpa gelar & bersih bullet'
    );

    // Pastikan syncAttendanceFromLaporan memetakan grup_hadir_no sesuai posko (bukan selalu 1)
    SiagaKhususJadwalService::syncAttendanceFromLaporan($idPerNoRegu, (int)$pMunV8['id_posko'], '2026-12-20', [
        ['nama' => 'Petugas Muna Baru', 'status' => 'HADIR', 'keterangan' => ''],
    ]);
    $syncGrup = (int)$db->query("SELECT grup_hadir_no FROM SiagaKhususKehadiran WHERE id_periode = {$idPerNoRegu} AND tanggal = '2026-12-20' AND nama_personil = 'Petugas Muna Baru'")->fetchColumn();
    assertSk($syncGrup === 7, 'V8 #2: syncAttendanceFromLaporan memetakan Unit Siaga SAR Muna ke grup_hadir_no = 7');

    // --- V9: Deduplikasi Bagian D per-posko & round-trip manageLaporanDokumentasi ---
    $sharedPath = 'uploads/siaga_khusus/sk_test_shared_' . bin2hex(random_bytes(4)) . '.jpg';
    $sharedAbs = ROOT_DIR . '/' . $sharedPath;
    if (!is_dir(dirname($sharedAbs))) @mkdir(dirname($sharedAbs), 0755, true);
    file_put_contents($sharedAbs, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");
    $createdFiles[] = $sharedAbs;

    $att1 = SiagaKhususModel::manageLaporanDokumentasi($idPerNoRegu, $tglV8, (int)$pKolV8['id_posko'], null, 'attach', [
        'path' => $sharedPath, 'lokasi' => 'Pelabuhan Kolaka Test', 'judul' => 'Kolase Kolaka', 'source' => 'studio',
    ], 'test_user');
    $att2 = SiagaKhususModel::manageLaporanDokumentasi($idPerNoRegu, $tglV8, (int)$pMunV8['id_posko'], null, 'attach', [
        'path' => $sharedPath, 'lokasi' => 'Pelabuhan Raha Test', 'judul' => 'Kolase Raha', 'source' => 'upload',
    ], 'test_user');
    // Duplikat pada posko yang sama harus tetap terdeduplikasi
    SiagaKhususModel::manageLaporanDokumentasi($idPerNoRegu, $tglV8, (int)$pKolV8['id_posko'], (int)$att1['id_laporan'], 'attach', [
        'path' => $sharedPath, 'lokasi' => 'Pelabuhan Kolaka Dup', 'judul' => 'Dup', 'source' => 'studio',
    ], 'test_user');

    $docV9 = SiagaKhususComposerService::resolveDocument($idPerNoRegu, $tglV8);
    $bagDV9 = array_values(array_filter($docV9['bagian_d'] ?? [], static fn($d) => ($d['path'] ?? '') === $sharedPath));
    assertSk(count($bagDV9) === 2, 'V9 #1: Path kolase yang sama pada 2 posko berbeda tetap tampil keduanya di Bagian D');

    SiagaKhususModel::manageLaporanDokumentasi($idPerNoRegu, $tglV8, (int)$pKolV8['id_posko'], (int)$att1['id_laporan'], 'update', [
        'path' => $sharedPath, 'lokasi' => 'Kolaka Revisi', 'judul' => 'Kolase Kolaka Revisi',
    ], 'test_user');
    $docV9Upd = SiagaKhususComposerService::resolveDocument($idPerNoRegu, $tglV8);
    $foundRev = false;
    foreach ($docV9Upd['bagian_d'] ?? [] as $d) {
        if ((int)$d['id_posko'] === (int)$pKolV8['id_posko'] && ($d['lokasi'] ?? '') === 'Kolaka Revisi' && ($d['judul'] ?? '') === 'Kolase Kolaka Revisi') {
            $foundRev = true;
        }
    }
    assertSk($foundRev, 'V9 #2: manageLaporanDokumentasi update memperbarui lokasi & judul Bagian D');

    SiagaKhususModel::manageLaporanDokumentasi($idPerNoRegu, $tglV8, (int)$pMunV8['id_posko'], (int)$att2['id_laporan'], 'remove', [
        'path' => $sharedPath,
    ], 'test_user');
    $docV9Rm = SiagaKhususComposerService::resolveDocument($idPerNoRegu, $tglV8);
    $bagDV9Rm = array_values(array_filter($docV9Rm['bagian_d'] ?? [], static fn($d) => ($d['path'] ?? '') === $sharedPath));
    assertSk(count($bagDV9Rm) === 1, 'V9 #3: manageLaporanDokumentasi remove hanya melepas dari posko target');

    // --- V10: Validasi status korban 'S', strip gelar WA, anti-duplikat & fuzzy matching, rekonsiliasi & kontrak view ---
    // 10.1 Status korban 'S' pada Bagian C dokumen Siaga SAR Khusus
    $tglV10 = '2026-12-20';
    $db->prepare("INSERT INTO Operasi (
            nama_operasi, jenis_kejadian, nama_pelapor, hubungan_pelapor, no_telp_pelapor,
            waktu_kejadian, waktu_lapor, waktu_berangkat, tim_berangkat, eta_tiba,
            lokasi_kejadian, koordinat, jarak, eta_lokasi, kronologi, jumlah_pob,
            unsur_terlibat, alut_palsar, faktor_penghambat, cuaca, gelombang, angin,
            waktu_selesai, status, full_text_wa
        ) VALUES (
            'OPS UJI KORBAN SELAMAT', 'Kecelakaan Kapal', 'Pelapor Uji', 'Keluarga', '081200000000',
            ?, ?, ?, 'Tim Rescue', ?,
            'Perairan Test', '03 58 00 S - 122 30 00 E', '10 NM', '30 Menit', 'Kronologi uji', 7,
            'Basarnas', 'RIB', 'Nihil', 'Cerah', 'Tenang', 'Tenang',
            ?, 'CLOSED', 'WA Uji'
        )")
        ->execute([$tglV10 . ' 08:00:00', $tglV10 . ' 08:30:00', $tglV10 . ' 08:45:00', $tglV10 . ' 09:15:00', $tglV10 . ' 16:00:00']);
    $opsTestId = (int)$db->lastInsertId();
    $insK = $db->prepare("INSERT INTO Korban (id_operasi, nama_korban, umur, jk, alamat, status_korban) VALUES (?, ?, '30 Thn', 'Laki-laki', 'Kendari', ?)");
    foreach ([['K1', 'S'], ['K2', 'S'], ['K3', 'S'], ['K4', 'S'], ['K5', 'MD'], ['K6', 'H'], ['K7', 'DP']] as $kv) {
        $insK->execute([$opsTestId, $kv[0], $kv[1]]);
    }
    $docV10 = SiagaKhususComposerService::resolveDocument($idPeriode, $tglV10);
    $foundOpV10 = null;
    foreach ($docV10['bagian_c'] ?? [] as $grpC) {
        foreach ($grpC['items'] ?? [] as $opC) {
            if ((int)$opC['id_operasi'] === $opsTestId) {
                $foundOpV10 = $opC;
                break 2;
            }
        }
    }
    assertSk(
        $foundOpV10 !== null
        && (int)$foundOpV10['korban']['s'] === 4
        && (int)$foundOpV10['korban']['md'] === 1
        && (int)$foundOpV10['korban']['h'] === 1
        && (int)$foundOpV10['korban']['dp'] === 1
        && (int)$foundOpV10['korban']['jml'] === 7,
        'V10 #1: Bagian C memetakan kode status korban S/MD/H/DP dengan benar (4 selamat tidak masuk DP)'
    );

    // 10.2 stripAcademicTitles menghapus gelar tanpa merusak inisial atau peran (Kom)/(Korlap)
    assertSk(
        SiagaKhususJadwalService::stripAcademicTitles('Taufan pradana Putra S.I.P.,M.A.P') === 'Taufan pradana Putra'
        && SiagaKhususJadwalService::stripAcademicTitles('M. Histi Abu Umar, S.ST.Pi., M.I.Kom.') === 'M. Histi Abu Umar'
        && SiagaKhususJadwalService::stripAcademicTitles('Rivaldi Iskandar A.Md Kep') === 'Rivaldi Iskandar'
        && SiagaKhususJadwalService::stripAcademicTitles('Erni Kadir Amk') === 'Erni Kadir'
        && SiagaKhususJadwalService::stripAcademicTitles('Zaenal Abidin S.I.P(Kom)') === 'Zaenal Abidin (Kom)'
        && SiagaKhususJadwalService::stripAcademicTitles('Basrano S.E., M.A.P (Korlap)') === 'Basrano (Korlap)'
        && SiagaKhususJadwalService::stripAcademicTitles('Makmur N.') === 'Makmur N.'
        && SiagaKhususJadwalService::stripAcademicTitles('Fahreza M') === 'Fahreza M'
        && SiagaKhususJadwalService::stripAcademicTitles('M. Hafiz P') === 'M. Hafiz P'
        && SiagaKhususJadwalService::stripAcademicTitles('L.M. Syaiful Manafi.S') === 'L.M. Syaiful Manafi.S'
        && SiagaKhususJadwalService::stripAcademicTitles('Uzi Sampe A., S.E.') === 'Uzi Sampe A.',
        'V10 #2: stripAcademicTitles menghapus gelar Indonesia & mempertahankan inisial serta peran (Kom)/(Korlap)'
    );

    // 10.3 Pencocokan cerdas fuzzy/typo/nomor/karakter tak terlihat ke roster Nataru + non-collision
    $rosterV10 = SiagaKhususJadwalService::buildRosterCandidates($idPeriode, $tglV10);
    $matchCases = [
        '1.Taufan pradana putra' => 'Taufan Pradana P, S.I.P., M.A.P',
        '5.erlangga derrisyawan' => 'Erlangga Derisyawan',
        '7.idul rahman' => 'Muh. Idul Rahman',
        "8. \u{2060}Muh. Ridwa" => 'Muhammad Ridwan',
        'Abdul Altief' => 'Abdul Latief',
        'Dewi Sartika' => 'Sartika Dewi, S.I.P',
        '3.bambang' => 'Bambang Supriyanto, S.I.P',
        'Manarva' => 'Man Arfa',
        'Irfandi' => 'Irfandy Dwi Kusuma',
        'Sutoro' => 'Sutoro Jodi Indarto',
        'Rehan Ciptadi' => 'Rehan Ciptahadi',
    ];
    $allMatchedOk = true;
    foreach ($matchCases as $rawIn => $expectedCanon) {
        $m = SiagaKhususJadwalService::matchCanonicalPerson($rawIn, $rosterV10, 1);
        $got = $m ? (string)$m['candidate']['nama'] : 'NULL';
        if ($got !== $expectedCanon) {
            echo "  [DEBUG] Match gagal: '{$rawIn}' => '{$got}' (harapan: '{$expectedCanon}')\n";
            $allMatchedOk = false;
        }
    }
    $falsePosRizal = SiagaKhususJadwalService::matchCanonicalPerson('Muh. Rizal', $rosterV10, 2);
    $mFirmanSip = SiagaKhususJadwalService::matchCanonicalPerson('Firman, S.I.P', $rosterV10, 1);
    $mFirmanSsos = SiagaKhususJadwalService::matchCanonicalPerson('Firman, S.Sos', $rosterV10, 1);
    assertSk(
        $allMatchedOk
        && $falsePosRizal === null
        && ($mFirmanSip['candidate']['nama'] ?? '') === 'Firman, S.I.P'
        && ($mFirmanSsos['candidate']['nama'] ?? '') === 'Firman, S.Sos',
        'V10 #3: matchCanonicalPerson cocokkan nama bernomor/typo/terbalik tanpa salah gabung Muh. Rizal atau Firman berbeda'
    );

    // 10.4 Anti-duplikat & rekonsiliasi DB (simulasi baris kotor langsung di DB)
    $insRaw = $db->prepare("INSERT INTO SiagaKhususKehadiran (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included) VALUES (?, ?, NULL, 1, ?, ?, ?, 1)");
    $insRaw->execute([$idPeriode, $tglV10, '5.erlangga derrisyawan', 'SAKIT', 'demam']);
    $insRaw->execute([$idPeriode, $tglV10, 'Erlangga Derisyawan', 'HADIR', '']);
    $insRaw->execute([$idPeriode, $tglV10, "8. \u{2060}Muh. Ridwa", 'HADIR', '']);
    $insRaw->execute([$idPeriode, $tglV10, 'Muhammad Ridwan', 'CUTI', 'Cuti']);
    $recRes = SiagaKhususJadwalService::reconcileAttendanceWithAi($idPeriode, $tglV10);
    $waRec = (string)($recRes['wa_kehadiran'] ?? '');
    assertSk(
        $recRes['merged_count'] >= 2
        && substr_count($waRec, 'Erlangga Derisyawan') === 1
        && str_contains($waRec, 'Erlangga Derisyawan❌ (demam)')
        && substr_count($waRec, 'Muhammad Ridwan') === 1
        && str_contains($waRec, 'Muhammad Ridwan❌ (Cuti)')
        && !str_contains($waRec, 'S.I.P')
        && !str_contains($waRec, 'M.A.P'),
        'V10 #4: reconcileAttendanceWithAi menggabungkan baris duplikat DB & mempertahankan status absen tanpa gelar di WA'
    );

    // 10.5 Kontrak view: Dokumentasi SaasDataTable & Siaga Khusus List + Ringkasan A-C
    $dokView = (string)file_get_contents(ROOT_DIR . '/views/dokumentasi/index.php');
    $skView = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/index.php');
    $skTabDok = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/partials/tab_dokumentasi.php');
    $skJs = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus.js');
    assertSk(
        str_contains($dokView, 'data-sdt-root')
        && str_contains($dokView, 'id="dokArchiveTable"')
        && str_contains($dokView, '<span>Tanggal</span>')
        && str_contains($dokView, '<span>Nama</span>')
        && str_contains($dokView, '<span>Kategori</span>')
        && str_contains($dokView, "AuthHelper::canDelete('dokumentasi')"),
        'V10 #5: views/dokumentasi/index.php memakai SaasDataTable dengan kolom Tanggal/Nama/Kategori/Aksi'
    );
    assertSk(
        str_contains($skView, 'Ringkasan Dokumen A&ndash;C')
        && !str_contains($skView, 'skRingkasanDokWrap')
        && !str_contains($skView, 'btnSkSeedNataru')
        && str_contains($skView, 'id="btnSkReconcileAttendance"')
        && str_contains($skTabDok, 'divide-y')
        && !str_contains($skTabDok, 'lg:grid-cols-3')
        && str_contains($skJs, 'sk-dok-card-preview')
        && str_contains($skJs, 'sk-dok-card-edit')
        && str_contains($skJs, 'sk-dok-card-rm')
        && str_contains($skJs, 'download='),
        'V10 #6: Siaga Khusus Ringkasan A-C tanpa blok D, tombol Rapikan AI, & Tab Dokumentasi tampilan List (Lihat/Edit/Unduh/Hapus)'
    );

    // --- V11: Report-First Attendance + Schedule-as-Reference Audit ---
    $tglV11 = '2026-12-20';
    $idPerV11 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Uji Report-First Nataru',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-04',
        'tanggal_puncak' => '2026-12-25',
    ], 'test_user');
    SiagaKhususModel::seedDefaultPoskos($idPerV11);
    SiagaKhususJadwalService::seedNataru2026Preset($idPerV11, true);
    $poskosV11 = SiagaKhususModel::getPoskos($idPerV11, true);
    $pkV11 = static function (string $kw) use ($poskosV11): int {
        foreach ($poskosV11 as $pk) {
            if (stripos((string)$pk['nama_unit_wa'], $kw) !== false) return (int)$pk['id_posko'];
        }
        return 0;
    };
    $idKpp11 = $pkV11('KANTOR PENCARIAN');
    $idPac11 = $pkV11('PACITAN');
    $idKol11 = $pkV11('KOLAKA');
    $idMun11 = $pkV11('Muna');

    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idKpp11, 'tanggal' => $tglV11, 'shift_ke' => 1,
        'shift_label' => 'Shift Bravo', 'tempat' => 'Pelabuhan Wawonii', 'personil_regu' => 'Regu Bravo',
        'personil_nama' => ['Basrano S.E., M.A.P', 'Abdul Rahman'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idKpp11, 'tanggal' => $tglV11, 'shift_ke' => 2,
        'shift_label' => 'Shift Charlie', 'tempat' => 'Bandara Haluoleo', 'personil_regu' => 'Shift Charlie',
        'personil_nama' => ['Taufan pradana Putra S.I.P.,M.A.P', 'Aris Daeng', 'Irfandy Dwi Kusuma'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idKpp11, 'tanggal' => $tglV11, 'shift_ke' => 3,
        'shift_label' => 'Tim Drone', 'tempat' => 'Amolenggo', 'personil_regu' => 'Tim Drone',
        'personil_nama' => ['Irfandi'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idPac11, 'tanggal' => $tglV11, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Nusantara', 'personil_regu' => 'ALFA, DELTA, ECHO',
        'personil_nama' => ['Abd. Rahman', 'La Ode Muh. Syaeful M', 'Jems Samosir'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idKol11, 'tanggal' => $tglV11, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'ASDP Kolaka', 'personil_regu' => 'Regu Alpha dan Bravo',
        'personil_nama' => ['Osing K'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV11, 'id_posko' => $idMun11, 'tanggal' => $tglV11, 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Raha', 'personil_regu' => 'Alfa, Bravo',
        'personil_nama' => ['Isradjiman S'],
    ], 'test_user');

    $da11 = SiagaKhususJadwalService::getDailyAttendance($idPerV11, $tglV11);
    $wa11 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV11), $tglV11, $da11);
    $byName11 = [];
    foreach ($da11['groups'] as $g11) {
        foreach ($g11['items'] as $it11) {
            $byName11[(int)$g11['grup_hadir_no'] . '|' . $it11['nama']] = $it11;
        }
    }
    $refByName11 = [];
    foreach (($da11['schedule_reference']['groups'] ?? []) as $rg11) {
        foreach ($rg11['items'] as $ri11) {
            $refByName11[$ri11['nama_regu'] . '|' . $ri11['nama']] = $ri11;
        }
    }
    assertSk(
        ($da11['source_mode'] ?? '') === 'laporan'
        && isset($byName11['1|Laode Abd Rahman'])
        && ($byName11['1|Laode Abd Rahman']['jadwal_status'] ?? '') === 'SESUAI_JADWAL'
        && isset($byName11['2|Abdul Rahman'])
        && ($byName11['2|Abdul Rahman']['jadwal_status'] ?? '') === 'SESUAI_JADWAL'
        && isset($byName11['2|L.M. Syaiful Manafi.S'])
        && ($byName11['2|L.M. Syaiful Manafi.S']['jadwal_status'] ?? '') === 'SESUAI_JADWAL'
        && isset($byName11['3|Osing Kertarajasa'])
        && ($byName11['3|Osing Kertarajasa']['jadwal_status'] ?? '') === 'SESUAI_JADWAL'
        && isset($byName11['7|Israjidman Sumala'])
        && ($byName11['7|Israjidman Sumala']['jadwal_status'] ?? '') === 'PENGGANTI'
        && isset($byName11['2|Jems Samosir'])
        && ($byName11['2|Jems Samosir']['jadwal_status'] ?? '') === 'LINTAS_SATUAN'
        && isset($byName11['1|Aris Daeng'])
        && ($byName11['1|Aris Daeng']['jadwal_status'] ?? '') === 'PENGGANTI'
        && substr_count($wa11, 'Irfandy Dwi Kusuma') === 1
        && !isset($byName11['1|Soerajab, S.T'])
        && ($refByName11['ALFA|Soerajab, S.T']['check_status'] ?? '') === 'BELUM_TERCATAT'
        && str_contains($wa11, 'Soerajab❌')
        && !str_contains($wa11, 'S.I.P')
        && !str_contains($wa11, 'M.A.P'),
        'V11 #1: Report-first memakai laporan shift, jadwal sebagai acuan (SESUAI/LINTAS/PENGGANTI/BELUM_TERCATAT), zero duplikat, tampil ❌ di WA & tanpa gelar WA'
    );
    assertSk(
        str_contains($skView, 'id="skAttSourceBadge"')
        && str_contains($skView, 'id="skScheduleRefContainer"')
        && str_contains($skView, 'id="btnSkJumpScheduleRef"')
        && str_contains($skJs, 'renderScheduleReference'),
        'V11 #2: UI Tab Daftar Hadir memuat badge sumber, counter audit jadwal, dan panel acuan jadwal'
    );

    // --- V12: Tambah Personil Manual (Pengawas/Terlewat), Single & Bulk Delete, UI Modal WA & Filter Regu ---
    // 12.1 Tambah Pengawas roster (Iwan Gunawan, S.E), Pengawas non-roster (Budi Santoso), dan personil Grup 1 terlewat (Soerajab, S.T)
    $addIwan = SiagaKhususJadwalService::addManualAttendancePerson($idPerV11, $tglV11, [
        'grup_hadir_no' => 0,
        'nama' => 'Iwan Gunawan, S.E',
        'peran' => 'Pengawas',
        'status' => 'HADIR',
    ]);
    $addBudi = SiagaKhususJadwalService::addManualAttendancePerson($idPerV11, $tglV11, [
        'grup_hadir_no' => 0,
        'nama' => 'Budi Santoso, S.T',
        'peran' => 'Pengawas',
        'status' => 'HADIR',
    ]);
    $addSoer = SiagaKhususJadwalService::addManualAttendancePerson($idPerV11, $tglV11, [
        'grup_hadir_no' => 1,
        'nama' => 'Soerajab',
        'peran' => 'Korlap',
        'status' => 'HADIR',
    ]);

    $dupRejected = false;
    try {
        SiagaKhususJadwalService::addManualAttendancePerson($idPerV11, $tglV11, [
            'grup_hadir_no' => 0,
            'nama' => 'Iwan Gunawan',
            'status' => 'HADIR',
        ]);
    } catch (InvalidArgumentException) {
        $dupRejected = true;
    }

    // Pastikan bertahan setelah saveAttendanceBulk (simulasi klik "Simpan Kehadiran" dari UI)
    $bulkPayload12 = [];
    foreach (($addSoer['kehadiran']['groups'] ?? []) as $g12) {
        foreach ((array)($g12['items'] ?? []) as $it12) {
            $bulkPayload12[] = [
                'grup_hadir_no' => (int)$g12['grup_hadir_no'],
                'id_regu' => $it12['id_regu'] ?? null,
                'nama' => (string)$it12['nama'],
                'raw_nama_db' => (string)($it12['raw_nama_db'] ?? ''),
                'from_manual' => !empty($it12['from_manual']),
                'status' => (string)$it12['status'],
                'keterangan' => (string)($it12['keterangan'] ?? ''),
                'is_included' => !empty($it12['is_included']),
            ];
        }
    }
    SiagaKhususJadwalService::saveAttendanceBulk($idPerV11, $tglV11, $bulkPayload12);
    $da12After = SiagaKhususJadwalService::getDailyAttendance($idPerV11, $tglV11);
    $wa12After = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV11), $tglV11, $da12After);
    $found12 = [];
    foreach (($da12After['groups'] ?? []) as $g12) {
        foreach ((array)($g12['items'] ?? []) as $it12) {
            $found12[(int)$g12['grup_hadir_no'] . '|' . $it12['nama']] = $it12;
        }
    }
    assertSk(
        $dupRejected
        && isset($found12['0|Iwan Gunawan, S.E'])
        && isset($found12['0|Budi Santoso, S.T'])
        && isset($found12['1|Soerajab, S.T'])
        && str_contains($wa12After, 'Iwan Gunawan✅ (Pengawas)')
        && str_contains($wa12After, 'Budi Santoso✅ (Pengawas)')
        && str_contains($wa12After, 'Soerajab✅')
        && !str_contains($wa12After, 'S.E')
        && !str_contains($wa12After, 'S.T'),
        'V12 #1: addManualAttendancePerson tambah Pengawas roster/non-roster & personil terlewat, tolak duplikat, tahan Simpan Kehadiran & tanpa gelar WA'
    );

    // 12.2 Single delete & bulk delete (hapus dari SiagaKhususKehadiran sekaligus SiagaKhususLaporan.personil_nama_json)
    // Tambah timeline/alut pada Shift Bravo agar terverifikasi tidak ikut berubah saat personil dihapus
    $lapBravo = null;
    foreach (SiagaKhususModel::getLaporanByTanggal($idPerV11, $tglV11) as $lr12) {
        if ((int)$lr12['id_posko'] === $idKpp11 && (int)$lr12['shift_ke'] === 1) {
            $lapBravo = $lr12;
            break;
        }
    }
    $lapBravoId = (int)($lapBravo['id_laporan'] ?? 0);
    $db->prepare('UPDATE SiagaKhususLaporan SET timeline_json = ?, alut_json = ? WHERE id_laporan = ?')
        ->execute([
            json_encode([['jam' => '08.00', 'uraian' => 'Apel kesiapan']]),
            json_encode([['nama' => 'Rescue Car', 'jumlah' => 1, 'satuan' => 'Unit']]),
            $lapBravoId,
        ]);

    // Single delete Pengawas non-roster (Budi Santoso)
    $delOne = SiagaKhususJadwalService::deleteAttendanceEntries($idPerV11, $tglV11, [
        [
            'grup_hadir_no' => 0,
            'nama' => 'Budi Santoso, S.T',
            'raw_nama_db' => (string)($found12['0|Budi Santoso, S.T']['raw_nama_db'] ?? ''),
        ],
    ]);
    // Bulk delete: Laode Abd Rahman (dari laporan shift Bravo) + Soerajab, S.T (manual Grup 1)
    $delBulk = SiagaKhususJadwalService::deleteAttendanceEntries($idPerV11, $tglV11, [
        ['grup_hadir_no' => 1, 'nama' => 'Laode Abd Rahman', 'raw_nama_db' => ''],
        ['grup_hadir_no' => 1, 'nama' => 'Soerajab, S.T', 'raw_nama_db' => (string)($found12['1|Soerajab, S.T']['raw_nama_db'] ?? '')],
    ]);
    $wa12Del = (string)($delBulk['wa_kehadiran'] ?? '');
    $lapBravoAfter = SiagaKhususModel::getLaporanById($lapBravoId);
    assertSk(
        (int)($delOne['deleted_count'] ?? 0) >= 1
        && (int)($delBulk['deleted_count'] ?? 0) >= 2
        && !str_contains($wa12Del, 'Budi Santoso')
        && str_contains($wa12Del, 'Laode Abd Rahman❌')
        && !str_contains($wa12Del, 'Laode Abd Rahman✅')
        && str_contains($wa12Del, 'Soerajab❌')
        && !str_contains($wa12Del, 'Soerajab✅')
        && str_contains($wa12Del, 'Basrano✅')
        && str_contains($wa12Del, 'Iwan Gunawan✅ (Pengawas)')
        && count((array)($lapBravoAfter['timeline'] ?? [])) === 1
        && count((array)($lapBravoAfter['alut'] ?? [])) === 1
        && count((array)($lapBravoAfter['personil_nama'] ?? [])) === 1,
        'V12 #2: deleteAttendanceEntries (satuan & bulk) menghapus dari Kehadiran + personil_nama_json tanpa merusak timeline/alut shift'
    );

    // 12.3 Kontrak UI Modal WA Kehadiran, Filter Regu (non-mutasi), Tambah/Delete/Bulk Delete & Tailwind CSS
    $twCss = (string)file_get_contents(ROOT_DIR . '/assets/css/tailwind.css');
    assertSk(
        str_contains($skView, 'id="btnSkOpenWaKehadiranModal"')
        && str_contains($skView, 'id="skModalWaKehadiran"')
        && str_contains($skView, 'id="skWaKehadiranPre"')
        && str_contains($skView, 'id="btnSkCopyWaKehadiran"')
        && str_contains($skView, 'id="btnSkAddPersonil"')
        && str_contains($skView, 'id="skModalAddPersonil"')
        && str_contains($skView, 'id="skAttBulkBar"')
        && str_contains($skView, 'id="btnSkBulkDeleteAtt"')
        && str_contains($skView, 'id="skAttCategoryFilterBar"')
        && str_contains($skView, 'id="skAttSearchInput"')
        && str_contains($skJs, 'sk-btn-filter-regu')
        && !str_contains($skJs, 'sk-btn-toggle-regu')
        && str_contains($twCss, 'lg\\:col-span-8')
        && str_contains($twCss, 'bg-emerald-500\\/15')
        && str_contains($twCss, 'border-amber-500\\/40'),
        'V12 #3: Kontrak UI Modal WA Kehadiran, filter regu non-mutasi, Tambah/Delete/Bulk Delete & utilitas Tailwind terkompilasi'
    );

    // 12.4 Batch Add Multiple (addManualAttendanceBulk) + Kontrak Dropdown Satuan & Multiple Checklist
    $bulkAddRes = SiagaKhususJadwalService::addManualAttendanceBulk($idPerV11, $tglV11, [
        ['grup_hadir_no' => 0, 'nama' => 'Asmar, S.Sos', 'peran' => 'Pengawas', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Wahyudi, A.Md', 'peran' => 'Pilot Drone', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Iwan Gunawan, S.E', 'peran' => 'Pengawas', 'status' => 'HADIR'], // duplikat, harus dilewati aman
    ]);
    $wa12BulkAdd = (string)($bulkAddRes['wa_kehadiran'] ?? '');
    assertSk(
        (int)($bulkAddRes['added_count'] ?? 0) === 2
        && count((array)($bulkAddRes['skipped_duplicates'] ?? [])) === 1
        && str_contains($wa12BulkAdd, 'Asmar✅ (Pengawas)')
        && str_contains($wa12BulkAdd, 'Wahyudi✅ (Pilot Drone)')
        && !str_contains($wa12BulkAdd, 'S.Sos')
        && !str_contains($wa12BulkAdd, 'A.Md')
        && str_contains($skView, 'id="skAttUnitFilter"')
        && str_contains($skView, 'id="skAddAttSelectAll"')
        && str_contains($skView, 'id="btnSkAddClearChecked"')
        && str_contains($skJs, 'sk-add-sched-cb')
        && str_contains($skJs, 'id="skRefBulkBar"')
        && str_contains($skJs, 'id="btnSkRefBulkAdd"')
        && str_contains($skJs, 'sk-ref-sel')
        && str_contains($skJs, 'sk-ref-sel-all'),
        'V12 #4: addManualAttendanceBulk tambah multiple + lewati duplikat, dropdown satuan & multiple checklist UI/Acuan Jadwal'
    );

    // 12.5 Reproduksi bug live: Pengawas (Amiruddin, Syaiful, Iwan, Asmar) + Humas/Drone (Wahyudi)
    // tidak boleh hilang/tertabrak dengan Aswar Anas (Grup 2) atau Amirudin (Grup 7) saat Simpan Kehadiran,
    // dan status/toggle WA Pengawas wajib tercermin akurat pada teks WA.
    $idPerV125 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Uji Bug Pengawas Live',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-04',
        'tanggal_puncak' => '2026-12-25',
    ], 'test_user');
    SiagaKhususModel::seedDefaultPoskos($idPerV125);
    SiagaKhususJadwalService::seedNataru2026Preset($idPerV125, true);
    $poskos125 = SiagaKhususModel::getPoskos($idPerV125, true);
    $pk125 = static function (string $kw) use ($poskos125): int {
        foreach ($poskos125 as $pk) {
            if (stripos((string)$pk['nama_unit_wa'], $kw) !== false) return (int)$pk['id_posko'];
        }
        return 0;
    };
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV125, 'id_posko' => $pk125('PACITAN'), 'tanggal' => '2026-12-20', 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Nusantara', 'personil_regu' => 'ALFA, DELTA',
        'personil_nama' => ['Aswar Anas', 'Heriyanto Patabang'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV125, 'id_posko' => $pk125('Muna'), 'tanggal' => '2026-12-20', 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Raha', 'personil_regu' => 'Alfa',
        'personil_nama' => ['Amirudin', 'Ld. Muh. Bohari'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV125, 'id_posko' => $pk125('KANTOR PENCARIAN'), 'tanggal' => '2026-12-20', 'shift_ke' => 1,
        'shift_label' => 'Shift Hotel', 'tempat' => 'Pelabuhan Amolengo', 'personil_regu' => 'Regu Hotel',
        'personil_nama' => ['Irham Herman', 'Muh. Aris, S.H'],
    ], 'test_user');

    $bulk125 = SiagaKhususJadwalService::addManualAttendanceBulk($idPerV125, '2026-12-20', [
        ['grup_hadir_no' => 0, 'nama' => 'Amiruddin, A.S., S.Sos', 'peran' => 'Kepala Kantor / Pengawas', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Syaiful Wijanarta, S.E', 'peran' => 'Kasi Operasi & Siaga', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Iwan Gunawan, S.E', 'peran' => 'Pengawas', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Asmar, S.Sos', 'peran' => 'Pengawas', 'status' => 'HADIR'],
        ['grup_hadir_no' => 0, 'nama' => 'Wahyudi, A.Md', 'peran' => 'Humas', 'status' => 'HADIR'],
    ]);

    // Simulasi klik Simpan Kehadiran dari UI (termasuk preserve_group: true)
    $saveItems125 = [];
    foreach (($bulk125['kehadiran']['groups'] ?? []) as $g125) {
        foreach ((array)($g125['items'] ?? []) as $it125) {
            $saveItems125[] = [
                'grup_hadir_no' => (int)$g125['grup_hadir_no'],
                'id_regu' => $it125['id_regu'] ?? null,
                'nama' => (string)$it125['nama'],
                'raw_nama_db' => (string)($it125['raw_nama_db'] ?? ''),
                'from_manual' => !empty($it125['from_manual']),
                'preserve_group' => true,
                'status' => (string)$it125['status'],
                'keterangan' => (string)($it125['keterangan'] ?? ''),
                'is_included' => !empty($it125['is_included']),
            ];
        }
    }
    SiagaKhususJadwalService::saveAttendanceBulk($idPerV125, '2026-12-20', $saveItems125);
    $da125 = SiagaKhususJadwalService::getDailyAttendance($idPerV125, '2026-12-20');
    $wa125 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV125), '2026-12-20', $da125);
    $map125 = [];
    foreach (($da125['groups'] ?? []) as $g125) {
        foreach ((array)($g125['items'] ?? []) as $it125) {
            $map125[(int)$g125['grup_hadir_no'] . '|' . $it125['nama']] = $it125;
        }
    }

    // Ubah status Syaiful -> DINAS_LUAR & matikan is_included Iwan Gunawan
    foreach ($saveItems125 as &$si) {
        if ($si['grup_hadir_no'] === 0 && str_contains($si['nama'], 'Syaiful Wijanarta')) {
            $si['status'] = 'DINAS_LUAR';
            $si['keterangan'] = 'DL Jakarta';
        }
        if ($si['grup_hadir_no'] === 0 && str_contains($si['nama'], 'Iwan Gunawan')) {
            $si['is_included'] = false;
        }
    }
    unset($si);
    SiagaKhususJadwalService::saveAttendanceBulk($idPerV125, '2026-12-20', $saveItems125);
    $da125b = SiagaKhususJadwalService::getDailyAttendance($idPerV125, '2026-12-20');
    $wa125b = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV125), '2026-12-20', $da125b);

    assertSk(
        (int)($bulk125['added_count'] ?? 0) === 5
        && isset($map125['0|Amiruddin, A.S., S.Sos'])
        && isset($map125['0|Syaiful Wijanarta, S.E'])
        && isset($map125['0|Iwan Gunawan, S.E'])
        && isset($map125['0|Asmar, S.Sos'])
        && isset($map125['0|Wahyudi, A.Md'])
        && isset($map125['1|Muh. Aris, S.H'])
        && isset($map125['2|Aswar Anas'])
        && isset($map125['7|Amirudin'])
        && str_contains($wa125, 'Amiruddin, A.S.✅ (Kepala Kantor / Pengawas)')
        && str_contains($wa125, 'Syaiful Wijanarta✅ (Kasi Operasi & Siaga)')
        && str_contains($wa125, 'Iwan Gunawan✅ (Pengawas)')
        && str_contains($wa125, 'Asmar✅ (Pengawas)')
        && str_contains($wa125, '*Humas & Pilot Drone :*')
        && str_contains($wa125, 'Wahyudi✅')
        && str_contains($wa125, 'Aswar Anas✅')
        && str_contains($wa125, 'Amirudin✅')
        && str_contains($wa125b, 'Syaiful Wijanarta❌ (DL Jakarta)')
        && !str_contains($wa125b, 'Iwan Gunawan')
        && str_contains($skView, 'id="skAddAttLoadingBanner"')
        && str_contains($skJs, 'setButtonLoading')
        && str_contains($skJs, 'preserve_group: true'),
        'V12 #5: Pengawas & Humas/Drone tahan Simpan Kehadiran tanpa tabrakan Aswar/Amirudin, WA sinkron status/toggle, & indikator loading aktif'
    );

    // 12.6 Verifikasi 4 koreksi: WA ✅ / ❌ (keterangan), BELUM_TERCATAT tampil ❌ tanpa header ganda, hapus toggle WA, & ikon aksi Lihat/Edit/Hapus/Unduh
    $idPerV126 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Uji WA Belum Tercatat',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-04',
        'tanggal_puncak' => '2026-12-25',
    ], 'test_user');
    SiagaKhususModel::seedDefaultPoskos($idPerV126);
    SiagaKhususJadwalService::seedNataru2026Preset($idPerV126, true);
    $poskos126 = SiagaKhususModel::getPoskos($idPerV126, true);
    $pk126 = static function (string $kw) use ($poskos126): int {
        foreach ($poskos126 as $pk) {
            if (stripos((string)$pk['nama_unit_wa'], $kw) !== false) return (int)$pk['id_posko'];
        }
        return 0;
    };
    // Input laporan shift parsial hanya untuk Regu Echo (sisakan anggota Echo & seluruh regu Alfa belum tercatat)
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV126, 'id_posko' => $pk126('KANTOR PENCARIAN'), 'tanggal' => '2026-12-20', 'shift_ke' => 1,
        'shift_label' => 'Regu Echo', 'tempat' => 'Pelabuhan Torobulu', 'personil_regu' => 'Regu Echo',
        'personil_nama' => ['Sarlan'],
    ], 'test_user');
    $da126 = SiagaKhususJadwalService::getDailyAttendance($idPerV126, '2026-12-20');
    $wa126 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV126), '2026-12-20', $da126);
    $echoHeaderCount = substr_count($wa126, '*Personil Team Echo');
    $alfaMissing = false;
    $echoMissingCount = 0;
    $grup2to7Missing = null;
    foreach (($da126['schedule_reference']['groups'] ?? []) as $rg126) {
        $rgNo = (int)($rg126['grup_hadir_no'] ?? 0);
        foreach ((array)($rg126['items'] ?? []) as $ri126) {
            if (($ri126['check_status'] ?? '') !== 'BELUM_TERCATAT') continue;
            $rNmClean = SiagaKhususJadwalService::stripAcademicTitles((string)$ri126['nama'], true);
            if ($rgNo === 1 && strtoupper((string)($ri126['nama_regu'] ?? '')) === 'ALFA') {
                $alfaMissing = str_contains($wa126, $rNmClean . '❌');
            }
            if ($rgNo === 1 && strtoupper((string)($ri126['nama_regu'] ?? '')) === 'ECHO') {
                if (str_contains($wa126, $rNmClean . '❌')) {
                    $echoMissingCount++;
                }
            }
            if ($rgNo >= 2 && $grup2to7Missing === null) {
                $grup2to7Missing = $rNmClean;
            }
        }
    }
    $dokViewFresh = (string)file_get_contents(ROOT_DIR . '/views/dokumentasi/index.php');
    $cleanedWaTest = SiagaKhususJadwalService::cleanDisplayName('1. Amiruddin✅ ❌');
    assertSk(
        !str_contains($wa126, '☑️')
        && $echoHeaderCount === 1
        && str_contains($wa126, 'Sarlan✅')
        && str_contains($wa126, 'Amiruddin, A.S.❌ (Kepala Kantor / Pengawas)')
        && str_contains($wa126, 'Syaiful Wijanarta❌ (Kasi Operasi & Siaga)')
        && str_contains($wa126, 'Asmar❌ (Pengawas)')
        && $alfaMissing
        && $echoMissingCount >= 1
        && $grup2to7Missing !== null
        && str_contains($wa126, $grup2to7Missing . '❌')
        && substr_count($wa126, 'Kepala Kantor Pencarian dan Pertolongan Kelas A Kendari') === 0
        && substr_count($wa126, 'Kasi Operasi dan Siaga KPP Kendari') === 0
        && $cleanedWaTest === 'Amiruddin'
        && !str_contains($skView, 'skp-wa-toggle')
        && !str_contains($skJs, 'skp-wa-toggle')
        && !str_contains($skJs, 'sk-att-inc')
        && str_contains($skJs, 'EYE_SVG')
        && str_contains($skJs, 'EDIT_SVG')
        && str_contains($skJs, 'DOWNLOAD_SVG')
        && str_contains($skJs, 'TRASH_SVG')
        && str_contains($skJs, '${EYE_SVG}<span>Lihat</span>')
        && str_contains($skJs, '${EDIT_SVG}<span>Edit</span>')
        && str_contains($skJs, '${DOWNLOAD_SVG}<span>Unduh</span>')
        && str_contains($skJs, '${TRASH_SVG}<span>Hapus</span>')
        && str_contains($skView, 'sk-btn-edit-shift inline-flex items-center gap-1')
        && str_contains($dokViewFresh, '<span>Lihat</span>')
        && str_contains($dokViewFresh, '<span>Edit</span>')
        && str_contains($dokViewFresh, '<span>Unduh</span>'),
        'V12 #6: WA tampilkan BELUM_TERCATAT (Grup 0, 1 gabung team tanpa duplikat header, & Grup 2-7) dengan ❌, ikon ✅/❌, toggle WA terhapus, & ikon SVG Lihat/Edit/Hapus/Unduh aktif'
    );

    // 12.7 Deduplikasi token nama regu header Grup non-1 & prefix fonetik gabungan kata (Muh. Wira Hadi <-> Muh. Wirahadi Putra B)
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPerV126, 'id_posko' => $pk126('PACITAN'), 'tanggal' => '2026-12-19', 'shift_ke' => 1,
        'shift_label' => 'Shift 1', 'tempat' => 'Pelabuhan Nusantara', 'personil_regu' => 'ALFA, BRAVO, DELTA',
        'personil_nama' => ['Heriyanto Patabang', 'Muh. Wirahadi Putra B'],
    ], 'test_user');
    $da127 = SiagaKhususJadwalService::getDailyAttendance($idPerV126, '2026-12-19');
    $wa127 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPerV126), '2026-12-19', $da127);
    $mWira = SiagaKhususJadwalService::matchCanonicalPerson('Muh. Wira Hadi', [['nama' => 'Muh. Wirahadi Putra B', 'grup_hadir_no' => 2]], 2);
    $mRizAlfi = SiagaKhususJadwalService::matchCanonicalPerson('Muh. Rizal', [['nama' => 'Muh. Rizal Alfi', 'grup_hadir_no' => 2]], 2);
    $mRizRidwan = SiagaKhususJadwalService::matchCanonicalPerson('Muh. Rizal', [['nama' => 'Muh. Ridwan', 'grup_hadir_no' => 2]], 2);
    assertSk(
        str_contains($wa127, '*2. KN SAR Pacitan (ALFA, BRAVO, DELTA) :*')
        && !str_contains($wa127, 'BRAVO, DELTA, BRAVO')
        && str_contains($wa127, 'Muh. Wira Hadi✅')
        && !str_contains($wa127, 'Muh. Wira Hadi❌')
        && $mWira !== null && ($mWira['method'] ?? '') === 'phonetic'
        && ($mRizAlfi['method'] ?? '') !== 'phonetic'
        && $mRizRidwan === null,
        'V12 #7: Header Grup non-1 deduplikasi token regu koma & prefix fonetik cocokkan "Muh. Wira Hadi" <-> "Muh. Wirahadi Putra B" tanpa memicu single-sig-token'
    );

    // 12.8 Perbaikan Impor Jadwal AI (PDF): maxOutputTokens 65536, JSON mode, thinkingLevel low, format map ringkas, error MAX_TOKENS transparan, fallback Ghostscript, apiUrl & apply-import atomik
    $origAiJson = $db->query("SELECT ai_config_json FROM AppSettings WHERE id = 1")->fetchColumn();
    $origGeminiKey = $db->query("SELECT gemini_api_key FROM AppSettings WHERE id = 1")->fetchColumn();
    $sampleStream = "BT /F1 12 Tf 50 700 Td (JADWAL SIAGA: REGU ALFA - Irham Herman - 2026-12-18 SK1) Tj ET";
    $samplePdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>endobj\n4 0 obj<< /Length " . strlen($sampleStream) . " >>stream\n{$sampleStream}\nendstream endobj\n5 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj\nxref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000241 00000 n \n0000000370 00000 n \ntrailer<< /Size 6 /Root 1 0 R >>\nstartxref\n440\n%%EOF";
    $geminiCfg128 = json_encode([
        'default_key_id' => 'test_gem',
        'auto_fallback' => true,
        'keys' => [[
            'id' => 'test_gem',
            'label' => 'Test Gemini',
            'provider' => 'gemini',
            'api_key' => 'AIzaTestKey123456',
            'model' => 'gemini-4-helium',
            'is_active' => true,
        ]],
    ]);
    $deepseekCfg128 = json_encode([
        'default_key_id' => 'test_ds',
        'auto_fallback' => false,
        'keys' => [[
            'id' => 'test_ds',
            'label' => 'Test DeepSeek',
            'provider' => 'deepseek',
            'api_key' => 'sk-test-deepseek-123',
            'model' => 'deepseek-chat',
            'is_active' => true,
        ]],
    ]);
    $db->prepare("UPDATE AppSettings SET ai_config_json = ?, gemini_api_key = '' WHERE id = 1")->execute([$geminiCfg128]);
    $capturedPayload128 = null;
    $capturedTimeout128 = 0;
    try {
        AiHelper::setHttpClient(static function (string $url, array $headers, array $payload, int $timeout) use (&$capturedPayload128, &$capturedTimeout128): array {
            $capturedPayload128 = $payload;
            $capturedTimeout128 = $timeout;
            return [
                'http_code' => 200,
                'error' => '',
                'body' => json_encode([
                    'modelVersion' => 'gemini-helium',
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => json_encode([
                            'regus' => [[
                                'grup_hadir_no' => 1,
                                'grup_hadir_nama' => 'Kantor SAR Kendari',
                                'sub_satuan' => 'KPP Kendari',
                                'nama_regu' => 'ALFA',
                                'anggota' => ['Irham Herman', ['nama' => 'Asmar', 'peran' => 'Pengawas']],
                                'jadwal' => ['2026-12-18' => 'SK1', '2026-12-19' => 'OFF', '2026-12-20' => 'SK2'],
                            ]],
                        ])]]],
                    ]],
                ]),
            ];
        });
        $perCtx128 = SiagaKhususModel::getPeriodeById($idPerV126);
        $impAiOk = AiHelper::parseSiagaKhususJadwal('', $samplePdf, $poskos126, $perCtx128 ?: []);
        $saved128 = !empty($impAiOk['success'])
            ? SiagaKhususJadwalService::applyImportedSchedule($idPerV126, $impAiOk['data'], true)
            : ['regu_saved' => 0, 'jadwal_saved' => 0];

        // Uji MAX_TOKENS: pesan error harus menyebut MAX_TOKENS (bukan menyesatkan "tambahkan API Key Gemini")
        AiHelper::setHttpClient(static function (string $url): array {
            return [
                'http_code' => 200,
                'error' => '',
                'body' => json_encode([
                    'candidates' => [[
                        'finishReason' => 'MAX_TOKENS',
                        'content' => ['parts' => [['text' => '{"regus":[{"nama_regu":"ALFA","ang']]],
                    ]],
                ]),
            ];
        });
        $impAiTrunc = AiHelper::parseSiagaKhususJadwal('', $samplePdf, $poskos126, $perCtx128 ?: []);

        // Uji fallback Ghostscript (tanpa key Gemini, hanya DeepSeek mock)
        $db->prepare("UPDATE AppSettings SET ai_config_json = ?, gemini_api_key = '' WHERE id = 1")->execute([$deepseekCfg128]);
        $dsSawPdfText = false;
        AiHelper::setHttpClient(static function (string $url, array $headers, array $payload) use (&$dsSawPdfText): array {
            $userMsg = (string)($payload['messages'][1]['content'] ?? '');
            if (str_contains($userMsg, 'REGU ALFA') && str_contains($userMsg, 'Irham Herman')) {
                $dsSawPdfText = true;
            }
            return [
                'http_code' => 200,
                'error' => '',
                'body' => json_encode([
                    'model' => 'deepseek-chat',
                    'choices' => [['message' => ['content' => json_encode([
                        'regus' => [[
                            'grup_hadir_no' => 1,
                            'nama_regu' => 'ALFA',
                            'anggota' => ['Irham Herman'],
                            'jadwal' => ['2026-12-18' => 'SK1'],
                        ]],
                    ])]]],
                ]),
            ];
        });
        $impAiDs = AiHelper::parseSiagaKhususJadwal('', $samplePdf, $poskos126, $perCtx128 ?: []);
        $apiCtrlSrc = (string)file_get_contents(ROOT_DIR . '/api/controllers/SiagaKhususApiController.php');

        assertSk(
            !empty($impAiOk['success'])
            && ($capturedPayload128['generationConfig']['maxOutputTokens'] ?? 0) === 65536
            && ($capturedPayload128['generationConfig']['responseMimeType'] ?? '') === 'application/json'
            && ($capturedPayload128['generationConfig']['thinkingConfig']['thinkingLevel'] ?? '') === 'medium'
            && $capturedTimeout128 === 120
            && str_contains((string)($capturedPayload128['systemInstruction']['parts'][0]['text'] ?? ''), '2026-12-18 s.d. 2027-01-04')
            && count((array)($impAiOk['data']['regus'][0]['anggota'] ?? [])) === 2
            && ($impAiOk['data']['regus'][0]['anggota'][1]['peran'] ?? '') === 'Pengawas'
            && count((array)($impAiOk['data']['regus'][0]['jadwal'] ?? [])) === 2
            && (int)$saved128['regu_saved'] === 1
            && (int)$saved128['jadwal_saved'] === 2
            && empty($impAiTrunc['success'])
            && str_contains((string)($impAiTrunc['error'] ?? ''), 'MAX_TOKENS')
            && !str_contains((string)($impAiTrunc['error'] ?? ''), 'tambahkan API Key Gemini')
            && !empty($impAiDs['success'])
            && $dsSawPdfText
            && str_contains($skJs, "str.indexOf('?')")
            && str_contains($skJs, '/siaga-khusus/jadwal/apply-import')
            && str_contains($apiCtrlSrc, '/siaga-khusus/jadwal/apply-import'),
            'V12 #8: Impor PDF AI (maxOutputTokens 65536, JSON mode, thinkingLevel low, map ringkas, error MAX_TOKENS, fallback Ghostscript, fix apiUrl & apply-import atomik)'
        );
    } finally {
        AiHelper::setHttpClient(null);
        $db->prepare("UPDATE AppSettings SET ai_config_json = ?, gemini_api_key = ? WHERE id = 1")->execute([$origAiJson === false ? null : $origAiJson, (string)($origGeminiKey ?: '')]);
    }

    // === V12 #9: Perbaikan Unduh PDF (.sk-sheet), Favicon Tab, & Redesign Halaman Cetak ===
    $pdfExpSrc = (string)file_get_contents(ROOT_DIR . '/assets/js/pdf_document_exporter.js');
    $skPrintSrc = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/print.php');
    $renopsPrintSrc = (string)file_get_contents(ROOT_DIR . '/views/operasi/renops_smeac_print.php');
    $braPrintSrc = (string)file_get_contents(ROOT_DIR . '/views/bra/public_print.php');
    $chromeSvcSrc = (string)file_get_contents(ROOT_DIR . '/services/ChromePdfService.php');

    assertSk(
        str_contains($pdfExpSrc, 'window.downloadOfficialPdf = function')
        && str_contains($pdfExpSrc, ".sk-sheet")
        && !str_contains($pdfExpSrc, '⏳')
        && str_contains($pdfExpSrc, 'aria-busy')
        && str_contains($pdfExpSrc, 'data-pdf-status')
        && str_contains($chromeSvcSrc, 'runWithTimeout($cmd, 30)')
        && str_contains($skPrintSrc, "assetUrl('favicon.png')")
        && str_contains($skPrintSrc, "assetUrl('favicon.ico')")
        && !str_contains($skPrintSrc, 'rel="icon" type="image/svg+xml"')
        && str_contains($skPrintSrc, 'getAppLogoUrl()')
        && str_contains($skPrintSrc, 'role="toolbar"')
        && !str_contains($skPrintSrc, "pdf_document_exporter.js') ?>\" defer fetchpriority=\"low\"")
        && str_contains($renopsPrintSrc, "assetUrl('favicon.png')")
        && str_contains($renopsPrintSrc, "assetUrl('favicon.ico')")
        && !str_contains($renopsPrintSrc, 'rel="icon" type="image/svg+xml"')
        && str_contains($renopsPrintSrc, 'getAppLogoUrl()')
        && str_contains($renopsPrintSrc, 'role="toolbar"')
        && !str_contains($renopsPrintSrc, "pdf_document_exporter.js') ?>\" defer fetchpriority=\"low\"")
        && str_contains($braPrintSrc, "assetUrl('favicon.png')")
        && str_contains($braPrintSrc, "assetUrl('favicon.ico')")
        && !str_contains($braPrintSrc, 'rel="icon" type="image/svg+xml"')
        && str_contains($braPrintSrc, 'src="<?= e($customLogo) ?>"')
        && str_contains($braPrintSrc, 'role="toolbar"'),
        'V12 #9: Exporter mendukung .sk-sheet (tanpa emoji), timeout 30s, & 3 halaman cetak memakai favicon.png/ico + logo aplikasi + toolbar'
    );

    $docPdf129 = SiagaKhususComposerService::resolveDocument($idPeriode, $tglV10);
    if ($docPdf129 !== null && ChromePdfService::findChromeBinary() !== null) {
        $doc = $docPdf129;
        $mode = 'pratinjau';
        $qrUrl = null;
        $versiLabel = 'DRAF';
        $isPublic = false;
        $backUrl = BASE_URL . '/siaga_khusus.php?view=dokumen&id_periode=' . $idPeriode . '&tanggal=' . $tglV10;
        $digantikanOleh = null;
        ob_start();
        include ROOT_DIR . '/views/siaga_khusus/print.php';
        $htmlPdf129 = (string)ob_get_clean();
        $pdfBytes129 = SiagaKhususPublisherService::renderHtmlToPdf($htmlPdf129);
        assertSk(
            is_string($pdfBytes129) && str_starts_with($pdfBytes129, '%PDF-') && strlen($pdfBytes129) > 10000,
            'V12 #10: Render PDF vektor dari views/siaga_khusus/print.php hasil redesign menghasilkan %PDF- valid (>10KB)'
        );
    } else {
        assertSk(false, 'V12 #10: Dokumen uji atau biner Chrome Headless tidak tersedia');
    }

    // === V12 #11: Akurasi Amiruddin AS vs Amiruddin, Tab Jadwal & Regu + Monitoring Shift, & Smart Ekstrak/Analis ===
    $roster1211 = [
        [
            'nama' => 'Amiruddin, A.S., S.Sos',
            'peran' => 'Kepala Kantor / Pengawas',
            'id_regu' => 901,
            'nama_regu' => 'PENGAWAS',
            'sub_satuan' => 'Pengawas',
            'grup_hadir_no' => 0,
            'grup_hadir_nama' => 'Pengawas, Humas dan Pilot Drone',
            'is_scheduled_today' => true,
        ],
        [
            'nama' => 'Amirudin',
            'peran' => '',
            'id_regu' => 902,
            'nama_regu' => 'ALFA',
            'sub_satuan' => 'USS Muna',
            'grup_hadir_no' => 7,
            'grup_hadir_nama' => 'Unit Siaga SAR Muna',
            'is_scheduled_today' => true,
        ],
    ];
    $mAs1 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin AS', $roster1211, null);
    $mAs2 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin, A.S.', $roster1211, 7);
    $mAs3 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin A.S., S.Sos', $roster1211, null);
    $mUss1 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin', $roster1211, 0);
    $mUss2 = SiagaKhususJadwalService::matchCanonicalPerson('Amirudin', $roster1211, 7);
    $mUssOnlyG0 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin', [$roster1211[0]], 0);
    $mAsOnlyG7 = SiagaKhususJadwalService::matchCanonicalPerson('Amiruddin AS', [$roster1211[1]], 7);

    // Uji guard pasca-AI: walau AI mock mencoba memetakan silang "Amiruddin" -> "Amiruddin, A.S., S.Sos", harus DITOLAK
    $idPer1211 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Uji Amiruddin Split',
        'judul_dokumen' => 'UJI AMIRUDDIN SPLIT',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2026-12-25',
    ], 'test_user');
    $rG0_1211 = SiagaKhususJadwalService::saveRegu([
        'id_periode' => $idPer1211, 'grup_hadir_no' => 0, 'grup_hadir_nama' => 'Pengawas, Humas dan Pilot Drone',
        'sub_satuan' => 'Pengawas', 'nama_regu' => 'PENGAWAS',
        'anggota' => [['nama' => 'Amiruddin, A.S., S.Sos', 'peran' => 'Kepala Kantor / Pengawas']],
    ]);
    $rG7_1211 = SiagaKhususJadwalService::saveRegu([
        'id_periode' => $idPer1211, 'grup_hadir_no' => 7, 'grup_hadir_nama' => 'Unit Siaga SAR Muna',
        'sub_satuan' => 'USS Muna', 'nama_regu' => 'ALFA',
        'anggota' => [['nama' => 'Amirudin', 'peran' => '']],
    ]);
    SiagaKhususJadwalService::saveJadwalCells($idPer1211, [
        ['id_regu' => $rG0_1211, 'tanggal' => '2026-12-21', 'kode_tugas' => 'SK'],
        ['id_regu' => $rG7_1211, 'tanggal' => '2026-12-21', 'kode_tugas' => 'SK'],
    ]);
    $db->prepare("INSERT INTO SiagaKhususKehadiran (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included) VALUES (?, '2026-12-21', NULL, 0, 'Amiruddin, A.S., S.Sos', 'HADIR', '', 1), (?, '2026-12-21', NULL, 7, 'Amiruddin', 'HADIR', '', 1)")
        ->execute([$idPer1211, $idPer1211]);
    $da1211 = SiagaKhususJadwalService::getDailyAttendance($idPer1211, '2026-12-21');
    $wa1211 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPer1211), '2026-12-21', $da1211);
    $foundG0_1211 = false;
    $foundG7_1211 = false;
    foreach ($da1211['groups'] ?? [] as $gg) {
        foreach ($gg['items'] ?? [] as $it) {
            if ((int)$gg['grup_hadir_no'] === 0 && str_contains((string)$it['nama'], 'Amiruddin, A.S.')) $foundG0_1211 = true;
            if ((int)$gg['grup_hadir_no'] === 7 && strtolower((string)$it['nama']) === 'amirudin') $foundG7_1211 = true;
        }
    }

    $skView1211 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/index.php');
    $skJadTab1211 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/partials/tab_jadwal.php');
    $skJs1211 = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus.js');

    assertSk(
        ($mAs1['candidate']['grup_hadir_no'] ?? -1) === 0
        && ($mAs2['candidate']['grup_hadir_no'] ?? -1) === 0
        && ($mAs3['candidate']['grup_hadir_no'] ?? -1) === 0
        && ($mUss1['candidate']['grup_hadir_no'] ?? -1) === 7
        && ($mUss2['candidate']['grup_hadir_no'] ?? -1) === 7
        && $mUssOnlyG0 === null
        && $mAsOnlyG7 === null
        && $foundG0_1211
        && $foundG7_1211
        && str_contains($wa1211, 'Amiruddin, A.S.✅')
        && str_contains($wa1211, 'Amirudin✅')
        && str_contains($skView1211, 'data-tab-btn="jadwal"')
        && str_contains($skView1211, 'Smart Ekstrak')
        && str_contains($skView1211, 'Smart Analis Jadwal')
        && str_contains($skView1211, 'Smart Analis &amp; Rapikan')
        && !str_contains($skView1211, 'id="skModalJadwal"')
        && str_contains($skJadTab1211, 'id="skJadwalMonitorWrap"')
        && str_contains($skJadTab1211, 'id="skJadwalMatrixWrap"')
        && str_contains($skJadTab1211, 'id="skFormRegu"')
        && str_contains($skJs1211, 'function setButtonSuccess(')
        && str_contains($skJs1211, 'bg-emerald-600')
        && str_contains($skJs1211, 'detectScheduleAnomalies'),
        'V12 #11: Akurasi Amiruddin AS (G0) vs Amirudin/Amiruddin (G7), Tab Jadwal & Regu + Monitoring Shift, label Smart Ekstrak/Analis, & tombol ceklis hijau'
    );

    // V12 #12: Template WA Gabungan (garis ============= & hapus sub-posko lama) + Auto-attach kolase Studio -> Siaga SAR Khusus
    $idPer1212 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Test V1212 Nataru 2026/2027',
        'judul_dokumen' => 'SIAGA SAR KHUSUS TEST V1212',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-04',
        'tanggal_puncak' => '2026-12-25',
        'is_active' => 1,
    ], 'test');
    $per1212 = SiagaKhususModel::getPeriodeById($idPer1212);
    $poskos1212 = SiagaKhususModel::getPoskos($idPer1212, true);
    $seedSubEmpty = ((string)($poskos1212[0]['sub_posko_wa'] ?? '')) === '';

    // Simulasikan baris lama yang masih menyimpan sub_posko_wa = 'POSKO : BANDARA HALUOLEO KENDARI'
    $poskos1212Dirty = $poskos1212;
    $poskos1212Dirty[0]['sub_posko_wa'] = 'POSKO : BANDARA HALUOLEO KENDARI';
    $tgl1212 = '2026-12-21';
    $tgl1212Str = SiagaKhususComposerService::formatTanggalIndo($tgl1212);
    $waGab1212 = SiagaKhususComposerService::formatWaGabungan($per1212, $tgl1212, $poskos1212Dirty, []);
    $expectedHeader1212 = $tgl1212Str . "\n\n=============\nYth : Ka. Basarnas\nCc : Pimti Madya & Pratama\n=============";

    $studioDummyPath = 'uploads/operasi_dokumentasi/dok_0_test_v1212.png';
    $studioDummyAbs = ROOT_DIR . '/' . $studioDummyPath;
    if (!is_dir(dirname($studioDummyAbs))) {
        @mkdir(dirname($studioDummyAbs), 0775, true);
    }
    file_put_contents($studioDummyAbs, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
    $createdFiles[] = $studioDummyAbs;

    $savedStudio1212 = [
        'id_dokumentasi' => 991212,
        'media_type' => 'image',
        'file_path' => $studioDummyPath,
        'thumb_path' => '',
        'judul' => 'Dokumentasi Siaga SAR Khusus H-4 Test',
        'project_json' => json_encode(['collageMode' => 'gabungan']),
    ];
    $skCtx1212 = [
        'sk_id_periode' => $idPer1212,
        'sk_tanggal' => $tgl1212,
        'sk_id_posko' => (int)$poskos1212[0]['id_posko'],
        'sk_id_laporan' => 0,
        'sk_lokasi' => '',
        'sk_mode' => '',
    ];
    $att1212a = SiagaKhususModel::attachFromStudioSave($skCtx1212, $savedStudio1212, 'test');
    $att1212b = SiagaKhususModel::attachFromStudioSave($skCtx1212, $savedStudio1212, 'test'); // idempoten
    $doc1212 = SiagaKhususComposerService::resolveDocument($idPer1212, $tgl1212);
    $foundBagD1212 = [];
    foreach ($doc1212['bagian_d'] ?? [] as $bd) {
        if (($bd['path'] ?? '') === $studioDummyPath) {
            $foundBagD1212[] = $bd;
        }
    }
    $dokItem1212 = $att1212b['dokumentasi'][0] ?? [];

    $tabDokSrc = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/partials/tab_dokumentasi.php');
    $dokCtrlSrc = (string)file_get_contents(ROOT_DIR . '/controllers/DokumentasiController.php');
    $studioJsSrc = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/operasi_dokumentasi.js');

    assertSk(
        $seedSubEmpty
        && str_contains($waGab1212, $expectedHeader1212)
        && !str_contains($waGab1212, '*Posko Kantor Pencarian dan Pertolongan Kelas A Kendari*')
        && str_contains($waGab1212, '*I. KANTOR PENCARIAN DAN PERTOLONGAN KENDARI*')
        && !str_contains($waGab1212, 'POSKO : BANDARA HALUOLEO KENDARI')
        && $att1212a !== null
        && count($att1212b['dokumentasi'] ?? []) === 1
        && ($dokItem1212['source'] ?? '') === 'studio'
        && (int)($dokItem1212['id_dokumentasi'] ?? 0) === 991212
        && ($dokItem1212['lokasi'] ?? '') === 'Seluruh Posko Siaga SAR Khusus'
        && count($foundBagD1212) === 1
        && str_contains($tabDokSrc, 'sk_id_periode')
        && str_contains($tabDokSrc, 'sk_tanggal')
        && str_contains($dokCtrlSrc, 'siagaKhususContext')
        && str_contains($studioJsSrc, 'create:sk:'),
        'V12 #12: Format WA Gabungan (garis =============, hapus header/sub-posko lama) & auto-attach kolase Studio ke Tab Dokumentasi + Bagian D (idempoten, draft terisolasi)'
    );

    // V12 #13: Smart Ekstrak tangguh terhadap karakter tersembunyi WA (U+2007, U+2060), UPDATE kapal multi-baris, regu baris bawah, & nomor lambung Alut
    $fs = "\u{2007}";
    $wj = "\u{2060}";
    $rawPacitan1213 = implode("\n", [
        'WE ARE FAMILY',
        'PROFESIONAL _ MODERN _ TERUJI',
        '',
        '───',
        '',
        'LAP. KEGIATAN SIAGA SAR KHUSUS NATAL 2026 DAN TAHUN BARU 2027',
        'KANTOR PENCARIAN DAN PERTOLONGAN KELAS A KENDARI',
        '(KN. SAR Pacitan 102)',
        'Senin, 21 Desember 2026',
        '',
        'Yth : Ka. Basarnas',
        'Cc : Pimti Madya dan Pratama',
        '',
        '📝 Pelaksanaan Giat :',
        'Hari/Tanggal : Senin, 21 Desember 2026.',
        'Tempat : Perairan selat buton Pel. ASDP Amolengo - Labuan. ',
        '',
        '🗓️ Kegiatan :',
        "{$fs}1.{$wj} {$wj}06:45 Wita : Briefing Persiapan Siaga SAR KHUSUS",
        "{$fs}2.{$wj} {$wj}07:00 Wita : Pergeseran Menuju pelabuhan Amolengo",
        "{$fs}3.{$wj} {$wj}07:20 Wita: Tiba di Pelabuhan Amolengo",
        "{$fs}4.{$wj} {$wj}07:30 Wita : Melaksanakan Pemantauan Di Pelabuhan Amolengo",
        "{$fs}5.{$wj} {$wj}09:28 Wita : Keberangkatan Kapal KMP. Rajawali",
        "{$fs}6.{$wj} {$wj}09:40 Wita : KMP. Semumu sandar di Pel. Amolengo",
        "{$fs}7.{$wj} {$wj}10:00 Wita :  Searider menuju KN. SAR PACITAN 102.",
        "{$fs}8.{$wj} {$wj}10:30 Wita :  KN. SAR PACITAN 102 Bertolak menuju Dermaga Basarnas Kawasan Timur Kendari",
        "{$fs}9.{$wj} {$wj}11:00 Wita : Tim Siaga melakukan Pemantauan Alur Pelayaran Pelabuhan Amolengo - Kendari",
        "10.{$wj} {$wj}14:30 Wita : KN. SAR PACITAN 102 Sandar Kanan Di Dermaga Basarnas Kawasan Timur Kendari",
        '',
        'Potensi YangTerlibat :',
        "{$fs}1.{$wj} {$wj}TNI AD 1 Orang",
        '   2.  ASDP 4 Orang',
        '   3.  KPLP 6 Orang',
        "{$fs}4.{$wj} {$wj}Dishub 4 Orang",
        '',
        'UPDATE :',
        'Kapal Berangkat :',
        "•{$wj}  {$wj}Nama Kapal: KMP. Rajawali Nusantara",
        "•{$wj}  {$wj}{$wj}PNP naik : 129 Orang",
        "•{$wj}  {$wj}{$wj}Rute : Amolengo - Labuan",
        '',
        'Kapal Tiba:',
        "•{$wj}  {$wj}Nama Kapal: KMP. Semumu",
        "•{$wj}  {$wj}{$wj}PNP Naik : 95 Orang",
        "•{$wj}  {$wj}{$wj}Rute : Labuan - Amolengo",
        '',
        '🗂️ Penanggung Jawab, Pengawasan & Pelaksanan Giat :',
        "{$fs}1.{$wj} {$wj}Kepala Kantor Pencarian dan Pertolongan Kelas A Kendari",
        "{$fs}2.{$wj} {$wj}Kasi Operasi dan Siaga KPP Kendari",
        "{$fs}3.{$wj} {$wj}Jumlah Tim : ",
        'CHARLIE, DELTA, ECHO :',
        "{$fs}1.{$wj} {$wj}Ruslan, S. T ✅",
        "{$fs}2.{$wj} {$wj}Ince Hasan ✅",
        "{$fs}3.{$wj} {$wj}M. Ariefsyah ✅",
        "{$fs}4.{$wj} {$wj}Makmur ✅",
        "{$fs}5.{$wj} {$wj}Mika Sanda Salempa ✅",
        "{$fs}6.{$wj} {$wj}Ismail Hamsah ✅",
        "{$fs}7.{$wj} {$wj}Aswar Anas ✅",
        "{$fs}8.{$wj} {$wj}{$wj}Abdul Rahman ✅",
        "{$fs}9.{$wj} {$wj}{$wj}Man Arva F ✅",
        "10.{$wj} {$wj}Irsan Rahman ✅",
        "11.{$wj} {$wj}Hilmawan ✅",
        "12.{$wj} {$wj}Muh. Ridwan ✅",
        "13.{$wj} {$wj}Rehan ✅",
        "14.{$wj} {$wj}Rudianto ✅",
        '',
        'ALUT DAN PALSAR YANG DIGUNAKAN',
        "{$fs}1.{$wj} {$wj}KN.SAR PACITAN 102",
        "{$fs}2.{$wj} {$wj}SEARIDER KN. SAR PACITAN 102",
        '',
        'Cuaca :',
        'Cerah ',
        '',
        '📋 HASIL KEGIATAN :',
        "•{$wj}  {$wj}Pelaksanaan Siaga SAR KHUSUS Berjalan Dengan Aman Dan Lancar",
        '',
        '🩺 Kondisi Kesehatan',
        "•{$wj}  {$wj}Personil PAM dalam keadaan baik dan Sehat.",
        'Demikian Sebagai Laporan, Terima kasih.',
    ]);

    $p1213 = SiagaKhususWaParserService::parse($rawPacitan1213, $poskos1212);
    $p1213Json = json_encode($p1213, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $pacitanPosko1213 = 0;
    foreach ($poskos1212 as $pk13) {
        if (stripos((string)$pk13['nama_unit_wa'], 'PACITAN') !== false) {
            $pacitanPosko1213 = (int)$pk13['id_posko'];
            break;
        }
    }
    $kapal1213 = $p1213['update']['kapal'] ?? [];
    $pot1213 = $p1213['potensi'] ?? [];
    $alut1213 = $p1213['alut'] ?? [];

    $capturedAiPayload1213 = null;
    $origAiJson1213 = $db->query("SELECT ai_config_json FROM AppSettings WHERE id = 1")->fetchColumn();
    $geminiCfg1213 = json_encode([
        'default_key_id' => 'test_gem_1213',
        'auto_fallback' => true,
        'keys' => [[
            'id' => 'test_gem_1213',
            'label' => 'Test Gemini',
            'provider' => 'gemini',
            'api_key' => 'AIzaTestMockKey1213',
            'model' => 'gemini-4-helium',
            'is_active' => true,
        ]],
    ], JSON_UNESCAPED_UNICODE);
    try {
        $db->prepare("UPDATE AppSettings SET ai_config_json = ? WHERE id = 1")->execute([$geminiCfg1213]);
        AiHelper::setHttpClient(static function (string $url, array $headers, array $payload) use (&$capturedAiPayload1213): array {
            $capturedAiPayload1213 = $payload;
            $badAiJson = json_encode([
                'matched_posko_id' => 0,
                'tanggal' => '',
                'tempat' => '',
                'timeline' => [],
                'potensi' => [],
                'personil_regu' => '',
                'personil_nama' => [],
                'personil_kehadiran' => [],
                'update_mode' => 'terminal',
                'update' => ['narasi' => ''],
                'alut' => [['nama' => 'KN.SAR PACITAN', 'jumlah' => 102, 'satuan' => 'Unit']],
                'cuaca' => 'Cerah',
            ], JSON_UNESCAPED_UNICODE);
            return [
                'http_code' => 200,
                'error' => '',
                'body' => json_encode([
                    'candidates' => [['content' => ['parts' => [['text' => $badAiJson]]]]],
                    'choices' => [['message' => ['content' => $badAiJson]]],
                ]),
            ];
        });
        $aiRes1213 = AiHelper::parseSiagaKhususWa($rawPacitan1213, $poskos1212);
    } finally {
        AiHelper::setHttpClient(null);
        $db->prepare("UPDATE AppSettings SET ai_config_json = ? WHERE id = 1")->execute([$origAiJson1213 === false ? null : $origAiJson1213]);
    }
    $aiPromptDump1213 = json_encode($capturedAiPayload1213 ?? [], JSON_UNESCAPED_UNICODE);
    $aiHasJsonMode1213 = isset($capturedAiPayload1213['generationConfig']['responseMimeType'])
        || (($capturedAiPayload1213['response_format']['type'] ?? '') === 'json_object');
    $aiMerged1213 = $aiRes1213['parsed'] ?? [];

    assertSk(
        $p1213Json !== false
        && !str_contains($p1213Json, "\u{FFFD}")
        && (int)($p1213['matched_posko_id'] ?? 0) === $pacitanPosko1213
        && ($p1213['tanggal'] ?? '') === '2026-12-21'
        && ($p1213['waktu_mulai'] ?? '') === '06.45'
        && ($p1213['waktu_selesai'] ?? '') === '14.30'
        && count($p1213['timeline'] ?? []) === 10
        && count($pot1213) === 4
        && ($pot1213[0]['instansi'] ?? '') === 'TNI AD' && (int)($pot1213[0]['jumlah'] ?? 0) === 1
        && ($pot1213[3]['instansi'] ?? '') === 'Dishub' && (int)($pot1213[3]['jumlah'] ?? 0) === 4
        && ($p1213['personil_regu'] ?? '') === 'CHARLIE, DELTA, ECHO'
        && count($p1213['personil_nama'] ?? []) === 14
        && ($p1213['update_mode'] ?? '') === 'pelabuhan'
        && count($kapal1213) === 2
        && ($kapal1213[0]['nama'] ?? '') === 'KMP. Rajawali Nusantara'
        && ($kapal1213[0]['status'] ?? '') === 'Berangkat'
        && ($kapal1213[0]['naik'] ?? '') === '129'
        && ($kapal1213[0]['rute'] ?? '') === 'Amolengo - Labuan'
        && ($kapal1213[1]['nama'] ?? '') === 'KMP. Semumu'
        && ($kapal1213[1]['status'] ?? '') === 'Tiba'
        && ($kapal1213[1]['naik'] ?? '') === '95'
        && ($kapal1213[1]['rute'] ?? '') === 'Labuan - Amolengo'
        && count($alut1213) === 2
        && ($alut1213[0]['nama'] ?? '') === 'KN.SAR PACITAN 102' && (int)($alut1213[0]['jumlah'] ?? 0) === 1
        && ($alut1213[1]['nama'] ?? '') === 'SEARIDER KN. SAR PACITAN 102' && (int)($alut1213[1]['jumlah'] ?? 0) === 1
        && ($p1213['cuaca'] ?? '') === 'Cerah'
        && $aiHasJsonMode1213
        && !str_contains((string)$aiPromptDump1213, "\u{2060}")
        && !str_contains((string)$aiPromptDump1213, "\u{2007}")
        && count($aiMerged1213['timeline'] ?? []) === 10
        && ($aiMerged1213['update_mode'] ?? '') === 'pelabuhan'
        && count($aiMerged1213['update']['kapal'] ?? []) === 2
        && (int)($aiMerged1213['alut'][0]['jumlah'] ?? 0) === 1,
        'V12 #13: Smart Ekstrak tangguh terhadap U+2007/U+2060 WA, json_encode valid, UPDATE kapal multi-baris, regu baris bawah, alut nomor lambung 102=1 Unit, JSON mode AI & non-destructive merge'
    );

    // V12 #14: Pembatasan ketat rentang tanggal periode [tanggal_mulai, tanggal_selesai] (mis. 2026-07-01 s.d. 2026-07-05)
    $puncakRejected1214 = false;
    try {
        SiagaKhususModel::savePeriode([
            'nama_periode' => 'Test Invalid Puncak',
            'judul_dokumen' => 'TEST INVALID PUNCAK',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-07-05',
            'tanggal_puncak' => '2026-07-10',
            'is_active' => 0,
        ], 'test');
    } catch (InvalidArgumentException) {
        $puncakRejected1214 = true;
    }

    $idPer1214 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Test V1214 Juli 2026',
        'judul_dokumen' => 'SIAGA SAR KHUSUS JULI 2026',
        'tanggal_mulai' => '2026-07-01',
        'tanggal_selesai' => '2026-07-05',
        'tanggal_puncak' => '2026-07-03',
        'is_active' => 0,
    ], 'test');
    $per1214 = SiagaKhususModel::getPeriodeById($idPer1214);
    $poskos1214 = SiagaKhususModel::getPoskos($idPer1214, true);
    $pid1214 = (int)$poskos1214[0]['id_posko'];

    $assertRejected = static function (callable $fn): bool {
        try {
            $fn();
            return false;
        } catch (InvalidArgumentException) {
            return true;
        }
    };

    $dummyPath1214 = 'uploads/siaga_khusus/sk_test_1214.jpg';
    $outDates1214 = ['2026-06-30', '2026-07-06'];
    $allOutRejected1214 = true;
    foreach ($outDates1214 as $badDate) {
        $allOutRejected1214 = $allOutRejected1214
            && $assertRejected(static fn() => SiagaKhususModel::saveLaporan(['id_periode' => $idPer1214, 'id_posko' => $pid1214, 'tanggal' => $badDate, 'shift_ke' => 1], 'test'))
            && $assertRejected(static fn() => SiagaKhususModel::manageLaporanDokumentasi($idPer1214, $badDate, $pid1214, null, 'attach', ['path' => $dummyPath1214], 'test'))
            && $assertRejected(static fn() => SiagaKhususDokumenModel::saveDraft($idPer1214, $badDate, ['sections' => []], 0))
            && $assertRejected(static fn() => SiagaKhususPublisherService::publish($idPer1214, $badDate, 'test', 0))
            && $assertRejected(static fn() => SiagaKhususJadwalService::saveAttendanceBulk($idPer1214, $badDate, []))
            && $assertRejected(static fn() => SiagaKhususJadwalService::addManualAttendancePerson($idPer1214, $badDate, ['nama' => 'Budi', 'grup_hadir_no' => 1]));
    }

    $okLapStart = SiagaKhususModel::saveLaporan(['id_periode' => $idPer1214, 'id_posko' => $pid1214, 'tanggal' => '2026-07-01', 'shift_ke' => 1], 'test');
    $okLapEnd = SiagaKhususModel::saveLaporan(['id_periode' => $idPer1214, 'id_posko' => $pid1214, 'tanggal' => '2026-07-05', 'shift_ke' => 1], 'test');
    $labelStart1214 = SiagaKhususComposerService::hitungLabelHari('2026-07-01', '2026-07-03', '2026-07-01');
    $labelEnd1214 = SiagaKhususComposerService::hitungLabelHari('2026-07-05', '2026-07-03', '2026-07-01');

    $skIndex1214 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/index.php');
    $skJs1214 = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus.js');

    assertSk(
        $puncakRejected1214
        && SiagaKhususModel::clampDateToPeriode($per1214, '2026-06-20') === '2026-07-01'
        && SiagaKhususModel::clampDateToPeriode($per1214, '2026-07-20') === '2026-07-05'
        && SiagaKhususModel::clampDateToPeriode($per1214, '2026-07-03') === '2026-07-03'
        && $allOutRejected1214
        && $okLapStart > 0 && $okLapEnd > 0
        && $labelStart1214 === 'H-2' && $labelEnd1214 === 'H+2'
        && str_contains($skIndex1214, 'id="skDateInput" value="<?= e($selectedDate) ?>" min="<?= e($periodeMinDate) ?>" max="<?= e($periodeMaxDate) ?>"')
        && str_contains($skIndex1214, 'id="skLapTanggal" required value="<?= e($selectedDate) ?>" min="<?= e($lapMinDate) ?>" max="<?= e($periodeMaxDate) ?>"')
        && str_contains($skIndex1214, '$canPrevDate')
        && str_contains($skIndex1214, '$canNextDate')
        && str_contains($skJs1214, 'function isDateWithinPeriode(')
        && str_contains($skJs1214, 'function clampToPeriodeDate('),
        'V12 #14: Pembatasan rentang tanggal periode [mulai..selesai] memblokir tanggal di luar rentang pada laporan/dok/draf/terbit/kehadiran, clamp & UI guard aktif'
    );

    // V12 #15: Pratinjau WA per Unit & format standar siap impor (tanpa tujuan Ka. Basarnas) + round-trip bersih
    $pacitanPosko1215 = null;
    foreach ($poskos1214 as $pk15) {
        if (stripos((string)$pk15['nama_unit_wa'], 'PACITAN') !== false) {
            $pacitanPosko1215 = $pk15;
            break;
        }
    }
    $lap1215 = [
        'tanggal' => '2026-07-02',
        'tempat' => 'Pelabuhan ASDP Amolengo - Labuan',
        'waktu_mulai' => '06.45',
        'waktu_selesai' => '14.30',
        'timeline' => [
            ['jam' => '06.45', 'uraian' => 'Briefing Persiapan Siaga'],
            ['jam' => '14.30', 'uraian' => 'Sandar di Dermaga Kendari'],
        ],
        'potensi' => [
            ['instansi' => 'TNI AD', 'jumlah' => 2],
            ['instansi' => 'ASDP', 'jumlah' => 4],
        ],
        'update_mode' => 'pelabuhan',
        'update' => [
            'kapal' => [
                ['nama' => 'KMP. Rajawali Nusantara', 'status' => 'Berangkat', 'jam' => '09.28', 'rute' => 'Amolengo - Labuan', 'naik' => '129', 'turun' => '', 'lanjut' => '', 'kendaraan' => '5'],
            ],
            'catatan' => '',
        ],
        'personil_regu' => 'CHARLIE, DELTA, ECHO',
        'personil_nama' => ['Ruslan, S.T', 'Ince Hasan (Cuti)'],
        'alut' => [
            ['nama' => 'KN. SAR PACITAN 102', 'jumlah' => 1, 'satuan' => 'Unit'],
        ],
        'cuaca' => 'Cerah Berawan',
        'hasil_kegiatan' => 'Pelaksanaan Siaga SAR Khusus berjalan lancar.',
        'kondisi_kesehatan' => 'Seluruh personil sehat.',
    ];
    $waUnit1215 = SiagaKhususComposerService::formatWaUnit($per1214, $pacitanPosko1215, $lap1215);
    $rt1215 = SiagaKhususWaParserService::parse($waUnit1215, $poskos1214);
    $skView1215 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/index.php');
    $skJs1215 = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus.js');

    assertSk(
        !str_contains($waUnit1215, 'Yth : Ka. Basarnas')
        && !str_contains($waUnit1215, 'Cc : Pimti')
        && !str_contains($waUnit1215, 'Dasar Kegiatan')
        && !str_contains($waUnit1215, 'TTD')
        && !str_contains($waUnit1215, 'Ka. KPP KDI')
        && (int)($rt1215['matched_posko_id'] ?? 0) === (int)$pacitanPosko1215['id_posko']
        && ($rt1215['tanggal'] ?? '') === '2026-07-02'
        && ($rt1215['tempat'] ?? '') === 'Pelabuhan ASDP Amolengo - Labuan'
        && ($rt1215['waktu_mulai'] ?? '') === '06.45'
        && ($rt1215['waktu_selesai'] ?? '') === '14.30'
        && count($rt1215['timeline'] ?? []) === 2
        && count($rt1215['potensi'] ?? []) === 2
        && ($rt1215['personil_regu'] ?? '') === 'CHARLIE, DELTA, ECHO'
        && count($rt1215['personil_nama'] ?? []) === 2
        && ($rt1215['personil_kehadiran'][1]['status'] ?? '') === 'CUTI'
        && ($rt1215['update_mode'] ?? '') === 'pelabuhan'
        && count($rt1215['update']['kapal'] ?? []) === 1
        && ($rt1215['update']['kapal'][0]['kendaraan'] ?? '') === '5'
        && ($rt1215['update']['catatan'] ?? '') === ''
        && ($rt1215['alut'][0]['nama'] ?? '') === 'KN. SAR PACITAN 102'
        && (int)($rt1215['alut'][0]['jumlah'] ?? 0) === 1
        && ($rt1215['cuaca'] ?? '') === 'Cerah Berawan'
        && ($rt1215['hasil_kegiatan'] ?? '') === 'Pelaksanaan Siaga SAR Khusus berjalan lancar.'
        && ($rt1215['kondisi_kesehatan'] ?? '') === 'Seluruh personil sehat.'
        && str_contains($skView1215, 'id="skModalWaUnit"')
        && str_contains($skView1215, 'id="skWaUnitPre"')
        && str_contains($skView1215, 'id="btnSkCopyWaUnitModal"')
        && str_contains($skView1215, 'sk-btn-preview-unit')
        && str_contains($skJs1215, 'function openWaUnitModal(')
        && str_contains($skJs1215, "'skModalWaUnit'"),
        'V12 #15: Format WA per Unit standar siap impor (tanpa Ka. Basarnas), round-trip parser bersih, & modal pratinjau WA Unit tersedia'
    );

    // === V12 #16: Kategori Objek Wisata / Pantai Wisata (4 tingkat kepadatan, keterangan umum tanpa waktu) & Pembersihan Label Shift -> Nama Regu ===
    $idPer1216 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Test V1216 Wisata & Regu',
        'judul_dokumen' => 'SIAGA SAR KHUSUS TEST V1216',
        'tanggal_mulai' => '2026-12-20',
        'tanggal_selesai' => '2026-12-28',
        'tanggal_puncak' => '2026-12-25',
    ], 'test_user');
    $poskoWisataId = SiagaKhususModel::savePosko([
        'id_periode' => $idPer1216,
        'urutan_wa' => 8,
        'nama_unit_wa' => 'TIM PANTAI TORONIPA',
        'grup_pdf_no' => 7,
        'grup_pdf_nama' => 'Objek Wisata Pantai Toronipa',
        'label_personil_pdf' => 'Tim Pantai Toronipa',
        'lokasi_default' => 'Pantai Toronipa',
        'tipe_update' => 'wisata',
        'patroli_default' => 'Patroli Ke Pantai Toronipa',
    ]);
    $poskos1216 = SiagaKhususModel::getPoskos($idPer1216, true);
    $kppPosko1216 = $poskos1216[0];
    $wisataPosko1216 = null;
    foreach ($poskos1216 as $pk16) {
        if ((int)$pk16['id_posko'] === $poskoWisataId) {
            $wisataPosko1216 = $pk16;
            break;
        }
    }

    // 16a. Simpan laporan 4 tingkat + normalisasi + sinkronisasi shift_label ke personil_regu
    $tgl1216 = '2026-12-22';
    $lapW1 = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer1216,
        'id_posko' => $poskoWisataId,
        'tanggal' => $tgl1216,
        'shift_ke' => 0,
        'shift_label' => 'Shift 1',
        'personil_regu' => 'REGU ALFA',
        'personil_nama' => ['Andi Pratama'],
        'tempat' => 'Pantai Toronipa',
        'waktu_mulai' => '08.00',
        'waktu_selesai' => '16.00',
        'update_mode' => 'wisata',
        'update' => ['kepadatan' => 'membludak', 'keterangan' => ''],
        'timeline' => [['jam' => '08.00', 'uraian' => 'Apel dan pemantauan pantai wisata']],
        'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 4]],
        'alut' => [['nama' => 'Rescue Car', 'jumlah' => 1, 'satuan' => 'Unit']],
        'cuaca' => 'Cerah',
        'hasil_kegiatan' => 'Pemantauan objek wisata berjalan aman dan terkendali.',
        'kondisi_kesehatan' => 'Personil PAM dalam keadaan baik dan sehat.',
    ], 'test_user');
    $lapW1Row = SiagaKhususModel::getLaporanById($lapW1);
    $linesDefSepi = SiagaKhususComposerService::formatUpdateLines('wisata', ['kepadatan' => 'Sepi', 'keterangan' => '']);
    $linesDefNormal = SiagaKhususComposerService::formatUpdateLines('wisata', ['kepadatan' => 'Normal', 'keterangan' => '']);
    $linesDefRamai = SiagaKhususComposerService::formatUpdateLines('wisata', ['kepadatan' => 'Ramai', 'keterangan' => '']);
    $linesDefPadat = SiagaKhususComposerService::formatUpdateLines('wisata', ['kepadatan' => 'Padat', 'keterangan' => '']);
    $allDefLinesText = implode("\n", array_merge($linesDefSepi, $linesDefNormal, $linesDefRamai, $linesDefPadat));

    // Multi-lokasi dalam 1 posko (KPP Kendari memantau Bandara + Pantai Nambo) & agregasi kepadatan tertinggi pada lokasi sama
    $lapKppBandara16 = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer1216,
        'id_posko' => (int)$kppPosko1216['id_posko'],
        'tanggal' => $tgl1216,
        'personil_regu' => 'REGU ECHO',
        'tempat' => 'Bandara Halu Oleo Kendari',
        'update_mode' => 'bandara',
        'update' => ['kedatangan_pesawat' => '4', 'kedatangan_penumpang' => '400'],
    ], 'test_user');
    $lapKppWisata16 = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer1216,
        'id_posko' => (int)$kppPosko1216['id_posko'],
        'tanggal' => $tgl1216,
        'personil_regu' => 'REGU BRAVO',
        'tempat' => 'Pantai Nambo',
        'update_mode' => 'wisata',
        'update' => ['kepadatan' => 'Ramai', 'keterangan' => 'Aktivitas berenang terpantau aman dan terkendali.'],
    ], 'test_user');
    $lapW2SameLoc = SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer1216,
        'id_posko' => $poskoWisataId,
        'tanggal' => $tgl1216,
        'shift_label' => 'Shift 2',
        'personil_regu' => 'REGU CHARLIE',
        'tempat' => 'Pantai Toronipa',
        'update_mode' => 'wisata',
        'update' => ['kepadatan' => 'Normal', 'keterangan' => 'Imbauan keselamatan disampaikan secara berkala.'],
    ], 'test_user');
    $lapW2Row = SiagaKhususModel::getLaporanById($lapW2SameLoc);
    $allLap1216 = SiagaKhususModel::getLaporanByTanggal($idPer1216, $tgl1216);
    $per1216 = SiagaKhususModel::getPeriodeById($idPer1216);
    $waGab1216 = SiagaKhususComposerService::formatWaGabungan($per1216, $tgl1216, $poskos1216, $allLap1216);
    $doc1216 = SiagaKhususComposerService::resolveDocument($idPer1216, $tgl1216);
    $aggWisataSame = SiagaKhususComposerService::aggregatePoskoShifts($wisataPosko1216, [$lapW1Row, $lapW2Row]);

    // 16b. Round-trip WA Unit -> Parser Regex + deteksi wisata tidak mengalahkan pelabuhan + AI parse mock
    $waUnitWisata = SiagaKhususComposerService::formatWaUnit($per1216, $wisataPosko1216, $lapW1Row);
    $rtWisata = SiagaKhususWaParserService::parse($waUnitWisata, $poskos1216);
    $waPelabuhanPantai = "LAPORAN KEGIATAN SIAGA\n(POS SAR KOLAKA)\nTempat : Pelabuhan Pantai Kolaka\nUPDATE :\nKapal Berangkat :\nNama Kapal : KMP. Test\nPNP naik : 20 Orang\n";
    $parsedPelPantai = SiagaKhususWaParserService::parse($waPelabuhanPantai, $poskos1216);
    $waWisataBebas = "LAPORAN GIAT\nTempat : Permandian Air Panas\nUPDATE :\nPengunjung terpantau ramai dan tertib.\n";
    $parsedWisataBebas = SiagaKhususWaParserService::parse($waWisataBebas, $poskos1216);

    // Uji Smart Parse AI mock untuk mode wisata
    $origAiJson16 = $db->query("SELECT ai_config_json FROM AppSettings WHERE id = 1")->fetchColumn();
    $origGem16 = $db->query("SELECT gemini_api_key FROM AppSettings WHERE id = 1")->fetchColumn();
    $gemCfg16 = json_encode([
        'default_key_id' => 'test_w16',
        'auto_fallback' => false,
        'keys' => [['id' => 'test_w16', 'label' => 'Test W16', 'provider' => 'gemini', 'api_key' => 'AIzaTestW16', 'model' => 'gemini-4-helium', 'is_active' => true]],
    ]);
    $db->prepare("UPDATE AppSettings SET ai_config_json = ?, gemini_api_key = '' WHERE id = 1")->execute([$gemCfg16]);
    $aiWisataOk = false;
    try {
        AiHelper::setHttpClient(static function (): array {
            return [
                'http_code' => 200,
                'error' => '',
                'body' => json_encode([
                    'modelVersion' => 'gemini-4-helium',
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => ['parts' => [['text' => json_encode([
                            'matched_posko_id' => null,
                            'tempat' => 'Pantai Toronipa',
                            'update_mode' => 'wisata',
                            'update' => ['kepadatan' => 'Ramai', 'keterangan' => 'Wisatawan terpantau ramai, situasi aman dan terkendali.'],
                        ])]]],
                    ]],
                ]),
            ];
        });
        $aiWRes = AiHelper::parseSiagaKhususWa($waWisataBebas, $poskos1216);
        $aiWisataOk = ($aiWRes['parsed']['update_mode'] ?? '') === 'wisata'
            && ($aiWRes['parsed']['update']['kepadatan'] ?? '') === 'Ramai'
            && str_contains((string)($aiWRes['parsed']['update']['keterangan'] ?? ''), 'aman dan terkendali');
    } finally {
        AiHelper::setHttpClient(null);
        $db->prepare("UPDATE AppSettings SET ai_config_json = ?, gemini_api_key = ? WHERE id = 1")->execute([$origAiJson16 === false ? null : $origAiJson16, (string)($origGem16 ?: '')]);
    }

    // 16c. Sinkronisasi 2-arah edit inline A4 untuk mode wisata
    SiagaKhususComposerService::applyInlineDocumentEdits($idPer1216, $tgl1216, [[
        'id_posko' => (int)$kppPosko1216['id_posko'],
        'laporan_ids' => [$lapKppWisata16],
        'field' => 'update_text',
        'mode' => 'wisata',
        'value' => "Kepadatan Pengunjung : Padat\nKeterangan : Pengunjung terpantau padat, situasi tetap aman dan terkendali.",
    ]], 'test_user');
    $lapKppWisataAfter = SiagaKhususModel::getLaporanById($lapKppWisata16);

    // 16d. Verifikasi pembersihan label Shift -> Regu di seluruh view & helper
    $skView16 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/index.php');
    $skJadTab16 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/partials/tab_jadwal.php');
    $skDokTab16 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/partials/tab_dokumentasi.php');
    $skDokView16 = (string)file_get_contents(ROOT_DIR . '/views/siaga_khusus/dokumen.php');
    $skJs16 = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus.js');
    $skDokJs16 = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/siaga_khusus_dokumen.js');

    $resolveLegacy1 = SiagaKhususModel::resolveReguLabel(['personil_regu' => '', 'shift_label' => 'Shift 1', 'tempat' => 'Pantai Nambo']);
    $resolveLegacy2 = SiagaKhususModel::resolveReguLabel(['personil_regu' => 'REGU ALFA', 'shift_label' => 'Shift 1', 'tempat' => 'Pantai Nambo']);
    $resolveLegacy3 = SiagaKhususModel::resolveReguLabel(['personil_regu' => '', 'shift_label' => 'Tim Hotel', 'tempat' => 'Pelabuhan Wawonii']);

    assertSk(
        $wisataPosko1216 !== null
        && ($wisataPosko1216['tipe_update'] ?? '') === 'wisata'
        && SiagaKhususModel::normalizeWisataKepadatan('lengang') === 'Sepi'
        && SiagaKhususModel::normalizeWisataKepadatan('landai') === 'Normal'
        && SiagaKhususModel::normalizeWisataKepadatan('meningkat') === 'Ramai'
        && SiagaKhususModel::normalizeWisataKepadatan('membludak') === 'Padat'
        && ($lapW1Row['update_mode'] ?? '') === 'wisata'
        && ($lapW1Row['update']['kepadatan'] ?? '') === 'Padat'
        && ($lapW1Row['shift_label'] ?? '') === 'REGU ALFA'
        && ($lapW2Row['shift_label'] ?? '') === 'REGU CHARLIE'
        && ($linesDefSepi[0] ?? '') === 'Kepadatan Pengunjung : Sepi'
        && ($linesDefNormal[0] ?? '') === 'Kepadatan Pengunjung : Normal'
        && ($linesDefRamai[0] ?? '') === 'Kepadatan Pengunjung : Ramai'
        && ($linesDefPadat[0] ?? '') === 'Kepadatan Pengunjung : Padat'
        && !preg_match('/\b(?:pukul|\d{2}\.\d{2}|WITA)\b/i', $allDefLinesText)
        && ($aggWisataSame['update']['kepadatan'] ?? '') === 'Padat'
        && str_contains((string)($aggWisataSame['update']['keterangan'] ?? ''), 'Imbauan keselamatan disampaikan secara berkala.')
        && count($doc1216['bagian_b'][0]['sub_posko'] ?? []) === 2
        && ($doc1216['bagian_b'][0]['sub_posko'][1]['update_mode'] ?? '') === 'wisata'
        && str_contains($waGab1216, 'Kepadatan Pengunjung : Padat')
        && str_contains($waGab1216, '*B. Pantai Nambo*')
        && ($rtWisata['update_mode'] ?? '') === 'wisata'
        && ($rtWisata['update']['kepadatan'] ?? '') === 'Padat'
        && ($parsedPelPantai['update_mode'] ?? '') === 'pelabuhan'
        && ($parsedWisataBebas['update_mode'] ?? '') === 'wisata'
        && ($parsedWisataBebas['update']['kepadatan'] ?? '') === 'Ramai'
        && $aiWisataOk
        && ($lapKppWisataAfter['update']['kepadatan'] ?? '') === 'Padat'
        && str_contains((string)($lapKppWisataAfter['update']['keterangan'] ?? ''), 'tetap aman dan terkendali')
        && $resolveLegacy1 === 'Pantai Nambo'
        && $resolveLegacy2 === 'REGU ALFA'
        && $resolveLegacy3 === 'Tim Hotel'
        && !str_contains($skView16, 'id="skLapShiftLabel"')
        && !str_contains($skView16, 'Tambah Shift')
        && !str_contains($skView16, 'Laporan Shift')
        && !str_contains($skView16, 'Sumber: Laporan Shift')
        && str_contains($skView16, 'Objek Wisata / Pantai Wisata')
        && str_contains($skView16, 'id="skUpdWisata"')
        && str_contains($skView16, 'id="skWstKepadatan"')
        && str_contains($skView16, 'id="skWstKeterangan"')
        && str_contains($skView16, 'sk-btn-edit-shift inline-flex items-center gap-1')
        && !preg_match('/\b(?:pukul\s+10\.00|10\.00\s+WITA)\b/i', $skView16)
        && !str_contains($skJadTab16, 'Monitoring Shift')
        && !str_contains($skJadTab16, 'Nama Regu / Shift')
        && !str_contains($skDokTab16, 'Shift Target')
        && !str_contains($skDokTab16, 'Shift 1 (otomatis)')
        && !str_contains($skDokView16, 'Per Tim / Shift')
        && !str_contains($skJs16, "'Shift 1 (otomatis)'")
        && !str_contains($skJs16, 'Sumber: Laporan Shift')
        && str_contains($skJs16, 'function setWisataKepadatan(')
        && str_contains($skDokJs16, 'Laporan Baru (otomatis dibuat)'),
        'V12 #16: Kategori Objek Wisata/Pantai Wisata (4 tingkat kepadatan, keterangan umum tanpa waktu, agregasi, parser Regex/AI, edit inline 2-arah) & pembersihan label Shift -> Regu'
    );

    // === V12 #17: Pembatasan Akses Operator (Non-Admin) pada Siaga SAR Khusus ===
    require_once ROOT_DIR . '/api/controllers/BaseApiController.php';
    require_once ROOT_DIR . '/api/controllers/SiagaKhususApiController.php';

    $today17 = SiagaKhususModel::todayDate();
    $yesterday17 = date('Y-m-d', strtotime($today17 . ' -1 day'));
    $tomorrow17 = date('Y-m-d', strtotime($today17 . ' +1 day'));

    // 17a. Helper kebijakan & checkMutationRestriction (pure unit checks)
    $allDailyActions17 = [
        'save_laporan', 'delete_laporan', 'save_draft', 'publish_dokumen',
        'manage_dokumentasi', 'save_kehadiran', 'reconcile_kehadiran',
        'add_kehadiran', 'delete_kehadiran',
    ];
    $dailyBlocksOk = true;
    foreach ($allDailyActions17 as $act17) {
        if (SiagaKhususApiController::checkMutationRestriction($act17, ['tanggal' => $yesterday17], false, $today17) === null) {
            $dailyBlocksOk = false;
        }
        if (SiagaKhususApiController::checkMutationRestriction($act17, ['tanggal' => $today17], false, $today17) !== null) {
            $dailyBlocksOk = false;
        }
        if (SiagaKhususApiController::checkMutationRestriction($act17, ['tanggal' => $tomorrow17], false, $today17) !== null) {
            $dailyBlocksOk = false;
        }
        if (SiagaKhususApiController::checkMutationRestriction($act17, ['tanggal' => $yesterday17], true, $today17) !== null) {
            $dailyBlocksOk = false;
        }
    }
    $moveFromPastBlocked = SiagaKhususApiController::checkMutationRestriction(
        'save_laporan',
        ['existing_tanggal' => $yesterday17, 'tanggal' => $today17],
        false,
        $today17
    ) !== null;
    $moveToPastBlocked = SiagaKhususApiController::checkMutationRestriction(
        'save_laporan',
        ['existing_tanggal' => $today17, 'tanggal' => $yesterday17],
        false,
        $today17
    ) !== null;
    $deletePubUserBlocked = SiagaKhususApiController::checkMutationRestriction('delete_published_doc', [], false, $today17) !== null;
    $deletePubAdminAllowed = SiagaKhususApiController::checkMutationRestriction('delete_published_doc', [], true, $today17) === null;
    $studioCtrlSrc17 = (string)file_get_contents(ROOT_DIR . '/api/controllers/OperasiDokumentasiApiController.php');

    // 17b. Render views dalam 3 skenario: USER hari ini, USER hari lampau, ADMIN hari lampau
    $idPer17 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Test V1217 Access Control',
        'judul_dokumen' => 'SIAGA SAR KHUSUS TEST V1217',
        'tanggal_mulai' => date('Y-m-d', strtotime($today17 . ' -3 days')),
        'tanggal_selesai' => date('Y-m-d', strtotime($today17 . ' +3 days')),
    ], 'test_user');
    $poskos17 = SiagaKhususModel::getPoskos($idPer17, true);
    $pid17 = (int)$poskos17[0]['id_posko'];
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer17, 'id_posko' => $pid17, 'tanggal' => $yesterday17,
        'personil_regu' => 'REGU LAMA', 'tempat' => 'Bandara Halu Oleo', 'update_mode' => 'bandara',
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer17, 'id_posko' => $pid17, 'tanggal' => $today17,
        'personil_regu' => 'REGU HARI INI', 'tempat' => 'Bandara Halu Oleo', 'update_mode' => 'bandara',
    ], 'test_user');
    $pubPast17 = SiagaKhususPublisherService::publish($idPer17, $yesterday17, 'test_admin', 0);
    $pubToday17 = SiagaKhususPublisherService::publish($idPer17, $today17, 'test_admin', 0);

    $origSession17 = $_SESSION ?? [];
    $dbUsers17 = $db->query("SELECT id, username, role, nama, password_hash FROM Users WHERE is_active = 1 AND UPPER(role) IN ('ADMIN', 'USER') ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $userRowsByRole17 = [];
    foreach ($dbUsers17 as $ur17) {
        $rKey17 = strtoupper((string)$ur17['role']);
        if (!isset($userRowsByRole17[$rKey17])) {
            $userRowsByRole17[$rKey17] = $ur17;
        }
    }
    $applySessionForRole17 = static function (string $role) use ($userRowsByRole17): void {
        $row = $userRowsByRole17[strtoupper($role)] ?? null;
        if (!$row) {
            throw new RuntimeException("Akun uji role {$role} tidak ditemukan di tabel Users.");
        }
        $_SESSION = [
            'user_id' => (string)$row['id'],
            'username' => (string)$row['username'],
            'role' => strtoupper((string)$row['role']),
            'nama' => (string)$row['nama'],
            'cred_fp' => hash('sha256', (string)$row['password_hash']),
            'auth_at' => time(),
        ];
    };
    $renderIndex17 = static function (string $role, string $tgl) use ($idPer17, $poskos17, $applySessionForRole17): string {
        $applySessionForRole17($role);
        $activePeriode = SiagaKhususModel::getPeriodeById($idPer17);
        $periodes = [$activePeriode];
        $selectedDate = $tgl;
        $labelHari = 'H';
        $poskos = $poskos17;
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPer17, $tgl);
        $waGabungan = SiagaKhususComposerService::formatWaGabungan($activePeriode, $tgl, $poskos, $allLaporan);
        $docPreview = SiagaKhususComposerService::resolveDocument($idPer17, $tgl);
        $latestTerbit = SiagaKhususDokumenModel::getLatestTerbit($idPer17, $tgl);
        $statusMap = [];
        $masterAlut = [];
        $pejabatList = [];
        $studioCollages = [];
        $dailyAttendance = ['source_mode' => 'laporan', 'groups' => [], 'by_posko' => [], 'summary' => ['total_terjadwal' => 0, 'total_hadir' => 0, 'total_tidak_hadir' => 0]];
        $waKehadiran = '';
        $jadwalMatrix = ['dates' => [], 'regus' => [], 'cells' => []];
        $aiStatus = ['configured' => false, 'provider' => '', 'provider_label' => '', 'model' => ''];
        $dateClampedNotice = '';
        ob_start();
        include ROOT_DIR . '/views/siaga_khusus/index.php';
        return (string)ob_get_clean();
    };
    $renderDok17 = static function (string $role, string $tgl) use ($idPer17, $poskos17, $applySessionForRole17): string {
        $applySessionForRole17($role);
        $periode = SiagaKhususModel::getPeriodeById($idPer17);
        $idPeriode = $idPer17;
        $tanggal = $tgl;
        $doc = SiagaKhususComposerService::resolveDocument($idPer17, $tgl);
        $draft = SiagaKhususDokumenModel::getDraft($idPer17, $tgl);
        $draftSections = is_array($draft['konten']['sections'] ?? null) ? $draft['konten']['sections'] : [];
        $rev = $draft ? (int)$draft['rev'] : 0;
        $terbit = SiagaKhususDokumenModel::getLatestTerbit($idPer17, $tgl);
        $versions = SiagaKhususDokumenModel::listVersions($idPer17, $tgl);
        $belumTerbit = false;
        $waGabungan = '';
        $poskos = $poskos17;
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPer17, $tgl);
        $studioCollages = [];
        $verifyUrl = $terbit ? SiagaKhususPublisherService::verifyUrl($terbit) : null;
        $publicUrl = $terbit ? SiagaKhususPublisherService::publicUrl((string)$terbit['token']) : null;
        ob_start();
        include ROOT_DIR . '/views/siaga_khusus/dokumen.php';
        return (string)ob_get_clean();
    };

    try {
        $htmlIdxUserToday = $renderIndex17('USER', $today17);
        $htmlIdxUserPast = $renderIndex17('USER', $yesterday17);
        $htmlIdxAdminPast = $renderIndex17('ADMIN', $yesterday17);
        $htmlDokUserToday = $renderDok17('USER', $today17);
        $htmlDokUserPast = $renderDok17('USER', $yesterday17);
        $htmlDokAdminPast = $renderDok17('ADMIN', $yesterday17);
    } finally {
        $_SESSION = $origSession17;
    }

    assertSk(
        $pubPast17 !== null && $pubToday17 !== null
        && SiagaKhususModel::isPastDate($yesterday17, $today17)
        && !SiagaKhususModel::isPastDate($today17, $today17)
        && !SiagaKhususModel::isPastDate($tomorrow17, $today17)
        && !SiagaKhususModel::canModifyDate($yesterday17, false, $today17)
        && SiagaKhususModel::canModifyDate($today17, false, $today17)
        && SiagaKhususModel::canModifyDate($yesterday17, true, $today17)
        && !SiagaKhususModel::canDeletePublishedDocument(false)
        && SiagaKhususModel::canDeletePublishedDocument(true)
        && $dailyBlocksOk
        && $moveFromPastBlocked
        && $moveToPastBlocked
        && $deletePubUserBlocked
        && $deletePubAdminAllowed
        && substr_count($studioCtrlSrc17, "SiagaKhususModel::canModifyDate(trim((string)(\$postData['sk_tanggal'] ?? '')))") === 2
        // USER hari berjalan: bisa edit/hapus laporan, TIDAK bisa hapus dokumen terbit
        && !str_contains($htmlIdxUserToday, 'id="btnSkDelLatestTerbit"')
        && !str_contains($htmlIdxUserToday, 'id="skPastDateLockedBanner"')
        && str_contains($htmlIdxUserToday, 'sk-btn-edit-shift')
        && str_contains($htmlIdxUserToday, 'id="btnSkSaveKehadiran"')
        && !str_contains($htmlDokUserToday, 'sk-btn-del-version')
        && str_contains($htmlDokUserToday, 'id="btnSkSaveDraft"')
        && str_contains($htmlDokUserToday, 'id="btnSkPublish"')
        // USER hari lampau: terkunci penuh (banner + tombol mutasi & contenteditable hilang, namun WA/PDF tetap tampil)
        && str_contains($htmlIdxUserPast, 'id="skPastDateLockedBanner"')
        && !str_contains($htmlIdxUserPast, 'id="btnSkDelLatestTerbit"')
        && !str_contains($htmlIdxUserPast, 'id="btnSkOpenSmartParse"')
        && !str_contains($htmlIdxUserPast, 'id="btnSkAddShiftGeneric"')
        && !str_contains($htmlIdxUserPast, 'sk-btn-edit-shift')
        && !str_contains($htmlIdxUserPast, 'sk-btn-del-shift')
        && !str_contains($htmlIdxUserPast, 'sk-btn-add-posko-shift')
        && !str_contains($htmlIdxUserPast, 'id="btnSkAddPersonil"')
        && !str_contains($htmlIdxUserPast, 'id="btnSkSaveKehadiran"')
        && !str_contains($htmlIdxUserPast, 'id="btnSkReconcileAttendance"')
        && !str_contains($htmlIdxUserPast, 'id="skDokTabUploadInput"')
        && str_contains($htmlIdxUserPast, 'sk-btn-preview-unit')
        && str_contains($htmlDokUserPast, 'id="skDokPastLockedBanner"')
        && !str_contains($htmlDokUserPast, 'sk-btn-del-version')
        && !str_contains($htmlDokUserPast, 'id="btnSkSaveDraft"')
        && !str_contains($htmlDokUserPast, 'id="btnSkPublish"')
        && !str_contains($htmlDokUserPast, 'id="skFloatingFormatBar"')
        && !str_contains($htmlDokUserPast, 'contenteditable="plaintext-only"')
        && str_contains($htmlDokUserPast, 'id="btnSkPrintDoc"')
        && str_contains($htmlDokUserPast, 'id="btnSkDownloadFinal"')
        // ADMIN hari lampau: akses penuh
        && !str_contains($htmlIdxAdminPast, 'id="skPastDateLockedBanner"')
        && str_contains($htmlIdxAdminPast, 'id="btnSkDelLatestTerbit"')
        && str_contains($htmlIdxAdminPast, 'sk-btn-edit-shift')
        && str_contains($htmlIdxAdminPast, 'sk-btn-del-shift')
        && str_contains($htmlIdxAdminPast, 'id="btnSkSaveKehadiran"')
        && !str_contains($htmlDokAdminPast, 'id="skDokPastLockedBanner"')
        && str_contains($htmlDokAdminPast, 'sk-btn-del-version')
        && str_contains($htmlDokAdminPast, 'id="btnSkSaveDraft"')
        && str_contains($htmlDokAdminPast, 'id="btnSkPublish"')
        && str_contains($htmlDokAdminPast, 'contenteditable="plaintext-only"'),
        'V12 #17: Pembatasan operator non-admin (larangan hapus dokumen terbit & kunci penuh hari lampau di API/Studio/View), sementara Admin tetap akses penuh'
    );

    // 12.18 Regresi tabrakan nama roster Kamis 2026-12-24 (ABDUL RAHMAN vs LAODE ABD RAHMAN,
    // RAHMAN vs RAHMAN HASAN, SUANDI vs SUSANDI PADLI) + pasangan rawan lain (FIRMAN S.I.P/S.Sos,
    // ASEP/MUH. ASEP WAGE, KHAIDIR/ERNI KADIR, DAYAN/YAYAN LA IHU, ARIFIN/ALIFIN, RISMAN/ISMAN)
    $idPer18 = SiagaKhususModel::savePeriode([
        'nama_periode' => 'Uji Regresi Tabrakan Roster Kamis',
        'tanggal_mulai' => '2026-12-18',
        'tanggal_selesai' => '2027-01-05',
        'tanggal_puncak' => '2026-12-25',
    ], 'test_user');
    SiagaKhususModel::seedDefaultPoskos($idPer18);
    SiagaKhususJadwalService::seedNataru2026Preset($idPer18, true);
    $tgl18 = '2026-12-24';
    $poskos18 = SiagaKhususModel::getPoskos($idPer18, true);
    $pk18 = static function (string $kw) use ($poskos18): int {
        foreach ($poskos18 as $pk) {
            if (stripos((string)$pk['nama_unit_wa'], $kw) !== false) return (int)$pk['id_posko'];
        }
        return 0;
    };
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer18, 'id_posko' => $pk18('KANTOR PENCARIAN'), 'tanggal' => $tgl18, 'shift_ke' => 1,
        'shift_label' => 'BRAVO', 'tempat' => 'Pelabuhan Kendari', 'personil_regu' => 'BRAVO',
        'personil_nama' => ['LAODE ABD RAHMAN', 'FIRMAN, S.I.P', 'MUH. ASEP WAGE', 'ERNI KADIR A.M.K.'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer18, 'id_posko' => $pk18('BAU-BAU'), 'tanggal' => $tgl18, 'shift_ke' => 1,
        'shift_label' => 'ALFA', 'tempat' => 'Pelabuhan Murhum', 'personil_regu' => 'ALFA',
        'personil_nama' => ['YAYAN LA IHU, S.H'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer18, 'id_posko' => $pk18('Wakatobi'), 'tanggal' => $tgl18, 'shift_ke' => 1,
        'shift_label' => 'ALFA', 'tempat' => 'Pelabuhan Wanci', 'personil_regu' => 'ALFA',
        'personil_nama' => ['SUSANDI PADLI', 'RAHMAN HASAN', 'ALIFIN'],
    ], 'test_user');
    SiagaKhususModel::saveLaporan([
        'id_periode' => $idPer18, 'id_posko' => $pk18('Konawe Utara'), 'tanggal' => $tgl18, 'shift_ke' => 1,
        'shift_label' => 'ALFA', 'tempat' => 'Pelabuhan Molawe', 'personil_regu' => 'ALFA',
        'personil_nama' => ['ISMAN'],
    ], 'test_user');

    $add18 = SiagaKhususJadwalService::addManualAttendanceBulk($idPer18, $tgl18, [
        ['grup_hadir_no' => 2, 'nama' => 'ABDUL RAHMAN', 'status' => 'HADIR'],
        ['grup_hadir_no' => 5, 'nama' => 'RAHMAN', 'status' => 'HADIR'],
        ['grup_hadir_no' => 5, 'nama' => 'SUANDI', 'status' => 'HADIR'],
        ['grup_hadir_no' => 1, 'nama' => 'FIRMAN, S.Sos', 'status' => 'HADIR'],
        ['grup_hadir_no' => 1, 'nama' => 'ASEP, S.I.P., M.P.W.K', 'status' => 'HADIR'],
        ['grup_hadir_no' => 1, 'nama' => 'KHAIDIR', 'status' => 'HADIR'],
        ['grup_hadir_no' => 4, 'nama' => 'DAYAN, S.H', 'status' => 'HADIR'],
        ['grup_hadir_no' => 5, 'nama' => 'ARIFIN', 'status' => 'HADIR'],
        ['grup_hadir_no' => 1, 'nama' => 'RISMAN', 'status' => 'HADIR'],
    ]);
    $expected18 = [
        '1|Laode Abd Rahman', '1|Firman, S.I.P', '1|Muh. Asep Wage', '1|Erni Kadir, A.Mk.',
        '1|Firman, S.Sos', '1|Asep, S.I.P., M.P.W.K', '1|Khaidir', '1|Risman',
        '2|Abdul Rahman',
        '4|Yayan La Ihu, S.H', '4|Dayan, S.H',
        '5|Susandi Padli', '5|Rahman Hasan', '5|Alifin', '5|Rahman', '5|Suandi', '5|Arifin',
        '6|Isman',
    ];
    $collectKeys18 = static function (array $da): array {
        $keys = [];
        foreach (($da['groups'] ?? []) as $gg) {
            foreach ((array)($gg['items'] ?? []) as $it) {
                $keys[] = (int)$gg['grup_hadir_no'] . '|' . (string)$it['nama'];
            }
        }
        return $keys;
    };
    $hasAll18 = static function (array $keys) use ($expected18): bool {
        if (count($keys) !== 18) return false;
        foreach ($expected18 as $ek) {
            if (!in_array($ek, $keys, true)) return false;
        }
        return true;
    };

    $da18AfterAdd = SiagaKhususJadwalService::getDailyAttendance($idPer18, $tgl18);
    $keys18Add = $collectKeys18($da18AfterAdd);
    $wa18 = SiagaKhususJadwalService::formatWaKehadiran(SiagaKhususModel::getPeriodeById($idPer18), $tgl18, $da18AfterAdd);

    $refStatus18 = [];
    foreach (($da18AfterAdd['schedule_reference']['groups'] ?? []) as $rg) {
        foreach ((array)($rg['items'] ?? []) as $rit) {
            $refStatus18[(int)$rg['grup_hadir_no'] . '|' . mb_strtolower((string)$rit['nama'])] = (string)$rit['check_status'];
        }
    }

    // Simpan Kehadiran (simulasi tombol UI) harus mempertahankan seluruh 18 nama
    $saveItems18 = [];
    foreach (($da18AfterAdd['groups'] ?? []) as $gg) {
        foreach ((array)($gg['items'] ?? []) as $it) {
            $saveItems18[] = [
                'grup_hadir_no' => (int)$gg['grup_hadir_no'],
                'id_regu' => $it['id_regu'] ?? null,
                'nama' => (string)$it['nama'],
                'raw_nama_db' => (string)($it['raw_nama_db'] ?? ''),
                'from_manual' => !empty($it['from_manual']),
                'preserve_group' => true,
                'status' => (string)$it['status'],
                'keterangan' => (string)($it['keterangan'] ?? ''),
                'is_included' => !empty($it['is_included']),
            ];
        }
    }
    SiagaKhususJadwalService::saveAttendanceBulk($idPer18, $tgl18, $saveItems18);
    $keys18Save = $collectKeys18(SiagaKhususJadwalService::getDailyAttendance($idPer18, $tgl18));

    // Rekonsiliasi (Smart Analis) harus mempertahankan seluruh 18 nama (ASEP != MUH. ASEP WAGE & baris manual tidak hilang)
    $rec18 = SiagaKhususJadwalService::reconcileAttendanceWithAi($idPer18, $tgl18);
    $keys18Rec = $collectKeys18($rec18['kehadiran'] ?? []);

    $directFirmanDiff = SiagaKhususJadwalService::matchCanonicalPerson('FIRMAN, S.I.P', [['nama' => 'FIRMAN, S.Sos', 'grup_hadir_no' => 1]], 1);
    $directLaodeDiff = SiagaKhususJadwalService::matchCanonicalPerson('ABDUL RAHMAN', [['nama' => 'LAODE ABD RAHMAN', 'grup_hadir_no' => 1]], 2);

    assertSk(
        (int)($add18['added_count'] ?? 0) === 9
        && empty($add18['skipped_duplicates'])
        && $hasAll18($keys18Add)
        && $hasAll18($keys18Save)
        && $hasAll18($keys18Rec)
        && substr_count($wa18, 'Firman✅') === 2
        && str_contains($wa18, 'Abdul Rahman✅')
        && str_contains($wa18, 'Rahman✅')
        && str_contains($wa18, 'Suandi✅')
        && str_contains($wa18, 'Asep✅')
        && str_contains($wa18, 'Muh. Asep Wage✅')
        && str_contains($wa18, 'Khaidir✅')
        && str_contains($wa18, 'Dayan✅')
        && str_contains($wa18, 'Arifin✅')
        && str_contains($wa18, 'Risman✅')
        && ($refStatus18['2|abdul rahman'] ?? '') === 'SESUAI'
        && ($refStatus18['5|rahman'] ?? '') === 'SESUAI'
        && ($refStatus18['5|suandi'] ?? '') === 'SESUAI'
        && $directFirmanDiff === null
        && $directLaodeDiff === null,
        'V12 #18: Regresi tabrakan roster Kamis (ABDUL RAHMAN/RAHMAN/SUANDI + FIRMAN/ASEP/KHAIDIR/DAYAN/ARIFIN/RISMAN) tahan tambah, simpan & rekonsiliasi'
    );
} finally {
    if ($initialSqlDump !== '') {
        try {
            BackupService::restoreFromSQL($initialSqlDump);
        } catch (Throwable) {
        }
    }
    foreach ($createdFiles as $abs) {
        if (is_file($abs)) @unlink($abs);
    }
    foreach (glob($skDocDir . '/*') ?: [] as $f) {
        if (!isset($preFrozen[$f]) && is_file($f)) @unlink($f);
    }
    foreach (glob($skUpDir . '/*') ?: [] as $f) {
        if (!isset($preUploads[$f]) && is_file($f)) @unlink($f);
    }
    foreach (glob($backupDir . '/*.sql') ?: [] as $f) {
        if (!isset($preSnapshots[$f]) && is_file($f)) @unlink($f);
    }
}

echo "\n=== HASIL: {$passed} / {$total} LULUS ===\n";
exit($passed === $total ? 0 : 1);
