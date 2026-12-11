
<?php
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


/* =========================================================
   AUTENTIKASI
========================================================= */
if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

/* =========================================================
   HELPER
========================================================= */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function tanggal_valid($tanggal): bool
{
    if (!is_string($tanggal) || $tanggal === '') {
        return false;
    }

    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $date !== false
        && $date->format('Y-m-d') === $tanggal;
}

function tanggal_indo($tanggal): string
{
    if (!tanggal_valid($tanggal)) {
        return '-';
    }

    $bulan = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $date = new DateTime($tanggal);

    return (int) $date->format('j') . ' ' .
        $bulan[(int) $date->format('n')] . ' ' .
        $date->format('Y');
}

function waktu_format($waktu): string
{
    if (
        $waktu === null ||
        $waktu === '' ||
        $waktu === '00:00:00'
    ) {
        return '—';
    }

    return substr((string) $waktu, 0, 5);
}

function catat_error(string $pesan): void
{
    error_log('[Jadwal Karyawan] ' . $pesan);
}

function panjang_teks(string $teks): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($teks, 'UTF-8')
        : strlen($teks);
}

function tabel_tersedia(mysqli $conn, string $tabel): bool
{
    $sql = "SELECT COUNT(*) AS jumlah
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            AND table_name = ?";

    try {
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            catat_error(mysqli_error($conn));
            return false;
        }

        mysqli_stmt_bind_param($stmt, 's', $tabel);

        if (!mysqli_stmt_execute($stmt)) {
            catat_error(mysqli_stmt_error($stmt));
            mysqli_stmt_close($stmt);
            return false;
        }

        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return (int) ($row['jumlah'] ?? 0) > 0;

    } catch (Throwable $ex) {
        catat_error($ex->getMessage());
        return false;
    }
}

function kolom_tersedia(
    mysqli $conn,
    string $tabel,
    string $kolom
): bool {
    $sql = "SELECT COUNT(*) AS jumlah
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
            AND table_name = ?
            AND column_name = ?";

    try {
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            catat_error(mysqli_error($conn));
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'ss', $tabel, $kolom);

        if (!mysqli_stmt_execute($stmt)) {
            catat_error(mysqli_stmt_error($stmt));
            mysqli_stmt_close($stmt);
            return false;
        }

        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        return (int) ($row['jumlah'] ?? 0) > 0;

    } catch (Throwable $ex) {
        catat_error($ex->getMessage());
        return false;
    }
}

function status_class($status): string
{
    switch ($status) {
        case 'Hadir':
            return 'hadir';

        case 'Terlambat':
            return 'terlambat';

        case 'Sudah pulang':
            return 'pulang';

        default:
            return 'belum';
    }
}

/* =========================================================
   SESSION DAN FILTER
========================================================= */
$id_admin = (int) $_SESSION['id_user'];
$nama_user = $_SESSION['nama'] ?? 'Admin';
$today = date('Y-m-d');

$tanggal_filter = $_GET['tanggal'] ?? $today;

if (!tanggal_valid($tanggal_filter)) {
    $tanggal_filter = $today;
}

$pesan = '';
$jenis_pesan = 'success';

/* =========================================================
   CEK TABEL WAJIB
========================================================= */
$daftar_tabel_wajib = [
    'users',
    'shift',
    'profil_karyawan',
    'jadwal_shift'
];

$semua_tabel_tersedia = true;

foreach ($daftar_tabel_wajib as $nama_tabel) {
    if (!tabel_tersedia($conn, $nama_tabel)) {
        $semua_tabel_tersedia = false;
        break;
    }
}

