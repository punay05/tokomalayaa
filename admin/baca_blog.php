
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


date_default_timezone_set('Asia/Jakarta');

// =========================================================
// AUTH ADMIN
// =========================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// =========================================================
// DATA ADMIN
// =========================================================
$namaUser = $_SESSION['nama'] ?? 'Admin';
$inisial = strtoupper(substr($namaUser, 0, 1));

// =========================================================
// HELPER
// =========================================================
function adminBacaEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function adminBacaImageUrl(?string $path): ?string
{
    if (!$path) {
        return null;
    }

    $path = str_replace('\\', '/', trim($path));

    if (strpos($path, 'uploads/blog/') !== 0) {
        return null;
    }

    $filename = substr($path, strlen('uploads/blog/'));

    if (
        $filename === '' ||
        strpos($filename, '/') !== false ||
        !preg_match(
            '/^blog_[0-9]{14}_[a-f0-9]{24}\.(jpg|png|webp)$/i',
            $filename
        )
    ) {
        return null;
    }

    return '../uploads/blog/' . rawurlencode($filename);
}

// =========================================================
// AMBIL ID ARTIKEL
// =========================================================
$idBlog = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

$artikel = null;
$error = '';

if (!$idBlog || $idBlog < 1) {
    $error = 'ID artikel tidak valid.';
} else {
    try {
        // Admin dapat melihat draft maupun published.
        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                id_blog,
                id_admin,
                judul,
                slug,
                kategori,
                ringkasan,
                isi,
                gambar,
                status,
                published_at,
                created_at,
                updated_at
             FROM blog
             WHERE id_blog = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan query artikel.');
        }

        mysqli_stmt_bind_param($stmt, 'i', $idBlog);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        if ($result) {
            $artikel = mysqli_fetch_assoc($result);
        }

        mysqli_stmt_close($stmt);

        if (!$artikel) {
            $error = 'Artikel tidak ditemukan.';
        }
    } catch (Throwable $e) {
        error_log('[ADMIN BACA BLOG] ' . $e->getMessage());
        $error = 'Terjadi kesalahan saat mengambil artikel.';
    }
}

// =========================================================
// FORMAT DATA
// =========================================================
$gambarUrl = $artikel
    ? adminBacaImageUrl($artikel['gambar'] ?? null)
    : null;

$statusArtikel = $artikel['status'] ?? 'draft';

$tanggalArtikel = '-';

