<?php
/**
 * QR-SAR - Local Sulawesi Tenggara Maritime Router (Weighted A* + Supercover LOS)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * 100% offline-capable maritime routing using storage/geodata/sultra_sea_mask.bin.gz.
 */

declare(strict_types=1);

class SeaRouterService {
    private const MAX_NODES = 250000;
    private const HEURISTIC_WEIGHT = 1.20;
    private const SQRT2 = 1.4142135623730951;
    private const COAST_PENALTY = 0.18;

    private static ?array $mask = null;
    private static bool $loadAttempted = false;

    public static function getMaskPath(): string {
        $storageDir = defined('STORAGE_DIR') ? STORAGE_DIR : (dirname(__DIR__) . '/storage');
        return $storageDir . '/geodata/sultra_sea_mask.bin.gz';
    }

    /**
     * Reset cached mask (useful in unit tests).
     */
    public static function resetCache(): void {
        self::$mask = null;
        self::$loadAttempted = false;
    }

    private static function loadMask(): ?array {
        if (self::$loadAttempted) {
            return self::$mask;
        }
        self::$loadAttempted = true;

        $path = self::getMaskPath();
        if (!is_file($path)) {
            return null;
        }
        $gz = @file_get_contents($path);
        if ($gz === false || $gz === '') {
            return null;
        }
        $raw = @gzdecode($gz);
        if ($raw === false || strlen($raw) < 32) {
            return null;
        }

        $hdr = unpack('a4magic/vversion/vflags/gminLat/gmaxLat/gminLng/gmaxLng/gstep/vrows/vcols', substr($raw, 0, 32));
        if (!is_array($hdr) || ($hdr['magic'] ?? '') !== 'QRSM') {
            return null;
        }

        $rows = (int)$hdr['rows'];
        $cols = (int)$hdr['cols'];
        $expectedBytes = intdiv($rows * $cols + 7, 8);
        $bits = substr($raw, 32);
        if ($rows <= 0 || $cols <= 0 || strlen($bits) < $expectedBytes) {
            return null;
        }

        self::$mask = [
            'minLat' => (float)$hdr['minLat'],
            'maxLat' => (float)$hdr['maxLat'],
            'minLng' => (float)$hdr['minLng'],
            'maxLng' => (float)$hdr['maxLng'],
            'step' => (float)$hdr['step'],
            'rows' => $rows,
            'cols' => $cols,
            'bits' => $bits,
        ];
        return self::$mask;
    }

    public static function isInBounds(float $lat, float $lng): bool {
        $m = self::loadMask();
        if ($m === null) {
            return false;
        }
        return $lat >= $m['minLat'] && $lat <= $m['maxLat']
            && $lng >= $m['minLng'] && $lng <= $m['maxLng'];
    }

    public static function isSea(float $lat, float $lng): bool {
        $m = self::loadMask();
        if ($m === null) {
            return false;
        }
        $r = (int)floor(($lat - $m['minLat']) / $m['step']);
        $c = (int)floor(($lng - $m['minLng']) / $m['step']);
        if ($r < 0 || $r >= $m['rows'] || $c < 0 || $c >= $m['cols']) {
            return false;
        }
        $idx = $r * $m['cols'] + $c;
        return ((ord($m['bits'][$idx >> 3]) >> ($idx & 7)) & 1) === 1;
    }

    private static function cellToLatLng(array $m, int $r, int $c): array {
        return [
            'lat' => round($m['minLat'] + ($r + 0.5) * $m['step'], 6),
            'lng' => round($m['minLng'] + ($c + 0.5) * $m['step'], 6),
        ];
    }

    private static function isSeaCell(array $m, int $r, int $c): bool {
        if ($r < 0 || $r >= $m['rows'] || $c < 0 || $c >= $m['cols']) {
            return false;
        }
        $idx = $r * $m['cols'] + $c;
        return ((ord($m['bits'][$idx >> 3]) >> ($idx & 7)) & 1) === 1;
    }

