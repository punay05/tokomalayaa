
<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/pengaturan_toko.php';

// ========================================
// HELPER
// ========================================
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dashboard_url')) {
    function dashboard_url($role): string
    {
        switch ($role) {
            case 'admin':
                return 'admin/dashboard.php';
            case 'kasir':
                return 'kasir/dashboard.php';
            case 'pemilik':
                return 'pemilik/dashboard.php';
            case 'pelanggan':
                return 'pelanggan/dashboard.php';
            default:
                return 'auth/login.php';
        }
    }
}

if (!function_exists('tanggalIndonesia')) {
    function tanggalIndonesia($tanggal): string
    {
        if (!$tanggal) {
            return '-';
        }

        $waktu = strtotime($tanggal);

        if ($waktu === false) {
            return '-';
        }

        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April',
            'Mei', 'Juni', 'Juli', 'Agustus',
            'September', 'Oktober', 'November', 'Desember'
        ];

        return date('d', $waktu) . ' ' .
            $bulan[(int)date('n', $waktu)] . ' ' .
            date('Y', $waktu);
    }
}

// ========================================
// PENGATURAN TOKO
// ========================================
$pengaturanToko = ambilPengaturanToko($conn);

$nama_toko = trim((string)($pengaturanToko['nama_toko'] ?? ''));
$nama_toko = $nama_toko !== '' ? $nama_toko : 'Toko Malaya';

$tagline_toko = trim((string)($pengaturanToko['tagline'] ?? ''));

$deskripsi_toko = trim((string)($pengaturanToko['deskripsi'] ?? ''));
if ($deskripsi_toko === '') {
    $deskripsi_toko = $nama_toko .
        ' menyediakan berbagai kebutuhan sehari-hari dengan pengalaman belanja yang praktis, mudah, dan nyaman.';
}

$logo_toko = !empty($pengaturanToko['logo'])
    ? urlAsetToko($pengaturanToko['logo'])
    : 'assets/SembakoKu (3).png';

$favicon_toko = !empty($pengaturanToko['favicon'])
    ? urlAsetToko($pengaturanToko['favicon'])
    : 'assets/SembakoKu (3).png';

$email_toko = trim((string)($pengaturanToko['email'] ?? ''));
$telepon_toko = trim((string)($pengaturanToko['telepon'] ?? ''));
$whatsapp_toko = trim((string)($pengaturanToko['whatsapp'] ?? ''));
$alamat_toko = trim((string)($pengaturanToko['alamat'] ?? ''));

// ========================================
// DATA LOGIN
// ========================================
$namaUser = $_SESSION['nama'] ?? '';
$roleUser = $_SESSION['role'] ?? '';
$isLogin = isset($_SESSION['id_user']);
$id_user = (int)($_SESSION['id_user'] ?? 0);
$isPelanggan = $isLogin && $roleUser === 'pelanggan';

// Token CSRF untuk seluruh form logout
$csrfToken = csrf_token();

// ========================================
// JUMLAH KERANJANG PELANGGAN
// ========================================
$total_keranjang = 0;

if ($isPelanggan && $id_user > 0) {
    try {
        $cekKeranjang = mysqli_query($conn, "SHOW TABLES LIKE 'keranjang'");

        if ($cekKeranjang && mysqli_num_rows($cekKeranjang) > 0) {
            $stmtKeranjang = mysqli_prepare(
                $conn,
                "SELECT COALESCE(SUM(jumlah), 0) AS total
                 FROM keranjang
                 WHERE id_user = ?"
            );

            if ($stmtKeranjang) {
                mysqli_stmt_bind_param($stmtKeranjang, 'i', $id_user);
                mysqli_stmt_execute($stmtKeranjang);

                $hasilKeranjang = mysqli_stmt_get_result($stmtKeranjang);

                if ($hasilKeranjang) {
                    $dataKeranjang = mysqli_fetch_assoc($hasilKeranjang);
                    $total_keranjang = (int)($dataKeranjang['total'] ?? 0);
                }

                mysqli_stmt_close($stmtKeranjang);
            }
        }
    } catch (Throwable $e) {
        error_log('Gagal mengambil jumlah keranjang pada testimoni.php: ' . $e->getMessage());
        $total_keranjang = 0;
    }
}

// ========================================
// STATUS DATA TESTIMONI
// ========================================
$databaseError = false;
$testimoni = [];