if ($artikel) {
    $tanggalSumber = $artikel['published_at']
        ?: $artikel['created_at']
        ?: null;

    if ($tanggalSumber) {
        $timestamp = strtotime($tanggalSumber);

        if ($timestamp !== false) {
            $tanggalArtikel = date('d F Y, H:i', $timestamp);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= $artikel
            ? adminBacaEscape($artikel['judul']) . ' - Pratinjau Admin'
            : 'Pratinjau Artikel - Toko Malaya' ?>
    </title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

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
            --blue: #2878d0;
            --text: #1e293b;
            --muted: #718096;
            --border: #e8edf3;
            --bg: #f5f7fb;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 13px;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button {
            font: inherit;
        }

        /* TOPBAR */
        .topbar {
            height: 68px;
            background: #fff;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 36px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .topbar-left,
        .topbar-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .hamburger {
            width: 38px;
            height: 38px;
            border: 0;
            border-radius: 10px;
            background: #f1f5f9;
            color: #334155;
            cursor: pointer;
            font-size: 17px;
        }

        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 16px;
            color: #193b62;
        }

        .topbar-brand img {
            width: 36px;
            height: 36px;
            object-fit: contain;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .topbar-avatar,
        .drawer-avatar {
            width: 35px;
            height: 35px;
            background: #eaf3ff;
            color: var(--blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .topbar-user strong {
            font-size: 12px;
            display: block;
        }

        .topbar-user span {
            color: var(--muted);
            font-size: 10px;
        }

        /* DRAWER */
        .menu-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .45);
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
            box-shadow: 8px 0 30px rgba(15, 23, 42, .12);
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
        }

        .drawer-user-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .drawer-user-info strong {
            font-size: 13px;
            color: #172b45;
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
        }

        .menu-link:hover,
        .menu-link.active {
            background: #e5f1ff;
            color: #0879e8;
            font-weight: 700;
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

        .logout-link {
            min-height: 42px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 11px;
            border-radius: 9px;
            color: #ef4444;
            font-size: 13px;
        }

        .menu-open {
            overflow: hidden;
        }

        /* CONTENT */
        .container {
            max-width: 1050px;
            margin: auto;
            padding: 28px 22px 55px;
        }

        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .toolbar-title {
            font-size: 13px;
            color: #64748b;
            font-weight: 600;
        }

        .toolbar-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            cursor: pointer;
            font-size: 11px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }

        .btn-primary {
            background: var(--blue);
            color: #fff;
        }

        .btn-light {
            background: #fff;
            color: #475569;
            border: 1px solid var(--border);
        }

        .preview-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 11px;
            border-radius: 20px;
            background: #eaf3ff;
            color: #1768b7;
            font-size: 10px;
            font-weight: 700;
            margin-bottom: 14px;
        }

        .article-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 15px;
            overflow: hidden;
        }

        .article-content {
            max-width: 790px;
            margin: auto;
            padding: 35px 30px 45px;
        }

        .category {
            display: inline-block;
            color: #1677d2;
            background: #eaf3ff;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            margin-bottom: 14px;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            margin-left: 5px;
        }

        .status.published {
            color: #16834f;
            background: #e8f8ef;
        }

        .status.draft {
            color: #b7791f;
            background: #fff5e8;
        }

        h1 {
            font-size: clamp(24px, 4vw, 34px);
            line-height: 1.3;
            letter-spacing: -.7px;
            color: #1d3553;
            margin: 0 0 14px;
            overflow-wrap: anywhere;
        }

        .article-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            color: #94a3b8;
            font-size: 11px;
            margin-bottom: 22px;
        }

        .cover {
            width: 100%;
            max-height: 420px;
            object-fit: cover;
            border-radius: 12px;
            margin-bottom: 23px;
            background: #f1f5f9;
        }

        .summary {
            font-size: 14px;
            line-height: 1.8;
            color: #52647a;
            padding: 16px 18px;
            background: #f8fafc;
            border-left: 3px solid #2878d0;
            border-radius: 5px;
            margin-bottom: 25px;
            overflow-wrap: anywhere;
        }

        .article-body {
            color: #475569;
            font-size: 14px;
            line-height: 1.95;
            overflow-wrap: anywhere;
            white-space: normal;
        }

        .article-body p {
            margin: 0 0 17px;
        }

        .empty-state {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            text-align: center;
            padding: 65px 20px;
        }

        .empty-state i {
            font-size: 38px;
            color: #94a3b8;
            margin-bottom: 15px;
        }

        .empty-state h2 {
            font-size: 19px;
            color: #334155;
            margin: 0 0 8px;
        }

        .empty-state p {
            color: #94a3b8;
            margin: 0 0 20px;
        }

        @media (max-width: 650px) {
            .topbar {
                padding: 0 15px;
            }

            .topbar-user > div:last-child {
                display: none;
            }

            .container {
                padding: 20px 14px 35px;
            }

            .article-content {
                padding: 25px 18px 32px;
            }

            .toolbar {
                align-items: flex-start;
            }

            .cover {
                max-height: 260px;
            }
        }
    </style>
</head>

