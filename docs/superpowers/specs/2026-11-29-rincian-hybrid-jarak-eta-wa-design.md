# Desain: Rincian Jarak & ETA Hybrid, Mode Darat Khusus KM, dan Laporan WhatsApp

**Tanggal:** 2026-11-29  
**Ukuran pekerjaan:** Perubahan kecil (terfokus pada Laporan Awal & template WhatsApp, tanpa migrasi skema DB)

---

## 1. Tujuan & Alasan

Operator posko membutuhkan kejelasan rincian jarak dan estimasi waktu tempuh pada Form Laporan Awal dan Laporan WhatsApp resmi:
- Pada rute **Hybrid (Darat + Laut)**, tim darat dan tim laut memiliki satuan dan kecepatan berbeda (darat dalam **KM** & **km/jam**, laut dalam **NM** & **Knot**), sehingga angka gabungan tunggal kurang informatif tanpa rincian per moda.
- Pada rute **Darat saja (`auto_land`)**, satuan **NM** tidak relevan untuk kendaraan darat dan justru membingungkan — cukup **KM** saja.
- Kecepatan default operasional yang dipakai tim di lapangan adalah **20 Knot (Laut)** dan **50 Km/jam (Darat)**.
- Laporan WhatsApp resmi harus ringkas: memuat rincian jarak & ETA per moda tanpa mencantumkan angka kecepatan.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
1. **Kecepatan default baru di Laporan Awal:** Laut = **20 Knot**, Darat = **50 Km/jam**.
2. **Rincian Hybrid pada Form Laporan Awal (inline & fullscreen modal):**
   - Menampilkan dua input kecepatan berlabel jelas saat mode `auto_hybrid`: **Kecepatan Laut (`Knot`, default 20)** dan **Kecepatan Darat (`Km/j`, default 50)**.
   - Menghitung dan menampilkan rincian per moda:
     - Darat: `XX.XX KM` · `@ V km/jam` · `ETA ...`
     - Laut: `YY.YY NM` · `@ V Knot` · `ETA ...`
     - Total Jarak: mengikuti pilihan `#jarak_unit` (`Total AA.AA KM (BB.BB NM)` jika `KM`, atau `Total BB.BB NM (AA.AA KM)` jika `NM`)
     - Total ETA: penjumlahan tepat `landEtaMins + seaEtaMins` (konsisten 100% tanpa selisih pembulatan 1 menit).
   - Perubahan nilai pada input kecepatan laut/darat langsung memperbarui rincian, `#eta_lokasi`, `#eta_tiba`, dan pratinjau WA.
3. **Mode Darat saja (`auto_land`):**
   - Hanya menampilkan satuan **KM** (menghilangkan keterangan `NM` di kartu ringkasan inline, strip minimized, modal fullscreen, feedback asal, serta Laporan WhatsApp).
   - Otomatis memakai kecepatan darat (`50 km/jam` default, satuan `Km/j`) dan mengarahkan `#jarak_unit` ke `KM` saat rute `auto_land` diterapkan (tanpa menimpa jika operator sudah mengedit `#jarak_angka` manual).
4. **Laporan WhatsApp (Pratinjau & Tersimpan via SSOT `WhatsAppTemplateService`):**
   - **Hybrid (`auto_hybrid`):**
     - `KM`: `jarak tempuh : 30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM) (Radial 067° dari Kantor SAR Kendari)`
     - `NM`: `jarak tempuh : 30.00 KM (Darat) + 15.00 NM (Laut), Total 31.20 NM (57.78 KM) (Radial 067° dari Kantor SAR Kendari)`
     - `Estimasi waktu tempuh : 2 Jam (Darat 1 Jam + Laut 1 Jam)`
     - **Tanpa** pencantuman kecepatan (`km/jam` / `Knot`) di teks WA.
   - **Darat saja (`auto_land`):**
     - `jarak tempuh : 19.65 KM (Radial 067° dari Kantor SAR Kendari)` (hanya `KM`, tanpa `NM`).
     - `Estimasi waktu tempuh : 24 Menit`
   - **Laut saja (`auto_sea`), Garis Lurus, Manual:** format WA tetap seperti yang berlaku sekarang.

### Non-Goals
- Tidak mengubah struktur kolom tabel `Operasi` (zero migrasi DB).
- Tidak mengubah format ringkas Telegram **BRA** (`DENGAN JARAK ... RADIAL ... DAN ETA ...`) maupun tampilan GIS Plotting / RENOPS / KML.

### Anti-Goals
- Tidak menaruh kalimat panjang rincian Hybrid ke kolom `Operasi.jarak` (yang akan merusak parser Edit Mode `views/operasi/form.php:131` dan format BRA).
- Tidak memunculkan selisih 1 menit antara penjumlahan `ETA Darat + ETA Laut` dan `Total ETA`.
- Tidak menampilkan teks `NM` pada rute `auto_land` maupun kecepatan pada naskah WhatsApp.

---

## 3. Pendekatan yang Dipertimbangkan

1. **Pendekatan A (Dipilih): Sumber Data Rincian lewat `route_meta` (`route_meta_json` / `GisRoute.route_meta`), Kolom `Operasi.jarak` & `Operasi.eta_lokasi` Tetap Ringkas.**
   - *Kelebihan:* Nol migrasi DB; pratinjau WA (`/operasi/wa-preview`) dan simpan WA (`OperasiModel::create/update`) memakai satu sumber tunggal `OperasiModel::prepareLaporanAwal()` + `WhatsAppTemplateService`; Edit Mode & BRA tetap 100% kompatibel; angka `landKm`, `seaKm`, `seaNm`, `landEtaMins`, `seaEtaMins`, `totalEtaMins` tersimpan rapi di `GisRoute.route_meta`.
   - *Trade-off:* Saat `OperasiModel::update()` tanpa mengirim `route_meta_json`, perlu fallback membaca `GisModel::getRoutes($id, false)[0]['route_meta']` agar naskah WA tersimpan tidak kehilangan rincian Hybrid.
