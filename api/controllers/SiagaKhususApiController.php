<?php
/**
 * QR-SAR - REST API Controller Modul Siaga SAR Khusus
 */

declare(strict_types=1);

class SiagaKhususApiController extends BaseApiController {
    public static function handle(string $path, string $method, array $input): bool {
        if ($path === '/siaga-khusus/dashboard' && $method === 'GET') {
            self::dashboard();
            return true;
        }
        if ($path === '/siaga-khusus/periode' && $method === 'POST') {
            self::savePeriode($input);
            return true;
        }
        if ($path === '/siaga-khusus/posko' && $method === 'POST') {
            self::savePosko($input);
            return true;
        }
        if (preg_match('#^/siaga-khusus/posko/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::deletePosko((int)$m[1]);
            return true;
        }
        if ($path === '/siaga-khusus/parse-wa' && $method === 'POST') {
            self::parseWa($input);
            return true;
        }
        if ($path === '/siaga-khusus/laporan' && $method === 'POST') {
            self::saveLaporan($input);
            return true;
        }
        if (preg_match('#^/siaga-khusus/laporan/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::deleteLaporan((int)$m[1]);
            return true;
        }
        if ($path === '/siaga-khusus/laporan/copy-prev' && $method === 'POST') {
            self::copyPrev($input);
            return true;
        }
        if ($path === '/siaga-khusus/upload-kolase' && $method === 'POST') {
            self::uploadKolase();
            return true;
        }
        if ($path === '/siaga-khusus/studio-kolase' && $method === 'GET') {
            self::studioKolase();
            return true;
        }
        if ($path === '/siaga-khusus/dokumen/draft' && $method === 'POST') {
            self::saveDraft($input);
            return true;
        }
        if ($path === '/siaga-khusus/dokumen/dokumentasi' && $method === 'POST') {
            self::manageDokumenDokumentasi($input);
            return true;
        }
        if ($path === '/siaga-khusus/dokumen/publish' && $method === 'POST') {
            self::publishDokumen($input);
            return true;
        }
        if (preg_match('#^/siaga-khusus/dokumen/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::deletePublishedDokumen((int)$m[1]);
            return true;
        }
        if ($path === '/siaga-khusus/kehadiran' && $method === 'GET') {
            self::getKehadiran();
            return true;
        }
        if ($path === '/siaga-khusus/kehadiran' && $method === 'POST') {
            self::saveKehadiran($input);
            return true;
        }
        if ($path === '/siaga-khusus/kehadiran/reconcile-ai' && $method === 'POST') {
            self::reconcileKehadiranAi($input);
            return true;
        }
        if ($path === '/siaga-khusus/kehadiran/add' && $method === 'POST') {
            self::addKehadiranPerson($input);
            return true;
        }
        if ($path === '/siaga-khusus/kehadiran/delete' && $method === 'POST') {
            self::deleteKehadiranPersons($input);
            return true;
        }
        if ($path === '/siaga-khusus/jadwal' && $method === 'GET') {
            self::getJadwal();
            return true;
        }
        if ($path === '/siaga-khusus/jadwal/regu' && $method === 'POST') {
            self::saveRegu($input);
            return true;
        }
        if (preg_match('#^/siaga-khusus/jadwal/regu/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::deleteRegu((int)$m[1]);
            return true;
        }
        if ($path === '/siaga-khusus/jadwal/cells' && $method === 'POST') {
            self::saveJadwalCells($input);
            return true;
        }
        if ($path === '/siaga-khusus/jadwal/import-ai' && $method === 'POST') {
            self::importJadwalAi($input);
            return true;
        }
        if ($path === '/siaga-khusus/jadwal/apply-import' && $method === 'POST') {
            self::applyImportedJadwal($input);
            return true;
        }
        return false;
    }

    private static function dashboard(): void {
        self::requireAuth();
        $idPeriode = (int)($_GET['id_periode'] ?? 0);
        $rawTanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        $tanggal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTanggal) ? $rawTanggal : date('Y-m-d');
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            self::error('Periode tidak ditemukan.', 404);
        }
        $dateClamped = false;
        if (!SiagaKhususModel::isDateInPeriode($periode, $tanggal)) {
            $tanggal = SiagaKhususModel::clampDateToPeriode($periode, $tanggal);
            $dateClamped = true;
        }
        $poskos = SiagaKhususModel::getPoskos($idPeriode, true);
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $waGabungan = SiagaKhususComposerService::formatWaGabungan($periode, $tanggal, $poskos, $allLaporan);
        $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
        $terbit = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tanggal);

        $waUnits = [];
        foreach ($allLaporan as $lap) {
            foreach ($poskos as $p) {
                if ((int)$p['id_posko'] === (int)$lap['id_posko']) {
                    $waUnits[(int)$lap['id_laporan']] = SiagaKhususComposerService::formatWaUnit($periode, $p, $lap);
                    break;
                }
            }
        }

        self::json([
            'periode' => $periode,
            'tanggal' => $tanggal,
            'date_clamped' => $dateClamped,
            'label_hari' => SiagaKhususComposerService::hitungLabelHari($tanggal, $periode['tanggal_puncak'] ?? null, (string)$periode['tanggal_mulai']),
            'poskos' => $poskos,
            'laporan' => $allLaporan,
            'wa_units' => $waUnits,
            'wa_gabungan' => $waGabungan,
            'doc_preview' => $doc,
            'terbit' => $terbit ? ['versi' => (int)$terbit['versi'], 'token' => $terbit['token']] : null,
        ]);
    }

    private static function savePeriode(array $input): void {
        self::requireAuth();
        try {
            $user = AuthHelper::getCurrentUser();
            $id = SiagaKhususModel::savePeriode($input, (string)($user['id'] ?? $user['username'] ?? ''));
            self::json(['id_periode' => $id, 'periode' => SiagaKhususModel::getPeriodeById($id)]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan periode: ' . $e->getMessage(), 500);
        }
    }

    private static function savePosko(array $input): void {
        self::requireAuth();
        try {
            $id = SiagaKhususModel::savePosko($input);
            self::json(['id_posko' => $id]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan posko: ' . $e->getMessage(), 500);
        }
    }

    private static function deletePosko(int $idPosko): void {
        self::requireAuth();
        $ok = SiagaKhususModel::deletePosko($idPosko);
        self::json(['deleted' => $ok]);
    }

    private static function parseWa(array $input): void {
        self::requireAuth();
        $rawText = trim((string)($input['raw_text'] ?? ''));
        if ($rawText === '') {
            self::error('Tempelkan teks laporan WA terlebih dahulu.', 400);
        }
        $idPeriode = (int)($input['id_periode'] ?? 0);
        $tanggal = trim((string)($input['tanggal'] ?? date('Y-m-d')));
        $mode = strtolower(trim((string)($input['mode'] ?? 'regex')));
        $lockedPoskoId = !empty($input['locked_posko_id']) ? (int)$input['locked_posko_id'] : null;
        $poskos = $idPeriode > 0 ? SiagaKhususModel::getPoskos($idPeriode, true) : [];
        $rosterCandidates = ($idPeriode > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) && class_exists('SiagaKhususJadwalService'))
            ? SiagaKhususJadwalService::buildRosterCandidates($idPeriode, $tanggal)
            : [];
        $rosterHints = array_values(array_unique(array_map(
            static fn(array $c): string => (string)$c['nama'],
            $rosterCandidates
        )));

        $canonicalizeParsedPersonil = static function (array $parsed) use ($rosterCandidates, $lockedPoskoId): array {
            $matchedCount = 0;
            $rawList = is_array($parsed['personil_kehadiran'] ?? null) ? $parsed['personil_kehadiran'] : [];
            if (empty($rawList) && is_array($parsed['personil_nama'] ?? null)) {
                foreach ($parsed['personil_nama'] as $nm) {
                    $rawList[] = ['nama' => (string)$nm, 'status' => 'HADIR', 'keterangan' => ''];
                }
            }
            if (empty($rawList)) {
                $parsed['personil_matched_count'] = 0;
                return $parsed;
            }
            $prefGrup = null;
            $targetPoskoId = ($lockedPoskoId !== null && $lockedPoskoId > 0)
                ? $lockedPoskoId
                : (int)($parsed['matched_posko_id'] ?? 0);
            if ($targetPoskoId > 0) {
                foreach ($rosterCandidates as $rc) {
                    if ((int)($rc['id_posko'] ?? 0) === $targetPoskoId && isset($rc['grup_hadir_no'])) {
                        $prefGrup = (int)$rc['grup_hadir_no'];
                        break;
                    }
                }
            }
            $seen = [];
            $cleanNama = [];
            $cleanKehadiran = [];
            foreach ($rawList as $pk) {
                if (!is_array($pk)) continue;
                $rawNm = SiagaKhususJadwalService::cleanDisplayName((string)($pk['nama'] ?? ''));
                if ($rawNm === '') continue;
                $st = strtoupper(trim((string)($pk['status'] ?? 'HADIR')));
                if (!in_array($st, SiagaKhususJadwalService::VALID_STATUS, true)) $st = 'HADIR';
                $ket = trim((string)($pk['keterangan'] ?? ''));
                $finalNm = $rawNm;
                if (!empty($rosterCandidates)) {
                    $m = SiagaKhususJadwalService::matchCanonicalPerson($rawNm, $rosterCandidates, $prefGrup);
                    if ($m !== null) {
                        $candNm = (string)$m['candidate']['nama'];
                        if (mb_strtolower($candNm) !== mb_strtolower($rawNm)) {
                            $matchedCount++;
                        }
                        $finalNm = $candNm;
                    }
                }
                $key = mb_strtolower($finalNm);
                if (isset($seen[$key])) {
                    $idx = $seen[$key];
                    if ($cleanKehadiran[$idx]['status'] === 'HADIR' && $st !== 'HADIR') {
                        $cleanKehadiran[$idx]['status'] = $st;
                        $cleanKehadiran[$idx]['keterangan'] = $ket;
                        $cleanNama[$idx] = $ket !== '' ? "{$finalNm} ({$ket})" : $finalNm;
                    }
                    continue;
                }
                $seen[$key] = count($cleanKehadiran);
                $cleanKehadiran[] = ['nama' => $finalNm, 'status' => $st, 'keterangan' => $st !== 'HADIR' ? $ket : ''];
                $cleanNama[] = $st !== 'HADIR' && $ket !== '' ? "{$finalNm} ({$ket})" : $finalNm;
            }
            $parsed['personil_nama'] = $cleanNama;
            $parsed['personil_kehadiran'] = $cleanKehadiran;
            $parsed['personil_matched_count'] = $matchedCount;
            return $parsed;
        };

        $periodeObj = $idPeriode > 0 ? SiagaKhususModel::getPeriodeById($idPeriode) : null;
        $annotateParsedRange = static function (array $payload) use ($periodeObj): array {
            if ($periodeObj) {
                $pTgl = trim((string)($payload['parsed']['tanggal'] ?? ''));
                $payload['periode_range'] = [
                    'min' => (string)($periodeObj['tanggal_mulai'] ?? ''),
                    'max' => (string)($periodeObj['tanggal_selesai'] ?? ''),
                ];
                if ($pTgl !== '' && !SiagaKhususModel::isDateInPeriode($periodeObj, $pTgl)) {
                    $payload['parsed_date_out_of_range'] = true;
                }
            }
            return $payload;
        };

        if ($mode === 'ai') {
            self::checkAiRateLimit();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $aiRes = AiHelper::parseSiagaKhususWa($rawText, $poskos, $lockedPoskoId, $rosterHints);
            $aiRes['parsed'] = $canonicalizeParsedPersonil((array)($aiRes['parsed'] ?? []));
            $aiRes['personil_matched_count'] = (int)($aiRes['parsed']['personil_matched_count'] ?? 0);
            self::json($annotateParsedRange($aiRes));
            return;
        }

        $parsed = SiagaKhususWaParserService::parse($rawText, $poskos);
        if ($lockedPoskoId !== null && $lockedPoskoId > 0) {
            $parsed['matched_posko_id'] = $lockedPoskoId;
        }
        $parsed = $canonicalizeParsedPersonil($parsed);
        self::json($annotateParsedRange([
            'parsed' => $parsed,
            'engine' => 'regex',
            'provider_label' => 'Parser Lokal (Regex)',
            'model' => '',
            'personil_matched_count' => (int)($parsed['personil_matched_count'] ?? 0),
            'notice' => '',
        ]));
    }

    public static function checkMutationRestriction(string $action, array $ctx = [], ?bool $isAdmin = null, ?string $today = null): ?string {
        if ($action === 'delete_published_doc') {
            return SiagaKhususModel::canDeletePublishedDocument($isAdmin)
                ? null
                : 'Akses ditolak: Hanya administrator yang dapat menghapus dokumen Siaga SAR Khusus yang telah terbit.';
        }

        $dailyActions = [
            'save_laporan',
            'delete_laporan',
            'save_draft',
            'publish_dokumen',
            'manage_dokumentasi',
            'save_kehadiran',
            'reconcile_kehadiran',
            'add_kehadiran',
            'delete_kehadiran',
        ];
        if (!in_array($action, $dailyActions, true)) {
            return null;
        }

        $label = trim((string)($ctx['label'] ?? 'data laporan'));
        foreach (['existing_tanggal', 'tanggal'] as $dateKey) {
            $tgl = trim((string)($ctx[$dateKey] ?? ''));
            if ($tgl === '' || !preg_match('/^\d{4}-\d{2}-\d{2}\z/', $tgl)) {
                continue;
            }
            if (!SiagaKhususModel::canModifyDate($tgl, $isAdmin, $today)) {
                return "Akses ditolak: Akun selain administrator tidak dapat mengubah atau menghapus {$label} pada hari yang sudah berlalu ({$tgl}).";
            }
        }
        return null;
    }

    private static function enforceMutationAccess(string $action, array $ctx = []): void {
        $reason = self::checkMutationRestriction($action, $ctx);
        if ($reason !== null) {
            self::error($reason, 403, 'FORBIDDEN');
        }
    }

    private static function saveLaporan(array $input): void {
        self::requireAuth();
        try {
            $id = (int)($input['id_laporan'] ?? 0);
            $existing = $id > 0 ? SiagaKhususModel::getLaporanById($id) : null;
            self::enforceMutationAccess('save_laporan', [
                'tanggal' => trim((string)($input['tanggal'] ?? '')),
                'existing_tanggal' => (string)($existing['tanggal'] ?? ''),
                'label' => 'laporan regu',
            ]);
            $user = AuthHelper::getCurrentUser();
            $id = SiagaKhususModel::saveLaporan($input, (string)($user['id'] ?? $user['username'] ?? ''));
            $laporan = SiagaKhususModel::getLaporanById($id);
            $periode = SiagaKhususModel::getPeriodeById((int)$laporan['id_periode']);
            $poskos = SiagaKhususModel::getPoskos((int)$laporan['id_periode'], true);
            $waUnit = '';
            foreach ($poskos as $p) {
                if ((int)$p['id_posko'] === (int)$laporan['id_posko']) {
                    $waUnit = SiagaKhususComposerService::formatWaUnit($periode, $p, $laporan);
                    break;
                }
            }
            // Sinkronisasi otomatis status kehadiran dari daftar personil laporan shift (mis. sakit/cuti/izin)
            $kehadiranSync = [];
            if (is_array($input['personil_kehadiran'] ?? null) && !empty($input['personil_kehadiran'])) {
                $kehadiranSync = $input['personil_kehadiran'];
            } else {
                foreach (($laporan['personil_nama'] ?? []) as $nmRaw) {
                    $nmRaw = trim((string)$nmRaw);
                    if ($nmRaw === '') continue;
                    $st = 'HADIR';
                    $ket = '';
                    $nm = $nmRaw;
                    if (preg_match('/^(.*?)\s*\(([^)]+)\)\s*$/u', $nmRaw, $sm)) {
                        $nm = trim($sm[1]);
                        $note = strtolower(trim($sm[2]));
                        $ket = trim($sm[2]);
                        if (str_contains($note, 'sakit')) $st = 'SAKIT';
                        elseif (str_contains($note, 'cuti')) $st = 'CUTI';
                        elseif (str_contains($note, 'izin') || str_contains($note, 'ijin')) $st = 'IZIN';
                        elseif (str_contains($note, 'dinas') || $note === 'dl') $st = 'DINAS_LUAR';
                    }
                    $kehadiranSync[] = ['nama' => $nm, 'status' => $st, 'keterangan' => $ket];
                }
            }
            if (!empty($kehadiranSync) && class_exists('SiagaKhususJadwalService')) {
                try {
                    SiagaKhususJadwalService::syncAttendanceFromLaporan(
                        (int)$laporan['id_periode'],
                        (int)$laporan['id_posko'],
                        (string)$laporan['tanggal'],
                        $kehadiranSync
                    );
                } catch (Throwable) {
                    // Non-fatal: jangan gagalkan penyimpanan laporan shift bila roster belum diisi
                }
            }

            if (class_exists('AuditHelper')) {
                AuditHelper::log('SIAGA_KHUSUS_SAVE', "Menyimpan laporan shift Siaga Khusus #{$id} ({$laporan['tanggal']})", 'SiagaKhususLaporan', (string)$id);
            }
            self::json(['id_laporan' => $id, 'laporan' => $laporan, 'wa_unit' => $waUnit]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan laporan shift: ' . $e->getMessage(), 500);
        }
    }

    private static function deleteLaporan(int $idLaporan): void {
        self::requireAuth();
        $existing = $idLaporan > 0 ? SiagaKhususModel::getLaporanById($idLaporan) : null;
        if ($existing) {
            self::enforceMutationAccess('delete_laporan', [
                'existing_tanggal' => (string)($existing['tanggal'] ?? ''),
                'label' => 'laporan regu',
            ]);
        }
        $ok = SiagaKhususModel::deleteLaporan($idLaporan);
        self::json(['deleted' => $ok]);
    }

    private static function copyPrev(array $input): void {
        self::requireAuth();
        $idPeriode = (int)($input['id_periode'] ?? 0);
        $idPosko = (int)($input['id_posko'] ?? 0);
        $tanggal = trim((string)($input['tanggal'] ?? date('Y-m-d')));
        $prev = SiagaKhususModel::getLatestPreviousLaporan($idPeriode, $idPosko, $tanggal);
        if (!$prev) {
            self::error('Belum ada laporan hari sebelumnya untuk posko ini.', 404);
        }
        self::json(['laporan' => $prev]);
    }

    private static function uploadKolase(): void {
        self::requireAuth();
        try {
            if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
                throw new InvalidArgumentException('Berkas gambar kolase (field file) wajib diunggah.');
            }
            $saved = SiagaKhususModel::storeKolaseUpload($_FILES['file']);
            self::json(['file' => $saved]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal mengunggah kolase: ' . $e->getMessage(), 500);
        }
    }

    private static function studioKolase(): void {
        self::requireAuth();
        self::json(['items' => SiagaKhususModel::getStudioDokumentasiOptions(null)]);
    }

    private static function manageDokumenDokumentasi(array $input): void {
        self::requireAuth();
        try {
            $user = AuthHelper::getCurrentUser();
            $userId = (string)($user['id'] ?? $user['username'] ?? '');
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            $idPosko = (int)($input['id_posko'] ?? 0);
            $idLaporan = !empty($input['id_laporan']) ? (int)$input['id_laporan'] : null;
            $existingLap = ($idLaporan !== null && $idLaporan > 0) ? SiagaKhususModel::getLaporanById($idLaporan) : null;
            self::enforceMutationAccess('manage_dokumentasi', [
                'tanggal' => $tanggal,
                'existing_tanggal' => (string)($existingLap['tanggal'] ?? ''),
                'label' => 'dokumentasi laporan',
            ]);
            $op = strtolower(trim((string)($input['op'] ?? 'attach')));

            $res = SiagaKhususModel::manageLaporanDokumentasi(
                $idPeriode,
                $tanggal,
                $idPosko,
                $idLaporan,
                $op,
                [
                    'path' => (string)($input['path'] ?? ''),
                    'lokasi' => $input['lokasi'] ?? '',
                    'judul' => $input['judul'] ?? '',
                    'source' => (string)($input['source'] ?? 'upload'),
                ],
                $userId
            );

            if (class_exists('AuditHelper')) {
                AuditHelper::log('SIAGA_KHUSUS_DOK_MEDIA', "Aksi dokumentasi '{$op}' pada shift #{$res['id_laporan']} posko #{$idPosko} ({$tanggal})", 'SiagaKhususLaporan', (string)$res['id_laporan']);
            }

            $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
            self::json([
                'id_laporan' => $res['id_laporan'],
                'id_posko' => $res['id_posko'],
                'dokumentasi' => $res['dokumentasi'],
                'bagian_d' => $doc['bagian_d'] ?? [],
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal memperbarui dokumentasi dokumen: ' . $e->getMessage(), 500);
        }
    }

    private static function saveDraft(array $input): void {
        self::requireAuth();
        try {
            $user = AuthHelper::getCurrentUser();
            $userId = (string)($user['id'] ?? $user['username'] ?? '');
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            $expectedRev = (int)($input['rev'] ?? 0);
            if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                throw new InvalidArgumentException('Parameter periode/tanggal tidak valid.');
            }
            self::enforceMutationAccess('save_draft', [
                'tanggal' => $tanggal,
                'label' => 'draf dokumen dan laporan',
            ]);

            $syncedPoskos = [];
            $waGabungan = null;
            if (!empty($input['inline_edits']) && is_array($input['inline_edits'])) {
                $syncRes = SiagaKhususComposerService::applyInlineDocumentEdits($idPeriode, $tanggal, $input['inline_edits'], $userId);
                $syncedPoskos = $syncRes['synced_posko_ids'];
                $waGabungan = $syncRes['wa_gabungan'];
            }

            $patch = [
                'sections' => is_array($input['sections'] ?? null) ? $input['sections'] : [],
                'siaga_khusus_map' => is_array($input['siaga_khusus_map'] ?? null) ? $input['siaga_khusus_map'] : [],
            ];
            if (array_key_exists('styles', $input) && is_array($input['styles'])) {
                $patch['styles'] = $input['styles'];
            }
            $newRev = SiagaKhususDokumenModel::saveDraft($idPeriode, $tanggal, $patch, $expectedRev);
            if ($newRev === null) {
                self::error('Draf telah diperbarui sesi lain. Muat ulang halaman sebelum menyimpan.', 409, 'DRAFT_CONFLICT');
            }
            self::json([
                'rev' => $newRev,
                'synced_poskos' => $syncedPoskos,
                'wa_gabungan' => $waGabungan,
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan draf dokumen: ' . $e->getMessage(), 500);
        }
    }

    private static function getKehadiran(): void {
        self::requireAuth();
        $idPeriode = (int)($_GET['id_periode'] ?? 0);
        $rawTanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        $tanggal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTanggal) ? $rawTanggal : date('Y-m-d');
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            self::error('Periode tidak ditemukan.', 404);
        }
        if (!SiagaKhususModel::isDateInPeriode($periode, $tanggal)) {
            $tanggal = SiagaKhususModel::clampDateToPeriode($periode, $tanggal);
        }
        $daily = SiagaKhususJadwalService::getDailyAttendance($idPeriode, $tanggal);
        $wa = SiagaKhususJadwalService::formatWaKehadiran($periode, $tanggal, $daily);
        self::json(['kehadiran' => $daily, 'wa_kehadiran' => $wa]);
    }

    private static function saveKehadiran(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            self::enforceMutationAccess('save_kehadiran', [
                'tanggal' => $tanggal,
                'label' => 'daftar hadir',
            ]);
            $items = is_array($input['items'] ?? null) ? $input['items'] : [];
            $periode = SiagaKhususModel::getPeriodeById($idPeriode);
            if (!$periode) {
                self::error('Periode tidak ditemukan.', 404);
            }
            $saved = SiagaKhususJadwalService::saveAttendanceBulk($idPeriode, $tanggal, $items);
            $daily = SiagaKhususJadwalService::getDailyAttendance($idPeriode, $tanggal);
            $wa = SiagaKhususJadwalService::formatWaKehadiran($periode, $tanggal, $daily);
            self::json(['saved' => $saved, 'kehadiran' => $daily, 'wa_kehadiran' => $wa]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan daftar hadir: ' . $e->getMessage(), 500);
        }
    }

    private static function reconcileKehadiranAi(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                self::error('Periode dan tanggal wajib valid.', 400);
            }
            self::enforceMutationAccess('reconcile_kehadiran', [
                'tanggal' => $tanggal,
                'label' => 'daftar hadir',
            ]);
            if (class_exists('AiHelper') && AiHelper::isConfigured()) {
                self::checkAiRateLimit();
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
            }
            $res = SiagaKhususJadwalService::reconcileAttendanceWithAi($idPeriode, $tanggal);
            self::json($res);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal merapikan & mencocokkan daftar hadir: ' . $e->getMessage(), 500);
        }
    }

    private static function addKehadiranPerson(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            self::enforceMutationAccess('add_kehadiran', [
                'tanggal' => $tanggal,
                'label' => 'daftar hadir',
            ]);
            if (is_array($input['items'] ?? null) && !empty($input['items'])) {
                $res = SiagaKhususJadwalService::addManualAttendanceBulk($idPeriode, $tanggal, $input['items']);
                if (class_exists('AuditHelper')) {
                    AuditHelper::log(
                        'SIAGA_KHUSUS_KEHADIRAN_ADD',
                        "Menambah {$res['added_count']} personil daftar hadir tanggal {$tanggal}",
                        'SiagaKhususKehadiran',
                        $idPeriode . ':' . $tanggal
                    );
                }
                self::json($res);
                return;
            }
            $res = SiagaKhususJadwalService::addManualAttendancePerson($idPeriode, $tanggal, $input);
            if (class_exists('AuditHelper')) {
                AuditHelper::log(
                    'SIAGA_KHUSUS_KEHADIRAN_ADD',
                    "Menambah personil daftar hadir '{$res['added']}' (grup {$res['grup_hadir_no']}) tanggal {$tanggal}",
                    'SiagaKhususKehadiran',
                    $idPeriode . ':' . $tanggal
                );
            }
            self::json($res);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menambahkan personil daftar hadir: ' . $e->getMessage(), 500);
        }
    }

    private static function deleteKehadiranPersons(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            self::enforceMutationAccess('delete_kehadiran', [
                'tanggal' => $tanggal,
                'label' => 'daftar hadir',
            ]);
            $items = is_array($input['items'] ?? null) ? $input['items'] : [];
            $res = SiagaKhususJadwalService::deleteAttendanceEntries($idPeriode, $tanggal, $items);
            if (class_exists('AuditHelper')) {
                AuditHelper::log(
                    'SIAGA_KHUSUS_KEHADIRAN_DELETE',
                    "Menghapus {$res['deleted_count']} entri daftar hadir tanggal {$tanggal}",
                    'SiagaKhususKehadiran',
                    $idPeriode . ':' . $tanggal
                );
            }
            self::json($res);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menghapus personil daftar hadir: ' . $e->getMessage(), 500);
        }
    }