<body>

    <div
        class="menu-overlay"
        id="menuOverlay"
        onclick="closeMenu()"
    ></div>

    <!-- DRAWER ADMIN -->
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

            <button
                class="drawer-close"
                type="button"
                onclick="closeMenu()"
                aria-label="Tutup menu"
            >&times;</button>
        </div>

        <div class="drawer-user">
            <div class="drawer-avatar">
                <?= adminBacaEscape($inisial) ?>
            </div>

            <div class="drawer-user-info">
                <strong><?= adminBacaEscape($namaUser) ?></strong>
                <span>Administrator</span>
            </div>
        </div>

        <nav class="drawer-menu">

            <div class="menu-label">MENU UTAMA</div>

            <a href="dashboard.php" class="menu-link">
                <span class="menu-icon">🏠</span> Dashboard
            </a>

            <a href="produk.php" class="menu-link">
                <span class="menu-icon">📦</span> Produk dan Kategori
            </a>

            <a href="voucher.php" class="menu-link">
                <span class="menu-icon">🎟️</span> Promo & Voucher
            </a>

            <a href="pengguna.php" class="menu-link">
                <span class="menu-icon">👥</span> Pengguna
            </a>

            <a href="crm_pelanggan.php" class="menu-link">
                <span class="menu-icon">💙</span> CRM
            </a>

            <a href="stok.php" class="menu-link">
                <span class="menu-icon">📦</span> Stok & Supplier
            </a>

            <a href="pengeluaran.php" class="menu-link">
                <span class="menu-icon">🧾</span> Pengeluaran
            </a>

            <a href="laporan.php" class="menu-link">
                <span class="menu-icon">📊</span> Laporan
            </a>

            <a href="blog.php" class="menu-link active" aria-current="page">
                <span class="menu-icon">📰</span> Blog / Berita
            </a>

            <div class="menu-label">KEPEGAWAIAN</div>

            <a href="jadwal_karyawan.php" class="menu-link">
                <span class="menu-icon">🗓️</span> Jadwal Shift Karyawan
            </a>

            <a href="penggajian.php" class="menu-link">
                <span class="menu-icon">💰</span> Penggajian Karyawan
            </a>

            <a href="pengajuan_cuti.php" class="menu-link">
                <span class="menu-icon">📝</span> Pengajuan Cuti & Izin
            </a>

            <div class="menu-label">AKUN</div>

            <a href="profil.php" class="menu-link">
                <span class="menu-icon">👤</span> Profil
            </a>

        </nav>

        <div class="drawer-footer">
            <a
                href="../auth/logout.php"
                class="logout-link"
                onclick="return confirm('Apakah kamu yakin ingin keluar?')"
            >
                <span class="menu-icon">🚪</span> Keluar
            </a>
        </div>

    </aside>

    <!-- TOPBAR -->
    <header class="topbar">

        <div class="topbar-left">

            <button
                class="hamburger"
                id="hamburger"
                type="button"
                onclick="toggleMenu()"
                aria-label="Buka menu"
                aria-expanded="false"
                aria-controls="drawer"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <a href="dashboard.php" class="topbar-brand">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="">
                <span><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></span>
            </a>

        </div>

        <div class="topbar-right">
            <div class="topbar-user">
                <div class="topbar-avatar">
                    <?= adminBacaEscape($inisial) ?>
                </div>

                <div>
                    <strong><?= adminBacaEscape($namaUser) ?></strong>
                    <span>Administrator</span>
                </div>
            </div>
        </div>

    </header>

    <main class="container">

        <div class="toolbar">

            <div class="toolbar-title">
                Panel Admin / Blog / Pratinjau Artikel
            </div>

            <div class="toolbar-actions">

                <a href="blog.php" class="btn btn-light">
                    <i class="fa-solid fa-arrow-left"></i>
                    Kembali ke Blog
                </a>

                <?php if ($artikel): ?>
                    <a
                        href="blog.php?edit=<?= (int)$artikel['id_blog'] ?>"
                        class="btn btn-primary"
                    >
                        <i class="fa-solid fa-pen"></i>
                        Edit Artikel
                    </a>
                <?php endif; ?>

            </div>

        </div>

        <?php if ($artikel): ?>

            <div class="preview-label">
                <i class="fa-solid fa-eye"></i>
                PRATINJAU KHUSUS ADMIN
            </div>

            <article class="article-card">

                <div class="article-content">

                    <div>
                        <span class="category">
                            <?= adminBacaEscape($artikel['kategori']) ?>
                        </span>

                        <span class="status <?= $statusArtikel === 'published' ? 'published' : 'draft' ?>">
                            <?= $statusArtikel === 'published'
                                ? 'Dipublikasikan'
                                : 'Draft' ?>
                        </span>
                    </div>

                    <h1>
                        <?= adminBacaEscape($artikel['judul']) ?>
                    </h1>

                    <div class="article-meta">
                        <span>
                            <i class="fa-regular fa-calendar"></i>
                            <?= adminBacaEscape($tanggalArtikel) ?>
                        </span>

                        <span>
                            <i class="fa-regular fa-user"></i>
                            <?= adminBacaEscape($namaUser) ?>
                        </span>
                    </div>

                    <?php if ($gambarUrl): ?>
                        <img
                            class="cover"
                            src="<?= adminBacaEscape($gambarUrl) ?>"
                            alt="<?= adminBacaEscape($artikel['judul']) ?>"
                        >
                    <?php endif; ?>

                    <?php if (!empty($artikel['ringkasan'])): ?>
                        <div class="summary">
                            <?= nl2br(adminBacaEscape($artikel['ringkasan'])) ?>
                        </div>
                    <?php endif; ?>

                    <div class="article-body">
                        <?php
                        $paragraf = preg_split(
                            "/\r\n|\r|\n/",
                            (string)$artikel['isi']
                        );

                        foreach ($paragraf as $baris):
                            if (trim($baris) === '') {
                                continue;
                            }
                        ?>
                            <p><?= adminBacaEscape($baris) ?></p>
                        <?php endforeach; ?>
                    </div>

                </div>

            </article>

        <?php else: ?>

            <section class="empty-state">
                <i class="fa-regular fa-file-circle-question"></i>

                <h2>Artikel tidak ditemukan</h2>

                <p><?= adminBacaEscape($error) ?></p>

                <a href="blog.php" class="btn btn-primary">
                    <i class="fa-solid fa-arrow-left"></i>
                    Kembali ke Blog Admin
                </a>
            </section>

        <?php endif; ?>

    </main>

    <script>
        const drawer = document.getElementById('drawer');
        const overlay = document.getElementById('menuOverlay');
        const hamburger = document.getElementById('hamburger');

        function openMenu() {
            drawer.classList.add('show');
            overlay.classList.add('show');
            document.body.classList.add('menu-open');
            hamburger.setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            drawer.classList.remove('show');
            overlay.classList.remove('show');
            document.body.classList.remove('menu-open');
            hamburger.setAttribute('aria-expanded', 'false');
        }

        function toggleMenu() {
            drawer.classList.contains('show')
                ? closeMenu()
                : openMenu();
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeMenu();
            }
        });
    </script>

</body>
</html>
