<?php
/**
 * QR-SAR - Authentication Controller
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Handles User Login, Admin 3x-Wrong-Password Secret Word Reset, Logout,
 * and Self-Service Profile (Avatar only for USER; password changes restricted to ADMIN).
 */

declare(strict_types=1);

class AuthController extends BaseController {
    /**
     * Detect whether the client requested a JSON response (AJAX enhanced login flow).
     */
    private function wantsJson(): bool {
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
    }

    /**
     * Send JSON payload with no-store cache headers and exit immediately.
     *
     * @param array<string, mixed> $payload
     */
    private function sendJson(array $payload, int $statusCode = 200): void {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Handle login display, authentication submission, and Admin secret-word reset flow.
     */
    public function login(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (AuthHelper::isLoggedIn() && $method === 'GET') {
            $this->redirect('/index.php');
        }

        if ($method === 'GET' && !empty($_GET['cancel_admin_reset'])) {
            AuthHelper::clearAdminResetChallenge();
            $this->redirect('/login.php');
        }

        if ($method === 'POST') {
            $isJson = $this->wantsJson();
            if (!$this->validateCsrf($_POST['csrf_token'] ?? null)) {
                $csrfErr = 'Token keamanan CSRF tidak valid atau sesi Anda telah kedaluwarsa. Silakan muat ulang halaman.';
                if ($isJson) {
                    $this->sendJson([
                        'success' => false,
                        'error' => $csrfErr,
                        'csrf_expired' => true,
                        'csrf_token' => csrfToken(),
                    ], 403);
                }
                $this->setFlash('error', $csrfErr);
                $this->redirect('/login.php');
            }

            $action = trim((string)($_POST['action'] ?? 'login'));

            // Alur Reset Password Admin dengan Secret Word (setelah 3x salah password)
            if ($action === 'admin_secret_reset') {
                $secretWord = (string)($_POST['secret_word'] ?? '');
                $resetRes = AuthHelper::executeAdminSecretReset($secretWord);
                if (!empty($resetRes['success'])) {
                    // Notifikasi sengaja TIDAK menampilkan isi password default
                    $this->setFlash('success', (string)$resetRes['message']);
                } else {
                    $this->setFlash('error', (string)($resetRes['error'] ?? 'Reset kata sandi gagal diproses.'));
                }
                $this->redirect('/login.php');
            }

            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');

            $res = AuthHelper::login($username, $password);
            if ($res['success']) {
                unset(
                    $_SESSION['login_old_username'],
                    $_SESSION['login_error_shake'],
                    $_SESSION['login_last_locked_username'],
                    $_SESSION['login_idle_timeout']
                );
                $rawRedirect = $_SESSION['redirect_url'] ?? (BASE_URL . '/index.php');
                unset($_SESSION['redirect_url']);

                // Sanity check against open redirect vulnerabilities (CWE-601) via AuthHelper
                $redirect = AuthHelper::sanitizeRedirectUrl($rawRedirect, BASE_URL . '/index.php');

                if ($isJson) {
                    $this->sendJson([
                        'success' => true,
                        'redirect' => $redirect,
                        'user' => [
                            'nama' => (string)($res['user']['nama'] ?? 'Petugas SAR'),
                            'username' => (string)($res['user']['username'] ?? $username),
                            'role' => (string)($res['user']['role'] ?? 'USER'),
                            'roleTitle' => (string)($res['user']['roleTitle'] ?? 'Operator Siaga SAR'),
                        ],
                    ], 200);
                }

                $this->setFlash('success', 'Selamat datang kembali, ' . ($res['user']['nama'] ?? 'Petugas SAR') . '!');
                header("Location: {$redirect}");
                exit;
            } else {
                $errMsg = (string)($res['error'] ?? $res['message'] ?? 'Password-nya belum cocok, coba lagi atau hubungi admin.');
                $isLocked = !empty($res['locked']) && (int)($res['retry_after'] ?? 0) > 0;
                $retryAfter = $isLocked ? (int)$res['retry_after'] : 0;
                $lockScope = $isLocked ? (string)($res['lock_scope'] ?? 'account') : 'none';
                $lockedUsername = $isLocked ? (string)($res['locked_username'] ?? '') : '';

                if ($isLocked && $lockScope === 'account' && $lockedUsername !== '') {
                    $_SESSION['login_last_locked_username'] = $lockedUsername;
                }

                if ($isJson) {
                    $challenge = AuthHelper::getAdminResetChallenge();
                    if ($isLocked && !headers_sent()) {
                        header('Retry-After: ' . $retryAfter);
                    }
                    $this->sendJson([
                        'success' => false,
                        'error' => $errMsg,
                        'locked' => $isLocked,
                        'retry_after' => $retryAfter,
                        'lock_scope' => $lockScope,
                        'locked_username' => $lockedUsername,
                        'admin_reset_required' => !empty($res['admin_reset_required']),
                        'admin_reset_username' => $challenge ? (string)($challenge['username'] ?? '') : null,
                        'csrf_token' => csrfToken(),
                    ], $isLocked ? 429 : 401);
                }

                $_SESSION['login_old_username'] = $username;
                $_SESSION['login_error_shake'] = true;
                $this->setFlash('error', $errMsg);
                $this->redirect('/login.php');
            }
        }

        // GET: render login view (termasuk state tantangan secret word Admin, username terakhir & kunci throttle aktif)
        $oldUsername = (string)($_SESSION['login_old_username'] ?? '');
        $loginErrorShake = !empty($_SESSION['login_error_shake']);
        $lastLockedUsername = (string)($_SESSION['login_last_locked_username'] ?? '');
        unset($_SESSION['login_old_username'], $_SESSION['login_error_shake']);

        $throttleHint = $oldUsername !== '' ? $oldUsername : $lastLockedUsername;
        $throttleState = AuthHelper::getLoginPageThrottleState($throttleHint);
        if (!empty($throttleState['locked'])) {
            if (($throttleState['scope'] ?? '') === 'account' && $oldUsername === '' && !empty($throttleState['username'])) {
                $oldUsername = (string)$throttleState['username'];
            }
        } else {
            unset($_SESSION['login_last_locked_username']);
        }

        $this->render('auth/login', [
            'adminResetChallenge' => AuthHelper::getAdminResetChallenge(),
            'oldUsername' => $oldUsername,
            'loginErrorShake' => $loginErrorShake,
            'throttleState' => $throttleState,
        ], ['layout' => 'none']);
    }

    /**
     * Invalidate user session and redirect to login page.
     */
    public function logout(): void {
        $token = $_POST['csrf_token'] ?? null;

        if (!$this->validateCsrf($token)) {
            $this->setFlash('error', 'Permintaan keluar tidak valid atau token keamanan kedaluwarsa. Silakan gunakan tombol keluar resmi.');
            $this->redirect('/index.php');
        }

        AuthHelper::logout();
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_start();
            @session_regenerate_id(true);
        }
        $this->setFlash('success', 'Anda telah berhasil keluar dari sesi sistem.');
        $this->redirect('/login.php?logout=1');
    }

