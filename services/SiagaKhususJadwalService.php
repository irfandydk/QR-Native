<?php
/**
 * QR-SAR - Layanan Jadwal Piket, Regu Personil & Rekap Kehadiran Otomatis Siaga SAR Khusus
 * KPP Kelas A Kendari - Basarnas
 *
 * Mengelola matriks jadwal (regu x tanggal), preset resmi Jadwal Nataru 2026/2027,
 * daftar hadir harian otomatis dengan override status (Hadir/Sakit/Cuti/Izin/DL),
 * sinkronisasi dari hasil Smart Parse WA, impor jadwal AI, dan format WA Rekap Kehadiran.
 */

declare(strict_types=1);

class SiagaKhususJadwalService {
    public const POS_KODE_MAP = [
        'SK1' => 'Bandara Haluoleo',
        'SK2' => 'Pelabuhan Feri Kendari',
        'SK3' => 'Pelabuhan Torobullu',
        'SK4' => 'Pelabuhan Amolenggo',
        'SK'  => 'Siaga Khusus (08.00-20.00 WITA)',
    ];

    public const VALID_STATUS = ['HADIR', 'SAKIT', 'CUTI', 'IZIN', 'DINAS_LUAR', 'TIDAK_HADIR'];

    /** @var array<string, array{raw_clean: string, base: string, tokens: array<int, string>, sig_tokens: array<int, string>, phonetic_tokens: array<int, string>, compact: string, phonetic_compact: string}> */
    private static array $profileCache = [];

    /**
     * Memetakan nama/keyword satuan ke id_posko pada periode tertentu.
     */
    private static function matchPoskoId(array $poskos, array $keywords): ?int {
        foreach ($keywords as $kw) {
            foreach ($poskos as $p) {
                $hay = strtolower((string)($p['nama_unit_wa'] ?? '') . ' ' . ($p['label_personil_pdf'] ?? ''));
                if (str_contains($hay, $kw)) {
                    return (int)$p['id_posko'];
                }
            }
        }
        return null;
    }

    public static function resolveLokasiKode(string $kode): string {
        $k = strtoupper(trim($kode));
        return self::POS_KODE_MAP[$k] ?? ($k !== '' ? $k : 'Siaga Khusus');
    }

    /**
     * Klasifikasi kategori resmi laporan WA daftar hadir: KANTOR | POS | UNIT.
     */
    public static function classifyCategory(int $grupNo, string $grupNama): string {
        if ($grupNo === 0) {
            return 'KANTOR';
        }
        $low = strtolower(trim($grupNama));
        if (str_contains($low, 'unit siaga') || preg_match('/\buss\b/i', $low)) {
            return 'UNIT';
        }
        if (preg_match('/\bpos\s+sar\b|\bpos\b/i', $low)) {
            return 'POS';
        }
        if (
            $grupNo === 1
            || $grupNo === 2
            || str_contains($low, 'kantor')
            || str_contains($low, 'kpp')
            || str_contains($low, 'pacitan')
            || preg_match('/\bkn\.?\s*sar\b/i', $low)
        ) {
            return 'KANTOR';
        }
        return $grupNo === 7 ? 'UNIT' : 'POS';
    }

    public static function categoryLabel(string $cat): string {
        return match (strtoupper($cat)) {
            'KANTOR' => 'Kantor SAR',
            'UNIT' => 'Unit Siaga SAR',
            default => 'Pos SAR',
        };
    }

