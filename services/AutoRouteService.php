<?php
/**
 * QR-SAR - Hybrid Land + Sea Automatic Routing Orchestrator (Opsi A)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Combines:
 *  - Land routing: Server-side OSRM public proxy + Valhalla fallback + 24h disk cache
 *  - Sea routing: Local offline SeaRouterService (Sultra bitmask + Weighted A* + Supercover LOS)
 *  - Hybrid routing (Opsi A default): Origin -> nearest Dermaga SAR / coastal launch -> Sea -> LKP
 *    with dropdown override to any Dermaga SAR or "coastal_near_lkp" (Rubber Boat via road).
 */

declare(strict_types=1);

class AutoRouteService {
    private const HTTP_TIMEOUT_SECONDS = 4;
    private const CACHE_TTL_SECONDS = 86400; // 24 hours
    private const MAX_ROAD_SNAP_KM = 3.0;
    private const MAX_PIER_SEARCH_KM = 60.0;
    private const MICRO_LAND_THRESHOLD_KM = 0.3;
    private const SIMPLIFY_TOLERANCE_DEG = 0.0001; // ~11 m

    /** Optional cache directory override (used by unit tests to isolate disk cache from production). */
    private static ?string $cacheDirOverride = null;

    public static function setCacheDirOverride(?string $dir): void {
        self::$cacheDirOverride = ($dir !== null && trim($dir) !== '') ? rtrim($dir, '/\\') : null;
    }

