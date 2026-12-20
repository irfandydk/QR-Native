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

    public static function parse(string $rawText, array $poskos = []): array {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);
        // Bersihkan emoji/karakter variasi agar regex stabil
        $cleanLines = [];
        foreach (explode("\n", $text) as $line) {
            $cleaned = preg_replace('/[\x{200B}-\x{200D}\x{FE0E}\x{FE0F}]/u', '', $line) ?? $line;
            $cleaned = trim($cleaned);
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
            if ($rawLine === '' || preg_match('/^[-=_]{4,}$/', $rawLine)) {
                continue;
            }
            $plain = trim(str_replace('*', '', $rawLine));
            $plainNoIcon = trim((string)(preg_replace('/^[^\p{L}\p{N}#(]+/u', '', $plain) ?? $plain));

            // Ekstraksi langsung metadata satu baris
            if (preg_match('/^#?\s*Tempat\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $result['tempat'] = trim(ltrim($m[1], '- '), " \t.");
                continue;
            }
            if (preg_match('/^(?:A\.\s*)?POSKO\s*:\s*(.+)$/iu', $plainNoIcon, $m) && $section === 'header') {
                $result['tempat'] = trim($m[1]);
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
                $cuacaLine = trim(ltrim($plainNoIcon, "-•* "));
                if ($cuacaLine !== '' && !preg_match('/^(?:HASIL|Kondisi|TTD|Demikian|ALUT|UPDATE|POTENSI|KEGIATAN)/iu', $cuacaLine)) {
                    $result['cuaca'] = $cuacaLine;
                    $section = 'header';
                    continue;
                }
            }
            if (preg_match('/^#?\s*Hari\s*\/?\s*Tanggal\s*:\s*(.+)$/iu', $plainNoIcon, $m)) {
                $d = self::detectTanggal($m[1]);
                if ($d !== null) {
                    $result['tanggal'] = $d;
                }
                continue;
            }

            // Deteksi pergantian section
            if (preg_match('/^KEGIATAN\b\s*:?$/iu', $plainNoIcon)) {
                $section = 'kegiatan';
                continue;
            }
            if (preg_match('/^(?:POTENSI|UNSUR)\s*YANG\s*TERLIBAT\b\s*:?$/iu', $plainNoIcon)) {
                $section = 'potensi';
                continue;
            }
            if (preg_match('/^Penanggung\s+Jawab\b/iu', $plainNoIcon)) {
                $section = 'personil';
                continue;
            }
            if (preg_match('/^(?:\d+\.\s*)?Regu\s*\/\s*Tim\s*:\s*(.*)$/iu', $plainNoIcon, $m)) {
                $section = 'personil';
                if (trim($m[1]) !== '' && trim($m[1]) !== '-') {
                    $result['personil_regu'] = trim($m[1]);
                }
                continue;
            }
            if (preg_match('/^UPDATE\s*:\s*(.*)$/iu', $plainNoIcon, $m)) {
                $section = 'update';
                if (trim($m[1]) !== '' && trim($m[1]) !== '-') {
                    $buckets['update'][] = trim($m[1]);
                }
                continue;
            }
            if (preg_match('/^ALUT\s+DAN\s+PALSAR\b/iu', $plainNoIcon)) {
                $section = 'alut';
                continue;
            }
            if (preg_match('/^HASIL\s+(?:KEGIATAN|MONITORING)\b/iu', $plainNoIcon)) {
                $section = 'hasil';
                continue;
            }
            if (preg_match('/^Kondisi\s+Kesehatan\b/iu', $plainNoIcon)) {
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
            $cleaned = trim(str_replace('*', '', $ln));
            if (preg_match('/^(?:\d+[\.\)\s]+)*(\d{1,2})\s*[:\.]\s*(\d{2})(?:\s*wita)?\s*[:\.\-]?\s*(.+)$/iu', $cleaned, $m)) {
                $jam = sprintf('%02d.%02d', (int)$m[1], (int)$m[2]);
                $uraian = trim($m[3]);
                if ($uraian !== '') {
                    $result['timeline'][] = ['jam' => $jam, 'uraian' => $uraian];
                }
            }
        }
        if (!empty($result['timeline'])) {
            $result['waktu_mulai'] = $result['timeline'][0]['jam'];
            $result['waktu_selesai'] = $result['timeline'][count($result['timeline']) - 1]['jam'];
        }

        // Parse Potensi / Unsur Terlibat
        foreach ($buckets['potensi'] as $ln) {
            $cleaned = trim(preg_replace('/^\d+[\.\)]\s*/', '', str_replace('*', '', $ln)) ?? $ln);
            if (preg_match('/^(.+?)\s*[:\-]?\s*(\d+)\s*(?:org|orang|pers|personil)?$/iu', $cleaned, $m)) {
                $instansi = trim($m[1], " \t:-.");
                if ($instansi !== '') {
                    $result['potensi'][] = ['instansi' => $instansi, 'jumlah' => (int)$m[2]];
                }
            }
        }

        // Parse Personil & Regu (beserta status kehadiran seperti sakit/cuti/izin/dl)
        $seenPersonil = [];
        foreach ($buckets['personil'] as $ln) {
            $cleaned = (string)(preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FE0E}\x{FE0F}\x{FEFF}]/u', '', $ln) ?? $ln);
            $cleaned = str_replace("\xC2\xA0", ' ', $cleaned);
            $cleaned = trim(str_replace(['☑️', '✅', '✓', '☑', '✔️'], '', $cleaned));
            if (preg_match('/Jumlah\s+tim\s*\d*\s*:\s*\*?([^*]+)\*?/iu', $cleaned, $m)) {
                $result['personil_regu'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^(?:[\-\x{2022}•▪▫◦●○]+\s*|\d+\s*[\.\)\-:]\s*)(.+)$/u', $cleaned, $m)) {
                $rawNm = class_exists('SiagaKhususJadwalService')
                    ? SiagaKhususJadwalService::cleanDisplayName($m[1])
                    : trim($m[1]);
                if ($rawNm === '' || preg_match('/^(?:Kepala|Kasi)\b/i', $rawNm)) {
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

        // Parse Alut & Palsar (abaikan baris cuaca yang mungkin terselip)
        foreach ($buckets['alut'] as $ln) {
            $cleaned = trim(preg_replace('/^\d+[\.\)]\s*/', '', str_replace('*', '', $ln)) ?? $ln);
            if ($cleaned === '' || preg_match('/^Cuaca\s*:?/iu', $cleaned)) {
                continue;
            }
            if (stripos($cleaned, 'Alat pendukung') !== false && !preg_match('/\d/', $cleaned)) {
                if ($cleaned !== '') {
                    $result['alut'][] = ['nama' => $cleaned, 'jumlah' => 1, 'satuan' => 'Set'];
                }
                continue;
            }
            if (preg_match('/^(.+?)\s*[:\-]?\s*(\d+)\s*(unit|set|buah|bh|pcs|paket)?$/iu', $cleaned, $m)) {
                $nama = trim($m[1], " \t:-.");
                $satuan = isset($m[3]) && $m[3] !== '' ? ucfirst(strtolower($m[3])) : 'Unit';
                $result['alut'][] = ['nama' => $nama, 'jumlah' => (int)$m[2], 'satuan' => $satuan];
            } else {
                $result['alut'][] = ['nama' => $cleaned, 'jumlah' => 1, 'satuan' => 'Unit'];
            }
        }

        // Parse UPDATE adaptif (bandara / pelabuhan / terminal)
        $updateText = implode("\n", $buckets['update']);
        if (preg_match('/KEDATANGAN|KEBERANGKATAN|EXTRA\s*FLIGHT|Pesawat/iu', $updateText)) {
            $result['update_mode'] = 'bandara';
            $result['update'] = self::parseUpdateBandara($buckets['update']);
        } elseif (preg_match('/\b(?:KM|KMP|EXPRES|EXPRESS|CANTIKA|BAHARI|PRICILIA|PRISCILIA|BATAM|Kapal|Naik|Turun)\b/iu', $updateText)) {
            $result['update_mode'] = 'pelabuhan';
            $result['update'] = self::parseUpdatePelabuhan($buckets['update']);
        } else {
            $result['update_mode'] = 'terminal';
            $narasi = trim(preg_replace('/^[<\-•\s]+/mu', '', $updateText) ?? $updateText);
            $result['update'] = ['narasi' => $narasi];
        }

        // Parse Hasil Kegiatan & Kesehatan
        if (!empty($buckets['hasil'])) {
            $hasilClean = array_map(static fn(string $s): string => trim(ltrim($s, "•-* ")), $buckets['hasil']);
            $result['hasil_kegiatan'] = implode("\n", array_values(array_filter($hasilClean)));
        }
        if (!empty($buckets['kesehatan'])) {
            $kesClean = trim(ltrim(str_replace('Demikian Sebagai Laporan, Terima kasih.', '', implode(' ', $buckets['kesehatan'])), "•-* "));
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
        $lines = array_values(array_filter(
            array_map(static fn(string $s): string => trim($s), preg_split('/\r?\n/', str_replace(["\r\n", "\r"], "\n", $text)) ?: []),
            static fn(string $s): bool => $s !== '' && !preg_match('/^UPDATE(?:\s+Kapal)?\s*:?$/iu', $s)
                && !preg_match('/^>\s*Jumlah\s+Kapal/iu', $s)
                && !preg_match('/^Kegiatan\s+PAM\s+Khusus/iu', $s)
        ));
        if ($mode === 'bandara') {
            return self::parseUpdateBandara($lines);
        }
        if ($mode === 'terminal') {
            return ['narasi' => trim(implode("\n", $lines))];
        }
        return self::parseUpdatePelabuhan($lines);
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

        $flush = static function () use (&$kapal, &$current): void {
            if ($current !== null && $current['nama'] !== '') {
                $kapal[] = $current;
            }
            $current = null;
        };

        foreach ($lines as $ln) {
            $c = trim(str_replace('*', '', $ln));
            if ($c === '' || preg_match('/^Kapal\s+Berangkat\s*:?$/i', $c)) {
                continue;
            }

            if (preg_match('/^-?\s*(?:Kapal\s+)?((?:KMP|KM|EXPRESS|EXPRES|BAHARI|CANTIKA|BATAM)[^:\n]*)$/iu', $c, $m)) {
                $flush();
                $rawName = trim($m[1]);
                $rute = '';
                if (preg_match('/^(.+?)\s*\(([^)]+)\)$/', $rawName, $rm)) {
                    $rawName = trim($rm[1]);
                    $rute = trim($rm[2]);
                }
                $current = [
                    'nama' => $rawName,
                    'status' => 'Berangkat',
                    'jam' => '',
                    'rute' => $rute,
                    'naik' => '',
                    'turun' => '',
                    'lanjut' => '',
                    'kendaraan' => '',
                ];
                continue;
            }

            if ($current === null) {
                $notes[] = $c;
                continue;
            }

            if (preg_match('/^(Berangkat|Tiba)\b(.*)$/iu', $c, $m)) {
                $current['status'] = ucfirst(strtolower($m[1]));
                if (preg_match('/(\d{1,2}\s*[:\.]\s*\d{2})/u', $m[2], $tm)) {
                    $current['jam'] = (string)preg_replace('/\s*[:\.]\s*/', '.', $tm[1]);
                }
                continue;
            }
            if (preg_match('/^Tujuan\s*:\s*(.+)$/iu', $c, $m)) {
                $current['rute'] = trim($m[1], " \t\"'");
                continue;
            }
            if (preg_match('/^(\d{1,2}\s*[:\.]\s*\d{2})\s*:\s*(.+)$/u', $c, $m)) {
                $current['jam'] = preg_replace('/\s*[:\.]\s*/', '.', $m[1]);
                $c = $m[2];
            }
            if (preg_match('/Penumpang\s+naik\s*[:=]?\s*(\d+)/iu', $c, $m) || preg_match('/^Naik\s*[:=]\s*(\d+)/iu', $c, $m)) {
                $current['naik'] = $m[1];
            }
            if (preg_match('/Penumpang\s+turun\s*[:=]?\s*(\d+)/iu', $c, $m) || preg_match('/^Turun\s*[:=]\s*(\d+)/iu', $c, $m)) {
                $current['turun'] = $m[1];
            }
            if (preg_match('/(?:Penumpang\s+)?lanjut\s*[:=]\s*(\d+)/iu', $c, $m)) {
                $current['lanjut'] = $m[1];
            }
            if (preg_match('/^Penumpang\s*[:=]\s*(\d+)/iu', $c, $m) && $current['naik'] === '') {
                $current['naik'] = $m[1];
            }
            if (preg_match('/^Kendaraan\s*[:=]\s*(\d+)/iu', $c, $m)) {
                $current['kendaraan'] = $m[1];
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
        // Ekstrak HANYA area header + baris eksplisit Tempat/POSKO (JANGAN memindai isi UPDATE tempat rute kapal seperti "Tujuan: Raha-Bau" berada!)
        $headerLines = [];
        $parenCandidates = [];
        $explicitPlaceLines = [];

        foreach (preg_split('/\r?\n/', $text) ?: [] as $rawLn) {
            $ln = trim((string)(preg_replace('/[\x{200B}-\x{200D}\x{FE0E}\x{FE0F}]/u', '', $rawLn) ?? $rawLn));
            if ($ln === '' || preg_match('/^[-=_]{4,}$/', $ln)) {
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