/* =========================================================
   SIMPAN / PERBARUI JADWAL
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (!$semua_tabel_tersedia) {
        $pesan = 'Tabel yang diperlukan belum tersedia di database.';
        $jenis_pesan = 'error';

    } else {
        $id_user = filter_var(
            $_POST['id_user'] ?? null,
            FILTER_VALIDATE_INT
        );

        $id_shift = filter_var(
            $_POST['id_shift'] ?? null,
            FILTER_VALIDATE_INT
        );

        $tanggal = $_POST['tanggal'] ?? '';
        $catatan_raw = $_POST['catatan'] ?? '';

        $catatan = is_string($catatan_raw)
            ? trim($catatan_raw)
            : '';

        if (
            $id_user === false ||
            $id_user === null ||
            $id_user < 1 ||
            $id_shift === false ||
            $id_shift === null ||
            $id_shift < 1 ||
            !tanggal_valid($tanggal) ||
            panjang_teks($catatan) > 255
        ) {
            $pesan = 'Data jadwal belum lengkap atau tidak valid.';
            $jenis_pesan = 'error';

        } else {
            $transaksi = false;

            try {
                if (!mysqli_begin_transaction($conn)) {
                    throw new RuntimeException(
                        'Gagal memulai transaksi.'
                    );
                }

                $transaksi = true;

                /* -----------------------------------------
                   VALIDASI PEGAWAI
                ----------------------------------------- */
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_user
                     FROM users
                     WHERE id_user = ?
                     AND role = 'karyawan'
                     LIMIT 1
                     FOR UPDATE"
                );

                if (!$stmt) {
                    throw new RuntimeException(mysqli_error($conn));
                }

                mysqli_stmt_bind_param($stmt, 'i', $id_user);

                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    throw new RuntimeException($error);
                }

                $result = mysqli_stmt_get_result($stmt);
                $pegawai = $result
                    ? mysqli_fetch_assoc($result)
                    : null;

                mysqli_stmt_close($stmt);

                if (!$pegawai) {
                    throw new DomainException(
                        'Pegawai tidak ditemukan atau role tidak sesuai.'
                    );
                }

                /* -----------------------------------------
                   VALIDASI SHIFT
                ----------------------------------------- */
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_shift
                     FROM shift
                     WHERE id_shift = ?
                     LIMIT 1
                     FOR UPDATE"
                );

                if (!$stmt) {
                    throw new RuntimeException(mysqli_error($conn));
                }

                mysqli_stmt_bind_param($stmt, 'i', $id_shift);

                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    throw new RuntimeException($error);
                }

                $result = mysqli_stmt_get_result($stmt);
                $shift = $result
                    ? mysqli_fetch_assoc($result)
                    : null;

                mysqli_stmt_close($stmt);

                if (!$shift) {
                    throw new DomainException(
                        'Shift tidak ditemukan.'
                    );
                }

                /* -----------------------------------------
                   BUAT PROFIL KARYAWAN JIKA BELUM ADA

                   Profil yang sudah ada tidak diubah.
                ----------------------------------------- */
                $jabatan = 'staff';
                $gaji_default = 1500000;
                $target_hari = 26;

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO profil_karyawan
                        (
                            id_user,
                            jabatan,
                            gaji_bulanan,
                            target_hari_bulanan,
                            aktif
                        )
                     VALUES (?, ?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE
                        id_user = VALUES(id_user)"
                );

                if (!$stmt) {
                    throw new RuntimeException(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    'isdi',
                    $id_user,
                    $jabatan,
                    $gaji_default,
                    $target_hari
                );

                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    throw new RuntimeException($error);
                }

                mysqli_stmt_close($stmt);

                /* -----------------------------------------
                   SIMPAN JADWAL SHIFT

                   Mengikuti unique key yang sudah digunakan
                   pada tabel jadwal_shift.
                ----------------------------------------- */
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO jadwal_shift
                        (
                            id_user,
                            id_shift,
                            tanggal,
                            dibuat_oleh,
                            catatan
                        )
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        id_shift = VALUES(id_shift),
                        dibuat_oleh = VALUES(dibuat_oleh),
                        catatan = VALUES(catatan)"
                );

                if (!$stmt) {
                    throw new RuntimeException(mysqli_error($conn));
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    'iisis',
                    $id_user,
                    $id_shift,
                    $tanggal,
                    $id_admin,
                    $catatan
                );

                if (!mysqli_stmt_execute($stmt)) {
                    $error = mysqli_stmt_error($stmt);
                    mysqli_stmt_close($stmt);
                    throw new RuntimeException($error);
                }

                mysqli_stmt_close($stmt);

                /* -----------------------------------------
                   COMMIT
                ----------------------------------------- */
                if (!mysqli_commit($conn)) {
                    throw new RuntimeException(mysqli_error($conn));
                }

                $transaksi = false;

                header(
                    'Location: jadwal_karyawan.php?tanggal=' .
                    urlencode($tanggal) .
                    '&sukses=1'
                );
                exit;

            } catch (DomainException $ex) {
                if ($transaksi) {
                    mysqli_rollback($conn);
                }

                $pesan = $ex->getMessage();
                $jenis_pesan = 'error';

            } catch (Throwable $ex) {
                if ($transaksi) {
                    mysqli_rollback($conn);
                }

                catat_error($ex->getMessage());

                $pesan = 'Gagal menyimpan jadwal. Silakan periksa kembali data dan struktur database.';
                $jenis_pesan = 'error';
            }
        }
    }
}

/* =========================================================
   PESAN SUKSES
========================================================= */
if (
    isset($_GET['sukses']) &&
    $_GET['sukses'] === '1'
) {
    $pesan = 'Jadwal shift berhasil disimpan.';
    $jenis_pesan = 'success';
}