    /**
     * Find the closest navigable sea cell within $maxRadiusCells of ($lat, $lng).
     */
    public static function findNearestSeaPoint(float $lat, float $lng, int $maxRadiusCells = 8): ?array {
        $m = self::loadMask();
        if ($m === null || !self::isInBounds($lat, $lng)) {
            return null;
        }

        $r0 = max(0, min($m['rows'] - 1, (int)floor(($lat - $m['minLat']) / $m['step'])));
        $c0 = max(0, min($m['cols'] - 1, (int)floor(($lng - $m['minLng']) / $m['step'])));

        if (self::isSeaCell($m, $r0, $c0)) {
            $pt = self::cellToLatLng($m, $r0, $c0);
            return [
                'lat' => $pt['lat'],
                'lng' => $pt['lng'],
                'row' => $r0,
                'col' => $c0,
                'distanceKm' => 0.0,
            ];
        }

        $best = null;
        $bestDistSq = PHP_FLOAT_MAX;

        for ($rad = 1; $rad <= $maxRadiusCells; $rad++) {
            for ($dr = -$rad; $dr <= $rad; $dr++) {
                for ($dc = -$rad; $dc <= $rad; $dc++) {
                    if (abs($dr) !== $rad && abs($dc) !== $rad) {
                        continue;
                    }
                    $r = $r0 + $dr;
                    $c = $c0 + $dc;
                    if (!self::isSeaCell($m, $r, $c)) {
                        continue;
                    }
                    $distSq = $dr * $dr + $dc * $dc;
                    if ($distSq < $bestDistSq) {
                        $bestDistSq = $distSq;
                        $best = [$r, $c];
                    }
                }
            }
            if ($best !== null) {
                break;
            }
        }

        if ($best === null) {
            return null;
        }

        $pt = self::cellToLatLng($m, $best[0], $best[1]);
        $distKm = GeoHelper::calculateDistanceHaversine($lat, $lng, $pt['lat'], $pt['lng'])['kmRaw'];

        return [
            'lat' => $pt['lat'],
            'lng' => $pt['lng'],
            'row' => $best[0],
            'col' => $best[1],
            'distanceKm' => $distKm,
        ];
    }

