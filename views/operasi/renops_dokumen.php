<?php
/**
 * QR-SAR - Editor draf Dokumen RENOPS (Opsi A: edit langsung di kertas).
 *
 * @var int $idRenops
 * @var int $idOperasi
 * @var array $doc  Kontrak Data Dokumen (resolve())
 * @var int $rev
 * @var ?array $terbit
 * @var bool $belumTerbit
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

$meta = $doc['meta'] ?? [];
$tocItems = [
    ['key' => 'awareness',        'code' => 'A', 'label' => 'Situation',             'sub' => false],
    ['key' => 'upaya_sebelumnya', 'code' => '',  'label' => 'Initial Action',        'sub' => true],
    ['key' => 'mission',          'code' => 'B', 'label' => 'Mission',               'sub' => false],
    ['key' => 'waktu',            'code' => 'C', 'label' => 'Implementation',        'sub' => false],
    ['key' => 'aset',             'code' => '',  'label' => 'Alokasi Unsur',         'sub' => true],
    ['key' => 'sru',              'code' => '',  'label' => 'Penugasan SRU',         'sub' => true],
    ['key' => 'operation_stage',  'code' => 'D', 'label' => 'Operation Stage',       'sub' => false],
    ['key' => 'administrasi',     'code' => 'E', 'label' => 'Adm & Logistik',        'sub' => false],
    ['key' => 'struktur',         'code' => 'F', 'label' => 'Koordinasi & Struktur', 'sub' => false],
];
$badge = $terbit ? 'TERBIT v' . (int)$terbit['versi'] : 'DRAF';
$namaOps = trim((string)($meta['nama_operasi'] ?? ''));
$hariLabel = (string)($meta['hari_label'] ?? '');
$tglLabel = TemplateHelper::formatTanggalSimple((string)($meta['tanggal'] ?? ''));
?>
<style>
  /* === Scoped Editor Chrome (Screen Only — Tidak Mengubah Struktur / Cetak Dokumen SMEAC) === */
  .rdoc-root {
    --rdoc-shadow: 0 1px 2px rgba(15, 23, 42, 0.05), 0 10px 26px -18px rgba(15, 23, 42, 0.16);
    --rdoc-desk-bg: #e8eef5;
    --rdoc-desk-dot: rgba(100, 116, 139, 0.22);
    --rdoc-desk-border: rgba(148, 163, 184, 0.45);
    --rdoc-bar-h: 72px;
    --rdoc-surface: color-mix(in srgb, var(--bg-card) 94%, transparent);
    --rdoc-subtle: var(--bg-card-subtle);
    --rdoc-border: var(--border-color);
    --rdoc-accent: var(--primary, #f97316);
    --rdoc-accent-hover: var(--primary-hover, #ea580c);
    --rdoc-text: var(--text-main);
    --rdoc-muted: var(--text-muted);
  }
  html.dark .rdoc-root,
  html[data-theme="dark"] .rdoc-root {
    --rdoc-shadow: 0 2px 4px rgba(2, 6, 23, 0.48), 0 16px 36px -20px rgba(2, 6, 23, 0.78), inset 0 1px 0 rgba(255, 255, 255, 0.05);
    --rdoc-desk-bg: #0f172a;
    --rdoc-desk-dot: rgba(148, 163, 184, 0.15);
    --rdoc-desk-border: rgba(51, 65, 85, 0.85);
    --rdoc-surface: color-mix(in srgb, var(--bg-card) 92%, transparent);
  }

  /* Command Bar (Static di ponsel agar kertas lega; Sticky di bawah navbar 64px pada tablet/desktop) */
  .rdoc-bar {
    position: relative;
    z-index: 20;
    background: var(--rdoc-surface);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid var(--rdoc-border);
    border-radius: 1rem;
    box-shadow: var(--rdoc-shadow);
    padding: 0.7rem 0.85rem;
  }
  @media (min-width: 768px) {
    .rdoc-bar {
      position: sticky;
      top: 4.5rem;
      padding: 0.75rem 1rem;
    }
  }
  .rdoc-bar-grid {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }
  @media (min-width: 1024px) {
    .rdoc-bar-grid {
      flex-direction: row;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
    }
  }

  .rdoc-identity {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    min-width: 0;
    flex: 1 1 auto;
  }
  .rdoc-title-block {
    min-width: 0;
    flex: 1 1 auto;
  }
  .rdoc-meta-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.375rem 0.5rem;
  }
  .rdoc-doc-code {
    font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
    font-variant-numeric: tabular-nums;
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--rdoc-text);
    letter-spacing: -0.01em;
  }
  .rdoc-doc-date {
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--rdoc-muted);
  }
  .rdoc-doc-ops {
    font-size: clamp(0.75rem, 0.72rem + 0.15vw, 0.8125rem);
    font-weight: 600;
    color: var(--rdoc-muted);
    margin-top: 0.125rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  /* Status Pills */
  .rdoc-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-size: 0.6875rem;
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: 0.01em;
    white-space: nowrap;
    border: 1px solid transparent;
  }
  .rdoc-pill-draft {
    background: #fef3c7;
    color: #92400e;
    border-color: #fde68a;
  }
  .rdoc-pill-published {
    background: #d1fae5;
    color: #065f46;
    border-color: #a7f3d0;
  }
  .rdoc-pill-warn {
    background: #ffe4e6;
    color: #9f1239;
    border-color: #fecdd3;
  }
  .rdoc-pill-unsaved {
    background: color-mix(in srgb, var(--rdoc-accent) 14%, transparent);
    color: var(--rdoc-accent-hover);
    border-color: color-mix(in srgb, var(--rdoc-accent) 34%, transparent);
  }
  .rdoc-unsaved-dot {
    width: 0.375rem;
    height: 0.375rem;
    border-radius: 9999px;
    background: currentColor;
    flex-shrink: 0;
  }
  .rdoc-msg-ok {
    border-color: #6ee7b7;
    background: #ecfdf5;
    color: #065f46;
  }
  .rdoc-msg-err {
    border-color: #fda4af;
    background: #fff1f2;
    color: #9f1239;
  }
  html.dark .rdoc-root .rdoc-msg-ok,
  html[data-theme="dark"] .rdoc-root .rdoc-msg-ok {
    border-color: rgba(16, 185, 129, 0.45);
    background: rgba(6, 78, 59, 0.35);
    color: #a7f3d0;
  }
  html.dark .rdoc-root .rdoc-msg-err,
  html[data-theme="dark"] .rdoc-root .rdoc-msg-err {
    border-color: rgba(244, 63, 94, 0.45);
    background: rgba(136, 19, 55, 0.35);
    color: #fecdd3;
  }
  html.dark .rdoc-root .rdoc-pill-draft,
  html[data-theme="dark"] .rdoc-root .rdoc-pill-draft {
    background: rgba(245, 158, 11, 0.18);
    color: #fcd34d;
    border-color: rgba(245, 158, 11, 0.35);
  }
  html.dark .rdoc-root .rdoc-pill-published,
  html[data-theme="dark"] .rdoc-root .rdoc-pill-published {
    background: rgba(16, 185, 129, 0.18);
    color: #6ee7b7;
    border-color: rgba(16, 185, 129, 0.35);
  }
  html.dark .rdoc-root .rdoc-pill-warn,
  html[data-theme="dark"] .rdoc-root .rdoc-pill-warn {
    background: rgba(244, 63, 94, 0.18);
    color: #fda4af;
    border-color: rgba(244, 63, 94, 0.35);
  }
  html.dark .rdoc-root .rdoc-pill-unsaved,
  html[data-theme="dark"] .rdoc-root .rdoc-pill-unsaved {
    color: #fdba74;
  }

  /* Accessible Action Toolbar */
  .rdoc-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
    flex-shrink: 0;
  }
  .rdoc-toolbar-group {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem;
  }
  .rdoc-sep {
    display: none;
    width: 1px;
    height: 1.5rem;
    border-left: 1px solid var(--rdoc-border);
    margin: 0 0.125rem;
  }
  @media (min-width: 640px) {
    .rdoc-sep { display: inline-block; }
  }

  /* Tactile Buttons (WCAG Target Size + Forced Colors + Reduced Motion) */
  .rdoc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-inline-size: 2.25rem;
    min-block-size: 2.25rem;
    padding: 0.45rem 0.8rem;
    border-radius: 0.625rem;
    font-size: 0.75rem;
    font-weight: 700;
    line-height: 1.2;
    text-decoration: none;
    cursor: pointer;
    border: 1px solid transparent;
    white-space: nowrap;
    user-select: none;
  }
  @media (pointer: coarse) {
    .rdoc-btn {
      min-inline-size: 2.75rem;
      min-block-size: 2.75rem;
      padding: 0.55rem 0.9rem;
    }
  }
  .rdoc-btn svg {
    width: 0.95rem;
    height: 0.95rem;
    flex-shrink: 0;
  }
  .rdoc-btn:focus-visible {
    outline: 2px solid var(--rdoc-accent);
    outline-offset: 2px;
  }
  .rdoc-btn:disabled,
  .rdoc-btn[aria-disabled="true"] {
    opacity: 0.58;
    cursor: not-allowed;
  }
  .rdoc-btn-ghost {
    background: var(--rdoc-subtle);
    color: var(--rdoc-text);
    border-color: var(--rdoc-border);
  }
  .rdoc-btn-secondary {
    background: #334155;
    color: #ffffff;
    border-color: #475569;
  }
  .rdoc-btn-primary {
    background: var(--rdoc-accent);
    color: #ffffff;
    border-color: transparent;
    box-shadow: 0 1px 2px rgba(234, 88, 12, 0.25);
  }
  .rdoc-btn-outline {
    background: var(--bg-card);
    color: var(--rdoc-text);
    border-color: var(--rdoc-border);
  }
  .rdoc-btn-indigo {
    background: #4f46e5;
    color: #ffffff;
    border-color: transparent;
  }
  .rdoc-btn-toggle[aria-pressed="true"] {
    background: color-mix(in srgb, var(--rdoc-accent) 12%, var(--rdoc-subtle));
    color: var(--rdoc-accent-hover);
    border-color: color-mix(in srgb, var(--rdoc-accent) 34%, var(--rdoc-border));
  }
  html.dark .rdoc-root .rdoc-btn-toggle[aria-pressed="true"],
  html[data-theme="dark"] .rdoc-root .rdoc-btn-toggle[aria-pressed="true"] {
    color: #fdba74;
  }

  @media (hover: hover) {
    .rdoc-btn-ghost:hover:not(:disabled) {
      border-color: color-mix(in srgb, var(--rdoc-accent) 40%, var(--rdoc-border));
      color: var(--rdoc-accent-hover);
    }
    .rdoc-btn-secondary:hover:not(:disabled) { background: #1e293b; }
    .rdoc-btn-primary:hover:not(:disabled) { background: var(--rdoc-accent-hover); }
    .rdoc-btn-outline:hover:not(:disabled) {
      background: var(--rdoc-subtle);
      border-color: color-mix(in srgb, var(--rdoc-accent) 42%, var(--rdoc-border));
    }
    .rdoc-btn-indigo:hover:not(:disabled) { background: #4338ca; }
  }
  @media (prefers-reduced-motion: no-preference) {
    .rdoc-btn {
      transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease, transform 120ms ease, box-shadow 150ms ease;
    }
    .rdoc-btn:active:not(:disabled) { transform: scale(0.98); }
  }
  @media (forced-colors: active) {
    .rdoc-btn, .rdoc-toc-link {
      border: 1px solid ButtonText;
    }
    .rdoc-btn-primary,
    .rdoc-btn-toggle[aria-pressed="true"],
    .rdoc-toc-link[aria-current="true"] {
      background: Highlight;
      color: HighlightText;
      forced-color-adjust: none;
    }
  }

  /* Alert & Status Banner */
  .rdoc-alert-closed {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    border-radius: 0.875rem;
    border: 1px solid #fbbf24;
    background: #fffbeb;
    color: #92400e;
    padding: 0.75rem 1rem;
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1.5;
  }
  html.dark .rdoc-root .rdoc-alert-closed,
  html[data-theme="dark"] .rdoc-root .rdoc-alert-closed {
    background: rgba(245, 158, 11, 0.12);
    border-color: rgba(245, 158, 11, 0.45);
    color: #fde68a;
  }

  /* Workspace Grid (Mobile: Full-width Paper + Drawer; Desktop: Outline Rail + Paper Desk) */
  .rdoc-workspace {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    min-width: 0;
  }
  .rdoc-aside {
    display: none;
    width: 14.75rem;
    flex-shrink: 0;
    position: sticky;
    top: calc(4.5rem + var(--rdoc-bar-h) + 0.75rem);
    max-height: calc(100dvh - 4.5rem - var(--rdoc-bar-h) - 1.5rem);
    overflow-y: auto;
    scrollbar-width: thin;
  }
  @media (min-width: 1024px) {
    .rdoc-aside { display: block; }
    .rdoc-workspace.is-toc-collapsed .rdoc-aside { display: none; }
  }

  .rdoc-card {
    background: var(--bg-card);
    border: 1px solid var(--rdoc-border);
    border-radius: 0.9rem;
    box-shadow: var(--rdoc-shadow);
  }

  /* TOC Navigation Items */
  .rdoc-toc-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.7rem 0.85rem 0.55rem;
    border-bottom: 1px solid var(--rdoc-border);
  }
  .rdoc-toc-heading {
    font-size: 0.6875rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--rdoc-muted);
    margin: 0;
  }
  .rdoc-zoom-badge {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-variant-numeric: tabular-nums;
    font-size: 0.65rem;
    font-weight: 700;
    padding: 0.12rem 0.42rem;
    border-radius: 9999px;
    background: var(--rdoc-subtle);
    color: var(--rdoc-muted);
    border: 1px solid var(--rdoc-border);
  }
  .rdoc-toc-list {
    padding: 0.5rem;
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
  }
  .rdoc-toc-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.42rem 0.6rem;
    border-radius: 0.55rem;
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--rdoc-text);
    text-decoration: none;
    border: 1px solid transparent;
    line-height: 1.3;
  }
  .rdoc-toc-link.is-sub {
    padding-left: 1.85rem;
    font-size: 0.72rem;
    font-weight: 500;
    color: var(--rdoc-muted);
  }
  .rdoc-toc-link.is-sub::after {
    content: "";
    position: absolute;
    left: 1.05rem;
    top: 50%;
    width: 0.4rem;
    height: 1px;
    background: var(--rdoc-border);
  }
  .rdoc-toc-code {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 1.25rem;
    height: 1.25rem;
    border-radius: 0.375rem;
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 0.6875rem;
    font-weight: 800;
    background: var(--rdoc-subtle);
    color: var(--rdoc-muted);
    flex-shrink: 0;
  }
  .rdoc-toc-link:focus-visible {
    outline: 2px solid var(--rdoc-accent);
    outline-offset: 1px;
  }
  @media (hover: hover) {
    .rdoc-toc-link:hover {
      background: var(--rdoc-subtle);
      color: var(--rdoc-text);
    }
  }
  .rdoc-toc-link[aria-current="true"] {
    background: color-mix(in srgb, var(--rdoc-accent) 12%, transparent);
    border-color: color-mix(in srgb, var(--rdoc-accent) 28%, transparent);
    color: var(--rdoc-accent-hover);
    font-weight: 700;
  }
  html.dark .rdoc-root .rdoc-toc-link[aria-current="true"],
  html[data-theme="dark"] .rdoc-root .rdoc-toc-link[aria-current="true"] {
    color: #fdba74;
  }
  .rdoc-toc-link[aria-current="true"]::before {
    content: "";
    position: absolute;
    left: 0;
    top: 22%;
    bottom: 22%;
    width: 3px;
    border-radius: 9999px;
    background: var(--rdoc-accent);
  }
  .rdoc-toc-link[aria-current="true"] .rdoc-toc-code {
    background: var(--rdoc-accent);
    color: #ffffff;
  }

  /* Editing Guide Card */
  .rdoc-guide {
    padding: 0.75rem 0.85rem;
    font-size: 0.7rem;
    color: var(--rdoc-muted);
    line-height: 1.45;
  }
  .rdoc-guide-title {
    font-size: 0.6875rem;
    font-weight: 800;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--rdoc-text);
    margin: 0 0 0.5rem;
  }
  .rdoc-guide-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    margin-bottom: 0.4rem;
  }
  .rdoc-chip-auto {
    font-size: 0.625rem;
    font-weight: 700;
    padding: 0.1rem 0.4rem;
    border-radius: 9999px;
    background: #e2e8f0;
    color: #475569;
    flex-shrink: 0;
  }
  .rdoc-chip-edit {
    font-size: 0.625rem;
    font-weight: 700;
    padding: 0.1rem 0.4rem;
    border-radius: 9999px;
    background: #fef3c7;
    color: #b45309;
    flex-shrink: 0;
  }
  .rdoc-kbd {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 0.65rem;
    font-weight: 700;
    padding: 0.08rem 0.35rem;
    border-radius: 0.3rem;
    background: var(--rdoc-subtle);
    border: 1px solid var(--rdoc-border);
    color: var(--rdoc-text);
  }

  /* Drafting Desk Canvas behind A4 Sheets */
  .rdoc-desk {
    flex: 1 1 auto;
    min-width: 0;
    overflow-x: auto;
    border-radius: 1rem;
    border: 1px solid var(--rdoc-desk-border);
    background-color: var(--rdoc-desk-bg);
    background-image: radial-gradient(var(--rdoc-desk-dot) 1px, transparent 1px);
    background-size: 18px 18px;
    padding: 0.75rem 1.25rem 1.5rem 0.75rem;
  }
  @media (min-width: 640px) {
    .rdoc-desk { padding: 1.25rem 3.5rem 2rem 1.25rem; }
  }
  @media (min-width: 1024px) {
    .rdoc-desk { padding: 1.5rem 4.25rem 2.5rem 1.5rem; }
  }

  /* Scoped Screen-Only Draft Paper Enhancements (Zero Effect on Print / Final / Pagination) */
  @media screen {
    #renopsPaper .page-sheet.renops-smeac {
      border-radius: 4px;
      border: 1px solid rgba(15, 23, 42, 0.1);
      box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08), 0 18px 38px -16px rgba(15, 23, 42, 0.28);
    }
    #renopsPaper .page-sheet.renops-smeac.is-draft [contenteditable] {
      border-radius: 2px;
      transition: outline-color 140ms ease, background-color 140ms ease;
    }
    @media (hover: hover) {
      #renopsPaper .page-sheet.renops-smeac.is-draft [contenteditable]:hover {
        outline: 1.5px dashed rgba(249, 115, 22, 0.55);
        outline-offset: 2px;
        background-color: rgba(255, 247, 237, 0.55);
      }
    }
    #renopsPaper .page-sheet.renops-smeac.is-draft [contenteditable]:focus,
    #renopsPaper .page-sheet.renops-smeac.is-draft [contenteditable].is-fmt-active {
      outline: 2px solid #ea580c;
      outline-offset: 2px;
      background-color: rgba(255, 247, 237, 0.85);
    }
    #renopsPaper .page-sheet.renops-smeac.is-draft [data-sec].rdoc-jump-flash {
      outline: 2px solid #f97316;
      outline-offset: 4px;
      border-radius: 4px;
    }
    #renopsPaper .sec-ctl {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 6px;
      margin: 4px 0 6px !important;
    }
    #renopsPaper .sec-ctl button {
      margin-right: 0 !important;
      padding: 2px 9px;
      border-radius: 9999px;
      font-size: 10.5px;
      font-weight: 700;
      border: 1px solid currentColor;
      background: rgba(255, 255, 255, 0.92);
      cursor: pointer;
    }
    @media (hover: hover) {
      #renopsPaper .sec-ctl button:hover {
        background: #f8fafc;
        filter: brightness(0.95);
      }
    }
    #renopsPaper .sec-reset {
      padding: 1px 6px;
      border-radius: 9999px;
      border: 1px solid #fecaca;
      background: #fef2f2;
      cursor: pointer;
    }
    @media (hover: hover) {
      #renopsPaper .sec-reset:hover { background: #fee2e2; }
    }
  }

  /* Native <dialog> Navigation Drawer (Mobile / Tablet — Scroll-Snap Swipe-to-Dismiss) */
  .rdoc-drawer {
    --drawer-width: min(19.5rem, 84dvw, calc(100dvw - 24px));
    --drawer-backdrop: 0;
    inset: 0;
    width: auto;
    height: auto;
    max-width: none;
    max-height: none;
    margin: 0;
    padding: 0;
    background: transparent;
    border: 0;
    overflow: visible;
  }
  .rdoc-drawer::backdrop {
    background: #020617;
    opacity: calc(var(--drawer-backdrop) * 0.56);
  }
  .rdoc-drawer-scroller {
    position: relative;
    display: grid;
    grid-template-columns: var(--drawer-width) 100%;
    overflow-x: scroll;
    overscroll-behavior: none;
    scrollbar-width: none;
    scroll-snap-type: x mandatory;
  }
  .rdoc-drawer-scroller::-webkit-scrollbar { display: none; }
  @media (prefers-reduced-motion: no-preference) {
    .rdoc-drawer-scroller { scroll-behavior: smooth; }
  }
  .rdoc-drawer-scroller::after {
    content: "";
    scroll-snap-align: end;
    scroll-initial-target: nearest;
  }
  .rdoc-drawer-sheet {
    display: flex;
    flex-direction: column;
    height: 100svh;
    background: var(--bg-card);
    color: var(--rdoc-text);
    border-right: 1px solid var(--rdoc-border);
    box-shadow: 8px 0 30px rgba(2, 6, 23, 0.25);
    overflow-y: auto;
    scroll-snap-align: start;
    scrollbar-width: thin;
  }
  @supports (animation-timeline: scroll()) {
    .rdoc-drawer {
      timeline-scope: --rdoc-drawer-fade;
      animation: rdoc-fade-backdrop linear both;
      animation-timeline: --rdoc-drawer-fade;
    }
    .rdoc-drawer-scroller {
      scroll-timeline: --rdoc-drawer-fade x;
    }
    @property --drawer-backdrop {
      syntax: '<number>';
      inherits: true;
      initial-value: 0;
    }
    @keyframes rdoc-fade-backdrop {
      0% { --drawer-backdrop: 1; }
      100% { --drawer-backdrop: 0; }
    }
  }

  @media print {
    .rdoc-desk {
      border: none !important;
      background: transparent !important;
      padding: 0 !important;
      overflow: visible !important;
    }
  }
