# Desain: Kategori Objek Wisata / Pantai Wisata (`wisata`) & Pembersihan Label Shift → Nama Regu

**Tanggal:** 22 Desember 2026  
**Modul:** Siaga SAR Khusus (`/siaga_khusus.php`)

## 1. Tujuan & Keputusan Desain
1. **Kategori Siaga ke-4 — Objek Wisata / Pantai Wisata (`wisata`):**
   - Melengkapi kategori eksisting (`bandara`, `pelabuhan`, `terminal`) tanpa migrasi skema database (`tipe_update` dan `update_mode` sudah bertipe `VARCHAR(30)`, `update_json` bertipe `LONGTEXT`).
   - Pendekatan terpilih (**Opsi A — Terstruktur Minimalis**):
     - **Kepadatan Pengunjung (4 tingkat eksak):** `Sepi`, `Normal` *(default)*, `Ramai`, `Padat`.
     - **Keterangan Pemantauan (opsional):** teks narasi umum tanpa keharusan mencantumkan stempel waktu.
   - Keterangan standar otomatis (umum, tanpa waktu) ketika `keterangan` dikosongkan:
     - `Sepi` → *"Pengunjung terpantau sepi, situasi aman dan terkendali."*
     - `Normal` → *"Pengunjung terpantau normal, situasi aman dan terkendali."*
     - `Ramai` → *"Pengunjung terpantau ramai, imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali."*
     - `Padat` → *"Pengunjung terpantau padat, pemantauan dan imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali."*
   - Format keluaran WA Unit, WA Gabungan, dan kolom Keterangan Tabel B PDF:
     ```text
     UPDATE :
     Kepadatan Pengunjung : Ramai
     Keterangan : Pengunjung terpantau ramai, imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali.
     ```
2. **Pembersihan Label Shift → Nama Regu:**
   - Dalam operasional Siaga SAR Khusus tidak ada pembagian *Shift 1, Shift 2, dst.* — hanya 1 giliran per hari dengan masing-masing regu berbeda sesuai lokasi tujuan.
   - Kolom internal `shift_ke` dan `shift_label` pada `SiagaKhususLaporan` tetap dipertahankan di database (tanpa `DROP COLUMN`) demi kompatibilitas backup/restore dan pengurutan banyak laporan regu per posko.
   - Form input menghapus field visual `Shift Ke` dan `Label Shift`, lalu memindahkan field `Regu / Tim` (`#skLapRegu`) ke blok Identitas Laporan. Jam default selalu `08.00` – `16.00`.
   - Helper `SiagaKhususModel::resolveReguLabel()` (PHP) dan `getLaporanReguLabel()` (JS) menampilkan nama regu aktual dan mengabaikan label generik `Shift 1`, `Shift 2`, dst.
   - Seluruh istilah user-facing *Shift* pada modul Siaga SAR Khusus diganti menjadi *Regu* / *Laporan Regu* / *Laporan Posko*.

## 2. Cakupan Berkas
- `models/SiagaKhususModel.php`
- `services/SiagaKhususComposerService.php`
- `services/SiagaKhususWaParserService.php`
- `services/SiagaKhususJadwalService.php`
- `helpers/AiHelper.php`
- `controllers/SiagaKhususController.php`
- `views/siaga_khusus/index.php`
- `views/siaga_khusus/dokumen.php`
- `views/siaga_khusus/partials/tab_jadwal.php`
- `views/siaga_khusus/partials/tab_dokumentasi.php`
- `assets/js/pages/siaga_khusus.js`
- `assets/js/pages/siaga_khusus_dokumen.js`
- `assets/css/tailwind.css` (hasil `npm run build:css`)
- `tests/test_siaga_sar_khusus.php`

## 3. Pendekatan & Kompromi
- **Opsi A (Dipilih):** 2 field terstruktur (`kepadatan` 4 tingkat + `keterangan` umum opsional). Cepat diisi, seragam di WA/PDF, mendukung badge kepadatan di kartu posko, dan mudah di-parse 2-arah.
- **Opsi B (Ditolak):** Tambahan field terstruktur kondisi perairan/gelombang menambah beban input untuk objek wisata darat.
- **Opsi C (Ditolak):** Narasi bebas tanpa field `kepadatan` tidak konsisten antar-posko dan tidak bisa menampilkan indikator warna kepadatan di dashboard.

## 4. Non-Goal & Kompatibilitas
- Tidak mengubah struktur kop/tabel A–D dokumen PDF A4.
- Tidak mengubah kode matriks jadwal (`SK`, `SK1–SK4`).
- Tetap menerima variasi teks WA lapangan yang menulis `Shift : Bravo` dan memetakannya ke `personil_regu`.
- Tetap mempertahankan label non-generik data historis (`Tim Hotel`, `Shift Echo`, `Shift Pagi`).
