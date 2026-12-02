<?php
/**
 * QR-SAR - Application Bootstrap & Settings
 * Quick Report SAR System - Basarnas KPP Kendari
 */

declare(strict_types=1);

// 1. Global .env Loader (Sets getenv, $_ENV, and $_SERVER)
$envPath = dirname(__DIR__) . '/.env';
if (file_exists($envPath) && is_readable($envPath)) {
    $envLines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($envLines !== false) {
        foreach ($envLines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) continue;
            [$key, $val] = explode('=', $trimmed, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            // Variabel environment proses (getenv) menang atas .env, juga di web server yang tidak mengisi $_SERVER dari env
            if (getenv($key) === false && !array_key_exists($key, $_SERVER) && !array_key_exists($key, $_ENV)) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
}

// 2. Application Environment & Error Suppression Mode
$appEnv = getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'production');
define('APP_ENV', $appEnv);
$appDebug = filter_var(getenv('APP_DEBUG') ?: ($_ENV['APP_DEBUG'] ?? false), FILTER_VALIDATE_BOOLEAN);
define('APP_DEBUG', $appDebug);

if ($appDebug) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

// 2b. Global Centralized Exception & Fatal Error Handler
if (!function_exists('qr_sar_exception_handler')) {
    function qr_sar_exception_handler(Throwable $e): void {
        error_log("[QR-SAR EXCEPTION 500] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());

        try {
            if (class_exists('LogService')) {
                LogService::logException($e, 'UNCAUGHT_EXCEPTION_500');
            }
            if (class_exists('AuditHelper')) {
                AuditHelper::log('SYSTEM_ERROR_500', substr($e->getMessage(), 0, 200), 'EXCEPTION', basename($e->getFile()) . ':' . $e->getLine());
            }
        } catch (Throwable) {
            // Ignore audit log failure if database connection itself is broken
        }

        if (php_sapi_name() === 'cli') {
            fwrite(STDERR, "[QR-SAR CLI ERROR] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n");
            exit(1);
        }

        if (!headers_sent()) {
            http_response_code(500);
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isApi = str_contains($uri, '/api/') || str_starts_with($uri, '/api') || str_contains($accept, 'application/json');

        if ($isApi) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'error' => 'INTERNAL_SERVER_ERROR',
                'message' => (defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'Terjadi kendala pada pangkalan data atau sistem internal QR-SAR.'
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $err500View = dirname(__DIR__) . '/views/errors/500.php';
        if (file_exists($err500View)) {
            $exception = $e;
            include $err500View;
        } else {
            echo "<!DOCTYPE html><html><body style='font-family:sans-serif;padding:2rem;background:#0f172a;color:#fff;'><h1>HTTP 500 - Gangguan Sistem Internal</h1><p>" . htmlspecialchars($e->getMessage()) . "</p></body></html>";
        }
        exit;
    }
    set_exception_handler('qr_sar_exception_handler');
}

// 3. Baseline HTTP Security Headers
if (php_sapi_name() !== 'cli' && !headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// 4. Session Setup
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    // Selaraskan umur GC berkas sesi dengan batas mutlak 12 jam (AuthHelper::SESSION_MAX_AGE)
    // agar sesi tidak gugur lebih awal di batas default PHP 24 menit (1440 detik).
    ini_set('session.gc_maxlifetime', '43200');

    // Pisahkan direktori sesi ke storage/sessions hanya jika benar-benar writable (fail-safe Docker/CasaOS)
    $sessionDir = dirname(__DIR__) . '/storage/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0770, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        ini_set('session.save_path', $sessionDir);
        ini_set('session.gc_probability', '1');
    }
    
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    session_set_cookie_params([
        'lifetime' => 86400 * 7,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Timezone standard Basarnas Kendari (WITA / UTC+8)
date_default_timezone_set('Asia/Makassar');

// App Constants
define('APP_NAME', 'QR SAR');
define('APP_TITLE', 'Sistem Pelaporan Operasi SAR & Berita Radio SAR');
define('APP_VERSION', '2.5.0');
define('DEFAULT_SATKER_KODE', 'SAR-304');
define('DEFAULT_SATKER_NAMA', 'Kantor Pencarian dan Pertolongan Kelas A Kendari');

// Cryptographic Key for HMAC & Signatures (Instance-specific)
/**
 * APP_KEY dari env. Bila kosong, kunci acak dibuat sekali di $keyFile (izin 0600) lalu dipakai ulang;
 * tidak pernah jatuh ke kunci yang bisa ditebak. Gagal keras bila kunci tidak bisa disimpan.
 */
function qrsar_resolve_app_key(string $envKey, string $keyFile): string {
    if (trim($envKey) !== '') {
        return trim($envKey);
    }
    $h = @fopen($keyFile, 'x');
    if ($h !== false) {
        fwrite($h, bin2hex(random_bytes(32)));
        fclose($h);
        @chmod($keyFile, 0600);
    }
    $saved = is_file($keyFile) ? trim((string)file_get_contents($keyFile)) : '';
    if ($saved === '') {
        throw new RuntimeException('APP_KEY kosong dan berkas kunci ' . $keyFile . ' tidak dapat dibuat. Isi APP_KEY di .env.');
    }
    return $saved;
}
define('APP_KEY', qrsar_resolve_app_key((string)(getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '')), dirname(__DIR__) . '/storage/app.key'));

/**
 * Mendeteksi prefix subfolder aplikasi (mis. '/QR-SAR' di Laragon, '' di docroot / php -S).
 * Tidak memakai dirname(SCRIPT_NAME) langsung di cli-server karena PHP built-in server mengisi
 * SCRIPT_NAME dengan URI permintaan (mis. '/uploads/logo.png' -> '/uploads').
 */
function qrsar_detect_base_path(array $server, string $projectRoot, string $sapi = PHP_SAPI): string {
    if ($sapi === 'cli') {
        return '';
    }

    $realRoot = rtrim(str_replace('\\', '/', realpath($projectRoot) ?: $projectRoot), '/');
    $realPublic = $realRoot . '/public';

    if ($sapi === 'cli-server') {
        $rawDocRoot = (string)($server['DOCUMENT_ROOT'] ?? '');
        $docRoot = $rawDocRoot !== '' ? rtrim(str_replace('\\', '/', realpath($rawDocRoot) ?: $rawDocRoot), '/') : '';
        if ($docRoot !== '' && str_starts_with($realRoot, $docRoot . '/')) {
            return substr($realRoot, strlen($docRoot));
        }
        return '';
    }

    $scriptName = str_replace('\\', '/', (string)($server['SCRIPT_NAME'] ?? ''));
    $scriptFile = (string)($server['SCRIPT_FILENAME'] ?? '');
    if ($scriptFile !== '' && $scriptName !== '') {
        $realScript = str_replace('\\', '/', realpath($scriptFile) ?: $scriptFile);
        $normScript = '/' . ltrim($scriptName, '/');
        $icase = DIRECTORY_SEPARATOR === '\\';
        foreach ([$realPublic, $realRoot] as $baseDir) {
            if (!str_starts_with($realScript, $baseDir . '/')) {
                continue;
            }
            $rel = substr($realScript, strlen($baseDir));
            $matches = $icase
                ? str_ends_with(strtolower($normScript), strtolower($rel))
                : str_ends_with($normScript, $rel);
            if ($matches) {
                $prefix = substr($normScript, 0, -strlen($rel));
                return ($prefix === '' || $prefix === '/' || $prefix === '.') ? '' : rtrim($prefix, '/');
            }
        }
    }

    $scriptDir = str_replace('\\', '/', dirname($scriptName));
    $scriptDir = preg_replace('#/api$#', '', (string)$scriptDir);
    if ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\') {
        return '';
    }
    return rtrim((string)$scriptDir, '/');
}

/**
 * Memvalidasi HTTP_HOST / SERVER_NAME terhadap format host yang sah dan daftar opsional ALLOWED_HOSTS (koma).
 * Jika ALLOWED_HOSTS diisi dan Host permintaan tidak cocok, jatuh ke entri pertama pada ALLOWED_HOSTS.
 */
function qrsar_resolve_host(array $server, ?string $allowedHostsEnv = null): string {
    $hostPattern = '/^[a-zA-Z0-9.\-]+(:[0-9]{1,5})?$/';
    $rawHost = trim((string)($server['HTTP_HOST'] ?? ($server['SERVER_NAME'] ?? '127.0.0.1:8000')));
    $serverName = trim((string)($server['SERVER_NAME'] ?? ''));

    $allowedRaw = $allowedHostsEnv ?? (string)(getenv('ALLOWED_HOSTS') ?: ($_ENV['ALLOWED_HOSTS'] ?? ''));
    $allowed = array_values(array_filter(
        array_map('trim', explode(',', $allowedRaw)),
        fn(string $h): bool => $h !== '' && (bool)preg_match($hostPattern, $h)
    ));

    if (!empty($allowed)) {
        foreach ($allowed as $entry) {
            if (strcasecmp($rawHost, $entry) === 0) {
                return $entry;
            }
        }
        return $allowed[0];
    }

    if (preg_match($hostPattern, $rawHost)) {
        return $rawHost;
    }
    return preg_match($hostPattern, $serverName) ? $serverName : '127.0.0.1:8000';
}

// Base URL detection with Host Header sanitization & optional APP_URL override
$appUrlEnv = getenv('APP_URL') ?: (getenv('BASE_URL') ?: null);
if ($appUrlEnv) {
    $baseUrl = rtrim($appUrlEnv, '/');
} else {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
                (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
                ? 'https://' : 'http://';

    $host = qrsar_resolve_host($_SERVER);

    $scriptDir = qrsar_detect_base_path($_SERVER, dirname(__DIR__));
    $baseUrl = rtrim($protocol . $host . ($scriptDir ? '/' . ltrim($scriptDir, '/') : ''), '/');
}
define('BASE_URL', $baseUrl);

// 5. Server-Side Session Inactivity Timeout (Idle Timeout: 2 jam / 7200 detik)
$idleTimeout = 7200;
if (!empty($_SESSION['user_id'])) {
    $now = time();
    $lastActivity = (int)($_SESSION['last_activity'] ?? $now);
    if ($now - $lastActivity > $idleTimeout) {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        session_destroy();
        session_start();
        $idleNotice = 'Demi keamanan, sesi Anda berakhir otomatis karena tidak ada aktivitas selama 2 jam. Silakan masuk kembali untuk melanjutkan.';
        $_SESSION['flash'] = [
            'type' => 'info',
            'message' => $idleNotice
        ];
        $_SESSION['flash_messages']['info'] = $idleNotice;
        $_SESSION['login_idle_timeout'] = true;

        $reqUri = $_SERVER['REQUEST_URI'] ?? '';
        if (php_sapi_name() !== 'cli') {
            if (str_contains($reqUri, '/api/')) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'success' => false,
                    'session_expired' => true,
                    'error' => $idleNotice
                ]);
                exit;
            }
            header("Location: " . BASE_URL . "/login.php?timeout=1");
            exit;
        }
    } else {
        $_SESSION['last_activity'] = $now;
    }
}

define('ROOT_DIR', dirname(__DIR__));
define('CONFIG_DIR', ROOT_DIR . '/config');
define('MODELS_DIR', ROOT_DIR . '/models');
define('SERVICES_DIR', ROOT_DIR . '/services');
define('CONTROLLERS_DIR', ROOT_DIR . '/controllers');
define('HELPERS_DIR', ROOT_DIR . '/helpers');
define('VIEWS_DIR', ROOT_DIR . '/views');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');
define('STORAGE_DIR', ROOT_DIR . '/storage');
define('ASSETS_DIR', ROOT_DIR . '/assets');
define('PUBLIC_DIR', ROOT_DIR . '/public');
define('API_CONTROLLERS_DIR', ROOT_DIR . '/api/controllers');

// Autoload Models, Services, Controllers, Helpers & API Controllers
require_once CONFIG_DIR . '/database.php';

spl_autoload_register(function ($class) {
    $modelFile = MODELS_DIR . '/' . $class . '.php';
    if (file_exists($modelFile)) {
        require_once $modelFile;
        return;
    }
    $serviceFile = SERVICES_DIR . '/' . $class . '.php';
    if (file_exists($serviceFile)) {
        require_once $serviceFile;
        return;
    }
    $ctrlFile = CONTROLLERS_DIR . '/' . $class . '.php';
    if (file_exists($ctrlFile)) {
        require_once $ctrlFile;
        return;
    }
    $helperFile = HELPERS_DIR . '/' . $class . '.php';
    if (file_exists($helperFile)) {
        require_once $helperFile;
        return;
    }
    $apiCtrlFile = API_CONTROLLERS_DIR . '/' . $class . '.php';
    if (file_exists($apiCtrlFile)) {
        require_once $apiCtrlFile;
        return;
    }
});

require_once HELPERS_DIR . '/ViewHelper.php';

// Flash messages helpers
function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    $_SESSION['flash_messages'][$type] = $message;
}

function getFlash(?string $type = null) {
    if ($type !== null) {
        $msg = $_SESSION['flash_messages'][$type] ?? null;
        unset($_SESSION['flash_messages'][$type]);
        if (isset($_SESSION['flash']) && ($_SESSION['flash']['type'] ?? '') === $type) {
            unset($_SESSION['flash']);
        }
        return $msg;
    }
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        unset($_SESSION['flash_messages']);
        return $flash;
    }
    return null;
}