</style>

<div class="rdoc-root max-w-full mx-auto space-y-3 pb-24" id="renopsDokumenApp"
     data-id-renops="<?= (int)$idRenops ?>" data-id-operasi="<?= (int)$idOperasi ?>" data-rev="<?= (int)$rev ?>"
     data-versi="<?= (int)($terbit['versi'] ?? 0) ?>">
<?php $docStylesRaw = is_array($doc['styles'] ?? null) ? $doc['styles'] : ['global' => [], 'elements' => []]; ?>
<script id="renopsDokBootstrap" type="application/json"><?= jsonSafe([
    'baseUrl' => BASE_URL,
    'idRenops' => (int)$idRenops,
    'idOperasi' => (int)$idOperasi,
    'namaOperasi' => $namaOps,
    'styles' => [
        'global' => (object)(is_array($docStylesRaw['global'] ?? null) ? $docStylesRaw['global'] : []),
        'elements' => (object)(is_array($docStylesRaw['elements'] ?? null) ? $docStylesRaw['elements'] : []),
    ],
]) ?></script>

  <!-- Sticky Command Bar & Accessible Action Toolbar -->
  <section class="no-print rdoc-bar" id="renopsCommandBar" aria-label="Bilah kendali editor draf dokumen RENOPS">
    <div class="rdoc-bar-grid">
      <div class="rdoc-identity">
        <a href="<?= BASE_URL ?>/operasi_detail.php?id=<?= (int)$idOperasi ?>&tab=renops"
           class="rdoc-btn rdoc-btn-ghost shrink-0"
           title="Kembali ke tab RENOPS Detail Operasi">
          <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
          <span class="hidden sm:inline">Detail Operasi</span>
        </a>

        <button type="button"
                id="btnMobileTocOpen"
                class="rdoc-btn rdoc-btn-ghost lg:hidden shrink-0"
                aria-label="Buka Daftar Isi Dokumen"
                aria-expanded="false"
                aria-controls="renopsTocDrawer"
                title="Daftar Isi SMEAC">
          <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/></svg>
          <span class="hidden sm:inline">Daftar Isi</span>
        </button>

        <button type="button"
                id="btnDesktopTocToggle"
                class="rdoc-btn rdoc-btn-ghost rdoc-btn-toggle hidden lg:inline-flex shrink-0"
                aria-label="Tampilkan atau sembunyikan Daftar Isi"
                aria-pressed="true"
                aria-controls="renopsTocAside"
                title="Tampilkan / sembunyikan panel Daftar Isi">
          <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="9" y1="4" x2="9" y2="20"/></svg>
        </button>

        <div class="rdoc-title-block">
          <div class="rdoc-meta-row">
            <span class="rdoc-doc-code">RENOPS H.<?= e($hariLabel) ?></span>
            <?php if ($tglLabel !== ''): ?>
              <span class="rdoc-doc-date">&bull; <?= e($tglLabel) ?></span>
            <?php endif; ?>
            <span class="rdoc-pill <?= $terbit ? 'rdoc-pill-published' : 'rdoc-pill-draft' ?>" id="badgeStatus"><?= e($badge) ?></span>
            <?php if ($terbit && $belumTerbit): ?>
              <span class="rdoc-pill rdoc-pill-warn" id="badgeBelumTerbit">Ada perubahan belum diterbitkan</span>
            <?php endif; ?>
            <span class="rdoc-pill rdoc-pill-unsaved hidden" id="badgeUnsaved" aria-live="polite">
              <span class="rdoc-unsaved-dot" aria-hidden="true"></span>
              <span>Belum disimpan</span>
            </span>
          </div>
          <?php if ($namaOps !== ''): ?>
            <p class="rdoc-doc-ops" title="<?= e($namaOps) ?>"><?= e($namaOps) ?></p>
          <?php endif; ?>
        </div>
      </div>

      <div class="rdoc-toolbar" id="renopsActionToolbar" role="toolbar" focusgroup="toolbar wrap" aria-label="Aksi dokumen RENOPS" aria-controls="renopsPaper">
        <div class="rdoc-toolbar-group" role="group" aria-label="Simpan dan penerbitan">
          <button type="button" id="btnSimpanDraf" class="rdoc-btn rdoc-btn-secondary" title="Simpan perubahan draf (Ctrl+S)">
            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            <span>Simpan Draf</span>
          </button>
          <button type="button" id="btnTerbitkan" class="rdoc-btn rdoc-btn-primary disabled:opacity-60" title="Bekukan dokumen dan terbitkan QR verifikasi resmi">
            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v3h-1M14 20h7"/></svg>
            <span>Terbitkan QR</span>
          </button>
        </div>

        <span class="rdoc-sep" role="separator" aria-orientation="vertical"></span>

        <div class="rdoc-toolbar-group" role="group" aria-label="Cetak dan ekspor PDF">
          <a href="<?= BASE_URL ?>/operasi.php?action=print_renops&amp;draf=1&amp;id_renops=<?= (int)$idRenops ?>"
             target="_blank" rel="noopener"
             id="btnCetakDraf"
             title="Cetak / unduh PDF draf (watermark DRAF, tanpa QR)"
             class="rdoc-btn rdoc-btn-outline">
            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <span>Cetak Draf / PDF</span>
          </a>
          <?php if ($terbit): ?>
            <a href="<?= BASE_URL ?>/operasi.php?action=print_renops&amp;id_renops=<?= (int)$idRenops ?>"
               target="_blank" rel="noopener"
               id="btnCetak"
               title="Cetak / unduh PDF versi terbit ber-QR"
               class="rdoc-btn rdoc-btn-indigo">
              <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="m9 15 2 2 4-4"/></svg>
              <span>Cetak Terbit / PDF</span>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <input type="file" id="inputFoto" class="hidden" multiple accept="image/*,image/jpeg,image/png,image/webp,image/gif">
  </section>

  <?php if (!empty($meta['closed'])): ?>
    <div data-closed-warning class="no-print rdoc-alert-closed" role="alert">
      <svg class="w-4 h-4 shrink-0 mt-0.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
      <span>Operasi ini sudah berstatus CLOSED. Tabel 1 (Data Kejadian) menampilkan status korban TERAKHIR. Periksa dan koreksi dulu sebelum menerbitkan dokumen.</span>
    </div>
  <?php endif; ?>

  <div id="renopsMsg" class="no-print hidden rounded-xl border px-4 py-2.5 text-xs font-semibold" role="status" aria-live="polite"></div>

  <!-- Mobile & Tablet TOC Navigation Drawer (<dialog> top-layer + swipe-to-dismiss) -->
  <dialog class="no-print rdoc-drawer" id="renopsTocDrawer" aria-label="Daftar Isi Dokumen RENOPS">
    <div class="rdoc-drawer-scroller">
      <div class="rdoc-drawer-sheet">
        <div class="rdoc-toc-head">
          <p class="rdoc-toc-heading">Daftar Isi SMEAC</p>
          <button type="button" id="btnMobileTocClose" class="rdoc-btn rdoc-btn-ghost" aria-label="Tutup Daftar Isi" autofocus>
            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <nav id="renopsMobileToc" class="rdoc-toc-list" aria-label="Navigasi bagian dokumen (mobile)">
          <?php foreach ($tocItems as $item): ?>
            <a href="#" data-goto="<?= e($item['key']) ?>" class="rdoc-toc-link<?= $item['sub'] ? ' is-sub' : '' ?>">
              <?php if ($item['code'] !== ''): ?>
                <span class="rdoc-toc-code" aria-hidden="true"><?= e($item['code']) ?></span>
              <?php endif; ?>
              <span class="truncate"><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
        <div class="mt-auto border-t border-slate-200 dark:border-slate-800 rdoc-guide">
          <p class="rdoc-guide-title">Panduan Sunting</p>
          <div class="rdoc-guide-row"><span class="rdoc-chip-auto">Otomatis</span><span>Sinkron dari data operasi</span></div>
          <div class="rdoc-guide-row"><span class="rdoc-chip-edit">Disunting</span><span>Edit manual (dapat di-Reset)</span></div>
          <p class="mt-2">Ketuk teks atau sel tabel di kertas untuk menyunting langsung.</p>
        </div>
      </div>
    </div>
  </dialog>

  <!-- Main Workspace: Collapsible Outline Rail + Tactile A4 Document Desk -->
  <div class="rdoc-workspace" id="renopsWorkspace">
    <aside class="no-print rdoc-aside space-y-3" id="renopsTocAside">
      <div class="rdoc-card">
        <div class="rdoc-toc-head">
          <p class="rdoc-toc-heading">Daftar Isi SMEAC</p>
          <span class="rdoc-zoom-badge" id="renopsZoomPct" title="Skala tampilan kertas A4 di layar">100%</span>
        </div>
        <nav id="renopsToc" class="rdoc-toc-list" aria-label="Daftar Isi Dokumen RENOPS">
          <?php foreach ($tocItems as $item): ?>
            <a href="#" data-goto="<?= e($item['key']) ?>" class="rdoc-toc-link<?= $item['sub'] ? ' is-sub' : '' ?>">
              <?php if ($item['code'] !== ''): ?>
                <span class="rdoc-toc-code" aria-hidden="true"><?= e($item['code']) ?></span>
              <?php endif; ?>
              <span class="truncate"><?= e($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </div>

      <div class="rdoc-card rdoc-guide">
        <p class="rdoc-guide-title">Panduan Sunting</p>
        <div class="rdoc-guide-row"><span class="rdoc-chip-auto">Otomatis</span><span>Sinkron otomatis</span></div>
        <div class="rdoc-guide-row"><span class="rdoc-chip-edit">Disunting</span><span>Edit manual (Reset)</span></div>
        <p class="mt-2">Klik teks atau sel tabel di kertas untuk sunting langsung. Tekan <kbd class="rdoc-kbd">Ctrl+S</kbd> untuk simpan draf.</p>
      </div>
    </aside>

    <div class="rdoc-desk" id="renopsPaper" tabindex="0" role="region" aria-label="Lembar dokumen draf Rencana Operasi SAR">
      <?php $mode = 'draft'; $qrUrl = null; $versiLabel = ''; include __DIR__ . '/partials/renops_smeac_doc.php'; ?>
    </div>
  </div>

  <!-- Floating Format & Undo/Redo Toolbar (Layar Saja, Non-Intrusif) -->
  <div id="renopsFloatingFormatBar"
       class="no-print fixed bottom-3 left-1/2 -translate-x-1/2 z-40 max-w-[96vw] rounded-2xl border border-slate-300/90 dark:border-slate-600/90 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-xl px-2.5 py-1.5 flex flex-nowrap items-center gap-1 overflow-x-auto text-slate-700 dark:text-slate-200"
       role="toolbar"
       aria-label="Toolbar format dokumen RENOPS">
    <button type="button" id="btnRenopsFmtUndo" disabled title="Undo (Ctrl+Z)" aria-label="Undo"
            class="inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3"/></svg>
    </button>
    <button type="button" id="btnRenopsFmtRedo" disabled title="Redo (Ctrl+Y / Ctrl+Shift+Z)" aria-label="Redo"
            class="inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 15l6-6m0 0l-6-6m6 6H9a6 6 0 000 12h3"/></svg>
    </button>

    <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

    <button type="button" id="btnRenopsFmtScope" title="Ganti cakupan format: Sel aktif vs Seluruh dokumen" aria-label="Cakupan format"
            class="inline-flex items-center gap-1 px-2 h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-[11px] font-bold cursor-pointer shrink-0">
      <span id="renopsFmtScopeText">Sel</span>
    </button>
    <span id="renopsFmtTargetLabel" class="hidden lg:inline-block max-w-[140px] truncate text-[10.5px] font-medium text-slate-500 dark:text-slate-400 px-1 shrink-0" title="Elemen aktif">Seluruh Dok.</span>

    <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

    <select id="renopsFmtFont" title="Jenis Font" aria-label="Jenis Font"
            class="h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1.5 text-[11px] font-medium text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-orange-500 cursor-pointer shrink-0">
      <option value="Arial">Arial</option>
      <option value="Times New Roman">Times New Roman</option>
      <option value="Calibri">Calibri</option>
      <option value="Georgia">Georgia</option>
      <option value="Tahoma">Tahoma</option>
      <option value="Verdana">Verdana</option>
      <option value="Courier New">Courier New</option>
    </select>

    <div class="inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 overflow-hidden shrink-0">
      <button type="button" id="btnRenopsFmtSizeDec" title="Perkecil Ukuran Teks" aria-label="Perkecil ukuran teks"
              class="px-1.5 h-7 text-[11px] font-bold hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">A&minus;</button>
      <span id="renopsFmtSizeVal" class="px-1.5 text-[10.5px] font-mono font-bold text-slate-700 dark:text-slate-200 min-w-[44px] text-center select-none">10.5pt</span>
      <button type="button" id="btnRenopsFmtSizeInc" title="Perbesar Ukuran Teks" aria-label="Perbesar ukuran teks"
              class="px-1.5 h-7 text-[11px] font-bold hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer">A+</button>
    </div>

    <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

    <button type="button" id="btnRenopsFmtBold" title="Tebal (Ctrl+B)" aria-label="Tebal" aria-pressed="false"
            class="renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs font-extrabold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">B</button>
    <button type="button" id="btnRenopsFmtItalic" title="Miring (Ctrl+I)" aria-label="Miring" aria-pressed="false"
            class="renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs italic font-serif font-bold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">I</button>
    <button type="button" id="btnRenopsFmtUnderline" title="Garis Bawah (Ctrl+U)" aria-label="Garis bawah" aria-pressed="false"
            class="renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg text-xs underline font-bold hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">U</button>

    <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

    <button type="button" id="btnRenopsFmtAlignLeft" data-align="left" title="Rata Kiri" aria-label="Rata kiri" aria-pressed="false"
            class="renops-fmt-align renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M3 10h12M3 14h18M3 18h10"/></svg>
    </button>
    <button type="button" id="btnRenopsFmtAlignCenter" data-align="center" title="Rata Tengah" aria-label="Rata tengah" aria-pressed="false"
            class="renops-fmt-align renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M6 10h12M3 14h18M7 18h10"/></svg>
    </button>
    <button type="button" id="btnRenopsFmtAlignRight" data-align="right" title="Rata Kanan" aria-label="Rata kanan" aria-pressed="false"
            class="renops-fmt-align renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M9 10h12M3 14h18M11 18h10"/></svg>
    </button>
    <button type="button" id="btnRenopsFmtAlignJustify" data-align="justify" title="Rata Kiri-Kanan (Justify)" aria-label="Rata kiri-kanan" aria-pressed="false"
            class="renops-fmt-align renops-fmt-el-only inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 disabled:opacity-35 disabled:cursor-not-allowed cursor-pointer shrink-0">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3 6h18M3 10h18M3 14h18M3 18h18"/></svg>
    </button>

    <span class="w-px h-5 bg-slate-200 dark:bg-slate-700 mx-0.5 shrink-0" aria-hidden="true"></span>

    <select id="renopsFmtLineHeight" title="Spasi Baris" aria-label="Spasi baris"
            class="h-7 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1 text-[11px] font-mono text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-1 focus:ring-orange-500 cursor-pointer shrink-0">
      <option value="1">1.0</option>
      <option value="1.15">1.15</option>
      <option value="1.25">1.25</option>
      <option value="1.4">1.4</option>
      <option value="1.5">1.5</option>
      <option value="1.75">1.75</option>
    </select>

    <button type="button" id="btnRenopsFmtReset" title="Reset format sel/dokumen ke bawaan" aria-label="Reset format"
            class="inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-500/15 hover:text-rose-600 dark:hover:text-rose-400 cursor-pointer shrink-0">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182"/></svg>
    </button>

    <button type="button" id="btnRenopsFmtMinimize" title="Sembunyikan toolbar format" aria-label="Sembunyikan toolbar format"
            class="inline-flex items-center justify-center w-7 h-7 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 cursor-pointer shrink-0">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/></svg>
    </button>
  </div>

  <!-- Tombol Pil Kecil saat Toolbar Format Disembunyikan -->
  <button type="button" id="renopsFloatingFormatExpand"
          class="no-print hidden fixed bottom-4 right-4 z-40 items-center gap-1.5 px-3 py-2 rounded-full border border-slate-300 dark:border-slate-600 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-lg text-xs font-bold text-slate-800 dark:text-slate-100 hover:border-orange-400 cursor-pointer"
          title="Tampilkan toolbar format teks"
          aria-label="Tampilkan toolbar format teks">
    <span class="font-serif font-extrabold text-orange-600 dark:text-orange-400">Aa</span>
    <span>Format</span>
  </button>
</div>
<script src="<?= assetUrl('assets/vendor/sortablejs/Sortable.min.js') ?>"></script>
<script src="<?= assetUrl('assets/js/pages/siaga_khusus_studio_picker.js') ?>"></script>
<script src="<?= assetUrl('assets/js/pages/renops_dokumen.js') ?>"></script>
