<?php
/**
 * QR-SAR - Admin Tab Partial: Manajemen Terpadu Akun Admin & Pengguna (CRUD Modal + Foto Profil + Ubah Sandi Pribadi)
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$usersList = is_array($usersList ?? null) ? $usersList : [];
$currentUser = $currentUser ?? AuthHelper::getCurrentUser();
$currentUserId = (string)($currentUser['id'] ?? '');
$activeAdminCount = 0;
$totalAdminCount = 0;
$totalUserCount = 0;
$inactiveCount = 0;

foreach ($usersList as $uRow) {
    $rUpper = strtoupper((string)($uRow['role'] ?? 'USER'));
    $isAct = !empty($uRow['is_active']);
    if ($rUpper === 'ADMIN') {
        $totalAdminCount++;
        if ($isAct) {
            $activeAdminCount++;
        }
    } else {
        $totalUserCount++;
    }
    if (!$isAct) {
        $inactiveCount++;
    }
}
$totalAccounts = count($usersList);
?>

<div class="space-y-5">

  <!-- KPI Summary Strip -->
  <section aria-label="Ringkasan statistik akun" class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
    <div class="adm-stat-tile rounded-2xl p-4 flex items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 truncate">Total Akun Terdaftar</p>
        <p class="text-2xl font-bold font-mono adm-num text-slate-900 dark:text-white mt-1 leading-none"><?= $totalAccounts ?></p>
      </div>
      <span class="adm-sec-icon adm-sec-icon--slate" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      </span>
    </div>

    <div class="adm-stat-tile rounded-2xl p-4 flex items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 truncate">Administrator Aktif</p>
        <p class="text-2xl font-bold font-mono adm-num text-slate-900 dark:text-white mt-1 leading-none"><?= $activeAdminCount ?></p>
      </div>
      <span class="adm-sec-icon" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
      </span>
    </div>

    <div class="adm-stat-tile rounded-2xl p-4 flex items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 truncate">Petugas / Operator</p>
        <p class="text-2xl font-bold font-mono adm-num text-slate-900 dark:text-white mt-1 leading-none"><?= $totalUserCount ?></p>
      </div>
      <span class="adm-sec-icon adm-sec-icon--sky" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      </span>
    </div>

    <div class="adm-stat-tile rounded-2xl p-4 flex items-center justify-between gap-3">
      <div class="min-w-0">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 truncate">Status Nonaktif</p>
        <p class="text-2xl font-bold font-mono adm-num text-slate-900 dark:text-white mt-1 leading-none"><?= $inactiveCount ?></p>
      </div>
      <span class="adm-sec-icon adm-sec-icon--amber" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg>
      </span>
    </div>
  </section>

  <!-- Section 1: Daftar Terpadu Seluruh Akun Admin & User -->
  <section class="adm-panel rounded-2xl overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex flex-col xl:flex-row xl:items-center justify-between gap-3.5">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="4" rx="2"/><circle cx="12" cy="10" r="2"/><line x1="8" x2="16" y1="2" y2="2"/><path d="M8 18a4 4 0 0 1 8 0"/></svg>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 id="accountsTableHeading" class="text-sm font-bold text-slate-900 dark:text-white">Daftar Akun Admin &amp; User</h2>
            <span class="font-mono adm-num text-[11px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700/70">
              <?= $totalAccounts ?> Akun
            </span>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Kelola akun administrator &amp; operator lewat jendela modal saat dibutuhkan.</p>
        </div>
      </div>

      <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2.5 shrink-0">
        <!-- Quick Client Search -->
        <div class="relative w-full sm:w-52">
          <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input type="search" id="accountSearchInput" placeholder="Cari nama, username, NIP..." aria-label="Cari akun pengguna" class="control control-sm w-full pl-8 pr-3 text-xs" />
        </div>

        <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2">
          <div class="inline-flex items-center rounded-xl border border-slate-200 dark:border-slate-700/90 bg-slate-100/80 dark:bg-slate-900/70 p-0.5 text-[11px]" role="group" aria-label="Filter peran akun">
            <button type="button" class="acc-filter-btn px-2.5 py-1.5 rounded-lg font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-xs cursor-pointer transition" data-role-filter="ALL" aria-pressed="true">Semua</button>
            <button type="button" class="acc-filter-btn px-2.5 py-1.5 rounded-lg font-semibold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white cursor-pointer transition" data-role-filter="ADMIN" aria-pressed="false">Admin</button>
            <button type="button" class="acc-filter-btn px-2.5 py-1.5 rounded-lg font-semibold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white cursor-pointer transition" data-role-filter="USER" aria-pressed="false">User</button>
          </div>

          <button type="button" id="btnOpenSelfPassToolbar" class="adm-ghost-btn btn-open-self-password inline-flex items-center gap-1.5 h-9 px-3 rounded-xl text-xs font-semibold transition cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5 opacity-80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span>Ubah Sandi Saya</span>
          </button>

          <button type="button" id="btnOpenAddAccount" class="adm-accent-btn inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            <span>Tambah Akun</span>
          </button>
        </div>
      </div>
    </div>

    <div tabindex="0" role="region" aria-labelledby="accountsTableHeading" class="adm-table-wrap">
      <table class="w-full text-left text-xs" id="accountsTable">
        <thead>
          <tr class="text-slate-500 dark:text-slate-400 font-semibold text-[11px] uppercase tracking-wider">
            <th scope="col" class="py-3 px-4">Profil &amp; Identitas</th>
            <th scope="col" class="py-3 px-4">Role</th>
            <th scope="col" class="py-3 px-4">Jabatan / Pangkat</th>
            <th scope="col" class="py-3 px-4">Status</th>
            <th scope="col" class="py-3 px-4">Login Terakhir</th>
            <th scope="col" class="py-3 px-4 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
          <?php if (empty($usersList)): ?>
            <tr>
              <td colspan="6" class="py-10 text-center text-slate-400 text-xs">Belum ada akun pengguna terdaftar.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($usersList as $u):
              $uid = (string)($u['id'] ?? '');
              $uRole = strtoupper((string)($u['role'] ?? 'USER'));
              $uNama = (string)($u['nama'] ?? '');
              $uUsername = (string)($u['username'] ?? '');
              $uAvatarUrl = UserModel::resolveAvatarDisplayUrl((string)($u['avatar_url'] ?? ''));
              $uInitial = strtoupper(mb_substr($uNama !== '' ? $uNama : ($uUsername !== '' ? $uUsername : 'U'), 0, 1, 'UTF-8'));
              $isSelf = ($uid !== '' && $uid === $currentUserId);
              $isLastActiveAdmin = ($uRole === 'ADMIN' && !empty($u['is_active']) && $activeAdminCount <= 1);
              $canDelete = !$isSelf && !$isLastActiveAdmin;
              $searchBlob = strtolower(trim($uNama . ' ' . $uUsername . ' ' . ($u['nip'] ?? '') . ' ' . ($u['jabatan'] ?? '') . ' ' . ($u['pangkat'] ?? '')));
              $rowJson = json_encode([
                'id' => $uid,
                'username' => $uUsername,
                'nama' => $uNama,
                'nip' => (string)($u['nip'] ?? ''),
                'pangkat' => (string)($u['pangkat'] ?? ''),
                'jabatan' => (string)($u['jabatan'] ?? ''),
                'email' => (string)($u['email'] ?? ''),
                'no_hp' => (string)($u['no_hp'] ?? ''),
                'role' => $uRole,
                'is_active' => !empty($u['is_active']),
                'avatar_url' => $uAvatarUrl,
                'is_self' => $isSelf,
              ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            ?>
              <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/35 transition-colors" data-account-row="<?= e($uid) ?>" data-account-role="<?= e($uRole) ?>" data-account-search="<?= e($searchBlob) ?>">
                <td class="py-3.5 px-4">
                  <div class="flex items-center gap-3 min-w-0">
                    <div class="relative shrink-0">
                      <?php if ($uAvatarUrl !== ''): ?>
                        <img src="<?= e($uAvatarUrl) ?>" alt="Foto <?= e($uNama) ?>" class="w-9 h-9 rounded-xl object-cover border border-slate-200 dark:border-slate-700" />
                      <?php else: ?>
                        <div class="w-9 h-9 rounded-xl <?= $uRole === 'ADMIN' ? 'bg-orange-600' : 'bg-sky-600' ?> text-white flex items-center justify-center font-bold text-xs shadow-xs">
                          <?= e($uInitial) ?>
                        </div>
                      <?php endif; ?>
                      <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full ring-2 ring-white dark:ring-slate-900 <?= !empty($u['is_active']) ? 'bg-emerald-500' : 'bg-slate-400' ?>" aria-hidden="true"></span>
                    </div>
                    <div class="min-w-0">
                      <div class="flex items-center gap-1.5">
                        <span class="font-bold text-slate-900 dark:text-white truncate"><?= e($uNama) ?></span>
                        <?php if ($isSelf): ?>
                          <span class="px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25 text-[10px] font-bold shrink-0">SAYA</span>
                        <?php endif; ?>
                      </div>
                      <div class="text-[11px] font-mono adm-num text-slate-500 dark:text-slate-400 truncate">@<?= e($uUsername) ?><?= !empty($u['nip']) ? ' · ' . e((string)$u['nip']) : '' ?></div>
                    </div>
                  </div>
                </td>

                <td class="py-3.5 px-4 whitespace-nowrap">
                  <?php if ($uRole === 'ADMIN'): ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[10.5px] font-mono font-bold bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/30">
                      <svg class="w-3 h-3" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                      ADMIN
                    </span>
                  <?php else: ?>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[10.5px] font-mono font-semibold bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/30">
                      <svg class="w-3 h-3" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M20 21a8 8 0 0 0-16 0"/></svg>
                      USER
                    </span>
                  <?php endif; ?>
                </td>

                <td class="py-3.5 px-4">
                  <div class="text-slate-800 dark:text-slate-200 font-medium truncate max-w-[230px]"><?= e($u['jabatan'] ?: '-') ?></div>
                  <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[230px]"><?= e($u['pangkat'] ?: '-') ?></div>
                </td>

                <td class="py-3.5 px-4 whitespace-nowrap">
                  <?php if (!empty($u['is_active'])): ?>
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                      <span class="w-1.5 h-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                      <span>Aktif</span>
                    </span>
                  <?php else: ?>
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                      <span class="w-1.5 h-1.5 rounded-full bg-slate-400" aria-hidden="true"></span>
                      <span>Nonaktif</span>
                    </span>
                  <?php endif; ?>
                </td>

                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-400 font-mono adm-num text-[11px] whitespace-nowrap">
                  <?= !empty($u['last_login_at']) ? date('d/m/Y H:i', strtotime((string)$u['last_login_at'])) : 'Belum pernah' ?>
                </td>

                <td class="py-3.5 px-4 whitespace-nowrap text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <?php if ($isSelf): ?>
                      <button type="button"
                        class="adm-ghost-btn btn-open-self-password inline-flex items-center gap-1 h-8 px-2.5 rounded-lg text-[11px] font-semibold transition cursor-pointer"
                        title="Ubah kata sandi akun saya (dengan verifikasi sandi saat ini)">
                        <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Ubah Sandi</span>
                      </button>
                    <?php endif; ?>

                    <button type="button"
                      class="adm-ghost-btn inline-flex items-center gap-1 h-8 px-2.5 rounded-lg text-[11px] font-semibold transition cursor-pointer btn-edit-account"
                      data-account-json="<?= e((string)$rowJson) ?>">
                      <svg class="w-3.5 h-3.5 opacity-75" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                      <span>Edit</span>
                    </button>

                    <?php if ($canDelete): ?>
                      <form action="<?= BASE_URL ?>/admin.php?tab=admin&action=delete_account" method="POST" class="inline form-delete-account" data-delete-name="<?= e($uNama . ' (@' . $uUsername . ')') ?>">
                        <?= csrfInput() ?>
                        <input type="hidden" name="account_id" value="<?= e($uid) ?>" />
                        <button type="submit" class="inline-flex items-center gap-1 h-8 px-2.5 rounded-lg border border-rose-300/90 dark:border-rose-800/90 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-rose-700 dark:text-rose-300 text-[11px] font-semibold transition cursor-pointer">
                          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                          <span>Hapus</span>
                        </button>
                      </form>
                    <?php elseif (!$isSelf): ?>
                      <button type="button" disabled class="inline-flex items-center gap-1 h-8 px-2.5 rounded-lg border border-slate-200 dark:border-slate-800 text-slate-400 text-[11px] font-semibold opacity-50 cursor-not-allowed" title="Administrator aktif terakhir tidak dapat dihapus">
                        <span>Hapus</span>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <tr id="accountFilterEmptyRow" class="hidden">
              <td colspan="6" class="py-9 text-center text-slate-400 text-xs">Tidak ada akun yang cocok dengan filter atau kata kunci pencarian.</td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<!-- ========================================================================= -->
<!-- NATIVE MODAL 1: TAMBAH / EDIT AKUN ADMIN & USER                           -->
<!-- ========================================================================= -->
<dialog id="accountFormModal" class="adm-dialog" closedby="any" aria-labelledby="accountFormTitle">
  <div id="accountFormSection" class="flex flex-col max-h-[min(90dvh,800px)] overflow-hidden">
    <!-- Modal Header -->
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/></svg>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 id="accountFormTitle" class="text-sm font-bold text-slate-900 dark:text-white truncate">Tambah Akun Baru</h1>
            <span id="accountFormModeBadge" class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/25">MODE TAMBAH</span>
          </div>
          <p id="accountFormSubtitle" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Isi identitas, role akses, foto profil, dan kredensial login.</p>
        </div>
      </div>

      <button type="button" id="btnCloseAccountModal" class="adm-dialog-close" aria-label="Tutup jendela tambah atau edit akun">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <!-- Modal Form + Scrollable Body -->
    <form id="formManageAccount" action="<?= BASE_URL ?>/admin.php?tab=admin&action=create_account" method="POST" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <?= csrfInput() ?>
      <input type="hidden" id="inputAccountId" name="account_id" value="" />

      <div class="p-5 sm:p-6 space-y-5 overflow-y-auto flex-1">
        <!-- Foto Profil Upload + Live Preview -->
        <div class="adm-subcard rounded-xl p-4 flex flex-wrap items-center gap-4">
          <div class="w-16 h-16 rounded-2xl overflow-hidden border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 flex items-center justify-center shrink-0 shadow-xs">
            <img id="accountAvatarPreviewImg" src="" alt="Preview Foto Profil" class="hidden w-full h-full object-cover" />
            <span id="accountAvatarPreviewInitial" class="text-lg font-bold text-slate-500 dark:text-slate-300">U</span>
          </div>
          <div class="flex-1 min-w-[200px] space-y-1.5">
            <div class="text-xs font-bold text-slate-900 dark:text-white">Foto Profil Akun</div>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Format JPG, PNG, atau WebP. Akan tampil di header dan direktori pengguna.</p>
            <div class="flex flex-wrap items-center gap-2.5 pt-0.5">
              <label class="adm-ghost-btn inline-flex items-center gap-1.5 h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition">
                <svg class="w-3.5 h-3.5 opacity-80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
                <span>Pilih Foto</span>
                <input type="file" id="inputAccountAvatar" name="account_avatar" accept="image/jpeg,image/png,image/webp" class="hidden" />
              </label>
              <label id="wrapClearAccountAvatar" class="hidden inline-flex items-center gap-1.5 text-[11px] font-semibold text-rose-600 dark:text-rose-400 cursor-pointer">
                <input type="checkbox" id="chkClearAccountAvatar" name="clear_account_avatar" value="1" class="rounded border-slate-300 dark:border-slate-700 accent-rose-600" />
                <span>Hapus foto saat ini</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Group 1: Identitas & Kredensial -->
        <div class="space-y-3.5">
          <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Identitas &amp; Kredensial Login</div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label for="inputAccountNama" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nama Lengkap <span class="text-rose-500">*</span></label>
              <input id="inputAccountNama" name="account_nama" type="text" required maxlength="191" placeholder="Nama lengkap & gelar" class="control control-sm w-full font-semibold" />
            </div>

            <div class="space-y-1.5">
              <label for="selectAccountRole" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Role Akses <span class="text-rose-500">*</span></label>
              <select id="selectAccountRole" name="account_role" class="control control-sm w-full font-semibold cursor-pointer">
                <option value="USER">USER (Petugas Siaga / Operator)</option>
                <option value="ADMIN">ADMIN (Administrator)</option>
              </select>
            </div>

            <div class="space-y-1.5">
              <label for="inputAccountUsername" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Username Login <span class="text-rose-500">*</span></label>
              <input id="inputAccountUsername" name="account_username" type="text" required maxlength="50" autocomplete="off" placeholder="Contoh: petugas1" class="control control-sm w-full font-mono font-bold" />
            </div>

            <!-- Contextual Password Slot (Tambah Akun / Edit Akun Orang Lain) -->
            <div id="wrapAccountPasswordField" class="space-y-1.5">
              <label for="inputAccountPassword" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                <span id="accountPassLabelText">Kata Sandi</span> <span id="accountPassReqMark" class="text-rose-500">*</span>
              </label>
              <div class="relative">
                <input id="inputAccountPassword" name="account_password" type="password" minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" class="control control-sm w-full pr-10" />
                <button type="button" class="adm-pass-toggle absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer" data-target="inputAccountPassword" aria-label="Tampilkan atau sembunyikan kata sandi">
                  <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </div>

            <!-- Contextual Self-Account Security Redirect (Edit Akun Sendiri) -->
            <div id="wrapSelfPasswordNotice" class="hidden space-y-1.5">
              <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Kata Sandi Akun Saya</span>
              <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3 py-2 flex items-center justify-between gap-2 min-h-[38px]">
                <span class="text-[11px] text-emerald-800 dark:text-emerald-200 leading-tight">Verifikasi sandi lama diperlukan.</span>
                <button type="button" id="btnSwitchToSelfPassModal" class="adm-ghost-btn h-7 px-2.5 rounded-lg text-[11px] font-bold shrink-0 cursor-pointer">
                  Ubah Sandi &rarr;
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Group 2: Kedinasan & Kontak -->
        <div class="space-y-3.5 pt-2 border-t border-slate-100 dark:border-slate-800/90">
          <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Profil Kedinasan &amp; Kontak</div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="space-y-1.5">
              <label for="inputAccountNip" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">NIP</label>
              <input id="inputAccountNip" name="account_nip" type="text" maxlength="50" placeholder="199501012020121001" class="control control-sm w-full font-mono adm-num" />
            </div>

            <div class="space-y-1.5">
              <label for="inputAccountPangkat" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Pangkat / Golongan</label>
              <input id="inputAccountPangkat" name="account_pangkat" type="text" maxlength="100" placeholder="PENGATUR (II/c)" class="control control-sm w-full" />
            </div>

            <div class="sm:col-span-2 space-y-1.5">
              <label for="inputAccountJabatan" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Jabatan Kedinasan</label>
              <input id="inputAccountJabatan" name="account_jabatan" type="text" maxlength="191" placeholder="Operator Komunikasi & Petugas Siaga SAR" class="control control-sm w-full" />
            </div>

            <div class="space-y-1.5">
              <label for="inputAccountEmail" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Email</label>
              <input id="inputAccountEmail" name="account_email" type="email" maxlength="191" placeholder="nama@basarnas.go.id" class="control control-sm w-full" />
            </div>

            <div class="space-y-1.5">
              <label for="inputAccountNoHp" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nomor HP / WA</label>
              <input id="inputAccountNoHp" name="account_no_hp" type="text" maxlength="50" placeholder="0811-4091-115" class="control control-sm w-full font-mono adm-num" />
            </div>
          </div>
        </div>

        <label class="adm-subcard rounded-xl px-3.5 py-2.5 inline-flex items-center gap-2.5 w-full text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
          <input type="checkbox" id="chkAccountActive" name="account_is_active" value="1" checked class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-orange-600 cursor-pointer shrink-0" />
          <span>Akun Aktif (diizinkan masuk ke sistem)</span>
        </label>
      </div>

      <!-- Modal Footer -->
      <div class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50 flex items-center justify-end gap-2.5 shrink-0">
        <button type="button" id="btnCancelEditAccount" class="adm-ghost-btn inline-flex items-center justify-center h-9 px-4 rounded-xl text-xs font-semibold transition cursor-pointer">
          Batal
        </button>
        <button type="submit" id="btnSubmitAccount" class="adm-accent-btn inline-flex items-center justify-center gap-2 h-9 px-5 rounded-xl font-bold text-xs transition cursor-pointer">
          Tambah Akun
        </button>
      </div>
    </form>
  </div>
</dialog>

<!-- ========================================================================= -->
<!-- NATIVE MODAL 2: UBAH KATA SANDI ADMIN YANG SEDANG LOGIN (VERIFIKASI LAMA) -->
<!-- ========================================================================= -->
<dialog id="selfPasswordModal" class="adm-dialog adm-dialog--sm" closedby="any" aria-labelledby="selfPasswordModalTitle">
  <div class="flex flex-col max-h-[min(90dvh,640px)] overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon adm-sec-icon--emerald" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </span>
        <div class="min-w-0">
          <h1 id="selfPasswordModalTitle" class="text-sm font-bold text-slate-900 dark:text-white truncate">Ubah Kata Sandi Saya</h1>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">Akun aktif: <span class="font-mono font-semibold text-slate-700 dark:text-slate-300">@<?= e((string)($currentUser['username'] ?? 'admin')) ?></span></p>
        </div>
      </div>

      <button type="button" id="btnCloseSelfPassModal" class="adm-dialog-close" aria-label="Tutup jendela ubah kata sandi">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <form id="formChangeSelfPass" action="<?= BASE_URL ?>/admin.php?tab=admin&action=change_admin_pass" method="POST" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <?= csrfInput() ?>
      <div class="p-5 space-y-4 overflow-y-auto flex-1">
        <div class="space-y-1.5">
          <label for="adminOldPass" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Kata Sandi Saat Ini <span class="text-rose-500">*</span></label>
          <div class="relative">
            <input id="adminOldPass" type="password" name="old_password" required autocomplete="current-password" placeholder="Masukkan kata sandi lama" class="control control-sm w-full pr-10" />
            <button type="button" class="adm-pass-toggle absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer" data-target="adminOldPass" aria-label="Tampilkan atau sembunyikan kata sandi saat ini">
              <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <div class="space-y-1.5">
          <label for="adminNewPass" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Kata Sandi Baru <span class="text-rose-500">*</span></label>
          <div class="relative">
            <input id="adminNewPass" type="password" name="new_password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" class="control control-sm w-full pr-10" />
            <button type="button" class="adm-pass-toggle absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer" data-target="adminNewPass" aria-label="Tampilkan atau sembunyikan kata sandi baru">
              <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <div class="space-y-1.5">
          <label for="adminConfirmPass" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Konfirmasi Sandi Baru <span class="text-rose-500">*</span></label>
          <div class="relative">
            <input id="adminConfirmPass" type="password" name="confirm_password" required minlength="8" autocomplete="new-password" placeholder="Ulangi kata sandi baru" class="control control-sm w-full pr-10" />
            <button type="button" class="adm-pass-toggle absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer" data-target="adminConfirmPass" aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi baru">
              <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
          Gunakan minimal 8 karakter dengan kombinasi huruf besar, huruf kecil, dan angka untuk menjaga keamanan akun administrator.
        </p>
      </div>

      <div class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50 flex items-center justify-end gap-2.5 shrink-0">
        <button type="button" id="btnCancelSelfPass" class="adm-ghost-btn inline-flex items-center justify-center h-9 px-4 rounded-xl text-xs font-semibold transition cursor-pointer">
          Batal
        </button>
        <button type="submit" class="adm-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-xl font-bold text-xs transition cursor-pointer">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          <span>Perbarui Kata Sandi</span>
        </button>
      </div>
    </form>
  </div>
</dialog>

<script>
(function() {
  const CREATE_URL = <?= jsonSafe(BASE_URL . '/admin.php?tab=admin&action=create_account') ?>;
  const UPDATE_URL = <?= jsonSafe(BASE_URL . '/admin.php?tab=admin&action=update_account') ?>;

  const accountModal = document.getElementById('accountFormModal');
  const selfPassModal = document.getElementById('selfPasswordModal');
  const form = document.getElementById('formManageAccount');
  const selfPassForm = document.getElementById('formChangeSelfPass');
  const formTitle = document.getElementById('accountFormTitle');
  const formSubtitle = document.getElementById('accountFormSubtitle');
  const formModeBadge = document.getElementById('accountFormModeBadge');
  const btnCloseAccountModal = document.getElementById('btnCloseAccountModal');
  const btnCancelEdit = document.getElementById('btnCancelEditAccount');
  const btnOpenAdd = document.getElementById('btnOpenAddAccount');
  const btnCloseSelfPassModal = document.getElementById('btnCloseSelfPassModal');
  const btnCancelSelfPass = document.getElementById('btnCancelSelfPass');
  const btnSwitchToSelfPass = document.getElementById('btnSwitchToSelfPassModal');
  const btnSubmit = document.getElementById('btnSubmitAccount');
  const inputId = document.getElementById('inputAccountId');
  const inputNama = document.getElementById('inputAccountNama');
  const selectRole = document.getElementById('selectAccountRole');
  const inputUsername = document.getElementById('inputAccountUsername');
  const wrapPasswordField = document.getElementById('wrapAccountPasswordField');
  const wrapSelfPassNotice = document.getElementById('wrapSelfPasswordNotice');
  const passLabelText = document.getElementById('accountPassLabelText');
  const inputPassword = document.getElementById('inputAccountPassword');
  const passReqMark = document.getElementById('accountPassReqMark');
  const inputNip = document.getElementById('inputAccountNip');
  const inputPangkat = document.getElementById('inputAccountPangkat');
  const inputJabatan = document.getElementById('inputAccountJabatan');
  const inputEmail = document.getElementById('inputAccountEmail');
  const inputNoHp = document.getElementById('inputAccountNoHp');
  const chkActive = document.getElementById('chkAccountActive');
  const inputAvatar = document.getElementById('inputAccountAvatar');
  const avatarImg = document.getElementById('accountAvatarPreviewImg');
  const avatarInitial = document.getElementById('accountAvatarPreviewInitial');
  const wrapClearAvatar = document.getElementById('wrapClearAccountAvatar');
  const chkClearAvatar = document.getElementById('chkClearAccountAvatar');
  const searchInput = document.getElementById('accountSearchInput');
  const emptyFilterRow = document.getElementById('accountFilterEmptyRow');
  const adminOldPass = document.getElementById('adminOldPass');

  let activeRoleFilter = 'ALL';

  // Progressive light-dismiss fallback for browsers without native dialog[closedby="any"] (e.g. Safari)
  function attachLightDismissFallback(dlg) {
    if (!dlg || ('closedBy' in HTMLDialogElement.prototype)) return;
    let pressedOutside = false;
    const isOutside = function(e) {
      const r = dlg.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    dlg.addEventListener('pointerdown', function(e) { pressedOutside = isOutside(e); });
    dlg.addEventListener('pointerup', function(e) { if (pressedOutside && isOutside(e)) dlg.close(); });
  }
  attachLightDismissFallback(accountModal);
  attachLightDismissFallback(selfPassModal);

  function openModalDialog(dlg) {
    if (!dlg) return;
    if (typeof dlg.showModal === 'function') {
      if (!dlg.open) dlg.showModal();
    } else {
      dlg.setAttribute('open', '');
    }
  }

  function closeModalDialog(dlg) {
    if (!dlg || !dlg.open) return;
    if (typeof dlg.close === 'function') {
      dlg.close();
    } else {
      dlg.removeAttribute('open');
    }
  }

  function applyAccountFilters() {
    const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
    let visibleCount = 0;
    document.querySelectorAll('[data-account-row]').forEach(function(tr) {
      const r = tr.getAttribute('data-account-role') || '';
      const blob = tr.getAttribute('data-account-search') || '';
      const matchRole = activeRoleFilter === 'ALL' || r === activeRoleFilter;
      const matchQuery = q === '' || blob.indexOf(q) !== -1;
      const show = matchRole && matchQuery;
      tr.classList.toggle('hidden', !show);
      if (show) visibleCount++;
    });
    if (emptyFilterRow) {
      emptyFilterRow.classList.toggle('hidden', visibleCount > 0);
    }
  }

  function setAvatarPreview(url, nameStr) {
    const ch = ((nameStr || 'U').trim().charAt(0) || 'U').toUpperCase();
    if (avatarInitial) avatarInitial.textContent = ch;
    if (url) {
      avatarImg.src = url;
      avatarImg.classList.remove('hidden');
      avatarInitial.classList.add('hidden');
    } else {
      avatarImg.src = '';
      avatarImg.classList.add('hidden');
      avatarInitial.classList.remove('hidden');
    }
  }

  function resetToCreateMode() {
    form.action = CREATE_URL;
    inputId.value = '';
    inputNama.value = '';
    selectRole.value = 'USER';
    inputUsername.value = '';
    inputPassword.value = '';
    inputPassword.type = 'password';
    inputPassword.disabled = false;
    inputPassword.required = true;
    inputPassword.placeholder = 'Minimal 8 karakter';
    if (passLabelText) passLabelText.textContent = 'Kata Sandi';
    passReqMark.classList.remove('hidden');
    if (wrapPasswordField) wrapPasswordField.classList.remove('hidden');
    if (wrapSelfPassNotice) wrapSelfPassNotice.classList.add('hidden');
    inputNip.value = '';
    inputPangkat.value = '';
    inputJabatan.value = '';
    inputEmail.value = '';
    inputNoHp.value = '';
    chkActive.checked = true;
    inputAvatar.value = '';
    chkClearAvatar.checked = false;
    wrapClearAvatar.classList.add('hidden');
    setAvatarPreview('', 'U');
    formTitle.textContent = 'Tambah Akun Baru';
    if (formSubtitle) formSubtitle.textContent = 'Isi identitas, role akses, foto profil, dan kredensial login.';
    if (formModeBadge) {
      formModeBadge.textContent = 'MODE TAMBAH';
      formModeBadge.className = 'px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/25';
    }
    btnSubmit.textContent = 'Tambah Akun';
  }

  function loadAccountIntoEdit(acc) {
    const isSelf = !!acc.is_self;
    form.action = UPDATE_URL;
    inputId.value = acc.id || '';
    inputNama.value = acc.nama || '';
    selectRole.value = acc.role === 'ADMIN' ? 'ADMIN' : 'USER';
    inputUsername.value = acc.username || '';
    inputPassword.value = '';
    inputPassword.type = 'password';
    inputPassword.required = false;

    if (isSelf) {
      // Hindari duplikasi form ganti sandi untuk akun admin sendiri
      inputPassword.disabled = true;
      if (wrapPasswordField) wrapPasswordField.classList.add('hidden');
      if (wrapSelfPassNotice) wrapSelfPassNotice.classList.remove('hidden');
    } else {
      inputPassword.disabled = false;
      inputPassword.placeholder = 'Kosongkan jika sandi tidak diubah';
      if (passLabelText) passLabelText.textContent = 'Setel Ulang Sandi (Opsional)';
      passReqMark.classList.add('hidden');
      if (wrapPasswordField) wrapPasswordField.classList.remove('hidden');
      if (wrapSelfPassNotice) wrapSelfPassNotice.classList.add('hidden');
    }

    inputNip.value = acc.nip || '';
    inputPangkat.value = acc.pangkat || '';
    inputJabatan.value = acc.jabatan || '';
    inputEmail.value = acc.email || '';
    inputNoHp.value = acc.no_hp || '';
    chkActive.checked = !!acc.is_active;
    inputAvatar.value = '';
    chkClearAvatar.checked = false;
    setAvatarPreview(acc.avatar_url || '', acc.nama || acc.username || 'U');
    wrapClearAvatar.classList.toggle('hidden', !acc.avatar_url);
    formTitle.textContent = 'Edit Akun: ' + (acc.nama || acc.username || '');
    if (formSubtitle) {
      formSubtitle.textContent = isSelf
        ? 'Perbarui profil kedinasan dan foto akun Anda yang sedang aktif.'
        : 'Perbarui profil, peran akses, status aktif, atau setel ulang sandi pengguna.';
    }
    if (formModeBadge) {
      formModeBadge.textContent = 'MODE EDIT';
      formModeBadge.className = 'px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30';
    }
    btnSubmit.textContent = 'Simpan Perubahan';
    openModalDialog(accountModal);
    inputNama.focus();
  }

  function openSelfPasswordModal() {
    if (selfPassForm) selfPassForm.reset();
    ['adminOldPass', 'adminNewPass', 'adminConfirmPass'].forEach(function(id) {
      const el = document.getElementById(id);
      if (el) el.type = 'password';
    });
    openModalDialog(selfPassModal);
    if (adminOldPass) adminOldPass.focus();
  }

  if (btnOpenAdd) {
    btnOpenAdd.addEventListener('click', function() {
      resetToCreateMode();
      openModalDialog(accountModal);
      inputNama.focus();
    });
  }
  if (btnCloseAccountModal) btnCloseAccountModal.addEventListener('click', function() { closeModalDialog(accountModal); });
  if (btnCancelEdit) btnCancelEdit.addEventListener('click', function() { closeModalDialog(accountModal); });
  if (btnCloseSelfPassModal) btnCloseSelfPassModal.addEventListener('click', function() { closeModalDialog(selfPassModal); });
  if (btnCancelSelfPass) btnCancelSelfPass.addEventListener('click', function() { closeModalDialog(selfPassModal); });

  if (btnSwitchToSelfPass) {
    btnSwitchToSelfPass.addEventListener('click', function() {
      closeModalDialog(accountModal);
      openSelfPasswordModal();
    });
  }

  document.querySelectorAll('.btn-open-self-password').forEach(function(btn) {
    btn.addEventListener('click', openSelfPasswordModal);
  });

  if (accountModal) {
    accountModal.addEventListener('close', function() {
      accountModal.returnValue = '';
    });
  }
  if (selfPassModal) {
    selfPassModal.addEventListener('close', function() {
      selfPassModal.returnValue = '';
    });
  }

  if (inputAvatar) {
    inputAvatar.addEventListener('change', function() {
      const f = inputAvatar.files && inputAvatar.files[0];
      if (!f) return;
      const reader = new FileReader();
      reader.onload = function(ev) {
        setAvatarPreview(ev.target.result, inputNama.value || 'U');
        chkClearAvatar.checked = false;
      };
      reader.readAsDataURL(f);
    });
  }

  document.querySelectorAll('.adm-pass-toggle').forEach(function(btn) {
    btn.addEventListener('click', function() {
      const targetId = btn.getAttribute('data-target') || '';
      const inp = document.getElementById(targetId);
      if (!inp) return;
      const show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });

  document.querySelectorAll('.btn-edit-account').forEach(function(btn) {
    btn.addEventListener('click', function() {
      try {
        loadAccountIntoEdit(JSON.parse(btn.getAttribute('data-account-json') || '{}'));
      } catch (e) {}
    });
  });

  document.querySelectorAll('.form-delete-account').forEach(function(frm) {
    frm.addEventListener('submit', function(ev) {
      const nm = frm.getAttribute('data-delete-name') || 'akun ini';
      if (!window.confirm('Hapus ' + nm + ' secara permanen?')) {
        ev.preventDefault();
      }
    });
  });

  document.querySelectorAll('.acc-filter-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
      activeRoleFilter = btn.getAttribute('data-role-filter') || 'ALL';
      document.querySelectorAll('.acc-filter-btn').forEach(function(b) {
        const active = b === btn;
        b.setAttribute('aria-pressed', active ? 'true' : 'false');
        b.className = active
          ? 'acc-filter-btn px-2.5 py-1.5 rounded-lg font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-xs cursor-pointer transition'
          : 'acc-filter-btn px-2.5 py-1.5 rounded-lg font-semibold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-white cursor-pointer transition';
      });
      applyAccountFilters();
    });
  });

  if (searchInput) {
    searchInput.addEventListener('input', applyAccountFilters);
  }

  resetToCreateMode();
})();
</script>