    public static function cleanDisplayName(string $raw): string {
        $s = (string)(preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FE0E}\x{FE0F}\x{FEFF}]/u', '', $raw) ?? $raw);
        $s = str_replace("\xC2\xA0", ' ', $s);
        $s = str_replace(['☑️', '✅', '✓', '☑', '✔️', '❌', '✖'], '', $s);
        $s = trim($s);
        $s = (string)(preg_replace('/^(?:[\-\x{2022}\*•▪▫◦●○]+\s*|\d+\s*[\.\)\-:]\s*)+/u', '', $s) ?? $s);
        $s = trim($s, " \t\r\n•-*");
        return (string)(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    /**
     * Menghapus gelar akademik Indonesia (depan & belakang) tanpa merusak inisial nama (mis. "Makmur N.", "M. Hafiz P", "L.M. Syaiful Manafi.S")
     * dan mempertahankan suffix peran/status dalam tanda kurung (mis. "(Kom)", "(Cuti)") bila $preserveParens = true.
     */
    public static function stripAcademicTitles(string $name, bool $preserveParens = true): string {
        $s = self::cleanDisplayName($name);
        if ($s === '') {
            return '';
        }

        $paren = '';
        if (preg_match('/^(.*?)\s*(\([^)]+\))\s*$/u', $s, $pm)) {
            $baseCandidate = trim($pm[1]);
            if ($baseCandidate !== '') {
                $s = $baseCandidate;
                $paren = trim($pm[2]);
            }
        }

        // Hapus gelar depan hanya jika diikuti nama lain
        $s = (string)(preg_replace('/^(?:(?:prof|drs|dra|dr|ir|ns|apt)\.\s+)+(?=\S)/iu', '', $s) ?? $s);

        // Gelar belakang bertitik / spesifik (boleh didahului koma atau spasi)
        $dottedDeg = '(?:'
            . 'S\.\s*I\.\s*Kom\.?|S\.\s*I\.\s*P\.?|S\.\s*IP\.?|S\.\s*ST\.\s*[A-Za-z]+\.?|S\.\s*ST\.?|S\.\s*Tr\.\s*[A-Za-z]+\.?'
            . '|S\.\s*H\.\s*I\.?|S\.\s*Pd\.\s*I\.?|S\.\s*Sos\.?|S\.\s*Kom\.?|S\.\s*Kep\.?|S\.\s*Psi\.?|S\.\s*Farm\.?'
            . '|S\.\s*Hut\.?|S\.\s*Kel\.?|S\.\s*Par\.?|S\.\s*Ked\.?|S\.\s*Kes\.?|S\.\s*Keb\.?|S\.\s*Gz\.?'
            . '|S\.\s*Ag\.?|S\.\s*Ak\.?|S\.\s*KM\.?|S\.\s*Pd\.?|S\.\s*Si\.?|S\.\s*Pi\.?|S\.\s*Pt\.?|S\.\s*AP\.?|S\.\s*AB\.?'
            . '|S\.\s*H\.?|S\.\s*E\.?|S\.\s*T\.?|S\.\s*M\.?|S\.\s*P\.?'
            . '|M\.\s*I\.\s*Kom\.?|M\.\s*P\.\s*W\.\s*K\.?|M\.\s*A\.\s*P\.?|M\.\s*A\.\s*B\.?|M\.\s*Tr\.\s*[A-Za-z]+\.?'
            . '|M\.\s*Pd\.\s*I\.?|M\.\s*Si\.?|M\.\s*Kom\.?|M\.\s*Kes\.?|M\.\s*Kn\.?|M\.\s*Sc\.?|M\.\s*Pd\.?|M\.\s*Ak\.?|M\.\s*BA\.?'
            . '|M\.\s*M\.?|M\.\s*H\.?|M\.\s*T\.?|M\.\s*A\.?'
            . '|A\.\s*Md(?:[\.\s]+(?:Kep|Tra|Kom|Pel|T|Ak|KL|Keb|Kes|Far|Rad|Gz|Par|Log|M|A\.K))?\.?'
            . '|A\.\s*M\.\s*K\.?|A\.\s*Mk\.?|Amk\.?|AMd(?:\.\s*[A-Za-z]+)?\.?'
            . '|Ph\.?\s*D\.?|Apt\.?|Ns\.?'
            . ')';
        // Gelar singkat tanpa titik wajib didahului koma agar tidak menghapus bagian nama
        $compactCommaDeg = '(?:SH|SE|ST|SM|SP|SPd|SIP|SKM|SKom|SKep|SSos|MM|MH|MT|MA|MSi|MAP|MAB|MPd|MKom|MKes|MKn|AMK|AMd|Ns|Apt|PhD)\.?';

        for ($pass = 0; $pass < 6; $pass++) {
            $s = rtrim($s, " \t,;-");
            $next = (string)(preg_replace('/(?:\s*,\s*|\s+)' . $dottedDeg . '\s*$/iu', '', $s) ?? $s);
            if ($next === $s) {
                $next = (string)(preg_replace('/\s*,\s*' . $compactCommaDeg . '\s*$/iu', '', $s) ?? $s);
            }
            $next = rtrim($next, " \t,;-");
            if ($next === $s || $next === '') {
                break;
            }
            $s = $next;
        }

        $s = (string)(preg_replace('/\s+/u', ' ', trim($s, " \t,;-")) ?? $s);
        if ($preserveParens && $paren !== '') {
            return trim($s . ' ' . $paren);
        }
        return $s;
    }

    private static function phoneticToken(string $tok): string {
        $t = strtolower($tok);
        $t = str_replace(
            ['dh', 'th', 'kh', 'sy', 'sh', 'ph', 'ae', 'oe', 'dj', 'tj'],
            ['d',  't',  'k',  's',  's',  'f',  'ai', 'u',  'j',  'c'],
            $t
        );
        $t = str_replace(['y', 'v', 'z', 'q'], ['i', 'f', 's', 'k'], $t);
        return (string)(preg_replace('/([a-z])\1+/', '$1', $t) ?? $t);
    }

    /**
     * Profil normalisasi nama untuk pencocokan deterministik & deduplikasi.
     *
     * @return array{raw_clean: string, base: string, tokens: array<int, string>, sig_tokens: array<int, string>, phonetic_tokens: array<int, string>, compact: string, phonetic_compact: string}
     */
    public static function normalizeNameProfile(string $raw): array {
        if (isset(self::$profileCache[$raw])) {
            return self::$profileCache[$raw];
        }
        $clean = self::cleanDisplayName($raw);
        $base = self::stripAcademicTitles($clean, false);
        $base = (string)(preg_replace('/\([^)]*\)/u', ' ', $base) ?? $base);
        $lower = strtolower((string)(preg_replace('/[^a-zA-Z0-9]+/u', ' ', $base) ?? ''));
        $rawTokens = array_values(array_filter(explode(' ', trim($lower)), static fn(string $t): bool => $t !== ''));

        $tokens = [];
        $n = count($rawTokens);
        for ($i = 0; $i < $n; $i++) {
            $t = $rawTokens[$i];
            $next = $rawTokens[$i + 1] ?? '';
            if ($t === 'la' && $next === 'ode') {
                $tokens[] = 'laode';
                $i++;
                continue;
            }
            if ($t === 'wa' && $next === 'ode') {
                $tokens[] = 'waode';
                $i++;
                continue;
            }
            if ($t === 'l' && $next === 'm') {
                $tokens[] = 'laode';
                $tokens[] = 'muhammad';
                $i++;
                continue;
            }
            if ($t === 'lm') {
                $tokens[] = 'laode';
                $tokens[] = 'muhammad';
                continue;
            }
            if ($t === 'ld') {
                $tokens[] = 'laode';
                continue;
            }
            if ($t === 'wd') {
                $tokens[] = 'waode';
                continue;
            }
            if ($t === 'm') {
                $prevTok = $tokens[count($tokens) - 1] ?? '';
                $isLeadingOrAfterPrefix = (empty($tokens) || $prevTok === 'laode' || $prevTok === 'waode');
                if ($isLeadingOrAfterPrefix && $i < ($n - 1)) {
                    $tokens[] = 'muhammad';
                    continue;
                }
                $tokens[] = 'm';
                continue;
            }
            if (in_array($t, ['muh', 'moh', 'mohd', 'muhamad', 'mohamad', 'mohammad'], true)) {
                $tokens[] = 'muhammad';
                continue;
            }
            if ($t === 'abd') {
                $tokens[] = 'abdul';
                continue;
            }
            $tokens[] = $t;
        }

        // Gabungkan rangkaian inisial 1-huruf berurutan di akhir nama (mis. "Amiruddin A S" -> ["amiruddin", "as"])
        // agar "Amiruddin, A.S., S.Sos" dan "Amiruddin AS" memiliki token pembeda identik.
        if (count($tokens) >= 3) {
            $tailStart = count($tokens);
            while ($tailStart > 1 && strlen($tokens[$tailStart - 1]) === 1 && ctype_alpha($tokens[$tailStart - 1])) {
                $tailStart--;
            }
            $tailLen = count($tokens) - $tailStart;
            if ($tailLen >= 2 && $tailStart >= 1) {
                $mergedInitials = implode('', array_slice($tokens, $tailStart));
                $tokens = array_merge(array_slice($tokens, 0, $tailStart), [$mergedInitials]);
            }
        }

        $common = ['muhammad', 'abdul', 'laode', 'waode', 'andi', 'l', 's', 'a'];
        $sigTokens = array_values(array_filter($tokens, static fn(string $t): bool => strlen($t) >= 2 && !in_array($t, $common, true)));
        if (empty($sigTokens)) {
            $sigTokens = array_values(array_filter($tokens, static fn(string $t): bool => strlen($t) >= 2));
        }
        $phonTokens = array_map([self::class, 'phoneticToken'], $tokens);
        $compact = implode('', $tokens);
        $phonCompact = implode('', $phonTokens);

        $profile = [
            'raw_clean' => $clean,
            'base' => $base,
            'tokens' => $tokens,
            'sig_tokens' => $sigTokens,
            'phonetic_tokens' => $phonTokens,
            'compact' => $compact,
            'phonetic_compact' => $phonCompact,
        ];
        if (count(self::$profileCache) > 4000) {
            self::$profileCache = [];
        }
        self::$profileCache[$raw] = $profile;
        return $profile;
    }

    /**
     * Memetakan nama personil ke identitas unik roster ("id_regu|nama_lower") dengan jalur cepat exact-match.
     *
     * @return array{roster_key: string, id_regu: int, candidate: array<string, mixed>}|null
     */
    private static function resolveRosterIdentity(string $name, array $roster, ?int $preferredGrupNo = null, ?string $preferredReguHint = null): ?array {
        $clean = self::cleanDisplayName($name);
        if ($clean === '' || empty($roster)) {
            return null;
        }
        $low = mb_strtolower($clean);
        $exactMatches = [];
        foreach ($roster as $rc) {
            $rcClean = self::cleanDisplayName((string)($rc['nama'] ?? ''));
            if ($rcClean !== '' && mb_strtolower($rcClean) === $low) {
                $exactMatches[] = $rc;
            }
        }
        if (count($exactMatches) === 1) {
            $c = $exactMatches[0];
            $idRegu = (int)($c['id_regu'] ?? 0);
            return [
                'roster_key' => $idRegu > 0 ? ($idRegu . '|' . mb_strtolower(self::cleanDisplayName((string)$c['nama']))) : '',
                'id_regu' => $idRegu,
                'candidate' => $c,
            ];
        }
        $pool = !empty($exactMatches) ? $exactMatches : $roster;
        $m = self::matchCanonicalPerson($clean, $pool, $preferredGrupNo, $preferredReguHint);
        if ($m === null) {
            return null;
        }
        $c = $m['candidate'];
        $idRegu = (int)($c['id_regu'] ?? 0);
        return [
            'roster_key' => $idRegu > 0 ? ($idRegu . '|' . mb_strtolower(self::cleanDisplayName((string)$c['nama']))) : '',
            'id_regu' => $idRegu,
            'candidate' => $c,
        ];
    }

    private static function damerauLevenshtein(string $a, string $b): int {
        $lenA = strlen($a);
        $lenB = strlen($b);
        if ($lenA === 0) return $lenB;
        if ($lenB === 0) return $lenA;
        if ($a === $b) return 0;

        $d = [];
        for ($i = 0; $i <= $lenA; $i++) $d[$i][0] = $i;
        for ($j = 0; $j <= $lenB; $j++) $d[0][$j] = $j;

        for ($i = 1; $i <= $lenA; $i++) {
            for ($j = 1; $j <= $lenB; $j++) {
                $cost = ($a[$i - 1] === $b[$j - 1]) ? 0 : 1;
                $d[$i][$j] = min(
                    $d[$i - 1][$j] + 1,
                    $d[$i][$j - 1] + 1,
                    $d[$i - 1][$j - 1] + $cost
                );
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2] && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }
        return $d[$lenA][$lenB];
    }

    private static function tokenPairSimilarity(string $a, string $b): float {
        if ($a === $b) {
            return 1.0;
        }
        $pa = self::phoneticToken($a);
        $pb = self::phoneticToken($b);
        if ($pa === $pb && $pa !== '') {
            return 0.96;
        }
        $la = strlen($a);
        $lb = strlen($b);
        $minL = min($la, $lb);
        $maxL = max($la, $lb);
        if ($minL === 1 && $maxL >= 2 && $a[0] === $b[0]) {
            return 0.65;
        }
        if ($minL >= 4 && (str_starts_with($b, $a) || str_starts_with($a, $b))) {
            return 0.88;
        }
        if ($minL >= 3) {
            $dist = self::damerauLevenshtein($pa, $pb);
            $maxP = max(strlen($pa), strlen($pb));
            if ($maxP >= 8 && $dist <= 2) {
                return 0.86;
            }
            if ($maxP >= 5 && $dist <= 1) {
                return 0.88;
            }
            if ($maxP === 4 && $dist <= 1 && $pa[0] === $pb[0]) {
                return 0.80;
            }
        }
        return 0.0;
    }

    /**
     * Memilih ejaan nama tampilan yang paling rapi & lengkap saat menggabungkan dua varian tanpa jadwal resmi.
     */
    private static function pickCleanerDisplayName(string $a, string $b): string {
        $ca = self::cleanDisplayName($a);
        $cb = self::cleanDisplayName($b);
        if ($ca === '') return $cb;
        if ($cb === '') return $ca;

        $score = static function (string $raw, string $cleaned): float {
            $sc = 0.0;
            // Penalti bila input asli mengandung penomoran/simbol tak terlihat
            if (!preg_match('/^\s*\d+[\.\)\-:]/', $raw)) $sc += 5.0;
            if (!preg_match('/[\x{200B}-\x{200F}\x{2060}]/u', $raw)) $sc += 3.0;
            // Lebih suka nama dengan huruf kapital wajar (bukan semua huruf kecil / semua besar)
            $hasUpper = (bool)preg_match('/[A-Z]/', $cleaned);
            $hasLower = (bool)preg_match('/[a-z]/', $cleaned);
            if ($hasUpper && $hasLower) $sc += 4.0;
            $base = self::stripAcademicTitles($cleaned, false);
            $tokens = array_filter(preg_split('/\s+/', trim($base)) ?: []);
            $sc += count($tokens) * 1.5;
            $sc += min(strlen($base), 35) * 0.08;
            // Bonus kecil untuk gelar/info jelas jika jumlah token setara
            if (str_contains($cleaned, ',')) $sc += 0.3;
            return $sc;
        };

        return $score($b, $cb) > $score($a, $ca) ? $cb : $ca;
    }

    /**
     * Membangun katalog kandidat personil dari SiagaKhususRegu beserta flag jadwal aktif pada tanggal tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function buildRosterCandidates(int $idPeriode, string $tanggal): array {
        $db = getDB();
        $regus = self::getRegus($idPeriode);
        if (empty($regus)) {
            return [];
        }
        $jStmt = $db->prepare('SELECT id_regu, kode_tugas, lokasi_tugas FROM SiagaKhususJadwal WHERE id_periode = ? AND tanggal = ?');
        $jStmt->execute([$idPeriode, $tanggal]);
        $scheduledMap = [];
        foreach ($jStmt->fetchAll(PDO::FETCH_ASSOC) as $jr) {
            $scheduledMap[(int)$jr['id_regu']] = $jr;
        }

        $candidates = [];
        $seenCanon = [];
        foreach ($regus as $r) {
            $rid = (int)$r['id_regu'];
            $isSched = isset($scheduledMap[$rid]);
            $gNo = (int)$r['grup_hadir_no'];
            foreach ((array)($r['anggota'] ?? []) as $ang) {
                $nm = self::cleanDisplayName((string)($ang['nama'] ?? ''));
                if ($nm === '') continue;
                $ck = $gNo . '|' . $rid . '|' . mb_strtolower($nm);
                if (isset($seenCanon[$ck])) continue;
                $seenCanon[$ck] = true;
                $candidates[] = [
                    'nama' => $nm,
                    'peran' => trim((string)($ang['peran'] ?? '')),
                    'id_regu' => $rid,
                    'nama_regu' => (string)$r['nama_regu'],
                    'sub_satuan' => (string)$r['sub_satuan'],
                    'grup_hadir_no' => $gNo,
                    'grup_hadir_nama' => (string)$r['grup_hadir_nama'],
                    'kode_tugas' => $isSched ? (string)$scheduledMap[$rid]['kode_tugas'] : 'SK',
                    'lokasi_tugas' => $isSched ? (string)($scheduledMap[$rid]['lokasi_tugas'] ?: self::resolveLokasiKode((string)$scheduledMap[$rid]['kode_tugas'])) : '',
                    'is_scheduled_today' => $isSched,
                    '_profile' => self::normalizeNameProfile($nm),
                ];
            }
        }
        return $candidates;
    }

    /**
     * Mencegah nama tanpa inisial (mis. "Amiruddin" / "Amirudin" di USS Muna)
     * pernah disamakan dengan nama berinisial pembeda (mis. "Amiruddin, A.S., S.Sos" / "Amiruddin AS").
     *
     * @param array{tokens: array<int, string>} $p1
     * @param array{tokens: array<int, string>} $p2
     */
    private static function hasInitialOnlyExtra(array $p1, array $p2): bool {
        $t1 = $p1['tokens'] ?? [];
        $t2 = $p2['tokens'] ?? [];
        $c1 = count($t1);
        $c2 = count($t2);
        if ($c1 === 0 || $c2 === 0 || $c1 === $c2) {
            return false;
        }
        $short = $c1 < $c2 ? $t1 : $t2;
        $long = $c1 < $c2 ? $t2 : $t1;
        if (count($short) !== 1 || count($long) < 2) {
            return false;
        }
        if (self::phoneticToken($short[0]) !== self::phoneticToken($long[0])) {
            return false;
        }
        for ($i = 1; $i < count($long); $i++) {
            if (strlen($long[$i]) > 2) {
                return false;
            }
        }
        return true;
    }

    /**
     * Pencocokan deterministik bertingkat (exact -> phonetic -> token-set -> token-subset & fuzzy Damerau-Levenshtein).
     * Menolak kecocokan ambigu atau hanya sama kata umum (seperti "Muh.", "Muhammad", "Abdul", "La Ode").
     *
     * @param array<int, array<string, mixed>> $candidates
     * @return array{candidate: array<string, mixed>, score: float, method: string}|null
     */
    public static function matchCanonicalPerson(string $rawName, array $candidates, ?int $preferredGrupNo = null, ?string $preferredReguHint = null): ?array {
        if (empty($candidates)) {
            return null;
        }
        $inProf = self::normalizeNameProfile($rawName);
        if (empty($inProf['tokens']) || $inProf['compact'] === '') {
            return null;
        }

        $common = ['muhammad', 'abdul', 'laode', 'waode', 'andi', 'l', 's', 'a'];
        $inTokens = $inProf['tokens'];
        $inCount = count($inTokens);
        $inSorted = $inTokens;
        sort($inSorted);
        $inRawLower = mb_strtolower($inProf['raw_clean']);
        $reguHintClean = strtoupper(trim((string)($preferredReguHint ?? '')));

        $scored = [];
        foreach ($candidates as $cand) {
            $candName = self::cleanDisplayName((string)($cand['nama'] ?? ''));
            if ($candName === '') continue;
            $cProf = isset($cand['_profile']) && is_array($cand['_profile'])
                ? $cand['_profile']
                : self::normalizeNameProfile($candName);
            $cTokens = $cProf['tokens'];
            $cCount = count($cTokens);
            if ($cCount === 0 || $cProf['compact'] === '') continue;

            $baseScore = 0.0;
            $method = '';

            // 0. Exact raw clean match (membedakan mis. "Firman, S.I.P" vs "Firman, S.Sos")
            if (mb_strtolower($candName) === $inRawLower) {
                $baseScore = 105.0;
                $method = 'exact';
            } else {
                // Jika keduanya punya gelar berbeda untuk nama dasar pendek identik (mis. "Firman, S.I.P" vs "Firman, S.Sos"), anggap orang berbeda
                $inBaseLow = mb_strtolower(trim($inProf['base']));
                $cBaseLow = mb_strtolower(trim($cProf['base']));
                if ($inBaseLow !== '' && $inBaseLow === $cBaseLow && $inCount === 1) {
                    $inNoParen = trim((string)(preg_replace('/\([^)]*\)/u', '', $inProf['raw_clean']) ?? ''));
                    $cNoParen = trim((string)(preg_replace('/\([^)]*\)/u', '', $candName) ?? ''));
                    $inSuffix = strtolower((string)(preg_replace('/[^a-z]+/i', '', substr($inNoParen, strlen($inProf['base']))) ?? ''));
                    $cSuffix = strtolower((string)(preg_replace('/[^a-z]+/i', '', substr($cNoParen, strlen($cProf['base']))) ?? ''));
                    if ($inSuffix !== '' && $cSuffix !== '' && $inSuffix !== $cSuffix && !str_starts_with($inSuffix, $cSuffix) && !str_starts_with($cSuffix, $inSuffix)) {
                        continue;
                    }
                }
                // Guard ketat: nama tanpa inisial (mis. "Amiruddin" / "Amirudin") != nama berinisial pembeda ("Amiruddin, A.S., S.Sos" / "Amiruddin AS")
                if (self::hasInitialOnlyExtra($inProf, $cProf)) {
                    continue;
                }
            }
            if ($baseScore > 0.0) {
                // Already exact raw match
            } elseif ($inProf['compact'] === $cProf['compact']) {
                $baseScore = 100.0;
                $method = 'exact';
            } elseif ($inProf['phonetic_compact'] === $cProf['phonetic_compact'] && strlen($inProf['phonetic_compact']) >= 5) {
                $baseScore = 96.0;
                $method = 'phonetic';
            } else {
                $cSorted = $cTokens;
                sort($cSorted);
                if ($inCount >= 2 && $inCount === $cCount && $inSorted === $cSorted) {
                    $baseScore = 94.0;
                    $method = 'token_set';
                } elseif (strlen($inProf['phonetic_compact']) >= 7 && strlen($cProf['phonetic_compact']) >= 7
                    && self::damerauLevenshtein($inProf['phonetic_compact'], $cProf['phonetic_compact']) <= 1
                ) {
                    $baseScore = 92.0;
                    $method = 'fuzzy';
                } elseif (
                    (static function (array $p1, array $p2): bool {
                        $s = strlen($p1['phonetic_compact']) <= strlen($p2['phonetic_compact']) ? $p1 : $p2;
                        $l = strlen($p1['phonetic_compact']) <= strlen($p2['phonetic_compact']) ? $p2 : $p1;
                        return strlen($s['phonetic_compact']) >= 10
                            && count($s['sig_tokens']) >= 2
                            && strlen(implode('', $s['sig_tokens'])) >= 7
                            && str_starts_with($l['phonetic_compact'], $s['phonetic_compact']);
                    })($inProf, $cProf)
                ) {
                    $baseScore = 91.0;
                    $method = 'phonetic';
                } else {
                    // Token-level greedy best matching (tiap token kandidat dipakai maks sekali)
                    $usedCand = [];
                    $matchedSum = 0.0;
                    $matchedCount = 0;
                    $matchedSig = 0;
                    $matchedNonPrefixSig = 0;
                    $matchedExactSingle = false;
                    $minMatchedSim = 1.0;

                    foreach ($inTokens as $it) {
                        $bestSim = 0.0;
                        $bestIdx = -1;
                        foreach ($cTokens as $ci => $ct) {
                            if (isset($usedCand[$ci])) continue;
                            $sim = self::tokenPairSimilarity($it, $ct);
                            if ($sim > $bestSim) {
                                $bestSim = $sim;
                                $bestIdx = $ci;
                            }
                        }
                        if ($bestIdx >= 0 && $bestSim >= 0.65) {
                            $usedCand[$bestIdx] = true;
                            $matchedSum += $bestSim;
                            $matchedCount++;
                            if ($bestSim < $minMatchedSim) {
                                $minMatchedSim = $bestSim;
                            }
                            $isCommon = in_array($it, $common, true) || in_array($cTokens[$bestIdx], $common, true);
                            if (!$isCommon && strlen($it) >= 2 && strlen($cTokens[$bestIdx]) >= 2) {
                                $matchedSig++;
                                if ($bestSim >= 0.80) {
                                    $matchedNonPrefixSig++;
                                }
                            }
                            if ($inCount === 1 && $bestSim >= 0.88 && !$isCommon && strlen($it) >= 4) {
                                $ctMatched = $cTokens[$bestIdx];
                                $lenRatio = min(strlen($it), strlen($ctMatched)) / max(strlen($it), strlen($ctMatched));
                                $isCrossGroupSingleToMulti = ($cCount >= 2 && $preferredGrupNo !== null && isset($cand['grup_hadir_no']) && (int)$cand['grup_hadir_no'] !== $preferredGrupNo);
                                if ($isCrossGroupSingleToMulti) {
                                    if (strlen($it) >= 5 && self::phoneticToken($it) === self::phoneticToken($ctMatched)) {
                                        $matchedExactSingle = true;
                                    }
                                } else {
                                    $isPhonOrClose = (self::phoneticToken($it) === self::phoneticToken($ctMatched))
                                        || self::damerauLevenshtein(self::phoneticToken($it), self::phoneticToken($ctMatched)) <= 1;
                                    if ($lenRatio >= 0.70 || $isPhonOrClose) {
                                        $matchedExactSingle = true;
                                    }
                                }
                            }
                        }
                    }

                    if ($inCount === 1) {
                        // Satu kata (mis. "3.bambang", "Irfandi", "Sutoro"): wajib panjang >= 4 & bukan kata umum
                        if ($matchedExactSingle) {
                            $baseScore = ($matchedSum >= 0.99) ? 84.5 : 83.0;
                            $method = 'fuzzy';
                        }
                    } else {
                        $minSide = min($inCount, $cCount);
                        $coverage = $matchedSum / $minSide;
                        $isFullSideSubset = ($matchedCount === $minSide);
                        // Wajib minimal 1 token signifikan non-inisial agar "Muh. Rizal" tidak cocok ke "Muh. Ridwan"
                        // Izinkan coverage 0.75 bila seluruh sisi cocok + minimal 1 token non-umum kuat + inisial (mis. "Isradjiman S" -> "Israjidman Sumala")
                        $passesCoverage = $coverage >= 0.78
                            || ($isFullSideSubset && $matchedNonPrefixSig >= 1 && $coverage >= 0.75 && $matchedSum >= 1.50);
                        $isCrossGrup = ($preferredGrupNo !== null && isset($cand['grup_hadir_no']) && (int)$cand['grup_hadir_no'] !== $preferredGrupNo);
                        $inHasMarga = in_array('laode', $inTokens, true) || in_array('waode', $inTokens, true);
                        $cHasMarga = in_array('laode', $cTokens, true) || in_array('waode', $cTokens, true);
                        if ($isCrossGrup && $inHasMarga !== $cHasMarga && $matchedNonPrefixSig <= 1) {
                            $passesCoverage = false;
                        }
                        if ($matchedNonPrefixSig >= 1 && $matchedCount >= 2 && $passesCoverage) {
                            $bonus = ($isFullSideSubset && $matchedNonPrefixSig >= 2) ? 91.5
                                : ($isFullSideSubset ? 88.5 : 85.0);
                            $baseScore = $bonus + ((max($coverage, 0.78) - 0.78) * 14.0) - (abs($inCount - $cCount) * 0.4);
                            if ($matchedSig === 1 && $matchedCount === 2 && $minMatchedSim < 0.65) {
                                $baseScore = 0.0;
                            }
                            $method = 'fuzzy';
                        }
                    }
                }
            }

            if ($baseScore < 82.0) {
                continue;
            }

            $bonusPref = 0.0;
            $sameGrup = ($preferredGrupNo !== null && isset($cand['grup_hadir_no']) && (int)$cand['grup_hadir_no'] === $preferredGrupNo);
            if ($sameGrup) {
                $bonusPref += 4.0;
            }
            if (!empty($cand['is_scheduled_today'])) {
                $bonusPref += 2.0;
            }
            if ($sameGrup && $reguHintClean !== '' && !empty($cand['nama_regu'])) {
                $candReguUp = strtoupper(trim((string)$cand['nama_regu']));
                if ($candReguUp !== '' && preg_match('/\b' . preg_quote($candReguUp, '/') . '\b/', $reguHintClean)) {
                    $bonusPref += 15.0;
                }
            }

            $scored[] = [
                'candidate' => $cand,
                'base_score' => $baseScore,
                'score' => $baseScore + $bonusPref,
                'method' => $method,
            ];
        }

        if (empty($scored)) {
            return null;
        }

        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        $top = $scored[0];

        // Jika masih ada kandidat lain dengan skor nyaris sama pada kasus non-exact, tolak sebagai ambigu
        if (count($scored) > 1 && $top['base_score'] < 100.0) {
            $second = $scored[1];
            $topCand = $top['candidate'];
            $secCand = $second['candidate'];
            $diffPerson = mb_strtolower(self::cleanDisplayName((string)($topCand['nama'] ?? '')))
                !== mb_strtolower(self::cleanDisplayName((string)($secCand['nama'] ?? '')));
            if ($diffPerson && ($top['score'] - $second['score']) < 1.5) {
                return null;
            }
        }

        return [
            'candidate' => $top['candidate'],
            'score' => $top['score'],
            'method' => $top['method'],
        ];
    }

    private static function normalizeLooseName(string $raw): string {
        $prof = self::normalizeNameProfile($raw);
        return $prof['compact'];
    }

    /**
     * Ekstrak status kehadiran dari suffix tanda kurung bila berupa status absen (Cuti/Sakit/Izin/DL/Alpha).
     * Suffix peran seperti "(Kom)" tetap dipertahankan pada nama tampilan.
     *
     * @return array{nama: string, status: ?string, keterangan: string}
     */
    private static function extractInlineAttendanceStatus(string $raw): array {
        $cleaned = self::cleanDisplayName($raw);
        if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $cleaned, $m)) {
            $note = strtolower(trim($m[2]));
            $st = null;
            if (str_contains($note, 'sakit')) $st = 'SAKIT';
            elseif (str_contains($note, 'cuti')) $st = 'CUTI';
            elseif (str_contains($note, 'izin') || str_contains($note, 'ijin')) $st = 'IZIN';
            elseif (str_contains($note, 'dinas') || $note === 'dl') $st = 'DINAS_LUAR';
            elseif (str_contains($note, 'tk') || str_contains($note, 'alpha') || str_contains($note, 'tidak hadir')) $st = 'TIDAK_HADIR';
            if ($st !== null) {
                return [
                    'nama' => self::cleanDisplayName($m[1]),
                    'status' => $st,
                    'keterangan' => trim($m[2]),
                ];
            }
        }
        return ['nama' => $cleaned, 'status' => null, 'keterangan' => ''];
    }

    /**
     * Menentukan grup kehadiran (nomor, nama, sub_satuan) untuk sebuah posko dari regu terjadwal
     * atau fallback deterministik berdasarkan nama unit posko bila preset jadwal belum dimuat.
     *
     * @return array{grup_no: int, grup_nama: string, sub_satuan: string}
     */
    private static function resolvePoskoAttendanceGroup(array $posko, array $regus): array {
        $pid = (int)($posko['id_posko'] ?? 0);
        if ($pid > 0) {
            foreach ($regus as $r) {
                if ((int)($r['id_posko'] ?? 0) === $pid) {
                    return [
                        'grup_no' => (int)$r['grup_hadir_no'],
                        'grup_nama' => (string)$r['grup_hadir_nama'],
                        'sub_satuan' => (string)$r['sub_satuan'],
                    ];
                }
            }
        }

        $hay = strtolower(trim((string)($posko['nama_unit_wa'] ?? '') . ' ' . (string)($posko['label_personil_pdf'] ?? '')));
        if (str_contains($hay, 'pacitan')) {
            return ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub_satuan' => 'KN. SAR Pacitan'];
        }
        if (str_contains($hay, 'kolaka') || str_contains($hay, '307')) {
            return ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub_satuan' => 'Pos SAR Kolaka'];
        }
        if (str_contains($hay, 'bau-bau') || str_contains($hay, 'baubau') || str_contains($hay, 'bau bau') || str_contains($hay, '210')) {
            return ['grup_no' => 4, 'grup_nama' => 'Pos SAR Bau-Bau dan RB 210', 'sub_satuan' => 'Pos SAR Bau-Bau'];
        }
        if (str_contains($hay, 'wakatobi')) {
            return ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub_satuan' => 'Pos SAR Wakatobi'];
        }
        if (str_contains($hay, 'konawe utara') || str_contains($hay, 'konut')) {
            return ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub_satuan' => 'Pos SAR Konawe Utara'];
        }
        if (str_contains($hay, 'muna') || str_contains($hay, 'unit siaga') || preg_match('/\buss\b/i', $hay)) {
            $label = trim((string)($posko['label_personil_pdf'] ?: $posko['nama_unit_wa']));
            return ['grup_no' => 7, 'grup_nama' => $label !== '' ? $label : 'Unit Siaga SAR Muna', 'sub_satuan' => $label !== '' ? $label : 'USS Muna'];
        }
        if (str_contains($hay, 'kantor pencarian') || str_contains($hay, 'kpp kendari')) {
            return ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub_satuan' => 'KPP Kendari'];
        }
        $fallbackNama = trim((string)($posko['label_personil_pdf'] ?: ($posko['nama_unit_wa'] ?? 'Pos SAR')));
        return [
            'grup_no' => 10 + max(1, (int)($posko['urutan_wa'] ?? 1)),
            'grup_nama' => $fallbackNama,
            'sub_satuan' => $fallbackNama,
        ];
    }

    /**
     * Mengisi preset lengkap Jadwal Siaga SAR Khusus Natal 2026 & Tahun Baru 2027 (18 Des 2026 - 5 Jan 2027)
     * sesuai lampiran resmi 12 halaman KPP Kelas A Kendari.
     */
    public static function seedNataru2026Preset(int $idPeriode, bool $overwrite = false): array {
        $db = getDB();
        if ($idPeriode <= 0) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }

        $existingCount = (int)$db->query("SELECT COUNT(*) FROM SiagaKhususRegu WHERE id_periode = " . (int)$idPeriode)->fetchColumn();
        if ($existingCount > 0 && !$overwrite) {
            return ['seeded' => false, 'regu_count' => $existingCount, 'jadwal_count' => 0, 'message' => 'Jadwal regu sudah tersedia. Centang timpa bila ingin mereset ke preset Nataru 2026/2027.'];
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $poskoKpp      = self::matchPoskoId($poskos, ['kantor pencarian', 'kpp kendari']);
        $poskoPacitan  = self::matchPoskoId($poskos, ['pacitan']);
        $poskoKolaka   = self::matchPoskoId($poskos, ['kolaka', '307']);
        $poskoBaubau   = self::matchPoskoId($poskos, ['bau-bau', 'baubau', 'bau bau', '210']);
        $poskoWakatobi = self::matchPoskoId($poskos, ['wakatobi']);
        $poskoKonut    = self::matchPoskoId($poskos, ['konawe utara', 'konut']);
        $poskoMuna     = self::matchPoskoId($poskos, ['muna']);

        $all19Days = [
            '2026-12-18', '2026-12-19', '2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24',
            '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31',
            '2027-01-01', '2027-01-02', '2027-01-03', '2027-01-04', '2027-01-05',
        ];
        $std4Alfa    = ['2026-12-20', '2026-12-21', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2027-01-01', '2027-01-02', '2027-01-05'];
        $std4Bravo   = ['2026-12-19', '2026-12-20', '2026-12-23', '2026-12-24', '2026-12-27', '2026-12-28', '2026-12-31', '2027-01-01', '2027-01-04', '2027-01-05'];
        $std4Charlie = ['2026-12-18', '2026-12-21', '2026-12-22', '2026-12-25', '2026-12-26', '2026-12-29', '2026-12-30', '2027-01-02', '2027-01-03'];
        $std4Delta   = ['2026-12-18', '2026-12-19', '2026-12-22', '2026-12-23', '2026-12-26', '2026-12-27', '2026-12-30', '2026-12-31', '2027-01-03', '2027-01-04'];

        $m = static fn(string $nama, string $peran = ''): array => ['nama' => $nama, 'peran' => $peran];
        $skDates = static function (array $dates, string $kode = 'SK'): array {
            $map = [];
            foreach ($dates as $d) {
                $map[$d] = $kode;
            }
            return $map;
        };

        $preset = [
            // 0. Pengawas, Humas & Pilot Drone (Hal. 12)
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Pengawas', 'id_posko' => null, 'nama_regu' => 'PENGAWAS', 'anggota' => [
                $m('Amiruddin, A.S., S.Sos', 'Kepala Kantor / Pengawas'),
                $m('Syaiful Wijanarta, S.E', 'Kasi Operasi & Siaga'),
                $m('Iwan Gunawan, S.E', 'Pengawas'),
                $m('Asmar, S.Sos', 'Pengawas'),
            ], 'jadwal' => $skDates($all19Days, 'SK')],
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Humas', 'id_posko' => null, 'nama_regu' => 'HUMAS', 'anggota' => [
                $m('Muh. Aris, S.H', 'Humas'),
            ], 'jadwal' => $skDates(['2026-12-20', '2026-12-28', '2026-12-30', '2027-01-01'], 'SK')],
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Pilot Drone', 'id_posko' => null, 'nama_regu' => 'PILOT DRONE', 'anggota' => [
                $m('Wahyudi, A.Md', 'Pilot Drone'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-20', '2026-12-22', '2026-12-24', '2026-12-26', '2026-12-28', '2026-12-30', '2027-01-01', '2027-01-05'], 'SK')],

            // 1. KPP Kendari (Hal. 1-2)
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Soerajab, S.T', 'Korlap'), $m('Uzi Sampe A., S.E.', 'Kom'), $m('A.M. Anirwan, S.I.P', 'Danru'),
                $m('I Kadek Agus Ariyanto', 'Rescuer'), $m('Ricky Alamsyah', 'Rescuer'), $m('Fauziyyah Zahra B.', 'Pendukung'),
                $m('Gede Sudiana', 'Penghubung'), $m('Rudianto', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK3', '2026-12-20' => 'SK2', '2026-12-21' => 'SK4', '2026-12-24' => 'SK1', '2026-12-25' => 'SK3', '2026-12-28' => 'SK2', '2026-12-29' => 'SK4', '2027-01-02' => 'SK1', '2027-01-03' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Basrano, S.E., M.A.P', 'Korlap'), $m('Wiyanti Tri Andini H.', 'Kom'), $m('Laode Abd Rahman', 'Danru'),
                $m('Faqihuddin Zahroni', 'Rescuer'), $m('Khaidir', 'Rescuer'), $m('Muhammad Sofyan Hadi', 'Pendukung'),
                $m('Rehan Ciptahadi', 'Penghubung'), $m('Aditya Darma, S.H', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-20' => 'SK2', '2026-12-21' => 'SK4', '2026-12-24' => 'SK1', '2026-12-25' => 'SK3', '2026-12-28' => 'SK2', '2026-12-29' => 'SK4', '2027-01-01' => 'SK1', '2027-01-02' => 'SK3', '2027-01-05' => 'SK2']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Taufan Pradana P, S.I.P., M.A.P', 'Korlap'), $m('Zaenal Abidin', 'Kom'), $m('Arisandi, S.I.P', 'Danru'),
                $m('Bambang Supriyanto, S.I.P', 'Rescuer'), $m('Muhammad Tahir, S.I.P', 'Rescuer'), $m('Erlangga Derisyawan', 'Pendukung'),
                $m('Erni Kadir, A.Mk.', 'Penghubung'), $m('Muh. Idul Rahman', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-20' => 'SK1', '2026-12-21' => 'SK3', '2026-12-24' => 'SK2', '2026-12-25' => 'SK4', '2026-12-28' => 'SK1', '2026-12-29' => 'SK3', '2027-01-01' => 'SK2', '2027-01-02' => 'SK4', '2027-01-05' => 'SK1']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('I Kadek Wiryawan, S.Sos', 'Korlap'), $m('Firman, S.I.P', 'Kom'), $m('Heri Kuswanto, S.I.P', 'Danru'),
                $m('Nandha Aria', 'Rescuer'), $m('Aditya Sutisna, S.I.P', 'Rescuer'), $m('Dektianus A. Walukou', 'Pendukung'),
                $m('Rachmad Baharuddin', 'Penghubung'), $m('Muhammad Abid Mujetahid', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK2', '2026-12-19' => 'SK4', '2026-12-22' => 'SK1', '2026-12-23' => 'SK3', '2026-12-26' => 'SK2', '2026-12-27' => 'SK4', '2026-12-30' => 'SK1', '2026-12-31' => 'SK3', '2027-01-03' => 'SK2', '2027-01-04' => 'SK4']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'ECHO', 'anggota' => [
                $m('Dedi, S.I.P', 'Korlap'), $m('Sartika Dewi, S.I.P', 'Kom'), $m('Abdul Latief', 'Danru'),
                $m('Sarlan', 'Rescuer'), $m('Andi Firmansyah', 'Rescuer'), $m('Rivaldi Iskandar, A.Md.Kep', 'Pendukung'),
                $m('Nurhayati', 'Penghubung'), $m('Jems Samosir', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-19' => 'SK1', '2026-12-20' => 'SK3', '2026-12-23' => 'SK2', '2026-12-24' => 'SK4', '2026-12-27' => 'SK1', '2026-12-28' => 'SK3', '2026-12-31' => 'SK2', '2027-01-01' => 'SK4', '2027-01-04' => 'SK1', '2027-01-05' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'FOXTROT', 'anggota' => [
                $m('Asep, S.I.P., M.P.W.K', 'Korlap'), $m('Sayu Prema Deviana', 'Kom'), $m('Amran Syarief, S.H', 'Danru'),
                $m('Muh. Asep Wage', 'Rescuer'), $m('Muhammad Finshar Simuru', 'Rescuer'),
                $m('Rifky Oehoedoe', 'Penghubung'), $m('Risman', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK1', '2026-12-19' => 'SK3', '2026-12-22' => 'SK2', '2026-12-23' => 'SK4', '2026-12-26' => 'SK1', '2026-12-27' => 'SK2', '2026-12-30' => 'SK2', '2026-12-31' => 'SK4', '2027-01-03' => 'SK1', '2027-01-04' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'GOLF', 'anggota' => [
                $m('Firman, S.Sos', 'Korlap'), $m('Herlinda Agustin', 'Kom'), $m('Ketut Merta Wardana, S.I.P', 'Danru'),
                $m('Bernantyasto', 'Rescuer'), $m('Tri Sutrisno', 'Rescuer'),
                $m('Ahmad Moiko S.M.', 'Penghubung'), $m('Awaludin', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK4', '2026-12-21' => 'SK1', '2026-12-22' => 'SK3', '2026-12-25' => 'SK2', '2026-12-26' => 'SK4', '2026-12-29' => 'SK1', '2026-12-30' => 'SK3', '2027-01-02' => 'SK2', '2027-01-03' => 'SK4']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'HOTEL', 'anggota' => [
                $m('Irham Herman', 'Korlap'), $m('Irfandy Dwi Kusuma', 'Kom'), $m('Hasrin Tiy, S.H', 'Danru'),
                $m('I Made Juli Astanegara', 'Rescuer'), $m('Hasrudin Ere', 'Rescuer'),
                $m('Viola Aprilia', 'Penghubung'), $m('Sutoro Jodi Indarto', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-19' => 'SK2', '2026-12-20' => 'SK4', '2026-12-23' => 'SK1', '2026-12-24' => 'SK3', '2026-12-27' => 'SK2', '2026-12-28' => 'SK4', '2026-12-31' => 'SK1', '2027-01-01' => 'SK3', '2027-01-04' => 'SK2', '2027-01-05' => 'SK4']],

            // 2. KN. SAR Pacitan (Hal. 8)
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Heriyanto Patabang'), $m('Nuraeni'), $m('Hariadi Salehudin'), $m('L.M. Syaiful Manafi.S'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-19', '2026-12-20', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30', '2027-01-02', '2027-01-03', '2027-01-04'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Jimat Gustiman'), $m('Rizal Rasyid R'), $m('Muh. Wira Hadi'), $m('Raydil Akbar'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-19', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-27', '2026-12-28', '2026-12-29', '2027-01-01', '2027-01-02', '2027-01-03'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Ruslan, S.T'), $m('Ince Hasan'), $m('M. Arifsyah'), $m('Makmur'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-26', '2026-12-27', '2026-12-28', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-05'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Mika Salempa'), $m('Ismail Hamzah'), $m('Aswar Anas'), $m('Abdul Rahman'),
            ], 'jadwal' => $skDates(['2026-12-19', '2026-12-20', '2026-12-21', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-03', '2027-01-04', '2027-01-05'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'ECHO', 'anggota' => [
                $m('Irsan Rahman'), $m('Man Arfa'), $m('Hilmawan'), $m('Muhammad Ridwan'),
            ], 'jadwal' => $skDates(['2026-12-20', '2026-12-21', '2026-12-22', '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-04', '2027-01-05'])],

            // 3. Pos SAR Kolaka & ABK RB 307 (Hal. 6 & Hal. 10)
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Haerudin, S.H'), $m('Muh Akram'), $m('Muh. Hasrul'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Muh Irfan'), $m('Osing Kertarajasa'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Anugrah Kurniawan, S.Pd'), $m('Muh. Yayat A.T.'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Juhasmin, S.Sos'), $m('Ifan Aditiya'),
            ], 'jadwal' => $skDates($std4Delta)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Guntur, A.Md', 'ABK RB 307'), $m('Naswin', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Komang Asmara Jaya, S.I.P', 'ABK RB 307'), $m('Feri Limbong', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Asis Mahuda', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Abd. Rahim', 'ABK RB 307'), $m('Muh. Andri Ashari', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 4. Pos SAR Bau-Bau & RB 210 (Hal. 4 & Hal. 9)
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Yayan La Ihu, S.H'), $m('Fahreza M'), $m('Ace Lee'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Gusmanudin'), $m('Moh. Ilham Bawafi'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Hafin'), $m('Mimin'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Raden Aris Pratama'), $m('L.M Rangga Saputra'), $m('Muhamad Ivansyah'),
            ], 'jadwal' => $skDates($std4Delta)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Lukman, A.Md.Tra.', 'ABK RB 210'), $m('Rahmat Basuki', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Afi Baisi', 'ABK RB 210'), $m('Makmur N.', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Dayan, S.H', 'ABK RB 210'), $m('L.M. Fardiansyah Y.', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Arsyad Ifa', 'ABK RB 210'), $m('Muh. Syawal', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 5. Pos SAR Wakatobi (Hal. 7)
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Susandi Padli'), $m('Arham'), $m('Erdiansyah'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Rahman'), $m('Arifin'), $m('Suandi'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('M. Histi Abu Umar, S.ST.Pi., M.I.Kom.'), $m('Rahman Hasan'), $m('La Ode Muhtasyam'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Agus Mbutu'), $m('Alifin'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 6. Pos SAR Konawe Utara (Hal. 5)
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Dedi Irawan'), $m('Aditya Qinan'), $m('I Gede Wira Prayuda'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Samriadi'), $m('Arzal Oryza R.'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Ilham Idris'), $m('Bahrin'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Isman'), $m('Hendry Arjulianto Arsyad'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 7. Unit Siaga SAR Muna (Hal. 11)
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Ld. Muh. Bohari'), $m('Zullyan Halomoan'), $m('Amirudin'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Laode Hambali'), $m('Muh. Hafiz Pradana'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Roni Wahyudin'), $m('Farras Haikal R.'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Laode Kamrin'), $m('Israjidman Sumala'),
            ], 'jadwal' => $skDates($std4Delta)],
        ];

        $reguCount = 0;
        $jadwalCount = 0;
        $db->beginTransaction();
        try {
            if ($overwrite) {
                $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ?')->execute([$idPeriode]);
                $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_periode = ?')->execute([$idPeriode]);
            }

            $insRegu = $db->prepare('INSERT INTO SiagaKhususRegu
                (id_periode, id_posko, grup_hadir_no, grup_hadir_nama, sub_satuan, nama_regu, anggota_json, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
            $insJadwal = $db->prepare('INSERT INTO SiagaKhususJadwal
                (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');

            foreach ($preset as $r) {
                $insRegu->execute([
                    $idPeriode,
                    $r['id_posko'],
                    $r['grup_no'],
                    $r['grup_nama'],
                    $r['sub'],
                    $r['nama_regu'],
                    json_encode($r['anggota'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                $idRegu = (int)$db->lastInsertId();
                $reguCount++;
                foreach ($r['jadwal'] as $tgl => $kode) {
                    $insJadwal->execute([$idPeriode, $idRegu, $tgl, $kode, self::resolveLokasiKode($kode)]);
                    $jadwalCount++;
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'seeded' => true,
            'regu_count' => $reguCount,
            'jadwal_count' => $jadwalCount,
            'message' => "Preset Jadwal Nataru 2026/2027 berhasil dimuat ({$reguCount} regu, {$jadwalCount} entri piket).",
        ];
    }

    public static function getRegus(int $idPeriode): array {
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususRegu WHERE id_periode = ? AND is_active = 1 ORDER BY grup_hadir_no ASC, sub_satuan ASC, id_regu ASC');
        $stmt->execute([$idPeriode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id_regu'] = (int)$r['id_regu'];
            $r['id_periode'] = (int)$r['id_periode'];
            $r['id_posko'] = $r['id_posko'] !== null ? (int)$r['id_posko'] : null;
            $r['grup_hadir_no'] = (int)$r['grup_hadir_no'];
            $r['is_active'] = (int)$r['is_active'];
            $ang = json_decode((string)($r['anggota_json'] ?? '[]'), true);
            $r['anggota'] = is_array($ang) ? $ang : [];
        }
        return $rows;
    }

    public static function saveRegu(array $data): int {
        $db = getDB();
        $idRegu = (int)($data['id_regu'] ?? 0);
        $idPeriode = (int)($data['id_periode'] ?? 0);
        if ($idPeriode <= 0) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }
        $namaRegu = trim((string)($data['nama_regu'] ?? ''));
        $grupNama = trim((string)($data['grup_hadir_nama'] ?? ''));
        if ($namaRegu === '' || $grupNama === '') {
            throw new InvalidArgumentException('Nama grup dan nama regu wajib diisi.');
        }
        $grupNo = max(0, (int)($data['grup_hadir_no'] ?? 1));
        $subSatuan = trim((string)($data['sub_satuan'] ?? ''));
        $idPosko = !empty($data['id_posko']) ? (int)$data['id_posko'] : null;

        $anggotaRaw = $data['anggota'] ?? [];
        if (is_string($anggotaRaw)) {
            $anggota = [];
            foreach (preg_split('/\r?\n/', $anggotaRaw) ?: [] as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln, 2));
                $anggota[] = ['nama' => $parts[0], 'peran' => $parts[1] ?? ''];
            }
        } else {
            $anggota = [];
            foreach ((array)$anggotaRaw as $it) {
                if (is_string($it) && trim($it) !== '') {
                    $anggota[] = ['nama' => trim($it), 'peran' => ''];
                } elseif (is_array($it) && trim((string)($it['nama'] ?? '')) !== '') {
                    $anggota[] = ['nama' => trim((string)$it['nama']), 'peran' => trim((string)($it['peran'] ?? ''))];
                }
            }
        }
        $anggotaJson = json_encode($anggota, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($idRegu > 0) {
            $stmt = $db->prepare('UPDATE SiagaKhususRegu SET
                id_posko = ?, grup_hadir_no = ?, grup_hadir_nama = ?, sub_satuan = ?, nama_regu = ?, anggota_json = ?
                WHERE id_regu = ? AND id_periode = ?');
            $stmt->execute([$idPosko, $grupNo, $grupNama, $subSatuan, $namaRegu, $anggotaJson, $idRegu, $idPeriode]);
            return $idRegu;
        }
        $stmt = $db->prepare('INSERT INTO SiagaKhususRegu
            (id_periode, id_posko, grup_hadir_no, grup_hadir_nama, sub_satuan, nama_regu, anggota_json, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute([$idPeriode, $idPosko, $grupNo, $grupNama, $subSatuan, $namaRegu, $anggotaJson]);
        return (int)$db->lastInsertId();
    }

    public static function deleteRegu(int $idRegu): bool {
        $db = getDB();
        $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_regu = ?')->execute([$idRegu]);
        $stmt = $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_regu = ?');
        $stmt->execute([$idRegu]);
        return $stmt->rowCount() > 0;
    }

    public static function getJadwalMatrix(int $idPeriode): array {
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            return ['dates' => [], 'regus' => [], 'cells' => []];
        }
        $dates = [];
        $cur = strtotime((string)$periode['tanggal_mulai'] . ' 00:00:00');
        $end = strtotime((string)$periode['tanggal_selesai'] . ' 00:00:00');
        // Tambahkan tanggal 5 Jan bila masih dekat untuk mencakup jadwal Nataru penuh (maks 45 hari)
        if ($cur !== false && $end !== false) {
            $limit = 0;
            while ($cur <= $end && $limit < 45) {
                $dates[] = date('Y-m-d', $cur);
                $cur = strtotime('+1 day', $cur);
                $limit++;
            }
        }

        $regus = self::getRegus($idPeriode);
        $stmt = getDB()->prepare('SELECT id_regu, tanggal, kode_tugas FROM SiagaKhususJadwal WHERE id_periode = ? ORDER BY tanggal ASC');
        $stmt->execute([$idPeriode]);
        $cells = [];
        $extraDates = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rid = (int)$row['id_regu'];
            $tgl = (string)$row['tanggal'];
            $cells[$rid][$tgl] = (string)$row['kode_tugas'];
            if (!in_array($tgl, $dates, true)) {
                $extraDates[$tgl] = true;
            }
        }
        if (!empty($extraDates)) {
            $dates = array_values(array_unique(array_merge($dates, array_keys($extraDates))));
            sort($dates);
        }

        return [
            'dates' => $dates,
            'regus' => $regus,
            'cells' => $cells,
        ];
    }

    public static function saveJadwalCells(int $idPeriode, array $cells): int {
        $db = getDB();
        $up = $db->prepare('INSERT INTO SiagaKhususJadwal (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');
        $del = $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ? AND id_regu = ? AND tanggal = ?');
        $count = 0;
        $db->beginTransaction();
        try {
            foreach ($cells as $c) {
                $idRegu = (int)($c['id_regu'] ?? 0);
                $tgl = trim((string)($c['tanggal'] ?? ''));
                $kode = strtoupper(trim((string)($c['kode_tugas'] ?? '')));
                if ($idRegu <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                    continue;
                }
                if ($kode === '' || $kode === '-') {
                    $del->execute([$idPeriode, $idRegu, $tgl]);
                } else {
                    $up->execute([$idPeriode, $idRegu, $tgl, $kode, self::resolveLokasiKode($kode)]);
                }
                $count++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $count;
    }
    public static function getDailyAttendance(int $idPeriode, string $tanggal): array {
        $db = getDB();
        $regus = self::getRegus($idPeriode);
        $reguById = [];
        $groupMetaByNo = [
            0 => ['grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub_satuan' => 'Pengawas'],
        ];
        foreach ($regus as $r) {
            $reguById[$r['id_regu']] = $r;
            $gNo = (int)$r['grup_hadir_no'];
            if (!isset($groupMetaByNo[$gNo])) {
                $groupMetaByNo[$gNo] = [
                    'grup_nama' => (string)$r['grup_hadir_nama'],
                    'sub_satuan' => (string)$r['sub_satuan'],
                ];
            }
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $poskoGroupMeta = [];
        foreach ($poskos as $p) {
            $pid = (int)$p['id_posko'];
            $meta = self::resolvePoskoAttendanceGroup($p, $regus);
            $poskoGroupMeta[$pid] = $meta;
            if (!isset($groupMetaByNo[$meta['grup_no']])) {
                $groupMetaByNo[$meta['grup_no']] = [
                    'grup_nama' => $meta['grup_nama'],
                    'sub_satuan' => $meta['sub_satuan'],
                ];
            }
        }

        $jStmt = $db->prepare('SELECT * FROM SiagaKhususJadwal WHERE id_periode = ? AND tanggal = ? ORDER BY id_regu ASC');
        $jStmt->execute([$idPeriode, $tanggal]);
        $jadwalRows = $jStmt->fetchAll(PDO::FETCH_ASSOC);

        $rosterCandidates = self::buildRosterCandidates($idPeriode, $tanggal);
        $laporanRows = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $hasReportPersonnel = false;
        foreach ($laporanRows as $lr) {
            foreach ((array)($lr['personil_nama'] ?? []) as $rn) {
                if (self::cleanDisplayName((string)$rn) !== '') {
                    $hasReportPersonnel = true;
                    break 2;
                }
            }
        }

        // Bangun daftar acuan jadwal petugas yang seharusnya bertugas hari ini (untuk audit silang)
        $scheduledToday = [];
        $seenSchedKey = [];
        foreach ($jadwalRows as $jw) {
            $idRegu = (int)$jw['id_regu'];
            if (!isset($reguById[$idRegu])) continue;
            $regu = $reguById[$idRegu];
            $gNo = (int)$regu['grup_hadir_no'];
            $kode = (string)$jw['kode_tugas'];
            $lokasi = (string)($jw['lokasi_tugas'] ?: self::resolveLokasiKode($kode));
            foreach ($regu['anggota'] as $ang) {
                $nm = self::cleanDisplayName((string)($ang['nama'] ?? ''));
                if ($nm === '') continue;
                $sk = $idRegu . '|' . mb_strtolower($nm);
                if (isset($seenSchedKey[$sk])) continue;
                $seenSchedKey[$sk] = true;
                $scheduledToday[] = [
                    'nama' => $nm,
                    'peran' => trim((string)($ang['peran'] ?? '')),
                    'id_regu' => $idRegu,
                    'nama_regu' => (string)$regu['nama_regu'],
                    'sub_satuan' => (string)$regu['sub_satuan'],
                    'grup_hadir_no' => $gNo,
                    'grup_hadir_nama' => (string)$regu['grup_hadir_nama'],
                    'kode_tugas' => $kode,
                    'lokasi_tugas' => $lokasi,
                    'roster_key' => $sk,
                ];
            }
        }

        $kStmt = $db->prepare('SELECT * FROM SiagaKhususKehadiran WHERE id_periode = ? AND tanggal = ? ORDER BY id_kehadiran ASC');
        $kStmt->execute([$idPeriode, $tanggal]);
        $overrideRows = $kStmt->fetchAll(PDO::FETCH_ASSOC);
        $overrides = [];
        $usedOverrideIds = [];
        foreach ($overrideRows as &$k) {
            $cleanOvName = self::cleanDisplayName((string)$k['nama_personil']);
            $k['_clean_nama'] = $cleanOvName;
            $k['_roster_key'] = '';
            $k['_roster_candidate'] = null;
            if ($cleanOvName === '') {
                continue;
            }
            if (!empty($rosterCandidates)) {
                $ovGrupNo = (int)$k['grup_hadir_no'];
                $ovNameForId = $cleanOvName;
                if ($ovGrupNo === 0 && preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $cleanOvName, $kpm) && trim($kpm[1]) !== '') {
                    $maybeLow = mb_strtolower(trim($kpm[2]));
                    if (!in_array($maybeLow, ['sakit', 'cuti', 'izin', 'ijin', 'dinas luar', 'dl', 'tidak hadir', 'hadir'], true)) {
                        $ovNameForId = self::cleanDisplayName($kpm[1]);
                    }
                }
                $ovId = self::resolveRosterIdentity($ovNameForId, $rosterCandidates, $ovGrupNo);
                if ($ovId !== null) {
                    $k['_roster_key'] = (string)$ovId['roster_key'];
                    $k['_roster_candidate'] = $ovId['candidate'];
                }
            }
            $key = (int)$k['grup_hadir_no'] . '|' . mb_strtolower($cleanOvName);
            if (!isset($overrides[$key])) {
                $overrides[$key] = $k;
            } else {
                $prevSt = strtoupper((string)($overrides[$key]['status'] ?? 'HADIR'));
                $curSt = strtoupper((string)($k['status'] ?? 'HADIR'));
                if ($prevSt === 'HADIR' && $curSt !== 'HADIR') {
                    $overrides[$key] = $k;
                }
            }
        }
        unset($k);

        $groups = [];
        $byPosko = [];
        $seen = [];

        $ensureGroup = static function (int $gNo, string $gNama) use (&$groups): void {
            if (!isset($groups[$gNo])) {
                $groups[$gNo] = [
                    'grup_hadir_no' => $gNo,
                    'grup_hadir_nama' => $gNama,
                    'regus_active' => [],
                    'items' => [],
                ];
            }
        };

        $matchOverride = static function (string $targetName, int $targetGrupNo, string $targetRosterKey = '') use (&$overrideRows, &$usedOverrideIds): ?array {
            $best = null;
            $targetLower = mb_strtolower(self::cleanDisplayName($targetName));
            // 0. Exact roster_key match (grup sama terlebih dulu, lalu lintas grup)
            if ($targetRosterKey !== '') {
                foreach ([true, false] as $sameGrupOnly) {
                    foreach ($overrideRows as $ov) {
                        $oid = (int)($ov['id_kehadiran'] ?? 0);
                        if (isset($usedOverrideIds[$oid])) continue;
                        $ovGrup = (int)($ov['grup_hadir_no'] ?? 0);
                        if ($sameGrupOnly && $ovGrup !== $targetGrupNo) continue;
                        if ((string)($ov['_roster_key'] ?? '') === $targetRosterKey) {
                            $best = $ov;
                            $usedOverrideIds[$oid] = true;
                            break 2;
                        }
                    }
                }
                if ($best !== null) {
                    return $best;
                }
            }
            // 1. Exact clean match pada grup sama terlebih dulu, lalu lintas grup
            foreach ([true, false] as $sameGrupOnly) {
                foreach ($overrideRows as $ov) {
                    $oid = (int)($ov['id_kehadiran'] ?? 0);
                    if (isset($usedOverrideIds[$oid])) continue;
                    $ovGrup = (int)($ov['grup_hadir_no'] ?? 0);
                    if ($sameGrupOnly && $ovGrup !== $targetGrupNo) continue;
                    $ovRosterKey = (string)($ov['_roster_key'] ?? '');
                    if ($targetRosterKey !== '' && $ovRosterKey !== '' && $ovRosterKey !== $targetRosterKey) continue;
                    if (mb_strtolower((string)($ov['_clean_nama'] ?? '')) === $targetLower) {
                        $best = $ov;
                        $usedOverrideIds[$oid] = true;
                        break 2;
                    }
                }
            }
            if ($best !== null) {
                return $best;
            }
            // 2. Pencocokan cerdas fuzzy/token/fonetik ke baris override yang belum terpakai
            $pool = [];
            foreach ($overrideRows as $ov) {
                $oid = (int)($ov['id_kehadiran'] ?? 0);
                if (isset($usedOverrideIds[$oid])) continue;
                $ovRosterKey = (string)($ov['_roster_key'] ?? '');
                if ($targetRosterKey !== '' && $ovRosterKey !== '' && $ovRosterKey !== $targetRosterKey) continue;
                if ((($targetRosterKey === '') !== ($ovRosterKey === '')) && (int)($ov['grup_hadir_no'] ?? 0) !== $targetGrupNo) continue;
                $pool[] = [
                    'nama' => (string)($ov['_clean_nama'] ?? ''),
                    'grup_hadir_no' => (int)($ov['grup_hadir_no'] ?? 0),
                    '_ov' => $ov,
                ];
            }
            $m = self::matchCanonicalPerson($targetName, $pool, $targetGrupNo);
            if ($m !== null) {
                $ov = $m['candidate']['_ov'];
                $usedOverrideIds[(int)$ov['id_kehadiran']] = true;
                return $ov;
            }
            return null;
        };

        $mergeOverrideStatus = static function (array $item, array $ov): array {
            $st = strtoupper((string)($ov['status'] ?? 'HADIR'));
            if (!in_array($st, self::VALID_STATUS, true)) {
                $st = 'HADIR';
            }
            if ($item['status'] === 'HADIR' && $st !== 'HADIR') {
                $item['status'] = $st;
                $item['keterangan'] = trim((string)($ov['keterangan'] ?? ''));
            } elseif ($item['keterangan'] === '' && trim((string)($ov['keterangan'] ?? '')) !== '') {
                $item['keterangan'] = trim((string)($ov['keterangan'] ?? ''));
            }
            if (isset($ov['is_included'])) {
                $item['is_included'] = ((int)$ov['is_included'] === 1);
            }
            return $item;
        };

        $sourceMode = 'kosong';
        if ($hasReportPersonnel) {
            // Branch 1 (Report-First): Daftar hadir aktual selalu mengikuti laporan shift yang telah dibuat.
            // Jadwal preset/matriks digunakan sebagai ACUAN (Sesuai Jadwal / Lintas Satuan / Pengganti).
            $sourceMode = 'laporan';
            $flatItems = [];
            foreach ($laporanRows as $lap) {
                $pid = (int)($lap['id_posko'] ?? 0);
                $meta = $poskoGroupMeta[$pid] ?? ['grup_no' => 10 + $pid, 'grup_nama' => 'Unit #' . $pid, 'sub_satuan' => ''];
                $gNo = (int)$meta['grup_no'];
                $gNama = (string)$meta['grup_nama'];
                $subSatuan = (string)$meta['sub_satuan'];
                $rawShiftLabel = trim((string)($lap['shift_label'] ?? ''));
                $reguLabel = trim((string)($lap['personil_regu'] ?: (!SiagaKhususModel::isGenericShiftLabel($rawShiftLabel) ? $rawShiftLabel : '')));
                $lokasi = trim((string)($lap['tempat'] ?? ''));

                $ensureGroup($gNo, $gNama);
                if ($reguLabel !== '' && !in_array($reguLabel, $groups[$gNo]['regus_active'], true)) {
                    $groups[$gNo]['regus_active'][] = $reguLabel;
                }

                foreach ((array)($lap['personil_nama'] ?? []) as $rawNm) {
                    $parsedNm = self::extractInlineAttendanceStatus((string)$rawNm);
                    $nama = $parsedNm['nama'];
                    if ($nama === '') continue;

                    // Simpan suffix peran dalam kurung (mis. "(Kom)", "(Korlap)") bila ada pada laporan
                    $roleParen = '';
                    $namaForMatch = $nama;
                    if (preg_match('/^(.*?)\s*(\([^)]+\))\s*$/u', $nama, $rpm) && trim($rpm[1]) !== '') {
                        $namaForMatch = trim($rpm[1]);
                        $roleParen = trim($rpm[2]);
                    }

                    $matchedCand = null;
                    $matchedRosterKey = '';
                    $idRegu = null;
                    $peran = '';
                    $kodeTugas = 'SK';
                    $jadwalStatus = !empty($scheduledToday) ? 'PENGGANTI' : 'TANPA_JADWAL';
                    $jadwalNote = !empty($scheduledToday) ? 'Pengganti / di luar daftar jadwal' : '';
                    $displayNama = $nama;

                    if (!empty($rosterCandidates)) {
                        $m = self::matchCanonicalPerson($namaForMatch, $rosterCandidates, $gNo, $reguLabel);
                        if ($m !== null) {
                            $matchedCand = $m['candidate'];
                            $candName = self::cleanDisplayName((string)$matchedCand['nama']);
                            $idRegu = (int)$matchedCand['id_regu'];
                            $peran = trim((string)($matchedCand['peran'] ?? ''));
                            $kodeTugas = !empty($matchedCand['is_scheduled_today']) ? (string)($matchedCand['kode_tugas'] ?? 'SK') : 'SK';
                            $matchedRosterKey = $idRegu . '|' . mb_strtolower($candName);
                            $displayNama = ($roleParen !== '' && !str_contains(mb_strtolower($candName), mb_strtolower($roleParen)))
                                ? ($candName . ' ' . $roleParen)
                                : $candName;

                            if (!empty($scheduledToday)) {
                                if (!empty($matchedCand['is_scheduled_today']) && (int)$matchedCand['grup_hadir_no'] === $gNo) {
                                    $jadwalStatus = 'SESUAI_JADWAL';
                                    $tagKode = ($kodeTugas !== '' && $kodeTugas !== 'SK') ? ' - ' . $kodeTugas : '';
                                    $jadwalNote = 'Sesuai jadwal (' . $matchedCand['nama_regu'] . $tagKode . ')';
                                } elseif (!empty($matchedCand['is_scheduled_today'])) {
                                    $jadwalStatus = 'LINTAS_SATUAN';
                                    $jadwalNote = 'Lintas satuan (jadwal: ' . $matchedCand['grup_hadir_nama'] . ' - ' . $matchedCand['nama_regu'] . ')';
                                } else {
                                    $jadwalStatus = 'PENGGANTI';
                                    $jadwalNote = 'Pengganti (regu ' . $matchedCand['nama_regu'] . ', tidak terjadwal hari ini)';
                                }
                            }
                        }
                    }

                    // Cek duplikat terhadap item laporan yang sudah masuk
                    $matchedIdx = null;
                    if (!empty($flatItems)) {
                        if ($matchedRosterKey !== '') {
                            foreach ($flatItems as $fi => $fv) {
                                if ($fv['_roster_key'] !== '' && $fv['_roster_key'] === $matchedRosterKey) {
                                    $matchedIdx = $fi;
                                    break;
                                }
                            }
                        }
                        if ($matchedIdx === null) {
                            $candPool = [];
                            foreach ($flatItems as $fi => $fv) {
                                // Jangan gabungkan dua orang roster berbeda (mis. Laode Abd Rahman vs Abdul Rahman)
                                if ($matchedRosterKey !== '' && $fv['_roster_key'] !== '' && $fv['_roster_key'] !== $matchedRosterKey) {
                                    continue;
                                }
                                $candPool[] = [
                                    'nama' => $fv['nama'],
                                    'grup_hadir_no' => $fv['grup_hadir_no'],
                                    '_idx' => $fi,
                                ];
                            }
                            if (!empty($candPool)) {
                                $dm = self::matchCanonicalPerson($displayNama, $candPool, $gNo, $reguLabel);
                                if ($dm !== null) {
                                    $matchedIdx = (int)$dm['candidate']['_idx'];
                                }
                            }
                        }
                    }

                    if ($matchedIdx !== null) {
                        $existing = &$flatItems[$matchedIdx];
                        if ($existing['_roster_key'] === '' && $matchedRosterKey !== '') {
                            $existing['nama'] = $displayNama;
                            $existing['_roster_key'] = $matchedRosterKey;
                            $existing['id_regu'] = $idRegu;
                            $existing['peran'] = $peran;
                            $existing['jadwal_status'] = $jadwalStatus;
                            $existing['jadwal_note'] = $jadwalNote;
                        } elseif ($existing['_roster_key'] === '' && $matchedRosterKey === '') {
                            $existing['nama'] = self::pickCleanerDisplayName($existing['nama'], $displayNama);
                        }
                        $stIn = $parsedNm['status'] ?? 'HADIR';
                        if ($existing['status'] === 'HADIR' && $stIn !== 'HADIR') {
                            $existing['status'] = $stIn;
                            $existing['keterangan'] = $parsedNm['keterangan'];
                        }
                        unset($existing);
                        continue;
                    }

                    $ov = $matchOverride($displayNama, $gNo, $matchedRosterKey);
                    $status = $ov ? strtoupper((string)$ov['status']) : ($parsedNm['status'] ?? 'HADIR');
                    if (!in_array($status, self::VALID_STATUS, true)) {
                        $status = 'HADIR';
                    }
                    $ket = $ov ? trim((string)$ov['keterangan']) : $parsedNm['keterangan'];
                    $flatItems[] = [
                        'pid' => $pid,
                        '_roster_key' => $matchedRosterKey,
                        'nama' => $displayNama,
                        'peran' => $peran,
                        'id_regu' => $idRegu,
                        'nama_regu' => $reguLabel,
                        'sub_satuan' => $subSatuan,
                        'kode_tugas' => 'SK',
                        'lokasi_tugas' => $lokasi,
                        'grup_hadir_no' => $gNo,
                        'status' => $status,
                        'keterangan' => $ket,
                        'is_included' => $ov ? ((int)$ov['is_included'] === 1) : true,
                        'from_schedule' => false,
                        'from_manual' => false,
                        'raw_nama_db' => '',
                        'jadwal_status' => $jadwalStatus,
                        'jadwal_note' => $jadwalNote,
                    ];
                }
            }

            // Serap sisa override yang merujuk ke personil di laporan shift
            foreach ($overrideRows as $ov) {
                $oid = (int)($ov['id_kehadiran'] ?? 0);
                if (isset($usedOverrideIds[$oid])) continue;
                $ovClean = (string)($ov['_clean_nama'] ?? '');
                if ($ovClean === '' || empty($flatItems)) continue;
                $ovRegu = $ov['id_regu'] !== null ? (int)$ov['id_regu'] : null;
                $ovGrup = (int)$ov['grup_hadir_no'];
                $ovRosterKey = (string)($ov['_roster_key'] ?? '');
                $candPool = [];
                $matchedFlatIdx = null;
                foreach ($flatItems as $fi => $fv) {
                    $fvKey = (string)($fv['_roster_key'] ?? '');
                    if ($ovRosterKey !== '' && $fvKey !== '') {
                        if ($ovRosterKey === $fvKey) {
                            $matchedFlatIdx = $fi;
                            break;
                        }
                        continue;
                    }
                    if ($ovRegu !== null && $fv['id_regu'] !== null && (int)$fv['id_regu'] !== $ovRegu) {
                        continue;
                    }
                    if ((($ovRosterKey === '') !== ($fvKey === '')) && (int)$fv['grup_hadir_no'] !== $ovGrup) {
                        continue;
                    }
                    $candPool[] = ['nama' => $fv['nama'], 'grup_hadir_no' => $fv['grup_hadir_no'], '_idx' => $fi];
                }
                if ($matchedFlatIdx === null && !empty($candPool)) {
                    $m = self::matchCanonicalPerson($ovClean, $candPool, $ovGrup);
                    if ($m !== null) {
                        $matchedFlatIdx = (int)$m['candidate']['_idx'];
                    }
                }
                if ($matchedFlatIdx !== null) {
                    $usedOverrideIds[$oid] = true;
                    $flatItems[$matchedFlatIdx] = $mergeOverrideStatus($flatItems[$matchedFlatIdx], $ov);
                    if ($flatItems[$matchedFlatIdx]['_roster_key'] === '') {
                        $flatItems[$matchedFlatIdx]['nama'] = self::pickCleanerDisplayName($flatItems[$matchedFlatIdx]['nama'], $ovClean);
                    }
                }
            }

            foreach ($flatItems as $it) {
                $pid = (int)$it['pid'];
                unset($it['pid']);
                $gNo = (int)$it['grup_hadir_no'];
                $groups[$gNo]['items'][] = $it;
                if ($pid > 0) {
                    if (!isset($byPosko[$pid])) {
                        $byPosko[$pid] = ['regus' => [], 'names' => [], 'hadir_count' => 0];
                    }
                    if ($it['nama_regu'] !== '' && !in_array($it['nama_regu'], $byPosko[$pid]['regus'], true)) {
                        $byPosko[$pid]['regus'][] = $it['nama_regu'];
                    }
                    $label = $it['nama'] . ($it['status'] !== 'HADIR' ? ' (' . ucfirst(strtolower($it['status'])) . ')' : '');
                    $byPosko[$pid]['names'][] = $label;
                    if ($it['status'] === 'HADIR' && $it['is_included']) {
                        $byPosko[$pid]['hadir_count']++;
                    }
                }
            }
        } elseif (!empty($jadwalRows)) {
            // Branch 2 (Fallback): Belum ada personil di laporan shift -> tampilkan dari jadwal piket
            $sourceMode = 'jadwal';
            foreach ($jadwalRows as $jw) {
                $idRegu = (int)$jw['id_regu'];
                if (!isset($reguById[$idRegu])) {
                    continue;
                }
                $regu = $reguById[$idRegu];
                $gNo = (int)$regu['grup_hadir_no'];
                $kode = (string)$jw['kode_tugas'];
                $lokasi = (string)($jw['lokasi_tugas'] ?: self::resolveLokasiKode($kode));

                $ensureGroup($gNo, (string)$regu['grup_hadir_nama']);
                $reguTag = trim($regu['nama_regu'] . ($kode !== 'SK' ? " ({$kode})" : ''));
                if (!in_array($reguTag, $groups[$gNo]['regus_active'], true)) {
                    $groups[$gNo]['regus_active'][] = $reguTag;
                }

                foreach ($regu['anggota'] as $ang) {
                    $nama = self::cleanDisplayName((string)($ang['nama'] ?? ''));
                    if ($nama === '') continue;
                    $normKey = mb_strtolower($nama);
                    if (isset($seen[$normKey])) continue;
                    $seen[$normKey] = true;

                    $schedRosterKey = $idRegu . '|' . mb_strtolower($nama);
                    $ov = $matchOverride($nama, $gNo, $schedRosterKey);
                    $status = $ov ? strtoupper((string)$ov['status']) : 'HADIR';
                    if (!in_array($status, self::VALID_STATUS, true)) {
                        $status = 'HADIR';
                    }
                    $item = [
                        '_roster_key' => $schedRosterKey,
                        'nama' => $nama,
                        'peran' => trim((string)($ang['peran'] ?? '')),
                        'id_regu' => $idRegu,
                        'nama_regu' => (string)$regu['nama_regu'],
                        'sub_satuan' => (string)$regu['sub_satuan'],
                        'kode_tugas' => $kode,
                        'lokasi_tugas' => $lokasi,
                        'grup_hadir_no' => $gNo,
                        'status' => $status,
                        'keterangan' => $ov ? trim((string)$ov['keterangan']) : '',
                        'is_included' => $ov ? ((int)$ov['is_included'] === 1) : true,
                        'from_schedule' => true,
                        'from_manual' => false,
                        'raw_nama_db' => '',
                        'jadwal_status' => 'SESUAI_JADWAL',
                        'jadwal_note' => 'Sesuai jadwal (' . $regu['nama_regu'] . ($kode !== 'SK' ? ' - ' . $kode : '') . ')',
                    ];
                    foreach ($overrideRows as $extraOv) {
                        $eoid = (int)($extraOv['id_kehadiran'] ?? 0);
                        if (isset($usedOverrideIds[$eoid])) continue;
                        $eoKey = (string)($extraOv['_roster_key'] ?? '');
                        if ($eoKey !== '' && $eoKey !== $item['_roster_key']) {
                            continue;
                        }
                        if ($eoKey === $item['_roster_key']) {
                            $usedOverrideIds[$eoid] = true;
                            $item = $mergeOverrideStatus($item, $extraOv);
                            continue;
                        }
                        $extraMatch = self::matchCanonicalPerson((string)($extraOv['_clean_nama'] ?? ''), [['nama' => $nama, 'grup_hadir_no' => $gNo, 'is_scheduled_today' => true]], $gNo);
                        if ($extraMatch !== null) {
                            $usedOverrideIds[$eoid] = true;
                            $item = $mergeOverrideStatus($item, $extraOv);
                        }
                    }

                    $groups[$gNo]['items'][] = $item;

                    if ($regu['id_posko'] !== null) {
                        $pid = (int)$regu['id_posko'];
                        if (!isset($byPosko[$pid])) {
                            $byPosko[$pid] = ['regus' => [], 'names' => [], 'hadir_count' => 0];
                        }
                        if (!in_array($regu['nama_regu'], $byPosko[$pid]['regus'], true)) {
                            $byPosko[$pid]['regus'][] = $regu['nama_regu'];
                        }
                        $label = $nama . ($item['status'] !== 'HADIR' ? ' (' . ucfirst(strtolower($item['status'])) . ')' : '');
                        $byPosko[$pid]['names'][] = $label;
                        if ($item['status'] === 'HADIR' && $item['is_included']) {
                            $byPosko[$pid]['hadir_count']++;
                        }
                    }
                }
            }
        }

        // Sertakan sisa entri kehadiran tambahan/absen dengan deduplikasi ketat.
        // Pada mode report-first, baris preset HADIR (id_regu != null) yang tidak muncul di laporan shift tidak ikut membanjiri daftar hadir.
        $extraItems = [];
        foreach ($overrideRows as $ov) {
            $oid = (int)($ov['id_kehadiran'] ?? 0);
            if (isset($usedOverrideIds[$oid])) continue;
            $cleanOvName = (string)($ov['_clean_nama'] ?? '');
            if ($cleanOvName === '') continue;
            $gNo = (int)$ov['grup_hadir_no'];
            $ovRegu = $ov['id_regu'] !== null ? (int)$ov['id_regu'] : null;
            $stOv = strtoupper((string)($ov['status'] ?? 'HADIR'));
            if (!in_array($stOv, self::VALID_STATUS, true)) {
                $stOv = 'HADIR';
            }

            if ($sourceMode === 'laporan' && $gNo !== 0 && $ovRegu !== null && $stOv === 'HADIR') {
                continue;
            }

            $rawNamaDb = (string)$ov['nama_personil'];
            $displayOvNama = $cleanOvName;
            $customPeran = '';
            if ($gNo === 0 && preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $cleanOvName, $opm) && trim($opm[1]) !== '') {
                $maybeParen = trim($opm[2]);
                $maybeLow = mb_strtolower($maybeParen);
                $isStatusNote = in_array($maybeLow, ['sakit', 'cuti', 'izin', 'ijin', 'dinas luar', 'dl', 'tidak hadir', 'hadir'], true);
                if (!$isStatusNote) {
                    $displayOvNama = self::cleanDisplayName($opm[1]);
                    $customPeran = $maybeParen;
                }
            }

            // Selesaikan identitas roster SEBELUM dedup agar dua orang berbeda (mis. Asmar vs Aswar Anas, Amiruddin vs Amirudin) tidak tertelan
            $ovRosterKey = (string)($ov['_roster_key'] ?? '');
            $matchedCand = $ov['_roster_candidate'] ?? null;
            if ($ovRosterKey === '' && $displayOvNama !== $cleanOvName && !empty($rosterCandidates)) {
                $ovIdentity = self::resolveRosterIdentity($displayOvNama, $rosterCandidates, $gNo);
                $ovRosterKey = $ovIdentity['roster_key'] ?? '';
                $matchedCand = $ovIdentity['candidate'] ?? null;
            }

            $allExistingPool = [];
            $exactRosterDupTarget = null;
            foreach ($groups as $gg) {
                foreach ($gg['items'] as $gIdx => $git) {
                    $gitKey = (string)($git['_roster_key'] ?? '');
                    if ($ovRosterKey !== '' && $gitKey !== '') {
                        if ($gitKey === $ovRosterKey) {
                            $exactRosterDupTarget = [$gg['grup_hadir_no'], $gIdx];
                            break 2;
                        }
                        continue;
                    }
                    if ($ovRegu !== null && !empty($git['id_regu']) && (int)$git['id_regu'] !== $ovRegu) {
                        continue;
                    }
                    if ($ovRosterKey === '' && $gitKey !== '' && (int)$gg['grup_hadir_no'] !== $gNo) {
                        continue;
                    }
                    $allExistingPool[] = ['nama' => $git['nama'], 'grup_hadir_no' => $gg['grup_hadir_no'], '_gno' => $gg['grup_hadir_no'], '_idx' => $gIdx];
                }
            }
            if ($exactRosterDupTarget !== null) {
                [$dg, $di] = $exactRosterDupTarget;
                $groups[$dg]['items'][$di] = $mergeOverrideStatus($groups[$dg]['items'][$di], $ov);
                continue;
            }
            if (!empty($allExistingPool)) {
                $dupExist = self::matchCanonicalPerson($displayOvNama, $allExistingPool, $gNo);
                if ($dupExist !== null) {
                    $dg = (int)$dupExist['candidate']['_gno'];
                    $di = (int)$dupExist['candidate']['_idx'];
                    $groups[$dg]['items'][$di] = $mergeOverrideStatus($groups[$dg]['items'][$di], $ov);
                    continue;
                }
            }

            if (!empty($extraItems)) {
                $extraPool = [];
                $exactExtraIdx = null;
                foreach ($extraItems as $ei => $ev) {
                    $evKey = (string)($ev['_roster_key'] ?? '');
                    if ($ovRosterKey !== '' && $evKey !== '') {
                        if ($evKey === $ovRosterKey) {
                            $exactExtraIdx = $ei;
                            break;
                        }
                        continue;
                    }
                    if ($ovRegu !== null && $ev['id_regu'] !== null && (int)$ev['id_regu'] !== $ovRegu) {
                        continue;
                    }
                    $extraPool[] = ['nama' => $ev['nama'], 'grup_hadir_no' => $ev['grup_hadir_no'], '_idx' => $ei];
                }
                if ($exactExtraIdx !== null) {
                    $extraItems[$exactExtraIdx] = $mergeOverrideStatus($extraItems[$exactExtraIdx], $ov);
                    continue;
                }
                if (!empty($extraPool)) {
                    $dupExtra = self::matchCanonicalPerson($displayOvNama, $extraPool, $gNo);
                    if ($dupExtra !== null) {
                        $ei = (int)$dupExtra['candidate']['_idx'];
                        $extraItems[$ei] = $mergeOverrideStatus($extraItems[$ei], $ov);
                        $extraItems[$ei]['nama'] = self::pickCleanerDisplayName($extraItems[$ei]['nama'], $displayOvNama);
                        continue;
                    }
                }
            }

            $peranItem = $customPeran;
            $namaReguItem = ($gNo === 0 && $customPeran !== '') ? $customPeran : 'TAMBAHAN';
            $subSatuanItem = $groupMetaByNo[$gNo]['sub_satuan'] ?? '';
            $lokasiTugasItem = '';
            $jStat = !empty($scheduledToday) ? ($stOv !== 'HADIR' ? 'SESUAI_JADWAL' : 'PENGGANTI') : 'TANPA_JADWAL';
            $jNote = !empty($scheduledToday) ? ($stOv !== 'HADIR' ? 'Tercatat berhalangan' : 'Tambahan di luar laporan regu') : '';

            if ($matchedCand !== null) {
                $rc = $matchedCand;
                $displayOvNama = self::cleanDisplayName((string)$rc['nama']);
                if ($peranItem === '') {
                    $peranItem = trim((string)($rc['peran'] ?? ''));
                }
                if (!empty($rc['nama_regu'])) {
                    $namaReguItem = (string)$rc['nama_regu'];
                }
                if (!empty($rc['sub_satuan'])) {
                    $subSatuanItem = (string)$rc['sub_satuan'];
                }
                if (!empty($scheduledToday)) {
                    if (!empty($rc['is_scheduled_today']) && (int)$rc['grup_hadir_no'] === $gNo) {
                        $jStat = 'SESUAI_JADWAL';
                        $tagKode = (!empty($rc['kode_tugas']) && $rc['kode_tugas'] !== 'SK') ? ' - ' . $rc['kode_tugas'] : '';
                        $jNote = 'Sesuai jadwal (' . $rc['nama_regu'] . $tagKode . ')';
                        if (!empty($rc['lokasi_tugas'])) {
                            $lokasiTugasItem = (string)$rc['lokasi_tugas'];
                        }
                    } elseif (!empty($rc['is_scheduled_today'])) {
                        $jStat = 'LINTAS_SATUAN';
                        $jNote = 'Lintas satuan (jadwal: ' . $rc['grup_hadir_nama'] . ' - ' . $rc['nama_regu'] . ')';
                    } else {
                        $jStat = 'PENGGANTI';
                        $jNote = 'Pengganti (regu ' . $rc['nama_regu'] . ', tidak terjadwal hari ini)';
                    }
                }
            }

            $extraItems[] = [
                '_roster_key' => $ovRosterKey,
                'nama' => $displayOvNama,
                'peran' => $peranItem,
                'id_regu' => $ovRegu,
                'nama_regu' => $namaReguItem,
                'sub_satuan' => $subSatuanItem,
                'kode_tugas' => 'SK',
                'lokasi_tugas' => $lokasiTugasItem,
                'grup_hadir_no' => $gNo,
                'status' => $stOv,
                'keterangan' => trim((string)($ov['keterangan'] ?? '')),
                'is_included' => ((int)($ov['is_included'] ?? 1) === 1),
                'from_schedule' => false,
                'from_manual' => ($ovRegu === null || $gNo === 0),
                'raw_nama_db' => $rawNamaDb,
                'jadwal_status' => $jStat,
                'jadwal_note' => $jNote,
            ];
        }

        foreach ($extraItems as $ex) {
            $gNo = (int)$ex['grup_hadir_no'];
            $gNama = $groupMetaByNo[$gNo]['grup_nama'] ?? ($gNo === 0 ? 'Pengawas, Humas dan Pilot Drone' : ('Unit #' . $gNo));
            $ensureGroup($gNo, $gNama);
            $groups[$gNo]['items'][] = $ex;
        }

        ksort($groups);
        $totalTerjadwal = 0;
        $totalHadir = 0;
        $totalTidakHadir = 0;
        $totalSesuaiJadwal = 0;
        $totalPengganti = 0;
        $actualFlatForAudit = [];
        foreach ($groups as $gNo => &$g) {
            $cat = self::classifyCategory((int)$g['grup_hadir_no'], (string)$g['grup_hadir_nama']);
            $g['kategori'] = $cat;
            $g['kategori_label'] = self::categoryLabel($cat);
            foreach ($g['items'] as &$it) {
                $itRosterKeyForAudit = (string)($it['_roster_key'] ?? '');
                unset($it['_roster_key']);
                $actualFlatForAudit[] = [
                    'roster_key' => $itRosterKeyForAudit,
                    'nama' => $it['nama'],
                    'grup_hadir_no' => (int)$g['grup_hadir_no'],
                    'grup_hadir_nama' => (string)$g['grup_hadir_nama'],
                    'id_regu' => $it['id_regu'],
                    'nama_regu' => (string)($it['nama_regu'] ?? ''),
                    'lokasi_tugas' => (string)($it['lokasi_tugas'] ?? ''),
                    'status' => (string)$it['status'],
                    'keterangan' => (string)($it['keterangan'] ?? ''),
                ];
                if (!$it['is_included']) continue;
                $totalTerjadwal++;
                if ($it['status'] === 'HADIR') $totalHadir++;
                else $totalTidakHadir++;
                $js = (string)($it['jadwal_status'] ?? 'TANPA_JADWAL');
                if ($js === 'SESUAI_JADWAL' || $js === 'LINTAS_SATUAN') $totalSesuaiJadwal++;
                elseif ($js === 'PENGGANTI') $totalPengganti++;
            }
            unset($it);
        }
        unset($g);

        // Audit silang: acuan daftar nama yang seharusnya bertugas hari ini vs realisasi laporan
        $refGroups = [];
        $refSummary = [
            'total_seharusnya' => 0,
            'sesuai' => 0,
            'lintas_satuan' => 0,
            'berhalangan' => 0,
            'belum_tercatat' => 0,
        ];
        if (!empty($scheduledToday)) {
            foreach ($scheduledToday as $sp) {
                $spGrup = (int)$sp['grup_hadir_no'];
                $spRegu = (int)$sp['id_regu'];
                $matchedActual = null;
                foreach ($actualFlatForAudit as $af) {
                    if ($sp['roster_key'] !== '' && $af['roster_key'] === $sp['roster_key']) {
                        $matchedActual = $af;
                        break;
                    }
                }
                if ($matchedActual === null) {
                    foreach ($actualFlatForAudit as $af) {
                        if (!empty($af['id_regu']) && (int)$af['id_regu'] === $spRegu && mb_strtolower(self::stripAcademicTitles($af['nama'], false)) === mb_strtolower(self::stripAcademicTitles($sp['nama'], false))) {
                            $matchedActual = $af;
                            break;
                        }
                    }
                }
                if ($matchedActual === null) {
                    $mAct = self::matchCanonicalPerson(
                        $sp['nama'],
                        array_values(array_filter(
                            $actualFlatForAudit,
                            static fn(array $af): bool => ($af['roster_key'] === '' || $af['roster_key'] === $sp['roster_key'])
                                && (empty($af['id_regu']) || (int)$af['id_regu'] === $spRegu)
                        )),
                        $spGrup,
                        $sp['nama_regu']
                    );
                    if ($mAct !== null) {
                        $matchedActual = $mAct['candidate'];
                    }
                }

                $checkStatus = 'BELUM_TERCATAT';
                $actualNote = 'Belum tercatat di laporan regu';
                if ($matchedActual !== null) {
                    if ($matchedActual['status'] !== 'HADIR') {
                        $checkStatus = 'BERHALANGAN';
                        $ket = trim($matchedActual['keterangan']);
                        $actualNote = $matchedActual['status'] . ($ket !== '' ? " ({$ket})" : '');
                    } elseif ((int)$matchedActual['grup_hadir_no'] === $spGrup) {
                        $checkStatus = 'SESUAI';
                        $actualNote = 'Hadir (' . ($matchedActual['nama_regu'] ?: ($matchedActual['lokasi_tugas'] ?: 'laporan regu')) . ')';
                    } else {
                        $checkStatus = 'LINTAS_SATUAN';
                        $actualNote = 'Bertugas di ' . $matchedActual['grup_hadir_nama'];
                    }
                } else {
                    // Cek apakah tercatat berhalangan di SiagaKhususKehadiran
                    foreach ($overrideRows as $ov) {
                        $ovSt = strtoupper((string)($ov['status'] ?? 'HADIR'));
                        if ($ovSt === 'HADIR') continue;
                        $ovRk = (string)($ov['_roster_key'] ?? '');
                        if ($ovRk !== '' && $ovRk !== $sp['roster_key']) continue;
                        $mOv = self::matchCanonicalPerson((string)($ov['_clean_nama'] ?? ''), [['nama' => $sp['nama'], 'grup_hadir_no' => $spGrup, 'is_scheduled_today' => true]], $spGrup);
                        if ($mOv !== null) {
                            $checkStatus = 'BERHALANGAN';
                            $ket = trim((string)($ov['keterangan'] ?? ''));
                            $actualNote = $ovSt . ($ket !== '' ? " ({$ket})" : '');
                            break;
                        }
                    }
                }

                $refSummary['total_seharusnya']++;
                if ($checkStatus === 'SESUAI') $refSummary['sesuai']++;
                elseif ($checkStatus === 'LINTAS_SATUAN') $refSummary['lintas_satuan']++;
                elseif ($checkStatus === 'BERHALANGAN') $refSummary['berhalangan']++;
                else $refSummary['belum_tercatat']++;

                if (!isset($refGroups[$spGrup])) {
                    $cat = self::classifyCategory($spGrup, (string)$sp['grup_hadir_nama']);
                    $refGroups[$spGrup] = [
                        'grup_hadir_no' => $spGrup,
                        'grup_hadir_nama' => (string)$sp['grup_hadir_nama'],
                        'kategori' => $cat,
                        'kategori_label' => self::categoryLabel($cat),
                        'items' => [],
                    ];
                }
                $refGroups[$spGrup]['items'][] = [
                    'nama' => $sp['nama'],
                    'peran' => $sp['peran'],
                    'id_regu' => $spRegu,
                    'nama_regu' => $sp['nama_regu'],
                    'sub_satuan' => $sp['sub_satuan'],
                    'kode_tugas' => $sp['kode_tugas'],
                    'lokasi_tugas' => $sp['lokasi_tugas'],
                    'check_status' => $checkStatus,
                    'actual_note' => $actualNote,
                ];
            }
            ksort($refGroups);
        }

        return [
            'tanggal' => $tanggal,
            'source_mode' => $sourceMode,
            'groups' => array_values($groups),
            'by_posko' => $byPosko,
            'summary' => [
                'total_terjadwal' => $totalTerjadwal,
                'total_hadir' => $totalHadir,
                'total_tidak_hadir' => $totalTidakHadir,
                'total_sesuai_jadwal' => $totalSesuaiJadwal,
                'total_pengganti' => $totalPengganti,
                'total_jadwal_seharusnya' => $refSummary['total_seharusnya'],
                'total_belum_tercatat' => $refSummary['belum_tercatat'] + $refSummary['berhalangan'],
            ],
            'schedule_reference' => [
                'groups' => array_values($refGroups),
                'summary' => $refSummary,
            ],
        ];
    }

    public static function saveAttendanceBulk(int $idPeriode, string $tanggal, array $items): int {
        $db = getDB();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Format tanggal tidak valid.');
        }
        SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal kehadiran');

        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        // Deduplikasi & kanonikalisasi item masuk
        $normalized = [];
        foreach ($items as $it) {
            $rawNama = trim((string)($it['nama'] ?? ($it['nama_personil'] ?? '')));
            $nama = self::cleanDisplayName($rawNama);
            if ($nama === '') continue;
            $gNo = max(0, (int)($it['grup_hadir_no'] ?? 1));
            $idRegu = !empty($it['id_regu']) ? (int)$it['id_regu'] : null;
            $fromManual = !empty($it['from_manual']);
            $preserveGroup = !empty($it['preserve_group']);
            $rawNamaDb = trim((string)($it['raw_nama_db'] ?? ''));
            $status = strtoupper(trim((string)($it['status'] ?? 'HADIR')));
            if (!in_array($status, self::VALID_STATUS, true)) $status = 'HADIR';
            $ket = trim((string)($it['keterangan'] ?? ''));
            $inc = isset($it['is_included']) ? ((bool)$it['is_included'] ? 1 : 0) : 1;

            // Hitung identitas roster untuk guard anti-tabrakan (termasuk baris manual dengan id_regu = NULL)
            $baseForId = $nama;
            if ($gNo === 0 && preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $nama, $bm) && trim($bm[1]) !== '') {
                $baseForId = self::cleanDisplayName($bm[1]);
            }
            $identity = !empty($roster) ? self::resolveRosterIdentity($baseForId, $roster, $gNo) : null;
            $rosterKey = $identity['roster_key'] ?? '';

            if ($fromManual) {
                // Pertahankan baris manual (khususnya Grup 0 Pengawas/Humas & tambahan Grup 1-7)
                // agar tidak tersembunyi di mode report-first saat Simpan Kehadiran dijalankan.
                if ($gNo === 0 && $rawNamaDb !== '' && preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', self::cleanDisplayName($rawNamaDb), $rm)) {
                    $baseDb = self::stripAcademicTitles($rm[1], false);
                    $baseIn = self::stripAcademicTitles($nama, false);
                    if ($baseDb !== '' && mb_strtolower($baseDb) === mb_strtolower($baseIn)) {
                        $nama = self::cleanDisplayName($rawNamaDb);
                    }
                }
                if ($gNo !== 0) {
                    $idRegu = null;
                }
            } elseif ($identity !== null) {
                $c = $identity['candidate'];
                $nama = (string)$c['nama'];
                if (!$preserveGroup) {
                    $gNo = (int)$c['grup_hadir_no'];
                }
                $idRegu = (int)$c['id_regu'];
            }

            // Gabungkan jika sudah ada item yang merujuk pada orang yang sama dalam batch ini
            $mergedIdx = null;
            if (!empty($normalized)) {
                $pool = [];
                foreach ($normalized as $ni => $nv) {
                    $nvKey = (string)($nv['roster_key'] ?? '');
                    if ($rosterKey !== '' && $nvKey !== '') {
                        if ($rosterKey === $nvKey) {
                            $mergedIdx = $ni;
                            break;
                        }
                        continue;
                    }
                    // Jangan gabungkan dua personil terjadwal dari regu berbeda
                    if ($idRegu !== null && $nv['id_regu'] !== null && $nv['id_regu'] !== $idRegu) {
                        continue;
                    }
                    if ($nv['grup_hadir_no'] !== $gNo && ($rosterKey === '' || $nvKey === '')) {
                        continue;
                    }
                    $pool[] = ['nama' => $nv['nama'], 'grup_hadir_no' => $nv['grup_hadir_no'], '_idx' => $ni];
                }
                if ($mergedIdx === null && !empty($pool)) {
                    $dm = self::matchCanonicalPerson($nama, $pool, $gNo);
                    if ($dm !== null) {
                        $mergedIdx = (int)$dm['candidate']['_idx'];
                    }
                }
            }

            if ($mergedIdx !== null) {
                $cur = &$normalized[$mergedIdx];
                if (empty($roster)) {
                    $cur['nama'] = self::pickCleanerDisplayName($cur['nama'], $nama);
                }
                if ($cur['status'] === 'HADIR' && $status !== 'HADIR') {
                    $cur['status'] = $status;
                    $cur['keterangan'] = $ket;
                } elseif ($cur['keterangan'] === '' && $ket !== '') {
                    $cur['keterangan'] = $ket;
                }
                if ($cur['id_regu'] === null && $idRegu !== null && !$fromManual) {
                    $cur['id_regu'] = $idRegu;
                }
                if ($cur['roster_key'] === '' && $rosterKey !== '') {
                    $cur['roster_key'] = $rosterKey;
                }
                $cur['is_included'] = $inc;
                unset($cur);
                continue;
            }

            $normalized[] = [
                'nama' => $nama,
                'grup_hadir_no' => $gNo,
                'id_regu' => $idRegu,
                'roster_key' => $rosterKey,
                'status' => $status,
                'keterangan' => $ket,
                'is_included' => $inc,
            ];
        }

        $existingStmt = $db->prepare('SELECT id_kehadiran, id_regu, grup_hadir_no, nama_personil FROM SiagaKhususKehadiran WHERE id_periode = ? AND tanggal = ?');
        $existingStmt->execute([$idPeriode, $tanggal]);
        $existingRows = $existingStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($existingRows as &$erRef) {
            $erClean = self::cleanDisplayName((string)$erRef['nama_personil']);
            if ((int)$erRef['grup_hadir_no'] === 0 && preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $erClean, $erm) && trim($erm[1]) !== '') {
                $erClean = self::cleanDisplayName($erm[1]);
            }
            $erId = !empty($roster) ? self::resolveRosterIdentity($erClean, $roster, (int)$erRef['grup_hadir_no']) : null;
            $erRef['_roster_key'] = $erId['roster_key'] ?? '';
        }
        unset($erRef);

        $delById = $db->prepare('DELETE FROM SiagaKhususKehadiran WHERE id_kehadiran = ?');
        $stmt = $db->prepare('INSERT INTO SiagaKhususKehadiran
            (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              id_regu = VALUES(id_regu),
              status = VALUES(status),
              keterangan = VALUES(keterangan),
              is_included = VALUES(is_included)');

        $count = 0;
        $db->beginTransaction();
        try {
            // Hapus baris lama duplikat (ejaan lama/bernomor/typo/grup lama) yang benar-benar orang yang sama
            foreach ($normalized as $it) {
                $itKey = (string)($it['roster_key'] ?? '');
                foreach ($existingRows as $er) {
                    $erName = (string)$er['nama_personil'];
                    $erGrup = (int)$er['grup_hadir_no'];
                    $erRegu = $er['id_regu'] !== null ? (int)$er['id_regu'] : null;
                    $erKey = (string)($er['_roster_key'] ?? '');
                    if ($erGrup === $it['grup_hadir_no'] && mb_strtolower($erName) === mb_strtolower($it['nama'])) {
                        continue;
                    }
                    if ($itKey !== '' && $erKey !== '' && $itKey !== $erKey) {
                        continue;
                    }
                    if ($erGrup !== $it['grup_hadir_no'] && ($itKey === '' || $erKey === '' || $itKey !== $erKey)) {
                        continue;
                    }
                    if ($it['id_regu'] !== null && $erRegu !== null && $erRegu !== $it['id_regu']) {
                        continue;
                    }
                    $dupCheck = self::matchCanonicalPerson($erName, [['nama' => $it['nama'], 'grup_hadir_no' => $it['grup_hadir_no'], 'is_scheduled_today' => true]], $it['grup_hadir_no']);
                    if ($dupCheck !== null) {
                        $delById->execute([(int)$er['id_kehadiran']]);
                    }
                }
                $stmt->execute([
                    $idPeriode,
                    $tanggal,
                    $it['id_regu'],
                    $it['grup_hadir_no'],
                    $it['nama'],
                    $it['status'],
                    $it['keterangan'],
                    $it['is_included'],
                ]);
                $count++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $count;
    }

    /**
     * Menambahkan satu personil secara manual ke daftar hadir harian (termasuk Grup 0: Pengawas/Humas/Pilot Drone).
     *
     * @return array<string, mixed>
     */
    public static function addManualAttendancePerson(int $idPeriode, string $tanggal, array $payload): array {
        $db = getDB();
        if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Periode dan tanggal wajib valid.');
        }
        $periode = SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal kehadiran');
        if (!$periode) {
            throw new InvalidArgumentException('Periode tidak ditemukan.');
        }

        $namaInput = self::cleanDisplayName((string)($payload['nama'] ?? ($payload['nama_personil'] ?? '')));
        if ($namaInput === '') {
            throw new InvalidArgumentException('Nama personil wajib diisi.');
        }
        $gNo = max(0, min(20, (int)($payload['grup_hadir_no'] ?? 0)));
        $peranOrRegu = trim((string)($payload['peran'] ?? ($payload['nama_regu'] ?? '')));
        $status = strtoupper(trim((string)($payload['status'] ?? 'HADIR')));
        if (!in_array($status, self::VALID_STATUS, true)) {
            $status = 'HADIR';
        }
        $ket = trim((string)($payload['keterangan'] ?? ''));
        $inc = isset($payload['is_included']) ? ((bool)$payload['is_included'] ? 1 : 0) : 1;

        $namaBase = $namaInput;
        $hasParenSuffix = false;
        if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $namaInput, $pm) && trim($pm[1]) !== '') {
            $namaBase = self::cleanDisplayName($pm[1]);
            $hasParenSuffix = true;
            if ($peranOrRegu === '') {
                $peranOrRegu = trim($pm[2]);
            }
        }

        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        $matchedIdentity = !empty($roster) ? self::resolveRosterIdentity($namaBase, $roster, $gNo, $peranOrRegu) : null;
        $matchedRoster = $matchedIdentity['candidate'] ?? null;
        $matchedRosterKey = $matchedIdentity['roster_key'] ?? '';
        if ($matchedRoster !== null) {
            $namaInput = self::cleanDisplayName((string)$matchedRoster['nama']);
            $hasParenSuffix = false;
        }

        // Cek anti-duplikat terhadap daftar hadir aktif tanggal ini (pakai roster_key agar orang berbeda tidak bertabrakan)
        $dailyNow = self::getDailyAttendance($idPeriode, $tanggal);
        $dupItem = null;
        foreach (($dailyNow['groups'] ?? []) as $g) {
            $existingGNo = (int)($g['grup_hadir_no'] ?? 0);
            $pool = [];
            foreach ((array)($g['items'] ?? []) as $idx => $it) {
                $itBase = self::cleanDisplayName((string)($it['nama'] ?? ''));
                $itIdentity = !empty($roster) ? self::resolveRosterIdentity($itBase, $roster, $existingGNo) : null;
                $itRosterKey = $itIdentity['roster_key'] ?? '';
                if ($matchedRosterKey !== '' && $itRosterKey !== '') {
                    if ($matchedRosterKey === $itRosterKey) {
                        $dupItem = $it;
                        $dupItem['grup_hadir_no'] = $existingGNo;
                        break 2;
                    }
                    continue;
                }
                if ($matchedRosterKey === '' && $itRosterKey !== '' && $existingGNo !== $gNo) {
                    continue;
                }
                $pool[] = [
                    'nama' => (string)$it['nama'],
                    'grup_hadir_no' => $existingGNo,
                    '_idx' => $idx,
                ];
            }
            if (!empty($pool)) {
                $dm = self::matchCanonicalPerson($namaInput, $pool, $gNo, $peranOrRegu);
                if ($dm !== null) {
                    $dupItem = $g['items'][(int)$dm['candidate']['_idx']];
                    $dupItem['grup_hadir_no'] = $existingGNo;
                    break;
                }
            }
        }

        if ($dupItem !== null) {
            if (!empty($dupItem['is_included'])) {
                $dupName = (string)($dupItem['nama'] ?? $namaInput);
                throw new InvalidArgumentException("Personil \"{$dupName}\" sudah tercatat pada daftar hadir tanggal ini.");
            }
            // Aktifkan kembali bila sebelumnya ter-exclude
            $reactivateName = !empty($dupItem['raw_nama_db']) ? (string)$dupItem['raw_nama_db'] : (string)$dupItem['nama'];
            $reactivateGrup = (int)$dupItem['grup_hadir_no'];
            $stmtUp = $db->prepare('UPDATE SiagaKhususKehadiran SET status = ?, keterangan = ?, is_included = 1 WHERE id_periode = ? AND tanggal = ? AND grup_hadir_no = ? AND nama_personil = ?');
            $stmtUp->execute([$status, $ket, $idPeriode, $tanggal, $reactivateGrup, $reactivateName]);
            if ($stmtUp->rowCount() === 0) {
                $db->prepare('INSERT INTO SiagaKhususKehadiran (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
                    VALUES (?, ?, NULL, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE status = VALUES(status), keterangan = VALUES(keterangan), is_included = 1')
                    ->execute([$idPeriode, $tanggal, $reactivateGrup, $reactivateName, $status, $ket]);
            }
            $daily = self::getDailyAttendance($idPeriode, $tanggal);
            $wa = self::formatWaKehadiran($periode, $tanggal, $daily);
            return ['added' => (string)$dupItem['nama'], 'grup_hadir_no' => $reactivateGrup, 'reactivated' => true, 'kehadiran' => $daily, 'wa_kehadiran' => $wa];
        }

        $storeNama = $namaInput;
        if ($gNo === 0 && $matchedRoster === null && $peranOrRegu !== '' && !$hasParenSuffix) {
            $storeNama = $namaInput . ' (' . $peranOrRegu . ')';
        }

        $stmt = $db->prepare('INSERT INTO SiagaKhususKehadiran
            (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
            VALUES (?, ?, NULL, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              id_regu = NULL,
              status = VALUES(status),
              keterangan = VALUES(keterangan),
              is_included = VALUES(is_included)');
        $stmt->execute([$idPeriode, $tanggal, $gNo, $storeNama, $status, $ket, $inc]);

        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $wa = self::formatWaKehadiran($periode, $tanggal, $daily);
        return [
            'added' => $namaInput,
            'grup_hadir_no' => $gNo,
            'kehadiran' => $daily,
            'wa_kehadiran' => $wa,
        ];
    }

    /**
     * Menambahkan beberapa personil secara massal ke daftar hadir harian dalam 1 panggilan API.
     * Duplikat yang sudah tercatat akan dilewati ke skipped_duplicates tanpa menggagalkan item lain.
     *
     * @return array<string, mixed>
     */
    public static function addManualAttendanceBulk(int $idPeriode, string $tanggal, array $items): array {
        $db = getDB();
        if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Periode dan tanggal wajib valid.');
        }
        $periode = SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal kehadiran');
        if (!$periode) {
            throw new InvalidArgumentException('Periode tidak ditemukan.');
        }
        if (empty($items)) {
            throw new InvalidArgumentException('Pilih minimal satu personil yang akan ditambahkan.');
        }

        // Muat roster & daftar hadir aktif SATU KALI di luar loop agar proses batch cepat (1 transaksi DB)
        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        $dailyNow = self::getDailyAttendance($idPeriode, $tanggal);
        $existingList = [];
        foreach (($dailyNow['groups'] ?? []) as $g) {
            $eGNo = (int)($g['grup_hadir_no'] ?? 0);
            foreach ((array)($g['items'] ?? []) as $it) {
                $itNama = self::cleanDisplayName((string)($it['nama'] ?? ''));
                $itId = !empty($roster) ? self::resolveRosterIdentity($itNama, $roster, $eGNo) : null;
                $existingList[] = [
                    'grup_hadir_no' => $eGNo,
                    'nama' => $itNama,
                    'raw_nama_db' => !empty($it['raw_nama_db']) ? (string)$it['raw_nama_db'] : $itNama,
                    'roster_key' => $itId['roster_key'] ?? '',
                    'is_included' => !empty($it['is_included']),
                ];
            }
        }

        $addedNames = [];
        $addedGroups = [];
        $skippedDuplicates = [];
        $firstFatalError = null;
        $toUpsert = [];
        $toReactivate = [];

        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $namaInput = self::cleanDisplayName((string)($it['nama'] ?? ($it['nama_personil'] ?? '')));
            if ($namaInput === '') {
                if ($firstFatalError === null) {
                    $firstFatalError = new InvalidArgumentException('Nama personil wajib diisi.');
                }
                continue;
            }
            $gNo = max(0, min(20, (int)($it['grup_hadir_no'] ?? 0)));
            $peranOrRegu = trim((string)($it['peran'] ?? ($it['nama_regu'] ?? '')));
            $status = strtoupper(trim((string)($it['status'] ?? 'HADIR')));
            if (!in_array($status, self::VALID_STATUS, true)) {
                $status = 'HADIR';
            }
            $ket = trim((string)($it['keterangan'] ?? ''));
            $inc = isset($it['is_included']) ? ((bool)$it['is_included'] ? 1 : 0) : 1;

            $namaBase = $namaInput;
            $hasParenSuffix = false;
            if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $namaInput, $pm) && trim($pm[1]) !== '') {
                $namaBase = self::cleanDisplayName($pm[1]);
                $hasParenSuffix = true;
                if ($peranOrRegu === '') {
                    $peranOrRegu = trim($pm[2]);
                }
            }

            $matchedIdentity = !empty($roster) ? self::resolveRosterIdentity($namaBase, $roster, $gNo, $peranOrRegu) : null;
            $matchedRoster = $matchedIdentity['candidate'] ?? null;
            $rosterKey = $matchedIdentity['roster_key'] ?? '';
            if ($matchedRoster !== null) {
                $namaInput = self::cleanDisplayName((string)$matchedRoster['nama']);
                $hasParenSuffix = false;
            }

            $dupIdx = null;
            $pool = [];
            foreach ($existingList as $ei => $ev) {
                if ($rosterKey !== '' && $ev['roster_key'] !== '') {
                    if ($rosterKey === $ev['roster_key']) {
                        $dupIdx = $ei;
                        break;
                    }
                    continue;
                }
                if ($rosterKey === '' && $ev['roster_key'] !== '' && $ev['grup_hadir_no'] !== $gNo) {
                    continue;
                }
                $pool[] = ['nama' => $ev['nama'], 'grup_hadir_no' => $ev['grup_hadir_no'], '_idx' => $ei];
            }
            if ($dupIdx === null && !empty($pool)) {
                $dm = self::matchCanonicalPerson($namaInput, $pool, $gNo, $peranOrRegu);
                if ($dm !== null) {
                    $dupIdx = (int)$dm['candidate']['_idx'];
                }
            }

            if ($dupIdx !== null) {
                $dupEv = $existingList[$dupIdx];
                if (!empty($dupEv['is_included'])) {
                    $skippedDuplicates[] = $namaInput;
                    continue;
                }
                $toReactivate[] = [$status, $ket, $idPeriode, $tanggal, (int)$dupEv['grup_hadir_no'], (string)$dupEv['raw_nama_db']];
                $existingList[$dupIdx]['is_included'] = true;
                $addedNames[] = (string)$dupEv['nama'];
                $addedGroups[] = (int)$dupEv['grup_hadir_no'];
                continue;
            }

            $storeNama = $namaInput;
            if ($gNo === 0 && $matchedRoster === null && $peranOrRegu !== '' && !$hasParenSuffix) {
                $storeNama = $namaInput . ' (' . $peranOrRegu . ')';
            }
            $toUpsert[] = [$idPeriode, $tanggal, $gNo, $storeNama, $status, $ket, $inc];
            $existingList[] = [
                'grup_hadir_no' => $gNo,
                'nama' => $namaInput,
                'raw_nama_db' => $storeNama,
                'roster_key' => $rosterKey,
                'is_included' => ($inc === 1),
            ];
            $addedNames[] = $namaInput;
            $addedGroups[] = $gNo;
        }

        if (empty($addedNames)) {
            if ($firstFatalError !== null) {
                throw $firstFatalError;
            }
            if (!empty($skippedDuplicates)) {
                throw new InvalidArgumentException('Seluruh personil terpilih sudah tercatat pada daftar hadir tanggal ini.');
            }
            throw new InvalidArgumentException('Tidak ada personil valid yang dapat ditambahkan.');
        }

        $db->beginTransaction();
        try {
            if (!empty($toReactivate)) {
                $stmtUp = $db->prepare('UPDATE SiagaKhususKehadiran SET status = ?, keterangan = ?, is_included = 1 WHERE id_periode = ? AND tanggal = ? AND grup_hadir_no = ? AND nama_personil = ?');
                $stmtInsRe = $db->prepare('INSERT INTO SiagaKhususKehadiran (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
                    VALUES (?, ?, NULL, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE status = VALUES(status), keterangan = VALUES(keterangan), is_included = 1');
                foreach ($toReactivate as $rv) {
                    $stmtUp->execute($rv);
                    if ($stmtUp->rowCount() === 0) {
                        $stmtInsRe->execute([$rv[2], $rv[3], $rv[4], $rv[5], $rv[0], $rv[1]]);
                    }
                }
            }
            if (!empty($toUpsert)) {
                $stmt = $db->prepare('INSERT INTO SiagaKhususKehadiran
                    (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
                    VALUES (?, ?, NULL, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                      id_regu = NULL,
                      status = VALUES(status),
                      keterangan = VALUES(keterangan),
                      is_included = VALUES(is_included)');
                foreach ($toUpsert as $uv) {
                    $stmt->execute($uv);
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $wa = self::formatWaKehadiran($periode, $tanggal, $daily);
        return [
            'added' => implode(', ', array_slice($addedNames, 0, 3)) . (count($addedNames) > 3 ? ' (+' . (count($addedNames) - 3) . ' lainnya)' : ''),
            'added_count' => count($addedNames),
            'added_names' => $addedNames,
            'skipped_duplicates' => $skippedDuplicates,
            'grup_hadir_nos' => array_values(array_unique($addedGroups)),
            'kehadiran' => $daily,
            'wa_kehadiran' => $wa,
        ];
    }

    /**
     * Menghapus satu atau beberapa personil dari daftar hadir harian (satuan & bulk delete).
     * Menghapus dari SiagaKhususKehadiran sekaligus SiagaKhususLaporan.personil_nama_json
     * agar tidak muncul kembali pada mode report-first.
     *
     * @return array<string, mixed>
     */
    public static function deleteAttendanceEntries(int $idPeriode, string $tanggal, array $items): array {
        $db = getDB();
        if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Periode dan tanggal wajib valid.');
        }
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            throw new InvalidArgumentException('Periode tidak ditemukan.');
        }
        if (empty($items)) {
            throw new InvalidArgumentException('Pilih minimal satu personil yang akan dihapus.');
        }

        $targets = [];
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $rawNama = trim((string)($it['nama'] ?? ''));
            $rawDb = trim((string)($it['raw_nama_db'] ?? ''));
            $cleanNama = self::cleanDisplayName($rawNama !== '' ? $rawNama : $rawDb);
            if ($cleanNama === '' && $rawDb === '') continue;
            $targets[] = [
                'grup_hadir_no' => max(0, (int)($it['grup_hadir_no'] ?? 0)),
                'nama' => $cleanNama,
                'stripped' => mb_strtolower(self::stripAcademicTitles($cleanNama, false)),
                'raw_db' => $rawDb,
            ];
        }
        if (empty($targets)) {
            throw new InvalidArgumentException('Tidak ada target personil valid untuk dihapus.');
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $regus = self::getRegus($idPeriode);
        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        $poskoGrupMap = [];
        foreach ($poskos as $pk) {
            $poskoGrupMap[(int)$pk['id_posko']] = self::resolvePoskoAttendanceGroup($pk, $regus)['grup_no'];
        }

        $isMatchTarget = static function (string $candidateName, int $candidateGrup, array $target, bool $strictGrup = true, string $reguHint = '') use ($roster): bool {
            if ($strictGrup && $candidateGrup !== $target['grup_hadir_no']) {
                return false;
            }
            if ($target['raw_db'] !== '' && $candidateName === $target['raw_db']) {
                return true;
            }
            $candClean = self::cleanDisplayName($candidateName);
            if ($candClean === '') {
                return false;
            }
            // Lepas suffix peran non-status untuk perbandingan
            $candBase = $candClean;
            if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $candClean, $cpm) && trim($cpm[1]) !== '') {
                $candBase = self::cleanDisplayName($cpm[1]);
            }
            if (mb_strtolower($candClean) === mb_strtolower($target['nama']) || mb_strtolower($candBase) === mb_strtolower($target['nama'])) {
                return true;
            }
            $candStripped = mb_strtolower(self::stripAcademicTitles($candBase, false));
            if ($candStripped !== '' && $candStripped === $target['stripped']) {
                return true;
            }
            $tBase = $target['nama'];
            if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $tBase, $tpm) && trim($tpm[1]) !== '') {
                $tBase = self::cleanDisplayName($tpm[1]);
            }
            if (!empty($roster)) {
                $mCand = self::matchCanonicalPerson($candBase, $roster, $candidateGrup, $reguHint);
                $mTgt = self::matchCanonicalPerson($tBase, $roster, $target['grup_hadir_no'], $reguHint);
                if ($mCand !== null && $mTgt !== null) {
                    return ((int)$mCand['candidate']['id_regu'] === (int)$mTgt['candidate']['id_regu'])
                        && (mb_strtolower((string)$mCand['candidate']['nama']) === mb_strtolower((string)$mTgt['candidate']['nama']));
                }
                if ($mCand !== null || $mTgt !== null) {
                    return false;
                }
            }
            $dm = self::matchCanonicalPerson($candBase, [['nama' => $tBase, 'grup_hadir_no' => $target['grup_hadir_no'], 'is_scheduled_today' => true]], $candidateGrup);
            return $dm !== null;
        };

        $deletedCount = 0;
        $db->beginTransaction();
        try {
            $kStmt = $db->prepare('SELECT id_kehadiran, grup_hadir_no, nama_personil FROM SiagaKhususKehadiran WHERE id_periode = ? AND tanggal = ?');
            $kStmt->execute([$idPeriode, $tanggal]);
            $kRows = $kStmt->fetchAll(PDO::FETCH_ASSOC);

            $delStmt = $db->prepare('DELETE FROM SiagaKhususKehadiran WHERE id_kehadiran = ?');
            $deletedKehadiranIds = [];
            foreach ($kRows as $kr) {
                $kid = (int)$kr['id_kehadiran'];
                $kg = (int)$kr['grup_hadir_no'];
                $kn = (string)$kr['nama_personil'];
                foreach ($targets as $t) {
                    if ($isMatchTarget($kn, $kg, $t, true)) {
                        $delStmt->execute([$kid]);
                        $deletedKehadiranIds[$kid] = true;
                        $deletedCount++;
                        break;
                    }
                }
            }

            // Hapus nama dari personil_nama_json laporan shift pada tanggal & grup yang cocok
            $laporanRows = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
            $hasReportPersonnel = false;
            $updLap = $db->prepare('UPDATE SiagaKhususLaporan SET personil_nama_json = ? WHERE id_laporan = ?');
            foreach ($laporanRows as $lr) {
                $origList = (array)($lr['personil_nama'] ?? []);
                if (!empty($origList)) {
                    $hasReportPersonnel = true;
                }
                $pid = (int)($lr['id_posko'] ?? 0);
                $gNoLap = $poskoGrupMap[$pid] ?? (10 + $pid);
                $rawShiftLap = trim((string)($lr['shift_label'] ?? ''));
                $reguHintLap = trim((string)($lr['personil_regu'] ?: (!SiagaKhususModel::isGenericShiftLabel($rawShiftLap) ? $rawShiftLap : '')));
                $nextList = [];
                $removedHere = 0;
                foreach ($origList as $rawNm) {
                    $parsedNm = self::extractInlineAttendanceStatus((string)$rawNm);
                    $nmForCheck = $parsedNm['nama'] !== '' ? $parsedNm['nama'] : (string)$rawNm;
                    $drop = false;
                    foreach ($targets as $t) {
                        if ($isMatchTarget($nmForCheck, $gNoLap, $t, true, $reguHintLap)) {
                            $drop = true;
                            break;
                        }
                    }
                    if ($drop) {
                        $removedHere++;
                    } else {
                        $nextList[] = (string)$rawNm;
                    }
                }
                if ($removedHere > 0) {
                    $updLap->execute([json_encode(array_values($nextList), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$lr['id_laporan']]);
                    $deletedCount += $removedHere;
                }
            }

            // Bila masih dalam mode jadwal saja (belum ada personil laporan shift), tandai is_included = 0 agar tidak muncul kembali di WA
            if (!$hasReportPersonnel && !empty($roster)) {
                $upEx = $db->prepare('INSERT INTO SiagaKhususKehadiran
                    (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 0)
                    ON DUPLICATE KEY UPDATE is_included = 0');
                foreach ($targets as $t) {
                    foreach ($roster as $rc) {
                        if (empty($rc['is_scheduled_today'])) continue;
                        if ((int)$rc['grup_hadir_no'] !== $t['grup_hadir_no']) continue;
                        if ($isMatchTarget((string)$rc['nama'], (int)$rc['grup_hadir_no'], $t, true)) {
                            $upEx->execute([$idPeriode, $tanggal, (int)$rc['id_regu'], (int)$rc['grup_hadir_no'], (string)$rc['nama'], 'HADIR', '']);
                            $deletedCount++;
                        }
                    }
                }
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $wa = self::formatWaKehadiran($periode, $tanggal, $daily);
        $freshLaporan = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $waGabungan = SiagaKhususComposerService::formatWaGabungan($periode, $tanggal, $poskos, $freshLaporan);

        return [
            'deleted_count' => $deletedCount,
            'kehadiran' => $daily,
            'wa_kehadiran' => $wa,
            'wa_gabungan' => $waGabungan,
        ];
    }

    /**
     * Sinkron status kehadiran (mis. sakit/cuti/izin) dari penyimpanan laporan shift atau Smart Parse WA.
     * Mencocokkan nama ke jadwal siaga / entri harian agar tidak menghasilkan nama dobel.
     */
    public static function syncAttendanceFromLaporan(int $idPeriode, int $idPosko, string $tanggal, array $personilKehadiran): void {
        if (empty($personilKehadiran)) {
            return;
        }
        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $regus = self::getRegus($idPeriode);
        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $targetPosko = null;
        foreach ($poskos as $p) {
            if ((int)$p['id_posko'] === $idPosko) {
                $targetPosko = $p;
                break;
            }
        }
        $defaultGrup = $targetPosko !== null
            ? self::resolvePoskoAttendanceGroup($targetPosko, $regus)['grup_no']
            : 1;

        // Kumpulan kandidat: prioritas roster jadwal resmi, lalu entri harian aktif
        $dailyPool = [];
        foreach ($daily['groups'] as $g) {
            foreach ($g['items'] as $it) {
                $dailyPool[] = [
                    'nama' => self::cleanDisplayName((string)$it['nama']),
                    'grup_hadir_no' => (int)$it['grup_hadir_no'],
                    'id_regu' => $it['id_regu'],
                    'is_included' => $it['is_included'],
                    'is_scheduled_today' => !empty($it['from_schedule']),
                ];
            }
        }
        $pool = !empty($roster) ? $roster : $dailyPool;

        $matchedBulk = [];
        foreach ($personilKehadiran as $pk) {
            $rawNama = self::cleanDisplayName((string)($pk['nama'] ?? ''));
            if ($rawNama === '') continue;
            $st = strtoupper(trim((string)($pk['status'] ?? 'HADIR')));
            if (!in_array($st, self::VALID_STATUS, true)) $st = 'HADIR';
            $ket = trim((string)($pk['keterangan'] ?? ''));

            $match = !empty($pool) ? self::matchCanonicalPerson($rawNama, $pool, $defaultGrup) : null;
            if ($match === null && !empty($roster) && !empty($dailyPool)) {
                $match = self::matchCanonicalPerson($rawNama, $dailyPool, $defaultGrup);
            }

            if ($match !== null) {
                $c = $match['candidate'];
                $matchedBulk[] = [
                    'nama' => (string)$c['nama'],
                    'grup_hadir_no' => (int)$c['grup_hadir_no'],
                    'id_regu' => $c['id_regu'] ?? null,
                    'status' => $st,
                    'keterangan' => $ket,
                    'is_included' => $c['is_included'] ?? true,
                ];
            } else {
                $matchedBulk[] = [
                    'nama' => $rawNama,
                    'grup_hadir_no' => $defaultGrup,
                    'id_regu' => null,
                    'status' => $st,
                    'keterangan' => $ket,
                    'is_included' => true,
                ];
            }
        }
        if (!empty($matchedBulk)) {
            self::saveAttendanceBulk($idPeriode, $tanggal, $matchedBulk);
        }
    }

    /**
     * Merapikan & merekonsiliasi daftar hadir harian (deduplikasi + pencocokan jadwal + bantuan AI opsional).
     *
     * @return array<string, mixed>
     */
    public static function reconcileAttendanceWithAi(int $idPeriode, string $tanggal): array {
        $db = getDB();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Format tanggal tidak valid.');
        }
        $periode = SiagaKhususModel::assertDateWithinPeriode($idPeriode, $tanggal, 'Tanggal kehadiran');
        if (!$periode) {
            throw new InvalidArgumentException('Periode tidak ditemukan.');
        }

        $roster = self::buildRosterCandidates($idPeriode, $tanggal);
        $lapRows = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $regusAll = self::getRegus($idPeriode);
        $poskoGrupMap = [];
        foreach ($poskos as $pk) {
            $poskoGrupMap[(int)$pk['id_posko']] = self::resolvePoskoAttendanceGroup($pk, $regusAll)['grup_no'];
        }
        $hasReportPersReconcile = false;
        $reportedRosterKeys = [];
        foreach ($lapRows as $lrPre) {
            $pidPre = (int)($lrPre['id_posko'] ?? 0);
            $gNoPre = $poskoGrupMap[$pidPre] ?? 1;
            $rawShiftPre = trim((string)($lrPre['shift_label'] ?? ''));
            $reguHintPre = trim((string)($lrPre['personil_regu'] ?: (!SiagaKhususModel::isGenericShiftLabel($rawShiftPre) ? $rawShiftPre : '')));
            foreach ((array)($lrPre['personil_nama'] ?? []) as $rnPre) {
                $parsedPre = self::extractInlineAttendanceStatus((string)$rnPre);
                $nmPre = $parsedPre['nama'];
                if ($nmPre === '') continue;
                $hasReportPersReconcile = true;
                if (!empty($roster)) {
                    $nmMatchPre = $nmPre;
                    if (preg_match('/^(.*?)\s*(\([^)]+\))\s*$/u', $nmPre, $rpmPre) && trim($rpmPre[1]) !== '') {
                        $nmMatchPre = trim($rpmPre[1]);
                    }
                    $mPre = self::resolveRosterIdentity($nmMatchPre, $roster, $gNoPre, $reguHintPre);
                    if ($mPre !== null && $mPre['roster_key'] !== '') {
                        $reportedRosterKeys[$mPre['roster_key']] = true;
                    }
                }
            }
        }
        $kStmt = $db->prepare('SELECT * FROM SiagaKhususKehadiran WHERE id_periode = ? AND tanggal = ? ORDER BY id_kehadiran ASC');
        $kStmt->execute([$idPeriode, $tanggal]);
        $rows = $kStmt->fetchAll(PDO::FETCH_ASSOC);

        $changes = [];
        $unmatchedForAi = [];
        $canonicalItems = []; // key -> merged row
        $idsToDelete = [];
        $matchedCount = 0;
        $mergedCount = 0;

        $addOrMerge = static function (array $rec, string $origName, int $origId) use (&$canonicalItems, &$idsToDelete, &$mergedCount, &$changes, $roster, $hasReportPersReconcile, $reportedRosterKeys): void {
            $gNo = (int)$rec['grup_hadir_no'];
            $nm = (string)$rec['nama'];
            $recKey = (string)($rec['roster_key'] ?? '');

            $existingIdx = null;
            foreach ($canonicalItems as $ci => $cv) {
                $cvKey = (string)($cv['roster_key'] ?? '');
                if ($recKey !== '' && $cvKey !== '') {
                    if ($recKey === $cvKey) {
                        $existingIdx = $ci;
                        break;
                    }
                    continue;
                }
                if ($cv['grup_hadir_no'] === $gNo && mb_strtolower($cv['nama']) === mb_strtolower($nm)) {
                    $existingIdx = $ci;
                    break;
                }
            }
            if ($existingIdx === null && !empty($canonicalItems)) {
                $pool = [];
                foreach ($canonicalItems as $ci => $cv) {
                    $cvKey = (string)($cv['roster_key'] ?? '');
                    if ($recKey !== '' && $cvKey !== '' && $recKey !== $cvKey) {
                        continue;
                    }
                    if ($rec['id_regu'] !== null && $cv['id_regu'] !== null && $cv['id_regu'] !== $rec['id_regu']) {
                        continue;
                    }
                    $pool[] = ['nama' => $cv['nama'], 'grup_hadir_no' => $cv['grup_hadir_no'], '_idx' => $ci];
                }
                if (!empty($pool)) {
                    $m = self::matchCanonicalPerson($nm, $pool, $gNo);
                    if ($m !== null) {
                        $existingIdx = (int)$m['candidate']['_idx'];
                    }
                }
            }

            if ($existingIdx !== null) {
                $idsToDelete[$origId] = true;
                $mergedCount++;
                $cur = &$canonicalItems[$existingIdx];
                if (empty($roster)) {
                    $cur['nama'] = self::pickCleanerDisplayName($cur['nama'], $nm);
                }
                if ($cur['status'] === 'HADIR' && $rec['status'] !== 'HADIR') {
                    $cur['status'] = $rec['status'];
                    $cur['keterangan'] = $rec['keterangan'];
                } elseif ($cur['keterangan'] === '' && $rec['keterangan'] !== '') {
                    $cur['keterangan'] = $rec['keterangan'];
                }
                if (($cur['roster_key'] ?? '') === '' && $recKey !== '') {
                    $cur['roster_key'] = $recKey;
                }
                $effKey = (string)($cur['roster_key'] ?? $recKey);
                if ($hasReportPersReconcile && $cur['status'] === 'HADIR' && $effKey !== '' && !isset($reportedRosterKeys[$effKey]) && ($cur['id_regu'] === null || $rec['id_regu'] === null)) {
                    $cur['id_regu'] = null;
                }
                $changes[] = "Gabung duplikat: \"{$origName}\" → \"{$cur['nama']}\"";
                unset($cur);
                return;
            }

            if ($origName !== $nm) {
                $idsToDelete[$origId] = true;
            }
            $canonicalItems[] = $rec;
        };

        foreach ($rows as $row) {
            $oid = (int)$row['id_kehadiran'];
            $origName = (string)$row['nama_personil'];
            $cleaned = self::cleanDisplayName($origName);
            $gNo = (int)$row['grup_hadir_no'];
            $idRegu = $row['id_regu'] !== null ? (int)$row['id_regu'] : null;
            $status = strtoupper(trim((string)($row['status'] ?? 'HADIR')));
            if (!in_array($status, self::VALID_STATUS, true)) $status = 'HADIR';
            $ket = trim((string)($row['keterangan'] ?? ''));
            $inc = (int)($row['is_included'] ?? 1);

            if (!empty($roster)) {
                $m = self::resolveRosterIdentity($cleaned, $roster, $gNo);
                if ($m !== null) {
                    $c = $m['candidate'];
                    $rk = (string)$m['roster_key'];
                    if (mb_strtolower($origName) !== mb_strtolower((string)$c['nama'])) {
                        $matchedCount++;
                        $changes[] = "Cocokkan (lokal): \"{$origName}\" → \"{$c['nama']}\"";
                    }
                    $keepNullRegu = ($idRegu === null && $hasReportPersReconcile && (int)$c['grup_hadir_no'] !== 0 && !isset($reportedRosterKeys[$rk]));
                    $addOrMerge([
                        'nama' => (string)$c['nama'],
                        'grup_hadir_no' => (int)$c['grup_hadir_no'],
                        'id_regu' => $keepNullRegu ? null : (int)$c['id_regu'],
                        'roster_key' => $rk,
                        'status' => $status,
                        'keterangan' => $ket,
                        'is_included' => $inc,
                    ], $origName, $oid);
                    continue;
                }
                $unmatchedForAi[] = [
                    'id_kehadiran' => $oid,
                    'orig_name' => $origName,
                    'clean_name' => $cleaned,
                    'grup_hadir_no' => $gNo,
                    'id_regu' => $idRegu,
                    'status' => $status,
                    'keterangan' => $ket,
                    'is_included' => $inc,
                ];
            } else {
                if ($origName !== $cleaned) {
                    $matchedCount++;
                }
                $addOrMerge([
                    'nama' => $cleaned,
                    'grup_hadir_no' => $gNo,
                    'id_regu' => $idRegu,
                    'roster_key' => '',
                    'status' => $status,
                    'keterangan' => $ket,
                    'is_included' => $inc,
                ], $origName, $oid);
            }
        }

        // Tahap AI untuk nama yang belum cocok terhadap roster (atau merapikan kandidat tanpa jadwal)
        $aiUsed = false;
        $providerLabel = '';
        $model = '';
        $notice = '';

        if (class_exists('AiHelper') && AiHelper::isConfigured()) {
            if (!empty($unmatchedForAi) && !empty($roster)) {
                $rosterNames = array_values(array_unique(array_map(static fn(array $c): string => (string)$c['nama'], $roster)));
                $rosterByLower = [];
                foreach ($roster as $rc) {
                    $k = mb_strtolower((string)$rc['nama']);
                    if (!isset($rosterByLower[$k]) || !empty($rc['is_scheduled_today'])) {
                        $rosterByLower[$k] = $rc;
                    }
                }
                $inputs = array_values(array_unique(array_map(static fn(array $u): string => $u['clean_name'], $unmatchedForAi)));
                $aiRes = AiHelper::reconcileSiagaKhususNames($inputs, $rosterNames);
                $aiUsed = !empty($aiRes['ai_used']);
                $providerLabel = (string)($aiRes['provider_label'] ?? '');
                $model = (string)($aiRes['model'] ?? '');
                $notice = (string)($aiRes['notice'] ?? '');

                $aiMap = [];
                foreach ((array)($aiRes['matches'] ?? []) as $am) {
                    if (!empty($am['canonical']) && in_array($am['confidence'] ?? 'low', ['high', 'medium'], true)) {
                        $aiMap[mb_strtolower((string)$am['input'])] = (string)$am['canonical'];
                    }
                }

                foreach ($unmatchedForAi as $u) {
                    $canonName = $aiMap[mb_strtolower($u['clean_name'])] ?? null;
                    if ($canonName !== null && isset($rosterByLower[mb_strtolower($canonName)])) {
                        if (self::hasInitialOnlyExtra(self::normalizeNameProfile($u['clean_name']), self::normalizeNameProfile($canonName))) {
                            $canonName = null;
                        }
                    }
                    if ($canonName !== null && isset($rosterByLower[mb_strtolower($canonName)])) {
                        $rc = $rosterByLower[mb_strtolower($canonName)];
                        $rk = (int)$rc['id_regu'] . '|' . mb_strtolower(self::cleanDisplayName((string)$rc['nama']));
                        $keepNullRegu = ($u['id_regu'] === null && $hasReportPersReconcile && (int)$rc['grup_hadir_no'] !== 0 && !isset($reportedRosterKeys[$rk]));
                        $matchedCount++;
                        $changes[] = "Cocokkan (AI): \"{$u['orig_name']}\" → \"{$rc['nama']}\"";
                        $addOrMerge([
                            'nama' => (string)$rc['nama'],
                            'grup_hadir_no' => (int)$rc['grup_hadir_no'],
                            'id_regu' => $keepNullRegu ? null : (int)$rc['id_regu'],
                            'roster_key' => $rk,
                            'status' => $u['status'],
                            'keterangan' => $u['keterangan'],
                            'is_included' => $u['is_included'],
                        ], $u['orig_name'], $u['id_kehadiran']);
                    } else {
                        $addOrMerge([
                            'nama' => $u['clean_name'],
                            'grup_hadir_no' => $u['grup_hadir_no'],
                            'id_regu' => $u['id_regu'],
                            'roster_key' => '',
                            'status' => $u['status'],
                            'keterangan' => $u['keterangan'],
                            'is_included' => $u['is_included'],
                        ], $u['orig_name'], $u['id_kehadiran']);
                    }
                }
            } elseif (empty($roster) && count($canonicalItems) >= 2) {
                // Jika jadwal belum dimuat, kirim daftar nama unik hari itu ke AI agar typo ekstrem bisa digabung ke ejaan terbaik
                $allNames = array_values(array_unique(array_map(static fn(array $c): string => (string)$c['nama'], $canonicalItems)));
                $aiRes = AiHelper::reconcileSiagaKhususNames($allNames, $allNames);
                $aiUsed = !empty($aiRes['ai_used']);
                $providerLabel = (string)($aiRes['provider_label'] ?? '');
                $model = (string)($aiRes['model'] ?? '');
                $notice = (string)($aiRes['notice'] ?? '');
                $aiMap = [];
                foreach ((array)($aiRes['matches'] ?? []) as $am) {
                    if (!empty($am['canonical']) && in_array($am['confidence'] ?? 'low', ['high', 'medium'], true)) {
                        $inLow = mb_strtolower((string)$am['input']);
                        $canLow = mb_strtolower((string)$am['canonical']);
                        if ($inLow !== $canLow && !self::hasInitialOnlyExtra(self::normalizeNameProfile((string)$am['input']), self::normalizeNameProfile((string)$am['canonical']))) {
                            $aiMap[$inLow] = (string)$am['canonical'];
                        }
                    }
                }
                if (!empty($aiMap)) {
                    $rebuilt = [];
                    foreach ($canonicalItems as $it) {
                        $low = mb_strtolower($it['nama']);
                        if (isset($aiMap[$low])) {
                            $target = $aiMap[$low];
                            $matchedCount++;
                            $changes[] = "Gabung AI (tanpa jadwal): \"{$it['nama']}\" → \"{$target}\"";
                            $it['nama'] = $target;
                        }
                        $foundIdx = null;
                        foreach ($rebuilt as $ri => $rv) {
                            if (mb_strtolower($rv['nama']) === mb_strtolower($it['nama'])) {
                                $foundIdx = $ri;
                                break;
                            }
                        }
                        if ($foundIdx !== null) {
                            $mergedCount++;
                            if ($rebuilt[$foundIdx]['status'] === 'HADIR' && $it['status'] !== 'HADIR') {
                                $rebuilt[$foundIdx]['status'] = $it['status'];
                                $rebuilt[$foundIdx]['keterangan'] = $it['keterangan'];
                            }
                        } else {
                            $rebuilt[] = $it;
                        }
                    }
                    $canonicalItems = $rebuilt;
                    foreach ($rows as $row) {
                        $idsToDelete[(int)$row['id_kehadiran']] = true;
                    }
                }
            }
        } elseif (!empty($unmatchedForAi)) {
            $notice = 'API Key AI belum dikonfigurasi; hanya pencocokan & deduplikasi lokal yang dijalankan.';
            foreach ($unmatchedForAi as $u) {
                $addOrMerge([
                    'nama' => $u['clean_name'],
                    'grup_hadir_no' => $u['grup_hadir_no'],
                    'id_regu' => $u['id_regu'],
                    'status' => $u['status'],
                    'keterangan' => $u['keterangan'],
                    'is_included' => $u['is_included'],
                ], $u['orig_name'], $u['id_kehadiran']);
            }
        }

        // Perbarui juga personil_nama di SiagaKhususLaporan pada tanggal yang sama (mempertahankan suffix peran/status)
        $laporanUpdatedCount = 0;
        $aiLapCache = [];
        if (!empty($roster) && !empty($lapRows)) {
            $rosterByLower = [];
            foreach ($roster as $rc) {
                $rk = mb_strtolower((string)$rc['nama']);
                if (!isset($rosterByLower[$rk]) || !empty($rc['is_scheduled_today'])) {
                    $rosterByLower[$rk] = $rc;
                }
            }
            $updLap = $db->prepare('UPDATE SiagaKhususLaporan SET personil_nama_json = ? WHERE id_laporan = ?');
            foreach ($lapRows as $lr) {
                $rawList = (array)($lr['personil_nama'] ?? []);
                if (empty($rawList)) continue;
                $pid = (int)($lr['id_posko'] ?? 0);
                $gNoLap = $poskoGrupMap[$pid] ?? 1;
                $rawShiftHint = trim((string)($lr['shift_label'] ?? ''));
                $reguHint = trim((string)($lr['personil_regu'] ?: (!SiagaKhususModel::isGenericShiftLabel($rawShiftHint) ? $rawShiftHint : '')));
                $newList = [];
                $lapChanged = false;
                $lapUnmatched = [];

                foreach ($rawList as $idxRaw => $rawNm) {
                    $parsed = self::extractInlineAttendanceStatus((string)$rawNm);
                    $nm = $parsed['nama'];
                    if ($nm === '') continue;
                    $roleParen = '';
                    $nmMatch = $nm;
                    if (preg_match('/^(.*?)\s*(\([^)]+\))\s*$/u', $nm, $rpm) && trim($rpm[1]) !== '') {
                        $nmMatch = trim($rpm[1]);
                        $roleParen = trim($rpm[2]);
                    }
                    $statusSuffix = ($parsed['status'] !== null && $parsed['keterangan'] !== '') ? (' (' . $parsed['keterangan'] . ')') : '';
                    $m = self::matchCanonicalPerson($nmMatch, $roster, $gNoLap, $reguHint);
                    if ($m !== null) {
                        $canon = self::cleanDisplayName((string)$m['candidate']['nama']);
                        $rebuilt = $canon . ($roleParen !== '' && !str_contains(mb_strtolower($canon), mb_strtolower($roleParen)) ? ' ' . $roleParen : '') . $statusSuffix;
                        if (trim((string)$rawNm) !== $rebuilt) {
                            $lapChanged = true;
                            $matchedCount++;
                            $changes[] = "Laporan Regu: \"{$rawNm}\" → \"{$rebuilt}\"";
                        }
                        $newList[$idxRaw] = $rebuilt;
                    } else {
                        $newList[$idxRaw] = trim((string)$rawNm);
                        $lapUnmatched[] = ['idx' => $idxRaw, 'raw' => trim((string)$rawNm), 'nm' => $nmMatch, 'role' => $roleParen, 'status_suffix' => $statusSuffix];
                    }
                }

                if (!empty($lapUnmatched) && class_exists('AiHelper') && AiHelper::isConfigured()) {
                    $needAi = array_values(array_unique(array_map(static fn(array $u): string => $u['nm'], $lapUnmatched)));
                    $rosterNames = array_values(array_unique(array_map(static fn(array $c): string => (string)$c['nama'], $roster)));
                    $aiLapRes = AiHelper::reconcileSiagaKhususNames($needAi, $rosterNames);
                    if (!empty($aiLapRes['ai_used'])) {
                        $aiUsed = true;
                        $providerLabel = $providerLabel !== '' ? $providerLabel : (string)($aiLapRes['provider_label'] ?? '');
                        $model = $model !== '' ? $model : (string)($aiLapRes['model'] ?? '');
                        foreach ((array)($aiLapRes['matches'] ?? []) as $am) {
                            if (!empty($am['canonical']) && in_array($am['confidence'] ?? 'low', ['high', 'medium'], true)) {
                                $aiLapCache[mb_strtolower((string)$am['input'])] = (string)$am['canonical'];
                            }
                        }
                        foreach ($lapUnmatched as $u) {
                            $canonName = $aiLapCache[mb_strtolower($u['nm'])] ?? null;
                            if ($canonName !== null && isset($rosterByLower[mb_strtolower($canonName)])) {
                                $canon = self::cleanDisplayName((string)$rosterByLower[mb_strtolower($canonName)]['nama']);
                                $rebuilt = $canon . ($u['role'] !== '' && !str_contains(mb_strtolower($canon), mb_strtolower($u['role'])) ? ' ' . $u['role'] : '') . $u['status_suffix'];
                                if ($u['raw'] !== $rebuilt) {
                                    $newList[$u['idx']] = $rebuilt;
                                    $lapChanged = true;
                                    $matchedCount++;
                                    $changes[] = "Laporan Regu (AI): \"{$u['raw']}\" → \"{$rebuilt}\"";
                                }
                            }
                        }
                    }
                }

                if ($lapChanged) {
                    ksort($newList);
                    $updLap->execute([json_encode(array_values($newList), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$lr['id_laporan']]);
                    $laporanUpdatedCount++;
                }
            }
        }

        // Persist hasil bersih ke SiagaKhususKehadiran
        if (!empty($idsToDelete) || $matchedCount > 0 || $mergedCount > 0) {
            $db->beginTransaction();
            try {
                if (!empty($idsToDelete)) {
                    $delStmt = $db->prepare('DELETE FROM SiagaKhususKehadiran WHERE id_kehadiran = ?');
                    foreach (array_keys($idsToDelete) as $delId) {
                        $delStmt->execute([(int)$delId]);
                    }
                }
                $upStmt = $db->prepare('INSERT INTO SiagaKhususKehadiran
                    (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                      id_regu = VALUES(id_regu),
                      status = VALUES(status),
                      keterangan = VALUES(keterangan),
                      is_included = VALUES(is_included)');
                foreach ($canonicalItems as $ci) {
                    $upStmt->execute([
                        $idPeriode,
                        $tanggal,
                        $ci['id_regu'],
                        $ci['grup_hadir_no'],
                        $ci['nama'],
                        $ci['status'],
                        $ci['keterangan'],
                        $ci['is_included'],
                    ]);
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        }

        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $wa = self::formatWaKehadiran($periode, $tanggal, $daily);

        return [
            'kehadiran' => $daily,
            'wa_kehadiran' => $wa,
            'ai_used' => $aiUsed,
            'provider_label' => $providerLabel !== '' ? $providerLabel : 'Matcher Lokal',
            'model' => $model,
            'has_schedule' => !empty($roster),
            'matched_count' => $matchedCount,
            'merged_count' => $mergedCount,
            'laporan_updated_count' => $laporanUpdatedCount,
            'removed_duplicates' => count($idsToDelete),
            'changes' => array_slice($changes, 0, 50),
            'notice' => $notice,
        ];
    }

    /**
     * Format teks WhatsApp Rekap Kehadiran Personil terkategorisasi:
     * I. KANTOR SAR | II. POS SAR | III. UNIT SIAGA SAR
     */
    public static function formatWaKehadiran(array $periode, string $tanggal, array $dailyAttendance): string {
        $labelHari = SiagaKhususComposerService::hitungLabelHari($tanggal, $periode['tanggal_puncak'] ?? null, (string)$periode['tanggal_mulai']);
        $tglIndo = SiagaKhususComposerService::formatTanggalIndo($tanggal);
        $namaPeriode = mb_strtoupper((string)($periode['nama_periode'] ?? 'SIAGA SAR KHUSUS'));

        $lines = [
            "*Izin pimpinan, Rekap kehadiran personil {$namaPeriode} :*",
            '',
            "Hari/ tanggal : {$tglIndo} ({$labelHari})",
        ];

        $formatStatus = static function (array $it): string {
            $nama = self::stripAcademicTitles((string)$it['nama'], true);
            $st = strtoupper((string)($it['status'] ?? 'HADIR'));
            $ket = trim((string)($it['keterangan'] ?? ''));
            if ($st === 'HADIR') {
                return $nama . '✅';
            }
            if ($st === 'BELUM_TERCATAT') {
                return $nama . '❌';
            }
            $lbl = $ket !== '' ? $ket : match ($st) {
                'SAKIT' => 'sakit',
                'CUTI' => 'Cuti',
                'IZIN' => 'Izin',
                'DINAS_LUAR' => 'Dinas Luar',
                default => 'Tidak Hadir',
            };
            return $nama . '❌ (' . $lbl . ')';
        };

        $groupsByNo = [];
        $pengawasGroup = null;
        $waSeenCanon = [];
        $waSeenStrippedByGroup = [];

        foreach (($dailyAttendance['groups'] ?? []) as $g) {
            $gNo = (int)($g['grup_hadir_no'] ?? 0);
            if ($gNo === 0) {
                $pengawasGroup = $g;
                foreach ((array)($g['items'] ?? []) as $px) {
                    $pClean = self::cleanDisplayName((string)($px['nama'] ?? ''));
                    if ($pClean === '') {
                        continue;
                    }
                    $pStrip = mb_strtolower(self::stripAcademicTitles($pClean, false));
                    if ($pStrip !== '') {
                        $waSeenStrippedByGroup[0][$pStrip] = true;
                    }
                }
                continue;
            }
            $included = [];
            foreach ((array)($g['items'] ?? []) as $x) {
                if (empty($x['is_included'] ?? true)) {
                    continue;
                }
                // Guard akhir anti-duplikat di teks WA (tetap izinkan dua orang berbeda dari regu terjadwal berbeda seperti Firman S.I.P vs Firman S.Sos)
                $rawClean = self::cleanDisplayName((string)($x['nama'] ?? ''));
                if ($rawClean === '') {
                    continue;
                }
                $waKey = !empty($x['id_regu'])
                    ? (mb_strtolower($rawClean) . '|' . (int)$x['id_regu'])
                    : ($gNo . '|' . mb_strtolower(self::stripAcademicTitles($rawClean, false)));
                if (isset($waSeenCanon[$waKey])) {
                    continue;
                }
                $waSeenCanon[$waKey] = true;
                $strippedLow = mb_strtolower(self::stripAcademicTitles($rawClean, false));
                if ($strippedLow !== '') {
                    $waSeenStrippedByGroup[$gNo][$strippedLow] = true;
                }
                $included[] = $x;
            }
            if (empty($included)) {
                continue;
            }
            $g['items'] = $included;
            $groupsByNo[$gNo] = $g;
        }

        // Suntikkan personil terjadwal yang belum tercatat di laporan harian dengan status BELUM_TERCATAT (tampil ❌ di WA)
        foreach ((array)($dailyAttendance['schedule_reference']['groups'] ?? []) as $refG) {
            $refGNo = (int)($refG['grup_hadir_no'] ?? 0);
            foreach ((array)($refG['items'] ?? []) as $refIt) {
                if (strtoupper((string)($refIt['check_status'] ?? '')) !== 'BELUM_TERCATAT') {
                    continue;
                }
                $rawRefClean = self::cleanDisplayName((string)($refIt['nama'] ?? ''));
                if ($rawRefClean === '') {
                    continue;
                }
                $refStripLow = mb_strtolower(self::stripAcademicTitles($rawRefClean, false));
                $refIdRegu = isset($refIt['id_regu']) && (int)$refIt['id_regu'] > 0 ? (int)$refIt['id_regu'] : null;

                $synthItem = [
                    'nama' => (string)$refIt['nama'],
                    'peran' => (string)($refIt['peran'] ?? ''),
                    'id_regu' => $refIdRegu,
                    'nama_regu' => (string)($refIt['nama_regu'] ?? ''),
                    'sub_satuan' => (string)($refIt['sub_satuan'] ?? ''),
                    'kode_tugas' => (string)($refIt['kode_tugas'] ?? 'SK'),
                    'lokasi_tugas' => (string)($refIt['lokasi_tugas'] ?? ''),
                    'grup_hadir_no' => $refGNo,
                    'status' => 'BELUM_TERCATAT',
                    'keterangan' => '',
                    'is_included' => true,
                ];

                if ($refGNo === 0) {
                    if ($refStripLow !== '' && isset($waSeenStrippedByGroup[0][$refStripLow])) {
                        continue;
                    }
                    if ($pengawasGroup === null) {
                        $pengawasGroup = [
                            'grup_hadir_no' => 0,
                            'grup_hadir_nama' => (string)($refG['grup_hadir_nama'] ?? 'Pengawas, Humas dan Pilot Drone'),
                            'kategori' => (string)($refG['kategori'] ?? 'KANTOR'),
                            'items' => [],
                        ];
                    }
                    $pengawasGroup['items'][] = $synthItem;
                    if ($refStripLow !== '') {
                        $waSeenStrippedByGroup[0][$refStripLow] = true;
                    }
                    continue;
                }

                $waRefKey = $refIdRegu !== null
                    ? (mb_strtolower($rawRefClean) . '|' . $refIdRegu)
                    : ($refGNo . '|' . $refStripLow);
                if (isset($waSeenCanon[$waRefKey])) {
                    continue;
                }
                // Hindari duplikat bila orang sama sudah masuk dari input manual tanpa id_regu di grup sama
                $manualFallbackKey = $refGNo . '|' . $refStripLow;
                if ($refStripLow !== '' && isset($waSeenCanon[$manualFallbackKey])) {
                    continue;
                }
                $waSeenCanon[$waRefKey] = true;
                if ($refStripLow !== '') {
                    $waSeenStrippedByGroup[$refGNo][$refStripLow] = true;
                }

                if (!isset($groupsByNo[$refGNo])) {
                    $refNamaG = (string)($refG['grup_hadir_nama'] ?? ('Unit #' . $refGNo));
                    $groupsByNo[$refGNo] = [
                        'grup_hadir_no' => $refGNo,
                        'grup_hadir_nama' => $refNamaG,
                        'kategori' => strtoupper((string)($refG['kategori'] ?? self::classifyCategory($refGNo, $refNamaG))),
                        'items' => [],
                    ];
                }
                $groupsByNo[$refGNo]['items'][] = $synthItem;
            }
        }

        ksort($groupsByNo);
        $kantorGroups = [];
        $posGroups = [];
        $unitGroups = [];
        foreach ($groupsByNo as $g) {
            $gNo = (int)($g['grup_hadir_no'] ?? 0);
            $cat = strtoupper((string)($g['kategori'] ?? self::classifyCategory($gNo, (string)($g['grup_hadir_nama'] ?? ''))));
            if ($cat === 'KANTOR') {
                $kantorGroups[] = $g;
            } elseif ($cat === 'UNIT') {
                $unitGroups[] = $g;
            } else {
                $posGroups[] = $g;
            }
        }

        // I. KANTOR SAR
        $lines[] = '';
        $lines[] = '*I. KANTOR SAR*';
        $lines[] = '*Pengawas :*';
        $pengawasItems = [];
        $humasDroneItems = [];
        foreach ((array)($pengawasGroup['items'] ?? []) as $it) {
            $roleHay = strtolower(trim((string)($it['peran'] ?? '') . ' ' . (string)($it['nama_regu'] ?? '')));
            if (preg_match('/\b(humas|drone)\b/i', $roleHay)) {
                $humasDroneItems[] = $it;
            } else {
                $pengawasItems[] = $it;
            }
        }
        $includedPengawas = array_values(array_filter($pengawasItems, static fn(array $it): bool => !empty($it['is_included'])));
        $hasKakansarEntry = false;
        $hasKasiOpsEntry = false;
        foreach ($includedPengawas as $it) {
            $lowNm = strtolower((string)($it['nama'] ?? ''));
            $lowRole = strtolower((string)($it['peran'] ?? ''));
            if (str_contains($lowRole, 'kepala kantor') || (str_contains($lowNm, 'amiruddin') && (str_contains($lowNm, 'a.s') || preg_match('/\bas\b/i', $lowNm)))) {
                $hasKakansarEntry = true;
            }
            if (str_contains($lowNm, 'syaiful wijanarta') || str_contains($lowRole, 'kasi operasi')) {
                $hasKasiOpsEntry = true;
            }
        }
        $pIdx = 1;
        if (!$hasKakansarEntry) {
            $lines[] = $pIdx++ . '. Kepala Kantor Pencarian dan Pertolongan Kelas A Kendari';
        }
        if (!$hasKasiOpsEntry) {
            $lines[] = $pIdx++ . '. Kasi Operasi dan Siaga KPP Kendari';
        }
        foreach ($includedPengawas as $it) {
            $peranLbl = trim((string)($it['peran'] ?? ''));
            $lines[] = $pIdx++ . '. ' . $formatStatus($it) . ($peranLbl !== '' ? ' (' . $peranLbl . ')' : '');
        }
        $includedHumasDrone = array_values(array_filter($humasDroneItems, static fn(array $it): bool => !empty($it['is_included'])));
        if (!empty($includedHumasDrone)) {
            $lines[] = '';
            $lines[] = '*Humas & Pilot Drone :*';
            foreach ($includedHumasDrone as $hi => $it) {
                $peranLbl = trim((string)($it['peran'] ?? ''));
                $lines[] = ($hi + 1) . '. ' . $formatStatus($it) . ($peranLbl !== '' ? ' (' . $peranLbl . ')' : '');
            }
        }

        foreach ($kantorGroups as $idxK => $g) {
            $num = $idxK + 1;
            $gNo = (int)$g['grup_hadir_no'];
            $gNama = (string)$g['grup_hadir_nama'];
            if ($gNo === 1) {
                $lines[] = '';
                $lines[] = "*{$num}. {$gNama}*";
                $byRegu = [];
                $reguMeta = [];
                foreach ($g['items'] as $it) {
                    $rName = trim((string)($it['nama_regu'] ?: 'TEAM'));
                    $kode = trim((string)($it['kode_tugas'] ?: ''));
                    $lok = trim((string)($it['lokasi_tugas'] ?: ''));
                    $cleanTeam = trim((string)preg_replace('/^(?:personil\s+)?(?:team|tim|regu|shift)\s+/iu', '', $rName));
                    if ($cleanTeam === '') {
                        $cleanTeam = $rName !== '' ? $rName : 'Siaga';
                    }
                    $teamLow = strtolower($cleanTeam);
                    $isGenericTeam = in_array($teamLow, ['siaga', 'tambahan', 'team', 'tim'], true);
                    $teamKey = $isGenericTeam ? ($teamLow . '|' . strtolower($lok)) : $teamLow;
                    $isActual = strtoupper((string)($it['status'] ?? '')) !== 'BELUM_TERCATAT';
                    if (!isset($reguMeta[$teamKey])) {
                        $reguMeta[$teamKey] = [
                            'clean_team' => $cleanTeam,
                            'kode' => $kode,
                            'lok' => $lok,
                            'from_actual' => $isActual,
                        ];
                    } elseif ($isActual && !$reguMeta[$teamKey]['from_actual']) {
                        $reguMeta[$teamKey] = [
                            'clean_team' => $cleanTeam,
                            'kode' => $kode,
                            'lok' => $lok,
                            'from_actual' => true,
                        ];
                    }
                    $byRegu[$teamKey][] = $it;
                }
                foreach ($byRegu as $teamKey => $items) {
                    $meta = $reguMeta[$teamKey];
                    $cleanTeam = $meta['clean_team'];
                    $kode = $meta['kode'];
                    $lok = $meta['lok'];
                    $tag = '';
                    if ($kode !== '' && $kode !== 'SK') {
                        $tag = " ({$kode} - {$lok})";
                    } elseif ($lok !== '') {
                        $tag = " ({$lok})";
                    }
                    $lines[] = '';
                    $lines[] = '*Personil Team ' . ucwords(strtolower($cleanTeam)) . "{$tag} :*";
                    foreach ($items as $i => $it) {
                        $lines[] = ($i + 1) . '. ' . $formatStatus($it);
                    }
                }
            } else {
                $reguNames = [];
                foreach ($g['items'] as $it) {
                    $parts = preg_split('/[,;&\/]+/u', (string)($it['nama_regu'] ?? '')) ?: [];
                    foreach ($parts as $part) {
                        $rn = strtoupper(trim((string)preg_replace('/^(?:REGU|TIM|TEAM)\s+/iu', '', trim($part))));
                        if ($rn !== '' && $rn !== 'TAMBAHAN' && !preg_match('/^SHIFT\s*\d+$/i', $rn) && !in_array($rn, $reguNames, true)) {
                            $reguNames[] = $rn;
                        }
                    }
                }
                $headerSuffix = !empty($reguNames) ? (' (' . implode(', ', $reguNames) . ') :') : '';
                $lines[] = '';
                $lines[] = "*{$num}. {$gNama}{$headerSuffix}*";
                foreach ($g['items'] as $i => $it) {
                    $lines[] = ($i + 1) . '. ' . $formatStatus($it);
                }
            }
        }

        // II. POS SAR
        if (!empty($posGroups)) {
            $lines[] = '';
            $lines[] = '*II. POS SAR*';
            foreach ($posGroups as $idxP => $g) {
                $num = $idxP + 1;
                $lines[] = '';
                $lines[] = "*{$num}. " . (string)$g['grup_hadir_nama'] . '*';
                foreach ($g['items'] as $i => $it) {
                    $lines[] = ($i + 1) . '. ' . $formatStatus($it);
                }
            }
        }

        // III. UNIT SIAGA SAR
        if (!empty($unitGroups)) {
            $lines[] = '';
            $lines[] = '*III. UNIT SIAGA SAR*';
            foreach ($unitGroups as $idxU => $g) {
                $num = $idxU + 1;
                $lines[] = '';
                $lines[] = "*{$num}. " . (string)$g['grup_hadir_nama'] . '*';
                foreach ($g['items'] as $i => $it) {
                    $lines[] = ($i + 1) . '. ' . $formatStatus($it);
                }
            }
        }

        $lines[] = '';
        $lines[] = 'Demikian Sebagai Laporan, Terima Kasih. 🙏🏻';
        return implode("\n", $lines);
    }

    /**
     * Menyimpan hasil impor jadwal AI ke database.
     */
    public static function applyImportedSchedule(int $idPeriode, array $parsedSchedule, bool $replaceExisting = false): array {
        $db = getDB();
        $regusIn = is_array($parsedSchedule['regus'] ?? null) ? $parsedSchedule['regus'] : [];
        if (empty($regusIn)) {
            throw new InvalidArgumentException('Hasil impor tidak mengandung daftar regu yang valid.');
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $reguSaved = 0;
        $jadwalSaved = 0;

        $db->beginTransaction();
        try {
            if ($replaceExisting) {
                $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ?')->execute([$idPeriode]);
                $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_periode = ?')->execute([$idPeriode]);
            }

            $insJadwal = $db->prepare('INSERT INTO SiagaKhususJadwal (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');

            foreach ($regusIn as $r) {
                if (!is_array($r)) continue;
                $grupNama = trim((string)($r['grup_hadir_nama'] ?? 'Kantor SAR Kendari'));
                $namaRegu = trim((string)($r['nama_regu'] ?? ''));
                if ($namaRegu === '') continue;
                $grupNo = max(0, (int)($r['grup_hadir_no'] ?? 1));
                $sub = trim((string)($r['sub_satuan'] ?? $grupNama));
                $idPosko = self::matchPoskoId($poskos, [strtolower($sub), strtolower($grupNama)]);

                $idRegu = self::saveRegu([
                    'id_periode' => $idPeriode,
                    'id_posko' => $idPosko,
                    'grup_hadir_no' => $grupNo,
                    'grup_hadir_nama' => $grupNama,
                    'sub_satuan' => $sub,
                    'nama_regu' => $namaRegu,
                    'anggota' => is_array($r['anggota'] ?? null) ? $r['anggota'] : [],
                ]);
                $reguSaved++;

                $rawJadwal = $r['jadwal'] ?? [];
                if (is_array($rawJadwal)) {
                    if (array_is_list($rawJadwal)) {
                        foreach ($rawJadwal as $jw) {
                            if (!is_array($jw)) continue;
                            $tgl = trim((string)($jw['tanggal'] ?? ''));
                            $kode = strtoupper(trim((string)($jw['kode_tugas'] ?? 'SK')));
                            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) continue;
                            $insJadwal->execute([$idPeriode, $idRegu, $tgl, $kode ?: 'SK', self::resolveLokasiKode($kode ?: 'SK')]);
                            $jadwalSaved++;
                        }
                    } else {
                        foreach ($rawJadwal as $tglKey => $kodeVal) {
                            $tgl = trim((string)$tglKey);
                            $kode = strtoupper(trim((string)$kodeVal));
                            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) || in_array($kode, ['', '-', 'OFF', 'LIBUR', 'L'], true)) continue;
                            $insJadwal->execute([$idPeriode, $idRegu, $tgl, $kode, self::resolveLokasiKode($kode)]);
                            $jadwalSaved++;
                        }
                    }
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['regu_saved' => $reguSaved, 'jadwal_saved' => $jadwalSaved];
    }
}