    /**
     * Calculate an automatic land, sea, or hybrid route between origin and destination (LKP).
     *
     * @param array $request
     * @param callable|null $httpFetcher Optional injectable HTTP client fn(string $url, string $method='GET', ?string $body=null): ?string
     * @return array
     */
    public static function calculate(array $request, ?callable $httpFetcher = null): array {
        require_once dirname(__DIR__) . '/helpers/GeoHelper.php';

        $origin = self::parseEndpoint($request['origin'] ?? null, 'origin', 'Pangkalan Asal');
        $dest = self::parseEndpoint($request['destination'] ?? null, 'destination', 'LKP');

        $pref = strtolower(trim((string)($request['preference'] ?? 'auto')));
        if (!in_array($pref, ['auto', 'land', 'sea', 'hybrid'], true)) {
            $pref = 'auto';
        }
        $transitionId = isset($request['transition_point_id']) && trim((string)$request['transition_point_id']) !== ''
            ? trim((string)$request['transition_point_id'])
            : null;

        // Identical or < 50m endpoints: immediate 0 km response without external I/O
        $directDist = GeoHelper::calculateDistanceHaversine($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng']);
        if ($directDist['kmRaw'] < 0.05) {
            return self::buildFinalResponse(
                'auto_land',
                'Rute Langsung',
                [['type' => 'land', 'points' => [$origin, $dest]]],
                [
                    ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
                    ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
                ],
                null,
                [],
                'local',
                false,
                null
            );
        }

        $inBoundsOrigin = SeaRouterService::isInBounds($origin['lat'], $origin['lng']);
        $inBoundsDest = SeaRouterService::isInBounds($dest['lat'], $dest['lng']);
        $originIsSea = $inBoundsOrigin && SeaRouterService::isSea($origin['lat'], $origin['lng']);
        $destIsSea = $inBoundsDest && SeaRouterService::isSea($dest['lat'], $dest['lng']);

        $availableTransitions = self::discoverTransitions($origin['lat'], $origin['lng']);

        $originCat = strtolower(trim((string)($origin['category'] ?? '')));
        $originNameLower = strtolower($origin['name']);
        $originIsDermaga = in_array($originCat, ['dermaga sar', 'dermaga', 'pelabuhan'], true)
            || str_contains($originCat, 'dermaga')
            || str_contains($originCat, 'pelabuhan')
            || str_contains($originNameLower, 'dermaga')
            || str_contains($originNameLower, 'pelabuhan');
        $originNearSea = $inBoundsOrigin ? SeaRouterService::findNearestSeaPoint($origin['lat'], $origin['lng'], 8) : null;

        // If a land SAR base (Kantor SAR / POS SAR / Unit Siaga) has a distinct official Dermaga SAR / Pelabuhan
        // within 60 km (>= 300 m away), do NOT bypass Hybrid via micro-waterfront snap — depart via the official pier!
        $hasNearbyOfficialPier = false;
        if (!$originIsDermaga) {
            foreach ($availableTransitions as $tr) {
                if (($tr['source'] ?? '') === 'dermaga_sar' && isset($tr['lat'], $tr['lng'])) {
                    $pierDistKm = GeoHelper::calculateDistanceHaversine(
                        $origin['lat'],
                        $origin['lng'],
                        (float)$tr['lat'],
                        (float)$tr['lng']
                    )['kmRaw'];
                    if ($pierDistKm >= self::MICRO_LAND_THRESHOLD_KM) {
                        $hasNearbyOfficialPier = true;
                        break;
                    }
                }
            }
        }

        $originAtWaterfront = $originIsDermaga
            || (!$hasNearbyOfficialPier && ($originIsSea || ($originNearSea !== null && $originNearSea['distanceKm'] <= self::MICRO_LAND_THRESHOLD_KM)));

        // Explicit preference: SEA
        if ($pref === 'sea') {
            if (!$inBoundsOrigin || !$inBoundsDest) {
                $seaRes = SeaRouterService::route($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 8);
                return self::buildSeaOnlyResponse($origin, $dest, $seaRes, $availableTransitions);
            }
            if (!$originAtWaterfront && $originNearSea === null) {
                return self::buildHybridRoute(
                    $origin,
                    $dest,
                    $destIsSea,
                    $availableTransitions,
                    $transitionId,
                    $httpFetcher,
                    'Pangkalan asal berada di daratan — rute otomatis dialihkan ke Hybrid (Darat → Laut).'
                );
            }
            $seaRes = SeaRouterService::route($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 8);
            return self::buildSeaOnlyResponse($origin, $dest, $seaRes, $availableTransitions);
        }

        // Explicit preference: HYBRID
        if ($pref === 'hybrid') {
            return self::buildHybridRoute(
                $origin,
                $dest,
                $destIsSea,
                $availableTransitions,
                $transitionId,
                $httpFetcher,
                null
            );
        }

        // Explicit preference: LAND
        if ($pref === 'land') {
            $road = self::fetchRoadRoute($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], $httpFetcher);
            if ($road['ok'] && !$destIsSea && ($road['endSnapKm'] <= self::MAX_ROAD_SNAP_KM)) {
                $ferryWarn = !empty($road['hasFerry'])
                    ? 'Rute darat ini melewati penyeberangan feri — gunakan mode Otomatis atau Hybrid untuk jalur kapal SAR.'
                    : null;
                return self::buildLandOnlyResponse($origin, $dest, $road, $availableTransitions, $ferryWarn);
            }
            $warning = $destIsSea
                ? 'LKP berada di perairan — gunakan mode Otomatis atau Hybrid untuk jalur laut.'
                : ($road['warning'] ?? 'Rute darat tidak tersedia untuk koordinat ini — menggunakan garis lurus.');
            if ($road['ok'] && count($road['points']) >= 2) {
                $pts = $road['points'];
                $last = $pts[count($pts) - 1];
                if (GeoHelper::calculateDistanceHaversine($last['lat'], $last['lng'], $dest['lat'], $dest['lng'])['kmRaw'] > 0.05) {
                    $pts[] = ['lat' => $dest['lat'], 'lng' => $dest['lng']];
                }
                return self::buildFinalResponse(
                    'auto_land',
                    'Darat (Jalan Raya — Terbatas)',
                    [['type' => 'land', 'points' => $pts]],
                    [
                        ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
                        ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
                    ],
                    null,
                    $availableTransitions,
                    $road['provider'],
                    true,
                    $warning
                );
            }
            return self::buildDegradedDirectResponse($origin, $dest, 'auto_land', $availableTransitions, $warning);
        }

        // === AUTOMATIC MODE (preference === 'auto') ===

        // Case 2: Waterfront / Sea Origin & Sea Destination -> pure local Sea Route (0 HTTP calls)
        if ($originAtWaterfront && $destIsSea) {
            $seaRes = SeaRouterService::route($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 8);
            return self::buildSeaOnlyResponse($origin, $dest, $seaRes, $availableTransitions);
        }

        // Case 3: Inland Origin & Sea Destination -> Hybrid (Land -> Sea)
        if (!$originAtWaterfront && $destIsSea) {
            return self::buildHybridRoute(
                $origin,
                $dest,
                true,
                $availableTransitions,
                $transitionId,
                $httpFetcher,
                null
            );
        }

        // Case 1: Both Origin & Destination on Land (or out of sea bounds)
        $road = self::fetchRoadRoute($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], $httpFetcher);
        if ($road['ok'] && empty($road['hasFerry']) && $road['endSnapKm'] <= self::MAX_ROAD_SNAP_KM) {
            return self::buildLandOnlyResponse($origin, $dest, $road, $availableTransitions, null);
        }

        // If OSRM returned NoRoute, required a sea ferry (e.g. Wawonii, Muna, Buton, Wakatobi), or huge snap distance:
        // Escalate automatically to Hybrid (Land -> Sea -> Land)!
        if (($road['noRoute'] ?? false) || !empty($road['hasFerry']) || ($road['ok'] && $road['endSnapKm'] > self::MAX_ROAD_SNAP_KM)) {
            if ($inBoundsOrigin && $inBoundsDest) {
                return self::buildHybridRoute(
                    $origin,
                    $dest,
                    false,
                    $availableTransitions,
                    $transitionId,
                    $httpFetcher,
                    null
                );
            }
        }

