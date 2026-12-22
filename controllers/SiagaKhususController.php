<?php
/**
 * QR-SAR - Controller Modul Siaga SAR Khusus
 * Mengatur halaman utama manajemen shift/WA, editor DRAF dokumen resmi,
 * cetak/PDF A4 Portrait, tampilan publik ber-token, dan halaman verifikasi QR.
 */

declare(strict_types=1);

class SiagaKhususController extends BaseController {
    public function handle(): void {
        $action = strtolower(trim((string)($_GET['action'] ?? 'index')));

        if ($action === 'verify') {
            $this->verify();
            return;
        }
        if ($action === 'publik') {
            $this->publik();
            return;
        }
        if ($action === 'dokumen') {
            $this->dokumen();
            return;
        }
        if ($action === 'print') {
            $this->printDoc();
            return;
        }
        $this->index();
    }

    public function index(): void {
        $this->requireLogin();

        $periodes = $this->safeGetPeriodes();
        $activePeriodeId = (int)($_GET['id_periode'] ?? 0);
        if ($activePeriodeId <= 0 && !empty($periodes)) {
            $activePeriodeId = (int)$periodes[0]['id_periode'];
        }

        $hasExplicitDate = isset($_GET['tanggal']) && trim((string)$_GET['tanggal']) !== '';
        $rawSelectedDate = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        $selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawSelectedDate) ? $rawSelectedDate : date('Y-m-d');
        $tabRaw = strtolower(trim((string)($_GET['tab'] ?? 'laporan')));
        $activeTab = in_array($tabRaw, ['laporan', 'wa', 'kehadiran', 'jadwal', 'dokumentasi', 'ringkasan'], true) ? $tabRaw : 'laporan';

        $activePeriode = $activePeriodeId > 0 ? SiagaKhususModel::getPeriodeById($activePeriodeId) : null;
        $dateClampedNotice = '';
        if ($activePeriode && !SiagaKhususModel::isDateInPeriode($activePeriode, $selectedDate)) {
            $origDate = $selectedDate;
            $selectedDate = SiagaKhususModel::clampDateToPeriode($activePeriode, $selectedDate);
            if ($hasExplicitDate) {
                $dateClampedNotice = "Tanggal {$origDate} berada di luar rentang periode {$activePeriode['nama_periode']} ({$activePeriode['tanggal_mulai']} s.d. {$activePeriode['tanggal_selesai']}). Otomatis diarahkan ke {$selectedDate}.";
            }
        }
        $poskos = $activePeriode ? SiagaKhususModel::getPoskos($activePeriodeId, true) : [];
        $allLaporan = $activePeriode ? SiagaKhususModel::getLaporanByTanggal($activePeriodeId, $selectedDate) : [];
        $waGabungan = ($activePeriode && !empty($poskos))
            ? SiagaKhususComposerService::formatWaGabungan($activePeriode, $selectedDate, $poskos, $allLaporan)
            : '';
        $docPreview = $activePeriode ? SiagaKhususComposerService::resolveDocument($activePeriodeId, $selectedDate) : null;
        $latestTerbit = $activePeriode ? SiagaKhususDokumenModel::getLatestTerbit($activePeriodeId, $selectedDate) : null;
        $statusMap = $activePeriode ? SiagaKhususDokumenModel::statusMapByPeriode($activePeriodeId) : [];

