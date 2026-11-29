# Desain: Jalur Otomatis Hybrid (Darat & Laut) ke LKP dan Konsistensi Perhitungan GIS

**Tanggal:** 2026-11-29  
**Proyek:** QR-SAR (Kantor Pencarian dan Pertolongan Kelas A Kendari — Basarnas)  
**Ukuran Pekerjaan:** Proyek (multi-modul: layanan routing darat/laut, aset grid maritim Sultra, migrasi skema kompak, UI Laporan Awal, standardisasi geodesi SSOT, dan perbaikan UX halaman GIS)  
**Status:** Disetujui pengguna (2026-11-29)

---

## 1. Tujuan dan Latar Belakang (Intent & Why)

Saat menginput **Laporan Awal Operasi SAR**, operator Basarnas selama ini harus menggambar jalur ke LKP secara manual titik demi titik atau memakai garis lurus. Garis lurus tidak akurat untuk estimasi jarak tempuh dan ETA (karena tidak mengikuti jaringan jalan darat maupun memutari pulau/tanjung di perairan Sulawesi Tenggara), sedangkan jalur manual menyita waktu di situasi darurat dan berpotensi menumpuk puluhan baris koordinat belokan di database.

Selain itu, audit lapangan menemukan tiga inkonsistensi pada perhitungan jarak, radial, dan antarmuka edit rute GIS yang mengganggu keakuratan dokumen operasional:
1. **Selisih jarak di 3 tampilan** untuk rute yang sama: Form Laporan Awal menampilkan `8,7 KM`, kartu rute tersimpan di halaman GIS menampilkan `8,72 Km`, dan form edit rute GIS menampilkan `8,71 KM`.
2. **Radial (bearing) di halaman Plotting Peta GIS** dihitung dari waypoint terakhir ke titik akhir, bukan langsung dari Titik Awal (A) ke Titik Akhir (B).
3. **Mode edit jalur manual di halaman GIS** memunculkan label tooltip koordinat permanen di setiap waypoint belokan (`WP-2 (...)`, `WP-3 (...)`, dst.) sehingga menutupi peta; seharusnya cukup titik Awal (A) dan titik Akhir (B) saja yang menampilkan koordinat.

---

## 2. Validasi Akar Masalah (Temuan Audit Kode)

| Masalah | Lokasi Kode Saat Ini | Akar Penyebab |
|---|---|---|
| **Jarak berbeda (`8,7` vs `8,72` vs `8,71 KM`)** | 1) `assets/js/pages/operasi_form.js:525-545, 1259-1366`<br>2) `assets/js/gis/geodesy.js:130-160`<br>3) `assets/js/gis_master.js:5426-5484, 6214-6239`<br>4) `helpers/GeoHelper.php:62-88` | Tiga kesalahan gabungan:<br>• **Pembulatan per segmen sebelum dijumlahkan:** `Geodesy.calculateDistanceHaversine()` membulatkan `km` dan `nm` ke 2 desimal (`Math.round(x * 100) / 100`) pada *tiap segmen*. Saat rute punya beberapa titik, error pembulatan terakumulasi.<br>• **Konversi bolak-balik pada kartu GIS:** `gis_master.js:6216,6238` menjumlahkan `.nm` yang sudah dibulatkan per segmen, lalu mengalikannya lagi dengan `1.852` (`distNm * 1.852`), sehingga drift pembulatan NM membesar 1,852× (`8,72 km`). Sedangkan mode edit (`gis_master.js:5430`) menjumlahkan `.km` yang dibulatkan per segmen langsung (`8,71 km`).<br>• **Presisi tampilan & faktor konversi berbeda:** `operasi_form.js` menjumlahkan `km` mentah tanpa pembulatan per segmen (lebih akurat secara penjumlahan), tetapi menampilkannya hanya **1 desimal** (`.toFixed(1)` → `8,7 KM`) dan memakai faktor pendekatan `0.539957` bukan rasio eksak IHO `1 / 1.852`. |
| **Radial/Bearing memakai waypoint terakhir** | `assets/js/gis_master.js:5426-5434, 5486` | Loop per segmen menimpa `lastBearing = res.bearing` dan `lastHeading = res.headingName` pada setiap iterasi, sehingga nilai akhir adalah azimuth dari segmen terakhir (`points[n-2] → points[n-1]`), bukan azimuth langsung `points[0] → points[n-1]`. |
| **Koordinat waypoint belokan muncul saat edit rute GIS** | `assets/js/gis_master.js:5838-5899` (`updateMeasureVisual`) | Setiap marker waypoint (termasuk waypoint perantara `1..n-2`) diberi `marker.bindTooltip("WP-X (DMS)", { permanent: true })` dan diperbarui di `dragend`, memenuhi peta dengan kotak koordinat permanen. Sidebar (`views/gis.php:1345-1354`) sendiri sudah benar karena hanya menampilkan Asal (A) dan Tujuan (B). |

---

## 3. Sasaran, Non-Sasaran, Anti-Sasaran, dan Batasan

### Sasaran (Goals)
1. **Jalur Otomatis Hybrid (Darat, Laut, Hybrid Darat → Laut)** khusus di **Form Laporan Awal Operasi SAR** (`views/operasi/form.php` & `assets/js/pages/operasi_form.js`), tersinkron otomatis ke `GisRoute` sehingga tampil utuh di GIS Plotting, Detail Operasi, RENOPS, dan ekspor KML/KMZ.
2. **Penyimpanan Database Sangat Ringan:** Belokan jalur otomatis **tidak disimpan** sebagai baris-baris di `GisRoutePoint`. Tabel `GisRoutePoint` hanya menyimpan **2–3 titik jangkar** (Pangkalan Asal, opsional Titik Alih Moda/Dermaga untuk hybrid, dan LKP). Geometri garis disimpan dalam 1 kolom ringkas terenkode (`route_geometry`, Google Encoded Polyline) pada baris `GisRoute`.
3. **Satu Rumus Jarak Paling Akurat dan 100% Konsisten** di Form Laporan Awal, Kartu Rute GIS, dan Form Edit Rute GIS (serta Detail Operasi, RENOPS, Snapshot Peta, dan KML Export).
4. **Radial / Bearing pada Halaman Plotting Peta GIS** selalu dihitung langsung dari **Titik Awal (A) ke Titik Akhir (B)** untuk semua tipe rute (lurus, manual, otomatis).
5. **Mode Edit Jalur Manual di Halaman GIS** bersih tanpa tampilan koordinat waypoint perantara — hanya Titik Awal (A) dan Titik Akhir (B) yang menampilkan koordinat.

