
<?php
require_once __DIR__ . "/config/security.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/pengaturan_toko.php";

// ========================================
// SESSION & PENGGUNA
// ========================================

$namaUser = $_SESSION['nama'] ?? '';
$roleUser = $_SESSION['role'] ?? '';
$isLogin = isset($_SESSION['id_user']);
$isPelanggan = $isLogin && $roleUser === 'pelanggan';

function e_tentang($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dashboard_url_tentang($role): string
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

function asset_tentang($path, $fallback): string
{
    $path = trim((string)$path);

    if ($path === '') {
        return $fallback;
    }

    // Izinkan URL HTTPS/HTTP dari pengaturan toko.
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    // Tolak skema berbahaya dan protokol selain HTTP(S).
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $path)) {
        return $fallback;
    }

    return $path;
}

// ========================================
// PENGATURAN TOKO
// ========================================

$pengaturan = ambilPengaturanToko($conn);

$namaToko = trim((string)($pengaturan['nama_toko'] ?? ''));
$namaToko = $namaToko !== '' ? $namaToko : 'Toko Malaya';

$taglineToko = trim((string)($pengaturan['tagline'] ?? ''));
$deskripsiToko = trim((string)($pengaturan['deskripsi'] ?? ''));

$logoToko = asset_tentang(
    $pengaturan['logo'] ?? '',
    'assets/SembakoKu (3).png'
);

$faviconToko = asset_tentang(
    $pengaturan['favicon'] ?? '',
    $logoToko
);

$emailToko = trim((string)($pengaturan['email'] ?? ''));
$teleponToko = trim((string)($pengaturan['telepon'] ?? ''));
$whatsappToko = trim((string)($pengaturan['whatsapp'] ?? ''));
$alamatToko = trim((string)($pengaturan['alamat'] ?? ''));

$tokenCSRF = csrf_token();
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Tentang Kami - <?= e_tentang($namaToko); ?></title>
<link rel="icon" href="<?= e_tentang($faviconToko); ?>">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --blue: #1677d2;
    --navy: #193b62;
    --text: #243449;
    --muted: #718096;
    --line: #e8edf3;
    --bg: #f7f9fc;
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 85px;
}

body {
    margin: 0;
    background: var(--bg);
    color: var(--text);
    font-family: Inter, Arial, sans-serif;
    font-size: 14px;
}

body.menu-open {
    overflow: hidden;
}

a {
    color: inherit;
    text-decoration: none;
}

button {
    font: inherit;
}

/* ========================================
   NAVBAR PUBLIK
======================================== */

.navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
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
    color: #153b63;
    flex-shrink: 0;
    font-size: 20px;
    font-weight: 700;
    white-space: nowrap;
}

.brand img {
    width: 42px;
    height: 42px;
    object-fit: contain;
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
    white-space: nowrap;
    transition: .2s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--blue);
}

.nav-links a.active {
    font-weight: 700;
}

.nav-account {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
    white-space: nowrap;
}

.nav-greeting {
    color: #374151;
    font-size: 12px;
    font-weight: 600;
    margin-right: 4px;
    max-width: 120px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.nav-account a,
.mobile-account a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 14px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    transition: .2s;
}

.login-link {
    border: 1px solid var(--blue);
    color: var(--blue);
    background: #fff;
}

.login-link:hover {
    background: var(--blue);
    color: #fff;
}

.register-link,
.dashboard-link {
    background: var(--blue);
    color: #fff;
}

.register-link:hover,
.dashboard-link:hover {
    background: #125fa8;
}

.logout-link {
    border: 1px solid #dc3545;
    background: #fff;
    color: #dc3545;
}

.logout-link:hover {
    background: #dc3545;
    color: #fff;
}

.logout-form {
    display: inline-flex;
    margin: 0;
}

.logout-form button {
    cursor: pointer;
}

