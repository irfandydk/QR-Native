<?php
/**
 * QR-SAR - Dashboard Web Controller
 * KPP Kendari - Basarnas
 */

declare(strict_types=1);

class DashboardController extends BaseController {
    /**
     * Display main command-landing dashboard with live operational overview,
     * workflow guide, core features, system advantages, and operational benefits.
     */
    public function index(): void {
        $this->requireLogin();

        $stats = OperasiModel::getStats();
        $activeOperations = OperasiModel::getListSimple('OPEN', 3);
        $dokStats = class_exists('OperasiDokumentasiModel')
            ? OperasiDokumentasiModel::getArchiveStats()
            : ['total' => 0, 'umum' => 0, 'operasi' => 0, 'image' => 0, 'video' => 0];
        $siagaKhususStats = [
            'has_periode' => false,
            'nama_periode' => '',
            'total_laporan' => 0,
            'total_posko' => 0,
            'total_terbit' => 0,
        ];
        try {
            $db = getDB();
            $pRow = $db->query("SELECT id_periode, nama_periode, tanggal_mulai, tanggal_selesai FROM `SiagaKhususPeriode` ORDER BY is_active DESC, tanggal_mulai DESC, id_periode DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($pRow) {
                $pid = (int)$pRow['id_periode'];
                $siagaKhususStats['has_periode'] = true;
                $siagaKhususStats['nama_periode'] = (string)($pRow['nama_periode'] ?? '');
                $stLap = $db->prepare("SELECT COUNT(*) FROM `SiagaKhususLaporan` WHERE id_periode = ?");
                $stLap->execute([$pid]);
                $siagaKhususStats['total_laporan'] = (int)$stLap->fetchColumn();
                $stPos = $db->prepare("SELECT COUNT(*) FROM `SiagaKhususPosko` WHERE id_periode = ? AND is_active = 1");
                $stPos->execute([$pid]);
                $siagaKhususStats['total_posko'] = (int)$stPos->fetchColumn();
                $stDok = $db->prepare("SELECT COUNT(*) FROM `SiagaKhususDokumen` WHERE id_periode = ? AND status = 'TERBIT'");
                $stDok->execute([$pid]);
                $siagaKhususStats['total_terbit'] = (int)$stDok->fetchColumn();
            }
        } catch (Throwable) {
            // Tabel Siaga SAR Khusus belum diinisialisasi
        }
        $appSettings = SettingsModel::getSettings();
        $currentUser = AuthHelper::getCurrentUser();
        $isAdmin = AuthHelper::isAdmin();

        $this->render('dashboard', [
            'stats' => $stats,
            'activeOperations' => $activeOperations,
            'dokStats' => $dokStats,
            'siagaKhususStats' => $siagaKhususStats,
            'appSettings' => $appSettings,
            'currentUser' => $currentUser,
            'isAdmin' => $isAdmin,
        ], [
            'title' => 'Dashboard QR-SAR',
            'route' => 'dashboard',
            'navbarTitle' => 'Dashboard QR-SAR',
        ]);
    }
}
