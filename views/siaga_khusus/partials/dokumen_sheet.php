<?php
/**
 * QR-SAR - Partial Renderer Dokumen Resmi Siaga SAR Khusus (A4 Portrait).
 * Dipakai di editor DRAF ($mode = 'editor'), pratinjau cetak ($mode = 'pratinjau'),
 * dan halaman cetak resmi / publik ber-token ($mode = 'final').
 *
 * Variabel:
 *  - $doc (array kontrak data dari SiagaKhususComposerService::resolveDocument())
 *  - $mode ('editor' | 'pratinjau' | 'final')
 *  - $qrUrl (?string URL verifikasi saat diterbitkan)
 *  - $versiLabel (string mis. 'DRAF' / 'v1')
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    http_response_code(403);
    exit('Akses langsung ditolak.');
}

(static function (array $doc, string $mode, ?string $qrUrl, string $versiLabel): void {
    $isEditor = ($mode === 'editor');
    $isPratinjau = ($mode === 'pratinjau');
    $meta = $doc['meta'] ?? [];
    $kop = is_array($doc['kop'] ?? null) ? $doc['kop'] : [];
    $headings = is_array($doc['headings'] ?? null) ? $doc['headings'] : [];
    $bagA = is_array($doc['bagian_a'] ?? null) ? $doc['bagian_a'] : [];
    $bagB = is_array($doc['bagian_b'] ?? null) ? $doc['bagian_b'] : [];
    $bagC = is_array($doc['bagian_c'] ?? null) ? $doc['bagian_c'] : [];
    $bagD = is_array($doc['bagian_d'] ?? null) ? $doc['bagian_d'] : [];
    $pen = is_array($doc['penandatangan'] ?? null) ? $doc['penandatangan'] : [];
    $catatanTambahan = (string)($doc['catatan_tambahan'] ?? '');
    $docStyles = SiagaKhususDokumenModel::sanitizeStyles(is_array($doc['styles'] ?? null) ? $doc['styles'] : []);
    $globalCssVars = SiagaKhususDokumenModel::globalStylesToCssVars($docStyles['global']);
    $elStyles = $docStyles['elements'];
    $cssOf = static function (string $styleKey, string $baseStyle = '') use ($elStyles): string {
        $custom = isset($elStyles[$styleKey]) ? SiagaKhususDokumenModel::stylePropsToCss($elStyles[$styleKey]) : '';
        if ($baseStyle === '') {
            return $custom;
        }
        $b = rtrim($baseStyle, " \t;") . ';';
        return $b . $custom;
    };
    $buildAttrs = static function (string $cls, string $style, array $extra = []): string {
        $out = '';
        if (trim($cls) !== '') {
            $out .= ' class="' . e(trim($cls)) . '"';
        }
        if ($style !== '') {
            $out .= ' style="' . e($style) . '"';
        }
        foreach ($extra as $attr => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            $out .= ' ' . $attr . '="' . e((string)$val) . '"';
        }
        return $out;
    };
    $secEdAttr = static function (
        string $mapName,
        string $secKey,
        string $styleKey,
        string $label,
        string $extraCls = '',
        bool $isList = false,
        string $placeholder = '',
        string $baseStyle = ''
    ) use ($isEditor, $cssOf, $buildAttrs): string {
        $style = $cssOf($styleKey, $baseStyle);
        if (!$isEditor) {
            return $buildAttrs($extraCls, $style);
        }
        $kindCls = $isList ? 'sk-editable sk-editable-list' : 'sk-editable sk-editable-text';
        $cls = trim($kindCls . ' ' . $extraCls);
        return $buildAttrs($cls, $style, [
            'contenteditable' => 'plaintext-only',
            'data-section-map' => $mapName,
            'data-section-key' => $secKey,
            'data-style-key' => $styleKey,
            'data-style-label' => $label,
            'data-placeholder' => $placeholder,
        ]);
    };
    $dokEdAttr = static function (
        array $dokItem,
        string $field,
        string $styleKey,
        string $label,
        string $extraCls = '',
        string $placeholder = '',
        string $baseStyle = ''
    ) use ($isEditor, $cssOf, $buildAttrs): string {
        $style = $cssOf($styleKey, $baseStyle);
        $pid = (int)($dokItem['id_posko'] ?? 0);
        $path = (string)($dokItem['path'] ?? '');
        if (!$isEditor || $pid <= 0 || $path === '') {
            return $buildAttrs($extraCls, $style);
        }
        $cls = trim('sk-editable sk-editable-text ' . $extraCls);
        return $buildAttrs($cls, $style, [
            'contenteditable' => 'plaintext-only',
            'data-inline-scope' => 'd',
            'data-posko-id' => (string)$pid,
            'data-laporan-id' => (string)(int)($dokItem['id_laporan'] ?? 0),
            'data-dok-path' => $path,
            'data-field' => $field,
            'data-style-key' => $styleKey,
            'data-style-label' => $label,
            'data-placeholder' => $placeholder,
        ]);
    };

    // Sesuai format resmi: logo biru (BASARNAS) di kiri, logo kuning (SAR Nasional) di kanan
    $logoLeft = getAppLogo2DataUri();
    $logoRight = getAppLogoDataUri();
    $imgUrl = static function (string $relPath): string {
        $clean = ltrim(str_replace('\\', '/', $relPath), '/');
        if (str_starts_with($clean, 'data:image/')) {
            return e($clean);
        }
        return e(BASE_URL . '/' . $clean);
    };
    $renderUl = static function (array $items, string $extraClass = ''): string {
        $clean = [];
        foreach ($items as $item) {
            $txt = trim((string)$item);
            if ($txt !== '') {
                $clean[] = '<li>' . e($txt) . '</li>';
            }
        }
        if (empty($clean)) {
            return '-';
        }
        $cls = trim('sk-list ' . $extraClass);
        return '<ul class="' . $cls . '">' . implode('', $clean) . '</ul>';
    };
    $renderUpdateLines = static function (array $lines): string {
        $trimmed = [];
        foreach ($lines as $raw) {
            $trimmed[] = trim((string)$raw);
        }
        while (!empty($trimmed) && $trimmed[0] === '') {
            array_shift($trimmed);
        }
        while (!empty($trimmed) && $trimmed[count($trimmed) - 1] === '') {
            array_pop($trimmed);
        }
        if (empty($trimmed)) {
            return '-';
        }
        $parts = [];
        $prevEmpty = false;
        foreach ($trimmed as $ln) {
            if ($ln === '') {
                if (!$prevEmpty) {
                    $parts[] = '<div class="sk-upd-gap"></div>';
                }
                $prevEmpty = true;
                continue;
            }
            $prevEmpty = false;
            $parts[] = '<div class="sk-upd-line">' . e($ln) . '</div>';
        }
        return implode('', $parts);
    };
    $formatAlutItems = static function (array $alut): array {
        $out = [];
        foreach ($alut as $al) {
            $nama = trim((string)($al['nama'] ?? ''));
            if ($nama === '') continue;
            $out[] = $nama . ' (' . (int)($al['jumlah'] ?? 1) . ' ' . trim((string)($al['satuan'] ?? 'Unit')) . ')';
        }
        return $out;
    };
    $formatPotensiItems = static function (array $potensi): array {
        $out = [];
        foreach ($potensi as $pt) {
            $inst = trim((string)($pt['instansi'] ?? ''));
            if ($inst === '') continue;
            $out[] = $inst . ': ' . (int)($pt['jumlah'] ?? 0) . ' Org';
        }
        return $out;
    };
    $labelHari = (string)($meta['label_hari'] ?? 'H');
    $judulDok = (string)($meta['judul_dokumen'] ?? 'SIAGA SAR KHUSUS');
    $tglIndo = (string)($meta['tanggal_indo'] ?? ($meta['tanggal'] ?? '-'));
    $kantorSar = (string)($meta['kantor_sar'] ?? 'KANTOR PENCARIAN DAN PERTOLONGAN KELAS A KENDARI');
    $kopHeading = (string)($kop['heading'] ?? 'LAPORAN HARIAN');
    $kopSub1 = (string)($kop['sub1'] ?? $judulDok);
    $kopSub2 = (string)($kop['sub2'] ?? $kantorSar);
    $metaBaris1 = (string)($meta['baris_judul'] ?? ('LAPORAN HARIAN ' . $judulDok));
    $secATitle = (string)($headings['a'] ?? 'A. Mobile Rescue Team (Pemantauan Tim Rescue)');
    $secBTitle = (string)($headings['b'] ?? 'B. Posko Siaga SAR (Stasioner / Tetap)');
    $secCTitle = (string)($headings['c'] ?? 'C. Pelaksanaan Operasi SAR');
    $penTanggalLine = (string)($pen['tanggal_line'] ?? ('Kendari, ' . ($pen['tanggal_indo'] ?? $tglIndo)));
    $penCatatanQr = (string)($pen['catatan_qr'] ?? 'Ditandatangani secara elektronik • Pindai QR untuk verifikasi');
?>
<style>
  @page {
    size: A4 portrait;
    margin: 9mm 9mm 10mm 9mm;
  }
  .sk-doc-wrap {
    --sk-font-family: Arial, Helvetica, sans-serif;
    --sk-font-size: 8.5pt;
    --sk-line-height: 1.25;
    font-family: var(--sk-font-family);
    color: #000000;
    line-height: var(--sk-line-height);
    font-size: var(--sk-font-size);
  }
  .sk-doc-wrap table,
  .sk-doc-wrap td,
  .sk-doc-wrap th,
  .sk-doc-wrap div,
  .sk-doc-wrap p,
  .sk-doc-wrap li,
  .sk-doc-wrap span,
  .sk-doc-wrap h1,
  .sk-doc-wrap h2 {
    font-family: inherit;
  }
  .sk-sheet {
    width: 210mm;
    min-height: 297mm;
    box-sizing: border-box;
    margin: 0 auto 14px auto;
    padding: 10mm 10mm 11mm 10mm;
    background: #ffffff;
    color: #000000;
    border: 1px solid #cbd5e1;
    box-shadow: 0 10px 28px -16px rgba(15, 23, 42, 0.35);
    position: relative;
  }
  .sk-sheet-doc {
    page-break-before: always;
    break-before: page;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
  }
  .sk-watermark {
    position: absolute;
    inset: 0;
    pointer-events: none;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    z-index: 0;
  }
  .sk-watermark span {
    transform: rotate(-32deg);
    font-size: 64pt;
    font-weight: 900;
    letter-spacing: 0.14em;
    color: rgba(234, 88, 12, 0.08);
    border: 6px solid rgba(234, 88, 12, 0.10);
    padding: 10px 28px;
    border-radius: 12px;
    user-select: none;
  }
  .sk-content {
    position: relative;
    z-index: 1;
  }
  .sk-kop {
    display: grid;
    grid-template-columns: 74px 1fr 74px;
    align-items: center;
    gap: 10px;
    padding-bottom: 6px;
    border-bottom: 3px double #000000;
    margin-bottom: 8px;
  }
  .sk-kop img {
    width: 66px;
    height: 66px;
    object-fit: contain;
    display: block;
    margin: 0 auto;
  }
  .sk-kop-title {
    text-align: center;
  }
  .sk-kop-title h1 {
    font-size: 12pt;
    font-weight: 700;
    line-height: 1.2;
    margin: 0 0 2px 0;
    letter-spacing: 0.02em;
    text-transform: uppercase;
    color: #000000;
  }
  .sk-kop-title .sk-sub1 {
    font-size: 10pt;
    font-weight: 700;
    line-height: 1.2;
    margin: 0 0 2px 0;
    text-transform: uppercase;
    color: #000000;
  }
  .sk-kop-title .sk-sub2 {
    font-size: 10pt;
    font-weight: 700;
    line-height: 1.2;
    margin: 0;
    color: #000000;
    text-transform: uppercase;
  }
  table.sk-meta-tbl {
    width: 100%;
    border-collapse: collapse;
    border: 1.2px solid #000000;
    margin-bottom: 9px;
    font-size: 9pt;
    line-height: 1.25;
    background: #ffffff;
  }
  table.sk-meta-tbl td {
    border: 1px solid #000000;
    padding: 3.5px 6px;
    vertical-align: middle;
    background: #ffffff;
    color: #000000;
    font-size: 9pt;
    line-height: 1.25;
  }
  table.sk-meta-tbl td.sk-meta-h-cell {
    width: 112px;
    text-align: center;
    vertical-align: middle;
    font-size: 18pt;
    font-weight: 700;
    color: #000000;
    background: #ffffff;
  }
  .sk-sec-title {
    font-size: 9.5pt;
    font-weight: 700;
    line-height: 1.25;
    margin: 9px 0 3px 0;
    text-transform: uppercase;
    letter-spacing: 0.01em;
    color: #000000;
  }
  table.sk-tbl {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--sk-font-size);
    line-height: var(--sk-line-height);
    table-layout: fixed;
    margin-bottom: 6px;
    background: #ffffff;
  }
  table.sk-tbl th,
  table.sk-tbl td {
    border: 1px solid #000000;
    padding: 3.5px 5px;
    vertical-align: top;
    word-wrap: break-word;
    overflow-wrap: break-word;
    background: #ffffff;
    color: #000000;
    font-size: var(--sk-font-size);
    line-height: var(--sk-line-height);
  }
  table.sk-tbl thead th {
    background: #ffffff;
    color: #000000;
    font-weight: 700;
    text-align: center;
    vertical-align: middle;
    text-transform: uppercase;
    font-size: calc(var(--sk-font-size) - 0.5pt);
    line-height: 1.2;
    padding: 4px 4px;
  }
  table.sk-tbl tr {
    page-break-inside: avoid;
    break-inside: avoid;
  }
  .sk-c { text-align: center; }
  .sk-l { text-align: left; }
  .sk-j { text-align: justify; text-justify: inter-word; }
  .sk-b { font-weight: 700; }
  ul.sk-list {
    list-style-type: disc !important;
    list-style-position: outside !important;
    margin: 0 !important;
    padding: 0 0 0 14px !important;
  }
  ul.sk-list li {
    display: list-item !important;
    margin: 0 0 1px 0 !important;
    padding: 0 !important;
    line-height: inherit;
  }
  .sk-editable {
    border-radius: 3px;
    outline: none;
    transition: background-color 0.12s, box-shadow 0.12s;
    min-height: 14px;
    cursor: text;
    white-space: normal !important;
  }
  .sk-editable-list {
    white-space: normal !important;
  }
  .sk-editable-text {
    white-space: pre-line !important;
  }
  .sk-editable[data-placeholder]:empty::before {
    content: attr(data-placeholder);
    color: #94a3b8;
    font-style: italic;
    font-weight: 400;
    pointer-events: none;
  }
  .sk-editable:hover {
    background: rgba(59, 130, 246, 0.06);
    box-shadow: 0 0 0 1px dashed rgba(59, 130, 246, 0.55);
  }
  .sk-editable:focus,
  .sk-editable.is-fmt-active {
    background: rgba(254, 243, 199, 0.45);
    box-shadow: 0 0 0 1.5px #ea580c;
  }
  .sk-editable.is-dirty {
    box-shadow: 0 0 0 1.5px #d97706;
    background: rgba(254, 243, 199, 0.28);
  }
  .sk-sub-block {
    border-top: 1px dashed #64748b;
    margin-top: 4px;
    padding-top: 4px;
  }
  .sk-sub-block:first-child {
    border-top: none;
    margin-top: 0;
    padding-top: 0;
  }
  .sk-sub-title {
    font-size: 8.5pt;
    font-weight: 700;
    line-height: 1.25;
    margin: 0 0 2px 0;
    color: #000000;
  }
  .sk-upd-line {
    margin: 0;
    padding: 0;
    line-height: inherit;
  }
  .sk-upd-gap {
    height: 3px;
    line-height: 3px;
    font-size: 1px;
  }
  .sk-upd-closing {
    margin: 3px 0 0 0;
    font-style: italic;
    line-height: inherit;
    color: #000000;
  }
  .sk-kat-row td {
    background: #ffffff;
    font-weight: 700;
    font-size: 8.5pt;
    line-height: 1.25;
    text-transform: uppercase;
  }
  .sk-sign-wrap {
    margin-top: 14px;
    display: flex;
    justify-content: flex-end;
    page-break-inside: avoid;
    break-inside: avoid;
  }
  .sk-sign-box {
    width: 245px;
    text-align: center;
    font-size: 8.5pt;
    line-height: 1.3;
    color: #000000;
  }
  .sk-qr-box {
    width: 108px;
    height: 108px;
    margin: 6px auto 6px auto;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    padding: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #ffffff;
  }
  .sk-qr-box canvas,
  .sk-qr-box img {
    width: 98px;
    height: 98px;
    display: block;
  }
  .sk-qr-off {
    display: none !important;
  }
  .sk-qr-placeholder {
    width: 108px;
    height: 96px;
    margin: 6px auto;
    border: 1.5px dashed #f97316;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 7.4pt;
    font-weight: 700;
    color: #c2410c;
    background: #fff7ed;
    padding: 6px;
    text-align: center;
  }
  .sk-doc-frame {
    margin-top: 8px;
    border: 1.5px solid #0f172a;
    padding: 8px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 215mm;
    background: #f8fafc;
  }
  .sk-doc-frame img {
    max-width: 100%;
    max-height: 205mm;
    object-fit: contain;
    display: block;
  }
  .sk-doc-cap {
    margin-top: 10px;
    text-align: center;
    font-size: 10pt;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.02em;
    color: #0f172a;
  }
  .sk-doc-sub {
    text-align: center;
    font-size: 8pt;
    color: #475569;
    margin: 2px 0 0 0;
  }
  .sk-notes-box {
    margin-top: 8px;
    border: 1px solid #000000;
    background: #ffffff;
    padding: 5px 8px;
    font-size: 8.5pt;
    line-height: 1.25;
  }
  .sk-toggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 24px;
    height: 22px;
    border-radius: 4px;
    border: 1px solid #94a3b8;
    background: #ffffff;
    font-size: 8.5pt;
    font-weight: 800;
    cursor: pointer;
    color: #0f172a;
  }
  .sk-toggle-btn.is-active {
    background: #ea580c;
    border-color: #ea580c;
    color: #ffffff;
  }
  @media print {
    .sk-sheet {
      width: auto;
      min-height: 0;
      margin: 0;
      padding: 0;
      border: none;
      box-shadow: none;
    }
    .sk-sheet-doc {
      min-height: 265mm;
      page-break-before: always;
      break-before: page;
    }
    .sk-no-print {
      display: none !important;
    }
    .sk-watermark {
      display: none !important;
    }
    .sk-editable,
    .sk-editable:hover,
    .sk-editable:focus,
    .sk-editable.is-fmt-active,
    .sk-editable.is-dirty {
      background: transparent !important;
      box-shadow: none !important;
    }
    .sk-editable[data-placeholder]:empty::before {
      content: none !important;
      display: none !important;
    }
  }
</style>

<div class="sk-doc-wrap" id="skDocWrap"<?= $globalCssVars !== '' ? ' style="' . e($globalCssVars) . '"' : '' ?>>
  <!-- LEMBAR UTAMA (KOP + BAGIAN A, B, C + PENGESAHAN QR) -->
  <section class="sk-sheet">
    <?php if ($isPratinjau): ?>
      <div class="sk-watermark" aria-hidden="true"><span>DRAF</span></div>
    <?php endif; ?>

    <div class="sk-content">
      <!-- KOP SURAT 2 LOGO -->
      <header class="sk-kop">
        <div>
          <?php if ($logoLeft !== ''): ?>
            <img src="<?= $logoLeft ?>" alt="Logo Basarnas">
          <?php endif; ?>
        </div>
        <div class="sk-kop-title">
          <h1<?= $secEdAttr('text_overrides', 'kop_heading', 'kop_heading', 'Judul Kop') ?>><?= e($kopHeading) ?></h1>
          <p<?= $secEdAttr('text_overrides', 'kop_sub1', 'kop_sub1', 'Subjudul Kop 1', 'sk-sub1') ?>><?= e($kopSub1) ?></p>
          <p<?= $secEdAttr('text_overrides', 'kop_sub2', 'kop_sub2', 'Subjudul Kop 2', 'sk-sub2') ?>><?= e($kopSub2) ?></p>
        </div>
        <div>
          <?php if ($logoRight !== ''): ?>
            <img src="<?= $logoRight ?>" alt="Logo SAR Nasional">
          <?php endif; ?>
        </div>
      </header>

      <!-- METADATA & KOTAK H-LABEL (3 BARIS POLOS SESUAI FORMAT RESMI) -->
      <table class="sk-meta-tbl">
        <tr>
          <td colspan="3" class="sk-b"><div<?= $secEdAttr('text_overrides', 'meta_baris1', 'meta_baris1', 'Judul Metadata', 'sk-b', false, '', 'text-transform:uppercase;') ?>><?= e($metaBaris1) ?></div></td>
          <td rowspan="3" class="sk-meta-h-cell"><div<?= $secEdAttr('text_overrides', 'meta_hari', 'meta_hari', 'Label Hari (H)') ?>><?= e($labelHari) ?></div></td>
        </tr>
        <tr>
          <td style="width: 24%;">HARI/ TANGGAL</td>
          <td style="width: 3%; text-align: center;">:</td>
          <td><div<?= $secEdAttr('text_overrides', 'meta_tanggal', 'meta_tanggal', 'Hari / Tanggal') ?>><?= e($tglIndo) ?></div></td>
        </tr>
        <tr>
          <td>KANTOR SAR</td>
          <td style="text-align: center;">:</td>
          <td class="sk-b"><div<?= $secEdAttr('text_overrides', 'meta_kantor', 'meta_kantor', 'Nama Kantor SAR', 'sk-b') ?>><?= e($kantorSar) ?></div></td>
        </tr>
      </table>

      <!-- BAGIAN A: MOBILE RESCUE TEAM -->
      <h2<?= $secEdAttr('text_overrides', 'sec_a_title', 'sec_a_title', 'Judul Bagian A', 'sk-sec-title') ?>><?= e($secATitle) ?></h2>
      <table class="sk-tbl">
        <colgroup>
          <col style="width: 5%;">
          <col style="width: 19%;">
          <col style="width: 13%;">
          <col style="width: 20%;">
          <col style="width: 17%;">
          <col style="width: 9%;">
          <col style="width: 17%;">
        </colgroup>
        <thead>
          <tr>
            <th>No</th>
            <th>Lokasi</th>
            <th>ATD - ATA</th>
            <th>Alut</th>
            <th>Personil</th>
            <th>Renops</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bagA)): ?>
            <tr><td colspan="7" class="sk-c">Belum ada data patroli Mobile Rescue Team.</td></tr>
          <?php else: ?>
            <?php foreach ($bagA as $row): ?>
              <?php
                $rowNo = (int)($row['no'] ?? 0);
                $primaryPid = (int)($row['primary_posko_id'] ?? 0);
                $pidListStr = implode(',', array_map('intval', (array)($row['posko_ids'] ?? [])));
                $edAttr = static function (string $field, string $styleKey, string $label, bool $isList = false) use ($isEditor, $primaryPid, $pidListStr, $cssOf, $buildAttrs): string {
                    $style = $cssOf($styleKey);
                    if (!$isEditor || $primaryPid <= 0) {
                        return $buildAttrs('', $style);
                    }
                    $kindCls = $isList ? 'sk-editable sk-editable-list' : 'sk-editable sk-editable-text';
                    return $buildAttrs($kindCls, $style, [
                        'contenteditable' => 'plaintext-only',
                        'data-inline-scope' => 'a',
                        'data-posko-id' => (string)$primaryPid,
                        'data-posko-ids' => $pidListStr,
                        'data-field' => $field,
                        'data-style-key' => $styleKey,
                        'data-style-label' => $label,
                    ]);
                };
              ?>
              <tr>
                <td class="sk-c sk-b"><?= $rowNo ?></td>
                <td class="sk-l sk-b"><div<?= $secEdAttr('text_overrides', 'a_lokasi_' . $rowNo, 'a_lokasi_' . $rowNo, 'Lokasi A #' . $rowNo, 'sk-b') ?>><?= e((string)($row['lokasi'] ?? '-')) ?></div></td>
                <td class="sk-c"><div<?= $edAttr('waktu', 'a_waktu_' . $rowNo, 'ATD-ATA A #' . $rowNo, false) ?>><?= e((string)($row['atd_ata'] ?? '-')) ?></div></td>
                <td class="sk-l"><div<?= $edAttr('alut', 'a_alut_' . $rowNo, 'Alut A #' . $rowNo, true) ?>><?= $renderUl($formatAlutItems((array)($row['alut'] ?? []))) ?></div></td>
                <td class="sk-l"><div<?= $secEdAttr('text_overrides', 'a_personil_' . $rowNo, 'a_personil_' . $rowNo, 'Personil A #' . $rowNo, '', true) ?>><?= $renderUl((array)($row['personil'] ?? [])) ?></div></td>
                <td class="sk-c"><div<?= $edAttr('renops', 'a_renops_' . $rowNo, 'Renops A #' . $rowNo, false) ?>><?= e((string)($row['renops'] ?? 'Sesuai')) ?></div></td>
                <td class="sk-j"><div<?= $edAttr('patroli', 'a_patroli_' . $rowNo, 'Keterangan A #' . $rowNo, true) ?>><?= $renderUl((array)($row['keterangan'] ?? []), 'sk-j') ?></div></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- BAGIAN B: POSKO SIAGA SAR (STASIONER / TETAP) -->
      <h2<?= $secEdAttr('text_overrides', 'sec_b_title', 'sec_b_title', 'Judul Bagian B', 'sk-sec-title') ?>><?= e($secBTitle) ?></h2>
      <table class="sk-tbl">
        <colgroup>
          <col style="width: 5%;">
          <col style="width: 19%;">
          <col style="width: 18%;">
          <col style="width: 19%;">
          <col style="width: 12%;">
          <col style="width: 27%;">
        </colgroup>
        <thead>
          <tr>
            <th>No</th>
            <th>Lokasi</th>
            <th>Alut</th>
            <th>Personil</th>
            <th>Waktu</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bagB)): ?>
            <tr><td colspan="6" class="sk-c">Belum ada data Posko Siaga SAR.</td></tr>
          <?php else: ?>
            <?php foreach ($bagB as $grp): ?>
              <?php
                $subs = is_array($grp['sub_posko'] ?? null) ? $grp['sub_posko'] : [];
                $renderSubs = $subs;
                if ($isEditor && !empty($grp['empty_poskos'])) {
                    foreach ($grp['empty_poskos'] as $ep) {
                        $renderSubs[] = [
                            'id_posko' => (int)$ep['id_posko'],
                            'nama_lokasi' => (string)$ep['nama_lokasi'],
                            'alut' => [],
                            'potensi' => [],
                            'waktu' => '08.00 - 16.00 Wita',
                            'update_mode' => (string)($ep['update_mode'] ?? 'pelabuhan'),
                            'update_lines' => [],
                            'catatan_penutup' => '',
                            'is_stub' => true,
                        ];
                    }
                }
                $grpNo = (int)($grp['no'] ?? 0);
                $subEdAttr = static function (array $sp, string $field, string $stylePrefix, string $label, string $extraCls = '', bool $isList = false) use ($isEditor, $cssOf, $buildAttrs): string {
                    $pid = (int)($sp['id_posko'] ?? 0);
                    $subKey = (string)($sp['sub_key'] ?? $pid);
                    $lapIdsStr = implode(',', array_map('intval', (array)($sp['laporan_ids'] ?? [])));
                    $styleKey = $stylePrefix . '_' . $subKey;
                    $style = $cssOf($styleKey);
                    if (!$isEditor || $pid <= 0) {
                        return $buildAttrs($extraCls, $style);
                    }
                    $modeStr = (string)($sp['update_mode'] ?? 'pelabuhan');
                    $kindCls = $isList ? 'sk-editable sk-editable-list' : 'sk-editable sk-editable-text';
                    return $buildAttrs(trim($kindCls . ' ' . $extraCls), $style, [
                        'contenteditable' => 'plaintext-only',
                        'data-inline-scope' => 'b',
                        'data-posko-id' => (string)$pid,
                        'data-laporan-ids' => $lapIdsStr,
                        'data-mode' => $modeStr,
                        'data-field' => $field,
                        'data-style-key' => $styleKey,
                        'data-style-label' => $label,
                    ]);
                };
              ?>
              <?php if (empty($renderSubs)): ?>
                <tr>
                  <td class="sk-c sk-b"><?= $grpNo ?></td>
                  <td class="sk-l sk-b"><div<?= $secEdAttr('text_overrides', 'b_lokasi_' . $grpNo, 'b_lokasi_' . $grpNo, 'Lokasi B #' . $grpNo, 'sk-b') ?>><?= e((string)($grp['lokasi'] ?? '-')) ?></div></td>
                  <td class="sk-l">-</td>
                  <td class="sk-l">-</td>
                  <td class="sk-c">-</td>
                  <td class="sk-j"><span style="color:#64748b;">Belum ada laporan masuk.</span></td>
                </tr>
              <?php else: ?>
                <?php $subCount = count($renderSubs); ?>
                <?php foreach ($renderSubs as $subIdx => $sp): ?>
                  <?php
                    $spPid = (int)($sp['id_posko'] ?? 0);
                    $spSubKey = (string)($sp['sub_key'] ?? $spPid);
                    $spPenutup = (string)($sp['catatan_penutup'] ?? '');
                  ?>
                  <tr>
                    <?php if ($subIdx === 0): ?>
                      <td class="sk-c sk-b"<?= $subCount > 1 ? ' rowspan="' . $subCount . '"' : '' ?>><?= $grpNo ?></td>
                      <td class="sk-l sk-b"<?= $subCount > 1 ? ' rowspan="' . $subCount . '"' : '' ?>><div<?= $secEdAttr('text_overrides', 'b_lokasi_' . $grpNo, 'b_lokasi_' . $grpNo, 'Lokasi B #' . $grpNo, 'sk-b') ?>><?= e((string)($grp['lokasi'] ?? '-')) ?></div></td>
                    <?php endif; ?>
                    <td class="sk-l"><?php if ($subCount > 1): ?><div class="sk-sub-title"><?= e((string)($sp['nama_lokasi'] ?? '')) ?></div><?php endif; ?><div<?= $subEdAttr($sp, 'alut', 'b_alut', 'Alut B', '', true) ?>><?= $renderUl($formatAlutItems((array)($sp['alut'] ?? []))) ?></div></td>
                    <td class="sk-l"><?php if ($subCount > 1): ?><div class="sk-sub-title"><?= e((string)($sp['nama_lokasi'] ?? '')) ?></div><?php endif; ?><div<?= $subEdAttr($sp, 'potensi', 'b_potensi', 'Personil B', '', true) ?>><?= $renderUl($formatPotensiItems((array)($sp['potensi'] ?? []))) ?></div></td>
                    <td class="sk-c"><div<?= $subEdAttr($sp, 'waktu', 'b_waktu', 'Waktu B', '', false) ?>><?= e((string)($sp['waktu'] ?? '-')) ?></div></td>
                    <td class="sk-j"><div<?= $subEdAttr($sp, 'tempat', 'b_tempat', 'Judul Sub-Posko B', 'sk-sub-title', false) ?>><?= e((string)($sp['nama_lokasi'] ?? '')) ?></div><div<?= $subEdAttr($sp, 'update_text', 'b_update', 'Update Keterangan B', '', true) ?>><?= !empty($sp['is_stub']) ? '<span style="color:#64748b;font-style:italic;">Klik untuk mengisi laporan langsung...</span>' : $renderUpdateLines((array)($sp['update_lines'] ?? [])) ?></div><?php if (empty($sp['is_stub']) && ($isEditor || trim($spPenutup) !== '')): ?><div<?= $secEdAttr('catatan_penutup_map', $spSubKey, 'b_penutup_' . $spSubKey, 'Catatan Penutup', 'sk-upd-closing sk-j', false, 'Klik untuk menambah catatan penutup...') ?>><?= e($spPenutup) ?></div><?php endif; ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- BAGIAN C: PELAKSANAAN OPERASI SAR -->
      <h2<?= $secEdAttr('text_overrides', 'sec_c_title', 'sec_c_title', 'Judul Bagian C', 'sk-sec-title') ?>><?= e($secCTitle) ?></h2>
      <table class="sk-tbl">
        <colgroup>
          <col style="width: 5%;">
          <col style="width: 31%;">
          <col style="width: 4.5%;">
          <col style="width: 4.5%;">
          <col style="width: 4.5%;">
          <col style="width: 4.5%;">
          <col style="width: 5.5%;">
          <col style="width: 26.5%;">
          <col style="width: 7%;">
          <col style="width: 7%;">
        </colgroup>
        <thead>
          <tr>
            <th rowspan="2">No</th>
            <th rowspan="2">Kejadian</th>
            <th colspan="5">Korban</th>
            <th rowspan="2">Keterangan</th>
            <th colspan="2">Siaga Khusus</th>
          </tr>
          <tr>
            <th>S</th>
            <th>MD</th>
            <th>DP</th>
            <th>H</th>
            <th>JML</th>
            <th>YA</th>
            <th>TDK</th>
          </tr>
        </thead>
        <tbody>
          <?php $noKat = 1; foreach ($bagC as $grpC): ?>
            <tr class="sk-kat-row">
              <td class="sk-c"><?= $noKat++ ?></td>
              <td colspan="9"><?= e((string)($grpC['kategori'] ?? '')) ?></td>
            </tr>
            <?php $itemsC = is_array($grpC['items'] ?? null) ? $grpC['items'] : []; ?>
            <?php if (empty($itemsC)): ?>
              <tr>
                <td></td>
                <td colspan="9" class="sk-c" style="color:#475569;font-style:italic;letter-spacing:0.06em;">NIHIL</td>
              </tr>
            <?php else: ?>
              <?php foreach ($itemsC as $op): ?>
                <?php
                  $opId = (int)($op['id_operasi'] ?? 0);
                  $kb = is_array($op['korban'] ?? null) ? $op['korban'] : [];
                  $isYa = (($op['siaga_khusus'] ?? 'TDK') === 'YA');
                ?>
                <tr>
                  <td class="sk-c">&bull;</td>
                  <td class="sk-j">
                    <div class="sk-b"><?= e((string)($op['nama_operasi'] ?? '')) ?></div>
                    <?php if (!empty($op['lokasi'])): ?>
                      <div><?= e((string)$op['lokasi']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="sk-c"><?= (int)($kb['s'] ?? 0) ?></td>
                  <td class="sk-c"><?= (int)($kb['md'] ?? 0) ?></td>
                  <td class="sk-c"><?= (int)($kb['dp'] ?? 0) ?></td>
                  <td class="sk-c"><?= (int)($kb['h'] ?? 0) ?></td>
                  <td class="sk-c sk-b"><?= (int)($kb['jml'] ?? 0) ?></td>
                  <td class="sk-j">
                    <div>Tgl Kejadian: <?= e((string)($op['waktu_kejadian'] ?? '-')) ?></div>
                    <div>Dilaporkan: <?= e((string)($op['waktu_dilaporkan'] ?? '-')) ?></div>
                    <div class="sk-b">Operasi Hari ke-<?= (int)($op['hari_ke'] ?? 1) ?></div>
                  </td>
                  <td class="sk-c">
                    <?php if ($isEditor): ?>
                      <button type="button" class="sk-toggle-btn sk-siaga-toggle <?= $isYa ? 'is-active' : '' ?>" data-op-id="<?= $opId ?>" data-value="YA" title="Tandai terkait Siaga Khusus">YA</button>
                    <?php else: ?>
                      <?= $isYa ? '&#10003;' : '' ?>
                    <?php endif; ?>
                  </td>
                  <td class="sk-c">
                    <?php if ($isEditor): ?>
                      <button type="button" class="sk-toggle-btn sk-siaga-toggle <?= !$isYa ? 'is-active' : '' ?>" data-op-id="<?= $opId ?>" data-value="TDK" title="Tandai bukan Siaga Khusus">TDK</button>
                    <?php else: ?>
                      <?= !$isYa ? '&#10003;' : '' ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- CATATAN TAMBAHAN (OPTIONAL) -->
      <?php if ($isEditor): ?>
        <div class="sk-notes-box sk-no-print">
          <label for="skCatatanTambahan" class="sk-b" style="display:block;margin-bottom:3px;font-size:7.8pt;text-transform:uppercase;color:#334155;">Catatan Tambahan Pimpinan (Opsional, ikut tercetak bila diisi)</label>
          <textarea id="skCatatanTambahan" rows="2" style="width:100%;border:1px solid #cbd5e1;border-radius:4px;padding:4px 6px;font-size:8pt;background:#fff;color:#0f172a;" placeholder="Tulis catatan evaluasi/atensi khusus bila diperlukan..."><?= e($catatanTambahan) ?></textarea>
        </div>
      <?php elseif (trim($catatanTambahan) !== ''): ?>
        <div class="sk-notes-box sk-j">
          <div class="sk-b" style="margin-bottom:2px;">CATATAN TAMBAHAN:</div>
          <div><?= nl2br(e($catatanTambahan)) ?></div>
        </div>
      <?php endif; ?>

      <!-- BLOK PENGESAHAN (QR CODE SAJA) -->
      <div class="sk-sign-wrap">
        <div class="sk-sign-box">
          <div<?= $secEdAttr('text_overrides', 'pen_tanggal', 'pen_tanggal', 'Kota & Tanggal TTD') ?>><?= e($penTanggalLine) ?></div>
          <div<?= $secEdAttr('text_overrides', 'pen_jabatan', 'pen_jabatan', 'Jabatan Penandatangan', 'sk-b', false, '', 'margin-top:2px;') ?>><?= e((string)($pen['jabatan'] ?? 'Kepala Kantor Pencarian dan Pertolongan Kendari')) ?></div>

          <?php if ($qrUrl !== null && $qrUrl !== ''): ?>
            <div class="sk-qr-box">
              <canvas id="qrCanvas" width="200" height="200" data-qr-url="<?= e($qrUrl) ?>"></canvas>
              <img id="qrImg" class="sk-qr-off" alt="QR Verifikasi Dokumen Siaga SAR Khusus">
            </div>
            <div<?= $secEdAttr('text_overrides', 'pen_catatan_qr', 'pen_catatan_qr', 'Keterangan QR', '', false, '', 'font-size:7.5pt;color:#334155;margin-bottom:4px;') ?>><?= e($penCatatanQr) ?></div>
          <?php else: ?>
            <div class="sk-qr-placeholder">
              DRAF<br>QR Verifikasi akan tampil setelah diterbitkan
            </div>
          <?php endif; ?>

          <div<?= $secEdAttr('text_overrides', 'pen_nama', 'pen_nama', 'Nama Penandatangan', 'sk-b', false, '', 'text-decoration:underline;margin-top:2px;') ?>><?= e((string)($pen['nama'] ?? '')) ?></div>
          <?php if ($isEditor || !empty($pen['pangkat'])): ?>
            <div<?= $secEdAttr('text_overrides', 'pen_pangkat', 'pen_pangkat', 'Pangkat / NIP', '', false, 'NIP / Pangkat (opsional)', 'font-size:8.5pt;color:#000000;') ?>><?= e((string)($pen['pangkat'] ?? '')) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <!-- BAGIAN D: DOKUMENTASI (1 KOLASE PER HALAMAN) -->
  <?php if (!empty($bagD)): ?>
    <?php foreach ($bagD as $idxD => $dokItem): ?>
      <section class="sk-sheet sk-sheet-doc">
        <?php if ($isPratinjau): ?>
          <div class="sk-watermark" aria-hidden="true"><span>DRAF</span></div>
        <?php endif; ?>
        <div class="sk-content">
          <h2 class="sk-sec-title" style="margin-top:0;border-bottom:1.5px solid #0f172a;padding-bottom:4px;">
            <?= $idxD === 0 ? 'D. DOKUMENTASI' : 'D. DOKUMENTASI (LANJUTAN ' . ($idxD + 1) . ')' ?>
          </h2>
          <div style="font-size:8pt;color:#475569;margin-bottom:6px;display:flex;justify-content:space-between;">
            <span><?= e($judulDok) ?> &bull; <strong><?= e($labelHari) ?></strong></span>
            <span><?= e($tglIndo) ?></span>
          </div>
          <div class="sk-doc-frame">
            <img src="<?= $imgUrl((string)($dokItem['path'] ?? '')) ?>" alt="Dokumentasi <?= e((string)($dokItem['lokasi'] ?? '')) ?>">
          </div>
          <p<?= $dokEdAttr($dokItem, 'dok_lokasi', 'd_lokasi_' . $idxD, 'Lokasi Dokumentasi #' . ($idxD + 1), 'sk-doc-cap') ?>>LOKASI : <?= e((string)($dokItem['lokasi'] ?? '-')) ?></p>
          <?php if ($isEditor || trim((string)($dokItem['judul'] ?? '')) !== ''): ?>
            <p<?= $dokEdAttr($dokItem, 'dok_judul', 'd_judul_' . $idxD, 'Keterangan Dokumentasi #' . ($idxD + 1), 'sk-doc-sub', 'Klik untuk menambah keterangan foto...') ?>><?= e((string)($dokItem['judul'] ?? '')) ?></p>
          <?php endif; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php
})($doc, (string)($mode ?? 'final'), isset($qrUrl) ? (string)$qrUrl : null, (string)($versiLabel ?? 'DRAF'));
