<?php
/**
 * QR-SAR - Tactical Maritime GIS & Geocoding API Controller
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 */

declare(strict_types=1);

class GisApiController extends BaseApiController {
    /**
     * Kategori titik master SAR (Pangkalan SAR & Dermaga SAR) yang dilindungi dari
     * penghapusan maupun perubahan kategori oleh pengguna non-Administrator (role USER).
     */
    public const PROTECTED_POINT_CATEGORIES = [
        'kantor sar',
        'pos sar',
        'unit siaga sar',
        'dermaga sar',
        'dermaga',
    ];

    public static function isProtectedPointCategory(?string $category): bool {
        $norm = strtolower(trim((string)$category));
        return $norm !== '' && in_array($norm, self::PROTECTED_POINT_CATEGORIES, true);
    }

    public static function handle(string $path, string $method, array $input): bool {
        // 1. Geocode endpoint (Global & Indonesian Geocoding)
        if ($path === '/geocode') {
            self::requireAuth();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            self::handleGeocode();
            return true;
        }

        // 2. GIS Bundle / All Layers
        if (self::handleBundleRoute($path, $method)) {
            return true;
        }

        // 2b. Atomic GIS KML/KMZ Batch Import
        if (self::handleImportRoute($path, $method, $input)) {
            return true;
        }

        // 2c. Bulk Delete & Rename Import Group
        if (self::handleBulkAndGroupRoute($path, $method, $input)) {
            return true;
        }

        // 3. GIS Points
        if (self::handlePointsRoute($path, $method, $input)) {
            return true;
        }

        // 4. Custom Icon Upload & Gallery
        if (self::handleCustomIconsRoute($path, $method, $input)) {
            return true;
        }

        // 5. GIS Polygons
        if (self::handlePolygonsRoute($path, $method, $input)) {
            return true;
        }

        // 6. GIS Search Patterns
        if (self::handlePatternsRoute($path, $method, $input)) {
            return true;
        }

        // 7. GIS Routes
        if (self::handleRoutesRoute($path, $method, $input)) {
            return true;
        }

        // 7b. Hybrid Land + Sea Auto-Route (Laporan Awal)
        if ($path === '/gis/auto-route' && $method === 'POST') {
            self::requireAuth();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            try {
                $result = AutoRouteService::calculate($input);
                self::json($result, 200);
            } catch (InvalidArgumentException $e) {
                self::error($e->getMessage(), 400, 'INVALID_COORDINATES');
            } catch (Throwable $e) {
                error_log('QR-SAR AutoRoute Error: ' . $e->getMessage());
                self::error('Gagal menghitung jalur otomatis.', 500, 'AUTO_ROUTE_FAILED');
            }
            return true;
        }

        // 8. Document Map Snapshots (Capture 16:9 for Official Printouts)
        if (self::handleSnapshotsRoute($path, $method, $input)) {
            return true;
        }

        return false;
    }