    private static function getJadwal(): void {
        self::requireAuth();
        $idPeriode = (int)($_GET['id_periode'] ?? 0);
        if ($idPeriode <= 0) {
            self::error('Periode tidak valid.', 400);
        }
        self::json(SiagaKhususJadwalService::getJadwalMatrix($idPeriode));
    }

    private static function saveRegu(array $input): void {
        self::requireAuth();
        try {
            $id = SiagaKhususJadwalService::saveRegu($input);
            self::json(['id_regu' => $id]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan regu: ' . $e->getMessage(), 500);
        }
    }

    private static function deleteRegu(int $idRegu): void {
        self::requireAuth();
        $ok = SiagaKhususJadwalService::deleteRegu($idRegu);
        self::json(['deleted' => $ok]);
    }

    private static function saveJadwalCells(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $cells = is_array($input['cells'] ?? null) ? $input['cells'] : [];
            if ($idPeriode <= 0) {
                throw new InvalidArgumentException('Periode tidak valid.');
            }
            $count = SiagaKhususJadwalService::saveJadwalCells($idPeriode, $cells);
            self::json(['saved' => $count]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menyimpan matriks jadwal: ' . $e->getMessage(), 500);
        }
    }

    private static function importJadwalAi(array $input): void {
        self::requireAuth();
        self::checkAiRateLimit();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $idPeriode = (int)($input['id_periode'] ?? ($_POST['id_periode'] ?? 0));
            if ($idPeriode <= 0) {
                throw new InvalidArgumentException('Periode tidak valid.');
            }
            $periode = SiagaKhususModel::getPeriodeById($idPeriode);
            if (!$periode) {
                throw new InvalidArgumentException('Periode tidak ditemukan.');
            }
            $rawText = trim((string)($input['raw_text'] ?? ($_POST['raw_text'] ?? '')));
            $apply = !empty($input['apply'] ?? ($_POST['apply'] ?? false));
            $replace = !empty($input['replace'] ?? ($_POST['replace'] ?? false));

            $pdfBytes = null;
            if (isset($_FILES['file']) && is_array($_FILES['file'])) {
                $errCode = (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
                if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
                    throw new InvalidArgumentException('Ukuran berkas PDF melebihi batas unggahan server.');
                }
                if ($errCode !== UPLOAD_ERR_OK && $errCode !== UPLOAD_ERR_NO_FILE) {
                    throw new InvalidArgumentException('Berkas PDF gagal diunggah ke server (kode error ' . $errCode . ').');
                }
                if ($errCode === UPLOAD_ERR_OK) {
                    $size = (int)($_FILES['file']['size'] ?? 0);
                    if ($size <= 0 || $size > 10 * 1024 * 1024) {
                        throw new InvalidArgumentException('Ukuran berkas PDF jadwal maksimal 10 MB.');
                    }
                    $tmp = (string)$_FILES['file']['tmp_name'];
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime = (string)$finfo->file($tmp);
                    if ($mime !== 'application/pdf') {
                        throw new InvalidArgumentException('Berkas jadwal harus berformat PDF.');
                    }
                    $pdfBytes = (string)file_get_contents($tmp);
                }
            }

            $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
            $aiRes = AiHelper::parseSiagaKhususJadwal($rawText, $pdfBytes, $poskos, $periode);
            if (empty($aiRes['success'])) {
                self::error((string)($aiRes['error'] ?? 'Gagal mengekstrak jadwal dengan AI.'), 422);
            }

            $result = [
                'parsed' => $aiRes['data'],
                'provider_label' => $aiRes['provider_label'] ?? 'AI',
                'model' => $aiRes['model'] ?? '',
            ];
            if ($apply) {
                $result['applied'] = SiagaKhususJadwalService::applyImportedSchedule($idPeriode, $aiRes['data'], $replace);
            }
            self::json($result);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal mengimpor jadwal via AI: ' . $e->getMessage(), 500);
        }
    }