    /**
     * Find a coastal land cell adjacent to navigable sea, starting near ($fromLat, $fromLng)
     * and biased toward ($towardLat, $towardLng) within $maxRadiusKm.
     * Useful both for near-origin coastal fallback and coastal_near_lkp launch search.
     */
    public static function findNearestLandCoastPoint(
        float $fromLat,
        float $fromLng,
        float $towardLat,
        float $towardLng,
        float $maxRadiusKm = 40.0
    ): ?array {
        $m = self::loadMask();
        if ($m === null || !self::isInBounds($fromLat, $fromLng)) {
            return null;
        }

        $maxCells = max(4, (int)ceil($maxRadiusKm / ($m['step'] * 111.0)));
        $r0 = max(0, min($m['rows'] - 1, (int)floor(($fromLat - $m['minLat']) / $m['step'])));
        $c0 = max(0, min($m['cols'] - 1, (int)floor(($fromLng - $m['minLng']) / $m['step'])));
        $fromIsSea = self::isSeaCell($m, $r0, $c0);

        $best = null;
        $bestScore = PHP_FLOAT_MAX;

        // Expand outward; once coastal candidates are found, check a few extra rings to honor direction bias
        $foundAtRad = null;
        $dirs4 = [[-1, 0], [1, 0], [0, -1], [0, 1]];

        for ($rad = 0; $rad <= $maxCells; $rad++) {
            if ($foundAtRad !== null && $rad > $foundAtRad + 10) {
                break;
            }
            for ($dr = -$rad; $dr <= $rad; $dr++) {
                for ($dc = -$rad; $dc <= $rad; $dc++) {
                    if ($rad > 0 && abs($dr) !== $rad && abs($dc) !== $rad) {
                        continue;
                    }
                    $r = $r0 + $dr;
                    $c = $c0 + $dc;
                    if ($r < 1 || $r >= $m['rows'] - 1 || $c < 1 || $c >= $m['cols'] - 1) {
                        continue;
                    }

                    // Candidate must be a LAND cell adjacent to a SEA cell
                    if (self::isSeaCell($m, $r, $c)) {
                        continue;
                    }

                    $adjSea = null;
                    foreach ($dirs4 as [$ar, $ac]) {
                        if (self::isSeaCell($m, $r + $ar, $c + $ac)) {
                            $adjSea = [$r + $ar, $c + $ac];
                            break;
                        }
                    }
                    if ($adjSea === null) {
                        continue;
                    }

                    $landPt = self::cellToLatLng($m, $r, $c);
                    $distFrom = GeoHelper::calculateDistanceHaversine($fromLat, $fromLng, $landPt['lat'], $landPt['lng'])['kmRaw'];
                    if ($distFrom > $maxRadiusKm) {
                        continue;
                    }
                    $distToward = GeoHelper::calculateDistanceHaversine($landPt['lat'], $landPt['lng'], $towardLat, $towardLng)['kmRaw'];

                    // If searching from sea (e.g. coastal_near_lkp), weight closeness to sea LKP heavily;
                    // if searching from inland base, balance closeness to base + progress toward destination
                    $score = $fromIsSea ? ($distFrom + 0.25 * $distToward) : ($distFrom + 0.35 * $distToward);
                    if ($score < $bestScore) {
                        $bestScore = $score;
                        $seaPt = self::cellToLatLng($m, $adjSea[0], $adjSea[1]);
                        $best = [
                            'lat' => $landPt['lat'],
                            'lng' => $landPt['lng'],
                            'seaLat' => $seaPt['lat'],
                            'seaLng' => $seaPt['lng'],
                            'distanceKm' => $distFrom,
                        ];
                        if ($foundAtRad === null) {
                            $foundAtRad = $rad;
                        }
                    }
                }
            }
        }

        return $best;
    }