### Non-Sasaran (Non-Goals)
- Tidak menambahkan tombol/UI auto-routing baru di halaman GIS Plotting (`views/gis.php`) — fitur pembuatan jalur otomatis **hanya di Form Laporan Awal**, sesuai ruang lingkup pengguna. Halaman GIS tetap dapat menampilkan, mengedit gaya/nama/kecepatan, dan mengedit manual rute tersebut.
- Tidak mengubah fitur pola pencarian (Parallel Track, Creeping Line, E-SAR) maupun perhitungan luas poligon search area.
- Tidak memasang container Docker tambahan (seperti self-hosted OSRM/Valhalla container) di homeserver CasaOS.
- Tidak mengganti layanan tile peta (Google Hybrid, OSM, Esri) yang sudah berjalan.

### Anti-Sasaran (Anti-Goals — kondisi kegagalan meski secara teknis berjalan)
- Menyimpan puluhan/ratusan titik belokan jalur otomatis sebagai baris `GisRoutePoint` (melanggar batasan database pengguna).
- Gagal total atau memblokir pengisian Laporan Awal saat server routing jalan raya publik (OSRM/Valhalla) sedang lambat atau offline.
- Jalur laut memotong daratan/pulau besar di Sulawesi Tenggara (Teluk Kendari, Pulau Wawonii, Muna, Buton, Kabaena, Wakatobi) atau buntu di mulut Teluk Kendari karena resolusi mask terlalu kasar.
- Angka jarak masih berbeda walau `0,01 KM` antara Laporan Awal, Kartu GIS, dan Edit GIS.

### Batasan Teknis (Constraints)
- **Offline-first & Keamanan:** Nol dependensi CDN JS/CSS/font (seluruh aset klien lokal). Panggilan HTTP ke layanan eksternal (OSRM/Valhalla) hanya dilakukan dari sisi server PHP (`GisApiController` / `AutoRouteService`) dengan timeout ketat, validasi koordinat, cache disk, dan fallback aman.
- **Kompatibilitas Mundur:** Rute lama di `GisRoute` (yang `route_geometry`-nya `NULL`) serta hasil restore backup SQL lama harus tetap bekerja penuh tanpa migrasi paksa di runtime request (mengikuti pola `database/migrations/` + `GisModel::ensureSchemaUpdated(true)`).
- **Kompatibilitas Uji Otomatis:** Seluruh test suite PHP (`DB_DATABASE=qrsar_test`) dan Node.js (`tests/js/`) yang ada, termasuk `test_lkp_routing.php`, `test_gis_ssot_and_map_rendering.php`, `test_audit_modul_6_gis_plotting.php`, dan `test_gelombang1_security_hardening.php`, harus tetap hijau.

---

## 4. Pendekatan yang Dipertimbangkan (Approaches)

| Pendekatan | Mekanisme | Trade-off | Status |
|---|---|---|---|
| **Pendekatan 1: Proxy OSRM/Valhalla (Darat) + Engine Maritim A* Lokal Berbasis Grid Mask Sultra (Laut) + Encoded Polyline Kompak** | Segmen darat memanggil proxy PHP ke OSRM publik (fallback Valhalla + cache disk). Segmen laut dihitung 100% lokal di PHP dengan A* + line-of-sight smoothing menggunakan file bitmask darat/laut Sulawesi Tenggara (~40–65 KB terkompresi). Hybrid menggabungkan keduanya via Dermaga SAR / titik pesisir terdekat. Geometri disimpan sebagai 1 string polyline terenkode di `GisRoute`. | Sangat ringan untuk homeserver (0 container tambahan), segmen laut 100% offline & cepat (< 100 ms), nol bloat database. Segmen darat bergantung internet ke OSRM/Valhalla (dimitigasi dengan cache + fallback garis lurus dengan notifikasi). | **Dipilih pengguna** |
| **Pendekatan 2: Self-Hosted OSRM + Searoute di Docker Homeserver** | Menjalankan container Docker OSRM (peta Indonesia/Sulawesi) di CasaOS. | 100% offline untuk darat, tetapi menyita RAM tambahan (~500 MB–1 GB) dan menambah kompleksitas operasional/perawatan container di CasaOS. | Ditolak |
| **Pendekatan 3: API Komersial Pihak Ketiga (Google Directions / Mapbox + SeaRoute API)** | Memanggil API berbayar langsung untuk darat dan laut. | Membutuhkan API key, kuota/biaya berlangganan, dan tetap terbatas untuk routing perairan kepulauan lokal Sultra. | Ditolak |

---

## 5. Rancangan Rinci

### 5.1. Single Source of Truth (SSOT) Geodesi & Jarak

#### Rumus Kanonik Paling Akurat
- **Formula:** Great-Circle Haversine dengan jari-jari rata-rata bumi standar **WGS84 / IUGG: `R = 6371.0088 km`**.
  - Selisih terhadap `6371.0 km` hanya `0,00014%` (~1,2 cm per 8,7 km), namun merupakan standar resmi geodesi IUGG dan selaras antara PHP dan JS.
- **Konversi Mil Laut Eksak:** **`1 NM = 1.852 km` eksak** (definisi internasional IHO 1929).
  - Rumus wajib: `nm = km / 1.852` (menggantikan pendekatan lama `km * 0.539957` di `GeoHelper.php`, `geodesy.js`, dan `operasi_form.js`).
