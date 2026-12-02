<?php
/**
 * QR-SAR - Portal Login (Editorial Split, Human-Friendly Validation & Sidebar Morph)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Tata letak split editorial responsif (Desktop & Mobile) 100% offline-first
 * tanpa CDN eksternal, mendukung Mode Terang/Gelap, 4 palet aksen, tema Klasik
 * & Minimal Glass, validasi pasca-interaksi aksesibel, micro-interaction error,
 * tombol 3-state (idle -> loading -> checkmark), serta transisi morphing ke Dashboard.
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$error = getFlash('error');
$notice = getFlash('info') ?: getFlash('warning');
$success = getFlash('success');
$isIdleTimeout = !empty($_SESSION['login_idle_timeout']) || isset($_GET['timeout']);
unset($_SESSION['login_idle_timeout']);

if (empty($notice) && $isIdleTimeout) {
    $notice = 'Demi keamanan, sesi Anda berakhir otomatis karena tidak ada aktivitas selama 2 jam. Silakan masuk kembali untuk melanjutkan.';
}
if (empty($success) && isset($_GET['logout'])) {
    $success = 'Anda telah berhasil keluar dari sesi sistem.';
}

$oldUsername = isset($oldUsername) && is_string($oldUsername) ? $oldUsername : '';
// Efek getar & sorotan merah sandi HANYA untuk kegagalan autentikasi nyata, bukan redirect timeout/belum login
$loginErrorShake = !empty($loginErrorShake);

if (!$loginErrorShake && $error === 'Sesi login diperlukan untuk mengakses sistem ini.') {
    if (empty($notice)) {
        $notice = 'Silakan masuk terlebih dahulu untuk melanjutkan ke halaman yang Anda tuju.';
    }
    $error = null;
}

$throttleState = (isset($throttleState) && is_array($throttleState))
    ? $throttleState
    : ['locked' => false, 'retry_after' => 0, 'unlock_at' => 0, 'scope' => 'none', 'username' => '', 'message' => null];
$isInitiallyLocked = !empty($throttleState['locked']) && (int)($throttleState['retry_after'] ?? 0) > 0;
$initialLockRetry = $isInitiallyLocked ? max(1, (int)$throttleState['retry_after']) : 0;
$initialLockScope = $isInitiallyLocked ? (string)($throttleState['scope'] ?? 'account') : 'none';
$initialLockUser = $isInitiallyLocked ? (string)($throttleState['username'] ?? '') : '';
$initialLockMmSs = sprintf('%02d:%02d', intdiv($initialLockRetry, 60), $initialLockRetry % 60);

$appSettings = SettingsModel::getSettings();
$uiTheme = (($appSettings['ui_theme'] ?? 'klasik') === 'minimal') ? 'minimal' : 'klasik';
$defaultSystemTheme = $appSettings['default_theme'] ?? 'dark';
$logoUrl = getAppLogoUrl();
$satkerNama = trim((string)($appSettings['satker_nama'] ?? 'Kantor Pencarian dan Pertolongan Kelas A Kendari'));
$loginHeroUrl = assetUrl('assets/images/auth/login-sar-hero.jpg');
$dashHeroUrl = assetUrl('assets/images/dashboard/hero-sar-ops.jpg');
$adminResetChallenge = isset($adminResetChallenge) && is_array($adminResetChallenge)
    ? $adminResetChallenge
    : AuthHelper::getAdminResetChallenge();

$shouldMarkPasswordInvalid = $loginErrorShake && !$isInitiallyLocked && $oldUsername !== '' && empty($adminResetChallenge);

$hourNow = (int)date('G');
$timeGreeting = match (true) {
    $hourNow >= 4 && $hourNow < 11 => 'Selamat pagi',
    $hourNow >= 11 && $hourNow < 15 => 'Selamat siang',
    $hourNow >= 15 && $hourNow < 19 => 'Selamat sore',
    default => 'Selamat malam',
};
?>
<!DOCTYPE html>
<html lang="id" data-ui="<?= $uiTheme ?>" data-theme="<?= e($defaultSystemTheme) ?>" class="<?= $defaultSystemTheme === 'dark' ? 'dark' : '' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="referrer" content="strict-origin-when-cross-origin">
  <meta name="description" content="Portal Masuk QR-SAR - <?= e($satkerNama) ?> Basarnas">
  <title>Masuk - QR-SAR</title>
  <link rel="icon" type="image/png" href="<?= assetUrl('favicon.png') ?>">
  <link rel="shortcut icon" href="<?= assetUrl('favicon.ico') ?>">
  <link rel="apple-touch-icon" href="<?= e($logoUrl) ?>">
  <link rel="preload" as="image" href="<?= e($loginHeroUrl) ?>" fetchpriority="high">
  <link rel="expect" href="#loginFormCard" blocking="render">

  <script>
    // Tangkap promise viewTransition yang dibatalkan agar navigasi cepat bebas console error
    ['pageswap', 'pagereveal'].forEach(function (t) {
      window.addEventListener(t, function (e) {
        if (e.viewTransition) {
          ['ready', 'finished', 'updateCallbackDone'].forEach(function (k) {
            if (e.viewTransition[k]) e.viewTransition[k].catch(function () {});
          });
        }
      });
    });

    // Immediate Anti-Flicker Theme, Palette & Sidebar Preference Sync
    (function() {
      var sysDefault = <?= jsonSafe($defaultSystemTheme) ?>;
      var savedTheme = localStorage.getItem('qr_sar_theme') || sysDefault || 'dark';
      document.documentElement.setAttribute('data-theme', savedTheme);
      document.documentElement.classList.toggle('dark', savedTheme === 'dark');
      var savedPalette = localStorage.getItem('qr_sar_palette') || 'orange';
      document.documentElement.setAttribute('data-palette', savedPalette);
      if (localStorage.getItem('qr_sar_sidebar_collapsed') === 'true') {
        document.documentElement.classList.add('sidebar-is-collapsed');
      }
    })();
  </script>

  <!-- SweetAlert2 CSS (Local Offline Vendor) -->
  <link rel="stylesheet" href="<?= assetUrl('assets/vendor/sweetalert2/sweetalert2.min.css') ?>">

  <!-- App Design System & Local Offline Tailwind CSS -->
  <link rel="stylesheet" href="<?= assetUrl('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= assetUrl('assets/css/tailwind.css') ?>">
  <?php if ($uiTheme === 'minimal'): ?><link rel="stylesheet" href="<?= assetUrl('assets/css/theme-minimal.css') ?>"><?php endif; ?>

  <style>
    .login-shell {
      --login-spring: cubic-bezier(0.22, 1, 0.36, 1);
      --login-snap: cubic-bezier(0.36, 0.07, 0.19, 0.97);
      --login-input-bg: var(--bg-input, #ffffff);
      --login-input-border: var(--border-color, #cbd5e1);
      --login-invalid: #dc2626;
      --login-success: #059669;
      --login-autofill-ring: color-mix(in srgb, var(--primary) 55%, transparent);
      font-family: 'Plus Jakarta Sans', 'Satoshi', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
    }
    html.dark .login-shell,
    html[data-theme="dark"] .login-shell {
      --login-invalid: #f87171;
      --login-success: #10b981;
    }

    /* Editorial Typography (Strict 2-Line Cap) */
    .login-editorial-heading {
      font-size: clamp(2rem, 1.35rem + 1.8vw, 3.05rem);
      line-height: 1.07;
      letter-spacing: -0.035em;
      text-wrap: balance;
    }
    .login-form-heading {
      font-size: clamp(1.45rem, 1.25rem + 0.55vw, 1.75rem);
      line-height: 1.18;
      letter-spacing: -0.028em;
      text-wrap: balance;
    }

    /* Split Workspace Architecture (Flex enables smooth horizontal width morph to 256px/80px sidebar) */
    .login-workspace {
      display: flex;
      flex-direction: column;
      min-height: 100dvh;
      width: 100%;
      max-width: 100%;
      overflow-x: hidden;
      position: relative;
    }
    @media (min-width: 1024px) {
      .login-workspace {
        flex-direction: row;
        align-items: stretch;
      }
    }

    .login-greeting-pane {
      position: relative;
      z-index: 20;
    }
    @media (min-width: 1024px) {
      .login-greeting-pane {
        flex: 0 0 56%;
        width: 56%;
        height: 100dvh;
        position: sticky;
        top: 0;
        padding: 1rem;
      }
    }
    @media (min-width: 1280px) {
      .login-greeting-pane {
        flex: 0 0 58%;
        width: 58%;
        padding: 1.25rem;
      }
    }

    .login-visual-card {
      position: relative;
      width: 100%;
      height: 100%;
      border-radius: 1.75rem;
      overflow: hidden;
      background-color: #0f172a;
      border: 1px solid rgba(148, 163, 184, 0.22);
      box-shadow: 0 24px 54px -26px rgba(2, 6, 23, 0.55);
    }

    /* Morphing Sidebar Layer inside Left Greeting Panel (Hidden until login succeeds) */
    .login-morph-sidebar-shell {
      position: absolute;
      inset: 0;
      z-index: 30;
      display: flex;
      flex-direction: column;
      background-color: var(--bg-sidebar);
      color: var(--text-main);
      opacity: 0;
      pointer-events: none;
    }

    /* Right Workspace holds both Sign-In Form and Morph Destination Dashboard Skeleton */
    .login-right-stage {
      position: relative;
      flex: 1 1 auto;
      min-width: 0;
      min-height: 100dvh;
      display: flex;
      flex-direction: column;
    }

    /* Ambient Atmospheric Radial Glow on Form Side */
    .login-form-pane {
      position: relative;
      isolation: isolate;
      flex: 1 1 auto;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .login-form-pane::before {
      content: "";
      position: absolute;
      inset: 0;
      z-index: -1;
      pointer-events: none;
      background-image:
        radial-gradient(38rem 26rem at 85% 6%, color-mix(in srgb, var(--primary) 9%, transparent), transparent 62%),
        radial-gradient(28rem 22rem at 10% 94%, color-mix(in srgb, var(--primary) 5%, transparent), transparent 65%);
    }

    /* Refined Form Container Surface */
    .login-form-card {
      border-radius: 1.35rem;
      border: 1px solid color-mix(in srgb, var(--border-color) 85%, transparent);
      background-color: color-mix(in srgb, var(--bg-card) 92%, transparent);
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 20px 44px -24px rgba(15, 23, 42, 0.16);
      padding: 1.5rem;
    }
    @media (min-width: 640px) {
      .login-form-card {
        padding: 1.875rem;
      }
    }
    html.dark .login-form-card,
    html[data-theme="dark"] .login-form-card {
      background-color: color-mix(in srgb, var(--bg-card) 82%, transparent);
      border-color: rgba(148, 163, 184, 0.14);
      box-shadow: 0 1px 2px rgba(2, 6, 23, 0.5), 0 26px 52px -24px rgba(2, 6, 23, 0.78), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    /* Form Controls (Semantic, Autofill-Safe, High Contrast) */
    .login-input {
      width: 100%;
      border-radius: 0.75rem;
      border: 1px solid var(--login-input-border);
      background-color: var(--login-input-bg);
      color: var(--text-main);
      padding: 0.75rem 0.9375rem 0.75rem 2.625rem;
      font-size: 0.875rem;
      line-height: 1.4;
      transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
    }
    .login-input::placeholder {
      color: var(--text-muted);
      opacity: 0.68;
    }
    .login-input:hover:not(:disabled) {
      border-color: color-mix(in srgb, var(--primary) 42%, var(--login-input-border));
    }
    .login-input:disabled {
      opacity: 0.62;
      cursor: not-allowed;
    }
    .login-input:focus-visible {
      outline: 2px solid var(--primary);
      outline-offset: 2px;
      border-color: var(--primary);
    }

    /* Post-Interaction Validation (:user-invalid + WeakMap Fallback + Auth Mismatch State) */
    .login-input:is(:user-invalid, .user-invalid-fallback, .login-input-auth-error) {
      border-color: var(--login-invalid);
      box-shadow: inset 0 0 0 1px var(--login-invalid);
    }
    .login-field-error {
      display: none;
      margin-top: 0.375rem;
      font-size: 0.75rem;
      line-height: 1.4;
      font-weight: 500;
      color: var(--login-invalid);
    }
    .login-field:has(.login-input:is(:user-invalid, .user-invalid-fallback)) .login-field-error {
      display: flex;
      align-items: center;
      gap: 0.375rem;
    }

    /* Autofill Highlight Without Layout Shift or Focus Loss */
    .login-input:is(:autofill, :-webkit-autofill) {
      box-shadow: inset 0 0 0 2px var(--login-autofill-ring);
      border-color: var(--primary);
    }
    .login-input:is(:autofill, :-webkit-autofill):focus-visible {
      outline: 2px solid var(--primary);
      outline-offset: 3px;
    }

    /* 3-State Tactile Submit CTA (Idle -> Loading -> Animated Checkmark Success) */
    .login-submit-btn {
      position: relative;
      min-height: 3rem;
      background-color: var(--primary);
      color: #ffffff !important;
      border: 1px solid transparent;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.14), 0 12px 24px -10px color-mix(in srgb, var(--primary) 65%, transparent);
      overflow: hidden;
    }
    .login-submit-btn:hover:not(:disabled) {
      background-color: var(--primary-hover);
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.16), 0 14px 28px -10px color-mix(in srgb, var(--primary) 78%, transparent);
    }
    .login-submit-btn[data-state="loading"] {
      opacity: 0.92;
      cursor: progress;
    }
    .login-submit-btn[data-state="success"] {
      background-color: var(--login-success) !important;
      box-shadow: 0 2px 10px rgba(5, 150, 105, 0.32), 0 14px 28px -10px rgba(5, 150, 105, 0.55) !important;
      cursor: default;
    }
    .login-submit-btn[data-state="locked"] {
      background-color: #64748b !important;
      color: #f8fafc !important;
      opacity: 0.9;
      box-shadow: none !important;
      cursor: not-allowed;
    }
    html.dark .login-submit-btn[data-state="locked"] {
      background-color: #334155 !important;
      color: #cbd5e1 !important;
      border-color: rgba(148, 163, 184, 0.25);
    }
    .login-submit-btn .btn-state-layer {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
    }
    .login-submit-btn[data-state="idle"] .btn-state-loading,
    .login-submit-btn[data-state="idle"] .btn-state-success,
    .login-submit-btn[data-state="idle"] .btn-state-locked,
    .login-submit-btn[data-state="loading"] .btn-state-idle,
    .login-submit-btn[data-state="loading"] .btn-state-success,
    .login-submit-btn[data-state="loading"] .btn-state-locked,
    .login-submit-btn[data-state="success"] .btn-state-idle,
    .login-submit-btn[data-state="success"] .btn-state-loading,
    .login-submit-btn[data-state="success"] .btn-state-locked,
    .login-submit-btn[data-state="locked"] .btn-state-idle,
    .login-submit-btn[data-state="locked"] .btn-state-loading,
    .login-submit-btn[data-state="locked"] .btn-state-success {
      display: none;
    }

    .login-check-path {
      stroke-dasharray: 26;
      stroke-dashoffset: 0;
    }
    .login-submit-btn:focus-visible,
    .login-icon-btn:focus-visible,
    .login-pass-toggle:focus-visible {
      outline: 2px solid var(--primary);
      outline-offset: 2px;
    }

    /* Visually Hidden Utility for Single Polite Screen-Reader Live Region */
    .visually-hidden:where(:not(:focus-within, :active)) {
      position: absolute !important;
      clip-path: inset(50%) !important;
      overflow: hidden !important;
      width: 1px !important;
      height: 1px !important;
      margin: -1px !important;
      padding: 0 !important;
      border: 0 !important;
      white-space: nowrap !important;
    }

    /* Morph Destination Dashboard Skeleton Layer */
    .login-skeleton-stage {
      display: none;
      opacity: 0;
      flex: 1 1 auto;
      min-width: 0;
      background-color: var(--bg-body);
    }

    /* Active Morph State (Panel Kiri -> Sidebar Dashboard, Kanan -> Sapaan Personal + Skeleton Dashboard) */
    body.is-morphing-to-dashboard .login-greeting-pane {
      display: none;
    }
    @media (min-width: 1024px) {
      body.is-morphing-to-dashboard .login-greeting-pane {
        display: flex;
        flex: 0 0 16rem;
        width: 16rem;
        padding: 0;
      }
      html.sidebar-is-collapsed body.is-morphing-to-dashboard .login-greeting-pane {
        flex: 0 0 5rem;
        width: 5rem;
      }
      html.sidebar-is-collapsed body.is-morphing-to-dashboard .morph-sb-expanded-only {
        display: none !important;
      }
      html.sidebar-is-collapsed body.is-morphing-to-dashboard .morph-sb-header {
        justify-content: center;
        padding-inline: 0.5rem;
      }
      body.is-morphing-to-dashboard .login-visual-card {
        border-radius: 0;
        border: 0;
        border-right: 1px solid var(--border-color);
        background-color: var(--bg-sidebar);
        box-shadow: none;
      }
      body.is-morphing-to-dashboard .login-visual-photo-layer {
        opacity: 0;
        pointer-events: none;
      }
      body.is-morphing-to-dashboard .login-morph-sidebar-shell {
        opacity: 1;
      }
    }
    body.is-morphing-to-dashboard .login-form-pane {
      display: none;
    }
    body.is-morphing-to-dashboard .login-skeleton-stage {
      display: flex;
      flex-direction: column;
      opacity: 1;
    }

    /* Error Micro-Interaction: GPU-Composited Subtle Horizontal Shake */
    @keyframes login-form-shake {
      0%, 100% { transform: translateX(0); }
      18% { transform: translateX(-7px); }
      36% { transform: translateX(6px); }
      54% { transform: translateX(-4px); }
      72% { transform: translateX(3px); }
      88% { transform: translateX(-1px); }
    }
    @keyframes login-fade-up {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes login-check-draw {
      from { stroke-dashoffset: 26; }
      to { stroke-dashoffset: 0; }
    }
    @keyframes login-check-pop {
      0% { transform: scale(0.72); opacity: 0; }
      65% { transform: scale(1.08); opacity: 1; }
      100% { transform: scale(1); opacity: 1; }
    }

    /* Opt in to spatial motion strictly under prefers-reduced-motion: no-preference */
    @media (prefers-reduced-motion: no-preference) {
      .login-enter {
        animation: login-fade-up 440ms var(--login-spring) both;
      }
      .login-enter-delay {
        animation-delay: 80ms;
      }
      .login-form-card.is-shaking {
        animation: login-form-shake 420ms var(--login-snap) both;
      }
      .login-submit-btn,
      .login-icon-btn {
        transition: transform 170ms var(--login-spring), background-color 200ms ease, border-color 160ms ease, box-shadow 200ms ease;
      }
      .login-submit-btn:active:not(:disabled),
      .login-icon-btn:active {
        transform: scale(0.98) translateY(1px);
      }
      .login-submit-btn[data-state="success"] .login-check-icon {
        animation: login-check-pop 320ms var(--login-spring) both;
      }
      .login-submit-btn[data-state="success"] .login-check-path {
        animation: login-check-draw 300ms 70ms ease-out both;
      }
      .login-hero-img {
        transition: transform 700ms ease-out;
      }
      .login-greeting-pane {
        transition: flex-basis 540ms var(--login-spring), width 540ms var(--login-spring), padding 540ms var(--login-spring);
      }
      .login-visual-card {
        transition: border-radius 500ms var(--login-spring), background-color 420ms ease, border-color 420ms ease, box-shadow 420ms ease;
      }
      .login-visual-photo-layer {
        transition: opacity 340ms ease, transform 520ms var(--login-spring);
      }
      body.is-morphing-to-dashboard .login-visual-photo-layer {
        transform: scale(1.05);
      }
      .login-morph-sidebar-shell {
        transition: opacity 380ms 140ms ease;
      }
      body.is-morphing-to-dashboard .login-skeleton-stage {
        animation: login-fade-up 420ms 120ms var(--login-spring) both;
      }
    }
    @media (hover: hover) and (prefers-reduced-motion: no-preference) {
      .login-visual-card:hover .login-hero-img {
        transform: scale(1.05);
      }
    }
    /* Reduced-motion non-spatial error highlight cue */
    @media (prefers-reduced-motion: reduce) {
      .login-form-card.is-shaking {
        border-color: var(--login-invalid);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--login-invalid) 35%, transparent);
      }
    }
  </style>
