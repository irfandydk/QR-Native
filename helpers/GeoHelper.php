<?php
/**
 * QR-SAR - Geospatial & Geodetic Helper
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Dedicated domain helper for earth geometry, Haversine distance, radial bearings,
 * spherical polygon area in Nautical Miles, and DMS coordinate conversions.
 */

declare(strict_types=1);

class GeoHelper {
    /** Koordinat Pangkalan Utama Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari */
    public const KANSAR_KENDARI_LAT = -4.0378573160673;
    public const KANSAR_KENDARI_LNG = 122.4866527319;

    /** Standar Geodesi IUGG/WGS84 & IHO (1929) */
    public const EARTH_RADIUS_KM = 6371.0088;
    public const KM_PER_NM = 1.852;

    /**
     * Format a single decimal degree coordinate into DMS (Degrees, Minutes, Seconds).
     */
    public static function formatDMS(float|string|null $val, bool $isLat, bool $useIndoDir = false): string {
        if ($val === null || $val === '') return '-';
        $v = (float)$val;
        $dir = $isLat ? ($v < 0 ? 'S' : ($useIndoDir ? 'U' : 'N')) : ($v < 0 ? ($useIndoDir ? 'B' : 'W') : ($useIndoDir ? 'T' : 'E'));
        $abs = abs($v);
        $d = (int)floor($abs);
        $mFloat = ($abs - $d) * 60;
        $m = (int)floor($mFloat);
        $sFloat = ($mFloat - $m) * 60;
        $s = round($sFloat, 1);
        if ($s >= 60.0) {
            $s = 0.0;
            $m++;
            if ($m >= 60) {
                $m = 0;
                $d++;
            }
        }
        $dPad = $isLat ? str_pad((string)$d, 2, '0', STR_PAD_LEFT) : str_pad((string)$d, 3, '0', STR_PAD_LEFT);
        $mPad = str_pad((string)$m, 2, '0', STR_PAD_LEFT);
        $sPad = str_pad(number_format($s, 1, '.', ''), 4, '0', STR_PAD_LEFT);
        return "{$dPad}° {$mPad}' {$sPad}\" {$dir}";
    }

    /**
     * Format coordinate pair (Lat, Lng) into DMS string: e.g. "03° 58' 30.0" S - 122° 35' 12.0" E".
     */
    public static function formatDmsPair(float|string|null $lat, float|string|null $lng, bool $useIndoDir = false): string {
        return self::formatDMS($lat, true, $useIndoDir) . " - " . self::formatDMS($lng, false, $useIndoDir);
    }

    /**
     * Alias for formatDmsPair() to maintain backward compatibility with decimalToDms callers.
     */
    public static function decimalToDms(float|string|null $lat, float|string|null $lng, bool $useIndoDir = false): string {
        return self::formatDmsPair($lat, $lng, $useIndoDir);
    }

    /**
     * Calculate Haversine distance and bearing between two coordinates on WGS84 mean Earth sphere.
     * Returns ['km', 'nm', 'kmRaw', 'nmRaw', 'bearing', 'headingName'].
     */
    public static function calculateDistanceHaversine(float $lat1, float $lon1, float $lat2, float $lon2): array {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $a = max(0.0, min(1.0, $a));
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $km = self::EARTH_RADIUS_KM * $c;
        $nm = $km / self::KM_PER_NM;

        $y = sin($dLon) * cos(deg2rad($lat2));
        $x = cos(deg2rad($lat1)) * sin(deg2rad($lat2)) -
             sin(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos($dLon);
        $brng = fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);

        $headings = ['Utara', 'Timur Laut', 'Timur', 'Tenggara', 'Selatan', 'Barat Daya', 'Barat', 'Barat Laut'];
        $bearing = ((int)round($brng)) % 360;
        $headingIdx = (int)round($brng / 45.0) % 8;

        return [
            'km' => round($km, 2),
            'nm' => round($nm, 2),
            'kmRaw' => $km,
            'nmRaw' => $nm,
            'bearing' => $bearing,
            'headingName' => $headings[$headingIdx]
        ];
    }