- **Aturan Anti-Drift Penjumlahan Multi-Segmen:**
  1. Hitung jarak tiap segmen dalam **double-precision mentah (`kmRaw`) tanpa dibulatkan**.
  2. Jumlahkan seluruh `kmRaw` sepanjang garis polyline: `totalKmRaw = Σ segmentKmRaw`.
  3. Turunkan `totalNmRaw = totalKmRaw / 1.852` **satu kali** dari `totalKmRaw`.
  4. **Pembulatan hanya dilakukan SATU KALI pada tahap tampilan akhir (2 angka desimal):** `totalKm.toFixed(2)` dan `totalNm.toFixed(2)`.
  5. Untuk rute otomatis (OSRM/Valhalla + Laut), jarak **selalu dihitung dengan fungsi SSOT ini di atas titik-titik hasil dekode `route_geometry`** (bukan angka `route.distance` mentah dari OSRM), sehingga jarak di Backend PHP, Form Laporan Awal, Kartu GIS, dan Edit GIS dijamin **identik hingga 0,01 KM/NM** (selisih terhadap angka internal OSRM < 0,1% karena geometri jalan mengikuti lekukan aktual).

#### API SSOT di PHP dan JavaScript
- **PHP (`helpers/GeoHelper.php`):**
  - Perbarui `calculateDistanceHaversine(float $lat1, float $lon1, float $lat2, float $lon2): array` agar memakai `R = 6371.0088`, `$nm = $km / 1.852`, normalisasi bearing `(int)round($brng) % 360`, dan tetap mengembalikan `km`, `nm`, `bearing`, `headingName` (kompatibel mundur) plus `kmRaw` dan `nmRaw`.
  - Tambah `calculateRouteMetrics(array $points): array` → mengembalikan `['totalKmRaw', 'totalNmRaw', 'totalKm', 'totalNm', 'bearing', 'headingName']`, di mana `bearing` & `headingName` **selalu dihitung dari `points[0]` ke `points[count-1]`**.
  - Tambah `encodePolyline(array $points, int $precision = 5): string`, `decodePolyline(string $encoded, int $precision = 5): array`, dan `simplifyPolyline(array $points, float $toleranceDeg = 0.0001): array` (Ramer-Douglas-Peucker).
- **JavaScript (`assets/js/gis/geodesy.js`):**
  - Cerminkan 100% rumus yang sama (`R = 6371.0088`, `/ 1.852`, `bearing = Math.round(brng) % 360`):
    - `calculateDistanceHaversine()` mengembalikan `km`, `nm`, `kmRaw`, `nmRaw`, `bearing`, `headingName`.
    - `calculateRouteMetrics(points)` menghitung penjumlahan raw + bearing Start→End.
    - `calculateRouteEtaMinutes(routeOrMetrics, fallbackSpeedKnots, fallbackSpeedUnit)` → fungsi SSOT perhitungan ETA di seluruh modul: bila `route_meta` berisi `landKm`, `seaKm`, `landSpeedKmh`, `seaSpeedKnots` (Hybrid), hitung `(landKm / landSpeedKmh + seaKm / (seaSpeedKnots * 1.852)) * 60`; jika bukan hybrid, hitung dari total jarak & kecepatan tunggal (untuk `auto_land` gunakan `km/jam`).
    - `encodePolyline(points, precision = 5)` & `decodePolyline(encoded, precision = 5)`.
    - `getRoutePathPoints(route)` → helper terpadu: jika `route.route_geometry` berisi string valid, dekode menjadi array `[{lat, lng}]`; jika tidak, pakai `route.points || []`.
  - Muat `assets/js/gis/geodesy.js` di halaman `operasi_form` (`views/layout/footer.php`) agar `operasi_form.js` memakai `QrSarGis.Geodesy` secara langsung (bukan duplikasi fungsi Haversine sendiri).
  - Selaraskan `assets/js/renops_import.js` (`routeLengthNm`) untuk memakai `R = 6371.0088 / 1.852` dan mendukung `route_geometry` saat dipanggil dari `renops_form.js`.

#### Konsistensi Tampilan Jarak di Ketiga Layar (dan Modul Lain)
*(Keputusan desain kami — dapat dikoreksi pengguna)*: **Standar 2 angka desimal (`8.71 KM` / `4.70 NM`)** dipakai seragam di ketiga layar agar presisi navigasi GIS terjaga tanpa pembulatan kasar 1 desimal:
1. **Form Laporan Awal (`assets/js/pages/operasi_form.js`):**
   - Ringkasan peta inline (`#tactical-summary-dist`, `#tactical-summary-km`), strip minimize (`#strip-summary-dist`), modal fullscreen (`#map-modal-tactical-dist`, `#map-modal-tactical-km`), teks umpan balik pangkalan (`#origin_calc_feedback`), serta input `#jarak_angka` saat tombol *"Terapkan ke Form"* ditekan menggunakan **2 desimal** (`toFixed(2)`).
   - `handleJarakUnitChange()` juga menjaga 2 desimal (`Math.round(val * 1.852 * 100) / 100` dan `Math.round((val / 1.852) * 100) / 100`), serta bila nilai di `#jarak_angka` masih sama dengan hasil kalkulasi rute aktif, langsung mengambil angka eksak dari `tacticalState.tacticalDistanceKm` / `tacticalState.tacticalDistanceNm` agar gonta-ganti `NM ↔ KM` tidak mengalami drift pembulatan.
2. **Kartu Rute Tersimpan GIS (`assets/js/gis_master.js:renderSavedRoutesList`):**
   - Menghitung jarak lewat `Geodesy.calculateRouteMetrics(Geodesy.getRoutePathPoints(rt))` lalu memanggil `formatDynamicDistance(m.totalNmRaw, m.totalKmRaw)` (menghapus penjumlahan `.nm` terbulat × `1.852`).
3. **Form Edit Rute GIS (`assets/js/gis_master.js:recalcRouteMetrics`):**
   - Menghitung jarak lewat `Geodesy.calculateRouteMetrics(activePathPoints)` → menampilkan `totalKm.toFixed(2)` dan `totalNm.toFixed(2)` yang 100% identik dengan Kartu GIS dan Laporan Awal.
