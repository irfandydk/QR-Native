# Desain SaaS Modern Data Table — BRA SAR & Master Data

**Tanggal:** 2026-12-02
**Status:** Disetujui Pengguna
**Cakupan:**
- `helpers/BraHelper.php` (helper format tanggal singkat `20 Nov 2026` + ISO sort key)
- `controllers/BraController.php` (endpoint `POST /bra.php?action=bulk_pdf` — 1 PDF langsung jika 1 item, `.zip` bundle jika ≥ 2 item, tanpa bulk delete)
- `assets/css/style.css` (kelas `.sdt-*` seragam untuk SaaS Data Table, sticky header, highlight `<mark>`, floating dark bulk bar, skeleton shimmer, dan mobile card view `< 768px`)
- `assets/js/saas_datatable.js` (engine tabel interaktif modular: instant search + safe `<mark>` highlight + result counter, column click-to-sort dengan `aria-sort` + panah arah, infinite scroll per batch via `IntersectionObserver` + skeleton ringan + footer status `"Menampilkan 1–N dari X data"`, dan multi-selection + floating bulk bar khusus BRA SAR)
- `views/bra/list.php` (kolom baru **Tanggal BRA** format `20 Nov 2026`, batch `15`, checkbox multi-select + floating dark action bar Download PDF ZIP, tanpa bulk delete)
- `views/operasi/partials/tab_bra.php` (penyelarasan visual SaaS Data Table + kolom **Tanggal BRA**, batch `15`, mobile card view)
- `views/master/index.php` + `views/master/partials/tab_alut.php`, `tab_potensi.php`, `tab_pejabat.php`, `modals.php` (SaaS Data Table lengkap, filter kategori Alut, batch `10`, mobile card view, preservasi semua kontrak tes & modal edit)

## Keputusan Kunci (Disetujui Pengguna)
1. **Bulk Download PDF (BRA SAR):** ZIP Bundle via `POST /bra.php?action=bulk_pdf` (CSRF-protected). Jika 1 item terpilih → unduh `.pdf` tunggal; jika >1 item → kemas menjadi `BRA-SAR-BATCH-YYYYMMDD_HHMMSS.zip`.
2. **Tanpa Bulk Delete:** Floating bulk bar BRA SAR hanya menampilkan indikator jumlah terpilih (`"X dipilih"`), tombol **Unduh PDF** (`.pdf` / `.zip`), dan tombol **Batal Pilih**.
3. **Kolom Tanggal BRA SAR:** Format ringkas **`20 Nov 2026`** (dari `tanggal_waktu` dengan fallback `created_at`) dan *sort key* kronologis akurat.
4. **Batch Infinite Scroll:** **`15`** baris per batch khusus tabel BRA SAR; **`10`** baris per batch untuk seluruh tabel Master Data.

## Non-Goals & Invarian Keamanan / Tes
- Tidak mengubah struktur tabel database maupun aksi CRUD yang sudah berjalan.
- Menjaga seluruh kontrak test:
  - `views/bra/list.php`: `data-no-bra="<?= e($bra['no_bra'] ?? '') ?>"`, `copyBraNo(this.dataset.noBra, this)`, `document.execCommand('copy')`, tombol kembali ke `index.php` (bukan `dashboard.php`), tanpa inline `return confirm`.
  - `views/master/index.php`: `< 150` baris, defensive `$activeTab`, whitelist `['alut', 'tim', 'pejabat']`, `masterTabMap`, tanpa tombol kembali/segarkan duplikat.
  - `views/master/partials/`: mempertahankan `id="filterMasterAlut"`, `id="filterMasterTim"`, `id="filterMasterPejabat"`, `tableMasterAlut`, `tableMasterTim`, `tableMasterPejabat`, `value="<?= e($searchQ ?? '') ?>"`, `AlutKategori::LABEL`/`label()`, serta modal edit di `modals.php`.
- Bulk PDF endpoint wajib: login (`requireLogin()`), POST + validasi CSRF (`validateCsrf()`), validasi array ID bilangan bulat positif (batas maks 30 dokumen per batch agar aman dari DoS memori/waktu), dan pembersihan berkas ZIP sementara setelah streaming.