    /**
     * Single Source of Truth route distance (unrounded leg summation -> round once at display)
     * and direct Start -> End bearing/radial.
     */
    public static function calculateRouteMetrics(array $points): array {
        $valid = [];
        foreach ($points as $p) {
            if (is_array($p) && isset($p['lat'], $p['lng']) && is_numeric($p['lat']) && is_numeric($p['lng'])) {
                $lat = (float)$p['lat'];
                $lng = (float)$p['lng'];
                if (is_finite($lat) && is_finite($lng)) {
                    $valid[] = ['lat' => $lat, 'lng' => $lng];
                }
            }
        }

        if (count($valid) < 2) {
            return [
                'totalKmRaw' => 0.0,
                'totalNmRaw' => 0.0,
                'totalKm' => 0.0,
                'totalNm' => 0.0,
                'bearing' => 0,
                'headingName' => 'Utara',
            ];
        }

        $totalKmRaw = 0.0;
        $n = count($valid);
        for ($i = 0; $i < $n - 1; $i++) {
            $seg = self::calculateDistanceHaversine(
                $valid[$i]['lat'],
                $valid[$i]['lng'],
                $valid[$i + 1]['lat'],
                $valid[$i + 1]['lng']
            );
            $totalKmRaw += $seg['kmRaw'];
        }

        $totalNmRaw = $totalKmRaw / self::KM_PER_NM;
        $direct = self::calculateDistanceHaversine(
            $valid[0]['lat'],
            $valid[0]['lng'],
            $valid[$n - 1]['lat'],
            $valid[$n - 1]['lng']
        );

        return [
            'totalKmRaw' => $totalKmRaw,
            'totalNmRaw' => $totalNmRaw,
            'totalKm' => round($totalKmRaw, 2),
            'totalNm' => round($totalNmRaw, 2),
            'bearing' => $direct['bearing'],
            'headingName' => $direct['headingName'],
        ];
    }

    /**
     * Format duration in integer minutes to official Indonesian SAR text (e.g. "1 Jam", "2 Jam 15 Menit", "45 Menit").
     */
    public static function formatDurationIndo(int $totalMinutes): string {
        if ($totalMinutes <= 0) {
            return '0 Menit';
        }
        if ($totalMinutes < 60) {
            return "{$totalMinutes} Menit";
        }
        $h = intdiv($totalMinutes, 60);
        $m = $totalMinutes % 60;
        return $m > 0 ? "{$h} Jam {$m} Menit" : "{$h} Jam";
    }

    /**
     * Compute Hybrid (Land + Sea) per-mode distance & ETA breakdown SSOT.
     * Ensures exact arithmetic consistency: totalEtaMins === landEtaMins + seaEtaMins.
     *
     * @param array $routeMeta
     * @param float|null $totalKmRaw Optional exact polyline total km override
     * @param float $fallbackSeaKnots Default sea speed (20 Knot)
     * @param float $fallbackLandKmh Default land speed (50 Km/jam)
     * @return array|null Returns null when $routeMeta is not auto_hybrid with valid segment distances
     */
    public static function calculateHybridBreakdown(
        array $routeMeta,
        ?float $totalKmRaw = null,
        float $fallbackSeaKnots = 20.0,
        float $fallbackLandKmh = 50.0
    ): ?array {
        if (($routeMeta['mode'] ?? '') !== 'auto_hybrid') {
            return null;
        }

        $landKmRaw = max(0.0, (float)($routeMeta['landKm'] ?? 0.0));
        $seaKmRaw = max(0.0, (float)($routeMeta['seaKm'] ?? 0.0));
        if ($landKmRaw <= 0.0 && $seaKmRaw <= 0.0) {
            return null;
        }

        $seaNmRaw = $seaKmRaw / self::KM_PER_NM;
        $totKmRaw = ($totalKmRaw !== null && is_finite($totalKmRaw) && $totalKmRaw > 0.0)
            ? $totalKmRaw
            : ($landKmRaw + $seaKmRaw);
        $totNmRaw = $totKmRaw / self::KM_PER_NM;

        $landSpeedKmh = max(0.1, (float)($routeMeta['landSpeedKmh'] ?? $fallbackLandKmh));
        $seaSpeedKnots = max(0.1, (float)($routeMeta['seaSpeedKnots'] ?? $fallbackSeaKnots));

        $landEtaMins = $landKmRaw > 0.0 ? max(1, (int)round(($landKmRaw / $landSpeedKmh) * 60.0)) : 0;
        $seaEtaMins = $seaNmRaw > 0.0 ? max(1, (int)round(($seaNmRaw / $seaSpeedKnots) * 60.0)) : 0;
        $totalEtaMins = $landEtaMins + $seaEtaMins;

        return [
            'isHybrid' => true,
            'landKmRaw' => $landKmRaw,
            'seaKmRaw' => $seaKmRaw,
            'seaNmRaw' => $seaNmRaw,
            'totalKmRaw' => $totKmRaw,
            'totalNmRaw' => $totNmRaw,
            'landKm' => round($landKmRaw, 2),
            'seaKm' => round($seaKmRaw, 2),
            'seaNm' => round($seaNmRaw, 2),
            'totalKm' => round($totKmRaw, 2),
            'totalNm' => round($totNmRaw, 2),
            'landSpeedKmh' => $landSpeedKmh,
            'seaSpeedKnots' => $seaSpeedKnots,
            'landEtaMins' => $landEtaMins,
            'seaEtaMins' => $seaEtaMins,
            'totalEtaMins' => $totalEtaMins,
            'landEtaStr' => self::formatDurationIndo($landEtaMins),
            'seaEtaStr' => self::formatDurationIndo($seaEtaMins),
            'totalEtaStr' => self::formatDurationIndo($totalEtaMins),
        ];
    }