$statistik = [
    'total' => 0,
    'rata_rata' => 0,
    'bintang_5' => 0
];

// ========================================
// CEK TABEL TESTIMONI
// ========================================
try {
    $cekTabel = mysqli_query($conn, "SHOW TABLES LIKE 'testimoni'");

    if (!$cekTabel || mysqli_num_rows($cekTabel) === 0) {
        $databaseError = true;
    }
} catch (Throwable $e) {
    error_log('Gagal memeriksa tabel testimoni: ' . $e->getMessage());
    $databaseError = true;
}

// ========================================
// STATISTIK TESTIMONI
// ========================================
if (!$databaseError) {
    try {
        $queryStatistik = mysqli_query(
            $conn,
            "SELECT
                COUNT(*) AS total,
                COALESCE(AVG(rating), 0) AS rata_rata,
                COALESCE(SUM(rating = 5), 0) AS bintang_5
             FROM testimoni"
        );

        if ($queryStatistik) {
            $dataStatistik = mysqli_fetch_assoc($queryStatistik);

            if ($dataStatistik) {
                $statistik = [
                    'total' => (int)($dataStatistik['total'] ?? 0),
                    'rata_rata' => (float)($dataStatistik['rata_rata'] ?? 0),
                    'bintang_5' => (int)($dataStatistik['bintang_5'] ?? 0)
                ];
            }
        }
    } catch (Throwable $e) {
        error_log('Gagal mengambil statistik testimoni: ' . $e->getMessage());
        $databaseError = true;
    }
}

// ========================================
// FILTER RATING
// ========================================
$filter_rating = isset($_GET['rating'])
    ? filter_var($_GET['rating'], FILTER_VALIDATE_INT)
    : 0;

if ($filter_rating === false || $filter_rating < 0 || $filter_rating > 5) {
    $filter_rating = 0;
}

// ========================================
// AMBIL DATA TESTIMONI
// ========================================
if (!$databaseError) {
    try {
        $queryTestimoni = "
            SELECT
                t.id_testimoni,
                t.id_pesanan,
                t.rating,
                t.komentar,
                t.tanggal_dibuat,
                u.nama AS nama_pelanggan
            FROM testimoni t
            INNER JOIN users u
                ON t.id_user = u.id_user
            INNER JOIN pesanan p
                ON t.id_pesanan = p.id_pesanan
            WHERE 1=1
        ";

        if ($filter_rating > 0) {
            $queryTestimoni .= " AND t.rating = ?";
        }

        $queryTestimoni .= "
            GROUP BY
                t.id_testimoni,
                t.id_pesanan,
                t.rating,
                t.komentar,
                t.tanggal_dibuat,
                u.nama
            ORDER BY t.tanggal_dibuat DESC, t.id_testimoni DESC
        ";

        $stmtTestimoni = mysqli_prepare($conn, $queryTestimoni);

        if (!$stmtTestimoni) {
            throw new RuntimeException('Query testimoni tidak dapat disiapkan.');
        }

        if ($filter_rating > 0) {
            mysqli_stmt_bind_param($stmtTestimoni, 'i', $filter_rating);
        }

        mysqli_stmt_execute($stmtTestimoni);
        $hasilTestimoni = mysqli_stmt_get_result($stmtTestimoni);

        if (!$hasilTestimoni) {
            throw new RuntimeException('Hasil query testimoni tidak tersedia.');
        }

        while ($row = mysqli_fetch_assoc($hasilTestimoni)) {
            $testimoni[] = $row;
        }

        mysqli_stmt_close($stmtTestimoni);
    } catch (Throwable $e) {
        error_log('Gagal mengambil data testimoni: ' . $e->getMessage());
        $databaseError = true;
        $testimoni = [];
    }
}

$total_ulasan = (int)$statistik['total'];
$rata_rata = (float)$statistik['rata_rata'];

// ========================================
// FORMAT KONTAK TOKO
// ========================================
$nomorWhatsApp = preg_replace('/[^0-9]/', '', $whatsapp_toko);

