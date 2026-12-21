<?php
/**
 * QR-SAR - Tab Khusus Jadwal & Regu + Monitoring Nama Shift Siaga SAR Khusus.
 * Di-include dari views/siaga_khusus/index.php di dalam panel utama.
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}
?>
<!-- TAB 4: JADWAL, REGU & MONITORING SHIFT -->
<div data-tab-panel="jadwal" class="<?= $activeTab === 'jadwal' ? '' : 'hidden' ?> p-4 sm:p-5 space-y-4">
    <!-- Bilah Ringkasan & Aksi Utama -->
    <div class="rounded-xl border border-slate-200 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/40 p-3.5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2.5 text-xs">
            <div class="skp-num flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-1 rounded-lg bg-slate-200/80 dark:bg-slate-700 font-bold text-slate-800 dark:text-slate-100">
                    Total Regu: <span id="skJadStatRegu"><?= count($jadwalMatrix['regus'] ?? []) ?></span>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-indigo-100 dark:bg-indigo-500/20 font-bold text-indigo-800 dark:text-indigo-200">
                    Roster Personil: <span id="skJadStatPersonil">0</span>
                </span>
                <span class="px-2.5 py-1 rounded-lg bg-emerald-100 dark:bg-emerald-500/20 font-bold text-emerald-800 dark:text-emerald-200">
                    Piket <?= e(date('d/m', strtotime($selectedDate))) ?>: <span id="skJadStatToday">0 regu</span>
                </span>
                <span id="skJadDirtyBadge" class="hidden px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-500/20 border border-amber-300/70 dark:border-amber-500/40 font-bold text-amber-800 dark:text-amber-200">
                    <span id="skJadDirtyCount">0</span> perubahan belum disimpan
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="btnSkOpenImportJadwalFromTab" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg border border-violet-300 dark:border-violet-500/50 bg-white dark:bg-slate-900 hover:bg-violet-50 dark:hover:bg-violet-500/15 text-violet-700 dark:text-violet-200 font-semibold cursor-pointer transition">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z"/></svg>
                    <span>Smart Analis Jadwal</span>
                </button>
                <button type="button" id="btnSkJumpAddRegu" class="inline-flex items-center gap-1.5 h-8 px-3 rounded-lg bg-slate-900 hover:bg-slate-800 dark:bg-slate-100 dark:hover:bg-white text-white dark:text-slate-900 font-bold cursor-pointer transition">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                    <span>Tambah Regu</span>
                </button>
                <button type="button" id="btnSkSaveJadwalMatrix" class="skp-accent-btn inline-flex items-center gap-1.5 h-8 px-3.5 rounded-lg font-bold cursor-pointer transition">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    <span>Simpan Matriks</span>
                </button>
            </div>
        </div>

        <!-- Navigasi Sub-Tampilan Internal -->
        <div class="pt-2.5 border-t border-slate-200/80 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="inline-flex flex-wrap items-center gap-1 p-1 rounded-xl bg-slate-200/70 dark:bg-slate-900 border border-slate-200 dark:border-slate-700" role="tablist" aria-label="Mode tampilan Jadwal dan Regu">
                <button type="button" role="tab" aria-selected="true" data-jadwal-sub="monitoring" class="sk-jad-sub-btn px-3 py-1.5 rounded-lg font-bold bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-sm cursor-pointer transition">
                    Monitoring Shift &amp; Personil
                </button>
                <button type="button" role="tab" aria-selected="false" data-jadwal-sub="matriks" class="sk-jad-sub-btn px-3 py-1.5 rounded-lg font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white cursor-pointer transition">
                    Matriks Jadwal
                </button>
                <button type="button" role="tab" aria-selected="false" data-jadwal-sub="kelola" class="sk-jad-sub-btn px-3 py-1.5 rounded-lg font-semibold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white cursor-pointer transition">
                    Kelola Regu &amp; Anggota
                </button>
            </div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">
                Periode: <strong class="text-slate-700 dark:text-slate-200"><?= e((string)($activePeriode['tanggal_mulai'] ?? '')) ?></strong> s.d. <strong class="text-slate-700 dark:text-slate-200"><?= e((string)($activePeriode['tanggal_selesai'] ?? '')) ?></strong>
            </span>
        </div>
    </div>

    <!-- SUB-VIEW 1: MONITORING SHIFT & NAMA PERSONIL -->
    <div data-jadwal-panel="monitoring" class="space-y-3 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-2">
                <label for="skJadMonitorUnitFilter" class="font-bold text-slate-600 dark:text-slate-300 whitespace-nowrap">Satuan / Pos:</label>
                <select id="skJadMonitorUnitFilter" class="skp-search-input rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100 min-w-[200px]">
                    <option value="ALL">Semua Satuan / Grup</option>
                </select>
                <label for="skJadMonitorDutyFilter" class="sr-only">Filter status tugas</label>
                <select id="skJadMonitorDutyFilter" class="skp-search-input rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100">
                    <option value="ALL">Semua Regu</option>
                    <option value="ON_DUTY">Piket Hari Ini</option>
                    <option value="OFF_DUTY">Libur Hari Ini</option>
                </select>
            </div>
            <div class="relative w-full sm:w-64">
                <svg class="w-3.5 h-3.5 text-slate-400 pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3"/></svg>
                <label for="skJadMonitorSearch" class="sr-only">Cari regu atau nama personil</label>
                <input type="search" id="skJadMonitorSearch" placeholder="Cari regu atau nama personil..." class="skp-search-input w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 pl-8 pr-3 text-xs text-slate-900 dark:text-slate-100">
            </div>
        </div>
        <div id="skJadwalMonitorWrap" class="space-y-4"></div>
    </div>

    <!-- SUB-VIEW 2: MATRIKS JADWAL (PENUH & FILTER) -->
    <div data-jadwal-panel="matriks" class="hidden space-y-3 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex flex-wrap items-center gap-2">
                <label for="skJadMatrixUnitFilter" class="font-bold text-slate-600 dark:text-slate-300 whitespace-nowrap">Satuan / Pos:</label>
                <select id="skJadMatrixUnitFilter" class="skp-search-input rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 text-xs font-semibold text-slate-900 dark:text-slate-100 min-w-[200px]">
                    <option value="ALL">Semua Satuan / Grup</option>
                </select>
                <div class="relative w-full sm:w-56">
                    <svg class="w-3.5 h-3.5 text-slate-400 pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3"/></svg>
                    <label for="skJadMatrixSearch" class="sr-only">Cari regu pada matriks</label>
                    <input type="search" id="skJadMatrixSearch" placeholder="Cari regu / satuan..." class="skp-search-input w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 pl-8 pr-3 text-xs text-slate-900 dark:text-slate-100">
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                <span class="px-2 py-0.5 rounded bg-sky-200 text-sky-950">SK Siaga</span>
                <span class="px-2 py-0.5 rounded bg-sky-500 text-white">SK1 Bandara</span>
                <span class="px-2 py-0.5 rounded bg-amber-400 text-slate-950">SK2 Feri</span>
                <span class="px-2 py-0.5 rounded bg-emerald-500 text-white">SK3 Torobulu</span>
                <span class="px-2 py-0.5 rounded bg-fuchsia-500 text-white">SK4 Amolengo</span>
                <span class="px-2 py-0.5 rounded border border-slate-300 dark:border-slate-600 text-slate-500">&middot; Libur</span>
            </div>
        </div>
        <p class="text-[11px] text-slate-500 dark:text-slate-400">
            Klik sel tanggal untuk mengganti kode piket (kosong &rarr; <strong>SK</strong> &rarr; <strong>SK1</strong> &rarr; <strong>SK2</strong> &rarr; <strong>SK3</strong> &rarr; <strong>SK4</strong> &rarr; kosong), lalu klik <strong>Simpan Matriks</strong>. Kolom tanggal aktif ditandai oranye; baris bawah menampilkan total regu piket per tanggal.
        </p>
        <div class="overflow-x-auto overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 max-h-[65vh]" id="skJadwalMatrixWrap"></div>
    </div>

    <!-- SUB-VIEW 3: KELOLA REGU & ANGGOTA -->
    <div data-jadwal-panel="kelola" class="hidden grid grid-cols-1 lg:grid-cols-12 gap-4 text-xs items-start">
        <div class="lg:col-span-7 space-y-3 min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-bold text-slate-900 dark:text-white text-sm">Daftar Regu Terdaftar</h3>
                <div class="relative w-full sm:w-56">
                    <svg class="w-3.5 h-3.5 text-slate-400 pointer-events-none absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3"/></svg>
                    <label for="skReguListSearch" class="sr-only">Cari regu atau anggota</label>
                    <input type="search" id="skReguListSearch" placeholder="Cari regu atau anggota..." class="skp-search-input w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 pl-8 pr-3 text-xs text-slate-900 dark:text-slate-100">
                </div>
            </div>
            <div id="skReguListWrap" class="space-y-3"></div>
        </div>

        <form id="skFormRegu" class="lg:col-span-5 lg:sticky lg:top-20 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold text-sm text-slate-900 dark:text-white" id="skFormReguHeading">Tambah / Edit Regu Personil</div>
                <button type="button" id="btnSkResetReguForm" class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">Reset</button>
            </div>
            <input type="hidden" id="skReguId" value="0">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="skReguGrupNo" class="block font-bold mb-1">No. Grup WA Hadir</label>
                    <select id="skReguGrupNo" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                        <option value="0" data-grup-nama="Pengawas, Humas dan Pilot Drone">0 &mdash; Pengawas / Humas / Drone</option>
                        <option value="1" data-grup-nama="Kantor SAR Kendari" selected>1 &mdash; Kantor SAR Kendari</option>
                        <option value="2" data-grup-nama="KN SAR Pacitan">2 &mdash; KN SAR Pacitan</option>
                        <option value="3" data-grup-nama="Pos SAR Kolaka dan ABK RB 307">3 &mdash; Pos SAR Kolaka &amp; RB 307</option>
                        <option value="4" data-grup-nama="Pos SAR BauBau dan RB 210">4 &mdash; Pos SAR BauBau &amp; RB 210</option>
                        <option value="5" data-grup-nama="Pos SAR Wakatobi">5 &mdash; Pos SAR Wakatobi</option>
                        <option value="6" data-grup-nama="Pos SAR Konawe Utara">6 &mdash; Pos SAR Konawe Utara</option>
                        <option value="7" data-grup-nama="Unit Siaga SAR Muna">7 &mdash; Unit Siaga SAR Muna</option>
                    </select>
                </div>
                <div>
                    <label for="skReguNama" class="block font-bold mb-1">Nama Regu / Shift *</label>
                    <input type="text" id="skReguNama" required placeholder="ALFA" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                </div>
                <div class="sm:col-span-2">
                    <label for="skReguGrupNama" class="block font-bold mb-1">Nama Grup *</label>
                    <input type="text" id="skReguGrupNama" required placeholder="Kantor SAR Kendari" value="Kantor SAR Kendari" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                </div>
                <div class="sm:col-span-2">
                    <label for="skReguSub" class="block font-bold mb-1">Sub-Satuan</label>
                    <input type="text" id="skReguSub" placeholder="KPP Kendari / RB. 307 / KN. SAR Pacitan" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                </div>
                <div class="sm:col-span-2">
                    <label for="skReguPosko" class="block font-bold mb-1">Tautkan ke Posko (Auto-fill Shift)</label>
                    <select id="skReguPosko" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2.5 py-1.5">
                        <option value="">-- Tanpa Tautan Posko --</option>
                        <?php foreach ($poskos as $pk): ?>
                            <option value="<?= (int)$pk['id_posko'] ?>"><?= e((string)$pk['nama_unit_wa']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="skReguAnggota" class="block font-bold mb-1">Anggota (1 baris per orang, opsional: <code>Nama | Peran</code>)</label>
                    <textarea id="skReguAnggota" rows="6" placeholder="Amiruddin, A.S., S.Sos | Kepala Kantor / Pengawas&#10;Syaiful Wijanarta, S.E | Kasi Operasi &amp; Siaga" class="w-full rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 p-2.5 font-mono text-[11px]"></textarea>
                    <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">Pertahankan inisial pembeda (mis. <strong>Amiruddin, A.S.</strong> vs <strong>Amirudin</strong>) agar pencocokan nama 100% akurat.</p>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                <button type="submit" id="btnSkSaveRegu" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold cursor-pointer transition">
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    <span>Simpan Regu</span>
                </button>
            </div>
        </form>
    </div>
</div>
