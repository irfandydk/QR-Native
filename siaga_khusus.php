<?php
/**
 * QR-SAR - Pusat Manajemen Laporan Siaga SAR Khusus (Thin Dispatcher)
 * KPP Kelas A Kendari - Basarnas
 */

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';

(new SiagaKhususController())->handle();