/* =========================================================
   DATA SHIFT DAN PEGAWAI
========================================================= */
$daftar_shift = [];
$daftar_pegawai = [];

if ($semua_tabel_tersedia) {
    try {
        $q = mysqli_query(
            $conn,
            "SELECT id_shift, nama_shift, jam_mulai, jam_selesai
             FROM shift
             ORDER BY jam_mulai ASC"
        );

        if ($q) {
            while ($row = mysqli_fetch_assoc($q)) {
                $daftar_shift[] = $row;
            }

            mysqli_free_result($q);
        }

        $q = mysqli_query(
            $conn,
            "SELECT id_user, nama, username, role
             FROM users
             WHERE role = 'karyawan'
             ORDER BY nama ASC"
        );

        if ($q) {
            while ($row = mysqli_fetch_assoc($q)) {
                $daftar_pegawai[] = $row;
            }

            mysqli_free_result($q);
        }

    } catch (Throwable $ex) {
        catat_error($ex->getMessage());
    }
}

/* =========================================================
   DETEKSI TABEL DAN KOLOM ABSENSI
========================================================= */
$absensi_tersedia = false;
$kolom_absensi = [];

if (tabel_tersedia($conn, 'absensi')) {
    $kolom_absensi = [
        'id_user' => kolom_tersedia($conn, 'absensi', 'id_user'),
        'tanggal' => kolom_tersedia($conn, 'absensi', 'tanggal'),
        'jam_masuk' => kolom_tersedia($conn, 'absensi', 'jam_masuk'),
        'jam_pulang' => kolom_tersedia($conn, 'absensi', 'jam_pulang'),
        'status' => kolom_tersedia($conn, 'absensi', 'status')
    ];

    $absensi_tersedia =
        $kolom_absensi['id_user'] &&
        $kolom_absensi['tanggal'] &&
        $kolom_absensi['jam_masuk'] &&
        $kolom_absensi['jam_pulang'];
}

/* =========================================================
   JADWAL HARIAN
========================================================= */
$daftar_jadwal = [];

if ($semua_tabel_tersedia) {
    $sql = "SELECT
                j.id_jadwal,
                j.id_user,
                j.id_shift,
                j.tanggal,
                j.catatan,
                u.nama,
                u.username,
                u.role,
                s.nama_shift,
                s.jam_mulai,
                s.jam_selesai
            FROM jadwal_shift j
            INNER JOIN users u
                ON u.id_user = j.id_user
            INNER JOIN shift s
                ON s.id_shift = j.id_shift
            WHERE j.tanggal = ?
            ORDER BY
                s.jam_mulai ASC,
                u.nama ASC";

    try {
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $tanggal_filter);

            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);

                while ($result && ($row = mysqli_fetch_assoc($result))) {
                    $row['jam_masuk'] = null;
                    $row['jam_pulang'] = null;
                    $row['status_absensi'] = 'Belum absen';

                    $daftar_jadwal[] = $row;
                }
            } else {
                catat_error(mysqli_stmt_error($stmt));
            }

            mysqli_stmt_close($stmt);
        }

    } catch (Throwable $ex) {
        catat_error($ex->getMessage());
    }
}

/* =========================================================
   DATA JAM MASUK, PULANG, DAN STATUS ABSENSI
========================================================= */
if ($absensi_tersedia && count($daftar_jadwal) > 0) {
    $sql_absensi = "SELECT jam_masuk, jam_pulang" .
        ($kolom_absensi['status'] ? ', status' : '') .
        " FROM absensi
          WHERE id_user = ?
          AND tanggal = ?
          ORDER BY jam_masuk DESC
          LIMIT 1";

    try {
        $stmt_absensi = mysqli_prepare($conn, $sql_absensi);

        if ($stmt_absensi) {
            foreach ($daftar_jadwal as &$jadwal) {
                $id_user_absensi = (int) $jadwal['id_user'];

                mysqli_stmt_bind_param(
                    $stmt_absensi,
                    'is',
                    $id_user_absensi,
                    $tanggal_filter
                );

                if (mysqli_stmt_execute($stmt_absensi)) {
                    $result_absensi = mysqli_stmt_get_result($stmt_absensi);

                    $absensi = $result_absensi
                        ? mysqli_fetch_assoc($result_absensi)
                        : null;

                    if ($absensi) {
                        $jadwal['jam_masuk'] = $absensi['jam_masuk'];
                        $jadwal['jam_pulang'] = $absensi['jam_pulang'];

                        $jam_masuk = $absensi['jam_masuk'] ?? '';
                        $jam_pulang = $absensi['jam_pulang'] ?? '';

                        $status_database = strtolower(
                            trim((string) ($absensi['status'] ?? ''))
                        );

                        if ($jam_masuk === '' || $jam_masuk === null) {
                            $jadwal['status_absensi'] = 'Belum absen';

                        } elseif (
                            strpos($status_database, 'terlambat') !== false
                        ) {
                            $jadwal['status_absensi'] = 'Terlambat';

                        } elseif (
                            $jam_pulang !== '' &&
                            $jam_pulang !== null
                        ) {
                            $jadwal['status_absensi'] = 'Sudah pulang';

                        } else {
                            $jadwal['status_absensi'] = 'Hadir';
                        }
                    }

                } else {
                    catat_error(mysqli_stmt_error($stmt_absensi));
                }
            }

            unset($jadwal);

            mysqli_stmt_close($stmt_absensi);
        }

    } catch (Throwable $ex) {
        unset($jadwal);
        catat_error($ex->getMessage());
    }
}

