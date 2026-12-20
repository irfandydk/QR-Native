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
    assertSk(stripos($waUnit, 'BANDARA') !== false && str_contains($waUnit, 'WE ARE FAMILY'), 'WA Unit mengandung header resmi & unit');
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
        && str_contains($waHad, 'Muhammad Abid Mujetahid (sakit)')
        && str_contains($waHad, 'Jimat Gustiman (Cuti)')
        && str_contains($waHad, '*2. KN SAR Pacitan (ALFA, BRAVO, CHARLIE) :*')
        && str_contains($waHad, 'Demikian Sebagai Laporan, Terima Kasih.'),
        'V2 #8: WA Rekap Kehadiran terkategorisasi (KANTOR/POS/UNIT) & merender status hadir/sakit/cuti'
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
        && str_contains($waV8, 'Dewi Sartika (Kom)☑️')
        && str_contains($waV8, 'Jimat Gustiman, A.Md (Cuti)')
        && substr_count($waV8, 'Jimat Gustiman') === 1
        && str_contains($waV8, 'abd rahim☑️')
        && !str_contains($waV8, '•☑️')
        && str_contains($waV8, '*1. Pos SAR Kolaka dan ABK RB 307*')
        && str_contains($waV8, '*1. Unit Siaga SAR Muna*'),
        'V8 #1: Tanpa preset jadwal, WA Daftar Hadir tetap terkelompok KANTOR/POS/UNIT tanpa duplikat & bersih bullet'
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
