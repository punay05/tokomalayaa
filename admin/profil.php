
<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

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


// =========================================================
// AUTHENTICATION
// =========================================================
if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

$role_session = $_SESSION['role'] ?? '';

if (!in_array($role_session, ['admin', 'pemilik'], true)) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$id_user = (int) $_SESSION['id_user'];

$pesan = '';
$error = '';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function panjang_teks(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

// =========================================================
// FLASH MESSAGE
// =========================================================
if (isset($_SESSION['profil_flash'])) {
    $flash = $_SESSION['profil_flash'];

    if (($flash['type'] ?? '') === 'success') {
        $pesan = (string) ($flash['message'] ?? '');
    } else {
        $error = (string) ($flash['message'] ?? '');
    }

    unset($_SESSION['profil_flash']);
}

// =========================================================
// AMBIL DATA PENGGUNA
// =========================================================
try {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_user, nama, username, role
         FROM users
         WHERE id_user = ?
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

} catch (Throwable $e) {
    error_log('Admin profil - gagal mengambil data: ' . $e->getMessage());

    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data profil.');
}

if (!$user) {
    session_unset();
    session_destroy();

    header('Location: ../auth/login.php');
    exit;
}

// =========================================================
// UPDATE PROFIL
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_csrf();

    $nama_baru = trim((string) ($_POST['nama'] ?? ''));
    $username_baru = trim((string) ($_POST['username'] ?? ''));

    if ($nama_baru === '' || $username_baru === '') {
        $error = 'Nama dan username wajib diisi.';

    } elseif (
        panjang_teks($nama_baru) > 100 ||
        panjang_teks($username_baru) > 100
    ) {
        $error = 'Nama atau username terlalu panjang.';

    } elseif (preg_match('/[\x00-\x1F\x7F]/', $username_baru)) {
        $error = 'Username mengandung karakter yang tidak valid.';

    } else {

        try {
            // Periksa username agar tidak digunakan akun lain.
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_user
                 FROM users
                 WHERE username = ?
                 AND id_user <> ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'si',
                $username_baru,
                $id_user
            );

            mysqli_stmt_execute($stmt);

            $cek = mysqli_stmt_get_result($stmt);
            $duplikat = mysqli_num_rows($cek) > 0;

            mysqli_stmt_close($stmt);

            if ($duplikat) {
                $error = 'Username sudah digunakan akun lain.';

            } else {

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE users
                     SET nama = ?, username = ?
                     WHERE id_user = ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'ssi',
                    $nama_baru,
                    $username_baru,
                    $id_user
                );

                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                // Perbarui nama pada session.
                $_SESSION['nama'] = $nama_baru;

                // Pesan sukses menggunakan flash message.
                $_SESSION['profil_flash'] = [
                    'type' => 'success',
                    'message' => 'Profil berhasil diperbarui.'
                ];

                // PRG: mencegah pengiriman ulang form saat refresh.
                header('Location: profil.php');
                exit;
            }

        } catch (Throwable $e) {
            error_log('Admin profil - gagal memperbarui: ' . $e->getMessage());

            $error = 'Profil gagal diperbarui. Periksa kembali username atau coba lagi.';
        }
    }

    // Pertahankan input apabila validasi gagal.
    if ($error !== '') {
        $user['nama'] = $nama_baru;
        $user['username'] = $username_baru;
    }
}

// =========================================================
// DATA TAMPILAN
// =========================================================
$nama = $user['nama'] ?? ($_SESSION['nama'] ?? 'Pengguna');
$role = $user['role'] ?? $role_session;

if (function_exists('mb_substr')) {
    $inisial = mb_strtoupper(
        mb_substr($nama, 0, 1, 'UTF-8'),
        'UTF-8'
    );
} else {
    $inisial = strtoupper(substr($nama, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Profil - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f7fb;
    color: #172033;
}

body.menu-open {
    overflow: hidden;
}

a {
    text-decoration: none;
}

/* =========================================================
   DRAWER
========================================================= */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,.45);
    z-index: 1000;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: .25s;
}