4. **Modul Turunan (Bonus Konsistensi):**
   - `GisModel::getRoutes()` melampirkan `totalDistanceKm` dan `totalDistanceNm` (dari `GeoHelper::calculateRouteMetrics`) sehingga Detail Operasi (`assets/js/gis.js`, `assets/js/pages/operasi_detail.js`), Snapshot Peta (`gis_master.js:8132`), RENOPS (`renops_form.js:1526`), dan KML Export (`assets/js/gis/export.js:402-417`) seluruhnya menampilkan angka yang sama persis.

---

### 5.2. Perbaikan Radial & UX Edit Jalur Manual di Halaman GIS

1. **Radial / Bearing Halaman Plotting Peta (`assets/js/gis_master.js:recalcRouteMetrics`):**
   - `recalcRouteMetrics()` selalu menghitung `bearing` dan `headingName` langsung dari **Titik Awal (`points[0]`) ke Titik Akhir (`points[points.length - 1]`)** melalui `Geodesy.calculateRouteMetrics()`, bukan dari segmen waypoint terakhir.
   - Nilai `360°` dinormalisasi menjadi `0° (Utara)`.
2. **Penghilangan Koordinat Waypoint Perantara saat Edit Jalur Manual (`assets/js/gis_master.js:updateMeasureVisual`):**
   - **Titik Awal (`idx === 0`, marker `A`):** marker hijau 22px, tooltip permanen `A (${dmsP})`, popup memuat `Titik Awal (A)` dan koordinat DMS.
   - **Titik Akhir (`idx === last`, marker `B`):** marker merah 22px, tooltip permanen `B (${dmsP})`, popup memuat `Titik Akhir (B)` dan koordinat DMS.
   - **Waypoint Perantara (`0 < idx < last`):**
     - Dirender sebagai titik geser kecil yang bersih (lingkaran biru 14px berbingkai putih, dapat di-drag untuk menyesuaikan belokan).
     - **Tidak diberi `bindTooltip` koordinat** (baik permanen maupun hover).
     - Popup klik (opsional jika operator mengklik titik) hanya menampilkan label singkat tanpa koordinat (`Titik Belok #N — Geser pada peta untuk ubah jalur`), bukan teks DMS.
     - Event `dragend` hanya memperbarui tooltip untuk titik Awal (`A`) dan Akhir (`B`).
   - **Tampilan Detail Operasi (`assets/js/gis.js`):** saat merender rute pada peta read-only Detail Operasi, marker bernomor hanya ditampilkan untuk titik jangkar utama (Awal, Titik Alih Moda bila hybrid, dan Akhir) — bukan di semua titik belokan.

---

### 5.3. Skema Database Kompak (Tanpa Bloat `GisRoutePoint`)

#### Migrasi SQL
File: `database/migrations/2026_11_29_add_route_geometry_to_gis_route.sql`
```sql
ALTER TABLE `GisRoute`
  ADD COLUMN `route_geometry` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  ADD COLUMN `route_meta` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;
```
Juga didaftarkan pada `GisModel::ensureSchemaUpdated(true)` agar tahan terhadap restore backup SQL lama.

#### Aturan Penyimpanan
- **`GisRoutePoint` (baris koordinat di DB):**
  - Mode `Garis Lurus`: **2 baris** (Origin Base, LKP).
  - Mode `Jalur Otomatis (Darat)` atau `Jalur Otomatis (Laut)`: **2 baris** (Origin Base, LKP) — **0 baris belokan**.
  - Mode `Jalur Otomatis (Hybrid)`: **3 baris** (Origin Base, Titik Alih Moda/Dermaga, LKP) — **0 baris belokan**.
  - Mode `Jalur Manual`: sesuai titik manual yang diklik operator (perilaku lama tetap).
- **`GisRoute.route_geometry`:**
  - `NULL` untuk `Garis Lurus` dan `Jalur Manual` (0 byte tambahan).
  - Untuk `Jalur Otomatis`: 1 string **Google Encoded Polyline (presisi 5 desimal ≈ 1,1 m)** hasil simplifikasi Douglas-Peucker (`tolerance ≈ 0.0001°` ≈ 11 m), tipikal **300–900 byte** per rute.
- **`GisRoute.route_meta` (JSON kompak, `NULL` jika bukan auto-route):**
  ```json
  {
    "mode": "auto_hybrid",
    "preference": "auto",
    "landKm": 14.23,
    "seaKm": 18.45,
    "landSpeedKmh": 50,
    "seaSpeedKnots": 25,
    "splitIndex": 84,
    "transition": {
      "lat": -3.977483,
      "lng": 122.596069,
      "label": "Dermaga Utama Basarnas Kawasan Timur",
      "source": "dermaga_sar"
    },
    "provider": "osrm+local_sea",
    "degraded": false
  }
  ```
  - `splitIndex` adalah indeks titik pada hasil dekode `route_geometry` tempat segmen berubah dari Darat (indeks `0..splitIndex`) ke Laut (indeks `splitIndex..akhir`) sehingga gaya garis darat (solid) vs laut (putus-putus) dapat dirender ulang dengan akurat di Laporan Awal, GIS Plotting, dan Detail Operasi.
  - Untuk kasus LKP di daratan pulau terpisah (`Land → Sea → Land`), `segments` menyimpan `[{type:'land', startIdx:0, endIdx:k1}, {type:'sea', startIdx:k1, endIdx:k2}, {type:'land', startIdx:k2, endIdx:last}]`, dengan segmen ke-3 berupa **konektor lurus langsung** dari titik pendaratan pantai pulau tujuan ke LKP (tanpa panggilan OSRM kedua, sehingga waktu respons tetap cepat ≤ 4 detik dan `GisRoutePoint` tetap **maksimal 3 baris**: Origin, Titik Alih Moda sisi asal, dan LKP).

