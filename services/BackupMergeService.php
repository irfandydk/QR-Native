<?php
/**
 * BackupMergeService - Mesin Analisis Konflik (Dry-Run) & Non-Destructive Merge Restore
 * Mendukung deteksi otomatis data baru, duplikat identik, konflik, serta resolusi granular
 * (`keep_existing`, `keep_both`, `overwrite`) dengan remapping relasi FK/ID/token/GIS & self-healing file media.
 */

class BackupMergeService {
    private const RESOLUTION_KEEP_EXISTING = 'keep_existing';
    private const RESOLUTION_KEEP_BOTH = 'keep_both';
    private const RESOLUTION_OVERWRITE = 'overwrite';

    /**
     * Menganalisis paket backup terhadap database & filesystem lokal tanpa memodifikasi apa pun (Dry-Run).
     */
    public static function analyzeArchive(array $payload): array {
        $db = getDB();
        $tables = $payload['tables'] ?? [];
        $manifest = $payload['manifest'] ?? [];
        $mediaEntries = $payload['media_entries'] ?? [];
        $rejectedEntries = $payload['rejected_entries'] ?? [];

        $localTables = self::loadLocalTables($db);
        $bundles = self::buildArchiveBundles($tables);
        $localBundles = self::buildLocalLookup($localTables);

        $warnings = [];
        $remoteFp = (string)($manifest['app_key_fingerprint'] ?? '');
        $localFp = BackupArchiveService::getAppKeyFingerprint();
        $appKeyMatch = ($remoteFp === '' || $localFp === '' || hash_equals($localFp, $remoteFp));
        if (!$appKeyMatch) {
            $warnings[] = "Fingerprint APP_KEY berbeda antara arsip ({$remoteFp}) dan server ini ({$localFp}). Konfigurasi terenkripsi (mis. API key AI) mungkin perlu disimpan ulang.";
        }
        if (!empty($rejectedEntries)) {
            $warnings[] = count($rejectedEntries) . ' entri media pada arsip dilewati karena gagal lolos validasi keamanan.';
        }
        if (($manifest['profile'] ?? '') === 'lite') {
            $excludedCount = (int)($manifest['excluded_videos']['count'] ?? 0);
            if ($excludedCount > 0) {
                $warnings[] = "Arsip ini memakai profil LITE ({$excludedCount} video dokumentasi operasi dikecualikan agar ukuran ringkas).";
            }
        }

        $items = [];

        // 1. AppSettings (singleton)
        foreach ($tables['AppSettings'] ?? [] as $row) {
            $id = (int)($row['id'] ?? 1);
            $localRow = $localBundles['AppSettings'][$id] ?? null;
            $key = 'app_settings:' . $id;
            $items[] = self::compareSimpleEntity(
                $key,
                'app_settings',
                'Pengaturan Satker & Aplikasi',
                (string)($row['satker_nama'] ?? 'Pengaturan Satker'),
                'Identitas pangkalan, logo, tema, dan preferensi aplikasi',
                $row,
                $localRow,
                ['id', 'reset_token', 'reset_token_expiry'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        // 2. Users (unik per username)
        foreach ($tables['Users'] ?? [] as $row) {
            $unameLower = strtolower(trim((string)($row['username'] ?? '')));
            $srcId = (string)($row['id'] ?? '');
            $localRow = ($unameLower !== '' ? ($localBundles['UsersByUsername'][$unameLower] ?? null) : null)
                ?? ($srcId !== '' ? ($localBundles['UsersById'][$srcId] ?? null) : null);
            $key = 'users:' . ($unameLower !== '' ? $unameLower : $srcId);
            $items[] = self::compareSimpleEntity(
                $key,
                'users',
                'Akun Pengguna',
                (string)($row['nama'] ?? $row['username'] ?? 'Pengguna'),
                'Username: ' . (string)($row['username'] ?? '-') . ' • Role: ' . (string)($row['role'] ?? '-'),
                $row,
                $localRow,
                ['id', 'last_login_at', 'created_at', 'updated_at'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        // 3. Master Data (Pejabat, MasterAlut, MasterTim, SarUnit, GisCustomIcon)
        foreach ($tables['Pejabat'] ?? [] as $row) {
            $srcId = (string)($row['id'] ?? '');
            $nip = trim((string)($row['nip'] ?? ''));
            $natKey = strtolower(trim((string)($row['nama'] ?? '')) . '|' . trim((string)($row['jabatan'] ?? '')));
            $localRow = ($nip !== '' ? ($localBundles['PejabatByNip'][$nip] ?? null) : null)
                ?? ($localBundles['PejabatByNat'][$natKey] ?? null)
                ?? ($srcId !== '' ? ($localBundles['PejabatById'][$srcId] ?? null) : null);
            $items[] = self::compareSimpleEntity(
                'pejabat:' . $srcId,
                'pejabat',
                'Pejabat SMC',
                (string)($row['nama'] ?? 'Pejabat'),
                trim((string)(($row['pangkat'] ?? '') . ' • ' . ($row['jabatan'] ?? '')), ' •'),
                $row,
                $localRow,
                ['id'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($tables['MasterAlut'] ?? [] as $row) {
            $srcId = (string)($row['id_alut'] ?? '');
            $natKey = strtolower(trim((string)($row['nama_alut'] ?? '')) . '|' . trim((string)($row['kategori'] ?? '')));
            $localRow = ($localBundles['MasterAlutByNat'][$natKey] ?? null)
                ?? ($srcId !== '' ? ($localBundles['MasterAlutById'][$srcId] ?? null) : null);
            $items[] = self::compareSimpleEntity(
                'master_alut:' . $srcId,
                'master_alut',
                'Master ALUT & Palsar',
                (string)($row['nama_alut'] ?? 'ALUT'),
                (string)(($row['kategori'] ?? '-') . ' • Satuan: ' . ($row['satuan'] ?? '-')),
                $row,
                $localRow,
                ['id_alut'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($tables['MasterTim'] ?? [] as $row) {
            $srcId = (string)($row['id_tim'] ?? '');
            $natKey = strtolower(trim((string)($row['nama_tim'] ?? '')));
            $localRow = ($localBundles['MasterTimByNat'][$natKey] ?? null)
                ?? ($srcId !== '' ? ($localBundles['MasterTimById'][$srcId] ?? null) : null);
            $items[] = self::compareSimpleEntity(
                'master_tim:' . $srcId,
                'master_tim',
                'Master Tim / Personil',
                (string)($row['nama_tim'] ?? 'Tim'),
                'Master Tim Siaga SAR',
                $row,
                $localRow,
                ['id_tim'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($tables['SarUnit'] ?? [] as $row) {
            $srcId = (string)($row['id_unit'] ?? '');
            $natKey = strtolower(trim((string)($row['nama_unit'] ?? '')) . '|' . trim((string)($row['jenis_unit'] ?? '')));
            $localRow = ($localBundles['SarUnitByNat'][$natKey] ?? null)
                ?? ($srcId !== '' ? ($localBundles['SarUnitById'][$srcId] ?? null) : null);
            $items[] = self::compareSimpleEntity(
                'sar_unit:' . $srcId,
                'sar_unit',
                'Posko / Unit SAR',
                (string)($row['nama_unit'] ?? 'Unit SAR'),
                (string)(($row['jenis_unit'] ?? '-') . ' • ' . ($row['wilayah'] ?? '-')),
                $row,
                $localRow,
                ['id_unit'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($tables['GisCustomIcon'] ?? [] as $row) {
            $srcId = (string)($row['id'] ?? '');
            $urlKey = strtolower((string)($row['url'] ?? ''));
            $localRow = ($urlKey !== '' ? ($localBundles['GisCustomIconByUrl'][$urlKey] ?? null) : null)
                ?? ($srcId !== '' ? ($localBundles['GisCustomIconById'][$srcId] ?? null) : null);
            $items[] = self::compareSimpleEntity(
                'gis_custom_icon:' . $srcId,
                'gis_custom_icon',
                'Ikon Kustom GIS',
                (string)($row['name'] ?? 'Ikon Kustom'),
                (string)($row['url'] ?? ''),
                $row,
                $localRow,
                ['id', 'createdAt'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        // 4. Operasi SAR Bundles (termasuk anak relasional + GIS operasi terkait)
        foreach ($bundles['operasi'] as $srcOpId => $bundle) {
            $opRow = $bundle['root'];
            $natKey = self::makeOperasiNaturalKey($opRow);
            $localBundle = $localBundles['OperasiByNat'][$natKey]
                ?? $localBundles['OperasiById'][$srcOpId]
                ?? null;

            $childSubtitle = sprintf(
                '%d Korban • %d Renops • %d Lap.Harian • %d Dokumentasi • %d GIS',
                count($bundle['Korban']),
                count($bundle['Renops']),
                count($bundle['LaporanHarian']),
                count($bundle['OperasiDokumentasi']),
                count($bundle['GisPoint']) + count($bundle['GisPolygon']) + count($bundle['GisRoute']) + count($bundle['GisSearchPattern'])
            );

            $status = 'new';
            $diffFields = [];
            $localSummary = null;
            if ($localBundle !== null) {
                $diffFields = self::diffOperasiBundle($bundle, $localBundle);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $lOp = $localBundle['root'];
                $localSummary = [
                    'id' => $lOp['id_operasi'] ?? '',
                    'nama' => $lOp['nama_operasi'] ?? '',
                    'status' => $lOp['status'] ?? '',
                    'waktu_kejadian' => $lOp['waktu_kejadian'] ?? '',
                    'detail' => sprintf(
                        '%d Korban, %d Renops, %d Dokumentasi',
                        count($localBundle['Korban']),
                        count($localBundle['Renops']),
                        count($localBundle['OperasiDokumentasi'])
                    ),
                ];
            }

            $missingLocalMedia = self::countMissingLocalMediaForRows($bundle['all_rows_by_table'], $mediaEntries);
            $items[] = [
                'key' => 'operasi:' . $srcOpId,
                'category' => 'operasi',
                'category_label' => 'Operasi SAR & Berkas Terkait',
                'title' => (string)($opRow['nama_operasi'] ?? "Operasi #{$srcOpId}"),
                'subtitle' => $childSubtitle,
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => $missingLocalMedia,
                'local_summary' => $localSummary,
                'backup_summary' => [
                    'id' => $srcOpId,
                    'nama' => $opRow['nama_operasi'] ?? '',
                    'status' => $opRow['status'] ?? '',
                    'waktu_kejadian' => $opRow['waktu_kejadian'] ?? '',
                    'detail' => $childSubtitle,
                ],
            ];
        }

        // 5. BRA SAR Bundles
        foreach ($bundles['bra_sar'] as $srcBraId => $bundle) {
            $braRow = $bundle['root'];
            $noBraKey = strtolower(trim((string)($braRow['no_bra'] ?? '')));
            $localBundle = ($noBraKey !== '' ? ($localBundles['BraSarByNoBra'][$noBraKey] ?? null) : null)
                ?? ($localBundles['BraSarById'][$srcBraId] ?? null);

            $status = 'new';
            $diffFields = [];
            $localSummary = null;
            if ($localBundle !== null) {
                $diffFields = self::diffBraBundle($bundle, $localBundle);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $lBra = $localBundle['root'];
                $localSummary = [
                    'id' => $lBra['id_bra'] ?? '',
                    'no_bra' => $lBra['no_bra'] ?? '',
                    'perihal' => $lBra['perihal'] ?? '',
                    'nama_operasi' => $lBra['nama_operasi'] ?? '',
                ];
            }

            $missingLocalMedia = self::countMissingLocalMediaForRows(['BraSar' => [$braRow]], $mediaEntries);
            $items[] = [
                'key' => 'bra_sar:' . $srcBraId,
                'category' => 'bra_sar',
                'category_label' => 'Berita SAR (BRA)',
                'title' => (string)(($braRow['no_bra'] ?? '') !== '' ? $braRow['no_bra'] : ($braRow['perihal'] ?? "BRA #{$srcBraId}")),
                'subtitle' => trim((string)(($braRow['nama_operasi'] ?? '') . ' • ' . ($braRow['perihal'] ?? '')), ' •'),
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => $missingLocalMedia,
                'local_summary' => $localSummary,
                'backup_summary' => [
                    'id' => $srcBraId,
                    'no_bra' => $braRow['no_bra'] ?? '',
                    'perihal' => $braRow['perihal'] ?? '',
                    'nama_operasi' => $braRow['nama_operasi'] ?? '',
                ],
            ];
        }

        // 5b. Siaga SAR Khusus Bundles (Periode + 6 tabel anak)
        foreach ($bundles['siaga_khusus'] as $srcPeriodeId => $bundle) {
            $pRow = $bundle['root'];
            $natKey = self::makeSiagaKhususNaturalKey($pRow);
            $localBundle = ($localBundles['SiagaKhususByNat'][$natKey] ?? null)
                ?? ($localBundles['SiagaKhususById'][$srcPeriodeId] ?? null);

            $status = 'new';
            $diffFields = [];
            $localSummary = null;
            if ($localBundle !== null) {
                $diffFields = self::diffSiagaKhususBundle($bundle, $localBundle);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $lRoot = $localBundle['root'];
                $localSummary = [
                    'id' => $lRoot['id_periode'] ?? '',
                    'nama_periode' => $lRoot['nama_periode'] ?? '',
                    'posko' => count($localBundle['SiagaKhususPosko']),
                    'laporan' => count($localBundle['SiagaKhususLaporan']),
                    'dokumen' => count($localBundle['SiagaKhususDokumen']),
                ];
            }

            $missingLocalMedia = self::countMissingLocalMediaForRows($bundle['all_rows_by_table'], $mediaEntries);
            $tglRange = trim((string)($pRow['tanggal_mulai'] ?? '') . ' s/d ' . (string)($pRow['tanggal_selesai'] ?? ''));
            $items[] = [
                'key' => 'siaga_khusus:' . $srcPeriodeId,
                'category' => 'siaga_khusus',
                'category_label' => 'Siaga SAR Khusus',
                'title' => (string)($pRow['nama_periode'] ?? "Periode Siaga #{$srcPeriodeId}"),
                'subtitle' => sprintf(
                    '%s • %d Posko • %d Laporan • %d Dokumen • %d Jadwal',
                    $tglRange,
                    count($bundle['SiagaKhususPosko']),
                    count($bundle['SiagaKhususLaporan']),
                    count($bundle['SiagaKhususDokumen']),
                    count($bundle['SiagaKhususJadwal'])
                ),
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => $missingLocalMedia,
                'local_summary' => $localSummary,
                'backup_summary' => [
                    'id' => $srcPeriodeId,
                    'nama_periode' => $pRow['nama_periode'] ?? '',
                    'posko' => count($bundle['SiagaKhususPosko']),
                    'laporan' => count($bundle['SiagaKhususLaporan']),
                    'dokumen' => count($bundle['SiagaKhususDokumen']),
                ],
            ];
        }

        // 6. Standalone GIS Entities (tanpa id_operasi atau operasi sumber tidak ada di bundle)
        foreach ($bundles['standalone_gis']['GisPoint'] as $ptRow) {
            $ptId = (string)($ptRow['id'] ?? '');
            $localRow = $localBundles['GisPointById'][$ptId] ?? null;
            $items[] = self::compareSimpleEntity(
                'gis_point:' . $ptId,
                'gis_point',
                'Titik GIS Mandiri',
                (string)($ptRow['label'] ?? $ptRow['pointType'] ?? $ptId),
                sprintf('%s (%.5f, %.5f)', (string)($ptRow['pointType'] ?? 'Point'), (float)($ptRow['lat'] ?? 0), (float)($ptRow['lng'] ?? 0)),
                $ptRow,
                $localRow,
                [],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($bundles['standalone_gis']['GisPolygon'] as $polyBundle) {
            $polyRow = $polyBundle['root'];
            $polyId = (string)($polyRow['id'] ?? '');
            $localPoly = $localBundles['GisPolygonById'][$polyId] ?? null;
            $diffFields = [];
            $status = 'new';
            $localSummary = null;
            if ($localPoly !== null) {
                $diffFields = self::diffEntityWithPoints($polyRow, $polyBundle['points'], $localPoly['root'], $localPoly['points']);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $localSummary = ['id' => $polyId, 'name' => $localPoly['root']['name'] ?? '', 'points' => count($localPoly['points'])];
            }
            $items[] = [
                'key' => 'gis_polygon:' . $polyId,
                'category' => 'gis_polygon',
                'category_label' => 'Area / Poligon GIS Mandiri',
                'title' => (string)($polyRow['name'] ?? $polyId),
                'subtitle' => sprintf('%s • %d Titik', (string)($polyRow['shapeType'] ?? 'Polygon'), count($polyBundle['points'])),
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => 0,
                'local_summary' => $localSummary,
                'backup_summary' => ['id' => $polyId, 'name' => $polyRow['name'] ?? '', 'points' => count($polyBundle['points'])],
            ];
        }

        foreach ($bundles['standalone_gis']['GisRoute'] as $routeBundle) {
            $rRow = $routeBundle['root'];
            $rId = (string)($rRow['id'] ?? '');
            $localRoute = $localBundles['GisRouteById'][$rId] ?? null;
            $diffFields = [];
            $status = 'new';
            $localSummary = null;
            if ($localRoute !== null) {
                $diffFields = self::diffEntityWithPoints($rRow, $routeBundle['points'], $localRoute['root'], $localRoute['points'], ['createdAt']);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $localSummary = ['id' => $rId, 'name' => $localRoute['root']['name'] ?? '', 'points' => count($localRoute['points'])];
            }
            $items[] = [
                'key' => 'gis_route:' . $rId,
                'category' => 'gis_route',
                'category_label' => 'Rute / Track GIS Mandiri',
                'title' => (string)($rRow['name'] ?? $rId),
                'subtitle' => sprintf('%d Waypoint', count($routeBundle['points'])),
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => 0,
                'local_summary' => $localSummary,
                'backup_summary' => ['id' => $rId, 'name' => $rRow['name'] ?? '', 'points' => count($routeBundle['points'])],
            ];
        }

        foreach ($bundles['standalone_gis']['GisSearchPattern'] as $patBundle) {
            $patRow = $patBundle['root'];
            $patId = (string)($patRow['id'] ?? '');
            $localPat = $localBundles['GisPatternById'][$patId] ?? null;
            $diffFields = [];
            $status = 'new';
            $localSummary = null;
            if ($localPat !== null) {
                $diffFields = self::diffEntityWithPoints($patRow, $patBundle['points'], $localPat['root'], $localPat['points'], ['createdAt']);
                $status = empty($diffFields) ? 'duplicate' : 'conflict';
                $localSummary = ['id' => $patId, 'name' => $localPat['root']['name'] ?? '', 'waypoints' => count($localPat['points'])];
            }
            $items[] = [
                'key' => 'gis_pattern:' . $patId,
                'category' => 'gis_pattern',
                'category_label' => 'Pola Pencarian GIS Mandiri',
                'title' => (string)($patRow['name'] ?? $patId),
                'subtitle' => sprintf('%s • %d Waypoint', (string)($patRow['patternType'] ?? '-'), count($patBundle['points'])),
                'status' => $status,
                'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : self::RESOLUTION_KEEP_EXISTING),
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => $diffFields,
                'missing_local_media_count' => 0,
                'local_summary' => $localSummary,
                'backup_summary' => ['id' => $patId, 'name' => $patRow['name'] ?? '', 'waypoints' => count($patBundle['points'])],
            ];
        }

        // 7. Orphan OperasiDokumentasi & DokumenPetaSnapshot
        foreach ($bundles['orphan_dokumentasi'] as $row) {
            $docId = (string)($row['id_dokumentasi'] ?? '');
            $localRow = $localBundles['DokById'][$docId] ?? null;
            $items[] = self::compareSimpleEntity(
                'dokumentasi_orphan:' . $docId,
                'dokumentasi_orphan',
                'Dokumentasi Non-Operasi',
                (string)($row['judul'] ?? "Dokumentasi #{$docId}"),
                (string)(($row['media_type'] ?? '-') . ' • ' . ($row['file_path'] ?? '-')),
                $row,
                $localRow,
                ['id_dokumentasi', 'created_at'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        foreach ($bundles['orphan_snapshots'] as $row) {
            $snapId = (string)($row['id_snapshot'] ?? '');
            $localRow = $localBundles['SnapshotById'][$snapId] ?? null;
            $items[] = self::compareSimpleEntity(
                'snapshot_orphan:' . $snapId,
                'snapshot_orphan',
                'Snapshot Peta Mandiri',
                (string)(($row['jenis_dokumen'] ?? 'Snapshot') . " #{$snapId}"),
                (string)($row['image_path'] ?? '-'),
                $row,
                $localRow,
                ['id_snapshot', 'created_at', 'updated_at'],
                [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                self::RESOLUTION_KEEP_EXISTING,
                $mediaEntries
            );
        }

        // 8. AuditLog non-destructive counts
        $auditStats = self::countAuditLogDiffs($tables['AuditLog'] ?? [], $localTables['AuditLog'] ?? []);

        // 9. Analisis Media Fisik dalam ZIP vs Disk Lokal
        $mediaStats = self::analyzeMediaEntries($mediaEntries, $bundles['referenced_media_paths']);

        // Hitung summary
        $counts = [
            'total_items' => count($items),
            'new_count' => 0,
            'duplicate_count' => 0,
            'conflict_count' => 0,
            'healing_media_count' => $mediaStats['missing_local_count'],
            'media_total_in_archive' => count($mediaEntries),
            'media_new_count' => $mediaStats['missing_local_count'],
            'media_duplicate_count' => $mediaStats['identical_count'],
            'media_conflict_count' => $mediaStats['different_local_count'],
            'audit_new_count' => $auditStats['new'],
            'audit_duplicate_count' => $auditStats['duplicate'],
        ];

        foreach ($items as $it) {
            if ($it['status'] === 'new') $counts['new_count']++;
            elseif ($it['status'] === 'duplicate') $counts['duplicate_count']++;
            elseif ($it['status'] === 'conflict') $counts['conflict_count']++;
        }

        // Orphan media conflict items (file di uploads/ yang berbeda hash dan tidak terikat ke entitas di atas)
        foreach ($mediaStats['orphan_conflicts'] as $mc) {
            $counts['total_items']++;
            $counts['conflict_count']++;
            $items[] = [
                'key' => 'media_orphan:' . $mc['path'],
                'category' => 'media_orphan',
                'category_label' => 'Berkas Media Fisik',
                'title' => basename($mc['path']),
                'subtitle' => $mc['path'] . ' (' . number_format($mc['backup_size'] / 1024, 1) . ' KB)',
                'status' => 'conflict',
                'default_action' => self::RESOLUTION_KEEP_EXISTING,
                'allowed_actions' => [self::RESOLUTION_KEEP_EXISTING, self::RESOLUTION_KEEP_BOTH, self::RESOLUTION_OVERWRITE],
                'diff_fields' => ['sha256_berbeda'],
                'missing_local_media_count' => 0,
                'local_summary' => ['path' => $mc['path'], 'size' => $mc['local_size'] . ' bytes'],
                'backup_summary' => ['path' => $mc['path'], 'size' => $mc['backup_size'] . ' bytes'],
            ];
        }

        return [
            'manifest' => [
                'format' => $manifest['format'] ?? 'unknown',
                'profile' => $manifest['profile'] ?? 'unknown',
                'created_at' => $manifest['created_at'] ?? null,
                'source_host' => $manifest['source_host'] ?? '',
                'db_version' => $manifest['db_version'] ?? '',
                'app_key_match' => $appKeyMatch,
                'source_type' => $payload['source_type'] ?? 'zip',
                'table_counts' => $manifest['table_counts'] ?? [],
            ],
            'summary' => $counts,
            'warnings' => $warnings,
            'items' => $items,
        ];
    }

    /**
     * Menjalankan Non-Destructive Merge Restore sesuai peta resolusi pengguna.
     * Data yang ada tidak pernah dihapus kecuali entitas konflik secara eksplisit dipilih `overwrite`.
     */
    public static function executeMergeRestore(array $payload, array $resolutions = [], array $options = []): array {
        $lockHandle = self::acquireRestoreLock();
        $db = getDB();
        if (class_exists('SiagaKhususModel')) {
            SiagaKhususModel::ensureSchemaUpdated(true);
        }
        $archivePath = $payload['archive_path'] ?? null;
        $mediaEntries = $payload['media_entries'] ?? [];

        // Safety snapshot pra-restore (wajib sebelum mengubah DB)
        $snapshotPath = BackupService::snapshotBeforeRestore('pre-merge-restore');

        $analysis = self::analyzeArchive($payload);
        $resolvedMap = [];
        foreach ($analysis['items'] as $item) {
            $key = $item['key'];
            $chosen = (string)($resolutions[$key] ?? '');
            if ($item['status'] === 'new') {
                $resolvedMap[$key] = ($chosen === self::RESOLUTION_KEEP_EXISTING) ? self::RESOLUTION_KEEP_EXISTING : 'insert';
            } elseif ($item['status'] === 'duplicate') {
                $resolvedMap[$key] = 'skip';
            } else {
                if (!in_array($chosen, $item['allowed_actions'], true)) {
                    $chosen = $item['default_action'];
                }
                $resolvedMap[$key] = $chosen;
            }
        }

        $tables = $payload['tables'] ?? [];
        $localTables = self::loadLocalTables($db);
        $localLookup = self::buildLocalLookup($localTables);
        $bundles = self::buildArchiveBundles($tables);

        $stats = [
            'inserted' => 0,
            'overwritten' => 0,
            'kept_both' => 0,
            'kept_existing' => 0,
            'skipped_duplicates' => 0,
            'media_extracted' => 0,
            'media_healed' => 0,
            'audit_inserted' => 0,
            'snapshot_file' => $snapshotPath ? basename($snapshotPath) : null,
            'warnings' => $analysis['warnings'] ?? [],
        ];

        // Track file mutations untuk rollback filesystem bila transaksi SQL gagal
        $mediaJournal = ['created' => [], 'backed_up' => []];

        // ID Remapping registries lintas tabel
        $alutIdMap = [];
        $timIdMap = [];
        $sarUnitIdMap = [];
        $operasiIdMap = [];
        $renopsIdMap = [];
        $laporanIdMap = [];
        $gisPointIdMap = [];
        $gisPolyIdMap = [];
        $mediaExtractQueue = [];

        $queueMediaForRow = static function (string $table, array &$row, bool $keepBothSuffix = false) use (&$mediaExtractQueue, $mediaEntries): void {
            if (empty($mediaEntries)) {
                return;
            }
            $refs = BackupArchiveService::extractUploadRefsFromRow($table, $row);
            if (empty($refs)) {
                return;
            }

            $rewriteMap = [];
            foreach ($refs as $relPath) {
                if (!isset($mediaEntries[$relPath])) {
                    continue;
                }
                $destPath = $relPath;
                if ($keepBothSuffix && self::localUploadExists($relPath)) {
                    $destPath = self::buildUniqueUploadPath($relPath);
                    $rewriteMap[$relPath] = $destPath;
                }
                $mediaExtractQueue[$destPath] = [
                    'src_rel' => $relPath,
                    'dest_rel' => $destPath,
                    'sha256' => (string)($mediaEntries[$relPath]['expected_sha256'] ?? ''),
                    'overwrite' => false,
                ];
            }

            if (!empty($rewriteMap)) {
                $row = self::rewriteRowMediaPaths($table, $row, $rewriteMap);
            }
        };

        $queueSelfHealMediaForRow = static function (string $table, array $row) use (&$mediaExtractQueue, $mediaEntries): void {
            if (empty($mediaEntries)) return;
            foreach (BackupArchiveService::extractUploadRefsFromRow($table, $row) as $relPath) {
                if (isset($mediaEntries[$relPath]) && !self::localUploadExists($relPath)) {
                    $mediaExtractQueue[$relPath] = [
                        'src_rel' => $relPath,
                        'dest_rel' => $relPath,
                        'sha256' => (string)($mediaEntries[$relPath]['expected_sha256'] ?? ''),
                        'overwrite' => false,
                        'is_healing' => true,
                    ];
                }
            }
        };

        $queueOverwriteMediaForRow = static function (string $table, array $row) use (&$mediaExtractQueue, $mediaEntries): void {
            if (empty($mediaEntries)) return;
            foreach (BackupArchiveService::extractUploadRefsFromRow($table, $row) as $relPath) {
                if (isset($mediaEntries[$relPath])) {
                    $mediaExtractQueue[$relPath] = [
                        'src_rel' => $relPath,
                        'dest_rel' => $relPath,
                        'sha256' => (string)($mediaEntries[$relPath]['expected_sha256'] ?? ''),
                        'overwrite' => true,
                    ];
                }
            }
        };

        try {
            $db->exec('SET FOREIGN_KEY_CHECKS=0');
            $db->beginTransaction();

            // 1. AppSettings
            foreach ($tables['AppSettings'] ?? [] as $row) {
                $id = (int)($row['id'] ?? 1);
                $key = 'app_settings:' . $id;
                $action = $resolvedMap[$key] ?? 'skip';
                if ($action === 'skip') {
                    $stats['skipped_duplicates']++;
                    $queueSelfHealMediaForRow('AppSettings', $row);
                } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                    $stats['kept_existing']++;
                    $queueSelfHealMediaForRow('AppSettings', $row);
                } elseif ($action === 'insert') {
                    $queueMediaForRow('AppSettings', $row, false);
                    self::insertRow($db, 'AppSettings', $row);
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE) {
                    $queueOverwriteMediaForRow('AppSettings', $row);
                    self::upsertRowByPk($db, 'AppSettings', 'id', $id, $row);
                    $stats['overwritten']++;
                }
            }

            // 2. Users
            foreach ($tables['Users'] ?? [] as $row) {
                $unameLower = strtolower(trim((string)($row['username'] ?? '')));
                $srcId = (string)($row['id'] ?? '');
                $key = 'users:' . ($unameLower !== '' ? $unameLower : $srcId);
                $action = $resolvedMap[$key] ?? 'skip';
                $localUser = ($unameLower !== '' ? ($localLookup['UsersByUsername'][$unameLower] ?? null) : null)
                    ?? ($srcId !== '' ? ($localLookup['UsersById'][$srcId] ?? null) : null);

                if ($action === 'skip') {
                    $stats['skipped_duplicates']++;
                    $queueSelfHealMediaForRow('Users', $row);
                } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                    $stats['kept_existing']++;
                    $queueSelfHealMediaForRow('Users', $row);
                } elseif ($action === 'insert') {
                    if ($srcId === '' || isset($localLookup['UsersById'][$srcId])) {
                        $row['id'] = 'usr_' . bin2hex(random_bytes(8));
                    }
                    $queueMediaForRow('Users', $row, false);
                    self::insertRow($db, 'Users', $row);
                    $localLookup['UsersById'][(string)$row['id']] = $row;
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localUser !== null) {
                    $targetId = (string)$localUser['id'];
                    $row['id'] = $targetId;
                    $queueOverwriteMediaForRow('Users', $row);
                    self::upsertRowByPk($db, 'Users', 'id', $targetId, $row);
                    $stats['overwritten']++;
                }
            }

            // 3. Pejabat
            foreach ($tables['Pejabat'] ?? [] as $row) {
                $srcId = (string)($row['id'] ?? '');
                $key = 'pejabat:' . $srcId;
                $action = $resolvedMap[$key] ?? 'skip';
                $nip = trim((string)($row['nip'] ?? ''));
                $natKey = strtolower(trim((string)($row['nama'] ?? '')) . '|' . trim((string)($row['jabatan'] ?? '')));
                $localRow = ($nip !== '' ? ($localLookup['PejabatByNip'][$nip] ?? null) : null)
                    ?? ($localLookup['PejabatByNat'][$natKey] ?? null)
                    ?? ($srcId !== '' ? ($localLookup['PejabatById'][$srcId] ?? null) : null);

                if ($action === 'skip') {
                    $stats['skipped_duplicates']++;
                } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                    $stats['kept_existing']++;
                } elseif ($action === 'insert') {
                    if ($srcId === '' || isset($localLookup['PejabatById'][$srcId]) || self::pkExists($db, 'Pejabat', 'id', $srcId)) {
                        $row['id'] = 'pej-' . time() . '-' . bin2hex(random_bytes(3));
                    }
                    self::insertRow($db, 'Pejabat', $row);
                    $localLookup['PejabatById'][(string)$row['id']] = $row;
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['is_default_smc'] = 0;
                    if ($localRow !== null && trim((string)($row['nama'] ?? '')) === trim((string)($localRow['nama'] ?? ''))) {
                        $row['nama'] = (string)$row['nama'] . ' (Backup)';
                    }
                    $row['id'] = 'pej-' . time() . '-' . bin2hex(random_bytes(3));
                    self::insertRow($db, 'Pejabat', $row);
                    $localLookup['PejabatById'][(string)$row['id']] = $row;
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $row['id'] = $localRow['id'];
                    self::upsertRowByPk($db, 'Pejabat', 'id', $localRow['id'], $row);
                    $stats['overwritten']++;
                }
            }

            // 4. MasterAlut
            foreach ($tables['MasterAlut'] ?? [] as $row) {
                $srcId = (string)($row['id_alut'] ?? '');
                $key = 'master_alut:' . $srcId;
                $action = $resolvedMap[$key] ?? 'skip';
                $natKey = strtolower(trim((string)($row['nama_alut'] ?? '')) . '|' . trim((string)($row['kategori'] ?? '')));
                $localRow = ($localLookup['MasterAlutByNat'][$natKey] ?? null)
                    ?? ($srcId !== '' ? ($localLookup['MasterAlutById'][$srcId] ?? null) : null);

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    if ($localRow !== null && $srcId !== '') {
                        $alutIdMap[(int)$srcId] = (int)$localRow['id_alut'];
                    }
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                } elseif ($action === 'insert') {
                    $dropPk = isset($localLookup['MasterAlutById'][$srcId]) ? 'id_alut' : null;
                    $newId = (int)self::insertRow($db, 'MasterAlut', $row, $dropPk);
                    if ($srcId !== '') $alutIdMap[(int)$srcId] = $newId > 0 ? $newId : (int)$srcId;
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['nama_alut'] = self::makeUniqueMasterName((string)($row['nama_alut'] ?? 'ALUT'), $localLookup['MasterAlutNames'] ?? []);
                    $newId = (int)self::insertRow($db, 'MasterAlut', $row, 'id_alut');
                    if ($srcId !== '' && $newId > 0) $alutIdMap[(int)$srcId] = $newId;
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $targetId = (int)$localRow['id_alut'];
                    $row['id_alut'] = $targetId;
                    self::upsertRowByPk($db, 'MasterAlut', 'id_alut', $targetId, $row);
                    if ($srcId !== '') $alutIdMap[(int)$srcId] = $targetId;
                    $stats['overwritten']++;
                }
            }

            // 5. MasterTim
            foreach ($tables['MasterTim'] ?? [] as $row) {
                $srcId = (string)($row['id_tim'] ?? '');
                $key = 'master_tim:' . $srcId;
                $action = $resolvedMap[$key] ?? 'skip';
                $natKey = strtolower(trim((string)($row['nama_tim'] ?? '')));
                $localRow = ($localLookup['MasterTimByNat'][$natKey] ?? null)
                    ?? ($srcId !== '' ? ($localLookup['MasterTimById'][$srcId] ?? null) : null);

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    if ($localRow !== null && $srcId !== '') {
                        $timIdMap[(int)$srcId] = (int)$localRow['id_tim'];
                    }
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                } elseif ($action === 'insert') {
                    $dropPk = isset($localLookup['MasterTimById'][$srcId]) ? 'id_tim' : null;
                    $newId = (int)self::insertRow($db, 'MasterTim', $row, $dropPk);
                    if ($srcId !== '') $timIdMap[(int)$srcId] = $newId > 0 ? $newId : (int)$srcId;
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['nama_tim'] = self::makeUniqueMasterName((string)($row['nama_tim'] ?? 'Tim'), $localLookup['MasterTimNames'] ?? []);
                    $newId = (int)self::insertRow($db, 'MasterTim', $row, 'id_tim');
                    if ($srcId !== '' && $newId > 0) $timIdMap[(int)$srcId] = $newId;
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $targetId = (int)$localRow['id_tim'];
                    $row['id_tim'] = $targetId;
                    self::upsertRowByPk($db, 'MasterTim', 'id_tim', $targetId, $row);
                    if ($srcId !== '') $timIdMap[(int)$srcId] = $targetId;
                    $stats['overwritten']++;
                }
            }

            // 6. SarUnit
            foreach ($tables['SarUnit'] ?? [] as $row) {
                $srcId = (string)($row['id_unit'] ?? '');
                $key = 'sar_unit:' . $srcId;
                $action = $resolvedMap[$key] ?? 'skip';
                $natKey = strtolower(trim((string)($row['nama_unit'] ?? '')) . '|' . trim((string)($row['jenis_unit'] ?? '')));
                $localRow = ($localLookup['SarUnitByNat'][$natKey] ?? null)
                    ?? ($srcId !== '' ? ($localLookup['SarUnitById'][$srcId] ?? null) : null);

                if ($action === 'skip') {
                    if ($localRow !== null && $srcId !== '') {
                        $sarUnitIdMap[(int)$srcId] = (int)$localRow['id_unit'];
                    }
                    $stats['skipped_duplicates']++;
                    $queueSelfHealMediaForRow('SarUnit', $row);
                } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                    if ($localRow !== null && $srcId !== '') {
                        $sarUnitIdMap[(int)$srcId] = (int)$localRow['id_unit'];
                    }
                    $stats['kept_existing']++;
                    $queueSelfHealMediaForRow('SarUnit', $row);
                } elseif ($action === 'insert') {
                    $dropPk = isset($localLookup['SarUnitById'][$srcId]) ? 'id_unit' : null;
                    $queueMediaForRow('SarUnit', $row, false);
                    $newUnitId = (int)self::insertRow($db, 'SarUnit', $row, $dropPk);
                    if ($srcId !== '') $sarUnitIdMap[(int)$srcId] = $newUnitId > 0 ? $newUnitId : (int)$srcId;
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['is_default'] = 0;
                    $row['nama_unit'] = (string)($row['nama_unit'] ?? 'Unit') . ' (Backup)';
                    $queueMediaForRow('SarUnit', $row, true);
                    $newUnitId = (int)self::insertRow($db, 'SarUnit', $row, 'id_unit');
                    if ($srcId !== '' && $newUnitId > 0) $sarUnitIdMap[(int)$srcId] = $newUnitId;
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $targetUnitId = (int)$localRow['id_unit'];
                    $row['id_unit'] = $targetUnitId;
                    $queueOverwriteMediaForRow('SarUnit', $row);
                    self::upsertRowByPk($db, 'SarUnit', 'id_unit', $targetUnitId, $row);
                    if ($srcId !== '') $sarUnitIdMap[(int)$srcId] = $targetUnitId;
                    $stats['overwritten']++;
                }
            }

            // 7. GisCustomIcon
            foreach ($tables['GisCustomIcon'] ?? [] as $row) {
                $srcId = (string)($row['id'] ?? '');
                $key = 'gis_custom_icon:' . $srcId;
                $action = $resolvedMap[$key] ?? 'skip';
                $urlKey = strtolower((string)($row['url'] ?? ''));
                $localRow = ($urlKey !== '' ? ($localLookup['GisCustomIconByUrl'][$urlKey] ?? null) : null)
                    ?? ($srcId !== '' ? ($localLookup['GisCustomIconById'][$srcId] ?? null) : null);

                if ($action === 'skip') {
                    $stats['skipped_duplicates']++;
                    $queueSelfHealMediaForRow('GisCustomIcon', $row);
                } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                    $stats['kept_existing']++;
                    $queueSelfHealMediaForRow('GisCustomIcon', $row);
                } elseif ($action === 'insert') {
                    if ($srcId === '' || isset($localLookup['GisCustomIconById'][$srcId])) {
                        $row['id'] = 'icon_' . bin2hex(random_bytes(5));
                    }
                    $queueMediaForRow('GisCustomIcon', $row, false);
                    self::insertRow($db, 'GisCustomIcon', $row);
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['id'] = 'icon_' . bin2hex(random_bytes(5));
                    $row['name'] = (string)($row['name'] ?? 'Ikon') . ' (Backup)';
                    $queueMediaForRow('GisCustomIcon', $row, true);
                    self::insertRow($db, 'GisCustomIcon', $row);
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $row['id'] = $localRow['id'];
                    $queueOverwriteMediaForRow('GisCustomIcon', $row);
                    self::upsertRowByPk($db, 'GisCustomIcon', 'id', $localRow['id'], $row);
                    $stats['overwritten']++;
                }
            }

            // 8. Operasi Bundles + seluruh relasi anak & GIS
            foreach ($bundles['operasi'] as $srcOpId => $bundle) {
                $key = 'operasi:' . $srcOpId;
                $action = $resolvedMap[$key] ?? 'skip';
                $natKey = self::makeOperasiNaturalKey($bundle['root']);
                $localBundle = $localLookup['OperasiByNat'][$natKey]
                    ?? $localLookup['OperasiById'][$srcOpId]
                    ?? null;

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    if ($localBundle !== null) {
                        $operasiIdMap[(int)$srcOpId] = (int)$localBundle['root']['id_operasi'];
                    }
                    foreach ($bundle['all_rows_by_table'] as $tbl => $rows) {
                        foreach ($rows as $r) {
                            $queueSelfHealMediaForRow($tbl, $r);
                        }
                    }
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                    continue;
                }

                $isKeepBoth = ($action === self::RESOLUTION_KEEP_BOTH);
                $isOverwrite = ($action === self::RESOLUTION_OVERWRITE && $localBundle !== null);
                $targetOpId = null;

                if ($isOverwrite) {
                    $targetOpId = (int)$localBundle['root']['id_operasi'];
                    self::deleteLocalOperasiBundle($db, $targetOpId);
                    $stats['overwritten']++;
                } elseif ($isKeepBoth) {
                    $stats['kept_both']++;
                } else {
                    $stats['inserted']++;
                }

                $newOpId = self::insertOperasiBundle(
                    $db,
                    $bundle,
                    $targetOpId,
                    $isKeepBoth,
                    $isOverwrite,
                    $alutIdMap,
                    $timIdMap,
                    $renopsIdMap,
                    $laporanIdMap,
                    $gisPointIdMap,
                    $gisPolyIdMap,
                    $queueMediaForRow,
                    $queueOverwriteMediaForRow,
                    $localLookup
                );

                $operasiIdMap[(int)$srcOpId] = $newOpId;
            }

            // 9. BraSar Bundles
            foreach ($bundles['bra_sar'] as $srcBraId => $bundle) {
                $key = 'bra_sar:' . $srcBraId;
                $action = $resolvedMap[$key] ?? 'skip';
                $braRow = $bundle['root'];
                $noBraKey = strtolower(trim((string)($braRow['no_bra'] ?? '')));
                $localBundle = ($noBraKey !== '' ? ($localLookup['BraSarByNoBra'][$noBraKey] ?? null) : null)
                    ?? ($localLookup['BraSarById'][$srcBraId] ?? null);

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    $queueSelfHealMediaForRow('BraSar', $braRow);
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                    continue;
                }

                $isKeepBoth = ($action === self::RESOLUTION_KEEP_BOTH);
                $isOverwrite = ($action === self::RESOLUTION_OVERWRITE && $localBundle !== null);
                $targetBraId = null;

                if ($isOverwrite) {
                    $targetBraId = (int)$localBundle['root']['id_bra'];
                    self::deleteLocalBraBundle($db, $targetBraId);
                    $stats['overwritten']++;
                } elseif ($isKeepBoth) {
                    $stats['kept_both']++;
                } else {
                    $stats['inserted']++;
                }

                self::insertBraBundle(
                    $db,
                    $bundle,
                    $targetBraId,
                    $isKeepBoth,
                    $isOverwrite,
                    $operasiIdMap,
                    $queueMediaForRow,
                    $queueOverwriteMediaForRow,
                    $localLookup
                );
            }

            // 9b. Siaga SAR Khusus Bundles (Periode + 6 tabel anak + self-healing media)
            foreach ($bundles['siaga_khusus'] as $srcPeriodeId => $bundle) {
                $pRow = $bundle['root'];
                $key = 'siaga_khusus:' . $srcPeriodeId;
                $action = $resolvedMap[$key] ?? 'skip';
                $natKey = self::makeSiagaKhususNaturalKey($pRow);
                $localBundle = ($localLookup['SiagaKhususByNat'][$natKey] ?? null)
                    ?? ($localLookup['SiagaKhususById'][$srcPeriodeId] ?? null);

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    foreach (['SiagaKhususLaporan', 'SiagaKhususDokumen'] as $mediaTbl) {
                        foreach ($bundle[$mediaTbl] ?? [] as $mRow) {
                            $queueSelfHealMediaForRow($mediaTbl, $mRow);
                        }
                    }
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                    continue;
                }

                $isKeepBoth = ($action === self::RESOLUTION_KEEP_BOTH);
                $isOverwrite = ($action === self::RESOLUTION_OVERWRITE && $localBundle !== null);
                $targetPeriodeId = null;

                if ($isOverwrite) {
                    $targetPeriodeId = (int)$localBundle['root']['id_periode'];
                    self::deleteLocalSiagaKhususBundle($db, $targetPeriodeId);
                    $stats['overwritten']++;
                } elseif ($isKeepBoth) {
                    $stats['kept_both']++;
                } else {
                    $stats['inserted']++;
                }

                self::insertSiagaKhususBundle(
                    $db,
                    $bundle,
                    $targetPeriodeId,
                    $isKeepBoth,
                    $isOverwrite,
                    $sarUnitIdMap,
                    $queueMediaForRow,
                    $queueOverwriteMediaForRow,
                    $localLookup
                );
            }

            // 10. Standalone GIS
            self::mergeStandaloneGis(
                $db,
                $bundles['standalone_gis'],
                $resolvedMap,
                $localLookup,
                $gisPointIdMap,
                $gisPolyIdMap,
                $stats,
                $queueMediaForRow,
                $queueSelfHealMediaForRow,
                $queueOverwriteMediaForRow
            );

            // 11. Orphan Dokumentasi & Snapshot
            foreach ($bundles['orphan_dokumentasi'] as $row) {
                $docId = (string)($row['id_dokumentasi'] ?? '');
                $key = 'dokumentasi_orphan:' . $docId;
                $action = $resolvedMap[$key] ?? 'skip';
                $localRow = $localLookup['DokById'][$docId] ?? null;

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    $queueSelfHealMediaForRow('OperasiDokumentasi', $row);
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                } elseif ($action === 'insert') {
                    $dropPk = isset($localLookup['DokById'][$docId]) ? 'id_dokumentasi' : null;
                    $queueMediaForRow('OperasiDokumentasi', $row, false);
                    self::insertRow($db, 'OperasiDokumentasi', $row, $dropPk);
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $row['judul'] = (string)($row['judul'] ?? 'Dokumentasi') . ' (Backup)';
                    $queueMediaForRow('OperasiDokumentasi', $row, true);
                    self::insertRow($db, 'OperasiDokumentasi', $row, 'id_dokumentasi');
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $row['id_dokumentasi'] = $localRow['id_dokumentasi'];
                    $queueOverwriteMediaForRow('OperasiDokumentasi', $row);
                    self::upsertRowByPk($db, 'OperasiDokumentasi', 'id_dokumentasi', $localRow['id_dokumentasi'], $row);
                    $stats['overwritten']++;
                }
            }

            foreach ($bundles['orphan_snapshots'] as $row) {
                $snapId = (string)($row['id_snapshot'] ?? '');
                $key = 'snapshot_orphan:' . $snapId;
                $action = $resolvedMap[$key] ?? 'skip';
                $localRow = $localLookup['SnapshotById'][$snapId] ?? null;

                if ($action === 'skip' || $action === self::RESOLUTION_KEEP_EXISTING) {
                    $queueSelfHealMediaForRow('DokumenPetaSnapshot', $row);
                    if ($action === 'skip') $stats['skipped_duplicates']++;
                    else $stats['kept_existing']++;
                } elseif ($action === 'insert') {
                    $dropPk = isset($localLookup['SnapshotById'][$snapId]) ? 'id_snapshot' : null;
                    $queueMediaForRow('DokumenPetaSnapshot', $row, false);
                    self::insertRow($db, 'DokumenPetaSnapshot', $row, $dropPk);
                    $stats['inserted']++;
                } elseif ($action === self::RESOLUTION_KEEP_BOTH) {
                    $queueMediaForRow('DokumenPetaSnapshot', $row, true);
                    self::insertRow($db, 'DokumenPetaSnapshot', $row, 'id_snapshot');
                    $stats['kept_both']++;
                } elseif ($action === self::RESOLUTION_OVERWRITE && $localRow !== null) {
                    $row['id_snapshot'] = $localRow['id_snapshot'];
                    $queueOverwriteMediaForRow('DokumenPetaSnapshot', $row);
                    self::upsertRowByPk($db, 'DokumenPetaSnapshot', 'id_snapshot', $localRow['id_snapshot'], $row);
                    $stats['overwritten']++;
                }
            }

            // 12. AuditLog (append non-destruktif tanpa duplikasi)
            $stats['audit_inserted'] = self::mergeAuditLogs($db, $tables['AuditLog'] ?? [], $localTables['AuditLog'] ?? []);

            // 13. Queue media fisik terisolasi / unreferenced / resolusi media_orphan
            foreach ($mediaEntries as $relPath => $meta) {
                $orphanKey = 'media_orphan:' . $relPath;
                if (isset($resolvedMap[$orphanKey])) {
                    $mAct = $resolvedMap[$orphanKey];
                    if ($mAct === self::RESOLUTION_KEEP_EXISTING) {
                        $stats['kept_existing']++;
                    } elseif ($mAct === self::RESOLUTION_OVERWRITE) {
                        $mediaExtractQueue[$relPath] = [
                            'src_rel' => $relPath,
                            'dest_rel' => $relPath,
                            'sha256' => (string)($meta['expected_sha256'] ?? ''),
                            'overwrite' => true,
                        ];
                        $stats['overwritten']++;
                    } elseif ($mAct === self::RESOLUTION_KEEP_BOTH) {
                        $newRel = self::buildUniqueUploadPath($relPath);
                        $mediaExtractQueue[$newRel] = [
                            'src_rel' => $relPath,
                            'dest_rel' => $newRel,
                            'sha256' => (string)($meta['expected_sha256'] ?? ''),
                            'overwrite' => false,
                        ];
                        $stats['kept_both']++;
                    }
                    continue;
                }

                // Self-heal berkas media apa pun dalam arsip yang hilang di disk lokal
                if (!isset($mediaExtractQueue[$relPath]) && !self::localUploadExists($relPath)) {
                    $mediaExtractQueue[$relPath] = [
                        'src_rel' => $relPath,
                        'dest_rel' => $relPath,
                        'sha256' => (string)($meta['expected_sha256'] ?? ''),
                        'overwrite' => false,
                        'is_healing' => true,
                    ];
                }
            }

            // Eksekusi ekstraksi media ke disk sebelum commit agar kegagalan ZIP ikut memicu rollback DB
            if (is_string($archivePath) && $archivePath !== '' && !empty($mediaExtractQueue)) {
                self::processMediaQueue($archivePath, $mediaExtractQueue, $mediaJournal, $stats);
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            self::rollbackMediaJournal($mediaJournal);
            throw $e;
        } finally {
            try {
                $db->exec('SET FOREIGN_KEY_CHECKS=1');
            } catch (Throwable) {
            }
            self::releaseRestoreLock($lockHandle);
        }

        self::runPostRestoreMaintenance($db, 'MERGE_RESTORE', $stats);
        return $stats;
    }

    /**
     * Mode Full Replace eksplisit (mengganti seluruh DB dari SQL + ekstrak semua file ZIP).
     */
    public static function executeFullReplace(array $payload): array {
        $lockHandle = self::acquireRestoreLock();
        $db = getDB();
        if (class_exists('SiagaKhususModel')) {
            SiagaKhususModel::ensureSchemaUpdated(true);
        }
        $archivePath = $payload['archive_path'] ?? null;
        $mediaEntries = $payload['media_entries'] ?? [];

        try {
            $sql = (string)($payload['sql'] ?? '');
            if (trim($sql) === '' && !empty($payload['tables'])) {
                throw new InvalidArgumentException('Berkas database.sql tidak ditemukan untuk mode Full Replace.');
            }

            // BackupService::restoreFromSQL tidak bisa memakai file lock yang sama jika terkunci, jadi lepaskan sementara jika perlu
            self::releaseRestoreLock($lockHandle);
            $lockHandle = null;

            BackupService::restoreFromSQL($sql);
            $stats = [
                'mode' => 'full_replace',
                'statements_executed' => BackupService::getLastExecutedStatementCount(),
                'media_extracted' => 0,
                'media_healed' => 0,
                'warnings' => [],
            ];

            if (is_string($archivePath) && $archivePath !== '' && !empty($mediaEntries)) {
                $queue = [];
                foreach ($mediaEntries as $relPath => $meta) {
                    $queue[$relPath] = [
                        'src_rel' => $relPath,
                        'dest_rel' => $relPath,
                        'sha256' => (string)($meta['expected_sha256'] ?? ''),
                        'overwrite' => true,
                    ];
                }
                $journal = ['created' => [], 'backed_up' => []];
                self::processMediaQueue($archivePath, $queue, $journal, $stats);
            }

            self::runPostRestoreMaintenance($db, 'FULL_REPLACE_RESTORE', $stats);
            return $stats;
        } finally {
            if ($lockHandle !== null) {
                self::releaseRestoreLock($lockHandle);
            }
        }
    }

    private static function runPostRestoreMaintenance(PDO $db, string $auditAction, array $stats): void {
        if (class_exists('SettingsModel')) {
            SettingsModel::clearCache();
        }
        if (function_exists('ensureSchemaUpdated')) {
            ensureSchemaUpdated(true);
        }
        if (class_exists('SiagaKhususModel')) {
            SiagaKhususModel::ensureSchemaUpdated(true);
        }
        if (class_exists('AlutKategori')) {
            AlutKategori::pulihkan($db);
        }
        if (class_exists('AuditHelper')) {
            AuditHelper::ensureTableExists(true);
            AuditHelper::log(
                $auditAction,
                'Pemulihan backup selesai: ' . json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'System',
                '0'
            );
        }
    }

    private static function loadLocalTables(PDO $db): array {
        $result = [];
        foreach (BackupService::MANAGED_TABLES as $t) {
            try {
                $cols = BackupService::getInsertableColumns($db, $t);
                if (empty($cols)) {
                    $result[$t] = [];
                    continue;
                }
                $colSql = implode(', ', array_map(static fn($c) => "`{$c}`", $cols));
                $rows = $db->query("SELECT {$colSql} FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC);
                $norm = [];
                foreach ($rows as $r) {
                    $norm[] = BackupArchiveService::normalizeRowForExport($t, $r);
                }
                $result[$t] = $norm;
            } catch (Throwable) {
                $result[$t] = [];
            }
        }
        return $result;
    }

    private static function buildArchiveBundles(array $tables): array {
        $operasiMap = [];
        $referencedMedia = [];

        foreach ($tables as $t => $rows) {
            foreach ($rows as $r) {
                foreach (BackupArchiveService::extractUploadRefsFromRow($t, $r) as $ref) {
                    $referencedMedia[$ref] = true;
                }
            }
        }

        foreach ($tables['Operasi'] ?? [] as $op) {
            $opId = (int)($op['id_operasi'] ?? 0);
            if ($opId <= 0) continue;
            $operasiMap[$opId] = [
                'root' => $op,
                'Korban' => [],
                'DetailUnsur' => [],
                'DetailAlut' => [],
                'DetailTimBerangkat' => [],
                'Renops' => [],
                'RenopsSRU' => [],
                'RenopsDokumen' => [],
                'RenopsFoto' => [],
                'OperasiDokumentasi' => [],
                'LaporanHarian' => [],
                'DokumenPetaSnapshot' => [],
                'DokumenToken' => [],
                'GisPoint' => [],
                'GisPolygon' => [],
                'GisPolygonPoint' => [],
                'GisRoute' => [],
                'GisRoutePoint' => [],
                'GisSearchPattern' => [],
                'GisSearchPatternWaypoint' => [],
                'all_rows_by_table' => ['Operasi' => [$op]],
            ];
        }

        $renopsToOp = [];
        foreach ($tables['Renops'] ?? [] as $r) {
            $opId = (int)($r['id_operasi'] ?? 0);
            $rId = (int)($r['id_renops'] ?? 0);
            if (isset($operasiMap[$opId])) {
                $operasiMap[$opId]['Renops'][] = $r;
                $operasiMap[$opId]['all_rows_by_table']['Renops'][] = $r;
                $renopsToOp[$rId] = $opId;
            }
        }

        foreach (['Korban', 'DetailUnsur', 'DetailAlut', 'DetailTimBerangkat', 'LaporanHarian'] as $childTbl) {
            foreach ($tables[$childTbl] ?? [] as $row) {
                $opId = (int)($row['id_operasi'] ?? 0);
                if (isset($operasiMap[$opId])) {
                    $operasiMap[$opId][$childTbl][] = $row;
                    $operasiMap[$opId]['all_rows_by_table'][$childTbl][] = $row;
                }
            }
        }

        foreach (['RenopsSRU', 'RenopsFoto', 'RenopsDokumen'] as $renChildTbl) {
            foreach ($tables[$renChildTbl] ?? [] as $row) {
                $rId = (int)($row['id_renops'] ?? 0);
                $opId = $renopsToOp[$rId] ?? (int)($row['id_operasi'] ?? 0);
                if (isset($operasiMap[$opId])) {
                    $operasiMap[$opId][$renChildTbl][] = $row;
                    $operasiMap[$opId]['all_rows_by_table'][$renChildTbl][] = $row;
                }
            }
        }

        $orphanDokumentasi = [];
        foreach ($tables['OperasiDokumentasi'] ?? [] as $row) {
            $opId = (int)($row['id_operasi'] ?? 0);
            if (isset($operasiMap[$opId])) {
                $operasiMap[$opId]['OperasiDokumentasi'][] = $row;
                $operasiMap[$opId]['all_rows_by_table']['OperasiDokumentasi'][] = $row;
            } else {
                $orphanDokumentasi[] = $row;
            }
        }

        $orphanSnapshots = [];
        foreach ($tables['DokumenPetaSnapshot'] ?? [] as $row) {
            $opId = (int)($row['id_operasi'] ?? 0);
            if (isset($operasiMap[$opId])) {
                $operasiMap[$opId]['DokumenPetaSnapshot'][] = $row;
                $operasiMap[$opId]['all_rows_by_table']['DokumenPetaSnapshot'][] = $row;
            } else {
                $orphanSnapshots[] = $row;
            }
        }

        // BRA SAR Bundles
        $braMap = [];
        foreach ($tables['BraSar'] ?? [] as $bra) {
            $braId = (int)($bra['id_bra'] ?? 0);
            if ($braId <= 0) continue;
            $braMap[$braId] = [
                'root' => $bra,
                'sections' => [],
                'tokens' => [],
            ];
        }
        foreach ($tables['BraSection'] ?? [] as $sec) {
            $braId = (int)($sec['id_bra'] ?? 0);
            if (isset($braMap[$braId])) {
                $braMap[$braId]['sections'][] = $sec;
            }
        }

        foreach ($tables['DokumenToken'] ?? [] as $tok) {
            $docType = strtolower((string)($tok['doc_type'] ?? ''));
            $refId = (int)($tok['ref_id'] ?? 0);
            $opId = (int)($tok['id_operasi'] ?? 0);
            if ($docType === 'bra' && isset($braMap[$refId])) {
                $braMap[$refId]['tokens'][] = $tok;
            } elseif (isset($operasiMap[$opId])) {
                $operasiMap[$opId]['DokumenToken'][] = $tok;
            }
        }

        // GIS Entities (Operasi-linked vs Standalone)
        $standalonePoints = [];
        foreach ($tables['GisPoint'] ?? [] as $pt) {
            $opId = (int)($pt['id_operasi'] ?? 0);
            if ($opId > 0 && isset($operasiMap[$opId])) {
                $operasiMap[$opId]['GisPoint'][] = $pt;
                $operasiMap[$opId]['all_rows_by_table']['GisPoint'][] = $pt;
            } else {
                $standalonePoints[] = $pt;
            }
        }

        $polyPointsMap = [];
        foreach ($tables['GisPolygonPoint'] ?? [] as $pp) {
            $polyPointsMap[(string)($pp['polygonId'] ?? '')][] = $pp;
        }
        $standalonePolys = [];
        foreach ($tables['GisPolygon'] ?? [] as $poly) {
            $polyId = (string)($poly['id'] ?? '');
            $opId = (int)($poly['id_operasi'] ?? 0);
            $pts = $polyPointsMap[$polyId] ?? [];
            if ($opId > 0 && isset($operasiMap[$opId])) {
                $operasiMap[$opId]['GisPolygon'][] = $poly;
                foreach ($pts as $pp) $operasiMap[$opId]['GisPolygonPoint'][] = $pp;
            } else {
                $standalonePolys[] = ['root' => $poly, 'points' => $pts];
            }
        }

        $routePointsMap = [];
        foreach ($tables['GisRoutePoint'] ?? [] as $rp) {
            $routePointsMap[(string)($rp['routeId'] ?? '')][] = $rp;
        }
        $standaloneRoutes = [];
        foreach ($tables['GisRoute'] ?? [] as $route) {
            $rId = (string)($route['id'] ?? '');
            $opId = (int)($route['id_operasi'] ?? 0);
            $pts = $routePointsMap[$rId] ?? [];
            if ($opId > 0 && isset($operasiMap[$opId])) {
                $operasiMap[$opId]['GisRoute'][] = $route;
                foreach ($pts as $rp) $operasiMap[$opId]['GisRoutePoint'][] = $rp;
            } else {
                $standaloneRoutes[] = ['root' => $route, 'points' => $pts];
            }
        }

        $patWaypointsMap = [];
        foreach ($tables['GisSearchPatternWaypoint'] ?? [] as $wp) {
            $patWaypointsMap[(string)($wp['searchPatternId'] ?? '')][] = $wp;
        }
        $standalonePatterns = [];
        foreach ($tables['GisSearchPattern'] ?? [] as $pat) {
            $pId = (string)($pat['id'] ?? '');
            $opId = (int)($pat['id_operasi'] ?? 0);
            $wps = $patWaypointsMap[$pId] ?? [];
            if ($opId > 0 && isset($operasiMap[$opId])) {
                $operasiMap[$opId]['GisSearchPattern'][] = $pat;
                foreach ($wps as $wp) $operasiMap[$opId]['GisSearchPatternWaypoint'][] = $wp;
            } else {
                $standalonePatterns[] = ['root' => $pat, 'points' => $wps];
            }
        }

        // Siaga SAR Khusus Bundles
        $siagaKhususMap = [];
        foreach ($tables['SiagaKhususPeriode'] ?? [] as $pRow) {
            $pId = (int)($pRow['id_periode'] ?? 0);
            if ($pId <= 0) continue;
            $siagaKhususMap[$pId] = [
                'root' => $pRow,
                'SiagaKhususPosko' => [],
                'SiagaKhususLaporan' => [],
                'SiagaKhususDokumen' => [],
                'SiagaKhususRegu' => [],
                'SiagaKhususJadwal' => [],
                'SiagaKhususKehadiran' => [],
                'all_rows_by_table' => ['SiagaKhususPeriode' => [$pRow]],
            ];
        }
        foreach (['SiagaKhususPosko', 'SiagaKhususLaporan', 'SiagaKhususDokumen', 'SiagaKhususRegu', 'SiagaKhususJadwal', 'SiagaKhususKehadiran'] as $skChildTbl) {
            foreach ($tables[$skChildTbl] ?? [] as $row) {
                $pId = (int)($row['id_periode'] ?? 0);
                if (isset($siagaKhususMap[$pId])) {
                    $siagaKhususMap[$pId][$skChildTbl][] = $row;
                    $siagaKhususMap[$pId]['all_rows_by_table'][$skChildTbl][] = $row;
                }
            }
        }

        return [
            'operasi' => $operasiMap,
            'bra_sar' => $braMap,
            'siaga_khusus' => $siagaKhususMap,
            'standalone_gis' => [
                'GisPoint' => $standalonePoints,
                'GisPolygon' => $standalonePolys,
                'GisRoute' => $standaloneRoutes,
                'GisSearchPattern' => $standalonePatterns,
            ],
            'orphan_dokumentasi' => $orphanDokumentasi,
            'orphan_snapshots' => $orphanSnapshots,
            'referenced_media_paths' => $referencedMedia,
        ];
    }

    private static function buildLocalLookup(array $localTables): array {
        $bundles = self::buildArchiveBundles($localTables);
        $lookup = [
            'AppSettings' => [],
            'UsersById' => [],
            'UsersByUsername' => [],
            'PejabatById' => [],
            'PejabatByNip' => [],
            'PejabatByNat' => [],
            'MasterAlutById' => [],
            'MasterAlutByNat' => [],
            'MasterAlutNames' => [],
            'MasterTimById' => [],
            'MasterTimByNat' => [],
            'MasterTimNames' => [],
            'SarUnitById' => [],
            'SarUnitByNat' => [],
            'GisCustomIconById' => [],
            'GisCustomIconByUrl' => [],
            'OperasiById' => $bundles['operasi'],
            'OperasiByNat' => [],
            'OperasiNames' => [],
            'BraSarById' => $bundles['bra_sar'],
            'BraSarByNoBra' => [],
            'BraNoBras' => [],
            'SiagaKhususById' => $bundles['siaga_khusus'],
            'SiagaKhususByNat' => [],
            'SiagaKhususNames' => [],
            'GisPointById' => [],
            'GisPolygonById' => [],
            'GisRouteById' => [],
            'GisPatternById' => [],
            'DokById' => [],
            'SnapshotById' => [],
        ];

        foreach ($localTables['AppSettings'] ?? [] as $r) $lookup['AppSettings'][(int)($r['id'] ?? 1)] = $r;
        foreach ($localTables['Users'] ?? [] as $r) {
            $lookup['UsersById'][(string)$r['id']] = $r;
            $u = strtolower(trim((string)($r['username'] ?? '')));
            if ($u !== '') $lookup['UsersByUsername'][$u] = $r;
        }
        foreach ($localTables['Pejabat'] ?? [] as $r) {
            $lookup['PejabatById'][(string)$r['id']] = $r;
            $nip = trim((string)($r['nip'] ?? ''));
            if ($nip !== '') $lookup['PejabatByNip'][$nip] = $r;
            $nat = strtolower(trim((string)($r['nama'] ?? '')) . '|' . trim((string)($r['jabatan'] ?? '')));
            $lookup['PejabatByNat'][$nat] = $r;
        }
        foreach ($localTables['MasterAlut'] ?? [] as $r) {
            $lookup['MasterAlutById'][(string)$r['id_alut']] = $r;
            $nat = strtolower(trim((string)($r['nama_alut'] ?? '')) . '|' . trim((string)($r['kategori'] ?? '')));
            $lookup['MasterAlutByNat'][$nat] = $r;
            $lookup['MasterAlutNames'][strtolower(trim((string)($r['nama_alut'] ?? '')))] = true;
        }
        foreach ($localTables['MasterTim'] ?? [] as $r) {
            $lookup['MasterTimById'][(string)$r['id_tim']] = $r;
            $nat = strtolower(trim((string)($r['nama_tim'] ?? '')));
            $lookup['MasterTimByNat'][$nat] = $r;
            $lookup['MasterTimNames'][$nat] = true;
        }
        foreach ($localTables['SarUnit'] ?? [] as $r) {
            $lookup['SarUnitById'][(string)$r['id_unit']] = $r;
            $nat = strtolower(trim((string)($r['nama_unit'] ?? '')) . '|' . trim((string)($r['jenis_unit'] ?? '')));
            $lookup['SarUnitByNat'][$nat] = $r;
        }
        foreach ($localTables['GisCustomIcon'] ?? [] as $r) {
            $lookup['GisCustomIconById'][(string)$r['id']] = $r;
            $lookup['GisCustomIconByUrl'][strtolower((string)($r['url'] ?? ''))] = $r;
        }
        foreach ($bundles['operasi'] as $b) {
            $nat = self::makeOperasiNaturalKey($b['root']);
            $lookup['OperasiByNat'][$nat] = $b;
            $lookup['OperasiNames'][strtolower(trim((string)($b['root']['nama_operasi'] ?? '')))] = true;
        }
        foreach ($bundles['bra_sar'] as $b) {
            $nb = strtolower(trim((string)($b['root']['no_bra'] ?? '')));
            if ($nb !== '') {
                $lookup['BraSarByNoBra'][$nb] = $b;
                $lookup['BraNoBras'][$nb] = true;
            }
        }
        foreach ($bundles['siaga_khusus'] as $b) {
            $nat = self::makeSiagaKhususNaturalKey($b['root']);
            $lookup['SiagaKhususByNat'][$nat] = $b;
            $lookup['SiagaKhususNames'][strtolower(trim((string)($b['root']['nama_periode'] ?? '')))] = true;
        }
        foreach ($localTables['GisPoint'] ?? [] as $r) $lookup['GisPointById'][(string)$r['id']] = $r;

        $polyPts = [];
        foreach ($localTables['GisPolygonPoint'] ?? [] as $pp) $polyPts[(string)($pp['polygonId'] ?? '')][] = $pp;
        foreach ($localTables['GisPolygon'] ?? [] as $p) $lookup['GisPolygonById'][(string)$p['id']] = ['root' => $p, 'points' => $polyPts[(string)$p['id']] ?? []];

        $rPts = [];
        foreach ($localTables['GisRoutePoint'] ?? [] as $rp) $rPts[(string)($rp['routeId'] ?? '')][] = $rp;
        foreach ($localTables['GisRoute'] ?? [] as $r) $lookup['GisRouteById'][(string)$r['id']] = ['root' => $r, 'points' => $rPts[(string)$r['id']] ?? []];

        $pWps = [];
        foreach ($localTables['GisSearchPatternWaypoint'] ?? [] as $wp) $pWps[(string)($wp['searchPatternId'] ?? '')][] = $wp;
        foreach ($localTables['GisSearchPattern'] ?? [] as $p) $lookup['GisPatternById'][(string)$p['id']] = ['root' => $p, 'points' => $pWps[(string)$p['id']] ?? []];

        foreach ($localTables['OperasiDokumentasi'] ?? [] as $d) $lookup['DokById'][(string)$d['id_dokumentasi']] = $d;
        foreach ($localTables['DokumenPetaSnapshot'] ?? [] as $s) $lookup['SnapshotById'][(string)$s['id_snapshot']] = $s;

        return $lookup;
    }

    private static function makeOperasiNaturalKey(array $opRow): string {
        $name = strtolower(trim((string)($opRow['nama_operasi'] ?? '')));
        $datePart = substr(trim((string)($opRow['waktu_kejadian'] ?? '')), 0, 10);
        return $name . '|' . $datePart;
    }

    private static function makeSiagaKhususNaturalKey(array $pRow): string {
        $name = strtolower(trim((string)($pRow['nama_periode'] ?? '')));
        $mulai = substr(trim((string)($pRow['tanggal_mulai'] ?? '')), 0, 10);
        $selesai = substr(trim((string)($pRow['tanggal_selesai'] ?? '')), 0, 10);
        return $name . '|' . $mulai . '|' . $selesai;
    }

    private static function compareSimpleEntity(
        string $key,
        string $category,
        string $categoryLabel,
        string $title,
        string $subtitle,
        array $backupRow,
        ?array $localRow,
        array $ignoredCols,
        array $allowedActions,
        string $conflictDefault,
        array $mediaEntries
    ): array {
        $status = 'new';
        $diffFields = [];
        $localSummary = null;
        if ($localRow !== null) {
            $diffFields = self::diffAssocRows($backupRow, $localRow, $ignoredCols);
            $status = empty($diffFields) ? 'duplicate' : 'conflict';
            $localSummary = self::pickDisplaySummary($localRow);
        }

        $tableForMedia = match ($category) {
            'app_settings' => 'AppSettings',
            'users' => 'Users',
            'sar_unit' => 'SarUnit',
            'gis_custom_icon' => 'GisCustomIcon',
            'gis_point' => 'GisPoint',
            'dokumentasi_orphan' => 'OperasiDokumentasi',
            'snapshot_orphan' => 'DokumenPetaSnapshot',
            default => '',
        };
        $missingMedia = $tableForMedia !== '' ? self::countMissingLocalMediaForRows([$tableForMedia => [$backupRow]], $mediaEntries) : 0;

        return [
            'key' => $key,
            'category' => $category,
            'category_label' => $categoryLabel,
            'title' => $title,
            'subtitle' => $subtitle,
            'status' => $status,
            'default_action' => $status === 'new' ? 'insert' : ($status === 'duplicate' ? 'skip' : $conflictDefault),
            'allowed_actions' => $allowedActions,
            'diff_fields' => $diffFields,
            'missing_local_media_count' => $missingMedia,
            'local_summary' => $localSummary,
            'backup_summary' => self::pickDisplaySummary($backupRow),
        ];
    }

    private static function pickDisplaySummary(array $row): array {
        $out = [];
        foreach (['id', 'id_alut', 'id_tim', 'id_unit', 'id_dokumentasi', 'id_snapshot', 'username', 'nama', 'nama_alut', 'nama_tim', 'nama_unit', 'satker_nama', 'label', 'name', 'judul', 'kategori', 'role', 'url', 'file_path', 'image_path', 'status'] as $k) {
            if (isset($row[$k]) && $row[$k] !== '' && $row[$k] !== null) {
                $out[$k] = $row[$k];
                if (count($out) >= 4) break;
            }
        }
        return $out;
    }

    private static function diffAssocRows(array $a, array $b, array $ignore = []): array {
        $ignoreSet = array_flip($ignore);
        $diffs = [];
        $allKeys = array_unique(array_merge(array_keys($a), array_keys($b)));
        foreach ($allKeys as $k) {
            if (isset($ignoreSet[$k])) continue;
            $va = $a[$k] ?? null;
            $vb = $b[$k] ?? null;
            if ((string)$va !== (string)$vb) {
                $diffs[] = $k;
            }
        }
        return $diffs;
    }

    private static function diffOperasiBundle(array $a, array $b): array {
        $diffs = self::diffAssocRows($a['root'], $b['root'], ['id_operasi', 'created_at']);
        $childChecks = [
            ['Korban', ['id_korban', 'id_operasi']],
            ['DetailUnsur', ['id_detail_unsur', 'id_operasi']],
            ['DetailAlut', ['id_detail_alut', 'id_operasi']],
            ['DetailTimBerangkat', ['id_detail_tim', 'id_operasi']],
            ['Renops', ['id_renops', 'id_operasi', 'created_at']],
            ['RenopsSRU', ['id_sru', 'id_renops']],
            ['RenopsDokumen', ['id_dokumen', 'id_renops', 'id_operasi', 'updated_at', 'issued_at']],
            ['RenopsFoto', ['id_foto', 'id_renops', 'created_at']],
            ['OperasiDokumentasi', ['id_dokumentasi', 'id_operasi', 'created_at']],
            ['LaporanHarian', ['id_laporan', 'id_operasi']],
            ['DokumenPetaSnapshot', ['id_snapshot', 'id_operasi', 'created_at', 'updated_at']],
            ['GisPoint', ['id', 'id_operasi']],
            ['GisPolygon', ['id', 'id_operasi']],
            ['GisRoute', ['id', 'id_operasi', 'createdAt']],
            ['GisSearchPattern', ['id', 'id_operasi', 'createdAt']],
        ];
        foreach ($childChecks as [$tbl, $ignoreCols]) {
            if (self::normalizeTableSignature($a[$tbl] ?? [], $ignoreCols) !== self::normalizeTableSignature($b[$tbl] ?? [], $ignoreCols)) {
                $diffs[] = $tbl;
            }
        }
        return array_values(array_unique($diffs));
    }

    private static function diffBraBundle(array $a, array $b): array {
        $diffs = self::diffAssocRows($a['root'], $b['root'], ['id_bra', 'id_operasi', 'created_at']);
        if (self::normalizeTableSignature($a['sections'], ['id', 'id_bra']) !== self::normalizeTableSignature($b['sections'], ['id', 'id_bra'])) {
            $diffs[] = 'BraSection';
        }
        return $diffs;
    }

    private static function diffSiagaKhususBundle(array $a, array $b): array {
        $diffs = self::diffAssocRows($a['root'], $b['root'], ['id_periode', 'created_at', 'updated_at']);
        $childChecks = [
            ['SiagaKhususPosko', ['id_posko', 'id_periode']],
            ['SiagaKhususLaporan', ['id_laporan', 'id_periode', 'id_posko', 'created_at', 'updated_at']],
            ['SiagaKhususDokumen', ['id_dokumen', 'id_periode', 'issued_at', 'updated_at', 'draf_lock', 'terbit_lock']],
            ['SiagaKhususRegu', ['id_regu', 'id_periode', 'id_posko']],
            ['SiagaKhususJadwal', ['id_jadwal', 'id_periode', 'id_regu']],
            ['SiagaKhususKehadiran', ['id_kehadiran', 'id_periode', 'id_regu', 'updated_at']],
        ];
        foreach ($childChecks as [$tbl, $ignoreCols]) {
            if (self::normalizeTableSignature($a[$tbl] ?? [], $ignoreCols) !== self::normalizeTableSignature($b[$tbl] ?? [], $ignoreCols)) {
                $diffs[] = $tbl;
            }
        }
        return array_values(array_unique($diffs));
    }

    private static function diffEntityWithPoints(array $aRoot, array $aPts, array $bRoot, array $bPts, array $ignore = []): array {
        $diffs = self::diffAssocRows($aRoot, $bRoot, $ignore);
        if (self::normalizeTableSignature($aPts, ['id', 'polygonId', 'routeId', 'searchPatternId']) !== self::normalizeTableSignature($bPts, ['id', 'polygonId', 'routeId', 'searchPatternId'])) {
            $diffs[] = 'points';
        }
        return $diffs;
    }

    private static function normalizeTableSignature(array $rows, array $ignoreCols): string {
        $ignore = array_flip($ignoreCols);
        $clean = [];
        foreach ($rows as $row) {
            $r = [];
            foreach ($row as $k => $v) {
                if (!isset($ignore[$k])) {
                    $r[$k] = $v === null ? null : (string)$v;
                }
            }
            ksort($r);
            $clean[] = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        sort($clean);
        return sha1(implode('|', $clean));
    }

    private static function countAuditLogDiffs(array $backupLogs, array $localLogs): array {
        $localSet = [];
        foreach ($localLogs as $r) {
            $localSet[self::auditFingerprint($r)] = true;
        }
        $new = 0;
        $dup = 0;
        foreach ($backupLogs as $r) {
            if (isset($localSet[self::auditFingerprint($r)])) $dup++;
            else $new++;
        }
        return ['new' => $new, 'duplicate' => $dup];
    }

    private static function auditFingerprint(array $r): string {
        return sha1(implode('|', [
            (string)($r['username'] ?? ''),
            (string)($r['action'] ?? ''),
            (string)($r['target_type'] ?? ''),
            (string)($r['target_id'] ?? ''),
            (string)($r['description'] ?? ''),
            (string)($r['created_at'] ?? ''),
        ]));
    }

    private static function countMissingLocalMediaForRows(array $rowsByTable, array $mediaEntries): int {
        $missing = [];
        foreach ($rowsByTable as $table => $rows) {
            foreach ($rows as $r) {
                foreach (BackupArchiveService::extractUploadRefsFromRow($table, $r) as $ref) {
                    if (isset($mediaEntries[$ref]) && !self::localUploadExists($ref)) {
                        $missing[$ref] = true;
                    }
                }
            }
        }
        return count($missing);
    }

    private static function analyzeMediaEntries(array $mediaEntries, array $referencedPaths): array {
        $missingLocal = 0;
        $identical = 0;
        $differentLocal = 0;
        $orphanConflicts = [];

        foreach ($mediaEntries as $relPath => $meta) {
            $abs = self::relUploadToAbs($relPath);
            if (!is_file($abs)) {
                $missingLocal++;
                continue;
            }
            $localHash = (string)(@hash_file('sha256', $abs) ?: '');
            $expectedHash = (string)($meta['expected_sha256'] ?? '');
            if ($expectedHash !== '' && $localHash !== '' && hash_equals($expectedHash, $localHash)) {
                $identical++;
            } else {
                $differentLocal++;
                if (!isset($referencedPaths[$relPath])) {
                    $orphanConflicts[] = [
                        'path' => $relPath,
                        'local_size' => (int)(@filesize($abs) ?: 0),
                        'backup_size' => (int)($meta['size'] ?? 0),
                    ];
                }
            }
        }

        return [
            'missing_local_count' => $missingLocal,
            'identical_count' => $identical,
            'different_local_count' => $differentLocal,
            'orphan_conflicts' => $orphanConflicts,
        ];
    }

    private static function deleteLocalOperasiBundle(PDO $db, int $opId): void {
        $renopsIds = $db->prepare('SELECT id_renops FROM `Renops` WHERE id_operasi = ?');
        $renopsIds->execute([$opId]);
        foreach ($renopsIds->fetchAll(PDO::FETCH_COLUMN) as $rId) {
            $db->prepare('DELETE FROM `RenopsDokumen` WHERE id_renops = ?')->execute([(int)$rId]);
            $db->prepare('DELETE FROM `RenopsFoto` WHERE id_renops = ?')->execute([(int)$rId]);
            $db->prepare('DELETE FROM `RenopsSRU` WHERE id_renops = ?')->execute([(int)$rId]);
        }
        $db->prepare('DELETE FROM `Renops` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `Korban` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `DetailUnsur` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `DetailAlut` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `DetailTimBerangkat` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `OperasiDokumentasi` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `LaporanHarian` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `DokumenPetaSnapshot` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare("DELETE FROM `DokumenToken` WHERE id_operasi = ? AND doc_type != 'bra'")->execute([$opId]);

        $patStmt = $db->prepare('SELECT id FROM `GisSearchPattern` WHERE id_operasi = ?');
        $patStmt->execute([$opId]);
        foreach ($patStmt->fetchAll(PDO::FETCH_COLUMN) as $pId) {
            $db->prepare('DELETE FROM `GisSearchPatternWaypoint` WHERE searchPatternId = ?')->execute([$pId]);
        }
        $db->prepare('DELETE FROM `GisSearchPattern` WHERE id_operasi = ?')->execute([$opId]);

        $routeStmt = $db->prepare('SELECT id FROM `GisRoute` WHERE id_operasi = ?');
        $routeStmt->execute([$opId]);
        foreach ($routeStmt->fetchAll(PDO::FETCH_COLUMN) as $rId) {
            $db->prepare('DELETE FROM `GisRoutePoint` WHERE routeId = ?')->execute([$rId]);
        }
        $db->prepare('DELETE FROM `GisRoute` WHERE id_operasi = ?')->execute([$opId]);

        $polyStmt = $db->prepare('SELECT id FROM `GisPolygon` WHERE id_operasi = ?');
        $polyStmt->execute([$opId]);
        foreach ($polyStmt->fetchAll(PDO::FETCH_COLUMN) as $polyId) {
            $db->prepare('DELETE FROM `GisPolygonPoint` WHERE polygonId = ?')->execute([$polyId]);
        }
        $db->prepare('DELETE FROM `GisPolygon` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `GisPoint` WHERE id_operasi = ?')->execute([$opId]);
        $db->prepare('DELETE FROM `Operasi` WHERE id_operasi = ?')->execute([$opId]);
    }

    private static function deleteLocalBraBundle(PDO $db, int $braId): void {
        $db->prepare('DELETE FROM `BraSection` WHERE id_bra = ?')->execute([$braId]);
        $db->prepare("DELETE FROM `DokumenToken` WHERE doc_type = 'bra' AND ref_id = ?")->execute([$braId]);
        $db->prepare('DELETE FROM `BraSar` WHERE id_bra = ?')->execute([$braId]);
    }

    private static function deleteLocalSiagaKhususBundle(PDO $db, int $periodeId): void {
        foreach (['SiagaKhususKehadiran', 'SiagaKhususJadwal', 'SiagaKhususRegu', 'SiagaKhususDokumen', 'SiagaKhususLaporan', 'SiagaKhususPosko', 'SiagaKhususPeriode'] as $tbl) {
            $db->prepare("DELETE FROM `{$tbl}` WHERE id_periode = ?")->execute([$periodeId]);
        }
    }

    private static function insertSiagaKhususBundle(
        PDO $db,
        array $bundle,
        ?int $targetPeriodeId,
        bool $isKeepBoth,
        bool $isOverwrite,
        array $sarUnitIdMap,
        callable $queueMedia,
        callable $queueOverwriteMedia,
        array &$localLookup
    ): int {
        $pRow = $bundle['root'];
        $mediaQueueFn = $isOverwrite ? $queueOverwriteMedia : $queueMedia;

        if ($targetPeriodeId !== null) {
            $pRow['id_periode'] = $targetPeriodeId;
            self::insertRow($db, 'SiagaKhususPeriode', $pRow);
            $newPeriodeId = $targetPeriodeId;
        } else {
            $srcPeriodeId = (int)($pRow['id_periode'] ?? 0);
            $dropPk = ($isKeepBoth || isset($localLookup['SiagaKhususById'][$srcPeriodeId])) ? 'id_periode' : null;
            if ($isKeepBoth) {
                $pRow['nama_periode'] = self::makeUniqueMasterName((string)($pRow['nama_periode'] ?? 'Siaga Khusus'), $localLookup['SiagaKhususNames']);
            }
            $newPeriodeId = (int)self::insertRow($db, 'SiagaKhususPeriode', $pRow, $dropPk);
            if ($newPeriodeId <= 0) $newPeriodeId = $srcPeriodeId;
        }

        $needsNewChildIds = $isKeepBoth || $targetPeriodeId === null;
        $poskoIdMap = [];
        foreach ($bundle['SiagaKhususPosko'] ?? [] as $r) {
            $srcPoskoId = (int)($r['id_posko'] ?? 0);
            $r['id_periode'] = $newPeriodeId;
            if (!empty($r['id_unit'])) {
                $srcUnitId = (int)$r['id_unit'];
                if (isset($sarUnitIdMap[$srcUnitId])) {
                    $r['id_unit'] = $sarUnitIdMap[$srcUnitId];
                } elseif (!self::pkExists($db, 'SarUnit', 'id_unit', $srcUnitId)) {
                    $r['id_unit'] = null;
                }
            }
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususPosko', 'id_posko', $srcPoskoId)) ? 'id_posko' : null;
            $newPoskoId = (int)self::insertRow($db, 'SiagaKhususPosko', $r, $dropPk);
            $poskoIdMap[$srcPoskoId] = $newPoskoId > 0 ? $newPoskoId : $srcPoskoId;
        }

        $reguIdMap = [];
        foreach ($bundle['SiagaKhususRegu'] ?? [] as $r) {
            $srcReguId = (int)($r['id_regu'] ?? 0);
            $r['id_periode'] = $newPeriodeId;
            if (!empty($r['id_posko'])) {
                $srcP = (int)$r['id_posko'];
                $r['id_posko'] = $poskoIdMap[$srcP] ?? (self::pkExists($db, 'SiagaKhususPosko', 'id_posko', $srcP) ? $srcP : null);
            }
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususRegu', 'id_regu', $srcReguId)) ? 'id_regu' : null;
            $newReguId = (int)self::insertRow($db, 'SiagaKhususRegu', $r, $dropPk);
            $reguIdMap[$srcReguId] = $newReguId > 0 ? $newReguId : $srcReguId;
        }

        foreach ($bundle['SiagaKhususLaporan'] ?? [] as $r) {
            $srcLapId = (int)($r['id_laporan'] ?? 0);
            $r['id_periode'] = $newPeriodeId;
            $srcP = (int)($r['id_posko'] ?? 0);
            $r['id_posko'] = $poskoIdMap[$srcP] ?? $srcP;
            $mediaQueueFn('SiagaKhususLaporan', $r, $isKeepBoth);
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususLaporan', 'id_laporan', $srcLapId)) ? 'id_laporan' : null;
            self::insertRow($db, 'SiagaKhususLaporan', $r, $dropPk);
        }

        foreach ($bundle['SiagaKhususDokumen'] ?? [] as $r) {
            $srcDokId = (int)($r['id_dokumen'] ?? 0);
            $r['id_periode'] = $newPeriodeId;
            if (!empty($r['token'])) {
                $r['token'] = self::ensureUniqueToken($db, 'SiagaKhususDokumen', (string)$r['token'], $isKeepBoth);
            }
            if (!empty($r['konten_json']) && is_string($r['konten_json'])) {
                $decoded = json_decode($r['konten_json'], true);
                if (is_array($decoded) && isset($decoded['meta']) && is_array($decoded['meta'])) {
                    $decoded['meta']['id_periode'] = $newPeriodeId;
                    $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($encoded !== false) {
                        $r['konten_json'] = $encoded;
                    }
                }
            }
            $mediaQueueFn('SiagaKhususDokumen', $r, $isKeepBoth);
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususDokumen', 'id_dokumen', $srcDokId)) ? 'id_dokumen' : null;
            self::insertRow($db, 'SiagaKhususDokumen', $r, $dropPk);
        }

        $seenJadwal = [];
        foreach ($bundle['SiagaKhususJadwal'] ?? [] as $r) {
            $srcReguId = (int)($r['id_regu'] ?? 0);
            $mappedReguId = $reguIdMap[$srcReguId] ?? $srcReguId;
            $tgl = (string)($r['tanggal'] ?? '');
            $uKey = $mappedReguId . '|' . $tgl;
            if ($mappedReguId <= 0 || isset($seenJadwal[$uKey])) {
                continue;
            }
            $seenJadwal[$uKey] = true;
            $r['id_periode'] = $newPeriodeId;
            $r['id_regu'] = $mappedReguId;
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususJadwal', 'id_jadwal', (int)($r['id_jadwal'] ?? 0))) ? 'id_jadwal' : null;
            self::insertRow($db, 'SiagaKhususJadwal', $r, $dropPk);
        }

        $seenHadir = [];
        foreach ($bundle['SiagaKhususKehadiran'] ?? [] as $r) {
            $r['id_periode'] = $newPeriodeId;
            if (!empty($r['id_regu'])) {
                $srcReguId = (int)$r['id_regu'];
                $r['id_regu'] = $reguIdMap[$srcReguId] ?? (self::pkExists($db, 'SiagaKhususRegu', 'id_regu', $srcReguId) ? $srcReguId : null);
            }
            $uKey = (string)($r['tanggal'] ?? '') . '|' . (int)($r['grup_hadir_no'] ?? 0) . '|' . strtolower(trim((string)($r['nama_personil'] ?? '')));
            if (isset($seenHadir[$uKey])) {
                continue;
            }
            $seenHadir[$uKey] = true;
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'SiagaKhususKehadiran', 'id_kehadiran', (int)($r['id_kehadiran'] ?? 0))) ? 'id_kehadiran' : null;
            self::insertRow($db, 'SiagaKhususKehadiran', $r, $dropPk);
        }

        return $newPeriodeId;
    }

    private static function insertOperasiBundle(
        PDO $db,
        array $bundle,
        ?int $targetOpId,
        bool $isKeepBoth,
        bool $isOverwrite,
        array $alutIdMap,
        array $timIdMap,
        array &$renopsIdMap,
        array &$laporanIdMap,
        array &$gisPointIdMap,
        array &$gisPolyIdMap,
        callable $queueMedia,
        callable $queueOverwriteMedia,
        array &$localLookup
    ): int {
        $opRow = $bundle['root'];
        $mediaQueueFn = $isOverwrite ? $queueOverwriteMedia : $queueMedia;

        if ($targetOpId !== null) {
            $opRow['id_operasi'] = $targetOpId;
            self::insertRow($db, 'Operasi', $opRow);
            $newOpId = $targetOpId;
        } else {
            $srcOpId = (int)($opRow['id_operasi'] ?? 0);
            $dropPk = ($isKeepBoth || isset($localLookup['OperasiById'][$srcOpId])) ? 'id_operasi' : null;
            if ($isKeepBoth) {
                $opRow['nama_operasi'] = self::makeUniqueMasterName((string)($opRow['nama_operasi'] ?? 'Operasi'), $localLookup['OperasiNames']);
            }
            $newOpId = (int)self::insertRow($db, 'Operasi', $opRow, $dropPk);
            if ($newOpId <= 0) $newOpId = $srcOpId;
        }

        $needsNewChildIds = $isKeepBoth || $targetOpId === null;

        foreach ($bundle['Korban'] as $r) {
            $r['id_operasi'] = $newOpId;
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'Korban', 'id_korban', (int)($r['id_korban'] ?? 0))) ? 'id_korban' : null;
            self::insertRow($db, 'Korban', $r, $dropPk);
        }

        foreach ($bundle['DetailUnsur'] as $r) {
            $r['id_operasi'] = $newOpId;
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'DetailUnsur', 'id_detail_unsur', (int)($r['id_detail_unsur'] ?? 0))) ? 'id_detail_unsur' : null;
            self::insertRow($db, 'DetailUnsur', $r, $dropPk);
        }

        foreach ($bundle['DetailAlut'] as $r) {
            $r['id_operasi'] = $newOpId;
            if (isset($r['id_alut'], $alutIdMap[(int)$r['id_alut']])) {
                $r['id_alut'] = $alutIdMap[(int)$r['id_alut']];
            }
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'DetailAlut', 'id_detail_alut', (int)($r['id_detail_alut'] ?? 0))) ? 'id_detail_alut' : null;
            self::insertRow($db, 'DetailAlut', $r, $dropPk);
        }

        foreach ($bundle['DetailTimBerangkat'] as $r) {
            $r['id_operasi'] = $newOpId;
            if (isset($r['id_tim'], $timIdMap[(int)$r['id_tim']])) {
                $r['id_tim'] = $timIdMap[(int)$r['id_tim']];
            }
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'DetailTimBerangkat', 'id_detail_tim', (int)($r['id_detail_tim'] ?? 0))) ? 'id_detail_tim' : null;
            self::insertRow($db, 'DetailTimBerangkat', $r, $dropPk);
        }

        foreach ($bundle['Renops'] as $r) {
            $srcRenopsId = (int)($r['id_renops'] ?? 0);
            $r['id_operasi'] = $newOpId;
            $dropPk = ($isKeepBoth || self::pkExists($db, 'Renops', 'id_renops', $srcRenopsId)) ? 'id_renops' : null;
            $newRenopsId = (int)self::insertRow($db, 'Renops', $r, $dropPk);
            $renopsIdMap[$srcRenopsId] = $newRenopsId > 0 ? $newRenopsId : $srcRenopsId;
        }

        foreach ($bundle['RenopsSRU'] as $r) {
            $srcRId = (int)($r['id_renops'] ?? 0);
            $r['id_renops'] = $renopsIdMap[$srcRId] ?? $srcRId;
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'RenopsSRU', 'id_sru', (int)($r['id_sru'] ?? 0))) ? 'id_sru' : null;
            self::insertRow($db, 'RenopsSRU', $r, $dropPk);
        }

        foreach ($bundle['RenopsFoto'] as $r) {
            $srcRId = (int)($r['id_renops'] ?? 0);
            $r['id_renops'] = $renopsIdMap[$srcRId] ?? $srcRId;
            $mediaQueueFn('RenopsFoto', $r, $isKeepBoth);
            $dropPk = ($needsNewChildIds || self::pkExists($db, 'RenopsFoto', 'id_foto', (int)($r['id_foto'] ?? 0))) ? 'id_foto' : null;
            self::insertRow($db, 'RenopsFoto', $r, $dropPk);
        }

        foreach ($bundle['RenopsDokumen'] as $r) {
            $srcRId = (int)($r['id_renops'] ?? 0);
            $r['id_renops'] = $renopsIdMap[$srcRId] ?? $srcRId;
            $r['id_operasi'] = $newOpId;
            if (!empty($r['token'])) {
                $r['token'] = self::ensureUniqueToken($db, 'RenopsDokumen', (string)$r['token'], $isKeepBoth);
            }
            $mediaQueueFn('RenopsDokumen', $r, $isKeepBoth);
            $dropPk = ($isKeepBoth || self::pkExists($db, 'RenopsDokumen', 'id_dokumen', (int)($r['id_dokumen'] ?? 0))) ? 'id_dokumen' : null;
            self::insertRow($db, 'RenopsDokumen', $r, $dropPk);
        }

        foreach ($bundle['LaporanHarian'] as $r) {
            $srcLapId = (int)($r['id_laporan'] ?? 0);
            $r['id_operasi'] = $newOpId;
            $dropPk = ($isKeepBoth || self::pkExists($db, 'LaporanHarian', 'id_laporan', $srcLapId)) ? 'id_laporan' : null;
            $newLapId = (int)self::insertRow($db, 'LaporanHarian', $r, $dropPk);
            $laporanIdMap[$srcLapId] = $newLapId > 0 ? $newLapId : $srcLapId;
        }

        foreach ($bundle['OperasiDokumentasi'] as $r) {
            $r['id_operasi'] = $newOpId;
            $mediaQueueFn('OperasiDokumentasi', $r, $isKeepBoth);
            $dropPk = ($isKeepBoth || self::pkExists($db, 'OperasiDokumentasi', 'id_dokumentasi', (int)($r['id_dokumentasi'] ?? 0))) ? 'id_dokumentasi' : null;
            self::insertRow($db, 'OperasiDokumentasi', $r, $dropPk);
        }

        foreach ($bundle['DokumenPetaSnapshot'] as $r) {
            $r['id_operasi'] = $newOpId;
            $jenis = strtolower((string)($r['jenis_dokumen'] ?? ''));
            $refId = (int)($r['id_referensi'] ?? 0);
            if ($jenis === 'renops' && isset($renopsIdMap[$refId])) {
                $r['id_referensi'] = $renopsIdMap[$refId];
            } elseif ($jenis === 'laporan' && isset($laporanIdMap[$refId])) {
                $r['id_referensi'] = $laporanIdMap[$refId];
            } elseif ($jenis === 'operasi') {
                $r['id_referensi'] = $newOpId;
            }
            $mediaQueueFn('DokumenPetaSnapshot', $r, $isKeepBoth);
            $dropPk = ($isKeepBoth || self::pkExists($db, 'DokumenPetaSnapshot', 'id_snapshot', (int)($r['id_snapshot'] ?? 0))) ? 'id_snapshot' : null;
            self::insertRow($db, 'DokumenPetaSnapshot', $r, $dropPk);
        }

        foreach ($bundle['DokumenToken'] as $r) {
            $docType = strtolower((string)($r['doc_type'] ?? ''));
            $refId = (int)($r['ref_id'] ?? 0);
            if ($docType === 'renops') {
                $r['ref_id'] = $renopsIdMap[$refId] ?? $refId;
            } elseif ($docType === 'laporan') {
                $r['ref_id'] = $laporanIdMap[$refId] ?? $refId;
            } elseif ($docType === 'operasi') {
                $r['ref_id'] = $newOpId;
            }
            $r['id_operasi'] = $newOpId;
            $r['token'] = self::ensureUniqueToken($db, 'DokumenToken', (string)($r['token'] ?? ''), $isKeepBoth);
            self::upsertDokumenToken($db, $r);
        }

        // GIS Entities terikat Operasi
        foreach ($bundle['GisPoint'] as $pt) {
            $srcId = (string)($pt['id'] ?? '');
            $newId = ($isKeepBoth || self::pkExists($db, 'GisPoint', 'id', $srcId))
                ? ('pt_' . bin2hex(random_bytes(5)))
                : $srcId;
            $gisPointIdMap[$srcId] = $newId;
            $pt['id'] = $newId;
            $pt['id_operasi'] = $newOpId;
            $mediaQueueFn('GisPoint', $pt, $isKeepBoth);
            self::insertRow($db, 'GisPoint', $pt);
        }

        foreach ($bundle['GisPolygon'] as $poly) {
            $srcId = (string)($poly['id'] ?? '');
            $newId = ($isKeepBoth || self::pkExists($db, 'GisPolygon', 'id', $srcId))
                ? ('poly_' . bin2hex(random_bytes(5)))
                : $srcId;
            $gisPolyIdMap[$srcId] = $newId;
            $poly['id'] = $newId;
            $poly['id_operasi'] = $newOpId;
            self::insertRow($db, 'GisPolygon', $poly);
        }
        foreach ($bundle['GisPolygonPoint'] as $pp) {
            $srcPoly = (string)($pp['polygonId'] ?? '');
            $pp['polygonId'] = $gisPolyIdMap[$srcPoly] ?? $srcPoly;
            self::insertRow($db, 'GisPolygonPoint', $pp, 'id');
        }

        $routeIdMap = [];
        foreach ($bundle['GisRoute'] as $rt) {
            $srcId = (string)($rt['id'] ?? '');
            $newId = ($isKeepBoth || self::pkExists($db, 'GisRoute', 'id', $srcId))
                ? ('route_' . bin2hex(random_bytes(5)))
                : $srcId;
            $routeIdMap[$srcId] = $newId;
            $rt['id'] = $newId;
            $rt['id_operasi'] = $newOpId;
            if (!empty($rt['polygonId']) && isset($gisPolyIdMap[(string)$rt['polygonId']])) {
                $rt['polygonId'] = $gisPolyIdMap[(string)$rt['polygonId']];
            }
            self::insertRow($db, 'GisRoute', $rt);
        }
        foreach ($bundle['GisRoutePoint'] as $rp) {
            $srcR = (string)($rp['routeId'] ?? '');
            $rp['routeId'] = $routeIdMap[$srcR] ?? $srcR;
            self::insertRow($db, 'GisRoutePoint', $rp, 'id');
        }

        $patIdMap = [];
        foreach ($bundle['GisSearchPattern'] as $pat) {
            $srcId = (string)($pat['id'] ?? '');
            $newId = ($isKeepBoth || self::pkExists($db, 'GisSearchPattern', 'id', $srcId))
                ? ('pat_' . bin2hex(random_bytes(5)))
                : $srcId;
            $patIdMap[$srcId] = $newId;
            $pat['id'] = $newId;
            $pat['id_operasi'] = $newOpId;
            if (!empty($pat['polygonId']) && isset($gisPolyIdMap[(string)$pat['polygonId']])) {
                $pat['polygonId'] = $gisPolyIdMap[(string)$pat['polygonId']];
            }
            if (!empty($pat['poskoId']) && isset($gisPointIdMap[(string)$pat['poskoId']])) {
                $pat['poskoId'] = $gisPointIdMap[(string)$pat['poskoId']];
            }
            self::insertRow($db, 'GisSearchPattern', $pat);
        }
        foreach ($bundle['GisSearchPatternWaypoint'] as $wp) {
            $srcP = (string)($wp['searchPatternId'] ?? '');
            $wp['searchPatternId'] = $patIdMap[$srcP] ?? $srcP;
            self::insertRow($db, 'GisSearchPatternWaypoint', $wp, 'id');
        }

        return $newOpId;
    }

    private static function insertBraBundle(
        PDO $db,
        array $bundle,
        ?int $targetBraId,
        bool $isKeepBoth,
        bool $isOverwrite,
        array $operasiIdMap,
        callable $queueMedia,
        callable $queueOverwriteMedia,
        array &$localLookup
    ): void {
        $bra = $bundle['root'];
        $mediaQueueFn = $isOverwrite ? $queueOverwriteMedia : $queueMedia;

        if (!empty($bra['id_operasi'])) {
            $srcOp = (int)$bra['id_operasi'];
            if (isset($operasiIdMap[$srcOp])) {
                $bra['id_operasi'] = $operasiIdMap[$srcOp];
            } elseif (!self::pkExists($db, 'Operasi', 'id_operasi', $srcOp)) {
                $bra['id_operasi'] = null;
            }
        }

        if ($targetBraId !== null) {
            $bra['id_bra'] = $targetBraId;
            $mediaQueueFn('BraSar', $bra, false);
            self::insertRow($db, 'BraSar', $bra);
            $newBraId = $targetBraId;
        } else {
            $srcBraId = (int)($bra['id_bra'] ?? 0);
            $noBra = trim((string)($bra['no_bra'] ?? ''));
            if ($isKeepBoth || ($noBra !== '' && isset($localLookup['BraNoBras'][strtolower($noBra)]))) {
                $bra['no_bra'] = self::makeUniqueNoBra($noBra, $localLookup['BraNoBras']);
            }
            $dropPk = ($isKeepBoth || isset($localLookup['BraSarById'][$srcBraId])) ? 'id_bra' : null;
            $mediaQueueFn('BraSar', $bra, $isKeepBoth);
            $newBraId = (int)self::insertRow($db, 'BraSar', $bra, $dropPk);
            if ($newBraId <= 0) $newBraId = $srcBraId;
        }

        foreach ($bundle['sections'] as $sec) {
            $sec['id_bra'] = $newBraId;
            self::insertRow($db, 'BraSection', $sec, 'id');
        }

        foreach ($bundle['tokens'] as $tok) {
            $tok['ref_id'] = $newBraId;
            $tok['id_operasi'] = $bra['id_operasi'] ?? $tok['id_operasi'] ?? null;
            $tok['token'] = self::ensureUniqueToken($db, 'DokumenToken', (string)($tok['token'] ?? ''), $isKeepBoth);
            self::upsertDokumenToken($db, $tok);
        }
    }

    private static function mergeStandaloneGis(
        PDO $db,
        array $standalone,
        array $resolvedMap,
        array $localLookup,
        array &$gisPointIdMap,
        array &$gisPolyIdMap,
        array &$stats,
        callable $queueMedia,
        callable $queueSelfHeal,
        callable $queueOverwriteMedia
    ): void {
        foreach ($standalone['GisPoint'] as $pt) {
            $srcId = (string)($pt['id'] ?? '');
            $key = 'gis_point:' . $srcId;
            $action = $resolvedMap[$key] ?? 'skip';
            if ($action === 'skip') {
                $queueSelfHeal('GisPoint', $pt);
                $stats['skipped_duplicates']++;
            } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                $queueSelfHeal('GisPoint', $pt);
                $stats['kept_existing']++;
            } elseif ($action === 'insert' || $action === self::RESOLUTION_KEEP_BOTH) {
                $newId = ($action === self::RESOLUTION_KEEP_BOTH || isset($localLookup['GisPointById'][$srcId]))
                    ? ('pt_' . bin2hex(random_bytes(5)))
                    : $srcId;
                $gisPointIdMap[$srcId] = $newId;
                $pt['id'] = $newId;
                $queueMedia('GisPoint', $pt, $action === self::RESOLUTION_KEEP_BOTH);
                self::insertRow($db, 'GisPoint', $pt);
                if ($action === self::RESOLUTION_KEEP_BOTH) $stats['kept_both']++;
                else $stats['inserted']++;
            } elseif ($action === self::RESOLUTION_OVERWRITE) {
                $queueOverwriteMedia('GisPoint', $pt);
                self::upsertRowByPk($db, 'GisPoint', 'id', $srcId, $pt);
                $stats['overwritten']++;
            }
        }

        foreach ($standalone['GisPolygon'] as $pb) {
            $poly = $pb['root'];
            $srcId = (string)($poly['id'] ?? '');
            $key = 'gis_polygon:' . $srcId;
            $action = $resolvedMap[$key] ?? 'skip';
            if ($action === 'skip') {
                $stats['skipped_duplicates']++;
            } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                $stats['kept_existing']++;
            } elseif ($action === 'insert' || $action === self::RESOLUTION_KEEP_BOTH) {
                $newId = ($action === self::RESOLUTION_KEEP_BOTH || isset($localLookup['GisPolygonById'][$srcId]))
                    ? ('poly_' . bin2hex(random_bytes(5)))
                    : $srcId;
                $gisPolyIdMap[$srcId] = $newId;
                $poly['id'] = $newId;
                self::insertRow($db, 'GisPolygon', $poly);
                foreach ($pb['points'] as $pp) {
                    $pp['polygonId'] = $newId;
                    self::insertRow($db, 'GisPolygonPoint', $pp, 'id');
                }
                if ($action === self::RESOLUTION_KEEP_BOTH) $stats['kept_both']++;
                else $stats['inserted']++;
            } elseif ($action === self::RESOLUTION_OVERWRITE) {
                $db->prepare('DELETE FROM `GisPolygonPoint` WHERE polygonId = ?')->execute([$srcId]);
                self::upsertRowByPk($db, 'GisPolygon', 'id', $srcId, $poly);
                foreach ($pb['points'] as $pp) {
                    $pp['polygonId'] = $srcId;
                    self::insertRow($db, 'GisPolygonPoint', $pp, 'id');
                }
                $stats['overwritten']++;
            }
        }

        foreach ($standalone['GisRoute'] as $rb) {
            $route = $rb['root'];
            $srcId = (string)($route['id'] ?? '');
            $key = 'gis_route:' . $srcId;
            $action = $resolvedMap[$key] ?? 'skip';
            if ($action === 'skip') {
                $stats['skipped_duplicates']++;
            } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                $stats['kept_existing']++;
            } elseif ($action === 'insert' || $action === self::RESOLUTION_KEEP_BOTH) {
                $newId = ($action === self::RESOLUTION_KEEP_BOTH || isset($localLookup['GisRouteById'][$srcId]))
                    ? ('route_' . bin2hex(random_bytes(5)))
                    : $srcId;
                $route['id'] = $newId;
                if (!empty($route['polygonId']) && isset($gisPolyIdMap[(string)$route['polygonId']])) {
                    $route['polygonId'] = $gisPolyIdMap[(string)$route['polygonId']];
                }
                self::insertRow($db, 'GisRoute', $route);
                foreach ($rb['points'] as $rp) {
                    $rp['routeId'] = $newId;
                    self::insertRow($db, 'GisRoutePoint', $rp, 'id');
                }
                if ($action === self::RESOLUTION_KEEP_BOTH) $stats['kept_both']++;
                else $stats['inserted']++;
            } elseif ($action === self::RESOLUTION_OVERWRITE) {
                $db->prepare('DELETE FROM `GisRoutePoint` WHERE routeId = ?')->execute([$srcId]);
                self::upsertRowByPk($db, 'GisRoute', 'id', $srcId, $route);
                foreach ($rb['points'] as $rp) {
                    $rp['routeId'] = $srcId;
                    self::insertRow($db, 'GisRoutePoint', $rp, 'id');
                }
                $stats['overwritten']++;
            }
        }

        foreach ($standalone['GisSearchPattern'] as $pb) {
            $pat = $pb['root'];
            $srcId = (string)($pat['id'] ?? '');
            $key = 'gis_pattern:' . $srcId;
            $action = $resolvedMap[$key] ?? 'skip';
            if ($action === 'skip') {
                $stats['skipped_duplicates']++;
            } elseif ($action === self::RESOLUTION_KEEP_EXISTING) {
                $stats['kept_existing']++;
            } elseif ($action === 'insert' || $action === self::RESOLUTION_KEEP_BOTH) {
                $newId = ($action === self::RESOLUTION_KEEP_BOTH || isset($localLookup['GisPatternById'][$srcId]))
                    ? ('pat_' . bin2hex(random_bytes(5)))
                    : $srcId;
                $pat['id'] = $newId;
                if (!empty($pat['polygonId']) && isset($gisPolyIdMap[(string)$pat['polygonId']])) {
                    $pat['polygonId'] = $gisPolyIdMap[(string)$pat['polygonId']];
                }
                if (!empty($pat['poskoId']) && isset($gisPointIdMap[(string)$pat['poskoId']])) {
                    $pat['poskoId'] = $gisPointIdMap[(string)$pat['poskoId']];
                }
                self::insertRow($db, 'GisSearchPattern', $pat);
                foreach ($pb['points'] as $wp) {
                    $wp['searchPatternId'] = $newId;
                    self::insertRow($db, 'GisSearchPatternWaypoint', $wp, 'id');
                }
                if ($action === self::RESOLUTION_KEEP_BOTH) $stats['kept_both']++;
                else $stats['inserted']++;
            } elseif ($action === self::RESOLUTION_OVERWRITE) {
                $db->prepare('DELETE FROM `GisSearchPatternWaypoint` WHERE searchPatternId = ?')->execute([$srcId]);
                self::upsertRowByPk($db, 'GisSearchPattern', 'id', $srcId, $pat);
                foreach ($pb['points'] as $wp) {
                    $wp['searchPatternId'] = $srcId;
                    self::insertRow($db, 'GisSearchPatternWaypoint', $wp, 'id');
                }
                $stats['overwritten']++;
            }
        }
    }

    private static function mergeAuditLogs(PDO $db, array $backupLogs, array $localLogs): int {
        if (empty($backupLogs)) {
            return 0;
        }
        $localSet = [];
        foreach ($localLogs as $r) {
            $localSet[self::auditFingerprint($r)] = true;
        }
        $inserted = 0;
        foreach ($backupLogs as $row) {
            $fp = self::auditFingerprint($row);
            if (isset($localSet[$fp])) {
                continue;
            }
            $localSet[$fp] = true;
            self::insertRow($db, 'AuditLog', $row, 'id');
            $inserted++;
        }
        return $inserted;
    }

    private static function processMediaQueue(string $archivePath, array $queue, array &$journal, array &$stats): void {
        foreach ($queue as $item) {
            $srcRel = (string)$item['src_rel'];
            $destRel = (string)$item['dest_rel'];
            $overwrite = !empty($item['overwrite']);
            $expectedSha = (string)($item['sha256'] ?? '');
            $destAbs = self::relUploadToAbs($destRel);

            $existed = is_file($destAbs);
            if ($existed && !$overwrite) {
                continue;
            }
            if ($existed && $overwrite) {
                $backupTmp = $destAbs . '.premerge.' . bin2hex(random_bytes(3));
                if (@copy($destAbs, $backupTmp)) {
                    $journal['backed_up'][] = ['orig' => $destAbs, 'backup' => $backupTmp];
                }
            }

            BackupArchiveService::extractSafeMediaFile($archivePath, $srcRel, $destRel, $expectedSha);
            if (!$existed) {
                $journal['created'][] = $destAbs;
            }
            if (!empty($item['is_healing'])) {
                $stats['media_healed']++;
            } else {
                $stats['media_extracted']++;
            }
        }

        // Berhasil: hapus cadangan rollback media sementara
        foreach ($journal['backed_up'] as $b) {
            @unlink($b['backup']);
        }
    }

    private static function rollbackMediaJournal(array $journal): void {
        foreach ($journal['created'] as $path) {
            @unlink($path);
        }
        foreach ($journal['backed_up'] as $b) {
            if (is_file($b['backup'])) {
                @rename($b['backup'], $b['orig']);
            }
        }
    }

    private static function insertRow(PDO $db, string $table, array $row, ?string $dropColumn = null): string|int {
        $insertableCols = BackupService::getInsertableColumns($db, $table);
        if (empty($insertableCols)) {
            throw new RuntimeException("Tabel {$table} tidak memiliki kolom insertable.");
        }
        $cols = [];
        $placeholders = [];
        $values = [];
        foreach ($insertableCols as $col) {
            if ($dropColumn !== null && $col === $dropColumn) {
                continue;
            }
            if (!array_key_exists($col, $row)) {
                continue;
            }
            $cols[] = "`{$col}`";
            $placeholders[] = '?';
            $values[] = $row[$col];
        }

        $sql = sprintf('INSERT INTO `%s` (%s) VALUES (%s)', $table, implode(', ', $cols), implode(', ', $placeholders));
        $stmt = $db->prepare($sql);
        $stmt->execute($values);
        return $db->lastInsertId();
    }

    private static function upsertRowByPk(PDO $db, string $table, string $pkCol, mixed $pkVal, array $row): void {
        if (!self::pkExists($db, $table, $pkCol, $pkVal)) {
            self::insertRow($db, $table, $row);
            return;
        }
        $insertableCols = BackupService::getInsertableColumns($db, $table);
        $sets = [];
        $values = [];
        foreach ($insertableCols as $col) {
            if ($col === $pkCol || !array_key_exists($col, $row)) {
                continue;
            }
            $sets[] = "`{$col}` = ?";
            $values[] = $row[$col];
        }
        if (empty($sets)) {
            return;
        }
        $values[] = $pkVal;
        $sql = sprintf('UPDATE `%s` SET %s WHERE `%s` = ?', $table, implode(', ', $sets), $pkCol);
        $db->prepare($sql)->execute($values);
    }

    private static function upsertDokumenToken(PDO $db, array $tok): void {
        $stmt = $db->prepare('SELECT COUNT(*) FROM `DokumenToken` WHERE doc_type = ? AND ref_id = ?');
        $stmt->execute([(string)$tok['doc_type'], (int)$tok['ref_id']]);
        if ((int)$stmt->fetchColumn() > 0) {
            $db->prepare('UPDATE `DokumenToken` SET id_operasi = ?, token = ?, issued_at = ? WHERE doc_type = ? AND ref_id = ?')
                ->execute([$tok['id_operasi'], $tok['token'], $tok['issued_at'], (string)$tok['doc_type'], (int)$tok['ref_id']]);
        } else {
            self::insertRow($db, 'DokumenToken', $tok);
        }
    }

    private static function pkExists(PDO $db, string $table, string $pkCol, mixed $pkVal): bool {
        if ($pkVal === null || $pkVal === '' || $pkVal === 0) {
            return false;
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$pkCol}` = ?");
        $stmt->execute([$pkVal]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private static function ensureUniqueToken(PDO $db, string $table, string $candidate, bool $forceNew): string {
        $tok = $candidate;
        if ($forceNew || $tok === '' || self::tokenExists($db, $table, $tok)) {
            do {
                $tok = strtoupper(bin2hex(random_bytes(8)));
            } while (self::tokenExists($db, $table, $tok));
        }
        return $tok;
    }

    private static function tokenExists(PDO $db, string $table, string $token): bool {
        $stmt = $db->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `token` = ?");
        $stmt->execute([$token]);
        return (int)$stmt->fetchColumn() > 0;
    }

    private static function makeUniqueMasterName(string $base, array &$usedLower): string {
        $candidate = $base . ' (Backup)';
        $i = 2;
        while (isset($usedLower[strtolower($candidate)])) {
            $candidate = $base . " (Backup {$i})";
            $i++;
        }
        $usedLower[strtolower($candidate)] = true;
        return $candidate;
    }

    private static function makeUniqueNoBra(string $base, array &$usedLower): string {
        $prefix = $base !== '' ? $base : 'BRA';
        $i = 1;
        do {
            $candidate = $prefix . '-B' . $i;
            $i++;
        } while (isset($usedLower[strtolower($candidate)]));
        $usedLower[strtolower($candidate)] = true;
        return $candidate;
    }

    private static function rewriteRowMediaPaths(string $table, array $row, array $rewriteMap): array {
        $replaceInString = static function (string $s) use ($rewriteMap): string {
            return strtr($s, $rewriteMap);
        };
        foreach (BackupArchiveService::MEDIA_URL_COLUMNS[$table] ?? [] as $col) {
            if (!empty($row[$col]) && is_string($row[$col])) {
                $row[$col] = $rewriteMap[$row[$col]] ?? $replaceInString($row[$col]);
            }
        }
        foreach (BackupArchiveService::MEDIA_JSON_COLUMNS[$table] ?? [] as $col) {
            if (!empty($row[$col]) && is_string($row[$col])) {
                $decoded = json_decode($row[$col], true);
                if (is_array($decoded)) {
                    array_walk_recursive($decoded, static function (&$v) use ($replaceInString): void {
                        if (is_string($v)) {
                            $v = $replaceInString($v);
                        }
                    });
                    $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($encoded !== false) {
                        $row[$col] = $encoded;
                    }
                } else {
                    $row[$col] = $replaceInString($row[$col]);
                }
            }
        }
        return $row;
    }

    private static function buildUniqueUploadPath(string $relPath): string {
        $dir = dirname($relPath);
        $filename = pathinfo($relPath, PATHINFO_FILENAME);
        $ext = pathinfo($relPath, PATHINFO_EXTENSION);
        $suffix = '_dup_' . bin2hex(random_bytes(3));
        return ($dir !== '.' ? $dir . '/' : '') . $filename . $suffix . ($ext !== '' ? '.' . $ext : '');
    }

    private static function relUploadToAbs(string $relPath): string {
        $rootDir = defined('ROOT_DIR') ? rtrim((string)ROOT_DIR, '/\\') : dirname(__DIR__);
        return $rootDir . '/' . ltrim($relPath, '/');
    }

    private static function localUploadExists(string $relPath): bool {
        return BackupArchiveService::isSafeRelativeUploadPath($relPath) && is_file(self::relUploadToAbs($relPath));
    }

    private static function acquireRestoreLock() {
        $backupDir = defined('STORAGE_DIR') ? STORAGE_DIR . '/backups' : dirname(__DIR__) . '/storage/backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0775, true);
        }
        $fp = @fopen($backupDir . '/.restore.lock', 'c+');
        if ($fp && !flock($fp, LOCK_EX)) {
            fclose($fp);
            throw new RuntimeException('Proses pemulihan database lain sedang berlangsung.');
        }
        return $fp;
    }

    private static function releaseRestoreLock($fp): void {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }
}
