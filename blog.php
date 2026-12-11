
<?php
// ========================================
// SECURITY, DATABASE, PENGATURAN TOKO
// ========================================
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/pengaturan_toko.php';

date_default_timezone_set('Asia/Jakarta');

// ========================================
// HELPER
// ========================================
function blog_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function blog_dashboard_url(string $role): string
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

function blog_asset_url($path, string $fallback): string
{
    $path = trim((string)($path ?? ''));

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

// ========================================
// DATA SESSION
// ========================================
$namaUser = $_SESSION['nama'] ?? '';
$roleUser = $_SESSION['role'] ?? '';
$isLogin = isset($_SESSION['id_user']);
$id_user = (int)($_SESSION['id_user'] ?? 0);

$isPelanggan = $isLogin && $roleUser === 'pelanggan';

// ========================================
// PENGATURAN TOKO
// ========================================
$pengaturanToko = ambilPengaturanToko($conn);

$namaToko = trim($pengaturanToko['nama_toko'] ?? '');
$namaToko = $namaToko !== '' ? $namaToko : 'Toko Malaya';

$taglineToko = trim($pengaturanToko['tagline'] ?? '');
$deskripsiToko = trim($pengaturanToko['deskripsi'] ?? '');

$emailToko = trim($pengaturanToko['email'] ?? '');
$teleponToko = trim($pengaturanToko['telepon'] ?? '');
$whatsappToko = trim($pengaturanToko['whatsapp'] ?? '');
$alamatToko = trim($pengaturanToko['alamat'] ?? '');

$logoToko = blog_asset_url(
    $pengaturanToko['logo'] ?? '',
    'assets/SembakoKu (3).png'
);

$faviconToko = blog_asset_url(
    $pengaturanToko['favicon'] ?? '',
    $logoToko
);

if ($deskripsiToko === '') {
    $deskripsiToko = $namaToko . ' menyediakan berbagai kebutuhan sehari-hari untuk pengalaman belanja yang praktis dan nyaman.';
}

if ($emailToko === '') {
    $emailToko = 'sembako@tokomalaya';
}

if ($teleponToko === '') {
    $teleponToko = '088590043576';
}

if ($alamatToko === '') {
    $alamatToko = 'Kampung Tengah, DKI Jakarta';
}

// ========================================
// CSRF TOKEN
// ========================================
$csrfToken = csrf_token();

// ========================================
// JUMLAH KERANJANG PELANGGAN
// ========================================
$total_keranjang = 0;

if ($isPelanggan && $id_user > 0) {
    $stmtKeranjang = mysqli_prepare(
        $conn,
        "SELECT COALESCE(SUM(jumlah), 0) AS total
         FROM keranjang
         WHERE id_user = ?"
    );

    if ($stmtKeranjang) {
        mysqli_stmt_bind_param($stmtKeranjang, 'i', $id_user);

        if (mysqli_stmt_execute($stmtKeranjang)) {
            $hasilKeranjang = mysqli_stmt_get_result($stmtKeranjang);

            if ($hasilKeranjang) {
                $dataKeranjang = mysqli_fetch_assoc($hasilKeranjang);
                $total_keranjang = (int)($dataKeranjang['total'] ?? 0);
            }
        }

        mysqli_stmt_close($stmtKeranjang);
    }
}

// ========================================
// DATA BLOG
// ========================================
$kolomTersedia = [];

$cekKolom = mysqli_query($conn, "SHOW COLUMNS FROM blog");

if ($cekKolom) {
    while ($kolom = mysqli_fetch_assoc($cekKolom)) {
        $kolomTersedia[] = $kolom['Field'];
    }

    mysqli_free_result($cekKolom);
}

// Pilih kolom tanggal yang memang tersedia.
if (in_array('published_at', $kolomTersedia, true)) {
    $kolomTanggal = 'published_at';
} elseif (in_array('created_at', $kolomTersedia, true)) {
    $kolomTanggal = 'created_at';
} elseif (in_array('tanggal_dibuat', $kolomTersedia, true)) {
    $kolomTanggal = 'tanggal_dibuat';
} else {
    $kolomTanggal = null;
}

$keyword = trim($_GET['q'] ?? '');
$keyword = mb_substr($keyword, 0, 100, 'UTF-8');

$artikel = [];
$errorArtikel = false;

// Pastikan kolom penting tersedia sebelum query.
$kolomWajib = [
    'id_blog',
    'judul',
    'kategori',
    'ringkasan',
    'gambar',
    'status'
];

$strukturValid = true;

foreach ($kolomWajib as $kolomWajibItem) {
    if (!in_array($kolomWajibItem, $kolomTersedia, true)) {
        $strukturValid = false;
        break;
    }
}

if ($strukturValid) {
    $kolomTanggalSQL = $kolomTanggal
        ? "`{$kolomTanggal}`"
        : "NULL";

    $sql = "
        SELECT
            id_blog,
            judul,
            kategori,
            ringkasan,
            gambar,
            status,
            {$kolomTanggalSQL} AS tanggal_tampil
        FROM blog
        WHERE status = 'published'
    ";

    if ($keyword !== '') {
        $sql .= "
            AND (
                judul LIKE ?
                OR ringkasan LIKE ?
                OR kategori LIKE ?
            )
        ";
    }

    $sql .= "
        ORDER BY tanggal_tampil DESC, id_blog DESC
    ";

    if ($keyword !== '') {
        $stmtBlog = mysqli_prepare($conn, $sql);

        if ($stmtBlog) {
            $cari = '%' . $keyword . '%';

            mysqli_stmt_bind_param(
                $stmtBlog,
                'sss',
                $cari,
                $cari,
                $cari
            );

            if (mysqli_stmt_execute($stmtBlog)) {
                $hasilBlog = mysqli_stmt_get_result($stmtBlog);

                if ($hasilBlog) {
                    $artikel = mysqli_fetch_all($hasilBlog, MYSQLI_ASSOC);
                    mysqli_free_result($hasilBlog);
                } else {
                    $errorArtikel = true;
                }
            } else {
                $errorArtikel = true;
            }

            mysqli_stmt_close($stmtBlog);
        } else {
            $errorArtikel = true;
        }
    } else {
        $hasilBlog = mysqli_query($conn, $sql);

        if ($hasilBlog) {
            $artikel = mysqli_fetch_all($hasilBlog, MYSQLI_ASSOC);
            mysqli_free_result($hasilBlog);
        } else {
            $errorArtikel = true;
        }
    }
} else {
    $errorArtikel = true;
}

$totalArtikel = count($artikel);

// ========================================
// URL WHATSAPP
// ========================================
$nomorWhatsapp = preg_replace('/\D+/', '', $whatsappToko);
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Blog & Berita - <?= blog_e($namaToko); ?></title>

<meta
    name="description"
    content="<?= blog_e('Blog dan berita terbaru dari ' . $namaToko . '. ' . $deskripsiToko); ?>"
>

<link
    rel="icon"
    href="<?= blog_e($faviconToko); ?>"
>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
>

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
    text-decoration: none;
    color: inherit;
}

