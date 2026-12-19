<?php
/**
 * QR-SAR - Layanan Jadwal Piket, Regu Personil & Rekap Kehadiran Otomatis Siaga SAR Khusus
 * KPP Kelas A Kendari - Basarnas
 *
 * Mengelola matriks jadwal (regu x tanggal), preset resmi Jadwal Nataru 2026/2027,
 * daftar hadir harian otomatis dengan override status (Hadir/Sakit/Cuti/Izin/DL),
 * sinkronisasi dari hasil Smart Parse WA, impor jadwal AI, dan format WA Rekap Kehadiran.
 */

declare(strict_types=1);

class SiagaKhususJadwalService {
    public const POS_KODE_MAP = [
        'SK1' => 'Bandara Haluoleo',
        'SK2' => 'Pelabuhan Feri Kendari',
        'SK3' => 'Pelabuhan Torobullu',
        'SK4' => 'Pelabuhan Amolenggo',
        'SK'  => 'Siaga Khusus (08.00-20.00 WITA)',
    ];

    public const VALID_STATUS = ['HADIR', 'SAKIT', 'CUTI', 'IZIN', 'DINAS_LUAR', 'TIDAK_HADIR'];

    /**
     * Memetakan nama/keyword satuan ke id_posko pada periode tertentu.
     */
    private static function matchPoskoId(array $poskos, array $keywords): ?int {
        foreach ($keywords as $kw) {
            foreach ($poskos as $p) {
                $hay = strtolower((string)($p['nama_unit_wa'] ?? '') . ' ' . ($p['label_personil_pdf'] ?? ''));
                if (str_contains($hay, $kw)) {
                    return (int)$p['id_posko'];
                }
            }
        }
        return null;
    }

    public static function resolveLokasiKode(string $kode): string {
        $k = strtoupper(trim($kode));
        return self::POS_KODE_MAP[$k] ?? ($k !== '' ? $k : 'Siaga Khusus');
    }

    /**
     * Mengisi preset lengkap Jadwal Siaga SAR Khusus Natal 2026 & Tahun Baru 2027 (18 Des 2026 - 5 Jan 2027)
     * sesuai lampiran resmi 12 halaman KPP Kelas A Kendari.
     */
    public static function seedNataru2026Preset(int $idPeriode, bool $overwrite = false): array {
        $db = getDB();
        if ($idPeriode <= 0) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }

