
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
// DATA SIDEBAR
// =========================================================
$nama_sidebar = (string)($_SESSION['nama'] ?? 'Kasir');

$current_page = basename(
    (string)($_SERVER['PHP_SELF'] ?? '')
);

// =========================================================
// HELPER ESCAPE
// =========================================================
$nama_sidebar_aman = htmlspecialchars(
    $nama_sidebar,
    ENT_QUOTES,
    'UTF-8'
);

if (function_exists('mb_substr')) {
    $inisial_sidebar = mb_substr(
        $nama_sidebar,
        0,
        1,
        'UTF-8'
    );
} else {
    $inisial_sidebar = substr($nama_sidebar, 0, 1);
}

$inisial_sidebar = htmlspecialchars(
    strtoupper($inisial_sidebar),
    ENT_QUOTES,
    'UTF-8'
);
?>

<style>

/* ========================================
   SIDEBAR OVERLAY
   ======================================== */

.sidebar-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.42);
    z-index: 999;
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition:
        opacity 0.25s ease,
        visibility 0.25s ease;
}

.sidebar-overlay.show {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}


/* ========================================
   SIDEBAR
   ======================================== */

.kasir-sidebar {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 280px;
    background: #ffffff;
    border-right: 1px solid #e5eaf0;
    box-shadow: 8px 0 30px rgba(15, 23, 42, 0.10);
    z-index: 1000;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    transform: translateX(-105%);
    transition: transform 0.28s ease;
}

.kasir-sidebar.show {
    transform: translateX(0);
}


/* ========================================
   SIDEBAR BRAND
   ======================================== */

.sidebar-brand {
    min-height: 72px;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 0 20px;
    border-bottom: 1px solid #edf0f3;
}

.sidebar-logo {
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #1677d2;
    border-radius: 10px;
    flex-shrink: 0;
    overflow: hidden;
}

.sidebar-logo img {
    width: 34px;
    height: 34px;
    object-fit: contain;
}

.sidebar-brand-text {
    display: flex;
    flex-direction: column;
    line-height: 1.15;
}

.sidebar-brand-text strong {
    color: #1f2937;
    font-size: 16px;
    font-weight: bold;
}

.sidebar-brand-text span {
    margin-top: 4px;
    color: #7b8794;
    font-size: 11px;
}


/* ========================================
   SIDEBAR USER
   ======================================== */

.sidebar-user {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 16px;
    padding: 12px;
    background: #f5f8fc;
    border: 1px solid #e8edf3;
    border-radius: 10px;
}

.sidebar-user-avatar {
    width: 38px;
    height: 38px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #e5f1fc;
    color: #1677d2;
    font-size: 14px;
    font-weight: bold;
    flex-shrink: 0;
}

.sidebar-user-info {
    min-width: 0;
    display: flex;
    flex-direction: column;
}

.sidebar-user-info strong {
    color: #1f2937;
    font-size: 13px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sidebar-user-info span {
    margin-top: 3px;
    color: #7b8794;
    font-size: 11px;
}


/* ========================================
   MENU
   ======================================== */

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 0 12px;
}

.sidebar-menu-label {
    padding: 9px 10px 7px;
    color: #9aa5b1;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 0.7px;
}

.sidebar-menu-label-second {
    margin-top: 10px;
}


/* ========================================
   MENU LINK
   ======================================== */

.sidebar-link {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    border-radius: 8px;
    color: #526173;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
    transition:
        background 0.2s ease,
        color 0.2s ease;
}

.sidebar-link:hover {
    background: #f1f7fd;
    color: #1677d2;
}

.sidebar-link.active {
    background: #e8f3ff;
    color: #1677d2;
    font-weight: bold;
}


/* ========================================
   SIDEBAR BOTTOM
   ======================================== */

.sidebar-bottom {
    margin-top: auto;
    padding: 15px 12px;
    border-top: 1px solid #edf0f3;
}

.sidebar-logout {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    border-radius: 8px;
    color: #dc3545;
    text-decoration: none;
    font-size: 13px;
    font-weight: 500;
    transition:
        background 0.2s ease,
        color 0.2s ease;
}

.sidebar-logout:hover {
    background: #fff1f2;
    color: #bb2d3b;
}


/* ========================================
   RESPONSIVE
   ======================================== */

@media (max-width: 480px) {
    .kasir-sidebar {
        width: min(280px, 86vw);
    }
}

</style>


<!-- ========================================
     SIDEBAR OVERLAY
     ======================================== -->

<div
    class="sidebar-overlay"
    id="sidebarOverlay"
    aria-hidden="true"
    onclick="closeSidebar()"
></div>


<!-- ========================================
     SIDEBAR
     ======================================== -->

<aside
    class="kasir-sidebar"
    id="kasirSidebar"
    aria-label="Navigasi kasir"
    aria-hidden="true"