/* =========================================================
   RINGKASAN
========================================================= */
$total_staff = count($daftar_pegawai);
$total_terjadwal = count($daftar_jadwal);

$id_pegawai_terjadwal = [];

foreach ($daftar_jadwal as $jadwal) {
    $id_pegawai_terjadwal[(int) $jadwal['id_user']] = true;
}

$total_belum_terjadwal = max(
    0,
    $total_staff - count($id_pegawai_terjadwal)
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Shift Karyawan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f7fb;
            color: #172033;
        }

        body.menu-open {
            overflow: hidden;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        /* TOPBAR */
        .topbar {
            height: 68px;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            position: sticky;
            top: 0;
            z-index: 900;
        }

        .topbar-left,
        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .hamburger {
            width: 38px;
            height: 38px;
            border: 0;
            border-radius: 9px;
            background: #f1f5f9;
            color: #1e293b;
            font-size: 21px;
            cursor: pointer;
        }

        .brand-logo {
            width: 40px;
            height: 40px;
            border-radius: 9px;
            background: #1677d2;
            overflow: hidden;
        }

        .brand-logo img,
        .drawer-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .brand-text,
        .top-user-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .brand-text strong {
            font-size: 15px;
            color: #111827;
        }

        .brand-text span {
            font-size: 11px;
            color: #64748b;
        }

        .top-user {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 5px 9px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }

        .top-avatar,
        .drawer-avatar {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: #e0efff;
            color: #1265a7;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 13px;
        }

        .top-user-info strong {
            font-size: 12px;
        }

        .top-user-info span {
            font-size: 10px;
            color: #64748b;
        }

        /* DRAWER ADMIN */
        .menu-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .45);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: .25s;
        }

        .menu-overlay.show {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .drawer {
            position: fixed;
            top: 0;
            left: 0;
            width: 335px;
            max-width: 86%;
            height: 100vh;
            height: 100dvh;
            background: #fff;
            z-index: 1100;
            transform: translateX(-100%);
            transition: .28s;
            display: flex;
            flex-direction: column;
            box-shadow: 8px 0 30px rgba(15, 23, 42, .12);
        }

        .drawer.show {
            transform: translateX(0);
        }

        .drawer-header {
            min-height: 75px;
            padding: 14px 22px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .drawer-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .drawer-logo {
            width: 43px;
            height: 43px;
            border-radius: 10px;
            background: #1677d2;
            overflow: hidden;
        }

        .drawer-brand-text {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .drawer-brand-text strong {
            font-size: 15px;
            font-weight: 700;
            color: #172b45;
        }

        .drawer-brand-text span {
            font-size: 11px;
            color: #64748b;
        }

        .drawer-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 9px;
            background: #f1f5f9;
            font-size: 22px;
            cursor: pointer;
            color: #334155;
        }

        .drawer-user {
            margin: 17px 18px 12px;
            padding: 13px;
            border: 1px solid #dbe4ee;
            background: #f8fafc;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .drawer-avatar {
            width: 39px;
            height: 39px;
            min-width: 39px;
            font-size: 14px;
        }

        .drawer-user-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }

        .drawer-user-info strong {
            font-size: 13px;
            font-weight: 700;
            color: #172b45;
            overflow-wrap: anywhere;
        }

        .drawer-user-info span {
            font-size: 11px;
            color: #64748b;
        }

        .drawer-menu {
            padding: 9px 15px 20px;
            overflow-y: auto;
            flex: 1;
        }

        .menu-label {
            padding: 10px 12px 8px;
            margin-bottom: 4px;
            font-size: 10px;
            font-weight: 700;
            color: #94a3b8;
            letter-spacing: 1px;
        }

        .menu-link {
            min-height: 42px;
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 12px;
            margin-bottom: 4px;
            border-radius: 9px;
            color: #475569;
            font-size: 13px;
            font-weight: 400;
            transition: .2s;
        }

        .menu-link:hover {
            background: #f1f5f9;
            color: #0879e8;
        }

        .menu-link.active {
            background: #e5f1ff;
            color: #0879e8;
            font-weight: 700;
            position: relative;
        }

        .menu-link.active:before {
            content: "";
            position: absolute;
            left: 0;
            top: 8px;
            bottom: 8px;
            width: 3px;
            background: #0879e8;
            border-radius: 0 4px 4px 0;
        }

        .menu-icon {
            width: 18px;
            min-width: 18px;
            text-align: center;
            font-size: 14px;
        }

        .drawer-footer {
            border-top: 1px solid #e5e7eb;
            padding: 12px 15px 17px;
        }

        .logout-form {
            margin: 0;
        }

        .logout-link {
            width: 100%;
            min-height: 42px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 11px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: #ef4444;
            font-family: inherit;
            font-size: 13px;
            text-align: left;
            cursor: pointer;
        }

        .logout-link:hover {
            background: #fef2f2;
        }

        /* KONTEN */
        .main {
            width: 100%;
            max-width: 1250px;
            margin: 0 auto;
            padding: 28px 24px 48px;
        }

        .page-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 20px;
        }

        .page-heading h1 {
            font-size: 23px;
            color: #172b45;
            margin-bottom: 5px;
        }

        .page-heading p {
            font-size: 12px;
            color: #64748b;
            line-height: 1.5;
        }

        .date-chip {
            padding: 9px 12px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            color: #475569;
            font-size: 11px;
            white-space: nowrap;
        }

        .date-chip strong {
            color: #1e293b;
            font-size: 12px;
        }

        .alert {
            padding: 11px 13px;
            border-radius: 9px;
            margin-bottom: 15px;
            font-size: 12px;
            line-height: 1.6;
        }

        .alert.success {
            background: #e9f9f2;
            color: #047857;
            border: 1px solid #b8ead4;
        }

        .alert.error {
            background: #fff0f0;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .alert.warning {
            background: #fff7df;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        /* RINGKASAN */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .summary-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 11px;
            padding: 14px 16px;
            min-height: 91px;
        }

        .summary-label {
            font-size: 11px;
            color: #64748b;
            font-weight: 600;
        }

        .summary-value {
            font-size: 23px;
            font-weight: 700;
            color: #1769aa;
            margin-top: 8px;
        }

        .summary-note {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 3px;
        }

        /* PANEL */
        .content-grid {
            display: grid;
            grid-template-columns: minmax(280px, .82fr) minmax(0, 1.5fr);
            gap: 15px;
            align-items: start;
        }

        .panel {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 11px;
            padding: 17px;
            min-width: 0;
        }

        .panel-heading {
            margin-bottom: 14px;
        }

        .panel-heading h2 {
            font-size: 15px;
            color: #1e293b;
            margin-bottom: 4px;
        }

        .panel-heading p {
            font-size: 11px;
            color: #64748b;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 12px;
        }

        .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }

        .form-control {
            width: 100%;
            min-height: 38px;
            padding: 8px 10px;
            border: 1px solid #d8e0e9;
            border-radius: 8px;
            background: #fff;
            color: #172033;
            font-family: inherit;
            font-size: 12px;
            outline: none;
        }

        .form-control:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22, 119, 210, .1);
        }

        textarea.form-control {
            min-height: 68px;
            resize: vertical;
        }

        .form-help {
            display: block;
            color: #94a3b8;
            font-size: 10px;
            margin-top: 5px;
        }

        .btn {
            min-height: 36px;
            padding: 8px 13px;
            border: 0;
            border-radius: 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .btn-primary {
            background: #1677d2;
            color: #fff;
        }

        .btn-primary:hover {
            background: #0f63b5;
        }

        .btn-block {
            width: 100%;
        }

        .btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .info-note {
            margin-top: 12px;
            padding: 9px 11px;
            background: #f8fafc;
            border-radius: 8px;
            color: #64748b;
            font-size: 10px;
            line-height: 1.6;
        }

        /* FILTER DAN TABEL */
        .filter-row {
            display: flex;
            align-items: end;
            gap: 8px;
            margin-bottom: 12px;
        }

        .filter-row .form-group {
            flex: 1;
            margin: 0;
        }

        .filter-row .form-control {
            min-height: 36px;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .daily-table {
            width: 100%;
            min-width: 530px;
            border-collapse: collapse;
        }

        .daily-table thead {
            background: #f8fafc;
        }

        .daily-table th {
            padding: 9px 8px;
            text-align: left;
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
            white-space: nowrap;
            border-bottom: 1px solid #e8edf3;
        }

        .daily-table td {
            padding: 11px 8px;
            border-bottom: 1px solid #edf0f4;
            font-size: 11px;
            color: #334155;
            vertical-align: middle;
        }

        .daily-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .daily-employee {
            font-size: 11px;
            font-weight: 700;
            color: #1e293b;
        }

        .daily-sub {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 3px;
        }

        .daily-shift,
        .daily-time {
            font-size: 11px;
            color: #334155;
            white-space: nowrap;
        }

        .status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 10px;
            white-space: nowrap;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
        }

        .status.hadir .status-dot,
        .status.pulang .status-dot {
            background: #16a34a;
        }

        .status.belum .status-dot {
            background: #ef4444;
        }

        .status.terlambat .status-dot {
            background: #f97316;
        }

        .daily-empty {
            text-align: center;
            padding: 25px 10px !important;
            color: #94a3b8 !important;
            font-size: 11px !important;
            line-height: 1.7;
        }

        .daily-caption {
            padding-top: 9px;
            color: #94a3b8;
            font-size: 10px;
            line-height: 1.5;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .topbar {
                height: 62px;
                padding: 0 14px;
            }

            .brand-text,
            .top-user-info {
                display: none;
            }

            .top-user {
                border: 0;
                padding: 3px;
            }

            .main {
                padding: 22px 15px 38px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .date-chip {
                white-space: normal;
            }

            .summary-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .summary-card {
                padding: 12px;
                min-height: 84px;
            }

            .panel {
                padding: 14px;
            }

            .filter-row {
                align-items: stretch;
                flex-direction: column;
            }

            .filter-row .btn {
                width: 100%;
            }
        }

        @media (max-width: 420px) {
            .summary-grid {
                grid-template-columns: 1fr 1fr;
            }

            .summary-value {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

    <!-- OVERLAY DRAWER -->
    <div
        class="menu-overlay"
        id="menuOverlay"
        onclick="closeMenu()"
        aria-hidden="true"
    ></div>

    <!-- DRAWER ADMIN -->
    <aside
        class="drawer"
        id="drawer"
        aria-label="Menu navigasi"
    >
        <div class="drawer-header">
            <div class="drawer-brand">
                <div class="drawer-logo">
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="drawer-brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Panel Admin / Pemilik</span>
                </div>
            </div>

            <button
                type="button"
                class="drawer-close"
                onclick="closeMenu()"
                aria-label="Tutup menu"
            >
                ×
            </button>
        </div>

        <div class="drawer-user">
            <div class="drawer-avatar">
                <?= e(strtoupper(substr((string) $nama_user, 0, 1))) ?>
            </div>

            <div class="drawer-user-info">
                <strong><?= e($nama_user) ?></strong>
                <span>Admin / Pemilik</span>
            </div>
        </div>

        <nav class="drawer-menu">
            <div class="menu-label">MENU UTAMA</div>

            <a href="dashboard.php" class="menu-link">
                <span class="menu-icon">🏠</span>
                Dashboard
            </a>

            <a href="produk.php" class="menu-link">
                <span class="menu-icon">📦</span>
                Produk dan Kategori
            </a>

            <a href="voucher.php" class="menu-link">
                <span class="menu-icon">🎟️</span>
                Promo & Voucher
            </a>

            <a href="pengguna.php" class="menu-link">
                <span class="menu-icon">👥</span>
                Pengguna
            </a>

            <a href="crm_pelanggan.php" class="menu-link">
                <span class="menu-icon">💙</span>
                CRM
            </a>

            <a href="stok.php" class="menu-link">
                <span class="menu-icon">📦</span>
                Stok & Supplier
            </a>

            <a href="pengeluaran.php" class="menu-link">
                <span class="menu-icon">🧾</span>
                Pengeluaran
            </a>

            <a href="laporan.php" class="menu-link">
                <span class="menu-icon">📊</span>
                Laporan
            </a>

            <a href="retur.php" class="menu-link">
                <span class="menu-icon">↩️</span>
                Manajemen Retur
            </a>

            <a href="blog.php" class="menu-link">
                <span class="menu-icon">📰</span>
                Blog / Berita
            </a>

            <div class="menu-label">KEPEGAWAIAN</div>

            <a
                href="jadwal_karyawan.php"
                class="menu-link active"
                aria-current="page"
            >
                <span class="menu-icon">🗓️</span>
                Jadwal Shift Karyawan
            </a>

            <a href="penggajian.php" class="menu-link">
                <span class="menu-icon">💰</span>
                Penggajian Karyawan
            </a>

            <a href="pengajuan_cuti.php" class="menu-link">
                <span class="menu-icon">📝</span>
                Pengajuan Cuti & Izin
            </a>

            <div class="menu-label">AKUN</div>

            <a href="profil.php" class="menu-link">
                <span class="menu-icon">👤</span>
                Profil
            </a>

            <a href="pengaturan.php" class="menu-link">
                <span class="menu-icon">⚙️</span>
                Pengaturan Toko
            </a>
        </nav>

        <div class="drawer-footer">
            <form
                action="../auth/logout.php"
                method="POST"
                class="logout-form"
                onsubmit="return confirm('Apakah kamu yakin ingin keluar?');"
            >
                <?= csrf_field(); ?>

                <button type="submit" class="logout-link">
                    <span class="menu-icon">🚪</span>
                    Keluar
                </button>
            </form>
        </div>
    </aside>

    <!-- TOPBAR -->
    <header class="topbar">
        <div class="topbar-left">
            <button
                type="button"
                class="hamburger"
                onclick="toggleMenu()"
                aria-label="Buka menu"
                aria-controls="drawer"
                aria-expanded="false"
                id="menuToggle"
            >
                ☰
            </button>

            <a href="dashboard.php" class="brand">
                <div class="brand-logo">
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Panel Admin</span>
                </div>
            </a>
        </div>

        <div class="top-user">
            <div class="top-avatar">
                <?= e(strtoupper(substr((string) $nama_user, 0, 1))) ?>
            </div>

            <div class="top-user-info">
                <strong><?= e($nama_user) ?></strong>
                <span>Admin / Pemilik</span>
            </div>
        </div>
    </header>

    <!-- KONTEN UTAMA -->
    <main class="main">

        <div class="page-heading">
            <div>
                <h1>Jadwal Shift Karyawan</h1>
                <p>Atur jadwal kerja dan pantau kehadiran karyawan.</p>
            </div>

            <div class="date-chip">
                Tanggal dipilih:
                <strong><?= e(tanggal_indo($tanggal_filter)) ?></strong>
            </div>
        </div>

        <?php if (!$semua_tabel_tersedia): ?>
            <div class="alert warning">
                Tabel <code>users</code>, <code>shift</code>,
                <code>profil_karyawan</code>, atau
                <code>jadwal_shift</code> belum tersedia.
                Periksa database <code>db_<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></code>.
            </div>
        <?php endif; ?>

        <?php if ($pesan !== ''): ?>
            <div
                class="alert <?= e($jenis_pesan) ?>"
                role="status"
            >
                <?= e($pesan) ?>
            </div>
        <?php endif; ?>

        <!-- RINGKASAN -->
        <section class="summary-grid">
            <div class="summary-card">
                <div class="summary-label">Total Karyawan</div>

                <div class="summary-value">
                    <?= number_format($total_staff) ?>
                </div>

                <div class="summary-note">
                    Akun dengan role karyawan
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">Sudah Terjadwal</div>

                <div class="summary-value">
                    <?= number_format($total_terjadwal) ?>
                </div>

                <div class="summary-note">
                    Untuk tanggal yang dipilih
                </div>
            </div>

            <div class="summary-card">
                <div class="summary-label">Belum Terjadwal</div>

                <div class="summary-value">
                    <?= number_format($total_belum_terjadwal) ?>
                </div>

                <div class="summary-note">
                    Karyawan belum mendapat shift
                </div>
            </div>
        </section>

        <!-- FORM DAN JADWAL HARIAN -->
        <section class="content-grid">

            <!-- FORM TAMBAH / UBAH JADWAL -->
            <div class="panel">
                <div class="panel-heading">
                    <h2>Tambah / Ubah Jadwal</h2>
                    <p>Pilih pegawai, tanggal, dan shift kerja.</p>
                </div>

                <?php if (count($daftar_pegawai) === 0): ?>
                    <div class="alert warning">
                        Belum ada akun dengan role karyawan.
                    </div>
                <?php endif; ?>

                <?php if (
                    count($daftar_shift) === 0 &&
                    $semua_tabel_tersedia
                ): ?>
                    <div class="alert warning">
                        Data shift belum tersedia.
                        Tambahkan data pada tabel <code>shift</code>.
                    </div>
                <?php endif; ?>

                <form
                    method="POST"
                    action="jadwal_karyawan.php"
                >
                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label for="id_user">Pegawai</label>

                        <select
                            class="form-control"
                            name="id_user"
                            id="id_user"
                            required
                        >
                            <option value="">Pilih pegawai</option>

                            <?php foreach ($daftar_pegawai as $pegawai): ?>
                                <option value="<?= (int) $pegawai['id_user'] ?>">
                                    <?= e($pegawai['nama']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="tanggal">Tanggal jadwal</label>

                        <input
                            class="form-control"
                            type="date"
                            name="tanggal"
                            id="tanggal"
                            value="<?= e($tanggal_filter) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="id_shift">Shift kerja</label>

                        <select
                            class="form-control"
                            name="id_shift"
                            id="id_shift"
                            required
                        >
                            <option value="">Pilih shift</option>

                            <?php foreach ($daftar_shift as $shift): ?>
                                <option value="<?= (int) $shift['id_shift'] ?>">
                                    <?= e($shift['nama_shift']) ?>
                                    (<?= e(waktu_format($shift['jam_mulai'])) ?>–<?= e(waktu_format($shift['jam_selesai'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="catatan">
                            Catatan
                            <span style="font-weight:400;color:#94a3b8">
                                (opsional)
                            </span>
                        </label>

                        <textarea
                            class="form-control"
                            name="catatan"
                            id="catatan"
                            maxlength="255"
                            placeholder="Tambahkan catatan jika diperlukan"
                        ></textarea>

                        <span class="form-help">
                            Maksimal 255 karakter.
                        </span>
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary btn-block"
                        <?= (
                            !$semua_tabel_tersedia ||
                            count($daftar_pegawai) === 0 ||
                            count($daftar_shift) === 0
                        ) ? 'disabled' : '' ?>
                    >
                        Simpan Jadwal
                    </button>
                </form>

                <div class="info-note">
                    Jam shift mengikuti data yang tersimpan pada tabel
                    <code>shift</code>.
                </div>
            </div>

            <!-- JADWAL HARIAN -->
            <div class="panel">
                <div class="panel-heading">
                    <h2>Jadwal Harian</h2>
                    <p>Daftar shift dan status kehadiran karyawan.</p>
                </div>

                <form
                    method="GET"
                    action="jadwal_karyawan.php"
                    class="filter-row"
                >
                    <div class="form-group">
                        <label for="tanggal_filter">Pilih tanggal</label>

                        <input
                            class="form-control"
                            type="date"
                            name="tanggal"
                            id="tanggal_filter"
                            value="<?= e($tanggal_filter) ?>"
                            required
                        >
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >
                        Tampilkan
                    </button>
                </form>

                <div class="table-wrap">
                    <table class="daily-table">
                        <thead>
                            <tr>
                                <th>Pegawai</th>
                                <th>Shift</th>
                                <th>Masuk</th>
                                <th>Pulang</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($daftar_jadwal) > 0): ?>

                                <?php foreach ($daftar_jadwal as $jadwal): ?>
                                    <?php
                                    $status = $jadwal['status_absensi']
                                        ?? 'Belum absen';
                                    ?>

                                    <tr>
                                        <td>
                                            <div class="daily-employee">
                                                <?= e($jadwal['nama']) ?>
                                            </div>

                                            <div class="daily-sub">
                                                <?= e($jadwal['username']) ?>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="daily-shift">
                                                <?= e($jadwal['nama_shift']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="daily-time">
                                                <?= e(waktu_format($jadwal['jam_masuk'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="daily-time">
                                                <?= e(waktu_format($jadwal['jam_pulang'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="status <?= e(status_class($status)) ?>">
                                                <span class="status-dot"></span>
                                                <?= e($status) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="daily-empty">
                                        Belum ada jadwal untuk tanggal ini.
                                        <br>
                                        Tambahkan jadwal melalui formulir.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="daily-caption">
                    <?php if (!$absensi_tersedia): ?>
                        Data jam masuk, jam pulang, dan status absensi
                        belum tersedia dari struktur tabel absensi
                        yang dikenali.
                    <?php else: ?>
                        Data kehadiran mengikuti catatan absensi
                        pada tanggal yang dipilih.
                    <?php endif; ?>
                </div>
            </div>

        </section>
    </main>

    <!-- JAVASCRIPT DRAWER -->
    <script>
        function openMenu() {
            document.getElementById('drawer').classList.add('show');

            document.getElementById('menuOverlay')
                .classList.add('show');

            document.body.classList.add('menu-open');

            document.getElementById('menuOverlay')
                .setAttribute('aria-hidden', 'false');

            document.getElementById('menuToggle')
                .setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            document.getElementById('drawer')
                .classList.remove('show');

            document.getElementById('menuOverlay')
                .classList.remove('show');

            document.body.classList.remove('menu-open');

            document.getElementById('menuOverlay')
                .setAttribute('aria-hidden', 'true');

            document.getElementById('menuToggle')
                .setAttribute('aria-expanded', 'false');
        }

        function toggleMenu() {
            if (
                document.getElementById('drawer')
                    .classList.contains('show')
            ) {
                closeMenu();
            } else {
                openMenu();
            }
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeMenu();
            }
        });
    </script>

</body>
</html>
