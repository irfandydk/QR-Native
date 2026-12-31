<?php
/**
 * QR-SAR - Artificial Intelligence (Gemini AI) API Controller
 * Kantor Pencarian dan Pertolongan (KPP) Kelas A Kendari - Basarnas
 */

declare(strict_types=1);

class AiApiController extends BaseApiController {
    private static function prepareAiRequest(): void {
        self::requireAuth();
        self::checkAiRateLimit();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Konteks form Laporan Awal untuk AI kronologi (5W+1H, termasuk data korban lengkap).
     * @return array<string,mixed>
     */
    private static function konteksKronologiDariInput(array $input): array
    {
        $detail = [];
        $rawDetail = $input['korbanDetail'] ?? [];
        if (is_array($rawDetail)) {
            foreach ($rawDetail as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $nama = trim((string)($row['nama'] ?? ''));
                if ($nama === '' || $nama === '-') {
                    continue;
                }
                $detail[] = [
                    'nama' => mb_substr($nama, 0, 120),
                    'umur' => mb_substr(trim((string)($row['umur'] ?? '')), 0, 40),
                    'jk' => mb_substr(trim((string)($row['jk'] ?? '')), 0, 40),
                    'status' => mb_substr(trim((string)($row['status'] ?? '')), 0, 60),
                    'alamat' => mb_substr(trim((string)($row['alamat'] ?? '')), 0, 200),
                ];
            }
        }
        return [
            'namaOperasi' => mb_substr(trim((string)($input['namaOperasi'] ?? '')), 0, 255),
            'jenisKejadian' => mb_substr(trim((string)($input['jenisKejadian'] ?? '')), 0, 255),
            'lokasi' => mb_substr(trim((string)($input['lokasi'] ?? '')), 0, 500),
            'waktuKejadian' => mb_substr(trim((string)($input['waktuKejadian'] ?? '')), 0, 40),
            'pelapor' => mb_substr(trim((string)($input['pelapor'] ?? '')), 0, 255),
            'waktuLapor' => mb_substr(trim((string)($input['waktuLapor'] ?? '')), 0, 40),
            'jumlahPob' => mb_substr(trim((string)($input['jumlahPob'] ?? '')), 0, 20),
            'korbanInfo' => mb_substr(trim((string)($input['korbanInfo'] ?? '')), 0, 600),
            'korbanDetail' => array_slice($detail, 0, 30),
        ];
    }

    public static function handle(string $path, string $method, array $input): bool {
        // 1. Refine Kronologi (modal Asisten AI Kronologi — Gaya 1 "Ringkas Dinas")
        if ($path === '/ai/refine-kronologi' && $method === 'POST') {
            self::prepareAiRequest();
            $raw = $input['rawDraft'] ?? ($input['draftInput'] ?? '');
            self::json(AiHelper::refineRawDraft($raw, self::konteksKronologiDariInput($input)));
            return true;
        }

        // 2. Draft Kronologi (Quick Draft AI — Gaya 1 "Ringkas Dinas")
        if ($path === '/ai/draft-kronologi' && $method === 'POST') {
            self::prepareAiRequest();
            $mode = $input['mode'] ?? 'quick_draft';
            if ($mode === 'refine_raw') {
                $raw = $input['rawDraft'] ?? ($input['draftInput'] ?? '');
                self::json(AiHelper::refineRawDraft($raw, self::konteksKronologiDariInput($input)));
                return true;
            }

            $konteks = self::konteksKronologiDariInput($input);
            $draft = $input['draftInput'] ?? '';
            self::json(AiHelper::draftKronologi($draft, $konteks['namaOperasi'], $konteks['lokasi'], $konteks['waktuKejadian'], [
                'pelapor' => $konteks['pelapor'],
                'waktuLapor' => $konteks['waktuLapor'],
                'korbanInfo' => $konteks['korbanInfo'],
                'korbanDetail' => $konteks['korbanDetail'],
                'jenisKejadian' => $konteks['jenisKejadian'],
                'jumlahPob' => $konteks['jumlahPob'],
            ]));
            return true;
        }

        // 3. Refine SITREP
        if ($path === '/ai/refine-sitrep' && $method === 'POST') {
            self::prepareAiRequest();
            $raw = $input['rawDraft'] ?? ($input['catatan'] ?? ($input['rawText'] ?? ($input['draftInput'] ?? ($input['isi_laporan'] ?? ''))));
            $hariKe = $input['hariKe'] ?? ($input['hari_ke'] ?? 'H.1');
            $nama = $input['namaOperasi'] ?? ($input['nama_operasi'] ?? '');
            self::json(AiHelper::refineSitrepRawDraft($raw, $hariKe, $nama, [
                'unsur' => $input['unsur'] ?? '',
                'alut' => $input['alut'] ?? '',
                'hasil' => $input['hasil'] ?? '',
                'kendala' => $input['kendala'] ?? ''
            ]));
            return true;
        }

        // 4. Test AI API Key Connection (Admin Only)
        if ($path === '/ai/test-key' && $method === 'POST') {
            self::requireAdmin();
            self::requireCsrf($input);
            self::checkAiRateLimit();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $keyId = trim((string)($input['key_id'] ?? ''));
            $provider = strtolower(trim((string)($input['provider'] ?? '')));
            $apiKey = trim((string)($input['api_key'] ?? ''));
            $model = trim((string)($input['model'] ?? ''));

            if ($keyId !== '') {
                $resolved = AiConfigService::resolveKeyById($keyId);
                if (!$resolved) {
                    self::error('Profil API Key tidak ditemukan atau kunci tidak dapat dibaca.', 404, 'AI_KEY_NOT_FOUND');
                }
                if ($provider === '') {
                    $provider = (string)$resolved['provider'];
                }
                if ($apiKey === '') {
                    $apiKey = (string)$resolved['api_key'];
                }
                if ($model === '') {
                    $model = (string)$resolved['model'];
                }
            }

            if ($provider === '' || $apiKey === '') {
                self::error('Provider dan API Key wajib diisi untuk pengujian koneksi.', 400, 'VALIDATION_ERROR');
            }

            self::json(AiHelper::testConnection($provider, $apiKey, $model));
            return true;
        }

        // 5. Fetch All Available Live Models for an API Key (Admin Only — supports Tier 1 / full catalog)
        if ($path === '/ai/list-models' && $method === 'POST') {
            self::requireAdmin();
            self::requireCsrf($input);
            self::checkAiRateLimit();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $keyId = trim((string)($input['key_id'] ?? ''));
            $provider = strtolower(trim((string)($input['provider'] ?? '')));
            $apiKey = trim((string)($input['api_key'] ?? ''));

            if ($keyId !== '') {
                $resolved = AiConfigService::resolveKeyById($keyId);
                if (!$resolved) {
                    self::error('Profil API Key tidak ditemukan.', 404, 'AI_KEY_NOT_FOUND');
                }
                if ($provider === '') {
                    $provider = (string)$resolved['provider'];
                }
                if ($apiKey === '') {
                    $apiKey = (string)$resolved['api_key'];
                }
            }

            if ($provider === '' || $apiKey === '') {
                self::error('Masukkan API Key atau pilih profil tersimpan terlebih dahulu untuk memuat daftar model.', 400, 'VALIDATION_ERROR');
            }

            self::json(AiHelper::listAvailableModels($provider, $apiKey));
            return true;
        }

        return false;
    }
}
