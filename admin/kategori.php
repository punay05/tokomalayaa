
<?php
require_once "../config/security.php";
require_once "../config/database.php";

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


/* =========================================================
   AUTH
========================================================= */
if (!isset($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

/* =========================================================
   HELPER
========================================================= */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function panjang_teks(string $teks): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($teks, 'UTF-8');
    }

    if (function_exists('iconv_strlen')) {
        $hasil = iconv_strlen($teks, 'UTF-8');
        if ($hasil !== false) {
            return $hasil;
        }
    }

    return strlen($teks);
}

function redirect_kategori(string $type, string $message): void
{
    $_SESSION['flash_kategori'] = [
        'type' => $type,
        'message' => $message
    ];

    $params = [];

    if (isset($_POST['embed']) && $_POST['embed'] === '1') {
        $params['embed'] = '1';
    }

    $keyword = trim((string)($_POST['q'] ?? ''));
    if ($keyword !== '') {
        $params['q'] = $keyword;
    }

    $url = 'kategori.php';
    if ($params) {
        $url .= '?' . http_build_query($params);
    }

    header("Location: " . $url);
    exit;
}

function log_kategori_error(Throwable $e): void
{
    error_log('[Admin Kategori] ' . $e->getMessage());
}

$nama_user = $_SESSION['nama'] ?? 'Admin';
$pesan = '';
$pesan_type = '';

/* =========================================================
   FLASH MESSAGE
========================================================= */
if (isset($_SESSION['flash_kategori'])) {
    $flash = $_SESSION['flash_kategori'];
    $pesan = (string)($flash['message'] ?? '');
    $pesan_type = ($flash['type'] ?? '') === 'error' ? 'error' : 'success';
    unset($_SESSION['flash_kategori']);
}