#### Aturan Warna, Gaya, ETA, dan Ekspor di Modul Lain (Keputusan Desain)
- **Pewarnaan vs Pemisah Segmen Darat/Laut (`gis_master.js` & `gis.js`):**
  - Secara bawaan (saat `strokeColor` masih default oranye `#ea580c`), segmen **Darat** dirender solid `#ea580c` dan segmen **Laut** dirender putus-putus `#0284c7` (`dashArray: '8, 6'`).
  - Bila operator mengubah `Warna Garis` di halaman GIS Plotting ke warna kustom lain (mis. `#8b5cf6`), warna kustom tersebut diterapkan ke **seluruh rute**, sedangkan pembedaan Darat vs Laut tetap dipertahankan melalui pola garis **solid (Darat) vs putus-putus `8, 6` (Laut)**. Di Leaflet (`savedRoutePolylinesMap` & `componentLayers`), rute multi-segmen dibungkus `L.featureGroup` agar toggle visibilitas, popup, dan `fitBounds` bekerja seragam.
- **ETA Ganda & Satuan Kecepatan di Luar Laporan Awal:**
  - Kartu GIS, Detail Operasi, RENOPS, dan KML Export menghitung ETA menggunakan `Geodesy.calculateRouteEtaMinutes()` yang otomatis membaca `route_meta.landSpeedKmh` + `route_meta.seaSpeedKnots` bila rute bertipe Hybrid (sehingga ETA identik dengan Laporan Awal).
  - Halaman GIS (`views/gis.php`) **tidak** ditambah input kecepatan kedua (menjaga ruang lingkup). Saat `editRoute()` membuka rute `auto_land`, dropdown satuan kecepatan otomatis disetel ke `km/jam`; saat membuka rute `auto_hybrid` dan pengguna mengubah `#measureVesselSpeed`, perubahan memperbarui `vesselSpeedKnots` & `route_meta.seaSpeedKnots` sambil mempertahankan `route_meta.landSpeedKmh`.
- **Snapshot Peta 16:9 & Ekspor KML/KMZ (`export.js`):**
  - Snapshot 16:9 menggambar geometri penuh hasil dekode `route_geometry` (dengan gaya solid/putus-putus bila hybrid).
  - Ekspor KML/KMZ tetap menghasilkan **1 `<Placemark>` dengan 1 `<LineString>`** berisi geometri penuh hasil dekode `route_geometry` agar kompatibel 100% dengan `kml_importer.js` dan Google Earth, serta menyertakan metadata `qrsar:routeMode` pada `<ExtendedData>`.

#### Perilaku Edit Rute Otomatis di Halaman GIS (`gis_master.js`)
- Membuka rute otomatis di `editRoute()` menampilkan garis mulus dari `route_geometry` dan hanya menampilkan 2–3 titik jangkar (`A`, opsional `Alih Moda`, `B`).
- Mengubah nama, warna, ketebalan, transparansi, target area, atau kecepatan lalu menyimpan akan **mempertahankan** `route_geometry` dan `route_meta`.
- Jika operator menggeser titik jangkar atau menambah titik manual baru di peta GIS, `route_geometry` dan `route_meta` dilepas (menjadi `null`) dan rute berubah bersih ke mode manual dari titik-titik hasil suntingan, disertai toast pemberitahuan singkat.

---

### 5.4. Mesin Auto-Routing Hybrid (Darat + Laut + Hybrid)

#### A. Peta Masker Darat/Laut Sulawesi Tenggara (`storage/geodata/sultra_sea_mask.bin.gz`)
- **Cakupan Wilayah (Bounding Box):** Lintang `-6.60` s.d. `-2.40`, Bujur `120.40` s.d. `125.60` (mencakup seluruh wilayah kerja KPP Kendari: daratan Sultra, Teluk Kendari, Pulau Wawonii, Muna, Buton, Kabaena, Wakatobi, Teluk Bone/Kolaka, Konawe Utara, serta perairan sekitarnya).
- **Resolusi Grid:** `0.003°` (~330 m per sel) → `1400 × 1734` sel = ~303 KB bitfield mentah, **~35–55 KB terkompresi gzip** (disimpan di repositori under `storage/geodata/sultra_sea_mask.bin.gz` dengan header biner 24 byte berisi magic bytes, versi, bbox, rows, cols).
- **Sumber Data & Validasi Kanal Sempit:**
  - Dibangun sekali lewat skrip generator reprodusibel (`scripts/build_sultra_sea_mask.py` / `.php`) dari poligon garis pantai OpenStreetMap (resolusi tinggi ~10–30 m, bukan Natural Earth kasar) sehingga kanal navigasi penting **pasti terbuka sebagai laut**:
    - Mulut Teluk Kendari & akses **Dermaga Utama Basarnas Kawasan Timur** (`-3.97748, 122.59607`)
    - Selat Wawonii, Selat Tiworo, Selat Buton
    - Teluk Kolaka (Pos SAR Kolaka), Baubau (Pos SAR Baubau), Wakatobi (Pos SAR Wakatobi), Raha (Unit Siaga SAR Muna), Konawe Utara (Pos SAR Konawe Utara)
  - Skrip pembangun sekaligus menyertakan **uji konektivitas maritim otomatis** yang memverifikasi bahwa jalur laut berhasil ditemukan dari Dermaga Kendari ke Teluk Kendari luar, Wawonii, Muna, Buton, Wakatobi, dan Kolaka tanpa terblokir daratan.
- **Perilaku di Luar Bounding Box Sultra:** Jika koordinat berada di luar kotak Sultra, segmen darat tetap dicoba via OSRM/Valhalla; segmen laut jatuh aman ke garis lurus dengan flag `degraded: true` dan pesan informasi bahwa lokasi di luar grid maritim Sultra.

#### B. Mesin Routing Laut Lokal (`services/SeaRouterService.php`)
- Memuat `sultra_sea_mask.bin.gz` ke memori PHP (cached static per proses PHP, beban baca < 2 ms).
- **Deteksi Darat vs Laut:** `isSea(lat, lng)` = cek 1 bit O(1). Jika titik awal/akhir berada di tepi pantai (mis. Dermaga SAR 1–2 sel di garis pantai), `findNearestSeaCell(lat, lng, maxRadiusCells = 8)` mencari sel laut terdekat.
- **Algoritma Pencarian Jalur:**
  - **8-arah Weighted A*** (`weight = 1.15`, heuristik jarak octile dalam satuan sel, binary min-heap / `SplPriorityQueue`) dengan sedikit penalti kedekatan pantai (`coastal clearance cost` +15% pada sel laut yang bertetangga langsung dengan daratan) agar kapal tidak terlalu mepet tebing/karang namun tetap bisa melewati selat sempit.
  - **Batas keamanan:** maks node dieksplorasi `80.000` (eksekusi < 80 ms di PHP 8.5). Jika melampaui batas atau tidak terhubung (mis. danau tertutup), jatuh aman ke garis lurus dengan flag `degraded: true`.
