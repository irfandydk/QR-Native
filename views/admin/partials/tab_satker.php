<?php
/**
 * QR-SAR - Admin Tab Partial: Pengaturan Satker, Identitas & Tampilan Aplikasi
 * Menggunakan pola stacked-label (.control) yang seragam dengan tab Akun & Asisten AI.
 */
declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}
$logoUrl = $logoUrl ?? getAppLogoUrl();
$uiThemeSel = (($settings['ui_theme'] ?? 'klasik') === 'minimal') ? 'minimal' : 'klasik';
$defThemeSel = ($settings['default_theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
$aiActiveDefault = $aiConfig['active_default'] ?? null;
$aiKeyCount = is_array($aiConfig['keys'] ?? null) ? count($aiConfig['keys']) : 0;
?>
<form action="<?= BASE_URL ?>/admin.php?action=save_satker" method="POST" enctype="multipart/form-data" class="space-y-5">
  <?= csrfInput() ?>

  <!-- Section 1: Logo Resmi Kop Dokumen -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-5">
    <div class="flex items-start gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <span class="adm-sec-icon" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
      </span>
      <div class="min-w-0">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Logo Resmi &amp; Kop Dokumen</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Digunakan pada sidebar aplikasi, kop surat resmi BRA, dokumen RENOPS, dan kolase dokumentasi operasi.</p>
      </div>
    </div>

    <!-- 3-Card Institutional Logo Showcase (Utama, SAR Nasional, ANOA Rescue) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <!-- Logo 1: Logo Utama Satker -->
      <div class="adm-subcard rounded-2xl p-4 flex flex-col justify-between gap-3.5">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-slate-900 dark:text-white truncate">Logo Utama Kantor SAR</span>
            <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-semibold bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700/80 shrink-0">Kop Kiri</span>
          </div>
          <div class="adm-logo-stage h-24 rounded-xl border border-slate-200/90 dark:border-slate-700/80 flex items-center justify-center p-3">
            <img src="<?= e($logoUrl) ?>" alt="Logo Basarnas" class="max-w-full max-h-full object-contain" id="satkerLogoPreview" />
          </div>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug">Format PNG, SVG, JPG, atau WebP (maks. 5 MB).</p>
        </div>
        <div class="flex items-center gap-2 pt-1">
          <label class="adm-ghost-btn inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition shrink-0">
            <svg class="w-3.5 h-3.5 opacity-80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
            <span>Unggah</span>
            <input type="file" name="logo_file" accept="image/*" class="hidden" onchange="previewLogoFile(this)" />
          </label>
          <input type="text" name="logo_url" value="<?= e($settings['logo_url'] ?? '') ?>" placeholder="URL logo utama (opsional)" aria-label="URL logo utama" class="control control-sm flex-1 min-w-0 text-xs" />
        </div>
      </div>

      <!-- Logo 2: Logo Kedua Kop Dokumen (Kanan) -->
      <div class="adm-subcard rounded-2xl p-4 flex flex-col justify-between gap-3.5">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-slate-900 dark:text-white truncate">Logo Kedua (SAR Nasional)</span>
            <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-semibold bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700/80 shrink-0">Kop Kanan</span>
          </div>
          <div class="adm-logo-stage h-24 rounded-xl border border-slate-200/90 dark:border-slate-700/80 flex items-center justify-center p-3">
            <img src="<?= e(getAppLogo2DataUri()) ?>" alt="Logo kedua kop dokumen" class="max-w-full max-h-full object-contain" id="satkerLogo2Preview" />
          </div>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug">Kosongkan URL untuk menggunakan logo bawaan.</p>
        </div>
        <div class="flex items-center gap-2 pt-1">
          <label class="adm-ghost-btn inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition shrink-0">
            <svg class="w-3.5 h-3.5 opacity-80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
            <span>Unggah</span>
            <input type="file" name="logo_file_2" accept="image/*" class="hidden" onchange="previewLogoFile(this, 'satkerLogo2Preview')" />
          </label>
          <input type="text" name="logo_url_2" value="<?= e($settings['logo_url_2'] ?? '') ?>" placeholder="URL logo kedua (opsional)" aria-label="URL logo kedua" class="control control-sm flex-1 min-w-0 text-xs" />
        </div>
      </div>

      <!-- Logo 3: Logo Ketiga (ANOA Rescue / Dokumentasi Operasi SAR) -->
      <div class="adm-subcard rounded-2xl p-4 flex flex-col justify-between gap-3.5">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-slate-900 dark:text-white truncate">Logo Ketiga (ANOA Rescue)</span>
            <span class="px-2 py-0.5 rounded-md text-[10px] font-mono font-semibold bg-white dark:bg-slate-900 text-slate-500 dark:text-slate-400 border border-slate-200/80 dark:border-slate-700/80 shrink-0">Kolase</span>
          </div>
          <div class="adm-logo-stage h-24 rounded-xl border border-slate-200/90 dark:border-slate-700/80 flex items-center justify-center p-3">
            <img src="<?= e(getAppLogo3DataUri()) ?>" alt="Logo ANOA Rescue" class="max-w-full max-h-full object-contain" id="satkerLogo3Preview" />
          </div>
          <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug">Tampil pada kop dokumentasi kolase operasi SAR.</p>
        </div>
        <div class="flex items-center gap-2 pt-1">
          <label class="adm-ghost-btn inline-flex items-center justify-center gap-1.5 h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition shrink-0">
            <svg class="w-3.5 h-3.5 opacity-80" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
            <span>Unggah</span>
            <input type="file" name="logo_file_3" accept="image/*" class="hidden" onchange="previewLogoFile(this, 'satkerLogo3Preview')" />
          </label>
          <input type="text" name="logo_url_3" value="<?= e($settings['logo_url_3'] ?? '') ?>" placeholder="URL logo ketiga (opsional)" aria-label="URL logo ketiga" class="control control-sm flex-1 min-w-0 text-xs" />
        </div>
      </div>
    </div>
  </section>

  <!-- Section 2: Identitas Satuan Kerja & Kontak Siaga -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-5">
    <div class="flex items-start gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <span class="adm-sec-icon adm-sec-icon--sky" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>
      </span>
      <div class="min-w-0">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Identitas Satuan Kerja &amp; Kontak Siaga</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Informasi resmi ini tercetak otomatis di seluruh naskah laporan, BRA, dan call center darurat.</p>
      </div>
    </div>

    <!-- Satker Identity Fields (Stacked Labels, seragam dengan Akun & Asisten AI) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div class="space-y-1.5">
        <label for="satkerKode" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Kode Satuan Kerja (Satker) <span class="text-rose-500">*</span></label>
        <input id="satkerKode" class="control control-sm w-full font-mono font-bold" type="text" name="satker_kode" value="<?= e($settings['satker_kode'] ?? 'SAR-304') ?>" required placeholder="SAR-304" />
      </div>

      <div class="space-y-1.5">
        <label for="satkerCallSign" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Call Sign Radio Kantor</label>
        <input id="satkerCallSign" class="control control-sm w-full font-mono font-bold" type="text" name="call_sign" value="<?= e($settings['call_sign'] ?? 'KANSAR KENDARI') ?>" placeholder="KANSAR KENDARI" />
      </div>

      <div class="sm:col-span-2 space-y-1.5">
        <label for="satkerNama" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Nama Satuan Kerja Lengkap <span class="text-rose-500">*</span></label>
        <input id="satkerNama" class="control control-sm w-full font-semibold" type="text" name="satker_nama" value="<?= e($settings['satker_nama'] ?? 'KANTOR PENCARIAN DAN PERTOLONGAN KELAS A KENDARI') ?>" required placeholder="Kantor Pencarian dan Pertolongan Kelas A Kendari" />
      </div>

      <div class="sm:col-span-2 space-y-1.5">
        <label for="satkerAlamat" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Alamat Kantor &amp; Wilayah Kerja</label>
        <textarea id="satkerAlamat" name="alamat" rows="2" placeholder="Alamat lengkap kantor..." class="control control-sm w-full"><?= e($settings['alamat'] ?? 'Jl. Poros Bandara Haluoleo No. 1, Desa Ambaipua, Kec. Ranomeeto, Kab. Konawe Selatan, Sulawesi Tenggara') ?></textarea>
      </div>

      <div class="space-y-1.5">
        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300" for="satkerNoTelp">Telepon Kantor / Emergency Call Center</label>
        <input id="satkerNoTelp" class="control control-sm w-full font-mono adm-num" type="text" name="no_telp" value="<?= e($settings['no_telp'] ?? '0401 3196 557') ?>" placeholder="0401 3196 557" />
      </div>

      <div class="space-y-1.5">
        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300" for="satkerNoWa">Nomor WhatsApp Kantor / Siaga (WA)</label>
        <input id="satkerNoWa" class="control control-sm w-full font-mono adm-num" type="text" name="no_wa" value="<?= e($settings['no_wa'] ?? '') ?>" placeholder="08114034115" />
      </div>

      <div class="space-y-1.5">
        <label for="satkerEmail" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Email Resmi Kantor SAR</label>
        <input id="satkerEmail" class="control control-sm w-full" type="email" name="email" value="<?= e($settings['email'] ?? 'sar_kendari@basarnas.go.id') ?>" placeholder="sar_kendari@basarnas.go.id" />
      </div>

      <!-- Ringkasan Konfigurasi Asisten AI (Multi-API Key di Tab Asisten AI) -->
      <div class="space-y-1.5">
        <span class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Integrasi Asisten AI</span>
        <div class="adm-subcard rounded-xl px-3.5 py-2 flex items-center justify-between gap-3 min-h-[38px]">
          <div class="flex items-center gap-2 min-w-0 text-[11px] text-slate-500 dark:text-slate-400">
            <span class="w-2 h-2 rounded-full shrink-0 <?= is_array($aiActiveDefault) ? 'bg-emerald-500' : 'bg-amber-500' ?>" aria-hidden="true"></span>
            <span class="truncate">
              <?php if (is_array($aiActiveDefault)): ?>
                <strong class="text-slate-800 dark:text-slate-100"><?= e((string)$aiActiveDefault['provider_label']) ?></strong>
                <span class="font-mono">(<?= e((string)$aiActiveDefault['model']) ?>)</span> · <?= $aiKeyCount ?> kunci
              <?php else: ?>
                Belum ada API Key diatur (Gemini / DeepSeek)
              <?php endif; ?>
            </span>
          </div>
          <a href="<?= BASE_URL ?>/admin.php?tab=ai" class="adm-ghost-btn inline-flex items-center gap-1 h-7 px-2.5 rounded-lg text-[11px] font-semibold transition shrink-0 no-underline">
            <span>Kelola AI</span>
            <svg class="w-3 h-3" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg>
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- Section 3: Tampilan & Tema Sistem -->
  <section class="adm-panel rounded-2xl p-5 sm:p-6 space-y-5">
    <div class="flex items-start gap-3 pb-4 border-b border-slate-200/80 dark:border-slate-800">
      <span class="adm-sec-icon adm-sec-icon--emerald" aria-hidden="true">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
      </span>
      <div class="min-w-0">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Tampilan &amp; Tema Sistem</h2>
        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Berlaku global di seluruh halaman tanpa mengubah data maupun alur kerja.</p>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
      <!-- Gaya Tampilan Aplikasi -->
      <div class="space-y-2.5">
        <div class="text-xs font-bold text-slate-900 dark:text-white">Gaya Antarmuka</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <?php foreach ([
            'klasik' => ['Klasik', 'Standar QR-SAR dengan 4 palet aksen.', 'linear-gradient(135deg,#f8fafc 0%,#f8fafc 58%,#ea580c 58%)'],
            'minimal' => ['Minimal Glass', 'Minimalis, font Inter, sidebar kaca.', 'linear-gradient(135deg,rgba(255,255,255,.95) 0%,#e2e8f0 56%,#ea6a1f 56%)'],
          ] as $val => [$nama, $desc, $swatch]): ?>
          <label class="adm-radio-card flex items-start gap-3 p-3.5 rounded-xl cursor-pointer" data-selected="<?= $uiThemeSel === $val ? 'true' : 'false' ?>">
            <input type="radio" name="ui_theme" value="<?= $val ?>" <?= $uiThemeSel === $val ? 'checked' : '' ?> onchange="syncRadioCards(this)" class="mt-1 shrink-0">
            <span class="w-9 h-9 rounded-lg border border-slate-200 dark:border-slate-700 shrink-0 shadow-xs" style="background: <?= $swatch ?>;" aria-hidden="true"></span>
            <span class="min-w-0">
              <span class="block text-xs font-bold text-slate-900 dark:text-white"><?= $nama ?></span>
              <span class="block text-[11px] text-slate-500 dark:text-slate-400 leading-snug mt-0.5"><?= $desc ?></span>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Mode Warna Global -->
      <div class="space-y-2.5">
        <div class="text-xs font-bold text-slate-900 dark:text-white">Mode Warna Standar</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <label class="adm-radio-card flex items-start gap-3 p-3.5 rounded-xl cursor-pointer" data-selected="<?= $defThemeSel === 'dark' ? 'true' : 'false' ?>">
            <input type="radio" name="default_theme" value="dark" <?= $defThemeSel === 'dark' ? 'checked' : '' ?> onchange="syncRadioCards(this); if(window.setAppTheme) window.setAppTheme('dark', true)" class="mt-1 shrink-0" />
            <span class="w-9 h-9 rounded-lg bg-slate-900 border border-slate-700 text-amber-300 flex items-center justify-center shrink-0" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </span>
            <span class="min-w-0">
              <span class="block text-xs font-bold text-slate-900 dark:text-white">Mode Gelap</span>
              <span class="block text-[11px] text-slate-500 dark:text-slate-400 leading-snug mt-0.5">Nyaman untuk ruang siaga 24 jam.</span>
            </span>
          </label>

          <label class="adm-radio-card flex items-start gap-3 p-3.5 rounded-xl cursor-pointer" data-selected="<?= $defThemeSel === 'light' ? 'true' : 'false' ?>">
            <input type="radio" name="default_theme" value="light" <?= $defThemeSel === 'light' ? 'checked' : '' ?> onchange="syncRadioCards(this); if(window.setAppTheme) window.setAppTheme('light', true)" class="mt-1 shrink-0" />
            <span class="w-9 h-9 rounded-lg bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center shrink-0" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
            </span>
            <span class="min-w-0">
              <span class="block text-xs font-bold text-slate-900 dark:text-white">Mode Terang</span>
              <span class="block text-[11px] text-slate-500 dark:text-slate-400 leading-snug mt-0.5">Kontras tinggi untuk siang dan cetak.</span>
            </span>
          </label>
        </div>
      </div>
    </div>

    <div class="pt-4 border-t border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <p class="text-[11px] text-slate-500 dark:text-slate-400">Seluruh perubahan identitas, logo, dan tema akan tersimpan sekaligus.</p>
      <button type="submit" class="adm-accent-btn inline-flex items-center justify-center gap-2 h-9 px-5 rounded-xl font-bold text-xs transition cursor-pointer shrink-0">
        <svg class="w-3.5 h-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
        <span>Simpan Pengaturan Satker</span>
      </button>
    </div>
  </section>
</form>

<script>
function previewLogoFile(input, previewId) {
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = function(e) {
      const preview = document.getElementById(previewId || 'satkerLogoPreview');
      if (preview) {
        preview.src = e.target.result;
      }
    };
    reader.readAsDataURL(input.files[0]);
  }
}
function syncRadioCards(radioEl) {
  document.querySelectorAll('input[name="' + radioEl.name + '"]').forEach(function(r) {
    const card = r.closest('.adm-radio-card');
    if (card) card.setAttribute('data-selected', r.checked ? 'true' : 'false');
  });
}
</script>