if ($nomorWhatsApp !== '') {
    // Format nomor Indonesia untuk tautan WhatsApp.
    if (substr($nomorWhatsApp, 0, 1) === '0') {
        $nomorWhatsApp = '62' . substr($nomorWhatsApp, 1);
    } elseif (substr($nomorWhatsApp, 0, 2) !== '62') {
        $nomorWhatsApp = '62' . $nomorWhatsApp;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Ulasan Pelanggan - <?= e($nama_toko); ?></title>
<link rel="icon" href="<?= e($favicon_toko); ?>">

<meta name="description" content="<?= e($deskripsi_toko); ?>">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --blue: #2878d0;
    --navy: #193b62;
    --text: #243449;
    --muted: #718096;
    --line: #e8edf3;
    --bg: #f7f9fc;
}

* { box-sizing: border-box; }

html { scroll-behavior: smooth; }

body {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: Inter, Arial, sans-serif;
    font-size: 14px;
}

body.menu-open { overflow: hidden; }

a { text-decoration: none; }

/* NAVBAR PUBLIK */
.navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fff;
    border-bottom: 1px solid var(--line);
    padding: 0 6%;
}

.navbar-inner {
    max-width: 1200px;
    height: 72px;
    margin: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--navy);
    flex-shrink: 0;
}

.brand-logo {
    width: 42px;
    height: 42px;
    object-fit: contain;
}

.brand-name {
    font-size: 20px;
    font-weight: 700;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 25px;
}

.nav-links a {
    color: #4b5563;
    font-size: 13px;
    font-weight: 500;
    transition: .2s;
    white-space: nowrap;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--blue);
}

.nav-links a.active { font-weight: 700; }

.nav-account {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.user-name {
    max-width: 130px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: #374151;
    font-size: 12px;
    font-weight: 600;
}

.btn-login,
.btn-register,
.btn-dashboard,
.btn-logout {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 9px 13px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    transition: .2s;
}

.btn-login {
    color: var(--blue);
    background: white;
    border: 1px solid var(--blue);
}

.btn-login:hover {
    color: white;
    background: var(--blue);
}

.btn-register,
.btn-dashboard {
    color: white;
    background: var(--blue);
}

.btn-register:hover,
.btn-dashboard:hover { background: #1767b8; }

.btn-logout {
    color: #dc3545;
    background: white;
    border: 1px solid #dc3545;
}

.btn-logout:hover {
    color: white;
    background: #dc3545;
}

.logout-form { margin: 0; }

.logout-form button {
    font: inherit;
    cursor: pointer;
}

.mobile-menu-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: white;
    color: var(--navy);
    font-size: 22px;
    cursor: pointer;
}

.public-mobile-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1001;
    padding: 12px 20px 18px;
    background: white;
    border-top: 1px solid var(--line);
    border-bottom: 1px solid var(--line);
    box-shadow: 0 10px 20px rgba(15, 23, 42, .08);
}

.public-mobile-menu.show { display: block; }

.public-mobile-menu a {
    display: block;
    padding: 12px 5px;
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    border-bottom: 1px solid #f1f3f6;
}

.public-mobile-menu a.active { color: var(--blue); }

.public-mobile-account {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding-top: 13px;
}

.public-mobile-account a {
    display: inline-flex;
    padding: 9px 13px;
    border: 0;
}

.public-mobile-account .logout-form button { margin-top: 0; }

/* NAVBAR PELANGGAN */
.customer-navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: white;
    border-bottom: 1px solid var(--line);
    box-shadow: 0 2px 10px rgba(15, 23, 42, .05);
}

.customer-navbar-inner {
    max-width: 1200px;
    min-height: 72px;
    margin: auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.customer-logo {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
    color: var(--navy);
}

.customer-logo-icon {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--blue);
    border-radius: 10px;
    overflow: hidden;
}

.customer-logo-icon img {
    width: 36px;
    height: 36px;
    object-fit: contain;
}

.customer-logo-text {
    font-size: 20px;
    font-weight: 700;
}

.customer-nav-menu {
    display: flex;
    align-items: center;
    gap: 23px;
    margin-left: auto;
}

.customer-nav-menu a {
    position: relative;
    padding: 26px 0;
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.customer-nav-menu a:hover { color: var(--blue); }

.customer-nav-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

.cart-button {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 9px;
    background: #f1f6fc;
    color: var(--blue);
    font-size: 19px;
}

.cart-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 20px;
    background: #dc3545;
    color: white;
    font-size: 10px;
    font-weight: 700;
}

.profile-button,
.customer-logout {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 9px 12px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
}

.profile-button {
    color: #374151;
    background: #f8fafc;
    border: 1px solid var(--line);
}

.customer-logout {
    color: #6b7280;
    background: white;
    border: 1px solid #dbe3ec;
}