.mobile-menu-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    color: #193b62;
    font-size: 19px;
    cursor: pointer;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.public-mobile-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    padding: 12px 18px 18px;
    background: #fff;
    border-top: 1px solid #edf0f4;
    border-bottom: 1px solid #e5e7eb;
    box-shadow: 0 12px 20px rgba(15,23,42,.08);
}

.public-mobile-menu.show {
    display: block;
}

.public-mobile-menu .mobile-links {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.public-mobile-menu .mobile-links a {
    padding: 12px 13px;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
}

.public-mobile-menu .mobile-links a:hover,
.public-mobile-menu .mobile-links a.active {
    background: #edf5ff;
    color: var(--blue);
}

.public-mobile-menu .mobile-account {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    border-top: 1px solid #edf0f4;
    padding-top: 13px;
    margin-top: 10px;
}

.public-mobile-menu .mobile-account a,
.public-mobile-menu .mobile-account button {
    flex: 1;
    min-width: 90px;
    padding: 11px 12px;
    text-align: center;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

/* ========================================
   NAVBAR PELANGGAN
======================================== */

.customer-navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    box-shadow: 0 2px 10px rgba(15,23,42,.05);
}

.customer-navbar-inner {
    position: relative;
    max-width: 1200px;
    min-height: 72px;
    margin: 0 auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    gap: 22px;
}

.customer-logo {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #153b63;
    flex-shrink: 0;
}

.customer-logo-icon {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #1677d2;
    border-radius: 11px;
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
    gap: 22px;
    margin-left: auto;
}

.customer-nav-menu a {
    position: relative;
    padding: 26px 0;
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    transition: color .2s;
}

.customer-nav-menu a:hover,
.customer-nav-menu a.active {
    color: var(--blue);
}

.customer-nav-right {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-shrink: 0;
}

.customer-cart-button {
    position: relative;
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: #f1f6fc;
    color: var(--blue);
    font-size: 20px;
}

.customer-cart-button:hover {
    background: #e3effb;
}

.customer-profile-button,
.customer-logout-button {
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
}

.customer-profile-button {
    gap: 8px;
    padding: 9px 12px;
    background: #f8fafc;
    border: 1px solid #e5e7eb;
    color: #374151;
}

.customer-profile-button:hover {
    border-color: var(--blue);
    color: var(--blue);
}

.customer-logout-button {
    padding: 10px 13px;
    background: #fff;
    border: 1px solid #dbe3ec;
    color: #6b7280;
    cursor: pointer;
}

.customer-logout-button:hover {
    background: #f8fafc;
    color: #dc3545;
    border-color: #f1b5bc;
}

.customer-mobile-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    color: #193b62;
    font-size: 19px;
    cursor: pointer;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.customer-mobile-menu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #fff;
    padding: 10px 18px 17px;
    border-top: 1px solid #edf0f4;
    box-shadow: 0 12px 20px rgba(15,23,42,.08);
}

.customer-mobile-menu.show {
    display: block;
}