- **Penghalusan Jalur (Line-of-Sight String-Pulling):**
  - Memakai **Supercover Bresenham Line-of-Sight** di atas bitmask: menghilangkan seluruh tangga grid (zig-zag) sehingga jalur laut menjadi segmen-segmen lurus bersih yang memutari tanjung/pulau tanpa pernah memotong satu sudut sel daratan pun. Hasilnya tipikal hanya 4–20 titik belokan maritim yang sangat natural untuk navigasi kapal SAR.

#### C. Mesin Routing Darat & Orkestrator Hybrid (`services/AutoRouteService.php`)
- **Provider Darat (Server-Side PHP, Tanpa API Key):**
  1. **Utama:** OSRM Public (`https://router.project-osrm.org/route/v1/driving/{lng1},{lat1};{lng2},{lat2}?overview=full&geometries=polyline&steps=false`), timeout 4 detik, User-Agent `QRSAR-Basarnas/2.5`.
  2. **Fallback:** Valhalla Public (`https://valhalla1.openstreetmap.de/route`, `costing: "auto"`, timeout 4 detik, hasil `shape` didekode presisi 6).
  3. **Cache Disk:** `storage/cache/routes/{sha256}.json` (TTL 24 jam, koordinat dibulatkan ke 4 desimal ≈ 11 m untuk cache key) agar klik ulang / revisi form instan dan hemat kuota server publik.
  4. **Degradasi Offline:** Jika OSRM dan Valhalla sama-sama gagal/timeout, segmen darat fallback ke garis lurus (`degraded: true`) dengan pesan yang jelas — form tetap bisa digunakan.
- **Logika Pemilihan Mode (`preference = "auto"`):**
  1. Cek status `origin` dan `destination` (LKP):
     - Master base bertipe `Dermaga SAR` dianggap memiliki akses laut langsung (`isCoastalBase = true`) sekaligus akses jalan darat.
  2. **Kasus 1 — Origin & LKP di Darat:**
     - Panggil OSRM/Valhalla untuk rute darat.
     - Jika rute darat ditemukan **dan** jarak snap ujung jalan ke LKP ≤ 3 km **serta** tidak perlu menyeberang laut (atau jarak jalan wajar): kembalikan **`auto_land`**.
     - Jika OSRM mengembalikan `NoRoute` (mis. Kendari daratan → Pulau Wawonii/Muna/Buton/Wakatobi) atau snap ujung > 3 km: otomatis eskalasi ke **Kasus 3 (Hybrid)**.
  3. **Kasus 2 — Origin di Laut / Dermaga SAR dan LKP di Laut:**
     - Jalankan `SeaRouterService` dari Origin (snap ke sel laut dermaga) → LKP.
     - Kembalikan **`auto_sea`**.
  4. **Kasus 3 — Origin di Darat dan LKP di Laut (atau Pulau Terpisah Tanpa Jalan):**
     - **Pemilihan Titik Alih Moda (Transition Point) — Opsi A (Keputusan Pengguna):**
       - Kandidat resmi diambil dari `GisPoint` yang berkategori `Dermaga SAR` atau `pointType IN ('dermaga', 'pelabuhan')` **serta** pangkalan pesisir (`POS SAR` / `Unit Siaga SAR` yang berada ≤ 1 km dari sel laut) pada massa daratan yang sama dengan Origin (maks jarak lurus < 60 km dari Origin). Tidak perlu menambah seed pelabuhan fiktif baru di DB; jika tidak ada titik master dermaga di dekat pangkalan (mis. Pos SAR Konawe Utara), pencarian titik pesisir otomatis dekat pangkalan pada `sultra_sea_mask` mengambil alih secara mulus.
       - **Default otomatis (Opsi A — pola KN SAR / RIB):** sistem mengutamakan **Dermaga SAR / pelabuhan terdekat dari Pangkalan Asal** (atau titik pesisir terdekat pangkalan bila belum ada titik Dermaga SAR dalam radius 60 km).
       - **Pilihan alternatif di dropdown `Titik Alih Moda` (`available_transitions`):** selalu menyertakan seluruh Dermaga SAR/pelabuhan yang relevan **ditambah** opsi khusus `transition_point_id = "coastal_near_lkp"` (*"Pesisir Terdekat LKP (Bawa Perahu Karet via Darat)"*). Jika operator memilih opsi ini, sistem mencari titik pesisir yang dapat dijangkau jalan darat dari Origin yang paling dekat dengan LKP, lalu menyambung segmen laut pendek dari titik pesisir tersebut ke LKP.
       - Jika pengguna memilih `transition_point_id` tertentu (ID dermaga atau `"coastal_near_lkp"`), sistem menggunakan titik tersebut.
       - Jika jarak segmen darat < 0,3 km (mis. Pos SAR berada persis di pinggir laut), langsung gunakan **`auto_sea`** tanpa segmen darat mikro.
     - Hitung **Segmen 1 (Darat):** Origin → Titik Alih Moda via OSRM/Valhalla.
     - Hitung **Segmen 2 (Laut):** Titik Alih Moda → LKP (atau sel laut terdekat tepi pantai pulau tujuan + konektor lurus singkat ke LKP jika LKP berada di daratan pulau terpisah) via `SeaRouterService`.
     - Gabungkan polyline, simplifikasi Douglas-Peucker (mempertahankan titik Origin, Transition, dan LKP secara eksak), encode menjadi `route_geometry`, hitung seluruh jarak dengan `GeoHelper::calculateRouteMetrics()`.
  5. **Override Eksplisit (`preference = "land" | "sea" | "hybrid"`):**
     - **`preference = "sea"` dari pangkalan daratan (> 2,6 km dari garis pantai, mis. Kantor SAR Kendari):** otomatis dieskalasi ke **Hybrid (Darat → Laut via Dermaga/pesisir terdekat)** disertai pesan peringatan jelas (*"Pangkalan asal berada di daratan — rute otomatis dialihkan ke Hybrid (Darat → Laut)."*), tidak memotong daratan.
     - **`preference = "land"` menuju LKP di perairan lepas (> 3 km dari jalan terdekat):** bila OSRM menemukan jalan pesisir terdekat, rute diarahkan ke pesisir tersebut + konektor lurus ke LKP dengan `degraded: true` dan peringatan (*"LKP berada di perairan — gunakan mode Otomatis atau Hybrid untuk rute laut."*), atau jatuh aman ke garis lurus jika OSRM gagal.
     - **`preference = "hybrid"`:** memaksa jalur kombinasi Darat → Laut via Titik Alih Moda (menggunakan Dermaga pilihan pengguna atau kandidat terbaik).

