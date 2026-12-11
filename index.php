
<?php
require_once __DIR__ . "/config/security.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/pengaturan_toko.php";

/* =========================
   DATA LOGIN
========================= */
$is_login = isset($_SESSION['id_user']);

$id_user = $_SESSION['id_user'] ?? null;
$nama = $_SESSION['nama'] ?? '';
$email = $_SESSION['email'] ?? '';
$role = $_SESSION['role'] ?? '';

/* =========================
   PENGATURAN TOKO
========================= */
$pengaturanToko = ambilPengaturanToko($conn);

$nama_toko = trim($pengaturanToko['nama_toko'] ?? '');
$nama_toko = $nama_toko !== '' ? $nama_toko : 'Toko Malaya';

$tagline_toko = trim($pengaturanToko['tagline'] ?? '');
$deskripsi_toko = trim($pengaturanToko['deskripsi'] ?? '');

$email_toko = trim($pengaturanToko['email'] ?? '');
$telepon_toko = trim($pengaturanToko['telepon'] ?? '');
$whatsapp_toko = trim($pengaturanToko['whatsapp'] ?? '');
$alamat_toko = trim($pengaturanToko['alamat'] ?? '');

if ($tagline_toko === '') {
    $tagline_toko = 'Belanja Kebutuhan Harian dengan Mudah';
}

if ($deskripsi_toko === '') {
    $deskripsi_toko = 'Temukan berbagai kebutuhan sembako dan barang harian dengan mudah. Pilih produk yang kamu butuhkan dan nikmati pengalaman belanja yang praktis.';
}

if ($email_toko === '') {
    $email_toko = 'sembako@tokomalaya';
}

if ($telepon_toko === '') {
    $telepon_toko = '088590043576';
}

if ($alamat_toko === '') {
    $alamat_toko = 'Kampung Tengah, DKI Jakarta';
}

/* =========================
   HELPER
========================= */
function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function dashboard_url($role)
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

/* =========================
   HELPER URL ASSET
========================= */
function index_asset_url($path, $fallback)
{
    $path = trim((string)$path);

    if ($path === '') {
        return $fallback;
    }

    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    if (
        preg_match('~^[a-z][a-z0-9+.-]*:~i', $path) ||
        strpos($path, "\0") !== false
    ) {
        return $fallback;
    }

    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    if (preg_match('~(^|/)\.\.(/|$)~', $path)) {
        return $fallback;
    }

    return $path;
}

$logo_toko = index_asset_url(
    $pengaturanToko['logo'] ?? '',
    'assets/SembakoKu (3).png'
);

$favicon_toko = index_asset_url(
    $pengaturanToko['favicon'] ?? '',
    $logo_toko
);

/* =========================
   URL PRODUK
========================= */
if (!$is_login) {
    $produk_url = 'auth/login.php';
} elseif ($role === 'pelanggan') {
    $produk_url = 'pelanggan/produk.php';
} else {
    $produk_url = dashboard_url($role);
}

/* =========================
   PRODUK RANDOM
========================= */
$query_produk = "
    SELECT
        b.id_barang,
        b.kode_barang,
        b.nama_barang,
        b.harga_jual,
        b.stok,
        b.satuan,
        b.gambar,
        k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    WHERE b.stok > 0
    ORDER BY RAND()
    LIMIT 8
";

