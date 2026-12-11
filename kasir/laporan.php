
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


// ======================================================
// AUTH
// ======================================================
if (!isset($_SESSION['id_user']) || ($_SESSION['role'] ?? '') !== 'kasir') {
    header("Location: ../auth/login.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Kasir';

mysqli_set_charset($conn, "utf8mb4");

// ======================================================
// HELPER
// ======================================================
function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function valid_date($date)
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function tabelAda($conn, $tabel)
{
    $tabel = mysqli_real_escape_string($conn, $tabel);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '$tabel'");
    return $result && mysqli_num_rows($result) > 0;
}

function kolomAda($conn, $tabel, $kolom)
{
    if (!tabelAda($conn, $tabel)) {
        return false;
    }

    $tabel = str_replace('`', '', $tabel);
    $kolom = mysqli_real_escape_string($conn, $kolom);

    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$tabel` LIKE '$kolom'");
    return $result && mysqli_num_rows($result) > 0;
}

// ======================================================
// TANGGAL DAN MODE LAPORAN
// ======================================================
$tanggal = $_GET['tanggal'] ?? date('Y-m-d');

if (!valid_date($tanggal)) {
    $tanggal = date('Y-m-d');
}

$mode = $_GET['mode'] ?? 'harian';

if (!in_array($mode, ['harian', 'mingguan', 'bulanan'], true)) {
    $mode = 'harian';
}

$selected = new DateTime($tanggal);

if ($mode === 'mingguan') {
    $start = (clone $selected)->modify('monday this week');
    $end = (clone $start)->modify('+6 days');
} elseif ($mode === 'bulanan') {
    $start = new DateTime($selected->format('Y-m-01'));
    $end = (clone $start)->modify('last day of this month');
} else {
    $start = clone $selected;
    $end = clone $selected;
}

$start_date = $start->format('Y-m-d');
$end_date = $end->format('Y-m-d');

// ======================================================
// LABEL TANGGAL
// ======================================================
$bulan_indonesia = [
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

function tanggal_indonesia($date)
{
    global $bulan_indonesia;

    $time = strtotime($date);

    return date('d', $time) . ' ' .
        $bulan_indonesia[(int)date('n', $time)] . ' ' .
        date('Y', $time);
}

function tanggal_singkat($date)
{
    global $bulan_indonesia;

    $time = strtotime($date);

    return date('d', $time) . ' ' .
        substr($bulan_indonesia[(int)date('n', $time)], 0, 3) . ' ' .
        date('Y', $time);
}

if ($mode === 'harian') {
    $label_periode = tanggal_indonesia($selected->format('Y-m-d'));
} else {
    $label_periode = tanggal_indonesia($start_date) . ' – ' . tanggal_indonesia($end_date);
}

// ======================================================
// NAVIGASI PERIODE
// ======================================================
$prev = clone $selected;
$next = clone $selected;

if ($mode === 'mingguan') {
    $prev->modify('-7 days');
    $next->modify('+7 days');
} elseif ($mode === 'bulanan') {
    $prev->modify('first day of last month');
    $next->modify('first day of next month');
} else {
    $prev->modify('-1 day');
    $next->modify('+1 day');
}

// ======================================================
// PENJUALAN LANGSUNG
// Hanya transaksi kasir yang sedang login
// ======================================================
$langsung = [];
$total_langsung = 0;

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        id_penjualan,
        kode_penjualan,
        waktu_penjualan,
        total_penjualan
     FROM penjualan
     WHERE id_user = ?
       AND DATE(waktu_penjualan) BETWEEN ? AND ?
     ORDER BY waktu_penjualan DESC"
);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'iss', $id_user, $start_date, $end_date);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $langsung[] = $row;
        $total_langsung += (float)$row['total_penjualan'];
    }

    mysqli_stmt_close($stmt);
}

// ======================================================
// PESANAN ONLINE YANG SELESAI
// ======================================================
$online = [];
$total_online = 0;

if (tabelAda($conn, 'pesanan')) {

    $adaMetode = kolomAda($conn, 'pesanan', 'metode_pembayaran');
    $adaStatusPembayaran = kolomAda($conn, 'pesanan', 'status_pembayaran');

    $kolomMetode = $adaMetode
        ? "metode_pembayaran"
        : "'-' AS metode_pembayaran";

    // Jika kolom status pembayaran tersedia,
    // QRIS hanya dihitung jika sudah terverifikasi.
    $filterPembayaran = "";

    if ($adaMetode && $adaStatusPembayaran) {
        $filterPembayaran = "
            AND (
                COALESCE(metode_pembayaran, '') <> 'QRIS'
                OR status_pembayaran = 'terverifikasi'
            )
        ";
    } elseif ($adaMetode && !$adaStatusPembayaran) {
        $filterPembayaran = "
            AND COALESCE(metode_pembayaran, '') <> 'QRIS'
        ";
    }

    $sqlOnline = "
        SELECT
            id_pesanan,
            tanggal_pesanan,
            total_harga,
            $kolomMetode
        FROM pesanan
        WHERE status = 'selesai'
          AND DATE(tanggal_pesanan) BETWEEN ? AND ?
          $filterPembayaran
        ORDER BY tanggal_pesanan DESC
    ";

    $stmt = mysqli_prepare($conn, $sqlOnline);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $start_date, $end_date);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $online[] = $row;
            $total_online += (float)$row['total_harga'];
        }

        mysqli_stmt_close($stmt);
    }
}

// ======================================================
// TOTAL LAPORAN
// ======================================================
$jumlah_langsung = count($langsung);
$jumlah_online = count($online);

$total_transaksi = $jumlah_langsung + $jumlah_online;
$total_penjualan = $total_langsung + $total_online;

// ======================================================
// GABUNG DETAIL TRANSAKSI
// ======================================================
$detail_transaksi = [];

foreach ($langsung as $row) {
    $detail_transaksi[] = [
        'tanggal' => $row['waktu_penjualan'],
        'sumber' => 'Penjualan Langsung',
        'kode' => $row['kode_penjualan'],
        'metode' => 'Tunai',
        'total' => (float)$row['total_penjualan'],
        'jenis' => 'langsung'
    ];
}

foreach ($online as $row) {
    $detail_transaksi[] = [
        'tanggal' => $row['tanggal_pesanan'],
        'sumber' => 'Pesanan Online',
        'kode' => '#' . $row['id_pesanan'],
        'metode' => $row['metode_pembayaran'] ?? '-',
        'total' => (float)$row['total_harga'],
        'jenis' => 'online'
    ];
}

usort($detail_transaksi, function ($a, $b) {
    return strtotime($b['tanggal']) <=> strtotime($a['tanggal']);
});

?>
<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
}

html, body {
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f5f7fb;
    color: #263445;
}

body.sidebar-open {
    overflow: hidden;
}

/* SIDEBAR OVERLAY */
.sidebar-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, .42);
    z-index: 1200;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: .25s ease;
}

.sidebar-overlay.show {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

/* SIDEBAR */
.kasir-sidebar {
    position: fixed;
    left: 0;
    top: 0;
    bottom: 0;
    width: 307px;
    background: #fff;
    border-right: 1px solid #e5eaf2;
    box-shadow: 8px 0 25px rgba(15, 23, 42, .08);
    z-index: 1300;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    transform: translateX(-105%);
    transition: transform .28s ease;
}

.kasir-sidebar.show {
    transform: translateX(0);
}

/* SIDEBAR BRAND */
.sidebar-brand {
    height: 80px;
    min-height: 80px;
    padding: 0 22px;
    display: flex;
    align-items: center;
    gap: 12px;
    border-bottom: 1px solid #eef1f5;
}

.sidebar-logo {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: #eaf4ff;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex: 0 0 auto;
}

.sidebar-logo img {
    width: 38px;
    height: 38px;
    object-fit: contain;
}

.sidebar-brand-text {
    display: flex;
    flex-direction: column;
    gap: 3px;
    line-height: 1.1;
}

.sidebar-brand-text strong {
    font-size: 20px;
    color: #1f2937;
}

.sidebar-brand-text span {
    font-size: 13px;
    color: #7b8798;
}

/* SIDEBAR USER */
.sidebar-user {
    margin: 18px 18px 8px;
    padding: 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    border: 1px solid #e5ebf3;
    background: #f7faff;
    border-radius: 12px;
}

.sidebar-user-avatar,
.topbar-avatar {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e6f2ff;
    color: #1677d2;
    font-weight: 700;
    font-size: 18px;
    flex: 0 0 auto;
}

.sidebar-user-info {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.sidebar-user-info strong {
    font-size: 14px;
    color: #263244;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sidebar-user-info span {
    font-size: 12px;
    color: #7b8798;
}

/* MENU */
.sidebar-menu {
    padding: 0 12px 16px;
    overflow-y: auto;
}

.sidebar-menu-label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .04em;
    color: #98a2b3;
    padding: 10px 12px 8px;
}

.sidebar-menu-label-second {
    margin-top: 8px;
}

.sidebar-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 12px;
    text-decoration: none;
    color: #566276;
    font-size: 14px;
    font-weight: 500;
    padding: 11px 14px;
    border-radius: 8px;
    margin: 3px 0;
    transition: .2s;
}

.sidebar-link:hover {
    background: #f4f8fd;
    color: #1677d2;
}

.sidebar-link.active {
    background: #e8f3ff;
    color: #1677d2;
    font-weight: 700;
}

.sidebar-link.active::before {
    content: "";
    position: absolute;
    left: 0;
    top: 7px;
    bottom: 7px;
    width: 3px;
    border-radius: 0 3px 3px 0;
    background: #1677d2;
}

/* LOGOUT */
.sidebar-bottom {
    margin-top: auto;
    padding: 14px 12px;
    border-top: 1px solid #eef1f5;
}

.sidebar-logout {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 14px;
    border-radius: 8px;
    text-decoration: none;
    color: #ef4444;
    font-size: 14px;
}

.sidebar-logout:hover {
    background: #fff1f2;
}

/* TOPBAR */
.topbar {
    height: 70px;
    background: #fff;
    border-bottom: 1px solid #e8edf4;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 25px;
    position: sticky;
    top: 0;
    z-index: 1000;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 13px;
}

.hamburger {
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: 9px;
    background: #edf6ff;
    color: #1677d2;
    font-size: 24px;
    cursor: pointer;
}

.hamburger:hover {
    background: #e3f1ff;
}

.topbar-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
}

.topbar-logo {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #edf6ff;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.topbar-logo img {
    width: 35px;
    height: 35px;
    object-fit: contain;
}

.topbar-brand-text {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.topbar-brand-text strong {
    font-size: 17px;
    color: #1f2937;
}

.topbar-brand-text span {
    font-size: 11px;
    color: #7b8798;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

.topbar-user-info {
    display: flex;
    flex-direction: column;
    gap: 2px;
    text-align: right;
}

.topbar-user-info strong {
    font-size: 13px;
    color: #263244;
}

.topbar-user-info span {
    font-size: 11px;
    color: #7b8798;
}

/* CONTENT */
.content {
    max-width: 1200px;
    margin: 0 auto;
    padding: 28px 25px 45px;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
}

.page-header h1 {
    margin: 0 0 5px;
    font-size: 23px;
    color: #153b63;
}

.page-header p {
    margin: 0;
    color: #8190a3;
    font-size: 13px;
}

.page-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    background: #e8f3ff;
    color: #1677d2;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

/* FILTER */
.filter-box {
    background: #fff;
    border: 1px solid #e8edf3;
    border-radius: 9px;
    padding: 12px 14px;
    margin-bottom: 13px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.filter-tabs {
    display: flex;
    gap: 4px;
    background: #f2f5f9;
    padding: 4px;
    border-radius: 7px;
}

.filter-tabs a {
    text-decoration: none;
    color: #64748b;
    font-size: 12px;
    padding: 8px 13px;
    border-radius: 5px;
}

.filter-tabs a.active {
    background: #fff;
    color: #1677d2;
    font-weight: 700;
    box-shadow: 0 1px 4px rgba(0,0,0,.08);
}

.filter-date {
    display: flex;
    align-items: center;
    gap: 7px;
}

.filter-date input {
    border: 1px solid #dce4ed;
    border-radius: 6px;
    padding: 8px 9px;
    font-family: Arial, sans-serif;
    font-size: 12px;
    color: #425166;
}

.filter-date button {
    background: #1677d2;
    color: #fff;
    border: none;
    border-radius: 6px;
    padding: 9px 12px;
    font-size: 12px;
    cursor: pointer;
}

/* PERIOD NAVIGATION */
.period-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 14px;
}

.period-label {
    font-size: 12px;
    color: #8190a3;
}

.period-value {
    font-size: 13px;
    font-weight: 700;
    color: #334155;
    margin-top: 3px;
}

.date-nav {
    display: flex;
    align-items: center;
    gap: 6px;
}

.date-btn,
.today-btn {
    height: 32px;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    background: #fff;
    color: #1677d2;
    text-decoration: none;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    padding: 0 10px;
}

.date-btn {
    width: 32px;
    font-size: 19px;
    padding: 0;
}

.today-btn {
    background: #eaf4ff;
    border-color: #eaf4ff;
    font-weight: 700;
}

/* SUMMARY CARDS */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 15px;
}

.summary-card {
    background: #fff;
    border: 1px solid #e8edf3;
    border-radius: 9px;
    padding: 13px 15px;
    min-height: 91px;
}

.summary-label {
    color: #718096;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 8px;
}

.summary-value {
    color: #1677d2;
    font-size: 18px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.summary-note {
    color: #94a3b8;
    font-size: 10px;
    margin-top: 5px;
}

/* DETAIL TRANSAKSI */
details.report-detail {
    background: #fff;
    border: 1px solid #e8edf3;
    border-radius: 9px;
    overflow: hidden;
}

details.report-detail summary {
    list-style: none;
    cursor: pointer;
    padding: 15px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    color: #263f5c;
    font-size: 13px;
    font-weight: 700;
}

details.report-detail summary::-webkit-details-marker {
    display: none;
}

details.report-detail summary::after {
    content: '+';
    color: #1677d2;
    font-size: 19px;
    font-weight: 400;
}

details.report-detail[open] summary::after {
    content: '−';
}

.detail-count {
    color: #94a3b8;
    font-size: 11px;
    font-weight: 400;
    margin-left: auto;
    margin-right: 5px;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
    border-top: 1px solid #edf1f5;
}

.report-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 620px;
}

.report-table th {
    background: #f8fafc;
    color: #718096;
    text-align: left;
    font-size: 11px;
    font-weight: 600;
    padding: 11px 15px;
    white-space: nowrap;
}

.report-table td {
    padding: 12px 15px;
    border-top: 1px solid #f0f3f7;
    font-size: 12px;
    color: #475569;
}

.report-table th.money,
.report-table td.money {
    text-align: right;
}

.report-table td.money {
    font-weight: 600;
    white-space: nowrap;
}

.source-direct {
    color: #1677d2 !important;
    font-weight: 600;
}

.source-online {
    color: #2563eb !important;
    font-weight: 600;
}

.empty {
    text-align: center;
    color: #94a3b8 !important;
    padding: 25px !important;
}

/* PRINT */
@media print {
    body {
        background: #fff;
    }

    .kasir-sidebar,
    .sidebar-overlay,
    .topbar,
    .filter-box,
    .date-nav,
    .page-icon {
        display: none !important;
    }

    .content {
        max-width: none;
        padding: 0;
    }

    .summary-card,
    details.report-detail {
        border: 1px solid #ddd;
        box-shadow: none;
    }

    details.report-detail > .table-wrap {
        display: block !important;
    }

    details.report-detail:not([open]) > .table-wrap {
        display: none !important;
    }
}

/* RESPONSIVE */
@media (max-width: 700px) {
    .content {
        padding: 22px 15px 35px;
    }

    .topbar {
        padding: 0 15px;
        height: 65px;
    }

    .topbar-user-info {
        display: none;
    }

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .summary-card:last-child {
        grid-column: 1 / -1;
    }

    .summary-value {
        font-size: 16px;
    }

    .filter-box {
        align-items: flex-start;
    }

    .filter-tabs {
        width: 100%;
    }

    .filter-tabs a {
        flex: 1;
        text-align: center;
        padding: 8px 5px;
    }

    .filter-date {
        width: 100%;
    }

    .filter-date input {
        flex: 1;
        min-width: 0;
    }

    .kasir-sidebar {
        width: 285px;
    }
}

@media (max-width: 420px) {
    .topbar-brand-text {
        display: none;
    }

    .page-header h1 {
        font-size: 21px;
    }

    .summary-grid {
        gap: 8px;
    }

    .summary-card {
        padding: 12px;
    }

    .summary-card:last-child {
        grid-column: auto;
    }

    .summary-label {
        font-size: 10px;
    }

    .summary-value {
        font-size: 14px;
    }

    .period-value {
        font-size: 12px;
    }
}
</style>
</head>

<body>

<!-- OVERLAY -->
<div
    class="sidebar-overlay"
    id="sidebarOverlay"
    onclick="closeSidebar()">
</div>

<!-- SIDEBAR -->
<aside class="kasir-sidebar" id="kasirSidebar">

    <div class="sidebar-brand">
        <div class="sidebar-logo">
            <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
        </div>

        <div class="sidebar-brand-text">
            <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
            <span>Panel Kasir</span>
        </div>
    </div>

    <div class="sidebar-user">
        <div class="sidebar-user-avatar">
            <?= e(strtoupper(substr($nama, 0, 1))); ?>
        </div>

        <div class="sidebar-user-info">
            <strong><?= e($nama); ?></strong>
            <span>Kasir</span>
        </div>
    </div>

    <nav class="sidebar-menu">

        <div class="sidebar-menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="sidebar-link">
            🏠 <span>Dashboard</span>
        </a>

        <a href="penjualan.php" class="sidebar-link">
            🧾 <span>Penjualan</span>
        </a>

        <a href="riwayat_penjualan.php" class="sidebar-link">
            📋 <span>Riwayat Transaksi</span>
        </a>

        <a href="pesanan.php" class="sidebar-link">
            🛒 <span>Pesanan Online</span>
        </a>

        <a href="retur.php" class="sidebar-link">
            ↩️ <span>Pengajuan Retur</span>
        </a>

        <a href="stok.php" class="sidebar-link">
            📦 <span>Stok</span>
        </a>

        <a href="laporan.php" class="sidebar-link active">
            📊 <span>Laporan</span>
        </a>

        <div class="sidebar-menu-label sidebar-menu-label-second">AKUN</div>

        <a href="profil.php" class="sidebar-link">
            👤 <span>Profil</span>
        </a>

    </nav>

    <div class="sidebar-bottom">
        <form method="POST" action="../auth/logout.php" style="margin:0;">
            <?= csrf_field(); ?>
            <button
                type="submit"
                class="sidebar-logout"
                style="width:100%;border:0;background:transparent;font-family:inherit;text-align:left;cursor:pointer;"
                onclick="return confirm('Apakah kamu yakin ingin keluar?');">
                🚪 <span>Keluar</span>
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
            onclick="toggleSidebar()"
            aria-label="Buka menu">
            ☰
        </button>

        <a href="dashboard.php" class="topbar-brand">

            <div class="topbar-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="topbar-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Kasir</span>
            </div>

        </a>

    </div>

    <div class="topbar-user">

        <div class="topbar-user-info">
            <strong><?= e($nama); ?></strong>
            <span>Kasir</span>
        </div>

        <div class="topbar-avatar">
            <?= e(strtoupper(substr($nama, 0, 1))); ?>
        </div>

    </div>

</header>

<!-- CONTENT -->
<main class="content">

    <div class="page-header">
        <div>
            <h1>Laporan</h1>
            <p>Ringkasan penjualan berdasarkan periode.</p>
        </div>

        <div class="page-icon">📊</div>
    </div>

    <!-- FILTER PERIODE -->
    <section class="filter-box">

        <div class="filter-tabs">

            <a
                href="?mode=harian&tanggal=<?= e($tanggal); ?>"
                class="<?= $mode === 'harian' ? 'active' : ''; ?>">
                Harian
            </a>

            <a
                href="?mode=mingguan&tanggal=<?= e($tanggal); ?>"
                class="<?= $mode === 'mingguan' ? 'active' : ''; ?>">
                Mingguan
            </a>

            <a
                href="?mode=bulanan&tanggal=<?= e($tanggal); ?>"
                class="<?= $mode === 'bulanan' ? 'active' : ''; ?>">
                Bulanan
            </a>

        </div>

        <form method="GET" class="filter-date">
            <input type="hidden" name="mode" value="<?= e($mode); ?>">
            <input type="date" name="tanggal" value="<?= e($tanggal); ?>">
            <button type="submit">Tampilkan</button>
        </form>

    </section>

    <!-- NAVIGASI TANGGAL -->
    <div class="period-bar">

        <div>
            <div class="period-label">Periode laporan</div>
            <div class="period-value"><?= e($label_periode); ?></div>
        </div>

        <div class="date-nav">

            <a
                class="date-btn"
                href="?mode=<?= e($mode); ?>&tanggal=<?= e($prev->format('Y-m-d')); ?>"
                title="Periode sebelumnya">
                ‹
            </a>

            <a
                class="today-btn"
                href="?mode=<?= e($mode); ?>&tanggal=<?= date('Y-m-d'); ?>">
                Hari Ini
            </a>

            <a
                class="date-btn"
                href="?mode=<?= e($mode); ?>&tanggal=<?= e($next->format('Y-m-d')); ?>"
                title="Periode berikutnya">
                ›
            </a>

        </div>

    </div>

    <!-- KARTU RINGKASAN -->
    <section class="summary-grid">

        <div class="summary-card">
            <div class="summary-label">Total Penjualan</div>
            <div class="summary-value"><?= rupiah($total_penjualan); ?></div>
            <div class="summary-note"><?= $total_transaksi; ?> transaksi keseluruhan</div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Penjualan Langsung</div>
            <div class="summary-value"><?= rupiah($total_langsung); ?></div>
            <div class="summary-note"><?= $jumlah_langsung; ?> transaksi kasir</div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Pesanan Online</div>
            <div class="summary-value"><?= rupiah($total_online); ?></div>
            <div class="summary-note"><?= $jumlah_online; ?> pesanan selesai</div>
        </div>

    </section>

    <!-- DETAIL TRANSAKSI -->
    <details class="report-detail">

        <summary>
            Detail Transaksi
            <span class="detail-count"><?= $total_transaksi; ?> data</span>
        </summary>

        <div class="table-wrap">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Waktu</th>
                        <th>Sumber</th>
                        <th>Kode / ID</th>
                        <th>Metode</th>
                        <th class="money">Total</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($detail_transaksi) > 0): ?>

                        <?php foreach ($detail_transaksi as $i => $row): ?>

                            <tr>
                                <td><?= $i + 1; ?></td>

                                <td>
                                    <?= e(date('d/m/Y H:i', strtotime($row['tanggal']))); ?>
                                </td>

                                <td class="<?= $row['jenis'] === 'langsung' ? 'source-direct' : 'source-online'; ?>">
                                    <?= e($row['sumber']); ?>
                                </td>

                                <td><?= e($row['kode']); ?></td>

                                <td><?= e($row['metode']); ?></td>

                                <td class="money"><?= rupiah($row['total']); ?></td>
                            </tr>

                        <?php endforeach; ?>

                        <tr>
                            <td colspan="5" style="font-weight:700;">
                                Total Penjualan
                            </td>
                            <td class="money" style="font-weight:700;">
                                <?= rupiah($total_penjualan); ?>
                            </td>
                        </tr>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty">
                                Belum ada transaksi pada periode ini.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </details>

</main>

<script>
function openSidebar() {
    document.getElementById('kasirSidebar').classList.add('show');
    document.getElementById('sidebarOverlay').classList.add('show');
    document.body.classList.add('sidebar-open');
}

function closeSidebar() {
    document.getElementById('kasirSidebar').classList.remove('show');
    document.getElementById('sidebarOverlay').classList.remove('show');
    document.body.classList.remove('sidebar-open');
}

function toggleSidebar() {
    const sidebar = document.getElementById('kasirSidebar');

    if (sidebar.classList.contains('show')) {
        closeSidebar();
    } else {
        openSidebar();
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeSidebar();
    }
});
</script>

</body>
</html>