#### D. Endpoint API (`api/controllers/GisApiController.php`)
- **Route:** `POST /api/gis/auto-route`
- **Keamanan:** `self::requireAuth()`, CSRF otomatis oleh `api/index.php`, `session_write_close()` sebelum I/O jaringan, validasi tipe & rentang koordinat ketat (`lat ∈ [-90, 90]`, `lng ∈ [-180, 180]`), rate-friendly lewat disk cache.
- **Respons JSON:**
  ```json
  {
    "success": true,
    "mode": "auto_hybrid",
    "mode_label": "Hybrid (Darat → Laut)",
    "encoded_polyline": "...",
    "anchors": [
      { "lat": -4.037857, "lng": 122.486653, "label": "Kantor SAR Kendari" },
      { "lat": -3.977483, "lng": 122.596069, "label": "Dermaga Utama Basarnas Kawasan Timur" },
      { "lat": -3.951200, "lng": 122.845000, "label": "LKP" }
    ],
    "segments": [
      { "type": "land", "start_index": 0, "end_index": 84, "distance_km": 14.23, "distance_nm": 7.68 },
      { "type": "sea", "start_index": 84, "end_index": 96, "distance_km": 18.45, "distance_nm": 9.96 }
    ],
    "split_index": 84,
    "transition_point": {
      "id": "pt-dermaga-utama",
      "lat": -3.977483,
      "lng": 122.596069,
      "label": "Dermaga Utama Basarnas Kawasan Timur",
      "source": "dermaga_sar"
    },
    "available_transitions": [
      { "id": "pt-dermaga-utama", "label": "Dermaga Utama Basarnas Kawasan Timur", "lat": -3.977483, "lng": 122.596069, "source": "dermaga_sar" },
      { "id": "coastal_near_lkp", "label": "Pesisir Terdekat LKP (Via Darat / Perahu Karet)", "lat": null, "lng": null, "source": "coastal_near_lkp" }
    ],
    "metrics": {
      "total_km": 32.68,
      "total_nm": 17.65,
      "total_km_raw": 32.68142,
      "total_nm_raw": 17.64655,
      "bearing": 72,
      "heading_name": "Timur"
    },
    "provider": "osrm+local_sea",
    "degraded": false,
    "warning": null
  }
  ```

---

### 5.5. Antarmuka Pengguna Form Laporan Awal (`views/operasi/form.php` & `assets/js/pages/operasi_form.js`)

Sketsa ringkas kontrol pada kartu Peta Taktis LKP (dan sinkron pada Modal Fullscreen):

```text
Metode Rute:
[ Garis Lurus ] [ Jalur Otomatis ] [ Jalur Manual ]

(Saat "Jalur Otomatis" aktif — panel ringkas di bawah toggle)
Profil: [ Otomatis v ]  Titik Alih Moda: [ Dermaga Utama Basarnas... v ]  [ Hitung Ulang ]
Badge status: Hybrid (Darat → Laut) • Darat 14.23 km | Laut 18.45 km

(Saat mode Hybrid aktif — baris kecepatan ganda opsional di sebelah Kecepatan Alut)
Kecepatan Darat: [ 50 ] Km/j   |   Kecepatan Laut: [ 25 ] [ Kts v ]

Ringkasan Taktis (2 desimal konsisten):
Jarak: 17.65 NM (32.68 KM) | Radial: 072° | ETA: 41 Menit   [ Terapkan ke Form ]
```

#### Detail Interaksi, Default Mode, & Sinkronisasi Submit
- **Mode Bawaan saat Buat Laporan Awal Baru:** tetap **`Garis Lurus`** (opt-in ke `Jalur Otomatis`) agar pembukaan form baru tidak langsung memicu panggilan OSRM pada koordinat bawaan LKP (`Kantor SAR Kendari`) dan menjaga perilaku form lama tetap familiar. Saat operator memilih **`Jalur Otomatis`**, sistem langsung menghitung jalur dan mengulang otomatis (debounce 500 ms) tiap kali Pangkalan, koordinat LKP, profil, atau titik alih moda berubah.
- **Auto-Apply & Perlindungan Konsistensi Saat Submit:**
  - Ketika hasil `/api/gis/auto-route` tiba: jika operator memicunya lewat perubahan Pangkalan atau tombol *"Hitung Jarak & Radial"*, nilai otomatis diterapkan ke `#jarak_angka`, `#radial_angka`, `#eta_lokasi`, `#eta_tiba`. Jika dipicu dari geser pin LKP atau ganti mode ke `Jalur Otomatis`, nilai langsung tampil di ringkasan peta (dan otomatis disinkronkan ke `#jarak_angka` jika operator belum mengetik angka jarak secara manual di field form, sehingga tidak pernah terjadi ketidaksinkronan antara `Operasi.jarak` dan `GisRoute` saat submit; namun jika operator secara sadar mengetik manual di `#jarak_angka`, ketikan manualnya tidak ditimpa tanpa menekan *"Terapkan ke Form"*).
  - Jika pengguna menekan tombol Simpan saat request `/api/gis/auto-route` masih berjalan (*in-flight*), handler submit menunggu maksimal 3 detik sampai respons rute selesai (atau fallback aman) sebelum menulis `#route_geometry`, `#route_meta_json`, dan `#manual_route_json`.