>

    <!-- BRAND -->

    <div class="sidebar-brand">

        <div class="sidebar-logo">

            <img
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

        </div>

        <div class="sidebar-brand-text">

            <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>

            <span>Panel Kasir</span>

        </div>

    </div>


    <!-- USER -->

    <div class="sidebar-user">

        <div class="sidebar-user-avatar">
            <?= $inisial_sidebar ?>
        </div>

        <div class="sidebar-user-info">

            <strong><?= $nama_sidebar_aman ?></strong>

            <span>Kasir</span>

        </div>

    </div>


    <!-- MENU -->

    <nav class="sidebar-menu" aria-label="Menu utama kasir">

        <div class="sidebar-menu-label">
            MENU UTAMA
        </div>

        <a
            href="dashboard.php"
            class="sidebar-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>"
            <?= $current_page === 'dashboard.php' ? 'aria-current="page"' : '' ?>
        >
            <span>🏠</span>
            <span>Dashboard</span>
        </a>

        <a
            href="penjualan.php"
            class="sidebar-link <?= $current_page === 'penjualan.php' ? 'active' : '' ?>"
            <?= $current_page === 'penjualan.php' ? 'aria-current="page"' : '' ?>
        >
            <span>🧾</span>
            <span>Penjualan</span>
        </a>

        <a
            href="riwayat_penjualan.php"
            class="sidebar-link <?= $current_page === 'riwayat_penjualan.php' ? 'active' : '' ?>"
            <?= $current_page === 'riwayat_penjualan.php' ? 'aria-current="page"' : '' ?>
        >
            <span>📋</span>
            <span>Riwayat Penjualan</span>
        </a>

        <a
            href="pesanan.php"
            class="sidebar-link <?= $current_page === 'pesanan.php' ? 'active' : '' ?>"
            <?= $current_page === 'pesanan.php' ? 'aria-current="page"' : '' ?>
        >
            <span>🛒</span>
            <span>Pesanan Online</span>
        </a>

        <a
            href="retur.php"
            class="sidebar-link <?= $current_page === 'retur.php' ? 'active' : '' ?>"
            <?= $current_page === 'retur.php' ? 'aria-current="page"' : '' ?>
        >
            <span>↩️</span>
            <span>Pengajuan Retur</span>
        </a>

        <a
            href="stok.php"
            class="sidebar-link <?= $current_page === 'stok.php' ? 'active' : '' ?>"
            <?= $current_page === 'stok.php' ? 'aria-current="page"' : '' ?>
        >
            <span>📦</span>
            <span>Stok</span>
        </a>

        <a
            href="laporan.php"
            class="sidebar-link <?= $current_page === 'laporan.php' ? 'active' : '' ?>"
            <?= $current_page === 'laporan.php' ? 'aria-current="page"' : '' ?>
        >
            <span>📊</span>
            <span>Laporan</span>
        </a>


        <div class="sidebar-menu-label sidebar-menu-label-second">
            AKUN
        </div>

        <a
            href="profil.php"
            class="sidebar-link <?= $current_page === 'profil.php' ? 'active' : '' ?>"
            <?= $current_page === 'profil.php' ? 'aria-current="page"' : '' ?>
        >
            <span>👤</span>
            <span>Profil</span>
        </a>

    </nav>


    <!-- LOGOUT -->

    <div class="sidebar-bottom">

        <form method="POST" action="../auth/logout.php" style="margin:0;">
            <?= csrf_field(); ?>
            <button
                type="submit"
                class="sidebar-logout"
                style="width:100%;border:0;background:transparent;font-family:inherit;text-align:left;cursor:pointer;"
                onclick="return confirm('Apakah kamu yakin ingin keluar?');"
            >
                <span>🚪</span>
                <span>Keluar</span>
            </button>
        </form>

    </div>

</aside>


<script>

/* ========================================
   BUKA SIDEBAR
   ======================================== */

function openSidebar() {

    const sidebar = document.getElementById('kasirSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar || !overlay) {
        return;
    }

    sidebar.classList.add('show');
    overlay.classList.add('show');

    sidebar.setAttribute('aria-hidden', 'false');
    overlay.setAttribute('aria-hidden', 'false');

    document.body.classList.add('sidebar-open');

}


/* ========================================
   TUTUP SIDEBAR
   ======================================== */

function closeSidebar() {

    const sidebar = document.getElementById('kasirSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!sidebar || !overlay) {
        return;
    }

    sidebar.classList.remove('show');
    overlay.classList.remove('show');

    sidebar.setAttribute('aria-hidden', 'true');
    overlay.setAttribute('aria-hidden', 'true');

    document.body.classList.remove('sidebar-open');

}


/* ========================================
   TOGGLE SIDEBAR
   ======================================== */

function toggleSidebar() {

    const sidebar = document.getElementById('kasirSidebar');

    if (!sidebar) {
        return;
    }

    if (sidebar.classList.contains('show')) {
        closeSidebar();
    } else {
        openSidebar();
    }

}


/* ========================================
   TUTUP SIDEBAR SETELAH NAVIGASI
   ======================================== */

document.querySelectorAll(
    '#kasirSidebar .sidebar-link, #kasirSidebar .sidebar-logout'
).forEach(function(link) {

    link.addEventListener('click', function() {

        closeSidebar();

    });

});


/* ========================================
   ESC UNTUK MENUTUP
   ======================================== */

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {
        closeSidebar();
    }

});

</script>
