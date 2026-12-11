
<?php
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/pengaturan_toko.php';

date_default_timezone_set('Asia/Jakarta');

// =====================================================
// HELPER
// =====================================================
function baca_blog_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function baca_blog_dashboard_url(string $role): string
{
    $dashboard = [
        'admin'     => 'admin/dashboard.php',
        'kasir'     => 'kasir/dashboard.php',
        'pemilik'   => 'pemilik/dashboard.php',
        'pelanggan' => 'pelanggan/dashboard.php',
    ];

    return $dashboard[$role] ?? 'auth/login.php';
}

function baca_blog_tanggal($tanggal): string
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime((string)$tanggal);

    return $timestamp !== false ? date('d F Y', $timestamp) : '-';
}

/**
 * Mengamankan URL gambar/logo yang berasal dari database.
 * Mendukung URL HTTP/HTTPS dan path lokal.
 */
function baca_blog_url_gambar($path, string $fallback = ''): string
{
    $path = trim((string)$path);

    if ($path === '') {
        return $fallback;
    }

    if (preg_match('~^https?://~i', $path)) {
        return filter_var($path, FILTER_VALIDATE_URL) ? $path : $fallback;
    }

    // Tolak skema berbahaya, protocol-relative URL, dan karakter kontrol.
    if (
        str_starts_with($path, '//') ||
        preg_match('/^[a-z][a-z0-9+.-]*:/i', $path) ||
        preg_match('/[\x00-\x1F\x7F]/', $path)
    ) {
        return $fallback;
    }

    return $path;
}

function baca_blog_logout_form(string $class = ''): void
{
    ?>
    <form action="auth/logout.php" method="POST" class="logout-form"
          onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
        <input type="hidden" name="csrf_token"
               value="<?= baca_blog_e(csrf_token()); ?>">
        <button type="submit" class="<?= baca_blog_e($class); ?>">
            Logout
        </button>
    </form>
    <?php
}

// =====================================================
// SESSION DAN ROLE
// =====================================================
$namaUser = (string)($_SESSION['nama'] ?? '');
$roleUser = (string)($_SESSION['role'] ?? '');
$isLogin = isset($_SESSION['id_user']);
$isPelanggan = $isLogin && $roleUser === 'pelanggan';
$id_user = (int)($_SESSION['id_user'] ?? 0);

// =====================================================
// PENGATURAN TOKO
// =====================================================
try {
    $pengaturanToko = ambilPengaturanToko($conn);
} catch (Throwable $e) {
    error_log('[BACA BLOG] Pengaturan toko: ' . $e->getMessage());

    $pengaturanToko = function_exists('defaultPengaturanToko')
        ? defaultPengaturanToko()
        : [];
}

$namaToko = trim((string)($pengaturanToko['nama_toko'] ?? ''));
$namaToko = $namaToko !== '' ? $namaToko : 'Toko Malaya';

$taglineToko = trim((string)($pengaturanToko['tagline'] ?? ''));
$deskripsiToko = trim((string)($pengaturanToko['deskripsi'] ?? ''));

$logoToko = baca_blog_url_gambar(
    $pengaturanToko['logo'] ?? '',
    'assets/SembakoKu (3).png'
);

$faviconToko = baca_blog_url_gambar(
    $pengaturanToko['favicon'] ?? '',
    $logoToko
);

$emailToko = trim((string)($pengaturanToko['email'] ?? ''));
$teleponToko = trim((string)($pengaturanToko['telepon'] ?? ''));
$whatsappToko = trim((string)($pengaturanToko['whatsapp'] ?? ''));
$alamatToko = trim((string)($pengaturanToko['alamat'] ?? ''));

if ($deskripsiToko === '') {
    $deskripsiToko = $namaToko . ' menyediakan berbagai kebutuhan sehari-hari '
        . 'dengan pengalaman belanja yang praktis, mudah, dan nyaman.';
}

// Buat URL WhatsApp dari nomor yang tersimpan di pengaturan.
$nomorWhatsApp = preg_replace('/\D+/', '', $whatsappToko);