        // Offline / server timeout fallback on land-to-land route
        $warn = $road['warning'] ?? 'Server peta jalan sedang offline/lambat — menggunakan garis lurus.';
        return self::buildDegradedDirectResponse($origin, $dest, 'auto_land', $availableTransitions, $warn);
    }

    private static function parseEndpoint(mixed $raw, string $field, string $defaultName): array {
        if (!is_array($raw) || !isset($raw['lat'], $raw['lng']) || !is_numeric($raw['lat']) || !is_numeric($raw['lng'])) {
            throw new InvalidArgumentException("Koordinat {$field} tidak valid atau belum lengkap.");
        }
        $lat = (float)$raw['lat'];
        $lng = (float)$raw['lng'];
        if (!is_finite($lat) || !is_finite($lng) || $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            throw new InvalidArgumentException("Koordinat {$field} di luar rentang geografis valid.");
        }
        $name = trim((string)($raw['name'] ?? $raw['label'] ?? ''));
        return [
            'lat' => $lat,
            'lng' => $lng,
            'name' => $name !== '' ? $name : $defaultName,
            'category' => trim((string)($raw['category'] ?? '')),
        ];
    }

    /**
     * Discover registered Dermaga SAR / Pelabuhan / coastal SAR bases within 60 km of origin,
     * prioritizing Dermaga SAR / Pelabuhan first (Opsi A), plus always offering coastal_near_lkp.
     */
    private static function discoverTransitions(float $originLat, float $originLng): array {
        $candidates = [];
        try {
            if (class_exists('GisModel')) {
                $globalPoints = GisModel::getPoints(null, true);
                foreach ($globalPoints as $pt) {
                    if (!empty($pt['id_operasi'])) {
                        continue;
                    }
                    $lat = (float)($pt['lat'] ?? 0);
                    $lng = (float)($pt['lng'] ?? 0);
                    if ($lat == 0.0 && $lng == 0.0) {
                        continue;
                    }
                    $cat = strtolower(trim((string)($pt['category'] ?? '')));
                    $pType = strtolower(trim((string)($pt['pointType'] ?? '')));
                    $label = trim((string)($pt['label'] ?? 'Dermaga SAR'));

                    $isOfficialPier = in_array($cat, ['dermaga sar', 'dermaga', 'pelabuhan'], true)
                        || in_array($pType, ['dermaga', 'pelabuhan'], true);
                    $isCoastalPos = !$isOfficialPier
                        && in_array($cat, ['pos sar', 'unit siaga sar'], true)
                        && SeaRouterService::findNearestSeaPoint($lat, $lng, 3) !== null;

                    if (!$isOfficialPier && !$isCoastalPos) {
                        continue;
                    }

                    $distKm = GeoHelper::calculateDistanceHaversine($originLat, $originLng, $lat, $lng)['kmRaw'];
                    if ($distKm > self::MAX_PIER_SEARCH_KM) {
                        continue;
                    }
                    // Exclude origin's own land Pos SAR / Unit Siaga point from transition candidates
                    if ($isCoastalPos && $distKm < 0.1) {
                        continue;
                    }

                    $candidates[] = [
                        'id' => (string)($pt['id'] ?? ('tr-' . md5($label))),
                        'label' => $label,
                        'lat' => $lat,
                        'lng' => $lng,
                        'source' => $isOfficialPier ? 'dermaga_sar' : 'coastal_base',
                        '_tier' => $isOfficialPier ? 0 : 1,
                        '_dist' => $distKm,
                    ];
                }
            }
        } catch (Throwable $e) {
            // Non-fatal: fallback to coastline auto-discovery
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['_tier'] !== $b['_tier']) {
                return $a['_tier'] <=> $b['_tier'];
            }
            return $a['_dist'] <=> $b['_dist'];
        });

        $out = [];
        foreach ($candidates as $c) {
            unset($c['_tier'], $c['_dist']);
            $out[] = $c;
        }

        $out[] = [
            'id' => 'coastal_near_lkp',
            'label' => 'Pesisir Terdekat LKP (Via Darat / Perahu Karet)',
            'lat' => null,
            'lng' => null,
            'source' => 'coastal_near_lkp',
        ];

        return $out;
    }

    /**
     * Build Hybrid (Land -> Sea, or Land -> Sea -> straight Land connector for separate islands).
     */
    private static function buildHybridRoute(
        array $origin,
        array $dest,
        bool $destIsSea,
        array $availableTransitions,
        ?string $transitionId,
        ?callable $httpFetcher,
        ?string $leadingWarning
    ): array {
        $chosen = null;

        // 1. Explicit "coastal_near_lkp" option (Rubber Boat via road to coast closest to LKP)
        if ($transitionId === 'coastal_near_lkp') {
            $coastNearLkp = SeaRouterService::findNearestLandCoastPoint(
                $dest['lat'],
                $dest['lng'],
                $origin['lat'],
                $origin['lng'],
                80.0
            );
            if ($coastNearLkp !== null) {
                $chosen = [
                    'id' => 'coastal_near_lkp',
                    'lat' => $coastNearLkp['lat'],
                    'lng' => $coastNearLkp['lng'],
                    'label' => 'Pesisir Terdekat LKP',
                    'source' => 'coastal_near_lkp',
                ];
            }
        } elseif ($transitionId !== null) {
            foreach ($availableTransitions as $tr) {
                if (($tr['id'] ?? '') === $transitionId && isset($tr['lat'], $tr['lng'])) {
                    $chosen = $tr;
                    break;
                }
            }
        }

        // 2. Opsi A Default: official Dermaga SAR / coastal pier nearest Origin
        if ($chosen === null) {
            foreach ($availableTransitions as $tr) {
                if (($tr['id'] ?? '') !== 'coastal_near_lkp' && isset($tr['lat'], $tr['lng'])) {
                    $chosen = $tr;
                    break;
                }
            }
        }

        // 3. Fallback when no registered pier within 60 km (e.g. Pos SAR Konawe Utara): auto coastal point near Origin
        if ($chosen === null) {
            $autoCoast = SeaRouterService::findNearestLandCoastPoint(
                $origin['lat'],
                $origin['lng'],
                $dest['lat'],
                $dest['lng'],
                50.0
            );
            if ($autoCoast !== null) {
                $chosen = [
                    'id' => 'auto_coast',
                    'lat' => $autoCoast['lat'],
                    'lng' => $autoCoast['lng'],
                    'label' => 'Titik Pesisir Terdekat',
                    'source' => 'auto_coast',
                ];
            }
        }

        // Cannot determine any coastal transition -> fallback straight sea/degraded
        if ($chosen === null) {
            $seaFallback = SeaRouterService::route($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 12);
            return self::buildSeaOnlyResponse($origin, $dest, $seaFallback, $availableTransitions, $leadingWarning);
        }

        $landDistDirect = GeoHelper::calculateDistanceHaversine($origin['lat'], $origin['lng'], $chosen['lat'], $chosen['lng'])['kmRaw'];

        // If origin is already right on the transition pier (< 300m), skip micro land leg -> pure Sea (or Sea + island connector)
        if ($landDistDirect < self::MICRO_LAND_THRESHOLD_KM && $destIsSea) {
            $seaOnly = SeaRouterService::route($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 8);
            return self::buildSeaOnlyResponse($origin, $dest, $seaOnly, $availableTransitions, $leadingWarning);
        }

        $warnings = [];
        if ($leadingWarning !== null && $leadingWarning !== '') {
            $warnings[] = $leadingWarning;
        }
        $degraded = false;
        $providers = [];

        // Leg 1: Land (Origin -> Transition)
        $landPts = [
            ['lat' => $origin['lat'], 'lng' => $origin['lng']],
            ['lat' => $chosen['lat'], 'lng' => $chosen['lng']],
        ];
        if ($landDistDirect >= self::MICRO_LAND_THRESHOLD_KM) {
            $roadLeg = self::fetchRoadRoute($origin['lat'], $origin['lng'], $chosen['lat'], $chosen['lng'], $httpFetcher);

            // Guard coastal_near_lkp / auto_coast against selecting a shore on an unreachable separate island (ferry or NoRoute)
            $isAutoCoastalChoice = in_array((string)($chosen['source'] ?? ''), ['coastal_near_lkp', 'auto_coast'], true);
            if ($isAutoCoastalChoice && (!empty($roadLeg['hasFerry']) || !empty($roadLeg['noRoute']))) {
                $redirected = false;
                $ferryPt = is_array($roadLeg['ferryEntryPoint'] ?? null) ? $roadLeg['ferryEntryPoint'] : null;
                if ($ferryPt !== null && isset($ferryPt['lat'], $ferryPt['lng'])) {
                    $fLat = (float)$ferryPt['lat'];
                    $fLng = (float)$ferryPt['lng'];
                    if (SeaRouterService::isInBounds($fLat, $fLng) && SeaRouterService::findNearestSeaPoint($fLat, $fLng, 8) !== null) {
                        $retryRoad = self::fetchRoadRoute($origin['lat'], $origin['lng'], $fLat, $fLng, $httpFetcher);
                        if ($retryRoad['ok'] && empty($retryRoad['hasFerry']) && count($retryRoad['points']) >= 2) {
                            $portName = trim((string)($ferryPt['name'] ?? ''));
                            $chosen = [
                                'id' => $chosen['id'],
                                'lat' => $fLat,
                                'lng' => $fLng,
                                'label' => $portName !== '' ? "Pesisir Daratan Utama ({$portName})" : 'Pesisir Daratan Utama Terdekat LKP',
                                'source' => $chosen['source'],
                            ];
                            $roadLeg = $retryRoad;
                            $landDistDirect = GeoHelper::calculateDistanceHaversine($origin['lat'], $origin['lng'], $fLat, $fLng)['kmRaw'];
                            $redirected = true;
                        }
                    }
                }
                if (!$redirected) {
                    $fallbackTrans = null;
                    foreach ($availableTransitions as $tr) {
                        if (($tr['id'] ?? '') !== 'coastal_near_lkp' && isset($tr['lat'], $tr['lng'])) {
                            $fallbackTrans = $tr;
                            break;
                        }
                    }
                    if ($fallbackTrans === null) {
                        $originCoast = SeaRouterService::findNearestLandCoastPoint($origin['lat'], $origin['lng'], $dest['lat'], $dest['lng'], 50.0);
                        if ($originCoast !== null) {
                            $fallbackTrans = [
                                'id' => 'auto_coast',
                                'lat' => $originCoast['lat'],
                                'lng' => $originCoast['lng'],
                                'label' => 'Titik Pesisir Daratan Utama',
                                'source' => 'auto_coast',
                            ];
                        }
                    }
                    if ($fallbackTrans !== null) {
                        $chosen = $fallbackTrans;
                        $landDistDirect = GeoHelper::calculateDistanceHaversine($origin['lat'], $origin['lng'], $chosen['lat'], $chosen['lng'])['kmRaw'];
                        $roadLeg = self::fetchRoadRoute($origin['lat'], $origin['lng'], $chosen['lat'], $chosen['lng'], $httpFetcher);
                        $warnings[] = 'Pesisir terdekat LKP berada di pulau terpisah tanpa akses jalan darat — titik alih moda dialihkan ke pesisir/dermaga daratan utama.';
                    }
                }
            }

            if ($roadLeg['ok'] && empty($roadLeg['hasFerry']) && count($roadLeg['points']) >= 2) {
                $landPts = $roadLeg['points'];
                $landPts[0] = ['lat' => $origin['lat'], 'lng' => $origin['lng']];
                $landPts[count($landPts) - 1] = ['lat' => $chosen['lat'], 'lng' => $chosen['lng']];
                $providers[] = $roadLeg['provider'];
            } elseif ($roadLeg['ok'] && count($roadLeg['points']) >= 2) {
                $landPts = $roadLeg['points'];
                $landPts[0] = ['lat' => $origin['lat'], 'lng' => $origin['lng']];
                $landPts[count($landPts) - 1] = ['lat' => $chosen['lat'], 'lng' => $chosen['lng']];
                $providers[] = $roadLeg['provider'];
                $warnings[] = 'Segmen darat ke titik alih moda melewati feri — pilih Dermaga SAR atau pesisir daratan utama.';
            } else {
                $degraded = true;
                $providers[] = 'direct_land';
                $warnings[] = 'Server peta jalan sedang offline/lambat — segmen darat menggunakan garis lurus, segmen laut tetap otomatis.';
            }
        }

        // Leg 2: Sea (Transition -> LKP or Destination-Island Coast)
        $rawSegments = [
            ['type' => 'land', 'points' => $landPts],
        ];

        if ($destIsSea || SeaRouterService::findNearestSeaPoint($dest['lat'], $dest['lng'], 2) !== null) {
            $seaLeg = SeaRouterService::route($chosen['lat'], $chosen['lng'], $dest['lat'], $dest['lng'], 8);
            if ($seaLeg['degraded']) {
                $degraded = true;
                if (!empty($seaLeg['warning'])) {
                    $warnings[] = $seaLeg['warning'];
                }
            }
            $providers[] = 'local_sea';
            $rawSegments[] = ['type' => 'sea', 'points' => $seaLeg['points']];
            $modeLabel = 'Hybrid (Darat → Laut)';
        } else {
            // Separate island or inland destination: Sea leg to destination coast + Leg 3 local road (fallback straight connector)
            $landingCoast = SeaRouterService::findNearestLandCoastPoint($dest['lat'], $dest['lng'], $chosen['lat'], $chosen['lng'], 30.0);
            $islandCoastSea = $landingCoast !== null
                ? ['lat' => $landingCoast['seaLat'], 'lng' => $landingCoast['seaLng']]
                : SeaRouterService::findNearestSeaPoint($dest['lat'], $dest['lng'], 45);
            if ($islandCoastSea !== null) {
                $seaLeg = SeaRouterService::route($chosen['lat'], $chosen['lng'], $islandCoastSea['lat'], $islandCoastSea['lng'], 8);
                if ($seaLeg['degraded']) {
                    $degraded = true;
                    if (!empty($seaLeg['warning'])) {
                        $warnings[] = $seaLeg['warning'];
                    }
                }
                $providers[] = 'local_sea';
                $rawSegments[] = ['type' => 'sea', 'points' => $seaLeg['points']];

                $seaEnd = $seaLeg['points'][count($seaLeg['points']) - 1];
                $leg3StartLat = $landingCoast !== null ? $landingCoast['lat'] : (float)$seaEnd['lat'];
                $leg3StartLng = $landingCoast !== null ? $landingCoast['lng'] : (float)$seaEnd['lng'];
                $leg3Pts = [
                    ['lat' => (float)$seaEnd['lat'], 'lng' => (float)$seaEnd['lng']],
                    ['lat' => $dest['lat'], 'lng' => $dest['lng']],
                ];
                $leg3Road = self::fetchRoadRoute($leg3StartLat, $leg3StartLng, $dest['lat'], $dest['lng'], $httpFetcher);
                if ($leg3Road['ok'] && empty($leg3Road['hasFerry']) && ($leg3Road['endSnapKm'] <= self::MAX_ROAD_SNAP_KM) && count($leg3Road['points']) >= 2) {
                    $leg3Pts = $leg3Road['points'];
                    $leg3Pts[0] = ['lat' => (float)$seaEnd['lat'], 'lng' => (float)$seaEnd['lng']];
                    $leg3Pts[count($leg3Pts) - 1] = ['lat' => $dest['lat'], 'lng' => $dest['lng']];
                    $providers[] = $leg3Road['provider'];
                }
                $rawSegments[] = [
                    'type' => 'land',
                    'points' => $leg3Pts,
                ];
                $modeLabel = 'Hybrid (Darat → Laut → Darat)';
            } else {
                $seaLeg = SeaRouterService::route($chosen['lat'], $chosen['lng'], $dest['lat'], $dest['lng'], 12);
                $degraded = true;
                $providers[] = 'local_sea';
                $rawSegments[] = ['type' => 'sea', 'points' => $seaLeg['points']];
                $modeLabel = 'Hybrid (Darat → Laut)';
            }
        }

        // Anchors strictly 3 rows: Origin, Origin-side Transition Point, LKP (zero turn vertices!)
        $anchors = [
            ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
            ['lat' => $chosen['lat'], 'lng' => $chosen['lng'], 'label' => $chosen['label']],
            ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
        ];

        return self::buildFinalResponse(
            'auto_hybrid',
            $modeLabel,
            $rawSegments,
            $anchors,
            $chosen,
            $availableTransitions,
            implode('+', array_unique($providers)),
            $degraded,
            !empty($warnings) ? implode(' ', array_unique($warnings)) : null
        );
    }

    private static function buildLandOnlyResponse(
        array $origin,
        array $dest,
        array $road,
        array $availableTransitions,
        ?string $warning
    ): array {
        $pts = $road['points'];
        $pts[0] = ['lat' => $origin['lat'], 'lng' => $origin['lng']];
        $pts[count($pts) - 1] = ['lat' => $dest['lat'], 'lng' => $dest['lng']];

        return self::buildFinalResponse(
            'auto_land',
            'Darat (Jalan Raya)',
            [['type' => 'land', 'points' => $pts]],
            [
                ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
                ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
            ],
            null,
            $availableTransitions,
            $road['provider'],
            false,
            $warning
        );
    }

    private static function buildSeaOnlyResponse(
        array $origin,
        array $dest,
        array $seaRes,
        array $availableTransitions,
        ?string $extraWarning = null
    ): array {
        $warns = array_filter([$extraWarning, $seaRes['warning'] ?? null]);
        return self::buildFinalResponse(
            'auto_sea',
            'Laut (Pelayaran)',
            [['type' => 'sea', 'points' => $seaRes['points']]],
            [
                ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
                ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
            ],
            null,
            $availableTransitions,
            'local_sea',
            (bool)($seaRes['degraded'] ?? false),
            !empty($warns) ? implode(' ', $warns) : null
        );
    }

    private static function buildDegradedDirectResponse(
        array $origin,
        array $dest,
        string $mode,
        array $availableTransitions,
        string $warning
    ): array {
        return self::buildFinalResponse(
            $mode,
            $mode === 'auto_sea' ? 'Laut (Garis Lurus Fallback)' : 'Darat (Garis Lurus Fallback)',
            [['type' => $mode === 'auto_sea' ? 'sea' : 'land', 'points' => [$origin, $dest]]],
            [
                ['lat' => $origin['lat'], 'lng' => $origin['lng'], 'label' => $origin['name']],
                ['lat' => $dest['lat'], 'lng' => $dest['lng'], 'label' => $dest['name']],
            ],
            null,
            $availableTransitions,
            'fallback_direct',
            true,
            $warning
        );
    }

    /**
     * Simplify each segment preserving exact seam anchors, encode -> decode once,
     * and compute all SSOT metrics strictly from the decoded polyline coordinates.
     */
    private static function buildFinalResponse(
        string $mode,
        string $modeLabel,
        array $rawSegments,
        array $anchors,
        ?array $transitionPoint,
        array $availableTransitions,
        string $provider,
        bool $degraded,
        ?string $warning
    ): array {
        $combined = [];
        $segRanges = [];

        foreach ($rawSegments as $seg) {
            $segPts = GeoHelper::simplifyPolyline($seg['points'], self::SIMPLIFY_TOLERANCE_DEG);
            if (count($segPts) < 2) {
                $segPts = $seg['points'];
            }
            $startIdx = empty($combined) ? 0 : (count($combined) - 1);
            foreach ($segPts as $idx => $pt) {
                if ($idx === 0 && !empty($combined)) {
                    // Replace seam vertex with exact transition coordinate (zero duplicate vertex)
                    $combined[count($combined) - 1] = ['lat' => (float)$pt['lat'], 'lng' => (float)$pt['lng']];
                } else {
                    $combined[] = ['lat' => (float)$pt['lat'], 'lng' => (float)$pt['lng']];
                }
            }
            $endIdx = max($startIdx, count($combined) - 1);
            $segRanges[] = [
                'type' => $seg['type'],
                'start_index' => $startIdx,
                'end_index' => $endIdx,
            ];
        }

        $encoded = GeoHelper::encodePolyline($combined, 5);
        $decoded = GeoHelper::decodePolyline($encoded, 5);
        if (count($decoded) < 2) {
            $decoded = $combined;
        }

        $totalMetrics = GeoHelper::calculateRouteMetrics($decoded);

        $segmentsOut = [];
        $splitIndex = null;
        foreach ($segRanges as $sr) {
            $slice = array_slice($decoded, $sr['start_index'], ($sr['end_index'] - $sr['start_index']) + 1);
            $sm = GeoHelper::calculateRouteMetrics($slice);
            $segmentsOut[] = [
                'type' => $sr['type'],
                'start_index' => $sr['start_index'],
                'end_index' => $sr['end_index'],
                'distance_km' => $sm['totalKm'],
                'distance_nm' => $sm['totalNm'],
            ];
            if ($splitIndex === null && $sr['type'] === 'land' && count($segRanges) >= 2) {
                $splitIndex = $sr['end_index'];
            }
        }

        return [
            'success' => true,
            'mode' => $mode,
            'mode_label' => $modeLabel,
            'encoded_polyline' => $encoded,
            'anchors' => $anchors,
            'segments' => $segmentsOut,
            'split_index' => $splitIndex,
            'transition_point' => $transitionPoint,
            'available_transitions' => $availableTransitions,
            'metrics' => [
                'total_km' => $totalMetrics['totalKm'],
                'total_nm' => $totalMetrics['totalNm'],
                'total_km_raw' => $totalMetrics['totalKmRaw'],
                'total_nm_raw' => $totalMetrics['totalNmRaw'],
                'bearing' => $totalMetrics['bearing'],
                'heading_name' => $totalMetrics['headingName'],
            ],
            'provider' => $provider,
            'degraded' => $degraded,
            'warning' => $warning,
        ];
    }

    /**
     * Fetch driving route from OSRM public (with disk cache + Valhalla fallback).
     * When an injectable mock $httpFetcher is passed without setCacheDirOverride(),
     * disk cache is bypassed so tests can never poison production storage/cache/routes/.
     */
    private static function fetchRoadRoute(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
        ?callable $httpFetcher = null
    ): array {
        $useDiskCache = ($httpFetcher === null) || (self::$cacheDirOverride !== null);
        $cacheDir = self::$cacheDirOverride ?? ((defined('STORAGE_DIR') ? STORAGE_DIR : (dirname(__DIR__) . '/storage')) . '/cache/routes');
        $cacheKey = hash('sha256', sprintf('road2:%.4f,%.4f:%.4f,%.4f', $lat1, $lng1, $lat2, $lng2));
        $cacheFile = $cacheDir . '/' . $cacheKey . '.json';

        if ($useDiskCache && is_file($cacheFile) && (time() - (int)@filemtime($cacheFile) < self::CACHE_TTL_SECONDS)) {
            $cachedRaw = @file_get_contents($cacheFile);
            $cached = is_string($cachedRaw) ? json_decode($cachedRaw, true) : null;
            if (is_array($cached) && !empty($cached['ok']) && !empty($cached['points'])) {
                return $cached;
            }
        }

        $fetcher = $httpFetcher ?? [self::class, 'defaultHttpFetch'];

        // 1. Primary: OSRM Public Driving Router (steps=true enables ferry step detection)
        $osrmUrl = sprintf(
            'https://router.project-osrm.org/route/v1/driving/%.6F,%.6F;%.6F,%.6F?overview=full&geometries=polyline&steps=true',
            $lng1,
            $lat1,
            $lng2,
            $lat2
        );
        $osrmRaw = $fetcher($osrmUrl, 'GET', null);
        if (is_string($osrmRaw) && $osrmRaw !== '') {
            $osrm = json_decode($osrmRaw, true);
            if (is_array($osrm)) {
                $code = (string)($osrm['code'] ?? '');
                if ($code === 'Ok' && !empty($osrm['routes'][0]['geometry'])) {
                    $pts = GeoHelper::decodePolyline((string)$osrm['routes'][0]['geometry'], 5);
                    if (count($pts) >= 2) {
                        $endSnapKm = 0.0;
                        if (isset($osrm['waypoints'][1]['location'][0], $osrm['waypoints'][1]['location'][1])) {
                            $endSnapKm = GeoHelper::calculateDistanceHaversine(
                                $lat2,
                                $lng2,
                                (float)$osrm['waypoints'][1]['location'][1],
                                (float)$osrm['waypoints'][1]['location'][0]
                            )['kmRaw'];
                        } elseif (isset($osrm['waypoints'][1]['distance'])) {
                            $endSnapKm = ((float)$osrm['waypoints'][1]['distance']) / 1000.0;
                        }
                        $hasFerry = false;
                        $ferryEntryPoint = null;
                        foreach ((array)($osrm['routes'][0]['legs'] ?? []) as $leg) {
                            foreach ((array)($leg['steps'] ?? []) as $step) {
                                if (strtolower((string)($step['mode'] ?? '')) === 'ferry') {
                                    $hasFerry = true;
                                    if ($ferryEntryPoint === null && isset($step['maneuver']['location'][0], $step['maneuver']['location'][1])) {
                                        $ferryEntryPoint = [
                                            'lat' => (float)$step['maneuver']['location'][1],
                                            'lng' => (float)$step['maneuver']['location'][0],
                                            'name' => trim((string)($step['name'] ?? '')),
                                        ];
                                    }
                                }
                            }
                        }
                        $res = [
                            'ok' => true,
                            'noRoute' => false,
                            'hasFerry' => $hasFerry,
                            'ferryEntryPoint' => $ferryEntryPoint,
                            'provider' => 'osrm',
                            'points' => $pts,
                            'endSnapKm' => $endSnapKm,
                            'warning' => null,
                        ];
                        if ($useDiskCache) {
                            self::writeCache($cacheDir, $cacheFile, $res);
                        }
                        return $res;
                    }
                } elseif (in_array($code, ['NoRoute', 'NoSegment'], true)) {
                    return [
                        'ok' => false,
                        'noRoute' => true,
                        'hasFerry' => false,
                        'ferryEntryPoint' => null,
                        'provider' => 'osrm',
                        'points' => [],
                        'endSnapKm' => 999.0,
                        'warning' => 'Tidak ada jalur jalan raya langsung antara titik asal dan LKP.',
                    ];
                }
            }
        }

        // 2. Fallback: Valhalla Public Auto Router (polyline precision 6)
        $valBody = json_encode([
            'locations' => [
                ['lat' => $lat1, 'lon' => $lng1],
                ['lat' => $lat2, 'lon' => $lng2],
            ],
            'costing' => 'auto',
            'directions_options' => ['units' => 'kilometers'],
        ]);
        $valRaw = $fetcher('https://valhalla1.openstreetmap.de/route', 'POST', $valBody ?: null);
        if (is_string($valRaw) && $valRaw !== '') {
            $val = json_decode($valRaw, true);
            if (is_array($val) && !empty($val['trip']['legs'][0]['shape'])) {
                $pts = GeoHelper::decodePolyline((string)$val['trip']['legs'][0]['shape'], 6);
                if (count($pts) >= 2) {
                    $lastPt = $pts[count($pts) - 1];
                    $endSnapKm = GeoHelper::calculateDistanceHaversine($lat2, $lng2, $lastPt['lat'], $lastPt['lng'])['kmRaw'];
                    $hasFerry = false;
                    $ferryEntryPoint = null;
                    foreach ((array)($val['trip']['legs'][0]['maneuvers'] ?? []) as $man) {
                        $isFerryMan = strtolower((string)($man['travel_type'] ?? '')) === 'ferry'
                            || !empty($man['ferry'])
                            || (int)($man['type'] ?? 0) === 28;
                        if ($isFerryMan) {
                            $hasFerry = true;
                            $shapeIdx = (int)($man['begin_shape_index'] ?? -1);
                            if ($ferryEntryPoint === null && $shapeIdx >= 0 && isset($pts[$shapeIdx])) {
                                $ferryEntryPoint = [
                                    'lat' => (float)$pts[$shapeIdx]['lat'],
                                    'lng' => (float)$pts[$shapeIdx]['lng'],
                                    'name' => trim((string)($man['street_names'][0] ?? '')),
                                ];
                            }
                        }
                    }
                    $res = [
                        'ok' => true,
                        'noRoute' => false,
                        'hasFerry' => $hasFerry,
                        'ferryEntryPoint' => $ferryEntryPoint,
                        'provider' => 'valhalla',
                        'points' => $pts,
                        'endSnapKm' => $endSnapKm,
                        'warning' => null,
                    ];
                    if ($useDiskCache) {
                        self::writeCache($cacheDir, $cacheFile, $res);
                    }
                    return $res;
                }
            } elseif (is_array($val) && isset($val['error_code']) && in_array((int)$val['error_code'], [171, 442], true)) {
                return [
                    'ok' => false,
                    'noRoute' => true,
                    'hasFerry' => false,
                    'ferryEntryPoint' => null,
                    'provider' => 'valhalla',
                    'points' => [],
                    'endSnapKm' => 999.0,
                    'warning' => 'Tidak ada jalur jalan raya langsung antara titik asal dan LKP.',
                ];
            }
        }

        return [
            'ok' => false,
            'noRoute' => false,
            'hasFerry' => false,
            'ferryEntryPoint' => null,
            'provider' => 'offline',
            'points' => [],
            'endSnapKm' => 999.0,
            'warning' => 'Server peta jalan (OSRM/Valhalla) sedang offline atau lambat — menggunakan garis lurus.',
        ];
    }

    private static function writeCache(string $cacheDir, string $cacheFile, array $data): void {
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Strict server-side HTTP client (HTTPS only, 4s timeout, no open redirects).
     */
    private static function defaultHttpFetch(string $url, string $method = 'GET', ?string $body = null): ?string {
        $headers = [
            'User-Agent: QRSAR-Basarnas/2.5',
            'Accept: application/json',
        ];
        $httpOpts = [
            'method' => $method,
            'timeout' => self::HTTP_TIMEOUT_SECONDS,
            'follow_location' => 0,
            'max_redirects' => 0,
            'ignore_errors' => true,
        ];
        if ($method === 'POST' && $body !== null) {
            $headers[] = 'Content-Type: application/json';
            $httpOpts['content'] = $body;
        }
        $httpOpts['header'] = implode("\r\n", $headers) . "\r\n";

        $ctx = stream_context_create([
            'http' => $httpOpts,
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx, 0, 2097152);
        return is_string($raw) ? $raw : null;
    }
}
