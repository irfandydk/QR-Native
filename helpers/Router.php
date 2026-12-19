<?php
/**
 * QR-SAR - Application Router & Dispatcher
 * Quick Report SAR System - Basarnas KPP Kendari
 * Supports both Modern Clean URLs and Legacy Page Controller URLs with Zero Regression
 */

declare(strict_types=1);

class Router {
    /**
     * Map of clean paths to physical controller files
     * @var array<string, string>
     */
    private static array $routes = [
        '/' => 'index.php',
        '' => 'index.php',
        '/index' => 'index.php',
        '/index.php' => 'index.php',
        '/dashboard' => 'index.php',
        '/dashboard.php' => 'index.php',
        '/operasi' => 'operasi.php',
        '/operasi/create' => 'operasi_form.php',
        '/operasi/detail' => 'operasi_detail.php',
        '/renops/create' => 'renops_form.php',
        '/sitrep/create' => 'sitrep_form.php',
        '/bra' => 'bra.php',
        '/bra/create' => 'bra.php',
        '/bra/edit' => 'bra.php',
        '/bra/form' => 'bra.php',
        '/bra/view' => 'bra.php',
        '/dokumentasi' => 'dokumentasi.php',
        '/dokumentasi/create' => 'dokumentasi.php',
        '/dokumentasi/edit' => 'dokumentasi.php',
        '/siaga-khusus' => 'siaga_khusus.php',
        '/siaga_khusus' => 'siaga_khusus.php',
        '/gis' => 'gis.php',
        '/master' => 'master.php',
        '/admin' => 'admin.php',
        '/login' => 'login.php',
        '/logout' => 'logout.php',
        '/profile' => 'profile.php',
        '/settings' => 'settings.php'
    ];

    /**
     * Path permintaan yang tidak boleh dipakai mencari berkas: dot segment, backslash, NUL.
     */
    public static function isUnsafePath(string $path): bool {
        return (bool)preg_match('#(^|/)\.{1,2}(/|$)|[\\\\\x00]#', $path);
    }

    /** Tolak permintaan dengan path tidak aman (400) */
    public static function rejectUnsafePath(string $path): void {
        if (self::isUnsafePath($path)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Permintaan tidak valid.';
            exit;
        }
    }

    /**
     * Dispatches current HTTP request to appropriate controller
     */
    public static function dispatch(?string $uri = null): bool {
        $rawUri = $uri ?? ($_SERVER['REQUEST_URI'] ?? '/');
        $parsedPath = parse_url($rawUri, PHP_URL_PATH);
        $path = urldecode($parsedPath ?: '/');
        self::rejectUnsafePath($path);

        // Normalize base path relative to configured or detected BASE_URL
        if (defined('BASE_URL')) {
            $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?: '';
            if ($basePath !== '' && $basePath !== '/' && str_starts_with($path, $basePath)) {
                $path = substr($path, strlen($basePath));
            }
        }
        $path = '/' . ltrim($path, '/');
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
        }

