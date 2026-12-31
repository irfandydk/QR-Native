<?php
/**
 * QR-SAR - Multi-Provider AI Assistant Helper (Google Gemini & DeepSeek with Humanizer & Auto-Fallback)
 * KPP Kendari - Basarnas
 */

declare(strict_types=1);

class AiHelper {
    /**
     * Optional injectable HTTP client for deterministic CLI/unit tests.
     * Signature: function(string $url, array $headers, array $payload, int $timeout): array{http_code:int, body:string, error:string}
     *
     * @var callable|null
     */
    private static $httpClient = null;

    public static function setHttpClient(?callable $client): void {
        self::$httpClient = $client;
    }

    /**
     * Backward-compatible helper returning the active default API key (or legacy/env fallback).
     */
    public static function getApiKey(): string {
        if (class_exists('AiConfigService')) {
            $plan = AiConfigService::getExecutionPlan();
            if (!empty($plan[0]['api_key'])) {
                return (string)$plan[0]['api_key'];
            }
        }

        try {
            $db = getDB();
            $stmt = $db->query("SELECT gemini_api_key FROM AppSettings WHERE id = 1 LIMIT 1");
            $row = $stmt->fetch();
            if ($row && !empty($row['gemini_api_key'])) {
                return trim((string)$row['gemini_api_key']);
            }
        } catch (Throwable) {}

        $key = getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? '');
        return trim((string)$key);
    }

    /**
     * Clean and humanize AI output to eliminate robotic AI cliches & stray reasoning tags.
     */
    public static function cleanHumanizer(string $text): string {
        $text = trim($text);

        // Strip <think>...</think> blocks if emitted by reasoning models (e.g. deepseek-reasoner)
        $text = (string)preg_replace('/<think>.*?<\/think>\s*/is', '', $text);

        // Remove code blocks if AI wrapped output in markdown blocks
        $text = (string)preg_replace('/^```(?:json|markdown|text)?\s*/i', '', $text);
        $text = (string)preg_replace('/\s*```$/', '', $text);

        // Remove robotic conversational AI preambles
        $preambles = [
            '/^(?:tentu|tentu saja|berikut|berikut ini|halo|baik|siap)[,\s]+(?:berikut(?:\s+adalah)?)?[^\n:]*[:\n]\s*/i',
            '/^(?:kronologi(?:nya)?(?:\s+adalah)?|narasi(?:\s+kejadian)?|draf(?:\s+sitrep)?)[^\n:]*[:\n]\s*/i',
            '/^sebagai\s+(?:petugas|perwira|anggota)\s+sar[^\n:]*[:\n]\s*/i',
        ];
        foreach ($preambles as $pattern) {
            $text = (string)preg_replace($pattern, '', $text);
        }

        // Remove conversational sign-offs (only if formatted as trailing footnote or disclaimer)
        $signOffs = [
            '/\s*(?:semoga\s+membantu|demikian\s+laporan\s+ini\s+dibuat\s+oleh\s+ai|ada\s+lagi\s+yang\s+bisa\s+saya\s+bantu\??)\s*$/i',
            '/\n+(?:\*\*|\*|#+)?\s*(?:catatan|note|disclaimer)\s*:\s*.*$/is'
        ];
        foreach ($signOffs as $pattern) {
            $text = (string)preg_replace($pattern, '', $text);
        }

        // Remove excessive markdown formatting asterisks to keep natural plain operational text
        $text = (string)preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);
        $text = (string)preg_replace('/^#+\s+/m', '', $text);

        // Safeguard: Automatically fix any ungrammatical 'Pada kemarin' phrase into formal Indonesian date
        $kemarinDate = TemplateHelper::formatTanggalIndo(date('Y-m-d', strtotime('-1 day')));
        $text = (string)preg_replace('/\bPada\s+kemarin\b/i', "Pada {$kemarinDate}", $text);

        // Trim quotes and whitespace
        $text = trim($text, " \t\n\r\0\x0B\"'");

        return trim($text);
    }

    /**
     * Kontrak gaya kronologi "Ringkas Dinas" (Gaya 1) — satu sumber untuk semua jalur AI kronologi
     * (draft cepat Laporan Awal, modal Asisten AI Kronologi) agar keluaran DeepSeek & Google Gemini
     * konsisten: 1 paragraf, 3–4 kalimat, ±60–80 kata, bahasa Indonesia baku tapi wajar.
     */
    private static function kontrakGayaKronologiRingkasDinas(): string
    {
        return <<<'TXT'
KONTRAK GAYA "RINGKAS DINAS" (WAJIB DIPATUHI KETAT; BERLAKU SAMA UNTUK SEMUA MODEL AI):
1. FORMAT: satu paragraf utuh, 3 sampai 4 kalimat, total 60–80 kata (maksimal 90 kata). Tanpa judul, tanpa daftar berpoin, tanpa baris baru di tengah paragraf, tanpa markdown, tanpa tanda kutip pembuka/penutup. Langsung mulai dari kata pertama narasi dan akhiri dengan titik.
2. ISI 5W+1H (gunakan hanya fakta dari data yang diberikan; jangan mengarang):
   - Apa: jenis musibah/kejadian.
   - Siapa: korban (nama, umur, jenis kelamin, status, alamat bila ada) dan jumlah korban/POB.
   - Di mana: lokasi kejadian (sertakan koordinat bila diberikan).
   - Kapan: hari, tanggal, dan jam (WITA).
   - Mengapa: penyebab/sebab musibah bila disebutkan.
   - Bagaimana: jalannya kejadian, upaya pencarian awal keluarga/warga beserta hasilnya, lalu pelaporan/permohonan bantuan ke KPP Kendari.
   Bila salah satu unsur tidak ada pada data, lewati — dilarang menambahkan tebakan.
3. GAYA BAHASA: bahasa Indonesia baku yang wajar dan lugas (tidak kaku dan tidak bertele-tele); kalimat aktif; satu gagasan per kalimat; setiap fakta (waktu, lokasi, nama) disebut cukup sekali; tanpa kata hiasan/puitis; tanpa kata pembuka/penutup percakapan.
4. DILARANG memakai frasa klise/bertele-tele berikut: "Adapun", "Bermula dari", "Pada tanggal tersebut", "Berdasarkan informasi tersebut", "Berdasarkan uraian tersebut", "Seperti diketahui", "Perlu diketahui", "Dengan demikian", "Oleh karena itu", "Sementara itu", "yang mana", "dimana", "tak lama kemudian", "tidak lama berselang", "sehingga dapat disimpulkan".
5. WAKTU: konversi waktu relatif ("kemarin", "tadi pagi/siang/sore/malam", "dua hari lalu") menjadi tanggal resmi sesuai konteks waktu hari ini; jam informal ("jam 3 sore") menjadi "pukul 15.00 WITA".
6. CONTOH BENAR (tiru pola kepadatan & pilihan katanya, jangan salin isinya):
"Pada Selasa, 29 Desember 2026 sekitar pukul 15.00 WITA, La Bo dan Fadil memancing di Perairan Kamaru, antara Desa Talaga Baru dan Pelabuhan Ferry Kamaru. Sekitar pukul 16.00 WITA, perahu mereka terbalik; La Bo berenang ke darat dan selamat, sedangkan Fadil tenggelam dan belum ditemukan. Keluarga dan warga sudah mencari di sekitar lokasi, tetapi belum membuahkan hasil. Kejadian dilaporkan kepada KPP Kendari oleh Darwin (Ketua PAP) pada 30 Desember 2026 pukul 07.05 WITA untuk meminta bantuan operasi SAR."
7. CONTOH HINDARI (bertele-tele — jangan ditiru):
"Pada hari Selasa tanggal 29 Desember 2026 sekitar pukul 15.00 WITA, telah terjadi peristiwa kecelakaan yang dialami oleh dua orang korban yang sebelumnya melakukan kegiatan memancing di sekitar Perairan Kamaru. Adapun kronologi kejadian bermula pada saat korban bersama temannya turun memancing, kemudian pada tanggal tersebut terjadi peristiwa yang tidak diinginkan, berdasarkan informasi tersebut keluarga melakukan pencarian, dan oleh karena itu dilaporkan kepada pihak yang berwenang."
TXT;
    }

    /**
     * Kontrak gaya "Garis Waktu" (Gaya 3) untuk SITREP/LAPBANG: poin per peristiwa (4–6 baris).
     */
    private static function kontrakGayaSitrepGarisWaktu(): string
    {
        return <<<'TXT'
KONTRAK GAYA "GARIS WAKTU" (WAJIB DIPATUHI KETAT; BERLAKU SAMA UNTUK SEMUA MODEL AI):
1. FORMAT: 4 sampai 6 baris; setiap baris memuat satu peristiwa, urut dari pagi ke sore; awali dengan "• " lalu waktu, tanda pisah " — ", lalu peristiwa. Pola: "• 07.00 WITA — ..." atau bila hanya bagian hari: "• Pagi hari — ..."; sertakan tanggal di baris pertama bila tanggal diketahui, misal "• 29 Des 2026, 07.00 WITA — ...".
2. Setiap baris maksimal 20 kata, berupa frasa/kalimat pendek tanpa titik di akhir baris. Jangan menulis paragraf narasi, judul, nomor, markdown tebal, atau kalimat pembuka/penutup.
3. ISI WAJIB (pakai hanya fakta dari laporan mentah & data operasi; jangan mengarang waktu, nama, atau hasil):
   - pergerakan/penyisiran SRU atau unsur SAR beserta alutsista yang disebut;
   - tindakan pencarian & kendala cuaca/medan bila ada;
   - hasil pencarian secara tegas: NIHIL, atau korban ditemukan/dievakuasi (selamat/meninggal dunia);
   - status operasi sore hari (pencarian dihentikan sementara & dilanjutkan besok pukul 07.00 WITA, atau usulan penutupan bila seluruh korban sudah dievakuasi).
4. WAKTU: konversi waktu relatif ke tanggal resmi; jam informal ("tadi pagi jam 7") menjadi "07.00 WITA". Bila laporan mentah tidak menyebut jam, gunakan bagian hari yang wajar dari isi laporan; bila tidak ada sama sekali, tulis peristiwanya tanpa waktu.
5. GAYA BAHASA: bahasa Indonesia baku yang ringkas dan lugas, kalimat aktif, tanpa frasa klise ("adapun", "bermula dari", "dengan demikian", "tak lama kemudian", "perlu diketahui").
6. CONTOH BENAR:
• 29 Nov 2026, 07.00 WITA — Tim SAR gabungan menyisir sektor A dengan RB 214 dan drone
• 10.30 WITA — Angin kencang, penyisiran dialihkan ke sektor B
• 16.00 WITA — Hasil pencarian NIHIL; operasi dilanjutkan besok pukul 07.00 WITA
TXT;
    }

    /** Baris-baris DATA OPERASI dari konteks form untuk prompt AI (5W+1H, termasuk data korban). */
    private static function barisDataOperasi(array $d): array
    {
        $out = [];
        $tambah = static function (string $label, string $nilai) use (&$out): void {
            $nilai = trim($nilai);
            if ($nilai !== '' && $nilai !== '-') {
                $out[] = "- {$label}: {$nilai}";
            }
        };
        $waktuIndo = static function (string $v): string {
            $v = trim($v);
            if ($v === '' || $v === '-') {
                return '';
            }
            $ts = strtotime(str_replace('T', ' ', $v));
            if ($ts === false) {
                return $v;
            }
            $jam = str_replace(':', '.', TemplateHelper::formatJamWITA(date('Y-m-d H:i:s', $ts)));
            return TemplateHelper::formatTanggalIndo(date('Y-m-d', $ts)) . ' pukul ' . $jam . ' WITA';
        };
        $tambah('Nama Operasi', (string)($d['namaOperasi'] ?? ''));
        $tambah('Jenis Kejadian / Musibah', (string)($d['jenisKejadian'] ?? ''));
        $tambah('Lokasi Kejadian', (string)($d['lokasi'] ?? ''));
        $tambah('Waktu Kejadian', $waktuIndo((string)($d['waktuKejadian'] ?? '')));
        $tambah('Pelapor', (string)($d['pelapor'] ?? ''));
        $tambah('Waktu Laporan Diterima', $waktuIndo((string)($d['waktuLapor'] ?? '')));
        $tambah('Jumlah Korban / POB', (string)($d['jumlahPob'] ?? ''));
        $adaDetail = false;
        $details = $d['korbanDetail'] ?? [];
        if (is_array($details)) {
            foreach ($details as $k) {
                if (!is_array($k)) {
                    continue;
                }
                $nama = trim((string)($k['nama'] ?? ''));
                if ($nama === '' || $nama === '-') {
                    continue;
                }
                $bagian = [];
                $umur = trim((string)($k['umur'] ?? ''));
                if ($umur !== '' && $umur !== '-') {
                    $bagian[] = 'umur ' . $umur . (preg_match('/tahun|thn/i', $umur) ? '' : ' tahun');
                }
                foreach (['jk' => 'jenis kelamin', 'status' => 'status', 'alamat' => 'alamat'] as $kunci => $label) {
                    $v = trim((string)($k[$kunci] ?? ''));
                    if ($v !== '' && $v !== '-') {
                        $bagian[] = $label . ' ' . $v;
                    }
                }
                $out[] = "- Data Korban: {$nama}" . ($bagian ? ' (' . implode(', ', $bagian) . ')' : '');
                $adaDetail = true;
            }
        }
        if (!$adaDetail) {
            $tambah('Data Korban', (string)($d['korbanInfo'] ?? ''));
        }
        return $out;
    }

    /**
     * Asisten AI Kronologi (Gaya 1 "Ringkas Dinas"): menyusun ulang catatan mentah + data operasi
     * (termasuk data korban) menjadi kronologi padat 3–4 kalimat yang memenuhi 5W+1H.
     */
    public static function refineRawDraft(string $rawDraft, array $context = []): array
    {
        $rawDraft = trim($rawDraft);
        if (empty($rawDraft)) {
            return [
                'success' => false,
                'error' => 'Catatan / laporan mentah belum diisi.'
            ];
        }

        $plan = self::resolvePlan();
        if (empty($plan)) {
            return [
                'success' => true,
                'text' => $rawDraft,
                'model' => 'raw-fallback',
                'provider' => 'fallback',
                'provider_label' => 'Template Baku',
                'notice' => 'API Key AI belum disetel di Pengaturan, mengembalikan teks mentah.'
            ];
        }

        $today = date('Y-m-d');
        $hariIni = TemplateHelper::formatTanggalIndo($today);
        $kemarin = date('Y-m-d', strtotime('-1 day'));
        $hariKemarin = TemplateHelper::formatTanggalIndo($kemarin);
        $duaHariLalu = date('Y-m-d', strtotime('-2 days'));
        $hariDuaLalu = TemplateHelper::formatTanggalIndo($duaHariLalu);
        $gaya = self::kontrakGayaKronologiRingkasDinas();

        $systemInstruction = <<<INSTRUCTION
Anda adalah Perwira Komunikasi SAR di Kantor Pencarian dan Pertolongan (KPP) Kendari - Basarnas.
Tugas Anda: menyusun ulang LAPORAN MENTAH / CATATAN KASAR kejadian musibah menjadi KRONOLOGI KEJADIAN untuk Laporan Awal Operasi SAR.

KONTEKS WAKTU SAAT INI (patokan konversi waktu relatif):
- Hari ini / waktu saat ini: {$hariIni}
- Kemarin: {$hariKemarin}
- Dua hari lalu: {$hariDuaLalu}

RELEVANSI & KETUNTASAN: jadikan laporan mentah sebagai fakta utama; bila tersedia DATA OPERASI dari form, pakai untuk melengkapi 5W+1H dan jangan bertentangan dengannya; jangan pernah mengubah jenis musibah atau menambah cerita fiktif; tulis tuntas sampai selesai dan akhiri dengan titik.

{$gaya}
INSTRUCTION;

        $promptParts = [
            "LAPORAN MENTAH DARI PELAPOR:",
            "\"{$rawDraft}\""
        ];
        $dataLines = self::barisDataOperasi($context);
        if ($dataLines) {
            $promptParts[] = "";
            $promptParts[] = "DATA OPERASI DARI FORM (pelengkap 5W+1H; gunakan hanya yang relevan):";
            foreach ($dataLines as $line) {
                $promptParts[] = $line;
            }
        }
        $promptParts[] = "";
        $promptParts[] = "Susun ulang laporan mentah di atas menjadi kronologi Ringkas Dinas (1 paragraf, 3–4 kalimat, 60–80 kata) sekarang:";
        $userPrompt = implode("\n", $promptParts);

        // Token cukup longgar: model reasoning (deepseek-flash, gemini-4-helium) memakai ribuan token
        // thinking sebelum menulis jawaban; batas kecil membuat content kosong/terpotong.
        $response = self::callConfiguredAi($systemInstruction, $userPrompt, $plan, [
            'temperature' => 0.2,
            'max_output_tokens' => 16384,
            'deepseek_max_tokens' => 8192,
        ]);
        if ($response !== null && !empty($response['text'])) {
            $cleaned = self::cleanHumanizer($response['text']);
            if (!empty($cleaned)) {
                return [
                    'success' => true,
                    'text' => $cleaned,
                    'model' => $response['model'],
                    'provider' => $response['provider'],
                    'provider_label' => $response['provider_label'],
                    'key_label' => $response['key_label'],
                    'used_fallback' => $response['used_fallback'],
                ];
            }
        }

        return [
            'success' => true,
            'text' => $rawDraft,
            'model' => 'raw-fallback',
            'provider' => 'fallback',
            'provider_label' => 'Template Baku',
            'used_fallback' => true,
        ];
    }

    /**
     * Draft Kronologi Kejadian (Gaya 1 "Ringkas Dinas") untuk Laporan Awal Operasi SAR.
     */
    public static function draftKronologi(string $draftInput, string $namaOps = '', string $lokasi = '', string $waktu = '', array $extra = []): array
    {
        $formattedDate = !empty($waktu) ? TemplateHelper::formatTanggalIndo($waktu) : 'hari kejadian';
        $jamWita = !empty($waktu) ? str_replace(':', '.', TemplateHelper::formatJamWITA($waktu)) : 'pagi hari';

        $pelapor = trim((string)($extra['pelapor'] ?? ''));
        $waktuLapor = (string)($extra['waktuLapor'] ?? '');
        $korbanInfo = trim((string)($extra['korbanInfo'] ?? ''));
        $jenis = trim((string)($extra['jenisKejadian'] ?? ''));
        $jenisTeks = $jenis !== '' ? $jenis : ($namaOps !== '' ? $namaOps : 'musibah');
        $lokasiTeks = trim($lokasi) !== '' ? trim($lokasi) : 'lokasi kejadian';
        $infoMentah = trim(preg_replace('/\s+/', ' ', $draftInput) ?? '');

        $kalimat = [];
        $kalimat[] = "Pada {$formattedDate} sekitar pukul {$jamWita} WITA, terjadi {$jenisTeks} di {$lokasiTeks}.";
        if ($korbanInfo !== '') {
            $kalimat[] = "Korban: {$korbanInfo}.";
        } elseif ($infoMentah !== '' && mb_strlen($infoMentah) <= 180) {
            $kalimat[] = 'Laporan awal menyebutkan ' . rtrim($infoMentah, ". \t\n\r") . '.';
        }
        $kalimat[] = 'Upaya pencarian awal oleh keluarga dan warga setempat belum membuahkan hasil.';
        $kalimat[] = 'Kejadian telah dilaporkan kepada KPP Kendari untuk meminta bantuan operasi SAR.';
        $fallback = implode(' ', array_slice($kalimat, 0, 4));

        $plan = self::resolvePlan();
        if (empty($plan)) {
            return [
                'success' => true,
                'text' => $fallback,
                'model' => 'basarnas-official-template',
                'provider' => 'fallback',
                'provider_label' => 'Template Baku',
                'notice' => 'Disusun otomatis berdasarkan format baku operasional KPP Kendari.'
            ];
        }

        $today = date('Y-m-d');
        $hariIni = TemplateHelper::formatTanggalIndo($today);
        $kemarin = date('Y-m-d', strtotime('-1 day'));
        $hariKemarin = TemplateHelper::formatTanggalIndo($kemarin);
        $duaHariLalu = date('Y-m-d', strtotime('-2 days'));
        $hariDuaLalu = TemplateHelper::formatTanggalIndo($duaHariLalu);
        $gaya = self::kontrakGayaKronologiRingkasDinas();

        $systemInstruction = <<<INSTRUCTION
Anda adalah Perwira Komunikasi SAR di Kantor Pencarian dan Pertolongan (KPP) Kendari - Basarnas.
Tugas Anda: menyusun KRONOLOGI KEJADIAN untuk Laporan Awal Operasi SAR berdasarkan DATA OPERASI / DATA LAPANGAN yang diberikan.

KONTEKS WAKTU SAAT INI (patokan konversi waktu relatif):
- Hari ini / waktu saat ini: {$hariIni}
- Kemarin: {$hariKemarin}
- Dua hari lalu: {$hariDuaLalu}

RELEVANSI & KETUNTASAN: jadikan "Informasi Awal / Catatan Kasar" beserta seluruh DATA OPERASI (termasuk data korban) sebagai satu-satunya sumber fakta; lengkapi 5W+1H dari data yang tersedia; jangan mengubah jenis musibah atau menambah cerita yang tidak didukung data; tulis tuntas dan akhiri dengan titik.

{$gaya}
INSTRUCTION;

        $konteks = array_merge($extra, [
            'namaOperasi' => $namaOps,
            'lokasi' => $lokasi,
            'waktuKejadian' => $waktu,
            'pelapor' => $pelapor,
            'waktuLapor' => $waktuLapor,
        ]);
        $promptParts = [
            "DATA OPERASI / DATA LAPANGAN:",
            "- Informasi Awal / Catatan Kasar: " . ($infoMentah !== '' ? $infoMentah : 'Terjadi musibah dan membutuhkan bantuan SAR.')
        ];
        foreach (self::barisDataOperasi($konteks) as $line) {
            if (str_starts_with($line, '- Nama Operasi:') && trim($namaOps) === '') {
                continue;
            }
            $promptParts[] = $line;
        }
        $promptParts[] = "";
        $promptParts[] = "Tulis narasi kronologi kejadian sesuai kontrak gaya Ringkas Dinas di atas (1 paragraf, 3–4 kalimat, 60–80 kata), memenuhi 5W+1H, sekarang:";
        $userPrompt = implode("\n", $promptParts);

        // Token cukup longgar: model reasoning (deepseek-flash, gemini-4-helium) memakai ribuan token
        // thinking sebelum menulis jawaban; batas kecil membuat content kosong/terpotong.
        $response = self::callConfiguredAi($systemInstruction, $userPrompt, $plan, [
            'temperature' => 0.2,
            'max_output_tokens' => 16384,
            'deepseek_max_tokens' => 8192,
        ]);
        if ($response !== null && !empty($response['text'])) {
            $cleaned = self::cleanHumanizer($response['text']);
            if (!empty($cleaned)) {
                return [
                    'success' => true,
                    'text' => $cleaned,
                    'model' => $response['model'],
                    'provider' => $response['provider'],
                    'provider_label' => $response['provider_label'],
                    'key_label' => $response['key_label'],
                    'used_fallback' => $response['used_fallback'],
                ];
            }
        }

        return [
            'success' => true,
            'text' => $fallback,
            'model' => 'basarnas-fallback-template',
            'provider' => 'fallback',
            'provider_label' => 'Template Baku',
            'used_fallback' => true,
        ];
    }

    /**
     * Refine Raw Field Search Draft (LAPBANG/SITREP) — Gaya 3 "Garis Waktu" (poin per peristiwa).
     */
    public static function refineSitrepRawDraft(string $rawDraft, string $hariKe = 'H.1', string $namaOps = '', array $extra = []): array
    {
        $rawDraft = trim($rawDraft);
        if (empty($rawDraft)) {
            return [
                'success' => false,
                'error' => 'Catatan / laporan mentah hasil pencarian belum diisi.'
            ];
        }

        $plan = self::resolvePlan();
        if (empty($plan)) {
            return [
                'success' => true,
                'text' => $rawDraft,
                'model' => 'raw-fallback',
                'provider' => 'fallback',
                'provider_label' => 'Template Baku',
                'notice' => 'API Key AI belum disetel di Pengaturan, mengembalikan teks mentah.'
            ];
        }

        $today = date('Y-m-d');
        $hariIni = TemplateHelper::formatTanggalIndo($today);
        $kemarin = date('Y-m-d', strtotime('-1 day'));
        $hariKemarin = TemplateHelper::formatTanggalIndo($kemarin);
        $gaya = self::kontrakGayaSitrepGarisWaktu();

        $systemInstruction = <<<INSTRUCTION
Anda adalah On-Scene Commander (OSC) / Perwira Komunikasi Resmi Kantor Pencarian dan Pertolongan (KPP) Kendari - Basarnas.
Tugas Anda: menyusun ulang CATATAN MENTAH / LAPORAN LAPANGAN menjadi ringkasan hasil pencarian SITREP / LAPBANG dalam gaya "GARIS WAKTU".

KONTEKS WAKTU SAAT INI (patokan konversi waktu relatif):
- Hari ini / waktu saat ini: {$hariIni}
- Kemarin: {$hariKemarin}

RELEVANSI & KETUNTASAN: berfokus penuh pada fakta tindakan lapangan dan hasil yang ditulis pada laporan mentah pengguna; jangan menambah spekulasi atau fakta yang bertentangan; tulis ringkas dan tuntas.

{$gaya}
INSTRUCTION;

        $promptParts = [
            "DATA OPERASI:",
            "- Nama Operasi: " . ($namaOps ?: 'Operasi SAR'),
            "- Hari Operasi: " . ($hariKe ?: 'H.1')
        ];

        if (!empty($extra['hasil'])) $promptParts[] = "- Status Hasil Korban: " . $extra['hasil'];
        if (!empty($extra['unsur'])) $promptParts[] = "- Unsur SAR Terlibat: " . $extra['unsur'];
        if (!empty($extra['alut'])) $promptParts[] = "- Alutsista Digunakan: " . $extra['alut'];
        if (!empty($extra['kendala'])) $promptParts[] = "- Kendala Lapangan: " . $extra['kendala'];

        $promptParts[] = "";
        $promptParts[] = "CATATAN / LAPORAN MENTAH DARI LAPANGAN:";
        $promptParts[] = "\"{$rawDraft}\"";
        $promptParts[] = "";
        $promptParts[] = "Susun ulang catatan mentah di atas menjadi ringkasan SITREP/LAPBANG gaya Garis Waktu (4–6 baris poin waktu) sekarang:";

        $userPrompt = implode("\n", $promptParts);

        $response = self::callConfiguredAi($systemInstruction, $userPrompt, $plan, [
            'temperature' => 0.2,
            'max_output_tokens' => 16384,
            'deepseek_max_tokens' => 8192,
        ]);
        if ($response !== null && !empty($response['text'])) {
            $cleaned = self::cleanHumanizer($response['text']);
            // Normalisasi bentuk poin Garis Waktu: "- 07.00 WITA ..." / "07.00 WITA — ..." → "• 07.00 WITA — ..."
            $cleaned = (string)preg_replace('/^[-*]\s+(?=\d{1,2}[.:]\d{2}\s*WITA)/mu', '• ', $cleaned);
            $cleaned = (string)preg_replace('/^(?!•\s*)(\d{1,2}[.:]\d{2}\s*WITA\s*[—–-])/mu', '• $1', $cleaned);
            if (!empty($cleaned)) {
                return [
                    'success' => true,
                    'text' => $cleaned,
                    'model' => $response['model'],
                    'provider' => $response['provider'],
                    'provider_label' => $response['provider_label'],
                    'key_label' => $response['key_label'],
                    'used_fallback' => $response['used_fallback'],
                ];
            }
        }

        return [
            'success' => true,
            'text' => $rawDraft,
            'model' => 'raw-fallback',
            'provider' => 'fallback',
            'provider_label' => 'Template Baku',
            'used_fallback' => true,
        ];
    }

    /**
     * Uji koneksi API Key + Model tertentu secara langsung (untuk halaman Pengaturan Admin).
     */
    public static function testConnection(string $provider, string $apiKey, string $model): array {
        $provider = strtolower(trim($provider));
        $apiKey = trim($apiKey);
        $model = AiConfigService::sanitizeModel($provider, $model);

        if (!AiConfigService::isValidProvider($provider)) {
            return ['success' => false, 'error' => 'Provider AI tidak didukung.'];
        }
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'API Key kosong atau belum disimpan.'];
        }

        $t0 = microtime(true);
        $sys = 'Anda adalah asisten uji koneksi sistem QR-SAR. Balas sangat singkat.';
        $usr = 'Balas hanya dengan kata: OK';

        $res = self::dispatchSingleProvider($provider, $apiKey, $model, $sys, $usr, 12);
        $latencyMs = (int)round((microtime(true) - $t0) * 1000);

        if (!empty($res['ok']) && !empty($res['text'])) {
            return [
                'success' => true,
                'provider' => $provider,
                'provider_label' => AiConfigService::getProviderLabel($provider),
                'model' => $res['model'] ?? $model,
                'latency_ms' => $latencyMs,
                'message' => 'Koneksi berhasil (' . AiConfigService::getProviderLabel($provider) . ' / ' . ($res['model'] ?? $model) . ', ' . $latencyMs . ' ms).',
            ];
        }

        $errDetail = (string)($res['error'] ?? 'Tidak ada respons dari server AI.');
        return [
            'success' => false,
            'provider' => $provider,
            'provider_label' => AiConfigService::getProviderLabel($provider),
            'model' => $model,
            'latency_ms' => $latencyMs,
            'error' => $errDetail,
        ];
    }

    /**
     * Ambil seluruh daftar model teks yang tersedia secara live dari akun API Key pengguna (mendukung Tier 1 / penuh).
     *
     * @return array{success:bool, provider?:string, models?:array<int, array{id:string, label:string, description:string}>, source?:string, error?:string}
     */
    public static function listAvailableModels(string $provider, string $apiKey): array {
        $provider = strtolower(trim($provider));
        $apiKey = trim($apiKey);
        if (!AiConfigService::isValidProvider($provider)) {
            return ['success' => false, 'error' => 'Provider AI tidak didukung.'];
        }
        if ($apiKey === '') {
            return ['success' => false, 'error' => 'API Key kosong atau belum disimpan.'];
        }

        if ($provider === 'gemini') {
            return self::fetchGeminiModels($apiKey);
        }
        if ($provider === 'deepseek') {
            return self::fetchDeepSeekModels($apiKey);
        }

        return ['success' => false, 'error' => 'Provider AI tidak dikenali.'];
    }

    private static function fetchGeminiModels(string $apiKey): array {
        $collected = [];
        $pageToken = '';
        $maxPages = 3;

        for ($page = 0; $page < $maxPages; $page++) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200';
            if ($pageToken !== '') {
                $url .= '&pageToken=' . rawurlencode($pageToken);
            }
            $resp = self::requestJson('GET', $url, ['x-goog-api-key: ' . $apiKey], null, 15);
            if ($resp['http_code'] !== 200 || $resp['body'] === '') {
                if ($page === 0) {
                    return ['success' => false, 'error' => self::extractApiError('Gemini', $resp)];
                }
                break;
            }
            $data = json_decode($resp['body'], true);
            $rows = is_array($data['models'] ?? null) ? $data['models'] : [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $methods = is_array($row['supportedGenerationMethods'] ?? null) ? $row['supportedGenerationMethods'] : [];
                if (!in_array('generateContent', $methods, true)) {
                    continue;
                }
                $rawName = trim((string)($row['name'] ?? ''));
                $id = preg_replace('/^models\//', '', $rawName) ?? $rawName;
                if ($id === '' || self::isNonTextGeminiModel($id)) {
                    continue;
                }
                $display = trim((string)($row['displayName'] ?? $id));
                $desc = trim((string)($row['description'] ?? ''));
                $collected[$id] = [
                    'id' => $id,
                    'label' => $display !== '' ? $display : $id,
                    'description' => mb_substr($desc, 0, 140, 'UTF-8'),
                ];
            }
            $pageToken = trim((string)($data['nextPageToken'] ?? ''));
            if ($pageToken === '') {
                break;
            }
        }

        $models = array_values($collected);
        usort($models, static function (array $a, array $b): int {
            $pa = self::geminiModelSortScore($a['id']);
            $pb = self::geminiModelSortScore($b['id']);
            if ($pa !== $pb) {
                return $pb <=> $pa;
            }
            return strcmp($a['id'], $b['id']);
        });

        return [
            'success' => true,
            'provider' => 'gemini',
            'source' => 'live_api',
            'count' => count($models),
            'models' => $models,
        ];
    }

    private static function isNonTextGeminiModel(string $modelId): bool {
        $low = strtolower($modelId);
        // Hanya tampilkan model generasi teks (hindari model khusus TTS, gambar, video, embedding, audio, robotika)
        $blockedFragments = [
            'embedding', 'imagen', 'veo', 'lyria', 'aqa', 'bisection', 'learnlm',
            '-tts', '-image', 'image-generation', 'image-preview', 'native-audio',
            'robotics', 'computer-use', 'transcribe', 'deep-research', 'genie',
            'omni', 'live',
        ];
        foreach ($blockedFragments as $frag) {
            if (str_contains($low, $frag)) {
                return true;
            }
        }
        return false;
    }

    private static function geminiModelSortScore(string $modelId): int {
        $low = strtolower($modelId);
        $score = 0;
        if (str_starts_with($low, 'gemini-4')) {
            $score += 500;
        } elseif (str_starts_with($low, 'gemini-3.8')) {
            $score += 460;
        } elseif (str_starts_with($low, 'gemini-3.')) {
            $score += 420;
        } elseif (str_starts_with($low, 'gemini-3')) {
            $score += 400;
        } elseif (str_starts_with($low, 'gemini-2.5')) {
            $score += 320;
        } elseif (str_starts_with($low, 'gemini-2.0')) {
            $score += 240;
        } elseif (str_starts_with($low, 'gemini-')) {
            $score += 180;
        } elseif (str_starts_with($low, 'gemma-')) {
            $score += 80;
        }
        if (str_contains($low, 'flash') && !str_contains($low, 'lite')) {
            $score += 30;
        } elseif (str_contains($low, 'pro')) {
            $score += 25;
        } elseif (str_contains($low, 'lite')) {
            $score += 20;
        }
        if (str_contains($low, 'preview') || str_contains($low, 'exp') || preg_match('/-\d{3,4}$/', $low)) {
            $score -= 10;
        }
        return $score;
    }

    private static function fetchDeepSeekModels(string $apiKey): array {
        $url = 'https://api.deepseek.com/models';
        $resp = self::requestJson('GET', $url, ['Authorization: Bearer ' . $apiKey], null, 15);
        if ($resp['http_code'] !== 200 || $resp['body'] === '') {
            return ['success' => false, 'error' => self::extractApiError('DeepSeek', $resp)];
        }

        $data = json_decode($resp['body'], true);
        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];
        $knownLabels = AiConfigService::PROVIDERS['deepseek']['models'] ?? [];
        $models = [];
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id'])) {
                continue;
            }
            $id = trim((string)$row['id']);
            if ($id === '') {
                continue;
            }
            $models[] = [
                'id' => $id,
                'label' => $knownLabels[$id] ?? $id,
                'description' => !empty($row['owned_by']) ? 'Provider: ' . (string)$row['owned_by'] : '',
            ];
        }

        return [
            'success' => true,
            'provider' => 'deepseek',
            'source' => 'live_api',
            'count' => count($models),
            'models' => $models,
        ];
    }

    private static function resolvePlan(): array {
        if (class_exists('AiConfigService')) {
            return AiConfigService::getExecutionPlan();
        }
        $key = self::getApiKey();
        if ($key === '') {
            return [];
        }
        return [[
            'id' => 'legacy_gemini',
            'label' => 'Google Gemini',
            'provider' => 'gemini',
            'provider_label' => 'Google Gemini',
            'api_key' => $key,
            'model' => 'gemini-2.5-flash',
            'is_default' => true,
        ]];
    }

    /**
     * Eksekusi urutan rencana provider (Default terlebih dahulu, lalu fallback otomatis bila diaktifkan).
     */
    private static function callConfiguredAi(string $systemInstruction, string $userPrompt, array $plan, array $options = []): ?array {
        $timeout = isset($options['timeout']) ? max(5, (int)$options['timeout']) : 20;
        foreach ($plan as $idx => $entry) {
            $provider = strtolower((string)($entry['provider'] ?? ''));
            $apiKey = (string)($entry['api_key'] ?? '');
            $model = (string)($entry['model'] ?? '');
            if ($apiKey === '' || $provider === '') {
                continue;
            }

            $res = self::dispatchSingleProvider($provider, $apiKey, $model, $systemInstruction, $userPrompt, $timeout, $options);
            if (!empty($res['ok']) && !empty($res['text'])) {
                return [
                    'text' => (string)$res['text'],
                    'model' => (string)($res['model'] ?? $model),
                    'provider' => $provider,
                    'provider_label' => (string)($entry['provider_label'] ?? AiConfigService::getProviderLabel($provider)),
                    'key_label' => (string)($entry['label'] ?? $provider),
                    'used_fallback' => ($idx > 0),
                ];
            }

            error_log(sprintf(
                '[QR-SAR AI] Provider %s (%s / %s) failed: %s',
                $provider,
                (string)($entry['label'] ?? '-'),
                $model,
                (string)($res['error'] ?? 'unknown')
            ));
        }

        return null;
    }

    private static function dispatchSingleProvider(
        string $provider,
        string $apiKey,
        string $model,
        string $systemInstruction,
        string $userPrompt,
        int $timeout,
        array $options = []
    ): array {
        if ($provider === 'deepseek') {
            return self::callDeepSeekApi($apiKey, $model, $systemInstruction, $userPrompt, $timeout, $options);
        }
        if ($provider === 'gemini') {
            return self::callGeminiApi($apiKey, $model, $systemInstruction, $userPrompt, $timeout, $options);
        }
        return ['ok' => false, 'error' => "Provider '{$provider}' tidak dikenali."];
    }

    /**
     * Panggil Google Gemini REST API (x-goog-api-key header agar kunci tidak terpapar di URL).
     */
    private static function callGeminiApi(
        string $apiKey,
        string $modelName,
        string $systemInstruction,
        string $userPrompt,
        int $timeout = 20,
        array $options = []
    ): array {
        $modelName = trim($modelName) !== '' ? trim($modelName) : 'gemini-3.8-flash';
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelName) . ':generateContent';

        $lowerModel = strtolower($modelName);
        $maxOut = isset($options['max_output_tokens']) ? max(256, (int)$options['max_output_tokens']) : 8192;
        if (str_starts_with($lowerModel, 'gemini-2.0-') && $maxOut > 8192) {
            $maxOut = 8192;
        }
        $temp = isset($options['temperature']) ? (float)$options['temperature'] : 0.25;

        $generationConfig = [
            'temperature' => $temp,
            'topP' => 0.85,
            'maxOutputTokens' => $maxOut,
        ];
        if (!empty($options['response_mime_type'])) {
            $generationConfig['responseMimeType'] = (string)$options['response_mime_type'];
        }

        // Konfigurasi thinking aman per seri Gemini (hindari HTTP 400 pada 2.5-pro, 2.0-*, dan gemma-*)
        if (str_starts_with($lowerModel, 'gemini-2.5-flash')) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        } elseif (str_starts_with($lowerModel, 'gemini-3.') || str_starts_with($lowerModel, 'gemini-3-') || str_starts_with($lowerModel, 'gemini-4-')) {
            $generationConfig['thinkingConfig'] = ['thinkingLevel' => 'low'];
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => $generationConfig,
        ];

        $headers = [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ];

        // Model thinking (gemini-3.x/4.x) memakai sebagian maxOutputTokens untuk berpikir; bila habis
        // (finishReason MAX_TOKENS) jawaban terpotong/kosong → ulangi sekali dengan anggaran token penuh.
        $maxTry = $maxOut;
        $partial = '';
        $lastFinish = '';
        $lastResp = ['http_code' => 0, 'body' => '', 'error' => ''];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $payload['generationConfig']['maxOutputTokens'] = $maxTry;
            $resp = self::requestJson('POST', $url, $headers, $payload, $timeout);
            $lastResp = $resp;
            if ($resp['http_code'] !== 200 || $resp['body'] === '') {
                break;
            }
            $data = json_decode($resp['body'], true);
            $parts = $data['candidates'][0]['content']['parts'] ?? [];
            $chunks = [];
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    if (is_array($part) && !empty($part['text']) && empty($part['thought'])) {
                        $chunks[] = (string)$part['text'];
                    }
                }
            }
            $text = trim(implode("\n", $chunks));
            $lastFinish = (string)($data['candidates'][0]['finishReason'] ?? '');
            if ($text !== '' && $lastFinish !== 'MAX_TOKENS') {
                return [
                    'ok' => true,
                    'text' => $text,
                    'model' => (string)($data['modelVersion'] ?? $modelName),
                ];
            }
            if ($text !== '') {
                $partial = $text;
            }
            $retryCap = str_starts_with($lowerModel, 'gemini-2.0-') ? 8192 : 32768;
            if ($attempt === 0 && $lastFinish === 'MAX_TOKENS' && $maxTry < $retryCap) {
                $maxTry = min($retryCap, max(8192, $maxTry * 2));
                continue;
            }
            break;
        }
        if ($partial !== '') {
            return [
                'ok' => true,
                'text' => $partial,
                'model' => (string)($modelName),
            ];
        }
        if ($lastResp['http_code'] === 200 && $lastResp['body'] !== '') {
            return ['ok' => false, 'error' => "Respons Gemini kosong (finishReason={$lastFinish}; token habis untuk thinking — naikkan maxOutputTokens)."];
        }

        return [
            'ok' => false,
            'error' => self::extractApiError('Gemini', $lastResp),
        ];
    }

    /**
     * Panggil DeepSeek Chat Completions API (kompatibel OpenAI).
     */
    private static function callDeepSeekApi(
        string $apiKey,
        string $modelName,
        string $systemInstruction,
        string $userPrompt,
        int $timeout = 20,
        array $options = []
    ): array {
        $modelName = trim($modelName) !== '' ? trim($modelName) : 'deepseek-chat';
        $url = 'https://api.deepseek.com/chat/completions';

        // Default 8192: model reasoning seperti deepseek-flash menghabiskan ribuan token untuk
        // reasoning_content sebelum menulis content; batas kecil membuat content kosong.
        $maxTokens = isset($options['deepseek_max_tokens']) ? max(256, (int)$options['deepseek_max_tokens']) : 8192;
        $temp = isset($options['temperature']) ? (float)$options['temperature'] : 0.25;
        $isReasoner = str_contains(strtolower($modelName), 'reasoner');

        $payload = [
            'model' => $modelName,
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'max_tokens' => $maxTokens,
            'stream' => false,
        ];

        // Model reasoner (R1) dapat menolak/mengabaikan temperature & top_p
        if (!$isReasoner) {
            $payload['temperature'] = $temp;
            $payload['top_p'] = 0.85;
            if (($options['response_mime_type'] ?? '') === 'application/json') {
                $payload['response_format'] = ['type' => 'json_object'];
            }
        }

        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];

        // Model reasoning (deepseek-flash/reasoner) bisa menghabiskan max_tokens untuk reasoning_content
        // sehingga content kosong/terpotong (finish_reason=length) → ulangi sekali dengan token lebih besar.
        $maxTry = $maxTokens;
        $partial = '';
        $lastFinish = '';
        $lastReasoning = 0;
        $lastResp = ['http_code' => 0, 'body' => '', 'error' => ''];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $payload['max_tokens'] = $maxTry;
            $resp = self::requestJson('POST', $url, $headers, $payload, $timeout);
            $lastResp = $resp;
            if ($resp['http_code'] !== 200 || $resp['body'] === '') {
                break;
            }
            $data = json_decode($resp['body'], true);
            $choice = $data['choices'][0] ?? [];
            $message = $choice['message'] ?? [];
            $text = trim((string)($message['content'] ?? ''));
            $lastFinish = (string)($choice['finish_reason'] ?? '');
            $lastReasoning = strlen((string)($message['reasoning_content'] ?? ''));
            if ($text !== '' && $lastFinish !== 'length') {
                return [
                    'ok' => true,
                    'text' => $text,
                    'model' => (string)($data['model'] ?? $modelName),
                ];
            }
            if ($text !== '') {
                $partial = $text;
            }
            if ($attempt === 0 && ($lastFinish === 'length' || $text === '') && $maxTry < 16384) {
                $maxTry = min(16384, max(8192, $maxTry * 2));
                continue;
            }
            break;
        }
        if ($partial !== '') {
            return [
                'ok' => true,
                'text' => $partial,
                'model' => (string)$modelName,
            ];
        }
        if ($lastResp['http_code'] === 200 && $lastResp['body'] !== '') {
            return ['ok' => false, 'error' => "Respons DeepSeek kosong (finish_reason={$lastFinish}, reasoning={$lastReasoning} karakter; token habis untuk reasoning — naikkan max_tokens)."];
        }

        return [
            'ok' => false,
            'error' => self::extractApiError('DeepSeek', $lastResp),
        ];
    }

    /**
     * HTTP JSON transport (GET / POST) via cURL (atau mock client saat pengujian otomatis).
     *
     * @return array{http_code:int, body:string, error:string}
     */
    private static function requestJson(string $method, string $url, array $headers, ?array $payload, int $timeout): array {
        if (self::$httpClient !== null) {
            $res = (self::$httpClient)($url, $headers, $payload ?? [], $timeout, $method);
            return [
                'http_code' => (int)($res['http_code'] ?? 0),
                'body' => (string)($res['body'] ?? ''),
                'error' => (string)($res['error'] ?? ''),
            ];
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        if (strtoupper($method) === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            curl_setopt($ch, CURLOPT_HTTPGET, true);
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $res = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        unset($ch);

        return [
            'http_code' => $httpCode,
            'body' => is_string($res) ? $res : '',
            'error' => $curlErr,
        ];
    }

    private static function extractApiError(string $providerName, array $resp): string {
        $httpCode = (int)($resp['http_code'] ?? 0);
        $curlErr = trim((string)($resp['error'] ?? ''));
        $body = trim((string)($resp['body'] ?? ''));

        if ($httpCode === 0 && $curlErr !== '') {
            return "Gagal terhubung ke {$providerName}: {$curlErr}";
        }

        $parsed = $body !== '' ? json_decode($body, true) : null;
        $apiMsg = '';
        if (is_array($parsed)) {
            if (isset($parsed['error']['message']) && is_string($parsed['error']['message'])) {
                $apiMsg = trim($parsed['error']['message']);
            } elseif (isset($parsed['message']) && is_string($parsed['message'])) {
                $apiMsg = trim($parsed['message']);
            }
        }

        if ($httpCode === 401 || $httpCode === 403) {
            return "{$providerName} menolak API Key (HTTP {$httpCode})" . ($apiMsg !== '' ? ': ' . mb_substr($apiMsg, 0, 140, 'UTF-8') : '.');
        }
        if ($httpCode === 429) {
            return "Kuota {$providerName} terlampaui / Rate Limit (HTTP 429).";
        }
        if ($httpCode === 404) {
            return "Model {$providerName} tidak ditemukan (HTTP 404)" . ($apiMsg !== '' ? ': ' . mb_substr($apiMsg, 0, 140, 'UTF-8') : '.');
        }
        return "{$providerName} mengembalikan HTTP {$httpCode}" . ($apiMsg !== '' ? ': ' . mb_substr($apiMsg, 0, 160, 'UTF-8') : '.');
    }

    /**
     * Ringkasan status ketersediaan API Key AI (tanpa membocorkan rahasia) untuk badge UI.
     */
    public static function hasConfiguredAi(): array {
        $plan = self::resolvePlan();
        if (empty($plan)) {
            return ['configured' => false, 'provider' => '', 'provider_label' => '', 'model' => ''];
        }
        $first = $plan[0];
        return [
            'configured' => true,
            'provider' => (string)($first['provider'] ?? ''),
            'provider_label' => (string)($first['provider_label'] ?? ''),
            'model' => (string)($first['model'] ?? ''),
        ];
    }

    public static function isConfigured(): bool {
        return !empty(self::resolvePlan());
    }

    /**
     * Smart Parse AI untuk laporan WA Siaga SAR Khusus (Gemini/DeepSeek + fallback regex otomatis).
     */
    public static function parseSiagaKhususWa(string $rawText, array $poskos = [], ?int $lockedPoskoId = null, array $rosterHints = []): array {
        $rawText = SiagaKhususWaParserService::sanitizeRawText($rawText);
        $regexParsed = SiagaKhususWaParserService::parse($rawText, $poskos);
        if ($lockedPoskoId !== null && $lockedPoskoId > 0) {
            $regexParsed['matched_posko_id'] = $lockedPoskoId;
        }

        $plan = self::resolvePlan();
        if (empty($plan)) {
            return [
                'parsed' => $regexParsed,
                'engine' => 'regex_fallback',
                'provider_label' => 'Parser Lokal (Regex)',
                'model' => '',
                'notice' => 'API Key AI belum dikonfigurasi di Pengaturan; menggunakan parser lokal.',
            ];
        }

        $poskoCatalog = array_map(static fn(array $p): array => [
            'id_posko' => (int)$p['id_posko'],
            'nama_unit_wa' => (string)($p['nama_unit_wa'] ?? ''),
            'lokasi_default' => (string)($p['lokasi_default'] ?? ''),
            'tipe_update' => (string)($p['tipe_update'] ?? 'pelabuhan'),
        ], $poskos);

        $sysPrompt = "Anda adalah parser data operasional Basarnas KPP Kelas A Kendari. "
            . "Ekstrak teks laporan WhatsApp Siaga SAR Khusus menjadi JSON MURNI tanpa markdown atau teks pengantar.\n"
            . "ATURAN KRITIS:\n"
            . "1. matched_posko_id WAJIB dipilih berdasarkan NAMA UNIT PELAPOR di header/judul/Tempat, "
            . "JANGAN PERNAH salah memilih posko karena kota tujuan kapal/pesawat (misal laporan KN. SAR Pacitan berisi 'Tujuan: Raha-Bau' tetap milik KN. SAR Pacitan!).\n"
            . "2. Jika locked_posko_id diberikan (>0), gunakan tepat nilai itu untuk matched_posko_id.\n"
            . "3. update_mode salah satu dari: bandara, pelabuhan, terminal, wisata. Untuk objek wisata/pantai/permandian atau pemantauan kepadatan pengunjung/wisatawan tanpa manifest pesawat/kapal, gunakan update_mode: \"wisata\", update.kepadatan tepat salah satu dari \"Sepi\", \"Normal\", \"Ramai\", \"Padat\", dan update.keterangan berupa keterangan pemantauan umum (tanpa mengarang jam/waktu).\n"
            . "4. Deteksi status kehadiran pada nama personil seperti (sakit), (cuti), (izin), (dl) ke field personil_kehadiran dengan status HURUF BESAR: HADIR, SAKIT, CUTI, IZIN, DINAS_LUAR, TIDAK_HADIR.\n"
            . "5. Blok UPDATE pelabuhan multi-baris ('Kapal Berangkat :', 'Kapal Tiba :', 'Nama Kapal:', 'PNP naik : 129 Orang', 'Rute : Amolengo - Labuan') WAJIB diekstrak ke update.kapal[] dengan status 'Berangkat' atau 'Tiba' dan angka bersih tanpa kata 'Orang'.\n"
            . "6. Nama regu kadang berada di baris bawah 'Jumlah Tim :' (misal 'CHARLIE, DELTA, ECHO :') — ekstrak ke personil_regu.\n"
            . "7. Nomor lambung/seri alut (seperti 'KN. SAR PACITAN 102', 'SEARIDER KN. SAR PACITAN 102', 'RB 307', 'RB 210') WAJIB tetap di alut[].nama dengan jumlah: 1, BUKAN dijadikan nilai jumlah.\n"
            . "8. Jika waktu mulai/selesai tidak tertulis eksplisit, simpulkan waktu_mulai dari jam kegiatan pertama dan waktu_selesai dari jam kegiatan terakhir (format HH.MM).\n"
            . "9. DILARANG menggabungkan 'Amiruddin AS' / 'Amiruddin, A.S., S.Sos' (Kepala Kantor / Pengawas) dengan 'Amiruddin' / 'Amirudin' (personil USS Muna) — keduanya dua orang berbeda.\n"
            . "10. Format keluaran JSON wajib persis seperti skema:\n"
            . '{"matched_posko_id":int|null,"tanggal":"YYYY-MM-DD"|null,"tempat":"","waktu_mulai":"08.00","waktu_selesai":"16.00",'
            . '"timeline":[{"jam":"08.00","uraian":""}],"potensi":[{"instansi":"","jumlah":0}],'
            . '"personil_regu":"","personil_nama":[""],"personil_kehadiran":[{"nama":"","status":"HADIR","keterangan":""}],'
            . '"update_mode":"pelabuhan","update":{"kedatangan_pesawat":"","kedatangan_penumpang":"","keberangkatan_pesawat":"","keberangkatan_penumpang":"","extra_pesawat":"","extra_penumpang":"","narasi":"","kepadatan":"","keterangan":"","kapal":[{"nama":"","status":"Berangkat","jam":"","rute":"","naik":"","turun":"","lanjut":"","kendaraan":""}],"catatan":""},'
            . '"alut":[{"nama":"","jumlah":1,"satuan":"Unit"}],"cuaca":"Cerah","hasil_kegiatan":"","kondisi_kesehatan":"Personil PAM dalam keadaan baik dan sehat."}';

        $rosterHintsClean = array_values(array_unique(array_filter(array_map(
            static fn($nm): string => trim((string)$nm),
            $rosterHints
        ))));
        if (!empty($rosterHintsClean)) {
            $sysPrompt .= "\n11. Gunakan daftar referensi nama personil jadwal siaga (roster) untuk mencocokkan nama yang kurang lengkap, disingkat, bernomor, atau typo ke ejaan kanonik paling tepat di roster, dan JANGAN ada nama personil dobel.";
        }

        $userPrompt = "Daftar Posko Resmi:\n" . json_encode($poskoCatalog, JSON_UNESCAPED_UNICODE)
            . "\nlocked_posko_id: " . ($lockedPoskoId && $lockedPoskoId > 0 ? $lockedPoskoId : 'null')
            . (!empty($rosterHintsClean) ? "\nReferensi Nama Personil Roster:\n" . json_encode(array_slice($rosterHintsClean, 0, 200), JSON_UNESCAPED_UNICODE) : '')
            . "\n\nTeks WA:\n" . $rawText;

        // Smart Ekstrak: teks WA panjang + skema JSON besar. Model reasoning (deepseek-flash) bisa
        // memakai >4000 token thinking sebelum menulis JSON (terbukti finish_reason=length di 4096),
        // jadi anggaran token & waktu harus longgar agar tidak jatuh ke regex parser.
        $aiRes = self::callConfiguredAi($sysPrompt, $userPrompt, $plan, [
            'timeout' => 60,
            'temperature' => 0.1,
            'max_output_tokens' => 16384,
            'deepseek_max_tokens' => 8192,
            'response_mime_type' => 'application/json',
        ]);
        if (!$aiRes || empty($aiRes['text'])) {
            return [
                'parsed' => $regexParsed,
                'engine' => 'regex_fallback',
                'provider_label' => 'Fallback Regex',
                'model' => '',
                'notice' => 'Layanan AI sedang tidak merespons; hasil diisi menggunakan parser lokal.',
            ];
        }

        $clean = (string)preg_replace('/<think>.*?<\/think>\s*/is', '', (string)$aiRes['text']);
        $clean = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/im', '', $clean));
        $decoded = json_decode($clean, true);
        if (!is_array($decoded)) {
            if (preg_match('/\{[\s\S]*\}/', $clean, $jm)) {
                $decoded = json_decode($jm[0], true);
            }
        }
        if (!is_array($decoded)) {
            return [
                'parsed' => $regexParsed,
                'engine' => 'regex_fallback',
                'provider_label' => 'Fallback Regex',
                'model' => (string)($aiRes['model'] ?? ''),
                'notice' => 'Format JSON dari AI tidak terbaca; menggunakan parser lokal.',
            ];
        }

        // Non-destructive smart merge: jangan timpa ekstraksi regex yang valid dengan nilai kosong dari AI
        $merged = $regexParsed;
        $aiFiltered = array_intersect_key($decoded, $regexParsed);
        foreach (['matched_posko_id', 'tanggal', 'tempat', 'waktu_mulai', 'waktu_selesai', 'personil_regu', 'cuaca', 'hasil_kegiatan', 'kondisi_kesehatan'] as $strKey) {
            if (!array_key_exists($strKey, $aiFiltered)) {
                continue;
            }
            $aiVal = $aiFiltered[$strKey];
            if ($aiVal !== null && trim((string)$aiVal) !== '') {
                $merged[$strKey] = $aiVal;
            } elseif (empty($regexParsed[$strKey]) && $aiVal !== null) {
                $merged[$strKey] = $aiVal;
            }
        }
        foreach (['timeline', 'potensi', 'personil_nama', 'personil_kehadiran'] as $arrKey) {
            if (!empty($aiFiltered[$arrKey]) && is_array($aiFiltered[$arrKey])) {
                $merged[$arrKey] = $aiFiltered[$arrKey];
            }
        }
        // Sanitasi alut: jangan terima hasil AI yang salah memecah nomor lambung kapal/alut menjadi jumlah >= 100
        if (!empty($aiFiltered['alut']) && is_array($aiFiltered['alut'])) {
            $hasHullMisparse = false;
            foreach ($aiFiltered['alut'] as $al) {
                if (!is_array($al)) continue;
                $alNm = (string)($al['nama'] ?? '');
                $alQty = (int)($al['jumlah'] ?? 1);
                if ($alQty >= 100 && preg_match('/\b(?:KN|PACITAN|RB|RIB|RESCUE\s*BOAT|SEARIDER|SEA\s*RIDER|KM|KMP)\b/iu', $alNm)) {
                    $hasHullMisparse = true;
                    break;
                }
            }
            $regexLooksClean = !empty($regexParsed['alut']);
            if ($regexLooksClean) {
                foreach ($regexParsed['alut'] as $rl) {
                    if ((int)($rl['jumlah'] ?? 1) > 5) {
                        $regexLooksClean = false;
                        break;
                    }
                }
            }
            $merged['alut'] = ($hasHullMisparse && $regexLooksClean)
                ? $regexParsed['alut']
                : $aiFiltered['alut'];
        }

        if ($lockedPoskoId !== null && $lockedPoskoId > 0) {
            $merged['matched_posko_id'] = $lockedPoskoId;
        }
        $aiMode = (string)($aiFiltered['update_mode'] ?? '');
        $merged['update_mode'] = in_array($aiMode, SiagaKhususModel::VALID_UPDATE_MODES, true)
            ? $aiMode
            : ($regexParsed['update_mode'] ?? 'pelabuhan');
        $aiUpdate = is_array($aiFiltered['update'] ?? null) ? $aiFiltered['update'] : null;
        if ($aiUpdate !== null) {
            if ($merged['update_mode'] === 'pelabuhan') {
                $aiKapal = is_array($aiUpdate['kapal'] ?? null) ? $aiUpdate['kapal'] : [];
                $rxKapal = is_array($regexParsed['update']['kapal'] ?? null) ? $regexParsed['update']['kapal'] : [];
                if (empty($aiKapal) && !empty($rxKapal) && ($regexParsed['update_mode'] ?? '') === 'pelabuhan') {
                    $merged['update'] = $regexParsed['update'];
                } else {
                    $merged['update'] = $aiUpdate;
                }
            } elseif ($merged['update_mode'] === 'wisata') {
                $aiKepRaw = trim((string)($aiUpdate['kepadatan'] ?? ''));
                $rxKepRaw = trim((string)($regexParsed['update']['kepadatan'] ?? ''));
                $aiKet = trim((string)($aiUpdate['keterangan'] ?? ($aiUpdate['narasi'] ?? '')));
                $rxKet = trim((string)($regexParsed['update']['keterangan'] ?? ''));
                $merged['update'] = [
                    'kepadatan' => SiagaKhususModel::normalizeWisataKepadatan($aiKepRaw !== '' ? $aiKepRaw : ($rxKepRaw !== '' ? $rxKepRaw : 'Normal')),
                    'keterangan' => $aiKet !== '' ? $aiKet : $rxKet,
                ];
            } elseif ($merged['update_mode'] === 'terminal') {
                $aiNarasi = trim((string)($aiUpdate['narasi'] ?? ''));
                $rxNarasi = trim((string)($regexParsed['update']['narasi'] ?? ''));
                $merged['update'] = ($aiNarasi === '' && $rxNarasi !== '') ? $regexParsed['update'] : $aiUpdate;
            } else {
                $merged['update'] = $aiUpdate;
            }
        } else {
            $merged['update'] = $regexParsed['update'];
        }
        // Pastikan bila regex sudah mendeteksi kapal pelabuhan atau objek wisata sementara AI mengembalikan mode terminal kosong, pakai hasil regex
        if ($merged['update_mode'] === 'terminal'
            && trim((string)($merged['update']['narasi'] ?? '')) === ''
            && ($regexParsed['update_mode'] ?? '') === 'pelabuhan'
            && !empty($regexParsed['update']['kapal'])) {
            $merged['update_mode'] = 'pelabuhan';
            $merged['update'] = $regexParsed['update'];
        }
        if ($merged['update_mode'] === 'terminal'
            && trim((string)($merged['update']['narasi'] ?? '')) === ''
            && ($regexParsed['update_mode'] ?? '') === 'wisata') {
            $merged['update_mode'] = 'wisata';
            $merged['update'] = $regexParsed['update'];
        }

        return [
            'parsed' => $merged,
            'engine' => 'ai',
            'provider_label' => (string)($aiRes['provider_label'] ?? 'AI'),
            'model' => (string)($aiRes['model'] ?? ''),
            'notice' => !empty($aiRes['used_fallback']) ? 'Menggunakan API Key AI cadangan.' : '',
        ];
    }

    /**
     * Rekonsiliasi nama personil yang belum cocok / ambigu / typo terhadap daftar nama roster jadwal siaga via AI.
     *
     * @param array<int, string> $unmatchedNames
     * @param array<int, string> $rosterCandidates
     * @return array{ai_used: bool, provider_label: string, model: string, matches: array<int, array{input: string, canonical: ?string, confidence: string, reason: string}>, notice: string}
     */
    public static function reconcileSiagaKhususNames(array $unmatchedNames, array $rosterCandidates): array {
        $inputs = array_values(array_unique(array_filter(array_map(
            static fn($v): string => trim((string)$v),
            $unmatchedNames
        ))));
        $candidates = array_values(array_unique(array_filter(array_map(
            static fn($v): string => trim((string)$v),
            $rosterCandidates
        ))));

        if (empty($inputs) || empty($candidates)) {
            return [
                'ai_used' => false,
                'provider_label' => '',
                'model' => '',
                'matches' => [],
                'notice' => '',
            ];
        }

        $plan = self::resolvePlan();
        if (empty($plan)) {
            return [
                'ai_used' => false,
                'provider_label' => '',
                'model' => '',
                'matches' => [],
                'notice' => 'API Key AI belum dikonfigurasi; menggunakan pencocokan lokal.',
            ];
        }

        $sysPrompt = "Anda adalah asisten rekonsiliasi daftar hadir Siaga SAR Khusus Basarnas KPP Kelas A Kendari. "
            . "Cocokkan setiap nama input yang belum rapi (mungkin kurang lengkap, disingkat, typo, gelar akademik berbeda, atau urutan nama terbalik) "
            . "dengan SATU nama kanonik dari daftar roster resmi jika memang orang yang sama.\n"
            . "ATURAN WAJIB:\n"
            . "1. Nilai \"canonical\" HARUS persis sama (karakter demi karakter) dengan salah satu entri di daftar roster resmi, atau null bila tidak ada yang cocok.\n"
            . "2. Jangan mengarang nama baru. Jangan memaksa cocok jika hanya sama kata umum seperti 'Muh.', 'Muhammad', 'Abdul', 'La Ode', atau 'Rahman'.\n"
            . "3. DILARANG menggabungkan nama yang memiliki inisial pembeda dengan nama tanpa inisial — contoh: \"Amiruddin, A.S., S.Sos\" / \"Amiruddin AS\" (Kepala Kantor / Pengawas) dan \"Amiruddin\" / \"Amirudin\" (personil USS Muna) adalah DUA ORANG BERBEDA.\n"
            . "4. Jika nama benar-benar personil pengganti/tambahan di luar roster, isi canonical: null.\n"
            . "5. Balas JSON MURNI tanpa markdown:\n"
            . '{"matches":[{"input":"...","canonical":"...|null","confidence":"high|medium|low","reason":"ringkas"}]}';

        $userPrompt = "Daftar Roster Resmi:\n" . json_encode(array_slice($candidates, 0, 250), JSON_UNESCAPED_UNICODE)
            . "\n\nDaftar Nama Input untuk Dicocokkan:\n" . json_encode(array_slice($inputs, 0, 120), JSON_UNESCAPED_UNICODE);

        $aiRes = self::callConfiguredAi($sysPrompt, $userPrompt, $plan);
        if (!$aiRes || empty($aiRes['text'])) {
            return [
                'ai_used' => false,
                'provider_label' => '',
                'model' => '',
                'matches' => [],
                'notice' => 'Layanan AI tidak merespons; hanya pencocokan lokal yang diterapkan.',
            ];
        }

        $clean = (string)preg_replace('/<think>.*?<\/think>\s*/is', '', (string)$aiRes['text']);
        $clean = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/im', '', $clean));
        $decoded = json_decode($clean, true);
        if (!is_array($decoded) && preg_match('/\{[\s\S]*\}/', $clean, $jm)) {
            $decoded = json_decode($jm[0], true);
        }
        $rows = is_array($decoded['matches'] ?? null) ? $decoded['matches'] : [];
        $allowedMap = [];
        foreach ($candidates as $c) {
            $allowedMap[mb_strtolower($c)] = $c;
        }

        $matches = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $inp = trim((string)($row['input'] ?? ''));
            if ($inp === '') continue;
            $rawCanon = $row['canonical'] ?? null;
            $canon = null;
            if (is_string($rawCanon)) {
                $k = mb_strtolower(trim($rawCanon));
                if ($k !== '' && isset($allowedMap[$k])) {
                    $canon = $allowedMap[$k];
                }
            }
            $conf = strtolower(trim((string)($row['confidence'] ?? 'low')));
            if (!in_array($conf, ['high', 'medium', 'low'], true)) {
                $conf = 'low';
            }
            $matches[] = [
                'input' => $inp,
                'canonical' => $canon,
                'confidence' => $conf,
                'reason' => trim((string)($row['reason'] ?? '')),
            ];
        }

        return [
            'ai_used' => true,
            'provider_label' => (string)($aiRes['provider_label'] ?? 'AI'),
            'model' => (string)($aiRes['model'] ?? ''),
            'matches' => $matches,
            'notice' => !empty($aiRes['used_fallback']) ? 'Menggunakan API Key AI cadangan.' : '',
        ];
    }

    /**
     * Ekstrak teks dari PDF memakai pdftotext (jika ada) atau fallback Ghostscript (gs -sDEVICE=txtwrite).
     */
    public static function extractPdfText(string $pdfBytes): string {
        if ($pdfBytes === '') {
            return '';
        }
        $tmpPdf = tempnam(sys_get_temp_dir(), 'sk_jad_');
        if ($tmpPdf === false) {
            return '';
        }
        try {
            if (@file_put_contents($tmpPdf, $pdfBytes) === false) {
                return '';
            }
            $text = '';
            $pdftotext = trim((string)@shell_exec('command -v pdftotext 2>/dev/null'));
            if ($pdftotext !== '') {
                $text = trim((string)@shell_exec(escapeshellarg($pdftotext) . ' -layout ' . escapeshellarg($tmpPdf) . ' - 2>/dev/null'));
            }
            if ($text === '') {
                $gs = trim((string)@shell_exec('command -v gs 2>/dev/null'));
                if ($gs !== '') {
                    $text = trim((string)@shell_exec(escapeshellarg($gs) . ' -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -sOutputFile=- ' . escapeshellarg($tmpPdf) . ' 2>/dev/null'));
                }
            }
            return $text;
        } finally {
            @unlink($tmpPdf);
        }
    }

    /**
     * Normalkan output JSON impor jadwal (baik format jadwal map ringkas maupun array objek) ke skema standar.
     */
    public static function normalizeImportedScheduleData(mixed $parsed): ?array {
        if (!is_array($parsed)) {
            return null;
        }
        $rawRegus = null;
        if (isset($parsed['regus']) && is_array($parsed['regus'])) {
            $rawRegus = $parsed['regus'];
        } elseif (array_is_list($parsed)) {
            $rawRegus = $parsed;
        }
        if (empty($rawRegus)) {
            return null;
        }

        $defaultGroupNames = [
            0 => 'Pengawas, Humas dan Pilot Drone',
            1 => 'Kantor SAR Kendari',
            2 => 'KN SAR Pacitan',
            3 => 'Pos SAR Kolaka dan ABK RB 307',
            4 => 'Pos SAR BauBau dan RB 210',
            5 => 'Pos SAR Wakatobi',
            6 => 'Pos SAR Konawe Utara',
            7 => 'Unit Siaga SAR Muna',
        ];
        $skipCodes = ['', '-', 'OFF', 'LIBUR', 'L', 'NULL', 'NONE'];
        $cleanRegus = [];

        foreach ($rawRegus as $r) {
            if (!is_array($r)) {
                continue;
            }
            $namaRegu = trim((string)($r['nama_regu'] ?? ''));
            if ($namaRegu === '') {
                continue;
            }
            $grupNo = max(0, min(20, (int)($r['grup_hadir_no'] ?? 1)));
            $grupNama = trim((string)($r['grup_hadir_nama'] ?? ''));
            if ($grupNama === '') {
                $grupNama = $defaultGroupNames[$grupNo] ?? ('Unit #' . $grupNo);
            }
            $subSatuan = trim((string)($r['sub_satuan'] ?? ''));
            if ($subSatuan === '') {
                $subSatuan = $grupNama;
            }

            $anggota = [];
            $seenAng = [];
            foreach ((array)($r['anggota'] ?? []) as $ang) {
                $nm = '';
                $peran = '';
                if (is_string($ang)) {
                    $parts = array_map('trim', explode('|', $ang, 2));
                    $nm = $parts[0];
                    $peran = $parts[1] ?? '';
                } elseif (is_array($ang)) {
                    $nm = trim((string)($ang['nama'] ?? ''));
                    $peran = trim((string)($ang['peran'] ?? ''));
                }
                if ($nm === '') {
                    continue;
                }
                $ak = mb_strtolower($nm);
                if (isset($seenAng[$ak])) {
                    continue;
                }
                $seenAng[$ak] = true;
                $anggota[] = ['nama' => $nm, 'peran' => $peran];
            }

            $jadwalMap = [];
            $rawJadwal = $r['jadwal'] ?? [];
            if (is_array($rawJadwal)) {
                if (array_is_list($rawJadwal)) {
                    foreach ($rawJadwal as $jw) {
                        if (!is_array($jw)) {
                            continue;
                        }
                        $tgl = trim((string)($jw['tanggal'] ?? ''));
                        $kode = strtoupper(trim((string)($jw['kode_tugas'] ?? '')));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                            continue;
                        }
                        if (in_array($kode, $skipCodes, true)) {
                            if ($kode === '') {
                                $jadwalMap[$tgl] = 'SK';
                            }
                            continue;
                        }
                        $jadwalMap[$tgl] = $kode;
                    }
                } else {
                    foreach ($rawJadwal as $tglKey => $kodeVal) {
                        $tgl = trim((string)$tglKey);
                        $kode = strtoupper(trim((string)$kodeVal));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                            continue;
                        }
                        if (in_array($kode, $skipCodes, true)) {
                            continue;
                        }
                        $jadwalMap[$tgl] = $kode;
                    }
                }
            }

            ksort($jadwalMap);
            $jadwalList = [];
            foreach ($jadwalMap as $tgl => $kode) {
                $jadwalList[] = ['tanggal' => $tgl, 'kode_tugas' => $kode];
            }

            $cleanRegus[] = [
                'grup_hadir_no' => $grupNo,
                'grup_hadir_nama' => $grupNama,
                'sub_satuan' => $subSatuan,
                'nama_regu' => $namaRegu,
                'anggota' => $anggota,
                'jadwal' => $jadwalList,
            ];
        }

        return !empty($cleanRegus) ? ['regus' => $cleanRegus] : null;
    }

    /**
     * Impor Jadwal Siaga SAR Khusus (PDF atau teks tabel) memakai AI untuk periode mendatang.
     */
    public static function parseSiagaKhususJadwal(string $rawText, ?string $pdfBytes = null, array $poskos = [], array $periodeContext = []): array {
        $plan = self::resolvePlan();
        if (empty($plan)) {
            return ['success' => false, 'error' => 'API Key AI belum dikonfigurasi di menu Pengaturan > AI.'];
        }

        $extractedText = trim($rawText);
        $periodeHint = '';
        if (!empty($periodeContext)) {
            $pNama = trim((string)($periodeContext['nama_periode'] ?? ''));
            $pMulai = trim((string)($periodeContext['tanggal_mulai'] ?? ''));
            $pSelesai = trim((string)($periodeContext['tanggal_selesai'] ?? ''));
            if ($pMulai !== '' && $pSelesai !== '') {
                $periodeHint = "\nKonteks periode aktif: {$pNama} ({$pMulai} s.d. {$pSelesai}). Gunakan rentang tanggal ini saat menafsirkan kolom tanggal/bulan/tahun.";
            }
        }
        $poskoHint = '';
        if (!empty($poskos)) {
            $pUnits = array_values(array_unique(array_filter(array_map(
                static fn(array $pk): string => trim((string)($pk['nama_unit_wa'] ?? '')),
                $poskos
            ))));
            if (!empty($pUnits)) {
                $poskoHint = "\nUnit/Posko terdaftar: " . implode(', ', $pUnits) . '.';
            }
        }

        $sysPrompt = "Anda adalah ekstraktor jadwal piket Siaga SAR Khusus Basarnas. "
            . "Ubah data jadwal (PDF atau teks tabel) menjadi JSON MURNI ringkas (tanpa markdown/komentar):\n"
            . '{"regus":[{"grup_hadir_no":1,"grup_hadir_nama":"Kantor SAR Kendari","sub_satuan":"KPP Kendari","nama_regu":"ALFA",'
            . '"anggota":["Nama Personil",{"nama":"Nama","peran":"Pengawas"}],'
            . '"jadwal":{"2026-12-18":"SK1","2026-12-19":"SK2"}}]}' . "\n"
            . "ATURAN WAJIB:\n"
            . "1. Hanya sertakan tanggal ketika regu benar-benar bertugas (kode SK/SK1/SK2/SK3/SK4); JANGAN sertakan hari libur/kosong/OFF.\n"
            . "2. Gunakan peta ringkas {\"YYYY-MM-DD\":\"KODE\"} pada field jadwal dan string nama pada anggota bila tanpa peran khusus agar output ringkas dan tidak terpotong.\n"
            . "3. Pemetaan grup_hadir_no resmi: 0=Pengawas/Humas/Pilot Drone, 1=Kantor SAR Kendari, 2=KN SAR Pacitan, "
            . "3=Pos SAR Kolaka dan ABK RB 307, 4=Pos SAR BauBau dan RB 210, 5=Pos SAR Wakatobi, 6=Pos SAR Konawe Utara, 7=Unit Siaga SAR Muna.\n"
            . "4. PERIKSA KOLOM HEADER TANGGAL SATU PER SATU dari kiri ke kanan untuk setiap baris regu! Jangan menggeser kolom ±1 hari saat melewati sel kosong/libur. Pastikan jumlah regu bertugas per hari dan siklus piket (mis. KN SAR Pacitan 3 hari SK / 2 hari libur) konsisten sesuai tabel PDF asli.\n"
            . "5. Jaga inisial pembeda nama orang yang berbeda: misalnya \"Amiruddin, A.S., S.Sos\" (Kepala Kantor / Pengawas, grup 0) berbeda dengan \"Amirudin\" / \"Amiruddin\" (USS Muna, grup 7)."
            . $periodeHint
            . $poskoHint;

        $geminiErrors = [];
        $hasGemini = false;

        // Jika PDF diunggah dan ada key Gemini, kirim inlineData PDF langsung dengan outputTokenLimit penuh & JSON mode.
        if ($pdfBytes !== null && $pdfBytes !== '') {
            foreach ($plan as $entry) {
                if (strtolower((string)($entry['provider'] ?? '')) !== 'gemini' || empty($entry['api_key'])) {
                    continue;
                }
                $hasGemini = true;
                $model = trim((string)($entry['model'] ?? '')) ?: 'gemini-3.8-flash';
                $lowerModel = strtolower($model);
                $maxOut = str_starts_with($lowerModel, 'gemini-2.0-') ? 8192 : 65536;
                $genConfig = [
                    'temperature' => 0.1,
                    'maxOutputTokens' => $maxOut,
                    'responseMimeType' => 'application/json',
                ];
                if (str_starts_with($lowerModel, 'gemini-2.5-flash')) {
                    $genConfig['thinkingConfig'] = ['thinkingBudget' => 2048];
                } elseif (str_starts_with($lowerModel, 'gemini-3.') || str_starts_with($lowerModel, 'gemini-3-') || str_starts_with($lowerModel, 'gemini-4-')) {
                    $genConfig['thinkingConfig'] = ['thinkingLevel' => 'medium'];
                }

                $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
                $payload = [
                    'systemInstruction' => ['parts' => [['text' => $sysPrompt]]],
                    'contents' => [['role' => 'user', 'parts' => [
                        ['text' => 'Ekstrak SELURUH regu, anggota, dan tanggal tugas (kode SK/SK1/SK2/SK3/SK4) dari PDF jadwal berikut dalam JSON ringkas.' . ($extractedText !== '' ? "\nCatatan operator: {$extractedText}" : '')],
                        ['inlineData' => ['mimeType' => 'application/pdf', 'data' => base64_encode($pdfBytes)]],
                    ]]],
                    'generationConfig' => $genConfig,
                ];
                $resp = self::requestJson('POST', $url, ['Content-Type: application/json', 'x-goog-api-key: ' . $entry['api_key']], $payload, 120);
                if ($resp['http_code'] === 200 && $resp['body'] !== '') {
                    $data = json_decode($resp['body'], true);
                    $finishReason = strtoupper((string)($data['candidates'][0]['finishReason'] ?? ''));
                    $txt = '';
                    foreach (($data['candidates'][0]['content']['parts'] ?? []) as $pt) {
                        if (is_array($pt) && !empty($pt['text']) && empty($pt['thought'])) {
                            $txt .= (string)$pt['text'] . "\n";
                        }
                    }
                    $decoded = self::decodeJsonBlock($txt);
                    $normalized = self::normalizeImportedScheduleData($decoded);
                    if ($normalized !== null) {
                        return [
                            'success' => true,
                            'data' => $normalized,
                            'provider_label' => 'Google Gemini (PDF)',
                            'model' => (string)($data['modelVersion'] ?? $model),
                        ];
                    }
                    if ($finishReason === 'MAX_TOKENS') {
                        $errMsg = "Respons {$model} terpotong (finishReason: MAX_TOKENS). Coba unggah per halaman atau tempel teks sebagian jadwal.";
                    } elseif (trim($txt) === '') {
                        $errMsg = "Respons {$model} kosong" . ($finishReason !== '' ? " (finishReason: {$finishReason})" : '') . '.';
                    } else {
                        $errMsg = "Respons {$model} bukan JSON jadwal regu yang valid" . ($finishReason !== '' ? " (finishReason: {$finishReason})" : '') . '.';
                    }
                } else {
                    $errMsg = self::extractApiError("Gemini ({$model})", $resp);
                }
                $geminiErrors[] = $errMsg;
                error_log('[QR-SAR AI] Import Jadwal PDF gagal: ' . $errMsg);
            }

            if ($extractedText === '') {
                $hasMaxTokens = false;
                foreach ($geminiErrors as $gErr) {
                    if (str_contains($gErr, 'MAX_TOKENS')) {
                        $hasMaxTokens = true;
                        break;
                    }
                }
                if ($hasMaxTokens) {
                    return ['success' => false, 'error' => 'Gemini gagal membaca PDF jadwal: ' . implode(' | ', $geminiErrors)];
                }
                $extractedText = self::extractPdfText($pdfBytes);
            }
        }

        if ($extractedText === '') {
            if (!empty($geminiErrors)) {
                return ['success' => false, 'error' => 'Gemini gagal membaca PDF jadwal: ' . implode(' | ', $geminiErrors)];
            }
            if (!$hasGemini) {
                return ['success' => false, 'error' => 'PDF tidak dapat diekstrak menjadi teks di server ini. Tambahkan API Key Gemini di Pengaturan > AI atau tempel teks/tabel jadwal.'];
            }
            return ['success' => false, 'error' => 'Teks jadwal kosong atau PDF tidak dapat dibaca otomatis.'];
        }

        $aiRes = self::callConfiguredAi($sysPrompt, "Teks/Tabel Jadwal:\n" . $extractedText, $plan, [
            'timeout' => 120,
            'max_output_tokens' => 65536,
            'deepseek_max_tokens' => 8192,
            'response_mime_type' => 'application/json',
            'temperature' => 0.1,
        ]);
        if (!$aiRes || empty($aiRes['text'])) {
            $extra = !empty($geminiErrors) ? ' (' . implode(' | ', $geminiErrors) . ')' : '';
            return ['success' => false, 'error' => 'Layanan AI gagal memproses jadwal.' . $extra];
        }
        $normalized = self::normalizeImportedScheduleData(self::decodeJsonBlock((string)$aiRes['text']));
        if ($normalized === null) {
            return ['success' => false, 'error' => 'AI tidak mengembalikan struktur jadwal regu yang valid.'];
        }
        return [
            'success' => true,
            'data' => $normalized,
            'provider_label' => (string)($aiRes['provider_label'] ?? 'AI'),
            'model' => (string)($aiRes['model'] ?? ''),
        ];
    }

    private static function decodeJsonBlock(string $raw): ?array {
        $clean = (string)preg_replace('/<think>.*?<\/think>\s*/is', '', $raw);
        $clean = trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/im', '', $clean));
        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        if (preg_match('/\{[\s\S]*\}/', $clean, $jm)) {
            $decoded = json_decode($jm[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }
}
