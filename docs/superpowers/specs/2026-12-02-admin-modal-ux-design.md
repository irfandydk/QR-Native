# Desain Perbaikan UX Modal Pengaturan Admin (Akun & Asisten AI)

**Tanggal:** 2026-12-02
**Status:** Disetujui Pengguna (Opsi 1A + Opsi 2A)
**Cakupan:** `assets/css/style.css`, `views/admin/partials/tab_admin.php`, `views/admin/partials/tab_ai.php` (0 perubahan backend).

## Tujuan
1. Menghilangkan formulir Tambah/Edit yang sebelumnya selalu terbuka permanen di bawah tabel pada tab **Akun & Pengguna** dan **Asisten AI**, sehingga halaman awal bersih, ringkas, dan fokus pada daftar data.
2. Menghilangkan duplikasi 2 formulir ganti kata sandi untuk akun Administrator dengan satu jalur kontekstual yang jelas dan aman.

## Pendekatan yang Dipilih
- **Opsi 1A — Native `<dialog>` Modal (`showModal()`):**
  - Formulir Tambah/Edit Akun, Ubah Kata Sandi Saya, dan Tambah/Edit API Key AI dibungkus dalam elemen HTML `<dialog class="adm-dialog" closedby="any">`.
  - Mendapatkan fokus otomatis, trap `Tab`, penutupan `Esc`, backdrop top-layer, serta pencegahan scroll chaining via `overscroll-behavior: contain` tanpa mengunci `body`.
  - Transisi halus menggunakan `@starting-style` + `transition-behavior: allow-discrete` yang menghormati `prefers-reduced-motion`, dilengkapi fallback ringan klik-backdrop untuk Safari.
- **Opsi 2A — Penyatuan Jalur Ganti Sandi Admin:**
  - Kartu permanen *"Ubah Kata Sandi Saya"* dihapus dari kanvas utama.
  - Edit akun orang lain (`!is_self`) menampilkan field opsional *Setel Ulang Kata Sandi* (`update_account`).
  - Edit akun sendiri (`is_self`) menyembunyikan & menonaktifkan field sandi di modal Edit Akun, digantikan tautan/tombol tunggal menuju modal khusus *Ubah Kata Sandi Saya* yang memverifikasi sandi lama (`change_admin_pass`), juga dapat diakses 1-klik dari baris akun `SAYA` atau toolbar daftar akun.

## Non-Goals
- Tidak mengubah `controllers/AdminController.php`, `models/UserModel.php`, endpoint `/api`, skema database, maupun nama field form POST yang sudah berjalan.
