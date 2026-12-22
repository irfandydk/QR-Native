# Implementation Plan: Pembatasan Akses Operator (Non-Admin) pada Siaga SAR Khusus

**Goal:** Menerapkan tepat 2 pembatasan akses untuk akun selain Administrator pada modul Siaga SAR Khusus (larangan hapus dokumen terbit & kunci penuh tanggal lampau `< hari ini` WITA), sementara Admin tetap akses penuh.

**Spec:** `docs/superpowers/specs/2026-12-22-siaga-khusus-pembatasan-operator-design.md`

## Checklist
- [x] Step 1: Simpan dokumen spec & plan
- [x] Step 2: Tambahkan helper kebijakan akses di `models/SiagaKhususModel.php`
- [x] Step 3: Tegakkan pembatasan di `SiagaKhususApiController.php` & `OperasiDokumentasiApiController.php`
- [x] Step 4: Perbarui views (`index.php`, `tab_dokumentasi.php`, `dokumen.php`)
- [x] Step 5: Perbarui frontend JS (`siaga_khusus.js`, `siaga_khusus_dokumen.js`)
- [x] Step 6: Build CSS, tambah test regresi V12 #17, jalankan `php -l`, `node --check`, test suite pada `qrsar_test`, dan `graphify update .`
