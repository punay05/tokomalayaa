
<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

// =========================================================
// IDENTITAS TOKO DARI PENGATURAN TOKO
// =========================================================
require_once __DIR__ . '/../config/pengaturan_toko.php';
$pengaturanToko = ambilPengaturanToko($conn);
$namaToko = trim((string)($pengaturanToko['nama_toko'] ?? '')) ?: 'Toko Malaya';
$logoToko = trim((string)($pengaturanToko['logo'] ?? ''));
$faviconToko = trim((string)($pengaturanToko['favicon'] ?? ''));
$taglineToko = trim((string)($pengaturanToko['tagline'] ?? ''));
$deskripsiToko = trim((string)($pengaturanToko['deskripsi'] ?? ''));
$alamatToko = trim((string)($pengaturanToko['alamat'] ?? ''));
$teleponToko = trim((string)($pengaturanToko['telepon'] ?? ''));
$emailToko = trim((string)($pengaturanToko['email'] ?? ''));
$whatsappToko = trim((string)($pengaturanToko['whatsapp'] ?? ''));
$logoToko = $logoToko !== '' ? $logoToko : '../assets/SembakoKu (3).png';
$faviconToko = $faviconToko !== '' ? $faviconToko : '../assets/SembakoKu (3).png';
if ($logoToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $logoToko)) {
    $logoToko = '../' . ltrim($logoToko, '/');
}
if ($faviconToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $faviconToko)) {
    $faviconToko = '../' . ltrim($faviconToko, '/');
}


// =========================================================
// AUTHENTICATION & AUTHORIZATION
// =========================================================

if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (!in_array($_SESSION['role'] ?? '', ['admin', 'pemilik'], true)) {
    header('Location: ../index.php');
    exit;
}

$id_admin = (int) $_SESSION['id_user'];
$nama_admin = $_SESSION['nama'] ?? 'Admin';

// =========================================================
// HELPER
// =========================================================

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rp($value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function postString(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) || is_numeric($value)
        ? trim((string) $value)
        : $default;
}

function postInt(string $key): ?int
{
    $value = $_POST[$key] ?? null;

    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $validated = filter_var($value, FILTER_VALIDATE_INT);

    return $validated === false ? null : (int) $validated;
}

function hasTable(mysqli $conn, string $table): bool
{
    $result = mysqli_query($conn, 'SHOW TABLES');

    if (!$result) {
        return false;
    }

    while ($row = mysqli_fetch_row($result)) {
        if (($row[0] ?? '') === $table) {
            mysqli_free_result($result);
            return true;
        }
    }

    mysqli_free_result($result);
    return false;
}

