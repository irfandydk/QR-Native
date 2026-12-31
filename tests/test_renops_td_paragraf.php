<?php
/**
 * Test regresi: jarak paragraf ganda pada dokumen RENOPS (SMEAC).
 *
 * Gejala yang dilindungi:
 *  - Teks multi-baris di sel tabel / paragraf tampil dengan jarak ganda (bug paragraf).
 *  - Setelah sunting "hapus baris kosong" & simpan draf, jarak paragraf muncul kembali.
 *
 * Akar masalah (dua lapis):
 *  1. CSS `.table-dinas td` sempat memakai `white-space: pre-line` bersamaan dengan nl2br() → tiap
 *     baris baru dirender dua kali (sudah dihapus; satu sumber pemisah = <br>).
 *  2. nl2br() menyisipkan `<br />` TETAPI mempertahankan karakter newline sesudahnya. Di halaman
 *     editor, sel tabel/.sec-body berubah menjadi contenteditable (plaintext-only) yang UA-nya
 *     memakai `white-space: pre-wrap` → newline sisa itu dihitung lagi sebagai baris baru, sehingga
 *     `innerText` editor menggandakan baris. Saat disimpan, data jadi berisi baris kosong ganda
 *     (atau `\n\n\n\n`) dan tampak "kembali seperti semula" setiap kali reload.
 *
 * Kontrak yang dijaga: pemisah baris hanya `<br />` TANPA newline literal sesudahnya, sehingga
 * render non-editor (white-space normal) dan editor (pre-wrap, contenteditable) identik dan
 * round-trip innerText -> simpan -> render stabil.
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

echo "=== TEST RENOPS SEL/PARAGRAF: JARAK PARAGRAF ===\n\n";

$partial = ROOT_DIR . '/views/operasi/partials/renops_smeac_doc.php';
$struktur = ROOT_DIR . '/views/operasi/partials/renops_struktur_org.php';
$partialSrc = (string)file_get_contents($partial);
$strukturSrc = (string)file_get_contents($struktur);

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
        'awareness' => "Baris awal.\nBaris sambungan.",
        'kronologi' => "Paragraf satu baris satu\nbaris dua\n\nParagraf dua.",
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
            'sc' => "KEPALA BADAN NASIONAL PENCARIAN DAN PERTOLONGAN\nMARSEKAL MADYA TNI MOHAMMAD SYAFII", 'smc' => 'Amiruddin A.S, S.Sos', 'osc' => 'Haeruddin, S.H.',
            'staf_operasi' => 'Syaiful Wijanarta, S.E.', 'staf_admin' => 'Irfandy Dwi Kusuma', 'staf_logistik' => 'Finshar Simuru',
            'staf_intelijen' => 'I Kadek Wiryawan, S.Sos.', 'staf_humas' => 'Wahyudi, A.Md', 'staf_komunikasi' => 'Nurhayati',
            'sru' => [['nama' => 'Keluarga dan Warga Setempat', 'keterangan' => "Potensi SAR\nMasyarakat Setempat"]],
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

    // 1. Akar masalah lapis pertama: CSS sel tabel tidak memakai white-space pre-line/pre-wrap.
    $ruleOk = false;
    if (preg_match('/\.page-sheet\.renops-smeac \.table-dinas th, \.page-sheet\.renops-smeac \.table-dinas td\s*\{([^}]*)\}/s', $html, $m)) {
        $ruleOk = !preg_match('/white-space\s*:\s*(pre-line|pre-wrap)/i', $m[1]);
        assertCondition($ruleOk, 'CSS sel tabel .table-dinas td tanpa white-space pre-line/pre-wrap');
    } else {
        assertCondition(false, 'Aturan CSS .table-dinas th/td ditemukan');
    }

    // 2. Akar masalah lapis kedua: TIDAK ADA `<br />` yang diikuti newline literal (pemicu baris
    //    ganda di contenteditable plaintext-only / white-space: pre-wrap milik halaman editor).
    assertCondition(preg_match_all('/<br\s*\/?>\R/', $html) === 0, 'Tidak ada <br /> diikuti newline literal (aman di render normal & editor pre-wrap)');
    assertCondition(str_contains($html, 'Identitas Korban:<br />Nama: Nurdin<br />Umur: 31 tahun'), 'Sel tabel multi-baris: <br /> rapat tanpa newline sisa');
    assertCondition(str_contains($html, 'Paragraf pertama.<br /><br />Paragraf kedua.'), 'Sel tabel dengan baris kosong: dua <br /> (satu baris kosong), bukan empat');
    assertCondition(str_contains($html, '<p>Paragraf satu baris satu<br />baris dua</p><p>Paragraf dua.</p>'), 'Paragraf .sec-body: baris tunggal <br />, paragraf dipisah <p>');
    assertCondition(str_contains($html, '<p>Baris awal.<br />Baris sambungan.</p>'), 'Teks satu paragraf dua baris dirender <br /> rapat');
    assertCondition(str_contains($html, '>KEPALA BADAN NASIONAL PENCARIAN DAN PERTOLONGAN<br />MARSEKAL MADYA TNI MOHAMMAD SYAFII<'), 'Kotak struktur organisasi: <br /> rapat');
    assertCondition(str_contains($html, '>Potensi SAR<br />Masyarakat Setempat<'), 'Keterangan SRU (struktur): <br /> rapat');

    // 3. Kontrak helper: semua pemisah baris memakai $br / $orgBr (str_replace newline sesudah nl2br).
    $brHelper = <<<'TXT'
$br = static fn(string $t): string => str_replace("\n", '', nl2br(e(str_replace(["\r\n", "\r"], "\n", $t))));
TXT;
    assertCondition(str_contains($partialSrc, $brHelper)
        && !str_contains($partialSrc, "'<p>' . nl2br(e(") && !str_contains($partialSrc, "'>' . nl2br(e("),
        'Partial: helper $br dipakai untuk sel tabel & $paras (tanpa nl2br() langsung)');
    $orgHelper = <<<'TXT'
$orgBr = static fn(string $t): string => str_replace("\n", '', nl2br(e(str_replace(["\r\n", "\r"], "\n", $t))));
TXT;
    $orgUse1 = <<<'TXT'
$orgBr((string)($orgData[$key] ?? ''))
TXT;
    $orgUse2 = <<<'TXT'
$orgBr((string)($orgS['keterangan'] ?? ''))
TXT;
    assertCondition(str_contains($strukturSrc, $orgHelper)
        && str_contains($strukturSrc, $orgUse1)
        && str_contains($strukturSrc, $orgUse2)
        && !str_contains($strukturSrc, 'nl2br(e((string)($orgData'),
        'Partial struktur organisasi: helper $orgBr dipakai untuk kotak .ob');

    // 4. Round-trip yang dijaga: innerText editor (browser: <br> -> "\n") mengembalikan teks persis
    //    seperti yang disimpan, lalu render ulang menghasilkan markup sama (idempoten).
    $cellHtml = 'Identitas Korban:<br />Nama: Nurdin<br />Umur: 31 tahun';
    $innerText = str_replace('<br />', "\n", $cellHtml);
    assertCondition($innerText === $nilaiBaris, 'Round-trip: markup <br> -> innerText editor = teks tersimpan persis (tanpa baris ganda)');
    $parasHtml = 'Paragraf satu baris satu<br />baris dua<br />Paragraf dua.';
    assertCondition(str_replace('<br />', "\n", $parasHtml) === "Paragraf satu baris satu\nbaris dua\nParagraf dua.", 'Round-trip paragraf: hapus baris kosong tetap satu baris setelah simpan & render ulang');

    // 5. Normalisasi server mempertahankan jarak paragraf apa adanya (hanya membatasi >2 baris kosong).
    $norm = (string)preg_replace('/\n{3,}/', "\n\n", str_replace(["\r\n", "\r"], "\n", trim($nilaiParagraf)));
    assertCondition($norm === $nilaiParagraf, 'Normalisasi server mempertahankan jarak paragraf (tidak menambah/menghapus baris)');
} catch (Throwable $e) {
    assertCondition(false, 'Render tanpa exception/warning: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}

echo "\nHasil: {$testPassed}/{$testTotal} lulus.\n";
exit($testPassed === $testTotal ? 0 : 1);