/* =========================================================
   PROSES POST + CSRF
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $embed_post = ($_POST['embed'] ?? '') === '1';

    /* -----------------------------------------
       TAMBAH KATEGORI
    ----------------------------------------- */
    if (isset($_POST['tambah_kategori'])) {
        $nama_kategori = trim((string)($_POST['nama_kategori'] ?? ''));

        if ($nama_kategori === '') {
            redirect_kategori('error', 'Nama kategori wajib diisi.');
        }

        if (panjang_teks($nama_kategori) > 100) {
            redirect_kategori('error', 'Nama kategori maksimal 100 karakter.');
        }

        try {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_kategori
                 FROM kategori
                 WHERE nama_kategori = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "s", $nama_kategori);
            mysqli_stmt_execute($stmt);
            $cek = mysqli_stmt_get_result($stmt);
            $duplikat = mysqli_num_rows($cek) > 0;
            mysqli_stmt_close($stmt);

            if ($duplikat) {
                redirect_kategori('error', 'Kategori tersebut sudah ada.');
            }

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO kategori (nama_kategori) VALUES (?)"
            );

            mysqli_stmt_bind_param($stmt, "s", $nama_kategori);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            redirect_kategori('success', 'Kategori berhasil ditambahkan.');
        } catch (Throwable $e) {
            log_kategori_error($e);
            redirect_kategori('error', 'Kategori gagal ditambahkan. Silakan coba kembali.');
        }
    }

    /* -----------------------------------------
       EDIT KATEGORI
    ----------------------------------------- */
    if (isset($_POST['edit_kategori'])) {
        $id_kategori = (int)($_POST['id_kategori'] ?? 0);
        $nama_kategori = trim((string)($_POST['nama_kategori'] ?? ''));

        if ($id_kategori <= 0 || $nama_kategori === '') {
            redirect_kategori('error', 'Data kategori tidak lengkap.');
        }

        if (panjang_teks($nama_kategori) > 100) {
            redirect_kategori('error', 'Nama kategori maksimal 100 karakter.');
        }

        try {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_kategori
                 FROM kategori
                 WHERE nama_kategori = ?
                   AND id_kategori <> ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "si", $nama_kategori, $id_kategori);
            mysqli_stmt_execute($stmt);
            $cek = mysqli_stmt_get_result($stmt);
            $duplikat = mysqli_num_rows($cek) > 0;
            mysqli_stmt_close($stmt);

            if ($duplikat) {
                redirect_kategori('error', 'Nama kategori sudah digunakan.');
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE kategori
                 SET nama_kategori = ?
                 WHERE id_kategori = ?"
            );

            mysqli_stmt_bind_param($stmt, "si", $nama_kategori, $id_kategori);
            mysqli_stmt_execute($stmt);
            $berubah = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);

            if ($berubah >= 0) {
                redirect_kategori('success', 'Kategori berhasil diperbarui.');
            }

            redirect_kategori('error', 'Kategori gagal diperbarui.');
        } catch (Throwable $e) {
            log_kategori_error($e);
            redirect_kategori('error', 'Kategori gagal diperbarui. Silakan coba kembali.');
        }
    }

    /* -----------------------------------------
       HAPUS KATEGORI
    ----------------------------------------- */
    if (isset($_POST['hapus_kategori'])) {
        $id_kategori = (int)($_POST['id_kategori'] ?? 0);

        if ($id_kategori <= 0) {
            redirect_kategori('error', 'ID kategori tidak valid.');
        }

        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_kategori
                 FROM kategori
                 WHERE id_kategori = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, "i", $id_kategori);
            mysqli_stmt_execute($stmt);
            $kategori = mysqli_stmt_get_result($stmt);
            $kategori_ada = mysqli_num_rows($kategori) > 0;
            mysqli_stmt_close($stmt);

            if (!$kategori_ada) {
                mysqli_rollback($conn);
                redirect_kategori('error', 'Kategori tidak ditemukan.');
            }

            $stmt = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM barang
                 WHERE id_kategori = ?"
            );

            mysqli_stmt_bind_param($stmt, "i", $id_kategori);
            mysqli_stmt_execute($stmt);
            $hasil = mysqli_stmt_get_result($stmt);
            $row = mysqli_fetch_assoc($hasil);
            mysqli_stmt_close($stmt);

            $jumlah_produk = (int)($row['total'] ?? 0);

            if ($jumlah_produk > 0) {
                mysqli_rollback($conn);
                redirect_kategori(
                    'error',
                    "Kategori tidak dapat dihapus karena masih digunakan oleh {$jumlah_produk} produk."
                );
            }

            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM kategori WHERE id_kategori = ?"
            );

            mysqli_stmt_bind_param($stmt, "i", $id_kategori);
            mysqli_stmt_execute($stmt);
            $terhapus = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);

            if ($terhapus !== 1) {
                mysqli_rollback($conn);
                redirect_kategori('error', 'Kategori gagal dihapus atau sudah tidak tersedia.');
            }

            mysqli_commit($conn);
            redirect_kategori('success', 'Kategori berhasil dihapus.');
        } catch (Throwable $e) {
            try {
                mysqli_rollback($conn);
            } catch (Throwable $rollbackError) {
                log_kategori_error($rollbackError);
            }

            log_kategori_error($e);
            redirect_kategori('error', 'Kategori gagal dihapus. Silakan coba kembali.');
        }
    }

    redirect_kategori('error', 'Permintaan tidak dikenali.');
}

/* =========================================================
   PENCARIAN
========================================================= */
$keyword = trim((string)($_GET['q'] ?? ''));

if ($keyword !== '') {
    $like = '%' . $keyword . '%';

    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            k.id_kategori,
            k.nama_kategori,
            COUNT(b.id_barang) AS jumlah_produk
         FROM kategori k
         LEFT JOIN barang b ON b.id_kategori = k.id_kategori
         WHERE k.nama_kategori LIKE ?
         GROUP BY k.id_kategori, k.nama_kategori
         ORDER BY k.nama_kategori ASC"
    );

    mysqli_stmt_bind_param($stmt, "s", $like);
    mysqli_stmt_execute($stmt);
    $result_kategori = mysqli_stmt_get_result($stmt);
} else {
    $result_kategori = mysqli_query(
        $conn,
        "SELECT
            k.id_kategori,
            k.nama_kategori,
            COUNT(b.id_barang) AS jumlah_produk
         FROM kategori k
         LEFT JOIN barang b ON b.id_kategori = k.id_kategori
         GROUP BY k.id_kategori, k.nama_kategori
         ORDER BY k.nama_kategori ASC"
    );
}

/* =========================================================
   STATISTIK
========================================================= */
$total_kategori = 0;
$q_total = mysqli_query($conn, "SELECT COUNT(*) AS total FROM kategori");

if ($q_total) {
    $total_kategori = (int)(mysqli_fetch_assoc($q_total)['total'] ?? 0);
}

$total_produk = 0;
$q_produk = mysqli_query($conn, "SELECT COUNT(*) AS total FROM barang");

if ($q_produk) {
    $total_produk = (int)(mysqli_fetch_assoc($q_produk)['total'] ?? 0);
}

