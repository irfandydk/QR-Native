# Implementation Plan: Kategori Objek Wisata / Pantai Wisata (`wisata`) & Pembersihan Label Shift → Nama Regu

> **For agentic workers:** Executed sequentially according to approved design spec.

**Goal:** Menambahkan kategori siaga `wisata` (**Objek Wisata / Pantai Wisata**) dengan 4 tingkat kepadatan pengunjung (`Sepi`, `Normal`, `Ramai`, `Padat`) dan keterangan pemantauan umum (tanpa stempel waktu default), sekaligus membersihkan seluruh antarmuka modul Siaga SAR Khusus dari konsep/label *Shift 1, Shift 2, dst.* menjadi identitas berbasis **Nama Regu** (`personil_regu`).

**Architecture:** Nol migrasi database (`tipe_update` dan `update_mode` sudah `VARCHAR(30)`, `update_json` berupa JSON `LONGTEXT`; `shift_ke` dan `shift_label` dipertahankan secara internal untuk kompatibilitas mundur, backup/restore, dan urutan multi-regu per posko).

**Spec:** `docs/superpowers/specs/2026-12-22-siaga-khusus-wisata-dan-regu-design.md`

## Checklist
- [x] Step 1: Simpan dokumen spec & plan
- [x] Step 2: Perbarui `models/SiagaKhususModel.php`
- [x] Step 3: Perbarui `services/SiagaKhususComposerService.php`
- [x] Step 4: Perbarui `services/SiagaKhususWaParserService.php` & `helpers/AiHelper.php`
- [x] Step 5: Perbarui `services/SiagaKhususJadwalService.php` & `controllers/SiagaKhususController.php`
- [x] Step 6: Perbarui views (`index.php`, `tab_jadwal.php`, `tab_dokumentasi.php`, `dokumen.php`)
- [x] Step 7: Perbarui JS (`siaga_khusus.js`, `siaga_khusus_dokumen.js`)
- [x] Step 8: Jalankan `npm run build:css`, tambah test regresi V12 #16 di `tests/test_siaga_sar_khusus.php`, jalankan `php -l`, `node --check`, test suite pada `qrsar_test`, dan `graphify update .`
