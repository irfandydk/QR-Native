<?php
/**
 * Test: Gaya bahasa AI kronologi & SITREP/LAPBANG — konsisten lintas provider.
 *
 * Kontrak yang dijaga:
 *  - Kronologi Laporan Awal (draft cepat & modal Asisten AI) memakai Gaya 1 "Ringkas Dinas":
 *    1 paragraf, 3–4 kalimat, 60–80 kata, 5W+1H lengkap termasuk data korban (nama, umur, JK, status, alamat).
 *  - SITREP/LAPBANG memakai Gaya 3 "Garis Waktu": 4–6 baris poin waktu "• HH.MM WITA — ...".
 *  - System/user prompt IDENTIK untuk DeepSeek & Google Gemini; parameter suhu/token seragam.
 *  - Fallback template kronologi ikut ringkas (bukan satu kalimat bertele-tele).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
function assertGaya(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "=== TEST GAYA AI KRONOLOGI (RINGKAS DINAS) & SITREP (GARIS WAKTU) ===\n\n";

$db = getDB();
AiConfigService::ensureSchemaUpdated(true);
$origRow = $db->query("SELECT gemini_api_key, ai_config_json FROM AppSettings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];

try {
    SettingsModel::updateSettings(['ai_config_json' => null, 'gemini_api_key' => '']);
    $resDs = AiConfigService::saveKey([
        'label' => 'DeepSeek Uji Gaya', 'provider' => 'deepseek', 'api_key' => 'sk-test-gaya-1234567890',
        'model_preset' => 'deepseek-chat', 'enabled' => true, 'set_as_default' => true,
    ]);
    $resGem = AiConfigService::saveKey([
        'label' => 'Gemini Uji Gaya', 'provider' => 'gemini', 'api_key' => 'AIzaTestGayaKey1234567890',
        'model_preset' => 'gemini-3.8-flash', 'enabled' => true, 'set_as_default' => false,
    ]);
    AiConfigService::savePreferences((string)$resDs['id'], true);

    // ---------- 1. Modal refine + context korban lengkap ----------
    $captured = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$captured): array {
        $captured[] = ['url' => $url, 'payload' => $payload];
        if (str_contains($url, 'api.deepseek.com')) {
            return ['http_code' => 200, 'body' => json_encode([
                'model' => 'deepseek-chat',
                'choices' => [['message' => ['content' => "Pada Selasa, 29 Desember 2026 sekitar pukul 15.00 WITA, La Bo dan Fadil memancing di Perairan Kamaru. Sekitar pukul 16.00 WITA perahu mereka terbalik; La Bo selamat, Fadil hilang. Pencarian warga belum membuahkan hasil. Kejadian dilaporkan ke KPP Kendari pada 30 Desember 2026 pukul 07.05 WITA."]]],
            ]), 'error' => ''];
        }
        return ['http_code' => 500, 'body' => '', 'error' => 'unexpected'];
    });

    $konteks = [
        'namaOperasi' => 'Kecelakaan Kapal Kamaru',
        'jenisKejadian' => 'Kecelakaan Kapal',
        'lokasi' => 'Perairan Kamaru, Kab. Buton',
        'waktuKejadian' => '2026-12-29T15:00',
        'pelapor' => 'Darwin (Ketua PAP)',
        'waktuLapor' => '2026-12-30T07:05',
        'jumlahPob' => '2',
        'korbanDetail' => [
            ['nama' => 'Fadil', 'umur' => '20', 'jk' => 'Laki-laki', 'status' => 'Dalam Pencarian (DP)', 'alamat' => 'Talaga Baru'],
            ['nama' => 'La Bo', 'umur' => '35', 'jk' => 'Laki-laki', 'status' => 'Selamat (S)', 'alamat' => 'Talaga Baru'],
        ],
    ];
    $rRef = AiHelper::refineRawDraft('dua orang tenggelam saat memancing, satu selamat', $konteks);
    $p = $captured[0]['payload'] ?? [];
    $sys = (string)($p['messages'][0]['content'] ?? '');
    $usr = (string)($p['messages'][1]['content'] ?? '');

    assertGaya(!empty($rRef['success']) && ($rRef['provider'] ?? '') === 'deepseek', 'Refine kronologi memakai provider default (DeepSeek)');
    assertGaya(str_contains($sys, 'RINGKAS DINAS') && str_contains($sys, '3 sampai 4 kalimat') && str_contains($sys, '60–80 kata') && str_contains($sys, 'maksimal 90 kata'),
        'System prompt kronologi memuat kontrak Gaya 1 "Ringkas Dinas" (1 paragraf, 3–4 kalimat, 60–80 kata)');
    assertGaya(str_contains($sys, '5W+1H') && str_contains($sys, 'Siapa: korban') && str_contains($sys, 'Jumlah Korban') === false,
        'System prompt mewajibkan 5W+1H termasuk data korban');
    assertGaya(str_contains($sys, 'CONTOH BENAR') && str_contains($sys, 'CONTOH HINDARI') && str_contains($sys, 'Adapun') && str_contains($sys, 'Bermula dari'),
        'System prompt memuat few-shot contoh benar + contoh bertele-tele & daftar frasa terlarang');
    assertGaya(str_contains($usr, 'dua orang tenggelam saat memancing, satu selamat')
        && str_contains($usr, 'Data Korban: Fadil (umur 20 tahun, jenis kelamin Laki-laki, status Dalam Pencarian (DP), alamat Talaga Baru)')
        && str_contains($usr, 'Data Korban: La Bo (umur 35 tahun, jenis kelamin Laki-laki, status Selamat (S), alamat Talaga Baru)')
        && str_contains($usr, 'Jenis Kejadian / Musibah: Kecelakaan Kapal')
        && str_contains($usr, 'Jumlah Korban / POB: 2')
        && str_contains($usr, 'Waktu Kejadian: Selasa, 29 Desember 2026 pukul 15.00 WITA')
        && str_contains($usr, 'Waktu Laporan Diterima: Rabu, 30 Desember 2026 pukul 07.05 WITA')
        && str_contains($usr, 'Pelapor: Darwin (Ketua PAP)'),
        'User prompt modal refine membawa konteks form lengkap: data korban (nama/umur/JK/status/alamat), jenis kejadian, POB, waktu, pelapor');
    assertGaya(($p['temperature'] ?? null) === 0.2 && ($p['max_tokens'] ?? null) === 8192 && ($p['top_p'] ?? null) === 0.85,
        'Parameter DeepSeek kronologi: temperature 0.2, top_p 0.85, max_tokens 8192 (2x, cukup untuk teks panjang & model reasoning)');

    // ---------- 2. Quick draft dengan extra korban ----------
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$captured): array {
        $captured[] = ['url' => $url, 'payload' => $payload];
        return ['http_code' => 200, 'body' => json_encode([
            'model' => 'deepseek-chat',
            'choices' => [['message' => ['content' => "Pada Selasa, 29 Desember 2026 sekitar pukul 15.00 WITA, terjadi Kecelakaan Kapal di Perairan Kamaru. Korban Fadil (20 tahun) dan La Bo (35 tahun). Pencarian awal warga belum membuahkan hasil. Kejadian dilaporkan ke KPP Kendari pada 30 Desember 2026 pukul 07.05 WITA."]]],
        ]), 'error' => ''];
    });
    $rDraft = AiHelper::draftKronologi('perahu terbalik di Kamaru', 'Kecelakaan Kapal Kamaru', 'Perairan Kamaru', '2026-12-29 15:00:00', [
        'pelapor' => 'Darwin (Ketua PAP)',
        'waktuLapor' => '2026-12-30 07:05:00',
        'jenisKejadian' => 'Kecelakaan Kapal',
        'jumlahPob' => '2',
        'korbanInfo' => 'Fadil (20 thn), La Bo (35 thn)',
        'korbanDetail' => [['nama' => 'Fadil', 'umur' => '20', 'jk' => 'Laki-laki', 'status' => 'Dalam Pencarian (DP)', 'alamat' => 'Talaga Baru']],
    ]);
    $p2 = $captured[1]['payload'] ?? [];
    $sys2 = (string)($p2['messages'][0]['content'] ?? '');
    $usr2 = (string)($p2['messages'][1]['content'] ?? '');
    assertGaya((($rDraft['provider'] ?? '') === 'deepseek') && str_contains($sys2, 'RINGKAS DINAS') && str_contains($usr2, 'Data Korban: Fadil') && str_contains($usr2, 'Jenis Kejadian / Musibah: Kecelakaan Kapal') && str_contains($usr2, 'Jumlah Korban / POB: 2') && str_contains($usr2, 'Waktu Kejadian: Selasa, 29 Desember 2026 pukul 15.00 WITA'),
        'Draft cepat (Quick Draft AI) memakai kontrak gaya sama & menerima data korban/jenis/POB/waktu');
    assertGaya(str_contains($rDraft['text'], 'Pada Selasa, 29 Desember 2026') && !str_contains($rDraft['text'], '**'), 'Hasil draft kronologi bersih (tanpa markdown tebal)');

    // ---------- 3. SITREP / LAPBANG Gaya 3 "Garis Waktu" ----------
    $captured = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$captured): array {
        $captured[] = ['url' => $url, 'payload' => $payload];
        return ['http_code' => 200, 'body' => json_encode([
            'model' => 'deepseek-chat',
            'choices' => [['message' => ['content' => "• 07.00 WITA — Tim SAR gabungan menyisir sektor A dengan RB 214 dan drone\n• 10.30 WITA — Angin kencang, penyisiran dialihkan ke sektor B\n• 16.00 WITA — Hasil pencarian NIHIL; operasi dilanjutkan besok pukul 07.00 WITA"]]],
        ]), 'error' => ''];
    });
    $rSit = AiHelper::refineSitrepRawDraft('pagi sisir sektor A hasil nihil lanjut besok', 'H.2', 'Kecelakaan Kapal', ['hasil' => 'NIHIL', 'kendala' => 'angin kencang']);
    $p3 = $captured[0]['payload'] ?? [];
    $sys3 = (string)($p3['messages'][0]['content'] ?? '');
    $usr3 = (string)($p3['messages'][1]['content'] ?? '');
    assertGaya(str_contains($sys3, 'GARIS WAKTU') && str_contains($sys3, '4 sampai 6 baris') && str_contains($sys3, '• ') && str_contains($sys3, ' — '),
        'System prompt SITREP memuat kontrak Gaya 3 "Garis Waktu" (4–6 baris "• waktu — peristiwa")');
    assertGaya(str_contains($sys3, 'CONTOH BENAR') && str_contains($sys3, 'NIHIL') && str_contains($sys3, 'dihentikan sementara'),
        'Kontrak Garis Waktu memuat contoh & kewajiban hasil pencarian + status operasi sore hari');
    assertGaya(str_contains($usr3, 'Ringkasan') === false && str_contains($usr3, 'SITREP/LAPBANG gaya Garis Waktu') && str_contains($usr3, 'Status Hasil Korban: NIHIL'),
        'User prompt SITREP meminta format Garis Waktu dengan data hasil/kendala');
    assertGaya(($p3['temperature'] ?? null) === 0.2 && ($p3['max_tokens'] ?? null) === 8192,
        'Parameter DeepSeek SITREP: temperature 0.2, max_tokens 8192');
    assertGaya(str_contains($rSit['text'], "• 07.00 WITA — ") && str_contains($rSit['text'], "\n• 10.30 WITA — ") && substr_count($rSit['text'], "\n• ") >= 2,
        'Hasil SITREP mempertahankan baris poin "• waktu — peristiwa" (multi-baris)');

    // ---------- 4. Konsistensi lintas provider: DeepSeek 429 → Gemini menerima prompt IDENTIK ----------
    $calls = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$calls): array {
        $calls[] = ['url' => $url, 'payload' => $payload];
        if (str_contains($url, 'api.deepseek.com')) {
            return ['http_code' => 429, 'body' => json_encode(['error' => ['message' => 'rate limit']]), 'error' => ''];
        }
        return ['http_code' => 200, 'body' => json_encode([
            'modelVersion' => 'gemini-3.8-flash',
            'candidates' => [['content' => ['parts' => [['text' => 'Pada Selasa, 29 Desember 2026 pukul 16.00 WITA, perahu La Bo dan Fadil terbalik di Perairan Kamaru; La Bo selamat, Fadil belum ditemukan.']]]]],
        ]), 'error' => ''];
    });
    $rGem = AiHelper::refineRawDraft('perahu terbalik, satu hilang', $konteks);
    $dsPayload = $calls[0]['payload'] ?? [];
    $gemPayload = $calls[1]['payload'] ?? [];
    $dsSys = (string)($dsPayload['messages'][0]['content'] ?? '');
    $dsUsr = (string)($dsPayload['messages'][1]['content'] ?? '');
    $gemSys = (string)($gemPayload['systemInstruction']['parts'][0]['text'] ?? '');
    $gemUsr = (string)($gemPayload['contents'][0]['parts'][0]['text'] ?? '');
    assertGaya(($rGem['provider'] ?? '') === 'gemini' && ($rGem['used_fallback'] ?? false) === true, 'Fallback otomatis ke Gemini saat DeepSeek 429');
    assertGaya($dsSys !== '' && $dsSys === $gemSys && $dsUsr !== '' && $dsUsr === $gemUsr,
        'System & user prompt kronologi IDENTIK dikirim ke DeepSeek dan Google Gemini (kontrak gaya sama)');
    assertGaya(($gemPayload['generationConfig']['temperature'] ?? null) === 0.2 && ($gemPayload['generationConfig']['maxOutputTokens'] ?? null) === 16384,
        'Parameter Gemini kronologi seragam: temperature 0.2, maxOutputTokens 16384 (2x)');

    // ---------- 4b. Model reasoning: jawaban kosong/terpotong karena token thinking habis → retry otomatis ----------
    $retryCalls = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$retryCalls): array {
        $retryCalls[] = ['url' => $url, 'payload' => $payload];
        $n = count($retryCalls);
        if (str_contains($url, 'api.deepseek.com')) {
            if ($n === 1) {
                return ['http_code' => 200, 'body' => json_encode([
                    'model' => 'deepseek-flash',
                    'choices' => [['finish_reason' => 'length', 'message' => ['content' => '', 'reasoning_content' => str_repeat('x', 1771)]]],
                ]), 'error' => ''];
            }
            return ['http_code' => 200, 'body' => json_encode([
                'model' => 'deepseek-flash',
                'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Pada Selasa, 29 Desember 2026 pukul 16.00 WITA, perahu La Bo dan Fadil terbalik di Perairan Kamaru; La Bo selamat, Fadil hilang.', 'reasoning_content' => 'analisis']]],
            ]), 'error' => ''];
        }
        return ['http_code' => 500, 'body' => '', 'error' => 'x'];
    });
    $rRetryDs = AiHelper::refineRawDraft('perahu terbalik satu hilang');
    assertGaya(($rRetryDs['provider'] ?? '') === 'deepseek' && str_contains((string)($rRetryDs['text'] ?? ''), 'Perairan Kamaru')
        && count($retryCalls) === 2 && ($retryCalls[0]['payload']['max_tokens'] ?? 0) === 8192 && ($retryCalls[1]['payload']['max_tokens'] ?? 0) === 16384,
        'DeepSeek finish_reason=length + content kosong (thinking habis) → retry otomatis sekali 8192→16384 dan berhasil');

    $gemCalls = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$gemCalls): array {
        if (str_contains($url, 'api.deepseek.com')) {
            return ['http_code' => 429, 'body' => json_encode(['error' => ['message' => 'rate limit']]), 'error' => ''];
        }
        $gemCalls[] = ['payload' => $payload];
        if (count($gemCalls) === 1) {
            return ['http_code' => 200, 'body' => json_encode([
                'modelVersion' => 'gemini-4-helium',
                'candidates' => [['finishReason' => 'MAX_TOKENS', 'content' => ['parts' => [['thought' => true, 'text' => 'berpikir...']]]]],
            ]), 'error' => ''];
        }
        return ['http_code' => 200, 'body' => json_encode([
            'modelVersion' => 'gemini-4-helium',
            'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'Pada Selasa, 29 Desember 2026 pukul 16.00 WITA, perahu La Bo dan Fadil terbalik di Perairan Kamaru; La Bo selamat, Fadil hilang.']]]]],
        ]), 'error' => ''];
    });
    $rRetryGem = AiHelper::refineRawDraft('perahu terbalik satu hilang');
    assertGaya(($rRetryGem['provider'] ?? '') === 'gemini' && str_contains((string)($rRetryGem['text'] ?? ''), 'Perairan Kamaru')
        && count($gemCalls) === 2
        && ($gemCalls[0]['payload']['generationConfig']['maxOutputTokens'] ?? 0) === 16384
        && ($gemCalls[1]['payload']['generationConfig']['maxOutputTokens'] ?? 0) === 32768,
        'Gemini finishReason=MAX_TOKENS (token thinking habis) → retry otomatis sekali (16384→32768) dan berhasil');

    // ---------- 5. Fallback template kronologi ikut ringkas (tanpa AI) ----------
    AiHelper::setHttpClient(null);
    SettingsModel::updateSettings(['ai_config_json' => null, 'gemini_api_key' => '']);
    $rFallback = AiHelper::draftKronologi('perahu terbalik', 'Kecelakaan Kapal Kamaru', 'Perairan Kamaru', '2026-12-29 15:00:00', [
        'jenisKejadian' => 'Kecelakaan Kapal',
        'korbanInfo' => 'Fadil (20 thn), La Bo (35 thn)',
    ]);
    $fb = (string)($rFallback['text'] ?? '');
    $kata = preg_split('/\s+/u', trim($fb)) ?: [];
    assertGaya(($rFallback['provider'] ?? '') === 'fallback' && str_contains($fb, 'Perairan Kamaru') && str_contains($fb, 'Kecelakaan Kapal') && str_contains($fb, 'Fadil') && str_contains($fb, 'KPP Kendari') && count($kata) <= 90,
        'Fallback template kronologi (tanpa API key) ringkas: memuat jenis, lokasi, korban, pelaporan; ≤ 90 kata (' . count($kata) . ' kata)');

    // ---------- 6. Kontrak UI/JS: konteks form mengirim data korban lengkap ke kedua endpoint ----------
    $formJs = (string)file_get_contents(ROOT_DIR . '/assets/js/pages/operasi_form.js');
    $ctrl = (string)file_get_contents(ROOT_DIR . '/api/controllers/AiApiController.php');
    assertGaya(str_contains($formJs, 'function getAiKronologiFormContext()') && str_contains($formJs, "querySelectorAll('.korban-row')")
        && str_contains($formJs, 'const korbanDetail = [];') && str_contains($formJs, 'jumlahPob') && str_contains($formJs, 'jenisKejadian')
        && str_contains($formJs, "select[name*=\"[status_korban]\"]") && str_contains($formJs, "input[name*=\"[alamat]\"]"),
        'JS form Laporan Awal mengumpulkan jenis kejadian, jumlah POB, dan data korban lengkap (nama/umur/JK/status/alamat)');
    assertGaya(substr_count($formJs, 'getAiKronologiFormContext()') >= 3 && str_contains($formJs, "mode: 'refine_raw',\n        ...getAiKronologiFormContext()"),
        'JS mengirim konteks form ke quick draft maupun modal Asisten AI Kronologi (refine_raw)');
    assertGaya(str_contains($ctrl, 'private static function konteksKronologiDariInput') && substr_count($ctrl, 'self::konteksKronologiDariInput($input)') >= 2
        && str_contains($ctrl, "'korbanDetail' => \$konteks['korbanDetail']") && str_contains($ctrl, "'jenisKejadian' => \$konteks['jenisKejadian']"),
        'Controller meneruskan korbanDetail/jenisKejadian/jumlahPob ke AiHelper untuk refine & draft kronologi');
} finally {
    AiHelper::setHttpClient(null);
    SettingsModel::updateSettings([
        'gemini_api_key' => $origRow['gemini_api_key'] ?? '',
        'ai_config_json' => $origRow['ai_config_json'] ?? null,
    ]);
}

echo "\n--- HASIL TEST GAYA AI KRONOLOGI ---\n";
echo "Lulus (PASS): {$passed}\n";
echo "Gagal (FAIL): {$failed}\n";
exit($failed === 0 ? 0 : 1);
