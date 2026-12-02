<?php
/**
 * QR-SAR - Admin Tab Partial: Pengaturan Multi-API Key & Model Asisten AI (Gemini & DeepSeek)
 * Berlaku untuk penyusunan & perapian teks AI pada Laporan Awal dan LAPBANG.
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$aiKeys = is_array($aiConfig['keys'] ?? null) ? $aiConfig['keys'] : [];
$aiProviders = is_array($aiConfig['providers'] ?? null) ? $aiConfig['providers'] : AiConfigService::PROVIDERS;
$defaultKeyId = (string)($aiConfig['default_key_id'] ?? '');
$autoFallback = !array_key_exists('auto_fallback', $aiConfig) || (bool)$aiConfig['auto_fallback'];
$activeDefault = $aiConfig['active_default'] ?? null;
$envFallbacks = is_array($aiConfig['env_fallbacks'] ?? null) ? $aiConfig['env_fallbacks'] : [];
?>

<div class="space-y-5">
  <!-- Section 1: Ringkasan Default Aktif & Auto-Fallback -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-5">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3.5 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <div class="flex items-start gap-3 min-w-0">
        <span class="adm-sec-icon" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/></svg>
        </span>
        <div class="min-w-0">
          <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pengaturan Default Asisten AI</h2>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Menentukan API Key dan model utama untuk penyusunan teks otomatis Laporan Awal dan LAPBANG.</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <?php if (is_array($activeDefault)): ?>
          <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-xs">
            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" aria-hidden="true"></span>
            <span class="font-bold text-emerald-700 dark:text-emerald-300"><?= e((string)$activeDefault['provider_label']) ?></span>
            <span class="font-mono text-[11px] text-slate-600 dark:text-slate-300"><?= e((string)$activeDefault['model']) ?></span>
          </div>
        <?php else: ?>
          <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-500/10 border border-amber-500/25 text-xs text-amber-700 dark:text-amber-300 font-semibold">
            <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0" aria-hidden="true"></span>
            <span><?= !empty($envFallbacks) ? 'Memakai Cadangan ' . e(implode(', ', $envFallbacks)) : 'Belum Ada API Key Aktif' ?></span>
          </div>
        <?php endif; ?>
        <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 text-[10.5px] font-mono font-semibold text-slate-600 dark:text-slate-300" title="Seluruh API Key dienkripsi di database menggunakan AES-256-GCM">
          <svg class="w-3 h-3 text-emerald-500" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          AES-256-GCM
        </span>
      </div>
    </div>

    <form action="<?= BASE_URL ?>/admin.php?tab=ai&action=save_ai_preferences" method="POST" class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
      <?= csrfInput() ?>
      <div class="lg:col-span-6 space-y-1.5">
        <label for="aiDefaultKeySelect" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">API Key &amp; Model Default</label>
        <select id="aiDefaultKeySelect" name="default_key_id" class="control control-sm w-full font-semibold cursor-pointer" <?= empty($aiKeys) ? 'disabled' : '' ?>>
          <?php if (empty($aiKeys)): ?>
            <option value="">Tambahkan minimal 1 API Key di bawah</option>
          <?php else: ?>
            <?php foreach ($aiKeys as $k): ?>
              <option value="<?= e((string)$k['id']) ?>" <?= $k['id'] === $defaultKeyId ? 'selected' : '' ?>>
                [<?= e((string)$k['provider_badge']) ?>] <?= e((string)$k['label']) ?> &mdash; <?= e((string)$k['model']) ?><?= empty($k['enabled']) ? ' (Nonaktif)' : '' ?>
              </option>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </div>

      <div class="lg:col-span-4">
        <label class="adm-subcard rounded-xl px-3.5 h-9 inline-flex items-center gap-2.5 w-full text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
          <input type="checkbox" id="chkAiAutoFallback" name="auto_fallback" value="1" <?= $autoFallback ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-orange-600 cursor-pointer shrink-0" />
          <span class="truncate">Auto-Fallback ke cadangan jika gagal</span>
        </label>
      </div>

      <div class="lg:col-span-2 flex justify-end">
        <button type="submit" id="btnSaveAiPrefs" class="adm-accent-btn w-full inline-flex items-center justify-center gap-1.5 h-9 px-4 rounded-xl font-bold text-xs transition cursor-pointer">
          <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          <span>Simpan Default</span>
        </button>
      </div>
    </form>
  </section>

  <!-- Section 2: Daftar API Key Tersimpan -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <div class="flex items-start gap-3 min-w-0">
        <span class="adm-sec-icon adm-sec-icon--sky" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar API Key Tersimpan</h2>
            <span class="font-mono adm-num text-[11px] font-semibold px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700/70">
              <?= count($aiKeys) ?> Profil
            </span>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Simpan lebih dari satu kunci (Google Gemini dan DeepSeek) untuk ketahanan operasional.</p>
        </div>
      </div>

      <button type="button" id="btnResetAiKeyForm" class="adm-accent-btn btn-open-add-ai-key inline-flex items-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0">
        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
        <span>Tambah API Key Baru</span>
      </button>
    </div>

    <?php if (empty($aiKeys)): ?>
      <div class="rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/30 p-8 text-center space-y-3">
        <div class="w-11 h-11 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 mx-auto flex items-center justify-center" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
        </div>
        <div class="space-y-1">
          <p class="text-xs font-bold text-slate-700 dark:text-slate-200">Belum ada profil API Key tersimpan</p>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 max-w-md mx-auto">Tambahkan API Key Google Gemini atau DeepSeek Anda untuk mengaktifkan penyusunan narasi otomatis.</p>
        </div>
        <div>
          <button type="button" class="adm-accent-soft btn-open-add-ai-key inline-flex items-center gap-1.5 h-9 px-4 rounded-xl text-xs font-bold transition cursor-pointer">
            <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
            <span>Tambah API Key Pertama</span>
          </button>
        </div>
      </div>
    <?php else: ?>
      <div id="aiKeyListContainer" class="space-y-3">
        <?php foreach ($aiKeys as $k):
          $isDef = !empty($k['is_default']);
          $isOn = !empty($k['enabled']);
          $provBadgeCls = $k['provider'] === 'deepseek'
            ? 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30'
            : 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/30';
        ?>
          <div class="rounded-xl border transition-colors <?= $isDef ? 'border-orange-500/55 bg-orange-500/[0.045] ring-1 ring-orange-500/15' : 'border-slate-200 dark:border-slate-800 bg-slate-50/40 dark:bg-slate-900/40 hover:border-slate-300 dark:hover:border-slate-700' ?> p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3.5" data-ai-key-card="<?= e((string)$k['id']) ?>">
            <div class="min-w-0 space-y-2">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded-md border text-[10px] font-mono font-bold <?= $provBadgeCls ?>"><?= e((string)$k['provider_badge']) ?></span>
                <span class="text-xs sm:text-[13px] font-bold text-slate-900 dark:text-white"><?= e((string)$k['label']) ?></span>
                <?php if ($isDef): ?>
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-orange-600 text-white text-[10px] font-bold tracking-wide">
                    <span class="w-1.5 h-1.5 rounded-full bg-white/90" aria-hidden="true"></span>
                    DEFAULT
                  </span>
                <?php endif; ?>
                <?php if (!$isOn): ?>
                  <span class="px-2 py-0.5 rounded-md bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400 text-[10px] font-bold">NONAKTIF</span>
                <?php endif; ?>
              </div>
              <div class="flex flex-wrap items-center gap-2 text-[11px] font-mono text-slate-500 dark:text-slate-400">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-700/80">
                  <span class="text-slate-400">Model:</span>
                  <strong class="text-slate-800 dark:text-slate-100"><?= e((string)$k['model']) ?></strong>
                </span>
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-700/80">
                  <span class="text-slate-400">Kunci:</span>
                  <strong class="text-slate-800 dark:text-slate-100"><?= e((string)$k['masked_key']) ?></strong>
                </span>
                <span class="ai-test-status text-[11px] font-sans" data-test-status-for="<?= e((string)$k['id']) ?>"></span>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
              <?php if (!$isDef): ?>
                <form action="<?= BASE_URL ?>/admin.php?tab=ai&action=set_default_ai_key" method="POST" class="inline">
                  <?= csrfInput() ?>
                  <input type="hidden" name="ai_key_id" value="<?= e((string)$k['id']) ?>" />
                  <button type="submit" class="h-8 px-2.5 rounded-lg border border-orange-500/40 bg-orange-500/10 hover:bg-orange-500/20 text-orange-700 dark:text-orange-300 text-[11px] font-bold transition cursor-pointer">
                    Jadikan Default
                  </button>
                </form>
              <?php endif; ?>

              <button type="button"
                class="adm-ghost-btn inline-flex items-center gap-1 h-8 px-2.5 rounded-lg text-[11px] font-semibold transition cursor-pointer btn-test-saved-ai-key"
                data-key-id="<?= e((string)$k['id']) ?>">
                Uji Koneksi
              </button>

              <button type="button"
                class="adm-ghost-btn inline-flex items-center gap-1 h-8 px-2.5 rounded-lg text-[11px] font-semibold transition cursor-pointer btn-edit-ai-key"
                data-key-json="<?= e(json_encode([
                  'id' => $k['id'],
                  'label' => $k['label'],
                  'provider' => $k['provider'],
                  'model' => $k['model'],
                  'enabled' => $k['enabled'],
                  'is_default' => $k['is_default'],
                  'masked_key' => $k['masked_key'],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>">
                Edit
              </button>

              <form action="<?= BASE_URL ?>/admin.php?tab=ai&action=delete_ai_key" method="POST" class="inline form-delete-ai-key" data-delete-label="<?= e((string)$k['label']) ?>">
                <?= csrfInput() ?>
                <input type="hidden" name="ai_key_id" value="<?= e((string)$k['id']) ?>" />
                <button type="submit" class="h-8 px-2.5 rounded-lg border border-rose-300/90 dark:border-rose-800/90 bg-rose-50 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/50 text-rose-700 dark:text-rose-300 text-[11px] font-semibold transition cursor-pointer">
                  Hapus
                </button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- ========================================================================= -->
<!-- NATIVE MODAL: TAMBAH / EDIT API KEY ASISTEN AI                            -->
<!-- ========================================================================= -->
<dialog id="aiKeyFormModal" class="adm-dialog adm-dialog--md" closedby="any" aria-labelledby="aiFormHeading">
  <div id="aiKeyFormSection" class="flex flex-col max-h-[min(90dvh,760px)] overflow-hidden">
    <!-- Modal Header -->
    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 flex items-center justify-between gap-3 shrink-0">
      <div class="flex items-center gap-3 min-w-0">
        <span class="adm-sec-icon adm-sec-icon--emerald" aria-hidden="true">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a2.121 2.121 0 1 1 3 3L12 15l-4 1 1-4Z"/></svg>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 id="aiFormHeading" class="text-sm font-bold text-slate-900 dark:text-white truncate">Tambah API Key AI</h1>
            <span id="aiFormModeBadge" class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/25">MODE TAMBAH</span>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Uji koneksi terlebih dahulu untuk memastikan model aktif dan kuota tersedia.</p>
        </div>
      </div>

      <button type="button" id="btnCloseAiKeyModal" class="adm-dialog-close" aria-label="Tutup jendela tambah atau edit API Key AI">
        <svg class="w-4 h-4" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
      </button>
    </div>

    <form id="formSaveAiKey" action="<?= BASE_URL ?>/admin.php?tab=ai&action=save_ai_key" method="POST" class="flex flex-col flex-1 min-h-0 overflow-hidden">
      <?= csrfInput() ?>
      <input type="hidden" id="inputAiKeyId" name="ai_key_id" value="" />

      <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1.5">
            <label for="inputAiLabel" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nama / Label Profil <span class="text-rose-500">*</span></label>
            <input id="inputAiLabel" type="text" name="ai_label" required maxlength="80" placeholder="Contoh: DeepSeek Utama atau Gemini KPP" class="control control-sm w-full font-semibold" />
          </div>

          <div class="space-y-1.5">
            <label for="selectAiProvider" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Provider AI <span class="text-rose-500">*</span></label>
            <select id="selectAiProvider" name="ai_provider" class="control control-sm w-full font-semibold cursor-pointer">
              <?php foreach ($aiProviders as $pKey => $pMeta): ?>
                <option value="<?= e($pKey) ?>"><?= e((string)$pMeta['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="sm:col-span-2 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <label for="selectAiModelPreset" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Model AI <span class="text-rose-500">*</span></label>
              <span id="aiModelsLiveBadge" class="hidden text-[10px] font-mono font-bold px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"></span>
            </div>
            <div class="flex items-center gap-2">
              <select id="selectAiModelPreset" name="ai_model_preset" class="control control-sm flex-1 min-w-0 font-mono text-xs font-semibold cursor-pointer"></select>
              <button type="button" id="btnFetchAiModels" class="adm-ghost-btn h-9 px-3 rounded-xl text-[11px] font-semibold shrink-0 cursor-pointer" title="Ambil seluruh daftar model langsung dari API Key Anda">
                Muat Model API
              </button>
            </div>
          </div>

          <div id="wrapAiModelCustom" class="sm:col-span-2 space-y-1.5 hidden">
            <label for="inputAiModelCustom" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">ID Model Kustom <span class="text-rose-500">*</span></label>
            <input id="inputAiModelCustom" type="text" name="ai_model_custom" maxlength="80" placeholder="Contoh: gemini-3.8-flash / deepseek-chat" class="control control-sm w-full font-mono text-xs" />
          </div>

          <div class="sm:col-span-2 space-y-1.5">
            <label for="inputAiApiKey" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">API Key <span id="aiKeyRequiredMark" class="text-rose-500">*</span></label>
            <div class="flex items-center gap-2">
              <input id="inputAiApiKey" type="password" name="ai_api_key" autocomplete="new-password" placeholder="AIzaSy..." class="control control-sm flex-1 font-mono text-xs" />
              <button type="button" id="btnToggleAiKeyVis" class="adm-ghost-btn h-9 px-3.5 rounded-xl text-xs font-semibold shrink-0 cursor-pointer">Lihat</button>
            </div>
            <p id="aiKeyEditHint" class="hidden text-[11px] text-slate-500 dark:text-slate-400 mt-1">Kosongkan bila tidak ingin mengganti API Key yang tersimpan.</p>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
          <label class="adm-subcard rounded-xl px-3.5 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
            <input type="checkbox" id="chkAiSetDefault" name="ai_set_default" value="1" <?= empty($aiKeys) ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-orange-600 cursor-pointer shrink-0" />
            <span>Jadikan API Key Default</span>
          </label>

          <label class="adm-subcard rounded-xl px-3.5 py-2.5 inline-flex items-center gap-2.5 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
            <input type="checkbox" id="chkAiEnabled" name="ai_enabled" value="1" checked class="w-4 h-4 rounded border-slate-300 dark:border-slate-700 accent-orange-600 cursor-pointer shrink-0" />
            <span>Aktif (default / cadangan)</span>
          </label>
        </div>

        <div id="aiFormTestResult" class="hidden rounded-xl px-3.5 py-2.5 text-xs font-semibold"></div>
      </div>

      <!-- Modal Footer -->
      <div class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/50 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
        <button type="button" id="btnTestFormAiKey" class="adm-ghost-btn inline-flex items-center justify-center gap-1.5 h-9 px-3.5 rounded-xl text-xs font-semibold transition cursor-pointer">
          Uji Koneksi
        </button>

        <div class="flex items-center gap-2">
          <button type="button" id="btnCancelEditAiKey" class="adm-ghost-btn inline-flex items-center justify-center h-9 px-4 rounded-xl text-xs font-semibold transition cursor-pointer">
            Batal
          </button>
          <button type="submit" id="btnSubmitAiKey" class="adm-accent-btn inline-flex items-center justify-center gap-1.5 h-9 px-5 rounded-xl font-bold text-xs transition cursor-pointer">
            Simpan API Key
          </button>
        </div>
      </div>
    </form>
  </div>
</dialog>

<script>
(function() {
  const PROVIDERS = <?= jsonSafe($aiProviders) ?>;
  const TEST_ENDPOINT = <?= jsonSafe(BASE_URL . '/api/index.php?path=/ai/test-key') ?>;
  const LIST_MODELS_ENDPOINT = <?= jsonSafe(BASE_URL . '/api/index.php?path=/ai/list-models') ?>;

  const aiKeyModal = document.getElementById('aiKeyFormModal');
  const formHeading = document.getElementById('aiFormHeading');
  const formModeBadge = document.getElementById('aiFormModeBadge');
  const btnCloseModal = document.getElementById('btnCloseAiKeyModal');
  const btnCancelEdit = document.getElementById('btnCancelEditAiKey');
  const inputId = document.getElementById('inputAiKeyId');
  const inputLabel = document.getElementById('inputAiLabel');
  const selectProvider = document.getElementById('selectAiProvider');
  const selectModelPreset = document.getElementById('selectAiModelPreset');
  const btnFetchModels = document.getElementById('btnFetchAiModels');
  const liveModelsBadge = document.getElementById('aiModelsLiveBadge');
  const wrapModelCustom = document.getElementById('wrapAiModelCustom');
  const inputModelCustom = document.getElementById('inputAiModelCustom');
  const inputApiKey = document.getElementById('inputAiApiKey');
  const btnToggleVis = document.getElementById('btnToggleAiKeyVis');
  const keyReqMark = document.getElementById('aiKeyRequiredMark');
  const keyEditHint = document.getElementById('aiKeyEditHint');
  const chkDefault = document.getElementById('chkAiSetDefault');
  const chkEnabled = document.getElementById('chkAiEnabled');
  const btnSubmit = document.getElementById('btnSubmitAiKey');
  const btnTestForm = document.getElementById('btnTestFormAiKey');
  const formTestResult = document.getElementById('aiFormTestResult');

  // Progressive light-dismiss fallback for browsers without native dialog[closedby="any"] (e.g. Safari)
  if (aiKeyModal && !('closedBy' in HTMLDialogElement.prototype)) {
    let pressedOutside = false;
    const isOutside = function(e) {
      const r = aiKeyModal.getBoundingClientRect();
      return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    aiKeyModal.addEventListener('pointerdown', function(e) { pressedOutside = isOutside(e); });
    aiKeyModal.addEventListener('pointerup', function(e) { if (pressedOutside && isOutside(e)) aiKeyModal.close(); });
  }

  function openAiModal() {
    if (!aiKeyModal) return;
    if (typeof aiKeyModal.showModal === 'function') {
      if (!aiKeyModal.open) aiKeyModal.showModal();
    } else {
      aiKeyModal.setAttribute('open', '');
    }
  }

  function closeAiModal() {
    if (!aiKeyModal || !aiKeyModal.open) return;
    if (typeof aiKeyModal.close === 'function') {
      aiKeyModal.close();
    } else {
      aiKeyModal.removeAttribute('open');
    }
  }

  function getCsrfToken() {
    const inp = document.querySelector('#formSaveAiKey input[name="csrf_token"]');
    return (inp && inp.value) || window.CSRF_TOKEN || '';
  }

  function renderModelOptions(listItems, selectedModel, isLive) {
    if (!selectModelPreset) return;
    selectModelPreset.innerHTML = '';
    let matched = false;

    listItems.forEach(function(item) {
      const opt = document.createElement('option');
      opt.value = item.id;
      opt.textContent = item.label && item.label !== item.id ? (item.id + ' - ' + item.label) : item.id;
      if (selectedModel && selectedModel === item.id) {
        opt.selected = true;
        matched = true;
      }
      selectModelPreset.appendChild(opt);
    });

    const customOpt = document.createElement('option');
    customOpt.value = '__custom__';
    customOpt.textContent = 'Model Kustom (ketik manual)...';
    if (selectedModel && !matched) {
      customOpt.selected = true;
    }
    selectModelPreset.appendChild(customOpt);

    if (selectedModel && !matched) {
      wrapModelCustom.classList.remove('hidden');
      inputModelCustom.value = selectedModel;
    } else {
      wrapModelCustom.classList.add('hidden');
      inputModelCustom.value = '';
    }

    if (liveModelsBadge) {
      if (isLive && listItems.length > 0) {
        liveModelsBadge.textContent = listItems.length + ' model live API';
        liveModelsBadge.classList.remove('hidden');
      } else {
        liveModelsBadge.classList.add('hidden');
      }
    }
  }

  function populateModels(provider, selectedModel) {
    const p = PROVIDERS[provider] || PROVIDERS.gemini;
    if (!p) return;
    const models = p.models || {};
    const items = Object.keys(models).map(function(mId) {
      return { id: mId, label: models[mId] };
    });
    renderModelOptions(items, selectedModel, false);
    if (inputApiKey && !inputId.value) {
      inputApiKey.placeholder = p.placeholder || 'Tempel API Key...';
    }
  }

  async function fetchLiveModelsForForm(silent) {
    const provider = selectProvider.value;
    const apiKey = inputApiKey.value.trim();
    const keyId = inputId.value.trim();
    const currentSelected = selectModelPreset.value === '__custom__'
      ? inputModelCustom.value.trim()
      : selectModelPreset.value;

    if (!apiKey && !keyId) {
      if (!silent) {
        formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-300';
        formTestResult.textContent = 'Masukkan API Key atau klik Edit pada kunci tersimpan terlebih dahulu untuk memuat semua model dari akun Anda.';
        formTestResult.classList.remove('hidden');
      }
      return;
    }

    const origText = btnFetchModels ? btnFetchModels.textContent : 'Muat Model API';
    if (btnFetchModels) {
      btnFetchModels.disabled = true;
      btnFetchModels.textContent = 'Memuat...';
    }
    try {
      const resp = await fetch(LIST_MODELS_ENDPOINT, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': getCsrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          csrf_token: getCsrfToken(),
          key_id: keyId,
          provider: provider,
          api_key: apiKey,
        }),
      });
      const res = await resp.json().catch(function() { return null; });
      if (res && res.success && Array.isArray(res.models) && res.models.length > 0) {
        renderModelOptions(res.models, currentSelected, true);
        if (!silent) {
          formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300';
          formTestResult.textContent = 'Berhasil memuat ' + res.models.length + ' model teks langsung dari akun ' + (PROVIDERS[provider] ? PROVIDERS[provider].label : provider) + ' Anda.';
          formTestResult.classList.remove('hidden');
        }
      } else if (!silent) {
        const msg = (res && (res.error || res.message)) || 'Gagal mengambil daftar model dari server provider.';
        formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300';
        formTestResult.textContent = msg;
        formTestResult.classList.remove('hidden');
      }
    } catch (e) {
      if (!silent) {
        formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300';
        formTestResult.textContent = 'Gagal terhubung saat mengambil daftar model.';
        formTestResult.classList.remove('hidden');
      }
    } finally {
      if (btnFetchModels) {
        btnFetchModels.disabled = false;
        btnFetchModels.textContent = origText;
      }
    }
  }

  function resetFormToAdd() {
    inputId.value = '';
    inputLabel.value = '';
    selectProvider.value = 'gemini';
    populateModels('gemini', '');
    inputApiKey.value = '';
    inputApiKey.type = 'password';
    if (btnToggleVis) btnToggleVis.textContent = 'Lihat';
    keyReqMark.classList.remove('hidden');
    keyEditHint.classList.add('hidden');
    chkEnabled.checked = true;
    chkDefault.checked = <?= empty($aiKeys) ? 'true' : 'false' ?>;
    formHeading.textContent = 'Tambah API Key AI';
    if (formModeBadge) {
      formModeBadge.textContent = 'MODE TAMBAH';
      formModeBadge.className = 'px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-orange-500/15 text-orange-700 dark:text-orange-300 border border-orange-500/25';
    }
    btnSubmit.textContent = 'Simpan API Key';
    formTestResult.classList.add('hidden');
  }

  function loadIntoEdit(item) {
    inputId.value = item.id || '';
    inputLabel.value = item.label || '';
    selectProvider.value = item.provider || 'gemini';
    populateModels(selectProvider.value, item.model || '');
    inputApiKey.value = '';
    inputApiKey.type = 'password';
    if (btnToggleVis) btnToggleVis.textContent = 'Lihat';
    inputApiKey.placeholder = 'Tersimpan: ' + (item.masked_key || '******') + ' (kosongkan jika tetap)';
    keyReqMark.classList.add('hidden');
    keyEditHint.classList.remove('hidden');
    chkDefault.checked = !!item.is_default;
    chkEnabled.checked = !!item.enabled;
    formHeading.textContent = 'Edit API Key: ' + (item.label || '');
    if (formModeBadge) {
      formModeBadge.textContent = 'MODE EDIT';
      formModeBadge.className = 'px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30';
    }
    btnSubmit.textContent = 'Simpan Perubahan';
    formTestResult.classList.add('hidden');
    openAiModal();
    inputLabel.focus();
    // Muat seluruh daftar model live dari akun API Key tersimpan secara otomatis
    fetchLiveModelsForForm(true);
  }

  selectProvider.addEventListener('change', function() {
    populateModels(selectProvider.value, '');
    if (inputApiKey.value.trim().length >= 16) {
      fetchLiveModelsForForm(true);
    }
  });

  if (btnFetchModels) {
    btnFetchModels.addEventListener('click', function() {
      fetchLiveModelsForForm(false);
    });
  }

  if (inputApiKey) {
    inputApiKey.addEventListener('change', function() {
      if (inputApiKey.value.trim().length >= 16) {
        fetchLiveModelsForForm(true);
      }
    });
  }

  selectModelPreset.addEventListener('change', function() {
    const isCustom = selectModelPreset.value === '__custom__';
    wrapModelCustom.classList.toggle('hidden', !isCustom);
    if (isCustom) inputModelCustom.focus();
  });

  if (btnToggleVis) {
    btnToggleVis.addEventListener('click', function() {
      const hidden = inputApiKey.type === 'password';
      inputApiKey.type = hidden ? 'text' : 'password';
      btnToggleVis.textContent = hidden ? 'Tutup' : 'Lihat';
    });
  }

  if (btnCloseModal) btnCloseModal.addEventListener('click', closeAiModal);
  if (btnCancelEdit) btnCancelEdit.addEventListener('click', closeAiModal);

  if (aiKeyModal) {
    aiKeyModal.addEventListener('close', function() {
      aiKeyModal.returnValue = '';
    });
  }

  document.querySelectorAll('.btn-open-add-ai-key').forEach(function(btn) {
    btn.addEventListener('click', function() {
      resetFormToAdd();
      openAiModal();
      inputLabel.focus();
    });
  });

  document.querySelectorAll('.btn-edit-ai-key').forEach(function(btn) {
    btn.addEventListener('click', function() {
      try {
        const item = JSON.parse(btn.getAttribute('data-key-json') || '{}');
        loadIntoEdit(item);
      } catch (e) {}
    });
  });

  document.querySelectorAll('.form-delete-ai-key').forEach(function(frm) {
    frm.addEventListener('submit', function(ev) {
      const lbl = frm.getAttribute('data-delete-label') || 'ini';
      if (!window.confirm('Hapus profil API Key "' + lbl + '"?')) {
        ev.preventDefault();
      }
    });
  });

  async function runConnectionTest(payload) {
    const resp = await fetch(TEST_ENDPOINT, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': getCsrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(Object.assign({ csrf_token: getCsrfToken() }, payload)),
    });
    return resp.json().catch(function() { return { success: false, error: 'Respons server tidak valid.' }; });
  }

  document.querySelectorAll('.btn-test-saved-ai-key').forEach(function(btn) {
    btn.addEventListener('click', async function() {
      const keyId = btn.getAttribute('data-key-id') || '';
      const statusEl = document.querySelector('[data-test-status-for="' + keyId + '"]');
      const origText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Menguji...';
      if (statusEl) {
        statusEl.textContent = 'Menghubungi server AI...';
        statusEl.className = 'ai-test-status text-[11px] font-sans text-slate-500';
      }
      try {
        const res = await runConnectionTest({ key_id: keyId });
        if (res && res.success) {
          if (statusEl) {
            statusEl.textContent = 'OK (' + (res.latency_ms || 0) + ' ms)';
            statusEl.className = 'ai-test-status text-[11px] font-sans font-bold text-emerald-600 dark:text-emerald-400';
          }
          if (typeof showToast === 'function') showToast(res.message || 'Koneksi AI berhasil.', 'success');
        } else {
          const msg = (res && (res.error || res.message)) || 'Uji koneksi gagal.';
          if (statusEl) {
            statusEl.textContent = 'Gagal: ' + msg;
            statusEl.className = 'ai-test-status text-[11px] font-sans font-bold text-rose-600 dark:text-rose-400';
          }
          if (typeof showToast === 'function') showToast(msg, 'error');
        }
      } catch (err) {
        if (statusEl) {
          statusEl.textContent = 'Gagal terhubung ke server.';
          statusEl.className = 'ai-test-status text-[11px] font-sans font-bold text-rose-600 dark:text-rose-400';
        }
      } finally {
        btn.disabled = false;
        btn.textContent = origText;
      }
    });
  });

  if (btnTestForm) {
    btnTestForm.addEventListener('click', async function() {
      const provider = selectProvider.value;
      const model = selectModelPreset.value === '__custom__' ? inputModelCustom.value.trim() : selectModelPreset.value;
      const apiKey = inputApiKey.value.trim();
      const keyId = inputId.value.trim();
      if (!apiKey && !keyId) {
        formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-300';
        formTestResult.textContent = 'Masukkan API Key terlebih dahulu sebelum menguji koneksi.';
        formTestResult.classList.remove('hidden');
        return;
      }
      const origText = btnTestForm.textContent;
      btnTestForm.disabled = true;
      btnTestForm.textContent = 'Menguji...';
      formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300';
      formTestResult.textContent = 'Menguji koneksi ke ' + (PROVIDERS[provider] ? PROVIDERS[provider].label : provider) + ' (' + model + ')...';
      formTestResult.classList.remove('hidden');
      try {
        const res = await runConnectionTest({ key_id: keyId, provider: provider, api_key: apiKey, model: model });
        if (res && res.success) {
          formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300';
          formTestResult.textContent = res.message || 'Koneksi berhasil.';
        } else {
          formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300';
          formTestResult.textContent = (res && (res.error || res.message)) || 'Uji koneksi gagal.';
        }
      } catch (e) {
        formTestResult.className = 'rounded-xl px-3.5 py-2.5 text-xs font-semibold bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300';
        formTestResult.textContent = 'Terjadi kesalahan jaringan saat menguji koneksi AI.';
      } finally {
        btnTestForm.disabled = false;
        btnTestForm.textContent = origText;
      }
    });
  }

  populateModels(selectProvider.value, '');
})();
</script>