2. **Pendekatan B (Ditolak): Menyimpan teks rincian panjang langsung ke kolom `Operasi.jarak` dan `Operasi.eta_lokasi`.**
   - *Alasan ditolak:* Merusak regex parser `#jarak_angka` di `views/operasi/form.php:131` (Edit Mode membaca `30 KM` alih-alih total `57.78 KM`), membuat draf Telegram BRA bertele-tele, dan berisiko terpotong batas `VARCHAR(191)`.
3. **Pendekatan C (Ditolak): Menambah kolom baru di tabel `Operasi` (`jarak_darat_km`, `jarak_laut_nm`, `eta_darat`, `eta_laut`).**
   - *Alasan ditolak:* Duplikasi data karena `GisRoute.route_meta` sudah menyimpan seluruh metrik segmen darat/laut untuk setiap operasi.

---

## 4. Arsitektur Perubahan (Ringkas)

1. **Geodesi & Helper ETA Breakdown (`assets/js/gis/geodesy.js` & `helpers/GeoHelper.php`):**
   - Tambah helper SSOT `calculateHybridBreakdown(routeMeta, totalKmRaw, seaSpeedKnots = 20, landSpeedKmh = 50)` (JS & PHP identik) yang mengembalikan `{ isHybrid, landKm, seaKm, seaNm, totalKm, totalNm, landSpeedKmh, seaSpeedKnots, landEtaMins, seaEtaMins, totalEtaMins }` serta formatter durasi (`formatDurationIndo(mins)` -> `1 Jam`, `24 Menit`, `1 Jam 15 Menit`).
   - Rumus konsisten: `landEtaMins = landKm > 0 ? max(1, round((landKm / landSpeedKmh) * 60)) : 0`, `seaEtaMins = seaNm > 0 ? max(1, round((seaNm / seaSpeedKnots) * 60)) : 0`, `totalEtaMins = landEtaMins + seaEtaMins`.
2. **Form & UI Laporan Awal (`views/operasi/form.php` & `assets/js/pages/operasi_form.js`):**
   - Ubah default kecepatan laut menjadi `20` Knot (dan darat `50` Km/jam) pada input form dan state awal `tacticalState`.
   - Tambah blok rincian Hybrid `#hybrid-metrics-breakdown` (dan versi ringkas di modal fullscreen `#map-modal-hybrid-breakdown`) yang menampilkan Darat (KM, km/jam, ETA), Laut (NM, Knot, ETA), dan Total sesuai `#jarak_unit`.
   - Pada `auto_land`: tampilkan `XX.XX KM` saja (sembunyikan elemen/keterangan `NM`), gunakan kecepatan darat (`Km/j`, default `50`), dan saat apply otomatis set `#jarak_unit = 'KM'` (menghormati `jarakManuallyEdited`).
   - Pada `auto_hybrid`: label kecepatan laut menjadi `Kecepatan Laut` (`Kts`), simpan rincian `landEtaMins`/`seaEtaMins`/`totalEtaMins`/`seaNm` ke `route_meta` (terkirim di hidden input `#route_meta_json`), dan saat kecepatan diubah langsung perbarui rincian + `#eta_lokasi` + `#eta_tiba` + pratinjau WA.
3. **Laporan WhatsApp (`models/OperasiModel.php` & `services/WhatsAppTemplateService.php`):**
   - `OperasiModel::prepareLaporanAwal()` melampirkan `route_meta` (dari `$data['route_meta_json']` / `$data['route_meta']`, atau fallback `GisModel::getRoutes($id, false)[0]['route_meta']` pada mode edit) ke `$merged['route_meta']`.
   - `WhatsAppTemplateService::formatJarakTempuh(array $ops)` dan `formatEtaTempuh(array $ops)`:
     - Jika `route_meta['mode'] === 'auto_hybrid'` (dengan `landKm > 0 && seaKm > 0`): susun format `30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM)` (atau `Total 31.20 NM (57.78 KM)` bila satuan `$ops['jarak']` adalah `NM`) diikuti `(Radial ... dari ...)`, serta `Estimasi waktu tempuh : 2 Jam (Darat 1 Jam + Laut 1 Jam)` **tanpa kecepatan**.
     - Jika `route_meta['mode'] === 'auto_land'`: pastikan `jarak tempuh` berformat `KM` saja (tanpa `NM`).
     - Mode lainnya (`auto_sea`, `direct`, `manual`, atau tanpa `route_meta`): perilaku tetap 100% identik dengan sebelumnya.

---

## 5. Yang Diserahkan ke Implementer / Rencana

- Penataan gaya visual ringkas kartu rincian `#hybrid-metrics-breakdown` agar selaras dengan kartu taktis yang ada (light/dark mode, tanpa build CSS tak perlu jika kelas Tailwind sudah tersedia; jalankan `npm run build:css` bila menambah utility class baru).
- Penyusunan test TDD (PHP & Node JS) untuk parity kalkulasi rincian Hybrid, format WA `KM` vs `NM`, mode `auto_land` bebas `NM`, default 20 Knot / 50 Km/jam, serta kompatibilitas seluruh test eksisting (`test_wa_jarak_korban.php`, `bra_templates.test.js`, `test_lkp_routing.php`).