    /**
     * Route through navigable Sultra waters from ($startLat, $startLng) to ($endLat, $endLng).
     */
    public static function route(
        float $startLat,
        float $startLng,
        float $endLat,
        float $endLng,
        int $snapRadiusCells = 8
    ): array {
        $t0 = microtime(true);

        // Identical or near-identical coordinates (< 5m)
        if (abs($startLat - $endLat) < 0.00005 && abs($startLng - $endLng) < 0.00005) {
            return [
                'success' => true,
                'points' => [
                    ['lat' => $startLat, 'lng' => $startLng],
                    ['lat' => $endLat, 'lng' => $endLng],
                ],
                'degraded' => false,
                'warning' => null,
                'elapsedMs' => round((microtime(true) - $t0) * 1000.0, 2),
                'nodesExpanded' => 0,
            ];
        }

        $m = self::loadMask();
        if ($m === null) {
            return self::degradedDirect($startLat, $startLng, $endLat, $endLng, $t0, 'Aset masker maritim Sultra tidak tersedia — menggunakan garis lurus.');
        }

        if (!self::isInBounds($startLat, $startLng) || !self::isInBounds($endLat, $endLng)) {
            return self::degradedDirect($startLat, $startLng, $endLat, $endLng, $t0, 'Koordinat berada di luar cakupan grid maritim Sulawesi Tenggara — segmen laut menggunakan garis lurus.');
        }

        $startSnap = self::findNearestSeaPoint($startLat, $startLng, $snapRadiusCells);
        $endSnap = self::findNearestSeaPoint($endLat, $endLng, $snapRadiusCells);
        if ($startSnap === null || $endSnap === null) {
            return self::degradedDirect($startLat, $startLng, $endLat, $endLng, $t0, 'Titik asal atau tujuan terlalu jauh di pedalaman darat untuk rute khusus laut.');
        }

        $sr = (int)$startSnap['row'];
        $sc = (int)$startSnap['col'];
        $er = (int)$endSnap['row'];
        $ec = (int)$endSnap['col'];

        // Fast path: direct supercover line-of-sight over open water!
        if (self::hasLineOfSight($m, $sr, $sc, $er, $ec)) {
            return [
                'success' => true,
                'points' => [
                    ['lat' => $startLat, 'lng' => $startLng],
                    ['lat' => $endLat, 'lng' => $endLng],
                ],
                'degraded' => false,
                'warning' => null,
                'elapsedMs' => round((microtime(true) - $t0) * 1000.0, 2),
                'nodesExpanded' => 0,
            ];
        }

        // Run Weighted 8-direction A* with flat binary min-heap
        [$gridPath, $nodesExpanded] = self::runWeightedAStar($m, $sr, $sc, $er, $ec);
        if (empty($gridPath)) {
            return self::degradedDirect($startLat, $startLng, $endLat, $endLng, $t0, 'Perairan antara titik asal dan LKP tidak terhubung langsung (mis. perairan tertutup) — menggunakan garis lurus.', $nodesExpanded);
        }

        // Smooth staircase path using Supercover Bresenham Line-of-Sight string-pulling
        $smoothed = self::smoothGridPath($m, $gridPath);

        // Convert grid cells back to exact lat/lng, anchoring exact start & end coordinates
        $out = [['lat' => $startLat, 'lng' => $startLng]];
        $smCount = count($smoothed);
        for ($i = 0; $i < $smCount; $i++) {
            [$r, $c] = $smoothed[$i];
            $pt = self::cellToLatLng($m, $r, $c);
            // Avoid duplicating start/end if within ~50m
            if ($i === 0 && abs($pt['lat'] - $startLat) < 0.0005 && abs($pt['lng'] - $startLng) < 0.0005) {
                continue;
            }
            if ($i === $smCount - 1 && abs($pt['lat'] - $endLat) < 0.0005 && abs($pt['lng'] - $endLng) < 0.0005) {
                continue;
            }
            $out[] = $pt;
        }
        $out[] = ['lat' => $endLat, 'lng' => $endLng];

        return [
            'success' => true,
            'points' => $out,
            'degraded' => false,
            'warning' => null,
            'elapsedMs' => round((microtime(true) - $t0) * 1000.0, 2),
            'nodesExpanded' => $nodesExpanded,
        ];
    }

    private static function degradedDirect(
        float $startLat,
        float $startLng,
        float $endLat,
        float $endLng,
        float $t0,
        string $warning,
        int $nodesExpanded = 0
    ): array {
        return [
            'success' => true,
            'points' => [
                ['lat' => $startLat, 'lng' => $startLng],
                ['lat' => $endLat, 'lng' => $endLng],
            ],
            'degraded' => true,
            'warning' => $warning,
            'elapsedMs' => round((microtime(true) - $t0) * 1000.0, 2),
            'nodesExpanded' => $nodesExpanded,
        ];
    }

