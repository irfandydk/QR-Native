<?php
/**
 * Test Suite: Persistensi Gaya Garis (dashArray: solid vs dashed) pada GisSearchPattern (E-SAR).
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses Ditolak: hanya CLI.' . PHP_EOL);
}

require_once __DIR__ . '/bootstrap.php';

$passed = 0;
$total = 0;

function assertDash(bool $cond, string $msg): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo " [PASS] {$msg}\n";
    } else {
        echo " [FAIL] {$msg}\n";
    }
}

echo "=== TEST PERSISTENSI DASHARRAY POLA PENCARIAN (E-SAR) ===\n\n";

$db = getDB();
$patId = 'pattern-test-esar-' . bin2hex(random_bytes(4));

$findPattern = static function (string $id): ?array {
    foreach (GisModel::getSearchPatterns(null, true) as $row) {
        if ((string)($row['id'] ?? '') === $id) {
            return $row;
        }
    }
    return null;
};

try {
    // 1. Pastikan kolom dashArray ada & dipulihkan oleh ensureSchemaUpdated(true)
    GisModel::ensureSchemaUpdated(true);
    $cols = $db->query("SHOW COLUMNS FROM `GisSearchPattern` LIKE 'dashArray'")->fetchAll(PDO::FETCH_ASSOC);
    assertDash(!empty($cols), 'Kolom GisSearchPattern.dashArray tersedia di skema DB');

    // 2. Simpan pola E-SAR awal dalam mode putus-putus ('6, 6')
    $baseData = [
        'id' => $patId,
        'id_operasi' => null,
        'name' => 'E-SAR Uji Solid',
        'polygonId' => '',
        'polygonName' => '',
        'patternType' => 'e_sar',
        'trackSpacingNm' => 0.1,
        'legsCount' => 4,
        'poskoId' => '',
        'poskoName' => '',
        'color' => '#0284c7',
        'opacity' => 0.9,
        'strokeWeight' => 3,
        'dashArray' => '6, 6',
        'totalDistanceNm' => 1.5,
        'waypoints' => [
            ['lat' => -4.0, 'lng' => 122.5, 'label' => 'P1'],
            ['lat' => -4.01, 'lng' => 122.51, 'label' => 'P2'],
        ],
    ];
    GisModel::saveSearchPattern($baseData);
    $saved1 = $findPattern($patId);
    assertDash($saved1 !== null && ($saved1['dashArray'] ?? null) === '6, 6', 'Pola E-SAR tersimpan dengan dashArray = "6, 6"');

    // 3. Edit pola menjadi garis SOLID (dashArray = '') lalu muat ulang dari DB
    $solidData = $baseData;
    $solidData['dashArray'] = '';
    GisModel::saveSearchPattern($solidData);
    $saved2 = $findPattern($patId);
    assertDash($saved2 !== null && array_key_exists('dashArray', $saved2) && $saved2['dashArray'] === '', 'Edit ke garis SOLID (dashArray = "") bertahan di DB setelah dimuat ulang');

    // 4. Update parsial tanpa mengirim field dashArray mempertahankan nilai solid ('')
    $partialData = $baseData;
    unset($partialData['dashArray']);
    $partialData['name'] = 'E-SAR Uji Solid Renamed';
    GisModel::saveSearchPattern($partialData);
    $saved3 = $findPattern($patId);
    assertDash($saved3 !== null && $saved3['dashArray'] === '' && $saved3['name'] === 'E-SAR Uji Solid Renamed', 'Update parsial tanpa dashArray mempertahankan gaya solid yang sudah disimpan');

    // 5. Ubah kembali ke putus-putus ('6, 6')
    $dashedAgain = $baseData;
    $dashedAgain['dashArray'] = '6, 6';
    GisModel::saveSearchPattern($dashedAgain);
    $saved4 = $findPattern($patId);
    assertDash($saved4 !== null && $saved4['dashArray'] === '6, 6', 'Edit kembali ke garis putus-putus tersimpan sebagai "6, 6"');

    // 6. Nilai dashArray tidak sah / injeksi disanitasi aman menjadi '6, 6' (dan 'none'/'solid' jadi '')
    $noneData = $baseData;
    $noneData['dashArray'] = 'solid';
    GisModel::saveSearchPattern($noneData);
    $saved5 = $findPattern($patId);
    assertDash(($saved5['dashArray'] ?? null) === '', 'Nilai literal "solid" dinormalkan menjadi ""');

    $evilData = $baseData;
    $evilData['dashArray'] = '6, 6; DROP TABLE GisPoint;--';
    GisModel::saveSearchPattern($evilData);
    $saved6 = $findPattern($patId);
    assertDash(($saved6['dashArray'] ?? null) === '6, 6', 'Payload dashArray tidak valid disanitasi aman ke "6, 6"');
} finally {
    GisModel::deleteSearchPattern($patId);
}

echo "\nRingkasan: {$passed}/{$total} lulus.\n";
exit($passed === $total ? 0 : 1);
