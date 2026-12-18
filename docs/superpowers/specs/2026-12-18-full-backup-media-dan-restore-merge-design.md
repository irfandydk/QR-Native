# Desain Arsitektur Full Backup (Database + Media) & Non-Destructive Merge Restore QR-SAR

**Tanggal:** 18 Desember 2026  
**Scope:** Sinkronisasi dua arah (`Local Mac ↔ Homeserver CasaOS`) dengan backup seluruh 30 tabel database + seluruh 7 kategori file fisik di `uploads/` serta restore non-destruktif berbasis Dry-Run & resolusi konflik.

---

## 1. Masalah yang Diselesaikan

1. **Backup lama hanya SQL-only:** File fisik di `uploads/` (`operasi_dokumentasi/`, `renops_dokumen/`, `map_snapshots/`, `renops_foto/`, `satker_logo*`, `avatars/`, `icons/`) tidak pernah dikemas dalam backup.
2. **Kebocoran URL absolut lintas host:** Kolom seperti `AppSettings.logo_url`, `GisCustomIcon.url`, `GisPoint.customIconUrl`, dan payload JSON bersarang (`OperasiDokumentasi.project_json`, `RenopsDokumen.konten_json`) menyimpan URL spesifik host sumber (`http://127.0.0.1:8000/...` atau `https://app.qrsar.my.id/...`).
3. **Restore bersifat destruktif (`DROP TABLE`):** Mengimpor `.sql` langsung menimpa seluruh data lokal (`BraSar`, `MasterAlut`, `OperasiDokumentasi`, dll.) tanpa deteksi konflik maupun opsi mempertahankan/menggabungkan data.
4. **Perbedaan engine DB & limit unggah proxy:** Lokal memakai MySQL 26.x (`utf8mb4_0900_*`), Homeserver memakai MariaDB 11.4 (`utf8mb4_uca1400_*`), serta ukuran penuh aset melebihi limit body Cloudflare Tunnel (100 MB) & Nginx (200 MB).

---

## 2. Format Paket Portabel `qrsar-backup-v2` (`.zip`)

Struktur arsip:
- `manifest.json` — metadata format (`qrsar-backup-v2`), profil (`full` / `lite`), waktu ekspor, `source_host`, `db_version`, `table_counts`, daftar file `uploads/...` beserta ukuran & SHA-256, serta `app_key_fingerprint` non-rahasia (12 karakter awal `sha256(APP_KEY)`, tidak pernah menyimpan plaintext `APP_KEY`).
- `data.json` — seluruh isi 30 tabel `BackupService::MANAGED_TABLES` (kecuali kolom `GENERATED` seperti `draf_lock`/`terbit_lock`) dengan seluruh URL `uploads/` yang sudah dinormalisasi menjadi path relatif portabel `uploads/...`.
- `database.sql` — SQL dump dengan DDL yang sudah dinormalkan lintas-engine (`utf8mb4_0900_*` & `utf8mb4_uca1400_*` & `utf8mb3` → `utf8mb4_unicode_ci`, penghapusan `DEFAULT ENCRYPTION`).
- `files/uploads/...` — seluruh berkas fisik media terwhitelist:
  - Profil **`full`**: seluruh 7 kategori termasuk video dokumentasi.
  - Profil **`lite`**: seluruh kategori foto, PDF RENOPS, snapshot peta, logo, avatar, dan ikon GIS tanpa file video di `uploads/operasi_dokumentasi/`.

---

## 3. Unggah Chunked 4 MB & Keamanan Arsip

- `BackupChunkUploadService` memecah unggahan `.zip`/`.sql` menjadi potongan **4 MB** (`/api/backup/upload/init`, `/api/backup/upload/chunk`, `/api/backup/upload/complete`, `/api/backup/upload/cancel`) agar aman melewati Cloudflare Tunnel & Nginx.
- Validasi keamanan ekstraksi (`BackupArchiveService`): menolak Zip Slip (`..`, backslash, NUL, path absolut), menolak entri symlink ZIP (`0120000`), menolak ekstensi berbahaya (`.php`, `.phtml`, `.htaccess`, `.html`, `.js`, dll.), memvalidasi checksum SHA-256, dan memindai file `.svg` terhadap tag `<script>`, event handler `on*=`, dan `javascript:`.
- `session_write_close()` dijalankan setelah verifikasi sesi & CSRF sebelum proses I/O/ZIP panjang.

---

## 4. Alur 2-Tahap Non-Destructive Merge Restore

1. **Dry-Run Analysis (`POST /api/backup/analyze`):** Membandingkan seluruh entitas di arsip (`.zip` maupun `.sql` legacy) terhadap database dan disk lokal tanpa menulis perubahan apa pun:
   - **`new`**: Entitas belum ada di lokal → siap disisipkan.
   - **`duplicate`**: Identik → **otomatis dilewati (auto-skip)** pada DB, namun bila ada berkas media fisiknya yang hilang di disk lokal, arsip tetap memulihkan berkas tersebut (**self-healing**).
   - **`conflict`**: Terjadi bentrokan ID atau natural key dengan isi berbeda → default aman **`keep_existing`**, disertai opsi global & per-item:
     - `keep_existing` (*Pertahankan Data Lokal*) — default untuk semua konflik termasuk `Users` & `AppSettings`.
     - `keep_both` (*Simpan Keduanya*) — meremap PK/FK relasional penuh (`Operasi` → `Korban`, `DetailUnsur`, `DetailAlut`, `DetailTimBerangkat`, `Renops` → `RenopsSRU`/`RenopsFoto`/`RenopsDokumen`, `LaporanHarian`, `OperasiDokumentasi`, `DokumenPetaSnapshot`, `DokumenToken`, entitas GIS, `BraSar` + nomor unik `no_bra`, serta suffix nama berkas media bila perlu agar tidak saling menimpa).
     - `overwrite` (*Timpa dengan Backup*) — mengganti entitas konflik yang dipilih secara terisolasi.
   - `AuditLog`: digabung secara append-only sambil melewati entri duplikat.
2. **Eksekusi Atomik & Snapshot (`POST /api/backup/restore`):**
   - Selalu membuat snapshot `pre-merge-restore-*.sql` sebelum menulis transaksi.
   - Dilindungi file lock `.restore.lock`, transaksi database, dan jurnal file media agar kegagalan penulisan media memicu rollback SQL maupun penghapusan file baru.
   - Menyediakan pula opsi lanjutan **Full Replace** yang terkunci di panel tersembunyi dan membutuhkan frasa konfirmasi `TIMPA SEMUA`.