    /**
     * Weighted 8-direction A* on packed bitfield with flat binary heap and corner-cut guard.
     * @return array{0: array<int, array{0:int,1:int}>, 1: int}
     */
    private static function runWeightedAStar(array $m, int $sr, int $sc, int $er, int $ec): array {
        $rows = $m['rows'];
        $cols = $m['cols'];
        $bits = $m['bits'];

        $startIdx = $sr * $cols + $sc;
        $goalIdx = $er * $cols + $ec;

        $heapF = [];
        $heapIdx = [];
        $heapSize = 0;

        $gScore = [$startIdx => 0.0];
        $cameFrom = [];
        $closed = [];

        $dr0 = abs($er - $sr);
        $dc0 = abs($ec - $sc);
        $h0 = ($dr0 > $dc0 ? ($dr0 + 0.41421356237 * $dc0) : ($dc0 + 0.41421356237 * $dr0)) * self::HEURISTIC_WEIGHT;

        $heapF[0] = $h0;
        $heapIdx[0] = $startIdx;
        $heapSize = 1;

        $dirs = [
            [-1,  0, 1.0],
            [ 1,  0, 1.0],
            [ 0, -1, 1.0],
            [ 0,  1, 1.0],
            [-1, -1, self::SQRT2],
            [-1,  1, self::SQRT2],
            [ 1, -1, self::SQRT2],
            [ 1,  1, self::SQRT2],
        ];

        $nodesExpanded = 0;

        while ($heapSize > 0) {
            // Pop min from binary heap
            $curr = $heapIdx[0];
            $heapSize--;
            if ($heapSize > 0) {
                $lastF = $heapF[$heapSize];
                $lastI = $heapIdx[$heapSize];
                $pos = 0;
                $half = $heapSize >> 1;
                while ($pos < $half) {
                    $left = ($pos << 1) + 1;
                    $right = $left + 1;
                    $child = ($right < $heapSize && $heapF[$right] < $heapF[$left]) ? $right : $left;
                    if ($lastF <= $heapF[$child]) {
                        break;
                    }
                    $heapF[$pos] = $heapF[$child];
                    $heapIdx[$pos] = $heapIdx[$child];
                    $pos = $child;
                }
                $heapF[$pos] = $lastF;
                $heapIdx[$pos] = $lastI;
            }

            if (isset($closed[$curr])) {
                continue;
            }
            $closed[$curr] = true;
            $nodesExpanded++;

            if ($curr === $goalIdx) {
                $path = [];
                $node = $goalIdx;
                while ($node !== $startIdx) {
                    $path[] = [intdiv($node, $cols), $node % $cols];
                    $node = $cameFrom[$node];
                }
                $path[] = [$sr, $sc];
                return [array_reverse($path), $nodesExpanded];
            }

            if ($nodesExpanded >= self::MAX_NODES) {
                return [[], $nodesExpanded];
            }

            $r = intdiv($curr, $cols);
            $c = $curr % $cols;
            $gCurr = $gScore[$curr];

            foreach ($dirs as [$dr, $dc, $stepCost]) {
                $nr = $r + $dr;
                $nc = $c + $dc;
                if ($nr < 0 || $nr >= $rows || $nc < 0 || $nc >= $cols) {
                    continue;
                }
                $nIdx = $nr * $cols + $nc;
                if (isset($closed[$nIdx])) {
                    continue;
                }
                if (((ord($bits[$nIdx >> 3]) >> ($nIdx & 7)) & 1) === 0) {
                    continue;
                }

                // Prevent diagonal corner-cutting across land corners
                if ($dr !== 0 && $dc !== 0) {
                    $o1 = ($r + $dr) * $cols + $c;
                    $o2 = $r * $cols + ($c + $dc);
                    if ((((ord($bits[$o1 >> 3]) >> ($o1 & 7)) & 1) === 0)
                        || (((ord($bits[$o2 >> 3]) >> ($o2 & 7)) & 1) === 0)) {
                        continue;
                    }
                }

                // Slight coastal clearance penalty when 4-adjacent to land (keeps boats off headlands)
                $penalty = 0.0;
                if ($nIdx !== $goalIdx && $nr > 0 && $nr < $rows - 1 && $nc > 0 && $nc < $cols - 1) {
                    $u = $nIdx - $cols;
                    $d = $nIdx + $cols;
                    $l = $nIdx - 1;
                    $rg = $nIdx + 1;
                    if ((((ord($bits[$u >> 3]) >> ($u & 7)) & 1) === 0)
                        || (((ord($bits[$d >> 3]) >> ($d & 7)) & 1) === 0)
                        || (((ord($bits[$l >> 3]) >> ($l & 7)) & 1) === 0)
                        || (((ord($bits[$rg >> 3]) >> ($rg & 7)) & 1) === 0)) {
                        $penalty = self::COAST_PENALTY;
                    }
                }

                $tentG = $gCurr + $stepCost + $penalty;
                if (!isset($gScore[$nIdx]) || $tentG < $gScore[$nIdx]) {
                    $gScore[$nIdx] = $tentG;
                    $cameFrom[$nIdx] = $curr;

                    $adr = abs($er - $nr);
                    $adc = abs($ec - $nc);
                    $h = ($adr > $adc ? ($adr + 0.41421356237 * $adc) : ($adc + 0.41421356237 * $adr)) * self::HEURISTIC_WEIGHT;
                    $f = $tentG + $h;

                    // Push into binary min-heap
                    $pos = $heapSize++;
                    while ($pos > 0) {
                        $parent = ($pos - 1) >> 1;
                        if ($f >= $heapF[$parent]) {
                            break;
                        }
                        $heapF[$pos] = $heapF[$parent];
                        $heapIdx[$pos] = $heapIdx[$parent];
                        $pos = $parent;
                    }
                    $heapF[$pos] = $f;
                    $heapIdx[$pos] = $nIdx;
                }
            }
        }

        return [[], $nodesExpanded];
    }