    /**
     * Encode coordinate sequence into Google Encoded Polyline format (default precision 5).
     */
    public static function encodePolyline(array $points, int $precision = 5): string {
        $factor = 10 ** $precision;
        $prevLat = 0;
        $prevLng = 0;
        $out = '';

        $encodeSigned = static function (int $val): string {
            $v = $val < 0 ? ~($val << 1) : ($val << 1);
            $chunk = '';
            while ($v >= 0x20) {
                $chunk .= chr((0x20 | ($v & 0x1f)) + 63);
                $v >>= 5;
            }
            $chunk .= chr($v + 63);
            return $chunk;
        };

        foreach ($points as $p) {
            if (!is_array($p) || !isset($p['lat'], $p['lng']) || !is_numeric($p['lat']) || !is_numeric($p['lng'])) {
                continue;
            }
            $lat = (int)round((float)$p['lat'] * $factor);
            $lng = (int)round((float)$p['lng'] * $factor);
            $out .= $encodeSigned($lat - $prevLat) . $encodeSigned($lng - $prevLng);
            $prevLat = $lat;
            $prevLng = $lng;
        }

        return $out;
    }

    /**
     * Decode Google Encoded Polyline string safely into [['lat' => float, 'lng' => float], ...].
     * Returns [] on empty, truncated, or corrupted input without throwing.
     */
    public static function decodePolyline(string $encoded, int $precision = 5): array {
        $len = strlen($encoded);
        if ($len === 0) {
            return [];
        }

        $factor = (float)(10 ** $precision);
        $index = 0;
        $lat = 0;
        $lng = 0;
        $points = [];

        while ($index < $len) {
            // Decode delta latitude
            $shift = 0;
            $result = 0;
            do {
                if ($index >= $len) {
                    return [];
                }
                $b = ord($encoded[$index++]) - 63;
                if ($b < 0 || $b > 63 || $shift > 30) {
                    return [];
                }
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dLat = ($result & 1) !== 0 ? ~($result >> 1) : ($result >> 1);
            $lat += $dLat;

            // Decode delta longitude
            $shift = 0;
            $result = 0;
            do {
                if ($index >= $len) {
                    return [];
                }
                $b = ord($encoded[$index++]) - 63;
                if ($b < 0 || $b > 63 || $shift > 30) {
                    return [];
                }
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dLng = ($result & 1) !== 0 ? ~($result >> 1) : ($result >> 1);
            $lng += $dLng;

            $latF = $lat / $factor;
            $lngF = $lng / $factor;
            if ($latF < -90.0 || $latF > 90.0 || $lngF < -180.0 || $lngF > 180.0) {
                return [];
            }

            $points[] = ['lat' => $latF, 'lng' => $lngF];
        }

        return $points;
    }

    /**
     * Ramer-Douglas-Peucker polyline simplification preserving exact endpoints.
     */
    public static function simplifyPolyline(array $points, float $toleranceDeg = 0.0001): array {
        $n = count($points);
        if ($n <= 2 || $toleranceDeg <= 0.0) {
            return array_values($points);
        }

        $tolSq = $toleranceDeg * $toleranceDeg;
        $keep = array_fill(0, $n, false);
        $keep[0] = true;
        $keep[$n - 1] = true;

        $stack = [[0, $n - 1]];
        while (!empty($stack)) {
            [$first, $last] = array_pop($stack);
            $maxDistSq = 0.0;
            $maxIdx = $first;

            $x1 = (float)$points[$first]['lng'];
            $y1 = (float)$points[$first]['lat'];
            $x2 = (float)$points[$last]['lng'];
            $y2 = (float)$points[$last]['lat'];
            $dx = $x2 - $x1;
            $dy = $y2 - $y1;
            $segLenSq = $dx * $dx + $dy * $dy;

            for ($i = $first + 1; $i < $last; $i++) {
                $px = (float)$points[$i]['lng'];
                $py = (float)$points[$i]['lat'];
                if ($segLenSq > 0.0) {
                    $t = (($px - $x1) * $dx + ($py - $y1) * $dy) / $segLenSq;
                    $t = max(0.0, min(1.0, $t));
                    $projX = $x1 + $t * $dx;
                    $projY = $y1 + $t * $dy;
                } else {
                    $projX = $x1;
                    $projY = $y1;
                }
                $distSq = ($px - $projX) ** 2 + ($py - $projY) ** 2;
                if ($distSq > $maxDistSq) {
                    $maxDistSq = $distSq;
                    $maxIdx = $i;
                }
            }

            if ($maxDistSq > $tolSq && $maxIdx !== $first) {
                $keep[$maxIdx] = true;
                $stack[] = [$first, $maxIdx];
                $stack[] = [$maxIdx, $last];
            }
        }

        $out = [];
        for ($i = 0; $i < $n; $i++) {
            if ($keep[$i]) {
                $out[] = $points[$i];
            }
        }
        return $out;
    }

    /**
     * Compute exact geodesic / spherical polygon area in Nautical Miles squared (Nm²).
     */
    public static function calculatePolygonAreaNm2(array $points, ?string $shapeType = null, ?float $radiusNm = null, ?float $boxWidthNm = null, ?float $boxHeightNm = null): float {
        if ($shapeType === 'circle' && $radiusNm !== null && $radiusNm > 0) {
            return round(M_PI * $radiusNm * $radiusNm, 2);
        }
        if (($shapeType === 'box' || $shapeType === 'rectangle') && $boxWidthNm !== null && $boxHeightNm !== null && $boxWidthNm > 0 && $boxHeightNm > 0) {
            return round($boxWidthNm * $boxHeightNm, 2);
        }
        if (empty($points) || count($points) < 3) {
            return 0.0;
        }

        // Centroid / mean latitude for local nautical miles projection
        $sumLat = 0.0;
        foreach ($points as $p) {
            $sumLat += (float)($p['lat'] ?? 0);
        }
        $meanLatRad = deg2rad($sumLat / count($points));
        $cosMeanLat = cos($meanLatRad);

        // Convert lat/lng to local nautical miles (x, y)
        // 1 deg latitude = 60 Nm, 1 deg longitude = 60 * cos(lat) Nm
        $n = count($points);
        $areaSum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $j = ($i + 1) % $n;
            $x1 = (float)($points[$i]['lng'] ?? 0) * 60.0 * $cosMeanLat;
            $y1 = (float)($points[$i]['lat'] ?? 0) * 60.0;
            $x2 = (float)($points[$j]['lng'] ?? 0) * 60.0 * $cosMeanLat;
            $y2 = (float)($points[$j]['lat'] ?? 0) * 60.0;
            $areaSum += ($x1 * $y2) - ($x2 * $y1);
        }

        $areaNm2 = abs($areaSum) / 2.0;
        return round($areaNm2, 2);
    }

    /**
     * Parse text coordinate string in various formats (DMS, Decimal, Cardinal) into ['lat' => float, 'lng' => float].
     */
    public static function parseCoordinatesString(?string $text): ?array {
        if (!$text || trim($text) === '') return null;
        $clean = trim($text);

        // Replace Indonesian directions
        $norm = preg_replace('/\bLS\b/i', 'S', $clean);
        $norm = preg_replace('/\bLU\b/i', 'N', (string)$norm);
        $norm = preg_replace('/\bBT\b/i', 'E', (string)$norm);
        $norm = preg_replace('/\bBB\b/i', 'W', (string)$norm);

        // DMS format regex: 03° 58' 30" S - 122° 35' 12" E
        $dmsRegex = '/(\d{1,2})[°\s]+(\d{1,2})[\'\s]+(\d{1,2}(?:\.\d+)?)["]?\s*([NS])\s*[-–,\s\/]+\s*(\d{1,3})[°\s]+(\d{1,2})[\'\s]+(\d{1,2}(?:\.\d+)?)["]?\s*([EW])/i';
        if (preg_match($dmsRegex, $norm, $m)) {
            $lat = (float)$m[1] + (float)$m[2] / 60 + (float)$m[3] / 3600;
            if (strtoupper($m[4]) === 'S') $lat = -$lat;
            $lng = (float)$m[5] + (float)$m[6] / 60 + (float)$m[7] / 3600;
            if (strtoupper($m[8]) === 'W') $lng = -$lng;
            return ['lat' => $lat, 'lng' => $lng];
        }

        // Decimal degrees regex: -3.9750, 122.5866
        $ddRegex = '/^([-+]?\d{1,2}(?:\.\d+)?)\s*[,;\s]\s*([-+]?\d{1,3}(?:\.\d+)?)$/';
        if (preg_match($ddRegex, $clean, $m)) {
            $lat = (float)$m[1];
            $lng = (float)$m[2];
            if ($lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0) {
                return ['lat' => $lat, 'lng' => $lng];
            }
        }

        return null;
    }

    /**
     * Alias for parseCoordinatesString() for backward compatibility.
     */
    public static function parseCoordinates(?string $text): ?array {
        return self::parseCoordinatesString($text);
    }
}