if ($nomorWhatsApp !== '' && str_starts_with($nomorWhatsApp, '0')) {
    $nomorWhatsApp = '62' . substr($nomorWhatsApp, 1);
}

// =====================================================
// JUMLAH KERANJANG PELANGGAN
// =====================================================
$total_keranjang = 0;

if ($isPelanggan && $id_user > 0) {
    try {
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
            $dataKeranjang = $hasilKeranjang
                ? mysqli_fetch_assoc($hasilKeranjang)
                : null;

            $total_keranjang = (int)($dataKeranjang['total'] ?? 0);

            mysqli_stmt_close($stmtKeranjang);
        }
    } catch (Throwable $e) {
        error_log('[BACA BLOG] Keranjang: ' . $e->getMessage());
        $total_keranjang = 0;
    }
}

// =====================================================
// VALIDASI PARAMETER ARTIKEL
// =====================================================
$id_blog = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$slug = trim((string)($_GET['slug'] ?? ''));

$artikel = null;
$errorArtikel = false;

if ($id_blog === false || $id_blog === null || $id_blog <= 0) {
    $id_blog = null;
}

if (strlen($slug) > 255) {
    $slug = '';
}

// =====================================================
// AMBIL ARTIKEL
// =====================================================
try {
    if ($id_blog !== null || $slug !== '') {

        // Periksa kolom tanggal yang tersedia.
        // SHOW COLUMNS tidak menggunakan prepared-statement placeholder.
        $kolomBlog = [];

        $hasilKolom = mysqli_query($conn, "SHOW COLUMNS FROM blog");

        if (!$hasilKolom) {
            throw new RuntimeException('Tidak dapat memeriksa struktur tabel blog.');
        }

        while ($kolom = mysqli_fetch_assoc($hasilKolom)) {
            $kolomBlog[] = $kolom['Field'];
        }

        mysqli_free_result($hasilKolom);

        $kolomTanggal = null;

        foreach (['published_at', 'created_at', 'tanggal_dibuat'] as $kandidat) {
            if (in_array($kandidat, $kolomBlog, true)) {
                $kolomTanggal = $kandidat;
                break;
            }
        }

        $selectTanggal = $kolomTanggal
            ? "`{$kolomTanggal}` AS tanggal_artikel"
            : "NULL AS tanggal_artikel";

        $sqlDasar = "
            SELECT
                id_blog,
                judul,
                slug,
                kategori,
                ringkasan,
                isi,
                gambar,
                status,
                {$selectTanggal}
            FROM blog
            WHERE status = 'published'
        ";

        if ($id_blog !== null) {
            $stmt = mysqli_prepare(
                $conn,
                $sqlDasar . " AND id_blog = ? LIMIT 1"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan query artikel.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id_blog);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                $sqlDasar . " AND slug = ? LIMIT 1"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan query artikel.');
            }

            mysqli_stmt_bind_param($stmt, 's', $slug);
        }

        mysqli_stmt_execute($stmt);

        $hasilArtikel = mysqli_stmt_get_result($stmt);

        if ($hasilArtikel) {
            $artikel = mysqli_fetch_assoc($hasilArtikel) ?: null;
        }

        mysqli_stmt_close($stmt);
    }
} catch (Throwable $e) {
    error_log('[BACA BLOG] ' . $e->getMessage());
    $errorArtikel = true;
    $artikel = null;
}

// =====================================================
// DATA HALAMAN
// =====================================================
if (!$artikel) {
    http_response_code(404);
}

$judulHalaman = $artikel
    ? ($artikel['judul'] ?? 'Artikel') . ' - ' . $namaToko
    : 'Artikel Tidak Ditemukan - ' . $namaToko;

$tanggalArtikel = $artikel['tanggal_artikel'] ?? null;

$gambarArtikel = '';

if (!empty($artikel['gambar'])) {
    $gambarArtikel = baca_blog_url_gambar($artikel['gambar']);
}

$deskripsiHalaman = $artikel && !empty($artikel['ringkasan'])
    ? $artikel['ringkasan']
    : 'Informasi dan berita terbaru dari ' . $namaToko . '.';

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= baca_blog_e($judulHalaman); ?></title>

