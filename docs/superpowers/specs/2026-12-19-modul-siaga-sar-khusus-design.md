# Desain Modul Siaga SAR Khusus (`/siaga_khusus.php`)

**Tanggal:** 19 Desember 2026  
**Pendekatan Terpilih:** Pendekatan A — Modul Mandiri Terintegrasi Pola RENOPS SMEAC (`DRAF → TERBIT + QR Code → PDF A4`)

## 1. Tujuan & Alur Kerja
Menyederhanakan penyusunan laporan **Siaga SAR Khusus** (Nataru, Lebaran/Idul Fitri, dan event khusus lainnya) untuk KPP Kelas A Kendari dalam 3 tahap:
1. **Input Per Unit / Shift:** Operator kantor memasukkan laporan shift untuk Kantor, Pos SAR, USS, dan KN. SAR secara manual atau memakai **Smart Parse Teks WA** (tempel teks WA dari grup lapangan → otomatis terpecah menjadi jadwal/timeline, unsur potensi, personil, alut, cuaca, dan blok `UPDATE` adaptif bandara/pelabuhan/terminal). Mendukung **multi-shift** per posko per tanggal serta fitur **Salin Pola Hari Kemarin**.
2. **WA Gabungan Otomatis:** Setiap laporan shift tersimpan langsung dirakit menjadi **WA Unit** (Dokumen 1) dan **WA Gabungan Harian (`I–VII`)** (Dokumen 2) secara live dengan label otomatis (`H-7`, `H`, `H+1`, dst.). Multi-shift pada posko yang sama otomatis digabung kronologis.
3. **Dokumen Resmi Berversi (`DRAF → TERBIT + QR → PDF A4`):** Mengadopsi pola `RenopsDokumen`:
   - 1 baris `DRAF` (`versi = 0`, `rev` optimistic locking) untuk suntingan inline dan centang `Siaga Khusus: YA/TDK` pada Bagian C.
   - Versi `TERBIT` (`versi >= 1`) membekukan seluruh gambar kolase Bagian D ke `uploads/siaga_khusus_dokumen/`, membuat SHA-256 `content_hash`, dan menerbitkan token QR HMAC 16-karakter.
   - Blok tanda tangan Kakansar memakai **QR Code verifikasi digital resmi** (tanpa gambar TTD/stempel manual pada tahap ini).
   - Revisi baru menandai versi sebelumnya sebagai `DIGANTIKAN`.
   - Cetak & unduh PDF A4 portrait melalui `ChromePdfService`.

## 2. Skema Tabel Baru (InnoDB, `utf8mb4_unicode_ci`)
- `SiagaKhususPeriode`: Master periode siaga, rentang tanggal, `tanggal_puncak`, dasar kegiatan, penandatangan, dan footer satker.
- `SiagaKhususPosko`: 7 posko pelapor default (`SarUnit` terhubung), urutan Romawi WA (`I–VII`), tipe update default (`bandara` / `pelabuhan` / `terminal`), dan `grup_pdf_no` (sehingga *KPP Kendari* & *KN. SAR Pacitan* tampil terpisah di WA Gabungan namun bergabung di baris No. 1 Tabel A & B PDF).
- `SiagaKhususLaporan`: Laporan per shift (`id_periode`, `id_posko`, `tanggal`, `shift_ke`), timeline, potensi, personil, alut, update adaptif, kolase dokumentasi (`uploads/siaga_khusus/` atau referensi `OperasiDokumentasi`).
- `SiagaKhususDokumen`: Dokumen berversi (`DRAF` / `TERBIT` / `DIGANTIKAN`) dengan kolom `STORED GENERATED` (`draf_lock`, `terbit_lock`) dan constraint unik token + lock.

## 3. Integrasi Eksisting
- **Bagian C PDF:** Ditarik otomatis dari `Operasi` & `Korban` aktif pada tanggal laporan ke dalam 5 kategori insiden resmi.
- **Bagian D PDF:** Mendukung pemilihan langsung kolase dari `OperasiDokumentasi` atau unggahan gambar kolase baru (`uploads/siaga_khusus/`).
- **Backup & Proteksi Yatim:** Keempat tabel baru terdaftar di `BackupService::MANAGED_TABLES`, `BackupArchiveService::MEDIA_JSON_COLUMNS` & `MEDIA_CATEGORIES`, serta `BackupOrphanMediaService` (menjaga token `SiagaKhususDokumen` dan menandai folder beku `siaga_khusus_dokumen` sebagai `default_selected = false`).


## Revisi v2 (Hasil Review Operasional — 19 Des 2026)
1. **Urutan Logo Kop:** Kiri `getAppLogo2DataUri()` (logo biru BASARNAS), kanan `getAppLogoDataUri()` (logo kuning SAR Nasional).
2. **Tabel Metadata Dokumen:** Format polos putih tanpa warna latar, garis hitam tegas 3 baris (`LAPORAN HARIAN {judul}`, `HARI/ TANGGAL`, `KANTOR SAR`) + sel kanan `rowspan="3"` menampilkan `H-7` (tanpa baris `STATUS NASKAH`).
3. **Edit Langsung 2-Arah:** Sel pada Tabel A & B di [dokumen_sheet.php](file:///Users/irfandydk/antigravity/QR-SAR/views/siaga_khusus/partials/dokumen_sheet.php) dapat disunting langsung (`contenteditable`) dan disinkronkan kembali ke `SiagaKhususLaporan` via `SiagaKhususComposerService::applyInlineDocumentEdits()` sehingga WA Unit & WA Gabungan ikut berubah.
4. **Perbaikan Smart Parse Posko:** `detectPoskoId()` dibatasi hanya pada area header & baris eksplisit `Tempat:`/`POSKO:` (tidak memindai isi `UPDATE:`) + checkbox kunci posko saat form dibuka dari kartu posko.
5. **Smart Parse AI Opsional:** Menambahkan `AiHelper::parseSiagaKhususWa()` memanfaatkan API Key Gemini/DeepSeek eksisting dari `AiConfigService` dengan fallback otomatis ke regex lokal.
6. **Bullet `UL`:** Override Tailwind Preflight (`list-style-type: disc !important`) pada `ul.sk-list` untuk Alut, Personil, Potensi, dan Keterangan Patroli.
7. **Emblem Logo QR:** Tetap dipertahankan pada halaman cetak/PDF (`print.php`) sesuai konfirmasi pengguna.
8. **Jadwal Piket & Rekap Kehadiran Otomatis:** 3 tabel baru (`SiagaKhususRegu`, `SiagaKhususJadwal`, `SiagaKhususKehadiran` terdaftar di `BackupService::MANAGED_TABLES`), preset lengkap Nataru 2026/2027 (12 hal. PDF resmi), rekap WA Kehadiran otomatis dengan override status (`HADIR`/`SAKIT`/`CUTI`/`IZIN`/`DINAS_LUAR`) & toggle regu KPP Kendari, matriks jadwal interaktif, tombol auto-fill petugas di form shift, serta Impor Jadwal via AI (PDF/teks) untuk periode mendatang.