function hasColumn(mysqli $conn, string $table, string $column): bool
{
    if (
        !preg_match('/^[a-zA-Z0-9_]+$/', $table)
        || !preg_match('/^[a-zA-Z0-9_]+$/', $column)
    ) {
        return false;
    }

    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$table`");

    if (!$result) {
        return false;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        if (($row['Field'] ?? '') === $column) {
            mysqli_free_result($result);
            return true;
        }
    }

    mysqli_free_result($result);
    return false;
}

function logPenggajianError(Throwable $exception): void
{
    error_log(
        '[TOKO MALAYA PENGGAJIAN] ' .
        $exception->getMessage() .
        ' | File: ' . $exception->getFile() .
        ' | Line: ' . $exception->getLine()
    );
}

function preparePenggajian(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query penggajian.');
    }

    return $stmt;
}

// =========================================================
// PERHITUNGAN GAJI
// =========================================================

function hitungGaji(
    mysqli $conn,
    int $uid,
    string $awal,
    string $akhir,
    float $gaji
): array {

    $hasil = [
        'total_jadwal' => 0,
        'total_hadir' => 0,
        'total_terlambat' => 0,
        'total_izin' => 0,
        'total_cuti' => 0,
        'total_tidak_hadir' => 0,
        'total_jam_lembur' => 0,
        'total_upah_lembur' => 0,
        'total_potongan_izin' => 0,
        'total_potongan_tidak_hadir' => 0,
        'total_denda' => 0,
        'gaji_bersih' => 0
    ];

    // -----------------------------------------------------
    // PENGAJUAN CUTI DAN IZIN YANG DISETUJUI
    // -----------------------------------------------------

    $pengajuan = [];

    $sql = "
        SELECT
            jenis_pengajuan,
            tanggal_mulai,
            tanggal_selesai
        FROM pengajuan_cuti_izin
        WHERE id_user = ?
          AND status = 'Disetujui'
          AND tanggal_mulai <= ?
          AND tanggal_selesai >= ?
    ";

    $stmt = preparePenggajian($conn, $sql);

    mysqli_stmt_bind_param($stmt, 'iss', $uid, $akhir, $awal);

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Gagal membaca data pengajuan.');
    }

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Gagal mengambil data pengajuan.');
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $mulai = max($awal, $row['tanggal_mulai']);
        $selesai = min($akhir, $row['tanggal_selesai']);

        $tanggal = new DateTime($mulai);
        $batas = new DateTime($selesai);

        $jenisPengajuan = strtolower(
            trim((string) $row['jenis_pengajuan'])
        );

        while ($tanggal <= $batas) {
            $pengajuan[$tanggal->format('Y-m-d')] = $jenisPengajuan;
            $tanggal->modify('+1 day');
        }
    }

    mysqli_stmt_close($stmt);

    // -----------------------------------------------------
    // JADWAL SHIFT DAN ABSENSI
    // -----------------------------------------------------

    $sql = "
        SELECT
            j.id_jadwal,
            j.tanggal,
            s.jam_mulai,
            s.jam_selesai,
            s.toleransi_menit,
            a.jam_masuk,
            a.jam_pulang,
            a.status_masuk,
            a.status AS status_absensi,
            a.menit_terlambat,
            a.denda
        FROM jadwal_shift j
        JOIN shift s
            ON s.id_shift = j.id_shift
        LEFT JOIN absensi a
            ON a.id_jadwal = j.id_jadwal
        WHERE j.id_user = ?
          AND j.tanggal BETWEEN ? AND ?
        ORDER BY j.tanggal
    ";

    $stmt = preparePenggajian($conn, $sql);

    mysqli_stmt_bind_param($stmt, 'iss', $uid, $awal, $akhir);

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Gagal membaca data absensi.');
    }

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Gagal mengambil data absensi.');
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $hasil['total_jadwal']++;

        $tanggal = $row['tanggal'];
        $masuk = $row['jam_masuk'];
        $pulang = $row['jam_pulang'];

        // Tidak ada jam masuk.
        if (empty($masuk)) {
            $jenisPengajuan = $pengajuan[$tanggal] ?? '';

            if ($jenisPengajuan === 'cuti') {
                $hasil['total_cuti']++;
            } elseif ($jenisPengajuan === 'izin') {
                $hasil['total_izin']++;
            } else {
                $hasil['total_tidak_hadir']++;
            }

            continue;
        }

        // Hadir.
        $hasil['total_hadir']++;

        $statusMasuk = strtolower(
            trim((string) ($row['status_masuk'] ?? ''))
        );

        $statusAbsensi = strtolower(
            trim((string) ($row['status_absensi'] ?? ''))
        );

        $menitTerlambat = (int) ($row['menit_terlambat'] ?? 0);

        if (
            $statusMasuk === 'terlambat'
            || $statusAbsensi === 'terlambat'
            || $menitTerlambat > 0
        ) {
            $hasil['total_terlambat']++;
        }

        // Lembur.
        if (!empty($pulang) && !empty($row['jam_selesai'])) {
            $jamMulai = strtotime($row['jam_mulai']);
            $jamSelesai = strtotime($row['jam_selesai']);
            $jamPulang = strtotime($pulang);

            if (
                $jamMulai !== false
                && $jamSelesai !== false
                && $jamPulang !== false
            ) {
                if ($jamSelesai < $jamMulai) {
                    $jamSelesai += 86400;
                }

                if ($jamPulang < $jamMulai) {
                    $jamPulang += 86400;
                }

                $selisih = $jamPulang - $jamSelesai;

                if ($selisih > 0) {
                    $jamLembur = (int) floor($selisih / 3600);
                    $hasil['total_jam_lembur'] += $jamLembur;
                }
            }
        }
    }

    mysqli_stmt_close($stmt);

    // -----------------------------------------------------
    // NOMINAL GAJI
    // -----------------------------------------------------

    $hasil['total_denda'] =
        $hasil['total_terlambat'] * $gaji * 0.02;

    $hasil['total_potongan_izin'] =
        $hasil['total_izin'] * $gaji * 0.10;

    $hasil['total_potongan_tidak_hadir'] =
        $hasil['total_tidak_hadir'] * $gaji * 0.10;

    $hasil['total_upah_lembur'] =
        $hasil['total_jam_lembur'] * $gaji * 0.02;

    $hasil['gaji_bersih'] = max(
        0,
        $gaji
        + $hasil['total_upah_lembur']
        - $hasil['total_potongan_izin']
        - $hasil['total_potongan_tidak_hadir']
        - $hasil['total_denda']
    );

    return $hasil;
}

// =========================================================
// PERIODE PENGGAJIAN
// =========================================================

$bulanInput = filter_input(INPUT_GET, 'bulan', FILTER_VALIDATE_INT);
$tahunInput = filter_input(INPUT_GET, 'tahun', FILTER_VALIDATE_INT);

$bulan = (
    $bulanInput !== false
    && $bulanInput !== null
    && $bulanInput >= 1
    && $bulanInput <= 12
) ? $bulanInput : (int) date('n');

$tahun = (
    $tahunInput !== false
    && $tahunInput !== null
    && $tahunInput >= 2020
    && $tahunInput <= 2100
) ? $tahunInput : (int) date('Y');

$awal = sprintf('%04d-%02d-01', $tahun, $bulan);
$akhir = date('Y-m-t', strtotime($awal));

$namaBulan = [
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
];

$csrf = csrf_token();

$pesan = '';
$jenis = 'success';

// =========================================================
// PEMERIKSAAN TABEL DATABASE
// =========================================================

$siap = true;

$tabelWajib = [
    'users',
    'profil_karyawan',
    'jadwal_shift',
    'shift',
    'absensi',
    'pengajuan_cuti_izin',
    'penggajian'
];

foreach ($tabelWajib as $table) {
    if (!hasTable($conn, $table)) {
        $siap = false;
        break;
    }
}

// =========================================================
// PEMERIKSAAN KOLOM DATABASE
// =========================================================

$kolomSiap = $siap;

$kolomWajib = [
    'users' => [
        'id_user', 'nama', 'role'
    ],
    'profil_karyawan' => [
        'id_user', 'jabatan', 'gaji_bulanan', 'aktif'
    ],
    'jadwal_shift' => [
        'id_jadwal', 'id_user', 'id_shift', 'tanggal'
    ],
    'shift' => [
        'id_shift', 'jam_mulai', 'jam_selesai', 'toleransi_menit'
    ],
    'absensi' => [
        'id_jadwal', 'jam_masuk', 'jam_pulang',
        'status_masuk', 'status', 'menit_terlambat', 'denda'
    ],
    'pengajuan_cuti_izin' => [
        'id_user', 'jenis_pengajuan',
        'tanggal_mulai', 'tanggal_selesai', 'status'
    ],
    'penggajian' => [
        'id_penggajian', 'id_user', 'bulan', 'tahun',
        'gaji_pokok', 'total_jadwal', 'total_hadir',
        'total_terlambat', 'total_izin', 'total_cuti',
        'total_tidak_hadir', 'total_jam_lembur',
        'total_upah_lembur', 'total_potongan_izin',
        'total_potongan_tidak_hadir', 'total_denda',
        'gaji_bersih', 'status_pembayaran',
        'tanggal_bayar', 'dibayar_oleh'
    ]
];

if ($kolomSiap) {
    foreach ($kolomWajib as $table => $columns) {
        foreach ($columns as $column) {
            if (!hasColumn($conn, $table, $column)) {
                $kolomSiap = false;
                break 2;
            }
        }
    }
}

// =========================================================
// PROFIL KARYAWAN OTOMATIS
// =========================================================

if ($siap && $kolomSiap) {
    try {
        $sql = "
            INSERT INTO profil_karyawan (id_user, gaji_bulanan)
            SELECT u.id_user, 0
            FROM users u
            LEFT JOIN profil_karyawan p
                ON p.id_user = u.id_user
            WHERE u.role = 'karyawan'
              AND p.id_user IS NULL
        ";

        mysqli_query($conn, $sql);

    } catch (Throwable $exception) {
        logPenggajianError($exception);
    }
}

// =========================================================
// UBAH GAJI POKOK
// =========================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && postString('aksi') === 'ubah_gaji'
) {
    $token = postString('csrf_token');
    $uid = postInt('id_user');
    $gajiInput = postString('gaji_bulanan');

    if (!verify_csrf($token)) {
        http_response_code(403);
        $pesan = 'Sesi formulir tidak valid. Muat ulang halaman.';
        $jenis = 'error';

    } elseif (
        !$siap
        || !$kolomSiap
        || !$uid
        || $gajiInput === ''
        || !is_numeric($gajiInput)
        || (float) $gajiInput < 0
        || (float) $gajiInput > 999999999999
    ) {
        $pesan = 'Data perubahan gaji tidak valid.';
        $jenis = 'error';

    } else {
        try {
            $gajiBaru = (float) $gajiInput;

            $stmt = preparePenggajian(
                $conn,
                "SELECT u.id_user
                 FROM users u
                 JOIN profil_karyawan p
                    ON p.id_user = u.id_user
                 WHERE u.id_user = ?
                   AND u.role = 'karyawan'
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, 'i', $uid);
            mysqli_stmt_execute($stmt);

            $pegawai = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if (!$pegawai) {
                throw new RuntimeException('Karyawan tidak ditemukan.');
            }

            $stmt = preparePenggajian(
                $conn,
                "UPDATE profil_karyawan
                 SET gaji_bulanan = ?
                 WHERE id_user = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'di',
                $gajiBaru,
                $uid
            );

            if (!mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                throw new RuntimeException('Gagal menyimpan perubahan gaji.');
            }

            mysqli_stmt_close($stmt);

            $pesan = 'Gaji pokok berhasil diperbarui.';

        } catch (Throwable $exception) {
            logPenggajianError($exception);

            $pesan = $exception->getMessage() === 'Karyawan tidak ditemukan.'
                ? 'Karyawan tidak ditemukan.'
                : 'Terjadi kesalahan saat memperbarui gaji pokok.';

            $jenis = 'error';
        }
    }
}

// =========================================================
// PROSES PEMBAYARAN GAJI
// =========================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && postString('aksi') === 'bayar'
) {
    $tokenValid = verify_csrf(postString('csrf_token'));
    $uid = postInt('id_user');
    $bulanPost = postInt('bulan');
    $tahunPost = postInt('tahun');

    if (
        !$tokenValid
        || !$siap
        || !$kolomSiap
        || !$uid
        || $bulanPost !== $bulan
        || $tahunPost !== $tahun
    ) {
        http_response_code(403);
        $pesan = 'Permintaan tidak valid. Muat ulang halaman.';
        $jenis = 'error';

    } else {
        $transaksiAktif = false;

        try {
            mysqli_begin_transaction($conn);
            $transaksiAktif = true;

            // Kunci baris karyawan untuk mencegah pembayaran bersamaan.

            $stmt = preparePenggajian(
                $conn,
                "SELECT id_user
                 FROM users
                 WHERE id_user = ?
                   AND role = 'karyawan'
                 LIMIT 1
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, 'i', $uid);
            mysqli_stmt_execute($stmt);

            $pegawaiAda = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if (!$pegawaiAda) {
                throw new RuntimeException('Karyawan tidak ditemukan.');
            }

            // Periksa pembayaran periode yang sama.

            $stmt = preparePenggajian(
                $conn,
                "SELECT id_penggajian
                 FROM penggajian
                 WHERE id_user = ?
                   AND bulan = ?
                   AND tahun = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'iii',
                $uid,
                $bulan,
                $tahun
            );

            mysqli_stmt_execute($stmt);

            $dataLama = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if ($dataLama) {
                throw new RuntimeException(
                    'Penggajian periode ini sudah tercatat dan tidak dapat dibayar ulang.'
                );
            }

            // Ambil gaji pokok karyawan aktif.

            $stmt = preparePenggajian(
                $conn,
                "SELECT
                    u.id_user,
                    p.gaji_bulanan
                 FROM users u
                 JOIN profil_karyawan p
                    ON p.id_user = u.id_user
                 WHERE u.id_user = ?
                   AND u.role = 'karyawan'
                   AND p.aktif = 1
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, 'i', $uid);
            mysqli_stmt_execute($stmt);

            $pegawai = mysqli_fetch_assoc(
                mysqli_stmt_get_result($stmt)
            );

            mysqli_stmt_close($stmt);

            if (!$pegawai) {
                throw new RuntimeException(
                    'Data karyawan tidak ditemukan atau tidak aktif.'
                );
            }

            $gaji = (float) $pegawai['gaji_bulanan'];

            if ($gaji < 0) {
                throw new RuntimeException('Nominal gaji tidak valid.');
            }

            // Hitung gaji berdasarkan data periode.

            $h = hitungGaji(
                $conn,
                $uid,
                $awal,
                $akhir,
                $gaji
            );

            // Simpan snapshot penggajian.

            $sql = "
                INSERT INTO penggajian (
                    id_user,
                    bulan,
                    tahun,
                    gaji_pokok,
                    total_jadwal,
                    total_hadir,
                    total_terlambat,
                    total_izin,
                    total_cuti,
                    total_tidak_hadir,
                    total_jam_lembur,
                    total_upah_lembur,
                    total_potongan_izin,
                    total_potongan_tidak_hadir,
                    total_denda,
                    gaji_bersih,
                    status_pembayaran,
                    tanggal_bayar,
                    dibayar_oleh
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    'Dibayar', NOW(), ?
                )
            ";

            $stmt = preparePenggajian($conn, $sql);

            mysqli_stmt_bind_param(
                $stmt,
                'iiidiiiiiiidddddi',
                $uid,
                $bulan,
                $tahun,
                $gaji,
                $h['total_jadwal'],
                $h['total_hadir'],
                $h['total_terlambat'],
                $h['total_izin'],
                $h['total_cuti'],
                $h['total_tidak_hadir'],
                $h['total_jam_lembur'],
                $h['total_upah_lembur'],
                $h['total_potongan_izin'],
                $h['total_potongan_tidak_hadir'],
                $h['total_denda'],
                $h['gaji_bersih'],
                $id_admin
            );

            if (!mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                throw new RuntimeException('Gagal menyimpan pembayaran gaji.');
            }

            mysqli_stmt_close($stmt);

            mysqli_commit($conn);
            $transaksiAktif = false;

            $pesan = 'Pembayaran gaji berhasil dicatat dan disimpan sebagai riwayat tetap.';

        } catch (Throwable $exception) {
            if ($transaksiAktif) {
                try {
                    mysqli_rollback($conn);
                } catch (Throwable $rollbackError) {
                    logPenggajianError($rollbackError);
                }
            }

            logPenggajianError($exception);

            $pesanAman = [
                'Karyawan tidak ditemukan.',
                'Penggajian periode ini sudah tercatat dan tidak dapat dibayar ulang.',
                'Data karyawan tidak ditemukan atau tidak aktif.',
                'Nominal gaji tidak valid.'
            ];

            $pesan = in_array(
                $exception->getMessage(),
                $pesanAman,
                true
            )
                ? $exception->getMessage()
                : 'Terjadi kesalahan saat menyimpan pembayaran gaji. Periksa log aplikasi.';

            $jenis = 'error';
        }
    }
}

// =========================================================
// REKAP PENGGAJIAN
// =========================================================

$rows = [];

$sumGaji = 0;
$sumDenda = 0;
$sumLembur = 0;
$sumPotongan = 0;
$sumPaid = 0;

if ($siap && $kolomSiap) {
    try {
        $sql = "
            SELECT
                u.id_user,
                u.nama,
                COALESCE(p.jabatan, 'Karyawan') AS jabatan,
                COALESCE(p.gaji_bulanan, 0) AS gaji_bulanan,

                pg.id_penggajian,
                pg.status_pembayaran,
                pg.gaji_pokok AS gaji_tersimpan,
                pg.total_jadwal AS jadwal_tersimpan,
                pg.total_hadir AS hadir_tersimpan,
                pg.total_terlambat AS terlambat_tersimpan,
                pg.total_izin AS izin_tersimpan,
                pg.total_cuti AS cuti_tersimpan,
                pg.total_tidak_hadir AS tidak_hadir_tersimpan,
                pg.total_jam_lembur AS jam_lembur_tersimpan,
                pg.total_upah_lembur AS upah_lembur_tersimpan,
                pg.total_potongan_izin AS potongan_izin_tersimpan,
                pg.total_potongan_tidak_hadir AS potongan_tidak_hadir_tersimpan,
                pg.total_denda AS denda_tersimpan,
                pg.gaji_bersih AS bersih_tersimpan,
                pg.tanggal_bayar

            FROM users u

            JOIN profil_karyawan p
                ON p.id_user = u.id_user

            LEFT JOIN penggajian pg
                ON pg.id_user = u.id_user
                AND pg.bulan = ?
                AND pg.tahun = ?

            WHERE u.role = 'karyawan'
              AND p.aktif = 1

            ORDER BY u.nama
        ";

        $stmt = preparePenggajian($conn, $sql);

        mysqli_stmt_bind_param($stmt, 'ii', $bulan, $tahun);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $gaji = (float) $row['gaji_bulanan'];

            if (($row['status_pembayaran'] ?? '') === 'Dibayar') {
                $row['gaji_bulanan_tampil'] = (float) $row['gaji_tersimpan'];
                $row['total_jadwal'] = (int) $row['jadwal_tersimpan'];
                $row['total_hadir'] = (int) $row['hadir_tersimpan'];
                $row['total_terlambat'] = (int) $row['terlambat_tersimpan'];
                $row['total_izin'] = (int) $row['izin_tersimpan'];
                $row['total_cuti'] = (int) $row['cuti_tersimpan'];
                $row['total_tidak_hadir'] = (int) $row['tidak_hadir_tersimpan'];
                $row['total_jam_lembur'] = (int) $row['jam_lembur_tersimpan'];
                $row['total_upah_lembur'] = (float) $row['upah_lembur_tersimpan'];
                $row['total_potongan_izin'] = (float) $row['potongan_izin_tersimpan'];
                $row['total_potongan_tidak_hadir'] = (float) $row['potongan_tidak_hadir_tersimpan'];
                $row['total_denda'] = (float) $row['denda_tersimpan'];
                $row['gaji_bersih'] = (float) $row['bersih_tersimpan'];

            } else {
                $h = hitungGaji(
                    $conn,
                    (int) $row['id_user'],
                    $awal,
                    $akhir,
                    $gaji
                );

                foreach ($h as $key => $value) {
                    $row[$key] = $value;
                }

                $row['gaji_bulanan_tampil'] = $gaji;
            }

            $rows[] = $row;

            $sumGaji += $row['gaji_bulanan_tampil'];
            $sumDenda += $row['total_denda'];
            $sumLembur += $row['total_upah_lembur'];

            $sumPotongan +=
                $row['total_potongan_izin']
                + $row['total_potongan_tidak_hadir']
                + $row['total_denda'];

            if (($row['status_pembayaran'] ?? '') === 'Dibayar') {
                $sumPaid += $row['gaji_bersih'];
            }
        }

        mysqli_stmt_close($stmt);

    } catch (Throwable $exception) {
        logPenggajianError($exception);

        $pesan = 'Gagal memuat rekap penggajian. Periksa struktur database dan log aplikasi.';
        $jenis = 'error';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Penggajian Karyawan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Arial,sans-serif;background:#f5f7fb;color:#172033}
body.menu-open{overflow:hidden}
a{text-decoration:none;color:inherit}
button,input,select{font-family:inherit}

.topbar{
    height:72px;background:#fff;border-bottom:1px solid #e5e7eb;
    display:flex;align-items:center;justify-content:space-between;
    padding:0 24px;position:sticky;top:0;z-index:900
}
.topbar-left{display:flex;align-items:center;gap:14px}
.hamburger{
    width:42px;height:42px;border:0;border-radius:10px;
    background:#f1f5f9;color:#1e293b;font-size:23px;cursor:pointer
}
.brand{display:flex;align-items:center;gap:10px}
.logo{width:44px;height:44px;border-radius:10px;background:#1677d2;overflow:hidden}
.logo img{width:100%;height:100%;object-fit:contain}
.brandtext{display:flex;flex-direction:column;gap:3px}
.brandtext strong{font-size:17px}
.brandtext span{font-size:12px;color:#64748b}
.user{display:flex;align-items:center;gap:10px}
.avatar{
    width:38px;height:38px;border-radius:50%;background:#e0efff;
    color:#1265a7;display:flex;align-items:center;justify-content:center;font-weight:800
}
.user-info{display:flex;flex-direction:column;gap:3px}
.user-info strong{font-size:13px}
.user-info span{font-size:11px;color:#64748b}

/* DRAWER */

.menu-overlay{
    position:fixed;inset:0;background:rgba(15,23,42,.45);
    z-index:1000;opacity:0;visibility:hidden;
    pointer-events:none;transition:.25s
}
.menu-overlay.show{opacity:1;visibility:visible;pointer-events:auto}
.drawer{
    position:fixed;top:0;left:0;width:335px;max-width:86%;
    height:100vh;height:100dvh;background:#fff;z-index:1100;
    transform:translateX(-100%);transition:.28s;
    display:flex;flex-direction:column;
    box-shadow:8px 0 30px rgba(15,23,42,.12)
}
.drawer.show{transform:translateX(0)}
.drawer-header{
    min-height:75px;padding:14px 22px;border-bottom:1px solid #e5e7eb;
    display:flex;align-items:center;justify-content:space-between
}
.drawer-brand{display:flex;align-items:center;gap:10px}
.drawer-logo{
    width:43px;height:43px;border-radius:10px;
    background:#1677d2;overflow:hidden
}
.drawer-logo img{width:100%;height:100%;object-fit:contain}
.drawer-brand-text{display:flex;flex-direction:column;gap:4px}
.drawer-brand-text strong{font-size:15px;font-weight:700;color:#172b45}
.drawer-brand-text span{font-size:11px;color:#64748b}
.drawer-close{
    width:34px;height:34px;border:0;border-radius:9px;
    background:#f1f5f9;font-size:22px;cursor:pointer;color:#334155
}
.drawer-user{
    margin:17px 18px 12px;padding:13px;border:1px solid #dbe4ee;
    background:#f8fafc;border-radius:12px;
    display:flex;align-items:center;gap:11px
}
.drawer-avatar{
    width:39px;height:39px;min-width:39px;border-radius:50%;
    background:#e0efff;color:#1265a7;display:flex;
    align-items:center;justify-content:center;font-size:14px;font-weight:700
}
.drawer-user-info{display:flex;flex-direction:column;gap:4px}
.drawer-user-info strong{font-size:13px;font-weight:700;color:#172b45}
.drawer-user-info span{font-size:11px;color:#64748b}
.drawer-menu{padding:9px 15px 20px;overflow-y:auto;flex:1}
.menu-label{
    padding:10px 12px 8px;margin-bottom:4px;font-size:10px;
    font-weight:700;color:#94a3b8;letter-spacing:1px
}
.menu-link{
    min-height:42px;display:flex;align-items:center;gap:11px;
    padding:10px 12px;margin-bottom:4px;border-radius:9px;
    color:#475569;font-size:13px;font-weight:400;transition:.2s
}
.menu-link:hover{background:#f1f5f9;color:#0879e8}
.menu-link.active{
    background:#e5f1ff;color:#0879e8;font-weight:700;position:relative
}
.menu-link.active:before{
    content:"";position:absolute;left:0;top:8px;bottom:8px;
    width:3px;background:#0879e8;border-radius:0 4px 4px 0
}
.menu-icon{width:18px;min-width:18px;text-align:center;font-size:14px}
.drawer-footer{border-top:1px solid #e5e7eb;padding:12px 15px 17px}
.logout-form{margin:0}
.logout-link{
    width:100%;min-height:42px;padding:10px 12px;display:flex;
    align-items:center;gap:11px;border:0;background:transparent;
    border-radius:9px;color:#ef4444;font-size:13px;font-weight:400;
    font-family:inherit;text-align:left;cursor:pointer
}
.logout-link:hover{background:#fef2f2}

/* KONTEN */

.main{max-width:1450px;margin:auto;padding:30px 24px 55px}
h1{font-size:28px;color:#102a43;margin-bottom:7px}
.sub{font-size:14px;color:#64748b;margin-bottom:22px;line-height:1.6}
.notice{
    padding:13px 15px;border-radius:10px;margin-bottom:17px;
    font-size:13px;line-height:1.6
}
.success{background:#e9f9f2;color:#047857;border:1px solid #b8ead4}
.error{background:#fff0f0;color:#b91c1c;border:1px solid #fecaca}
.warning{background:#fff7df;color:#92400e;border:1px solid #fde68a}

.filters,.card,.stat{
    background:#fff;border:1px solid #e3e9f1;border-radius:14px;
    box-shadow:0 3px 12px #0f172a0a
}
.filters{
    padding:17px;display:flex;align-items:end;gap:12px;
    margin-bottom:20px;flex-wrap:wrap
}
.field{display:flex;flex-direction:column;gap:7px;min-width:150px}
label{font-size:12px;font-weight:700;color:#334155}
select,input[type="number"],input[type="text"]{
    height:42px;padding:9px 11px;border:1px solid #d8e0e9;
    border-radius:8px;background:#fff;width:100%;color:#172033
}
.btn{
    height:42px;border:0;border-radius:8px;padding:0 16px;
    background:#1677d2;color:white;font-weight:700;cursor:pointer
}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:15px;margin-bottom:20px}
.stat{padding:18px}
.stat span{font-size:12px;color:#64748b;font-weight:700}
.stat strong{
    display:block;font-size:21px;color:#155fa0;margin-top:10px;
    overflow-wrap:anywhere
}
.card{padding:20px;overflow:hidden}
.card h2{font-size:17px;margin-bottom:6px}
.card p{font-size:12px;color:#64748b;margin-bottom:16px;line-height:1.5}
.tablewrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:1500px}
th{
    background:#f1f5f9;color:#475569;text-align:left;
    font-size:11px;padding:12px 10px;white-space:nowrap
}
td{
    padding:13px 10px;border-bottom:1px solid #edf0f4;
    font-size:12px;color:#334155;vertical-align:middle
}
.money{font-weight:800;color:#155fa0;white-space:nowrap}
.badge{
    display:inline-block;padding:6px 9px;border-radius:20px;
    font-size:10px;font-weight:700;white-space:nowrap
}
.paid{background:#dcfce7;color:#166534}
.unpaid{background:#fff7df;color:#92400e}
.paybtn,.editbtn{
    border:0;border-radius:7px;color:white;padding:8px 10px;
    font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap
}
.paybtn{background:#1677d2}
.editbtn{background:#0f766e;margin-bottom:5px}
.paybtn:disabled{background:#94a3b8;cursor:not-allowed}
.small{font-size:10px;color:#94a3b8;margin-top:4px}
.note{
    margin-top:15px;background:#f8fafc;border-radius:9px;
    padding:13px;color:#64748b;font-size:11px;line-height:1.8
}
.empty{text-align:center;padding:28px;color:#64748b}

.modal-overlay{
    display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);
    z-index:2000;align-items:center;justify-content:center;padding:15px
}
.modal-overlay.show{display:flex}
.modal{
    width:100%;max-width:430px;background:#fff;border-radius:15px;
    padding:24px;box-shadow:0 20px 60px rgba(15,23,42,.2)
}
.modal h2{font-size:20px;color:#102a43;margin-bottom:8px}
.modal-desc{font-size:13px;color:#64748b;line-height:1.6;margin-bottom:20px}
.modal .field{margin-bottom:16px}
.modal-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:20px}
.btn-cancel{
    height:42px;padding:0 16px;border:1px solid #d8e0e9;
    background:#fff;border-radius:8px;cursor:pointer;font-weight:700
}
.btn-save{
    height:42px;padding:0 17px;border:0;background:#1677d2;
    color:#fff;border-radius:8px;cursor:pointer;font-weight:700
}
.help{font-size:11px;color:#94a3b8;margin-top:6px;line-height:1.5}

@media(max-width:1000px){
    .stats{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:700px){
    .topbar{padding:0 15px}
    .brandtext,.user-info{display:none}
    .main{padding:23px 14px}
    .stats{grid-template-columns:1fr}
    .filters{align-items:stretch;flex-direction:column}
    .field{width:100%}
    .filters button{width:100%}
    .modal{padding:19px}
}
</style>
</head>

<body>

<div class="menu-overlay" id="menuOverlay" onclick="closeMenu()"></div>

<aside class="drawer" id="drawer">

    <div class="drawer-header">
        <div class="drawer-brand">
            <div class="drawer-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin / Pemilik</span>
            </div>
        </div>

        <button type="button" class="drawer-close" onclick="closeMenu()">×</button>
    </div>

    <div class="drawer-user">
        <div class="drawer-avatar">
            <?= e(strtoupper(substr($nama_admin, 0, 1))) ?>
        </div>

        <div class="drawer-user-info">
            <strong><?= e($nama_admin) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link">
            <span class="menu-icon">🏠</span>Dashboard
        </a>

        <a href="produk.php" class="menu-link">
            <span class="menu-icon">📦</span>Produk dan Kategori
        </a>

        <a href="voucher.php" class="menu-link">
            <span class="menu-icon">🎟️</span>Promo & Voucher
        </a>

        <a href="pengguna.php" class="menu-link">
            <span class="menu-icon">👥</span>Pengguna
        </a>

        <a href="crm_pelanggan.php" class="menu-link">
            <span class="menu-icon">💙</span>CRM
        </a>

        <a href="stok.php" class="menu-link">
            <span class="menu-icon">📦</span>Stok & Supplier
        </a>

        <a href="pengeluaran.php" class="menu-link">
            <span class="menu-icon">🧾</span>Pengeluaran
        </a>

        <a href="laporan.php" class="menu-link">
            <span class="menu-icon">📊</span>Laporan
        </a>

        <a href="retur.php" class="menu-link">
            <span class="menu-icon">↩️</span>Manajemen Retur
        </a>

        <a href="blog.php" class="menu-link">
            <span class="menu-icon">📰</span>Blog / Berita
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php" class="menu-link">
            <span class="menu-icon">🗓️</span>Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php" class="menu-link active">
            <span class="menu-icon">💰</span>Penggajian Karyawan
        </a>

        <a href="pengajuan_cuti.php" class="menu-link">
            <span class="menu-icon">📝</span>Pengajuan Cuti & Izin
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php" class="menu-link">
            <span class="menu-icon">👤</span>Profil
        </a>

        <a href="pengaturan.php" class="menu-link">
            <span class="menu-icon">⚙️</span>
            Pengaturan Toko
        </a>

    </nav>

    <div class="drawer-footer">
        <form action="../auth/logout.php" method="POST" class="logout-form"
              onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
            <?= csrf_field(); ?>
            <button type="submit" class="logout-link">
                <span class="menu-icon">🚪</span>Keluar
            </button>
        </form>
    </div>

</aside>

<header class="topbar">

    <div class="topbar-left">

        <button type="button" class="hamburger"
            onclick="toggleMenu()"
            aria-label="Buka menu"
            aria-controls="drawer"
            aria-expanded="false"
            id="menuToggle">☰</button>

        <a href="dashboard.php" class="brand">

            <div class="logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="brandtext">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin</span>
            </div>

        </a>

    </div>

    <div class="user">
        <div class="avatar">
            <?= e(strtoupper(substr($nama_admin, 0, 1))) ?>
        </div>

        <div class="user-info">
            <strong><?= e($nama_admin) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

</header>

<main class="main">

    <h1>Penggajian Karyawan</h1>

    <div class="sub">
        Kelola gaji pokok, lembur, keterlambatan, izin, cuti, dan ketidakhadiran karyawan.
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="notice <?= e($jenis) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if (!$siap): ?>

        <div class="notice warning">
            Salah satu tabel yang dibutuhkan belum tersedia. Periksa database.
        </div>

    <?php elseif (!$kolomSiap): ?>

        <div class="notice warning">
            Kolom database yang dibutuhkan belum lengkap. Periksa struktur tabel absensi dan penggajian.
        </div>

    <?php endif; ?>

    <form method="GET" class="filters">

        <div class="field">
            <label for="bulan">Bulan</label>

            <select name="bulan" id="bulan">
                <?php foreach ($namaBulan as $n => $nm): ?>
                    <option value="<?= $n ?>" <?= $bulan === $n ? 'selected' : '' ?>>
                        <?= e($nm) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label for="tahun">Tahun</label>

            <select name="tahun" id="tahun">
                <?php for ($y = (int) date('Y') - 2; $y <= (int) date('Y') + 1; $y++): ?>
                    <option value="<?= $y ?>" <?= $tahun === $y ? 'selected' : '' ?>>
                        <?= $y ?>
                    </option>
                <?php endfor; ?>
            </select>
        </div>

        <button class="btn" type="submit">Tampilkan Periode</button>

    </form>

    <section class="stats">

        <div class="stat">
            <span>Total Gaji Pokok</span>
            <strong><?= rp($sumGaji) ?></strong>
        </div>

        <div class="stat">
            <span>Total Upah Lembur</span>
            <strong><?= rp($sumLembur) ?></strong>
        </div>

        <div class="stat">
            <span>Total Potongan</span>
            <strong><?= rp($sumPotongan) ?></strong>
        </div>

        <div class="stat">
            <span>Total Gaji Sudah Dibayar</span>
            <strong><?= rp($sumPaid) ?></strong>
        </div>

    </section>

    <section class="card">

        <h2>Rekap Gaji <?= e($namaBulan[$bulan]) ?> <?= $tahun ?></h2>

        <p>
            Rincian gaji dihitung berdasarkan jadwal shift dan absensi.
            Pembayaran yang sudah dicatat menggunakan data snapshot.
        </p>

        <div class="tablewrap">

            <table>

                <thead>
                    <tr>
                        <th>Nama Karyawan</th>
                        <th>Jabatan</th>
                        <th>Jadwal</th>
                        <th>Hadir</th>
                        <th>Terlambat</th>
                        <th>Izin</th>
                        <th>Cuti</th>
                        <th>Tidak Hadir</th>
                        <th>Jam Lembur</th>
                        <th>Gaji Pokok</th>
                        <th>Upah Lembur</th>
                        <th>Total Potongan</th>
                        <th>Gaji Bersih</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$siap || !$kolomSiap): ?>

                    <tr>
                        <td colspan="15" class="empty">
                            Periksa struktur database terlebih dahulu.
                        </td>
                    </tr>

                <?php elseif (!$rows): ?>

                    <tr>
                        <td colspan="15" class="empty">
                            Belum ada karyawan aktif.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($rows as $r): ?>

                        <?php
                        $totalPotongan =
                            $r['total_denda']
                            + $r['total_potongan_izin']
                            + $r['total_potongan_tidak_hadir'];

                        $sudahDibayar =
                            ($r['status_pembayaran'] ?? '') === 'Dibayar';
                        ?>

                        <tr>

                            <td>
                                <strong><?= e($r['nama']) ?></strong>
                            </td>

                            <td><?= e($r['jabatan']) ?></td>

                            <td><?= (int) $r['total_jadwal'] ?></td>

                            <td><?= (int) $r['total_hadir'] ?></td>

                            <td><?= (int) $r['total_terlambat'] ?></td>

                            <td><?= (int) $r['total_izin'] ?></td>

                            <td><?= (int) $r['total_cuti'] ?></td>

                            <td><?= (int) $r['total_tidak_hadir'] ?></td>

                            <td><?= (int) $r['total_jam_lembur'] ?> jam</td>

                            <td class="money">
                                <?= rp($r['gaji_bulanan_tampil']) ?>
                            </td>

                            <td><?= rp($r['total_upah_lembur']) ?></td>

                            <td><?= rp($totalPotongan) ?></td>

                            <td class="money">
                                <?= rp($r['gaji_bersih']) ?>
                            </td>

                            <td>

                                <span class="badge <?= $sudahDibayar ? 'paid' : 'unpaid' ?>">
                                    <?= $sudahDibayar ? 'Dibayar' : 'Belum dibayar' ?>
                                </span>

                                <?php if (!empty($r['tanggal_bayar'])): ?>
                                    <div class="small">
                                        <?= e(date('d-m-Y H:i', strtotime($r['tanggal_bayar']))) ?>
                                    </div>
                                <?php endif; ?>

                            </td>

                            <td>

                                <?php if (!$sudahDibayar): ?>

                                    <button type="button"
                                        class="editbtn btn-edit-gaji"
                                        data-id="<?= (int) $r['id_user'] ?>"
                                        data-nama="<?= e($r['nama']) ?>"
                                        data-gaji="<?= e($r['gaji_bulanan']) ?>">
                                        ✏️ Ubah Gaji
                                    </button>

                                    <form method="POST"
                                        onsubmit="return confirm('Catat pembayaran gaji karyawan ini? Setelah dibayar, data periode ini tidak dapat dihitung ulang.')">

                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="aksi" value="bayar">
                                        <input type="hidden" name="id_user" value="<?= (int) $r['id_user'] ?>">
                                        <input type="hidden" name="bulan" value="<?= $bulan ?>">
                                        <input type="hidden" name="tahun" value="<?= $tahun ?>">

                                        <button class="paybtn" type="submit">
                                            Tandai Dibayar
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="small">Pembayaran tersimpan</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="note">

            <strong>Aturan perhitungan penggajian:</strong><br>

            • Lembur = 2% dari gaji bulanan untuk setiap jam penuh setelah jam selesai shift.<br>
            • Pembulatan lembur menggunakan pembulatan ke bawah. Contoh 1 jam 45 menit dihitung 1 jam.<br>
            • Keterlambatan = potongan 2% dari gaji bulanan setiap kejadian.<br>
            • Keterlambatan dibaca dari status absensi atau menit keterlambatan.<br>
            • Izin yang disetujui = potongan 10% dari gaji bulanan per jadwal kerja yang terkena izin.<br>
            • Tidak hadir tanpa pengajuan yang disetujui = potongan 10% per jadwal kerja.<br>
            • Cuti yang disetujui tidak mendapat potongan gaji.<br>
            • Hari tanpa jadwal tidak dihitung sebagai ketidakhadiran.<br>
            • Data pembayaran yang sudah tersimpan tidak dihitung ulang.

        </div>

    </section>

</main>

<!-- MODAL UBAH GAJI -->

<div class="modal-overlay" id="modalGaji" onclick="closeGajiBackdrop(event)">

    <div class="modal">

        <h2>Ubah Gaji Pokok</h2>

        <div class="modal-desc">
            Perubahan ini digunakan untuk perhitungan periode yang belum dibayar.
        </div>

        <form method="POST">

            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="aksi" value="ubah_gaji">
            <input type="hidden" name="id_user" id="gaji_id_user">

            <div class="field">
                <label for="gaji_nama">Nama Karyawan</label>
                <input type="text" id="gaji_nama" readonly>
            </div>

            <div class="field">
                <label for="gaji_bulanan">Gaji Pokok Bulanan (Rp)</label>

                <input type="number"
                    name="gaji_bulanan"
                    id="gaji_bulanan"
                    min="0"
                    max="999999999999"
                    step="1000"
                    required>

                <div class="help">
                    Masukkan nominal tanpa titik atau tanda Rp.
                </div>
            </div>

            <div class="modal-actions">

                <button type="button" class="btn-cancel" onclick="closeGaji()">
                    Batal
                </button>

                <button type="submit" class="btn-save">
                    Simpan Gaji
                </button>

            </div>

        </form>

    </div>

</div>

<script>
function openMenu() {
    document.getElementById('drawer').classList.add('show');
    document.getElementById('menuOverlay').classList.add('show');
    document.body.classList.add('menu-open');

    document.getElementById('menuToggle')
        .setAttribute('aria-expanded', 'true');
}

function closeMenu() {
    document.getElementById('drawer').classList.remove('show');
    document.getElementById('menuOverlay').classList.remove('show');
    document.body.classList.remove('menu-open');

    document.getElementById('menuToggle')
        .setAttribute('aria-expanded', 'false');
}

function toggleMenu() {
    if (document.getElementById('drawer').classList.contains('show')) {
        closeMenu();
    } else {
        openMenu();
    }
}

function openGaji(id, nama, gaji) {
    document.getElementById('gaji_id_user').value = id;
    document.getElementById('gaji_nama').value = nama;
    document.getElementById('gaji_bulanan').value = gaji;

    document.getElementById('modalGaji').classList.add('show');
    document.getElementById('gaji_bulanan').focus();
}

document.querySelectorAll('.btn-edit-gaji').forEach(function(button) {
    button.addEventListener('click', function() {
        openGaji(
            this.dataset.id,
            this.dataset.nama,
            this.dataset.gaji
        );
    });
});

function closeGaji() {
    document.getElementById('modalGaji').classList.remove('show');
}

function closeGajiBackdrop(event) {
    if (event.target.id === 'modalGaji') {
        closeGaji();
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();
        closeGaji();
    }
});
</script>

</body>
</html>