        $existingCount = (int)$db->query("SELECT COUNT(*) FROM SiagaKhususRegu WHERE id_periode = " . (int)$idPeriode)->fetchColumn();
        if ($existingCount > 0 && !$overwrite) {
            return ['seeded' => false, 'regu_count' => $existingCount, 'jadwal_count' => 0, 'message' => 'Jadwal regu sudah tersedia. Centang timpa bila ingin mereset ke preset Nataru 2026/2027.'];
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $poskoKpp      = self::matchPoskoId($poskos, ['kantor pencarian', 'kpp kendari']);
        $poskoPacitan  = self::matchPoskoId($poskos, ['pacitan']);
        $poskoKolaka   = self::matchPoskoId($poskos, ['kolaka', '307']);
        $poskoBaubau   = self::matchPoskoId($poskos, ['bau-bau', 'baubau', 'bau bau', '210']);
        $poskoWakatobi = self::matchPoskoId($poskos, ['wakatobi']);
        $poskoKonut    = self::matchPoskoId($poskos, ['konawe utara', 'konut']);
        $poskoMuna     = self::matchPoskoId($poskos, ['muna']);

        $all19Days = [
            '2026-12-18', '2026-12-19', '2026-12-20', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24',
            '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31',
            '2027-01-01', '2027-01-02', '2027-01-03', '2027-01-04', '2027-01-05',
        ];
        $std4Alfa    = ['2026-12-20', '2026-12-21', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2027-01-01', '2027-01-02', '2027-01-05'];
        $std4Bravo   = ['2026-12-19', '2026-12-20', '2026-12-23', '2026-12-24', '2026-12-27', '2026-12-28', '2026-12-31', '2027-01-01', '2027-01-04', '2027-01-05'];
        $std4Charlie = ['2026-12-18', '2026-12-21', '2026-12-22', '2026-12-25', '2026-12-26', '2026-12-29', '2026-12-30', '2027-01-02', '2027-01-03'];
        $std4Delta   = ['2026-12-18', '2026-12-19', '2026-12-22', '2026-12-23', '2026-12-26', '2026-12-27', '2026-12-30', '2026-12-31', '2027-01-03', '2027-01-04'];

        $m = static fn(string $nama, string $peran = ''): array => ['nama' => $nama, 'peran' => $peran];
        $skDates = static function (array $dates, string $kode = 'SK'): array {
            $map = [];
            foreach ($dates as $d) {
                $map[$d] = $kode;
            }
            return $map;
        };

        $preset = [
            // 0. Pengawas, Humas & Pilot Drone (Hal. 12)
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Pengawas', 'id_posko' => null, 'nama_regu' => 'PENGAWAS', 'anggota' => [
                $m('Amiruddin, A.S., S.Sos', 'Kepala Kantor / Pengawas'),
                $m('Syaiful Wijanarta, S.E', 'Kasi Operasi & Siaga'),
                $m('Iwan Gunawan, S.E', 'Pengawas'),
                $m('Asmar, S.Sos', 'Pengawas'),
            ], 'jadwal' => $skDates($all19Days, 'SK')],
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Humas', 'id_posko' => null, 'nama_regu' => 'HUMAS', 'anggota' => [
                $m('Muh. Aris, S.H', 'Humas'),
            ], 'jadwal' => $skDates(['2026-12-20', '2026-12-28', '2026-12-30', '2027-01-01'], 'SK')],
            ['grup_no' => 0, 'grup_nama' => 'Pengawas, Humas dan Pilot Drone', 'sub' => 'Pilot Drone', 'id_posko' => null, 'nama_regu' => 'PILOT DRONE', 'anggota' => [
                $m('Wahyudi, A.Md', 'Pilot Drone'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-20', '2026-12-22', '2026-12-24', '2026-12-26', '2026-12-28', '2026-12-30', '2027-01-01', '2027-01-05'], 'SK')],

            // 1. KPP Kendari (Hal. 1-2)
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Soerajab, S.T', 'Korlap'), $m('Uzi Sampe A., S.E.', 'Kom'), $m('A.M. Anirwan, S.I.P', 'Danru'),
                $m('I Kadek Agus Ariyanto', 'Rescuer'), $m('Ricky Alamsyah', 'Rescuer'), $m('Fauziyyah Zahra B.', 'Pendukung'),
                $m('Gede Sudiana', 'Penghubung'), $m('Rudianto', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK3', '2026-12-20' => 'SK2', '2026-12-21' => 'SK4', '2026-12-24' => 'SK1', '2026-12-25' => 'SK3', '2026-12-28' => 'SK2', '2026-12-29' => 'SK4', '2027-01-02' => 'SK1', '2027-01-03' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Basrano, S.E., M.A.P', 'Korlap'), $m('Wiyanti Tri Andini H.', 'Kom'), $m('Laode Abd Rahman', 'Danru'),
                $m('Faqihuddin Zahroni', 'Rescuer'), $m('Khaidir', 'Rescuer'), $m('Muhammad Sofyan Hadi', 'Pendukung'),
                $m('Rehan Ciptahadi', 'Penghubung'), $m('Aditya Darma, S.H', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-20' => 'SK2', '2026-12-21' => 'SK4', '2026-12-24' => 'SK1', '2026-12-25' => 'SK3', '2026-12-28' => 'SK2', '2026-12-29' => 'SK4', '2027-01-01' => 'SK1', '2027-01-02' => 'SK3', '2027-01-05' => 'SK2']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Taufan Pradana P, S.I.P., M.A.P', 'Korlap'), $m('Zaenal Abidin', 'Kom'), $m('Arisandi, S.I.P', 'Danru'),
                $m('Bambang Supriyanto, S.I.P', 'Rescuer'), $m('Muhammad Tahir, S.I.P', 'Rescuer'), $m('Erlangga Derisyawan', 'Pendukung'),
                $m('Erni Kadir, A.Mk.', 'Penghubung'), $m('Muh. Idul Rahman', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-20' => 'SK1', '2026-12-21' => 'SK3', '2026-12-24' => 'SK2', '2026-12-25' => 'SK4', '2026-12-28' => 'SK1', '2026-12-29' => 'SK3', '2027-01-01' => 'SK2', '2027-01-02' => 'SK4', '2027-01-05' => 'SK1']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('I Kadek Wiryawan, S.Sos', 'Korlap'), $m('Firman, S.I.P', 'Kom'), $m('Heri Kuswanto, S.I.P', 'Danru'),
                $m('Nandha Aria', 'Rescuer'), $m('Aditya Sutisna, S.I.P', 'Rescuer'), $m('Dektianus A. Walukou', 'Pendukung'),
                $m('Rachmad Baharuddin', 'Penghubung'), $m('Muhammad Abid Mujetahid', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK2', '2026-12-19' => 'SK4', '2026-12-22' => 'SK1', '2026-12-23' => 'SK3', '2026-12-26' => 'SK2', '2026-12-27' => 'SK4', '2026-12-30' => 'SK1', '2026-12-31' => 'SK3', '2027-01-03' => 'SK2', '2027-01-04' => 'SK4']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'ECHO', 'anggota' => [
                $m('Dedi, S.I.P', 'Korlap'), $m('Sartika Dewi, S.I.P', 'Kom'), $m('Abdul Latief', 'Danru'),
                $m('Sarlan', 'Rescuer'), $m('Andi Firmansyah', 'Rescuer'), $m('Rivaldi Iskandar, A.Md.Kep', 'Pendukung'),
                $m('Nurhayati', 'Penghubung'), $m('Jems Samosir', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-19' => 'SK1', '2026-12-20' => 'SK3', '2026-12-23' => 'SK2', '2026-12-24' => 'SK4', '2026-12-27' => 'SK1', '2026-12-28' => 'SK3', '2026-12-31' => 'SK2', '2027-01-01' => 'SK4', '2027-01-04' => 'SK1', '2027-01-05' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'FOXTROT', 'anggota' => [
                $m('Asep, S.I.P., M.P.W.K', 'Korlap'), $m('Sayu Prema Deviana', 'Kom'), $m('Amran Syarief, S.H', 'Danru'),
                $m('Muh. Asep Wage', 'Rescuer'), $m('Muhammad Finshar Simuru', 'Rescuer'),
                $m('Rifky Oehoedoe', 'Penghubung'), $m('Risman', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK1', '2026-12-19' => 'SK3', '2026-12-22' => 'SK2', '2026-12-23' => 'SK4', '2026-12-26' => 'SK1', '2026-12-27' => 'SK2', '2026-12-30' => 'SK2', '2026-12-31' => 'SK4', '2027-01-03' => 'SK1', '2027-01-04' => 'SK3']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'GOLF', 'anggota' => [
                $m('Firman, S.Sos', 'Korlap'), $m('Herlinda Agustin', 'Kom'), $m('Ketut Merta Wardana, S.I.P', 'Danru'),
                $m('Bernantyasto', 'Rescuer'), $m('Tri Sutrisno', 'Rescuer'),
                $m('Ahmad Moiko S.M.', 'Penghubung'), $m('Awaludin', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-18' => 'SK4', '2026-12-21' => 'SK1', '2026-12-22' => 'SK3', '2026-12-25' => 'SK2', '2026-12-26' => 'SK4', '2026-12-29' => 'SK1', '2026-12-30' => 'SK3', '2027-01-02' => 'SK2', '2027-01-03' => 'SK4']],
            ['grup_no' => 1, 'grup_nama' => 'Kantor SAR Kendari', 'sub' => 'KPP Kendari', 'id_posko' => $poskoKpp, 'nama_regu' => 'HOTEL', 'anggota' => [
                $m('Irham Herman', 'Korlap'), $m('Irfandy Dwi Kusuma', 'Kom'), $m('Hasrin Tiy, S.H', 'Danru'),
                $m('I Made Juli Astanegara', 'Rescuer'), $m('Hasrudin Ere', 'Rescuer'),
                $m('Viola Aprilia', 'Penghubung'), $m('Sutoro Jodi Indarto', 'Awak Sarana Darat'),
            ], 'jadwal' => ['2026-12-19' => 'SK2', '2026-12-20' => 'SK4', '2026-12-23' => 'SK1', '2026-12-24' => 'SK3', '2026-12-27' => 'SK2', '2026-12-28' => 'SK4', '2026-12-31' => 'SK1', '2027-01-01' => 'SK3', '2027-01-04' => 'SK2', '2027-01-05' => 'SK4']],

            // 2. KN. SAR Pacitan (Hal. 8)
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Heriyanto Patabang'), $m('Nuraeni'), $m('Hariadi Salehudin'), $m('L.M. Syaiful Manafi.S'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-19', '2026-12-20', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30', '2027-01-02', '2027-01-03', '2027-01-04'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Jimat Gustiman'), $m('Rizal Rasyid R'), $m('Muh. Wira Hadi'), $m('Raydil Akbar'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-19', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-27', '2026-12-28', '2026-12-29', '2027-01-01', '2027-01-02', '2027-01-03'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Ruslan, S.T'), $m('Ince Hasan'), $m('M. Arifsyah'), $m('Makmur'),
            ], 'jadwal' => $skDates(['2026-12-18', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-26', '2026-12-27', '2026-12-28', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-05'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Mika Salempa'), $m('Ismail Hamzah'), $m('Aswar Anas'), $m('Abdul Rahman'),
            ], 'jadwal' => $skDates(['2026-12-19', '2026-12-20', '2026-12-21', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-03', '2027-01-04', '2027-01-05'])],
            ['grup_no' => 2, 'grup_nama' => 'KN SAR Pacitan', 'sub' => 'KN. SAR Pacitan', 'id_posko' => $poskoPacitan, 'nama_regu' => 'ECHO', 'anggota' => [
                $m('Irsan Rahman'), $m('Man Arfa'), $m('Hilmawan'), $m('Muhammad Ridwan'),
            ], 'jadwal' => $skDates(['2026-12-20', '2026-12-21', '2026-12-22', '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-04', '2027-01-05'])],

            // 3. Pos SAR Kolaka & ABK RB 307 (Hal. 6 & Hal. 10)
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Haerudin, S.H'), $m('Muh Akram'), $m('Muh. Hasrul'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Muh Irfan'), $m('Osing Kertarajasa'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Anugrah Kurniawan, S.Pd'), $m('Muh. Yayat A.T.'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'Pos SAR Kolaka', 'id_posko' => $poskoKolaka, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Juhasmin, S.Sos'), $m('Ifan Aditiya'),
            ], 'jadwal' => $skDates($std4Delta)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Guntur, A.Md', 'ABK RB 307'), $m('Naswin', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Komang Asmara Jaya, S.I.P', 'ABK RB 307'), $m('Feri Limbong', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Asis Mahuda', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 3, 'grup_nama' => 'Pos SAR Kolaka dan ABK RB 307', 'sub' => 'RB. 307', 'id_posko' => $poskoKolaka, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Abd. Rahim', 'ABK RB 307'), $m('Muh. Andri Ashari', 'ABK RB 307'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 4. Pos SAR Bau-Bau & RB 210 (Hal. 4 & Hal. 9)
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Yayan La Ihu, S.H'), $m('Fahreza M'), $m('Ace Lee'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Gusmanudin'), $m('Moh. Ilham Bawafi'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Hafin'), $m('Mimin'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'Pos SAR Bau-Bau', 'id_posko' => $poskoBaubau, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Raden Aris Pratama'), $m('L.M Rangga Saputra'), $m('Muhamad Ivansyah'),
            ], 'jadwal' => $skDates($std4Delta)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Lukman, A.Md.Tra.', 'ABK RB 210'), $m('Rahmat Basuki', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Afi Baisi', 'ABK RB 210'), $m('Makmur N.', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Dayan, S.H', 'ABK RB 210'), $m('L.M. Fardiansyah Y.', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 4, 'grup_nama' => 'Pos SAR BauBau dan RB 210', 'sub' => 'RB. 210', 'id_posko' => $poskoBaubau, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Arsyad Ifa', 'ABK RB 210'), $m('Muh. Syawal', 'ABK RB 210'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 5. Pos SAR Wakatobi (Hal. 7)
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Susandi Padli'), $m('Arham'), $m('Erdiansyah'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Rahman'), $m('Arifin'), $m('Suandi'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('M. Histi Abu Umar, S.ST.Pi., M.I.Kom.'), $m('Rahman Hasan'), $m('La Ode Muhtasyam'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 5, 'grup_nama' => 'Pos SAR Wakatobi', 'sub' => 'Pos SAR Wakatobi', 'id_posko' => $poskoWakatobi, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Agus Mbutu'), $m('Alifin'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 6. Pos SAR Konawe Utara (Hal. 5)
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Dedi Irawan'), $m('Aditya Qinan'), $m('I Gede Wira Prayuda'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Samriadi'), $m('Arzal Oryza R.'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Ilham Idris'), $m('Bahrin'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 6, 'grup_nama' => 'Pos SAR Konawe Utara', 'sub' => 'Pos SAR Konawe Utara', 'id_posko' => $poskoKonut, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Isman'), $m('Hendry Arjulianto Arsyad'),
            ], 'jadwal' => $skDates($std4Delta)],

            // 7. Unit Siaga SAR Muna (Hal. 11)
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'ALFA', 'anggota' => [
                $m('Ld. Muh. Bohari'), $m('Zullyan Halomoan'), $m('Amirudin'),
            ], 'jadwal' => $skDates($std4Alfa)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'BRAVO', 'anggota' => [
                $m('Laode Hambali'), $m('Muh. Hafiz Pradana'),
            ], 'jadwal' => $skDates($std4Bravo)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'CHARLIE', 'anggota' => [
                $m('Roni Wahyudin'), $m('Farras Haikal R.'),
            ], 'jadwal' => $skDates($std4Charlie)],
            ['grup_no' => 7, 'grup_nama' => 'Unit Siaga SAR Muna', 'sub' => 'USS Muna', 'id_posko' => $poskoMuna, 'nama_regu' => 'DELTA', 'anggota' => [
                $m('Laode Kamrin'), $m('Israjidman Sumala'),
            ], 'jadwal' => $skDates($std4Delta)],
        ];

        $reguCount = 0;
        $jadwalCount = 0;
        $db->beginTransaction();
        try {
            if ($overwrite) {
                $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ?')->execute([$idPeriode]);
                $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_periode = ?')->execute([$idPeriode]);
            }

            $insRegu = $db->prepare('INSERT INTO SiagaKhususRegu
                (id_periode, id_posko, grup_hadir_no, grup_hadir_nama, sub_satuan, nama_regu, anggota_json, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
            $insJadwal = $db->prepare('INSERT INTO SiagaKhususJadwal
                (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');

            foreach ($preset as $r) {
                $insRegu->execute([
                    $idPeriode,
                    $r['id_posko'],
                    $r['grup_no'],
                    $r['grup_nama'],
                    $r['sub'],
                    $r['nama_regu'],
                    json_encode($r['anggota'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                $idRegu = (int)$db->lastInsertId();
                $reguCount++;
                foreach ($r['jadwal'] as $tgl => $kode) {
                    $insJadwal->execute([$idPeriode, $idRegu, $tgl, $kode, self::resolveLokasiKode($kode)]);
                    $jadwalCount++;
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'seeded' => true,
            'regu_count' => $reguCount,
            'jadwal_count' => $jadwalCount,
            'message' => "Preset Jadwal Nataru 2026/2027 berhasil dimuat ({$reguCount} regu, {$jadwalCount} entri piket).",
        ];
    }

    public static function getRegus(int $idPeriode): array {
        $stmt = getDB()->prepare('SELECT * FROM SiagaKhususRegu WHERE id_periode = ? AND is_active = 1 ORDER BY grup_hadir_no ASC, sub_satuan ASC, id_regu ASC');
        $stmt->execute([$idPeriode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id_regu'] = (int)$r['id_regu'];
            $r['id_periode'] = (int)$r['id_periode'];
            $r['id_posko'] = $r['id_posko'] !== null ? (int)$r['id_posko'] : null;
            $r['grup_hadir_no'] = (int)$r['grup_hadir_no'];
            $r['is_active'] = (int)$r['is_active'];
            $ang = json_decode((string)($r['anggota_json'] ?? '[]'), true);
            $r['anggota'] = is_array($ang) ? $ang : [];
        }
        return $rows;
    }

    public static function saveRegu(array $data): int {
        $db = getDB();
        $idRegu = (int)($data['id_regu'] ?? 0);
        $idPeriode = (int)($data['id_periode'] ?? 0);
        if ($idPeriode <= 0) {
            throw new InvalidArgumentException('Periode tidak valid.');
        }
        $namaRegu = trim((string)($data['nama_regu'] ?? ''));
        $grupNama = trim((string)($data['grup_hadir_nama'] ?? ''));
        if ($namaRegu === '' || $grupNama === '') {
            throw new InvalidArgumentException('Nama grup dan nama regu wajib diisi.');
        }
        $grupNo = max(0, (int)($data['grup_hadir_no'] ?? 1));
        $subSatuan = trim((string)($data['sub_satuan'] ?? ''));
        $idPosko = !empty($data['id_posko']) ? (int)$data['id_posko'] : null;

        $anggotaRaw = $data['anggota'] ?? [];
        if (is_string($anggotaRaw)) {
            $anggota = [];
            foreach (preg_split('/\r?\n/', $anggotaRaw) ?: [] as $ln) {
                $ln = trim($ln);
                if ($ln === '') continue;
                $parts = array_map('trim', explode('|', $ln, 2));
                $anggota[] = ['nama' => $parts[0], 'peran' => $parts[1] ?? ''];
            }
        } else {
            $anggota = [];
            foreach ((array)$anggotaRaw as $it) {
                if (is_string($it) && trim($it) !== '') {
                    $anggota[] = ['nama' => trim($it), 'peran' => ''];
                } elseif (is_array($it) && trim((string)($it['nama'] ?? '')) !== '') {
                    $anggota[] = ['nama' => trim((string)$it['nama']), 'peran' => trim((string)($it['peran'] ?? ''))];
                }
            }
        }
        $anggotaJson = json_encode($anggota, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($idRegu > 0) {
            $stmt = $db->prepare('UPDATE SiagaKhususRegu SET
                id_posko = ?, grup_hadir_no = ?, grup_hadir_nama = ?, sub_satuan = ?, nama_regu = ?, anggota_json = ?
                WHERE id_regu = ? AND id_periode = ?');
            $stmt->execute([$idPosko, $grupNo, $grupNama, $subSatuan, $namaRegu, $anggotaJson, $idRegu, $idPeriode]);
            return $idRegu;
        }
        $stmt = $db->prepare('INSERT INTO SiagaKhususRegu
            (id_periode, id_posko, grup_hadir_no, grup_hadir_nama, sub_satuan, nama_regu, anggota_json, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute([$idPeriode, $idPosko, $grupNo, $grupNama, $subSatuan, $namaRegu, $anggotaJson]);
        return (int)$db->lastInsertId();
    }

    public static function deleteRegu(int $idRegu): bool {
        $db = getDB();
        $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_regu = ?')->execute([$idRegu]);
        $stmt = $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_regu = ?');
        $stmt->execute([$idRegu]);
        return $stmt->rowCount() > 0;
    }

    public static function getJadwalMatrix(int $idPeriode): array {
        $periode = SiagaKhususModel::getPeriodeById($idPeriode);
        if (!$periode) {
            return ['dates' => [], 'regus' => [], 'cells' => []];
        }
        $dates = [];
        $cur = strtotime((string)$periode['tanggal_mulai'] . ' 00:00:00');
        $end = strtotime((string)$periode['tanggal_selesai'] . ' 00:00:00');
        // Tambahkan tanggal 5 Jan bila masih dekat untuk mencakup jadwal Nataru penuh (maks 45 hari)
        if ($cur !== false && $end !== false) {
            $limit = 0;
            while ($cur <= $end && $limit < 45) {
                $dates[] = date('Y-m-d', $cur);
                $cur = strtotime('+1 day', $cur);
                $limit++;
            }
        }

        $regus = self::getRegus($idPeriode);
        $stmt = getDB()->prepare('SELECT id_regu, tanggal, kode_tugas FROM SiagaKhususJadwal WHERE id_periode = ? ORDER BY tanggal ASC');
        $stmt->execute([$idPeriode]);
        $cells = [];
        $extraDates = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rid = (int)$row['id_regu'];
            $tgl = (string)$row['tanggal'];
            $cells[$rid][$tgl] = (string)$row['kode_tugas'];
            if (!in_array($tgl, $dates, true)) {
                $extraDates[$tgl] = true;
            }
        }
        if (!empty($extraDates)) {
            $dates = array_values(array_unique(array_merge($dates, array_keys($extraDates))));
            sort($dates);
        }

        return [
            'dates' => $dates,
            'regus' => $regus,
            'cells' => $cells,
        ];
    }

    public static function saveJadwalCells(int $idPeriode, array $cells): int {
        $db = getDB();
        $up = $db->prepare('INSERT INTO SiagaKhususJadwal (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');
        $del = $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ? AND id_regu = ? AND tanggal = ?');
        $count = 0;
        $db->beginTransaction();
        try {
            foreach ($cells as $c) {
                $idRegu = (int)($c['id_regu'] ?? 0);
                $tgl = trim((string)($c['tanggal'] ?? ''));
                $kode = strtoupper(trim((string)($c['kode_tugas'] ?? '')));
                if ($idRegu <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                    continue;
                }
                if ($kode === '' || $kode === '-') {
                    $del->execute([$idPeriode, $idRegu, $tgl]);
                } else {
                    $up->execute([$idPeriode, $idRegu, $tgl, $kode, self::resolveLokasiKode($kode)]);
                }
                $count++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $count;
    }

    public static function getDailyAttendance(int $idPeriode, string $tanggal): array {
        $db = getDB();
        $regus = self::getRegus($idPeriode);
        $reguById = [];
        foreach ($regus as $r) {
            $reguById[$r['id_regu']] = $r;
        }

        $jStmt = $db->prepare('SELECT * FROM SiagaKhususJadwal WHERE id_periode = ? AND tanggal = ? ORDER BY id_regu ASC');
        $jStmt->execute([$idPeriode, $tanggal]);
        $jadwalRows = $jStmt->fetchAll(PDO::FETCH_ASSOC);

        $kStmt = $db->prepare('SELECT * FROM SiagaKhususKehadiran WHERE id_periode = ? AND tanggal = ?');
        $kStmt->execute([$idPeriode, $tanggal]);
        $overrides = [];
        foreach ($kStmt->fetchAll(PDO::FETCH_ASSOC) as $k) {
            $key = (int)$k['grup_hadir_no'] . '|' . strtolower(trim((string)$k['nama_personil']));
            $overrides[$key] = $k;
        }

        $groups = [];
        $byPosko = [];
        $seen = [];

        foreach ($jadwalRows as $jw) {
            $idRegu = (int)$jw['id_regu'];
            if (!isset($reguById[$idRegu])) {
                continue;
            }
            $regu = $reguById[$idRegu];
            $gNo = (int)$regu['grup_hadir_no'];
            $kode = (string)$jw['kode_tugas'];
            $lokasi = (string)($jw['lokasi_tugas'] ?: self::resolveLokasiKode($kode));

            if (!isset($groups[$gNo])) {
                $groups[$gNo] = [
                    'grup_hadir_no' => $gNo,
                    'grup_hadir_nama' => (string)$regu['grup_hadir_nama'],
                    'regus_active' => [],
                    'items' => [],
                ];
            }
            $reguTag = trim($regu['nama_regu'] . ($kode !== 'SK' ? " ({$kode})" : ''));
            if (!in_array($reguTag, $groups[$gNo]['regus_active'], true)) {
                $groups[$gNo]['regus_active'][] = $reguTag;
            }

            foreach ($regu['anggota'] as $ang) {
                $nama = trim((string)($ang['nama'] ?? ''));
                if ($nama === '') continue;
                $normKey = $gNo . '|' . strtolower($nama);
                if (isset($seen[$normKey])) continue;
                $seen[$normKey] = true;

                $ov = $overrides[$normKey] ?? null;
                $status = $ov ? strtoupper((string)$ov['status']) : 'HADIR';
                if (!in_array($status, self::VALID_STATUS, true)) {
                    $status = 'HADIR';
                }
                $item = [
                    'nama' => $nama,
                    'peran' => trim((string)($ang['peran'] ?? '')),
                    'id_regu' => $idRegu,
                    'nama_regu' => (string)$regu['nama_regu'],
                    'sub_satuan' => (string)$regu['sub_satuan'],
                    'kode_tugas' => $kode,
                    'lokasi_tugas' => $lokasi,
                    'grup_hadir_no' => $gNo,
                    'status' => $status,
                    'keterangan' => $ov ? trim((string)$ov['keterangan']) : '',
                    'is_included' => $ov ? ((int)$ov['is_included'] === 1) : true,
                    'from_schedule' => true,
                ];
                $groups[$gNo]['items'][] = $item;

                if ($regu['id_posko'] !== null) {
                    $pid = (int)$regu['id_posko'];
                    if (!isset($byPosko[$pid])) {
                        $byPosko[$pid] = ['regus' => [], 'names' => [], 'hadir_count' => 0];
                    }
                    if (!in_array($regu['nama_regu'], $byPosko[$pid]['regus'], true)) {
                        $byPosko[$pid]['regus'][] = $regu['nama_regu'];
                    }
                    $label = $nama . ($status !== 'HADIR' ? ' (' . ucfirst(strtolower($status)) . ')' : '');
                    $byPosko[$pid]['names'][] = $label;
                    if ($status === 'HADIR' && $item['is_included']) {
                        $byPosko[$pid]['hadir_count']++;
                    }
                }
            }
        }

        // Sertakan entri kehadiran tambahan yang tidak berasal dari jadwal (manual/sync)
        foreach ($overrides as $normKey => $ov) {
            if (isset($seen[$normKey])) continue;
            $gNo = (int)$ov['grup_hadir_no'];
            if (!isset($groups[$gNo])) {
                $groups[$gNo] = [
                    'grup_hadir_no' => $gNo,
                    'grup_hadir_nama' => $gNo === 0 ? 'Pengawas, Humas dan Pilot Drone' : ('Unit #' . $gNo),
                    'regus_active' => [],
                    'items' => [],
                ];
            }
            $groups[$gNo]['items'][] = [
                'nama' => (string)$ov['nama_personil'],
                'peran' => '',
                'id_regu' => $ov['id_regu'] !== null ? (int)$ov['id_regu'] : null,
                'nama_regu' => 'TAMBAHAN',
                'sub_satuan' => '',
                'kode_tugas' => 'SK',
                'lokasi_tugas' => '',
                'grup_hadir_no' => $gNo,
                'status' => strtoupper((string)$ov['status']),
                'keterangan' => trim((string)$ov['keterangan']),
                'is_included' => ((int)$ov['is_included'] === 1),
                'from_schedule' => false,
            ];
        }

        ksort($groups);
        $totalTerjadwal = 0;
        $totalHadir = 0;
        $totalTidakHadir = 0;
        foreach ($groups as $g) {
            foreach ($g['items'] as $it) {
                if (!$it['is_included']) continue;
                $totalTerjadwal++;
                if ($it['status'] === 'HADIR') $totalHadir++;
                else $totalTidakHadir++;
            }
        }

        return [
            'tanggal' => $tanggal,
            'groups' => array_values($groups),
            'by_posko' => $byPosko,
            'summary' => [
                'total_terjadwal' => $totalTerjadwal,
                'total_hadir' => $totalHadir,
                'total_tidak_hadir' => $totalTidakHadir,
            ],
        ];
    }

    public static function saveAttendanceBulk(int $idPeriode, string $tanggal, array $items): int {
        $db = getDB();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            throw new InvalidArgumentException('Format tanggal tidak valid.');
        }
        $stmt = $db->prepare('INSERT INTO SiagaKhususKehadiran
            (id_periode, tanggal, id_regu, grup_hadir_no, nama_personil, status, keterangan, is_included)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              id_regu = VALUES(id_regu),
              status = VALUES(status),
              keterangan = VALUES(keterangan),
              is_included = VALUES(is_included)');
        $count = 0;
        $db->beginTransaction();
        try {
            foreach ($items as $it) {
                $nama = trim((string)($it['nama'] ?? ($it['nama_personil'] ?? '')));
                if ($nama === '') continue;
                $gNo = max(0, (int)($it['grup_hadir_no'] ?? 1));
                $idRegu = !empty($it['id_regu']) ? (int)$it['id_regu'] : null;
                $status = strtoupper(trim((string)($it['status'] ?? 'HADIR')));
                if (!in_array($status, self::VALID_STATUS, true)) $status = 'HADIR';
                $ket = trim((string)($it['keterangan'] ?? ''));
                $inc = isset($it['is_included']) ? ((bool)$it['is_included'] ? 1 : 0) : 1;
                $stmt->execute([$idPeriode, $tanggal, $idRegu, $gNo, $nama, $status, $ket, $inc]);
                $count++;
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $count;
    }

    /**
     * Sinkron status kehadiran (mis. sakit/cuti/izin) dari penyimpanan laporan shift atau Smart Parse WA.
     */
    public static function syncAttendanceFromLaporan(int $idPeriode, int $idPosko, string $tanggal, array $personilKehadiran): void {
        if (empty($personilKehadiran)) {
            return;
        }
        $daily = self::getDailyAttendance($idPeriode, $tanggal);
        $regus = self::getRegus($idPeriode);
        $defaultGrup = 1;
        foreach ($regus as $r) {
            if ((int)($r['id_posko'] ?? 0) === $idPosko) {
                $defaultGrup = (int)$r['grup_hadir_no'];
                break;
            }
        }

        // Bangun index nama terjadwal hari ini untuk pencocokan longgar (tanpa gelar)
        $cleanName = static fn(string $s): string => trim((string)preg_replace('/[^a-z0-9]+/', '', strtolower(explode(',', $s)[0])));
        $matchedBulk = [];
        foreach ($personilKehadiran as $pk) {
            $rawNama = trim((string)($pk['nama'] ?? ''));
            if ($rawNama === '') continue;
            $st = strtoupper(trim((string)($pk['status'] ?? 'HADIR')));
            if (!in_array($st, self::VALID_STATUS, true)) $st = 'HADIR';
            $ket = trim((string)($pk['keterangan'] ?? ''));
            $needle = $cleanName($rawNama);

            $found = null;
            foreach ($daily['groups'] as $g) {
                foreach ($g['items'] as $it) {
                    $hay = $cleanName((string)$it['nama']);
                    if ($needle !== '' && $hay !== '' && ($hay === $needle || str_contains($hay, $needle) || str_contains($needle, $hay))) {
                        $found = $it;
                        break 2;
                    }
                }
            }
            if ($found) {
                $matchedBulk[] = [
                    'nama' => $found['nama'],
                    'grup_hadir_no' => $found['grup_hadir_no'],
                    'id_regu' => $found['id_regu'],
                    'status' => $st,
                    'keterangan' => $ket,
                    'is_included' => $found['is_included'],
                ];
            } else {
                $matchedBulk[] = [
                    'nama' => $rawNama,
                    'grup_hadir_no' => $defaultGrup,
                    'id_regu' => null,
                    'status' => $st,
                    'keterangan' => $ket,
                    'is_included' => true,
                ];
            }
        }
        if (!empty($matchedBulk)) {
            self::saveAttendanceBulk($idPeriode, $tanggal, $matchedBulk);
        }
    }

    /**
     * Format teks WhatsApp Rekap Kehadiran Personil sesuai format resmi 3 halaman.
     */
    public static function formatWaKehadiran(array $periode, string $tanggal, array $dailyAttendance): string {
        $labelHari = SiagaKhususComposerService::hitungLabelHari($tanggal, $periode['tanggal_puncak'] ?? null, (string)$periode['tanggal_mulai']);
        $tglIndo = SiagaKhususComposerService::formatTanggalIndo($tanggal);
        $namaPeriode = mb_strtoupper((string)($periode['nama_periode'] ?? 'SIAGA SAR KHUSUS'));

        $lines = [
            "*Izin pimpinan, Rekap kehadiran personil {$namaPeriode} :*",
            '',
            "Hari/ tanggal : {$tglIndo} ({$labelHari})",
            '',
            'II. Kantor SAR Kendari',
            '*Pengawas :*',
            '1. Kepala Kantor Pencarian dan Pertolongan Kelas A Kendari',
            '2. Kasi Operasi dan Siaga KPP Kendari',
        ];

        $formatStatus = static function (array $it): string {
            $nama = (string)$it['nama'];
            $st = strtoupper((string)($it['status'] ?? 'HADIR'));
            $ket = trim((string)($it['keterangan'] ?? ''));
            if ($st === 'HADIR') {
                return $nama . '☑️';
            }
            $lbl = $ket !== '' ? $ket : match ($st) {
                'SAKIT' => 'sakit',
                'CUTI' => 'Cuti',
                'IZIN' => 'Izin',
                'DINAS_LUAR' => 'Dinas Luar',
                default => 'Tidak Hadir',
            };
            return $nama . ' (' . $lbl . ')';
        };

        $groupsByNo = [];
        foreach (($dailyAttendance['groups'] ?? []) as $g) {
            $groupsByNo[(int)$g['grup_hadir_no']] = $g;
        }

        // Pengawas tambahan / Humas / Pilot Drone (grup 0)
        if (!empty($groupsByNo[0]['items'])) {
            $pIdx = 3;
            foreach ($groupsByNo[0]['items'] as $it) {
                if (!$it['is_included']) continue;
                $low = strtolower((string)$it['nama']);
                if (str_contains($low, 'amiruddin') || str_contains($low, 'syaiful wijanarta')) {
                    continue;
                }
                $lines[] = $pIdx++ . '. ' . $formatStatus($it) . ($it['peran'] !== '' ? ' (' . $it['peran'] . ')' : '');
            }
        }

        // Grup 1: KPP Kendari per Regu (tampilkan semua regu piket yang diaktifkan/included)
        if (!empty($groupsByNo[1]['items'])) {
            $byRegu = [];
            foreach ($groupsByNo[1]['items'] as $it) {
                if (!$it['is_included']) continue;
                $rKey = ($it['nama_regu'] ?: 'TEAM') . '|' . ($it['kode_tugas'] ?: '') . '|' . ($it['lokasi_tugas'] ?: '');
                $byRegu[$rKey][] = $it;
            }
            foreach ($byRegu as $rKey => $items) {
                [$rName, $kode, $lok] = explode('|', $rKey);
                $tag = ($kode !== '' && $kode !== 'SK') ? " ({$kode} - {$lok})" : '';
                $lines[] = '';
                $lines[] = "*Personil Team " . ucwords(strtolower($rName)) . "{$tag} :*";
                foreach ($items as $i => $it) {
                    $lines[] = ($i + 1) . '. ' . $formatStatus($it);
                }
            }
        }

        // Grup 2..7: KN. SAR Pacitan, Kolaka & RB 307, Bau-Bau & RB 210, Wakatobi, Konawe Utara, USS Muna
        foreach ($groupsByNo as $gNo => $g) {
            if ($gNo <= 1) continue;
            $included = array_values(array_filter($g['items'], static fn(array $x): bool => (bool)$x['is_included']));
            if (empty($included)) continue;

            $reguNames = [];
            foreach ($included as $it) {
                $rn = strtoupper((string)($it['nama_regu'] ?? ''));
                if ($rn !== '' && $rn !== 'TAMBAHAN' && !in_array($rn, $reguNames, true)) {
                    $reguNames[] = $rn;
                }
            }
            $headerSuffix = ($gNo === 2 && !empty($reguNames)) ? (' ' . implode(',', $reguNames) . ' :') : '';
            $lines[] = '';
            $lines[] = '*' . $gNo . '.' . (string)$g['grup_hadir_nama'] . $headerSuffix . '*';
            foreach ($included as $i => $it) {
                $lines[] = ($i + 1) . '. ' . $formatStatus($it);
            }
        }

        $lines[] = '';
        $lines[] = 'Demikian Sebagai Laporan, Terima Kasih. 🙏🏻';
        return implode("\n", $lines);
    }

    /**
     * Menyimpan hasil impor jadwal AI ke database.
     */
    public static function applyImportedSchedule(int $idPeriode, array $parsedSchedule, bool $replaceExisting = false): array {
        $db = getDB();
        $regusIn = is_array($parsedSchedule['regus'] ?? null) ? $parsedSchedule['regus'] : [];
        if (empty($regusIn)) {
            throw new InvalidArgumentException('Hasil impor tidak mengandung daftar regu yang valid.');
        }

        $poskos = SiagaKhususModel::getPoskos($idPeriode, false);
        $reguSaved = 0;
        $jadwalSaved = 0;

        $db->beginTransaction();
        try {
            if ($replaceExisting) {
                $db->prepare('DELETE FROM SiagaKhususJadwal WHERE id_periode = ?')->execute([$idPeriode]);
                $db->prepare('DELETE FROM SiagaKhususRegu WHERE id_periode = ?')->execute([$idPeriode]);
            }

            $insJadwal = $db->prepare('INSERT INTO SiagaKhususJadwal (id_periode, id_regu, tanggal, kode_tugas, lokasi_tugas)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE kode_tugas = VALUES(kode_tugas), lokasi_tugas = VALUES(lokasi_tugas)');

            foreach ($regusIn as $r) {
                if (!is_array($r)) continue;
                $grupNama = trim((string)($r['grup_hadir_nama'] ?? 'Kantor SAR Kendari'));
                $namaRegu = trim((string)($r['nama_regu'] ?? ''));
                if ($namaRegu === '') continue;
                $grupNo = max(0, (int)($r['grup_hadir_no'] ?? 1));
                $sub = trim((string)($r['sub_satuan'] ?? $grupNama));
                $idPosko = self::matchPoskoId($poskos, [strtolower($sub), strtolower($grupNama)]);

                $idRegu = self::saveRegu([
                    'id_periode' => $idPeriode,
                    'id_posko' => $idPosko,
                    'grup_hadir_no' => $grupNo,
                    'grup_hadir_nama' => $grupNama,
                    'sub_satuan' => $sub,
                    'nama_regu' => $namaRegu,
                    'anggota' => is_array($r['anggota'] ?? null) ? $r['anggota'] : [],
                ]);
                $reguSaved++;

                foreach ((array)($r['jadwal'] ?? []) as $jw) {
                    $tgl = trim((string)($jw['tanggal'] ?? ''));
                    $kode = strtoupper(trim((string)($jw['kode_tugas'] ?? 'SK')));
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) continue;
                    $insJadwal->execute([$idPeriode, $idRegu, $tgl, $kode ?: 'SK', self::resolveLokasiKode($kode ?: 'SK')]);
                    $jadwalSaved++;
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['regu_saved' => $reguSaved, 'jadwal_saved' => $jadwalSaved];
    }
}