        // 1. Block access to protected directories & sensitive file extensions
        if (
            preg_match('#^/(database|config|models|controllers|services|helpers|views|storage|tests|cli|scratch)/#i', $path) ||
            preg_match('#\.(sql|sqlite|db|env|log|md|htaccess|sample)$#i', $path)
        ) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Akses Ditolak: Berkas atau direktori sistem dilindungi.';
            exit;
        }

        // Special 301 Redirect for legacy /bra_form.php
        if ($path === '/bra_form.php') {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $targetAction = isset($_GET['id']) ? 'edit' : 'create';
            $targetUrl = BASE_URL . "/bra.php?action={$targetAction}" . ($query ? '&' . $query : '');
            header("Location: {$targetUrl}", true, 301);
            exit;
        }

        // Special 301 Redirect for legacy /settings or /settings.php
        if ($path === '/settings' || $path === '/settings.php') {
            $tab = $_GET['tab'] ?? '';
            if (in_array($tab, ['satker', 'keamanan', 'backup', 'admin', 'user', 'logs'], true)) {
                $targetTab = ($tab === 'keamanan') ? 'admin' : $tab;
                $targetUrl = BASE_URL . "/admin.php?tab=" . urlencode($targetTab);
            } else {
                $targetUrl = BASE_URL . "/master.php?tab=" . urlencode($tab ?: 'alut');
            }
            header("Location: {$targetUrl}", true, 301);
            exit;
        }

        // 2. Static Asset Delivery Fallback (Guarantees CSS/JS/images load even if symlinks fail or on Windows)
        if (
            str_starts_with($path, '/assets/') ||
            str_starts_with($path, '/uploads/') ||
            in_array($path, ['/favicon.ico', '/favicon.png'], true)
        ) {
            $staticTarget = ROOT_DIR . $path;
            if (file_exists($staticTarget) && !is_dir($staticTarget)) {
                return self::serveStaticFile($staticTarget);
            }
        }

        // 3. Handle REST API prefix
        if (str_starts_with($path, '/api')) {
            $apiIndex = ROOT_DIR . '/api/index.php';
            if (file_exists($apiIndex)) {
                require_once $apiIndex;
                return true;
            }
        }

        // 4. Direct route matching (Clean URLs)
        if (isset(self::$routes[$path])) {
            $controller = self::$routes[$path];
            // Special sub-path query handling
            if ($path === '/bra/create') {
                $_GET['action'] = 'create';
            } elseif ($path === '/bra/edit') {
                $_GET['action'] = 'edit';
            } elseif ($path === '/bra/form') {
                $_GET['action'] = isset($_GET['id']) ? 'edit' : 'create';
            } elseif ($path === '/dokumentasi/create') {
                $_GET['action'] = 'create';
            } elseif ($path === '/dokumentasi/edit') {
                $_GET['action'] = 'edit';
            }
            $target = ROOT_DIR . '/' . $controller;
            if (file_exists($target)) {
                require_once $target;
                return true;
            }
        }

        // 4. Exact physical PHP script matching (e.g. /operasi.php)
        $cleanRelPath = ltrim($path, '/');
        $physicalFile = ROOT_DIR . '/' . $cleanRelPath;
        // Hanya skrip dispatcher di root proyek (bukan subfolder, bukan router.php itu sendiri)
        $isRootScript = preg_match('#^[A-Za-z0-9_-]+(\.php)?$#', $cleanRelPath) && !in_array($cleanRelPath, ['router', 'router.php'], true);
        if ($isRootScript && str_ends_with($cleanRelPath, '.php') && file_exists($physicalFile) && !is_dir($physicalFile)) {
            require_once $physicalFile;
            return true;
        }

        // 5. Check if clean path with .php exists (e.g. /operasi -> /operasi.php)
        $phpCandidate = ROOT_DIR . '/' . $cleanRelPath . '.php';
        if ($isRootScript && file_exists($phpCandidate) && !is_dir($phpCandidate)) {
            require_once $phpCandidate;
            return true;
        }

        // 404 Not Found
        http_response_code(404);
        if (file_exists(VIEWS_DIR . '/layout/header.php')) {
            $pageTitle = 'Halaman Tidak Ditemukan - 404';
            require_once VIEWS_DIR . '/layout/header.php';
            echo '<div class="min-h-screen flex items-center justify-center bg-slate-50 dark:bg-slate-950 p-6 text-center">
                <div class="max-w-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-8 shadow-sm">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-orange-500/10 text-orange-600 flex items-center justify-center font-black text-2xl">404</div>
                    <h1 class="text-lg font-bold text-slate-900 dark:text-white mb-2">Halaman Tidak Ditemukan</h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mb-6">Alamat halaman atau berkas yang Anda tuju tidak tersedia atau telah dipindahkan.</p>
                    <a href="' . BASE_URL . '/" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-orange-600 hover:bg-orange-700 text-white font-bold text-xs shadow-md shadow-orange-600/20 transition-all">Kembali ke Dashboard</a>
                </div>
            </div>';
            require_once VIEWS_DIR . '/layout/footer.php';
        } else {
            echo '404 - Halaman Tidak Ditemukan';
        }
        return true;
    }

    /**
     * Generates a clean URL with BASE_URL prefix and optional query parameters
     *
     * @param string $path Relative path or clean route (e.g. 'operasi/detail' or '/bra.php')
     * @param array<string, mixed> $query Optional query parameters
     */
    public static function url(string $path = '', array $query = []): string {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $url = $path;
        } else {
            $cleanPath = ltrim($path, '/');
            $url = $cleanPath !== '' ? "{$baseUrl}/{$cleanPath}" : $baseUrl;
        }

        if (!empty($query)) {
            $queryString = http_build_query($query);
            $url .= (str_contains($url, '?') ? '&' : '?') . $queryString;
        }

        return $url;
    }

    /**
     * Serves static assets securely with appropriate MIME types, caching headers, and ETag/304 support
     */
    public static function serveStaticFile(string $filePath): bool {
        $rootDir = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__);
        $realPath = realpath($filePath);
        $realRoot = realpath($rootDir);
        if (!$realPath || !$realRoot || !str_starts_with($realPath, $realRoot . DIRECTORY_SEPARATOR)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Akses Ditolak';
            exit;
        }

        // Never serve executable php or protected configuration files via static asset server
        if (
            str_ends_with($realPath, '.php') ||
            preg_match('#\.(sql|sqlite|db|env|log|md|htaccess|sample)$#i', $realPath)
        ) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Akses Ditolak';
            exit;
        }

        $ext = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
        $mimes = [
            'css'   => 'text/css; charset=UTF-8',
            'js'    => 'application/javascript; charset=UTF-8',
            'json'  => 'application/json; charset=UTF-8',
            'png'   => 'image/png',
            'jpg'   => 'image/jpeg',
            'jpeg'  => 'image/jpeg',
            'gif'   => 'image/gif',
            'svg'   => 'image/svg+xml',
            'ico'   => 'image/x-icon',
            'webp'  => 'image/webp',
            'mp4'   => 'video/mp4',
            'webm'  => 'video/webm',
            'mov'   => 'video/quicktime',
            'm4v'   => 'video/x-m4v',
            'woff'  => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf'   => 'font/ttf',
            'eot'   => 'application/vnd.ms-fontobject',
            'pdf'   => 'application/pdf',
            'map'   => 'application/json'
        ];

        $mimeType = $mimes[$ext] ?? null;
        if (!$mimeType) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($realPath) ?: 'application/octet-stream';
        }

        $lastModified = filemtime($realPath) ?: time();
        $fileSize = (int)filesize($realPath);
        $etag = '"' . md5($lastModified . $fileSize) . '"';

        if (!headers_sent()) {
            header('Content-Type: ' . $mimeType);
            header('X-Content-Type-Options: nosniff');
            header('Accept-Ranges: bytes');
            $uploadsDir = defined('UPLOADS_DIR') ? UPLOADS_DIR : ($rootDir . '/uploads');
            $realUploads = realpath($uploadsDir);
            $isUploadFile = $realUploads && str_starts_with($realPath, $realUploads . DIRECTORY_SEPARATOR);
            if ($isUploadFile) {
                // Cegah skrip di SVG unggahan berjalan bila berkas dibuka langsung (stored XSS)
                header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox");
                header('Cache-Control: public, max-age=86400');
            } else {
                header('Cache-Control: public, max-age=31536000, immutable');
            }
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
            header('ETag: ' . $etag);
        }

        $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
        $ifModifiedSince = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
        if ($ifNoneMatch === $etag || ($ifModifiedSince && strtotime($ifModifiedSince) >= $lastModified)) {
            if (!headers_sent()) {
                http_response_code(304);
            }
            return true;
        }

        // Dukungan HTTP Range (RFC 7233) untuk pemutaran video lancar & seeking di browser
        $range = $_SERVER['HTTP_RANGE'] ?? '';
        if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/i', $range, $matches)) {
            $start = $matches[1] !== '' ? (int)$matches[1] : 0;
            $end = $matches[2] !== '' ? (int)$matches[2] : ($fileSize - 1);

            if ($matches[1] === '' && $matches[2] !== '') {
                $suffix = (int)$matches[2];
                $start = max(0, $fileSize - $suffix);
                $end = $fileSize - 1;
            }

            if ($start > $end || $start >= $fileSize) {
                if (!headers_sent()) {
                    http_response_code(416);
                    header("Content-Range: bytes */{$fileSize}");
                }
                return true;
            }

            $end = min($end, $fileSize - 1);
            $length = ($end - $start) + 1;

            if (!headers_sent()) {
                http_response_code(206);
                header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
                header("Content-Length: {$length}");
            }

            $fp = @fopen($realPath, 'rb');
            if ($fp !== false) {
                if ($start > 0) {
                    fseek($fp, $start);
                }
                $chunkSize = 65536;
                $bytesRemaining = $length;
                while ($bytesRemaining > 0 && !feof($fp)) {
                    $readLen = min($chunkSize, $bytesRemaining);
                    $buf = fread($fp, $readLen);
                    if ($buf === false) {
                        break;
                    }
                    echo $buf;
                    flush();
                    $bytesRemaining -= strlen($buf);
                }
                fclose($fp);
            }
            return true;
        }

        if (!headers_sent()) {
            header('Content-Length: ' . (string)$fileSize);
        }
        readfile($realPath);
        return true;
    }
}

/**
 * Global procedural shortcut for Router::url
 */
if (!function_exists('url')) {
    function url(string $path = '', array $query = []): string {
        return Router::url($path, $query);
    }
}
