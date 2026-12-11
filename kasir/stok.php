<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

// =========================================================
// AUTENTIKASI KASIR
// =========================================================
if (
    empty($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    header('Location: ../auth/login.php');
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('[KASIR STOK] Koneksi database tidak tersedia.');
    http_response_code(500);
    exit('Terjadi kesalahan pada sistem. Silakan coba kembali.');
}

mysqli_set_charset($conn, 'utf8mb4');

// =========================================================
// IDENTITAS TOKO
// =========================================================
$pengaturanToko = ambilPengaturanToko($conn);
$namaToko = trim((string)($pengaturanToko['nama_toko'] ?? '')) ?: 'Toko Malaya';
$logoToko = trim((string)($pengaturanToko['logo'] ?? ''));
$faviconToko = trim((string)($pengaturanToko['favicon'] ?? ''));

$logoToko = $logoToko !== '' ? $logoToko : '../assets/SembakoKu (3).png';
$faviconToko = $faviconToko !== '' ? $faviconToko : '../assets/SembakoKu (3).png';

if ($logoToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $logoToko)) {
    $logoToko = '../' . ltrim($logoToko, '/');
}
if ($faviconToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $faviconToko)) {
    $faviconToko = '../' . ltrim($faviconToko, '/');
}

$nama = (string)($_SESSION['nama'] ?? 'Kasir');

// =========================================================
// HELPER
// =========================================================
function kasir_stok_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// =========================================================
// PENCARIAN BARANG (HANYA BACA DATA)
// =========================================================
$kataKunci = trim((string)($_GET['q'] ?? ''));
if (strlen($kataKunci) > 100) {
    $kataKunci = substr($kataKunci, 0, 100);
}

$daftarBarang = [];
$jumlahJenisBarang = 0;
$totalStok = 0;
$jumlahStokMenipis = 0;
$jumlahStokHabis = 0;
$errorStok = false;