.menu-overlay.show {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.drawer {
    position: fixed;
    top: 0;
    left: 0;
    width: 335px;
    max-width: 86%;
    height: 100vh;
    height: 100dvh;
    background: #fff;
    z-index: 1100;
    transform: translateX(-100%);
    transition: .28s;
    display: flex;
    flex-direction: column;
    box-shadow: 8px 0 30px rgba(15,23,42,.12);
}

.drawer.show {
    transform: translateX(0);
}

.drawer-header {
    min-height: 75px;
    padding: 14px 22px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.drawer-brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.drawer-logo {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    background: #1677d2;
    overflow: hidden;
}

.drawer-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.drawer-brand-text {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.drawer-brand-text strong {
    font-size: 15px;
    font-weight: 700;
    color: #172b45;
}

.drawer-brand-text span {
    font-size: 11px;
    color: #64748b;
}

.drawer-close {
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 9px;
    background: #f1f5f9;
    font-size: 22px;
    cursor: pointer;
    color: #334155;
}

.drawer-user {
    margin: 17px 18px 12px;
    padding: 13px;
    border: 1px solid #dbe4ee;
    background: #f8fafc;
    border-radius: 12px;
    display: flex;
    align-items: center;
    gap: 11px;
}

.drawer-avatar {
    width: 39px;
    height: 39px;
    min-width: 39px;
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 700;
}

.drawer-user-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.drawer-user-info strong {
    font-size: 13px;
    font-weight: 700;
    color: #172b45;
    overflow-wrap: anywhere;
}

.drawer-user-info span {
    font-size: 11px;
    color: #64748b;
}

.drawer-menu {
    padding: 9px 15px 20px;
    overflow-y: auto;
    flex: 1;
}

.menu-label {
    padding: 10px 12px 8px;
    margin-bottom: 4px;
    font-size: 10px;
    font-weight: 700;
    color: #94a3b8;
    letter-spacing: 1px;
}

.menu-link {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    margin-bottom: 4px;
    border-radius: 9px;
    color: #475569;
    font-size: 13px;
    font-weight: 400;
    transition: .2s;
}

.menu-link:hover {
    background: #f1f5f9;
    color: #0879e8;
}

.menu-link.active {
    background: #e5f1ff;
    color: #0879e8;
    font-weight: 700;
    position: relative;
}

.menu-link.active:before {
    content: "";
    position: absolute;
    left: 0;
    top: 8px;
    bottom: 8px;
    width: 3px;
    background: #0879e8;
    border-radius: 0 4px 4px 0;
}

.menu-icon {
    width: 18px;
    min-width: 18px;
    text-align: center;
    font-size: 14px;
}

.drawer-footer {
    border-top: 1px solid #e5e7eb;
    padding: 12px 15px 17px;
}

.logout-form {
    margin: 0;
}

.logout-link {
    width: 100%;
    min-height: 42px;
    padding: 10px 12px;
    display: flex;
    align-items: center;
    gap: 11px;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #ef4444;
    font-family: inherit;
    font-size: 13px;
    font-weight: 400;
    text-align: left;
    cursor: pointer;
}

.logout-link:hover {
    background: #fef2f2;
}

/* =========================================================
   TOPBAR
========================================================= */
.topbar {
    height: 72px;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 24px;
    position: sticky;
    top: 0;
    z-index: 900;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 13px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #111827;
}

.logo {
    width: 44px;
    height: 44px;
    object-fit: contain;
    border-radius: 9px;
}

.brand-text {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.brand-text strong {
    font-size: 17px;
}

.brand-text small {
    color: #64748b;
    font-size: 12px;
}

.top-user {
    display: flex;
    align-items: center;
    gap: 11px;
    border: 1px solid #e2e8f0;
    padding: 6px 10px;
    border-radius: 12px;
}

.user-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    text-align: right;
}

.user-info strong {
    font-size: 14px;
}

.user-info small {
    color: #64748b;
    font-size: 12px;
}

.avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: grid;
    place-items: center;
    font-weight: bold;
    flex-shrink: 0;
}

.hamburger {
    border: 0;
    background: #f1f5f9;
    border-radius: 9px;
    width: 40px;
    height: 40px;
    font-size: 22px;
    cursor: pointer;
    color: #334155;
}

/* =========================================================
   KONTEN PROFIL
========================================================= */
.main {
    max-width: 1000px;
    margin: auto;
    padding: 30px 24px 50px;
}

.page-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    gap: 15px;
}

h1 {
    font-size: 28px;
    color: #102a43;
    margin-bottom: 7px;
}

.subtitle {
    font-size: 14px;
    color: #64748b;
}

.page-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: #e8f3ff;
    display: grid;
    place-items: center;
    font-size: 25px;
}

.profile-layout {
    display: grid;
    grid-template-columns: 280px minmax(0,1fr);
    gap: 20px;
    align-items: start;
}

.panel {
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 13px;
    overflow: hidden;
    margin-bottom: 20px;
}

.panel-head {
    padding: 18px 20px;
    border-bottom: 1px solid #edf1f5;
}

.panel-head h2 {
    font-size: 17px;
}

.identity {
    padding: 28px 20px;
    text-align: center;
}

.big-avatar {
    width: 88px;
    height: 88px;
    border-radius: 50%;
    margin: 0 auto 15px;
    background: #e0efff;
    color: #1265a7;
    display: grid;
    place-items: center;
    font-size: 34px;
    font-weight: bold;
}

