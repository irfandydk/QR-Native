# Rincian Jarak & ETA Hybrid, Mode Darat Khusus KM, dan Laporan WhatsApp Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menampilkan rincian jarak & ETA per moda (Darat KM/km-jam + Laut NM/Knot = Total sesuai satuan form & Total ETA) pada Form Laporan Awal dan Laporan WhatsApp, menghilangkan satuan NM khusus untuk rute Darat saja, tanpa menampilkan angka kecepatan pada Laporan WhatsApp, serta mengatur kecepatan default ke 20 Knot (Laut) dan 50 Km/jam (Darat).

**Architecture:** Menggunakan SSOT `calculateHybridBreakdown()` & `formatDurationIndo()` yang identik di PHP (`helpers/GeoHelper.php`) dan JS (`assets/js/gis/geodesy.js`). Rincian segmen & ETA disimpan di `route_meta` (`route_meta_json` / `GisRoute.route_meta`, nol migrasi DB) sambil menjaga kolom `Operasi.jarak` & `Operasi.eta_lokasi` tetap ringkas untuk Edit Mode dan Telegram BRA. `OperasiModel::prepareLaporanAwal()` melampirkan `route_meta` ke `WhatsAppTemplateService` sehingga Pratinjau WA dan WA tersimpan identik 100%.

**Tech Stack:** PHP 8.2+/8.5, Vanilla JavaScript ES6+, Tailwind CSS, Node.js `node:test`, PHP CLI test suite.

**Spec:** [docs/superpowers/specs/2026-11-29-rincian-hybrid-jarak-eta-wa-design.md](../specs/2026-11-29-rincian-hybrid-jarak-eta-wa-design.md)

## Global Constraints
- Default kecepatan Laporan Awal: **Laut = 20 Knot**, **Darat = 50 Km/jam**.
- Konversi geodesi eksak IHO: `1 NM = 1.852 km`, pembulatan tampilan 2 desimal (`0.01`).
- Konsistensi aritmetika ETA Hybrid: `totalEtaMins = landEtaMins + seaEtaMins` (masing-masing `max(1, round(...))` jika jarak segmen > 0).
- Khusus rute Darat saja (`auto_land`): tampilkan **KM saja** tanpa teks `NM` di Form Laporan Awal maupun Laporan WhatsApp.
- Laporan WhatsApp **tidak** mencantumkan kecepatan (`km/jam` / `Knot`).
- Kolom `Operasi.jarak` tetap ringkas (`57.78 KM` atau `31.20 NM`) agar Edit Mode (`views/operasi/form.php:131`) & BRA (`bra_templates.js:242`) tidak rusak.
- Zero migrasi DB; jalankan `graphify update .` setelah modifikasi kode.

## Review Focus
1. **Aritmetika ETA tanpa selisih 1 menit:** `28.6 mnt` (29 mnt) + `30.7 mnt` (31 mnt) harus menghasilkan Total `1 Jam` (60 mnt), bukan `59 Menit`.
2. **Swap satuan form `KM` ↔ `NM` pada Hybrid:** Baris Total di Form dan WA wajib otomatis berbalik antara `Total XX.XX KM (YY.YY NM)` dan `Total YY.YY NM (XX.XX KM)` mengikuti `#jarak_unit` / `$ops['jarak']`.
3. **Edit Mode & `OperasiModel::update()` tanpa `route_meta_json`:** Fallback membaca `GisModel::getRoutes($id, false)[0]['route_meta']` agar naskah WA Hybrid tidak kehilangan rincian saat update parsial.
4. **Rute `auto_land` bebas `NM`:** Baik ketika `#jarak_unit` awalnya `NM` (default form) lalu rute `auto_land` diterapkan, maupun pada `WhatsAppTemplateService::formatJarakTempuh()`.
5. **Tidak merusak regresi eksisting:** `test_wa_jarak_korban.php`, `test_lkp_routing.php`, `bra_templates.test.js`, dan proteksi manual edit `#jarak_angka` tetap 100% lolos.

---

### Task 1: SSOT Hybrid Breakdown & Duration Helpers (PHP & JS)

**Files:**
- Modify: `helpers/GeoHelper.php`
- Modify: `assets/js/gis/geodesy.js`
- Test: `tests/test_geodesy_ssot.php`, `tests/js/geodesy_ssot.test.js`

