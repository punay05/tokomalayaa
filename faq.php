
<?php
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/pengaturan_toko.php';

date_default_timezone_set('Asia/Jakarta');

// ========================================
// HELPER
// ========================================
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dashboard_url_faq($role): string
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

/**
 * Menyiapkan URL aset dari Pengaturan Toko.
 * Mendukung URL eksternal HTTPS dan path relatif dari folder utama.
 * Menambahkan versi file agar perubahan aset tidak tertahan cache.
 */
function aset_url_faq(string $path, string $fallback = ''): string
{
    $path = trim($path);

    if ($path === '') {
        $path = $fallback;
    }

    if ($path === '') {
        return '';
    }

    // Tolak skema URL yang tidak aman.
    if (preg_match('/^(javascript|data|vbscript):/i', $path)) {
        return '';
    }

    // URL eksternal hanya menerima HTTP/HTTPS.
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    // Bersihkan awalan relatif.
    $path = preg_replace('#^(\./)+#', '', $path);

    // Path absolut dari root website.
    if (str_starts_with($path, '/')) {
        $url = $path;
        $filePath = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\') . $path;
    } else {
        $url = $path;
        $filePath = __DIR__ . DIRECTORY_SEPARATOR .
            str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    // Cache busting berdasarkan waktu perubahan file.
    if (is_file($filePath)) {
        $separator = str_contains($url, '?') ? '&' : '?';
        $url .= $separator . 'v=' . filemtime($filePath);
    }

    return $url;
}

// ========================================
// DATA LOGIN
// ========================================
$is_login = isset($_SESSION['id_user']);
$nama = $_SESSION['nama'] ?? '';
$role = $_SESSION['role'] ?? '';

// ========================================
// PENGATURAN TOKO
// ========================================
$pengaturanToko = ambilPengaturanToko($conn);

$nama_toko = trim((string)($pengaturanToko['nama_toko'] ?? ''));
$nama_toko = $nama_toko !== '' ? $nama_toko : 'Toko Malaya';

$tagline_toko = trim((string)($pengaturanToko['tagline'] ?? ''));
$deskripsi_toko = trim((string)($pengaturanToko['deskripsi'] ?? ''));

$logo_toko = trim((string)($pengaturanToko['logo'] ?? ''));
$logo_toko = aset_url_faq($logo_toko, 'assets/SembakoKu (3).png');

// PERBAIKAN: gunakan variabel favicon_toko secara konsisten.
$favicon_toko = trim((string)($pengaturanToko['favicon'] ?? ''));

$favicon_fallback = 'assets/SembakoKu (3).png';
$favicon_url = aset_url_faq($favicon_toko, $favicon_fallback);

// Tentukan MIME favicon berdasarkan ekstensi.
$favicon_ext = strtolower(pathinfo(
    parse_url($favicon_url, PHP_URL_PATH) ?? '',
    PATHINFO_EXTENSION
));

$favicon_mime = match ($favicon_ext) {
    'png' => 'image/png',
    'svg' => 'image/svg+xml',
    'gif' => 'image/gif',
    'jpg', 'jpeg' => 'image/jpeg',
    'ico' => 'image/x-icon',
    'webp' => 'image/webp',
    default => 'image/png'
};

$alamat_toko = trim((string)($pengaturanToko['alamat'] ?? ''));
$telepon_toko = trim((string)($pengaturanToko['telepon'] ?? ''));
$email_toko = trim((string)($pengaturanToko['email'] ?? ''));
$whatsapp_toko = trim((string)($pengaturanToko['whatsapp'] ?? ''));

// Bersihkan nomor WhatsApp.
$nomor_whatsapp = preg_replace('/[^0-9]/', '', $whatsapp_toko);

if ($nomor_whatsapp !== '' && str_starts_with($nomor_whatsapp, '0')) {
    $nomor_whatsapp = '62' . substr($nomor_whatsapp, 1);
}

$deskripsi_meta = $deskripsi_toko !== ''
    ? $deskripsi_toko
    : 'Temukan jawaban atas pertanyaan seputar layanan dan proses belanja di ' . $nama_toko . '.';

$deskripsi_footer = $deskripsi_toko !== ''
    ? $deskripsi_toko
    : $nama_toko . ' menyediakan berbagai kebutuhan sehari-hari dengan pengalaman belanja yang praktis, mudah, dan nyaman.';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>FAQ - Pertanyaan Umum | <?= e($nama_toko); ?></title>
    <meta name="description" content="<?= e($deskripsi_meta); ?>">

    <!-- FAVICON DINAMIS DARI PENGATURAN TOKO -->
    <?php if ($favicon_url !== ''): ?>
        <link
            rel="icon"
            href="<?= e($favicon_url); ?>"
            type="<?= e($favicon_mime); ?>"
        >
        <link
            rel="shortcut icon"
            href="<?= e($favicon_url); ?>"
            type="<?= e($favicon_mime); ?>"
        >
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
            background: #f6f8fb;
            color: #1f2937;
            line-height: 1.7;
        }

        body.menu-open {
            overflow: hidden;
        }

        a {
            text-decoration: none;
        }

        /* NAVBAR */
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
            min-height: 72px;
            margin: auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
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
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 24px;
        }

        .nav-menu a {
            color: #4b5563;
            font-size: 14px;
            font-weight: 400;
            transition: .2s;
            white-space: nowrap;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            color: #1677d2;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .user-name {
            max-width: 130px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 17px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            transition: .2s;
            cursor: pointer;
            font-family: inherit;
        }

        .btn-login {
            color: #1677d2;
            border: 1px solid #1677d2;
            background: #fff;
        }

        .btn-login:hover {
            background: #eff6ff;
        }

        .btn-primary {
            background: #1677d2;
            color: #fff;
            border: 1px solid #1677d2;
        }

        .btn-primary:hover {
            background: #105fae;
        }

        .btn-logout {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #e5e7eb;
        }

        .btn-logout:hover {
            background: #fee2e2;
            color: #b91c1c;
        }

        .logout-form {
            display: inline-flex;
            margin: 0;
        }

        /* HERO */
        .hero {
            background:
                linear-gradient(
                    110deg,
                    rgba(13, 48, 83, .96),
                    rgba(22, 119, 210, .87)
                ),
                url('assets/toko1.jpg') center/cover no-repeat;
            color: #fff;
            padding: 75px 6%;
        }

        .hero-inner {
            max-width: 1100px;
            margin: auto;
            text-align: center;
        }

        .eyebrow {
            display: inline-block;
            padding: 7px 14px;
            border: 1px solid rgba(255,255,255,.35);
            border-radius: 30px;
            background: rgba(255,255,255,.10);
            font-size: 12px;
            font-weight: 700;
        }

        .hero h1 {
            margin: 18px 0 10px;
            font-size: clamp(32px, 5vw, 45px);
            line-height: 1.2;
        }

        .hero p {
            max-width: 620px;
            margin: auto;
            color: #e7f1fb;
            font-size: 15px;
        }

        /* FAQ MAIN */
        .faq-section {
            max-width: 950px;
            margin: auto;
            padding: 65px 24px 75px;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 35px;
        }

        .section-label {
            color: #1677d2;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .section-heading h2 {
            margin: 9px 0;
            color: #153b63;
            font-size: 30px;
        }

        .section-heading p {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        /* SEARCH */
        .faq-search {
            position: relative;
            margin-bottom: 28px;
        }

        .faq-search input {
            width: 100%;
            padding: 15px 18px 15px 45px;
            border: 1px solid #dce4ed;
            border-radius: 10px;
            outline: none;
            background: #fff;
            color: #334155;
            font-size: 14px;
            transition: .2s;
        }

        .faq-search input:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22,119,210,.10);
        }

        .search-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 18px;
        }

        /* CATEGORY */
        .faq-category {
            margin-bottom: 27px;
        }

        .category-title {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 13px;
            color: #153b63;
            font-size: 17px;
            font-weight: 700;
        }

        .category-icon {
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            background: #e7f2ff;
            color: #1677d2;
            border-radius: 9px;
            font-size: 17px;
        }

        /* ACCORDION */
        .faq-item {
            margin-bottom: 10px;
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 10px;
            overflow: hidden;
            transition: .2s;
        }

        .faq-item:hover {
            border-color: #bfd8f2;
        }

        .faq-question {
            width: 100%;
            padding: 17px 19px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            border: none;
            background: transparent;
            color: #153b63;
            text-align: left;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }

        .faq-question:hover {
            color: #1677d2;
        }

        .faq-arrow {
            flex-shrink: 0;
            width: 25px;
            height: 25px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #f1f6fc;
            color: #1677d2;
            font-size: 16px;
            transition: transform .25s;
        }

        .faq-item.open .faq-arrow {
            transform: rotate(180deg);
            background: #e7f2ff;
        }

        .faq-answer {
            display: none;
            padding: 0 19px 17px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.8;
        }

        .faq-item.open .faq-answer {
            display: block;
        }

        .faq-answer p {
            margin: 0 0 10px;
        }

        .faq-answer p:last-child {
            margin-bottom: 0;
        }

        .faq-answer a {
            color: #1677d2;
            font-weight: 600;
        }

        .faq-answer a:hover {
            text-decoration: underline;
        }

        /* EMPTY SEARCH */
        .no-result {
            display: none;
            padding: 35px 20px;
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 10px;
            text-align: center;
            color: #64748b;
            font-size: 14px;
        }

        .no-result.show {
            display: block;
        }

        /* CONTACT CTA */
        .contact-section {
            max-width: 950px;
            margin: 0 auto 70px;
            padding: 0 24px;
        }

        .contact-box {
            padding: 35px;
            border-radius: 15px;
            background: linear-gradient(110deg, #153b63, #1677d2);
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
        }

        .contact-box h2 {
            margin: 0 0 7px;
            color: white;
            font-size: 23px;
        }

        .contact-box p {
            margin: 0;
            color: #e5f1ff;
            font-size: 13px;
        }

        .contact-button {
            flex-shrink: 0;
            display: inline-flex;
            padding: 12px 18px;
            border-radius: 8px;
            background: white;
            color: #145b9e;
            font-size: 13px;
            font-weight: 700;
        }

        .contact-button:hover {
            background: #eaf4ff;
        }

        /* FOOTER */
        footer {
            background: #102f4e;
            color: #dbe8f5;
            padding: 42px 6% 20px;
        }

        .footer-content {
            max-width: 1200px;
            margin: auto auto 30px;
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 50px;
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
            overflow-wrap: anywhere;
        }

        .footer-links,
        .footer-contact {
            display: flex;
            flex-direction: column;
            gap: 11px;
        }

        .footer-links a,
        .footer-contact a {
            color: #cbd5e1;
            font-size: 13px;
            transition: .2s;
            overflow-wrap: anywhere;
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

        /* RESPONSIVE */
        @media (max-width: 800px) {
            .navbar-inner {
                flex-wrap: wrap;
                padding: 12px 0;
                gap: 12px;
            }

            .nav-menu {
                order: 3;
                width: 100%;
                justify-content: center;
                gap: 22px;
                padding: 8px 0 3px;
                flex-wrap: wrap;
            }

            .nav-right {
                margin-left: auto;
            }

            .footer-content {
                grid-template-columns: 1fr 1fr;
                gap: 30px;
            }

            .footer-about {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 520px) {
            .navbar {
                padding: 0 4%;
            }

            .brand-name {
                font-size: 18px;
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

            .btn {
                padding: 9px 12px;
                font-size: 12px;
            }

            .hero {
                padding: 55px 6%;
            }

            .hero p {
                font-size: 13px;
            }

            .faq-section {
                padding: 48px 16px;
            }

            .section-heading h2 {
                font-size: 25px;
            }

            .faq-question {
                padding: 15px;
                font-size: 13px;
            }

            .faq-answer {
                padding: 0 15px 15px;
            }

            .contact-section {
                padding: 0 16px;
                margin-bottom: 50px;
            }

            .contact-box {
                padding: 25px 20px;
                flex-direction: column;
                align-items: flex-start;
            }

            .contact-box h2 {
                font-size: 20px;
            }

            .footer-content {
                grid-template-columns: 1fr;
                gap: 25px;
            }

            .footer-about {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<!-- NAVBAR -->
<nav class="navbar">
    <div class="navbar-inner">

        <a href="index.php" class="brand">
            <img
                src="<?= e($logo_toko); ?>"
                alt="Logo <?= e($nama_toko); ?>"
                class="brand-logo"
            >
            <span class="brand-name"><?= e($nama_toko); ?></span>
        </a>

        <div class="nav-menu">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="nav-right">

            <?php if (!$is_login): ?>

                <a href="auth/login.php" class="btn btn-login">Login</a>
                <a href="auth/register.php" class="btn btn-primary">Daftar</a>

            <?php else: ?>

                <span class="user-name">Halo, <?= e($nama); ?></span>

                <a
                    href="<?= e(dashboard_url_faq($role)); ?>"
                    class="btn btn-primary"
                >
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST" class="logout-form">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e(csrf_token()); ?>"
                    >
                    <button type="submit" class="btn btn-logout">Logout</button>
                </form>

            <?php endif; ?>

        </div>
    </div>
</nav>

<!-- HERO -->
<header class="hero">
    <div class="hero-inner">

        <span class="eyebrow">
            PUSAT BANTUAN <?= e(mb_strtoupper($nama_toko, 'UTF-8')); ?>
        </span>

        <h1>Frequently Asked Questions</h1>

        <p>
            Temukan jawaban dari pertanyaan yang sering diajukan
            mengenai layanan dan proses belanja di <?= e($nama_toko); ?>.
        </p>

        <?php if ($tagline_toko !== ''): ?>
            <p style="margin-top:12px;font-weight:600;">
                <?= e($tagline_toko); ?>
            </p>
        <?php endif; ?>

    </div>
</header>

<main>

<section class="faq-section">

    <div class="section-heading">
        <span class="section-label">Bantuan Pelanggan</span>

        <h2>Ada yang ingin kamu tanyakan?</h2>

        <p>
            Cari pertanyaan atau pilih kategori di bawah
            untuk menemukan informasi yang kamu butuhkan.
        </p>
    </div>

    <div class="faq-search">
        <span class="search-icon">⌕</span>
        <input
            type="text"
            id="faqSearch"
            placeholder="Cari pertanyaan di sini..."
            autocomplete="off"
            aria-label="Cari pertanyaan FAQ"
        >
    </div>

    <!-- KATEGORI 1 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">👤</span>
            Akun Pelanggan
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara membuat akun di <?= e($nama_toko); ?>?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Kamu dapat membuat akun melalui halaman Daftar.
                    Isi informasi yang diminta pada formulir pendaftaran,
                    kemudian ikuti proses yang tersedia sampai akun berhasil dibuat.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara login ke akun saya?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Klik tombol Login pada bagian atas website.
                    Masukkan informasi akun yang sudah didaftarkan,
                    kemudian tekan tombol Login untuk masuk.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Apakah saya harus memiliki akun untuk berbelanja?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Untuk melakukan pemesanan dan melihat riwayat pesanan,
                    pelanggan perlu masuk menggunakan akun yang terdaftar
                    di <?= e($nama_toko); ?>.
                </p>
            </div>
        </div>

    </div>

    <!-- KATEGORI 2 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">🛒</span>
            Produk dan Pemesanan
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara melihat produk yang tersedia?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Kamu dapat membuka bagian Produk pada halaman Beranda
                    untuk melihat berbagai kebutuhan yang tersedia di
                    <?= e($nama_toko); ?>. Pilih produk untuk melihat informasi
                    lebih lanjut.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara melakukan pemesanan?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Login terlebih dahulu ke akun pelanggan.
                    Pilih produk yang diinginkan, masukkan ke keranjang,
                    kemudian lanjutkan ke proses checkout.
                    Lengkapi informasi pesanan dan ikuti instruksi
                    yang tersedia sampai pesanan berhasil dibuat.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara mengetahui status pesanan?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Kamu dapat melihat perkembangan pesanan melalui
                    menu Pesanan pada dashboard pelanggan.
                    Di sana tersedia informasi status dan riwayat
                    pesanan yang pernah dilakukan.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Apakah saya bisa melihat riwayat pesanan?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Bisa. Masuk ke akun pelanggan, kemudian buka
                    menu Pesanan. Kamu dapat melihat daftar pesanan
                    dan detail pesanan yang sudah dilakukan.
                </p>
            </div>
        </div>

    </div>

    <!-- KATEGORI 3 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">💳</span>
            Pembayaran
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Metode pembayaran apa saja yang tersedia?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Metode pembayaran yang tersedia dapat dilihat
                    pada halaman checkout. Pilihan pembayaran
                    mengikuti metode yang sedang disediakan oleh
                    <?= e($nama_toko); ?>.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana jika pembayaran saya mengalami kendala?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Periksa kembali informasi pembayaran dan status
                    pesanan kamu. Jika kendala masih terjadi,
                    silakan hubungi <?= e($nama_toko); ?> melalui informasi
                    kontak yang tersedia.
                </p>
            </div>
        </div>

    </div>

    <!-- KATEGORI 4 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">🚚</span>
            Pengiriman Pesanan
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara mengetahui alamat pengiriman?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Alamat pengiriman dapat dilihat dan diperiksa
                    pada halaman checkout sebelum pesanan dibuat.
                    Pastikan alamat yang dimasukkan sudah benar.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Apa yang harus dilakukan jika pesanan belum diterima?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Periksa terlebih dahulu status pesanan melalui
                    menu Pesanan. Jika terdapat kendala atau pesanan
                    belum diterima, hubungi pihak <?= e($nama_toko); ?>
                    untuk mendapatkan informasi lebih lanjut.
                </p>
            </div>
        </div>

    </div>

    <!-- KATEGORI 5 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">⭐</span>
            Rating dan Ulasan
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Bagaimana cara memberikan ulasan produk?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Setelah pesanan berstatus Selesai, buka menu
                    Pesanan pada dashboard pelanggan.
                    Pilih pesanan yang ingin diberikan ulasan,
                    kemudian klik tombol Beri Ulasan.
                    Selanjutnya kamu dapat memberikan rating
                    bintang dan menuliskan komentar.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Di mana saya bisa melihat ulasan pelanggan?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Kamu dapat melihat kumpulan ulasan pelanggan
                    melalui halaman Ulasan atau Testimoni yang
                    tersedia pada website <?= e($nama_toko); ?>.
                </p>
                <p>
                    Halaman tersebut menampilkan pengalaman
                    pelanggan yang telah memberikan rating
                    dan komentar.
                </p>
            </div>
        </div>

    </div>

    <!-- KATEGORI 6 -->
    <div class="faq-category">

        <div class="category-title">
            <span class="category-icon">📋</span>
            Peraturan Toko
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Di mana saya dapat membaca peraturan toko?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Informasi mengenai ketentuan penggunaan layanan,
                    pemesanan, pembayaran, dan ketentuan lainnya dapat
                    dibaca melalui halaman
                    <a href="syarat_ketentuan.php">Syarat dan Ketentuan</a>.
                </p>
            </div>
        </div>

        <div class="faq-item">
            <button class="faq-question" type="button" aria-expanded="false">
                Apakah pelanggan perlu memahami syarat dan ketentuan?
                <span class="faq-arrow">⌄</span>
            </button>
            <div class="faq-answer">
                <p>
                    Ya. Pelanggan disarankan membaca dan memahami
                    syarat dan ketentuan sebelum menggunakan layanan
                    serta melakukan pemesanan di <?= e($nama_toko); ?>.
                </p>
                <p>
                    Silakan kunjungi halaman
                    <a href="syarat_ketentuan.php">Syarat dan Ketentuan</a>
                    untuk membaca informasi selengkapnya.
                </p>
            </div>
        </div>

    </div>

    <div class="no-result" id="noResult">
        <div style="font-size:35px;margin-bottom:10px;">🔎</div>
        <strong>Pertanyaan tidak ditemukan</strong>
        <p>Coba gunakan kata kunci yang berbeda.</p>
    </div>

</section>

<!-- CONTACT CTA -->
<section class="contact-section">
    <div class="contact-box">

        <div>
            <h2>Masih punya pertanyaan?</h2>
            <p>
                Jika belum menemukan jawaban yang kamu cari,
                silakan hubungi kami melalui informasi kontak
                <?= e($nama_toko); ?>.
            </p>
        </div>

        <?php if ($nomor_whatsapp !== ''): ?>
            <a
                href="https://wa.me/<?= e($nomor_whatsapp); ?>"
                class="contact-button"
                target="_blank"
                rel="noopener noreferrer"
            >
                Hubungi Kami
            </a>
        <?php endif; ?>

    </div>
</section>

</main>

<!-- FOOTER -->
<footer>

    <div class="footer-content">

        <div class="footer-about">
            <h3><?= e($nama_toko); ?></h3>
            <p><?= e($deskripsi_footer); ?></p>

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

                <?php if ($whatsapp_toko !== '' && $nomor_whatsapp !== ''): ?>
                    <a
                        href="https://wa.me/<?= e($nomor_whatsapp); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        💬 WhatsApp: <?= e($whatsapp_toko); ?>
                    </a>
                <?php endif; ?>

                <?php if (
                    $alamat_toko === '' &&
                    $telepon_toko === '' &&
                    $email_toko === '' &&
                    $whatsapp_toko === ''
                ): ?>
                    <p>Informasi kontak belum diatur.</p>
                <?php endif; ?>

            </div>
        </div>

    </div>

    <div class="footer-bottom">
        © <?= date('Y'); ?> <?= e($nama_toko); ?>.
        Semua hak dilindungi.
    </div>

</footer>

<!-- JAVASCRIPT FAQ -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    // ACCORDION
    const faqItems = document.querySelectorAll('.faq-item');

    faqItems.forEach(function (item) {
        const button = item.querySelector('.faq-question');

        button.addEventListener('click', function () {
            const isOpen = item.classList.contains('open');

            faqItems.forEach(function (otherItem) {
                otherItem.classList.remove('open');

                const otherButton = otherItem.querySelector('.faq-question');

                if (otherButton) {
                    otherButton.setAttribute('aria-expanded', 'false');
                }
            });

            if (!isOpen) {
                item.classList.add('open');
                button.setAttribute('aria-expanded', 'true');
            }
        });
    });

    // SEARCH FAQ
    const searchInput = document.getElementById('faqSearch');
    const noResult = document.getElementById('noResult');
    const categories = document.querySelectorAll('.faq-category');

    if (searchInput && noResult) {
        searchInput.addEventListener('input', function () {

            const keyword = this.value.toLowerCase().trim();
            let totalFound = 0;

            categories.forEach(function (category) {

                const items = category.querySelectorAll('.faq-item');
                let categoryFound = 0;

                items.forEach(function (item) {

                    const question = item.querySelector('.faq-question')
                        .innerText.toLowerCase();

                    const answer = item.querySelector('.faq-answer')
                        .innerText.toLowerCase();

                    const match =
                        question.includes(keyword) ||
                        answer.includes(keyword);

                    item.style.display = match ? 'block' : 'none';

                    if (match) {
                        categoryFound++;
                        totalFound++;
                    } else {
                        item.classList.remove('open');

                        const button = item.querySelector('.faq-question');

                        if (button) {
                            button.setAttribute('aria-expanded', 'false');
                        }
                    }
                });

                category.style.display =
                    categoryFound > 0 ? 'block' : 'none';
            });

            noResult.classList.toggle('show', totalFound === 0);
        });
    }

});
</script>

</body>
</html>