.customer-logout:hover {
    color: #dc3545;
    border-color: #f1b5bc;
}

.customer-mobile-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: white;
    color: var(--navy);
    font-size: 22px;
    cursor: pointer;
}

.customer-mobile-menu {
    display: none;
    padding: 10px 20px 16px;
    background: white;
    border-top: 1px solid var(--line);
}

.customer-mobile-menu.show { display: block; }

.customer-mobile-menu a {
    display: block;
    padding: 12px 5px;
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    border-bottom: 1px solid #f1f3f6;
}

.customer-mobile-menu .logout-form {
    padding-top: 12px;
}

.customer-mobile-menu .logout-form button {
    width: 100%;
    justify-content: flex-start;
}

/* HERO */
.hero {
    max-width: 1200px;
    margin: 30px auto 0;
    padding: 35px 38px;
    position: relative;
    overflow: hidden;
    border: 1px solid #dceafa;
    border-radius: 13px;
    background: linear-gradient(115deg, #eaf4ff, #f5f9ff);
}

.hero::after {
    content: "⭐";
    position: absolute;
    right: 65px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 75px;
    opacity: .15;
}

.hero-content {
    position: relative;
    z-index: 1;
    max-width: 680px;
}

.hero-label {
    display: inline-block;
    margin-bottom: 10px;
    color: var(--blue);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .7px;
}

.hero h1 {
    margin: 0 0 9px;
    color: var(--navy);
    font-size: 28px;
    line-height: 1.3;
}

.hero p {
    max-width: 590px;
    margin: 0;
    color: #64748b;
    font-size: 13px;
    line-height: 1.8;
}

/* MAIN */
.main {
    max-width: 1200px;
    margin: auto;
    padding: 30px 24px 55px;
}

.stats-card {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 13px;
    margin-bottom: 30px;
}

.stat-item {
    padding: 17px;
    background: white;
    border: 1px solid var(--line);
    border-radius: 10px;
    text-align: center;
}

.stat-label {
    margin-bottom: 6px;
    color: var(--muted);
    font-size: 11px;
}

.stat-value {
    color: var(--navy);
    font-size: 24px;
    font-weight: 800;
}

.stat-stars {
    margin-top: 3px;
    color: #f5a623;
    font-size: 15px;
    letter-spacing: 1px;
}

.section-heading { margin-bottom: 15px; }

.section-heading h2 {
    margin: 0 0 5px;
    color: var(--navy);
    font-size: 19px;
}

.section-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

.filter-area {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}

.filter-label {
    color: #4b5563;
    font-size: 12px;
    font-weight: 600;
}

.filter-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.filter-buttons a {
    padding: 7px 11px;
    border: 1px solid var(--line);
    border-radius: 6px;
    background: white;
    color: #4b5563;
    font-size: 11px;
    font-weight: 600;
    transition: .2s;
}

.filter-buttons a:hover,
.filter-buttons a.active {
    border-color: var(--blue);
    background: #eaf4ff;
    color: var(--blue);
}

.review-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}

.review-card {
    padding: 17px;
    background: white;
    border: 1px solid var(--line);
    border-radius: 10px;
    transition: .2s;
}

.review-card:hover {
    border-color: #cbdff3;
    box-shadow: 0 8px 20px rgba(15, 61, 100, .05);
}

.review-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}

.avatar {
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #eaf4ff;
    color: var(--blue);
    font-size: 14px;
    font-weight: 700;
}

.customer-info {
    flex: 1;
    min-width: 0;
}

.customer-name {
    color: var(--navy);
    font-size: 12px;
    font-weight: 700;
}

.review-date {
    margin-top: 3px;
    color: #9ca3af;
    font-size: 10px;
}

.review-rating {
    margin-bottom: 7px;
    color: #f5a623;
    font-size: 14px;
    letter-spacing: 1px;
}

