<?php
/**
 * QR-SAR - Smart Parser Teks WhatsApp Siaga SAR Khusus
 * Memecah teks WA laporan lapangan (Pos SAR, USS, KN, Kantor) menjadi struktur form
 * siap simpan tanpa perlu ketik ulang.
 */

declare(strict_types=1);

class SiagaKhususWaParserService {
    private const BULAN_MAP = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8,
        'september' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12,
    ];

    /**
     * Normalisasi karakter tak terlihat WhatsApp (U+2060, ZWSP, dll.) & spasi Unicode (U+2007, NBSP).
     */
    public static function sanitizeRawText(string $rawText): string {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);
        // Hapus zero-width, directional markers, word joiner (U+2060..U+206F), BOM, variation selectors
        $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FE0E}\x{FE0F}\x{FEFF}]/u', '', $text) ?? $text;
        // Normalisasi seluruh spasi horizontal Unicode (NBSP, figure space U+2007, thin/narrow/ideographic space) ke ASCII space
        $text = preg_replace('/[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', ' ', $text) ?? $text;
        return $text;
    }

    /**
     * Hapus bullet/awalan daftar secara aman UTF-8 (tanpa byte-level ltrim).
     */
    private static function stripLeadingBullet(string $s): string {
        return trim((string)(preg_replace('/^[\s•▪▫◦●○‣⁃\-\*–—>]+/u', '', $s) ?? $s));
    }

    /**
     * Hapus penomoran atau bullet daftar di awal baris secara aman UTF-8.
     */
    private static function stripListPrefix(string $s): string {
        // Wajib ada spasi setelah titik pada nomor daftar agar jam seperti "08.00" tidak ikut terpotong
        return trim((string)(preg_replace('/^(?:[\s•▪▫◦●○‣⁃\-\*–—>]+|\d+\)\s*|\d+\.\s+)/u', '', $s) ?? $s));
    }

    public static function parse(string $rawText, array $poskos = []): array {
        $text = self::sanitizeRawText($rawText);
        $cleanLines = [];
        foreach (explode("\n", $text) as $line) {
            $cleaned = preg_replace('/[ \t]+/u', ' ', trim($line)) ?? trim($line);
            $cleanLines[] = $cleaned;
        }

        $result = [
            'matched_posko_id' => self::detectPoskoId($text, $poskos),
            'tanggal' => self::detectTanggal($text),
            'tempat' => '',
            'waktu_mulai' => '08.00',
            'waktu_selesai' => '16.00',
            'timeline' => [],
            'potensi' => [],
            'personil_regu' => '',
            'personil_nama' => [],
            'personil_kehadiran' => [],
            'update_mode' => 'pelabuhan',
            'update' => ['kapal' => [], 'catatan' => ''],
            'alut' => [],
            'cuaca' => 'Cerah',
            'hasil_kegiatan' => '',
            'kondisi_kesehatan' => 'Personil PAM dalam keadaan baik dan sehat.',
        ];

        $hasExplicitWaktu = false;
        $section = 'header';
        $buckets = [
            'kegiatan' => [],
            'potensi' => [],
            'personil' => [],
            'update' => [],
            'alut' => [],
            'hasil' => [],
            'kesehatan' => [],
        ];

        foreach ($cleanLines as $rawLine) {
            if ($rawLine === '' || preg_match('/^[\-=_─━═~*·•\s]{3,}$/u', $rawLine)) {
                continue;
            }
            $plain = trim(str_replace('*', '', $rawLine));
            $plainNoIcon = trim((string)(preg_replace('/^[^\p{L}\p{N}#(]+/u', '', $plain) ?? $plain));

            // Ekstraksi langsung metadata satu baris
            if (preg_match('/^#?\s*(?:Tempat(?:\s*\/\s*Lokasi)?|Lokasi)\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $valTempat = self::stripLeadingBullet($m[1]);
                $result['tempat'] = trim($valTempat, " \t.");
                continue;
            }
            if (preg_match('/^(?:A\.\s*)?POSKO\s*:\s*(.+)$/iu', $plainNoIcon, $m) && $section === 'header') {
                $result['tempat'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^#?\s*Waktu\s*:\s*(\d{1,2})\s*[:\.]\s*(\d{2})\s*(?:[-\x{2013}\x{2014}]|s\.?d\.?)\s*(\d{1,2})\s*[:\.]\s*(\d{2})/iu', $plainNoIcon, $m)) {
                $result['waktu_mulai'] = sprintf('%02d.%02d', (int)$m[1], (int)$m[2]);
                $result['waktu_selesai'] = sprintf('%02d.%02d', (int)$m[3], (int)$m[4]);
                $hasExplicitWaktu = true;
                continue;
            }
            if (preg_match('/^Cuaca\s*:\s*(.*)$/iu', $plainNoIcon, $m)) {
                $valCuaca = trim($m[1]);
                if ($valCuaca !== '') {
                    $result['cuaca'] = $valCuaca;
                    $section = 'header';
                } else {
                    $section = 'cuaca';
                }
                continue;
            }
            if ($section === 'cuaca') {
                $cuacaLine = self::stripLeadingBullet($plainNoIcon);
                if ($cuacaLine !== '' && !preg_match('/^(?:HASIL|Kondisi|TTD|Demikian|ALUT|PALSAR|UPDATE|POTENSI|UNSUR|KEGIATAN|GIAT)/iu', $cuacaLine)) {
                    $result['cuaca'] = $cuacaLine;
                    $section = 'header';
                    continue;
                }
            }
            if (preg_match('/^#?\s*(?:Hari\s*\/?\s*(?:Tanggal|Tgl)|Tanggal|Tgl)\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $d = self::detectTanggal($m[1]);
                if ($d !== null) {
                    $result['tanggal'] = $d;
                }
                continue;
            }

            // Deteksi pergantian section (toleran variasi & typo lapangan)
            if (preg_match('/^(?:URAIAN\s+)?(?:KEGIATAN|GIAT)\b\s*:?$/iu', $plainNoIcon)) {
                $section = 'kegiatan';
                continue;
            }
            if (preg_match('/^(?:POTENSI|UNSUR)\s*(?:YANG\s*)?TERLIBAT\b\s*:?$/iu', $plainNoIcon) || preg_match('/^POTENSI\s+SAR\b\s*:?$/iu', $plainNoIcon)) {
                $section = 'potensi';
                continue;
            }
            if (preg_match('/^Penanggung\s+Jawab\b/iu', $plainNoIcon)
                || preg_match('/^Pelaksana\s+Giat\b/iu', $plainNoIcon)
                || preg_match('/^(?:Daftar\s+)?(?:Personil|Petugas)(?:\s+Siaga)?\s*:?$/iu', $plainNoIcon)) {
                $section = 'personil';
                continue;
            }
            if (preg_match('/^(?:\d+\.\s*)?(?:Regu\s*\/\s*Tim|Regu|Shift)\s*:\s*(.*)$/iu', $plainNoIcon, $m)) {
                $section = 'personil';
                $reguInline = trim($m[1], " \t:*-");
                if ($reguInline !== '') {
                    $result['personil_regu'] = $reguInline;
                } else {
                    $buckets['personil'][] = '__EXPECT_REGU__';
                }
                continue;
            }
            if (preg_match('/^UPDATE\b[^:\n]*:\s*(.*)$/iu', $plainNoIcon, $m)) {
                $section = 'update';
                if (trim($m[1]) !== '' && trim($m[1]) !== '-') {
                    $buckets['update'][] = trim($m[1]);
                }
                continue;
            }
            if (preg_match('/^(?:ALUT\s*(?:DAN|&|\/)\s*PALSAR|PALSAR\s*(?:DAN|&|\/)\s*ALUT)\b/iu', $plainNoIcon) || preg_match('/^ALUT\s*:$/iu', $plainNoIcon)) {
                $section = 'alut';
                continue;
            }
            if (preg_match('/^HASIL\s+(?:KEGIATAN|MONITORING|GIAT)\b/iu', $plainNoIcon)) {
                $section = 'hasil';
                continue;
            }
            if (preg_match('/^(?:Kondisi\s+Kesehatan|Kesehatan\s+Personil)\b/iu', $plainNoIcon)) {
                $section = 'kesehatan';
                continue;
            }
            if (preg_match('/^(?:TTD|Demikian|Ka\.?\s*KPP|Kakansar|Alamat\s+Kantor|Emergency\s+Call|AVIGNAM)/iu', $plainNoIcon)) {
                $section = 'footer';
                continue;
            }

            if (isset($buckets[$section])) {
                $buckets[$section][] = $rawLine;
            }
        }

        // Parse Timeline Kegiatan
        foreach ($buckets['kegiatan'] as $ln) {
            $cleaned = self::stripListPrefix(str_replace('*', '', $ln));
            if (preg_match('/^(\d{1,2})\s*[:\.]\s*(\d{2})(?:\s*(?:[-\x{2013}\x{2014}]|s\.?d\.?)\s*\d{1,2}\s*[:\.]\s*\d{2})?(?:\s*(?:wita|wib|wit))?\s*[:\.\-\x{2013}\x{2014}]?\s*(.+)$/iu', $cleaned, $m)) {
                $jam = sprintf('%02d.%02d', (int)$m[1], (int)$m[2]);
                $uraian = trim($m[3]);
                if ($uraian !== '') {
                    $result['timeline'][] = ['jam' => $jam, 'uraian' => $uraian];
                }
            }
        }
        if (!$hasExplicitWaktu && !empty($result['timeline'])) {
            $result['waktu_mulai'] = $result['timeline'][0]['jam'];
            $result['waktu_selesai'] = $result['timeline'][count($result['timeline']) - 1]['jam'];
        }

        // Parse Potensi / Unsur Terlibat
        foreach ($buckets['potensi'] as $ln) {
            $cleaned = self::stripListPrefix(str_replace('*', '', $ln));
            if (preg_match('/^(.+?)\s*[:\-\x{2013}\x{2014}]?\s*(\d+)\s*(?:org|orang|pers|personil)?$/iu', $cleaned, $m)) {
                $instansi = trim($m[1], " \t:-.\xE2\x80\x93");
                $instansi = trim((string)(preg_replace('/[\s:\-\x{2013}\x{2014}\.]+$/u', '', $instansi) ?? $instansi));
                if ($instansi !== '') {
                    $result['potensi'][] = ['instansi' => $instansi, 'jumlah' => (int)$m[2]];
                }
            }
        }

        // Parse Personil & Regu (beserta status kehadiran seperti sakit/cuti/izin/dl)
        $seenPersonil = [];
        $expectReguNext = false;
        $reguWordPattern = '(?:ALFA|ALPHA|BRAVO|CHARLIE|DELTA|ECHO|FOXTROT|GOLF|HOTEL)';
        foreach ($buckets['personil'] as $ln) {
            if ($ln === '__EXPECT_REGU__') {
                $expectReguNext = true;
                continue;
            }
            $cleaned = trim(str_replace(['☑️', '✅', '✓', '☑', '✔️', '*'], '', $ln));
            if ($cleaned === '') {
                continue;
            }
            if (preg_match('/(?:Jumlah\s+tim|Regu\s*\/\s*Tim|Tim)\s*\d*\s*:\s*(.*)$/iu', $cleaned, $m)) {
                $reguVal = trim($m[1], " \t:*-");
                if ($reguVal !== '') {
                    $result['personil_regu'] = $reguVal;
                    $expectReguNext = false;
                } else {
                    $expectReguNext = true;
                }
                continue;
            }
            $isStandaloneRegu = (bool)preg_match('/^(?:' . $reguWordPattern . '(?:\s*[,&\/]\s*|\s+))*' . $reguWordPattern . '\s*:?$/iu', $cleaned);
            if ($isStandaloneRegu || ($expectReguNext && !preg_match('/^\d+\s*[\.\)]/', $cleaned))) {
                if ($isStandaloneRegu || str_ends_with($cleaned, ':') || preg_match('/\b' . $reguWordPattern . '\b/iu', $cleaned)) {
                    $result['personil_regu'] = trim($cleaned, " \t:*-");
                    $expectReguNext = false;
                    continue;
                }
                $expectReguNext = false;
            }
            if (preg_match('/^(?:[\-\x{2022}•▪▫◦●○]+\s*|\d+\s*[\.\)\-:]\s*)(.+)$/u', $cleaned, $m)) {
                $rawNm = class_exists('SiagaKhususJadwalService')
                    ? SiagaKhususJadwalService::cleanDisplayName($m[1])
                    : trim($m[1]);
                if ($rawNm === '' || preg_match('/^(?:Kepala|Kasi|Jumlah\s+Personil|Total|Penanggung\s+Jawab|Pengawas)\b/iu', $rawNm)) {
                    continue;
                }
                $status = 'HADIR';
                $ket = '';
                $nm = $rawNm;
                if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $rawNm, $sm)) {
                    $note = strtolower(trim($sm[2]));
                    $matchedStatus = null;
                    if (str_contains($note, 'sakit')) $matchedStatus = 'SAKIT';
                    elseif (str_contains($note, 'cuti')) $matchedStatus = 'CUTI';
                    elseif (str_contains($note, 'izin') || str_contains($note, 'ijin')) $matchedStatus = 'IZIN';
                    elseif (str_contains($note, 'dinas') || $note === 'dl') $matchedStatus = 'DINAS_LUAR';
                    elseif (str_contains($note, 'tk') || str_contains($note, 'alpha') || str_contains($note, 'tidak hadir')) $matchedStatus = 'TIDAK_HADIR';
                    if ($matchedStatus !== null) {
                        $nm = trim($sm[1]);
                        $ket = trim($sm[2]);
                        $status = $matchedStatus;
                    }
                }
                if ($nm === '') {
                    continue;
                }
                $dedupKey = mb_strtolower($nm);
                if (class_exists('SiagaKhususJadwalService')) {
                    $prof = SiagaKhususJadwalService::normalizeNameProfile($nm);
                    if ($prof['compact'] !== '') {
                        $dedupKey = $prof['phonetic_compact'] ?: $prof['compact'];
                    }
                }
                if (isset($seenPersonil[$dedupKey])) {
                    $prevIdx = $seenPersonil[$dedupKey];
                    if ($result['personil_kehadiran'][$prevIdx]['status'] === 'HADIR' && $status !== 'HADIR') {
                        $result['personil_kehadiran'][$prevIdx]['status'] = $status;
                        $result['personil_kehadiran'][$prevIdx]['keterangan'] = $ket;
                        $result['personil_nama'][$prevIdx] = "{$nm} ({$ket})";
                    }
                    continue;
                }
                $seenPersonil[$dedupKey] = count($result['personil_kehadiran']);
                $result['personil_nama'][] = $status !== 'HADIR' ? "{$nm} ({$ket})" : $nm;
                $result['personil_kehadiran'][] = [
                    'nama' => $nm,
                    'status' => $status,
                    'keterangan' => $status !== 'HADIR' ? $ket : '',
                ];
            }
        }

        // Parse Alut & Palsar (abaikan baris cuaca & lindungi nomor lambung kapal/alat seperti 102/307/210)
        $alutCodePattern = '/\b(?:KN|PACITAN|RB|RIB|RESCUE\s*BOAT|SEARIDER|SEA\s*RIDER|KM|KMP|DRONE|DJI|HT|ICOM|MOTOROLA|RIG|GPS|TRUCK|TRUK|LCR|MOPEL|PK|HP|CC|NO)\b/iu';
        foreach ($buckets['alut'] as $ln) {
            $cleaned = self::stripListPrefix(str_replace('*', '', $ln));
            if ($cleaned === '' || preg_match('/^Cuaca\s*:?/iu', $cleaned)) {
                continue;
            }
            if (stripos($cleaned, 'Alat pendukung') !== false && !preg_match('/\d/', $cleaned)) {
                $result['alut'][] = ['nama' => $cleaned, 'jumlah' => 1, 'satuan' => 'Set'];
                continue;
            }
            // Prioritas 1: ada satuan eksplisit (Unit, Set, Buah, dll.)
            if (preg_match('/^(.+?)\s*[:\-\x{2013}\x{2014}=]?\s*(\d+)\s*(unit|set|buah|bh|pcs|paket|pasang|ekor|tabung|roll|lembar)$/iu', $cleaned, $m)) {
                $nama = trim((string)(preg_replace('/[\s:=\-\x{2013}\x{2014}\.]+$/u', '', $m[1]) ?? $m[1]));
                $satuan = ucfirst(strtolower($m[3]));
                $result['alut'][] = ['nama' => $nama, 'jumlah' => (int)$m[2], 'satuan' => $satuan];
            // Prioritas 2: ada pemisah jumlah eksplisit (:, =, atau " x ")
            } elseif (preg_match('/^(.+?)\s*(?:[:=]|(?:\s+x\s+))\s*(\d+)$/iu', $cleaned, $m)) {
                $nama = trim((string)(preg_replace('/[\s:=\-\x{2013}\x{2014}\.]+$/u', '', $m[1]) ?? $m[1]));
                $result['alut'][] = ['nama' => $nama, 'jumlah' => (int)$m[2], 'satuan' => 'Unit'];
            // Prioritas 3: angka di akhir tanpa satuan/pemisah
            } elseif (preg_match('/^(.+?)\s+(\d+)$/u', $cleaned, $m)) {
                $candNama = trim($m[1]);
                $numRaw = $m[2];
                $numInt = (int)$numRaw;
                if (preg_match($alutCodePattern, $candNama) || $numInt >= 100 || str_starts_with($numRaw, '0') || $numInt > 50 || $numInt <= 0) {
                    $result['alut'][] = ['nama' => $cleaned, 'jumlah' => 1, 'satuan' => 'Unit'];
                } else {
                    $result['alut'][] = ['nama' => $candNama, 'jumlah' => $numInt, 'satuan' => 'Unit'];
                }
            } else {
                $result['alut'][] = ['nama' => $cleaned, 'jumlah' => 1, 'satuan' => 'Unit'];
            }
        }

        // Parse UPDATE adaptif (bandara / pelabuhan / wisata / terminal)
        $updateText = implode("\n", $buckets['update']);
        $wisataHintHaystack = trim($result['tempat'] . "\n" . $updateText);
        // Penanda kuat pelabuhan: nama kapal/armada & istilah pelabuhan. "Kedatangan"/"Keberangkatan"
        // saja TIDAK cukup untuk bandara — laporan kapal sering menulis "Kedatangan : 07.30" atau
        // header "Keberangkatan Kapal"/"Kedatangan Kapal" sehingga dulu salah diklasifikasi bandara.
        $strongShipHint = preg_match('/\b(?:KMP|KM|MV|M\.?V\.?|Kapal|Speed\s*Boat|Rubber\s*Boat|Ferry|Feri|ASDP|Dermaga|Pelabuhan|Sandar|Lintasan)\b/iu', $updateText);
        $aviationHint = preg_match('/\b(?:Pesawat|EXTRA\s*FLIGHT|FLIGHT|Penerbangan|Bandara)\b/iu', $updateText)
            || preg_match('/KEDATANGAN|KEBERANGKATAN/iu', $updateText);
        if ($aviationHint && !$strongShipHint) {
            $result['update_mode'] = 'bandara';
            $result['update'] = self::parseUpdateBandara($buckets['update']);
        } elseif ($strongShipHint || preg_match('/\b(?:EXPRES|EXPRESS|CANTIKA|BAHARI|PRICILIA|PRISCILIA|BATAM|Nama\s*Kapal|Kapal\s+Berangkat|Kapal\s+Tiba|PNP|Rute|Naik|Turun)\b/iu', $updateText)) {
            $result['update_mode'] = 'pelabuhan';
            $result['update'] = self::parseUpdatePelabuhan($buckets['update']);
        } elseif (
            preg_match('/Kepadatan\s+Pengunjung|Tingkat\s+(?:Kepadatan\s+)?Pengunjung|(?:Pengunjung|Wisatawan)\b[^.\n]*\b(?:sepi|lengang|normal|landai|ramai|padat|membludak)/iu', $updateText)
            || preg_match('/\b(?:objek\s+wisata|obyek\s+wisata|pantai\s+wisata|pantai|permandian|pulau\s+wisata|taman\s+wisata|air\s+terjun|waterpark|kolam\s+renang|wisata)\b/iu', $wisataHintHaystack)
        ) {
            $result['update_mode'] = 'wisata';
            $result['update'] = self::parseUpdateWisata($buckets['update']);
        } else {
            $result['update_mode'] = 'terminal';
            $narasiLines = array_values(array_filter(array_map(static fn(string $s): string => self::stripLeadingBullet($s), $buckets['update']), static fn(string $s): bool => $s !== ''));
            $result['update'] = ['narasi' => implode("\n", $narasiLines)];
        }

        // Parse Hasil Kegiatan & Kesehatan
        if (!empty($buckets['hasil'])) {
            $hasilClean = array_map(static fn(string $s): string => self::stripLeadingBullet(str_replace('*', '', $s)), $buckets['hasil']);
            $result['hasil_kegiatan'] = implode("\n", array_values(array_filter($hasilClean, static fn(string $s): bool => $s !== '')));
        }
        if (!empty($buckets['kesehatan'])) {
            $kesParts = array_map(static fn(string $s): string => self::stripLeadingBullet(str_replace('*', '', $s)), $buckets['kesehatan']);
            $kesClean = trim(str_replace('Demikian Sebagai Laporan, Terima kasih.', '', implode(' ', array_filter($kesParts))));
            if ($kesClean !== '') {
                $result['kondisi_kesehatan'] = rtrim($kesClean, '.') . '.';
            }
        }

        return $result;
    }

    /**
     * Mem-parse ulang blok teks UPDATE (dipakai juga saat sinkronisasi 2 arah dari editor kertas A4).
     */
    public static function parseUpdateBlock(string $mode, string $text): array {
        $text = self::sanitizeRawText($text);
        $lines = array_values(array_filter(
            array_map(static fn(string $s): string => trim($s), preg_split('/\r?\n/', $text) ?: []),
            static fn(string $s): bool => $s !== '' && !preg_match('/^UPDATE(?:\s+Kapal)?\s*:?$/iu', $s)
                && !preg_match('/^>\s*Jumlah\s+Kapal/iu', $s)
                && !preg_match('/^Kegiatan\s+PAM\s+Khusus/iu', $s)
        ));
        if ($mode === 'bandara') {
            return self::parseUpdateBandara($lines);
        }
        if ($mode === 'wisata') {
            return self::parseUpdateWisata($lines);
        }
        if ($mode === 'terminal') {
            return ['narasi' => trim(implode("\n", $lines))];
        }
        return self::parseUpdatePelabuhan($lines);
    }

    private static function parseUpdateWisata(array $lines): array {
        $kepadatan = '';
        $ketLines = [];
        foreach ($lines as $ln) {
            $c = self::stripLeadingBullet(str_replace('*', '', $ln));
            if ($c === '') {
                continue;
            }
            if (preg_match('/^(?:Kepadatan(?:\s+Pengunjung)?|Tingkat\s+(?:Kepadatan\s+)?Pengunjung|Status\s+Pengunjung|Kondisi\s+Pengunjung)\s*[:=]\s*(.+)$/iu', $c, $m)) {
                $kepadatan = SiagaKhususModel::normalizeWisataKepadatan($m[1]);
                continue;
            }
            if (preg_match('/^(?:Keterangan|Catatan|Situasi|Pemantauan)\s*[:=]\s*(.+)$/iu', $c, $m)) {
                $val = trim($m[1]);
                if ($val !== '') {
                    $ketLines[] = $val;
                }
                continue;
            }
            $ketLines[] = $c;
        }
        if ($kepadatan === '') {
            $kepadatan = SiagaKhususModel::normalizeWisataKepadatan(implode(' ', $ketLines));
        }
        return [
            'kepadatan' => $kepadatan,
            'keterangan' => trim(implode("\n", $ketLines)),
        ];
    }

    private static function parseUpdateBandara(array $lines): array {
        $out = [
            'kedatangan_pesawat' => '',
            'kedatangan_penumpang' => '',
            'keberangkatan_pesawat' => '',
            'keberangkatan_penumpang' => '',
            'extra_pesawat' => '',
            'extra_penumpang' => '',
            'catatan' => '',
        ];
        $sub = '';
        foreach ($lines as $ln) {
            $c = trim(str_replace('*', '', $ln));
            if (preg_match('/^KEDATANGAN/i', $c)) { $sub = 'in'; continue; }
            if (preg_match('/^KEBERANGKATAN/i', $c)) { $sub = 'out'; continue; }
            if (preg_match('/^EXTRA\s*FLIGHT/i', $c)) { $sub = 'extra'; continue; }
            if (preg_match('/^Pesawat\s*:\s*([0-9\.,\-]+)/i', $c, $m)) {
                $raw = trim($m[1]);
                $val = $raw === '-' ? '' : (string)preg_replace('/[.,](?=\d{3}\b)/', '', $raw);
                if ($sub === 'in') $out['kedatangan_pesawat'] = $val;
                elseif ($sub === 'out') $out['keberangkatan_pesawat'] = $val;
                elseif ($sub === 'extra') $out['extra_pesawat'] = $val;
            } elseif (preg_match('/^Penumpang\s*:\s*([0-9\.,\-]+)/i', $c, $m)) {
                $raw = trim($m[1]);
                $val = $raw === '-' ? '' : (string)preg_replace('/[.,](?=\d{3}\b)/', '', $raw);
                if ($sub === 'in') $out['kedatangan_penumpang'] = $val;
                elseif ($sub === 'out') $out['keberangkatan_penumpang'] = $val;
                elseif ($sub === 'extra') $out['extra_penumpang'] = $val;
            }
        }
        return $out;
    }

    private static function parseUpdatePelabuhan(array $lines): array {
        $kapal = [];
        $current = null;
        $notes = [];
        $sectionStatus = 'Berangkat';
        $expectShipName = false;

        $cleanQtyNum = static fn(string $v): string => (string)preg_replace('/[.,](?=\d{3}\b)/', '', trim($v));

        $makeShip = static function (string $rawName, string $defaultStatus): array {
            $rawName = trim((string)(preg_replace('/[\s:\-\x{2013}\x{2014}]+$/u', '', $rawName) ?? $rawName));
            $rute = '';
            if (preg_match('/^(.+?)\s*\(([^)]+)\)$/', $rawName, $rm)) {
                $rawName = trim($rm[1]);
                $rute = trim($rm[2]);
            }
            return [
                'nama' => $rawName,
                'status' => $defaultStatus,
                'jam' => '',
                'rute' => $rute,
                'naik' => '',
                'turun' => '',
                'lanjut' => '',
                'kendaraan' => '',
            ];
        };

        $flush = static function () use (&$kapal, &$current): void {
            if ($current !== null && $current['nama'] !== '') {
                $kapal[] = $current;
            }
            $current = null;
        };

        foreach ($lines as $ln) {
            $c = self::stripListPrefix(str_replace('*', '', $ln));
            if ($c === '' || preg_match('/^Jumlah\s+Kapal\b/iu', $c)) {
                continue;
            }

            // Sub-header Berangkat / Tiba (mendukung nama kapal inline atau pada baris berikutnya)
            if (preg_match('/^(?:Kapal\s+Berangkat|Keberangkatan\s+Kapal|Kapal\s+Keluar)\s*:?\s*(.*)$/iu', $c, $m)) {
                $flush();
                $sectionStatus = 'Berangkat';
                $rest = trim($m[1]);
                if ($rest !== '' && !preg_match('/^(?:NIHIL|-)$/iu', $rest)) {
                    $current = $makeShip($rest, 'Berangkat');
                    $expectShipName = false;
                } else {
                    // Header "Keberangkatan Kapal" tanpa nama inline: nama kapal di baris berikutnya
                    $expectShipName = true;
                }
                continue;
            }
            if (preg_match('/^(?:Kapal\s+Tiba|Kedatangan\s+Kapal|Kapal\s+Sandar|Kapal\s+Masuk)\s*:?\s*(.*)$/iu', $c, $m)) {
                $flush();
                $sectionStatus = 'Tiba';
                $rest = trim($m[1]);
                if ($rest !== '' && !preg_match('/^(?:NIHIL|-)$/iu', $rest)) {
                    $current = $makeShip($rest, 'Tiba');
                    $expectShipName = false;
                } else {
                    $expectShipName = true;
                }
                continue;
            }

            // Setelah header "Keberangkatan/Kedatangan Kapal", baris berikutnya adalah nama kapal
            // (mis. "- MV. Batam Line 2 (Wanci-lasalimu)") meski prefix armada tidak dikenal.
            if ($expectShipName) {
                $expectShipName = false;
                if ($c !== '' && !preg_match('/^(?:NIHIL|-)$/iu', $c)
                    && !preg_match('/^(?:Nama\s+Kapal|Kapal)\s*[:=]/iu', $c)) {
                    $flush();
                    $current = $makeShip($c, $sectionStatus);
                    continue;
                }
            }

            // Format bullet key-value: "Nama Kapal: KMP. Rajawali Nusantara"
            if (preg_match('/^(?:Nama\s+Kapal|Kapal)\s*[:=]\s*(.+)$/iu', $c, $m)) {
                $flush();
                $nm = trim($m[1]);
                if ($nm !== '' && !preg_match('/^(?:NIHIL|-)$/iu', $nm)) {
                    $current = $makeShip($nm, $sectionStatus);
                }
                continue;
            }

            // Baris nama kapal langsung: "KMP. ..." / "KM. ..." / dll.
            if (preg_match('/^(?:Kapal\s+)?((?:KMP|KM|MV|M\.?V\.?|EXPRESS|EXPRES|BAHARI|CANTIKA|BATAM|JETLINER|SABUK\s+NUSANTARA|TILONGKABILA|DHARMA|FERRY|SPEEDBOAT|TB)\b[^:\n]*)$/iu', $c, $m)) {
                $flush();
                $current = $makeShip($m[1], $sectionStatus);
                continue;
            }

            if ($current === null) {
                $notes[] = $c;
                continue;
            }

            if (preg_match('/^(?:Rute|Tujuan|Jurusan|Lintasan|Asal\s*\/\s*Tujuan)\s*[:=]\s*(.+)$/iu', $c, $m)) {
                $current['rute'] = trim($m[1], " \t\"'");
                continue;
            }
            if (preg_match('/^(?:Jam|Waktu|Pukul|ETD|ETA)\s*[:=]?\s*(\d{1,2}\s*[:\.]\s*\d{2})/iu', $c, $m)) {
                $current['jam'] = (string)preg_replace('/\s*[:\.]\s*/', '.', $m[1]);
                continue;
            }
            if (preg_match('/^(Berangkat|Tiba|Sandar|Kedatangan|Datang)\b(.*)$/iu', $c, $m)) {
                $stWord = strtolower($m[1]);
                $current['status'] = $stWord === 'berangkat' ? 'Berangkat' : 'Tiba';
                if (preg_match('/(\d{1,2}\s*[:\.]\s*\d{2})/u', $m[2], $tm)) {
                    $current['jam'] = (string)preg_replace('/\s*[:\.]\s*/', '.', $tm[1]);
                }
                continue;
            }
            if (preg_match('/^(\d{1,2}\s*[:\.]\s*\d{2})\s*:\s*(.+)$/u', $c, $m)) {
                $current['jam'] = (string)preg_replace('/\s*[:\.]\s*/', '.', $m[1]);
                $c = $m[2];
            }
            if (preg_match('/(?:PNP|Penumpang)\s+naik\s*[:=]?\s*([0-9\.,]+)/iu', $c, $m) || preg_match('/^Naik\s*[:=]\s*([0-9\.,]+)/iu', $c, $m)) {
                $current['naik'] = $cleanQtyNum($m[1]);
            }
            if (preg_match('/(?:PNP|Penumpang)\s+turun\s*[:=]?\s*([0-9\.,]+)/iu', $c, $m) || preg_match('/^Turun\s*[:=]\s*([0-9\.,]+)/iu', $c, $m)) {
                $current['turun'] = $cleanQtyNum($m[1]);
            }
            if (preg_match('/(?:(?:PNP|Penumpang)\s+)?lanjut\s*[:=]\s*([0-9\.,]+)/iu', $c, $m)) {
                $current['lanjut'] = $cleanQtyNum($m[1]);
            }
            if (preg_match('/^(?:PNP|Penumpang|Jml\s*PNP|Jumlah\s+Penumpang)\s*[:=]\s*([0-9\.,]+)/iu', $c, $m)
                && !preg_match('/\b(?:naik|turun|lanjut)\b/iu', $c)) {
                if ($current['status'] === 'Tiba' && $current['turun'] === '') {
                    $current['turun'] = $cleanQtyNum($m[1]);
                } elseif ($current['naik'] === '') {
                    $current['naik'] = $cleanQtyNum($m[1]);
                }
            }
            if (preg_match('/^(?:Kendaraan|R2|R4|R6|Motor|Mobil|Truk)\s*[:=]\s*(.+)$/iu', $c, $m)) {
                $current['kendaraan'] = trim((string)preg_replace('/\s*(?:unit|buah|bh)\s*$/iu', '', trim($m[1])));
            }
        }
        $flush();

        return [
            'kapal' => $kapal,
            'catatan' => implode("\n", $notes),
        ];
    }

    private static function detectTanggal(string $text): ?string {
        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $text, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        if (preg_match('/\b(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})\b/u', $text, $m)) {
            $bulan = self::BULAN_MAP[strtolower($m[2])] ?? null;
            if ($bulan !== null) {
                return sprintf('%04d-%02d-%02d', (int)$m[3], $bulan, (int)$m[1]);
            }
        }
        if (preg_match('/\b(\d{1,2})\/(\d{1,2})\/(\d{4})\b/', $text, $m)) {
            return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        }
        return null;
    }

    private static function detectPoskoId(string $text, array $poskos): ?int {
        if (empty($poskos)) {
            return null;
        }
        $text = self::sanitizeRawText($text);
        // Ekstrak HANYA area header + baris eksplisit Tempat/POSKO (JANGAN memindai isi UPDATE tempat rute kapal seperti "Tujuan: Raha-Bau" berada!)
        $headerLines = [];
        $parenCandidates = [];
        $explicitPlaceLines = [];

        foreach (preg_split('/\r?\n/', $text) ?: [] as $rawLn) {
            $ln = trim($rawLn);
            if ($ln === '' || preg_match('/^[\-=_─━═~*·•\s]{3,}$/u', $ln)) {
                continue;
            }
            $plain = trim(str_replace('*', '', $ln));
            $plainNoIcon = trim((string)(preg_replace('/^[^\p{L}\p{N}#(]+/u', '', $plain) ?? $plain));

            if (preg_match('/^(?:KEGIATAN|POTENSI\s*YANG\s*TERLIBAT|UNSUR\s*YANG\s*TERLIBAT|UPDATE\s*:|ALUT\s+DAN\s+PALSAR|HASIL\s+(?:KEGIATAN|MONITORING))/iu', $plainNoIcon)) {
                break;
            }
            if (preg_match('/^#?\s*Tempat\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $explicitPlaceLines[] = trim($m[1]);
                continue;
            }
            if (preg_match('/^(?:A\.\s*)?POSKO\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $explicitPlaceLines[] = trim($m[1]);
                continue;
            }
            if (preg_match('/^\(([^)]{3,80})\)$/', $plainNoIcon, $m)) {
                $parenCandidates[] = trim($m[1]);
            }
            $headerLines[] = $plainNoIcon;
        }

        $matchFromChunk = static function (string $chunk) use ($poskos): ?int {
            $norm = strtolower(trim((string)preg_replace('/[\-\._]+/', ' ', $chunk)));
            if ($norm === '') {
                return null;
            }
            // Urutan prioritas: unit/kapal spesifik dahulu, baru kota umum
            $keywordChecks = [
                'pacitan'       => ['pacitan', 'pelabuhan nusantara kendari'],
                'konawe utara'  => ['konawe utara', 'konut', 'lahimbua'],
                'wakatobi'      => ['wakatobi', 'wanci'],
                'kolaka'        => ['rb 307', '307', 'kolaka'],
                'bau bau'       => ['rb 210', '210', 'baubau', 'bau bau', 'murhum'],
                'muna'          => ['uss muna', 'unit siaga sar muna', 'muna', 'raha'],
                'kendari'       => ['bandara haluoleo', 'halu oleo', 'kpp kendari', 'kantor pencarian dan pertolongan kendari'],
            ];
            foreach ($keywordChecks as $target => $kws) {
                foreach ($kws as $kw) {
                    if (str_contains($norm, $kw)) {
                        foreach ($poskos as $p) {
                            $hay = strtolower((string)preg_replace('/[\-\._]+/', ' ', ($p['nama_unit_wa'] ?? '') . ' ' . ($p['label_personil_pdf'] ?? '') . ' ' . ($p['lokasi_default'] ?? '')));
                            if (str_contains($hay, $target)) {
                                return (int)$p['id_posko'];
                            }
                        }
                    }
                }
            }
            return null;
        };

        // 1. Prioritas tertinggi: nama unit dalam tanda kurung di header, mis. (KN. SAR PACITAN)
        foreach ($parenCandidates as $pc) {
            if (($id = $matchFromChunk($pc)) !== null) {
                return $id;
            }
        }
        // 2. Prioritas kedua: baris header sebelum section pertama
        if (!empty($headerLines) && ($id = $matchFromChunk(implode(' ', $headerLines))) !== null) {
            return $id;
        }
        // 3. Prioritas terakhir: baris eksplisit Tempat:/POSKO:
        if (!empty($explicitPlaceLines) && ($id = $matchFromChunk(implode(' ', $explicitPlaceLines))) !== null) {
            return $id;
        }
        return null;
    }
}
