
<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

// ========================================
// CEK LOGIN DAN ROLE
// ========================================

if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header('Location: ../index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';
$csrf_token = csrf_token();

// ========================================
// PENGATURAN TOKO
// ========================================

$pengaturanToko = ambilPengaturanToko($conn);

$namaToko = trim((string) ($pengaturanToko['nama_toko'] ?? 'Toko Malaya'));
if ($namaToko === '') {
    $namaToko = 'Toko Malaya';
}

$logoToko = trim((string) ($pengaturanToko['logo'] ?? ''));
$faviconToko = trim((string) ($pengaturanToko['favicon'] ?? ''));

/**
 * Menghasilkan URL aset toko.
 * Mendukung URL eksternal dan path relatif dari root proyek.
 */
function wishlist_asset_url(string $path, string $fallback = ''): string
{
    $path = trim($path);

    if ($path === '') {
        $path = $fallback;
    }

    if ($path === '') {
        return '';
    }

    if (preg_match('~^(https?://|data:)~i', $path)) {
        return $path;
    }

    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    // Cegah path traversal.
    $segments = explode('/', $path);
    foreach ($segments as $segment) {
        if ($segment === '..') {
            return '';
        }
    }

    return '../' . $path;
}

$logoUrl = wishlist_asset_url(
    $logoToko,
    'assets/SembakoKu (3).png'
);

$faviconUrl = wishlist_asset_url(
    $faviconToko,
    $logoToko !== '' ? $logoToko : 'assets/SembakoKu (3).png'
);

$pesan = '';
$jenis_pesan = 'success';

// ========================================
// FUNGSI
// ========================================

function wishlist_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

// ========================================
// LOGOUT POST + CSRF
// ========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'logout'
) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Sesi keamanan tidak valid. Silakan muat ulang halaman.');
    }

    header('Location: ../auth/logout.php');
    exit;
}

// ========================================
// HAPUS WISHLIST
// ========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'hapus'
) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $pesan = 'Sesi keamanan tidak valid. Silakan muat ulang halaman.';
        $jenis_pesan = 'error';
    } else {
        $id_wishlist = filter_input(
            INPUT_POST,
            'id_wishlist',
            FILTER_VALIDATE_INT
        );

        if (!$id_wishlist || $id_wishlist < 1) {
            $pesan = 'Data Wishlist tidak valid.';
            $jenis_pesan = 'error';
        } else {
            try {
                $stmt_hapus = mysqli_prepare(
                    $conn,
                    'DELETE FROM wishlist
                     WHERE id_wishlist = ? AND id_user = ?'
                );

                if (!$stmt_hapus) {
                    throw new RuntimeException('Gagal menyiapkan query hapus Wishlist.');
                }

                mysqli_stmt_bind_param(
                    $stmt_hapus,
                    'ii',
                    $id_wishlist,
                    $id_user
                );

                if (!mysqli_stmt_execute($stmt_hapus)) {
                    throw new RuntimeException('Gagal menghapus Wishlist.');
                }

                $affected = mysqli_stmt_affected_rows($stmt_hapus);
                mysqli_stmt_close($stmt_hapus);

                if ($affected > 0) {
                    $pesan = 'Produk berhasil dihapus dari Wishlist.';
                    $jenis_pesan = 'success';
                } else {
                    $pesan = 'Produk tidak ditemukan dalam Wishlist.';
                    $jenis_pesan = 'error';
                }
            } catch (Throwable $exception) {
                error_log('Wishlist delete error: ' . $exception->getMessage());
                $pesan = 'Terjadi kesalahan saat menghapus Wishlist.';
                $jenis_pesan = 'error';
            }
        }
    }
}

// ========================================
// JUMLAH KERANJANG
// ========================================

$total_keranjang = 0;

try {
    $stmt_cart = mysqli_prepare(
        $conn,
        'SELECT COALESCE(SUM(jumlah), 0) AS total
         FROM keranjang
         WHERE id_user = ?'
    );

    if (!$stmt_cart) {
        throw new RuntimeException('Gagal menyiapkan query keranjang.');
    }

    mysqli_stmt_bind_param($stmt_cart, 'i', $id_user);

    if (!mysqli_stmt_execute($stmt_cart)) {
        throw new RuntimeException('Gagal menghitung keranjang.');
    }

    $cart_result = mysqli_stmt_get_result($stmt_cart);

    if ($cart_result) {
        $cart_data = mysqli_fetch_assoc($cart_result);
        $total_keranjang = (int) ($cart_data['total'] ?? 0);
    }

    mysqli_stmt_close($stmt_cart);
} catch (Throwable $exception) {
    error_log('Wishlist cart count error: ' . $exception->getMessage());
}