    private static function handleBundleRoute(string $path, string $method): bool {
        if (($path === '/gis/data' || $path === '/gis/bundle') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) && $_GET['id_operasi'] !== '' ? (int)$_GET['id_operasi'] : null;
            $includeGlobal = !isset($_GET['include_global']) && !isset($_GET['include_base_map'])
                ? true
                : (($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === '1' || ($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === 'true');

            $points = GisModel::getPoints($idOperasi, $includeGlobal);
            $polygons = GisModel::getPolygons($idOperasi, $includeGlobal);
            $routes = GisModel::getRoutes($idOperasi, $includeGlobal);
            $searchPatterns = GisModel::getSearchPatterns($idOperasi, $includeGlobal);
            $bundle = [
                'id_operasi' => $idOperasi,
                'include_base_map' => $includeGlobal,
                'points' => $points,
                'polygons' => $polygons,
                'routes' => $routes,
                'searchPatterns' => $searchPatterns
            ];

            self::json([
                'success' => true,
                'data' => $bundle,
                'id_operasi' => $idOperasi,
                'include_base_map' => $includeGlobal,
                'sar_units' => SarUnitModel::getAll(),
                'points' => $points,
                'polygons' => $polygons,
                'routes' => $routes,
                'search_patterns' => $searchPatterns,
                'searchPatterns' => $searchPatterns,
                'operasi' => (!$idOperasi || isset($_GET['include_operations'])) ? OperasiModel::getAll('OPEN') : []
            ]);
            return true;
        }
        return false;
    }

    /**
     * Menangani POST /api/gis/import untuk impor atomik batch KML/KMZ
     * Mengimpor entitas titik, poligon, pola pencarian, dan rute secara transaksional
     * dengan penegakan hak akses RBAC dan validasi geometri koordinat.
     */
    private static function handleImportRoute(string $path, string $method, array $input): bool {
        if ($path !== '/gis/import' || $method !== 'POST') {
            return false;
        }

        // 1. Otentikasi Sesi Pengguna
        self::requireAuth();

        // 2. Normalisasi & Validasi id_operasi sasaran
        $rawIdOp = $input['id_operasi'] ?? null;
        $idOperasi = null;

        if ($rawIdOp === null || $rawIdOp === '') {
            $idOperasi = null;
        } elseif (is_string($rawIdOp) && strtolower(trim($rawIdOp)) === 'basemap') {
            $idOperasi = null;
        } elseif ($rawIdOp === 0 || $rawIdOp === '0') {
            $idOperasi = null;
        } elseif (is_int($rawIdOp)) {
            if ($rawIdOp < 0) {
                self::error('Parameter id_operasi tidak valid: tidak boleh bernilai negatif.', 400);
            }
            $idOperasi = $rawIdOp === 0 ? null : $rawIdOp;
        } elseif (is_string($rawIdOp) && ctype_digit(trim($rawIdOp))) {
            $intVal = (int)trim($rawIdOp);
            $idOperasi = $intVal === 0 ? null : $intVal;
        } else {
            self::error('Parameter id_operasi tidak valid: harus berupa integer positif atau null/basemap.', 400);
        }

        // 3. Penegakan RBAC & Status Operasi (Base Map hanya Admin, CLOSED op terkunci)
        self::assertCanMutateGis('GisPoint', null, ['id_operasi' => $idOperasi]);

        // 4. Validasi Struktur Entitas (points, polygons, patterns, routes)
        $entityKeys = ['points', 'polygons', 'patterns', 'routes'];
        $totalCount = 0;
        foreach ($entityKeys as $key) {
            if (array_key_exists($key, $input)) {
                if (!is_array($input[$key])) {
                    self::error("Data entitas '{$key}' harus berupa array.", 400);
                }
                foreach ($input[$key] as $idx => $item) {
                    if (!is_array($item)) {
                        self::error("Elemen entitas '{$key}' pada indeks {$idx} harus berupa object/array.", 400);
                    }
                }
                $totalCount += count($input[$key]);
            }
        }

        // Dukungan alias pola pencarian jika dikirim dengan key searchPatterns / search_patterns
        if (!array_key_exists('patterns', $input)) {
            foreach (['searchPatterns', 'search_patterns'] as $altKey) {
                if (array_key_exists($altKey, $input)) {
                    if (!is_array($input[$altKey])) {
                        self::error("Data entitas '{$altKey}' harus berupa array.", 400);
                    }
                    foreach ($input[$altKey] as $idx => $item) {
                        if (!is_array($item)) {
                            self::error("Elemen entitas '{$altKey}' pada indeks {$idx} harus berupa object/array.", 400);
                        }
                    }
                    $totalCount += count($input[$altKey]);
                    $input['patterns'] = $input[$altKey];
                    break;
                }
            }
        }

        // 5. Batas Ukuran Batch (1..500)
        if ($totalCount === 0 || $totalCount > 500) {
            self::error("Batch import harus berisi antara 1 dan 500 entitas (diterima {$totalCount}).", 400);
        }

        // 6. Eksekusi Batch Transaksional via GisModel::importBatch
        try {
            $result = GisModel::importBatch($idOperasi, $input);
            self::json([
                'success' => true,
                'id_operasi' => $idOperasi,
                'import_group' => $result['import_group'] ?? null,
                'counts' => $result['counts'],
                'imported' => [
                    'points' => $result['points'],
                    'polygons' => $result['polygons'],
                    'patterns' => $result['patterns'],
                    'routes' => $result['routes']
                ]
            ], 200);
            return true;
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            error_log('QR-SAR GIS Import Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            self::error('Gagal mengimpor data KML/KMZ secara atomik.', 500);
        }

        return true;
    }

    /**
     * Menangani POST /api/gis/rename-import-group dan POST /api/gis/bulk-delete
     */
    private static function handleBulkAndGroupRoute(string $path, string $method, array $input): bool {
        if ($path === '/gis/rename-import-group' && in_array($method, ['POST', 'PUT'], true)) {
            self::requireAuth();
            $rawIdOp = $input['id_operasi'] ?? null;
            $idOperasi = ($rawIdOp !== null && $rawIdOp !== '' && $rawIdOp !== 'basemap' && (int)$rawIdOp > 0)
                ? (int)$rawIdOp
                : null;

            self::assertCanMutateGis('GisPoint', null, ['id_operasi' => $idOperasi]);

            $oldName = trim((string)($input['old_name'] ?? ($input['oldName'] ?? '')));
            $newName = trim((string)($input['new_name'] ?? ($input['newName'] ?? '')));
            try {
                $updated = GisModel::renameImportGroup($idOperasi, $oldName, $newName);
                self::json([
                    'success' => true,
                    'id_operasi' => $idOperasi,
                    'old_name' => $oldName,
                    'new_name' => $newName,
                    'updated' => $updated
                ]);
            } catch (InvalidArgumentException $e) {
                self::error($e->getMessage(), 400);
            }
            return true;
        }

        if ($path === '/gis/bulk-delete' && in_array($method, ['POST', 'DELETE'], true)) {
            self::requireAuth();
            $entityType = strtolower(trim((string)($input['entity_type'] ?? ($input['entityType'] ?? ''))));
            $tableMap = [
                'points' => 'GisPoint',
                'point' => 'GisPoint',
                'polygons' => 'GisPolygon',
                'polygon' => 'GisPolygon',
                'patterns' => 'GisSearchPattern',
                'pattern' => 'GisSearchPattern',
                'search-patterns' => 'GisSearchPattern',
                'routes' => 'GisRoute',
                'route' => 'GisRoute',
            ];
            if (!isset($tableMap[$entityType])) {
                self::error('Tipe entitas bulk-delete tidak valid.', 400);
            }
            $canonicalType = match ($tableMap[$entityType]) {
                'GisPoint' => 'points',
                'GisPolygon' => 'polygons',
                'GisSearchPattern' => 'patterns',
                'GisRoute' => 'routes',
            };
            $table = $tableMap[$entityType];
            $ids = isset($input['ids']) && is_array($input['ids']) ? $input['ids'] : [];
            $cleanIds = array_values(array_unique(array_filter(array_map(fn($v) => trim((string)$v), $ids), fn($v) => $v !== '')));
            if (empty($cleanIds) || count($cleanIds) > 500) {
                self::error('Daftar ID bulk-delete harus berisi 1 hingga 500 ID.', 400);
            }

            self::assertCanBulkDeleteGis($table, $cleanIds);

            try {
                $deleted = GisModel::bulkDelete($canonicalType, $cleanIds);
                self::json([
                    'success' => true,
                    'entity_type' => $canonicalType,
                    'deleted_ids' => $cleanIds,
                    'count' => $deleted
                ]);
            } catch (InvalidArgumentException $e) {
                self::error($e->getMessage(), 400);
            }
            return true;
        }

        return false;
    }

    private static function handlePointsRoute(string $path, string $method, array $input): bool {
        if (($path === '/gis/point' || $path === '/gis/points') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) && $_GET['id_operasi'] !== '' ? (int)$_GET['id_operasi'] : null;
            $includeGlobal = !isset($_GET['include_global']) && !isset($_GET['include_base_map'])
                ? true
                : (($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === '1' || ($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === 'true');
            self::json(['success' => true, 'data' => GisModel::getPoints($idOperasi, $includeGlobal)]);
            return true;
        }

        if (($path === '/gis/point' || $path === '/gis/points') && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            self::assertCanMutateGis('GisPoint', null, $input);
            $id = GisModel::savePoint($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/point(?:s)?/(.+)$#', $path, $m) && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            $targetId = $m[1];
            $input['id'] = $targetId;
            self::assertCanMutateGis('GisPoint', $targetId, $input);
            $id = GisModel::savePoint($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/point(?:s)?/(.+)$#', $path, $m) && $method === 'DELETE') {
            self::requireAuth();
            $targetId = $m[1];
            self::assertCanMutateGis('GisPoint', $targetId, [], true);
            $ok = GisModel::deletePoint($targetId);
            self::json(['success' => $ok]);
            return true;
        }

        return false;
    }

    private static function handleCustomIconsRoute(string $path, string $method, array $input): bool {
        if ($path === '/gis/upload-icon' && $method === 'POST') {
            self::requireAuth();
            self::handleUploadIcon();
            return true;
        }

        if ($path === '/gis/custom-icons' && $method === 'GET') {
            self::requireAuth();
            self::handleGetCustomIcons();
            return true;
        }

        if ($path === '/gis/custom-icons' && $method === 'DELETE') {
            self::requireAuth();
            self::handleDeleteCustomIcon($input);
            return true;
        }

        return false;
    }

    private static function handlePolygonsRoute(string $path, string $method, array $input): bool {
        if (($path === '/gis/polygon' || $path === '/gis/polygons') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) && $_GET['id_operasi'] !== '' ? (int)$_GET['id_operasi'] : null;
            $includeGlobal = !isset($_GET['include_global']) && !isset($_GET['include_base_map'])
                ? true
                : (($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === '1' || ($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === 'true');
            self::json(['success' => true, 'data' => GisModel::getPolygons($idOperasi, $includeGlobal)]);
            return true;
        }

        if (($path === '/gis/polygon' || $path === '/gis/polygons') && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            self::assertCanMutateGis('GisPolygon', null, $input);
            $id = GisModel::savePolygon($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/polygon(?:s)?/(.+)$#', $path, $m) && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            $targetId = $m[1];
            $input['id'] = $targetId;
            self::assertCanMutateGis('GisPolygon', $targetId, $input);
            $id = GisModel::savePolygon($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/polygon(?:s)?/(.+)$#', $path, $m) && $method === 'DELETE') {
            self::requireAuth();
            $targetId = $m[1];
            self::assertCanMutateGis('GisPolygon', $targetId);
            $ok = GisModel::deletePolygon($targetId);
            self::json(['success' => $ok]);
            return true;
        }

        return false;
    }

    private static function handlePatternsRoute(string $path, string $method, array $input): bool {
        if (($path === '/gis/pattern' || $path === '/gis/patterns' || $path === '/gis/search-patterns') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) && $_GET['id_operasi'] !== '' ? (int)$_GET['id_operasi'] : null;
            $includeGlobal = !isset($_GET['include_global']) && !isset($_GET['include_base_map'])
                ? true
                : (($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === '1' || ($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === 'true');
            self::json(['success' => true, 'data' => GisModel::getSearchPatterns($idOperasi, $includeGlobal)]);
            return true;
        }

        if (($path === '/gis/pattern' || $path === '/gis/patterns' || $path === '/gis/search-patterns') && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            self::assertCanMutateGis('GisSearchPattern', null, $input);
            $id = GisModel::saveSearchPattern($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/(?:pattern|search-pattern)(?:s)?/(.+)$#', $path, $m) && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            $targetId = $m[1];
            $input['id'] = $targetId;
            self::assertCanMutateGis('GisSearchPattern', $targetId, $input);
            $id = GisModel::saveSearchPattern($input);
            self::json(['success' => true, 'id' => $id, 'data' => $input]);
            return true;
        }

        if (preg_match('#^/gis/(?:pattern|search-pattern)(?:s)?/(.+)$#', $path, $m) && $method === 'DELETE') {
            self::requireAuth();
            $targetId = $m[1];
            self::assertCanMutateGis('GisSearchPattern', $targetId);
            $ok = GisModel::deleteSearchPattern($targetId);
            self::json(['success' => $ok]);
            return true;
        }

        return false;
    }

    private static function handleRoutesRoute(string $path, string $method, array $input): bool {
        if (($path === '/gis/route' || $path === '/gis/routes') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) && $_GET['id_operasi'] !== '' ? (int)$_GET['id_operasi'] : null;
            $includeGlobal = !isset($_GET['include_global']) && !isset($_GET['include_base_map'])
                ? true
                : (($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === '1' || ($_GET['include_global'] ?? $_GET['include_base_map'] ?? '1') === 'true');
            self::json(['success' => true, 'data' => GisModel::getRoutes($idOperasi, $includeGlobal)]);
            return true;
        }

        if (($path === '/gis/route' || $path === '/gis/routes') && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            self::assertCanMutateGis('GisRoute', null, $input);
            $id = GisModel::saveRoute($input);
            self::json(['success' => true, 'id' => $id]);
            return true;
        }

        if (preg_match('#^/gis/route(?:s)?/(.+)$#', $path, $m) && in_array($method, ['POST', 'PUT'])) {
            self::requireAuth();
            $targetId = $m[1];
            $input['id'] = $targetId;
            self::assertCanMutateGis('GisRoute', $targetId, $input);
            $id = GisModel::saveRoute($input);
            self::json(['success' => true, 'id' => $id]);
            return true;
        }

        if (preg_match('#^/gis/route(?:s)?/(.+)$#', $path, $m) && $method === 'DELETE') {
            self::requireAuth();
            $targetId = $m[1];
            self::assertCanMutateGis('GisRoute', $targetId);
            $ok = GisModel::deleteRoute($targetId);
            self::json(['success' => $ok]);
            return true;
        }

        return false;
    }

    private static function handleGeocode(): void {
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 2) {
            self::json(['success' => true, 'data' => []]);
        }

        $results = [];

        $toDms = fn(float $lat, float $lng): string => GeoHelper::formatDmsPair($lat, $lng);

        // 1. Raw Coordinates
        if (preg_match('/^\s*([+-]?\d+(?:\.\d+)?)[,\s]+([+-]?\d+(?:\.\d+)?)\s*$/', $q, $m)) {
            $lat = (float)$m[1];
            $lng = (float)$m[2];
            if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                self::json([
                    'success' => true,
                    'query' => $q,
                    'count' => 1,
                    'data' => [[
                        'name' => sprintf("Titik Koordinat: %.5f, %.5f", $lat, $lng),
                        'address' => $toDms($lat, $lng),
                        'lat' => $lat,
                        'lng' => $lng,
                        'type' => 'Koordinat GPS',
                        'badge' => 'GPS DD',
                        'icon' => 'crosshair',
                        'dms' => $toDms($lat, $lng)
                    ]]
                ]);
            }
        }

        // DMS parsing
        if (preg_match('#(\d+)[°\s]+(\d+)[\'\s]+(\d+(?:\.\d+)?)["]*\s*([NSEWnsew])[,\s]+(\d+)[°\s]+(\d+)[\'\s]+(\d+(?:\.\d+)?)["]*\s*([NSEWnsew])#u', $q, $dmsM)) {
            $latDeg = (float)$dmsM[1]; $latMin = (float)$dmsM[2]; $latSec = (float)$dmsM[3]; $latDir = strtoupper($dmsM[4]);
            $lngDeg = (float)$dmsM[5]; $lngMin = (float)$dmsM[6]; $lngSec = (float)$dmsM[7]; $lngDir = strtoupper($dmsM[8]);

            $lat = $latDeg + ($latMin / 60) + ($latSec / 3600);
            if ($latDir === 'S') $lat = -$lat;
            $lng = $lngDeg + ($lngMin / 60) + ($lngSec / 3600);
            if ($lngDir === 'W') $lng = -$lng;

            self::json([
                'success' => true,
                'query' => $q,
                'count' => 1,
                'data' => [[
                    'name' => sprintf("Titik Koordinat DMS: %.5f, %.5f", $lat, $lng),
                    'address' => $toDms($lat, $lng),
                    'lat' => $lat,
                    'lng' => $lng,
                    'type' => 'Koordinat GPS',
                    'badge' => 'GPS DMS',
                    'icon' => 'crosshair',
                    'dms' => $toDms($lat, $lng)
                ]]
            ]);
        }

        // 2. MySQL GisPoint for saved plotting points
        try {
            $db = getDB();
            $likeParam = '%' . $q . '%';
            $stmtGis = $db->prepare("
                SELECT COALESCE(NULLIF(label, ''), NULLIF(category, 'Tanpa Kategori'), 'Titik Plotting SAR') as name, COALESCE(NULLIF(description, ''), 'Titik Plotting SAR') as address, lat, lng, pointType as type
                FROM GisPoint
                WHERE (label LIKE :q1 OR description LIKE :q2 OR category LIKE :q3)
                LIMIT 8
            ");
            $stmtGis->execute([':q1' => $likeParam, ':q2' => $likeParam, ':q3' => $likeParam]);
            $gisRows = $stmtGis->fetchAll();

            foreach ($gisRows as $row) {
                if (!empty($row['lat']) && !empty($row['lng'])) {
                    $lat = (float)$row['lat'];
                    $lng = (float)$row['lng'];
                    $results[] = [
                        'name' => $row['name'],
                        'address' => $row['address'] ?: 'Titik Plotting SAR Database',
                        'lat' => $lat,
                        'lng' => $lng,
                        'type' => 'Titik Plotting SAR',
                        'badge' => 'PLOT SAR',
                        'icon' => 'map-pin',
                        'dms' => $toDms($lat, $lng)
                    ];
                }
            }
        } catch (Throwable $e) {}

        // 3 & 4. External Geocoding (ArcGIS + Photon fallback) with 7-day local disk cache
        $geoCacheDir = (defined('STORAGE_DIR') ? STORAGE_DIR : (ROOT_DIR . '/storage')) . '/cache/geocode';
        $geoCacheFile = $geoCacheDir . '/' . md5(mb_strtolower($q, 'UTF-8')) . '.json';
        $extItems = null;

        if (is_file($geoCacheFile) && (time() - (int)@filemtime($geoCacheFile) < 604800)) {
            $cachedJson = @file_get_contents($geoCacheFile);
            if (is_string($cachedJson) && $cachedJson !== '') {
                $decoded = json_decode($cachedJson, true);
                if (is_array($decoded)) {
                    $extItems = $decoded;
                }
            }
        }

        if ($extItems === null) {
            $extItems = [];

            // 3. ArcGIS World Geocoding
            try {
                $url = "https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates?" . http_build_query([
                    'f' => 'json',
                    'singleLine' => $q,
                    'countryCode' => 'IDN',
                    'maxLocations' => 8,
                    'outFields' => 'Match_addr,Addr_type,Type,City,Subregion,Region'
                ]);
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 3,
                        'header' => "User-Agent: QRSAR-Basarnas/2.0\r\nAccept: application/json\r\n"
                    ]
                ]);
                $json = @file_get_contents($url, false, $ctx);
                if ($json) {
                    $res = json_decode($json, true);
                    if (!empty($res['candidates'])) {
                        foreach ($res['candidates'] as $c) {
                            $lat = (float)($c['location']['y'] ?? 0);
                            $lng = (float)($c['location']['x'] ?? 0);
                            if ($lat == 0 && $lng == 0) continue;

                            $addr = $c['address'] ?? '';
                            $parts = explode(',', $addr);
                            $name = trim($parts[0]);
                            $sub = trim(implode(', ', array_slice($parts, 1))) ?: $addr;

                            $type = $c['attributes']['Type'] ?? $c['attributes']['Addr_type'] ?? 'Lokasi';
                            $extItems[] = [
                                'name' => $name,
                                'address' => $sub,
                                'lat' => $lat,
                                'lng' => $lng,
                                'type' => $type,
                                'badge' => 'MAPS',
                                'icon' => 'map-pin',
                                'dms' => $toDms($lat, $lng)
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {}

            // 4. Photon OSM API fallback
            if (count($results) + count($extItems) < 5) {
                try {
                    $url = "https://photon.komoot.io/api/?" . http_build_query([
                        'q' => $q,
                        'limit' => 6
                    ]);
                    $ctx = stream_context_create([
                        'http' => [
                            'timeout' => 3,
                            'header' => "User-Agent: QRSAR-Basarnas/2.0\r\nAccept: application/json\r\n"
                        ]
                    ]);
                    $json = @file_get_contents($url, false, $ctx);
                    if ($json) {
                        $res = json_decode($json, true);
                        if (!empty($res['features'])) {
                            foreach ($res['features'] as $f) {
                                $props = $f['properties'] ?? [];
                                $coords = $f['geometry']['coordinates'] ?? [];
                                if (empty($coords) || count($coords) < 2) continue;
                                $lng = (float)$coords[0];
                                $lat = (float)$coords[1];

                                $name = $props['name'] ?? '';
                                if (!$name) continue;

                                $addrParts = array_filter([
                                    $props['district'] ?? null,
                                    $props['city'] ?? $props['county'] ?? null,
                                    $props['state'] ?? null,
                                    $props['country'] ?? null
                                ]);
                                $sub = implode(', ', $addrParts) ?: 'Indonesia';

                                $extItems[] = [
                                    'name' => $name,
                                    'address' => $sub,
                                    'lat' => $lat,
                                    'lng' => $lng,
                                    'type' => $props['type'] ?? 'Wilayah',
                                    'badge' => 'GEODATA',
                                    'icon' => 'navigation',
                                    'dms' => $toDms($lat, $lng)
                                ];
                            }
                        }
                    }
                } catch (Throwable $e) {}
            }

            if (!empty($extItems)) {
                if (!is_dir($geoCacheDir)) {
                    @mkdir($geoCacheDir, 0755, true);
                }
                @file_put_contents($geoCacheFile, json_encode($extItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }

        foreach ($extItems as $ext) {
            $lat = (float)($ext['lat'] ?? 0);
            $lng = (float)($ext['lng'] ?? 0);
            $isDup = false;
            foreach ($results as $r) {
                if (abs($r['lat'] - $lat) < 0.0005 && abs($r['lng'] - $lng) < 0.0005) {
                    $isDup = true;
                    break;
                }
            }
            if (!$isDup) {
                $results[] = $ext;
            }
        }

        self::json(['success' => true, 'query' => $q, 'count' => count($results), 'data' => array_slice($results, 0, 10)]);
    }

    private static function handleUploadIcon(): void {
        if (!empty($_FILES['icon']) && $_FILES['icon']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['icon'];

            if ($file['size'] > 2 * 1024 * 1024) {
                self::error('Ukuran file ikon terlalu besar (Maksimal 2 MB).', 400);
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['png', 'jpg', 'jpeg', 'svg', 'webp'];
            if (!in_array($ext, $allowed, true)) {
                self::error('Format file tidak didukung (Gunakan PNG, JPG, JPEG, SVG, WebP).', 400);
            }

            if ($ext === 'svg') {
                $svgContent = file_get_contents($file['tmp_name']);
                if ($svgContent !== false && preg_match('/<script|javascript:|data:text\/html|\bon[a-z]+\s*=|<iframe|<embed|<object|<foreignobject/i', $svgContent)) {
                    self::error('Berkas SVG ditolak: Terdeteksi skrip atau tag tidak aman.', 400);
                }
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $validMimes = ['image/png', 'image/jpeg', 'image/webp'];
                if (!in_array($mime, $validMimes, true)) {
                    self::error('MIME type gambar tidak valid atau berkas rusak.', 400);
                }
            }

            $targetDir = ROOT_DIR . '/uploads/icons';
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            $filename = 'icon_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $targetDir . '/' . $filename;
            if (move_uploaded_file($file['tmp_name'], $dest)) {
                $appRootUrl = preg_replace('#/api/?$#i', '', BASE_URL);
                $url = $appRootUrl . '/uploads/icons/' . $filename;
                self::json(['success' => true, 'url' => $url, 'filename' => $filename]);
            }
        }
        self::error('Gagal mengunggah file ikon.', 400);
    }

    private static function handleGetCustomIcons(): void {
        $targetDir = ROOT_DIR . '/uploads/icons';
        $icons = [];
        $appRootUrl = preg_replace('#/api/?$#i', '', BASE_URL);

        if (is_dir($targetDir)) {
            $files = scandir($targetDir);
            foreach ($files as $f) {
                if ($f === '.' || $f === '..' || $f === 'index.php') continue;
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'svg', 'webp'], true)) continue;
                $filePath = $targetDir . '/' . $f;
                $icons[] = [
                    'name' => $f,
                    'filename' => $f,
                    'url' => $appRootUrl . '/uploads/icons/' . $f,
                    'time' => filemtime($filePath) ?: 0
                ];
            }
        }

        usort($icons, fn($a, $b) => ($b['time'] ?? 0) <=> ($a['time'] ?? 0));
        self::json([
            'success' => true,
            'icons' => $icons,
            'data' => $icons
        ]);
    }

    private static function handleDeleteCustomIcon(array $input): void {
        if (!AuthHelper::isAdmin()) {
            self::error('Akses ditolak: Hanya Administrator yang berwenang menghapus aset logo/ikon kustom.', 403);
        }
        $filename = trim((string)($input['filename'] ?? ''));
        if ($filename === '' || !preg_match('/^icon_\d+_[0-9a-f]{8}\.(png|jpe?g|svg|webp)$/i', $filename)) {
            self::error('Nama berkas ikon tidak valid.', 400);
        }
        try {
            $db = getDB();
            $escapedFilename = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filename);
            $stmt = $db->prepare("UPDATE GisPoint SET customIconUrl = NULL, pointType = 'pin_umum' WHERE customIconUrl LIKE :pattern ESCAPE '!'");
            $stmt->execute([':pattern' => '%uploads/icons/' . $escapedFilename]);
        } catch (Throwable) {}

        $baseDir = realpath(ROOT_DIR . '/uploads/icons');
        if ($baseDir !== false) {
            $filePath = realpath($baseDir . '/' . $filename);
            if ($filePath !== false && str_starts_with($filePath, $baseDir . DIRECTORY_SEPARATOR) && is_file($filePath)) {
                @unlink($filePath);
            }
        }

        self::json(['success' => true, 'message' => 'Logo kustom berhasil dihapus dari galeri dan dilepas dari titik peta.']);
    }

    private static function handleSnapshotsRoute(string $path, string $method, array $input): bool {
        if (($path === '/gis/snapshot' || $path === '/gis/snapshots') && $method === 'GET') {
            self::requireAuth();
            $idOperasi = isset($_GET['id_operasi']) ? (int)$_GET['id_operasi'] : 0;
            $jenisDokumen = isset($_GET['jenis_dokumen']) ? trim((string)$_GET['jenis_dokumen']) : '';
            $idReferensi = isset($_GET['id_referensi']) && $_GET['id_referensi'] !== '' ? (int)$_GET['id_referensi'] : null;

            if ($idOperasi <= 0) {
                self::json(['success' => true, 'data' => [], 'renops_list' => []]);
                return true;
            }

            if ($jenisDokumen !== '') {
                $snap = DokumenPetaSnapshotModel::getSnapshot($idOperasi, $jenisDokumen, $idReferensi);
                self::json(['success' => true, 'data' => $snap]);
                return true;
            }

            $all = DokumenPetaSnapshotModel::getAllByOperasi($idOperasi);

            $renopsList = [];
            foreach (RenopsModel::getByOperasiId($idOperasi) as $r) {
                $renopsList[] = [
                    'id_renops' => (int)$r['id_renops'],
                    'hari_ke' => $r['hari_ke'] ?? 'H.1',
                    'tanggal_laporan' => $r['tanggal_laporan'] ?? ''
                ];
            }

            self::json([
                'success' => true,
                'data' => [
                    'snapshots' => $all,
                    'renops_list' => $renopsList
                ],
                'snapshots' => $all,
                'renops_list' => $renopsList
            ]);
            return true;
        }

        if (($path === '/gis/snapshot' || $path === '/gis/snapshots') && in_array($method, ['POST', 'PUT'], true)) {
            self::requireAuth();
            $idOperasi = isset($input['id_operasi']) && $input['id_operasi'] !== '' ? (int)$input['id_operasi'] : 0;
            if ($idOperasi > 0) {
                $ops = OperasiModel::getById($idOperasi);
                if (!$ops) {
                    self::error('Data Operasi SAR tidak ditemukan.', 404);
                }
                if (($ops['status'] ?? '') === 'CLOSED') {
                    self::error('Operasi SAR telah berstatus DITUTUP (CLOSED). Cuplikan peta resmi terkunci.', 403);
                }
            }
            try {
                $saved = DokumenPetaSnapshotModel::saveSnapshot($input);
                self::json([
                    'success' => true,
                    'message' => 'Cuplikan peta 16:9 beserta keterangan komponen berhasil disimpan untuk dokumen cetak.',
                    'data' => $saved
                ]);
            } catch (InvalidArgumentException $e) {
                self::error($e->getMessage(), 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                self::error('Gagal menyimpan cuplikan peta: ' . $e->getMessage(), 500, 'SNAPSHOT_SAVE_FAILED');
            }
            return true;
        }

        if (preg_match('#^/gis/snapshot(?:s)?/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::requireAuth();
            if (!AuthHelper::canDelete('gis')) {
                self::error('Akses ditolak: Anda tidak memiliki izin menghapus cuplikan peta.', 403);
            }
            $idSnap = (int)$m[1];
            $existing = DokumenPetaSnapshotModel::getById($idSnap);
            if (!$existing) {
                self::error('Cuplikan peta tidak ditemukan.', 404);
            }
            if (empty($existing['id_operasi'])) {
                if (!AuthHelper::isAdmin()) {
                    self::error('Akses ditolak: Hanya Administrator yang berwenang menghapus cuplikan peta global.', 403);
                }
            } else {
                $ops = OperasiModel::getById((int)$existing['id_operasi']);
                if ($ops && ($ops['status'] ?? '') === 'CLOSED') {
                    self::error('Operasi SAR telah berstatus DITUTUP (CLOSED). Cuplikan peta resmi terkunci.', 403);
                }
            }
            $ok = DokumenPetaSnapshotModel::deleteSnapshot($idSnap);
            self::json(['success' => $ok]);
            return true;
        }

        if ($path === '/gis/tile-proxy' && $method === 'GET') {
            self::requireAuth();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $tileUrl = trim((string)($_GET['url'] ?? ''));
            if (!self::isAllowedTileUrl($tileUrl)) {
                http_response_code(400);
                exit;
            }

            // Disk cache lookup in storage/cache/tiles/
            $cacheKey = md5($tileUrl);
            $cacheDir = (defined('STORAGE_DIR') ? STORAGE_DIR : (ROOT_DIR . '/storage')) . '/cache/tiles';
            $cacheFile = $cacheDir . '/' . $cacheKey . '.img';

            if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 604800)) {
                $imgBytes = @file_get_contents($cacheFile);
                $cachedMime = $imgBytes !== false ? self::detectValidTileMime($imgBytes) : null;
                if ($cachedMime !== null) {
                    header('Content-Type: ' . $cachedMime);
                    header('X-Content-Type-Options: nosniff');
                    header('Cache-Control: public, max-age=604800, immutable');
                    header('Access-Control-Allow-Origin: *');
                    echo $imgBytes;
                    exit;
                }
                @unlink($cacheFile);
            }

            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => 5,
                    'follow_location' => 0,
                    'max_redirects' => 0,
                    'header' => "User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) QR-SAR-GIS/2.5\r\n"
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true
                ]
            ]);
            $imgBytes = @file_get_contents($tileUrl, false, $ctx, 0, 5242880);
            $mime = $imgBytes !== false ? self::detectValidTileMime($imgBytes) : null;
            if ($mime === null) {
                http_response_code(404);
                exit;
            }

            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            @file_put_contents($cacheFile, $imgBytes);

            header('Content-Type: ' . $mime);
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: public, max-age=604800, immutable');
            header('Access-Control-Allow-Origin: *');
            echo $imgBytes;
            exit;
        }

        return false;
    }

    public static function isAllowedTileUrl(string $tileUrl): bool {
        if ($tileUrl === '' || preg_match('/[\x00-\x1F\x7F\s]/', $tileUrl)) {
            return false;
        }
        $parsed = parse_url($tileUrl);
        if (!is_array($parsed)) {
            return false;
        }
        if (strtolower((string)($parsed['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['fragment'])) {
            return false;
        }
        if (isset($parsed['port']) && (int)$parsed['port'] !== 443) {
            return false;
        }
        $host = strtolower((string)($parsed['host'] ?? ''));
        $allowedHosts = [
            'mt0.google.com', 'mt1.google.com', 'mt2.google.com', 'mt3.google.com',
            'tile.openstreetmap.org', 'a.tile.openstreetmap.org', 'b.tile.openstreetmap.org', 'c.tile.openstreetmap.org',
            'server.arcgisonline.com'
        ];
        if (!in_array($host, $allowedHosts, true)) {
            return false;
        }
        $urlPath = (string)($parsed['path'] ?? '');
        return $urlPath !== '' && str_starts_with($urlPath, '/') && !str_contains($urlPath, '..');
    }

    public static function detectValidTileMime(string $bytes): ?string {
        $len = strlen($bytes);
        if ($len < 32 || $len > 2097152) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        $mime = is_array($info) ? strtolower((string)($info['mime'] ?? '')) : '';
        return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true) ? $mime : null;
    }

    /**
     * Memverifikasi hak akses modifikasi data GIS:
     * - Master data spasial global (id_operasi === null) hanya boleh dibuat/diubah/dihapus oleh Administrator.
     * - Operasi SAR yang berstatus 'CLOSED' terkunci untuk seluruh modifikasi data spasial (tambah/edit/hapus).
     *
     * @param string $table Nama tabel GIS (GisPoint, GisPolygon, GisSearchPattern, GisRoute)
     * @param string|null $id ID target jika operasi update/delete
     * @param array $input Payload input jika operasi create/update
     */
    private static function assertCanMutateGis(string $table, ?string $id = null, array $input = [], bool $isDelete = false): void {
        $targetId = $id ?? ($input['id'] ?? null);
        $db = getDB();
        $existingRow = null;
        if (!empty($targetId)) {
            $cols = $table === 'GisPoint' ? 'id, id_operasi, category' : 'id, id_operasi';
            $stmt = $db->prepare("SELECT {$cols} FROM `{$table}` WHERE id = :id");
            $stmt->execute([':id' => $targetId]);
            $existingRow = $stmt->fetch();
        }

        $checkedOpStatus = [];

        // 1. Jika rekaman sudah ada di DB, periksa kepemilikan, proteksi kategori, & status operasi asalnya lebih dulu
        // agar rekaman global, kategori terlindungi, atau milik operasi CLOSED tidak bisa dibajak lewat spoofing id_operasi
        if ($existingRow) {
            if ($table === 'GisPoint' && !AuthHelper::isAdmin() && self::isProtectedPointCategory($existingRow['category'] ?? null)) {
                if ($isDelete) {
                    self::error('Akses ditolak: Titik kategori Pangkalan SAR dan Dermaga SAR hanya dapat dihapus oleh Administrator.', 403);
                }
                if (array_key_exists('category', $input) && !self::isProtectedPointCategory((string)$input['category'])) {
                    self::error('Akses ditolak: Kategori titik Pangkalan SAR dan Dermaga SAR tidak dapat diubah oleh User.', 403);
                }
            }

            if ($existingRow['id_operasi'] === null) {
                if (!AuthHelper::isAdmin()) {
                    self::error('Akses ditolak: Hanya Administrator yang berwenang menambah, mengubah, atau menghapus data master spasial global.', 403);
                }
            } else {
                $existingOpId = (int)$existingRow['id_operasi'];
                $existingStatus = OperasiModel::getStatusById($existingOpId);
                $checkedOpStatus[$existingOpId] = $existingStatus;
                if ($existingStatus === 'CLOSED') {
                    self::error('Operasi SAR telah berstatus DITUTUP (CLOSED). Data spasial terkait operasi ini terkunci.', 403);
                }
            }
        } elseif ($table === 'GisPoint' && !AuthHelper::isAdmin() && self::isProtectedPointCategory((string)($input['category'] ?? ''))) {
            self::error('Akses ditolak: Hanya Administrator yang berwenang membuat titik baru kategori Pangkalan SAR dan Dermaga SAR.', 403);
        }

        // 2. Tentukan id_operasi sasaran
        $idOperasi = null;
        if (array_key_exists('id_operasi', $input)) {
            $idOperasi = ($input['id_operasi'] !== '' && $input['id_operasi'] !== null) ? (int)$input['id_operasi'] : null;
        } elseif ($existingRow && $existingRow['id_operasi'] !== null) {
            $idOperasi = (int)$existingRow['id_operasi'];
        }

        if ($idOperasi === null) {
            if (!AuthHelper::isAdmin()) {
                self::error('Akses ditolak: Hanya Administrator yang berwenang menambah, mengubah, atau menghapus data master spasial global.', 403);
            }
            return;
        }

        // 3. Validasi operasi SAR sasaran harus nyata dan belum CLOSED (tanpa query ulang bila sama)
        $status = array_key_exists($idOperasi, $checkedOpStatus)
            ? $checkedOpStatus[$idOperasi]
            : OperasiModel::getStatusById($idOperasi);
        if ($status === null) {
            self::error('Data Operasi SAR tidak ditemukan.', 404);
        }
        if ($status === 'CLOSED') {
            self::error('Operasi SAR telah berstatus DITUTUP (CLOSED). Data spasial terkait operasi ini terkunci.', 403);
        }
    }

    /**
     * Verifikasi hak akses & status operasi secara batch untuk POST /api/gis/bulk-delete (maks 2 query SQL).
     *
     * @param string   $table Nama tabel GIS terwhitelist
     * @param string[] $ids   Daftar ID yang akan dihapus
     */
    private static function assertCanBulkDeleteGis(string $table, array $ids): void {
        if (empty($ids)) {
            return;
        }
        $db = getDB();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cols = $table === 'GisPoint' ? 'id, id_operasi, category' : 'id, id_operasi';
        $stmt = $db->prepare("SELECT {$cols} FROM `{$table}` WHERE id IN ({$placeholders})");
        $stmt->execute(array_values($ids));

        $foundOpById = [];
        $foundCatById = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rowId = (string)$row['id'];
            $foundOpById[$rowId] = $row['id_operasi'] === null ? null : (int)$row['id_operasi'];
            if ($table === 'GisPoint') {
                $foundCatById[$rowId] = (string)($row['category'] ?? '');
            }
        }

        $isAdmin = AuthHelper::isAdmin();
        $opIds = [];
        foreach ($ids as $id) {
            $idStr = (string)$id;
            if (!$isAdmin && $table === 'GisPoint' && array_key_exists($idStr, $foundCatById) && self::isProtectedPointCategory($foundCatById[$idStr])) {
                self::error('Akses ditolak: Titik kategori Pangkalan SAR dan Dermaga SAR hanya dapat dihapus oleh Administrator.', 403);
            }
            if (!array_key_exists($idStr, $foundOpById) || $foundOpById[$idStr] === null) {
                if (!$isAdmin) {
                    self::error('Akses ditolak: Hanya Administrator yang berwenang menambah, mengubah, atau menghapus data master spasial global.', 403);
                }
                continue;
            }
            $opIds[$foundOpById[$idStr]] = true;
        }

        if (empty($opIds)) {
            return;
        }

        $uniqueOpIds = array_keys($opIds);
        $statuses = OperasiModel::getStatusesByIds($uniqueOpIds);
        foreach ($uniqueOpIds as $opId) {
            if (!array_key_exists($opId, $statuses)) {
                self::error('Data Operasi SAR tidak ditemukan.', 404);
            }
            if ($statuses[$opId] === 'CLOSED') {
                self::error('Operasi SAR telah berstatus DITUTUP (CLOSED). Data spasial terkait operasi ini terkunci.', 403);
            }
        }
    }
}
