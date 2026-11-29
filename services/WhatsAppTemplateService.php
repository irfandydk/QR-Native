<?php
/**
 * QR-SAR - WhatsApp & Messaging Template Service (Format Resmi Telegram Siaga Basarnas)
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 *
 * Dedicated domain service for formatting operational dispatch messages, situational reports,
 * and mission debriefings intended for Kabasarnas, Pimti, and operational WhatsApp groups.
 */

declare(strict_types=1);

require_once __DIR__ . '/SarCalculationService.php';
require_once __DIR__ . '/DocumentNumberService.php';
require_once __DIR__ . '/../helpers/GeoHelper.php';

class WhatsAppTemplateService {
    /**
     * Generate standard Basarnas official message header (FILE AKTIF).
     */
    public static function getHeaderWA(string $judulLaporan, string $namaOperasi, ?string $waktu = null, ?string $nomor = null): string {
        $tglFormatted = SarCalculationService::formatTanggalIndo($waktu ?: date('Y-m-d H:i:s'));
        $judulUpper = strtoupper($judulLaporan);
        $nomorLine = !empty($nomor) ? "\nNO: {$nomor}" : "";
        $subjectClean = rtrim(trim($namaOperasi), '. ');
        return <<<HEADER
————————-
FILE AKTIF
————————-

SEMANGAT QUICK ACTION SEARCH AND RESCUE
SATU JIWA SATU RASA
WE ARE FAMILY
PROFESIONAL MODERN TERUJI

{$judulUpper}{$nomorLine}
KANTOR PENCARIAN DAN PERTOLONGAN KENDARI
{$tglFormatted}

YTH : KABASARNAS
CC : PIMTI MADYA & PRATAMA

Dengan hormat, mohon izin melaporkan {$subjectClean}.
====================================
HEADER;
    }

    /**
     * Generate standard Basarnas official message footer and emergency contact info.
     */
    public static function getFooterWA(): string {
        return <<<FOOTER
Demikian kami laporkan, mohon petunjuk dan arahan.

Ttd

KKS Kendari
==================================================
🏢 Kantor Pencarian dan Pertolongan Kendari
📍 Alamat Kantor : Jl. Kapt. Piere Tendean No. 91 Baruga, Kota Kendari, Sultra 93116
☎️ Telp. : (0401) 3196557
📠 Fax. : (0401) 3196558
📱 WhatsApp : +62811-4034-115
🚨 Emergency Call : 115
🌐 Website : www.kendari.basarnas.go.id
📧 E-Mail : sar304kendari@gmail.com / pusdatinsarkendari@yahoo.co.id
📲 Medsos : @Basarnaskendari
FOOTER;
    }

    /**
     * Clean SRU area coordinates from unwanted prefixes and GIS pattern metadata.
     */
    public static function cleanSruCoordinates(?string $koor): string {
        if (!$koor) return '';
        $lines = explode("\n", str_replace("\r", "", $koor));
        $cleanLines = [];
        foreach ($lines as $line) {
            $trim = trim($line);
            if (preg_match('/^(pola\s*pencarian\s*:|total\s*sapuan\s*:|\[pola\s*sar|tipe\s*:)/i', $trim)) {
                continue;
            }
            $cleanLines[] = $line;
        }
        return trim(implode("\n", $cleanLines));
    }

    private static function extractRouteMeta(array $ops): ?array {
        $raw = $ops['route_meta'] ?? ($ops['route_meta_json'] ?? null);
        if (is_array($raw)) {
            return !empty($raw) ? $raw : null;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            return (is_array($decoded) && !empty($decoded)) ? $decoded : null;
        }
        return null;
    }

