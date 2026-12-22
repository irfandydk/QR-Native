<?php
/**
 * QR-SAR - Service Perakit WA Unit, WA Gabungan (I-VII), Multi-Shift Aggregator,
 * dan Kontrak Data Dokumen Laporan Harian Resmi (Bagian A, B, C, D) Siaga SAR Khusus.
 */

declare(strict_types=1);

class SiagaKhususComposerService {
    private const ROMAN = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV'];
    private const HARI_MAP = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
    ];
    private const BULAN_MAP = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public const KATEGORI_OPERASI = [
        'KECELAKAAN PESAWAT UDARA',
        'KECELAKAAN KAPAL',
        'BENCANA',
        'KONDISI MEMBAHAYAKAN MANUSIA',
        'KECELAKAAN DENGAN PENANGANAN KHUSUS',
    ];

    public static function toRoman(int $num): string {
        return self::ROMAN[$num] ?? (string)$num;
    }

    public static function formatTanggalIndo(string $isoDate): string {
        $ts = strtotime($isoDate);
        if ($ts === false) {
            return $isoDate;
        }
        $hari = self::HARI_MAP[date('l', $ts)] ?? date('l', $ts);
        $bulan = self::BULAN_MAP[(int)date('n', $ts)] ?? date('F', $ts);
        return $hari . ', ' . (int)date('j', $ts) . ' ' . $bulan . ' ' . date('Y', $ts);
    }

    public static function hitungLabelHari(string $tanggal, ?string $tanggalPuncak, string $tanggalMulai): string {
        $tCur = strtotime($tanggal . ' 00:00:00');
        if ($tCur === false) {
            return 'H';
        }
        if ($tanggalPuncak !== null && trim($tanggalPuncak) !== '') {
            $tPeak = strtotime($tanggalPuncak . ' 00:00:00');
            if ($tPeak !== false) {
                $diff = (int)round(($tCur - $tPeak) / 86400);
                if ($diff === 0) return 'H';
                return $diff < 0 ? ('H' . $diff) : ('H+' . $diff);
            }
        }
        $tStart = strtotime($tanggalMulai . ' 00:00:00');
        if ($tStart !== false) {
            $dayNum = max(1, (int)round(($tCur - $tStart) / 86400) + 1);
            return 'H.' . $dayNum;
        }
        return 'H.1';
    }

    private static function defaultWisataKeterangan(string $kepadatan): string {
        return match ($kepadatan) {
            'Sepi' => 'Pengunjung terpantau sepi, situasi aman dan terkendali.',
            'Ramai' => 'Pengunjung terpantau ramai, imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali.',
            'Padat' => 'Pengunjung terpantau padat, pemantauan dan imbauan keselamatan dilakukan secara berkala, situasi aman dan terkendali.',
            default => 'Pengunjung terpantau normal, situasi aman dan terkendali.',
        };
    }

    private static function parseIntIndo(mixed $val): int {
        $s = trim((string)($val ?? ''));
        if ($s === '' || $s === '-') {
            return 0;
        }
        if (preg_match('/(\d{1,3}(?:[.,]\d{3})+|\d+)/', $s, $m)) {
            return (int)str_replace(['.', ','], '', $m[1]);
        }
        return 0;
    }

    private static function normalizePersonName(string $raw): string {
        $clean = class_exists('SiagaKhususJadwalService')
            ? SiagaKhususJadwalService::stripAcademicTitles($raw, false)
            : (string)preg_replace('/\s*\([^)]+\)\s*$/u', '', trim($raw));
        $clean = (string)preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $clean);
        $clean = (string)preg_replace('/\s+/u', ' ', trim($clean));
        return mb_strtolower($clean);
    }

    private static function isAbsentSuffix(string $raw): bool {
        if (!preg_match('/\(([^)]+)\)\s*$/u', trim($raw), $m)) {
            return false;
        }
        $note = mb_strtolower(trim($m[1]));
        return (bool)preg_match('/(sakit|cuti|izin|ijin|alpha|tidak\s*hadir|\btk\b|dinas\s*luar|\bdl\b)/iu', $note);
    }

    private static function normalizeLocationKey(string $mode, string $tempat): string {
        $slug = (string)preg_replace('/[^a-z0-9]+/iu', '', strtolower(trim($tempat)));
        return strtolower(trim($mode)) . '|' . $slug;
    }

    private static function normalizeAlutKey(string $nama): string {
        return (string)preg_replace('/[^a-z0-9]+/iu', '', strtolower(trim($nama)));
    }

    /**
     * Ambil map nama personil (ternormalisasi) yang tercatat tidak HADIR pada tanggal tertentu.
     * @return array<string, bool>
     */
    private static function getAbsentNamesMap(int $idPeriode, string $tanggal): array {
        $map = [];
        try {
            $stmt = getDB()->prepare("SELECT nama_personil FROM SiagaKhususKehadiran
                WHERE id_periode = ? AND tanggal = ? AND UPPER(status) <> 'HADIR'");
            $stmt->execute([$idPeriode, $tanggal]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                $norm = self::normalizePersonName((string)$nm);
                if ($norm !== '') {
                    $map[$norm] = true;
                }
            }
        } catch (Throwable) {
            // Non-fatal bila tabel kehadiran belum dipakai
        }
        return $map;
    }

    /**
     * Memecah laporan shift satu posko menjadi agregasi per lokasi (mode + tempat ternormalisasi).
     * Shift di lokasi berbeda (mis. Wawonii, Torobulu, Bandara) tetap terpisah agar tidak saling menimpa.
     *
     * @return list<array<string, mixed>>
     */
    public static function aggregatePoskoByLocation(array $posko, array $shifts, array $absentNamesMap = []): array {
        if (empty($shifts)) {
            return [];
        }
        usort($shifts, static function (array $a, array $b): int {
            $c = ((int)($a['shift_ke'] ?? 0) <=> (int)($b['shift_ke'] ?? 0));
            return $c !== 0 ? $c : ((int)($a['id_laporan'] ?? 0) <=> (int)($b['id_laporan'] ?? 0));
        });

        $buckets = [];
        $defaultPlace = trim((string)($posko['lokasi_default'] ?: ($posko['nama_unit_wa'] ?? '')));
        $defaultMode = (string)($posko['tipe_update'] ?? 'pelabuhan');

        foreach ($shifts as $sh) {
            $shTempat = trim((string)($sh['tempat'] ?? ''));
            if ($shTempat === '') {
                $shTempat = $defaultPlace;
            }
            $shMode = (string)($sh['update_mode'] ?? $defaultMode);
            $locKey = self::normalizeLocationKey($shMode, $shTempat);
            $buckets[$locKey][] = $sh;
        }

        $out = [];
        foreach ($buckets as $bucketShifts) {
            $agg = self::aggregatePoskoShifts($posko, $bucketShifts, $absentNamesMap);
            if ($agg !== null) {
                $out[] = $agg;
            }
        }
        return $out;
    }

    /**
     * Menggabungkan 1 atau beberapa laporan shift milik satu posko (dalam satu lokasi yang sama) pada tanggal yang sama.
     */
    public static function aggregatePoskoShifts(array $posko, array $shifts, array $absentNamesMap = []): ?array {
        if (empty($shifts)) {
            return null;
        }
        usort($shifts, static fn(array $a, array $b): int => ((int)$a['shift_ke'] <=> (int)$b['shift_ke']));
        $first = $shifts[0];
        $last = $shifts[count($shifts) - 1];

        $waktuMulai = $first['waktu_mulai'] ?? '08.00';
        $waktuSelesai = $last['waktu_selesai'] ?? '16.00';
        foreach ($shifts as $sh) {
            $wm = (string)($sh['waktu_mulai'] ?? '');
            $ws = (string)($sh['waktu_selesai'] ?? '');
            if ($wm !== '' && strcmp($wm, $waktuMulai) < 0) $waktuMulai = $wm;
            if ($ws !== '' && strcmp($ws, $waktuSelesai) > 0) $waktuSelesai = $ws;
        }

        // Timeline gabungan terurut jam
        $timeline = [];
        foreach ($shifts as $sh) {
            foreach (($sh['timeline'] ?? []) as $item) {
                $timeline[] = [
                    'jam' => (string)($item['jam'] ?? ''),
                    'uraian' => (string)($item['uraian'] ?? ''),
                ];
            }
        }
        usort($timeline, static fn(array $a, array $b): int => strcmp($a['jam'], $b['jam']));

        // Potensi & Alut: ambil nilai maksimum per instansi/alat agar jumlah personil/unit fisik tidak ganda antar-shift
        $potensiMap = [];
        $alutMap = [];
        $personilNama = [];
        $regus = [];
        $hasilLines = [];
        $patroliLines = [];
        $dokMap = [];
        $mode = (string)($first['update_mode'] ?? $posko['tipe_update'] ?? 'pelabuhan');

        $bandaraSum = [
            'kedatangan_pesawat' => 0, 'kedatangan_penumpang' => 0,
            'keberangkatan_pesawat' => 0, 'keberangkatan_penumpang' => 0,
            'extra_pesawat' => 0, 'extra_penumpang' => 0,
            'has_extra' => false, 'catatan' => [],
        ];
        $kapalAll = [];
        $updateNotes = [];
        $terminalNarasi = [];
        $wisataRank = ['Sepi' => 0, 'Normal' => 1, 'Ramai' => 2, 'Padat' => 3];
        $wisataMaxRank = -1;
        $wisataKepadatan = 'Normal';
        $wisataKeterangan = [];

        $laporanIds = [];
        foreach ($shifts as $sh) {
            $lid = (int)($sh['id_laporan'] ?? 0);
            if ($lid > 0) {
                $laporanIds[] = $lid;
            }
            foreach (($sh['potensi'] ?? []) as $pt) {
                $name = trim((string)($pt['instansi'] ?? ''));
                if ($name === '') continue;
                $key = strtolower($name);
                $qty = (int)($pt['jumlah'] ?? 0);
                if (!isset($potensiMap[$key])) {
                    $potensiMap[$key] = ['instansi' => $name, 'jumlah' => $qty];
                } else {
                    $potensiMap[$key]['jumlah'] = max($potensiMap[$key]['jumlah'], $qty);
                }
            }
            foreach (($sh['alut'] ?? []) as $al) {
                $name = trim((string)($al['nama'] ?? ''));
                if ($name === '') continue;
                $key = self::normalizeAlutKey($name);
                $qty = (int)($al['jumlah'] ?? 1);
                $sat = (string)($al['satuan'] ?? 'Unit');
                if (!isset($alutMap[$key])) {
                    $alutMap[$key] = ['nama' => $name, 'jumlah' => $qty, 'satuan' => $sat];
                } else {
                    $alutMap[$key]['jumlah'] = max($alutMap[$key]['jumlah'], $qty);
                }
            }
            foreach (($sh['personil_nama'] ?? []) as $nm) {
                if (!in_array($nm, $personilNama, true)) $personilNama[] = $nm;
            }
            if (!empty($sh['personil_regu']) && !in_array($sh['personil_regu'], $regus, true)) {
                $regus[] = $sh['personil_regu'];
            }
            if (!empty($sh['hasil_kegiatan'])) {
                $hasilLines[] = trim((string)$sh['hasil_kegiatan']);
            }
            if (!empty($sh['patroli_keterangan'])) {
                $patroliLines[] = trim((string)$sh['patroli_keterangan']);
            }
            foreach (($sh['dokumentasi'] ?? []) as $dk) {
                $p = (string)($dk['path'] ?? '');
                if ($p !== '' && !isset($dokMap[$p])) {
                    $dk['id_laporan'] = (int)($sh['id_laporan'] ?? 0);
                    $dokMap[$p] = $dk;
                }
            }

            $shMode = (string)($sh['update_mode'] ?? $mode);
            $upd = is_array($sh['update'] ?? null) ? $sh['update'] : [];
            if ($shMode === 'bandara') {
                $mode = 'bandara';
                $bandaraSum['kedatangan_pesawat'] += self::parseIntIndo($upd['kedatangan_pesawat'] ?? 0);
                $bandaraSum['kedatangan_penumpang'] += self::parseIntIndo($upd['kedatangan_penumpang'] ?? 0);
                $bandaraSum['keberangkatan_pesawat'] += self::parseIntIndo($upd['keberangkatan_pesawat'] ?? 0);
                $bandaraSum['keberangkatan_penumpang'] += self::parseIntIndo($upd['keberangkatan_penumpang'] ?? 0);
                $ep = self::parseIntIndo($upd['extra_pesawat'] ?? 0);
                $epx = self::parseIntIndo($upd['extra_penumpang'] ?? 0);
                if ($ep > 0 || $epx > 0) {
                    $bandaraSum['has_extra'] = true;
                    $bandaraSum['extra_pesawat'] += $ep;
                    $bandaraSum['extra_penumpang'] += $epx;
                }
                if (!empty($upd['catatan'])) $bandaraSum['catatan'][] = trim((string)$upd['catatan']);
            } elseif ($shMode === 'pelabuhan') {
                foreach (($upd['kapal'] ?? []) as $kp) {
                    $kapalAll[] = $kp;
                }
                if (!empty($upd['catatan'])) $updateNotes[] = trim((string)$upd['catatan']);
            } elseif ($shMode === 'wisata') {
                $mode = 'wisata';
                $kep = SiagaKhususModel::normalizeWisataKepadatan((string)($upd['kepadatan'] ?? 'Normal'));
                $rank = $wisataRank[$kep] ?? 1;
                if ($rank > $wisataMaxRank) {
                    $wisataMaxRank = $rank;
                    $wisataKepadatan = $kep;
                }
                $wKet = trim((string)($upd['keterangan'] ?? ($upd['narasi'] ?? '')));
                if ($wKet !== '') {
                    $wisataKeterangan[] = $wKet;
                }
            } else {
                $mode = 'terminal';
                if (!empty($upd['narasi'])) $terminalNarasi[] = trim((string)$upd['narasi']);
            }
        }

        $mergedUpdate = match ($mode) {
            'bandara' => [
                'kedatangan_pesawat' => $bandaraSum['kedatangan_pesawat'] > 0 ? (string)$bandaraSum['kedatangan_pesawat'] : '-',
                'kedatangan_penumpang' => $bandaraSum['kedatangan_penumpang'] > 0 ? (string)$bandaraSum['kedatangan_penumpang'] : '-',
                'keberangkatan_pesawat' => $bandaraSum['keberangkatan_pesawat'] > 0 ? (string)$bandaraSum['keberangkatan_pesawat'] : '-',
                'keberangkatan_penumpang' => $bandaraSum['keberangkatan_penumpang'] > 0 ? (string)$bandaraSum['keberangkatan_penumpang'] : '-',
                'extra_pesawat' => $bandaraSum['has_extra'] ? (string)$bandaraSum['extra_pesawat'] : '-',
                'extra_penumpang' => $bandaraSum['has_extra'] ? (string)$bandaraSum['extra_penumpang'] : '-',
                'catatan' => implode(' ', array_unique($bandaraSum['catatan'])),
            ],
            'terminal' => [
                'narasi' => implode("\n", array_unique($terminalNarasi)),
            ],
            'wisata' => [
                'kepadatan' => $wisataKepadatan,
                'keterangan' => implode("\n", array_unique($wisataKeterangan)),
            ],
            default => [
                'kapal' => $kapalAll,
                'catatan' => implode("\n", array_unique($updateNotes)),
            ],
        };

        $basarnasCount = 0;
        foreach ($potensiMap as $pk => $pv) {
            if (str_contains($pk, 'basarnas')) {
                $basarnasCount += (int)$pv['jumlah'];
            }
        }
        if ($basarnasCount === 0 && !empty($personilNama)) {
            $seenActive = [];
            foreach ($personilNama as $rawNm) {
                $rawNm = trim((string)$rawNm);
                if ($rawNm === '' || self::isAbsentSuffix($rawNm)) {
                    continue;
                }
                $normNm = self::normalizePersonName($rawNm);
                if ($normNm === '' || isset($absentNamesMap[$normNm])) {
                    continue;
                }
                $seenActive[$normNm] = true;
            }
            $basarnasCount = count($seenActive);
        }

        $tempat = trim((string)($first['tempat'] ?: ($posko['lokasi_default'] ?? '')));
        $defaultLokasi = trim((string)($posko['lokasi_default'] ?? ''));
        $sameAsDefaultLoc = $tempat === '' || self::normalizeLocationKey('', $tempat) === self::normalizeLocationKey('', $defaultLokasi);
        $patroliKet = !empty($patroliLines)
            ? implode("\n", array_unique($patroliLines))
            : (!$sameAsDefaultLoc ? ('Patroli Ke ' . $tempat) : (string)($posko['patroli_default'] ?? ''));

        return [
            'shift_count' => count($shifts),
            'laporan_ids' => $laporanIds,
            'waktu_mulai' => $waktuMulai,
            'waktu_selesai' => $waktuSelesai,
            'tempat' => $tempat,
            'patroli_keterangan' => $patroliKet,
            'renops_status' => (string)($last['renops_status'] ?? 'Sesuai'),
            'timeline' => $timeline,
            'potensi' => array_values($potensiMap),
            'basarnas_count' => $basarnasCount,
            'personil_regu' => implode(' & ', $regus),
            'personil_nama' => $personilNama,
            'update_mode' => $mode,
            'update' => $mergedUpdate,
            'alut' => array_values($alutMap),
            'cuaca' => (string)($last['cuaca'] ?? 'Cerah'),
            'hasil_kegiatan' => implode("\n", array_unique($hasilLines)),
            'kondisi_kesehatan' => (string)($last['kondisi_kesehatan'] ?? 'Personil PAM dalam keadaan baik dan sehat.'),
            'dokumentasi' => array_values($dokMap),
        ];
    }

    /**
     * Format teks WhatsApp per Unit / Shift (format standar ringkas siap impor ulang via Smart Ekstrak).
     */
    public static function formatWaUnit(array $periode, array $posko, array $laporan): string {
        $tglStr = self::formatTanggalIndo((string)$laporan['tanggal']);
        $namaPeriodeUpper = mb_strtoupper(trim((string)($periode['nama_periode'] ?? 'SIAGA SAR KHUSUS')));
        $namaUnitUpper = mb_strtoupper(trim((string)($posko['nama_unit_wa'] ?? 'UNIT SIAGA')));
        $tempat = trim((string)($laporan['tempat'] ?: ($posko['lokasi_default'] ?? '-')));
        $waktuMulai = trim((string)($laporan['waktu_mulai'] ?? '08.00'));
        $waktuSelesai = trim((string)($laporan['waktu_selesai'] ?? '16.00'));

        $lines = [
            'LAPORAN KEGIATAN ' . $namaPeriodeUpper,
            '(' . $namaUnitUpper . ')',
            '',
            'Hari/Tanggal : ' . $tglStr,
            'Tempat : ' . $tempat,
            'Waktu : ' . $waktuMulai . ' - ' . $waktuSelesai . ' WITA',
            '',
            'KEGIATAN :',
        ];

        foreach (($laporan['timeline'] ?? []) as $idx => $tl) {
            $lines[] = ($idx + 1) . '. ' . $tl['jam'] . ' : ' . $tl['uraian'];
        }

        if (!empty($laporan['potensi'])) {
            $lines[] = '';
            $lines[] = 'POTENSI YANG TERLIBAT :';
            foreach ($laporan['potensi'] as $idx => $pt) {
                $lines[] = ($idx + 1) . '. ' . $pt['instansi'] . ' : ' . (int)$pt['jumlah'] . ' Org';
            }
        }

        $lines[] = '';
        $lines[] = 'UPDATE :';
        foreach (self::formatUpdateLines((string)($laporan['update_mode'] ?? 'pelabuhan'), (array)($laporan['update'] ?? [])) as $ul) {
            $lines[] = $ul;
        }

        $regu = trim((string)($laporan['personil_regu'] ?? ''));
        $lines[] = '';
        $lines[] = 'REGU / TIM : ' . ($regu !== '' ? $regu : '-');
        foreach (($laporan['personil_nama'] ?? []) as $idx => $nm) {
            $nmStr = trim((string)$nm);
            if ($nmStr === '') continue;
            $hasStatusNote = (bool)preg_match('/\((?:sakit|cuti|izin|ijin|dinas|dl|tk|alpha|tidak hadir)[^)]*\)\s*$/iu', $nmStr);
            $lines[] = ($idx + 1) . '. ' . $nmStr . ($hasStatusNote ? '' : ' ✅');
        }

        if (!empty($laporan['alut'])) {
            $lines[] = '';
            $lines[] = 'ALUT DAN PALSAR YANG DIGUNAKAN :';
            foreach ($laporan['alut'] as $idx => $al) {
                $lines[] = ($idx + 1) . '. ' . $al['nama'] . ' : ' . (int)$al['jumlah'] . ' ' . ($al['satuan'] ?? 'Unit');
            }
        }

        $lines[] = '';
        $lines[] = 'Cuaca : ' . ((string)($laporan['cuaca'] ?? 'Cerah'));
        $lines[] = '';
        $lines[] = 'HASIL KEGIATAN :';
        $hasil = trim((string)($laporan['hasil_kegiatan'] ?? ''));
        $hasilLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $hasil !== '' ? $hasil : 'Kegiatan pemantauan berjalan aman, lancar, dan terkendali.') ?: [])));
        foreach ($hasilLines as $hl) {
            $lines[] = '• ' . $hl;
        }
        $lines[] = '';
        $lines[] = 'Kondisi Kesehatan :';
        $kes = trim((string)($laporan['kondisi_kesehatan'] ?? 'Personil PAM dalam keadaan baik dan sehat.'));
        $lines[] = '• ' . ($kes !== '' ? $kes : 'Personil PAM dalam keadaan baik dan sehat.');

        return implode("\n", $lines);
    }

    /**
     * Format teks WhatsApp Gabungan Harian (Dokumen 2: I - VII + H-label).
     */
    public static function formatWaGabungan(array $periode, string $tanggal, array $poskos, array $allLaporan): string {
        $labelHari = self::hitungLabelHari($tanggal, $periode['tanggal_puncak'] ?? null, (string)$periode['tanggal_mulai']);
        $tglStr = self::formatTanggalIndo($tanggal);

        $groupedShifts = [];
        foreach ($allLaporan as $lap) {
            $groupedShifts[(int)$lap['id_posko']][] = $lap;
        }

        $lines = [
            '*SEMANGAT QUICK ACTION*',
            '*WE ARE FAMILY*',
            '*PROFESIONAL - MODERN - TERUJI*',
            '*LAPHAR ' . mb_strtoupper((string)$periode['nama_periode']) . '*',
            '======================',
            '*Kantor Pencarian dan Pertolongan Kelas A Kendari*',
            $tglStr,
            '',
            '=============',
            'Yth : Ka. Basarnas',
            'Cc : Pimti Madya & Pratama',
            '=============',
            '',
            'Mohon ijin melaporkan Giat ' . (string)$periode['nama_periode'] . ' *' . $labelHari . '* sebagai berikut:',
            '⚖️ DASAR KEGIATAN :',
        ];

        foreach (($periode['dasar_kegiatan'] ?? []) as $idx => $dk) {
            $lines[] = ($idx + 1) . '. ' . $dk;
        }

        $lines[] = '======================';

        foreach ($poskos as $posko) {
            $idPosko = (int)$posko['id_posko'];
            $rom = self::toRoman((int)$posko['urutan_wa']);
            $lines[] = '';
            $lines[] = '*' . $rom . '. ' . mb_strtoupper((string)$posko['nama_unit_wa']) . '*';

            $locAggs = self::aggregatePoskoByLocation($posko, $groupedShifts[$idPosko] ?? []);
            if (empty($locAggs)) {
                $lines[] = '_Belum ada laporan masuk untuk tanggal ini._';
                continue;
            }

            $isMultiLoc = count($locAggs) > 1;
            foreach ($locAggs as $locIdx => $agg) {
                if ($isMultiLoc) {
                    $lines[] = '';
                    $lines[] = '*' . chr(65 + ($locIdx % 26)) . '. ' . $agg['tempat'] . '*';
                }
                $lines[] = '📝 PELAKSANAAN GIAT :';
                $lines[] = '# Hari/Tanggal : ' . $tglStr;
                $lines[] = '# Tempat : ' . $agg['tempat'];
                $lines[] = '# Waktu : ' . $agg['waktu_mulai'] . ' - ' . $agg['waktu_selesai'] . ' WITA';
                $lines[] = '';
                $lines[] = '📅 KEGIATAN :';
                foreach ($agg['timeline'] as $idx => $tl) {
                    $lines[] = ($idx + 1) . '. ' . $tl['jam'] . ' : ' . $tl['uraian'];
                }

                if (!empty($agg['potensi'])) {
                    $lines[] = '';
                    $lines[] = 'POTENSI YANG TERLIBAT :';
                    foreach ($agg['potensi'] as $idx => $pt) {
                        $lines[] = ($idx + 1) . '. ' . $pt['instansi'] . ' : ' . (int)$pt['jumlah'] . ' Orang';
                    }
                }

                $lines[] = '';
                $lines[] = 'UPDATE :';
                foreach (self::formatUpdateLines($agg['update_mode'], $agg['update']) as $ul) {
                    $lines[] = $ul;
                }

                if (!empty($agg['alut'])) {
                    $lines[] = '';
                    $lines[] = 'ALUT DAN PALSAR YANG DIGUNAKAN :';
                    foreach ($agg['alut'] as $idx => $al) {
                        $lines[] = ($idx + 1) . '. ' . $al['nama'] . ' ' . (int)$al['jumlah'] . ' ' . ($al['satuan'] ?? 'Unit');
                    }
                }
            }
        }

        $lines[] = '';
        $lines[] = '*HASIL MONITORING KESELURUHAN :*';
        $lines[] = '• Seluruh kegiatan PAM ' . (string)$periode['nama_periode'] . ' berjalan dengan LANCAR, AMAN, DAN TERKENDALI.';
        $lines[] = '• Seluruh personil dalam keadaan SEHAT DAN SIAGA.';
        $lines[] = '';
        $lines[] = 'Demikian sebagai laporan sementara.';
        $lines[] = 'Kakansar Kendari';
        $lines[] = '======================';
        $lines = array_merge($lines, self::formatFooterLines((array)($periode['footer'] ?? [])));

        return implode("\n", $lines);
    }

    /**
     * Menyusun kontrak data dokumen A4 resmi (Bagian A, B, C, D) dengan integrasi Operasi & Korban.
     */
    public static function resolveDocument(int $idPeriode, string $tanggal): ?array {
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            return null;
        }
        $poskos = SiagaKhususModel::getPoskos($idPeriode, true);
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $draft = SiagaKhususDokumenModel::getDraft($idPeriode, $tanggal);
        $draftSections = is_array($draft['konten']['sections'] ?? null) ? $draft['konten']['sections'] : [];
        $siagaMap = is_array($draft['konten']['siaga_khusus_map'] ?? null) ? $draft['konten']['siaga_khusus_map'] : [];
        $catatanPenutupMap = is_array($draftSections['catatan_penutup_map'] ?? null) ? $draftSections['catatan_penutup_map'] : [];
        $textOverrides = is_array($draftSections['text_overrides'] ?? null) ? $draftSections['text_overrides'] : [];
        $draftStyles = SiagaKhususDokumenModel::sanitizeStyles(is_array($draft['konten']['styles'] ?? null) ? $draft['konten']['styles'] : []);
        $ov = static fn(string $k, string $default): string => array_key_exists($k, $textOverrides) ? (string)$textOverrides[$k] : $default;

        $groupedShifts = [];
        foreach ($allLaporan as $lap) {
            $groupedShifts[(int)$lap['id_posko']][] = $lap;
        }

        $labelHari = self::hitungLabelHari($tanggal, $periode['tanggal_puncak'] ?? null, (string)$periode['tanggal_mulai']);
        $tglIndo = self::formatTanggalIndo($tanggal);
        $absentNamesMap = self::getAbsentNamesMap($idPeriode, $tanggal);

        // Kelompokkan posko berdasarkan grup_pdf_no (KPP Kendari + KN SAR Pacitan -> No. 1)
        $pdfGroups = [];
        foreach ($poskos as $posko) {
            $gNo = (int)$posko['grup_pdf_no'];
            if (!isset($pdfGroups[$gNo])) {
                $pdfGroups[$gNo] = [
                    'no' => $gNo,
                    'lokasi_nama' => (string)$posko['grup_pdf_nama'],
                    'units' => [],
                ];
            }
            $locAggs = self::aggregatePoskoByLocation($posko, $groupedShifts[(int)$posko['id_posko']] ?? [], $absentNamesMap);
            $pdfGroups[$gNo]['units'][] = [
                'posko' => $posko,
                'loc_aggs' => $locAggs,
            ];
        }
        ksort($pdfGroups);

        $bagianA = [];
        $bagianB = [];
        $bagianD = [];
        $seenCollage = [];

        foreach ($pdfGroups as $g) {
            $alutA = [];
            $personilA = [];
            $keteranganA = [];
            $waktuMulaiMin = '';
            $waktuSelesaiMax = '';
            $renopsStatus = 'Sesuai';
            $subPoskoB = [];
            $groupPoskoIds = [];
            $emptyPoskosB = [];

            foreach ($g['units'] as $entry) {
                $posko = $entry['posko'];
                $locAggs = is_array($entry['loc_aggs'] ?? null) ? $entry['loc_aggs'] : [];
                $pid = (int)$posko['id_posko'];
                $groupPoskoIds[] = $pid;
                if (empty($locAggs)) {
                    $emptyPoskosB[] = [
                        'id_posko' => $pid,
                        'nama_lokasi' => (string)($posko['lokasi_default'] ?: $posko['nama_unit_wa']),
                        'update_mode' => (string)($posko['tipe_update'] ?? 'pelabuhan'),
                        'patroli_default' => (string)($posko['patroli_default'] ?? ''),
                    ];
                    continue;
                }

                $poskoBasarnasSum = 0;
                $isMultiLoc = count($locAggs) > 1;
                foreach ($locAggs as $locIdx => $agg) {
                    if ($waktuMulaiMin === '' || strcmp($agg['waktu_mulai'], $waktuMulaiMin) < 0) $waktuMulaiMin = $agg['waktu_mulai'];
                    if ($waktuSelesaiMax === '' || strcmp($agg['waktu_selesai'], $waktuSelesaiMax) > 0) $waktuSelesaiMax = $agg['waktu_selesai'];
                    $renopsStatus = $agg['renops_status'];

                    foreach ($agg['alut'] as $al) {
                        $k = self::normalizeAlutKey((string)$al['nama']);
                        if (!isset($alutA[$k])) {
                            $alutA[$k] = $al;
                        } else {
                            $alutA[$k]['jumlah'] = (int)$alutA[$k]['jumlah'] + (int)$al['jumlah'];
                        }
                    }
                    $poskoBasarnasSum += (int)$agg['basarnas_count'];
                    foreach (preg_split('/\r?\n/', (string)$agg['patroli_keterangan']) ?: [] as $kl) {
                        $kl = trim($kl);
                        if ($kl !== '' && !in_array($kl, $keteranganA, true)) $keteranganA[] = $kl;
                    }

                    $lapIds = array_values(array_filter(array_map('intval', (array)($agg['laporan_ids'] ?? [])), static fn(int $x): bool => $x > 0));
                    $subKey = $isMultiLoc ? ($pid . '_l' . ($lapIds[0] ?? ($locIdx + 1))) : (string)$pid;
                    $penutupVal = array_key_exists($subKey, $catatanPenutupMap)
                        ? (string)$catatanPenutupMap[$subKey]
                        : ((!$isMultiLoc && array_key_exists((string)$pid, $catatanPenutupMap))
                            ? (string)$catatanPenutupMap[(string)$pid]
                            : ('Kegiatan PAM Khusus ' . (string)$periode['nama_periode'] . ' Berjalan Lancar dan Aman.'));

                    $subPoskoB[] = [
                        'id_posko' => $pid,
                        'sub_key' => $subKey,
                        'laporan_ids' => $lapIds,
                        'nama_lokasi' => $agg['tempat'],
                        'alut' => $agg['alut'],
                        'potensi' => $agg['potensi'],
                        'waktu' => $agg['waktu_mulai'] . ' - ' . $agg['waktu_selesai'] . ' Wita',
                        'update_mode' => $agg['update_mode'],
                        'update_lines' => self::formatUpdateLines($agg['update_mode'], $agg['update']),
                        'catatan_penutup' => $penutupVal,
                    ];

                    foreach ($agg['dokumentasi'] as $dk) {
                        $p = (string)($dk['path'] ?? '');
                        $seenKey = $pid . '|' . $p;
                        if ($p !== '' && !isset($seenCollage[$seenKey])) {
                            $seenCollage[$seenKey] = true;
                            $rawDokLokasi = trim((string)($dk['lokasi'] ?? ''));
                            $rawDokJudul = trim((string)($dk['judul'] ?? ''));
                            $bagianD[] = [
                                'id_posko' => $pid,
                                'id_laporan' => (int)($dk['id_laporan'] ?? 0),
                                'path' => $p,
                                'lokasi' => $rawDokLokasi !== '' ? (string)$dk['lokasi'] : $agg['tempat'],
                                'judul' => !empty($dk['judul_cleared']) ? '' : ($rawDokJudul !== '' ? (string)$dk['judul'] : (string)$posko['label_personil_pdf']),
                            ];
                        }
                    }
                }
                if ($poskoBasarnasSum > 0) {
                    $personilA[] = $posko['label_personil_pdf'] . ' (' . $poskoBasarnasSum . ' Personil)';
                }
            }

            $personilKey = 'a_personil_' . $g['no'];
            if (array_key_exists($personilKey, $textOverrides)) {
                $persLines = [];
                foreach (preg_split('/\r?\n/', str_replace(["\r\n", "\r"], "\n", (string)$textOverrides[$personilKey])) ?: [] as $pl) {
                    $cleanPl = trim((string)preg_replace('/^(?:[-•*]|\d+[\.\)])\s*/u', '', trim($pl)));
                    if ($cleanPl !== '' && $cleanPl !== '-') {
                        $persLines[] = $cleanPl;
                    }
                }
                $personilA = $persLines;
            }

            $bagianA[] = [
                'no' => $g['no'],
                'lokasi' => $ov('a_lokasi_' . $g['no'], $g['lokasi_nama']),
                'posko_ids' => $groupPoskoIds,
                'primary_posko_id' => $groupPoskoIds[0] ?? 0,
                'atd_ata' => $waktuMulaiMin !== '' ? "{$waktuMulaiMin} - {$waktuSelesaiMax} Wita" : '-',
                'alut' => array_values($alutA),
                'personil' => $personilA,
                'renops' => $renopsStatus,
                'keterangan' => $keteranganA,
            ];

            $bagianB[] = [
                'no' => $g['no'],
                'lokasi' => $ov('b_lokasi_' . $g['no'], $g['lokasi_nama']),
                'sub_posko' => $subPoskoB,
                'empty_poskos' => $emptyPoskosB,
            ];
        }

        // Bagian C: otomatis dari tabel Operasi & Korban aktif pada $tanggal
        $bagianC = self::buildBagianCOperasi($tanggal, $siagaMap);

        $judulDokDefault = (string)$periode['judul_dokumen'];
        $kantorSarDefault = 'KANTOR PENCARIAN DAN PERTOLONGAN KELAS A KENDARI';

        $doc = [
            'kop' => [
                'heading' => $ov('kop_heading', 'LAPORAN HARIAN'),
                'sub1' => $ov('kop_sub1', $judulDokDefault),
                'sub2' => $ov('kop_sub2', $kantorSarDefault),
            ],
            'meta' => [
                'id_periode' => $idPeriode,
                'nama_periode' => (string)$periode['nama_periode'],
                'judul_dokumen' => $judulDokDefault,
                'baris_judul' => $ov('meta_baris1', 'LAPORAN HARIAN ' . $judulDokDefault),
                'tanggal' => $tanggal,
                'tanggal_indo' => $ov('meta_tanggal', $tglIndo),
                'label_hari' => $ov('meta_hari', $labelHari),
                'kantor_sar' => $ov('meta_kantor', $kantorSarDefault),
            ],
            'headings' => [
                'a' => $ov('sec_a_title', 'A. Mobile Rescue Team (Pemantauan Tim Rescue)'),
                'b' => $ov('sec_b_title', 'B. Posko Siaga SAR (Stasioner / Tetap)'),
                'c' => $ov('sec_c_title', 'C. Pelaksanaan Operasi SAR'),
            ],
            'bagian_a' => $bagianA,
            'bagian_b' => $bagianB,
            'bagian_c' => $bagianC,
            'bagian_d' => $bagianD,
            'catatan_tambahan' => (string)($draftSections['catatan_tambahan'] ?? ''),
            'penandatangan' => [
                'nama' => $ov('pen_nama', (string)($periode['pejabat_nama'] ?: 'Kepala Kantor Pencarian dan Pertolongan Kendari')),
                'pangkat' => $ov('pen_pangkat', (string)($periode['pejabat_pangkat'] ?? '')),
                'jabatan' => $ov('pen_jabatan', (string)($periode['pejabat_jabatan'] ?: 'Kepala Kantor Pencarian Dan Pertolongan Kendari')),
                'tanggal_indo' => $tglIndo,
                'tanggal_line' => $ov('pen_tanggal', 'Kendari, ' . $tglIndo),
                'catatan_qr' => $ov('pen_catatan_qr', 'Ditandatangani secara elektronik • Pindai QR untuk verifikasi'),
            ],
            'siaga_khusus_map' => $siagaMap,
            'styles' => $draftStyles,
        ];

        $doc['meta']['source_hash'] = hash('sha256', json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        return $doc;
    }

    private static function buildBagianCOperasi(string $tanggal, array $siagaMap): array {
        $rows = [];
        foreach (self::KATEGORI_OPERASI as $kat) {
            $rows[$kat] = [];
        }

        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM Operasi
                WHERE DATE(COALESCE(waktu_lapor, waktu_kejadian)) <= ?
                  AND (UPPER(status) IN ('OPEN', 'AKTIF') OR waktu_selesai IS NULL OR DATE(waktu_selesai) >= ?)
                ORDER BY id_operasi ASC");
            $stmt->execute([$tanggal, $tanggal]);
            $ops = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($ops as $op) {
                $opId = (int)$op['id_operasi'];
                $kat = self::mapJenisKejadian((string)($op['jenis_kejadian'] ?? ''));

                $kStmt = $db->prepare('SELECT status_korban, COUNT(*) AS jml FROM Korban WHERE id_operasi = ? GROUP BY status_korban');
                $kStmt->execute([$opId]);
                $s = 0; $md = 0; $dp = 0; $h = 0;
                foreach ($kStmt->fetchAll(PDO::FETCH_ASSOC) as $kr) {
                    $st = strtoupper(trim((string)($kr['status_korban'] ?? '')));
                    $cnt = (int)$kr['jml'];
                    if ($st === 'S' || str_contains($st, 'SELAMAT')) {
                        $s += $cnt;
                    } elseif ($st === 'MD' || str_contains($st, 'MENINGGAL')) {
                        $md += $cnt;
                    } elseif ($st === 'H' || str_contains($st, 'HILANG')) {
                        $h += $cnt;
                    } else {
                        $dp += $cnt;
                    }
                }
                $jml = $s + $md + $dp + $h;

                $tglMulai = substr((string)($op['waktu_lapor'] ?: $op['waktu_kejadian']), 0, 10);
                $hariKe = 1;
                $t1 = strtotime($tglMulai);
                $t2 = strtotime($tanggal);
                if ($t1 !== false && $t2 !== false && $t2 >= $t1) {
                    $hariKe = ((int)round(($t2 - $t1) / 86400)) + 1;
                }

                $rows[$kat][] = [
                    'id_operasi' => $opId,
                    'nama_operasi' => (string)$op['nama_operasi'],
                    'lokasi' => (string)($op['lokasi_kejadian'] ?? ''),
                    'waktu_kejadian' => self::formatTanggalSimple((string)($op['waktu_kejadian'] ?? '')),
                    'waktu_dilaporkan' => self::formatTanggalSimple((string)($op['waktu_lapor'] ?? '')),
                    'hari_ke' => $hariKe,
                    'korban' => ['s' => $s, 'md' => $md, 'dp' => $dp, 'h' => $h, 'jml' => $jml],
                    'siaga_khusus' => ($siagaMap[(string)$opId] ?? 'TDK') === 'YA' ? 'YA' : 'TDK',
                ];
            }
        } catch (Throwable) {
            // Non-fatal: kategori tetap tampil NIHIL bila query gagal
        }

        $out = [];
        foreach (self::KATEGORI_OPERASI as $kat) {
            $out[] = ['kategori' => $kat, 'items' => $rows[$kat]];
        }
        return $out;
    }

    private static function mapJenisKejadian(string $jenis): string {
        $j = strtoupper($jenis);
        if (str_contains($j, 'PESAWAT') || str_contains($j, 'UDARA')) return 'KECELAKAAN PESAWAT UDARA';
        if (str_contains($j, 'KAPAL') || str_contains($j, 'PELAYARAN') || str_contains($j, 'PERAHU')) return 'KECELAKAAN KAPAL';
        if (str_contains($j, 'BENCANA') || str_contains($j, 'BANJIR') || str_contains($j, 'LONGSOR') || str_contains($j, 'GEMPA')) return 'BENCANA';
        if (str_contains($j, 'KHUSUS') || str_contains($j, 'PENANGANAN')) return 'KECELAKAAN DENGAN PENANGANAN KHUSUS';
        return 'KONDISI MEMBAHAYAKAN MANUSIA';
    }

    private static function formatTanggalSimple(string $dt): string {
        if ($dt === '') return '-';
        $ts = strtotime($dt);
        if ($ts === false) return $dt;
        $bulan = self::BULAN_MAP[(int)date('n', $ts)] ?? '';
        return (int)date('j', $ts) . ' ' . mb_strtoupper($bulan) . ' ' . date('Y', $ts);
    }

    public static function formatUpdateLines(string $mode, array $upd): array {
        if ($mode === 'bandara') {
            $lines = [
                'KEDATANGAN :',
                'Pesawat : ' . (($upd['kedatangan_pesawat'] ?? '') !== '' && $upd['kedatangan_pesawat'] !== '-' ? $upd['kedatangan_pesawat'] . ' Unit' : '-'),
                'Penumpang : ' . (($upd['kedatangan_penumpang'] ?? '') !== '' && $upd['kedatangan_penumpang'] !== '-' ? $upd['kedatangan_penumpang'] . ' Org' : '-'),
                '',
                'KEBERANGKATAN :',
                'Pesawat : ' . (($upd['keberangkatan_pesawat'] ?? '') !== '' && $upd['keberangkatan_pesawat'] !== '-' ? $upd['keberangkatan_pesawat'] . ' Unit' : '-'),
                'Penumpang : ' . (($upd['keberangkatan_penumpang'] ?? '') !== '' && $upd['keberangkatan_penumpang'] !== '-' ? $upd['keberangkatan_penumpang'] . ' Org' : '-'),
                '',
                'EXTRA FLIGHT :',
                'Pesawat : ' . (($upd['extra_pesawat'] ?? '') !== '' && $upd['extra_pesawat'] !== '-' ? $upd['extra_pesawat'] . ' Unit' : '-'),
                'Penumpang : ' . (($upd['extra_penumpang'] ?? '') !== '' && $upd['extra_penumpang'] !== '-' ? $upd['extra_penumpang'] . ' Org' : '-'),
            ];
            if (!empty($upd['catatan'])) $lines[] = $upd['catatan'];
            return $lines;
        }
        if ($mode === 'terminal') {
            $n = trim((string)($upd['narasi'] ?? ''));
            return [$n !== '' ? $n : 'Arus lalu lintas terpantau normal, aman dan terkendali.'];
        }
        if ($mode === 'wisata') {
            $kepadatan = SiagaKhususModel::normalizeWisataKepadatan((string)($upd['kepadatan'] ?? 'Normal'));
            $ket = trim((string)($upd['keterangan'] ?? ($upd['narasi'] ?? '')));
            if ($ket === '') {
                $ket = self::defaultWisataKeterangan($kepadatan);
            }
            return [
                'Kepadatan Pengunjung : ' . $kepadatan,
                'Keterangan : ' . $ket,
            ];
        }
        $kapal = is_array($upd['kapal'] ?? null) ? $upd['kapal'] : [];
        if (empty($kapal)) {
            $n = trim((string)($upd['catatan'] ?? ''));
            return [$n !== '' ? $n : '-'];
        }
        $cleanQty = static function (mixed $v): string {
            $s = trim((string)($v ?? ''));
            $s = trim((string)preg_replace('/\s*(?:orang|org|unit)\s*$/iu', '', $s));
            return ($s === '' || $s === '-') ? '' : $s;
        };
        $lines = ['> Jumlah Kapal Tiba & Berangkat : ' . count($kapal) . ' Unit'];
        foreach ($kapal as $kp) {
            $lines[] = '';
            $rute = !empty($kp['rute']) ? " ({$kp['rute']})" : '';
            $lines[] = '- ' . $kp['nama'] . $rute;
            if (!empty($kp['jam']) || !empty($kp['status'])) {
                $lines[] = trim(($kp['status'] ?? 'Berangkat') . ' : ' . ($kp['jam'] ?? '') . (!empty($kp['jam']) ? ' WITA' : ''));
            }
            if (($v = $cleanQty($kp['naik'] ?? '')) !== '') $lines[] = 'Penumpang naik : ' . $v . ' orang';
            if (($v = $cleanQty($kp['turun'] ?? '')) !== '') $lines[] = 'Penumpang turun : ' . $v . ' orang';
            if (($v = $cleanQty($kp['lanjut'] ?? '')) !== '') $lines[] = 'Penumpang lanjut : ' . $v . ' orang';
            if (($v = $cleanQty($kp['kendaraan'] ?? '')) !== '') $lines[] = 'Kendaraan : ' . $v . ' unit';
        }
        if (!empty($upd['catatan'])) {
            $lines[] = '';
            $lines[] = trim((string)$upd['catatan']);
        }
        return $lines;
    }

    private static function formatFooterLines(array $footer): array {
        return [
            '🏢 Alamat Kantor : ' . ($footer['alamat'] ?? '-'),
            '☎️ Telp : ' . ($footer['telp'] ?? '-'),
            '📠 Fax : ' . ($footer['fax'] ?? '-'),
            '📱 WA : ' . ($footer['wa'] ?? '-'),
            '🆘 Emergency Call : Bebas pulsa (' . ($footer['emergency'] ?? '115') . ')',
            '🌐 Website : ' . ($footer['website'] ?? 'www.kendari.basarnas.go.id'),
            '✉️ Email : ' . ($footer['email'] ?? 'Sar304kendari@gmail.com'),
            '📲 Medsos : ' . ($footer['medsos'] ?? '@basarnaskendari'),
            'AVIGNAM JAGAT SAMAGRAM — TUGAS MENYATUKAN',
        ];
    }

    /**
     * Terapkan suntingan langsung dari kertas editor A4 (Bagian A & B) ke tabel SiagaKhususLaporan
     * agar WA Unit dan WA Gabungan otomatis ikut berubah secara 2 arah.
     *
     * @param array<int, array<string, mixed>> $edits
     * @return array{synced_posko_ids: int[], wa_gabungan: string}
     */
    public static function applyInlineDocumentEdits(int $idPeriode, string $tanggal, array $edits, ?string $userId = null): array {
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            throw new InvalidArgumentException('Periode tidak ditemukan.');
        }
        $poskos = SiagaKhususModel::getPoskos($idPeriode, true);
        $poskoMap = [];
        foreach ($poskos as $p) {
            $poskoMap[(int)$p['id_posko']] = $p;
        }

        $synced = [];
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $shiftsByPosko = [];
        foreach ($allLaporan as $lap) {
            $shiftsByPosko[(int)$lap['id_posko']][] = $lap;
        }

        $parseListLines = static function (string $txt): array {
            $lines = [];
            foreach (preg_split('/\r?\n/', str_replace(["\r\n", "\r"], "\n", $txt)) ?: [] as $ln) {
                $clean = trim((string)preg_replace('/^(?:[-•*]|\d+[\.\)])\s*/u', '', trim($ln)));
                if ($clean !== '' && $clean !== '-') {
                    $lines[] = $clean;
                }
            }
            return $lines;
        };

        $parseAlutLines = static function (string $txt) use ($parseListLines): array {
            $out = [];
            foreach ($parseListLines($txt) as $ln) {
                if (preg_match('/^(.+?)\s*\(\s*(\d+)\s*([^)]*)\)\s*$/u', $ln, $m)) {
                    $out[] = ['nama' => trim($m[1]), 'jumlah' => (int)$m[2], 'satuan' => trim($m[3]) ?: 'Unit'];
                } elseif (preg_match('/^(.+?)\s*[:\-]?\s*(\d+)\s*(unit|set|buah|bh|pcs|paket)?$/iu', $ln, $m)) {
                    $out[] = ['nama' => trim($m[1], " \t:-."), 'jumlah' => (int)$m[2], 'satuan' => !empty($m[3]) ? ucfirst(strtolower($m[3])) : 'Unit'];
                } else {
                    $out[] = ['nama' => $ln, 'jumlah' => 1, 'satuan' => 'Unit'];
                }
            }
            return $out;
        };

        $parsePotensiLines = static function (string $txt) use ($parseListLines): array {
            $out = [];
            foreach ($parseListLines($txt) as $ln) {
                if (preg_match('/^(.+?)\s*[:\-]?\s*(\d+)\s*(?:org|orang|pers|personil)?$/iu', $ln, $m)) {
                    $inst = trim($m[1], " \t:-.");
                    if ($inst !== '') {
                        $out[] = ['instansi' => $inst, 'jumlah' => (int)$m[2]];
                    }
                } else {
                    $out[] = ['instansi' => $ln, 'jumlah' => 0];
                }
            }
            return $out;
        };

        foreach ($edits as $ed) {
            if (!is_array($ed)) {
                continue;
            }
            $field = trim((string)($ed['field'] ?? ''));
            $value = (string)($ed['value'] ?? '');
            $idPosko = (int)($ed['id_posko'] ?? 0);
            if ($idPosko <= 0 || !isset($poskoMap[$idPosko]) || $field === '') {
                continue;
            }
            $posko = $poskoMap[$idPosko];
            $poskoIds = !empty($ed['posko_ids']) && is_array($ed['posko_ids'])
                ? array_values(array_filter(array_map('intval', $ed['posko_ids']), static fn(int $x): bool => isset($poskoMap[$x])))
                : [$idPosko];
            if (empty($poskoIds)) {
                $poskoIds = [$idPosko];
            }

            $shifts = $shiftsByPosko[$idPosko] ?? [];
            if ($field === 'dok_lokasi' || $field === 'dok_judul') {
                $targetPath = BackupArchiveService::normalizeUploadPath((string)($ed['path'] ?? ''));
                if ($targetPath === '' || empty($shifts)) {
                    continue;
                }
                $cleanLokasi = trim((string)preg_replace('/^\s*LOKASI\s*:\s*/iu', '', trim($value)));
                $cleanJudul = trim($value);
                $updatedAny = false;
                foreach ($shifts as $idx => $sh) {
                    $dokList = is_array($sh['dokumentasi'] ?? null) ? $sh['dokumentasi'] : [];
                    $matched = false;
                    foreach ($dokList as &$dk) {
                        if (BackupArchiveService::normalizeUploadPath((string)($dk['path'] ?? '')) === $targetPath) {
                            if ($field === 'dok_lokasi') {
                                $dk['lokasi'] = $cleanLokasi;
                            } else {
                                $dk['judul'] = $cleanJudul;
                                if ($cleanJudul === '') {
                                    $dk['judul_cleared'] = true;
                                } else {
                                    unset($dk['judul_cleared']);
                                }
                            }
                            $matched = true;
                        }
                    }
                    unset($dk);
                    if ($matched) {
                        $shifts[$idx]['dokumentasi'] = $dokList;
                        SiagaKhususModel::saveLaporan($shifts[$idx], $userId);
                        $updatedAny = true;
                    }
                }
                if ($updatedAny) {
                    $shiftsByPosko[$idPosko] = $shifts;
                    $synced[$idPosko] = true;
                }
                continue;
            }

            $allPoskoShifts = $shiftsByPosko[$idPosko] ?? [];
            $requestedLapIds = !empty($ed['laporan_ids']) && is_array($ed['laporan_ids'])
                ? array_values(array_filter(array_map('intval', $ed['laporan_ids']), static fn(int $x): bool => $x > 0))
                : [];
            $targetIndices = [];
            $shifts = [];
            if (!empty($requestedLapIds) && !empty($allPoskoShifts)) {
                foreach ($allPoskoShifts as $origIdx => $sh) {
                    if (in_array((int)($sh['id_laporan'] ?? 0), $requestedLapIds, true)) {
                        $targetIndices[] = $origIdx;
                        $shifts[] = $sh;
                    }
                }
            }
            if (empty($shifts)) {
                $targetIndices = array_keys($allPoskoShifts);
                $shifts = $allPoskoShifts;
            }
            $syncBack = static function () use (&$shiftsByPosko, $idPosko, &$allPoskoShifts, &$targetIndices, &$shifts): void {
                if (empty($targetIndices)) {
                    $allPoskoShifts = $shifts;
                } else {
                    foreach ($targetIndices as $localIdx => $origIdx) {
                        $allPoskoShifts[$origIdx] = $shifts[$localIdx];
                    }
                }
                $shiftsByPosko[$idPosko] = $allPoskoShifts;
            };

            if (empty($shifts)) {
                $base = [
                    'id_laporan' => 0,
                    'id_periode' => $idPeriode,
                    'id_posko' => $idPosko,
                    'tanggal' => $tanggal,
                    'shift_ke' => 1,
                    'shift_label' => (string)($posko['lokasi_default'] ?: $posko['nama_unit_wa'] ?: 'Regu Siaga'),
                    'waktu_mulai' => '08.00',
                    'waktu_selesai' => '16.00',
                    'tempat' => (string)($posko['lokasi_default'] ?: $posko['nama_unit_wa']),
                    'patroli_keterangan' => (string)($posko['patroli_default'] ?? ''),
                    'renops_status' => 'Sesuai',
                    'timeline' => [],
                    'potensi' => [],
                    'personil_regu' => '',
                    'personil_nama' => [],
                    'update_mode' => (string)($posko['tipe_update'] ?? 'pelabuhan'),
                    'update' => [],
                    'alut' => [],
                    'cuaca' => 'Cerah',
                    'hasil_kegiatan' => '',
                    'kondisi_kesehatan' => 'Personil PAM dalam keadaan baik dan sehat.',
                    'dokumentasi' => [],
                ];
                $newId = SiagaKhususModel::saveLaporan($base, $userId);
                $shifts = [SiagaKhususModel::getLaporanById($newId)];
                $allPoskoShifts = $shifts;
                $targetIndices = [0];
                $shiftsByPosko[$idPosko] = $allPoskoShifts;
            }

            $first = $shifts[0];
            $lastIdx = count($shifts) - 1;

            if ($field === 'waktu') {
                if (preg_match('/(\d{1,2}\s*[:\.]\s*\d{2})\s*[\-\x{2013}\x{2014}]\s*(\d{1,2}\s*[:\.]\s*\d{2})/u', $value, $wm)) {
                    $wm1 = preg_replace('/\s*[:\.]\s*/', '.', $wm[1]);
                    $wm2 = preg_replace('/\s*[:\.]\s*/', '.', $wm[2]);
                    $shifts[0]['waktu_mulai'] = $wm1;
                    $shifts[$lastIdx]['waktu_selesai'] = $wm2;
                    SiagaKhususModel::saveLaporan($shifts[0], $userId);
                    if ($lastIdx > 0) {
                        SiagaKhususModel::saveLaporan($shifts[$lastIdx], $userId);
                    }
                    $syncBack();
                    $synced[$idPosko] = true;
                }
            } elseif ($field === 'tempat') {
                $cleanTempat = trim($value);
                foreach ($shifts as $idx => $sh) {
                    $shifts[$idx]['tempat'] = $cleanTempat;
                    SiagaKhususModel::saveLaporan($shifts[$idx], $userId);
                }
                $syncBack();
                $synced[$idPosko] = true;
            } elseif ($field === 'renops') {
                $cleanRenops = trim($value) ?: 'Sesuai';
                foreach ($poskoIds as $pid) {
                    foreach (($shiftsByPosko[$pid] ?? []) as $sIdx => $sh) {
                        $sh['renops_status'] = $cleanRenops;
                        $shiftsByPosko[$pid][$sIdx] = $sh;
                        SiagaKhususModel::saveLaporan($sh, $userId);
                        $synced[$pid] = true;
                    }
                }
            } elseif ($field === 'patroli') {
                $cleanPatroli = implode("\n", $parseListLines($value));
                $shifts[0]['patroli_keterangan'] = $cleanPatroli;
                for ($i = 1; $i < count($shifts); $i++) {
                    $shifts[$i]['patroli_keterangan'] = '';
                    SiagaKhususModel::saveLaporan($shifts[$i], $userId);
                }
                SiagaKhususModel::saveLaporan($shifts[0], $userId);
                $syncBack();
                $synced[$idPosko] = true;
            } elseif ($field === 'alut') {
                $parsedAlut = $parseAlutLines($value);
                foreach ($shifts as $idx => $sh) {
                    $shifts[$idx]['alut'] = ($idx === 0) ? $parsedAlut : [];
                    SiagaKhususModel::saveLaporan($shifts[$idx], $userId);
                }
                $syncBack();
                $synced[$idPosko] = true;
            } elseif ($field === 'potensi') {
                $parsedPot = $parsePotensiLines($value);
                foreach ($shifts as $idx => $sh) {
                    $shifts[$idx]['potensi'] = ($idx === 0) ? $parsedPot : [];
                    SiagaKhususModel::saveLaporan($shifts[$idx], $userId);
                }
                $syncBack();
                $synced[$idPosko] = true;
            } elseif ($field === 'update_text') {
                $mode = (string)($ed['mode'] ?? ($first['update_mode'] ?? $posko['tipe_update'] ?? 'pelabuhan'));
                if (!in_array($mode, SiagaKhususModel::VALID_UPDATE_MODES, true)) {
                    $mode = 'pelabuhan';
                }
                $parsedUpd = SiagaKhususWaParserService::parseUpdateBlock($mode, $value);
                $shifts[0]['update_mode'] = $mode;
                $shifts[0]['update'] = $parsedUpd;
                SiagaKhususModel::saveLaporan($shifts[0], $userId);
                for ($i = 1; $i < count($shifts); $i++) {
                    $shifts[$i]['update'] = match ($mode) {
                        'bandara' => [],
                        'terminal' => ['narasi' => ''],
                        'wisata' => ['kepadatan' => $parsedUpd['kepadatan'] ?? 'Normal', 'keterangan' => ''],
                        default => ['kapal' => [], 'catatan' => ''],
                    };
                    SiagaKhususModel::saveLaporan($shifts[$i], $userId);
                }
                $syncBack();
                $synced[$idPosko] = true;
            }
        }

        $freshLap = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        return [
            'synced_posko_ids' => array_keys($synced),
            'wa_gabungan' => self::formatWaGabungan($periode, $tanggal, $poskos, $freshLap),
        ];
    }
}