.review-comment {
    margin: 0;
    color: #4b5563;
    font-size: 12px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.empty-state {
    padding: 42px 20px;
    background: white;
    border: 1px solid var(--line);
    border-radius: 10px;
    text-align: center;
}

.empty-icon {
    margin-bottom: 10px;
    font-size: 35px;
}

.empty-state h3 {
    margin: 0 0 7px;
    color: var(--navy);
    font-size: 16px;
}

.empty-state p {
    margin: 0;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

.cta {
    margin-top: 27px;
    padding: 19px 21px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    background: #eaf4ff;
    border: 1px solid #dceafa;
    border-radius: 10px;
}

.cta h3 {
    margin: 0 0 5px;
    color: var(--navy);
    font-size: 15px;
}

.cta p {
    margin: 0;
    color: #64748b;
    font-size: 11px;
    line-height: 1.7;
}

.cta a {
    flex-shrink: 0;
    padding: 9px 13px;
    border-radius: 7px;
    background: var(--blue);
    color: white;
    font-size: 11px;
    font-weight: 700;
}

.cta a:hover { background: #1767b8; }

/* FOOTER */
footer {
    margin-top: 45px;
    padding: 35px 7% 18px;
    background: #102d4f;
    color: white;
}

.footer-content {
    max-width: 1200px;
    margin: 0 auto 23px;
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 40px;
}

.footer-content h3 {
    margin: 0 0 11px;
    color: white;
    font-size: 14px;
}

.footer-content p {
    margin: 0 0 8px;
    color: #cbd5e1;
    font-size: 12px;
    line-height: 1.8;
}

.footer-links,
.footer-contact {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.footer-links a,
.footer-contact a {
    color: #cbd5e1;
    font-size: 12px;
    line-height: 1.7;
}

.footer-links a:hover,
.footer-contact a:hover { color: white; }

.footer-bottom {
    max-width: 1200px;
    margin: auto;
    padding-top: 15px;
    border-top: 1px solid #36506c;
    color: #cbd5e1;
    text-align: center;
    font-size: 11px;
}

.database-warning {
    margin-bottom: 18px;
    padding: 13px 15px;
    border: 1px solid #f3c6cb;
    border-radius: 8px;
    background: #fff1f2;
    color: #a61b29;
    font-size: 12px;
    line-height: 1.7;
}

/* RESPONSIVE */
@media(max-width: 1050px) {
    .navbar-inner { gap: 15px; }
    .nav-links { gap: 15px; }
    .nav-links a { font-size: 12px; }
    .customer-nav-menu { gap: 15px; }
    .customer-nav-menu a { font-size: 12px; }
    .profile-button { display: none; }
}

@media(max-width: 950px) {
    .navbar-inner { height: 66px; }
    .nav-links,
    .nav-account { display: none; }
    .mobile-menu-toggle { display: block; }

    .customer-nav-menu { display: none; }
    .customer-mobile-toggle { display: block; }
    .customer-navbar-inner { min-height: 66px; }
    .customer-logout { display: none; }

    .review-list { grid-template-columns: 1fr; }
    .hero { margin: 22px 20px 0; }
}

@media(max-width: 650px) {
    .navbar { padding: 0 15px; }
    .navbar-inner { height: 62px; }

    .brand-name,
    .customer-logo-text { font-size: 17px; }

    .brand-logo {
        width: 37px;
        height: 37px;
    }

    .customer-navbar-inner {
        min-height: 62px;
        padding: 0 15px;
    }

    .customer-logo-icon {
        width: 38px;
        height: 38px;
    }

    .customer-logo-icon img {
        width: 32px;
        height: 32px;
    }

    .hero {
        margin: 18px 14px 0;
        padding: 25px 20px;
    }

    .hero::after {
        right: 15px;
        font-size: 48px;
    }

    .hero-label { font-size: 10px; }

    .hero h1 {
        max-width: 85%;
        font-size: 22px;
    }

    .hero p { font-size: 12px; }

    .main { padding: 22px 14px 35px; }

    .stats-card {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
        margin-bottom: 24px;
    }

    .stat-item:first-child { grid-column: 1 / -1; }

    .stat-item { padding: 13px 9px; }
    .stat-value { font-size: 21px; }
    .stat-stars { font-size: 13px; }

    .filter-area {
        align-items: flex-start;
        flex-direction: column;
        gap: 9px;
    }

    .filter-buttons { gap: 5px; }

    .filter-buttons a { padding: 6px 9px; }

    .review-card { padding: 14px; }

    .cta {
        align-items: flex-start;
        flex-direction: column;
        padding: 16px;
    }

    footer {
        margin-top: 30px;
        padding: 28px 20px 16px;
    }

    .footer-content {
        grid-template-columns: 1fr;
        gap: 20px;
    }
}
</style>
</head>

<body>

<?php if ($isPelanggan): ?>

<!-- NAVBAR PELANGGAN -->
<header class="customer-navbar">
    <div class="customer-navbar-inner">

        <a href="pelanggan/dashboard.php" class="customer-logo">
            <div class="customer-logo-icon">
                <img src="<?= e($logo_toko); ?>" alt="Logo <?= e($nama_toko); ?>">
            </div>
            <span class="customer-logo-text"><?= e($nama_toko); ?></span>
        </a>

        <button
            type="button"
            class="customer-mobile-toggle"
            id="customerMenuToggle"
            aria-label="Buka menu"
            aria-expanded="false"
        >☰</button>

        <nav class="customer-nav-menu">
            <a href="pelanggan/dashboard.php">Beranda</a>
            <a href="pelanggan/produk.php">Produk</a>
            <a href="pelanggan/wishlist.php">Wishlist</a>
            <a href="pelanggan/pesanan.php">Pesanan</a>
            <a href="pelanggan/voucher.php">Voucher</a>
        </nav>

        <div class="customer-nav-right">
            <a href="pelanggan/keranjang.php" class="cart-button" title="Keranjang">
                🛒
                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge">
                        <?= $total_keranjang > 99 ? '99+' : $total_keranjang; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="pelanggan/profil.php" class="profile-button">
                👤 <?= e($namaUser); ?>
            </a>

            <form action="auth/logout.php" method="POST" class="logout-form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken); ?>">
                <button type="submit" class="customer-logout">Logout</button>
            </form>
        </div>
    </div>

    <div class="customer-mobile-menu" id="customerMobileMenu">
        <a href="pelanggan/dashboard.php">Beranda</a>
        <a href="pelanggan/produk.php">Produk</a>
        <a href="pelanggan/wishlist.php">Wishlist</a>
        <a href="pelanggan/pesanan.php">Pesanan</a>
        <a href="pelanggan/voucher.php">Voucher</a>
        <a href="pelanggan/profil.php">Profil Saya</a>

        <form action="auth/logout.php" method="POST" class="logout-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken); ?>">
            <button type="submit" class="btn-logout">Logout</button>
        </form>
    </div>
</header>

<?php else: ?>

<!-- NAVBAR PUBLIK -->
<header class="navbar">
    <div class="navbar-inner">

        <a href="index.php" class="brand">
            <img
                src="<?= e($logo_toko); ?>"
                alt="Logo <?= e($nama_toko); ?>"
                class="brand-logo"
            >
            <span class="brand-name"><?= e($nama_toko); ?></span>
        </a>

        <nav class="nav-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php">Blog / Berita</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php" class="active">Ulasan</a>
        </nav>

        <div class="nav-account">
            <?php if (!$isLogin): ?>
                <a href="auth/login.php" class="btn-login">Login</a>
                <a href="auth/register.php" class="btn-register">Daftar</a>
            <?php else: ?>
                <span class="user-name" title="<?= e($namaUser); ?>">
                    Halo, <?= e($namaUser); ?>
                </span>

                <a href="<?= e(dashboard_url($roleUser)); ?>" class="btn-dashboard">
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST" class="logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken); ?>">
                    <button type="submit" class="btn-logout">Logout</button>
                </form>
            <?php endif; ?>
        </div>

        <button
            type="button"
            class="mobile-menu-toggle"
            id="publicMenuToggle"
            aria-label="Buka menu"
            aria-expanded="false"
        >☰</button>
    </div>

    <div class="public-mobile-menu" id="publicMobileMenu">
        <a href="index.php">Beranda</a>
        <a href="index.php#keunggulan">Keunggulan</a>
        <a href="index.php#produk">Produk</a>
        <a href="blog.php">Blog / Berita</a>
        <a href="tentang_kami.php">Tentang Kami</a>
        <a href="testimoni.php" class="active">Ulasan</a>

        <div class="public-mobile-account">
            <?php if (!$isLogin): ?>
                <a href="auth/login.php" class="btn-login">Login</a>
                <a href="auth/register.php" class="btn-register">Daftar</a>
            <?php else: ?>
                <a href="<?= e(dashboard_url($roleUser)); ?>" class="btn-dashboard">
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST" class="logout-form">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken); ?>">
                    <button type="submit" class="btn-logout">Logout</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php endif; ?>

<!-- HERO -->
<section class="hero">
    <div class="hero-content">
        <span class="hero-label">CERITA PELANGGAN</span>

        <h1>Apa Kata Pelanggan <?= e($nama_toko); ?>?</h1>

        <p>
            <?= e($deskripsi_toko); ?>
            Simak pengalaman dan ulasan pelanggan yang telah berbelanja bersama kami.
        </p>
    </div>
</section>

<!-- MAIN -->
<main class="main">

    <?php if ($databaseError): ?>
        <div class="database-warning">
            Mohon maaf, data ulasan sedang tidak dapat ditampilkan.
            Silakan coba kembali beberapa saat lagi.
        </div>
    <?php endif; ?>

    <section class="stats-card">

        <div class="stat-item">
            <div class="stat-label">Total Ulasan</div>
            <div class="stat-value">
                <?= number_format($total_ulasan, 0, ',', '.'); ?>
            </div>
            <div class="stat-stars">★★★★★</div>
        </div>

        <div class="stat-item">
            <div class="stat-label">Rata-rata Rating</div>
            <div class="stat-value">
                <?= number_format($rata_rata, 1, ',', '.'); ?>/5
            </div>
            <div class="stat-stars">★★★★★</div>
        </div>

        <div class="stat-item">
            <div class="stat-label">Ulasan Bintang 5</div>
            <div class="stat-value">
                <?= number_format((int)$statistik['bintang_5'], 0, ',', '.'); ?>
            </div>
            <div class="stat-stars">★★★★★</div>
        </div>

    </section>

    <section>

        <div class="section-heading">
            <h2>Ulasan Pelanggan</h2>
            <p>
                Penilaian dan pengalaman pelanggan saat berbelanja di <?= e($nama_toko); ?>.
            </p>
        </div>

        <div class="filter-area">
            <span class="filter-label">Filter berdasarkan rating</span>

            <div class="filter-buttons">
                <a
                    href="testimoni.php"
                    class="<?= $filter_rating === 0 ? 'active' : ''; ?>"
                >Semua</a>

                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <a
                        href="testimoni.php?rating=<?= $i; ?>"
                        class="<?= $filter_rating === $i ? 'active' : ''; ?>"
                    >
                        <?= $i; ?> ★
                    </a>
                <?php endfor; ?>
            </div>
        </div>

        <?php if (!empty($testimoni)): ?>

            <div class="review-list">

                <?php foreach ($testimoni as $item):

                    $nama_pelanggan = trim((string)($item['nama_pelanggan'] ?? ''));

                    $inisial = function_exists('mb_substr')
                        ? mb_strtoupper(mb_substr($nama_pelanggan !== '' ? $nama_pelanggan : 'P', 0, 1, 'UTF-8'), 'UTF-8')
                        : strtoupper(substr($nama_pelanggan !== '' ? $nama_pelanggan : 'P', 0, 1));

                    $rating = max(1, min(5, (int)$item['rating']));

                ?>

                    <article class="review-card">

                        <div class="review-header">
                            <div class="avatar">
                                <?= e($inisial); ?>
                            </div>

                            <div class="customer-info">
                                <div class="customer-name">
                                    <?= e($nama_pelanggan); ?>
                                </div>

                                <div class="review-date">
                                    <?= e(tanggalIndonesia($item['tanggal_dibuat'])); ?>
                                </div>
                            </div>
                        </div>

                        <div class="review-rating">
                            <?= str_repeat('★', $rating); ?><span style="color:#d1d5db"><?= str_repeat('★', 5 - $rating); ?></span>
                        </div>

                        <p class="review-comment">
                            <?= nl2br(e($item['komentar'])); ?>
                        </p>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">
                <div class="empty-icon">💬</div>

                <h3>
                    <?= $databaseError ? 'Ulasan Belum Dapat Ditampilkan' : 'Belum Ada Ulasan'; ?>
                </h3>

                <p>
                    <?php if ($databaseError): ?>
                        Terjadi kendala saat mengambil data ulasan. Silakan coba kembali nanti.
                    <?php elseif ($filter_rating > 0): ?>
                        Belum ada pelanggan yang memberikan rating <?= (int)$filter_rating; ?> bintang.
                    <?php else: ?>
                        Belum ada ulasan pelanggan yang masuk.
                        Jadilah salah satu pelanggan pertama yang memberikan ulasan untuk <?= e($nama_toko); ?>.
                    <?php endif; ?>
                </p>
            </div>

        <?php endif; ?>

    </section>

    <section class="cta">
        <div>
            <h3>Sudah berbelanja di <?= e($nama_toko); ?>?</h3>
            <p>
                Bagikan pengalaman belanja kamu selama berbelanja bersama kami.
            </p>
        </div>

        <?php if ($isPelanggan): ?>
            <a href="pelanggan/pesanan.php">Beri Ulasan →</a>
        <?php else: ?>
            <a href="auth/login.php">Login →</a>
        <?php endif; ?>
    </section>

</main>

<!-- FOOTER -->
<footer>
    <div class="footer-content">

        <div class="footer-about">
            <h3><?= e($nama_toko); ?></h3>

            <p>
                <?= e($deskripsi_toko); ?>
            </p>

            <?php if ($tagline_toko !== ''): ?>
                <p><?= e($tagline_toko); ?></p>
            <?php endif; ?>
        </div>

        <div>
            <h3>Tautan</h3>

            <div class="footer-links">
                <a href="index.php">Beranda</a>
                <a href="index.php#produk">Produk</a>
                <a href="blog.php">Blog / Berita</a>
                <a href="tentang_kami.php">Tentang Kami</a>
                <a href="testimoni.php">Ulasan</a>
                <a href="syarat_ketentuan.php">Syarat dan Ketentuan</a>
                <a href="kebijakan_privasi.php">Kebijakan Privasi</a>
                <a href="faq.php">FAQ</a>
            </div>
        </div>

        <div>
            <h3>Kontak</h3>

            <div class="footer-contact">

                <?php if ($alamat_toko !== ''): ?>
                    <p>📍 <?= e($alamat_toko); ?></p>
                <?php endif; ?>

                <?php if ($telepon_toko !== ''): ?>
                    <p>☎ <?= e($telepon_toko); ?></p>
                <?php endif; ?>

                <?php if ($email_toko !== ''): ?>
                    <a href="mailto:<?= e($email_toko); ?>">
                        ✉ <?= e($email_toko); ?>
                    </a>
                <?php endif; ?>

                <?php if ($nomorWhatsApp !== ''): ?>
                    <a
                        href="https://wa.me/<?= e($nomorWhatsApp); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        💬 Hubungi melalui WhatsApp
                    </a>
                <?php endif; ?>

                <?php if (
                    $alamat_toko === '' &&
                    $telepon_toko === '' &&
                    $email_toko === '' &&
                    $nomorWhatsApp === ''
                ): ?>
                    <p>Informasi kontak belum diatur.</p>
                <?php endif; ?>

            </div>
        </div>

    </div>

    <div class="footer-bottom">
        © <?= date('Y'); ?> <?= e($nama_toko); ?>. Semua hak dilindungi.
    </div>
</footer>

<script>
// ========================================
// HAMBURGER NAVBAR
// ========================================
const publicToggle = document.getElementById('publicMenuToggle');
const publicMenu = document.getElementById('publicMobileMenu');

const customerToggle = document.getElementById('customerMenuToggle');
const customerMenu = document.getElementById('customerMobileMenu');

function closeAllMenus() {
    if (publicMenu) {
        publicMenu.classList.remove('show');
    }

    if (customerMenu) {
        customerMenu.classList.remove('show');
    }

    if (publicToggle) {
        publicToggle.innerHTML = '☰';
        publicToggle.setAttribute('aria-expanded', 'false');
    }

    if (customerToggle) {
        customerToggle.innerHTML = '☰';
        customerToggle.setAttribute('aria-expanded', 'false');
    }

    document.body.classList.remove('menu-open');
}

if (publicToggle && publicMenu) {
    publicToggle.addEventListener('click', function () {
        const isOpen = publicMenu.classList.toggle('show');

        publicToggle.innerHTML = isOpen ? '✕' : '☰';
        publicToggle.setAttribute('aria-expanded', String(isOpen));

        document.body.classList.toggle('menu-open', isOpen);
    });

    publicMenu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', closeAllMenus);
    });
}

if (customerToggle && customerMenu) {
    customerToggle.addEventListener('click', function () {
        const isOpen = customerMenu.classList.toggle('show');

        customerToggle.innerHTML = isOpen ? '✕' : '☰';
        customerToggle.setAttribute('aria-expanded', String(isOpen));

        document.body.classList.toggle('menu-open', isOpen);
    });

    customerMenu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', closeAllMenus);
    });
}

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeAllMenus();
    }
});

window.addEventListener('resize', function () {
    if (window.innerWidth > 950) {
        closeAllMenus();
    }
});
</script>

</body>
</html>
