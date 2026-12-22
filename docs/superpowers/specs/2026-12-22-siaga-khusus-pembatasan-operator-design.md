# Desain: Pembatasan Akses Operator (Non-Admin) pada Siaga SAR Khusus

**Tanggal:** 22 Desember 2026  
**Modul:** Siaga SAR Khusus (`/siaga_khusus.php`)

## 1. Tujuan & Batasan (Tepat 2 Poin)
Menambahkan 2 pembatasan akses untuk seluruh akun selain **Administrator** (`!AuthHelper::isAdmin()`), sementara **Admin tetap memiliki akses penuh**:
1. **Tidak dapat menghapus dokumen Siaga SAR Khusus yang telah terbit** (`TERBIT` / `DIGANTIKAN`).
2. **Tidak dapat menambah, mengedit, atau menghapus laporan pada hari yang sudah berlalu** (`tanggal < hari ini` berdasarkan zona waktu server WITA / `Asia/Makassar`), kecuali hari yang sedang berjalan.

## 2. Cakupan Perlindungan Backend (HTTP `403 FORBIDDEN`)
- `SiagaKhususModel`: helper terpusat `todayDate()`, `isPastDate()`, `canModifyDate()`, dan `canDeletePublishedDocument()`.
- `SiagaKhususApiController::checkMutationRestriction()` & `enforceMutationAccess()`:
  - `DELETE /siaga-khusus/dokumen/{id}` → Admin saja.
  - `POST /siaga-khusus/laporan` → cek `existing_tanggal` (jika edit) **dan** `tanggal` payload.
  - `DELETE /siaga-khusus/laporan/{id}` → cek `existing_tanggal` baris asli di DB.
  - `POST /siaga-khusus/dokumen/draft`, `POST /siaga-khusus/dokumen/publish`, `POST /siaga-khusus/dokumen/dokumentasi` → cek tanggal target (serta `existing_tanggal` laporan bila ada `id_laporan`).
  - `POST /siaga-khusus/kehadiran`, `/kehadiran/reconcile-ai`, `/kehadiran/add`, `/kehadiran/delete` → cek tanggal target.
- `OperasiDokumentasiApiController`: lewati auto-attach `SiagaKhususModel::attachFromStudioSave()` bila tanggal Siaga Khusus `< hari ini` untuk non-admin.

## 3. Antarmuka (Mode Lihat Saja & Penyembunyian Aksi)
- Tombol hapus dokumen terbit (`#btnSkDelLatestTerbit` di `index.php` dan `.sk-btn-del-version` di `dokumen.php`) hanya tampil untuk Admin.
- Pada tanggal `< hari ini` untuk non-admin:
  - Banner **Mode Lihat Saja (Hari Berlalu)** tampil di `index.php` dan `dokumen.php`.
  - Tombol tambah/edit/hapus laporan, Smart Ekstrak WA, unggah/edit/hapus dokumentasi, simpan/rapikan/tambah/hapus daftar hadir, simpan draf, terbitkan QR, serta toolbar format kertas disembunyikan/dinonaktifkan.
  - Kertas A4 dirender read-only (`final` jika sudah terbit, `pratinjau` jika masih draf).
  - Operator tetap dapat **melihat data, menyalin WA, mencetak, dan mengunduh PDF**.
- Pada hari berjalan (`tanggal === hari ini` WITA), operator tetap bisa mengedit/menghapus laporan penuh (kecuali hapus dokumen terbit).

## 4. Non-Goal
- Tidak mengubah akses Pengaturan Periode, Kelola Posko, maupun Jadwal & Regu.
- Tidak mengubah modul Operasi SAR / BRA di luar guard auto-attach Studio ke Siaga SAR Khusus.