        $masterAlut = class_exists('MasterModel') ? MasterModel::getAlut() : [];
        $pejabatList = class_exists('PejabatModel') ? PejabatModel::getAll() : [];
        $studioCollages = SiagaKhususModel::getStudioDokumentasiOptions(null);
        $labelHari = $activePeriode
            ? SiagaKhususComposerService::hitungLabelHari($selectedDate, $activePeriode['tanggal_puncak'] ?? null, (string)$activePeriode['tanggal_mulai'])
            : '';
        $dailyAttendance = ($activePeriode && class_exists('SiagaKhususJadwalService'))
            ? SiagaKhususJadwalService::getDailyAttendance($activePeriodeId, $selectedDate)
            : ['tanggal' => $selectedDate, 'groups' => [], 'by_posko' => [], 'summary' => ['total_terjadwal' => 0, 'total_hadir' => 0, 'total_tidak_hadir' => 0]];
        $waKehadiran = ($activePeriode && class_exists('SiagaKhususJadwalService'))
            ? SiagaKhususJadwalService::formatWaKehadiran($activePeriode, $selectedDate, $dailyAttendance)
            : '';
        $jadwalMatrix = ($activePeriode && class_exists('SiagaKhususJadwalService'))
            ? SiagaKhususJadwalService::getJadwalMatrix($activePeriodeId)
            : ['dates' => [], 'regus' => [], 'cells' => []];
        $aiStatus = class_exists('AiHelper')
            ? AiHelper::hasConfiguredAi()
            : ['configured' => false, 'provider' => '', 'provider_label' => '', 'model' => ''];