    private static function applyImportedJadwal(array $input): void {
        self::requireAuth();
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            if ($idPeriode <= 0) {
                throw new InvalidArgumentException('Periode tidak valid.');
            }
            if (!SiagaKhususModel::getPeriodeById($idPeriode)) {
                throw new InvalidArgumentException('Periode tidak ditemukan.');
            }
            $parsed = is_array($input['parsed'] ?? null) ? $input['parsed'] : [];
            $replace = !empty($input['replace']);
            $applied = SiagaKhususJadwalService::applyImportedSchedule($idPeriode, $parsed, $replace);
            self::json([
                'applied' => $applied,
                'matrix' => SiagaKhususJadwalService::getJadwalMatrix($idPeriode),
            ]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menerapkan jadwal hasil impor: ' . $e->getMessage(), 500);
        }
    }

    private static function deletePublishedDokumen(int $idDokumen): void {
        self::requireAuth();
        self::enforceMutationAccess('delete_published_doc');
        try {
            $res = SiagaKhususDokumenModel::deletePublishedVersion($idDokumen);
            if ($res === null) {
                self::error('Dokumen terbit tidak ditemukan atau sudah dihapus.', 404);
            }
            if (class_exists('AuditHelper')) {
                AuditHelper::log(
                    'SIAGA_KHUSUS_DOC_DELETE',
                    "Menghapus dokumen terbit Siaga Khusus {$res['tanggal']} v{$res['versi']} (token: {$res['token']})",
                    'SiagaKhususDokumen',
                    (string)$res['token']
                );
            }
            self::json(['deleted' => $res]);
        } catch (Throwable $e) {
            self::error('Gagal menghapus dokumen terbit: ' . $e->getMessage(), 500);
        }
    }