// ========================================
// AMBIL DATA WISHLIST
// ========================================

$wishlist = [];

$sql = "
    SELECT
        w.id_wishlist,
        w.tanggal_ditambahkan,
        b.id_barang,
        b.kode_barang,
        b.nama_barang,
        b.harga_jual,
        b.stok,
        b.satuan,
        b.gambar,
        k.nama_kategori
    FROM wishlist w
    INNER JOIN barang b
        ON b.id_barang = w.id_barang
    LEFT JOIN kategori k
        ON k.id_kategori = b.id_kategori
    WHERE w.id_user = ?
    ORDER BY w.tanggal_ditambahkan DESC
";

try {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query Wishlist.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id_user);

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Gagal menjalankan query Wishlist.');
    }

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        throw new RuntimeException('Gagal mengambil data Wishlist.');
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $wishlist[] = $row;
    }

    mysqli_stmt_close($stmt);
} catch (Throwable $exception) {
    error_log('Wishlist query error: ' . $exception->getMessage());

    $pesan = 'Data Wishlist belum dapat dimuat. Silakan coba kembali.';
    $jenis_pesan = 'error';
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Wishlist - <?= wishlist_e($namaToko); ?></title>

    <?php if ($faviconUrl !== ''): ?>
        <link rel="icon" href="<?= wishlist_e($faviconUrl); ?>">
    <?php endif; ?>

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
            background: #ffffff;
            border-bottom: 1px solid #e5e7eb;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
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

        /* HAMBURGER */

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            padding: 9px;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            background: #ffffff;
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
            background: #1677d2;
            border-radius: 3px;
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

        /* NAV MENU */

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 28px;
            margin-left: auto;
        }

        .nav-menu a {
            position: relative;
            padding: 26px 0;
            color: #4b5563;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: color 0.2s ease;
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

        .mobile-only {
            display: none !important;
        }

        /* NAV RIGHT */

        .nav-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .cart-button {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            border-radius: 9px;
            background: #f1f6fc;
            color: #1677d2;
            text-decoration: none;
            font-size: 20px;
            transition: 0.2s ease;
            flex-shrink: 0;
        }

        .cart-button:hover {
            background: #e3effb;
            transform: translateY(-1px);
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

        .profile-button {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 9px 13px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            color: #374151;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .profile-button:hover {
            border-color: #1677d2;
            color: #1677d2;
        }

        .logout-form {
            margin: 0;
            display: flex;
            flex-shrink: 0;
        }

        .logout-button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px 14px;
            border-radius: 8px;
            background: #ffffff;
            border: 1px solid #dbe3ec;
            color: #6b7280;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            font-family: inherit;
        }

        .logout-button:hover {
            background: #f8fafc;
            color: #dc3545;
            border-color: #f1b5bc;
        }

        .mobile-logout-form {
            display: none;
        }

        /* MAIN */

        .main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 28px 24px 50px;
        }

        .page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 25px;
        }

        .eyebrow {
            color: #1976c9;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .page-heading h1 {
            margin: 7px 0;
            font-size: 29px;
            color: #1f344b;
        }

        .page-heading p {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
        }

        .count {
            background: #eaf3fc;
            color: #1976c9;
            padding: 9px 14px;
            border-radius: 20px;
            font-weight: 700;
            font-size: 13px;
            white-space: nowrap;
        }

        /* ALERT */

        .alert {
            padding: 13px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert.success {
            background: #eaf8ef;
            color: #18743a;
        }

        .alert.error {
            background: #fff0f0;
            color: #b42332;
        }

        /* WISHLIST GRID */

        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .product-card {
            overflow: hidden;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
        }

        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }

        .product-image {
            width: 100%;
            height: 210px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 12px;
            background: #ffffff;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
        }

        .placeholder {
            color: #9ca3af;
            font-size: 13px;
            text-align: center;
            line-height: 1.6;
        }

        .product-body {
            padding: 17px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .category {
            align-self: flex-start;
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
            min-height: 43px;
            margin: 0 0 7px;
            color: #1f2937;
            font-size: 16px;
            line-height: 1.4;
        }

        .product-code {
            margin-bottom: 10px;
            color: #9ca3af;
            font-size: 11px;
        }

        .price {
            margin-bottom: 6px;
            color: #1677d2;
            font-size: 18px;
            font-weight: bold;
        }

        .stock {
            margin-bottom: 15px;
            color: #6b7280;
            font-size: 12px;
        }

        /* ACTION BUTTONS */

        .actions {
            display: flex;
            gap: 9px;
            margin-top: auto;
        }

        .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 8px;
            padding: 11px 12px;
            font-family: inherit;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            text-align: center;
            cursor: pointer;
        }

        .btn-cart {
            flex: 1;
            background: #1677d2;
            color: #ffffff;
            transition: 0.2s ease;
        }

        .btn-cart:hover {
            background: #125ca3;
        }

        .btn-cart:disabled {
            opacity: 0.65;
            cursor: wait;
        }

        .btn-disabled {
            flex: 1;
            background: #9ca3af;
            color: #ffffff;
            cursor: not-allowed;
        }

        .btn-remove {
            flex: 0 0 auto;
            background: #ffffff;
            color: #dc3545;
            border: 1px solid #f1c4c8;
        }

        .btn-remove:hover {
            background: #fff1f2;
        }

        /* EMPTY STATE */

        .empty-state {
            padding: 55px 20px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.04);
        }

        .empty-icon {
            margin-bottom: 12px;
            color: #1677d2;
            font-size: 52px;
        }

        .empty-state h2 {
            margin: 0 0 8px;
            color: #26384d;
            font-size: 20px;
        }

        .empty-state p {
            margin: 0 0 22px;
            color: #6b7280;
            font-size: 14px;
        }

        .empty-state a {
            display: inline-block;
            padding: 12px 20px;
            border-radius: 8px;
            background: #1677d2;
            color: #ffffff;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .empty-state a:hover {
            background: #125ca3;
        }

        /* FOOTER */

        .footer {
            margin-top: 15px;
            padding: 35px 15px;
            color: #9ca3af;
            text-align: center;
            font-size: 13px;
        }

        /* TABLET */

        @media (max-width: 1050px) {
            .profile-button {
                display: none;
            }
        }

        /* MOBILE */

        @media (max-width: 900px) {
            .navbar-inner {
                min-height: 66px;
                padding: 0 20px;
                gap: 12px;
            }

            .logo-icon {
                width: 39px;
                height: 39px;
            }

            .logo-icon img {
                width: 33px;
                height: 33px;
            }

            .logo-text {
                font-size: 18px;
            }

            .menu-toggle {
                display: flex;
                margin-left: auto;
            }

            .nav-menu {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                margin: 0;
                padding: 10px 20px 16px;
                background: #ffffff;
                border-top: 1px solid #edf0f4;
                border-bottom: 1px solid #e5e7eb;
                box-shadow: 0 8px 15px rgba(15, 23, 42, 0.08);
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                max-height: calc(100vh - 66px);
                overflow-y: auto;
            }

            .nav-menu.active {
                display: flex;
            }

            .nav-menu a {
                display: block;
                padding: 14px 5px;
                border-bottom: 1px solid #f1f3f5;
                font-size: 14px;
            }

            .nav-menu a:last-child {
                border-bottom: none;
            }

            .nav-menu a.active::after {
                display: none;
            }

            .mobile-only {
                display: block !important;
            }

            .mobile-logout-form {
                display: block;
                width: 100%;
                padding: 10px 5px 0;
            }

            .mobile-logout-form .logout-button {
                width: 100%;
                justify-content: flex-start;
                padding: 12px 0;
                border: 0;
                border-top: 1px solid #f1f3f5;
                border-radius: 0;
                color: #dc3545;
                background: transparent;
                font-size: 14px;
            }

            .nav-right {
                gap: 8px;
                margin-left: 0;
            }

            .profile-button {
                display: none;
            }

            .cart-button {
                width: 40px;
                height: 40px;
            }

            .nav-right > .logout-form {
                display: none;
            }

            .wishlist-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* HP KECIL */

        @media (max-width: 600px) {
            .navbar-inner {
                min-height: 62px;
                padding: 0 13px;
                gap: 8px;
            }

            .logo {
                gap: 7px;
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

            .logo-text {
                font-size: 16px;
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
                font-size: 19px;
            }

            .nav-menu {
                padding-left: 15px;
                padding-right: 15px;
            }

            .main {
                padding: 18px 14px 35px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-heading h1 {
                font-size: 25px;
            }

            .wishlist-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .product-image {
                height: 210px;
            }
        }

        @media (max-width: 380px) {
            .navbar-inner {
                padding: 0 10px;
                gap: 6px;
            }

            .logo {
                gap: 5px;
            }

            .logo-text {
                font-size: 14px;
            }

            .logo-icon {
                width: 33px;
                height: 33px;
            }

            .logo-icon img {
                width: 28px;
                height: 28px;
            }

            .menu-toggle {
                width: 35px;
                height: 35px;
            }

            .cart-button {
                width: 35px;
                height: 35px;
            }
        }
    </style>
</head>

<body>

    <!-- NAVBAR -->

    <header class="navbar">
        <div class="navbar-inner">

            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <?php if ($logoUrl !== ''): ?>
                        <img
                            src="<?= wishlist_e($logoUrl); ?>"
                            alt="<?= wishlist_e($namaToko); ?>"
                        >
                    <?php else: ?>
                        <span>🛒</span>
                    <?php endif; ?>
                </div>

                <div class="logo-text">
                    <?= wishlist_e($namaToko); ?>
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
                <a href="produk.php">Produk</a>
                <a href="wishlist.php" class="active">Wishlist</a>
                <a href="pesanan.php">Pesanan</a>
                <a href="voucher.php">Voucher</a>

                <a href="profil.php" class="mobile-only">
                    Profil Saya
                </a>

                <form method="post" action="../auth/logout.php" class="mobile-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= wishlist_e($csrf_token); ?>">
                    <button type="submit" class="logout-button">
                        Logout
                    </button>
                </form>
            </nav>

            <div class="nav-right">

                <a
                    href="keranjang.php"
                    class="cart-button"
                    title="Keranjang"
                    aria-label="Keranjang"
                >
                    🛒

                    <?php if ($total_keranjang > 0): ?>
                        <span class="cart-badge">
                            <?= $total_keranjang; ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="profil.php" class="profile-button">
                    👤 <?= wishlist_e($nama); ?>
                </a>

                <form method="post" action="../auth/logout.php" class="logout-form">
                    <input type="hidden" name="csrf_token" value="<?= wishlist_e($csrf_token); ?>">
                    <button type="submit" class="logout-button">
                        Logout
                    </button>
                </form>

            </div>
        </div>
    </header>

    <!-- MAIN CONTENT -->

    <main class="main">

        <div class="page-heading">
            <div>
                <div class="eyebrow">
                    Koleksi pilihanmu
                </div>

                <h1>Wishlist Saya</h1>

                <p>
                    Produk yang kamu simpan agar mudah ditemukan kembali.
                </p>
            </div>

            <div class="count">
                <?= count($wishlist); ?> produk favorit
            </div>
        </div>

        <?php if ($pesan !== ''): ?>
            <div class="alert <?= wishlist_e($jenis_pesan); ?>">
                <?= wishlist_e($pesan); ?>
            </div>
        <?php endif; ?>

        <?php if (count($wishlist) > 0): ?>

            <section class="wishlist-grid">

                <?php foreach ($wishlist as $item): ?>

                    <?php
                    $gambar = trim((string) ($item['gambar'] ?? ''));
                    $nama_file_gambar = basename($gambar);

                    $path_gambar = '../uploads/' . $nama_file_gambar;

                    $file_gambar_ada = (
                        $gambar !== '' &&
                        $nama_file_gambar === $gambar &&
                        is_file(__DIR__ . '/../uploads/' . $nama_file_gambar)
                    );
                    ?>

                    <article class="product-card">

                        <div class="product-image">

                            <?php if ($file_gambar_ada): ?>
                                <img
                                    src="<?= wishlist_e($path_gambar); ?>"
                                    alt="<?= wishlist_e($item['nama_barang']); ?>"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <div class="placeholder">
                                    📦
                                    <br>
                                    Gambar tidak tersedia
                                </div>
                            <?php endif; ?>

                        </div>

                        <div class="product-body">

                            <?php if (!empty($item['nama_kategori'])): ?>
                                <span class="category">
                                    <?= wishlist_e($item['nama_kategori']); ?>
                                </span>
                            <?php endif; ?>

                            <h2 class="product-name">
                                <?= wishlist_e($item['nama_barang']); ?>
                            </h2>

                            <?php if (!empty($item['kode_barang'])): ?>
                                <div class="product-code">
                                    Kode: <?= wishlist_e($item['kode_barang']); ?>
                                </div>
                            <?php endif; ?>

                            <div class="price">
                                <?= rupiah($item['harga_jual']); ?>
                            </div>

                            <div class="stock">
                                <?php if ((int) $item['stok'] > 0): ?>
                                    Stok tersedia:
                                    <?= (int) $item['stok']; ?>
                                    <?= wishlist_e($item['satuan']); ?>
                                <?php else: ?>
                                    Stok sedang habis
                                <?php endif; ?>
                            </div>

                            <div class="actions">

                                <?php if ((int) $item['stok'] > 0): ?>
                                    <button
                                        type="button"
                                        class="btn btn-cart"
                                        data-id-barang="<?= (int) $item['id_barang']; ?>"
                                        onclick="tambahKeKeranjang(this)"
                                    >
                                        🛒 Masukkan ke Keranjang
                                    </button>
                                <?php else: ?>
                                    <span class="btn btn-disabled">
                                        Stok Habis
                                    </span>
                                <?php endif; ?>

                                <form
                                    method="post"
                                    onsubmit="return confirm('Hapus produk ini dari Wishlist?');"
                                    style="display:flex;flex:0 0 auto"
                                >
                                    <input type="hidden" name="aksi" value="hapus">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= wishlist_e($csrf_token); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_wishlist"
                                        value="<?= (int) $item['id_wishlist']; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn btn-remove"
                                        title="Hapus dari Wishlist"
                                        aria-label="Hapus dari Wishlist"
                                    >
                                        Hapus
                                    </button>
                                </form>

                            </div>
                        </div>
                    </article>

                <?php endforeach; ?>

            </section>

        <?php else: ?>

            <section class="empty-state">
                <div class="empty-icon">♡</div>

                <h2>Wishlist kamu masih kosong</h2>

                <p>
                    Yuk, temukan produk favorit dan simpan dengan menekan ikon hati.
                </p>

                <a href="produk.php">
                    Jelajahi Produk
                </a>
            </section>

        <?php endif; ?>

    </main>

    <!-- FOOTER -->

    <footer class="footer">
        © <?= date('Y'); ?> <?= wishlist_e($namaToko); ?>. Semua hak dilindungi.
    </footer>

    <!-- JAVASCRIPT -->

    <script>
        const menuToggle = document.getElementById('menuToggle');
        const navMenu = document.getElementById('navMenu');

        const csrfToken = <?= json_encode(
            $csrf_token,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        ); ?>;

        // NAVBAR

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

        // TAMBAH KE KERANJANG

        async function tambahKeKeranjang(button) {
            const idBarang = button.dataset.idBarang;

            if (!idBarang) {
                alert('ID produk tidak valid.');
                return;
            }

            const teksAwal = button.textContent;

            button.disabled = true;
            button.textContent = 'Menambahkan...';

            try {
                const formData = new FormData();

                formData.append('id_barang', idBarang);
                formData.append('csrf_token', csrfToken);

                const response = await fetch('tambah_keranjang.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                let data;

                try {
                    data = await response.json();
                } catch (error) {
                    throw new Error(
                        'Respons server tidak valid. Silakan coba kembali.'
                    );
                }

                if (!response.ok || !data || data.success !== true) {
                    throw new Error(
                        data && data.message
                            ? data.message
                            : 'Produk gagal ditambahkan ke keranjang.'
                    );
                }

                alert(
                    data.message ||
                    'Produk berhasil ditambahkan ke keranjang.'
                );

                window.location.reload();

            } catch (error) {
                alert(
                    error.message ||
                    'Terjadi kesalahan saat menambahkan produk ke keranjang.'
                );

                button.disabled = false;
                button.textContent = teksAwal;
            }
        }
    </script>

</body>
</html>
