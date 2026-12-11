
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


// ========================================
// CEK LOGIN DAN ROLE
// ========================================
if (
    empty($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    header('Location: ../auth/login.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = (string) ($_SESSION['nama'] ?? 'Kasir');

// ========================================
// HELPER
// ========================================
function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function dashboard_escape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/**
 * Menjalankan prepared statement dan mengambil satu baris.
 * Kesalahan database dicatat di log server, bukan ditampilkan
 * kepada pengguna.
 */
function dashboard_fetch_one(
    mysqli $conn,
    string $sql,
    string $types = '',
    array $params = []
): array {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        error_log('Dashboard prepare error: ' . mysqli_error($conn));
        return [];
    }

    if ($types !== '') {
        $bind = [$stmt, $types];

        foreach ($params as $key => $value) {
            $bind[] = &$params[$key];
        }

        if (!call_user_func_array('mysqli_stmt_bind_param', $bind)) {
            error_log('Dashboard bind error: ' . mysqli_stmt_error($stmt));
            mysqli_stmt_close($stmt);
            return [];
        }
    }

    if (!mysqli_stmt_execute($stmt)) {
        error_log('Dashboard execute error: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        error_log('Dashboard result error: ' . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return [];
    }

    $data = mysqli_fetch_assoc($result) ?: [];

    mysqli_free_result($result);
    mysqli_stmt_close($stmt);

    return $data;
}

// ========================================
// STATUS DASHBOARD
// ========================================
$dashboard_error = false;
$pesanan_tersedia = false;
$kolom_pembayaran_tersedia = false;

// ========================================
// 1. PENJUALAN LANGSUNG KESELURUHAN
// ========================================
$data = dashboard_fetch_one(
    $conn,
    "
        SELECT
            COUNT(*) AS jumlah_penjualan,
            COALESCE(SUM(total_penjualan), 0) AS total_penjualan
        FROM penjualan
        WHERE id_user = ?
    ",
    'i',
    [$id_user]
);

if (!$data) {
    $dashboard_error = true;
}

$jumlah_penjualan_langsung =
    (int) ($data['jumlah_penjualan'] ?? 0);

$total_penjualan_langsung =
    (float) ($data['total_penjualan'] ?? 0);

// ========================================
// 2. PENJUALAN LANGSUNG HARI INI
// ========================================
$data = dashboard_fetch_one(
    $conn,
    "
        SELECT
            COUNT(*) AS jumlah,
            COALESCE(SUM(total_penjualan), 0) AS total
        FROM penjualan
        WHERE id_user = ?
          AND waktu_penjualan >= CURDATE()
          AND waktu_penjualan < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    ",
    'i',
    [$id_user]
);

if (!$data) {
    $dashboard_error = true;
}

$penjualan_langsung_hari_ini =
    (int) ($data['jumlah'] ?? 0);

$total_penjualan_hari_ini =
    (float) ($data['total'] ?? 0);

// ========================================
// 3. INISIALISASI STATISTIK PESANAN ONLINE
// ========================================
$jumlah_pesanan_online = 0;
$total_pesanan_online = 0;

$pesanan_online_hari_ini = 0;
$total_pesanan_online_hari_ini = 0;

$pesanan_baru = 0;
$pesanan_diproses = 0;
$pesanan_dikirim = 0;
$total_pesanan_online_semua = 0;

$qris_menunggu_verifikasi = 0;
$total_qris_menunggu_verifikasi = 0;

// ========================================
// 4. CEK KEBERADAAN TABEL PESANAN
// ========================================
$cek_tabel = mysqli_query($conn, "SHOW TABLES LIKE 'pesanan'");

if (!$cek_tabel) {
    error_log('Dashboard table check error: ' . mysqli_error($conn));
    $dashboard_error = true;
} elseif (mysqli_num_rows($cek_tabel) > 0) {
    $pesanan_tersedia = true;
}

if ($cek_tabel) {
    mysqli_free_result($cek_tabel);
}

// ========================================
// 5. STATISTIK PESANAN ONLINE
// ========================================
if ($pesanan_tersedia) {

    // Cek kolom pembayaran agar tidak menjalankan
    // query yang gagal jika kolom belum tersedia.
    $cek_status_pembayaran = mysqli_query(
        $conn,
        "SHOW COLUMNS FROM pesanan LIKE 'status_pembayaran'"
    );

    $cek_metode_pembayaran = mysqli_query(
        $conn,
        "SHOW COLUMNS FROM pesanan LIKE 'metode_pembayaran'"
    );

    $ada_status_pembayaran =
        $cek_status_pembayaran &&
        mysqli_num_rows($cek_status_pembayaran) > 0;

    $ada_metode_pembayaran =
        $cek_metode_pembayaran &&
        mysqli_num_rows($cek_metode_pembayaran) > 0;

    if ($cek_status_pembayaran) {
        mysqli_free_result($cek_status_pembayaran);
    }

    if ($cek_metode_pembayaran) {
        mysqli_free_result($cek_metode_pembayaran);
    }

    $kolom_pembayaran_tersedia =
        $ada_status_pembayaran && $ada_metode_pembayaran;

    // ========================================
    // 5A. TOTAL PESANAN ONLINE
    // ========================================
    if ($kolom_pembayaran_tersedia) {

        $data = dashboard_fetch_one(
            $conn,
            "
                SELECT
                    COUNT(*) AS jumlah,
                    COALESCE(SUM(total_harga), 0) AS total
                FROM pesanan
                WHERE status = 'selesai'
                   OR (
                        UPPER(COALESCE(metode_pembayaran, '')) = 'QRIS'
                        AND LOWER(COALESCE(status_pembayaran, ''))
                            IN ('terverifikasi', 'lunas', 'dibayar')
                   )
            "
        );

    } else {

        $data = dashboard_fetch_one(
            $conn,
            "
                SELECT
                    COUNT(*) AS jumlah,
                    COALESCE(SUM(total_harga), 0) AS total
                FROM pesanan
                WHERE status = 'selesai'
            "
        );
    }

    if (!$data) {
        $dashboard_error = true;
    }

    $jumlah_pesanan_online =
        (int) ($data['jumlah'] ?? 0);

    $total_pesanan_online =
        (float) ($data['total'] ?? 0);

    // ========================================
    // 5B. PESANAN ONLINE HARI INI
    // ========================================
    if ($kolom_pembayaran_tersedia) {

        $data = dashboard_fetch_one(
            $conn,
            "
                SELECT
                    COUNT(*) AS jumlah,
                    COALESCE(SUM(total_harga), 0) AS total
                FROM pesanan
                WHERE (
                    status = 'selesai'
                    OR (
                        UPPER(COALESCE(metode_pembayaran, '')) = 'QRIS'
                        AND LOWER(COALESCE(status_pembayaran, ''))
                            IN ('terverifikasi', 'lunas', 'dibayar')
                    )
                )
                AND tanggal_pesanan >= CURDATE()
                AND tanggal_pesanan < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            "
        );

    } else {

        $data = dashboard_fetch_one(
            $conn,
            "
                SELECT
                    COUNT(*) AS jumlah,
                    COALESCE(SUM(total_harga), 0) AS total
                FROM pesanan
                WHERE status = 'selesai'
                  AND tanggal_pesanan >= CURDATE()
                  AND tanggal_pesanan < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            "
        );
    }

    if (!$data) {
        $dashboard_error = true;
    }

    $pesanan_online_hari_ini =
        (int) ($data['jumlah'] ?? 0);

    $total_pesanan_online_hari_ini =
        (float) ($data['total'] ?? 0);

    // ========================================
    // 5C. JUMLAH PESANAN BERDASARKAN STATUS
    // ========================================
    $data = dashboard_fetch_one(
        $conn,
        "
            SELECT
                COALESCE(SUM(CASE
                    WHEN status = 'menunggu' THEN 1 ELSE 0
                END), 0) AS baru,

                COALESCE(SUM(CASE
                    WHEN status = 'diproses' THEN 1 ELSE 0
                END), 0) AS diproses,

                COALESCE(SUM(CASE
                    WHEN status = 'dikirim' THEN 1 ELSE 0
                END), 0) AS dikirim,

                COUNT(*) AS semua
            FROM pesanan
        "
    );

    if (!$data) {
        $dashboard_error = true;
    }

    $pesanan_baru = (int) ($data['baru'] ?? 0);
    $pesanan_diproses = (int) ($data['diproses'] ?? 0);
    $pesanan_dikirim = (int) ($data['dikirim'] ?? 0);

    $total_pesanan_online_semua =
        (int) ($data['semua'] ?? 0);

    // ========================================
    // 5D. QRIS MENUNGGU VERIFIKASI
    // ========================================
    if ($kolom_pembayaran_tersedia) {

        $data = dashboard_fetch_one(
            $conn,
            "
                SELECT
                    COUNT(*) AS jumlah,
                    COALESCE(SUM(total_harga), 0) AS total
                FROM pesanan
                WHERE UPPER(COALESCE(metode_pembayaran, '')) = 'QRIS'
                  AND LOWER(COALESCE(status_pembayaran, ''))
                      IN ('menunggu_verifikasi', 'menunggu', 'pending')
            "
        );

        if (!$data) {
            $dashboard_error = true;
        }

        $qris_menunggu_verifikasi =
            (int) ($data['jumlah'] ?? 0);

        $total_qris_menunggu_verifikasi =
            (float) ($data['total'] ?? 0);
    }
}

// ========================================
// 6. TOTAL PENGHASILAN KESELURUHAN
// ========================================
$total_penghasilan =
    $total_penjualan_langsung +
    $total_pesanan_online;

// ========================================
// 7. TOTAL PENGHASILAN HARI INI
// ========================================
$total_penghasilan_hari_ini =
    $total_penjualan_hari_ini +
    $total_pesanan_online_hari_ini;

// ========================================
// 8. TOTAL PENJUALAN
// ========================================
$total_semua_penjualan =
    $jumlah_penjualan_langsung +
    $jumlah_pesanan_online;

$total_penjualan_hari_ini_semua =
    $penjualan_langsung_hari_ini +
    $pesanan_online_hari_ini;

// ========================================
// 9. RATA-RATA NILAI PENJUALAN
// ========================================
$rata_rata = $total_semua_penjualan > 0
    ? $total_penghasilan / $total_semua_penjualan
    : 0;

// ========================================
// 10. TOTAL PESANAN AKTIF
// ========================================
$total_pesanan_aktif =
    $pesanan_baru +
    $pesanan_diproses +
    $pesanan_dikirim;

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Kasir - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f7fb;
            color: #1f2937;
        }

        a {
            text-decoration: none;
        }

        /* TOPBAR */
        .topbar {
            height: 68px;
            position: sticky;
            top: 0;
            z-index: 900;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
        }

        .topbar-inner {
            height: 100%;
            padding: 0 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .topbar-left,
        .topbar-brand,
        .topbar-right,
        .topbar-user {
            display: flex;
            align-items: center;
        }

        .topbar-left {
            gap: 15px;
        }

        .menu-button {
            width: 40px;
            height: 40px;
            border: none;
            border-radius: 9px;
            background: #eaf3ff;
            color: #1677d2;
            font-size: 22px;
            cursor: pointer;
        }

        .menu-button:hover {
            background: #dcecff;
        }

        .menu-button:focus-visible {
            outline: 3px solid rgba(22, 119, 210, .3);
            outline-offset: 2px;
        }

        .topbar-brand {
            gap: 10px;
        }

        .topbar-logo {
            width: 39px;
            height: 39px;
            background: #1677d2;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .topbar-logo img {
            width: 33px;
            height: 33px;
            object-fit: contain;
        }

        .brand-text strong {
            display: block;
            color: #153b63;
            font-size: 17px;
        }

        .brand-text span {
            display: block;
            color: #94a3b8;
            font-size: 11px;
            margin-top: 3px;
        }

        .topbar-user {
            gap: 9px;
            background: #f8fafc;
            padding: 6px 12px 6px 6px;
            border: 1px solid #e5e7eb;
            border-radius: 30px;
        }

        .avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #1677d2;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .user-info strong {
            display: block;
            font-size: 12px;
        }

        .user-info span {
            display: block;
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }

        /* MAIN */
        .content {
            width: 100%;
            max-width: 1250px;
            margin: auto;
            padding: 30px 25px 45px;
        }

        /* PAGE HEADER */
        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            font-size: 25px;
            margin: 0 0 7px;
            color: #1e293b;
        }

        .page-header p {
            margin: 0;
            font-size: 13px;
            color: #64748b;
        }

        /* WELCOME */
        .welcome {
            padding: 25px 28px;
            border-radius: 14px;
            background: linear-gradient(120deg, #176fc4, #318de2);
            color: white;
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .welcome h2 {
            font-size: 20px;
            margin: 0 0 8px;
        }

        .welcome p {
            font-size: 13px;
            line-height: 1.6;
            margin: 0;
            opacity: .9;
        }

        .welcome-icon {
            font-size: 48px;
            opacity: .85;
        }

        /* SECTION TITLE */
        .section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 27px 0 14px;
            gap: 10px;
        }

        .section-title h2 {
            margin: 0;
            font-size: 17px;
            color: #1e293b;
        }

        .section-title span {
            font-size: 11px;
            color: #94a3b8;
        }

        /* SUMMARY */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
        }

        .summary-card {
            background: white;
            border: 1px solid #edf0f4;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 7px rgba(15, 23, 42, .035);
        }

        .summary-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 17px;
        }

        .summary-label {
            font-size: 12px;
            color: #64748b;
        }

        .summary-icon {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #eaf3ff;
            font-size: 17px;
        }

        .summary-value {
            font-size: 23px;
            font-weight: bold;
            color: #1e293b;
            overflow-wrap: anywhere;
        }

        .summary-note {
            margin-top: 8px;
            font-size: 11px;
            color: #94a3b8;
        }

        /* TODAY REVENUE */
        .today-card {
            background: white;
            border: 1px solid #e5eaf0;
            border-radius: 13px;
            padding: 22px;
            margin-top: 18px;
            box-shadow: 0 2px 7px rgba(15, 23, 42, .035);
        }

        .today-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 13px;
        }

        .today-card-header span {
            font-size: 13px;
            color: #64748b;
        }

        .today-badge {
            font-size: 10px;
            color: #15803d;
            background: #dcfce7;
            border-radius: 20px;
            padding: 6px 10px;
            font-weight: bold;
        }

        .today-total {
            color: #1677d2;
            font-size: 29px;
            font-weight: bold;
            margin-bottom: 17px;
            overflow-wrap: anywhere;
        }

        .today-details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .today-detail {
            padding: 13px;
            border-radius: 9px;
            background: #f8fafc;
        }

        .today-detail span {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-bottom: 6px;
        }

        .today-detail strong {
            font-size: 14px;
            color: #334155;
        }

        /* ONLINE ORDER */
        .order-panel {
            background: white;
            border: 1px solid #edf0f4;
            border-radius: 12px;
            padding: 21px;
            box-shadow: 0 2px 7px rgba(15, 23, 42, .035);
        }

        .order-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 12px;
        }

        .order-item {
            padding: 15px;
            border-radius: 9px;
            background: #f8fafc;
        }

        .order-item span {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-bottom: 8px;
        }

        .order-item strong {
            font-size: 22px;
            color: #1e293b;
        }

        .order-alert {
            margin-top: 15px;
            padding: 12px 14px;
            border-radius: 8px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 12px;
            line-height: 1.6;
        }

        .order-alert a {
            color: #1d4ed8;
            font-weight: bold;
            margin-left: 5px;
        }

        .order-alert a:hover {
            text-decoration: underline;
        }

        /* MENU */
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .menu-card {
            background: white;
            border: 1px solid #edf0f4;
            border-radius: 11px;
            padding: 18px;
            display: flex;
            align-items: center;
            gap: 13px;
            color: #334155;
            transition: .2s;
            box-shadow: 0 2px 7px rgba(15, 23, 42, .025);
        }

        .menu-card:hover {
            border-color: #a9d0fa;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(22, 119, 210, .08);
        }

        .menu-card:focus-visible {
            outline: 3px solid rgba(22, 119, 210, .3);
            outline-offset: 2px;
        }

        .menu-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #eaf3ff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
            flex-shrink: 0;
        }

        .menu-text strong {
            display: block;
            font-size: 12px;
        }

        .menu-text span {
            display: block;
            margin-top: 5px;
            color: #94a3b8;
            font-size: 10px;
        }

        /* FOOTER INFO */
        .info-note {
            margin-top: 22px;
            padding: 14px 16px;
            border-radius: 9px;
            background: #f1f5f9;
            color: #64748b;
            font-size: 11px;
            line-height: 1.6;
        }

        .error-note {
            margin-bottom: 18px;
            padding: 13px 15px;
            border-radius: 9px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #9a3412;
            font-size: 12px;
            line-height: 1.6;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .menu-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .order-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .topbar {
                height: 62px;
            }

            .topbar-inner {
                padding: 0 14px;
            }

            .user-info {
                display: none;
            }

            .content {
                padding: 22px 15px 35px;
            }

            .page-header h1 {
                font-size: 22px;
            }

            .welcome {
                padding: 21px;
            }

            .welcome h2 {
                font-size: 17px;
            }

            .welcome-icon {
                font-size: 35px;
            }

            .summary-grid {
                grid-template-columns: 1fr;
                gap: 11px;
            }

            .summary-card {
                padding: 17px;
            }

            .summary-value {
                font-size: 21px;
            }

            .today-total {
                font-size: 24px;
            }

            .today-details {
                grid-template-columns: 1fr;
            }

            .menu-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .order-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .order-item {
                padding: 13px;
            }

            .section-title {
                margin-top: 23px;
            }
        }

        @media (max-width: 370px) {
            .brand-text strong {
                font-size: 14px;
            }

            .order-grid {
                grid-template-columns: 1fr;
            }

            .topbar-left {
                gap: 9px;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<header class="topbar">
    <div class="topbar-inner">

        <div class="topbar-left">

            <button
                type="button"
                class="menu-button"
                onclick="toggleSidebar()"
                aria-label="Buka menu"
                aria-controls="sidebar"
                aria-expanded="false"
            >☰</button>

            <a href="dashboard.php" class="topbar-brand">
                <div class="topbar-logo">
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Sistem Kasir</span>
                </div>
            </a>

        </div>

        <div class="topbar-right">
            <div class="topbar-user">

                <div class="avatar">
                    <?= dashboard_escape(strtoupper(substr($nama, 0, 1))); ?>
                </div>

                <div class="user-info">
                    <strong><?= dashboard_escape($nama); ?></strong>
                    <span>Kasir</span>
                </div>

            </div>
        </div>

    </div>
</header>

<main class="content">

    <!-- HEADER -->
    <div class="page-header">
        <h1>Dashboard Kasir</h1>
        <p>Ringkasan aktivitas penjualan dan pesanan <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
    </div>

    <?php if ($dashboard_error): ?>
        <div class="error-note">
            Beberapa data dashboard belum dapat dimuat.
            Silakan muat ulang halaman atau hubungi administrator
            jika masalah terus terjadi.
        </div>
    <?php endif; ?>

    <?php if (!$pesanan_tersedia): ?>
        <div class="error-note">
            Data pesanan online belum tersedia.
            Statistik pesanan online untuk sementara ditampilkan sebagai nol.
        </div>
    <?php endif; ?>

    <!-- WELCOME -->
    <div class="welcome">
        <div>
            <h2>
                Selamat datang, <?= dashboard_escape($nama); ?>!
            </h2>

            <p>
                Semoga aktivitas penjualan hari ini berjalan lancar.
                Pantau penjualan dan kelola pesanan melalui dashboard ini.
            </p>
        </div>

        <div class="welcome-icon" aria-hidden="true">🛍️</div>
    </div>

    <!-- RINGKASAN KESELURUHAN -->
    <div class="section-title">
        <h2>Ringkasan Penjualan</h2>
        <span>Seluruh periode</span>
    </div>

    <div class="summary-grid">

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Total Penghasilan</span>
                <div class="summary-icon" aria-hidden="true">💰</div>
            </div>

            <div class="summary-value">
                <?= rupiah($total_penghasilan); ?>
            </div>

            <div class="summary-note">
                Penjualan langsung dan pesanan online
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Total Penjualan</span>
                <div class="summary-icon" aria-hidden="true">🧾</div>
            </div>

            <div class="summary-value">
                <?= number_format($total_semua_penjualan, 0, ',', '.'); ?>
            </div>

            <div class="summary-note">
                Seluruh penjualan yang tercatat
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Rata-rata Penjualan</span>
                <div class="summary-icon" aria-hidden="true">📊</div>
            </div>

            <div class="summary-value">
                <?= rupiah($rata_rata); ?>
            </div>

            <div class="summary-note">
                Rata-rata nilai setiap penjualan
            </div>
        </div>

    </div>

    <!-- PENJUALAN HARI INI -->
    <div class="section-title">
        <h2>Penjualan Hari Ini</h2>
        <span><?= date('d-m-Y'); ?></span>
    </div>

    <div class="today-card">

        <div class="today-card-header">
            <span>Total penghasilan hari ini</span>
            <div class="today-badge">HARI INI</div>
        </div>

        <div class="today-total">
            <?= rupiah($total_penghasilan_hari_ini); ?>
        </div>

        <div class="today-details">

            <div class="today-detail">
                <span>Penjualan Langsung</span>

                <strong>
                    <?= rupiah($total_penjualan_hari_ini); ?>
                </strong>

                <div class="summary-note">
                    <?= number_format($penjualan_langsung_hari_ini); ?>
                    penjualan
                </div>
            </div>

            <div class="today-detail">
                <span>Pesanan Online</span>

                <strong>
                    <?= rupiah($total_pesanan_online_hari_ini); ?>
                </strong>

                <div class="summary-note">
                    <?= number_format($pesanan_online_hari_ini); ?>
                    pesanan
                </div>
            </div>

        </div>
    </div>

    <!-- PESANAN ONLINE -->
    <div class="section-title">
        <h2>Pesanan Online</h2>

        <span>
            <a href="pesanan.php" style="color:#1677d2;">
                Lihat semua →
            </a>
        </span>
    </div>

    <div class="order-panel">

        <div class="order-grid">

            <div class="order-item">
                <span>🟡 Menunggu</span>
                <strong><?= number_format($pesanan_baru); ?></strong>
            </div>

            <div class="order-item">
                <span>🔵 Diproses</span>
                <strong><?= number_format($pesanan_diproses); ?></strong>
            </div>

            <div class="order-item">
                <span>🟣 Dikirim</span>
                <strong><?= number_format($pesanan_dikirim); ?></strong>
            </div>

            <div class="order-item">
                <span>🛒 Total Pesanan</span>
                <strong><?= number_format($total_pesanan_online_semua); ?></strong>
            </div>

        </div>

        <?php if ($pesanan_baru > 0): ?>
            <div class="order-alert">
                Ada <?= number_format($pesanan_baru); ?>
                pesanan baru yang menunggu diproses.

                <a href="pesanan.php?status=menunggu">
                    Periksa pesanan →
                </a>
            </div>
        <?php endif; ?>

        <?php if ($qris_menunggu_verifikasi > 0): ?>
            <div class="order-alert">
                Terdapat
                <?= number_format($qris_menunggu_verifikasi); ?>
                pembayaran QRIS senilai
                <?= rupiah($total_qris_menunggu_verifikasi); ?>
                yang menunggu verifikasi.
            </div>
        <?php endif; ?>

    </div>

    <!-- MENU KASIR -->
    <div class="section-title">
        <h2>Menu Kasir</h2>
        <span>Akses cepat</span>
    </div>

    <div class="menu-grid">

        <a href="penjualan.php" class="menu-card">
            <div class="menu-icon" aria-hidden="true">🧾</div>

            <div class="menu-text">
                <strong>Penjualan Langsung</strong>
                <span>Catat penjualan baru</span>
            </div>
        </a>

        <a href="riwayat_penjualan.php" class="menu-card">
            <div class="menu-icon" aria-hidden="true">📋</div>

            <div class="menu-text">
                <strong>Riwayat Penjualan</strong>
                <span>Lihat riwayat penjualan sebelumnya</span>
            </div>
        </a>

        <a href="laporan.php" class="menu-card">
            <div class="menu-icon" aria-hidden="true">📊</div>

            <div class="menu-text">
                <strong>Laporan Penjualan</strong>
                <span>Lihat laporan penjualan</span>
            </div>
        </a>

        <a href="pesanan.php" class="menu-card">
            <div class="menu-icon" aria-hidden="true">🛒</div>

            <div class="menu-text">
                <strong>Pesanan Online</strong>
                <span>Kelola pesanan pelanggan</span>
            </div>
        </a>

        <a href="pesanan.php?status=selesai" class="menu-card">
            <div class="menu-icon" aria-hidden="true">✅</div>

            <div class="menu-text">
                <strong>Pesanan Selesai</strong>
                <span>Lihat pesanan yang selesai</span>
            </div>
        </a>

    </div>

    <!-- INFORMASI -->
    <div class="info-note">
        <strong>Informasi:</strong>

        Total penghasilan merupakan gabungan penjualan langsung
        milik kasir yang sedang login dan pesanan online yang sudah
        memenuhi ketentuan pencatatan.

        Pembayaran QRIS yang masih menunggu verifikasi belum dihitung
        sebagai penghasilan.
    </div>

</main>

</body>
</html>
