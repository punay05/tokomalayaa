
<?php
// ========================================
// SECURITY, DATABASE, DAN PENGATURAN TOKO
// ========================================
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

// ========================================
// CEK LOGIN DAN ROLE
// ========================================
if (!isset($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header("Location: ../index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';
$email = $_SESSION['email'] ?? '';

$pengaturanToko = ambilPengaturanToko($conn);

// ========================================
// HELPER
// ========================================
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/**
 * Membuat URL aset toko.
 * Mendukung path relatif seperti uploads/logo.png,
 * maupun path yang sudah diawali ../.
 */
function urlAsetToko($path, string $fallback): string
{
    $path = trim((string) ($path ?? ''));

    if ($path === '') {
        return $fallback;
    }

    // Tolak protokol selain HTTP/HTTPS dan skema berbahaya.
    if (preg_match('~^(javascript|data|vbscript):~i', $path)) {
        return $fallback;
    }

    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    // Path relatif dari root website.
    $path = str_replace('\\', '/', $path);

    if (str_starts_with($path, '/')) {
        return '..' . $path;
    }

    if (str_starts_with($path, '../')) {
        return $path;
    }

    return '../' . ltrim($path, '/');
}

$namaToko = trim((string) ($pengaturanToko['nama_toko'] ?? ''));
$namaToko = $namaToko !== '' ? $namaToko : 'Toko Malaya';

$taglineToko = trim((string) ($pengaturanToko['tagline'] ?? ''));
$deskripsiToko = trim((string) ($pengaturanToko['deskripsi'] ?? ''));

$logoToko = urlAsetToko(
    $pengaturanToko['logo'] ?? '',
    '../assets/SembakoKu (3).png'
);

$faviconToko = urlAsetToko(
    $pengaturanToko['favicon'] ?? '',
    $logoToko
);

$alamatToko = trim((string) ($pengaturanToko['alamat'] ?? ''));
$teleponToko = trim((string) ($pengaturanToko['telepon'] ?? ''));
$emailToko = trim((string) ($pengaturanToko['email'] ?? ''));
$whatsappToko = trim((string) ($pengaturanToko['whatsapp'] ?? ''));

if ($deskripsiToko === '') {
    $deskripsiToko = $namaToko . ' menyediakan berbagai kebutuhan sehari-hari dengan pengalaman belanja yang praktis, mudah, dan nyaman.';
}

if ($taglineToko === '') {
    $taglineToko = 'Belanja kebutuhan sehari-hari dengan mudah dan nyaman.';
}

// ========================================
// JUMLAH KERANJANG
// ========================================
$total_keranjang = 0;

$cek_keranjang = mysqli_query($conn, "SHOW TABLES LIKE 'keranjang'");

if ($cek_keranjang && mysqli_num_rows($cek_keranjang) > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT COALESCE(SUM(jumlah), 0) AS total
         FROM keranjang
         WHERE id_user = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $data = mysqli_fetch_assoc($result);
        $total_keranjang = (int) ($data['total'] ?? 0);
        mysqli_stmt_close($stmt);
    }
}

// ========================================
// JUMLAH WISHLIST
// ========================================
$total_wishlist = 0;

$cek_wishlist = mysqli_query($conn, "SHOW TABLES LIKE 'wishlist'");

if ($cek_wishlist && mysqli_num_rows($cek_wishlist) > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total
         FROM wishlist
         WHERE id_user = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $data = mysqli_fetch_assoc($result);
        $total_wishlist = (int) ($data['total'] ?? 0);
        mysqli_stmt_close($stmt);
    }
}

// ========================================
// STATISTIK PESANAN
// ========================================
$total_pesanan = 0;
$pesanan_diproses = 0;
$pesanan_selesai = 0;

$cek_pesanan = mysqli_query($conn, "SHOW TABLES LIKE 'pesanan'");

if ($cek_pesanan && mysqli_num_rows($cek_pesanan) > 0) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COUNT(*) AS total,
            SUM(CASE
                WHEN status IN ('menunggu', 'diproses', 'dikirim')
                THEN 1 ELSE 0
            END) AS diproses,
            SUM(CASE
                WHEN status = 'selesai'
                THEN 1 ELSE 0
            END) AS selesai
         FROM pesanan
         WHERE id_user = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $data = mysqli_fetch_assoc($result);

        $total_pesanan = (int) ($data['total'] ?? 0);
        $pesanan_diproses = (int) ($data['diproses'] ?? 0);
        $pesanan_selesai = (int) ($data['selesai'] ?? 0);

        mysqli_stmt_close($stmt);
    }
}

// ========================================
// PRODUK PILIHAN
// ========================================
$produk = [];

