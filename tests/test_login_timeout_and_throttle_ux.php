<?php
/**
 * Test Suite: Validasi Idle Timeout 2 Jam (Fokus Username & Banner Sopan)
 * dan Login Throttle Lockout (Countdown Realtime, HTTP 429, Blokir Submit, Isolasi Posko).
 */

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Akses Ditolak: Skrip pengujian hanya dapat dijalankan melalui CLI.' . PHP_EOL);
}

require_once __DIR__ . '/bootstrap.php';

echo "=== TEST LOGIN IDLE TIMEOUT & REALTIME THROTTLE LOCKOUT ===\n\n";

$passed = 0;
$total = 0;

function assertLoginUx(bool $cond, string $label, string $detail = ''): void {
    global $passed, $total;
    $total++;
    if ($cond) {
        $passed++;
        echo " [PASS] {$label}\n";
    } else {
        echo " [FAIL] {$label}" . ($detail !== '' ? " ({$detail})" : '') . "\n";
    }
}

$db = getDB();
$origIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$testIp = '127.0.0.77';
$_SERVER['REMOTE_ADDR'] = $testIp;
$createdUserIds = [];

try {
    $suffix = bin2hex(random_bytes(3));
    $testUser = 'ux_usr_' . $suffix;
    $testAdmin = 'ux_adm_' . $suffix;
    $userPass = 'SandiUxOperator2026!';
    $adminPass = 'SandiUxAdmin2026#';

    $resU = UserModel::create([
        'username' => $testUser,
        'password' => $userPass,
        'nama' => 'Operator Uji UX',
        'role' => 'USER',
        'is_active' => 1,
    ]);
    if (!empty($resU['id'])) $createdUserIds[] = (string)$resU['id'];

    $resA = UserModel::create([
        'username' => $testAdmin,
        'password' => $adminPass,
        'nama' => 'Admin Uji UX',
        'role' => 'ADMIN',
        'is_active' => 1,
    ]);
    if (!empty($resA['id'])) $createdUserIds[] = (string)$resA['id'];

    // -------------------------------------------------------------------------
    // 1. Structured Throttle State & Immediate Lockout on 5th Failed Login
    // -------------------------------------------------------------------------
    echo "--- 1. Structured Throttle State & Lockout Langsung pada Gagal ke-5 ---\n";
    AuthHelper::resetLoginThrottle();
    $_SESSION = [];

    assertLoginUx(
        method_exists('AuthHelper', 'getLoginThrottleState') && method_exists('AuthHelper', 'getLoginPageThrottleState'),
        'AuthHelper menyediakan metode getLoginThrottleState() dan getLoginPageThrottleState()'
    );

    if (method_exists('AuthHelper', 'getLoginThrottleState')) {
        $initState = AuthHelper::getLoginThrottleState($testUser);
        assertLoginUx(
            ($initState['locked'] ?? true) === false
            && (int)($initState['retry_after'] ?? -1) === 0
            && ($initState['scope'] ?? '') === 'none',
            'Kondisi awal tidak terkunci (locked=false, retry_after=0, scope=none)'
        );

        // 4 gagal pertama belum mengunci
        for ($i = 1; $i <= 4; $i++) {
            $fail = AuthHelper::login($testUser, 'SalahPassword_' . $i);
            assertLoginUx(
                ($fail['success'] ?? true) === false && empty($fail['locked']),
                "Gagal login ke-{$i} belum mengunci akun"
            );
        }

        // Gagal ke-5 HARUS langsung mengembalikan status terkunci + retry_after
        $fail5 = AuthHelper::login($testUser, 'SalahPassword_5');
        assertLoginUx(
            ($fail5['success'] ?? true) === false
            && ($fail5['locked'] ?? false) === true
            && (int)($fail5['retry_after'] ?? 0) >= 295
            && (int)($fail5['retry_after'] ?? 0) <= 300
            && ($fail5['lock_scope'] ?? '') === 'account'
            && strcasecmp((string)($fail5['locked_username'] ?? ''), $testUser) === 0,
            'Gagal login ke-5 langsung mengembalikan locked=true, retry_after (295..300), scope=account',
            json_encode($fail5)
        );

        // Percobaan ke-6 bahkan dengan password BENAR tetap ditolak selama terkunci
        $blockedValid = AuthHelper::login($testUser, $userPass);
        assertLoginUx(
            ($blockedValid['success'] ?? true) === false
            && ($blockedValid['locked'] ?? false) === true
            && (int)($blockedValid['retry_after'] ?? 0) > 0,
            'Percobaan saat terkunci tetap ditolak di server walau kata sandi benar'
        );

        // Isolasi Posko: akun lain di IP yang sama tidak ikut terkunci
        $adminState = AuthHelper::getLoginThrottleState($testAdmin);
        assertLoginUx(
            ($adminState['locked'] ?? true) === false,
            'Isolasi per (IP, username) terjaga: akun lain di IP sama tidak ikut terkunci'
        );

        // Reload persistence: getLoginPageThrottleState mengembalikan kunci akun saat hint username ada,
        // tetapi TIDAK memblokir IP global bila total gagal IP masih < 15
        $pageHintLocked = AuthHelper::getLoginPageThrottleState($testUser);
        $pageNoHint = AuthHelper::getLoginPageThrottleState('');
        assertLoginUx(
            ($pageHintLocked['locked'] ?? false) === true
            && ($pageHintLocked['scope'] ?? '') === 'account'
            && strcasecmp((string)($pageHintLocked['username'] ?? ''), $testUser) === 0
            && (int)($pageHintLocked['retry_after'] ?? 0) > 0,
            'getLoginPageThrottleState($testUser) memulihkan status kunci akun saat reload'
        );
        assertLoginUx(
            ($pageNoHint['locked'] ?? true) === false,
            'getLoginPageThrottleState("") tidak salah menganggap 5 gagal 1 akun sebagai blokir global IP'
        );

        // Admin gagal 5x: tetap menampilkan admin_reset_required SELAIN status locked,
        // dan executeAdminSecretReset membuka kunci lockout Admin tersebut
        AuthHelper::resetLoginThrottle();
        $_SESSION = [];
        for ($i = 1; $i <= 4; $i++) {
            AuthHelper::login($testAdmin, 'AdminSalah_' . $i);
        }
        $adminFail5 = AuthHelper::login($testAdmin, 'AdminSalah_5');
        assertLoginUx(
            ($adminFail5['locked'] ?? false) === true
            && ($adminFail5['admin_reset_required'] ?? false) === true
            && (int)($adminFail5['retry_after'] ?? 0) > 0,
            'Admin gagal ke-5 mengembalikan locked=true sekaligus admin_reset_required=true',
            json_encode($adminFail5)
        );

        $secretPlain = implode('', ['irf', 'and', 'ydk']);
        $resetOk = AuthHelper::executeAdminSecretReset($secretPlain);
        $adminAfterReset = AuthHelper::getLoginThrottleState($testAdmin);
        assertLoginUx(
            ($resetOk['success'] ?? false) === true && ($adminAfterReset['locked'] ?? true) === false,
            'Verifikasi kata rahasia Admin berhasil mereset kata sandi dan membuka kunci throttle'
        );

        // Global IP flood (>= 15 gagal lintas username) memicu scope='ip'
        AuthHelper::resetLoginThrottle();
        for ($i = 1; $i <= 15; $i++) {
            AuthHelper::recordFailedLogin("flood_user_{$i}");
        }
        $floodState = AuthHelper::getLoginThrottleState('akun_baru_lain');
        $floodPageState = AuthHelper::getLoginPageThrottleState('');
        assertLoginUx(
            ($floodState['locked'] ?? false) === true
            && ($floodState['scope'] ?? '') === 'ip'
            && ($floodPageState['locked'] ?? false) === true
            && ($floodPageState['scope'] ?? '') === 'ip',
            'Banjir >= 15 percobaan gagal dari 1 IP memicu lockout global scope=ip'
        );
    }

    // -------------------------------------------------------------------------
    // 2. Idle Timeout 2 Jam di config/app.php (Pesan Sopan + Flash info)
    // -------------------------------------------------------------------------
    echo "\n--- 2. Idle Timeout 2 Jam: Flash Informatif & Bahasa Sopan ---\n";
    $appConfigSrc = (string)file_get_contents(ROOT_DIR . '/config/app.php');
    assertLoginUx(
        str_contains($appConfigSrc, "'type' => 'info'")
        && str_contains($appConfigSrc, "\$_SESSION['flash_messages']['info']")
        && str_contains($appConfigSrc, '/login.php?timeout=1'),
        'config/app.php mengirim flash bertipe info (bukan error keras) dan redirect /login.php?timeout=1 saat idle 2 jam'
    );
    assertLoginUx(
        str_contains($appConfigSrc, 'Silakan masuk kembali untuk melanjutkan.'),
        'config/app.php menggunakan redaksi peringatan idle 2 jam yang sopan dan ramah'
    );

    // -------------------------------------------------------------------------
    // 3. AuthController: HTTP 429, Retry-After & State Throttle ke View
    // -------------------------------------------------------------------------
    echo "\n--- 3. AuthController: HTTP 429, Retry-After & State View ---\n";
    $authCtrlSrc = (string)file_get_contents(ROOT_DIR . '/controllers/AuthController.php');
    assertLoginUx(
        str_contains($authCtrlSrc, 'Retry-After:')
        && str_contains($authCtrlSrc, '429')
        && str_contains($authCtrlSrc, "'retry_after'")
        && str_contains($authCtrlSrc, "'lock_scope'")
        && str_contains($authCtrlSrc, "'throttleState'"),
        'AuthController mengembalikan HTTP 429 + Retry-After + metadata lockout JSON dan meneruskan throttleState ke view'
    );

    // -------------------------------------------------------------------------
    // 4. views/auth/login.php: Fokus Username, Banner Sopan & Countdown Realtime
    // -------------------------------------------------------------------------
    echo "\n--- 4. views/auth/login.php: Fokus, Banner Sopan & Lockout Realtime ---\n";
    $loginViewSrc = (string)file_get_contents(ROOT_DIR . '/views/auth/login.php');
    assertLoginUx(
        !str_contains($loginViewSrc, '$loginErrorShake = !empty($loginErrorShake) || !empty($error);'),
        'views/auth/login.php tidak lagi memaksa $loginErrorShake=true untuk setiap flash error (timeout/redirect)'
    );
    assertLoginUx(
        str_contains($loginViewSrc, 'id="loginNoticeBanner"')
        && str_contains($loginViewSrc, 'id="loginLockoutBanner"')
        && str_contains($loginViewSrc, 'id="btnLockCountdown"')
        && str_contains($loginViewSrc, 'btn-state-locked'),
        'views/auth/login.php menyediakan banner notice sopan, banner lockout, dan tombol state locked dengan countdown'
    );
    assertLoginUx(
        str_contains($loginViewSrc, 'startLoginLockoutCountdown')
        && str_contains($loginViewSrc, 'isCurrentlyLockedForInput')
        && !str_contains($loginViewSrc, 'updateLiveClock')
        && !str_contains($loginViewSrc, 'liveClockWita'),
        'views/auth/login.php memiliki engine countdown realtime & blokir submit tanpa melanggar aturan dead clock timer'
    );
    assertLoginUx(
        !str_contains($loginViewSrc, DEFAULT_RESET_PASSWORD)
        && stripos($loginViewSrc, implode('', ['irf', 'and', 'ydk'])) === false,
        'views/auth/login.php tetap aman bebas bocoran sandi default maupun kata rahasia'
    );
} finally {
    AuthHelper::resetLoginThrottle();
    $_SERVER['REMOTE_ADDR'] = $origIp;
    foreach ($createdUserIds as $cid) {
        $db->prepare("DELETE FROM `Users` WHERE id = :id")->execute([':id' => $cid]);
    }
    $_SESSION = [];
}

echo "\nTotal: {$total}, Lolos: {$passed}\n";
exit($passed === $total ? 0 : 1);