.identity h2 {
    font-size: 20px;
    margin-bottom: 7px;
    overflow-wrap: anywhere;
}

.identity p {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 12px;
    overflow-wrap: anywhere;
}

.role-pill {
    display: inline-block;
    padding: 6px 12px;
    background: #e8f3ff;
    color: #1677d2;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.form-body {
    padding: 22px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    color: #475569;
    margin-bottom: 8px;
}

.form-group input {
    width: 100%;
    padding: 12px 13px;
    border: 1px solid #dbe4ee;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
}

.form-group input:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px #1677d21a;
}

.form-group small {
    display: block;
    margin-top: 7px;
    color: #94a3b8;
    font-size: 12px;
}

.readonly {
    background: #f8fafc;
    color: #64748b;
}

.btn {
    display: inline-block;
    border: 0;
    border-radius: 9px;
    padding: 12px 18px;
    background: #1677d2;
    color: #fff;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.btn:hover {
    background: #1265b3;
}

.alert {
    padding: 13px 15px;
    border-radius: 9px;
    font-size: 13px;
    margin-bottom: 18px;
}

.alert.success {
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #a7f3d0;
}

.alert.error {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.info-list {
    padding: 5px 20px 18px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid #edf1f5;
    font-size: 13px;
}

.info-row:last-child {
    border-bottom: 0;
}

.info-row span {
    color: #64748b;
}

.info-row strong {
    text-align: right;
    overflow-wrap: anywhere;
}

/* =========================================================
   RESPONSIVE
========================================================= */
@media(max-width:700px) {
    .profile-layout {
        grid-template-columns: 1fr;
    }

    .main {
        padding: 22px 14px 35px;
    }

    .topbar {
        padding: 0 14px;
    }

    .brand-text,
    .user-info {
        display: none;
    }

    h1 {
        font-size: 23px;
    }

    .top-user {
        border: 0;
    }
}

@media(max-width:400px) {
    .drawer {
        max-width: 90%;
    }

    .form-body {
        padding: 17px;
    }
}
</style>
</head>

<body>

<!-- OVERLAY -->
<div
    class="menu-overlay"
    id="overlay"
    onclick="closeMenu()"
></div>

<!-- =====================================================
     DRAWER ADMIN
===================================================== -->
<aside class="drawer" id="drawer">

    <div class="drawer-header">

        <div class="drawer-brand">
            <div class="drawer-logo">
                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>

            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin / Pemilik</span>
            </div>
        </div>

        <button
            class="drawer-close"
            type="button"
            onclick="closeMenu()"
            aria-label="Tutup menu"
        >&times;</button>

    </div>

    <div class="drawer-user">

        <div class="drawer-avatar">
            <?= e($inisial) ?>
        </div>

        <div class="drawer-user-info">
            <strong><?= e($nama) ?></strong>
            <span><?= e(ucfirst($role)) ?></span>
        </div>

    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link">
            <span class="menu-icon">🏠</span>
            Dashboard
        </a>

        <a href="produk.php" class="menu-link">
            <span class="menu-icon">📦</span>
            Produk dan Kategori
        </a>

        <a href="voucher.php" class="menu-link">
            <span class="menu-icon">🎟️</span>
            Promo & Voucher
        </a>

        <a href="pengguna.php" class="menu-link">
            <span class="menu-icon">👥</span>
            Pengguna
        </a>

        <a href="crm_pelanggan.php" class="menu-link">
            <span class="menu-icon">💙</span>
            CRM
        </a>

        <a href="stok.php" class="menu-link">
            <span class="menu-icon">📦</span>
            Stok & Supplier
        </a>

        <a href="pengeluaran.php" class="menu-link">
            <span class="menu-icon">🧾</span>
            Pengeluaran
        </a>

        <a href="laporan.php" class="menu-link">
            <span class="menu-icon">📊</span>
            Laporan
        </a>

        <a href="retur.php" class="menu-link">
            <span class="menu-icon">↩️</span>
            Manajemen Retur
        </a>

        <a href="blog.php" class="menu-link">
            <span class="menu-icon">📰</span>
            Blog / Berita
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php" class="menu-link">
            <span class="menu-icon">🗓️</span>
            Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php" class="menu-link">
            <span class="menu-icon">💰</span>
            Penggajian Karyawan
        </a>

        <a href="pengajuan_cuti.php" class="menu-link">
            <span class="menu-icon">📝</span>
            Pengajuan Cuti & Izin
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php" class="menu-link active" aria-current="page">
            <span class="menu-icon">👤</span>
            Profil
        </a>

        <a href="pengaturan.php" class="menu-link">
            <span class="menu-icon">⚙️</span>
            Pengaturan Toko
        </a>

    </nav>

    <!-- LOGOUT POST + CSRF -->
    <div class="drawer-footer">

        <form
            method="post"
            action="../auth/logout.php"
            class="logout-form"
            onsubmit="return confirm('Yakin ingin keluar?')"
        >
            <?= csrf_field() ?>

            <button type="submit" class="logout-link">
                <span class="menu-icon">🚪</span>
                Keluar
            </button>

        </form>

    </div>

</aside>

<!-- =====================================================
     TOPBAR
===================================================== -->
<header class="topbar">

    <div class="topbar-left">

        <button
            class="hamburger"
            type="button"
            onclick="toggleMenu()"
            aria-label="Buka menu"
            aria-expanded="false"
            aria-controls="drawer"
            id="hamburger"
        >☰</button>

        <a href="dashboard.php" class="brand">

            <img
                class="logo"
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>

        </a>

    </div>

    <div class="top-user">

        <div class="user-info">
            <strong><?= e($nama) ?></strong>
            <small><?= e(ucfirst($role)) ?></small>
        </div>

        <div class="avatar">
            <?= e($inisial) ?>
        </div>

    </div>

</header>

<!-- =====================================================
     KONTEN UTAMA
===================================================== -->
<main class="main">

    <div class="page-head">

        <div>
            <h1>Profil Saya</h1>
            <p class="subtitle">
                Lihat dan perbarui informasi akun <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
            </p>
        </div>

        <div class="page-icon">👤</div>

    </div>

    <div class="profile-layout">

        <!-- INFORMASI AKUN -->
        <section class="panel">

            <div class="identity">

                <div class="big-avatar">
                    <?= e($inisial) ?>
                </div>

                <h2><?= e($nama) ?></h2>

                <p><?= e($user['username']) ?></p>

                <span class="role-pill">
                    <?= e(ucfirst($role)) ?>
                </span>

            </div>

            <div class="panel-head">
                <h2>Informasi Akun</h2>
            </div>

            <div class="info-list">

                <div class="info-row">
                    <span>ID Pengguna</span>
                    <strong><?= e($user['id_user']) ?></strong>
                </div>

                <div class="info-row">
                    <span>Nama</span>
                    <strong><?= e($nama) ?></strong>
                </div>

                <div class="info-row">
                    <span>Username</span>
                    <strong><?= e($user['username']) ?></strong>
                </div>

                <div class="info-row">
                    <span>Role</span>
                    <strong><?= e(ucfirst($role)) ?></strong>
                </div>

            </div>

        </section>

        <!-- FORM EDIT PROFIL -->
        <section class="panel">

            <div class="panel-head">
                <h2>Edit Profil</h2>
            </div>

            <div class="form-body">

                <?php if ($pesan !== ''): ?>
                    <div class="alert success" role="status">
                        <?= e($pesan) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert error" role="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="profil.php">

                    <?= csrf_field() ?>

                    <div class="form-group">

                        <label for="nama">Nama lengkap</label>

                        <input
                            type="text"
                            id="nama"
                            name="nama"
                            maxlength="100"
                            required
                            autocomplete="name"
                            value="<?= e($user['nama']) ?>"
                        >

                    </div>

                    <div class="form-group">

                        <label for="username">Username</label>

                        <input
                            type="text"
                            id="username"
                            name="username"
                            maxlength="100"
                            required
                            autocomplete="username"
                            value="<?= e($user['username']) ?>"
                        >

                        <small>
                            Username harus unik dan digunakan untuk login.
                        </small>

                    </div>

                    <div class="form-group">

                        <label for="role">Role akun</label>

                        <input
                            type="text"
                            id="role"
                            class="readonly"
                            readonly
                            value="<?= e(ucfirst($role)) ?>"
                        >

                        <small>
                            Role akun tidak dapat diubah dari halaman profil.
                        </small>

                    </div>

                    <button class="btn" type="submit">
                        Simpan Perubahan
                    </button>

                </form>

            </div>

        </section>

    </div>

</main>

<!-- =====================================================
     JAVASCRIPT DRAWER
===================================================== -->
<script>
const drawer = document.getElementById('drawer');
const overlay = document.getElementById('overlay');
const hamburger = document.getElementById('hamburger');

function openMenu() {
    drawer.classList.add('show');
    overlay.classList.add('show');

    document.body.classList.add('menu-open');

    hamburger.setAttribute('aria-expanded', 'true');
    hamburger.setAttribute('aria-label', 'Tutup menu');
}

function closeMenu() {
    drawer.classList.remove('show');
    overlay.classList.remove('show');

    document.body.classList.remove('menu-open');

    hamburger.setAttribute('aria-expanded', 'false');
    hamburger.setAttribute('aria-label', 'Buka menu');
}

function toggleMenu() {
    if (drawer.classList.contains('show')) {
        closeMenu();
    } else {
        openMenu();
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();
    }
});
</script>

</body>
</html>