try {
    // Ringkasan dihitung dari seluruh barang, bukan hanya hasil pencarian.
    $sqlRingkasan = "
        SELECT
            COUNT(*) AS jumlah_barang,
            COALESCE(SUM(stok), 0) AS total_stok,
            COALESCE(SUM(CASE
                WHEN stok > 0 AND stok <= stok_minimum THEN 1
                ELSE 0
            END), 0) AS stok_menipis,
            COALESCE(SUM(CASE
                WHEN stok <= 0 THEN 1
                ELSE 0
            END), 0) AS stok_habis
        FROM barang
    ";

    $hasilRingkasan = $conn->query($sqlRingkasan);
    if (!$hasilRingkasan) {
        throw new RuntimeException('Gagal mengambil ringkasan stok.');
    }

    $ringkasan = $hasilRingkasan->fetch_assoc() ?: [];
    $hasilRingkasan->free();

    $jumlahJenisBarang = (int)($ringkasan['jumlah_barang'] ?? 0);
    $totalStok = (float)($ringkasan['total_stok'] ?? 0);
    $jumlahStokMenipis = (int)($ringkasan['stok_menipis'] ?? 0);
    $jumlahStokHabis = (int)($ringkasan['stok_habis'] ?? 0);

    $sqlBarang = "
        SELECT
            b.id_barang,
            b.kode_barang,
            b.nama_barang,
            b.stok,
            b.stok_minimum,
            b.satuan,
            k.nama_kategori
        FROM barang b
        LEFT JOIN kategori k
            ON b.id_kategori = k.id_kategori
    ";

    if ($kataKunci !== '') {
        $sqlBarang .= "
            WHERE b.kode_barang LIKE ?
               OR b.nama_barang LIKE ?
               OR k.nama_kategori LIKE ?
        ";
    }

    $sqlBarang .= ' ORDER BY b.nama_barang ASC';

    $stmtBarang = $conn->prepare($sqlBarang);
    if (!$stmtBarang) {
        throw new RuntimeException('Gagal menyiapkan data stok.');
    }

    if ($kataKunci !== '') {
        $polaCari = '%' . $kataKunci . '%';
        $stmtBarang->bind_param('sss', $polaCari, $polaCari, $polaCari);
    }

    if (!$stmtBarang->execute()) {
        throw new RuntimeException('Gagal menjalankan pencarian stok.');
    }

    $hasilBarang = $stmtBarang->get_result();
    while ($baris = $hasilBarang->fetch_assoc()) {
        $daftarBarang[] = $baris;
    }

    $hasilBarang->free();
    $stmtBarang->close();

} catch (Throwable $e) {
    error_log('[KASIR STOK] ' . $e->getMessage());
    $errorStok = true;
    $daftarBarang = [];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Barang - <?= kasir_stok_e($namaToko); ?></title>
    <link rel="icon" href="<?= kasir_stok_e($faviconToko); ?>">

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f5f7fb;
            color: #1f2937;
        }

        body.sidebar-open { overflow: hidden; }

        a { text-decoration: none; }

        .topbar {
            height: 68px;
            position: sticky;
            top: 0;
            z-index: 900;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
        }

        .topbar-inner {
            height: 100%;
            padding: 0 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .topbar-left, .topbar-brand, .topbar-right, .topbar-user {
            display: flex;
            align-items: center;
        }

        .topbar-left { gap: 16px; min-width: 0; }
        .menu-button {
            width: 40px;
            height: 40px;
            border: 1px solid #e5eaf0;
            border-radius: 8px;
            background: #fff;
            color: #334155;
            font-size: 20px;
            cursor: pointer;
        }
        .topbar-brand { gap: 10px; color: inherit; min-width: 0; }
        .topbar-logo {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border-radius: 9px;
            background: #1677d2;
            flex-shrink: 0;
        }
        .topbar-logo img { width: 34px; height: 34px; object-fit: contain; }
        .brand-text { display: flex; flex-direction: column; line-height: 1.2; }
        .brand-text strong { font-size: 15px; color: #1f2937; }
        .brand-text span { margin-top: 3px; color: #7b8794; font-size: 11px; }
        .topbar-user { gap: 10px; }
        .avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f3ff;
            color: #1677d2;
            font-weight: bold;
        }
        .user-info { display: flex; flex-direction: column; gap: 3px; }
        .user-info strong { font-size: 13px; color: #1f2937; }
        .user-info span { font-size: 11px; color: #7b8794; }

        .content {
            width: min(100%, 1500px);
            margin: 0 auto;
            padding: 28px;
        }
        .page-header { margin-bottom: 22px; }
        .page-header h1 { margin: 0 0 7px; font-size: 25px; color: #1f2937; }
        .page-header p { margin: 0; color: #7b8794; font-size: 14px; line-height: 1.5; }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }
        .summary-card {
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
            padding: 19px;
            box-shadow: 0 2px 8px rgba(0,0,0,.035);
            min-width: 0;
        }
        .summary-label { color: #7b8794; font-size: 13px; margin-bottom: 10px; }
        .summary-value { color: #1f2937; font-size: 25px; font-weight: bold; }
        .summary-note { color: #9aa5b1; font-size: 11px; margin-top: 7px; }

        .table-card {
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,.035);
            overflow: hidden;
        }
        .table-toolbar {
            padding: 18px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid #edf0f3;
        }
        .table-toolbar h2 { margin: 0; font-size: 16px; color: #1f2937; }
        .search-form { display: flex; gap: 8px; width: min(100%, 420px); }
        .search-input {
            width: 100%;
            min-width: 0;
            height: 40px;
            padding: 0 12px;
            border: 1px solid #d5dde6;
            border-radius: 8px;
            outline: none;
            color: #1f2937;
            font-size: 13px;
        }
        .search-input:focus { border-color: #1677d2; box-shadow: 0 0 0 3px rgba(22,119,210,.09); }
        .btn-search {
            height: 40px;
            padding: 0 15px;
            border: 0;
            border-radius: 8px;
            background: #1677d2;
            color: #fff;
            font-weight: bold;
            cursor: pointer;
            white-space: nowrap;
        }
        .btn-reset {
            height: 40px;
            padding: 0 13px;
            display: inline-flex;
            align-items: center;
            border: 1px solid #d5dde6;
            border-radius: 8px;
            color: #526173;
            font-size: 13px;
            white-space: nowrap;
        }
        .table-wrapper { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 700px; }
        thead { background: #f8fafc; }
        th {
            padding: 14px 16px;
            text-align: left;
            color: #64748b;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .45px;
            white-space: nowrap;
        }
        td { padding: 15px 16px; border-top: 1px solid #edf0f3; color: #475569; font-size: 13px; }
        tbody tr:hover { background: #fbfdff; }
        .product-name { color: #1f2937; font-weight: 600; }
        .product-code { color: #8a96a5; font-size: 12px; margin-top: 4px; }
        .stock-number { color: #1f2937; font-weight: bold; white-space: nowrap; }
        .status {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            white-space: nowrap;
        }
        .status-aman { background: #e8f7ee; color: #21834a; }
        .status-menipis { background: #fff5df; color: #a66a00; }
        .status-habis { background: #fdebec; color: #c03945; }
        .empty-state { padding: 38px 20px; text-align: center; color: #8a96a5; }
        .empty-state strong { display: block; color: #526173; margin-bottom: 6px; }
        .info-note {
            margin-top: 15px;
            padding: 13px 15px;
            border: 1px solid #dceaf8;
            border-radius: 9px;
            background: #f4f9ff;
            color: #58718b;
            font-size: 12px;
            line-height: 1.5;
        }
        .error-note {
            margin-bottom: 18px;
            padding: 13px 15px;
            border: 1px solid #f3c7ca;
            border-radius: 9px;
            background: #fff1f2;
            color: #a52834;
            font-size: 13px;
        }

        @media (max-width: 900px) {
            .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 600px) {
            .topbar-inner { padding: 0 15px; }
            .content { padding: 20px 15px; }
            .topbar-user .user-info { display: none; }
            .brand-text strong { max-width: 145px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .summary-grid { gap: 10px; }
            .summary-card { padding: 15px; }
            .summary-value { font-size: 21px; }
            .table-toolbar { align-items: stretch; flex-direction: column; }
            .search-form { width: 100%; }
            .page-header h1 { font-size: 22px; }
        }
        @media (max-width: 370px) {
            .brand-text strong { max-width: 110px; }
            .search-form { flex-wrap: wrap; }
            .search-input { flex-basis: 100%; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<header class="topbar">
    <div class="topbar-inner">
        <div class="topbar-left">
            <button
                type="button"
                class="menu-button"
                onclick="toggleSidebar()"
                aria-label="Buka menu"
                aria-controls="kasirSidebar"
                aria-expanded="false"
            >☰</button>

            <a href="dashboard.php" class="topbar-brand">
                <div class="topbar-logo">
                    <img src="<?= kasir_stok_e($logoToko); ?>" alt="Logo <?= kasir_stok_e($namaToko); ?>">
                </div>
                <div class="brand-text">
                    <strong><?= kasir_stok_e($namaToko); ?></strong>
                    <span>Sistem Kasir</span>
                </div>
            </a>
        </div>

        <div class="topbar-right">
            <div class="topbar-user">
                <div class="avatar"><?= kasir_stok_e(strtoupper(substr($nama, 0, 1))); ?></div>
                <div class="user-info">
                    <strong><?= kasir_stok_e($nama); ?></strong>
                    <span>Kasir</span>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="content">
    <div class="page-header">
        <h1>Stok Barang</h1>
        <p>Pantau jumlah persediaan barang yang tersedia di <?= kasir_stok_e($namaToko); ?>.</p>
    </div>

    <?php if ($errorStok): ?>
        <div class="error-note">
            Data stok belum dapat dimuat. Silakan muat ulang halaman atau hubungi administrator.
        </div>
    <?php else: ?>
        <section class="summary-grid" aria-label="Ringkasan stok barang">
            <div class="summary-card">
                <div class="summary-label">Jenis Barang</div>
                <div class="summary-value"><?= number_format($jumlahJenisBarang, 0, ',', '.'); ?></div>
                <div class="summary-note">Jumlah produk terdaftar</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Stok</div>
                <div class="summary-value"><?= number_format($totalStok, 0, ',', '.'); ?></div>
                <div class="summary-note">Akumulasi seluruh jumlah barang</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Stok Menipis</div>
                <div class="summary-value"><?= number_format($jumlahStokMenipis, 0, ',', '.'); ?></div>
                <div class="summary-note">Sudah mencapai batas stok minimum</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Stok Habis</div>
                <div class="summary-value"><?= number_format($jumlahStokHabis, 0, ',', '.'); ?></div>
                <div class="summary-note">Barang dengan stok nol atau kurang</div>
            </div>
        </section>

        <section class="table-card">
            <div class="table-toolbar">
                <h2>Daftar Persediaan Barang</h2>
                <form method="GET" action="stok.php" class="search-form" role="search">
                    <input
                        type="search"
                        name="q"
                        class="search-input"
                        placeholder="Cari kode, nama, atau kategori barang..."
                        value="<?= kasir_stok_e($kataKunci); ?>"
                        maxlength="100"
                        aria-label="Cari barang"
                    >
                    <button type="submit" class="btn-search">Cari</button>
                    <?php if ($kataKunci !== ''): ?>
                        <a href="stok.php" class="btn-reset">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Barang</th>
                            <th>Kategori</th>
                            <th>Jumlah Stok</th>
                            <th>Stok Minimum</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($daftarBarang)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <strong><?= $kataKunci !== '' ? 'Barang tidak ditemukan' : 'Belum ada data barang'; ?></strong>
                                    <?= $kataKunci !== '' ? 'Coba gunakan kata kunci pencarian lain.' : 'Data persediaan barang belum tersedia.'; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($daftarBarang as $index => $barang): ?>
                            <?php
                                $stok = (float)($barang['stok'] ?? 0);
                                $stokMinimum = (float)($barang['stok_minimum'] ?? 0);

                                if ($stok <= 0) {
                                    $statusLabel = 'Habis';
                                    $statusClass = 'status-habis';
                                } elseif ($stok <= $stokMinimum) {
                                    $statusLabel = 'Menipis';
                                    $statusClass = 'status-menipis';
                                } else {
                                    $statusLabel = 'Aman';
                                    $statusClass = 'status-aman';
                                }
                            ?>
                            <tr>
                                <td><?= number_format($index + 1, 0, ',', '.'); ?></td>
                                <td>
                                    <div class="product-name"><?= kasir_stok_e($barang['nama_barang']); ?></div>
                                    <div class="product-code"><?= kasir_stok_e($barang['kode_barang']); ?></div>
                                </td>
                                <td><?= kasir_stok_e($barang['nama_kategori'] ?? '-') ?: '-'; ?></td>
                                <td class="stock-number">
                                    <?= number_format($stok, 0, ',', '.'); ?>
                                    <?= kasir_stok_e($barang['satuan'] ?? ''); ?>
                                </td>
                                <td>
                                    <?= number_format($stokMinimum, 0, ',', '.'); ?>
                                    <?= kasir_stok_e($barang['satuan'] ?? ''); ?>
                                </td>
                                <td><span class="status <?= $statusClass; ?>"><?= $statusLabel; ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="info-note">
            Halaman ini hanya untuk melihat persediaan. Perubahan jumlah stok tetap dilakukan melalui proses yang menjadi kewenangan administrator, bukan dari halaman kasir.
        </div>
    <?php endif; ?>
</main>


</body>
</html>
