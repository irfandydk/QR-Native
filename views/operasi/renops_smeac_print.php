<?php
/**
 * QR-SAR - Halaman cetak / publik Dokumen Rencana Operasi SAR (SMEAC, A4 landscape).
 * Merender versi TERBIT (konten beku) lewat partial renops_smeac_doc.php mode 'final',
 * atau pratinjau draf ($mode 'pratinjau', $versiLabel 'DRAF') sebelum QR terbit.
 *
 * Variabel: $doc (Kontrak Data Dokumen), $qrUrl (string URL verifikasi versi ini), $versiLabel (mis. "v2"),
 * $isPublic (bool: dibuka lewat token tanpa login), $backUrl (?string: tautan kembali, null = tanpa tautan),
 * $digantikanOleh (?array{versi:int, url:string}: versi ini DIGANTIKAN, tautan ke versi TERBIT terbaru).
 */

declare(strict_types=1);

$mode ??= 'final';
$pMeta = $doc['meta'] ?? [];
$pHari = (string)($pMeta['hari_label'] ?? '');
$pNama = (string)($pMeta['nama_operasi'] ?? '');
$pTanggalIndo = (string)($pMeta['tanggal_indo'] ?? ($pMeta['tanggal'] ?? ''));
$appLogoUrl = getAppLogoUrl();
$pdfName = 'RENOPS_H' . $pHari . '_' . $versiLabel . '_OPS_' . (int)($pMeta['id_operasi'] ?? 0) . '_' . $pNama;
if (!empty($isPublic) && !empty($_GET['token'])) {
    $pdfDownloadUrl = BASE_URL . '/operasi.php?action=renops_publik&token=' . rawurlencode((string)$_GET['token']) . '&format=pdf';
} else {
    $idRenopsParam = (int)($pMeta['id_renops'] ?? ($_GET['id_renops'] ?? 0));
    $idOpsParam = (int)($pMeta['id_operasi'] ?? ($_GET['id'] ?? 0));
    $drafParam = ($mode === 'pratinjau' || !empty($_GET['draf'])) ? '&draf=1' : '';
    $pdfDownloadUrl = BASE_URL . '/operasi.php?action=print_renops&id=' . $idOpsParam . '&id_renops=' . $idRenopsParam . $drafParam . '&format=pdf';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php if ($isPublic): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
    <title>Rencana Operasi SAR Hari ke-<?= e($pHari) ?> - <?= e($pNama) ?> (<?= e($versiLabel) ?>)</title>
    <link rel="icon" type="image/png" href="<?= assetUrl('favicon.png') ?>">
    <link rel="shortcut icon" href="<?= assetUrl('favicon.ico') ?>">
    <link rel="apple-touch-icon" href="<?= e($appLogoUrl) ?>">
    <link rel="stylesheet" href="<?= assetUrl('assets/css/tailwind.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('assets/vendor/sweetalert2/sweetalert2.min.css') ?>">
    <style>
        body {
            background-color: #f1f5f9;
            background-image: radial-gradient(circle at 50% 0%, rgba(249, 115, 22, 0.06), transparent 45%);
        }
        .doc-scroll { overflow-x: auto; }
        .doc-scroll .page-sheet {
            box-shadow: 0 12px 32px -8px rgba(15, 23, 42, 0.12), 0 0 0 1px rgba(15, 23, 42, 0.08);
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; }
        }
        body:not(.swal2-toast-shown) .swal2-container.swal2-backdrop-show { -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
        .swal2-popup:not(.swal2-toast) { border-radius: 22px !important; font-family: 'Inter', ui-sans-serif, system-ui, sans-serif !important; }
        .swal2-styled { border-radius: 12px !important; font-size: 0.78rem !important; font-weight: 700 !important; }
        @media print {
            html, body { background: #ffffff !important; background-image: none !important; }
            .no-print, .no-print * { display: none !important; }
            .doc-scroll { overflow: visible; padding: 0 !important; }
            .doc-scroll .page-sheet { box-shadow: none !important; border: none !important; }
        }
    </style>
</head>
<body class="antialiased min-h-screen text-slate-900">

    <header class="no-print sticky top-0 z-50 bg-white/95 backdrop-blur-md border-b border-slate-200 text-slate-900 shadow-sm">
        <div class="max-w-5xl mx-auto px-3 sm:px-4 py-2.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                <?php if ($backUrl): ?>
                    <a href="<?= e($backUrl) ?>" class="min-h-[36px] inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 border border-slate-200 text-xs font-semibold text-slate-700 hover:text-slate-900 transition no-underline shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-500">
                        <svg class="w-4 h-4 text-orange-600 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                        <span>Kembali</span>
                    </a>
                <?php endif; ?>
                <div class="w-9 h-9 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200 flex items-center justify-center shrink-0">
                    <img src="<?= e($appLogoUrl) ?>" alt="Logo Basarnas" class="w-full h-full object-contain" onerror="this.onerror=null;this.src='<?= assetUrl('assets/images/logo_basarnas.svg') ?>';">
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <h1 class="text-sm font-bold tracking-tight text-slate-900 truncate">Rencana Operasi SAR</h1>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-orange-50 text-orange-700 border border-orange-200 font-mono tabular-nums text-[11px] font-bold shrink-0">RENOPS H.<?= e($pHari) ?></span>
                        <?php if ($mode === 'pratinjau'): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold shrink-0">DRAF</span>
                        <?php elseif (!empty($digantikanOleh)): ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-mono text-[11px] font-bold shrink-0"><?= e($versiLabel) ?> &bull; DIGANTIKAN</span>
                        <?php else: ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono text-[11px] font-bold shrink-0">RESMI &bull; <?= e($versiLabel) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-500 truncate mt-0.5"><?= e($pNama) ?><?= $pTanggalIndo !== '' ? ' &bull; ' . e($pTanggalIndo) : '' ?></p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0" role="toolbar" aria-label="Aksi Dokumen">
                <button type="button" id="btnDownloadPdf" data-pdf-filename="<?= e($pdfName) ?>" data-pdf-url="<?= e($pdfDownloadUrl) ?>" onclick="downloadOfficialPdf(null, this)" class="min-h-[36px] inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 border border-blue-700/20 text-white text-xs font-bold transition shadow-sm cursor-pointer disabled:opacity-60 disabled:cursor-wait focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500" title="Unduh berkas PDF resmi (teks tajam &amp; dapat dicari / find, identik dengan hasil cetak)">
                    <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                    <span>Unduh PDF</span>
                </button>
                <button type="button" onclick="window.print()" class="min-h-[36px] inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-orange-600 hover:bg-orange-700 border border-orange-700/20 text-white text-xs font-bold transition shadow-sm cursor-pointer focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-orange-500" title="Naskah resmi: teks tajam &amp; bisa dicari. Pilih &quot;Simpan sebagai PDF&quot; pada dialog cetak.">
                    <svg class="w-4 h-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z"/></svg>
                    <span>Cetak / Simpan PDF</span>
                </button>
            </div>
        </div>
    </header>
    <span class="sr-only no-print" role="status" aria-live="polite" data-pdf-status></span>

    <?php if ($mode === 'pratinjau'): ?>
    <div class="no-print px-2 pt-4">
        <div class="max-w-[210mm] mx-auto rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs shadow-sm" role="status">
            <div class="flex items-center gap-2 min-w-0">
                <svg class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                <span><strong class="font-bold text-amber-950">Pratinjau Draf</strong> &mdash; Dokumen belum diterbitkan dan belum memiliki QR verifikasi.</span>
            </div>
            <?php if ($backUrl): ?>
                <a href="<?= e($backUrl) ?>" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-900 font-semibold transition no-underline shrink-0 shadow-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500">
                    <span>Terbitkan QR di Editor</span>
                    <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($digantikanOleh)): ?>
    <div class="no-print px-2 pt-4">
        <div class="max-w-[210mm] mx-auto rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs shadow-sm" role="alert">
            <div class="flex items-center gap-2 min-w-0">
                <svg class="w-4 h-4 text-amber-600 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                <span>Versi ini telah digantikan oleh <strong class="font-mono text-amber-950">v<?= (int)$digantikanOleh['versi'] ?></strong>.</span>
            </div>
            <a href="<?= e($digantikanOleh['url']) ?>" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-amber-100 border border-amber-300 text-amber-900 font-semibold transition no-underline shrink-0 shadow-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-500">
                <span>Buka Versi Terbaru</span>
                <svg class="w-3.5 h-3.5 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"/></svg>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <main class="doc-scroll py-5 px-2">
        <?php include __DIR__ . '/partials/renops_smeac_doc.php'; ?>
    </main>

    <script src="<?= assetUrl('assets/vendor/sweetalert2/sweetalert2.all.min.js') ?>"></script>
    <script src="<?= assetUrl('assets/vendor/qrcode/qrcode.min.js') ?>"></script>
    <script src="<?= assetUrl('assets/vendor/html2pdf/html2pdf.bundle.min.js') ?>" defer fetchpriority="low"></script>
    <script src="<?= assetUrl('assets/js/pdf_document_exporter.js') ?>" defer></script>
    <script>
    // Muat pas lebar layar (ponsel setelah pindai QR). Layar saja: @media print & exporter PDF memakai zoom 1.
    (function () {
        const box = document.querySelector('main.doc-scroll');
        const sheets = box ? Array.from(box.querySelectorAll('.page-sheet.renops-smeac')) : [];
        if (!sheets.length) return;
        // Lebar asli tiap lembar (portrait 210mm, landscape 297mm), diukur sebelum zoom.
        const widths = sheets.map((sh) => sh.offsetWidth);
        const supportsZoom = typeof document !== 'undefined' && document.body && ('zoom' in document.body.style);
        const fit = () => sheets.forEach((sh, i) => {
            const ratio = Math.min(1, (box.clientWidth - 16) / widths[i]);
            sh.style.zoom = String(Math.min(1, (box.clientWidth - 16) / widths[i]));
            if (!supportsZoom) {
                sh.style.transform = ratio < 1 ? `scale(${ratio})` : '';
                sh.style.transformOrigin = 'top left';
                sh.style.marginBottom = ratio < 1 ? `-${Math.round((1 - ratio) * sh.offsetHeight)}px` : '';
            }
        });
        fit();
        window.addEventListener('resize', fit);
    })();

    // QR verifikasi berlogo (dipindah dari renops_print.php): canvas digambar lalu disalin ke <img> agar tajam saat cetak/PDF.
    document.addEventListener('DOMContentLoaded', function () {
        const canvas = document.getElementById('qrCanvas');
        const imgEl = document.getElementById('qrImg');
        const logoDataUri = <?= jsonSafe(getAppLogoDataUri()) ?>;
        if (!canvas || !canvas.dataset.qrUrl || typeof QRCode === 'undefined') {
            return;
        }
        QRCode.toCanvas(canvas, canvas.dataset.qrUrl, {
            width: 200,
            margin: 1,
            color: { dark: '#0a0f1d', light: '#ffffff' },
            errorCorrectionLevel: 'H'
        }, function (err) {
            if (err) {
                console.warn('QR code generation error:', err);
                return;
            }
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            const size = canvas.width;
            const logoImg = new Image();

            function drawCenterEmblem() {
                const logoSize = Math.floor(size * 0.22);
                const center = (size - logoSize) / 2;
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.arc(size / 2, size / 2, Math.floor(logoSize / 2) + 4, 0, Math.PI * 2);
                ctx.fill();
                ctx.strokeStyle = '#cbd5e1';
                ctx.lineWidth = 1.5;
                ctx.stroke();

                if (logoImg.naturalWidth > 0) {
                    ctx.save();
                    ctx.beginPath();
                    ctx.arc(size / 2, size / 2, Math.floor(logoSize / 2), 0, Math.PI * 2);
                    ctx.clip();
                    ctx.drawImage(logoImg, center, center, logoSize, logoSize);
                    ctx.restore();
                } else {
                    ctx.fillStyle = '#ea580c';
                    ctx.beginPath();
                    ctx.arc(size / 2, size / 2, Math.floor(logoSize / 2), 0, Math.PI * 2);
                    ctx.fill();
                    ctx.fillStyle = '#ffffff';
                    ctx.font = 'bold ' + Math.floor(logoSize * 0.44) + 'px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText('SAR', size / 2, size / 2 + 1);
                }

                try {
                    if (imgEl) {
                        const dataUrl = canvas.toDataURL('image/png');
                        imgEl.src = dataUrl;
                        imgEl.classList.remove('qr-off');
                        canvas.classList.add('qr-off');
                    }
                } catch (e) {
                    console.warn('Sync to img error:', e);
                }
            }

            if (logoDataUri) {
                logoImg.onload = drawCenterEmblem;
                logoImg.onerror = drawCenterEmblem;
                logoImg.src = logoDataUri;
            } else {
                drawCenterEmblem();
            }
        });
    });
    </script>
</body>
</html>