$result_produk = mysqli_query($conn, $query_produk);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?> - Belanja Kebutuhan Sehari-hari</title>

    <link
        rel="icon"
        href="<?= htmlspecialchars($favicon_toko, ENT_QUOTES, 'UTF-8'); ?>"
    >

    <meta
        name="description"
        content="<?= htmlspecialchars($deskripsi_toko, ENT_QUOTES, 'UTF-8'); ?>"
    >

    <style>

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 85px;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f6f8fb;
            color: #1f2937;
            overflow-x: hidden;
        }

        a {
            text-decoration: none;
        }

        img {
            max-width: 100%;
        }

        /* =========================
           NAVBAR
        ========================= */

        .navbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #ffffff;
            border-bottom: 1px solid #e5e7eb;
            padding: 0 6%;
        }

        .navbar-inner {
            position: relative;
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
        }

        .brand-logo {
            width: 42px;
            height: 42px;
            object-fit: contain;
        }

        .brand-name {
            font-size: 20px;
            font-weight: 700;
            white-space: nowrap;
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 28px;
        }

        .nav-menu a {
            color: #4b5563;
            font-size: 14px;
            font-weight: 500;
            transition: 0.2s;
            white-space: nowrap;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            color: #1677d2;
        }

        .nav-menu a.active {
            font-weight: 700;
        }

        .nav-right {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            flex-shrink: 0;
        }

        .nav-right form {
            margin: 0;
        }

        .user-name {
            color: #374151;
            font-size: 13px;
            font-weight: 600;
            margin-right: 4px;
            max-width: 130px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .btn-login,
        .btn-register,
        .btn-dashboard,
        .btn-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 15px;
            border-radius: 7px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            transition: 0.2s;
            cursor: pointer;
        }

        .btn-login {
            border: 1px solid #1677d2;
            color: #1677d2;
            background: #ffffff;
        }

        .btn-login:hover {
            background: #1677d2;
            color: #ffffff;
        }

        .btn-register,
        .btn-dashboard {
            background: #1677d2;
            color: #ffffff;
        }

        .btn-register:hover,
        .btn-dashboard:hover {
            background: #125fa8;
        }

        .btn-logout {
            border: 1px solid #dc3545;
            background: #ffffff;
            color: #dc3545;
        }

        .btn-logout:hover {
            background: #dc3545;
            color: #ffffff;
        }

        /* TOMBOL HAMBURGER */

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            padding: 0;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #ffffff;
            cursor: pointer;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 5px;
        }

        .menu-toggle span {
            display: block;
            width: 19px;
            height: 2px;
            border-radius: 3px;
            background: #153b63;
            transition: 0.25s ease;
        }

        .menu-toggle.active span:nth-child(1) {
            transform: translateY(7px) rotate(45deg);
        }

        .menu-toggle.active span:nth-child(2) {
            opacity: 0;
        }

        .menu-toggle.active span:nth-child(3) {
            transform: translateY(-7px) rotate(-45deg);
        }

        /* =========================
           HERO
        ========================= */

        .hero {
            min-height: 500px;
            background:
                linear-gradient(
                    90deg,
                    rgba(10, 38, 64, 0.92),
                    rgba(10, 38, 64, 0.68),
                    rgba(10, 38, 64, 0.20)
                ),
                url('assets/toko1.jpg') center/cover no-repeat;
            display: flex;
            align-items: center;
        }

        .hero-inner {
            width: 100%;
            max-width: 1200px;
            margin: auto;
            padding: 70px 30px;
        }

        .hero-content {
            max-width: 600px;
            color: #ffffff;
        }

        .hero-label {
            display: inline-block;
            margin-bottom: 16px;
            padding: 7px 13px;
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-size: 13px;
        }

        .hero h1 {
            margin: 0 0 18px;
            font-size: 46px;
            line-height: 1.15;
        }

        .hero h1 span {
            color: #6db5ff;
        }

        .hero p {
            margin: 0 0 28px;
            max-width: 530px;
            font-size: 17px;
            line-height: 1.7;
            color: #e5edf6;
        }

        .hero-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .btn-primary,
        .btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 13px 22px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 700;
            transition: 0.2s;
            text-align: center;
        }

        .btn-primary {
            background: #1677d2;
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #0f64b7;
        }

        .btn-secondary {
            background: #ffffff;
            color: #153b63;
        }

        .btn-secondary:hover {
            background: #edf4fb;
        }

        /* =========================
           SECTION
        ========================= */

        .section {
            max-width: 1200px;
            margin: auto;
            padding: 65px 30px;
        }

        .section-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 30px;
        }

        .section-title h2 {
            margin: 0 0 8px;
            color: #153b63;
            font-size: 28px;
            line-height: 1.3;
        }

        .section-title p {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
        }

        .section-link {
            color: #1677d2;
            font-size: 14px;
            font-weight: 700;
            white-space: nowrap;
        }

        .section-link:hover {
            text-decoration: underline;
        }

        /* =========================
           FEATURE
        ========================= */

        .features {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .feature-card {
            padding: 25px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
        }

        .feature-icon {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            border-radius: 9px;
            background: #eaf4ff;
            color: #1677d2;
            font-size: 21px;
        }

        .feature-card h3 {
            margin: 0 0 8px;
            color: #1f2937;
            font-size: 17px;
        }

        .feature-card p {
            margin: 0;
            color: #6b7280;
            font-size: 13px;
            line-height: 1.6;
        }

        /* =========================
           PRODUK
        ========================= */

        .product-section {
            background: #ffffff;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 20px;
        }

        .product-card {
            min-width: 0;
            display: block;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
            color: inherit;
            transition:
                transform 0.2s ease,
                box-shadow 0.2s ease,
                border-color 0.2s ease;
        }

        .product-card:hover {
            transform: translateY(-4px);
            border-color: #cbdff3;
            box-shadow: 0 10px 25px rgba(15, 61, 100, 0.10);
        }

        .product-image {
            width: 100%;
            height: 190px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 15px;
            background: #ffffff;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            transition: transform 0.25s ease;
        }

        .product-card:hover .product-image img {
            transform: scale(1.04);
        }

        .product-placeholder {
            color: #9ca3af;
            font-size: 13px;
            text-align: center;
        }

        .product-info {
            padding: 16px;
        }

        .product-category {
            display: inline-block;
            max-width: 100%;
            margin-bottom: 8px;
            padding: 4px 8px;
            border-radius: 4px;
            background: #edf5fd;
            color: #1677d2;
            font-size: 11px;
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .product-name {
            margin: 0 0 10px;
            color: #1f2937;
            font-size: 15px;
            font-weight: 700;
            line-height: 1.4;
            min-height: 42px;
            overflow-wrap: anywhere;
        }

        .product-price {
            margin-bottom: 6px;
            color: #1677d2;
            font-size: 17px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .product-stock {
            color: #6b7280;
            font-size: 12px;
            line-height: 1.5;
        }

        .empty-product {
            grid-column: 1 / -1;
            padding: 50px 20px;
            text-align: center;
            color: #6b7280;
            background: #f9fafb;
            border: 1px dashed #d1d5db;
            border-radius: 10px;
        }

        /* =========================
           CTA
        ========================= */

        .cta {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 30px 70px;
        }

        .cta-box {
            padding: 45px;
            border-radius: 12px;
            background: linear-gradient(135deg, #153b63, #1677d2);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 30px;
        }

        .cta-content {
            min-width: 0;
        }

        .cta-content h2 {
            margin: 0 0 10px;
            font-size: 27px;
            line-height: 1.3;
        }

        .cta-content p {
            margin: 0;
            color: #dceafa;
            font-size: 14px;
            line-height: 1.6;
        }

        .cta .btn-secondary {
            flex-shrink: 0;
        }

        /* =========================
           FOOTER
        ========================= */

        footer {
            background: #102d4f;
            color: white;
            padding: 45px 7% 20px;
            margin-top: 70px;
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
            font-size: 14px;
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
            font-size: 14px;
            text-decoration: none;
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
            font-size: 13px;
        }

        /* =========================
           TABLET
        ========================= */

        @media (max-width: 1100px) {

            .navbar {
                padding: 0 25px;
            }

            .navbar-inner {
                gap: 15px;
            }

            .nav-menu {
                gap: 15px;
            }

            .nav-menu a {
                font-size: 12px;
            }

            .user-name {
                display: none;
            }

            .product-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

        }

        /* =========================
           TABLET KECIL / HP
        ========================= */

        @media (max-width: 900px) {

            .navbar {
                padding: 0 20px;
            }

            .navbar-inner {
                height: 68px;
                gap: 12px;
            }

            .menu-toggle {
                display: flex;
                order: 2;
            }

            .brand {
                order: 1;
            }

            .nav-menu {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                z-index: 1001;
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                padding: 8px 15px;
                background: #ffffff;
                border: 1px solid #e5e7eb;
                border-top: none;
                border-radius: 0 0 12px 12px;
                box-shadow: 0 12px 22px rgba(15, 23, 42, 0.12);
                order: 3;
            }

            .nav-menu.show {
                display: flex;
            }

            .nav-menu a {
                display: block;
                padding: 13px 8px;
                border-bottom: 1px solid #f1f5f9;
                font-size: 14px;
            }

            .nav-menu a:last-child {
                border-bottom: none;
            }

            .nav-right {
                margin-left: auto;
                order: 3;
            }

            .hero {
                min-height: 450px;
            }

            .hero h1 {
                font-size: 38px;
            }

            .features {
                grid-template-columns: 1fr;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .cta-box {
                flex-direction: column;
                align-items: flex-start;
            }

        }

        /* =========================
           HP
        ========================= */

        @media (max-width: 600px) {

            html {
                scroll-padding-top: 70px;
            }

            .navbar {
                padding: 0 14px;
            }

            .navbar-inner {
                height: 64px;
                gap: 8px;
            }

            .brand {
                gap: 7px;
            }

            .brand-name {
                font-size: 16px;
            }

            .brand-logo {
                width: 34px;
                height: 34px;
            }

            .nav-right {
                gap: 5px;
            }

            .btn-login,
            .btn-register,
            .btn-dashboard,
            .btn-logout {
                padding: 8px 9px;
                font-size: 10px;
                border-radius: 6px;
            }

            .menu-toggle {
                width: 36px;
                height: 36px;
            }

            .hero {
                min-height: 440px;
                background-position: 60% center;
            }

            .hero-inner {
                padding: 48px 20px;
            }

            .hero-content {
                max-width: 100%;
            }

            .hero-label {
                font-size: 11px;
                margin-bottom: 13px;
            }

            .hero h1 {
                font-size: 32px;
                line-height: 1.2;
                margin-bottom: 15px;
            }

            .hero p {
                font-size: 14px;
                line-height: 1.65;
                margin-bottom: 22px;
            }

            .hero-buttons {
                gap: 9px;
            }

            .btn-primary,
            .hero-buttons .btn-secondary {
                width: 100%;
                padding: 12px 15px;
                font-size: 13px;
            }

            .section {
                padding: 45px 15px;
            }

            .section-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
                margin-bottom: 22px;
            }

            .section-title h2 {
                font-size: 23px;
            }

            .section-title p {
                font-size: 13px;
            }

            .section-link {
                font-size: 13px;
            }

            .features {
                gap: 13px;
            }

            .feature-card {
                padding: 20px;
            }

            .feature-card h3 {
                font-size: 16px;
            }

            .feature-card p {
                font-size: 12px;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .product-card:hover {
                transform: none;
            }

            .product-image {
                height: 145px;
                padding: 10px;
            }

            .product-info {
                padding: 11px;
            }

            .product-category {
                font-size: 10px;
                padding: 4px 6px;
            }

            .product-name {
                font-size: 12px;
                min-height: 35px;
                line-height: 1.4;
                margin-bottom: 8px;
            }

            .product-price {
                font-size: 14px;
            }

            .product-stock {
                font-size: 10px;
            }

            .cta {
                padding: 0 15px 45px;
            }

            .cta-box {
                padding: 27px 22px;
                gap: 20px;
            }

            .cta-content h2 {
                font-size: 21px;
            }

            .cta-content p {
                font-size: 13px;
            }

            .cta .btn-secondary {
                width: 100%;
                padding: 12px 15px;
                font-size: 13px;
            }

            footer {
                padding: 35px 20px 18px;
                margin-top: 40px;
            }

            .footer-content {
                grid-template-columns: 1fr;
                gap: 25px;
            }

            .footer-content h3 {
                font-size: 15px;
            }

            .footer-content p,
            .footer-links a,
            .footer-contact a {
                font-size: 13px;
            }

            .footer-bottom {
                font-size: 11px;
                line-height: 1.6;
            }

        }

        /* =========================
           HP KECIL
        ========================= */

        @media (max-width: 380px) {

            .navbar {
                padding: 0 10px;
            }

            .navbar-inner {
                gap: 5px;
            }

            .brand {
                gap: 5px;
            }

            .brand-name {
                font-size: 14px;
            }

            .brand-logo {
                width: 30px;
                height: 30px;
            }

            .nav-right {
                gap: 4px;
            }

            .btn-login,
            .btn-register,
            .btn-dashboard,
            .btn-logout {
                padding: 7px 7px;
                font-size: 9px;
            }

            .menu-toggle {
                width: 33px;
                height: 33px;
            }

            .hero h1 {
                font-size: 28px;
            }

            .product-image {
                height: 125px;
            }

            .product-info {
                padding: 9px;
            }

            .product-name {
                font-size: 11px;
            }

            .product-price {
                font-size: 13px;
            }

        }

    </style>

</head>

<body>

<!-- =====================================================
     NAVBAR
===================================================== -->

<nav class="navbar">

    <div class="navbar-inner">

        <a href="index.php" class="brand">

            <img
                src="<?= htmlspecialchars($logo_toko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>"
                class="brand-logo"
            >

            <span class="brand-name">
                <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>
            </span>

        </a>

        <button
            type="button"
            class="menu-toggle"
            id="menuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="navMenu"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="nav-menu" id="navMenu">

            <a href="index.php" class="active" data-nav="beranda">
                Beranda
            </a>

            <a href="index.php#keunggulan" data-nav="keunggulan">
                Keunggulan
            </a>

            <a href="index.php#produk" data-nav="produk">
                Produk
            </a>

            <a href="blog.php" data-nav="blog/berita">
                Blog / Berita
            </a>

            <a href="tentang_kami.php" data-nav="tentang">
                Tentang Kami
            </a>

            <a href="testimoni.php" data-nav="testimoni">
                Ulasan
            </a>

        </div>

        <div class="nav-right">

            <?php if (!$is_login): ?>

                <a href="auth/login.php" class="btn-login">
                    Login
                </a>

                <a href="auth/register.php" class="btn-register">
                    Daftar
                </a>

            <?php else: ?>

                <span
                    class="user-name"
                    title="<?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>"
                >
                    Halo, <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8'); ?>
                </span>

                <a
                    href="<?= htmlspecialchars(dashboard_url($role), ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn-dashboard"
                >
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8'); ?>"
                    >

                    <button type="submit" class="btn-logout">
                        Logout
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

</nav>

<!-- =====================================================
     HERO
===================================================== -->

<section class="hero">

    <div class="hero-inner">

        <div class="hero-content">

            <div class="hero-label">
                <?= htmlspecialchars($tagline_toko, ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <h1>
                Semua Kebutuhan
                <span>Sehari-hari</span>
                Ada di <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>
            </h1>

            <p>
                <?= htmlspecialchars($deskripsi_toko, ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <div class="hero-buttons">

                <a
                    href="<?= htmlspecialchars($produk_url, ENT_QUOTES, 'UTF-8'); ?>"
                    class="btn-primary"
                >
                    Lihat Produk
                </a>

                <a href="#keunggulan" class="btn-secondary">
                    Kenapa harus di <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>?
                </a>

            </div>

        </div>

    </div>

</section>

<!-- =====================================================
     KEUNGGULAN
===================================================== -->

<section class="section" id="keunggulan">

    <div class="section-header">

        <div class="section-title">

            <h2>
                Kenapa harus di <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>?
            </h2>

            <p>
                Belanja kebutuhan sehari-hari dengan lebih praktis.
            </p>

        </div>

    </div>

    <div class="features">

        <div class="feature-card">

            <div class="feature-icon">
                🛒
            </div>

            <h3>
                Produk Beragam
            </h3>

            <p>
                Berbagai kebutuhan sembako dan barang
                sehari-hari tersedia dalam satu tempat.
            </p>

        </div>

        <div class="feature-card">

            <div class="feature-icon">
                💰
            </div>

            <h3>
                Harga Jelas
            </h3>

            <p>
                Harga produk ditampilkan secara jelas
                sehingga kamu bisa mengetahui total
                belanja dengan mudah.
            </p>

        </div>

        <div class="feature-card">

            <div class="feature-icon">
                📦
            </div>

            <h3>
                Belanja Praktis
            </h3>

            <p>
                Pilih produk, masukkan ke keranjang,
                lalu lanjutkan proses pembelian dengan mudah.
            </p>

        </div>

    </div>

</section>

<!-- =====================================================
     PRODUK RANDOM
===================================================== -->

<section class="product-section" id="produk">

    <div class="section">

        <div class="section-header">

            <div class="section-title">

                <h2>
                    Produk Pilihan
                </h2>

                <p>
                    Beberapa produk yang tersedia di <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>.
                </p>

            </div>

            <a
                href="<?= htmlspecialchars($produk_url, ENT_QUOTES, 'UTF-8'); ?>"
                class="section-link"
            >
                Lihat Produk Lainnya →
            </a>

        </div>

        <div class="product-grid">

            <?php if (
                $result_produk &&
                mysqli_num_rows($result_produk) > 0
            ): ?>

                <?php while (
                    $produk = mysqli_fetch_assoc($result_produk)
                ): ?>

                    <?php

                    $gambar = trim($produk['gambar'] ?? '');

                    $gambar_path = 'uploads/' . $gambar;

                    $gambar_tersedia =
                        $gambar !== ''
                        && file_exists(
                            __DIR__ . '/uploads/' . $gambar
                        );

                    ?>

                    <a
                        href="<?= htmlspecialchars($produk_url, ENT_QUOTES, 'UTF-8'); ?>"
                        class="product-card"
                    >

                        <div class="product-image">

                            <?php if ($gambar_tersedia): ?>

                                <img
                                    src="<?= htmlspecialchars($gambar_path, ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?= htmlspecialchars($produk['nama_barang'], ENT_QUOTES, 'UTF-8'); ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div class="product-placeholder">
                                    Tidak ada gambar
                                </div>

                            <?php endif; ?>

                        </div>

                        <div class="product-info">

                            <span class="product-category">
                                <?= htmlspecialchars(
                                    $produk['nama_kategori'] ?: 'Umum',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </span>

                            <h3 class="product-name">
                                <?= htmlspecialchars(
                                    $produk['nama_barang'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </h3>

                            <div class="product-price">
                                <?= rupiah($produk['harga_jual']); ?>
                            </div>

                            <div class="product-stock">
                                Stok tersedia:
                                <?= (int)$produk['stok']; ?>
                                <?= htmlspecialchars(
                                    $produk['satuan'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </div>

                        </div>

                    </a>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-product">
                    Belum ada produk yang tersedia.
                </div>

            <?php endif; ?>

        </div>

    </div>

</section>

<!-- =====================================================
     CTA
===================================================== -->

<section class="cta">

    <div class="cta-box">

        <div class="cta-content">

            <h2>
                Mau melihat semua produk?
            </h2>

            <p>
                Jelajahi katalog <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?> dan temukan
                produk yang kamu butuhkan.
            </p>

        </div>

        <a
            href="<?= htmlspecialchars($produk_url, ENT_QUOTES, 'UTF-8'); ?>"
            class="btn-secondary"
        >
            Lihat Semua Produk →
        </a>

    </div>

</section>

<!-- =====================================================
     FOOTER
===================================================== -->

<footer>

    <div class="footer-content">

        <div class="footer-about">

            <h3>
                <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>
            </h3>

            <p>
                <?= htmlspecialchars($deskripsi_toko, ENT_QUOTES, 'UTF-8'); ?>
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

                <a href="kebijakan_privasi.php">Kebijakan dan Privasi</a>

                <a href="faq.php">FAQ</a>

            </div>

        </div>

        <div>

            <h3>Kontak</h3>

            <div class="footer-contact">

                <p>
                    📍 <?= htmlspecialchars($alamat_toko, ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <p>
                    ☎ <?= htmlspecialchars($telepon_toko, ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <p>
                    ✉ <?= htmlspecialchars($email_toko, ENT_QUOTES, 'UTF-8'); ?>
                </p>

                <?php if ($whatsapp_toko !== ''): ?>

                    <a
                        href="https://wa.me/<?= htmlspecialchars(
                            preg_replace('/\D+/', '', $whatsapp_toko),
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        💬 Hubungi WhatsApp
                    </a>

                <?php endif; ?>

                <p>
                    🕒 07.00 - 19.00 WIB
                </p>

            </div>

        </div>

    </div>

    <div class="footer-bottom">

        © <?= date('Y'); ?>
        <?= htmlspecialchars($nama_toko, ENT_QUOTES, 'UTF-8'); ?>.
        Semua hak dilindungi.

    </div>

</footer>

<!-- =====================================================
     JAVASCRIPT
===================================================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    /* =========================
       NAVBAR ACTIVE
    ========================= */

    const navLinks = document.querySelectorAll('.nav-menu a[data-nav]');

    function setActive(name) {

        navLinks.forEach(function (link) {

            link.classList.toggle(
                'active',
                link.dataset.nav === name
            );

        });

    }

    function activeFromHash() {

        if (window.location.hash === '#keunggulan') {

            setActive('keunggulan');

        } else if (window.location.hash === '#produk') {

            setActive('produk');

        } else {

            setActive('beranda');

        }

    }

    navLinks.forEach(function (link) {

        link.addEventListener('click', function () {

            if (
                link.dataset.nav !== 'tentang' &&
                link.dataset.nav !== 'kontak'
            ) {

                setActive(link.dataset.nav);

            }

        });

    });

    window.addEventListener('hashchange', activeFromHash);

    activeFromHash();

    /* =========================
       INTERSECTION OBSERVER
    ========================= */

    const sectionIds = ['keunggulan', 'produk'];

    if ('IntersectionObserver' in window) {

        const observer = new IntersectionObserver(function (entries) {

            const visible = entries
                .filter(function (entry) {
                    return entry.isIntersecting;
                })
                .sort(function (a, b) {
                    return b.intersectionRatio - a.intersectionRatio;
                })[0];

            if (visible) {

                setActive(visible.target.id);

            } else if (window.scrollY < 250) {

                setActive('beranda');

            }

        }, {
            rootMargin: '-20% 0px -55% 0px',
            threshold: [0, 0.15, 0.3, 0.5]
        });

        sectionIds.forEach(function (id) {

            const section = document.getElementById(id);

            if (section) {
                observer.observe(section);
            }

        });

    }

    /* =========================
       MOBILE NAVBAR
    ========================= */

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    function closeMobileMenu() {

        navMenu.classList.remove('show');
        menuToggle.classList.remove('active');

        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Buka menu navigasi');

    }

    function openMobileMenu() {

        navMenu.classList.add('show');
        menuToggle.classList.add('active');

        menuToggle.setAttribute('aria-expanded', 'true');
        menuToggle.setAttribute('aria-label', 'Tutup menu navigasi');

    }

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.contains('show');

        if (isOpen) {
            closeMobileMenu();
        } else {
            openMobileMenu();
        }

    });

    navMenu.querySelectorAll('a').forEach(function (link) {

        link.addEventListener('click', function () {
            closeMobileMenu();
        });

    });

    document.addEventListener('click', function (event) {

        const clickedInsideMenu = navMenu.contains(event.target);
        const clickedToggle = menuToggle.contains(event.target);

        if (!clickedInsideMenu && !clickedToggle) {
            closeMobileMenu();
        }

    });

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            closeMobileMenu();
        }

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 900) {
            closeMobileMenu();
        }

    });

});

</script>

</body>
</html>