// CSRF Global Helpers
function csrfToken(): string {
    return AuthHelper::csrfToken();
}

function csrfInput(): string {
    $token = csrfToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

function validateCsrf(?string $token = null): bool {
    $t = $token ?? ($_POST['csrf_token'] ?? '');
    return AuthHelper::validateCsrf((string)$t);
}

// Global sanitization helper
function e(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Safe JSON encoder for inline HTML <script> tags
 * Automatically escapes HTML tags, quotes, and ampersands to prevent XSS breakout.
 */
function jsonSafe(mixed $value, int $flags = 0): string {
    $encoded = json_encode(
        $value,
        $flags | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    if ($encoded === false) {
        error_log('[QR-SAR jsonSafe] json_encode failed: ' . json_last_error_msg());
        return 'null';
    }
    return $encoded;
}

/**
 * URL aset statis dengan versi = waktu ubah berkas.
 * Aset dikirim dengan cache "immutable", jadi versi harus berganti setiap kali berkas berubah.
 */
function assetUrl(string $path): string {
    $rel = ltrim($path, '/');
    return BASE_URL . '/' . $rel . '?v=' . (@filemtime(ROOT_DIR . '/' . $rel) ?: APP_VERSION);
}

// Default initial password fallback for administrative reset routines
defined('DEFAULT_RESET_PASSWORD') || define('DEFAULT_RESET_PASSWORD', getenv('DEFAULT_RESET_PASSWORD') ?: 'Kendari2026#');
defined('ADMIN_RESET_SECRET_WORD_HASH') || define('ADMIN_RESET_SECRET_WORD_HASH', 'c1977a2c4bdbfd4613922203521aa9187e6b36ca141fd78f7f67424816b7ff67');

/**
 * Memastikan URL aset/logo/ikon memakai skema yang aman (http/https, jalur lokal /uploads|assets, atau data:image raster).
 * Mengembalikan $fallback bila mengandung skema berbahaya (javascript:, data:text/html, data:image/svg+xml, dll.).
 */
function qrsar_sanitize_asset_url(?string $rawUrl, string $fallback = ''): string {
    $url = trim((string)($rawUrl ?? ''));
    if ($url === '' || preg_match('/[\x00-\x1F\x7F"\'<>]/', $url) || str_contains($url, '..') || str_contains($url, '\\')) {
        return $fallback;
    }
    if (preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$#i', $url)) {
        return $url;
    }
    if (preg_match('#^/?(?:uploads|assets)/[A-Za-z0-9_.\-/]+(\?[A-Za-z0-9_=&.\-]+)?$#', $url)) {
        return $url;
    }
    if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
        $parsed = parse_url($url);
        $scheme = strtolower((string)($parsed['scheme'] ?? ''));
        if (in_array($scheme, ['http', 'https'], true) && !empty($parsed['host']) && empty($parsed['user']) && empty($parsed['pass'])) {
            return $url;
        }
    }
    return $fallback;
}

/**
 * Global App Logo Helper (Resolves from AppSettings.logo_url)
 * Normalized to current domain/origin to prevent CORS & broken links
 */
function getAppLogoUrl(): string {
    static $cachedUrl = null;
    if ($cachedUrl !== null) {
        return $cachedUrl;
    }

    try {
        $settings = SettingsModel::getSettings();
        $rawLogo = qrsar_sanitize_asset_url((string)($settings['logo_url'] ?? ''), '');

        if (!empty($rawLogo)) {
            if (str_starts_with($rawLogo, 'data:image/')) {
                $cachedUrl = $rawLogo;
                return $cachedUrl;
            }
            if (str_starts_with($rawLogo, '/uploads/') || str_starts_with($rawLogo, 'uploads/')) {
                $cachedUrl = BASE_URL . '/' . ltrim($rawLogo, '/');
                return $cachedUrl;
            }
            if (strpos($rawLogo, '/uploads/') !== false) {
                $rel = strstr($rawLogo, '/uploads/');
                $cachedUrl = BASE_URL . $rel;
                return $cachedUrl;
            }
            $cachedUrl = $rawLogo;
            return $cachedUrl;
        }
    } catch (Throwable $e) {
        // Fallback
    }

    $cachedUrl = BASE_URL . '/assets/images/logo_basarnas.svg';
    return $cachedUrl;
}

/**
 * Returns Base64 Data URI of current App Logo
 * Perfect for embedding in HTML, Favicons, and HTML5 Canvas (Zero CORS issues)
 */
function getAppLogoDataUri(): string {
    static $cachedDataUri = null;
    if ($cachedDataUri === null) {
        $cachedDataUri = qrsar_logo_data_uri('logo_url', ROOT_DIR . '/assets/images/logo_basarnas.svg');
    }
    return $cachedDataUri;
}

/**
 * Logo kedua kop dokumen (kanan, mis. SAR Nasional) dari AppSettings.logo_url_2; kosong = logo bawaan SAR Nasional.
 */
function getAppLogo2DataUri(): string {
    static $cachedDataUri = null;
    if ($cachedDataUri === null) {
        $cachedDataUri = qrsar_logo_data_uri('logo_url_2', ROOT_DIR . '/assets/images/logo_sar_nasional.jpg');
    }
    return $cachedDataUri;
}

/**
 * Logo ketiga (ANOA Rescue / Dokumentasi Operasi SAR) dari AppSettings.logo_url_3; kosong = logo bawaan ANOA Rescue.
 */
function getAppLogo3DataUri(): string {
    static $cachedDataUri = null;
    if ($cachedDataUri === null) {
        $cachedDataUri = qrsar_logo_data_uri('logo_url_3', ROOT_DIR . '/assets/images/logo_anoa_rescue.png');
    }
    return $cachedDataUri;
}

/**
 * Data URI logo dari kolom pengaturan $settingKey (data URI atau berkas di uploads/), atau $defaultPath bila kosong/tidak ada.
 */
function qrsar_logo_data_uri(string $settingKey, string $defaultPath): string {
    $mimeOf = fn(string $path): string => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => 'image/png'
    };
    try {
        $rawLogo = qrsar_sanitize_asset_url((string)(SettingsModel::getSettings()[$settingKey] ?? ''), '');
        if (str_starts_with($rawLogo, 'data:image/')) {
            return $rawLogo;
        }
        if ($rawLogo !== '' && (strpos($rawLogo, '/uploads/') !== false || str_starts_with($rawLogo, 'uploads/'))) {
            $filePath = UPLOADS_DIR . '/' . basename(parse_url($rawLogo, PHP_URL_PATH) ?? $rawLogo);
            $data = is_file($filePath) ? file_get_contents($filePath) : false;
            if ($data !== false) {
                return 'data:' . $mimeOf($filePath) . ';base64,' . base64_encode($data);
            }
        }
    } catch (Throwable $e) {
        // Fallback ke logo bawaan
    }
    $data = is_file($defaultPath) ? file_get_contents($defaultPath) : false;
    return $data !== false ? 'data:' . $mimeOf($defaultPath) . ';base64,' . base64_encode($data) : '';
}