$query_produk = mysqli_query(
    $conn,
    "SELECT
        b.id_barang,
        b.kode_barang,
        b.nama_barang,
        b.harga_jual,
        b.stok,
        b.satuan,
        b.gambar,
        k.nama_kategori
     FROM barang b
     LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
     WHERE b.stok > 0
     ORDER BY RAND()
     LIMIT 6"
);

if ($query_produk) {
    while ($row = mysqli_fetch_assoc($query_produk)) {
        $produk[] = $row;
    }
}

// ========================================
// ULASAN TOKO TERBARU
// ========================================
$statistik_ulasan = [
    'total' => 0,
    'rata_rata' => 0
];

$ulasan_terbaru = [];

$cek_testimoni = mysqli_query($conn, "SHOW TABLES LIKE 'testimoni'");

if ($cek_testimoni && mysqli_num_rows($cek_testimoni) > 0) {
    $query_statistik_ulasan = mysqli_query(
        $conn,
        "SELECT
            COUNT(*) AS total,
            COALESCE(AVG(rating), 0) AS rata_rata
         FROM testimoni"
    );

    if ($query_statistik_ulasan) {
        $statistik_ulasan = mysqli_fetch_assoc($query_statistik_ulasan);
    }

    $query_ulasan = mysqli_query(
        $conn,
        "SELECT
            t.rating,
            t.komentar,
            t.tanggal_dibuat,
            u.nama AS nama_pelanggan
         FROM testimoni t
         INNER JOIN users u ON t.id_user = u.id_user
         ORDER BY t.tanggal_dibuat DESC, t.id_testimoni DESC
         LIMIT 3"
    );

    if ($query_ulasan) {
        while ($row = mysqli_fetch_assoc($query_ulasan)) {
            $ulasan_terbaru[] = $row;
        }
    }
}

// ========================================
// BLOG / BERITA TERBARU
// ========================================
$blog_terbaru = [];

$cek_blog = mysqli_query($conn, "SHOW TABLES LIKE 'blog'");