.customer-mobile-menu .mobile-links {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.customer-mobile-menu .mobile-links a {
    padding: 12px 13px;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
}

.customer-mobile-menu .mobile-links a:hover,
.customer-mobile-menu .mobile-links a.active {
    background: #edf5ff;
    color: var(--blue);
}

.customer-mobile-menu .mobile-account {
    display: flex;
    align-items: center;
    gap: 8px;
    border-top: 1px solid #edf0f4;
    padding-top: 12px;
    margin-top: 10px;
}

.customer-mobile-menu .mobile-account a,
.customer-mobile-menu .mobile-account button {
    flex: 1;
    padding: 11px 10px;
    text-align: center;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

.customer-mobile-menu .mobile-profile {
    background: #f1f6fc;
    color: var(--blue);
}

.customer-mobile-menu .mobile-logout {
    background: #fff5f5;
    color: #dc3545;
    border: 0;
    cursor: pointer;
}

/* ========================================
   KONTEN TENTANG KAMI
======================================== */

.container {
    max-width: 1180px;
    margin: auto;
    padding: 38px 24px 65px;
}

.hero {
    background: linear-gradient(120deg,#eaf4ff,#f5f9ff);
    border: 1px solid #deebfa;
    border-radius: 18px;
    padding: 34px 38px;
    margin-bottom: 27px;
    position: relative;
    overflow: hidden;
}

.hero:after {
    content: '🏪';
    position: absolute;
    right: 48px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 76px;
    opacity: .12;
}

.eyebrow {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.hero h1 {
    font-size: 29px;
    line-height: 1.25;
    color: var(--navy);
    margin: 10px 0 8px;
}

.hero p {
    max-width: 580px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.8;
    margin: 0;
}

/* CERITA KAMI */

.intro-section {
    display: grid;
    grid-template-columns: 1.05fr .95fr;
    gap: 25px;
    align-items: center;
    margin-bottom: 25px;
}

.content-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 25px;
}

.section-label {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.content-card h2,
.section-heading h2 {
    font-size: 21px;
    line-height: 1.4;
    color: var(--navy);
    margin: 9px 0 13px;
}

.content-card p {
    color: #718096;
    font-size: 12px;
    line-height: 1.9;
    margin: 0 0 12px;
}

.content-card p:last-child {
    margin-bottom: 0;
}

.intro-image-wrap {
    height: 100%;
    min-height: 300px;
    border-radius: 14px;
    overflow: hidden;
    background: #edf2f7;
    border: 1px solid var(--line);
}

.intro-image {
    width: 100%;
    height: 100%;
    min-height: 300px;
    object-fit: cover;
    display: block;
}

/* NILAI KAMI */

.values-section {
    margin-bottom: 25px;
}

.section-heading {
    margin-bottom: 17px;
}

.section-heading h2 {
    margin-bottom: 6px;
}

.section-heading p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
    margin: 0;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 19px;
}

.info-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 21px;
    transition: transform .2s,box-shadow .2s;
}

.info-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(31,61,93,.07);
}

.card-icon {
    width: 43px;
    height: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: #edf5ff;
    color: var(--blue);
    font-size: 20px;
}

.info-card h3 {
    color: #263b55;
    font-size: 14px;
    margin: 13px 0 7px;
}

.info-card p {
    color: #718096;
    font-size: 11px;
    line-height: 1.8;
    margin: 0;
}

/* AJAKAN */

.closing-box {
    background: linear-gradient(120deg,#eaf4ff,#f5f9ff);
    border: 1px solid #deebfa;
    border-radius: 14px;
    padding: 25px 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.closing-box h2 {
    color: var(--navy);
    font-size: 19px;
    margin: 0 0 6px;
}

.closing-box p {
    color: #64748b;
    font-size: 12px;
    line-height: 1.8;
    margin: 0;
}

.closing-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 16px;
    border-radius: 8px;
    background: var(--blue);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s;
}

.closing-button:hover {
    background: #125fa8;
}

/* ========================================
   FOOTER
======================================== */

footer {
    background: #102d4f;
    color: white;
    padding: 45px 7% 20px;
    margin-top: 40px;
}

.footer-content {
    max-width: 1200px;
    margin: auto;
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 50px;
    margin-bottom: 30px;
}

.footer-content h3 {
    font-size: 16px;
    margin: 0 0 15px;
    color: white;
}

.footer-content p {
    color: #cbd5e1;
    font-size: 13px;
    line-height: 1.8;
    margin: 0 0 10px;
}

.footer-links,
.footer-contact {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.footer-links a,
.footer-contact a {
    color: #cbd5e1;
    font-size: 13px;
}

.footer-links a:hover,
.footer-contact a:hover {
    color: white;
}

.footer-bottom {
    max-width: 1200px;
    margin: auto;
    border-top: 1px solid #36506c;
    padding-top: 20px;
    text-align: center;
    color: #cbd5e1;
    font-size: 12px;
}

/* ========================================
   RESPONSIVE
======================================== */

@media (max-width: 1100px) {
    .nav-links {
        gap: 15px;
    }

    .customer-navbar-inner {
        gap: 15px;
    }

    .customer-nav-menu {
        gap: 15px;
    }

    .customer-profile-button {
        display: none;
    }
}

@media (max-width: 1050px) {
    .customer-profile-button {
        display: none;
    }
}

@media (max-width: 900px) {
    .navbar {
        padding: 0 20px;
    }

    .navbar-inner {
        height: 66px;
    }

    .nav-links,
    .nav-account {
        display: none;
    }

    .mobile-menu-toggle {
        display: flex;
    }

    .customer-navbar-inner {
        min-height: 66px;
        padding: 0 20px;
        gap: 12px;
    }

    .customer-mobile-toggle {
        display: flex;
        order: 1;
    }

    .customer-logo {
        order: 0;
    }

    .customer-nav-menu {
        display: none;
    }

    .customer-nav-right {
        margin-left: auto;
        order: 2;
    }

    .customer-profile-button {
        display: none;
    }

    .customer-cart-button {
        order: 0;
    }

    .customer-nav-right .customer-logout-form {
        order: 1;
    }
}

@media (max-width: 768px) {
    .intro-section {
        grid-template-columns: 1fr;
    }

    .intro-image-wrap {
        min-height: 250px;
    }

    .intro-image {
        min-height: 250px;
        max-height: 300px;
    }

    .cards {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    .footer-content {
        grid-template-columns: 1fr;
        gap: 25px;
    }
}

@media (max-width: 600px) {
    .navbar-inner {
        height: 62px;
    }

    .brand {
        font-size: 17px;
    }

    .brand img {
        width: 36px;
        height: 36px;
    }

    .customer-navbar-inner {
        min-height: 62px;
        padding: 0 15px;
        gap: 9px;
    }

    .customer-logo-text {
        font-size: 17px;
    }

    .customer-logo-icon {
        width: 38px;
        height: 38px;
    }

    .customer-logo-icon img {
        width: 32px;
        height: 32px;
    }

    .customer-cart-button,
    .customer-mobile-toggle {
        width: 38px;
        height: 38px;
    }

    .customer-logout-button {
        padding: 9px 10px;
        font-size: 11px;
    }

    .container {
        padding: 23px 15px 45px;
    }

    .hero {
        padding: 25px 22px;
    }

    .hero h1 {
        font-size: 23px;
        max-width: 80%;
    }

    .hero:after {
        right: 18px;
        font-size: 55px;
    }

    .content-card {
        padding: 19px;
    }

    .content-card h2,
    .section-heading h2 {
        font-size: 19px;
    }

    .cards {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 12px;
    }

    .info-card {
        padding: 15px;
    }

    .info-card h3 {
        font-size: 12px;
    }

    .info-card p {
        font-size: 10px;
    }

    .closing-box {
        align-items: flex-start;
        flex-direction: column;
        padding: 21px;
    }

    .closing-box h2 {
        font-size: 17px;
    }

    footer {
        padding: 35px 20px 18px;
        margin-top: 35px;
    }
}

@media (max-width: 380px) {
    .cards {
        grid-template-columns: 1fr;
    }

    .hero h1 {
        max-width: 100%;
    }

    .hero:after {
        opacity: .07;
    }

    .customer-logo-text {
        font-size: 15px;
    }

    .customer-nav-right {
        gap: 6px;
    }
}
</style>
</head>

<body>

<?php if ($isPelanggan): ?>

<!-- ========================================
     NAVBAR PELANGGAN
======================================== -->

<nav class="customer-navbar">
    <div class="customer-navbar-inner">

        <a href="pelanggan/dashboard.php" class="customer-logo">
            <div class="customer-logo-icon">
                <img src="<?= e_tentang($logoToko); ?>" alt="Logo <?= e_tentang($namaToko); ?>">
            </div>
            <div class="customer-logo-text"><?= e_tentang($namaToko); ?></div>
        </a>

        <button
            type="button"
            class="customer-mobile-toggle"
            id="customerMenuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="customerMobileMenu">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="customer-nav-menu">
            <a href="pelanggan/dashboard.php">Beranda</a>
            <a href="pelanggan/produk.php">Produk</a>
            <a href="pelanggan/wishlist.php">Wishlist</a>
            <a href="pelanggan/pesanan.php">Pesanan</a>
            <a href="pelanggan/voucher.php">Voucher</a>
        </div>

        <div class="customer-nav-right">

            <a href="pelanggan/keranjang.php"
               class="customer-cart-button"
               title="Keranjang"
               aria-label="Keranjang">
                <i class="fa-solid fa-cart-shopping"></i>
            </a>

            <a href="pelanggan/profil.php" class="customer-profile-button">
                <i class="fa-solid fa-user"></i>
                <?= e_tentang($namaUser); ?>
            </a>

            <form action="auth/logout.php" method="POST" class="logout-form customer-logout-form"
                  onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                <input type="hidden" name="csrf_token" value="<?= e_tentang($tokenCSRF); ?>">
                <button type="submit" class="customer-logout-button">Logout</button>
            </form>

        </div>
    </div>

    <div class="customer-mobile-menu" id="customerMobileMenu">
        <div class="mobile-links">
            <a href="pelanggan/dashboard.php">Beranda</a>
            <a href="pelanggan/produk.php">Produk</a>
            <a href="pelanggan/wishlist.php">Wishlist</a>
            <a href="pelanggan/pesanan.php">Pesanan</a>
            <a href="pelanggan/voucher.php">Voucher</a>
        </div>

        <div class="mobile-account">
            <a href="pelanggan/profil.php" class="mobile-profile">
                Profil Saya
            </a>

            <form action="auth/logout.php" method="POST" class="logout-form"
                  onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                <input type="hidden" name="csrf_token" value="<?= e_tentang($tokenCSRF); ?>">
                <button type="submit" class="mobile-logout">Logout</button>
            </form>
        </div>
    </div>
</nav>

<?php else: ?>

<!-- ========================================
     NAVBAR PUBLIK
======================================== -->

<nav class="navbar">
    <div class="navbar-inner">

        <a href="index.php" class="brand">
            <img src="<?= e_tentang($logoToko); ?>" alt="Logo <?= e_tentang($namaToko); ?>">
            <span><?= e_tentang($namaToko); ?></span>
        </a>

        <div class="nav-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php">Blog / Berita</a>
            <a href="tentang_kami.php" class="active">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="nav-account">
            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="login-link">Login</a>
                <a href="auth/register.php" class="register-link">Daftar</a>

            <?php else: ?>

                <span class="nav-greeting" title="<?= e_tentang($namaUser); ?>">
                    Halo, <?= e_tentang($namaUser); ?>
                </span>

                <a href="<?= e_tentang(dashboard_url_tentang($roleUser)); ?>"
                   class="dashboard-link">
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST" class="logout-form"
                      onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                    <input type="hidden" name="csrf_token" value="<?= e_tentang($tokenCSRF); ?>">
                    <button type="submit" class="logout-link">Logout</button>
                </form>

            <?php endif; ?>
        </div>

        <button
            type="button"
            class="mobile-menu-toggle"
            id="publicMenuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="publicMobileMenu">
            <i class="fa-solid fa-bars"></i>
        </button>

    </div>

    <div class="public-mobile-menu" id="publicMobileMenu">

        <div class="mobile-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php">Blog / Berita</a>
            <a href="tentang_kami.php" class="active">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="mobile-account">
            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="login-link">Login</a>
                <a href="auth/register.php" class="register-link">Daftar</a>

            <?php else: ?>

                <a href="<?= e_tentang(dashboard_url_tentang($roleUser)); ?>"
                   class="dashboard-link">
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST" class="logout-form"
                      onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                    <input type="hidden" name="csrf_token" value="<?= e_tentang($tokenCSRF); ?>">
                    <button type="submit" class="logout-link">Logout</button>
                </form>

            <?php endif; ?>
        </div>

    </div>
</nav>

<?php endif; ?>


<!-- ========================================
     KONTEN TENTANG KAMI
======================================== -->

<main class="container">

    <section class="hero">
        <div class="eyebrow">Lebih Dekat dengan Kami</div>

        <h1>Mengenal <?= e_tentang($namaToko); ?></h1>

        <p>
            <?= $deskripsiToko !== ''
                ? e_tentang($deskripsiToko)
                : e_tentang($namaToko . ' hadir untuk membantu memenuhi kebutuhan sehari-hari melalui pengalaman belanja yang praktis, mudah, dan nyaman. Kenali lebih dekat cerita dan nilai yang kami utamakan.'); ?>
        </p>
    </section>

    <!-- CERITA KAMI -->

    <section class="intro-section">

        <div class="content-card">

            <span class="section-label">Cerita Kami</span>

            <h2>Belanja kebutuhan harian jadi lebih mudah</h2>

            <p>
                <?= e_tentang($namaToko); ?> merupakan toko yang menyediakan berbagai
                kebutuhan sehari-hari, mulai dari sembako, makanan,
                minuman, hingga perlengkapan rumah tangga.
            </p>

            <p>
                Melalui website ini, pelanggan dapat mengenal produk
                yang tersedia dan melakukan aktivitas belanja secara
                lebih praktis. Kami ingin menghadirkan pengalaman
                berbelanja yang sederhana sehingga pelanggan dapat
                menemukan kebutuhan mereka dengan lebih mudah.
            </p>

            <p>
                Kami terus berupaya mengembangkan layanan dan memberikan
                pengalaman belanja yang nyaman bagi setiap pelanggan.
            </p>

        </div>

        <div class="intro-image-wrap">
            <img src="assets/toko1.jpg"
                 alt="Suasana <?= e_tentang($namaToko); ?>"
                 class="intro-image"
                 loading="lazy">
        </div>

    </section>

    <!-- NILAI KAMI -->

    <section class="values-section">

        <div class="section-heading">
            <span class="section-label">Yang Kami Utamakan</span>

            <h2>Belanja nyaman bersama <?= e_tentang($namaToko); ?></h2>

            <p>
                Kami ingin memberikan pengalaman berbelanja yang
                berfokus pada kebutuhan pelanggan.
            </p>
        </div>

        <div class="cards">

            <article class="info-card">
                <div class="card-icon">🛒</div>

                <h3>Kebutuhan Beragam</h3>

                <p>
                    Menyediakan berbagai pilihan produk untuk membantu
                    memenuhi kebutuhan sehari-hari.
                </p>
            </article>

            <article class="info-card">
                <div class="card-icon">💻</div>

                <h3>Belanja Praktis</h3>

                <p>
                    Website membantu pelanggan melihat produk dan
                    berbelanja tanpa harus mencari satu per satu
                    secara langsung.
                </p>
            </article>

            <article class="info-card">
                <div class="card-icon">🤝</div>

                <h3>Berorientasi Pelanggan</h3>

                <p>
                    Berupaya memberikan pelayanan yang ramah, jelas,
                    dan memudahkan pelanggan.
                </p>
            </article>

        </div>

    </section>

    <!-- AJAKAN BELANJA -->

    <section class="closing-box">

        <div>
            <h2>Temukan kebutuhanmu di <?= e_tentang($namaToko); ?></h2>

            <p>
                Jelajahi pilihan produk dan mulai pengalaman belanja
                yang lebih praktis.
            </p>
        </div>

        <a href="index.php#produk" class="closing-button">
            Lihat Produk
            <i class="fa-solid fa-arrow-right"></i>
        </a>

    </section>

</main>


<!-- ========================================
     FOOTER
======================================== -->

<footer>

    <div class="footer-content">

        <div class="footer-about">
            <h3><?= e_tentang($namaToko); ?></h3>

            <p>
                <?= $deskripsiToko !== ''
                    ? e_tentang($deskripsiToko)
                    : e_tentang($namaToko . ' menyediakan berbagai kebutuhan sehari-hari untuk membantu memenuhi kebutuhan pelanggan dengan pengalaman belanja yang praktis, mudah, dan nyaman.'); ?>
            </p>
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

                <?php if ($alamatToko !== ''): ?>
                    <p>📍 <?= e_tentang($alamatToko); ?></p>
                <?php else: ?>
                    <p>📍 Alamat toko belum diatur</p>
                <?php endif; ?>

                <?php if ($teleponToko !== ''): ?>
                    <a href="tel:<?= e_tentang(preg_replace('/[^0-9+]/', '', $teleponToko)); ?>">
                        ☎ <?= e_tentang($teleponToko); ?>
                    </a>
                <?php endif; ?>

                <?php if ($whatsappToko !== ''): ?>
                    <?php
                    $nomorWA = preg_replace('/\D+/', '', $whatsappToko);
                    if (str_starts_with($nomorWA, '0')) {
                        $nomorWA = '62' . substr($nomorWA, 1);
                    }
                    ?>
                    <a href="https://wa.me/<?= e_tentang($nomorWA); ?>" target="_blank" rel="noopener noreferrer">
                        <i class="fa-brands fa-whatsapp"></i>
                        WhatsApp
                    </a>
                <?php endif; ?>

                <?php if ($emailToko !== '' && filter_var($emailToko, FILTER_VALIDATE_EMAIL)): ?>
                    <a href="mailto:<?= e_tentang($emailToko); ?>">
                        ✉ <?= e_tentang($emailToko); ?>
                    </a>
                <?php endif; ?>

                <p>🕒 07.00 - 19.00 WIB</p>

            </div>
        </div>

    </div>

    <div class="footer-bottom">
        © <?= date('Y'); ?> <?= e_tentang($namaToko); ?>. Semua hak dilindungi.
    </div>

</footer>


<script>
// ========================================
// MENU NAVIGASI RESPONSIF
// ========================================

function setupMobileMenu(toggleId, menuId) {
    const toggle = document.getElementById(toggleId);
    const menu = document.getElementById(menuId);

    if (!toggle || !menu) return;

    const icon = toggle.querySelector('i');

    function closeMenu() {
        menu.classList.remove('show');

        toggle.classList.remove('active');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Buka menu navigasi');

        if (icon) {
            icon.classList.remove('fa-xmark');
            icon.classList.add('fa-bars');
        }

        document.body.classList.remove('menu-open');
    }

    function openMenu() {
        menu.classList.add('show');

        toggle.classList.add('active');
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', 'Tutup menu navigasi');

        if (icon) {
            icon.classList.remove('fa-bars');
            icon.classList.add('fa-xmark');
        }

        document.body.classList.add('menu-open');
    }

    toggle.addEventListener('click', function(event) {
        event.stopPropagation();

        if (menu.classList.contains('show')) {
            closeMenu();
        } else {
            openMenu();
        }
    });

    menu.querySelectorAll('a').forEach(function(link) {
        link.addEventListener('click', closeMenu);
    });

    menu.querySelectorAll('form').forEach(function(form) {
        form.addEventListener('submit', closeMenu);
    });

    document.addEventListener('click', function(event) {
        if (
            menu.classList.contains('show') &&
            !menu.contains(event.target) &&
            !toggle.contains(event.target)
        ) {
            closeMenu();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeMenu();
        }
    });

    window.addEventListener('resize', function() {
        if (window.innerWidth > 900) {
            closeMenu();
        }
    });
}

setupMobileMenu('publicMenuToggle', 'publicMobileMenu');
setupMobileMenu('customerMenuToggle', 'customerMobileMenu');
</script>

</body>
</html>