    private static function publishDokumen(array $input): void {
        self::requireAuth();
        $user = AuthHelper::getCurrentUser();
        $userId = (string)($user['id'] ?? $user['username'] ?? '');
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            $idPeriode = (int)($input['id_periode'] ?? 0);
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            $expectedRev = (int)($input['rev'] ?? 0);
            if ($idPeriode <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                throw new InvalidArgumentException('Parameter periode/tanggal tidak valid.');
            }
            self::enforceMutationAccess('publish_dokumen', [
                'tanggal' => $tanggal,
                'label' => 'penerbitan dokumen',
            ]);
            $res = SiagaKhususPublisherService::publish($idPeriode, $tanggal, $userId, $expectedRev);
            if ($res === null) {
                self::error('Draf berubah sebelum diterbitkan. Muat ulang halaman lalu coba kembali.', 409, 'PUBLISH_CONFLICT');
            }
            if (class_exists('AuditHelper')) {
                AuditHelper::log('SIAGA_KHUSUS_PUBLISH', "Menerbitkan Laporan Harian Siaga Khusus {$tanggal} v{$res['versi']} (token: {$res['token']})", 'SiagaKhususDokumen', $res['token']);
            }
            self::json(['published' => $res]);
        } catch (InvalidArgumentException $e) {
            self::error($e->getMessage(), 400);
        } catch (Throwable $e) {
            self::error('Gagal menerbitkan dokumen: ' . $e->getMessage(), 500);
        }
    }
}