$total_kategori_terisi = 0;
$q_terisi = mysqli_query(
    $conn,
    "SELECT COUNT(DISTINCT id_kategori) AS total
     FROM barang
     WHERE id_kategori IS NOT NULL"
);

if ($q_terisi) {
    $total_kategori_terisi = (int)(mysqli_fetch_assoc($q_terisi)['total'] ?? 0);
}

$persen_kategori = $total_kategori > 0
    ? min(100, round(($total_kategori_terisi / $total_kategori) * 100))
    : 0;

$is_embed = isset($_GET['embed']) && $_GET['embed'] === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kategori - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Arial,Helvetica,sans-serif;background:#f5f7fb;color:#1e293b}
button,input{font-family:inherit}
.topbar{height:72px;background:#fff;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 24px;position:sticky;top:0;z-index:900}
.topbar-left{display:flex;align-items:center;gap:14px}
.hamburger{width:42px;height:42px;border:none;border-radius:10px;background:#f1f5f9;color:#1e293b;font-size:23px;cursor:pointer}
.hamburger:hover{background:#e2e8f0}
.brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:#111827}
.brand-logo,.drawer-logo{width:44px;height:44px;border-radius:10px;background:#1677d2;display:flex;align-items:center;justify-content:center;overflow:hidden}
.brand-logo img,.drawer-logo img{width:100%;height:100%;object-fit:contain}
.brand-text{display:flex;flex-direction:column;line-height:1.2}
.brand-text strong{font-size:17px;font-weight:800}
.brand-text span{font-size:12px;color:#64748b;margin-top:3px}
.top-user{display:flex;align-items:center;gap:10px;padding:6px 10px;border:1px solid #e2e8f0;border-radius:12px}
.top-avatar,.drawer-avatar{border-radius:50%;background:#e0efff;color:#1265a7;display:flex;align-items:center;justify-content:center;font-weight:800}
.top-avatar{width:38px;height:38px}
.top-user-info,.drawer-user-info{display:flex;flex-direction:column}
.top-user-info strong{font-size:14px}
.top-user-info span,.drawer-user-info span{font-size:12px;color:#64748b;margin-top:2px}
.menu-overlay{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:1000;opacity:0;visibility:hidden;transition:.25s}
.menu-overlay.show{opacity:1;visibility:visible}
.drawer{position:fixed;top:0;left:0;width:335px;height:100vh;background:#fff;z-index:1100;transform:translateX(-100%);transition:transform .28s ease;display:flex;flex-direction:column;box-shadow:8px 0 30px rgba(15,23,42,.12)}
.drawer.show{transform:translateX(0)}
.drawer-header{min-height:88px;padding:18px 20px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between}
.drawer-brand{display:flex;align-items:center;gap:12px}
.drawer-logo{width:46px;height:46px}
.drawer-brand-text{display:flex;flex-direction:column}
.drawer-brand-text strong{font-size:18px;font-weight:800}
.drawer-brand-text span{font-size:12px;color:#64748b;margin-top:3px}
.drawer-close{width:40px;height:40px;border:none;border-radius:10px;background:#f1f5f9;font-size:25px;cursor:pointer}
.drawer-user{margin:20px;padding:14px;border:1px solid #dbe4ee;background:#f8fafc;border-radius:14px;display:flex;align-items:center;gap:12px}
.drawer-avatar{width:48px;height:48px;font-size:17px}
.drawer-user-info strong{font-size:15px}
.drawer-menu{padding:0 14px 20px;overflow-y:auto;flex:1}
.menu-label{padding:10px 12px;margin-bottom:7px;font-size:11px;font-weight:800;color:#94a3b8;letter-spacing:.5px}
.menu-link{min-height:45px;display:flex;align-items:center;gap:12px;padding:10px 12px;margin-bottom:4px;border-radius:9px;color:#475569;font-size:14px;font-weight:700;text-decoration:none;transition:.2s}
.menu-link:hover{background:#f1f5f9;color:#1677d2}
.menu-link.active{background:#e8f3ff;color:#1677d2;font-weight:800;border-left:3px solid #1677d2}
.menu-icon{width:25px;min-width:25px;text-align:center;font-size:18px}
.drawer-footer{border-top:1px solid #e5e7eb;padding:14px}
.logout-link{min-height:45px;padding:10px 12px;display:flex;align-items:center;gap:12px;text-decoration:none;border-radius:9px;color:#ef4444;font-size:14px;font-weight:700}
.logout-link:hover{background:#fef2f2}
.main{max-width:1200px;margin:auto;padding:30px 24px 50px}
.page-header{margin-bottom:24px}
.page-header h1{font-size:28px;color:#102a43;margin-bottom:7px}
.page-header p{color:#64748b;font-size:14px}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:18px;margin-bottom:22px}
.stat-card{background:#fff;border:1px solid #e5e7eb;border-radius:15px;padding:20px;box-shadow:0 3px 12px rgba(15,23,42,.04)}
.stat-title{display:block;color:#64748b;font-size:13px;font-weight:600;margin-bottom:10px}
.stat-number{font-size:26px;font-weight:800;color:#155fa0}
.stat-desc{margin-top:5px;font-size:12px;color:#64748b}
.content-card{background:#fff;border:1px solid #e5e7eb;border-radius:15px;padding:22px;box-shadow:0 3px 12px rgba(15,23,42,.04)}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:20px}
.search-form{display:flex;flex:1;max-width:420px;gap:8px}
.search-form input{width:100%;height:42px;border:1px solid #dbe4ee;border-radius:9px;padding:0 13px;outline:none;font-size:13px}
.search-form input:focus,.form-group input:focus{border-color:#1677d2;box-shadow:0 0 0 3px rgba(22,119,210,.10)}
.btn{min-height:42px;border:none;border-radius:9px;padding:0 16px;cursor:pointer;font-size:13px;font-weight:700}
.btn-primary{background:#1677d2;color:#fff}
.btn-primary:hover{background:#1268ba}
.btn-light{background:#f1f5f9;color:#334155}
.btn-edit{background:#e8f3ff;color:#1677d2}
.btn-delete{background:#fef2f2;color:#dc2626}
.alert{padding:13px 15px;border-radius:10px;margin-bottom:18px;font-size:13px;font-weight:600}
.alert.success{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0}
.alert.error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.table-wrap{width:100%;overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead th{background:#f8fafc;color:#64748b;font-size:12px;font-weight:800;text-align:left;padding:13px 14px;border-bottom:1px solid #e5e7eb}
tbody td{padding:14px;border-bottom:1px solid #eef2f7;font-size:13px;color:#334155}
tbody tr:hover{background:#fbfdff}
.category-name{font-weight:700;color:#1e293b}
.count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:28px;padding:0 9px;background:#e8f3ff;color:#1677d2;border-radius:8px;font-weight:800}
.actions{display:flex;gap:7px}
.action-btn{min-height:34px;padding:0 11px;border:none;border-radius:7px;cursor:pointer;font-size:12px;font-weight:700}
.empty{text-align:center;padding:45px 20px;color:#94a3b8;font-size:13px}
.modal{position:fixed;inset:0;background:rgba(15,23,42,.48);display:none;align-items:center;justify-content:center;padding:20px;z-index:1200}
.modal.show{display:flex}
.modal-box{width:100%;max-width:440px;background:#fff;border-radius:15px;padding:24px;box-shadow:0 15px 45px rgba(15,23,42,.20)}
.modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}
.modal-header h2{font-size:19px}
.modal-close{width:36px;height:36px;border:none;border-radius:8px;background:#f1f5f9;font-size:22px;cursor:pointer}
.form-group{margin-bottom:17px}
.form-group label{display:block;margin-bottom:7px;font-size:13px;font-weight:700;color:#334155}
.form-group input{width:100%;height:44px;border:1px solid #dbe4ee;border-radius:9px;padding:0 12px;outline:none;font-size:14px}
.modal-footer{display:flex;justify-content:flex-end;gap:9px;margin-top:20px}
@media(max-width:850px){.stats{grid-template-columns:1fr}.toolbar{align-items:stretch;flex-direction:column}.search-form{max-width:none}}
@media(max-width:700px){.topbar{padding:0 15px}.brand-text,.top-user-info{display:none}.top-user{border:none;padding:4px}.main{padding:24px 15px 40px}.page-header h1{font-size:24px}}
@media(max-width:430px){.drawer{width:300px}.content-card{padding:15px}.search-form{flex-direction:column}.search-form .btn{width:100%}}
.embedded-mode .topbar,.embedded-mode .drawer,.embedded-mode .menu-overlay{display:none!important}
.embedded-mode .main{max-width:none;margin:0;padding:8px 8px 24px}
.embedded-mode .page-header{display:none}
.embedded-mode .stats{grid-template-columns:repeat(3,minmax(0,1fr))}
@media(max-width:700px){.embedded-mode .stats{grid-template-columns:1fr}}
</style>
</head>

<body class="<?= $is_embed ? 'embedded-mode' : '' ?>">

<div class="menu-overlay" id="menuOverlay" onclick="closeMenu()"></div>

<aside class="drawer" id="drawer">
    <div class="drawer-header">
        <div class="drawer-brand">
            <div class="drawer-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin / Pemilik</span>
            </div>
        </div>
        <button type="button" class="drawer-close" onclick="closeMenu()" aria-label="Tutup menu">×</button>
    </div>

    <div class="drawer-user">
        <div class="drawer-avatar"><?= e(strtoupper(substr($nama_user, 0, 1))) ?></div>
        <div class="drawer-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

    <nav class="drawer-menu">
        <div class="menu-label">MENU UTAMA</div>
        <a href="dashboard.php" class="menu-link"><span class="menu-icon">🏠</span>Dashboard</a>
        <a href="produk.php" class="menu-link"><span class="menu-icon">📦</span>Produk</a>
        <a href="kategori.php" class="menu-link active"><span class="menu-icon">🏷️</span>Kategori</a>
        <a href="pengguna.php" class="menu-link"><span class="menu-icon">👥</span>Pengguna</a>
        <a href="pesanan.php" class="menu-link"><span class="menu-icon">🛒</span>Pesanan Online</a>
        <a href="stok.php" class="menu-link"><span class="menu-icon">📦</span>Stok</a>
        <a href="laporan.php" class="menu-link"><span class="menu-icon">📊</span>Laporan</a>
        <div class="menu-label">AKUN</div>
        <a href="profil.php" class="menu-link"><span class="menu-icon">👤</span>Profil</a>
    </nav>

    <div class="drawer-footer">
        <form method="POST" action="../auth/logout.php" onsubmit="return confirm('Apakah kamu yakin ingin keluar?');">
            <?= csrf_field() ?>
            <button type="submit" class="logout-link" style="width:100%;border:0;background:transparent;text-align:left;cursor:pointer;">
                <span class="menu-icon">🚪</span>Keluar
            </button>
        </form>
    </div>
</aside>

<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="hamburger" onclick="toggleMenu()" aria-label="Buka menu">☰</button>
        <a href="dashboard.php" class="brand">
            <div class="brand-logo"><img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"></div>
            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin</span>
            </div>
        </a>
    </div>

    <div class="top-user">
        <div class="top-avatar"><?= e(strtoupper(substr($nama_user, 0, 1))) ?></div>
        <div class="top-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin</span>
        </div>
    </div>
</header>

<main class="main">
    <div class="page-header">
        <h1>Manajemen Kategori</h1>
        <p>Kelola kategori produk <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= $pesan_type === 'error' ? 'error' : 'success' ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <span class="stat-title">Total Kategori</span>
            <div class="stat-number"><?= number_format($total_kategori) ?></div>
            <div class="stat-desc">Kategori yang tersedia</div>
        </div>
        <div class="stat-card">
            <span class="stat-title">Total Produk</span>
            <div class="stat-number"><?= number_format($total_produk) ?></div>
            <div class="stat-desc">Produk yang terdaftar</div>
        </div>
        <div class="stat-card">
            <span class="stat-title">Kategori Terisi</span>
            <div class="stat-number"><?= number_format($total_kategori_terisi) ?></div>
            <div class="stat-desc"><?= $persen_kategori ?>% kategori memiliki produk</div>
        </div>
    </section>

    <section class="content-card">
        <div class="toolbar">
            <form method="GET" class="search-form">
                <?php if ($is_embed): ?>
                    <input type="hidden" name="embed" value="1">
                <?php endif; ?>

                <input
                    type="text"
                    name="q"
                    value="<?= e($keyword) ?>"
                    placeholder="Cari kategori..."
                >
                <button type="submit" class="btn btn-light">Cari</button>

                <?php if ($keyword !== ''): ?>
                    <a href="kategori.php<?= $is_embed ? '?embed=1' : '' ?>"
                       class="btn btn-light"
                       style="display:flex;align-items:center;text-decoration:none;">
                        Reset
                    </a>
                <?php endif; ?>
            </form>

            <button type="button" class="btn btn-primary" onclick="openTambah()">
                + Tambah Kategori
            </button>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th width="70">No</th>
                        <th>Nama Kategori</th>
                        <th width="160">Jumlah Produk</th>
                        <th width="190">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $no = 1;
                if ($result_kategori && mysqli_num_rows($result_kategori) > 0):
                    while ($row = mysqli_fetch_assoc($result_kategori)):
                ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><span class="category-name"><?= e($row['nama_kategori']) ?></span></td>
                        <td><span class="count-badge"><?= number_format((int)$row['jumlah_produk']) ?></span></td>
                        <td>
                            <div class="actions">
                                <button
                                    type="button"
                                    class="action-btn btn-edit"
                                    onclick='openEdit(
                                        <?= (int)$row["id_kategori"] ?>,
                                        <?= json_encode(
                                            $row["nama_kategori"],
                                            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                                        ) ?>
                                    )'
                                >Edit</button>

                                <form method="POST" onsubmit="return confirm('Yakin ingin menghapus kategori ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id_kategori" value="<?= (int)$row['id_kategori'] ?>">
                                    <input type="hidden" name="hapus_kategori" value="1">
                                    <input type="hidden" name="q" value="<?= e($keyword) ?>">
                                    <?php if ($is_embed): ?>
                                        <input type="hidden" name="embed" value="1">
                                    <?php endif; ?>
                                    <button type="submit" class="action-btn btn-delete">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="4">
                            <div class="empty">
                                <?= $keyword !== '' ? 'Kategori yang dicari tidak ditemukan.' : 'Belum ada kategori.' ?>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- MODAL TAMBAH -->
<div class="modal" id="modalTambah" onclick="closeModalOutside(event, 'modalTambah')">
    <div class="modal-box">
        <div class="modal-header">
            <h2>Tambah Kategori</h2>
            <button type="button" class="modal-close" onclick="closeModal('modalTambah')" aria-label="Tutup">×</button>
        </div>

        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="q" value="<?= e($keyword) ?>">
            <?php if ($is_embed): ?>
                <input type="hidden" name="embed" value="1">
            <?php endif; ?>

            <div class="form-group">
                <label for="nama_kategori_tambah">Nama Kategori</label>
                <input
                    type="text"
                    id="nama_kategori_tambah"
                    name="nama_kategori"
                    maxlength="100"
                    placeholder="Contoh: Minuman"
                    required
                >
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('modalTambah')">Batal</button>
                <button type="submit" name="tambah_kategori" value="1" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT -->
<div class="modal" id="modalEdit" onclick="closeModalOutside(event, 'modalEdit')">
    <div class="modal-box">
        <div class="modal-header">
            <h2>Edit Kategori</h2>
            <button type="button" class="modal-close" onclick="closeModal('modalEdit')" aria-label="Tutup">×</button>
        </div>

        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="id_kategori" id="edit_id_kategori">
            <input type="hidden" name="q" value="<?= e($keyword) ?>">
            <?php if ($is_embed): ?>
                <input type="hidden" name="embed" value="1">
            <?php endif; ?>

            <div class="form-group">
                <label for="edit_nama_kategori">Nama Kategori</label>
                <input
                    type="text"
                    id="edit_nama_kategori"
                    name="nama_kategori"
                    maxlength="100"
                    required
                >
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light" onclick="closeModal('modalEdit')">Batal</button>
                <button type="submit" name="edit_kategori" value="1" class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
function openMenu() {
    document.getElementById('drawer').classList.add('show');
    document.getElementById('menuOverlay').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeMenu() {
    document.getElementById('drawer').classList.remove('show');
    document.getElementById('menuOverlay').classList.remove('show');
    document.body.style.overflow = '';
}

function toggleMenu() {
    const drawer = document.getElementById('drawer');

    if (drawer.classList.contains('show')) {
        closeMenu();
    } else {
        openMenu();
    }
}

function openTambah() {
    document.getElementById('modalTambah').classList.add('show');
    setTimeout(function () {
        document.getElementById('nama_kategori_tambah').focus();
    }, 100);
}

function openEdit(id, nama) {
    document.getElementById('edit_id_kategori').value = id;
    document.getElementById('edit_nama_kategori').value = nama;
    document.getElementById('modalEdit').classList.add('show');

    setTimeout(function () {
        document.getElementById('edit_nama_kategori').focus();
    }, 100);
}

function closeModal(id) {
    document.getElementById(id).classList.remove('show');
}

function closeModalOutside(event, id) {
    if (event.target.id === id) {
        closeModal(id);
    }
}

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeMenu();
        closeModal('modalTambah');
        closeModal('modalEdit');
    }
});
</script>

</body>
</html>