    /**
     * Supercover Bresenham Line-of-Sight check: returns true ONLY if EVERY cell
     * touched by the segment from (r1, c1) to (r2, c2) is navigable SEA.
     */
    private static function hasLineOfSight(array $m, int $r1, int $c1, int $r2, int $c2): bool {
        $rows = $m['rows'];
        $cols = $m['cols'];
        $bits = $m['bits'];

        $dr = abs($r2 - $r1);
        $dc = abs($c2 - $c1);
        $sr = $r1 < $r2 ? 1 : -1;
        $sc = $c1 < $c2 ? 1 : -1;

        $r = $r1;
        $c = $c1;
        $err = $dr - $dc;

        while (true) {
            if ($r < 0 || $r >= $rows || $c < 0 || $c >= $cols) {
                return false;
            }
            $idx = $r * $cols + $c;
            if (((ord($bits[$idx >> 3]) >> ($idx & 7)) & 1) === 0) {
                return false;
            }
            if ($r === $r2 && $c === $c2) {
                return true;
            }

            $e2 = $err * 2;
            $stepR = $e2 > -$dc;
            $stepC = $e2 < $dr;

            if ($stepR && $stepC) {
                // Supercover: check BOTH orthogonal corner cells before diagonal step
                $o1 = ($r + $sr) * $cols + $c;
                $o2 = $r * $cols + ($c + $sc);
                if ((((ord($bits[$o1 >> 3]) >> ($o1 & 7)) & 1) === 0)
                    || (((ord($bits[$o2 >> 3]) >> ($o2 & 7)) & 1) === 0)) {
                    return false;
                }
                $err -= $dc;
                $err += $dr;
                $r += $sr;
                $c += $sc;
            } elseif ($stepR) {
                $err -= $dc;
                $r += $sr;
            } elseif ($stepC) {
                $err += $dr;
                $c += $sc;
            }
        }
    }

    /**
     * Greedy Line-of-Sight string-pulling (forward + backward pass for tightest maritime legs).
     * @param array<int, array{0:int,1:int}> $gridPath
     * @return array<int, array{0:int,1:int}>
     */
    private static function smoothGridPath(array $m, array $gridPath): array {
        $n = count($gridPath);
        if ($n <= 2) {
            return $gridPath;
        }

        $smoothed = [$gridPath[0]];
        $anchor = 0;

        while ($anchor < $n - 1) {
            // Binary/reverse search for farthest point visible from $anchor
            $farthest = $anchor + 1;
            for ($j = $n - 1; $j > $anchor + 1; $j--) {
                if (self::hasLineOfSight($m, $gridPath[$anchor][0], $gridPath[$anchor][1], $gridPath[$j][0], $gridPath[$j][1])) {
                    $farthest = $j;
                    break;
                }
            }
            $smoothed[] = $gridPath[$farthest];
            $anchor = $farthest;
        }

        return $smoothed;
    }
}