**Interfaces:**
- Produces PHP:
  - `GeoHelper::formatDurationIndo(int $totalMinutes): string`
  - `GeoHelper::calculateHybridBreakdown(array $routeMeta, ?float $totalKmRaw = null, float $fallbackSeaKnots = 20.0, float $fallbackLandKmh = 50.0): ?array`
- Produces JS:
  - `QrSarGis.Geodesy.formatDurationIndo(totalMinutes): string`
  - `QrSarGis.Geodesy.calculateHybridBreakdown(routeMeta, totalKmRaw = null, fallbackSeaKnots = 20, fallbackLandKmh = 50): object|null`

- [ ] **Step 1:** Tulis failing test di `tests/test_geodesy_ssot.php` dan `tests/js/geodesy_ssot.test.js` (contoh user `30 km @ 30 km/j + 15 NM @ 15 kt`, anti-selisih 1 menit, parity PHP-JS).
- [ ] **Step 2:** Jalankan test dan pastikan FAIL (RED).
- [ ] **Step 3:** Implementasi di `helpers/GeoHelper.php` dan `assets/js/gis/geodesy.js`.
- [ ] **Step 4:** Jalankan test dan pastikan PASS (GREEN).

---

### Task 2: Format Laporan WhatsApp & `OperasiModel::prepareLaporanAwal`

**Files:**
- Modify: `models/OperasiModel.php`
- Modify: `services/WhatsAppTemplateService.php`
- Test: `tests/test_wa_jarak_korban.php`

**Interfaces:**
- Consumes: `GeoHelper::calculateHybridBreakdown`, `GeoHelper::formatDurationIndo`
- Produces:
  - `WhatsAppTemplateService::formatJarakTempuh(array $ops): string` (Hybrid KM/NM + `auto_land` KM-only + backward compatible)
  - `WhatsAppTemplateService::formatEtaTempuh(array $ops): string` (Hybrid tanpa kecepatan + manual override safe)

- [ ] **Step 1:** Tulis failing test di `tests/test_wa_jarak_korban.php` (Hybrid KM, Hybrid NM, bebas kecepatan di WA, `auto_land` KM-only tanpa NM, fallback edit tanpa `route_meta_json`, E2E `OperasiModel::create`).
- [ ] **Step 2:** Jalankan test dan pastikan FAIL (RED).
- [ ] **Step 3:** Implementasi di `models/OperasiModel.php` dan `services/WhatsAppTemplateService.php`.
- [ ] **Step 4:** Jalankan `tests/test_wa_jarak_korban.php` dan pastikan PASS (GREEN).

---

### Task 3: UI Laporan Awal, Mode Darat Khusus KM & Default 20 Knot / 50 Km/jam

**Files:**
- Modify: `views/operasi/form.php`
- Modify: `assets/js/pages/operasi_form.js`
- Test: `tests/js/operasi_form_auto_route_races.test.js`, `tests/test_laporan_awal_auto_route_ui.php`

**Interfaces:**
- Consumes: `QrSarGis.Geodesy.calculateHybridBreakdown`, `QrSarGis.Geodesy.formatDurationIndo`
- Produces:
  - Blok `#hybrid-metrics-breakdown` & `#map-modal-hybrid-breakdown`, label dinamis `#label_vessel_speed`
  - Default kecepatan `20` Knot (Laut) & `50` Km/jam (Darat)
  - Mode `auto_land` khusus KM tanpa NM & update reaktif kecepatan/satuan ke `#eta_lokasi`, `#eta_tiba`, `#route_meta_json`, dan pratinjau WA.

- [ ] **Step 1:** Tulis failing test di `tests/js/operasi_form_auto_route_races.test.js` dan `tests/test_laporan_awal_auto_route_ui.php`.
- [ ] **Step 2:** Jalankan test dan pastikan FAIL (RED).
- [ ] **Step 3:** Implementasi di `views/operasi/form.php` dan `assets/js/pages/operasi_form.js`.
- [ ] **Step 4:** Rebuild CSS jika diperlukan, jalankan seluruh suite (`run_all.php`, JS tests, security hardening), jalankan `graphify update .`, dan commit.