if ($cek_blog && mysqli_num_rows($cek_blog) > 0) {
    $query_blog = mysqli_query(
        $conn,
        "SELECT
            id_blog,
            judul,
            slug,
            kategori,
            ringkasan,
            gambar,
            tanggal_dibuat
         FROM blog
         WHERE status = 'published'
         ORDER BY tanggal_dibuat DESC, id_blog DESC
         LIMIT 3"
    );

    if ($query_blog) {
        while ($row = mysqli_fetch_assoc($query_blog)) {
            $blog_terbaru[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Pelanggan - <?= e($namaToko); ?></title>
    <link rel="icon" href="<?= e($faviconToko); ?>" type="image/png">

    <style>
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#f8fafc;color:#1f2937}
        body.menu-open{overflow:hidden}

        /* NAVBAR */
        .navbar{position:sticky;top:0;z-index:1000;background:#fff;border-bottom:1px solid #e5e7eb;box-shadow:0 2px 10px rgba(15,23,42,.05)}
        .navbar-inner{position:relative;max-width:1200px;min-height:72px;margin:0 auto;padding:0 24px;display:flex;align-items:center;justify-content:space-between;gap:22px}
        .logo{display:flex;align-items:center;gap:10px;color:#153b63;text-decoration:none;flex-shrink:0}
        .logo-icon{width:42px;height:42px;display:flex;align-items:center;justify-content:center;background:#1677d2;border-radius:11px;overflow:hidden}
        .logo-icon img{width:36px;height:36px;object-fit:contain}
        .logo-text{font-size:20px;font-weight:bold}
        .nav-menu{display:flex;align-items:center;gap:25px;margin-left:auto}
        .nav-menu a{position:relative;padding:26px 0;color:#4b5563;text-decoration:none;font-size:14px;font-weight:600;transition:color .2s;white-space:nowrap}
        .nav-menu a:hover,.nav-menu a.active{color:#1677d2}
        .nav-menu a.active:after{content:"";position:absolute;left:0;right:0;bottom:17px;height:2px;background:#1677d2;border-radius:2px}
        .nav-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
        .cart-button{position:relative;display:flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:9px;background:#f1f6fc;color:#1677d2;text-decoration:none;font-size:20px;transition:.2s}
        .cart-button:hover{background:#e3effb;transform:translateY(-1px)}
        .cart-badge{position:absolute;top:-5px;right:-5px;min-width:19px;height:19px;padding:0 5px;display:flex;align-items:center;justify-content:center;background:#dc3545;color:#fff;border-radius:20px;font-size:10px;font-weight:bold}
        .profile-button{display:flex;align-items:center;gap:8px;padding:9px 13px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:9px;color:#374151;text-decoration:none;font-size:13px;font-weight:600;white-space:nowrap}
        .profile-button:hover{border-color:#1677d2;color:#1677d2}
        .logout-button{display:flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:8px;background:#fff;border:1px solid #dbe3ec;color:#6b7280;font-size:13px;font-weight:bold;white-space:nowrap;cursor:pointer}
        .logout-button:hover{background:#f8fafc;color:#dc3545;border-color:#f1b5bc}
        .logout-form{margin:0}
        .menu-toggle{display:none;width:40px;height:40px;padding:9px;border:1px solid #e5e7eb;border-radius:9px;background:#fff;cursor:pointer;flex-shrink:0;align-items:center;justify-content:center;flex-direction:column;gap:5px}
        .menu-toggle span{display:block;width:19px;height:2px;border-radius:3px;background:#153b63;transition:.25s}
        .menu-toggle.active span:nth-child(1){transform:translateY(7px) rotate(45deg)}
        .menu-toggle.active span:nth-child(2){opacity:0}
        .menu-toggle.active span:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
        .mobile-profile-link,.mobile-logout-link{display:none}

        /* MAIN DAN HERO */
        .main{max-width:1200px;margin:0 auto;padding:28px 24px 50px}
        .hero{position:relative;min-height:310px;display:flex;align-items:center;padding:45px 50px;margin-bottom:28px;border-radius:18px;overflow:hidden;background:linear-gradient(120deg,#1677d2,#125ca3);box-shadow:0 12px 30px rgba(21,59,99,.15)}
        .hero:before,.hero:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.07)}
        .hero:before{width:330px;height:330px;right:-90px;top:-130px}
        .hero:after{width:220px;height:220px;right:130px;bottom:-150px}
        .hero-content{position:relative;z-index:2;max-width:650px;color:#fff}
        .hero-small{display:inline-block;margin-bottom:12px;padding:6px 11px;background:rgba(255,255,255,.14);border-radius:20px;font-size:12px;font-weight:bold}
        .hero h1{margin:0 0 12px;font-size:35px;line-height:1.2}
        .hero p{max-width:570px;margin:0 0 22px;color:#e8f3ff;font-size:15px;line-height:1.7}
        .hero-buttons{display:flex;align-items:center;gap:10px}
        .btn-primary,.btn-secondary{display:inline-flex;align-items:center;justify-content:center;padding:12px 20px;border-radius:8px;text-decoration:none;font-size:14px;font-weight:bold;transition:.2s}
        .btn-primary{background:#fff;color:#125ca3}
        .btn-primary:hover{background:#f1f5f9;transform:translateY(-1px)}
        .btn-secondary{padding:11px 19px;border:1px solid rgba(255,255,255,.35);color:#fff}
        .btn-secondary:hover{background:rgba(255,255,255,.1)}

        /* VOUCHER */
        .voucher-banner{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;margin:0 0 30px;padding:25px 28px;background:linear-gradient(120deg,#fff4df,#fffaf0);border:1px solid #f5dfb7;border-radius:14px}
        .voucher-banner-content{display:flex;align-items:center;gap:17px}
        .voucher-banner-icon{width:55px;height:55px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:#ffebc4;border-radius:13px;font-size:27px}
        .voucher-banner h2{margin:0 0 7px;color:#8a5810;font-size:21px}
        .voucher-banner p{margin:0;color:#806b4c;font-size:14px;line-height:1.6}
        .voucher-button{display:inline-flex;align-items:center;justify-content:center;padding:12px 19px;background:#1677d2;color:#fff;border-radius:8px;text-decoration:none;font-size:13px;font-weight:bold;white-space:nowrap;transition:.2s}
        .voucher-button:hover{background:#125ca3;transform:translateY(-2px)}

        /* STATISTIK */
        .stat-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-bottom:35px}
        .stat-card{display:flex;align-items:center;gap:15px;padding:20px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;box-shadow:0 3px 12px rgba(15,23,42,.04)}
        .stat-icon{width:48px;height:48px;display:flex;align-items:center;justify-content:center;flex-shrink:0;border-radius:11px;background:#e8f2fc;font-size:21px}
        .stat-card:nth-child(2) .stat-icon{background:#eef6ff}
        .stat-card:nth-child(3) .stat-icon{background:#eef8f1}
        .stat-label{display:block;margin-bottom:5px;color:#6b7280;font-size:13px}
        .stat-value{display:block;color:#153b63;font-size:23px;font-weight:bold}

        /* HEADER SECTION */
        .section-header{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:16px}
        .section-header h2{margin:0;color:#153b63;font-size:22px}
        .section-description{margin:5px 0 0;color:#6b7280;font-size:13px}
        .section-link{color:#1677d2;text-decoration:none;font-size:13px;font-weight:bold}
        .section-link:hover{text-decoration:underline}

        /* PRODUK */
        .product-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
        .product-card{overflow:hidden;background:#fff;border:1px solid #e5e7eb;border-radius:13px;box-shadow:0 3px 12px rgba(15,23,42,.04);transition:.2s}
        .product-card:hover{transform:translateY(-4px);box-shadow:0 10px 25px rgba(15,23,42,.08)}
        .product-image{width:100%;height:210px;display:flex;align-items:center;justify-content:center;padding:12px;background:#fff;overflow:hidden}
        .product-image img{width:100%;height:100%;object-fit:contain;object-position:center}
        .product-placeholder{color:#9ca3af;font-size:13px}
        .product-body{padding:17px}
        .product-category{display:inline-block;margin-bottom:8px;padding:5px 8px;border-radius:5px;background:#e8f2fc;color:#1677d2;font-size:10px;font-weight:bold}
        .product-name{min-height:43px;margin:0 0 7px;color:#1f2937;font-size:16px;line-height:1.4}
        .product-price{margin-bottom:6px;color:#1677d2;font-size:18px;font-weight:bold}
        .product-stock{margin-bottom:15px;color:#6b7280;font-size:12px}
        .btn-product{display:block;width:100%;padding:11px;border-radius:8px;background:#1677d2;color:#fff;text-align:center;text-decoration:none;font-size:13px;font-weight:bold;transition:.2s}
        .btn-product:hover{background:#125ca3}
        .empty-product{grid-column:1/-1;padding:55px 20px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;color:#6b7280;text-align:center}

        /* ULASAN */
        .review-preview-section,.blog-preview-section{margin-top:40px}
        .review-summary{display:flex;align-items:center;gap:12px;margin-bottom:18px;padding:14px 17px;background:#fff;border:1px solid #e5e7eb;border-radius:11px}
        .review-summary-score{color:#153b63;font-size:25px;font-weight:700}
        .review-summary-stars{color:#f5a623;font-size:15px;letter-spacing:1px}
        .review-summary-caption{margin-top:3px;color:#6b7280;font-size:11px}
        .review-preview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}
        .review-preview-card{min-width:0;padding:17px;background:#fff;border:1px solid #e5e7eb;border-radius:11px}
        .review-preview-head{display:flex;align-items:center;gap:10px;margin-bottom:10px}
        .review-preview-avatar{width:36px;height:36px;flex:0 0 36px;display:grid;place-items:center;border-radius:50%;background:#e8f2fc;color:#1677d2;font-size:14px;font-weight:700}
        .review-preview-name{overflow:hidden;color:#153b63;font-size:12px;font-weight:700;text-overflow:ellipsis;white-space:nowrap}
        .review-preview-date{margin-top:3px;color:#9ca3af;font-size:10px}
        .review-preview-rating{margin-bottom:8px;color:#f5a623;font-size:14px;letter-spacing:1px}
        .review-preview-comment{display:-webkit-box;overflow:hidden;margin:0;color:#4b5563;font-size:12px;line-height:1.7;overflow-wrap:anywhere;-webkit-box-orient:vertical;-webkit-line-clamp:3}
        .review-preview-empty,.blog-preview-empty{grid-column:1/-1;padding:25px;background:#fff;border:1px solid #e5e7eb;border-radius:11px;color:#6b7280;font-size:13px;text-align:center}

        /* BLOG */
        .blog-preview-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
        .blog-preview-card{min-width:0;overflow:hidden;background:#fff;border:1px solid #e5e7eb;border-radius:12px;transition:.2s}
        .blog-preview-card:hover{transform:translateY(-3px);box-shadow:0 8px 20px rgba(15,23,42,.07)}
        .blog-preview-image{width:100%;height:175px;overflow:hidden;background:#f1f5f9}
        .blog-preview-image img{width:100%;height:100%;object-fit:cover}
        .blog-preview-no-image{width:100%;height:100%;display:grid;place-items:center;color:#9ca3af;font-size:13px}
        .blog-preview-body{padding:16px}
        .blog-preview-category{display:inline-block;margin-bottom:9px;padding:5px 8px;border-radius:5px;background:#e8f2fc;color:#1677d2;font-size:10px;font-weight:bold}
        .blog-preview-date{margin-bottom:8px;color:#9ca3af;font-size:11px}
        .blog-preview-title{margin:0 0 8px;color:#153b63;font-size:15px;line-height:1.5}
        .blog-preview-summary{display:-webkit-box;overflow:hidden;min-height:59px;margin:0 0 13px;color:#6b7280;font-size:12px;line-height:1.65;-webkit-box-orient:vertical;-webkit-line-clamp:3}
        .blog-preview-link{color:#1677d2;font-size:12px;font-weight:bold;text-decoration:none}
        .blog-preview-link:hover{text-decoration:underline}

        /* MENU CEPAT */
        .quick-section{margin-top:38px}
        .quick-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:15px}
        .quick-item{display:flex;align-items:center;gap:12px;padding:16px;background:#fff;border:1px solid #e5e7eb;border-radius:11px;color:#374151;text-decoration:none;transition:.2s}
        .quick-item:hover{border-color:#1677d2;color:#1677d2;transform:translateY(-2px)}
        .quick-icon{width:40px;height:40px;display:flex;align-items:center;justify-content:center;flex-shrink:0;border-radius:9px;background:#eef5fc;font-size:18px}
        .quick-text strong{display:block;margin-bottom:3px;font-size:13px}
        .quick-text span{color:#9ca3af;font-size:11px}

        /* FOOTER */
        .footer{width:100%;margin:0;padding:45px 7% 20px;background:#102d4f;color:#fff}
        .footer-content{max-width:1200px;margin:0 auto 30px;display:grid;grid-template-columns:2fr 1fr 1fr;gap:50px}
        .footer-content h3{margin:0 0 15px;color:#fff;font-size:16px}
        .footer-content p{margin:0 0 10px;color:#cbd5e1;font-size:14px;line-height:1.8;overflow-wrap:anywhere}
        .footer-links,.footer-contact{display:flex;flex-direction:column;gap:12px}
        .footer-links a,.footer-contact a{color:#cbd5e1;font-size:14px;text-decoration:none}
        .footer-links a:hover,.footer-contact a:hover{color:#fff}
        .footer-bottom{max-width:1200px;margin:auto;padding-top:20px;border-top:1px solid #36506c;color:#cbd5e1;text-align:center;font-size:13px}

        /* RESPONSIVE */
        @media(max-width:1050px){
            .navbar-inner{gap:14px;padding:0 18px}
            .nav-menu{gap:15px}
            .nav-menu a{font-size:13px}
            .profile-button{display:none}
            .product-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
        }
        @media(max-width:950px){
            .product-grid,.quick-grid,.blog-preview-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
        }
        @media(max-width:900px){
            .navbar-inner{min-height:66px;padding:0 16px;gap:12px}
            .logo-text{font-size:18px}
            .logo-icon{width:39px;height:39px}
            .logo-icon img{width:33px;height:33px}
            .menu-toggle{display:flex;margin-left:auto}
            .nav-menu{position:absolute;top:calc(100% + 1px);left:0;right:0;z-index:1100;display:none;flex-direction:column;align-items:stretch;gap:0;margin:0;padding:8px 16px 14px;background:#fff;border-top:1px solid #edf0f4;border-bottom:1px solid #e5e7eb;box-shadow:0 10px 18px rgba(15,23,42,.09)}
            .nav-menu.active{display:flex}
            .nav-menu a{display:block;padding:13px 12px;border-radius:7px;font-size:14px}
            .nav-menu a:hover,.nav-menu a.active{background:#f1f6fc}
            .nav-menu a.active:after{display:none}
            .nav-right{margin-left:0;gap:8px}
            .profile-button{display:none}
            .mobile-profile-link,.mobile-logout-link{display:block}
            .mobile-profile-link{margin-top:5px;border-top:1px solid #edf0f4}
            .mobile-logout-link{color:#dc3545!important}
            .main{padding:25px 18px 40px}
            .voucher-banner{flex-wrap:wrap}
            .footer-content{grid-template-columns:1fr;gap:25px}
            .voucher-button{width:100%}
        }
        @media(max-width:600px){
            .navbar-inner{min-height:62px;padding:0 13px;gap:9px}
            .logo{gap:7px}
            .logo-text{font-size:16px}
            .logo-icon{width:36px;height:36px;border-radius:9px}
            .logo-icon img{width:30px;height:30px}
            .menu-toggle{width:37px;height:37px;padding:8px}
            .nav-right{gap:7px}
            .cart-button{width:37px;height:37px;font-size:18px}
            .logout-button{width:37px;height:37px;padding:0;font-size:0;border-radius:8px}
            .logout-button:before{content:"↪";font-size:19px}
            .main{padding:18px 14px 35px}
            .hero{min-height:300px;padding:30px 25px;border-radius:14px}
            .hero h1{font-size:28px}
            .hero p{font-size:14px}
            .hero-buttons{flex-wrap:wrap}
            .stat-grid{grid-template-columns:1fr;gap:12px}
            .product-grid,.quick-grid,.review-preview-grid,.blog-preview-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
            .section-header{align-items:flex-start;flex-direction:column}
            .voucher-banner{padding:20px}
            .voucher-banner h2{font-size:18px}
            .footer-content{grid-template-columns:1fr;gap:25px}
        }
        @media(max-width:430px){
            .hero{padding:27px 20px}
            .hero h1{font-size:25px}
            .hero-small{font-size:10px}
            .hero-buttons{width:100%;flex-direction:column;align-items:stretch}
            .btn-primary,.btn-secondary{width:100%}
            .voucher-banner-content{align-items:flex-start}
            .voucher-banner-icon{width:45px;height:45px;font-size:22px}
            .product-grid,.quick-grid,.review-preview-grid,.blog-preview-grid{grid-template-columns:1fr}
        }
        @media(max-width:360px){
            .logo-text{font-size:14px}
            .navbar-inner{padding:0 9px;gap:6px}
            .nav-right{gap:5px}
        }
    </style>
</head>

<body>

<!-- NAVBAR -->
<header class="navbar">
    <div class="navbar-inner">

        <a href="dashboard.php" class="logo">
            <div class="logo-icon">
                <img src="<?= e($logoToko); ?>" alt="<?= e($namaToko); ?>">
            </div>
            <div class="logo-text"><?= e($namaToko); ?></div>
        </a>

        <button
            type="button"
            class="menu-toggle"
            id="menuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="navMenu"
        >
            <span></span><span></span><span></span>
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php" class="active">Beranda</a>
            <a href="produk.php">Produk</a>
            <a href="wishlist.php">Wishlist</a>
            <a href="pesanan.php">Pesanan</a>
            <a href="voucher.php">Voucher</a>
            <a href="profil.php" class="mobile-profile-link">Profil Saya</a>

            <a href="../auth/logout.php" class="mobile-logout-link"
               onclick="event.preventDefault(); document.getElementById('logoutFormMobile').submit();">
                Logout
            </a>
        </nav>

        <div class="nav-right">
            <a href="keranjang.php" class="cart-button" title="Keranjang" aria-label="Keranjang belanja">
                🛒
                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge"><?= $total_keranjang; ?></span>
                <?php endif; ?>
            </a>

            <a href="profil.php" class="profile-button">
                👤 <?= e($nama); ?>
            </a>

            <form action="../auth/logout.php" method="POST" class="logout-form">
                <?= csrf_field(); ?>
                <button type="submit" class="logout-button">Logout</button>
            </form>
        </div>

    </div>
</header>

<!-- FORM LOGOUT MOBILE -->
<form action="../auth/logout.php" method="POST" id="logoutFormMobile" style="display:none">
    <?= csrf_field(); ?>
</form>

<main class="main">

    <!-- HERO -->
    <section class="hero">
        <div class="hero-content">

            <span class="hero-small">
                🛒 <?= e($taglineToko); ?>
            </span>

            <h1>
                Mau belanja apa hari ini,
                <?= e($nama); ?>?
            </h1>

            <p><?= e($deskripsiToko); ?></p>

            <div class="hero-buttons">
                <a href="produk.php" class="btn-primary">🛒 Mulai Belanja</a>
                <a href="pesanan.php" class="btn-secondary">📦 Lihat Pesanan</a>
            </div>

        </div>
    </section>

    <!-- BANNER VOUCHER -->
    <section class="voucher-banner">
        <div class="voucher-banner-content">
            <div class="voucher-banner-icon">🎁</div>
            <div>
                <h2>Ada Voucher Menarik!</h2>
                <p>
                    Klaim voucher dan nikmati promo spesial saat belanja di
                    <?= e($namaToko); ?>. Ada kesempatan mendapatkan gratis ongkir
                    dan diskon belanja!
                </p>
            </div>
        </div>

        <a href="voucher.php" class="voucher-button">Lihat Voucher →</a>
    </section>

    <!-- STATISTIK -->
    <section class="stat-grid">
        <div class="stat-card">
            <div class="stat-icon">📦</div>
            <div>
                <span class="stat-label">Jumlah Pesanan</span>
                <strong class="stat-value"><?= $total_pesanan; ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">🔄</div>
            <div>
                <span class="stat-label">Pesanan Diproses</span>
                <strong class="stat-value"><?= $pesanan_diproses; ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">✅</div>
            <div>
                <span class="stat-label">Pesanan Selesai</span>
                <strong class="stat-value"><?= $pesanan_selesai; ?></strong>
            </div>
        </div>
    </section>

    <!-- PRODUK PILIHAN -->
    <section>
        <div class="section-header">
            <div>
                <h2>Produk Pilihan</h2>
                <p class="section-description">Pilihan produk yang tersedia untuk kamu.</p>
            </div>
            <a href="produk.php" class="section-link">Lihat Semua Produk →</a>
        </div>

        <div class="product-grid">
            <?php if (!empty($produk)): ?>
                <?php foreach ($produk as $item): ?>
                    <article class="product-card">
                        <div class="product-image">
                            <?php
                            $gambar = trim((string) ($item['gambar'] ?? ''));
                            $path_gambar = __DIR__ . '/../uploads/' . $gambar;
                            $url_gambar = '../uploads/' . $gambar;
                            ?>

                            <?php if ($gambar !== '' && is_file($path_gambar)): ?>
                                <img
                                    src="<?= e($url_gambar); ?>"
                                    alt="<?= e($item['nama_barang']); ?>"
                                >
                            <?php else: ?>
                                <div class="product-placeholder">Tidak ada gambar</div>
                            <?php endif; ?>
                        </div>

                        <div class="product-body">
                            <?php if (!empty($item['nama_kategori'])): ?>
                                <span class="product-category">
                                    <?= e($item['nama_kategori']); ?>
                                </span>
                            <?php endif; ?>

                            <h3 class="product-name"><?= e($item['nama_barang']); ?></h3>

                            <div class="product-price">
                                <?= rupiah($item['harga_jual']); ?>
                            </div>

                            <div class="product-stock">
                                Stok tersedia:
                                <?= (int) $item['stok']; ?>
                                <?= e($item['satuan']); ?>
                            </div>

                            <a href="produk.php" class="btn-product">🛒 Belanja Produk</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-product">
                    Belum ada produk yang tersedia untuk dibeli.
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ULASAN PELANGGAN -->
    <section class="review-preview-section">
        <div class="section-header">
            <div>
                <h2>Apa Kata Pelanggan?</h2>
                <p class="section-description">
                    Lihat pengalaman pelanggan lain saat berbelanja di <?= e($namaToko); ?>.
                </p>
            </div>
            <a href="../testimoni.php" class="section-link">Lihat Semua Ulasan →</a>
        </div>

        <div class="review-summary">
            <div class="review-summary-score">
                <?= number_format((float) $statistik_ulasan['rata_rata'], 1, ',', '.'); ?>
            </div>
            <div>
                <div class="review-summary-stars">★★★★★</div>
                <div class="review-summary-caption">
                    Rata-rata rating dari
                    <?= number_format((int) $statistik_ulasan['total'], 0, ',', '.'); ?>
                    ulasan pelanggan
                </div>
            </div>
        </div>

        <div class="review-preview-grid">
            <?php if (!empty($ulasan_terbaru)): ?>
                <?php foreach ($ulasan_terbaru as $ulasan):
                    $nama_pengulas = trim((string) ($ulasan['nama_pelanggan'] ?? 'Pelanggan'));
                    $rating_ulasan = max(1, min(5, (int) $ulasan['rating']));
                    $inisial_pengulas = strtoupper(substr(
                        $nama_pengulas !== '' ? $nama_pengulas : 'P',
                        0,
                        1
                    ));
                ?>
                    <article class="review-preview-card">
                        <div class="review-preview-head">
                            <div class="review-preview-avatar">
                                <?= e($inisial_pengulas); ?>
                            </div>
                            <div style="min-width:0">
                                <div class="review-preview-name"><?= e($nama_pengulas); ?></div>
                                <div class="review-preview-date">
                                    <?= !empty($ulasan['tanggal_dibuat'])
                                        ? date('d/m/Y', strtotime($ulasan['tanggal_dibuat']))
                                        : '-'; ?>
                                </div>
                            </div>
                        </div>

                        <div class="review-preview-rating">
                            <?= str_repeat('★', $rating_ulasan); ?><span style="color:#d1d5db"><?= str_repeat('★', 5 - $rating_ulasan); ?></span>
                        </div>

                        <p class="review-preview-comment">
                            <?= nl2br(e($ulasan['komentar'])); ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="review-preview-empty">
                    Belum ada ulasan pelanggan. Jadilah pelanggan pertama yang membagikan
                    pengalaman belanja di <?= e($namaToko); ?>.
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- BLOG / BERITA -->
    <section class="blog-preview-section">
        <div class="section-header">
            <div>
                <h2>Blog & Informasi Terbaru</h2>
                <p class="section-description">
                    Temukan tips belanja, informasi produk, promo, dan berita dari <?= e($namaToko); ?>.
                </p>
            </div>
            <a href="../blog.php" class="section-link">Lihat Semua Berita →</a>
        </div>

        <div class="blog-preview-grid">
            <?php if (!empty($blog_terbaru)): ?>
                <?php foreach ($blog_terbaru as $artikel):
                    $gambar_blog = trim((string) ($artikel['gambar'] ?? ''));
                    $path_blog = __DIR__ . '/../uploads/' . $gambar_blog;
                    $url_blog = '../uploads/' . $gambar_blog;
                ?>
                    <article class="blog-preview-card">
                        <div class="blog-preview-image">
                            <?php if ($gambar_blog !== '' && is_file($path_blog)): ?>
                                <img src="<?= e($url_blog); ?>" alt="<?= e($artikel['judul']); ?>">
                            <?php else: ?>
                                <div class="blog-preview-no-image">Tidak ada gambar</div>
                            <?php endif; ?>
                        </div>

                        <div class="blog-preview-body">
                            <span class="blog-preview-category">
                                <?= e($artikel['kategori'] ?? 'Informasi'); ?>
                            </span>

                            <div class="blog-preview-date">
                                📅
                                <?= !empty($artikel['tanggal_dibuat'])
                                    ? date('d M Y', strtotime($artikel['tanggal_dibuat']))
                                    : '-'; ?>
                            </div>

                            <h3 class="blog-preview-title"><?= e($artikel['judul']); ?></h3>

                            <p class="blog-preview-summary">
                                <?= e(
                                    $artikel['ringkasan']
                                    ?: 'Baca informasi selengkapnya dari ' . $namaToko . '.'
                                ); ?>
                            </p>

                            <a
                                href="../baca_blog.php?slug=<?= urlencode((string) $artikel['slug']); ?>"
                                class="blog-preview-link"
                            >
                                Baca Selengkapnya →
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="blog-preview-empty">
                    Belum ada berita atau artikel yang diterbitkan.
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- MENU CEPAT -->
    <section class="quick-section">
        <div class="section-header">
            <div>
                <h2>Menu Cepat</h2>
                <p class="section-description">Akses fitur <?= e($namaToko); ?> dengan cepat.</p>
            </div>
        </div>

        <div class="quick-grid">
            <a href="produk.php" class="quick-item">
                <div class="quick-icon">🛒</div>
                <div class="quick-text">
                    <strong>Semua Produk</strong>
                    <span>Lihat produk</span>
                </div>
            </a>

            <a href="wishlist.php" class="quick-item">
                <div class="quick-icon">📋</div>
                <div class="quick-text">
                    <strong>Wishlist</strong>
                    <span><?= $total_wishlist; ?> produk tersimpan</span>
                </div>
            </a>

            <a href="keranjang.php" class="quick-item">
                <div class="quick-icon">🛍️</div>
                <div class="quick-text">
                    <strong>Keranjang</strong>
                    <span>Barang belanjaan</span>
                </div>
            </a>

            <a href="pesanan.php" class="quick-item">
                <div class="quick-icon">📦</div>
                <div class="quick-text">
                    <strong>Pesanan Saya</strong>
                    <span>Lihat status pesanan</span>
                </div>
            </a>

            <a href="voucher.php" class="quick-item">
                <div class="quick-icon">🎟️</div>
                <div class="quick-text">
                    <strong>Voucher & Promo</strong>
                    <span>Klaim voucher belanja</span>
                </div>
            </a>

            <a href="profil.php" class="quick-item">
                <div class="quick-icon">👤</div>
                <div class="quick-text">
                    <strong>Profil Saya</strong>
                    <span>Kelola akun</span>
                </div>
            </a>
        </div>
    </section>

</main>

<!-- FOOTER -->
<footer class="footer">
    <div class="footer-content">

        <div class="footer-about">
            <h3><?= e($namaToko); ?></h3>
            <p><?= e($deskripsiToko); ?></p>
        </div>

        <div>
            <h3>Tautan</h3>
            <div class="footer-links">
                <a href="dashboard.php">Beranda</a>
                <a href="produk.php">Produk</a>
                <a href="wishlist.php">Wishlist</a>
                <a href="pesanan.php">Pesanan Saya</a>
                <a href="voucher.php">Voucher & Promo</a>
                <a href="../tentang_kami.php">Tentang Kami</a>
                <a href="../testimoni.php">Ulasan</a>
                <a href="../blog.php">Blog / Berita</a>
                <a href="../syarat_ketentuan.php">Syarat dan Ketentuan</a>
                <a href="../kebijakan_privasi.php">Kebijakan dan Privasi</a>
                <a href="../faq.php">FAQ</a>
            </div>
        </div>

        <div>
            <h3>Kontak</h3>
            <div class="footer-contact">

                <?php if ($alamatToko !== ''): ?>
                    <p>📍 <?= nl2br(e($alamatToko)); ?></p>
                <?php endif; ?>

                <?php if ($teleponToko !== ''): ?>
                    <p>☎ <?= e($teleponToko); ?></p>
                <?php endif; ?>

                <?php if ($whatsappToko !== ''): ?>
                    <?php
                    $nomorWhatsapp = preg_replace('/[^0-9]/', '', $whatsappToko);
                    ?>
                    <?php if ($nomorWhatsapp !== ''): ?>
                        <a href="https://wa.me/<?= e($nomorWhatsapp); ?>" target="_blank" rel="noopener noreferrer">
                            💬 WhatsApp: <?= e($whatsappToko); ?>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($emailToko !== '' && filter_var($emailToko, FILTER_VALIDATE_EMAIL)): ?>
                    <a href="mailto:<?= e($emailToko); ?>">✉ <?= e($emailToko); ?></a>
                <?php endif; ?>

                <p>🕒 07.00 - 19.00 WIB</p>

            </div>
        </div>

    </div>

    <div class="footer-bottom">
        © <?= date('Y'); ?> <?= e($namaToko); ?>. Semua hak dilindungi.
    </div>
</footer>

<script>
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
    link.addEventListener('click', function() {
        closeMenu();
    });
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
</script>

</body>
</html>