button,
input {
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
.nav-account button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 14px;
    border-radius: 7px;
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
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
    border: 1px solid var(--blue);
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

.nav-account form,
.mobile-account form,
.customer-logout-form,
.customer-mobile-logout-form {
    margin: 0;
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
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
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
    justify-content: space-between;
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
    overflow: hidden;
}

.customer-logo-icon img {
    width: 42px;
    height: 42px;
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

.customer-nav-menu a.active::after {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: 17px;
    height: 2px;
    background: var(--blue);
    border-radius: 2px;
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

.customer-cart-badge {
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
    color: #fff;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.customer-profile-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 12px;
    background: #f8fafc;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    color: #374151;
    font-size: 12px;
    font-weight: 600;
}

.customer-profile-button:hover {
    border-color: var(--blue);
    color: var(--blue);
}

.customer-logout-button {
    padding: 10px 13px;
    background: #fff;
    border: 1px solid #dbe3ec;
    border-radius: 9px;
    color: #6b7280;
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.customer-logout-button:hover {
    background: #fff5f5;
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
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.customer-mobile-menu .mobile-profile {
    background: #f1f6fc;
    color: var(--blue);
}

.customer-mobile-menu .mobile-logout {
    background: #fff5f5;
    color: #dc3545;
    border: 0;
}

/* ========================================
   KONTEN BLOG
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
    content: '📰';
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

.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin: 0 0 18px;
}

.toolbar h2 {
    font-size: 17px;
    color: var(--navy);
    margin: 0;
}

.count {
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
}

.search {
    display: flex;
    gap: 7px;
    width: min(340px,100%);
}

.search input {
    flex: 1;
    min-width: 0;
    border: 1px solid #dce5ef;
    background: #fff;
    border-radius: 9px;
    padding: 10px 12px;
    font-size: 11px;
    outline: none;
}

.search input:focus {
    border-color: #8bb9e8;
}

.search button {
    border: 0;
    border-radius: 9px;
    background: var(--blue);
    color: #fff;
    padding: 0 14px;
    cursor: pointer;
}

.grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 19px;
}

.card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 14px;
    overflow: hidden;
    transition: transform .2s,box-shadow .2s;
}

.card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(31,61,93,.08);
}

.cover {
    height: 190px;
    background: #edf2f7;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    color: #a0aec0;
}

.cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.cover i {
    font-size: 35px;
}

.card-body {
    padding: 17px;
}

.category {
    display: inline-block;
    background: #edf5ff;
    color: var(--blue);
    border-radius: 20px;
    padding: 5px 9px;
    font-size: 9px;
    font-weight: 700;
}

.card h3 {
    font-size: 14px;
    line-height: 1.55;
    color: #263b55;
    margin: 11px 0 7px;
}

.excerpt {
    font-size: 11px;
    line-height: 1.75;
    color: #718096;
    margin: 0 0 13px;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
    min-height: 58px;
}

.card-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    border-top: 1px solid #f0f2f5;
    padding-top: 12px;
    color: #94a3b8;
    font-size: 9px;
}

.read-more {
    color: var(--blue);
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.empty {
    background: #fff;
    border: 1px dashed #d7e0ea;
    border-radius: 13px;
    padding: 48px 15px;
    text-align: center;
    color: #94a3b8;
    grid-column: 1/-1;
}

.empty i {
    font-size: 30px;
    margin-bottom: 12px;
    color: #c1ccd8;
}

.empty strong {
    display: block;
    color: #52657a;
    font-size: 13px;
    margin-bottom: 5px;
}

.clear-search {
    font-size: 10px;
    color: #64748b;
    white-space: nowrap;
    align-self: center;
}

/* ========================================
   FOOTER
======================================== */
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
@media (max-width: 1050px) {
    .customer-profile-button {
        display: none;
    }
}

@media (max-width: 950px) {
    .navbar {
        padding: 0 20px;
    }

    .nav-links,
    .nav-account {
        display: none;
    }

    .mobile-menu-toggle {
        display: flex;
    }

    .customer-navbar-inner {
        padding: 0 20px;
    }

    .customer-nav-menu {
        display: none;
    }

    .customer-profile-button {
        display: none;
    }

    .customer-mobile-toggle {
        display: flex;
    }

    .grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media (max-width: 768px) {
    .footer-content {
        grid-template-columns: 1fr;
        gap: 25px;
    }
}

@media (max-width: 600px) {
    .navbar-inner {
        height: 66px;
    }

    .brand {
        font-size: 17px;
    }

    .brand img {
        width: 36px;
        height: 36px;
    }

    .customer-navbar-inner {
        min-height: 66px;
        padding: 0 15px;
        gap: 10px;
    }

    .customer-logo-text {
        font-size: 17px;
    }

    .customer-logo-icon,
    .customer-logo-icon img {
        width: 36px;
        height: 36px;
    }

    .customer-cart-button {
        width: 38px;
        height: 38px;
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

    .toolbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .search {
        width: 100%;
    }

    .grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: 12px;
    }

    .cover {
        height: 145px;
    }

    .card-body {
        padding: 12px;
    }

    .card h3 {
        font-size: 13px;
    }

    .excerpt {
        font-size: 10px;
        min-height: 54px;
    }

    .card-meta {
        flex-wrap: wrap;
    }

    .read-more {
        font-size: 9px;
    }

    footer {
        padding: 35px 20px 18px;
        margin-top: 45px;
    }
}

@media (max-width: 380px) {
    .grid {
        grid-template-columns: 1fr;
    }

    .cover {
        height: 185px;
    }

    .hero h1 {
        max-width: 100%;
    }

    .hero:after {
        opacity: .07;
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
                <img
                    src="<?= blog_e($logoToko); ?>"
                    alt="Logo <?= blog_e($namaToko); ?>"
                >
            </div>

            <div class="customer-logo-text">
                <?= blog_e($namaToko); ?>
            </div>
        </a>

        <div class="customer-nav-menu">
            <a href="pelanggan/dashboard.php">Beranda</a>
            <a href="pelanggan/produk.php">Produk</a>
            <a href="pelanggan/wishlist.php">Wishlist</a>
            <a href="pelanggan/pesanan.php">Pesanan</a>
            <a href="pelanggan/voucher.php">Voucher</a>
            <a href="blog.php" class="active">Blog</a>
        </div>

        <button
            type="button"
            class="customer-mobile-toggle"
            id="customerMenuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="customerMobileMenu"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="customer-nav-right">

            <a
                href="pelanggan/keranjang.php"
                class="customer-cart-button"
                title="Keranjang"
                aria-label="Keranjang belanja"
            >
                <i class="fa-solid fa-cart-shopping"></i>

                <?php if ($total_keranjang > 0): ?>
                    <span class="customer-cart-badge">
                        <?= $total_keranjang; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a
                href="pelanggan/profil.php"
                class="customer-profile-button"
            >
                <i class="fa-solid fa-user"></i>
                <?= blog_e($namaUser); ?>
            </a>

            <form
                action="auth/logout.php"
                method="POST"
                class="customer-logout-form"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= blog_e($csrfToken); ?>"
                >

                <button
                    type="submit"
                    class="customer-logout-button"
                >
                    Logout
                </button>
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
            <a href="blog.php" class="active">Blog / Berita</a>
        </div>

        <div class="mobile-account">

            <a
                href="pelanggan/profil.php"
                class="mobile-profile"
            >
                <i class="fa-solid fa-user"></i>
                Profil Saya
            </a>

            <form
                action="auth/logout.php"
                method="POST"
                class="customer-mobile-logout-form"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= blog_e($csrfToken); ?>"
                >

                <button
                    type="submit"
                    class="mobile-logout"
                >
                    Logout
                </button>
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
            <img
                src="<?= blog_e($logoToko); ?>"
                alt="Logo <?= blog_e($namaToko); ?>"
            >

            <span><?= blog_e($namaToko); ?></span>
        </a>

        <div class="nav-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php" class="active">Blog / Berita</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="nav-account">

            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="login-link">
                    Login
                </a>

                <a href="auth/register.php" class="register-link">
                    Daftar
                </a>

            <?php else: ?>

                <span
                    class="nav-greeting"
                    title="<?= blog_e($namaUser); ?>"
                >
                    Halo, <?= blog_e($namaUser); ?>
                </span>

                <a
                    href="<?= blog_e(blog_dashboard_url($roleUser)); ?>"
                    class="dashboard-link"
                >
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= blog_e($csrfToken); ?>"
                    >

                    <button type="submit" class="logout-link">
                        Logout
                    </button>
                </form>

            <?php endif; ?>

        </div>

        <button
            type="button"
            class="mobile-menu-toggle"
            id="publicMenuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="publicMobileMenu"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

    </div>

    <div class="public-mobile-menu" id="publicMobileMenu">

        <div class="mobile-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php" class="active">Blog / Berita</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="mobile-account">

            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="login-link">
                    Login
                </a>

                <a href="auth/register.php" class="register-link">
                    Daftar
                </a>

            <?php else: ?>

                <a
                    href="<?= blog_e(blog_dashboard_url($roleUser)); ?>"
                    class="dashboard-link"
                >
                    Dashboard
                </a>

                <form action="auth/logout.php" method="POST">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= blog_e($csrfToken); ?>"
                    >

                    <button type="submit" class="logout-link">
                        Logout
                    </button>
                </form>

            <?php endif; ?>

        </div>
    </div>
</nav>

<?php endif; ?>


<!-- ========================================
     KONTEN BLOG
======================================== -->
<main class="container">

    <section class="hero">

        <div class="eyebrow">
            Informasi & Inspirasi
        </div>

        <h1>
            Blog & Berita <?= blog_e($namaToko); ?>
        </h1>

        <p>
            Temukan informasi terbaru, tips belanja hemat,
            informasi produk, promo, dan berbagai kabar menarik
            dari <?= blog_e($namaToko); ?>.
        </p>

    </section>

    <div class="toolbar">

        <div>
            <h2>Artikel Terbaru</h2>

            <div class="count">
                <?= $totalArtikel; ?> artikel tersedia
            </div>
        </div>

        <form class="search" method="GET" action="blog.php">

            <input
                type="search"
                name="q"
                value="<?= blog_e($keyword); ?>"
                placeholder="Cari artikel atau kategori..."
                maxlength="100"
            >

            <button type="submit" aria-label="Cari artikel">
                <i class="fa-solid fa-magnifying-glass"></i>
            </button>

            <?php if ($keyword !== ''): ?>
                <a class="clear-search" href="blog.php">
                    Reset
                </a>
            <?php endif; ?>

        </form>

    </div>

    <section class="grid">

        <?php if ($errorArtikel): ?>

            <div class="empty">
                <i class="fa-solid fa-triangle-exclamation"></i>

                <strong>
                    Artikel belum dapat ditampilkan
                </strong>

                <span>
                    Silakan coba kembali beberapa saat lagi.
                </span>
            </div>

        <?php elseif ($artikel): ?>

            <?php foreach ($artikel as $item): ?>

                <?php
                $gambarArtikel = trim((string)($item['gambar'] ?? ''));

                $tanggalArtikel = '-';

                if (!empty($item['tanggal_tampil'])) {
                    $timestampArtikel = strtotime($item['tanggal_tampil']);

                    if ($timestampArtikel !== false) {
                        $tanggalArtikel = date('d M Y', $timestampArtikel);
                    }
                }
                ?>

                <article class="card">

                    <a
                        href="baca_blog.php?id=<?= (int)$item['id_blog']; ?>"
                        class="cover"
                        aria-label="Baca <?= blog_e($item['judul']); ?>"
                    >

                        <?php if ($gambarArtikel !== ''): ?>

                            <img
                                src="<?= blog_e($gambarArtikel); ?>"
                                alt="<?= blog_e($item['judul']); ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <i class="fa-regular fa-image"></i>

                        <?php endif; ?>

                    </a>

                    <div class="card-body">

                        <span class="category">
                            <?= blog_e($item['kategori'] ?: 'Umum'); ?>
                        </span>

                        <h3>
                            <?= blog_e($item['judul']); ?>
                        </h3>

                        <p class="excerpt">
                            <?= blog_e($item['ringkasan']); ?>
                        </p>

                        <div class="card-meta">

                            <span>
                                <i class="fa-regular fa-calendar"></i>
                                <?= blog_e($tanggalArtikel); ?>
                            </span>

                            <a
                                class="read-more"
                                href="baca_blog.php?id=<?= (int)$item['id_blog']; ?>"
                            >
                                Baca selengkapnya
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        </div>

                    </div>
                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">

                <i class="fa-regular fa-newspaper"></i>

                <strong>
                    <?= $keyword !== ''
                        ? 'Artikel tidak ditemukan'
                        : 'Belum ada artikel'; ?>
                </strong>

                <span>
                    <?= $keyword !== ''
                        ? 'Coba gunakan kata kunci yang berbeda.'
                        : 'Artikel terbaru dari ' . blog_e($namaToko) . ' akan ditampilkan di sini.'; ?>
                </span>

            </div>

        <?php endif; ?>

    </section>

</main>


<!-- ========================================
     FOOTER
======================================== -->
<footer>

    <div class="footer-content">

        <div class="footer-about">

            <h3><?= blog_e($namaToko); ?></h3>

            <p>
                <?= blog_e($deskripsiToko); ?>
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
                    <i class="fa-solid fa-location-dot"></i>
                    <?= blog_e($alamatToko); ?>
                </p>

                <p>
                    <i class="fa-solid fa-phone"></i>
                    <?= blog_e($teleponToko); ?>
                </p>

                <p>
                    <i class="fa-solid fa-envelope"></i>
                    <?= blog_e($emailToko); ?>
                </p>

                <?php if ($nomorWhatsapp !== ''): ?>

                    <a
                        href="https://wa.me/<?= blog_e($nomorWhatsapp); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <i class="fa-brands fa-whatsapp"></i>
                        Hubungi WhatsApp
                    </a>

                <?php endif; ?>

                <p>
                    <i class="fa-regular fa-clock"></i>
                    07.00 - 19.00 WIB
                </p>

            </div>

        </div>

    </div>

    <div class="footer-bottom">

        © <?= date('Y'); ?>
        <?= blog_e($namaToko); ?>.
        Semua hak dilindungi.

    </div>

</footer>


<script>
// ========================================
// MOBILE NAVIGATION
// ========================================
function setupMobileMenu(toggleId, menuId) {
    const toggle = document.getElementById(toggleId);
    const menu = document.getElementById(menuId);

    if (!toggle || !menu) {
        return;
    }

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

document.addEventListener('DOMContentLoaded', function() {
    setupMobileMenu('publicMenuToggle', 'publicMobileMenu');
    setupMobileMenu('customerMenuToggle', 'customerMobileMenu');
});
</script>

</body>
</html>