<meta name="description" content="<?= baca_blog_e($deskripsiHalaman); ?>">
<meta name="robots" content="<?= $artikel ? 'index,follow' : 'noindex,follow'; ?>">

<link rel="icon" href="<?= baca_blog_e($faviconToko); ?>">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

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
    cursor: pointer;
}

.logout-form {
    display: inline-flex;
    margin: 0;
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

.customer-mobile-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    color: #193b62;
    font-size: 19px;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.customer-nav-menu {
    display: flex;
    align-items: center;
    gap: 22px;
    margin-left: auto;
}

.customer-nav-menu a {
    padding: 26px 0;
    color: #4b5563;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    transition: color .2s;
}

.customer-nav-menu a:hover {
    color: var(--blue);
}

.customer-nav-right {
    display: flex;
    align-items: center;
    gap: 9px;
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
    flex-shrink: 0;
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

.customer-logout-button {
    padding: 10px 13px;
    background: #fff;
    border: 1px solid #dbe3ec;
    color: #6b7280;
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

.customer-mobile-menu.active {
    display: block;
}

.mobile-links {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.customer-mobile-menu .mobile-links a,
.public-mobile-menu .mobile-links a {
    padding: 12px 13px;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
}

.customer-mobile-menu .mobile-links a:hover,
.public-mobile-menu .mobile-links a:hover {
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
    border: 0;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

.mobile-profile {
    background: #f1f6fc;
    color: var(--blue);
}

.mobile-logout {
    background: #fff5f5;
    color: #dc3545;
}

/* ========================================
   NAVBAR PUBLIK
======================================== */
.public-navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    padding: 0 6%;
}

.public-navbar-inner {
    max-width: 1200px;
    height: 72px;
    margin: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.public-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #153b63;
    flex-shrink: 0;
    font-size: 20px;
    font-weight: 700;
}

.public-brand img {
    width: 42px;
    height: 42px;
    object-fit: contain;
}

.public-nav-links {
    display: flex;
    align-items: center;
    gap: 20px;
}

.public-nav-links a {
    color: #4b5563;
    font-size: 13px;
    font-weight: 500;
    white-space: nowrap;
}

.public-nav-links a:hover,
.public-nav-links a.active {
    color: var(--blue);
}

.public-account {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.public-account a,
.public-mobile-menu .mobile-account a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 10px 13px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
}

.public-login {
    border: 1px solid var(--blue);
    color: var(--blue);
}

.public-register,
.public-dashboard {
    background: var(--blue);
    color: #fff;
}

.public-logout {
    border: 1px solid #dc3545;
    color: #dc3545;
    background: #fff;
}

.public-greeting {
    max-width: 110px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    font-weight: 600;
}

.public-mobile-toggle {
    display: none;
    width: 40px;
    height: 40px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #fff;
    color: #193b62;
    font-size: 19px;
    align-items: center;
    justify-content: center;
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

.public-mobile-menu.active {
    display: block;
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
    border: 0;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 700;
}

/* ========================================
   KONTEN ARTIKEL
======================================== */
.container {
    max-width: 1000px;
    margin: auto;
    padding: 35px 24px 65px;
}

.breadcrumb {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 22px;
    color: #94a3b8;
    font-size: 11px;
}

.breadcrumb a {
    color: var(--blue);
    font-weight: 600;
}

.article-card {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 16px;
    overflow: hidden;
}

.article-header {
    padding: 35px 42px 22px;
}

.category {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #edf5ff;
    color: var(--blue);
    font-size: 10px;
    font-weight: 700;
}

.article-header h1 {
    margin: 16px 0 14px;
    color: var(--navy);
    font-size: 30px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.article-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 17px;
    color: #94a3b8;
    font-size: 11px;
}

.article-meta span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.article-cover {
    width: calc(100% - 84px);
    max-height: 440px;
    margin: 0 42px;
    display: block;
    object-fit: cover;
    border-radius: 12px;
    background: #edf2f7;
}

.article-summary {
    margin: 25px 42px 0;
    padding: 18px 20px;
    border-left: 4px solid var(--blue);
    border-radius: 0 9px 9px 0;
    background: #f3f8fe;
    color: #52657a;
    font-size: 13px;
    line-height: 1.9;
    font-weight: 500;
}

.article-content {
    padding: 28px 42px 40px;
    color: #475569;
    font-size: 14px;
    line-height: 2;
    overflow-wrap: anywhere;
    white-space: normal;
}

.article-content p {
    margin: 0 0 18px;
}

.article-content img {
    max-width: 100%;
    height: auto;
}

.article-footer {
    margin: 0 42px;
    padding: 20px 0 27px;
    border-top: 1px solid var(--line);
}

.back-button {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 11px 17px;
    border: 0;
    border-radius: 8px;
    background: var(--blue);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    transition: .2s;
}

.back-button:hover {
    background: #125fa8;
}

.not-found {
    max-width: 650px;
    margin: 45px auto;
    padding: 55px 25px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 15px;
    text-align: center;
}

.not-found i {
    color: #cbd5e1;
    font-size: 45px;
    margin-bottom: 18px;
}

.not-found h1 {
    color: var(--navy);
    font-size: 22px;
    margin: 0 0 10px;
}

.not-found p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
    margin-bottom: 22px;
}

/* ========================================
   FOOTER
======================================== */
footer {
    background: #102d4f;
    color: white;
    padding: 45px 7% 20px;
    margin-top: 55px;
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

@media (max-width: 900px) {
    .customer-navbar-inner {
        min-height: 66px;
        padding: 0 20px;
        gap: 12px;
    }

    .customer-logo {
        margin-right: auto;
    }

    .customer-mobile-toggle {
        display: flex;
        order: 1;
    }

    .customer-nav-menu {
        display: none;
    }

    .customer-nav-right {
        display: contents;
    }

    .customer-cart-button {
        order: 2;
    }

    .customer-logout-form {
        order: 3;
    }

    .customer-logout-button {
        order: 3;
    }

    .customer-profile-button {
        display: none;
    }

    .public-navbar {
        padding: 0 20px;
    }

    .public-nav-links,
    .public-account {
        display: none;
    }

    .public-mobile-toggle {
        display: flex;
    }

    .public-navbar-inner {
        height: 66px;
    }

    .article-header {
        padding: 28px 28px 20px;
    }

    .article-cover {
        width: calc(100% - 56px);
        margin: 0 28px;
    }

    .article-summary {
        margin-left: 28px;
        margin-right: 28px;
    }

    .article-content {
        padding: 25px 28px 32px;
    }

    .article-footer {
        margin: 0 28px;
    }
}

@media (max-width: 768px) {
    .footer-content {
        grid-template-columns: 1fr;
        gap: 25px;
    }
}

@media (max-width: 600px) {
    .customer-navbar-inner {
        min-height: 62px;
        padding: 0 15px;
        gap: 9px;
    }

    .customer-logo-text,
    .public-brand {
        font-size: 17px;
    }

    .customer-logo-icon,
    .customer-logo-icon img {
        width: 38px;
        height: 38px;
    }

    .customer-cart-button {
        width: 38px;
        height: 38px;
    }

    .customer-logout-button {
        padding: 9px 10px;
        font-size: 11px;
    }

    .public-navbar-inner {
        height: 62px;
    }

    .public-brand img {
        width: 36px;
        height: 36px;
    }

    .container {
        padding: 23px 15px 45px;
    }

    .article-header {
        padding: 23px 19px 18px;
    }

    .article-header h1 {
        font-size: 23px;
    }

    .article-cover {
        width: calc(100% - 38px);
        margin: 0 19px;
        max-height: 280px;
    }

    .article-summary {
        margin: 20px 19px 0;
        padding: 15px;
        font-size: 12px;
    }

    .article-content {
        padding: 22px 19px 27px;
        font-size: 13px;
    }

    .article-footer {
        margin: 0 19px;
    }

    footer {
        padding: 35px 20px 18px;
        margin-top: 40px;
    }
}

@media (max-width: 360px) {
    .customer-logo-text {
        font-size: 15px;
    }

    .customer-logout-button {
        padding: 8px;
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
                <img src="<?= baca_blog_e($logoToko); ?>"
                     alt="<?= baca_blog_e($namaToko); ?>">
            </div>
            <div class="customer-logo-text">
                <?= baca_blog_e($namaToko); ?>
            </div>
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

                <?php if ($total_keranjang > 0): ?>
                    <span class="customer-cart-badge">
                        <?= $total_keranjang; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="pelanggan/profil.php"
               class="customer-profile-button">
                <i class="fa-solid fa-user"></i>
                <?= baca_blog_e($namaUser); ?>
            </a>

            <div class="customer-logout-form">
                <?php baca_blog_logout_form('customer-logout-button'); ?>
            </div>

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

            <div class="customer-logout-form">
                <?php baca_blog_logout_form('mobile-logout'); ?>
            </div>
        </div>
    </div>
</nav>

<?php else: ?>

<!-- ========================================
     NAVBAR PUBLIK
======================================== -->
<nav class="public-navbar">
    <div class="public-navbar-inner">

        <a href="index.php" class="public-brand">
            <img src="<?= baca_blog_e($logoToko); ?>"
                 alt="Logo <?= baca_blog_e($namaToko); ?>">
            <span><?= baca_blog_e($namaToko); ?></span>
        </a>

        <div class="public-nav-links">
            <a href="index.php">Beranda</a>
            <a href="index.php#keunggulan">Keunggulan</a>
            <a href="index.php#produk">Produk</a>
            <a href="blog.php" class="active">Blog / Berita</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="public-account">
            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="public-login">Login</a>
                <a href="auth/register.php" class="public-register">Daftar</a>

            <?php else: ?>

                <span class="public-greeting"
                      title="<?= baca_blog_e($namaUser); ?>">
                    Halo, <?= baca_blog_e($namaUser); ?>
                </span>

                <a href="<?= baca_blog_e(baca_blog_dashboard_url($roleUser)); ?>"
                   class="public-dashboard">
                    Dashboard
                </a>

                <div class="public-logout-form">
                    <?php baca_blog_logout_form('public-logout'); ?>
                </div>

            <?php endif; ?>
        </div>

        <button
            type="button"
            class="public-mobile-toggle"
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
            <a href="blog.php" class="active">Blog / Berita</a>
            <a href="tentang_kami.php">Tentang Kami</a>
            <a href="testimoni.php">Ulasan</a>
        </div>

        <div class="mobile-account">
            <?php if (!$isLogin): ?>

                <a href="auth/login.php" class="public-login">Login</a>
                <a href="auth/register.php" class="public-register">Daftar</a>

            <?php else: ?>

                <a href="<?= baca_blog_e(baca_blog_dashboard_url($roleUser)); ?>"
                   class="public-dashboard">
                    Dashboard
                </a>

                <div class="public-logout-form">
                    <?php baca_blog_logout_form('public-logout'); ?>
                </div>

            <?php endif; ?>
        </div>
    </div>
</nav>

<?php endif; ?>


<!-- ========================================
     KONTEN ARTIKEL
======================================== -->
<main class="container">

    <div class="breadcrumb">
        <a href="index.php">Beranda</a>
        <i class="fa-solid fa-chevron-right"></i>
        <a href="blog.php">Blog / Berita</a>
        <i class="fa-solid fa-chevron-right"></i>
        <span>
            <?= $artikel
                ? baca_blog_e($artikel['judul'])
                : 'Artikel tidak ditemukan'; ?>
        </span>
    </div>

    <?php if ($artikel): ?>

        <article class="article-card">

            <header class="article-header">

                <span class="category">
                    <?= baca_blog_e($artikel['kategori'] ?? 'Artikel'); ?>
                </span>

                <h1><?= baca_blog_e($artikel['judul']); ?></h1>

                <div class="article-meta">
                    <span>
                        <i class="fa-regular fa-calendar"></i>
                        <?= baca_blog_tanggal($tanggalArtikel); ?>
                    </span>

                    <span>
                        <i class="fa-regular fa-newspaper"></i>
                        <?= baca_blog_e($namaToko); ?>
                    </span>
                </div>

            </header>

            <?php if ($gambarArtikel !== ''): ?>
                <img
                    src="<?= baca_blog_e($gambarArtikel); ?>"
                    alt="<?= baca_blog_e($artikel['judul']); ?>"
                    class="article-cover"
                    loading="lazy"
                    decoding="async">
            <?php endif; ?>

            <?php if (!empty($artikel['ringkasan'])): ?>
                <div class="article-summary">
                    <?= nl2br(baca_blog_e($artikel['ringkasan'])); ?>
                </div>
            <?php endif; ?>

            <div class="article-content">
                <?= nl2br(baca_blog_e($artikel['isi'] ?? '')); ?>
            </div>

            <div class="article-footer">
                <a href="blog.php" class="back-button">
                    <i class="fa-solid fa-arrow-left"></i>
                    Kembali ke Blog
                </a>
            </div>

        </article>

    <?php else: ?>

        <section class="not-found">
            <i class="fa-regular fa-newspaper"></i>

            <h1>
                <?= $errorArtikel
                    ? 'Artikel belum dapat ditampilkan'
                    : 'Artikel Tidak Ditemukan'; ?>
            </h1>

            <p>
                <?= $errorArtikel
                    ? 'Terjadi kendala saat mengambil artikel. Silakan coba kembali beberapa saat lagi.'
                    : 'Artikel yang kamu cari tidak tersedia, mungkin sudah dihapus atau belum dipublikasikan.'; ?>
            </p>

            <a href="blog.php" class="back-button">
                <i class="fa-solid fa-arrow-left"></i>
                Kembali ke Blog
            </a>
        </section>

    <?php endif; ?>

</main>


<!-- ========================================
     FOOTER
======================================== -->
<footer>
    <div class="footer-content">

        <div>
            <h3><?= baca_blog_e($namaToko); ?></h3>
            <p><?= nl2br(baca_blog_e($deskripsiToko)); ?></p>

            <?php if ($taglineToko !== ''): ?>
                <p><?= baca_blog_e($taglineToko); ?></p>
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
                <a href="kebijakan_privasi.php">Kebijakan dan Privasi</a>
                <a href="faq.php">FAQ</a>
            </div>
        </div>

        <div>
            <h3>Kontak</h3>

            <div class="footer-contact">

                <?php if ($alamatToko !== ''): ?>
                    <p>
                        <i class="fa-solid fa-location-dot"></i>
                        <?= baca_blog_e($alamatToko); ?>
                    </p>
                <?php endif; ?>

                <?php if ($teleponToko !== ''): ?>
                    <a href="tel:<?= baca_blog_e(preg_replace('/[^0-9+]/', '', $teleponToko)); ?>">
                        <i class="fa-solid fa-phone"></i>
                        <?= baca_blog_e($teleponToko); ?>
                    </a>
                <?php endif; ?>

                <?php if ($emailToko !== '' && filter_var($emailToko, FILTER_VALIDATE_EMAIL)): ?>
                    <a href="mailto:<?= baca_blog_e($emailToko); ?>">
                        <i class="fa-solid fa-envelope"></i>
                        <?= baca_blog_e($emailToko); ?>
                    </a>
                <?php endif; ?>

                <?php if ($nomorWhatsApp !== '' && ctype_digit($nomorWhatsApp)): ?>
                    <a href="https://wa.me/<?= baca_blog_e($nomorWhatsApp); ?>"
                       target="_blank" rel="noopener noreferrer">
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
        © <?= date('Y'); ?> <?= baca_blog_e($namaToko); ?>.
        Semua hak dilindungi.
    </div>
</footer>


<script>
// =====================================================
// MENU NAVIGASI RESPONSIF
// =====================================================
function setupBlogMenu(toggleId, menuId) {
    const toggle = document.getElementById(toggleId);
    const menu = document.getElementById(menuId);

    if (!toggle || !menu) {
        return;
    }

    const icon = toggle.querySelector('i');

    function closeMenu() {
        menu.classList.remove('active');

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
        menu.classList.add('active');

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

        if (menu.classList.contains('active')) {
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
            menu.classList.contains('active') &&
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

setupBlogMenu('customerMenuToggle', 'customerMobileMenu');
setupBlogMenu('publicMenuToggle', 'publicMobileMenu');
</script>

</body>
</html>