    /**
     * Baris "jarak tempuh" Laporan Awal:
     * - Hybrid: "30.00 KM (Darat) + 15.00 NM (Laut), Total 57.78 KM (31.20 NM) (Radial ... dari ...)" (mengikuti satuan form)
     * - Darat saja (auto_land): KM saja tanpa NM ("19.65 KM (Radial ... dari ...)")
     * - Lainnya: "12 NM (Radial 277° dari Kantor SAR Kendari)"
     */
    public static function formatJarakTempuh(array $ops): string {
        $jarak = trim((string)($ops['jarak'] ?? ''));
        $radial = trim((string)($ops['radial'] ?? ''));
        $asalRaw = trim((string)($ops['asal_berangkat'] ?? ''));
        $asal = trim((string)preg_replace('/^\[[^\]]+\]\s*/u', '', trim((string)preg_replace('/\s*[·•—]\s*.*$/u', '', $asalRaw))));
        $ket = trim(($radial !== '' ? "Radial {$radial}" : '') . ($asal !== '' ? " dari {$asal}" : ''));
        $meta = self::extractRouteMeta($ops);

        if ($meta !== null) {
            $mode = (string)($meta['mode'] ?? '');
            if ($mode === 'auto_hybrid') {
                $bd = GeoHelper::calculateHybridBreakdown($meta);
                if ($bd !== null && $bd['landKm'] > 0.0 && $bd['seaKm'] > 0.0) {
                    $preferKm = ($jarak !== '' && stripos($jarak, 'KM') !== false);
                    $landStr = number_format($bd['landKm'], 2, '.', '') . ' KM';
                    $seaStr = number_format($bd['seaNm'], 2, '.', '') . ' NM';
                    $totKmStr = number_format($bd['totalKm'], 2, '.', '') . ' KM';
                    $totNmStr = number_format($bd['totalNm'], 2, '.', '') . ' NM';
                    $totalPart = $preferKm
                        ? "Total {$totKmStr} ({$totNmStr})"
                        : "Total {$totNmStr} ({$totKmStr})";
                    $hybridJarak = "{$landStr} (Darat) + {$seaStr} (Laut), {$totalPart}";
                    return $ket === '' ? $hybridJarak : "{$hybridJarak} ({$ket})";
                }
            } elseif ($mode === 'auto_land') {
                if ($jarak !== '' && stripos($jarak, 'NM') !== false) {
                    $landKm = (float)($meta['landKm'] ?? 0.0);
                    if ($landKm > 0.0) {
                        $jarak = number_format($landKm, 2, '.', '') . ' KM';
                    } elseif (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $jarak, $m)) {
                        $jarak = number_format(((float)$m[1]) * GeoHelper::KM_PER_NM, 2, '.', '') . ' KM';
                    }
                } elseif ($jarak === '' && (float)($meta['landKm'] ?? 0.0) > 0.0) {
                    $jarak = number_format((float)$meta['landKm'], 2, '.', '') . ' KM';
                }
            }
        }