</head>
<body class="login-shell min-h-[100dvh] bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100 antialiased selection:bg-orange-500 selection:text-white">

  <main id="loginWorkspace" class="login-workspace">

    <!-- ================================================================ -->
    <!-- LEFT: EDITORIAL GREETING STAGE -> MORPHS TO DASHBOARD SIDEBAR    -->
    <!-- ================================================================ -->
    <section
      id="loginGreetingPane"
      aria-label="Panel sapaan dan visual operasi pencarian dan pertolongan Basarnas"
      class="login-greeting-pane hidden lg:flex"
    >
      <div id="loginVisualCard" class="login-visual-card login-enter group">
        <!-- Editorial Photography & Greeting Copy Layer -->
        <div class="login-visual-photo-layer absolute inset-0">
          <img
            src="<?= e($loginHeroUrl) ?>"
            alt="Kapal patroli dan perahu karet penyelamat Basarnas melintasi perairan teluk saat fajar"
            width="896"
            height="1200"
            fetchpriority="high"
            class="login-hero-img absolute inset-0 w-full h-full object-cover object-center contrast-[1.04] saturate-[0.95]"
          >

          <!-- Atmospheric Dark Scrim & Subtle Accent Vignette -->
          <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/30 to-slate-950/20" aria-hidden="true"></div>
          <div class="pointer-events-none absolute inset-0" style="background: radial-gradient(42rem 28rem at 12% 100%, color-mix(in srgb, var(--primary) 22%, transparent), transparent 65%);" aria-hidden="true"></div>

          <!-- Top Brand Signature -->
          <div class="absolute top-7 left-8 right-8 flex items-center gap-3.5">
            <span class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md border border-white/15 flex items-center justify-center p-1.5 shrink-0">
              <img
                src="<?= e($logoUrl) ?>"
                alt=""
                aria-hidden="true"
                width="32"
                height="32"
                class="w-7 h-7 object-contain"
                onerror="this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>'"
              >
            </span>
            <div class="leading-tight min-w-0">
              <span class="block text-xs font-bold tracking-wide text-white drop-shadow-xs truncate">
                KPP KENDARI
              </span>
              <span class="block text-[11px] font-medium text-slate-200/85 truncate mt-0.5">
                Sistem QR-SAR Basarnas
              </span>
            </div>
          </div>

          <!-- Wide 2-Line Editorial Greeting Anchored Cleanly at Bottom -->
          <div class="absolute inset-x-0 bottom-0 p-8 xl:p-10 space-y-3">
            <p class="text-xs font-semibold tracking-wide text-orange-300/95">
              <?= e($timeGreeting) ?>, Petugas Siaga SAR
            </p>
            <p class="login-editorial-heading max-w-xl font-bold text-white drop-shadow-sm">
              Siap siaga di setiap koordinat.
            </p>
            <p class="text-sm text-slate-200/90 max-w-md leading-relaxed">
              <?= e($satkerNama) ?>
            </p>
          </div>
        </div>

        <!-- Morphed Sidebar Navigation Shell (Revealed smoothly during transition to Dashboard) -->
        <div id="loginMorphSidebarShell" class="login-morph-sidebar-shell" aria-hidden="true">
          <div class="morph-sb-header h-16 px-4 flex items-center gap-3 border-b border-slate-200/90 dark:border-slate-800 shrink-0">
            <span class="w-9 h-9 rounded-xl bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/70 flex items-center justify-center shrink-0 p-1">
              <img src="<?= e($logoUrl) ?>" alt="" width="28" height="28" class="w-7 h-7 object-contain" onerror="this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>'">
            </span>
            <div class="morph-sb-expanded-only min-w-0 leading-tight">
              <span class="font-bold text-[12.5px] tracking-tight text-slate-900 dark:text-white block truncate">KPP KENDARI</span>
              <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400 block truncate mt-0.5">Sistem QR-SAR</span>
            </div>
          </div>

          <div class="flex-1 px-3 py-4 space-y-5 overflow-hidden">
            <div class="space-y-1.5">
              <div class="morph-sb-expanded-only px-2.5 pb-1 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">
                Operasional
              </div>
              <div class="sidebar-nav-item sidebar-active w-full flex items-center gap-3 px-2.5 py-2.5 rounded-xl text-[13px] font-semibold">
                <svg class="w-[18px] h-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect width="7" height="9" x="3" y="3" rx="1.5"/><rect width="7" height="5" x="14" y="3" rx="1.5"/><rect width="7" height="9" x="14" y="12" rx="1.5"/><rect width="7" height="5" x="3" y="16" rx="1.5"/></svg>
                <span class="morph-sb-expanded-only truncate">Dashboard</span>
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-28 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-24 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-32 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-20 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
            </div>

            <div class="space-y-1.5 pt-2 border-t border-slate-200/70 dark:border-slate-800/80">
              <div class="morph-sb-expanded-only px-2.5 pb-1 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-slate-400 dark:text-slate-500">
                Sistem
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-24 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
              <div class="flex items-center gap-3 px-2.5 py-2.5 rounded-xl">
                <span class="w-[18px] h-[18px] rounded-md qrsar-skeleton-shimmer shrink-0"></span>
                <span class="morph-sb-expanded-only h-3.5 w-28 rounded-md qrsar-skeleton-shimmer"></span>
              </div>
            </div>
          </div>

          <div class="p-3 border-t border-slate-200/80 dark:border-slate-800 shrink-0">
            <div class="morph-sb-expanded-only rounded-xl bg-slate-100/80 dark:bg-slate-800/60 p-2.5 space-y-1">
              <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Menyiapkan sesi</span>
              <span id="morphSidebarUserName" class="block text-xs font-bold text-slate-900 dark:text-white truncate">Petugas SAR</span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================================================================ -->
    <!-- RIGHT: SIGN-IN FORM & MORPHED DASHBOARD SKELETON WORKSPACE       -->
    <!-- ================================================================ -->
    <div id="loginRightStage" class="login-right-stage">

      <!-- Active Sign-In View -->
      <section id="loginFormPane" aria-labelledby="loginHeading" class="login-form-pane px-4 py-4 sm:px-8 sm:py-6 lg:px-10 xl:px-14">

        <!-- Minimal Floating Top Bar -->
        <header class="flex items-center justify-between lg:justify-end gap-3">
          <div class="flex items-center gap-2.5 lg:hidden min-w-0">
            <span class="w-9 h-9 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center p-1 shrink-0 shadow-xs">
              <img
                src="<?= e($logoUrl) ?>"
                alt="Logo <?= e($satkerNama) ?>"
                width="28"
                height="28"
                class="w-7 h-7 object-contain"
                onerror="this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>'"
              >
            </span>
            <div class="min-w-0 leading-tight">
              <span class="block text-xs font-bold tracking-tight text-slate-900 dark:text-white truncate">KPP KENDARI</span>
              <span class="block text-[11px] font-medium text-slate-500 dark:text-slate-400 truncate">QR-SAR Basarnas</span>
            </div>
          </div>

          <button
            type="button"
            id="loginThemeToggle"
            onclick="toggleLoginTheme()"
            class="login-icon-btn inline-flex items-center justify-center w-9 h-9 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer shadow-xs shrink-0"
            title="Ganti Mode Gelap / Terang"
            aria-label="Ganti mode gelap atau terang"
          >
            <span id="loginThemeIcon" class="flex items-center justify-center"></span>
            <span id="loginThemeText" class="sr-only">Mode Gelap</span>
          </button>
        </header>

        <!-- Main Centered Sign-In Column (Inputs & CTA kept high on mobile so keyboard never obscures CTA) -->
        <div class="login-enter login-enter-delay w-full max-w-[25rem] mx-auto my-auto py-4 sm:py-8">

          <div id="loginFormCard" class="login-form-card">
            <!-- Crisp Identity & Heading -->
            <div class="space-y-1.5 mb-6">
              <img
                src="<?= e($logoUrl) ?>"
                alt="Logo Basarnas"
                width="42"
                height="42"
                class="hidden lg:block w-10 h-10 object-contain mb-3.5"
                onerror="this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>'"
              >
              <p class="lg:hidden text-xs font-semibold" style="color: var(--m-accent-text, var(--primary));">
                <?= e($timeGreeting) ?>
              </p>
              <h1 id="loginHeading" class="login-form-heading font-bold text-slate-900 dark:text-white">
                Masuk ke QR-SAR
              </h1>
              <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                <?= e($satkerNama) ?>
              </p>
            </div>

            <!-- Polite Informational Notice Banner (Session Idle 2h / Login Prompt — No Shake, No Red Ring) -->
            <div
              id="loginNoticeBanner"
              role="status"
              aria-live="polite"
              class="<?= ($notice && !$isInitiallyLocked) ? 'flex' : 'hidden' ?> mb-5 items-start gap-2.5 rounded-xl border border-amber-200/90 bg-amber-50/90 px-3.5 py-3 text-xs sm:text-sm text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/12 dark:text-amber-200"
            >
              <svg class="w-4 h-4 mt-0.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <span id="loginNoticeText" class="leading-relaxed"><?= $notice ? htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') : '' ?></span>
            </div>

            <!-- Realtime Security Cooldown / Lockout Banner (Prevents Repeated Attempts While Counting Down) -->
            <div
              id="loginLockoutBanner"
              role="status"
              class="<?= $isInitiallyLocked ? 'flex' : 'hidden' ?> mb-5 items-start gap-3 rounded-xl border border-amber-300/90 bg-amber-50 px-3.5 py-3 text-xs sm:text-sm text-amber-950 dark:border-amber-500/40 dark:bg-amber-950/40 dark:text-amber-100"
            >
              <svg class="w-4 h-4 mt-0.5 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <div class="min-w-0 flex-1 space-y-1">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <p id="loginLockoutTitle" class="font-semibold text-amber-950 dark:text-amber-100">
                    Percobaan masuk dibatasi sementara
                  </p>
                  <span
                    id="loginLockoutTimer"
                    aria-live="off"
                    class="inline-flex items-center rounded-lg bg-amber-200/80 dark:bg-amber-500/25 px-2 py-0.5 text-xs font-bold tabular-nums text-amber-950 dark:text-amber-100"
                  ><?= e($initialLockMmSs) ?></span>
                </div>
                <p id="loginLockoutText" class="text-xs leading-relaxed text-amber-900/90 dark:text-amber-200/90">
                  <?= $isInitiallyLocked ? htmlspecialchars((string)($throttleState['message'] ?? ''), ENT_QUOTES, 'UTF-8') : '' ?>
                </p>
                <p id="loginLockoutHint" class="<?= ($isInitiallyLocked && $initialLockScope === 'account') ? '' : 'hidden ' ?>text-[11px] text-amber-800/85 dark:text-amber-300/85">
                  Menggunakan akun lain? Anda tetap dapat mengganti nama pengguna di bawah.
                </p>
              </div>
            </div>

            <!-- Inline Human-Friendly Error Alert (Never resets username) -->
            <div
              id="loginErrorBanner"
              role="alert"
              aria-live="assertive"
              class="<?= ($error && !$isInitiallyLocked) ? 'flex' : 'hidden' ?> mb-5 items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 px-3.5 py-3 text-xs sm:text-sm text-red-700 dark:border-red-500/35 dark:bg-red-500/12 dark:text-red-300"
            >
              <svg class="w-4 h-4 mt-0.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <span id="loginErrorText"><?= $error ? htmlspecialchars($error, ENT_QUOTES, 'UTF-8') : '' ?></span>
            </div>

            <?php if ($success): ?>
              <div id="loginSuccessBanner" class="mb-5 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs sm:text-sm text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300" role="status">
                <svg class="w-4 h-4 mt-0.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></span>
              </div>
            <?php endif; ?>

            <!-- Sign-In Form (Semantic HTML, Autofill-Ready, Post-Interaction Validation) -->
            <form method="POST" action="<?= BASE_URL ?>/login.php" id="loginForm" class="space-y-4" autocomplete="on">
              <?= csrfInput() ?>

              <!-- Username (Preserved on failed login) -->
              <div class="login-field">
                <label for="usernameInput" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                  Nama pengguna
                </label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                  </span>
                  <input
                    type="text"
                    name="username"
                    id="usernameInput"
                    value="<?= e($oldUsername) ?>"
                    class="login-input"
                    placeholder="Masukkan nama pengguna"
                    required
                    <?= ($oldUsername === '' && !($isInitiallyLocked && $initialLockScope === 'ip') && empty($adminResetChallenge)) ? 'autofocus' : '' ?>
                    <?= ($isInitiallyLocked && $initialLockScope === 'ip') ? 'disabled' : '' ?>
                    autocomplete="username"
                    spellcheck="false"
                    autocorrect="off"
                    autocapitalize="none"
                    enterkeyhint="next"
                    aria-invalid="false"
                    data-error="username-error"
                  >
                </div>
                <p id="username-error" class="login-field-error">
                  <span role="img" aria-label="Galat">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                  </span>
                  <span>Nama pengguna wajib diisi.</span>
                </p>
              </div>

              <!-- Password -->
              <div class="login-field">
                <label for="passwordInput" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                  Kata sandi
                </label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                  </span>
                  <input
                    type="password"
                    name="password"
                    id="passwordInput"
                    class="login-input !pr-11<?= $shouldMarkPasswordInvalid ? ' login-input-auth-error' : '' ?>"
                    placeholder="Masukkan kata sandi"
                    required
                    <?= ($oldUsername !== '' && !$isInitiallyLocked && empty($adminResetChallenge)) ? 'autofocus' : '' ?>
                    <?= $isInitiallyLocked ? 'disabled' : '' ?>
                    autocomplete="current-password"
                    enterkeyhint="done"
                    aria-invalid="<?= $shouldMarkPasswordInvalid ? 'true' : 'false' ?>"
                    data-error="password-error"
                  >
                  <button
                    type="button"
                    onclick="togglePassVisibility()"
                    id="btnTogglePassword"
                    <?= $isInitiallyLocked ? 'disabled' : '' ?>
                    class="login-pass-toggle absolute inset-y-0 right-0 flex items-center justify-center w-10 rounded-r-xl text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                    title="Tampilkan / Sembunyikan Kata Sandi"
                    aria-label="Tampilkan kata sandi"
                    aria-pressed="false"
                  >
                    <svg id="passEyeIcon" class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg id="passEyeOffIcon" class="w-4 h-4 hidden" style="color: var(--m-accent-text, var(--primary));" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
                  </button>
                </div>
                <p id="password-error" class="login-field-error">
                  <span role="img" aria-label="Galat">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                  </span>
                  <span>Kata sandi wajib diisi.</span>
                </p>
                <p id="capsLockWarning" class="hidden mt-1.5 text-xs font-medium text-amber-600 dark:text-amber-400">
                  Caps Lock aktif
                </p>
              </div>

              <!-- 4-State Submit CTA: Idle -> Loading -> Checkmark Success / Locked Cooldown -->
              <div class="pt-1.5">
                <button
                  type="submit"
                  id="btnLoginSubmit"
                  data-state="<?= $isInitiallyLocked ? 'locked' : 'idle' ?>"
                  aria-busy="false"
                  <?= $isInitiallyLocked ? 'disabled aria-disabled="true"' : '' ?>
                  class="login-submit-btn w-full inline-flex items-center justify-center rounded-xl py-3 px-4 text-sm font-semibold tracking-wide cursor-pointer"
                >
                  <span class="btn-state-layer btn-state-idle">
                    <span>Masuk</span>
                    <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>
                  </span>
                  <span class="btn-state-layer btn-state-loading">
                    <svg class="animate-spin h-4 w-4 text-white shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                    <span>Memverifikasi...</span>
                  </span>
                  <span class="btn-state-layer btn-state-success">
                    <svg class="login-check-icon w-5 h-5 text-white shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path class="login-check-path" d="M5 12.5 9.8 17.3 19 8"/></svg>
                    <span>Berhasil masuk</span>
                  </span>
                  <span class="btn-state-layer btn-state-locked">
                    <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span>Tunggu <span id="btnLockCountdown" class="tabular-nums font-bold"><?= e($initialLockMmSs) ?></span></span>
                  </span>
                </button>
              </div>
            </form>

            <!-- Panel Verifikasi Kata Rahasia Reset Sandi Admin (Muncul setelah 3x gagal login Admin) -->
            <div
              id="adminSecretResetCard"
              class="<?= !empty($adminResetChallenge) ? '' : 'hidden ' ?>mt-5 rounded-2xl border border-amber-400/50 bg-amber-50/90 dark:bg-amber-950/35 p-4 space-y-3"
            >
              <div class="flex items-start justify-between gap-2">
                <div>
                  <h2 class="text-xs font-bold text-amber-900 dark:text-amber-200 uppercase tracking-wide">Reset Kata Sandi Administrator</h2>
                  <p class="text-[11px] text-amber-800/90 dark:text-amber-300/90 mt-0.5">
                    Akun <span id="adminResetUsernameLabel" class="font-mono font-bold">@<?= e((string)($adminResetChallenge['username'] ?? 'admin')) ?></span> gagal login 3 kali. Masukkan kata rahasia untuk mereset kata sandi ke default.
                  </p>
                </div>
                <a href="<?= BASE_URL ?>/login.php?cancel_admin_reset=1" class="text-[11px] font-semibold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white shrink-0">Batal</a>
              </div>

              <form action="<?= BASE_URL ?>/login.php" method="POST" id="adminSecretResetForm" class="space-y-2.5">
                <?= csrfInput() ?>
                <input type="hidden" name="action" value="admin_secret_reset" />
                <div>
                  <label for="adminSecretWordInput" class="block text-[11px] font-bold text-amber-900 dark:text-amber-200 mb-1">Kata Rahasia (Secret Word)</label>
                  <input
                    type="password"
                    id="adminSecretWordInput"
                    name="secret_word"
                    required
                    autocomplete="off"
                    placeholder="Masukkan kata rahasia..."
                    class="w-full rounded-xl border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-900 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                </div>
                <button type="submit" id="btnExecAdminSecretReset" class="w-full rounded-xl bg-amber-600 hover:bg-amber-700 text-white py-2.5 px-4 text-xs font-bold transition cursor-pointer">
                  Verifikasi &amp; Reset Kata Sandi
                </button>
              </form>
            </div>
          </div>

          <!-- Compact Basarnas Visual Card below inputs on Mobile/Tablet so virtual keyboard never covers CTA -->
          <div class="lg:hidden mt-5 rounded-2xl overflow-hidden border border-slate-200/90 dark:border-slate-800 bg-slate-900 aspect-[16/7] shadow-sm relative">
            <img
              src="<?= e($loginHeroUrl) ?>"
              alt="Kapal patroli dan perahu karet penyelamat Basarnas melintasi perairan teluk saat fajar"
              width="896"
              height="1200"
              loading="lazy"
              class="w-full h-full object-cover object-[50%_46%]"
            >
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-slate-950/75 via-slate-950/15 to-transparent" aria-hidden="true"></div>
            <p class="absolute bottom-3 left-4 right-4 text-xs font-semibold text-white/95 truncate">
              Siap siaga di setiap koordinat.
            </p>
          </div>
        </div>

        <!-- Quiet Minimal Footer -->
        <footer class="flex items-center justify-between gap-3 text-xs text-slate-400 dark:text-slate-500 pt-2">
          <span>QR-SAR v<?= APP_VERSION ?></span>
          <span>Darurat <a href="tel:115" class="font-semibold text-red-500 hover:underline">115</a></span>
        </footer>
      </section>

      <!-- ================================================================ -->
      <!-- MORPH DESTINATION: PERSONALIZED GREETING + DASHBOARD SKELETON    -->
      <!-- Exact 1:1 layout geometry of views/dashboard.php (Zero CLS)      -->
      <!-- ================================================================ -->
      <section
        id="loginDashboardSkeletonStage"
        class="login-skeleton-stage"
        aria-live="polite"
        aria-label="Memuat Dashboard QR-SAR"
      >
        <!-- Top Navbar Skeleton (64px / h-16 matching views/layout/navbar.php) -->
        <div class="h-16 px-4 sm:px-6 lg:pl-7 flex items-center justify-between gap-3 border-b border-slate-200/90 dark:border-slate-800 bg-white/95 dark:bg-slate-900/90 shrink-0">
          <div class="min-w-0">
            <span class="font-bold text-sm sm:text-[15px] tracking-tight block text-slate-900 dark:text-slate-100 leading-snug">
              Dashboard QR-SAR
            </span>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium truncate hidden md:block leading-tight mt-0.5">
              <?= e($satkerNama) ?> &middot; Basarnas
            </p>
          </div>
          <div class="flex items-center gap-2.5 shrink-0">
            <span class="w-9 h-9 rounded-xl qrsar-skeleton-shimmer"></span>
            <span class="hidden sm:block w-px h-6 bg-slate-200 dark:bg-slate-800"></span>
            <span class="w-28 sm:w-36 h-9 rounded-xl qrsar-skeleton-shimmer"></span>
          </div>
        </div>

        <!-- Main Dashboard Content Skeleton (Mirrors views/dashboard.php exactly) -->
        <div class="max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 pt-6 pb-16 space-y-10">
          <!-- 1. Asymmetric Split Hero (5 cols Personalized Greeting + 7 cols 16:10 Media Skeleton) -->
          <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-center">
            <div class="lg:col-span-5 space-y-5">
              <div class="flex items-center gap-3 min-w-0">
                <img
                  src="<?= e($logoUrl) ?>"
                  alt=""
                  aria-hidden="true"
                  width="36"
                  height="36"
                  class="w-9 h-9 object-contain shrink-0"
                  onerror="this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>'"
                >
                <div class="min-w-0 leading-tight">
                  <p class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate">
                    <?= e($satkerNama) ?>
                  </p>
                  <p id="morphGreetingRole" class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                    Menyiapkan ruang komando...
                  </p>
                </div>
              </div>

              <div class="space-y-2">
                <p id="morphGreetingTitle" class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-white leading-tight">
                  Selamat datang kembali
                </p>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400">
                  Menyelaraskan data operasi SAR, peta GIS, dan dokumentasi terkini...
                </p>
              </div>

              <div class="space-y-2 pt-1">
                <div class="h-3.5 w-11/12 rounded-md qrsar-skeleton-shimmer"></div>
                <div class="h-3.5 w-8/12 rounded-md qrsar-skeleton-shimmer"></div>
              </div>

              <div class="flex flex-wrap items-center gap-2.5 pt-1">
                <div class="h-10 w-40 rounded-xl qrsar-skeleton-shimmer"></div>
                <div class="h-10 w-36 rounded-xl qrsar-skeleton-shimmer"></div>
              </div>
            </div>

            <div class="lg:col-span-7">
              <div class="rounded-[1.5rem] border border-slate-200/90 dark:border-slate-800 aspect-[16/10] w-full qrsar-skeleton-shimmer"></div>
            </div>
          </div>

          <!-- 2. Unified 4-KPI Command Rail Skeleton -->
          <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 overflow-hidden grid grid-cols-1 lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-slate-200 dark:divide-slate-800">
            <div class="lg:col-span-7 grid grid-cols-2 sm:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-slate-200/80 dark:divide-slate-800">
              <?php for ($k = 0; $k < 4; $k++): ?>
                <div class="flex items-center gap-2.5 px-4 py-4">
                  <span class="hidden sm:block w-8 h-8 rounded-lg qrsar-skeleton-shimmer shrink-0"></span>
                  <div class="space-y-2 flex-1 min-w-0">
                    <div class="h-3 w-12 rounded qrsar-skeleton-shimmer"></div>
                    <div class="h-5 w-16 rounded qrsar-skeleton-shimmer"></div>
                  </div>
                </div>
              <?php endfor; ?>
            </div>
            <div class="lg:col-span-5 px-4 py-4 flex items-center justify-between gap-3">
              <div class="space-y-2 flex-1">
                <div class="h-3.5 w-44 rounded qrsar-skeleton-shimmer"></div>
                <div class="h-3 w-32 rounded qrsar-skeleton-shimmer"></div>
              </div>
              <div class="h-8 w-20 rounded-lg qrsar-skeleton-shimmer shrink-0"></div>
            </div>
          </div>

          <!-- 3. Operational 6-Step Workflow Skeleton Strip -->
          <div class="rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 divide-x divide-y lg:divide-y-0 divide-slate-200/80 dark:divide-slate-800">
            <?php for ($s = 0; $s < 6; $s++): ?>
              <div class="p-4 space-y-3">
                <div class="w-8 h-8 rounded-lg qrsar-skeleton-shimmer"></div>
                <div class="h-3.5 w-20 rounded qrsar-skeleton-shimmer"></div>
              </div>
            <?php endfor; ?>
          </div>
        </div>
      </section>

    </div>

  </main>

  <!-- SweetAlert2 JS (Local Offline Vendor), Common Utils & App JS -->
  <script src="<?= assetUrl('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
  <script src="<?= assetUrl('assets/js/utils/common.js') ?>"></script>
  <script src="<?= assetUrl('assets/js/app.js') ?>"></script>

  <script>
    (function() {
      const loginForm = document.getElementById('loginForm');
      const formCard = document.getElementById('loginFormCard');
      const usernameInput = document.getElementById('usernameInput');
      const passwordInput = document.getElementById('passwordInput');
      const btnTogglePassword = document.getElementById('btnTogglePassword');
      const btnSubmit = document.getElementById('btnLoginSubmit');
      const btnLockCountdown = document.getElementById('btnLockCountdown');
      const noticeBanner = document.getElementById('loginNoticeBanner');
      const noticeText = document.getElementById('loginNoticeText');
      const lockoutBanner = document.getElementById('loginLockoutBanner');
      const lockoutTitle = document.getElementById('loginLockoutTitle');
      const lockoutTimerEl = document.getElementById('loginLockoutTimer');
      const lockoutTextEl = document.getElementById('loginLockoutText');
      const lockoutHintEl = document.getElementById('loginLockoutHint');
      const errorBanner = document.getElementById('loginErrorBanner');
      const errorText = document.getElementById('loginErrorText');
      const successBanner = document.getElementById('loginSuccessBanner');
      const greetingPane = document.getElementById('loginGreetingPane');
      const adminResetCard = document.getElementById('adminSecretResetCard');
      const adminResetUsernameLabel = document.getElementById('adminResetUsernameLabel');
      const adminResetForm = document.getElementById('adminSecretResetForm');
      const morphGreetingTitle = document.getElementById('morphGreetingTitle');
      const morphGreetingRole = document.getElementById('morphGreetingRole');
      const morphSidebarUserName = document.getElementById('morphSidebarUserName');
      const dashHeroPreloadUrl = <?= jsonSafe($dashHeroUrl) ?>;
      const defaultErrorMsg = 'Password-nya belum cocok, coba lagi atau hubungi admin.';
      const timeGreeting = <?= jsonSafe($timeGreeting) ?>;
      const initialThrottleState = <?= jsonSafe([
        'locked' => $isInitiallyLocked,
        'retry_after' => $initialLockRetry,
        'scope' => $initialLockScope,
        'username' => $initialLockUser,
        'message' => $isInitiallyLocked ? (string)($throttleState['message'] ?? '') : '',
      ]) ?>;
      const initialLoginErrorShake = <?= $loginErrorShake ? 'true' : 'false' ?>;
      const initialIsIdleTimeout = <?= $isIdleTimeout ? 'true' : 'false' ?>;
      let isSubmitting = false;

      // Single polite live-region announcer (avoids per-second screen-reader spam)
      const statusAnnouncer = document.createElement('div');
      statusAnnouncer.setAttribute('aria-live', 'polite');
      statusAnnouncer.setAttribute('aria-atomic', 'true');
      statusAnnouncer.className = 'visually-hidden';
      document.body.appendChild(statusAnnouncer);
      let statusAnnounceTimer = null;

      function announceStatusOnce(message) {
        if (!message) return;
        clearTimeout(statusAnnounceTimer);
        statusAnnouncer.textContent = '';
        statusAnnounceTimer = setTimeout(function() {
          statusAnnouncer.textContent = String(message);
        }, 120);
      }

      function prefersReducedMotion() {
        return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      }

      function formatCountdownMmSs(totalSec) {
        const safe = Math.max(0, Math.floor(Number(totalSec) || 0));
        const mins = Math.floor(safe / 60);
        const secs = safe % 60;
        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
      }

      function formatCountdownVerbose(totalSec) {
        const safe = Math.max(0, Math.floor(Number(totalSec) || 0));
        const mins = Math.floor(safe / 60);
        const secs = safe % 60;
        if (mins > 0 && secs > 0) {
          return mins + ' menit ' + secs + ' detik';
        }
        if (mins > 0) {
          return mins + ' menit';
        }
        return secs + ' detik';
      }

      function showNoticeBanner(message) {
        if (!noticeBanner || !noticeText || !message) return;
        noticeText.textContent = String(message);
        noticeBanner.classList.remove('hidden');
        noticeBanner.classList.add('flex');
      }

      function hideNoticeBanner() {
        if (!noticeBanner) return;
        noticeBanner.classList.add('hidden');
        noticeBanner.classList.remove('flex');
      }

      function hideErrorBanner() {
        if (!errorBanner) return;
        errorBanner.classList.add('hidden');
        errorBanner.classList.remove('flex');
      }

      function shakeLoginCard() {
        if (!formCard) return;
        formCard.classList.remove('is-shaking');
        void formCard.offsetWidth;
        formCard.classList.add('is-shaking');
        var clearShake = function() {
          formCard.classList.remove('is-shaking');
        };
        var anims = typeof formCard.getAnimations === 'function' ? formCard.getAnimations() : [];
        if (anims.length > 0 && !prefersReducedMotion()) {
          formCard.addEventListener('animationend', clearShake, { once: true });
        } else {
          setTimeout(clearShake, 480);
        }
      }

      // 1. Password Visibility Toggle (keyboard accessible with aria-pressed sync)
      window.togglePassVisibility = function() {
        const btn = document.getElementById('btnTogglePassword');
        const eyeIcon = document.getElementById('passEyeIcon');
        const eyeOffIcon = document.getElementById('passEyeOffIcon');
        if (!passwordInput) return;

        const showing = passwordInput.type === 'password';
        passwordInput.type = showing ? 'text' : 'password';
        if (eyeIcon) eyeIcon.classList.toggle('hidden', showing);
        if (eyeOffIcon) eyeOffIcon.classList.toggle('hidden', !showing);
        if (btn) {
          btn.setAttribute('aria-pressed', showing ? 'true' : 'false');
          btn.setAttribute('aria-label', showing ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        }
      };

      // 2. Real-time Caps Lock Detection
      const capsWarning = document.getElementById('capsLockWarning');
      if (passwordInput && capsWarning) {
        ['keyup', 'keydown'].forEach(function(evtName) {
          passwordInput.addEventListener(evtName, function(e) {
            if (e.getModifierState && e.getModifierState('CapsLock')) {
              capsWarning.classList.remove('hidden');
            } else {
              capsWarning.classList.add('hidden');
            }
          });
        });
      }

      // 3. Theme Switcher Sync
      function updateLoginThemeUI(theme) {
        const textEl = document.getElementById('loginThemeText');
        if (textEl) {
          textEl.textContent = theme === 'dark' ? 'Mode Terang' : 'Mode Gelap';
        }
        const iconEl = document.getElementById('loginThemeIcon');
        if (iconEl) {
          if (theme === 'dark') {
            iconEl.innerHTML = '<svg class="w-4 h-4 text-amber-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>';
          } else {
            iconEl.innerHTML = '<svg class="w-4 h-4 text-slate-700" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
          }
        }
      }

      window.toggleLoginTheme = function() {
        if (typeof window.toggleAppTheme === 'function') {
          window.toggleAppTheme();
        } else {
          const isDark = document.documentElement.classList.contains('dark');
          const next = isDark ? 'light' : 'dark';
          document.documentElement.setAttribute('data-theme', next);
          document.documentElement.classList.toggle('dark', next === 'dark');
          localStorage.setItem('qr_sar_theme', next);
          updateLoginThemeUI(next);
        }
      };

      window.addEventListener('themeChanged', function(e) {
        if (e && e.detail && e.detail.theme) updateLoginThemeUI(e.detail.theme);
      });

      // 4. Post-interaction Validation ARIA Sync & :user-invalid WeakMap Fallback
      if (loginForm) {
        const supportsUserInvalid = typeof CSS !== 'undefined' && CSS.supports && CSS.supports('selector(:user-invalid)');
        const dirtyState = new WeakMap();
        const flagged = new WeakSet();
        const announced = new WeakSet();
        const announcer = document.createElement('div');
        announcer.setAttribute('aria-live', 'polite');
        announcer.className = 'visually-hidden';
        document.body.appendChild(announcer);
        let announceTimer;
        let announcedField = null;

        function linkError(el, shown) {
          const errorId = el.dataset.error;
          if (!errorId) return;
          const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(function(id) {
            return id && id !== errorId;
          });
          if (shown) ids.push(errorId);
          if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
          else el.removeAttribute('aria-describedby');
        }

        function announceError(el) {
          const err = document.getElementById(el.dataset.error || '');
          if (!err) return;
          const label = el.labels && el.labels[0] ? el.labels[0].textContent.trim() + ': ' : '';
          clearTimeout(announceTimer);
          announcer.textContent = '';
          announcedField = el;
          announceTimer = setTimeout(function() {
            announcer.textContent = label + err.textContent.replace(/\s+/g, ' ').trim();
          }, 420);
        }

        function syncField(el, shouldAnnounce) {
          if (!el || !el.matches || !el.matches('input')) return;
          let isInvalid = false;
          if (supportsUserInvalid) {
            isInvalid = el.matches(':user-invalid');
          } else {
            const st = dirtyState.get(el);
            isInvalid = !!(st && st.touched && !el.validity.valid);
            el.classList.toggle('user-invalid-fallback', isInvalid);
          }
          if (isInvalid) {
            el.setAttribute('aria-invalid', 'true');
            linkError(el, true);
            flagged.add(el);
            if (shouldAnnounce && !announced.has(el)) {
              announced.add(el);
              announceError(el);
            }
          } else if (flagged.has(el) || !el.classList.contains('login-input-auth-error')) {
            el.setAttribute('aria-invalid', 'false');
            linkError(el, false);
            flagged.delete(el);
            announced.delete(el);
            if (announcedField === el) {
              clearTimeout(announceTimer);
              announcer.textContent = '';
            }
          }
        }

        loginForm.addEventListener('blur', function(e) {
          if (!e.target.matches || !e.target.matches('input')) return;
          const st = dirtyState.get(e.target) || { interacted: false, touched: false };
          if (st.interacted) st.touched = true;
          dirtyState.set(e.target, st);
          syncField(e.target, true);
        }, true);

        loginForm.addEventListener('input', function(e) {
          if (!e.target.matches || !e.target.matches('input')) return;
          if (e.target === passwordInput) {
            passwordInput.classList.remove('login-input-auth-error');
          }
          const st = dirtyState.get(e.target) || { interacted: false, touched: false };
          st.interacted = true;
          dirtyState.set(e.target, st);
          syncField(e.target, false);
        });

        loginForm.addEventListener('invalid', function(e) {
          if (!e.target.matches || !e.target.matches('input')) return;
          dirtyState.set(e.target, { interacted: true, touched: true });
          announced.add(e.target);
          syncField(e.target, false);
        }, true);
      }

      // 5. Button 4-State Controller (idle | loading | success | locked)
      function setButtonState(state) {
        if (!btnSubmit) return;
        btnSubmit.setAttribute('data-state', state);
        if (state === 'loading') {
          btnSubmit.disabled = true;
          btnSubmit.setAttribute('aria-busy', 'true');
          btnSubmit.removeAttribute('aria-disabled');
        } else if (state === 'success') {
          btnSubmit.disabled = true;
          btnSubmit.setAttribute('aria-busy', 'false');
          btnSubmit.removeAttribute('aria-disabled');
        } else if (state === 'locked') {
          btnSubmit.disabled = true;
          btnSubmit.setAttribute('aria-busy', 'false');
          btnSubmit.setAttribute('aria-disabled', 'true');
        } else {
          btnSubmit.disabled = false;
          btnSubmit.setAttribute('aria-busy', 'false');
          btnSubmit.removeAttribute('aria-disabled');
        }
      }

      // 5b. Realtime Login Throttle Lockout Engine (Drift-free countdown + submit lock + Posko multi-account support)
      const lockoutState = {
        active: false,
        scope: 'none',
        username: '',
        unlockAtMs: 0,
        lastSec: -1,
        timerId: null,
        hasAdminResetNote: false
      };

      function getRemainingLockoutSeconds() {
        if (!lockoutState.active) return 0;
        return Math.max(0, Math.ceil((lockoutState.unlockAtMs - Date.now()) / 1000));
      }

      function isCurrentlyLockedForInput() {
        if (!lockoutState.active || getRemainingLockoutSeconds() <= 0) {
          return false;
        }
        if (lockoutState.scope === 'ip') {
          return true;
        }
        const currentUser = usernameInput ? usernameInput.value.trim().toLowerCase() : '';
        if (!lockoutState.username) {
          return true;
        }
        return currentUser === lockoutState.username;
      }

      function buildLockoutDescription(remSec) {
        const readable = formatCountdownVerbose(remSec);
        const prefix = lockoutState.scope === 'ip'
          ? 'Terlalu banyak percobaan masuk gagal dari jaringan Anda.'
          : 'Terlalu banyak percobaan masuk gagal untuk akun ini.';
        let msg = prefix + ' Demi keamanan, silakan tunggu ' + readable + ' sebelum mencoba kembali.';
        if (lockoutState.hasAdminResetNote) {
          msg += ' Anda tetap dapat mereset kata sandi administrator melalui panel kata rahasia di bawah.';
        }
        return msg;
      }

      function applyLockControls(lockedNow, lockUsernameToo) {
        if (usernameInput) {
          usernameInput.disabled = !!lockUsernameToo;
        }
        if (passwordInput) {
          passwordInput.disabled = !!lockedNow;
          if (lockedNow) {
            passwordInput.classList.remove('login-input-auth-error');
            passwordInput.setAttribute('aria-invalid', 'false');
          }
        }
        if (btnTogglePassword) {
          btnTogglePassword.disabled = !!lockedNow;
        }
        if (!isSubmitting) {
          setButtonState(lockedNow ? 'locked' : 'idle');
        }
      }

      function renderLockoutTick() {
        if (!lockoutState.active) return;
        const remSec = getRemainingLockoutSeconds();
        if (remSec <= 0) {
          clearLoginLockout(true);
          return;
        }
        const lockedForCurrent = isCurrentlyLockedForInput();
        const mmss = formatCountdownMmSs(remSec);

        if (remSec !== lockoutState.lastSec) {
          lockoutState.lastSec = remSec;
          if (btnLockCountdown) btnLockCountdown.textContent = mmss;
          if (lockoutTimerEl) lockoutTimerEl.textContent = mmss;
          if (lockoutTextEl) lockoutTextEl.textContent = buildLockoutDescription(remSec);
        }

        if (lockedForCurrent) {
          if (lockoutTitle) {
            lockoutTitle.textContent = lockoutState.scope === 'ip'
              ? 'Akses masuk dibatasi sementara'
              : 'Percobaan masuk dibatasi sementara';
          }
          if (lockoutHintEl) {
            lockoutHintEl.classList.toggle('hidden', lockoutState.scope !== 'account');
          }
          if (lockoutBanner) {
            lockoutBanner.classList.remove('hidden');
            lockoutBanner.classList.add('flex');
          }
          hideErrorBanner();
          hideNoticeBanner();
          applyLockControls(true, lockoutState.scope === 'ip');
        } else {
          if (lockoutBanner) {
            lockoutBanner.classList.add('hidden');
            lockoutBanner.classList.remove('flex');
          }
          applyLockControls(false, false);
        }
      }

      function clearLoginLockout(showReadyNotice) {
        if (lockoutState.timerId !== null) {
          clearInterval(lockoutState.timerId);
          lockoutState.timerId = null;
        }
        const wasLockedForCurrent = lockoutState.active && (
          lockoutState.scope === 'ip'
          || !lockoutState.username
          || (usernameInput && usernameInput.value.trim().toLowerCase() === lockoutState.username)
        );
        lockoutState.active = false;
        lockoutState.scope = 'none';
        lockoutState.username = '';
        lockoutState.unlockAtMs = 0;
        lockoutState.lastSec = -1;
        lockoutState.hasAdminResetNote = false;

        if (lockoutBanner) {
          lockoutBanner.classList.add('hidden');
          lockoutBanner.classList.remove('flex');
        }
        applyLockControls(false, false);

        if (showReadyNotice && wasLockedForCurrent) {
          const readyMsg = 'Masa tunggu selesai. Silakan coba masuk kembali.';
          showNoticeBanner(readyMsg);
          announceStatusOnce(readyMsg);

          // Jangan rebut fokus bila Admin sedang mengetik kata rahasia reset
          const activeEl = document.activeElement;
          const typingSecretReset = !!(adminResetCard && activeEl && adminResetCard.contains(activeEl));
          if (!typingSecretReset) {
            requestAnimationFrame(function() {
              if (usernameInput && usernameInput.value.trim() === '') {
                usernameInput.focus({ preventScroll: true });
              } else if (passwordInput) {
                passwordInput.focus({ preventScroll: true });
              }
            });
          }
        }
      }

      function startLoginLockoutCountdown(retryAfterSec, scope, lockedUsername, customMessage, announceNow) {
        const secs = Math.max(1, Math.round(Number(retryAfterSec) || 0));
        if (lockoutState.timerId !== null) {
          clearInterval(lockoutState.timerId);
          lockoutState.timerId = null;
        }

        if (successBanner) {
          successBanner.classList.add('hidden');
        }

        lockoutState.active = true;
        lockoutState.scope = (scope === 'ip') ? 'ip' : 'account';
        lockoutState.username = lockoutState.scope === 'account'
          ? String(lockedUsername || '').trim().toLowerCase()
          : '';
        lockoutState.unlockAtMs = Date.now() + secs * 1000;
        lockoutState.lastSec = -1;
        lockoutState.hasAdminResetNote = !!(customMessage && String(customMessage).indexOf('kata rahasia') !== -1);

        renderLockoutTick();

        if (announceNow) {
          announceStatusOnce(buildLockoutDescription(secs));
        }

        lockoutState.timerId = setInterval(renderLockoutTick, 250);
      }

      if (usernameInput) {
        usernameInput.addEventListener('input', function() {
          if (lockoutState.active && lockoutState.scope === 'account') {
            renderLockoutTick();
          }
        });
      }

      document.addEventListener('visibilitychange', function() {
        if (!document.hidden && lockoutState.active) {
          renderLockoutTick();
        }
      });

      // 6. Error Micro-Interaction: Subtle Shake + Smart Focus (Password when Username filled, Username when empty)
      function triggerAuthErrorFeedback(message, focusSelectPassword) {
        if (successBanner) {
          successBanner.classList.add('hidden');
        }
        hideNoticeBanner();
        if (errorBanner && errorText) {
          errorText.textContent = message || defaultErrorMsg;
          errorBanner.classList.remove('hidden');
          errorBanner.classList.add('flex');
        }

        const hasUsername = !!(usernameInput && usernameInput.value.trim() !== '');
        if (passwordInput && hasUsername && !passwordInput.disabled) {
          passwordInput.classList.add('login-input-auth-error');
          passwordInput.setAttribute('aria-invalid', 'true');
        }

        shakeLoginCard();

        if (focusSelectPassword) {
          requestAnimationFrame(function() {
            if (hasUsername && passwordInput && !passwordInput.disabled) {
              passwordInput.focus({ preventScroll: true });
              if (typeof passwordInput.select === 'function' && passwordInput.value.length > 0) {
                passwordInput.select();
                try {
                  passwordInput.setSelectionRange(0, passwordInput.value.length);
                } catch (_) {}
              }
            } else if (usernameInput && !usernameInput.disabled) {
              usernameInput.focus({ preventScroll: true });
            }
          });
        }
      }

      function syncCsrfTokens(freshToken) {
        if (!freshToken) return;
        document.querySelectorAll('input[name="csrf_token"]').forEach(function(el) {
          el.value = freshToken;
        });
      }

      // 7. Morphing Sequence: Checkmark -> Left Greeting Panel Morphs into Sidebar + Dashboard Skeleton
      function startDashboardMorph(user, redirectUrl) {
        const displayName = (user && user.nama) ? String(user.nama) : 'Petugas SAR';
        const roleTitle = (user && user.roleTitle) ? String(user.roleTitle) : 'Operator Siaga SAR';

        // Warm up destination HTML & hero image in background during checkmark + morph
        try {
          fetch(redirectUrl, { credentials: 'same-origin', headers: { 'X-Purpose': 'prefetch' } }).catch(function() {});
          if (dashHeroPreloadUrl) {
            const preloadImg = new Image();
            preloadImg.src = dashHeroPreloadUrl;
          }
        } catch (_) {}

        try {
          sessionStorage.setItem('qrsar_login_handoff', JSON.stringify({
            nama: displayName,
            roleTitle: roleTitle,
            ts: Date.now()
          }));
        } catch (_) {}

        if (morphGreetingTitle) {
          morphGreetingTitle.textContent = timeGreeting + ', ' + displayName;
        }
        if (morphGreetingRole) {
          morphGreetingRole.textContent = roleTitle;
        }
        if (morphSidebarUserName) {
          morphSidebarUserName.textContent = displayName;
        }

        const reduced = prefersReducedMotion();
        const checkHoldMs = reduced ? 120 : 380;
        const morphHoldMs = reduced ? 90 : 620;

        setTimeout(function() {
          document.body.classList.add('is-morphing-to-dashboard');

          setTimeout(function() {
            // Assign temporary cross-document view-transition-name right before navigation on desktop
            if (!reduced && greetingPane && window.innerWidth >= 1024) {
              greetingPane.style.viewTransitionName = 'qrsar-sidebar-morph';
            }
            window.location.assign(redirectUrl);
          }, morphHoldMs);
        }, checkHoldMs);
      }

      // 8. Enhanced AJAX Submit (Fallback to native POST automatically if Fetch unavailable)
      if (loginForm && btnSubmit && typeof window.fetch === 'function') {
        loginForm.addEventListener('submit', async function(e) {
          if (isSubmitting || isCurrentlyLockedForInput()) {
            e.preventDefault();
            return;
          }
          if (!loginForm.checkValidity()) {
            return;
          }
          e.preventDefault();
          isSubmitting = true;
          hideNoticeBanner();
          setButtonState('loading');

          try {
            const formData = new FormData(loginForm);
            const response = await fetch(loginForm.getAttribute('action') || window.location.href, {
              method: 'POST',
              body: formData,
              credentials: 'same-origin',
              headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
              }
            });

            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
              // Unexpected HTML response: fall back cleanly
              window.location.reload();
              return;
            }

            const data = await response.json();
            if (data && data.csrf_token) {
              syncCsrfTokens(data.csrf_token);
            }

            if (response.ok && data && data.success) {
              clearLoginLockout(false);
              setButtonState('success');
              const targetUrl = (data.redirect && typeof data.redirect === 'string')
                ? data.redirect
                : <?= jsonSafe(BASE_URL . '/index.php') ?>;
              startDashboardMorph(data.user || {}, targetUrl);
              return;
            }

            // Failed authentication or rate-limit lockout
            isSubmitting = false;

            if (data && data.admin_reset_required && adminResetCard) {
              if (adminResetUsernameLabel && data.admin_reset_username) {
                adminResetUsernameLabel.textContent = '@' + String(data.admin_reset_username);
              }
              adminResetCard.classList.remove('hidden');
            }

            const retryAfterSec = Number((data && data.retry_after) || response.headers.get('Retry-After') || 0);
            if ((response.status === 429 || (data && data.locked)) && retryAfterSec > 0) {
              const scope = (data && data.lock_scope) ? String(data.lock_scope) : 'account';
              const lockedUser = (data && data.locked_username)
                ? String(data.locked_username)
                : (usernameInput ? usernameInput.value.trim() : '');
              startLoginLockoutCountdown(
                retryAfterSec,
                scope,
                lockedUser,
                (data && data.error) ? String(data.error) : '',
                true
              );
              shakeLoginCard();
            } else {
              setButtonState('idle');
              triggerAuthErrorFeedback(
                (data && data.error) ? String(data.error) : defaultErrorMsg,
                !(data && data.admin_reset_required)
              );
            }

            if (data && data.admin_reset_required) {
              const secretInput = document.getElementById('adminSecretWordInput');
              if (secretInput) {
                requestAnimationFrame(function() { secretInput.focus(); });
              }
            }
          } catch (_) {
            isSubmitting = false;
            if (isCurrentlyLockedForInput()) {
              renderLockoutTick();
            } else {
              setButtonState('idle');
              triggerAuthErrorFeedback('Koneksi ke server terganggu. Coba beberapa saat lagi.', true);
            }
          }
        });

        // Restore button & layout state on bfcache navigation (respecting active lockout)
        window.addEventListener('pageshow', function() {
          isSubmitting = false;
          document.body.classList.remove('is-morphing-to-dashboard');
          if (greetingPane) greetingPane.style.viewTransitionName = '';
          if (lockoutState.active) {
            renderLockoutTick();
          } else {
            setButtonState('idle');
          }
        });
      }

      document.addEventListener('DOMContentLoaded', function() {
        const cur = localStorage.getItem('qr_sar_theme') || document.documentElement.getAttribute('data-theme') || 'dark';
        updateLoginThemeUI(cur);

        // Bersihkan query ?timeout=1 agar refresh berikutnya tidak memutar ulang banner timeout
        if (initialIsIdleTimeout && window.history && typeof window.history.replaceState === 'function') {
          try {
            const cleanUrl = new URL(window.location.href);
            if (cleanUrl.searchParams.has('timeout')) {
              cleanUrl.searchParams.delete('timeout');
              window.history.replaceState({}, document.title, cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
            }
          } catch (_) {}
        }

        const hasVisibleAdminReset = !!(adminResetCard && !adminResetCard.classList.contains('hidden'));

        // Pulihkan countdown realtime lockout bila masih aktif pasca-refresh atau fallback non-AJAX
        if (initialThrottleState && initialThrottleState.locked && Number(initialThrottleState.retry_after) > 0) {
          startLoginLockoutCountdown(
            Number(initialThrottleState.retry_after),
            String(initialThrottleState.scope || 'account'),
            String(initialThrottleState.username || ''),
            String(initialThrottleState.message || ''),
            false
          );
          if (initialLoginErrorShake) {
            shakeLoginCard();
          }
          if (hasVisibleAdminReset) {
            const secretInput = document.getElementById('adminSecretWordInput');
            if (secretInput) requestAnimationFrame(function() { secretInput.focus({ preventScroll: true }); });
          }
        } else if (initialLoginErrorShake && <?= $error ? 'true' : 'false' ?>) {
          // Non-AJAX POST fallback error feedback: hanya shake & fokus sandi bila benar-benar gagal autentikasi
          triggerAuthErrorFeedback(<?= jsonSafe($error ?: '') ?>, !hasVisibleAdminReset);
        } else if (hasVisibleAdminReset) {
          const secretInput = document.getElementById('adminSecretWordInput');
          if (secretInput) requestAnimationFrame(function() { secretInput.focus({ preventScroll: true }); });
        } else {
          // Kondisi normal / idle timeout 2 jam / redirect halaman terproteksi:
          // pastikan input sandi bersih dan fokus aktif diarahkan ke kolom username
          if (passwordInput) {
            passwordInput.classList.remove('login-input-auth-error');
            passwordInput.setAttribute('aria-invalid', 'false');
          }
          if (usernameInput && !usernameInput.disabled && usernameInput.value.trim() === '') {
            requestAnimationFrame(function() {
              usernameInput.focus({ preventScroll: true });
            });
          }
        }

        <?php if ($success): ?>
          if (typeof showToast === 'function') {
            showToast(<?= jsonSafe($success) ?>, 'success');
          }
        <?php endif; ?>
      });
    })();
  </script>
</body>
</html>
