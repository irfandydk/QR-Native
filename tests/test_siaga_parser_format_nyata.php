<?php
/**
 * Test: Parser WA Siaga SAR Khusus untuk format laporan nyata lapangan.
 *
 * Sumber: dua laporan WA asli (Pelabuhan Torobulu — Tim Echo; Pos SAR Wakatobi — Pelabuhan Wanci).
 * Regresi yang dijaga:
 *  - "Kedatangan"/"Keberangkatan" pada laporan kapal TIDAK boleh membuat mode salah jadi bandara.
 *  - Format kapal: "- KMP. Nama (Rute)" + baris "Kedatangan : / Berangkat : / Penumpang naik / Penumpang turun / Kendaraan".
 *  - Header "Keberangkatan Kapal" / "Kedatangan Kapal" diikuti "- MV. Nama (Rute)" + "Berangkat : / Tiba : / Penumpang Naik : / Penumpang Turun : ... Jiwa".
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
function assertNyata(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "=== TEST PARSER WA FORMAT NYATA (TOROBULU & WAKATOBI) ===\n\n";

$poskos = [
    ['id_posko' => 1, 'nama_unit_wa' => 'KANTOR PENCARIAN DAN PERTOLONGAN KENDARI', 'lokasi_default' => 'Bandara Halu Oleo Kendari', 'tipe_update' => 'bandara'],
    ['id_posko' => 6, 'nama_unit_wa' => 'KN. SAR PACITAN', 'lokasi_default' => 'Pelabuhan Nusantara Kendari', 'tipe_update' => 'pelabuhan'],
    ['id_posko' => 7, 'nama_unit_wa' => 'POS SAR WAKATOBI', 'lokasi_default' => 'Pelabuhan Rakyat Wanci Kab. Wakatobi', 'tipe_update' => 'pelabuhan'],
];

$waTorobulu = <<<TXT
    1. LAPORAN KEGIATAN SIAGA SAR KHUSUS NATARU 2026/2027
    TIM ECHO (PELABUHAN TOROBULU)

    Hari / Tanggal : Senin, 28 Desember 2026
    Tempat : Pelabuhan Torobulu

    KEGIATAN :
    1. 08.00 : Tim Mempersiapkan Alat
    2. 08.30 : Breafing Persiapan Siaga SAR Khusus
    3. 10.30 : Tiba di Pelabuhan Torobulu dan langsung Melaksakan Pemantauan Di Pelabuhan Torobulu
    4. 12.00 Ishoma
    5. 13.30 Melaksakan Pemantauan Di Pelabuhan Torobulu
    5. 16.00 : Pemantauan selesai, situasi aman terkendali dan Tim Kembali Ke Posko Mandiri Kantor Pencarian dan Pertolongan Kelas A Kendari

    POTENSI YANG TERLIBAT :
    1. Basarnas : 8 Orang
    2. Polsek Torobulu : 3 Orang
    3. KSOP : 7 Orang
    4. ASDP : 3 Orang
    5. TNI : 1 Orang
    6. Senkom : 3 Orang

    Regu / Tim : Regu Echo
    - Dedi S.I.P ✅
    - Sartika Dewi (Kom) ✅
    - Abdul Latief ✅
    - Sarlan ✅
    - Andi Firmansyah ✅
    - Rivaldi Iskandar A.Md Kep ✅
    - Nurhayati ✅️
    - Jems Samosir ✅️

    UPDATE :
    - KMP. Nuku (Torobulu-Tampo)
    Kedatangan : 07.30 WITA
    Berangkat : 08.00 WITA
    Penumpang naik : 72 orang
    Penumpang turun : 61 orang
    Kendaraan : 48 unit

    - KMP. PULAU RUBIAH (Torobulu-Tondasi)
    Kedatangan : 11.00 WITA
    Berangkat : 11.30 WITA
    Penumpang naik : 80 orang
    Penumpang turun : 77 orang
    Kendaraan : 81 unit

    - KMP. Teluk Cendrawasih  (Torobulu-Tampo)
    Kedatangan : 14.00 WITA
    Berangkat : 14.30 WITA
    Penumpang naik : 81 orang
    Penumpang turun : 64 orang
    Kendaraan : 66 unit


    ALUT DAN PALSAR YANG DIGUNAKAN :
    1. Truck Personil : 1 Unit
    2. Ambulance : 1 Unit
    3. Rubber boat : 1 Unit
    4. Mopel : 1 Unit
    5. Dayung : 2 Buah
    6. Life Jacket : 6 Buah
    7. Tali Lempar : 1 Buah
    8. Ringboy : 1 buah
    9. Tas Medis : 1 Set

    Cuaca : Cerah Berawan

    HASIL KEGIATAN :
    * Seluruh kegiatan PAM berjalan aman, lancar, dan terkendali.

    Kondisi Kesehatan :
    * Personil PAM dalam keadaan baik dan sehat.
TXT;

$waWakatobi = <<<TXT
    2. LAPORAN KEGIATAN SIAGA SAR KHUSUS NATARU 2026/2027
    (Pos SAR Wakatobi)

    Hari / Tanggal : Senin, 28 Desember 2026
    Tempat : Pelabuhan Wanci

    KEGIATAN :
    1. 08.00 : Melaksanakan Apel dan Breafing Siaga Sar Nataru 2026/2027
    2. 08.20 :Tim berangkat kepelabuhan rakyat wanci dan lansung melakukan pemantauan keberangkatan penumpang MV. Pacifik Jet Star di dermaga
    3. 11.38 : Pemantauan aktifitas penumpang yg turun dari  Kapal MV. Batam Jet 5 dari Pel. Pasar Wajo situasi aman terkendali
    4. 11.02 : Pemantauan aktifitas  Penumpang yang Turun dari kapal MV. Batam Jet Line 2 Dari Pel. Lasalimu
    5. 12.05 : Isoma
    6. 15.50 : pemantauan Selesai Selanjutnya  Tim Balik Kanan Ke Pos SAR wakatobi

    POTENSI YANG TERLIBAT :

    1. Basarnas : 6 Orang
    2. Pol Airut : 1 Orang
    3. Syahbandar : 1 Orang
       4. BKK : 1 Orang
       5. Balai karantina Hewan dan Tumbuhan: 1 Orang
      6.  Polres : 2 Orang


    Regu / Tim : Regu Bravo dan Regu Alfa
    - Susandi Padli✅
    - Arham✅
    - Erdiansyah✅
    - Raham✅
    - Suandi✅
    - ⁠Arifin✅

    UPDATE :
    Keberangkatan Kapal 

    - MV. Batam Line 2 (Wanci-lasalimu)
    Berangkat : 08.10 WITA
    Penumpang Naik : 43 Jiwa

    - MV. Pacifik Jet Star (wanci - Pasar wajo)
    Berangkat : 08.30 WITA
    Penumpang Naik : 36 Jiwa


    Kedatangan Kapal
    - MV. Batam Jet 5 ( Pasar Wajo - Wanci)
         Tiba : 11.38 WITA
        Penumpang Turun : 74 Jiwa

    - MV. Batam Line 2 (lasalimu- Wanci)
        Tiba : 11.02 WITA
        Penumpang Turun: 24 Jiwa


    ALUT DAN PALSAR YANG DIGUNAKAN :

    1. Rescue Truck: 1
    2. Life Jacket : 5 Buah
    3. Tas Medis : 1 Set
    4. Ring  buoy: 1 Buah

    Cuaca : Cerah Berawan

    HASIL KEGIATAN :

    * Seluruh kegiatan PAM berjalan aman, lancar, dan terkendali.

    Kondisi Kesehatan :

    * Personil PAM dalam keadaan baik dan sehat.
TXT;

// ---------- 1. Torobulu (Tim Echo) ----------
$p1 = SiagaKhususWaParserService::parse($waTorobulu, $poskos);
assertNyata(($p1['update_mode'] ?? '') === 'pelabuhan', 'Torobulu: mode pelabuhan (bukan bandara walau ada "Kedatangan : 07.30")');
assertNyata(count($p1['timeline'] ?? []) === 6 && count($p1['potensi'] ?? []) === 6, 'Torobulu: timeline 6 kegiatan & potensi 6 instansi');
assertNyata(count($p1['personil_nama'] ?? []) === 8 && in_array('Dedi S.I.P', $p1['personil_nama'], true) && in_array('Sartika Dewi (Kom)', $p1['personil_nama'], true),
    'Torobulu: 8 personil (emoji ✅ & gelar "(Kom)" bersih)');
assertNyata(($p1['personil_regu'] ?? '') === 'Regu Echo' && count($p1['alut'] ?? []) === 9, 'Torobulu: Regu Echo & 9 ALUT');
assertNyata(count($p1['update']['kapal'] ?? []) === 3, 'Torobulu: 3 kapal diekstrak dari blok "- KMP. ... (rute)"');
$k1 = $p1['update']['kapal'][0] ?? [];
assertNyata(($k1['nama'] ?? '') === 'KMP. Nuku' && ($k1['rute'] ?? '') === 'Torobulu-Tampo' && ($k1['status'] ?? '') === 'Berangkat' && ($k1['jam'] ?? '') === '08.00'
    && ($k1['naik'] ?? '') === '72' && ($k1['turun'] ?? '') === '61' && ($k1['kendaraan'] ?? '') === '48',
    'Torobulu: kapal #1 KMP. Nuku lengkap (rute, status, jam, naik 72, turun 61, kendaraan 48)');
$k3 = $p1['update']['kapal'][2] ?? [];
assertNyata(($k3['nama'] ?? '') === 'KMP. Teluk Cendrawasih' && ($k3['rute'] ?? '') === 'Torobulu-Tampo' && ($k3['naik'] ?? '') === '81' && ($k3['turun'] ?? '') === '64' && ($k3['kendaraan'] ?? '') === '66',
    'Torobulu: kapal #3 KMP. Teluk Cendrawasih (spasi ganda setelah nama dinormalisasi)');
assertNyata(str_contains((string)($p1['hasil_kegiatan'] ?? ''), 'berjalan aman') && ($p1['cuaca'] ?? '') === 'Cerah Berawan', 'Torobulu: hasil kegiatan & cuaca terbaca');

// ---------- 2. Wakatobi (Pelabuhan Wanci) ----------
$p2 = SiagaKhususWaParserService::parse($waWakatobi, $poskos);
assertNyata((int)($p2['matched_posko_id'] ?? 0) === 7, 'Wakatobi: posko tercocokkan ke POS SAR WAKATOBI (id 7)');
assertNyata(($p2['update_mode'] ?? '') === 'pelabuhan', 'Wakatobi: mode pelabuhan (header "Keberangkatan Kapal"/"Kedatangan Kapal" tetap pelabuhan)');
assertNyata(count($p2['timeline'] ?? []) === 6 && count($p2['potensi'] ?? []) === 6 && count($p2['personil_nama'] ?? []) === 6 && count($p2['alut'] ?? []) === 4,
    'Wakatobi: timeline 6, potensi 6 (termasuk BKK & Balai Karantina berindentasi), personil 6, alut 4');
assertNyata(($p2['personil_regu'] ?? '') === 'Regu Bravo dan Regu Alfa' && in_array('Arifin', $p2['personil_nama'] ?? [], true),
    'Wakatobi: Regu Bravo dan Regu Alfa; "Arifin" bersih dari zero-width space');
$kapal2 = $p2['update']['kapal'] ?? [];
assertNyata(count($kapal2) === 4, 'Wakatobi: 4 kapal dari header "Keberangkatan Kapal" & "Kedatangan Kapal" (nama MV. tetap terbaca)');
assertNyata(($kapal2[0]['nama'] ?? '') === 'MV. Batam Line 2' && ($kapal2[0]['status'] ?? '') === 'Berangkat' && ($kapal2[0]['jam'] ?? '') === '08.10' && ($kapal2[0]['naik'] ?? '') === '43' && ($kapal2[0]['rute'] ?? '') === 'Wanci-lasalimu',
    'Wakatobi: kapal #1 MV. Batam Line 2 Berangkat 08.10 Rute Wanci-lasalimu, penumpang naik 43 Jiwa');
assertNyata(($kapal2[1]['nama'] ?? '') === 'MV. Pacifik Jet Star' && ($kapal2[1]['status'] ?? '') === 'Berangkat' && ($kapal2[1]['jam'] ?? '') === '08.30' && ($kapal2[1]['naik'] ?? '') === '36',
    'Wakatobi: kapal #2 MV. Pacifik Jet Star Berangkat 08.30, naik 36');
assertNyata(($kapal2[2]['nama'] ?? '') === 'MV. Batam Jet 5' && ($kapal2[2]['status'] ?? '') === 'Tiba' && ($kapal2[2]['jam'] ?? '') === '11.38' && ($kapal2[2]['turun'] ?? '') === '74' && ($kapal2[2]['rute'] ?? '') === 'Pasar Wajo - Wanci',
    'Wakatobi: kapal #3 MV. Batam Jet 5 Tiba 11.38, penumpang turun 74 Jiwa');
assertNyata(($kapal2[3]['nama'] ?? '') === 'MV. Batam Line 2' && ($kapal2[3]['status'] ?? '') === 'Tiba' && ($kapal2[3]['jam'] ?? '') === '11.02' && ($kapal2[3]['turun'] ?? '') === '24',
    'Wakatobi: kapal #4 MV. Batam Line 2 Tiba 11.02, penumpang turun 24');

// ---------- 3. Regresi: laporan bandara tetap terdeteksi bandara ----------
$waBandara = "POSKO : BANDARA HALUOLEO KENDARI\nWaktu : 08.00 - 14.00 WITA\nUPDATE :\nKEDATANGAN :\nPesawat : 5 Unit\nPenumpang : 620 Org\nKEBERANGKATAN :\nPesawat : 4 Unit\nPenumpang : 510 Org\n";
$p3 = SiagaKhususWaParserService::parse($waBandara, $poskos);
assertNyata(($p3['update_mode'] ?? '') === 'bandara' && (string)($p3['update']['kedatangan_pesawat'] ?? '') === '5' && (string)($p3['update']['keberangkatan_penumpang'] ?? '') === '510',
    'Regresi: laporan bandara (Pesawat/KEDATANGAN/KEBERANGKATAN tanpa kapal) tetap mode bandara');

echo "\n--- HASIL TEST PARSER WA FORMAT NYATA ---\n";
echo "Lulus (PASS): {$passed}\n";
echo "Gagal (FAIL): {$failed}\n";
exit($failed === 0 ? 0 : 1);