        if ($jarak === '') {
            return '-';
        }
        return $ket === '' ? $jarak : "{$jarak} ({$ket})";
    }

    /**
     * Baris "Estimasi waktu tempuh" Laporan Awal (tanpa pencantuman kecepatan di WA).
     * Hybrid: "2 Jam (Darat 1 Jam + Laut 1 Jam)"; edit manual eta_lokasi tetap dihormati.
     */
    public static function formatEtaTempuh(array $ops): string {
        $etaRaw = trim((string)($ops['eta_lokasi'] ?? ''));
        $meta = self::extractRouteMeta($ops);
        if ($meta !== null && ($meta['mode'] ?? '') === 'auto_hybrid') {
            $bd = GeoHelper::calculateHybridBreakdown($meta);
            if ($bd !== null && $bd['landEtaMins'] > 0 && $bd['seaEtaMins'] > 0) {
                if ($etaRaw === '' || strcasecmp($etaRaw, $bd['totalEtaStr']) === 0) {
                    return "{$bd['totalEtaStr']} (Darat {$bd['landEtaStr']} + Laut {$bd['seaEtaStr']})";
                }
            }
        }
        return $etaRaw !== '' ? $etaRaw : '-';
    }

    /** Jumlah korban di naskah WA: 0 → "-", selain itu "N satuan". */
    public static function jumlahOrang(int $n, string $satuan): string {
        return $n === 0 ? '-' : "{$n} {$satuan}";
    }

    /** Daftar "ALUT DAN PALSAR" naskah WA: satu judul gabungan, isi diurutkan Darat → Laut → Udara → PALSAR. */
    private static function formatAlutLines(array $alut, string $bullet = '•'): string {
        if (empty($alut)) {
            return "{$bullet} Belum ada data alut";
        }
        $aList = [];
        foreach (AlutKategori::sort($alut) as $a) {
            $sat = ($a['satuan'] ?? '') ?: 'Unit';
            $aList[] = "{$bullet} {$a['jumlah_alut']} {$sat} {$a['nama_alut']}";
        }
        return implode("\n", $aList);
    }

    /** Format nama operasi sebagai frasa "Operasi SAR <judul>" tanpa duplikasi awalan. */
    private static function formatOperasiSubject(array $ops): string {
        $raw = rtrim(trim((string)($ops['nama_operasi'] ?? '')), '. ');
        if ($raw === '' || preg_match('/^(?:operasi|ops)\.?\s*sar$/i', $raw)) {
            return 'Operasi SAR';
        }
        $stripped = preg_replace('/^(?:operasi|ops)\.?\s*sar\b[:\-\s]*/i', '', $raw) ?? $raw;
        $stripped = trim($stripped);
        return $stripped !== '' ? "Operasi SAR {$stripped}" : 'Operasi SAR';
    }

    /** Normalisasi baris poin hasil operasi menjadi bullet "- ". */
    private static function formatHasilOpsLines(string $isi): string {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($isi));
        if ($normalized === '') {
            return '-';
        }
        $out = [];
        foreach (explode("\n", $normalized) as $line) {
            $trim = trim($line);
            if ($trim === '') {
                continue;
            }
            if (preg_match('/^\d+[.)]\s+/', $trim)) {
                $out[] = $trim;
                continue;
            }
            $clean = preg_replace('/^(?:[-•*]|\x{2022})\s*/u', '', $trim) ?? $trim;
            $clean = preg_replace('/^[\s\x{2060}]+/u', '', $clean) ?? ltrim($clean);
            $out[] = '- ' . $clean;
        }
        return empty($out) ? '-' : implode("\n", $out);
    }

    public static function generateLaporanAwalWA(array $ops, array $korban = [], array $unsur = [], array $alut = []): string {
        $header = self::getHeaderWA(
            'LAPORAN AWAL OPS SAR',
            $ops['nama_operasi'] ?? 'Operasi SAR',
            $ops['waktu_lapor'] ?? date('Y-m-d H:i:s')
        );

        $tglLapor = SarCalculationService::formatTanggalSimple($ops['waktu_lapor'] ?? null);
        $jamLapor = SarCalculationService::formatJamWITA($ops['waktu_lapor'] ?? null);

        $tglBerangkat = SarCalculationService::formatTanggalSimple($ops['waktu_berangkat'] ?? null);
        $jamBerangkat = SarCalculationService::formatJamWITA($ops['waktu_berangkat'] ?? null);

        $waktuEta = $ops['eta_tiba'] ?? null;
        $tglEta = SarCalculationService::formatTanggalSimple($waktuEta);
        $jamEta = SarCalculationService::formatJamWITA($waktuEta);

        $pobTotal = max((int)($ops['jumlah_pob'] ?? 0), count($korban));
        $stats = SarCalculationService::hitungStatistikKorban($korban, $pobTotal);

        // Identitas korban text
        $kList = [];
        if (!empty($korban)) {
            foreach ($korban as $idx => $k) {
                $num = $idx + 1;
                $statusK = $k['status_korban'] ?? $k['status'] ?? 'DP';
                $label = $statusK === 'DP' ? '' : ' (' . SarCalculationService::getLabelStatusKorban($statusK) . ')';
                $namaKorban = $k['nama_korban'] ?? $k['nama'] ?? '-';
                $jkKorban = $k['jk'] ?? $k['jenis_kelamin'] ?? '-';
                $umurKorban = !empty($k['umur']) ? $k['umur'] : '-';
                $alamatKorban = !empty($k['alamat']) ? $k['alamat'] : '-';
                $kList[] = "{$num}. Nama : {$namaKorban}{$label}\n   Umur : {$umurKorban}\n   Jenis Kelamin : {$jkKorban}\n   Alamat : {$alamatKorban}";
            }
        }

        if ($stats['unrecorded_dp'] > 0) {
            $nextNum = count($kList) + 1;
            $kList[] = "{$nextNum}. {$stats['unrecorded_dp']} Orang Dalam Pencarian (Identitas Belum Terdata / Belum Diketahui)";
        }

        if (empty($kList)) {
            $identitasText = "1. Nama : -\n   Umur : -\n   Jenis Kelamin : -\n   Alamat : -";
        } else {
            $identitasText = implode("\n\n", $kList);
        }

        // Unsur SAR
        if (empty($unsur)) {
            $unsurText = "• Belum ada data unsur SAR";
        } else {
            $uList = [];
            foreach ($unsur as $u) {
                $uList[] = "• {$u['nama_unsur']} ({$u['jumlah_personil']} Org)";
            }
            $unsurText = implode("\n", $uList);
        }

        // Alut & Palsar
        $alutText = self::formatAlutLines($alut);

        $pelapor = ($ops['nama_pelapor'] ?? '') ?: '-';
        $hub = ($ops['hubungan_pelapor'] ?? '') ?: '-';
        $hp = ($ops['no_telp_pelapor'] ?? '') ?: '-';
        $tim = ($ops['tim_berangkat'] ?? '') ?: 'Tim SAR';

        $jarakStr = self::formatJarakTempuh($ops);

        $lokasiKejadian = $ops['lokasi_kejadian'] ?? '-';
        $koordinatOps = $ops['koordinat'] ?? '-';
        $etaLokasi = self::formatEtaTempuh($ops);
        $kronologi = ($ops['kronologi'] ?? '') ?: '-';
        $faktorPenghambat = ($ops['faktor_penghambat'] ?? '') ?: 'Nihil';
        $cuacaOps = ($ops['cuaca'] ?? '') ?: '-';
        $gelombangOps = ($ops['gelombang'] ?? '') ?: '-';
        $anginOps = ($ops['angin'] ?? '') ?: '-';

        $dataKorbanHeader = '5. Data Korban: ' . self::jumlahOrang((int)$stats['total'], 'orang');
        $jml = array_map(fn($n) => self::jumlahOrang((int)$n, 'orang'), ['s' => $stats['s'], 'md' => $stats['md'], 'dp' => $stats['dp'], 'h' => $stats['h']]);
        if ($stats['unrecorded_dp'] > 0) {
            $dataKorbanHeader .= " (POB: {$stats['total']} Org, Teridentifikasi: {$stats['identified']} Org, Belum Terdata: {$stats['unrecorded_dp']} Org)";
        }

        $body = <<<BODY
1. Sumber Info kejadian :
{$pelapor} ({$hub} / No. HP {$hp})
Pada Tanggal {$tglLapor} pukul {$jamLapor} Wita

2. Lokasi Kejadian :
Lokasi : {$lokasiKejadian}
Koordinat : {$koordinatOps}
jarak tempuh : {$jarakStr}
Estimasi waktu tempuh : {$etaLokasi}

3. Pelaksanaan SAR
Pada Tanggal {$tglBerangkat} pukul {$jamBerangkat} Wita, {$tim} berangkat ke LKP untuk melaksanakan Operasi SAR, dengan estimasi waktu tempuh ETA {$tglEta} pukul {$jamEta} WITA.

4. Kronologi Kejadian
{$kronologi}

{$dataKorbanHeader}
• S : {$jml['s']}
• MD : {$jml['md']}
• DP : {$jml['dp']}
• H : {$jml['h']}

Identitas Korban :
{$identitasText}

6. Unsur SAR Terlibat
{$unsurText}

7. Alut dan Palsar
{$alutText}

8. Faktor Penghambat
{$faktorPenghambat}

9. Kondisi Cuaca :
• cuaca : {$cuacaOps}
• Gelombang : {$gelombangOps}
• Angin: {$anginOps}
BODY;

        return $header . "\n\n" . $body . "\n\n" . self::getFooterWA();
    }

    private static function formatWeatherLines(array $doc, array $ops): string {
        $pick = static function (string $key) use ($doc, $ops): string {
            if (array_key_exists($key, $doc) && $doc[$key] !== null) {
                $v = trim((string)$doc[$key]);
                return $v !== '' ? $v : '-';
            }
            $opVal = trim((string)($ops[$key] ?? ''));
            return $opVal !== '' ? $opVal : '-';
        };
        $cuacaVal = $pick('cuaca');
        $gelombangVal = $pick('gelombang');
        $anginVal = $pick('angin');
        $hasBmkg = stripos("{$cuacaVal} {$gelombangVal} {$anginVal}", 'BMKG') !== false;
        $anginLine = ($anginVal !== '-' && !$hasBmkg) ? "{$anginVal} (Sumber BMKG)" : $anginVal;

        return "• cuaca : {$cuacaVal}\n• Gelombang : {$gelombangVal}\n• Angin: {$anginLine}";
    }

    /**
     * Generate WhatsApp message for Rencana Operasi SAR (RENOPS).
     */
    public static function generateRenopsWA(array $ops, array $renops, array $srus = [], array $korban = [], array $unsur = [], array $alut = []): string {
        $rawHari = trim((string)($renops['hari_ke'] ?? 'H.1'));
        $hariKe = is_numeric($rawHari) ? "H.{$rawHari}" : strtoupper($rawHari);
        $namaOps = $ops['nama_operasi'] ?? 'Operasi SAR';
        $waktuLap = $renops['tanggal_laporan'] ?? date('Y-m-d');

        $header = self::getHeaderWA("RENCANA OPS SAR {$hariKe}", "Rencana Ops {$namaOps}", $waktuLap);

        $isHariPertama = class_exists('RenopsModel')
            ? RenopsModel::isHariPertama($hariKe)
            : (bool)preg_match('/^(?:H[\.\-\s]*)?1$/', $hariKe);
        $hasBriefing = !$isHariPertama
            && !empty($renops['waktu_briefing'])
            && SarCalculationService::parseToTimestamp((string)$renops['waktu_briefing']) !== null;
        $twBriefing = $hasBriefing ? SarCalculationService::formatTW($renops['waktu_briefing']) : '';
        $twMulai = SarCalculationService::formatTW($renops['waktu_mulai_ops'] ?? ($isHariPertama ? ($ops['waktu_berangkat'] ?? null) : null));

        // SRUs
        if (empty($srus)) {
            $sruText = "Pembagian SRU dan area pencarian belum ditetapkan.";
        } else {
            $sList = [];
            foreach ($srus as $s) {
                $rawName = trim($s['nama_sru'] ?? 'SRU');
                $cleanName = trim($rawName, "* \t\n\r\0\x0B") ?: 'SRU';
                $nameFormatted = "*{$cleanName}* melakukan penyisiran dgn koordinat :";

                $koor = self::cleanSruCoordinates($s['koordinat_area'] ?? '') ?: (($ops['koordinat'] ?? '') ?: '-');
                $pola = !empty($s['pola_pencarian']) ? $s['pola_pencarian'] : '-';
                
                $lines = [
                    $nameFormatted,
                    $koor
                ];

                if (!empty($s['luas_area'])) {
                    $luasVal = trim($s['luas_area']);
                    if (!preg_match('/^luas\s*area/i', $luasVal)) {
                        $lines[] = "Luas area pencarian : {$luasVal}";
                    } else {
                        $lines[] = $luasVal;
                    }
                }

                $lines[] = "Pola pencarian : {$pola}";

                if (!empty($s['total_sapuan'])) {
                    $sapuanVal = trim($s['total_sapuan']);
                    if (!preg_match('/^total\s*sapuan\s*:/i', $sapuanVal)) {
                        $lines[] = "Total sapuan : {$sapuanVal}";
                    } else {
                        $lines[] = $sapuanVal;
                    }
                }

                $sList[] = implode("\n", $lines);
            }
            $sruText = implode("\n\n", $sList);
        }

        if (empty($unsur)) {
            $unsurText = "• Belum ada data unsur SAR";
        } else {
            $uList = [];
            foreach ($unsur as $u) {
                $uList[] = "• {$u['nama_unsur']} : {$u['jumlah_personil']} Orang";
            }
            $unsurText = implode("\n", $uList);
        }

        $alutText = self::formatAlutLines($alut);

        $weatherLines = self::formatWeatherLines($renops, $ops);
        $sruCount = count($srus);

        $scheduleLines = [];
        if ($hasBriefing) {
            $scheduleLines[] = "• PD {$twBriefing} Tim SAR Gabungan Melaksanakan Brifing Operasi.";
            $scheduleLines[] = "• Pada {$twMulai} Tim SAR Gabungan Melanjutkan Operasi Pencarian {$hariKe} Sesuai Rencana Operasi {$hariKe} dengan Tim SAR gabungan menuju ke entri point masing-masing.";
        } else {
            $scheduleLines[] = "• Pada {$twMulai} Tim SAR Gabungan Melaksanakan Operasi Pencarian {$hariKe} Sesuai Rencana Operasi {$hariKe} dengan Tim SAR gabungan menuju ke entri point masing-masing.";
        }
        $scheduleBlock = implode("\n", $scheduleLines);

        $body = <<<BODY
Rencana Ops {$hariKe} :

{$scheduleBlock}
Dengan Tim dibagi {$sruCount} SRU dengan area pencarian sbb :

{$sruText}

1. Unsur SAR Terlibat :
{$unsurText}

2. Alut dan Palsar :
{$alutText}

3. Kondisi Cuaca :
{$weatherLines}
BODY;

        return $header . "\n\n" . $body . "\n\n" . self::getFooterWA();
    }

    /**
     * Generate WhatsApp message for Laporan Perkembangan (LAPBANG / SITREP) & Penutupan.
     */
    public static function generateLapbangWA(array $ops, array $laporan, array $korban = [], array $unsur = [], array $alut = [], bool $isPenutupan = false): string {
        $rawHari = trim((string)($laporan['hari_ke'] ?? 'H.1'));
        $hariKe = is_numeric($rawHari) ? "H.{$rawHari}" : strtoupper($rawHari);
        $judul = $isPenutupan ? "LAPBANG OPS SAR {$hariKe} DAN PENUTUPAN" : "LAPBANG OPS SAR {$hariKe}";
        $opsSubject = self::formatOperasiSubject($ops);
        $subjectHeader = $isPenutupan ? "Perkembangan dan Penutupan {$opsSubject}" : "Perkembangan {$opsSubject}";
        $waktuLap = $laporan['waktu_laporan'] ?? date('Y-m-d H:i:s');

        $header = self::getHeaderWA($judul, $subjectHeader, $waktuLap);

        $isiRaw = (string)($laporan['isi_laporan'] ?? '');
        $isiFormatted = self::formatHasilOpsLines($isiRaw);
        $korbanSection = '';
        $klausulPenutupan = '';
        if ($isPenutupan) {
            $pobTotal = max((int)($ops['jumlah_pob'] ?? 0), count($korban));
            $stats = SarCalculationService::hitungStatistikKorban($korban, $pobTotal);

            if (!preg_match('/debriefing/i', $isiRaw)) {
                $waktuDebrief = ($laporan['waktu_debrief'] ?? '') ?: (($laporan['waktu_laporan'] ?? '') ?: date('Y-m-d H:i:s'));
                $tglDebrief = SarCalculationService::formatTanggalSimple($waktuDebrief);
                $jamDebrief = str_replace(':', '.', SarCalculationService::formatJamWITA($waktuDebrief));
                $ditemukanSemua = ($stats['dp'] === 0 && $stats['h'] === 0 && ($stats['s'] > 0 || $stats['md'] > 0));
                $alasanTutup = $ditemukanSemua
                    ? 'Dengan ditemukannya korban serta selesainya proses evakuasi dan penyerahan'
                    : 'Dengan selesainya seluruh rangkaian pencarian';
                $klausulPenutupan = "- Pada tanggal {$tglDebrief} pukul {$jamDebrief} WITA, Tim SAR Gabungan tiba di posko dan melaksanakan debriefing penutupan terhadap {$opsSubject}. {$alasanTutup}, Operasi SAR dinyatakan ditutup dan unsur SAR yang terlibat kembali ke kesatuannya masing-masing dengan ucapan terima kasih.";
            }

            $kList = [];
            foreach ($korban as $idx => $k) {
                $num = $idx + 1;
                $label = SarCalculationService::getLabelStatusKorban($k['status_korban'] ?? '');
                $namaK = !empty($k['nama_korban']) ? (string)$k['nama_korban'] : '-';
                $umurK = !empty($k['umur']) ? (string)$k['umur'] : '-';
                $jkK = !empty($k['jk']) ? (string)$k['jk'] : (!empty($k['jenis_kelamin']) ? (string)$k['jenis_kelamin'] : '-');
                $alamatK = !empty($k['alamat']) ? (string)$k['alamat'] : '-';
                $kList[] = "{$num}. Nama : {$namaK} [Status: {$label}]\n   Umur : {$umurK}\n   Jenis Kelamin : {$jkK}\n   Alamat : {$alamatK}";
            }
            if ($stats['unrecorded_dp'] > 0) {
                $nextNum = count($kList) + 1;
                $kList[] = "{$nextNum}. {$stats['unrecorded_dp']} Orang Dalam Pencarian (Identitas Belum Terdata / Belum Diketahui)";
            }
            $identitasText = empty($kList)
                ? "1. Nama : -\n   Umur : -\n   Jenis Kelamin : -\n   Alamat : -"
                : implode("\n\n", $kList);

            $dataKorbanHeader = 'Data Korban: ' . self::jumlahOrang((int)$stats['total'], 'Orang');
            $jml = array_map(fn($n) => self::jumlahOrang((int)$n, 'Orang'), ['s' => $stats['s'], 'md' => $stats['md'], 'dp' => $stats['dp'], 'h' => $stats['h']]);
            if ($stats['unrecorded_dp'] > 0) {
                $dataKorbanHeader .= " (POB: {$stats['total']} Org, Teridentifikasi: {$stats['identified']} Org, Belum Terdata: {$stats['unrecorded_dp']} Org)";
            }

            $korbanSection = "\n\n{$dataKorbanHeader}\n- S : {$jml['s']}\n- MD : {$jml['md']}\n- DP : {$jml['dp']}\n- H : {$jml['h']}\n\nIdentitas Korban:\n{$identitasText}";
        }
        $hasilBody = $klausulPenutupan !== ''
            ? ($isiFormatted === '-' ? $klausulPenutupan : ($isiFormatted . "\n" . $klausulPenutupan))
            : $isiFormatted;

        if (empty($unsur)) {
            $unsurText = "- Belum ada data unsur SAR";
        } else {
            $uList = [];
            foreach ($unsur as $u) {
                $uList[] = "- {$u['nama_unsur']} : {$u['jumlah_personil']} Orang";
            }
            $unsurText = implode("\n", $uList);
        }

        $alutText = self::formatAlutLines($alut, '-');
        $weatherLines = self::formatWeatherLines($laporan, $ops);

        $body = <<<BODY
Hasil Ops SAR {$hariKe}:

{$hasilBody}{$korbanSection}

Unsur SAR Terlibat:
{$unsurText}

Alut dan Palsar:
{$alutText}

Kondisi Cuaca:
{$weatherLines}
BODY;

        return $header . "\n\n" . $body . "\n\n" . self::getFooterWA();
    }
}