    /**
     * Direct user to appropriate profile management based on privileges.
     * Admin is redirected to central admin panel, while operational USERs can view
     * their identity and update their profile photo ONLY (password changes blocked for USER).
     */
    public function profile(): void {
        $this->requireLogin();

        if (AuthHelper::isAdmin()) {
            $this->redirect('/admin.php?tab=admin');
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $currentUser = AuthHelper::getCurrentUser();

        if ($method === 'POST') {
            if (!$this->validateCsrf($_POST['csrf_token'] ?? null)) {
                $this->setFlash('error', 'Token keamanan CSRF tidak valid atau sesi Anda telah kedaluwarsa. Silakan muat ulang halaman.');
                $this->redirect('/profile.php');
            }

            $action = trim((string)($_POST['action'] ?? ''));

            // Tolak keras upaya ubah password mandiri oleh akun USER
            if ($action === 'change_password') {
                $this->setFlash('error', 'Akses ditolak: Akun User tidak diizinkan mengubah kata sandi sendiri. Hubungi Administrator.');
                $this->redirect('/profile.php');
            }

            // Unggah / hapus foto profil mandiri untuk akun User
            if ($action === 'update_avatar') {
                $userId = (string)($currentUser['id'] ?? '');
                if (!empty($_POST['clear_avatar'])) {
                    $res = UserModel::updateAvatar($userId, '');
                    if (!empty($res['success'])) {
                        $this->setFlash('success', (string)$res['message']);
                    } else {
                        $this->setFlash('error', (string)($res['error'] ?? 'Gagal menghapus foto profil.'));
                    }
                    $this->redirect('/profile.php');
                }

                if (empty($_FILES['avatar_file']['name'])) {
                    $this->setFlash('error', 'Silakan pilih berkas foto terlebih dahulu.');
                    $this->redirect('/profile.php');
                }

                $up = UserModel::processAvatarUpload($_FILES['avatar_file']);
                if (empty($up['success'])) {
                    $this->setFlash('error', (string)($up['error'] ?? 'Gagal memproses foto profil.'));
                    $this->redirect('/profile.php');
                }

                $res = UserModel::updateAvatar($userId, (string)$up['path']);
                if (!empty($res['success'])) {
                    $this->setFlash('success', (string)$res['message']);
                } else {
                    UserModel::deleteAvatarFile((string)$up['path']);
                    $this->setFlash('error', (string)($res['error'] ?? 'Gagal memperbarui foto profil.'));
                }
                $this->redirect('/profile.php');
            }
        }

        // Refresh user row terbaru agar foto profil langsung up-to-date
        $freshRow = !empty($currentUser['id']) ? UserModel::getById((string)$currentUser['id']) : null;
        if ($freshRow) {
            $currentUser['avatar_url'] = (string)($freshRow['avatar_url'] ?? '');
        }

        $this->render('auth/profile', [
            'currentUser' => $currentUser,
            'pageTitle' => 'Profil Pengguna',
            'navbarTitle' => 'Profil Pengguna',
            'navbarSubtitle' => 'Informasi identitas kedinasan dan pengaturan foto profil akun',
            'currentRoute' => 'profile'
        ], [
            'layout' => 'default',
            'title' => 'Profil Pengguna - QR SAR',
            'route' => 'profile'
        ]);
    }
}
