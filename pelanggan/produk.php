
<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

$pengaturanToko = ambilPengaturanToko($conn);

$csrf_token = csrf_token();

// ========================================
// CEK LOGIN
// ========================================
if (empty($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header("Location: ../index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';

// ========================================
// HELPER
// ========================================
function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// ========================================
// IDENTITAS TOKO
// ========================================
$nama_toko = trim((string) ($pengaturanToko['nama_toko'] ?? ''));

if ($nama_toko === '') {
    $nama_toko = 'Toko Malaya';
}

$logo_toko = !empty($pengaturanToko['logo'])
    ? '../' . ltrim($pengaturanToko['logo'], '/')
    : '../assets/SembakoKu (3).png';

$favicon_toko = !empty($pengaturanToko['favicon'])
    ? '../' . ltrim($pengaturanToko['favicon'], '/')
    : '../assets/SembakoKu (3).png';

$deskripsi_toko = trim((string) ($pengaturanToko['deskripsi'] ?? ''));

// ========================================
// DAFTAR WISHLIST
// ========================================
$wishlist_ids = [];

$stmt_wishlist = mysqli_prepare(
    $conn,
    "SELECT id_barang FROM wishlist WHERE id_user = ?"
);

if ($stmt_wishlist) {
    mysqli_stmt_bind_param($stmt_wishlist, "i", $id_user);
    mysqli_stmt_execute($stmt_wishlist);

    $result_wishlist = mysqli_stmt_get_result($stmt_wishlist);

    if ($result_wishlist) {
        while ($row = mysqli_fetch_assoc($result_wishlist)) {
            $wishlist_ids[] = (int) $row['id_barang'];
        }
    }

    mysqli_stmt_close($stmt_wishlist);
}

// ========================================
// JUMLAH KERANJANG
// ========================================
$total_keranjang = 0;

$stmt_keranjang = mysqli_prepare(
    $conn,
    "SELECT COALESCE(SUM(jumlah), 0) AS total
     FROM keranjang
     WHERE id_user = ?"
);

if ($stmt_keranjang) {
    mysqli_stmt_bind_param($stmt_keranjang, "i", $id_user);
    mysqli_stmt_execute($stmt_keranjang);

    $result_keranjang = mysqli_stmt_get_result($stmt_keranjang);

    if ($result_keranjang) {
        $data = mysqli_fetch_assoc($result_keranjang);
        $total_keranjang = (int) ($data['total'] ?? 0);
    }

    mysqli_stmt_close($stmt_keranjang);
}

// ========================================
// FILTER
// ========================================
$keyword = trim($_GET['keyword'] ?? '');
$id_kategori = isset($_GET['kategori'])
    ? (int) $_GET['kategori']
    : 0;

// ========================================
// DAFTAR KATEGORI
// ========================================
$kategori = [];

$query_kategori = mysqli_query(
    $conn,
    "SELECT id_kategori, nama_kategori
     FROM kategori
     ORDER BY nama_kategori ASC"
);

if ($query_kategori) {
    while ($row = mysqli_fetch_assoc($query_kategori)) {
        $kategori[] = $row;
    }
}

// ========================================
// QUERY PRODUK
// ========================================
$produk = [];

$sql = "
    SELECT
        b.id_barang,
        b.kode_barang,
        b.nama_barang,
        b.harga_jual,
        b.stok,
        b.satuan,
        b.gambar,
        b.id_kategori,
        k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    WHERE b.stok > 0
";

$params = [];
$types = '';

if ($keyword !== '') {
    $sql .= "
        AND (
            b.nama_barang LIKE ?
            OR b.kode_barang LIKE ?
        )
    ";

    $search = '%' . $keyword . '%';

    $params[] = $search;
    $params[] = $search;
    $types .= 'ss';
}

if ($id_kategori > 0) {
    $sql .= " AND b.id_kategori = ? ";

    $params[] = $id_kategori;
    $types .= 'i';
}

$sql .= " ORDER BY b.nama_barang ASC";

$stmt_produk = mysqli_prepare($conn, $sql);

if ($stmt_produk) {
    if (!empty($params)) {
        mysqli_stmt_bind_param(
            $stmt_produk,
            $types,
            ...$params
        );
    }

    mysqli_stmt_execute($stmt_produk);

    $result_produk = mysqli_stmt_get_result($stmt_produk);

    if ($result_produk) {
        while ($row = mysqli_fetch_assoc($result_produk)) {
            $produk[] = $row;
        }
    }

    mysqli_stmt_close($stmt_produk);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Produk - <?= e($nama_toko); ?></title>
    <link rel="icon" href="<?= e($favicon_toko); ?>">

    <style>
        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f8fafc;
            color: #1f2937;
        }

        body.menu-open {
            overflow: hidden;
        }

        /* NAVBAR */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .05);
        }

        .navbar-inner {
            position: relative;
            max-width: 1200px;
            min-height: 72px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 22px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #153b63;
            text-decoration: none;
            flex-shrink: 0;
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1677d2;
            border-radius: 11px;
            overflow: hidden;
        }

        .logo-icon img {
            width: 36px;
            height: 36px;
            object-fit: contain;
        }

        .logo-text {
            font-size: 20px;
            font-weight: bold;
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 25px;
            margin-left: auto;
        }

        .nav-menu a {
            position: relative;
            padding: 26px 0;
            color: #4b5563;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            white-space: nowrap;
            transition: color .2s ease;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            color: #1677d2;
        }

        .nav-menu a.active::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 17px;
            height: 2px;
            background: #1677d2;
            border-radius: 2px;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .cart-button {
            position: relative;
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            background: #f1f6fc;
            color: #1677d2;
            text-decoration: none;
            font-size: 20px;
            flex-shrink: 0;
        }

        .cart-button:hover {
            background: #e3effb;
        }

        .cart-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            min-width: 19px;
            height: 19px;
            padding: 0 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #dc3545;
            color: white;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .profile-button,
        .logout-button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px 13px;
            border: 1px solid #dbe3ec;
            border-radius: 9px;
            background: #fff;
            color: #374151;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .profile-button {
            gap: 8px;
            background: #f8fafc;
        }

        .profile-button:hover {
            color: #1677d2;
            border-color: #1677d2;
        }

        .logout-button {
            color: #6b7280;
        }

        .logout-button:hover {
            color: #dc3545;
            border-color: #f1b5bc;
        }

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            padding: 9px;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            background: #fff;
            cursor: pointer;
            flex-shrink: 0;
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
            transition: .25s ease;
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

        /* MAIN */
        .main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 24px 50px;
        }

        .page-header {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 25px;
        }

        .page-title {
            margin: 0 0 6px;
            color: #153b63;
            font-size: 28px;
        }

        .page-description {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
        }

        /* FILTER */
        .filter-card {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
            padding: 16px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
        }

        .search-form {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .search-input {
            width: 100%;
            min-width: 0;
            height: 42px;
            padding: 0 13px;
            border: 1px solid #dbe3ec;
            border-radius: 8px;
            outline: none;
            color: #374151;
            font-family: inherit;
            font-size: 13px;
        }

        .search-input:focus,
        .category-select:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22, 119, 210, .08);
        }

        .category-select {
            height: 42px;
            min-width: 190px;
            padding: 0 12px;
            border: 1px solid #dbe3ec;
            border-radius: 8px;
            background: #fff;
            color: #374151;
            outline: none;
            font-family: inherit;
            font-size: 13px;
        }

        .btn-search,
        .btn-reset {
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            white-space: nowrap;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-search {
            background: #1677d2;
            color: #fff;
        }

        .btn-search:hover {
            background: #125ca3;
        }

        .btn-reset {
            border: 1px solid #dbe3ec;
            background: #fff;
            color: #6b7280;
        }

        .btn-reset:hover {
            border-color: #1677d2;
            color: #1677d2;
        }

        /* PRODUCT */
        .product-result-info {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 15px;
        }

        .result-text {
            color: #6b7280;
            font-size: 13px;
        }

        .result-text strong {
            color: #374151;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .product-card {
            min-width: 0;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
            transition: .2s ease;
        }

        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(15, 23, 42, .08);
        }

        .product-image {
            position: relative;
            width: 100%;
            height: 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: #fff;
            overflow: hidden;
        }

        .product-image img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
            transition: transform .3s ease;
        }

        .product-card:hover .product-image img {
            transform: scale(1.02);
        }

        .product-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 7px;
            color: #9ca3af;
            font-size: 13px;
            text-align: center;
        }

        .product-placeholder span:first-child {
            font-size: 35px;
        }

        /* WISHLIST */
        .wishlist-heart {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 5;
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: none;
            border-radius: 50%;
            background: #fff;
            color: #9ca3af;
            font-size: 21px;
            line-height: 1;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .15);
            transition: .2s ease;
        }

        .wishlist-heart:hover {
            color: #dc3545;
            transform: scale(1.1);
        }

        .wishlist-heart.active {
            color: #dc3545;
            background: #fff1f2;
        }

        .wishlist-heart:disabled {
            opacity: .6;
            cursor: wait;
        }

        .wishlist-heart:focus-visible {
            outline: 3px solid rgba(220, 53, 69, .25);
            outline-offset: 2px;
        }

        .product-body {
            padding: 17px;
        }

        .product-category {
            display: inline-block;
            margin-bottom: 8px;
            padding: 5px 8px;
            border-radius: 5px;
            background: #e8f2fc;
            color: #1677d2;
            font-size: 10px;
            font-weight: bold;
        }

        .product-name {
            min-height: 44px;
            margin: 0 0 7px;
            color: #1f2937;
            font-size: 16px;
            line-height: 1.4;
            overflow-wrap: anywhere;
        }

        .product-code {
            margin-bottom: 10px;
            color: #9ca3af;
            font-size: 11px;
        }

        .product-price {
            margin-bottom: 6px;
            color: #1677d2;
            font-size: 18px;
            font-weight: bold;
        }

        .product-stock {
            margin-bottom: 15px;
            color: #6b7280;
            font-size: 12px;
        }

        .btn-product {
            width: 100%;
            min-height: 41px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px;
            border: none;
            border-radius: 8px;
            background: #1677d2;
            color: #fff;
            text-align: center;
            font-family: inherit;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: .2s ease;
        }

        .btn-product:hover {
            background: #125ca3;
        }

        .btn-product:disabled {
            opacity: .65;
            cursor: not-allowed;
        }

        .empty-product {
            grid-column: 1 / -1;
            padding: 65px 20px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            color: #6b7280;
            text-align: center;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
        }

        .empty-icon {
            margin-bottom: 12px;
            font-size: 42px;
        }

        .empty-product h3 {
            margin: 0 0 7px;
            color: #374151;
            font-size: 18px;
        }

        .empty-product p {
            margin: 0;
            font-size: 13px;
            line-height: 1.6;
        }

        .footer {
            margin-top: 50px;
            padding: 25px 0;
            border-top: 1px solid #e5e7eb;
            color: #6b7280;
            font-size: 12px;
            text-align: center;
            line-height: 1.6;
        }

        /* NOTIFICATION */
        .cart-notification {
            position: fixed;
            top: 88px;
            right: 24px;
            z-index: 2000;
            max-width: 350px;
            padding: 13px 17px;
            border-radius: 9px;
            background: #fff;
            border: 1px solid #dbe3ec;
            box-shadow: 0 8px 25px rgba(15, 23, 42, .14);
            color: #374151;
            font-size: 13px;
            font-weight: 600;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: .25s ease;
        }

        .cart-notification.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .cart-notification.success {
            border-left: 4px solid #1677d2;
            color: #1677d2;
        }

        .cart-notification.error {
            border-left: 4px solid #dc3545;
            color: #dc3545;
        }

        .mobile-profile-link,
        .mobile-logout-link {
            display: none !important;
        }

        /* TABLET */
        @media (max-width: 1050px) {
            .navbar-inner {
                gap: 14px;
                padding: 0 18px;
            }

            .nav-menu {
                gap: 15px;
            }

            .nav-menu a {
                font-size: 13px;
            }

            .profile-button {
                display: none;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* MOBILE */
        @media (max-width: 900px) {
            .navbar-inner {
                min-height: 66px;
                padding: 0 16px;
                gap: 12px;
            }

            .logo-text {
                font-size: 18px;
            }

            .logo-icon {
                width: 39px;
                height: 39px;
            }

            .logo-icon img {
                width: 33px;
                height: 33px;
            }

            .menu-toggle {
                display: flex;
                margin-left: auto;
            }

            .nav-menu {
                position: absolute;
                top: calc(100% + 1px);
                left: 0;
                right: 0;
                z-index: 1100;
                display: none;
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                margin: 0;
                padding: 8px 16px 14px;
                background: #fff;
                border-top: 1px solid #edf0f4;
                border-bottom: 1px solid #e5e7eb;
                box-shadow: 0 10px 18px rgba(15, 23, 42, .09);
            }

            .nav-menu.active {
                display: flex;
            }

            .nav-menu a {
                display: block;
                padding: 13px 12px;
                border-radius: 7px;
                font-size: 14px;
            }

            .nav-menu a:hover,
            .nav-menu a.active {
                background: #f1f6fc;
            }

            .nav-menu a.active::after {
                display: none;
            }

            .nav-right {
                margin-left: 0;
                gap: 8px;
            }

            .profile-button {
                display: none;
            }

            .main {
                padding: 25px 18px 40px;
            }

            .filter-card {
                flex-wrap: wrap;
            }

            .search-form {
                flex-basis: 100%;
            }

            .mobile-profile-link,
            .mobile-logout-link {
                display: block !important;
            }

            .mobile-profile-link {
                margin-top: 5px;
                border-top: 1px solid #edf0f4;
            }

            .mobile-logout-link {
                color: #dc3545 !important;
            }
        }

        /* HP */
        @media (max-width: 600px) {
            .navbar-inner {
                min-height: 62px;
                padding: 0 13px;
                gap: 9px;
            }

            .logo {
                gap: 7px;
            }

            .logo-text {
                font-size: 16px;
            }

            .logo-icon {
                width: 36px;
                height: 36px;
                border-radius: 9px;
            }

            .logo-icon img {
                width: 30px;
                height: 30px;
            }

            .menu-toggle {
                width: 37px;
                height: 37px;
                padding: 8px;
            }

            .nav-right {
                gap: 7px;
            }

            .cart-button {
                width: 37px;
                height: 37px;
                font-size: 18px;
            }

            .logout-button {
                width: 37px;
                height: 37px;
                padding: 0;
                font-size: 0;
                border-radius: 8px;
            }

            .logout-button::before {
                content: "↪";
                font-size: 19px;
            }

            .main {
                padding: 22px 14px 32px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                margin-bottom: 19px;
            }

            .page-title {
                font-size: 24px;
            }

            .page-description {
                font-size: 13px;
            }

            .filter-card {
                align-items: stretch;
                flex-direction: column;
                gap: 9px;
                padding: 12px;
                margin-bottom: 20px;
            }

            .search-form {
                width: 100%;
                flex-direction: column;
                align-items: stretch;
                gap: 9px;
            }

            .search-input,
            .category-select {
                width: 100%;
                min-width: 0;
                height: 43px;
            }

            .btn-search,
            .btn-reset {
                width: 100%;
                height: 42px;
            }

            .product-result-info {
                margin-bottom: 12px;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .product-card {
                border-radius: 10px;
            }

            .product-image {
                height: 155px;
                padding: 12px;
            }

            .wishlist-heart {
                top: 8px;
                right: 8px;
                width: 32px;
                height: 32px;
                font-size: 18px;
            }

            .product-body {
                padding: 12px;
            }

            .product-category {
                font-size: 9px;
                padding: 4px 6px;
                margin-bottom: 6px;
            }

            .product-name {
                min-height: 39px;
                font-size: 13px;
                line-height: 1.4;
            }

            .product-code {
                font-size: 10px;
                margin-bottom: 8px;
            }

            .product-price {
                font-size: 15px;
            }

            .product-stock {
                font-size: 11px;
                line-height: 1.5;
                margin-bottom: 12px;
            }

            .btn-product {
                min-height: 38px;
                padding: 8px 5px;
                font-size: 11px;
            }

            .empty-product {
                padding: 45px 15px;
            }

            .footer {
                margin-top: 35px;
                padding: 20px 5px;
                font-size: 11px;
            }

            .cart-notification {
                left: 14px;
                right: 14px;
                top: 78px;
                max-width: none;
            }
        }

        @media (max-width: 360px) {
            .logo-text {
                font-size: 14px;
            }

            .navbar-inner {
                padding: 0 9px;
                gap: 6px;
            }

            .nav-right {
                gap: 5px;
            }

            .product-grid {
                gap: 9px;
            }

            .product-image {
                height: 135px;
            }

            .product-body {
                padding: 10px;
            }

            .product-name {
                font-size: 12px;
            }

            .product-price {
                font-size: 14px;
            }

            .btn-product {
                font-size: 10px;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <div class="navbar-inner">

        <a href="dashboard.php" class="logo">
            <div class="logo-icon">
                <img
                    src="<?= e($logo_toko); ?>"
                    alt="<?= e($nama_toko); ?>"
                >
            </div>

            <div class="logo-text">
                <?= e($nama_toko); ?>
            </div>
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

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php">Beranda</a>
            <a href="produk.php" class="active">Produk</a>
            <a href="wishlist.php">Wishlist</a>
            <a href="pesanan.php">Pesanan</a>
            <a href="voucher.php">Voucher</a>
            <a href="profil.php" class="mobile-profile-link">Profil Saya</a>
            <a href="../auth/logout.php" class="mobile-logout-link">↪ Logout</a>
        </nav>

        <div class="nav-right">

            <a
                href="keranjang.php"
                class="cart-button"
                title="Keranjang"
                aria-label="Keranjang belanja"
            >
                🛒

                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge">
                        <?= $total_keranjang; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="profil.php" class="profile-button">
                👤 <?= e($nama); ?>
            </a>

            <a href="../auth/logout.php" class="logout-button">
                Logout
            </a>

        </div>
    </div>
</header>

<main class="main">

    <div class="page-header">
        <div>
            <h1 class="page-title">Semua Produk</h1>

            <p class="page-description">
                Temukan berbagai kebutuhan sehari-hari
                yang tersedia di <?= e($nama_toko); ?>.
            </p>
        </div>
    </div>

    <!-- FILTER -->
    <div class="filter-card">
        <form action="produk.php" method="GET" class="search-form">

            <input
                type="text"
                name="keyword"
                class="search-input"
                placeholder="Cari nama atau kode produk..."
                value="<?= e($keyword); ?>"
            >

            <select name="kategori" class="category-select">
                <option value="0">Semua Kategori</option>

                <?php foreach ($kategori as $item): ?>
                    <option
                        value="<?= (int) $item['id_kategori']; ?>"
                        <?= $id_kategori === (int) $item['id_kategori']
                            ? 'selected'
                            : ''; ?>
                    >
                        <?= e($item['nama_kategori']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn-search">
                🔍 Cari
            </button>

            <?php if ($keyword !== '' || $id_kategori > 0): ?>
                <a href="produk.php" class="btn-reset">Reset</a>
            <?php endif; ?>

        </form>
    </div>

    <!-- RESULT INFO -->
    <div class="product-result-info">
        <div class="result-text">
            Menampilkan
            <strong><?= count($produk); ?></strong>
            produk tersedia
        </div>
    </div>

    <!-- PRODUCT GRID -->
    <div class="product-grid">

        <?php if (count($produk) > 0): ?>

            <?php foreach ($produk as $item): ?>

                <?php
                $gambar = trim($item['gambar'] ?? '');
                $path_gambar = "../uploads/" . $gambar;

                $is_wishlist = in_array(
                    (int) $item['id_barang'],
                    $wishlist_ids,
                    true
                );
                ?>

                <article class="product-card">

                    <div class="product-image">

                        <button
                            type="button"
                            class="wishlist-heart <?= $is_wishlist ? 'active' : ''; ?>"
                            data-id="<?= (int) $item['id_barang']; ?>"
                            onclick="toggleWishlist(this)"
                            title="<?= $is_wishlist ? 'Hapus dari Wishlist' : 'Tambah ke Wishlist'; ?>"
                            aria-label="<?= $is_wishlist ? 'Hapus dari Wishlist' : 'Tambah ke Wishlist'; ?>"
                        >♥</button>

                        <?php if (
                            $gambar !== '' &&
                            file_exists($path_gambar)
                        ): ?>

                            <img
                                src="<?= e($path_gambar); ?>"
                                alt="<?= e($item['nama_barang']); ?>"
                            >

                        <?php else: ?>

                            <div class="product-placeholder">
                                <span>📦</span>
                                <span>Tidak ada gambar</span>
                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="product-body">

                        <?php if (!empty($item['nama_kategori'])): ?>
                            <span class="product-category">
                                <?= e($item['nama_kategori']); ?>
                            </span>
                        <?php endif; ?>

                        <h2 class="product-name">
                            <?= e($item['nama_barang']); ?>
                        </h2>

                        <?php if (!empty($item['kode_barang'])): ?>
                            <div class="product-code">
                                Kode: <?= e($item['kode_barang']); ?>
                            </div>
                        <?php endif; ?>

                        <div class="product-price">
                            <?= rupiah($item['harga_jual']); ?>
                        </div>

                        <div class="product-stock">
                            Stok tersedia:
                            <?= (int) $item['stok']; ?>
                            <?= e($item['satuan']); ?>
                        </div>

                        <button
                            type="button"
                            class="btn-product"
                            onclick="tambahKeranjang(<?= (int) $item['id_barang']; ?>, this)"
                        >
                            🛒 Tambah ke Keranjang
                        </button>

                    </div>
                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-product">
                <div class="empty-icon">📦</div>

                <h3>Produk Tidak Ditemukan</h3>

                <p>
                    Tidak ada produk yang sesuai
                    dengan pencarian kamu.
                </p>
            </div>

        <?php endif; ?>

    </div>

    <footer class="footer">
        © <?= date('Y'); ?> <?= e($nama_toko); ?>.
        Belanja kebutuhan sehari-hari dengan mudah.
    </footer>

</main>

<script>
// ========================================
// HAMBURGER MENU
// ========================================
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

function openMenu() {
    navMenu.classList.add('active');
    menuToggle.classList.add('active');
    menuToggle.setAttribute('aria-expanded', 'true');
    menuToggle.setAttribute('aria-label', 'Tutup menu navigasi');
    document.body.classList.add('menu-open');
}

function closeMenu() {
    navMenu.classList.remove('active');
    menuToggle.classList.remove('active');
    menuToggle.setAttribute('aria-expanded', 'false');
    menuToggle.setAttribute('aria-label', 'Buka menu navigasi');
    document.body.classList.remove('menu-open');
}

function toggleMenu() {
    if (navMenu.classList.contains('active')) {
        closeMenu();
    } else {
        openMenu();
    }
}

menuToggle.addEventListener('click', toggleMenu);

navMenu.querySelectorAll('a').forEach(function(link) {
    link.addEventListener('click', closeMenu);
});

document.addEventListener('click', function(event) {
    if (
        navMenu.classList.contains('active') &&
        !navMenu.contains(event.target) &&
        !menuToggle.contains(event.target)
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

// ========================================
// CSRF TOKEN
// ========================================
const csrfToken = <?= json_encode(
    $csrf_token,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
); ?>;

// ========================================
// WISHLIST
// ========================================
async function toggleWishlist(button) {
    if (button.disabled) {
        return;
    }

    const idBarang = button.dataset.id;
    button.disabled = true;

    try {
        const formData = new FormData();

        formData.append('id_barang', idBarang);
        formData.append('csrf_token', csrfToken);

        const response = await fetch(
            'toggle_wishlist.php',
            {
                method: 'POST',
                body: formData,
                headers: {
                    'X-CSRF-Token': csrfToken
                }
            }
        );

        const data = await response.json();

        if (!response.ok) {
            throw new Error(
                data.message || 'Permintaan Wishlist gagal.'
            );
        }

        if (data.success) {
            const isAdded = data.action === 'added';

            button.classList.toggle('active', isAdded);

            button.title = isAdded
                ? 'Hapus dari Wishlist'
                : 'Tambah ke Wishlist';

            button.setAttribute('aria-label', button.title);

            showCartMessage(
                data.message || 'Wishlist berhasil diperbarui.',
                true
            );
        } else {
            showCartMessage(
                data.message || 'Wishlist gagal diperbarui.',
                false
            );
        }

    } catch (error) {
        console.error('Wishlist error:', error);

        showCartMessage(
            error.message || 'Terjadi kesalahan saat memperbarui Wishlist.',
            false
        );

    } finally {
        button.disabled = false;
    }
}

// ========================================
// TAMBAH KERANJANG
// ========================================
async function tambahKeranjang(idBarang, button) {
    if (button.disabled) {
        return;
    }

    const teksAwal = button.innerHTML;

    button.disabled = true;
    button.innerHTML = '⏳ Menambahkan...';

    try {
        const formData = new FormData();

        formData.append('id_barang', idBarang);
        formData.append('csrf_token', csrfToken);

        const response = await fetch(
            'tambah_keranjang.php',
            {
                method: 'POST',
                body: formData,
                headers: {
                    'X-CSRF-Token': csrfToken
                }
            }
        );

        const data = await response.json();

        if (!response.ok) {
            throw new Error(
                data.message || 'Permintaan gagal diproses.'
            );
        }

        if (data.success) {
            updateCartBadge(data.total_keranjang);

            showCartMessage(
                data.message || 'Produk berhasil ditambahkan.',
                true
            );
        } else {
            showCartMessage(
                data.message || 'Gagal menambahkan produk.',
                false
            );
        }

    } catch (error) {
        console.error('Tambah keranjang error:', error);

        showCartMessage(
            error.message || 'Terjadi kesalahan saat menambahkan produk.',
            false
        );

    } finally {
        button.disabled = false;
        button.innerHTML = teksAwal;
    }
}

// ========================================
// UPDATE BADGE KERANJANG
// ========================================
function updateCartBadge(total) {
    const cartButton = document.querySelector('.cart-button');

    if (!cartButton) {
        return;
    }

    let badge = cartButton.querySelector('.cart-badge');

    total = parseInt(total, 10) || 0;

    if (total > 0) {
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'cart-badge';
            cartButton.appendChild(badge);
        }

        badge.textContent = total;
    } else if (badge) {
        badge.remove();
    }
}

// ========================================
// NOTIFIKASI
// ========================================
function showCartMessage(message, success) {
    let notification = document.getElementById('cartNotification');

    if (!notification) {
        notification = document.createElement('div');
        notification.id = 'cartNotification';
        document.body.appendChild(notification);
    }

    notification.textContent = message;

    notification.className = success
        ? 'cart-notification success'
        : 'cart-notification error';

    notification.classList.add('show');

    clearTimeout(window.cartNotificationTimer);

    window.cartNotificationTimer = setTimeout(function() {
        notification.classList.remove('show');
    }, 2500);
}
</script>

</body>
</html>
