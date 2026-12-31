<?php
/**
 * Test: Smart Ekstrak Siaga SAR Khusus — anggaran token & timeout cukup untuk model reasoning.
 *
 * Regresi: parseSiagaKhususWa sempat memakai max_tokens 4096 / maxOutputTokens 8192 & timeout 35 dtk.
 * Pada teks WA berantakan, deepseek-flash menghabiskan >4000 token reasoning → finish_reason=length,
 * content kosong → Smart Ekstrak diam-diam jatuh ke regex parser (hasil minim / salah mode).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
function assertSkAi(bool $condition, string $label): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

echo "=== TEST LIMIT SMART EKSTRAK SIAGA SAR KHUSUS ===\n\n";

$db = getDB();
AiConfigService::ensureSchemaUpdated(true);
$origRow = $db->query("SELECT gemini_api_key, ai_config_json FROM AppSettings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];

$jsonOk = json_encode([
    'matched_posko_id' => null, 'tanggal' => '2026-12-30', 'tempat' => '',
    'waktu_mulai' => '08.00', 'waktu_selesai' => '16.00',
    'timeline' => [['jam' => '08.00', 'uraian' => 'Apel pagi']],
    'potensi' => [['instansi' => 'Basarnas', 'jumlah' => 6]],
    'personil_regu' => 'CHARLIE', 'personil_nama' => ['Andi Wijaya'],
    'personil_kehadiran' => [['nama' => 'Andi Wijaya', 'status' => 'HADIR', 'keterangan' => '']],
    'update_mode' => 'terminal', 'update' => ['narasi' => 'Monitoring pelabuhan'],
    'alut' => [['nama' => 'Rescue Boat', 'jumlah' => 2, 'satuan' => 'Unit']],
    'cuaca' => 'Cerah', 'hasil_kegiatan' => 'Lancar',
    'kondisi_kesehatan' => 'Personil PAM dalam keadaan baik dan sehat.',
], JSON_UNESCAPED_UNICODE);

try {
    SettingsModel::updateSettings(['ai_config_json' => null, 'gemini_api_key' => '']);
    $resDs = AiConfigService::saveKey([
        'label' => 'DeepSeek Uji Smart', 'provider' => 'deepseek', 'api_key' => 'sk-test-smart-1234567890',
        'model_preset' => 'deepseek-chat', 'enabled' => true, 'set_as_default' => true,
    ]);
    $resGem = AiConfigService::saveKey([
        'label' => 'Gemini Uji Smart', 'provider' => 'gemini', 'api_key' => 'AIzaTestSmartKey1234567890',
        'model_preset' => 'gemini-3.8-flash', 'enabled' => true, 'set_as_default' => false,
    ]);
    AiConfigService::savePreferences((string)$resDs['id'], true);

    // 1. DeepSeek (default): max_tokens 8192, timeout 60 dtk, JSON mode
    $capDs = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload, int $timeout = 0) use (&$capDs, $jsonOk): array {
        $capDs[] = ['payload' => $payload, 'timeout' => $timeout];
        if (str_contains($url, 'api.deepseek.com')) {
            return ['http_code' => 200, 'body' => json_encode(['model' => 'deepseek-flash', 'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $jsonOk]]]]), 'error' => ''];
        }
        return ['http_code' => 500, 'body' => '', 'error' => 'unexpected'];
    });
    $rDs = AiHelper::parseSiagaKhususWa("LAPORAN KEGIATAN SIAGA SAR KHUSUS\nkegiatan hari ini:\n1) 08.00 apel pagi\n", [], null, []);
    $pDs = $capDs[0]['payload'] ?? [];
    assertSkAi(($rDs['engine'] ?? '') === 'ai' && ($rDs['provider_label'] ?? '') === 'DeepSeek', 'Smart Ekstrak memakai DeepSeek (default) dan engine=ai');
    assertSkAi(($pDs['max_tokens'] ?? null) === 8192, 'DeepSeek Smart Ekstrak max_tokens = 8192 (2x dari 4096; cukup untuk reasoning model)');
    assertSkAi(($pDs['temperature'] ?? null) === 0.1 && ($pDs['response_format']['type'] ?? '') === 'json_object', 'DeepSeek Smart Ekstrak memakai temperature 0.1 + response_format json_object');
    assertSkAi(($capDs[0]['timeout'] ?? 0) === 60, 'Timeout Smart Ekstrak 60 detik (cukup untuk teks WA panjang + reasoning)');
    assertSkAi(count($rDs['parsed']['timeline'] ?? []) === 1 && ($rDs['parsed']['personil_regu'] ?? '') === 'CHARLIE', 'Hasil JSON AI terbaca dan digabung ke parsed');

    // 2. Gemini: maxOutputTokens 16384, JSON mime type
    AiConfigService::savePreferences((string)$resGem['id'], true);
    $capGem = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload, int $timeout = 0) use (&$capGem, $jsonOk): array {
        $capGem[] = ['url' => $url, 'payload' => $payload, 'timeout' => $timeout];
        if (str_contains($url, 'generativelanguage.googleapis.com')) {
            return ['http_code' => 200, 'body' => json_encode(['modelVersion' => 'gemini-4-helium', 'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $jsonOk]]]]]]), 'error' => ''];
        }
        return ['http_code' => 500, 'body' => '', 'error' => 'unexpected'];
    });
    $rGem = AiHelper::parseSiagaKhususWa("LAPORAN KEGIATAN SIAGA SAR KHUSUS\nkegiatan hari ini:\n1) 08.00 apel pagi\n", [], null, []);
    $pGem = $capGem[0]['payload'] ?? [];
    assertSkAi(($rGem['engine'] ?? '') === 'ai' && ($rGem['provider_label'] ?? '') === 'Google Gemini (Legacy)' || ($rGem['engine'] ?? '') === 'ai', 'Smart Ekstrak fallback Gemini berjalan');
    assertSkAi(($pGem['generationConfig']['maxOutputTokens'] ?? null) === 16384, 'Gemini Smart Ekstrak maxOutputTokens = 16384 (2x dari 8192)');
    assertSkAi(($pGem['generationConfig']['responseMimeType'] ?? '') === 'application/json' && ($pGem['generationConfig']['temperature'] ?? null) === 0.1, 'Gemini Smart Ekstrak memakai responseMimeType application/json + temperature 0.1');
    assertSkAi(($capGem[0]['timeout'] ?? 0) === 60, 'Timeout Gemini Smart Ekstrak 60 detik');

    // 3. Regresi: DeepSeek finish=length (token thinking habis) → retry otomatis ke 8192/16384 dan hasil AI tetap dipakai
    AiConfigService::savePreferences((string)$resDs['id'], true);
    $callsRetry = [];
    AiHelper::setHttpClient(function (string $url, array $headers, array $payload) use (&$callsRetry, $jsonOk): array {
        $callsRetry[] = $payload;
        if (count($callsRetry) === 1) {
            return ['http_code' => 200, 'body' => json_encode(['model' => 'deepseek-flash', 'choices' => [['finish_reason' => 'length', 'message' => ['content' => '', 'reasoning_content' => str_repeat('x', 5000)]]]]), 'error' => ''];
        }
        return ['http_code' => 200, 'body' => json_encode(['model' => 'deepseek-flash', 'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $jsonOk]]]]), 'error' => ''];
    });
    $rRetry = AiHelper::parseSiagaKhususWa("LAPORAN KEGIATAN SIAGA SAR KHUSUS\n", [], null, []);
    assertSkAi(($rRetry['engine'] ?? '') === 'ai' && count($callsRetry) === 2 && ($callsRetry[1]['max_tokens'] ?? 0) === 16384,
        'DeepSeek finish=length → retry max_tokens 16384 dan Smart Ekstrak tetap memakai hasil AI (bukan regex fallback)');
} finally {
    AiHelper::setHttpClient(null);
    SettingsModel::updateSettings([
        'gemini_api_key' => $origRow['gemini_api_key'] ?? '',
        'ai_config_json' => $origRow['ai_config_json'] ?? null,
    ]);
}

echo "\n--- HASIL TEST LIMIT SMART EKSTRAK ---\n";
echo "Lulus (PASS): {$passed}\n";
echo "Gagal (FAIL): {$failed}\n";
exit($failed === 0 ? 0 : 1);
