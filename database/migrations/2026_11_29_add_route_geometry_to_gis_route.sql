-- ==============================================================================
-- QR-SAR Database Migration: Tambah Kolom route_geometry & route_meta pada GisRoute
-- Menyimpan jalur otomatis (darat/laut/hybrid) secara ringkas dalam format
-- Google Encoded Polyline tanpa membebani tabel GisRoutePoint dengan baris belokan.
-- ==============================================================================

ALTER TABLE `GisRoute`
  ADD COLUMN `route_geometry` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
  ADD COLUMN `route_meta` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;
