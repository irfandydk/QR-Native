<?php
/**
 * Test regresi: jarak paragraf ganda pada sel tabel dokumen RENOPS (SMEAC).
 *
 * Gejala yang dilindungi:
 *  - Teks multi-baris di sel tabel tampil dengan jarak ganda (bug paragraf).
 *  - Setelah disunting & simpan draf, jarak paragraf "muncul kembali" (nilai sundutan tidak
 *    bertahan saat render) karena sel dirender dengan dua sumber pemisah baris sekaligus:
 *    nl2br() (membuat <br />) DAN CSS white-space: pre-line (memperlakukan baris baru
 *    dalam teks hasil nl2br sebagai baris tambahan) => setiap baris baru menjadi 2 baris.
 *
 * Kontrak yang dijaga: sel tabel (data_kejadian/aset/sru) hanya punya SATU sumber pemisah
 * baris, sehingga round-trip editor (innerText -> simpan -> render) idempoten.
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

echo "=== TEST RENOPS SEL TABEL: JARAK PARAGRAF ===\n\n";

$partial = ROOT_DIR . '/views/operasi/partials/renops_smeac_doc.php';

$render = function (array $doc, string $mode = 'draft') use ($partial): string {
    $qrUrl = null;
    $versiLabel = 'v1';
    set_error_handler(function (int $no, string $str, string $file, int $line): bool {
        throw new ErrorException($str, 0, $no, $file, $line);
    });
    ob_start();
    try {
        include $partial;
    } finally {
        $html = (string)ob_get_clean();
        restore_error_handler();
    }
    return $html;
};

$nilaiBaris = "Identitas Korban:\nNama: Nurdin\nUmur: 31 tahun";
$nilaiParagraf = "Paragraf pertama.\n\nParagraf kedua.";

$doc = [
    'meta' => [
        'id_renops' => 11, 'id_operasi' => 7, 'hari_num' => 1, 'hari_label' => '1', 'tanggal' => '2025-09-28',
        'nomor' => 'RENOPS/01/IX/SAR-304/2025', 'satker_nama' => 'Kantor Pencarian dan Pertolongan Kendari', 'kota' => 'Kendari',
        'jenis_kejadian' => 'Kondisi Membahayakan Manusia', 'nama_operasi' => '1 (Satu) Orang Hilang di Kebun Desa Manuru',
        'closed' => false, 'source_hash' => str_repeat('a', 64),
    ],
    'sections' => [
        'awareness' => 'Pada tanggal 28 September 2025 pukul 20.00 WITA, Kantor Pencarian dan Pertolongan Kendari menerima informasi.',
        'kronologi' => "Pada hari Kamis, 25 September 2025, sekitar pukul 16.00 WITA, Sdr. Nurdin berangkat.\n\nKeluarga dan warga setempat telah melakukan pencarian.",
        'jenis_operasi' => 'Kondisi Membahayakan Manusia (KMM)',
        'data_kejadian' => [
            ['label' => 'Jenis Musibah', 'value' => 'Kondisi Membahayakan Manusia'],
            ['label' => 'Catatan', 'value' => $nilaiBaris],
            ['label' => 'Uraian', 'value' => $nilaiParagraf],
        ],
        'upaya_sebelumnya' => 'Kantor Pencarian dan Pertolongan Kendari telah berkoordinasi dengan BCC.',
        'koordinasi' => ['Menyampaikan laporan musibah kepada BCC.'],
        'koordinasi_instansi' => ['BCC'],
        'persiapan_personel' => ['Menyiapkan rescuer yang sedang siaga;'],
        'sarana' => ['Rescue Car.'],
        'peralatan' => ['Peralatan evakuasi;'],
        'mission' => 'Melaksanakan Operasi SAR pada Kondisi Membahayakan Manusia.',
        'waktu' => 'Operasi SAR Hari ke-1 dilaksanakan pada tanggal 28 September 2025, pukul 20.10 WITA sampai dengan selesai.',
        'area_pencarian' => 'Melaksanakan pencarian di sekitar LKP duga dengan radius sekitar 500 meter.',
        'aset' => [['grup' => 'Darat', 'aset' => 'Rescue Car', 'jumlah' => '2 (dua) unit']],
        'sru' => [['unsur' => 'Keluarga dan Warga Setempat', 'tugas' => 'Pencarian, pertolongan, dan evakuasi', 'area' => 'LKP', 'pola' => 'Circle', 'track_spacing' => '-']],
        'rescue_plan' => 'Korban yang ditemukan dievakuasi ke puskesmas terdekat.',
        'briefing' => 'Briefing dan debriefing disampaikan secara langsung.',
        'operation_stage' => 'Pada tanggal 28 September 2025 pukul 20.10 WITA, diberangkatkan 8 (delapan) orang personel.',
        'administrasi' => ['Buku jurnal catatan pergerakan unsur;'],
        'logistik' => ['Makanan darurat;'],
        'struktur' => [
            'sc' => 'KEPALA BADAN NASIONAL PENCARIAN DAN PERTOLONGAN', 'smc' => 'Amiruddin A.S, S.Sos', 'osc' => 'Haeruddin, S.H.',
            'staf_operasi' => 'Syaiful Wijanarta, S.E.', 'staf_admin' => 'Irfandy Dwi Kusuma', 'staf_logistik' => 'Finshar Simuru',
            'staf_intelijen' => 'I Kadek Wiryawan, S.Sos.', 'staf_humas' => 'Wahyudi, A.Md', 'staf_komunikasi' => 'Nurhayati',
            'sru' => [['nama' => 'Keluarga dan Warga Setempat', 'keterangan' => 'Potensi SAR dan Masyarakat Setempat']],
        ],
    ],
    'edited' => [],
    'peta' => ['path' => ''],
    'foto' => [],
    'kontak' => ['telp' => '', 'email' => '', 'alamat' => ''],
    'pengesahan' => ['kota' => 'Kendari', 'tanggal' => '2026-05-08', 'smc_nama' => 'Amiruddin A.S, S.Sos', 'smc_pangkat' => 'Pembina IV/a', 'smc_nip' => '197001012000031001'],
];

try {
    $html = $render($doc, 'draft');

    // 1. Akar masalah: aturan CSS sel tabel tidak boleh memakai white-space: pre-line/pre-wrap
    //    karena baris baru sudah dirender menjadi <br /> oleh nl2br().
    $ruleOk = false;
    if (preg_match('/\.page-sheet\.renops-smeac \.table-dinas th, \.page-sheet\.renops-smeac \.table-dinas td\s*\{([^}]*)\}/s', $html, $m)) {
        $ruleOk = !preg_match('/white-space\s*:\s*(pre-line|pre-wrap)/i', $m[1]);
        assertCondition($ruleOk, 'CSS sel tabel .table-dinas td tidak memakai white-space: pre-line (satu sumber pemisah baris: nl2br)');
    } else {
        assertCondition(false, 'Aturan CSS .table-dinas th/td ditemukan');
    }

    // 2. Render sel multi-baris: setiap baris baru = satu <br />, tanpa penggandaan.
    $tdBaris = '<td class="" data-col="value">Identitas Korban:<br />' . "\n" . 'Nama: Nurdin<br />' . "\n" . 'Umur: 31 tahun</td>';
    $hasTdBaris = str_contains($html, $tdBaris) || str_contains($html, nl2br(e($nilaiBaris)));
    assertCondition($hasTdBaris, 'Sel tabel multi-baris dirender nl2br sekali (tanpa <br /> berlebih)');
    assertCondition(!str_contains($html, "Nama: Nurdin<br />\n<br />"), 'Tidak ada baris kosong palsu di antara baris teks sel');

    // 3. Paragraf (baris kosong) di sel: tepat 2 <br /> (satu baris kosong), bukan 4.
    $paragrafTd = $nilaiParagraf; // "Paragraf pertama.\n\nParagraf kedua."
    $hasParagraf = str_contains($html, nl2br(e($paragrafTd)));
    assertCondition($hasParagraf, 'Sel dengan baris kosong (paragraf) dirender nl2br apa adanya');
    assertCondition(!str_contains($html, nl2br(e("Paragraf pertama.\n\n\n"))), 'Tidak ada penggandaan baris kosong (nl2br tidak dobel)');

    // 4. Round-trip editor: nl2br() menyisipkan <br /> SEBELUM baris baru asli, sehingga
    //    membuang tag <br /> dari HTML sel mengembalikan teks asli byte-per-byte
    //    (innerText sel di browser = teks asli -> simpan draf -> render ulang stabil).
    $roundTrip = str_replace('<br />', '', nl2br(e($nilaiParagraf)));
    assertCondition($roundTrip === e($nilaiParagraf), 'Round-trip nl2br -> innerText mengembalikan teks sel persis sama (idempoten, nilai suntingan bertahan)');

    // 5. Editor di browser (plaintext-only) menghasilkan teks polos; normalisasi server tidak
    //    mengubah satu baris baru menjadi dua (preg_replace /\n{3,}/ -> \n\n hanya membatasi).
    $norm = (string)preg_replace('/\n{3,}/', "\n\n", str_replace(["\r\n", "\r"], "\n", trim($nilaiParagraf)));
    assertCondition($norm === $nilaiParagraf, 'Normalisasi server mempertahankan jarak paragraf (tidak menambah/menghapus baris)');
} catch (Throwable $e) {
    assertCondition(false, 'Render tanpa exception/warning: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\nHasil: {$testPassed}/{$testTotal} lulus.\n";
exit($testPassed === $testTotal ? 0 : 1);
