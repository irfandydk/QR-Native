<?php
/**
 * QR-SAR - Admin Settings View (Orchestrator)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 * Decomposed into modular partial views under views/admin/partials/
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$tab = $tab ?? 'admin';
$settings = $settings ?? [];
$aiConfig = $aiConfig ?? ['keys' => [], 'providers' => [], 'auto_fallback' => true, 'default_key_id' => '', 'active_default' => null, 'env_fallbacks' => []];
$dbStats = $dbStats ?? [];
$usersList = $usersList ?? [];
$auditLogs = $auditLogs ?? [];
$totalLogs = $totalLogs ?? 0;
$logPage = $logPage ?? 1;
$totalPages = $totalPages ?? 1;
$logActionFilter = $logActionFilter ?? null;
$logSearch = $logSearch ?? null;
$logoUrl = getAppLogoUrl();

$activeTabKey = ($tab === 'user') ? 'admin' : $tab;
$tabMeta = [
    'admin'  => ['Akun & Pengguna', 'Kelola profil, hak akses administrator, operator siaga, serta keamanan kata sandi.'],
    'satker' => ['Satker & Tampilan', 'Atur logo resmi kop dokumen, identitas kantor SAR, kontak darurat, dan tema antarmuka.'],
    'ai'     => ['Asisten AI', 'Konfigurasi multi-API key terenkripsi (Gemini & DeepSeek), model aktif, dan auto-fallback.'],
    'backup' => ['Backup & Restore', 'Pantau ringkasan entitas database, unduh cadangan SQL, atau pulihkan data sistem.'],
    'logs'   => ['Log Audit', 'Telusuri rekam jejak keamanan, aksi operasional, ekspor CSV, dan pemeliharaan log.'],
];
[$activeHeading, $activeDesc] = $tabMeta[$activeTabKey] ?? $tabMeta['admin'];
$satkerKodeBadge = trim((string)($settings['satker_kode'] ?? 'SAR-304'));
$aiActiveSummary = is_array($aiConfig['active_default'] ?? null)
    ? (string)($aiConfig['active_default']['provider_label'] ?? 'AI Aktif')
    : (!empty($aiConfig['env_fallbacks']) ? 'AI Cadangan' : 'AI Belum Diatur');
$aiReady = is_array($aiConfig['active_default'] ?? null) || !empty($aiConfig['env_fallbacks']);
?>

<div class="adm-root max-w-7xl mx-auto space-y-5">
  <h1 class="sr-only">Pengaturan Administrator dan Satker</h1>

  <!-- Unified Admin Console Header + Integrated Single-Row Tab Rail -->
  <section aria-label="Konteks dan navigasi pengaturan admin" class="adm-panel rounded-2xl overflow-hidden no-print">
    <div class="px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-3.5 border-b border-slate-200/80 dark:border-slate-800/90">
      <div class="flex items-center gap-3.5 min-w-0">
        <div class="adm-sec-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
        </div>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-[15px] sm:text-base font-bold tracking-tight text-slate-900 dark:text-white truncate"><?= e($activeHeading) ?></h2>
            <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-md font-mono text-[10.5px] font-bold bg-slate-100 dark:bg-slate-800/90 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/70"><?= e($satkerKodeBadge) ?></span>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed"><?= e($activeDesc) ?></p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold border <?= $aiReady ? 'bg-emerald-500/10 border-emerald-500/25 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/10 border-amber-500/25 text-amber-700 dark:text-amber-300' ?>">
          <span class="w-1.5 h-1.5 rounded-full <?= $aiReady ? 'bg-emerald-500' : 'bg-amber-500' ?>" aria-hidden="true"></span>
          <span><?= e($aiActiveSummary) ?></span>
        </span>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-mono font-semibold bg-slate-100/90 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700/70">
          <span class="w-1.5 h-1.5 rounded-full bg-orange-500" aria-hidden="true"></span>
          <span>ADMIN</span>
        </span>
      </div>
    </div>

    <nav aria-label="Menu pengaturan admin" class="adm-tabs adm-tabs-scroll px-2 sm:px-3 bg-slate-50/60 dark:bg-slate-900/35">
      <a href="<?= BASE_URL ?>/admin.php?tab=admin" class="adm-tab-link <?= $activeTabKey === 'admin' ? 'active' : '' ?>" <?= $activeTabKey === 'admin' ? 'aria-current="page"' : '' ?>>
        <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>Akun &amp; Pengguna</span>
        <?php if (!empty($usersList)): ?>
          <span class="adm-tab-count"><?= count($usersList) ?></span>
        <?php endif; ?>
      </a>
      <a href="<?= BASE_URL ?>/admin.php?tab=satker" class="adm-tab-link <?= $activeTabKey === 'satker' ? 'active' : '' ?>" <?= $activeTabKey === 'satker' ? 'aria-current="page"' : '' ?>>
        <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>
        <span>Satker &amp; Tampilan</span>
      </a>
      <a href="<?= BASE_URL ?>/admin.php?tab=ai" class="adm-tab-link <?= $activeTabKey === 'ai' ? 'active' : '' ?>" <?= $activeTabKey === 'ai' ? 'aria-current="page"' : '' ?>>
        <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/></svg>
        <span>Asisten AI</span>
        <?php if (!empty($aiConfig['keys'])): ?>
          <span class="adm-tab-count"><?= count($aiConfig['keys']) ?></span>
        <?php endif; ?>
      </a>
      <a href="<?= BASE_URL ?>/admin.php?tab=backup" class="adm-tab-link <?= $activeTabKey === 'backup' ? 'active' : '' ?>" <?= $activeTabKey === 'backup' ? 'aria-current="page"' : '' ?>>
        <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5"/><path d="M3 12a9 3 0 0 0 18 0"/></svg>
        <span>Backup &amp; Restore</span>
      </a>
      <a href="<?= BASE_URL ?>/admin.php?tab=logs" class="adm-tab-link <?= $activeTabKey === 'logs' ? 'active' : '' ?>" <?= $activeTabKey === 'logs' ? 'aria-current="page"' : '' ?>>
        <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
        <span>Log Audit</span>
        <?php if ($totalLogs > 0): ?>
          <span class="adm-tab-count"><?= number_format((int)$totalLogs) ?></span>
        <?php endif; ?>
      </a>
    </nav>
  </section>

  <!-- Main Content Area (Rendered via Partial Views) -->
  <?php
    $tabViewMap = [
        'admin'  => 'admin/partials/tab_admin',
        'user'   => 'admin/partials/tab_user',
        'satker' => 'admin/partials/tab_satker',
        'ai'     => 'admin/partials/tab_ai',
        'backup' => 'admin/partials/tab_backup',
        'logs'   => 'admin/partials/tab_logs',
    ];
    $activePartial = $tabViewMap[$tab] ?? 'admin/partials/tab_admin';
    renderPartial($activePartial, get_defined_vars());
  ?>
</div>

<script>
(function(){
  var a = document.querySelector('.adm-tabs-scroll .adm-tab-link[aria-current="page"]');
  if (a && typeof a.scrollIntoView === 'function') {
    a.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
})();
</script>