        $this->render('siaga_khusus/index', [
            'periodes' => $periodes,
            'activePeriode' => $activePeriode,
            'selectedDate' => $selectedDate,
            'labelHari' => $labelHari,
            'poskos' => $poskos,
            'allLaporan' => $allLaporan,
            'waGabungan' => $waGabungan,
            'docPreview' => $docPreview,
            'latestTerbit' => $latestTerbit,
            'statusMap' => $statusMap,
            'masterAlut' => $masterAlut,
            'pejabatList' => $pejabatList,
            'studioCollages' => $studioCollages,
            'dailyAttendance' => $dailyAttendance,
            'waKehadiran' => $waKehadiran,
            'jadwalMatrix' => $jadwalMatrix,
            'aiStatus' => $aiStatus,
            'activeTab' => $activeTab,
            'dateClampedNotice' => $dateClampedNotice,
        ], [
            'title' => 'Siaga SAR Khusus',
            'route' => 'siaga_khusus',
            'navbarTitle' => 'Siaga SAR Khusus',
            'navbarSubtitle' => 'Laporan Regu Posko, Smart Ekstrak WA, WA Gabungan & Dokumen Resmi PDF/QR',
            'pageScripts' => ['pages/siaga_khusus_studio_picker.js', 'pages/siaga_khusus.js'],
        ]);
    }

    public function dokumen(): void {
        $this->requireLogin();

        $idPeriode = (int)($_GET['id_periode'] ?? 0);
        $tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }

        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            $this->setFlash('error', 'Periode Siaga SAR Khusus tidak ditemukan.');
            $this->redirect('/siaga_khusus.php');
        }
        if (!SiagaKhususModel::isDateInPeriode($periode, $tanggal)) {
            $clamped = SiagaKhususModel::clampDateToPeriode($periode, $tanggal);
            $this->setFlash('warning', "Tanggal {$tanggal} di luar rentang periode ({$periode['tanggal_mulai']} s.d. {$periode['tanggal_selesai']}). Dialihkan ke {$clamped}.");
            $this->redirect('/siaga_khusus.php?id_periode=' . $idPeriode . '&tanggal=' . rawurlencode($clamped));
        }

        $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
        $draft = SiagaKhususDokumenModel::getDraft($idPeriode, $tanggal);
        $terbit = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tanggal);
        $versions = SiagaKhususDokumenModel::listVersions($idPeriode, $tanggal);
        $belumTerbit = SiagaKhususPublisherService::hasUnpublishedChanges($idPeriode, $tanggal);
        $poskos = SiagaKhususModel::getPoskos($idPeriode, true);
        $allLaporan = SiagaKhususModel::getLaporanByTanggal($idPeriode, $tanggal);
        $waGabungan = SiagaKhususComposerService::formatWaGabungan($periode, $tanggal, $poskos, $allLaporan);
        $studioCollages = SiagaKhususModel::getStudioDokumentasiOptions(null);

        $this->render('siaga_khusus/dokumen', [
            'periode' => $periode,
            'idPeriode' => $idPeriode,
            'tanggal' => $tanggal,
            'doc' => $doc,
            'draftSections' => is_array($draft['konten']['sections'] ?? null) ? $draft['konten']['sections'] : [],
            'rev' => $draft ? (int)$draft['rev'] : 0,
            'terbit' => $terbit,
            'versions' => $versions,
            'belumTerbit' => $belumTerbit,
            'waGabungan' => $waGabungan,
            'poskos' => $poskos,
            'allLaporan' => $allLaporan,
            'studioCollages' => $studioCollages,
            'verifyUrl' => $terbit ? SiagaKhususPublisherService::verifyUrl($terbit) : null,
            'publicUrl' => $terbit ? SiagaKhususPublisherService::publicUrl((string)$terbit['token']) : null,
        ], [
            'title' => 'Draf Dokumen Siaga SAR Khusus',
            'route' => 'siaga_khusus',
            'navbarTitle' => 'Dokumen Resmi Siaga SAR Khusus',
            'navbarSubtitle' => 'Pratinjau Kertas A4, Sunting Draf & Terbitkan QR Code Verifikasi',
            'pageScripts' => ['pages/siaga_khusus_studio_picker.js', 'pages/siaga_khusus_dokumen.js'],
        ]);
    }

    public function printDoc(): void {
        $this->requireLogin();

        $idPeriode = (int)($_GET['id_periode'] ?? 0);
        $tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        $editorUrl = BASE_URL . '/siaga_khusus.php?action=dokumen&id_periode=' . $idPeriode . '&tanggal=' . rawurlencode($tanggal);

        $versi = SiagaKhususDokumenModel::getLatestTerbit($idPeriode, $tanggal);
        if (!$versi || !empty($_GET['draf'])) {
            $periode = SiagaKhususModel::getPeriodeById($idPeriode);
            if ($periode && !SiagaKhususModel::isDateInPeriode($periode, $tanggal)) {
                $clamped = SiagaKhususModel::clampDateToPeriode($periode, $tanggal);
                $this->setFlash('warning', "Tanggal {$tanggal} di luar rentang periode ({$periode['tanggal_mulai']} s.d. {$periode['tanggal_selesai']}). Dialihkan ke {$clamped}.");
                $this->redirect('/siaga_khusus.php?id_periode=' . $idPeriode . '&tanggal=' . rawurlencode($clamped));
            }
            $doc = SiagaKhususComposerService::resolveDocument($idPeriode, $tanggal);
            if (!$doc) {
                $this->setFlash('error', 'Data Siaga SAR Khusus tidak ditemukan.');
                $this->redirect('/siaga_khusus.php');
            }
            $this->outputPrintOrPdf($doc, 'pratinjau', null, 'DRAF', false, $editorUrl, null);
            return;
        }

        $qrUrl = SiagaKhususPublisherService::verifyUrl($versi);
        $this->outputPrintOrPdf($versi['konten'], 'final', $qrUrl, 'v' . (int)$versi['versi'], false, $editorUrl, null);
    }

    public function publik(): void {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');

        $token = strtoupper(trim((string)($_GET['token'] ?? '')));
        $versi = preg_match('/^[0-9A-F]{16}$/', $token) ? SiagaKhususDokumenModel::findByToken($token) : null;
        if (!$versi || !in_array($versi['status'], ['TERBIT', 'DIGANTIKAN'], true)) {
            $this->renderVerifyInvalid('SIAGA KHUSUS', $token);
            return;
        }

        $terbaru = $versi['status'] === 'DIGANTIKAN'
            ? SiagaKhususDokumenModel::getLatestTerbit((int)$versi['id_periode'], (string)$versi['tanggal'])
            : null;
        $digantikanOleh = $terbaru
            ? ['versi' => (int)$terbaru['versi'], 'url' => SiagaKhususPublisherService::publicUrl((string)$terbaru['token'])]
            : null;
        $qrUrl = SiagaKhususPublisherService::verifyUrl($versi);

        $this->outputPrintOrPdf($versi['konten'], 'final', $qrUrl, 'v' . (int)$versi['versi'], true, null, $digantikanOleh);
    }

    public function verify(): void {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');

        $token = strtoupper(trim((string)($_GET['token'] ?? '')));
        $versi = preg_match('/^[0-9A-F]{16}$/', $token) ? SiagaKhususDokumenModel::findByToken($token) : null;
        if (!$versi || !in_array($versi['status'], ['TERBIT', 'DIGANTIKAN'], true)) {
            $this->renderVerifyInvalid('SIAGA KHUSUS', $token);
            return;
        }

        $terbaru = $versi['status'] === 'DIGANTIKAN'
            ? SiagaKhususDokumenModel::getLatestTerbit((int)$versi['id_periode'], (string)$versi['tanggal'])
            : null;

        $this->render('siaga_khusus/verify', [
            'versi' => $versi,
            'doc' => $versi['konten'],
            'publicUrl' => SiagaKhususPublisherService::publicUrl((string)$versi['token']),
            'latestUrl' => $terbaru ? SiagaKhususPublisherService::publicUrl((string)$terbaru['token']) : null,
            'latestVersi' => $terbaru ? (int)$terbaru['versi'] : null,
        ], [
            'layout' => 'public',
            'title' => 'Verifikasi Dokumen Siaga SAR Khusus',
        ]);
    }

    private function outputPrintOrPdf(
        array $doc,
        string $mode,
        ?string $qrUrl,
        string $versiLabel,
        bool $isPublic,
        ?string $backUrl,
        ?array $digantikanOleh
    ): void {
        $viewVars = compact('doc', 'mode', 'qrUrl', 'versiLabel', 'isPublic', 'backUrl', 'digantikanOleh');

        if (($_GET['format'] ?? '') === 'pdf') {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            @set_time_limit(120);
            ob_start();
            extract($viewVars, EXTR_OVERWRITE);
            include VIEWS_DIR . '/siaga_khusus/print.php';
            $html = (string)ob_get_clean();

            $pdfBytes = SiagaKhususPublisherService::renderHtmlToPdf($html);
            if ($pdfBytes !== null && str_starts_with($pdfBytes, '%PDF-')) {
                $meta = $doc['meta'] ?? [];
                $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', 'LAPHAR_SIAGA_' . ($meta['label_hari'] ?? 'H') . '_' . ($meta['tanggal'] ?? '') . '_' . $versiLabel) . '.pdf';
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $safeName . '"');
                header('Content-Length: ' . (string)strlen($pdfBytes));
                header('Cache-Control: no-store');
                echo $pdfBytes;
                exit;
            }
        }

        extract($viewVars, EXTR_OVERWRITE);
        include VIEWS_DIR . '/siaga_khusus/print.php';
        exit;
    }

    private function renderVerifyInvalid(string $docLabel, string $token): void {
        http_response_code(404);
        $this->render('bra/verify_invalid', [
            'invalidTitle' => 'Dokumen ' . ucwords(strtolower($docLabel)) . ' Tidak Terverifikasi',
            'invalidRef' => $docLabel,
            'invalidToken' => $token,
            'verificationMessage' => 'Token verifikasi tidak valid atau laporan harian Siaga SAR Khusus tidak terdaftar pada basis data resmi Basarnas.',
        ], [
            'layout' => 'public',
            'title' => 'Verifikasi Tidak Valid',
        ]);
    }

    private function safeGetPeriodes(): array {
        try {
            return SiagaKhususModel::getPeriodes();
        } catch (Throwable) {
            SiagaKhususModel::ensureSchemaUpdated(true);
            return SiagaKhususModel::getPeriodes();
        }
    }
}
