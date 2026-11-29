<?php
/**
 * Test: naskah WA — jarak tempuh disertai radial & asal pemberangkatan (Kantor/POS/USS),
 * jumlah korban 0 ditulis "-" pada Laporan Awal, LAPBANG, dan Penutupan.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$testPassed = 0;
$testTotal = 0;

function assertCondition(bool $cond, string $message): void {
    global $testPassed, $testTotal;
    $testTotal++;
    if ($cond) {
        $testPassed++;
        echo " [PASS] {$message}\n";
    } else {
        echo " [FAIL] {$message}\n";
    }
}

echo "=== TEST NASKAH WA: JARAK + ASAL, KORBAN 0 → '-' ===\n\n";

$jarak = fn(array $o) => method_exists('WhatsAppTemplateService', 'formatJarakTempuh') ? WhatsAppTemplateService::formatJarakTempuh($o) : null;
assertCondition($jarak(['jarak' => '12 NM', 'radial' => '277°', 'asal_berangkat' => 'Kantor SAR Kendari']) === '12 NM (Radial 277° dari Kantor SAR Kendari)', 'Jarak + radial + asal');
assertCondition($jarak(['jarak' => '12 NM', 'asal_berangkat' => 'Kantor SAR Kendari']) === '12 NM (dari Kantor SAR Kendari)', 'Jarak + asal tanpa radial');
assertCondition($jarak(['jarak' => '12 NM', 'radial' => '277°']) === '12 NM (Radial 277°)', 'Jarak + radial tanpa asal (format lama)');
assertCondition($jarak(['jarak' => '', 'radial' => '277°', 'asal_berangkat' => 'X']) === '-' && $jarak([]) === '-', 'Tanpa jarak → "-"');
$jml = fn(int $n, string $s) => method_exists('WhatsAppTemplateService', 'jumlahOrang') ? WhatsAppTemplateService::jumlahOrang($n, $s) : null;
assertCondition($jml(0, 'orang') === '-' && $jml(2, 'orang') === '2 orang' && $jml(1, 'ORANG') === '1 ORANG', 'jumlahOrang: 0 → "-"');

$ops = ['nama_operasi' => 'Uji', 'jumlah_pob' => 0, 'jarak' => '12 NM', 'radial' => '277°', 'asal_berangkat' => 'Kantor SAR Kendari',
    'waktu_kejadian' => '2026-11-08 06:00:00', 'waktu_lapor' => '2026-11-08 06:30:00', 'waktu_berangkat' => '2026-11-08 07:00:00'];
$wa = WhatsAppTemplateService::generateLaporanAwalWA($ops, [], [], []);
assertCondition(str_contains($wa, 'jarak tempuh : 12 NM (Radial 277° dari Kantor SAR Kendari)'), 'Laporan Awal: jarak tempuh menyebut asal');
assertCondition(str_contains($wa, 'Data Korban: -') && str_contains($wa, '• S : -') && str_contains($wa, '• H : -') && !str_contains($wa, '0 orang'), 'Laporan Awal tanpa korban: "-"');
$wa1 = WhatsAppTemplateService::generateLaporanAwalWA(['jumlah_pob' => 1] + $ops, [['nama_korban' => 'A', 'status_korban' => 'DP']], [], []);
assertCondition(str_contains($wa1, '• DP : 1 orang') && str_contains($wa1, '• S : -') && str_contains($wa1, 'Data Korban: 1 orang'), 'Laporan Awal 1 korban DP: angka & "-"');
foreach (['LAPBANG' => false, 'Penutupan' => true] as $nama => $tutup) {
    $w = WhatsAppTemplateService::generateLapbangWA($ops, ['hari_ke' => 'H.1'], [], [], [], $tutup);
    if ($tutup) {
        assertCondition(str_contains($w, 'Data Korban: -') && str_contains($w, '- MD : -') && !str_contains($w, '0 ORANG') && !str_contains($w, '0 Orang'), "{$nama} tanpa korban: \"-\"");
    } else {
        assertCondition(!str_contains($w, 'Data Korban:') && !str_contains($w, 'Identitas Korban:') && !str_contains($w, '- MD :'), "{$nama} rutin tanpa Data Korban & Identitas Korban");
    }
}

// --- Task 2: Hybrid WA breakdown (KM vs NM), NO speed mention in WA, and auto_land KM-only ---
$hybridMeta = [
    'mode' => 'auto_hybrid',
    'landKm' => 30.0,
    'seaKm' => 15.0 * 1.852,
    'landSpeedKmh' => 30.0,
    'seaSpeedKnots' => 15.0,
];
$opsHybKm = [
    'nama_operasi' => 'Uji Hybrid KM',
    'jumlah_pob' => 1,
    'jarak' => '57.78 KM',
    'radial' => '067°',
    'asal_berangkat' => 'Kantor SAR Kendari',
    'eta_lokasi' => '2 Jam',
    'route_meta' => $hybridMeta,
    'waktu_kejadian' => '2026-11-29 06:00:00',
    'waktu_lapor' => '2026-11-29 06:30:00',
    'waktu_berangkat' => '2026-11-29 07:00:00',
];
$waHybKm = WhatsAppTemplateService::generateLaporanAwalWA($opsHybKm, [], [], []);
assertCondition(
    str_contains($waHybKm, 'jarak tempuh : 30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM) (Radial 067° dari Kantor SAR Kendari)'),
    'WA Hybrid (satuan KM) memuat rincian 30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM)'
);
assertCondition(
    str_contains($waHybKm, 'Estimasi waktu tempuh : 2 Jam (Darat 1 Jam + Laut 1 Jam)'),
    'WA Hybrid memuat rincian Total ETA dan ETA per moda (Darat + Laut)'
);
assertCondition(
    !preg_match('/km\/jam|knot|\bkt\b/i', $waHybKm),
    'WA Hybrid TIDAK mencantumkan kecepatan (km/jam maupun Knot)'
);

$opsHybNm = $opsHybKm;
$opsHybNm['jarak'] = '31.20 NM';
$waHybNm = WhatsAppTemplateService::generateLaporanAwalWA($opsHybNm, [], [], []);
assertCondition(
    str_contains($waHybNm, 'jarak tempuh : 30.00 KM (Darat) + 15.00 NM (Laut), Total 31.20 NM (57.78 KM) (Radial 067° dari Kantor SAR Kendari)'),
    'WA Hybrid (satuan NM) membalik total menjadi Total 31.20 NM (57.78 KM)'
);

// Custom manual ETA override preserved
$opsCustomEta = $opsHybKm;
$opsCustomEta['eta_lokasi'] = '2 Jam 30 Menit';
$waCustomEta = WhatsAppTemplateService::generateLaporanAwalWA($opsCustomEta, [], [], []);
assertCondition(
    str_contains($waCustomEta, 'Estimasi waktu tempuh : 2 Jam 30 Menit') && !str_contains($waCustomEta, '2 Jam (Darat'),
    'WA menghormati edit manual eta_lokasi yang berbeda dari kalkulasi otomatis'
);

// auto_land strictly KM only (NO NM!)
$opsLand = [
    'nama_operasi' => 'Uji Darat Saja',
    'jumlah_pob' => 1,
    'jarak' => '10.61 NM', // even if form unit started as NM, auto_land WA must emit KM only!
    'radial' => '067°',
    'asal_berangkat' => 'Kantor SAR Kendari',
    'eta_lokasi' => '24 Menit',
    'route_meta' => ['mode' => 'auto_land', 'landKm' => 19.65, 'seaKm' => 0.0],
    'waktu_kejadian' => '2026-11-29 06:00:00',
    'waktu_lapor' => '2026-11-29 06:30:00',
    'waktu_berangkat' => '2026-11-29 07:00:00',
];
$waLand = WhatsAppTemplateService::generateLaporanAwalWA($opsLand, [], [], []);
assertCondition(
    str_contains($waLand, 'jarak tempuh : 19.65 KM (Radial 067° dari Kantor SAR Kendari)') &&
    !str_contains($waLand, 'NM'),
    'WA auto_land menampilkan KM saja tanpa keterangan NM sama sekali'
);

// OperasiModel::prepareLaporanAwal decodes route_meta_json string for WA preview & create
$prep = OperasiModel::prepareLaporanAwal([
    'nama_operasi' => 'Uji Preview Hybrid',
    'jarak' => '57.78 KM',
    'radial' => '067°',
    'origin_name' => 'Kantor SAR Kendari',
    'eta_lokasi' => '2 Jam',
    'route_meta_json' => json_encode($hybridMeta),
]);
$waFromPrep = WhatsAppTemplateService::generateLaporanAwalWA($prep['ops'], $prep['korban'], $prep['unsur'], $prep['alut']);
assertCondition(
    is_array($prep['ops']['route_meta'] ?? null) &&
    str_contains($waFromPrep, '30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM)') &&
    str_contains($waFromPrep, 'Estimasi waktu tempuh : 2 Jam (Darat 1 Jam + Laut 1 Jam)'),
    'OperasiModel::prepareLaporanAwal menyalurkan route_meta_json ke WhatsAppTemplateService secara identik untuk pratinjau & simpan'
);

// Defense-in-depth: asal_berangkat / origin_name tidak boleh menyertakan koordinat DMS atau prefix kategori
assertCondition(
    $jarak([
        'jarak' => '12 NM',
        'radial' => '067°',
        'asal_berangkat' => "[Kantor SAR] Kantor SAR Kendari · 04° 02' 16.3\" S - 122° 29' 11.9\" E",
    ]) === '12 NM (Radial 067° dari Kantor SAR Kendari)',
    'formatJarakTempuh membersihkan koordinat DMS (pemisah ·) & prefix kategori dari asal_berangkat'
);
$prepDirtyOrigin = OperasiModel::prepareLaporanAwal([
    'nama_operasi' => 'Uji Bersih Origin',
    'jarak' => '12 NM',
    'radial' => '067°',
    'origin_name' => "Kantor SAR Kendari · 04° 02' 16.3\" S - 122° 29' 11.9\" E",
]);
assertCondition(
    ($prepDirtyOrigin['ops']['asal_berangkat'] ?? '') === 'Kantor SAR Kendari',
    'OperasiModel::prepareLaporanAwal membersihkan koordinat dari origin_name sebelum simpan/pratinjau'
);

echo "\nTotal: {$testTotal}, Lolos: {$testPassed}\n";
exit($testPassed === $testTotal ? 0 : 1);
