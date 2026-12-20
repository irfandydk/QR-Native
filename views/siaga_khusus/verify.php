<?php
/**
 * QR-SAR - Halaman Publik Verifikasi QR Dokumen Laporan Harian Siaga SAR Khusus
 *
 * Variabel: $versi, $doc, $publicUrl, $latestUrl (?string), $latestVersi (?int)
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$meta = $doc['meta'] ?? [];
$isTerbit = (($versi['status'] ?? '') === 'TERBIT');
$statusClass = $isTerbit
    ? 'bg-emerald-600 text-white'
    : 'bg-amber-500 text-slate-950';
$borderTop = $isTerbit ? 'bg-emerald-600' : 'bg-amber-500';
?>

<div class="w-full max-w-2xl mx-auto">
    <section class="rounded-2xl border <?= $isTerbit ? 'border-emerald-500/35' : 'border-amber-500/40' ?> bg-white dark:bg-slate-900 shadow-lg overflow-hidden">
        <div class="h-1.5 w-full <?= $borderTop ?>"></div>

        <div class="p-6 sm:p-8 space-y-6">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-xl <?= $isTerbit ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border-emerald-500/30' : 'bg-amber-500/10 text-amber-700 dark:text-amber-400 border-amber-500/30' ?> flex items-center justify-center shrink-0 border mt-0.5">
                    <?php if ($isTerbit): ?>
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                    <?php else: ?>
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    <?php endif; ?>
                </div>
                <div class="min-w-0 flex-1 space-y-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-lg text-[11px] font-bold tracking-wider uppercase <?= $statusClass ?>">
                        <?= $isTerbit ? 'DOKUMEN ASLI &bull; TERBIT' : 'TERVALIDASI &bull; DIGANTIKAN VERSI BARU' ?>
                    </span>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight leading-snug">
                        Laporan Harian <?= e((string)($meta['nama_periode'] ?? 'Siaga SAR Khusus')) ?>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                        Naskah resmi diterbitkan oleh <strong><?= e((string)($meta['kantor_sar'] ?? 'Kantor Pencarian dan Pertolongan Kelas A Kendari')) ?></strong>.
                    </p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/95 dark:bg-slate-900/70 p-4 sm:p-5">
                <dl class="divide-y divide-slate-200/80 dark:divide-slate-800 text-xs sm:text-sm">
                    <div class="py-2 first:pt-0 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Periode / Hari</dt>
                        <dd class="sm:col-span-2 font-semibold text-slate-900 dark:text-slate-100"><?= e((string)($meta['judul_dokumen'] ?? '-')) ?> (<?= e((string)($meta['label_hari'] ?? 'H')) ?>)</dd>
                    </div>
                    <div class="py-2 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Tanggal Laporan</dt>
                        <dd class="sm:col-span-2 font-semibold text-slate-900 dark:text-slate-100"><?= e((string)($meta['tanggal_indo'] ?? ($versi['tanggal'] ?? '-'))) ?></dd>
                    </div>
                    <div class="py-2 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Versi / Status</dt>
                        <dd class="sm:col-span-2 font-mono tabular-nums font-bold text-slate-900 dark:text-slate-100">v<?= (int)($versi['versi'] ?? 0) ?> &bull; <?= e((string)($versi['status'] ?? '-')) ?></dd>
                    </div>
                    <div class="py-2 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Token Verifikasi</dt>
                        <dd class="sm:col-span-2 font-mono font-bold text-orange-600 dark:text-orange-400"><?= e((string)($versi['token'] ?? '-')) ?></dd>
                    </div>
                    <div class="py-2 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Waktu Terbit</dt>
                        <dd class="sm:col-span-2 tabular-nums text-slate-900 dark:text-slate-100"><?= e((string)($versi['issued_at'] ?? '-')) ?> WITA</dd>
                    </div>
                    <div class="py-2 last:pb-0 grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-4">
                        <dt class="text-slate-500 dark:text-slate-400">Sidik Jari (SHA-256)</dt>
                        <dd class="sm:col-span-2 font-mono text-[11px] break-all text-slate-700 dark:text-slate-300"><?= e((string)($versi['content_hash'] ?? '-')) ?></dd>
                    </div>
                </dl>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <a href="<?= e($publicUrl) ?>" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-orange-600 hover:bg-orange-500 text-white text-sm font-bold shadow-sm transition no-underline">
                    <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"/></svg>
                    <span>Buka Dokumen Resmi (PDF/Cetak)</span>
                </a>
                <?php if (!$isTerbit && !empty($latestUrl)): ?>
                    <a href="<?= e($latestUrl) ?>" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-bold shadow-sm transition">
                        Lihat Versi Terbaru (v<?= (int)($latestVersi ?? 0) ?>)
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