- Hidden input baru di `views/operasi/form.php`:
  - `name="route_geometry"` (`id="route_geometry"`) — terisi string encoded polyline saat mode `auto`, kosong saat `direct` atau `manual`.
  - `name="route_meta_json"` (`id="route_meta_json"`) — terisi JSON metadata saat mode `auto`, kosong saat `direct` atau `manual`.
  - `name="manual_route_json"` (`id="manual_route_json"`) — saat mode `auto`, hanya berisi **2–3 titik jangkar** (Origin, opsional Transition, LKP), sehingga `GisModel::syncOperasiRoute()` tetap hanya menulis 2–3 baris ke `GisRoutePoint`!
- Visualisasi peta Leaflet di Laporan Awal (inline & modal):
  - Segmen **Darat**: garis solid oranye (`#ea580c`, weight 4).
  - Segmen **Laut**: garis putus-putus biru laut (`#0284c7`, weight 3.5, `dashArray: '8, 6'`).
  - **Titik Alih Moda** (hybrid): pin ringkas berwarna teal/biru dengan label tooltip nama dermaga/pesisir.
  - Loading indicator ringan di pojok peta saat memanggil `/api/gis/auto-route`; pembatalan request lama via `AbortController` jika operator cepat menggeser LKP atau mengganti pangkalan.
- Mode Edit Laporan Awal (`existingRoute`):
  - Jika operasi sebelumnya disimpan dengan `route_geometry`, form otomatis mengaktifkan mode `Jalur Otomatis`, memulihkan polyline, gaya segmen darat/laut, serta jarak/radial/ETA tanpa perlu memanggil API eksternal lagi sampai pengguna mengubah LKP atau pangkalan.

---

## 6. Keputusan Desain yang Ditetapkan Perancang (Untuk Diperiksa Pengguna)

Beberapa detail teknis yang tidak disebut secara eksplisit dalam permintaan kami tetapkan sebagai usulan standar (mudah disesuaikan bila Anda menghendaki lain):

1. **Presisi tampilan jarak seragam 2 angka desimal (`8.71 KM` / `4.70 NM`)** di Form Laporan Awal, Kartu Rute GIS, dan Form Edit Rute GIS (mengubah tampilan Laporan Awal dari 1 desimal menjadi 2 desimal agar 100% cocok dengan tampilan GIS).
2. **Mode bawaan saat membuat Laporan Awal baru tetap `Garis Lurus`** (operator memilih `Jalur Otomatis` saat ingin menghitung rute jalan/laut); saat hasil `Jalur Otomatis` selesai, jarak/radial/ETA otomatis disinkronkan jika operator belum mengetik manual angka jarak di form.
3. **Kecepatan terpisah untuk ETA Hybrid** (`Kecepatan Darat` default `50 km/jam` + `Kecepatan Laut` memakai input kecepatan alut yang sudah ada default `25 Knot`) hanya tampil di Laporan Awal saat rute terdeteksi **Hybrid**. Di halaman GIS/Detail Operasi/RENOPS/KML, ETA tetap dihitung dari kedua kecepatan tersimpan di `route_meta` tanpa menambah input kecepatan kedua di halaman GIS.
4. **Warna & pembedaan segmen Darat/Laut di GIS:** bawaan memakai Darat solid `#ea580c` dan Laut putus-putus `#0284c7`; jika operator mengganti `Warna Garis` di GIS, warna baru diterapkan ke seluruh rute sambil mempertahankan pembedaan **solid (Darat) vs putus-putus (Laut)**. KML/KMZ tetap mengekspor 1 `<LineString>` penuh agar kompatibel penuh dengan impor ulang KML.
5. **LKP di daratan pulau terpisah (`Darat → Laut → Darat`):** segmen darat pulau tujuan memakai konektor lurus langsung dari pesisir pulau ke LKP (tanpa panggilan OSRM kedua agar respons tetap cepat ≤ 4 detik dan `GisRoutePoint` tetap maksimal 3 baris).
6. **Override profil di kondisi ekstrem:** memilih `Khusus Laut` dari pangkalan daratan (mis. Kantor SAR Kendari) otomatis beralih ke Hybrid via Dermaga/pesisir terdekat dengan notifikasi; memilih `Khusus Darat` ke LKP tengah laut diarahkan ke jalan pesisir terdekat + peringatan jelas.
7. **Titik belokan manual di Edit GIS tetap dapat digeser** melalui titik bulat kecil (14px) tanpa label koordinat apapun; hanya Titik Awal (`A`) dan Titik Akhir (`B`) yang menampilkan koordinat DMS.
8. **Menyunting titik pada rute otomatis di halaman GIS** otomatis melepas `route_geometry` dan mengonversinya ke rute manual biasa (dengan notifikasi), sedangkan menyunting nama/warna/ketebalan/kecepatan tetap menjaga garis otomatis utuh.

---

## 7. Yang Diserahkan ke Implementer (Left to the Builder)

- Detail implementasi struktur internal heap / priority queue A* di `SeaRouterService.php` (asalkan memenuhi target waktu < 100 ms dan lolos uji konektivitas Sultra).
- Penentuan exact styling kelas Tailwind / dark mode pada kontrol baru di `views/operasi/form.php` (mengikuti design token `.control-sm`, `.btn-tactile`, `.ops-subpanel` yang sudah ada serta panduan `modern-web-guidance`).
- Penyusunan test suite baru (PHP unit/integration untuk `GeoHelper`, `SeaRouterService`, `AutoRouteService`, `GisModel::syncOperasiRoute` & compact row count; Node.js test untuk `Geodesy.calculateRouteMetrics`, `encodePolyline`/`decodePolyline`, konsistensi 3 tampilan, radial Start→End, dan pembersihan tooltip edit GIS).
