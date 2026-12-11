
<?php
// =========================================================
// KEAMANAN, DATABASE, DAN AUTENTIKASI
// =========================================================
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

try {
    mysqli_query($conn, "SET time_zone = '+07:00'");
} catch (Throwable $e) {
    error_log('Dashboard timezone error: ' . $e->getMessage());
}

if (empty($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$namaUser = $_SESSION['nama'] ?? 'Admin';

// =========================================================
// HELPER
// =========================================================
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

function queryRows($conn, string $sql): array
{
    try {
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            error_log('Dashboard queryRows error: ' . mysqli_error($conn));
            return [];
        }

        return mysqli_fetch_all($result, MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log('Dashboard queryRows exception: ' . $e->getMessage());
        return [];
    }
}

function queryValue($conn, string $sql, $default = 0)
{
    try {
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            error_log('Dashboard queryValue error: ' . mysqli_error($conn));
            return $default;
        }

        $row = mysqli_fetch_row($result);
        return $row[0] ?? $default;
    } catch (Throwable $e) {
        error_log('Dashboard queryValue exception: ' . $e->getMessage());
        return $default;
    }
}

function tableExists($conn, string $table): bool
{
    $table = mysqli_real_escape_string($conn, $table);

    try {
        $result = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
        return $result && mysqli_num_rows($result) > 0;
    } catch (Throwable $e) {
        error_log('Dashboard tableExists error: ' . $e->getMessage());
        return false;
    }
}

function columnExists($conn, string $table, string $column): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return false;
    }

    $column = mysqli_real_escape_string($conn, $column);

    try {
        $result = mysqli_query(
            $conn,
            "SHOW COLUMNS FROM `$table` LIKE '$column'"
        );

        return $result && mysqli_num_rows($result) > 0;
    } catch (Throwable $e) {
        error_log('Dashboard columnExists error: ' . $e->getMessage());
        return false;
    }
}

function hasColumns($conn, string $table, array $columns): bool
{
    if (!tableExists($conn, $table)) {
        return false;
    }

    foreach ($columns as $column) {
        if (!columnExists($conn, $table, $column)) {
            return false;
        }
    }

    return true;
}

// =========================================================
// WAKTU
// =========================================================
$hariIni = date('Y-m-d');
$awalHari = $hariIni . ' 00:00:00';
$besok = date('Y-m-d', strtotime('+1 day')) . ' 00:00:00';

// =========================================================
// DETEKSI TABEL DAN KOLOM
// =========================================================
$adaPenjualan = hasColumns($conn, 'penjualan', [
    'id_penjualan',
    'waktu_penjualan',
    'total_penjualan'
]);

$adaDetailPenjualan = hasColumns($conn, 'detail_penjualan', [
    'id_penjualan',
    'id_barang',
    'jumlah',
    'subtotal'
]);

$adaPesanan = hasColumns($conn, 'pesanan', [
    'id_pesanan',
    'id_user',
    'status',
    'total_harga',
    'tanggal_pesanan'
]);

$adaDetailPesanan = hasColumns($conn, 'detail_pesanan', [
    'id_pesanan',
    'id_barang',
    'jumlah',
    'subtotal'
]);

$adaBarang = tableExists($conn, 'barang');
$adaKategori = tableExists($conn, 'kategori');
$adaUsers = tableExists($conn, 'users');

// =========================================================
// PENJUALAN HARI INI
// =========================================================
$totalOfflineHariIni = 0;
$transaksiOfflineHariIni = 0;

if ($adaPenjualan) {
    $totalOfflineHariIni = (float)queryValue(
        $conn,
        "SELECT COALESCE(SUM(total_penjualan), 0)
         FROM penjualan
         WHERE waktu_penjualan >= '$awalHari'
         AND waktu_penjualan < '$besok'"
    );

    $transaksiOfflineHariIni = (int)queryValue(
        $conn,
        "SELECT COUNT(*)
         FROM penjualan
         WHERE waktu_penjualan >= '$awalHari'
         AND waktu_penjualan < '$besok'"
    );
}

$totalOnlineHariIni = 0;
$transaksiOnlineHariIni = 0;

if ($adaPesanan) {
    $totalOnlineHariIni = (float)queryValue(
        $conn,
        "SELECT COALESCE(SUM(total_harga), 0)
         FROM pesanan
         WHERE status = 'selesai'
         AND tanggal_pesanan >= '$awalHari'
         AND tanggal_pesanan < '$besok'"
    );

    $transaksiOnlineHariIni = (int)queryValue(
        $conn,
        "SELECT COUNT(*)
         FROM pesanan
         WHERE status = 'selesai'
         AND tanggal_pesanan >= '$awalHari'
         AND tanggal_pesanan < '$besok'"
    );
}

$totalPenjualanHariIni = $totalOfflineHariIni + $totalOnlineHariIni;
$totalTransaksiHariIni = $transaksiOfflineHariIni + $transaksiOnlineHariIni;

// =========================================================
// STATISTIK UMUM
// =========================================================
$totalProduk = $adaBarang
    ? (int)queryValue($conn, "SELECT COUNT(*) FROM barang")
    : 0;

$totalKategori = $adaKategori
    ? (int)queryValue($conn, "SELECT COUNT(*) FROM kategori")
    : 0;

$totalPengguna = $adaUsers
    ? (int)queryValue($conn, "SELECT COUNT(*) FROM users")
    : 0;

$totalStokMenipis = 0;

if (hasColumns($conn, 'barang', ['stok', 'stok_minimum'])) {
    $totalStokMenipis = (int)queryValue(
        $conn,
        "SELECT COUNT(*) FROM barang WHERE stok <= stok_minimum"
    );
}

$totalPesananMenunggu = 0;

if ($adaPesanan) {
    $totalPesananMenunggu = (int)queryValue(
        $conn,
        "SELECT COUNT(*) FROM pesanan
         WHERE status IN ('menunggu', 'pending', 'diproses')"
    );
}

// =========================================================
// OMZET BULAN INI
// =========================================================
$totalOmzetBulanIni = 0;

if ($adaPenjualan) {
    $totalOmzetBulanIni += (float)queryValue(
        $conn,
        "SELECT COALESCE(SUM(total_penjualan), 0)
         FROM penjualan
         WHERE MONTH(waktu_penjualan) = MONTH(CURDATE())
         AND YEAR(waktu_penjualan) = YEAR(CURDATE())"
    );
}

if ($adaPesanan) {
    $totalOmzetBulanIni += (float)queryValue(
        $conn,
        "SELECT COALESCE(SUM(total_harga), 0)
         FROM pesanan
         WHERE status = 'selesai'
         AND MONTH(tanggal_pesanan) = MONTH(CURDATE())
         AND YEAR(tanggal_pesanan) = YEAR(CURDATE())"
    );
}

// =========================================================
// FILTER PERIODE GRAFIK
// =========================================================
$periode = $_GET['periode'] ?? '7';

if (!in_array($periode, ['7', '30', '12'], true)) {
    $periode = '7';
}

if ($periode === '7') {
    $tanggalMulai = date('Y-m-d', strtotime('-6 days'));
    $formatTanggal = '%Y-%m-%d';
    $jumlahTitik = 7;
} elseif ($periode === '30') {
    $tanggalMulai = date('Y-m-d', strtotime('-29 days'));
    $formatTanggal = '%Y-%m-%d';
    $jumlahTitik = 30;
} else {
    $tanggalMulai = date('Y-m-01', strtotime('-11 months'));
    $formatTanggal = '%Y-%m';
    $jumlahTitik = 12;
}

$chartLabels = [];
$chartOffline = [];
$chartOnline = [];
$chartTotal = [];

$dataOffline = [];
$dataOnline = [];

// Data penjualan langsung
if ($adaPenjualan) {
    $sqlOffline = "
        SELECT DATE_FORMAT(waktu_penjualan, '$formatTanggal') AS periode,
               COALESCE(SUM(total_penjualan), 0) AS total
        FROM penjualan
        WHERE waktu_penjualan >= '$tanggalMulai 00:00:00'
        GROUP BY DATE_FORMAT(waktu_penjualan, '$formatTanggal')
    ";

    foreach (queryRows($conn, $sqlOffline) as $row) {
        $dataOffline[$row['periode']] = (float)$row['total'];
    }
}

// Data pesanan online
if ($adaPesanan) {
    $sqlOnline = "
        SELECT DATE_FORMAT(tanggal_pesanan, '$formatTanggal') AS periode,
               COALESCE(SUM(total_harga), 0) AS total
        FROM pesanan
        WHERE status = 'selesai'
        AND tanggal_pesanan >= '$tanggalMulai 00:00:00'
        GROUP BY DATE_FORMAT(tanggal_pesanan, '$formatTanggal')
    ";

    foreach (queryRows($conn, $sqlOnline) as $row) {
        $dataOnline[$row['periode']] = (float)$row['total'];
    }
}

// Isi tanggal yang tidak memiliki penjualan dengan angka nol
for ($i = 0; $i < $jumlahTitik; $i++) {
    if ($periode === '12') {
        $key = date('Y-m', strtotime("$tanggalMulai +$i months"));
        $label = date('M Y', strtotime($key . '-01'));
    } else {
        $key = date('Y-m-d', strtotime("$tanggalMulai +$i days"));
        $label = date('d M', strtotime($key));
    }

    $offline = $dataOffline[$key] ?? 0;
    $online = $dataOnline[$key] ?? 0;

    $chartLabels[] = $label;
    $chartOffline[] = $offline;
    $chartOnline[] = $online;
    $chartTotal[] = $offline + $online;
}

$totalGrafik = array_sum($chartTotal);

// =========================================================
// PRODUK TERLARIS
// =========================================================
$sqlSumberProduk = [];

if (
    $adaDetailPenjualan &&
    $adaPenjualan &&
    hasColumns($conn, 'penjualan', ['id_penjualan'])
) {
    $sqlSumberProduk[] = "
        SELECT dp.id_barang,
               SUM(dp.jumlah) AS jumlah,
               SUM(dp.subtotal) AS omzet
        FROM detail_penjualan dp
        INNER JOIN penjualan p
            ON p.id_penjualan = dp.id_penjualan
        GROUP BY dp.id_barang
    ";
}

if ($adaDetailPesanan && $adaPesanan) {
    $sqlSumberProduk[] = "
        SELECT dp.id_barang,
               SUM(dp.jumlah) AS jumlah,
               SUM(dp.subtotal) AS omzet
        FROM detail_pesanan dp
        INNER JOIN pesanan p
            ON p.id_pesanan = dp.id_pesanan
        WHERE p.status = 'selesai'
        GROUP BY dp.id_barang
    ";
}

$produkTerlaris = [];

if (
    count($sqlSumberProduk) > 0 &&
    hasColumns($conn, 'barang', ['id_barang', 'nama_barang'])
) {
    $sqlGabungan = implode(" UNION ALL ", $sqlSumberProduk);

    $produkTerlaris = queryRows(
        $conn,
        "SELECT b.id_barang,
                b.nama_barang,
                SUM(g.jumlah) AS jumlah_terjual,
                SUM(g.omzet) AS omzet
         FROM ($sqlGabungan) g
         INNER JOIN barang b ON b.id_barang = g.id_barang
         GROUP BY b.id_barang, b.nama_barang
         ORDER BY jumlah_terjual DESC
         LIMIT 5"
    );
}

$jumlahTerlarisMaks = 1;

foreach ($produkTerlaris as $produk) {
    $jumlahTerlarisMaks = max(
        $jumlahTerlarisMaks,
        (int)$produk['jumlah_terjual']
    );
}

// =========================================================
// MONITOR STOK
// =========================================================
$stokMenipis = [];

if (
    hasColumns($conn, 'barang', [
        'id_barang',
        'nama_barang',
        'stok',
        'stok_minimum',
        'satuan'
    ])
) {
    $stokMenipis = queryRows(
        $conn,
        "SELECT id_barang, nama_barang, stok, stok_minimum, satuan
         FROM barang
         WHERE stok <= stok_minimum
         ORDER BY stok ASC
         LIMIT 6"
    );
}

// =========================================================
// AKTIVITAS TERBARU
// =========================================================
$aktivitas = [];

if (
    $adaPenjualan &&
    hasColumns($conn, 'penjualan', [
        'id_penjualan',
        'id_user',
        'kode_penjualan',
        'total_penjualan',
        'waktu_penjualan'
    ]) &&
    hasColumns($conn, 'users', ['id_user', 'nama'])
) {
    $aktivitas = array_merge(
        $aktivitas,
        queryRows(
            $conn,
            "SELECT p.id_penjualan AS id_transaksi,
                    p.kode_penjualan AS kode,
                    p.total_penjualan AS total,
                    p.waktu_penjualan AS waktu,
                    COALESCE(u.nama, 'Kasir') AS pengguna,
                    'Penjualan Langsung' AS jenis
             FROM penjualan p
             LEFT JOIN users u ON u.id_user = p.id_user
             ORDER BY p.waktu_penjualan DESC
             LIMIT 5"
        )
    );
}

if (
    $adaPesanan &&
    hasColumns($conn, 'users', ['id_user', 'nama'])
) {
    $aktivitas = array_merge(
        $aktivitas,
        queryRows(
            $conn,
            "SELECT p.id_pesanan AS id_transaksi,
                    CONCAT('ORD-', p.id_pesanan) AS kode,
                    p.total_harga AS total,
                    p.tanggal_pesanan AS waktu,
                    COALESCE(u.nama, 'Pelanggan') AS pengguna,
                    'Pesanan Online' AS jenis
             FROM pesanan p
             LEFT JOIN users u ON u.id_user = p.id_user
             ORDER BY p.tanggal_pesanan DESC
             LIMIT 5"
        )
    );
}

usort($aktivitas, function ($a, $b) {
    return strtotime($b['waktu']) <=> strtotime($a['waktu']);
});

$aktivitas = array_slice($aktivitas, 0, 5);

$inisial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($namaUser, 0, 1, 'UTF-8'), 'UTF-8')
    : strtoupper(substr($namaUser, 0, 1));

// JSON aman untuk disisipkan ke JavaScript
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Admin - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --blue:#2878d0;
    --blue-dark:#175da8;
    --blue-light:#eaf3ff;
    --text:#1e293b;
    --muted:#718096;
    --border:#e8edf3;
    --bg:#f5f7fb;
    --green:#15945b;
    --purple:#8862d7;
    --orange:#d88a21;
}

*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',sans-serif;background:var(--bg);color:var(--text);font-size:13px}
a{text-decoration:none;color:inherit}
button{font-family:inherit}

/* TOPBAR */
.topbar{
    height:68px;background:#fff;border-bottom:1px solid var(--border);
    display:flex;align-items:center;justify-content:space-between;
    padding:0 36px;position:sticky;top:0;z-index:100
}
.topbar-left,.topbar-right{display:flex;align-items:center;gap:15px}
.hamburger{
    width:38px;height:38px;border:0;border-radius:10px;
    background:#f1f5f9;color:#334155;cursor:pointer;font-size:17px
}
.topbar-brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:16px;color:#193b62}
.topbar-brand img{width:36px;height:36px;object-fit:contain}
.topbar-user{display:flex;align-items:center;gap:10px}
.topbar-avatar{
    width:35px;height:35px;background:var(--blue-light);color:var(--blue);
    border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800
}
.topbar-user strong{font-size:12px;display:block}
.topbar-user span{color:var(--muted);font-size:10px}

/* LAYOUT */
.container{width:100%;max-width:1250px;margin:0 auto;padding:30px 24px 50px}
.page-heading{
    display:flex;justify-content:space-between;align-items:flex-end;
    gap:16px;margin-bottom:22px
}
.page-heading h1{font-size:23px;font-weight:800;letter-spacing:-.7px;color:#1d3553}
.page-heading p{color:var(--muted);margin-top:6px;font-size:12px}
.date-chip{
    padding:10px 14px;background:#fff;border:1px solid var(--border);
    border-radius:10px;color:#52647b;font-size:11px;font-weight:600;white-space:nowrap
}

/* STATISTIK */
.stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:20px}
.stat-card{
    background:#fff;border:1px solid var(--border);border-radius:14px;
    padding:16px 18px;min-height:118px;position:relative;overflow:hidden;transition:.2s
}
.stat-card:hover{transform:translateY(-3px);box-shadow:0 10px 25px rgba(30,64,110,.07)}
.stat-top{display:flex;justify-content:space-between;align-items:center}
.stat-icon{
    width:37px;height:37px;border-radius:11px;display:flex;
    align-items:center;justify-content:center;font-size:15px
}
.stat-icon.blue{background:#eaf3ff;color:#2878d0}
.stat-icon.green{background:#e9f8f0;color:#15945b}
.stat-icon.orange{background:#fff4e5;color:#d88a21}
.stat-icon.purple{background:#f1edff;color:#8862d7}
.stat-label{color:var(--muted);font-size:11px;font-weight:600;margin-top:13px}
.stat-value{font-size:21px;font-weight:800;letter-spacing:-.6px;color:#1e3552;margin-top:5px}
.stat-note{color:#94a3b8;font-size:10px;margin-top:4px}

/* GRID DASHBOARD */
.dashboard-grid{
    display:grid;grid-template-columns:minmax(0,1.55fr) minmax(270px,.85fr);
    gap:16px;align-items:start
}
.left-column,.right-column{min-width:0}

/* PANEL */
.panel{background:#fff;border:1px solid var(--border);border-radius:14px;padding:16px;min-width:0}
.panel+.panel{margin-top:18px}
.panel-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}
.panel-heading h2{font-size:14px;font-weight:800;color:#243b57}
.panel-heading p{font-size:10px;color:var(--muted);margin-top:4px}
.period-select{
    padding:8px 11px;border:1px solid var(--border);background:#f9fbfd;
    border-radius:8px;color:#475569;font-size:10px;font-weight:600;outline:none;cursor:pointer
}

/* GRAFIK */
.chart-summary{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:12px}
.chart-summary strong{font-size:23px;letter-spacing:-.6px;color:#1e3552}
.chart-summary span{display:block;color:var(--muted);font-size:10px;margin-top:4px}
.chart-legend{display:flex;gap:15px;align-items:center;flex-wrap:wrap;margin-bottom:5px}
.legend-item{display:flex;align-items:center;gap:6px;color:#718096;font-size:10px}
.legend-dot{width:8px;height:8px;border-radius:50%}
.chart-wrap{width:100%;height:220px;position:relative}
#salesChart{width:100%;height:100%;display:block}
.chart-tooltip{
    position:absolute;display:none;z-index:5;background:#1e3552;color:#fff;
    padding:9px 11px;border-radius:8px;font-size:10px;line-height:1.8;
    pointer-events:none;box-shadow:0 5px 15px rgba(0,0,0,.15)
}

/* PRODUK TERLARIS */
.best-list{display:flex;flex-direction:column;gap:13px}
.best-item{display:flex;flex-direction:column;gap:8px}
.best-info{display:flex;align-items:center;justify-content:space-between;gap:10px}
.best-name-wrap{display:flex;align-items:center;gap:10px;min-width:0}
.best-rank{
    width:27px;height:27px;flex-shrink:0;border-radius:8px;
    display:flex;align-items:center;justify-content:center;
    background:#f1f5f9;color:#64748b;font-size:10px;font-weight:800
}
.best-rank.first{background:#fff4d9;color:#b77913}
.best-name{font-size:11px;font-weight:700;color:#334155;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.best-qty{font-size:10px;color:#64748b;white-space:nowrap}
.progress-track{width:100%;height:7px;background:#edf1f6;border-radius:20px;overflow:hidden}
.progress-fill{height:100%;border-radius:20%;background:linear-gradient(90deg,#2878d0,#62a5ed)}
.best-omzet{font-size:10px;color:#94a3b8}

/* STOK */
.stock-list{display:flex;flex-direction:column;gap:11px}
.stock-item{
    display:flex;justify-content:space-between;align-items:center;gap:10px;
    padding-bottom:11px;border-bottom:1px solid #f0f2f5
}
.stock-item:last-child{border-bottom:0;padding-bottom:0}
.stock-name{font-size:11px;font-weight:700;color:#334155}
.stock-caption{font-size:10px;color:#94a3b8;margin-top:4px}
.stock-badge{
    background:#fff3e9;color:#c56b23;padding:6px 9px;
    border-radius:7px;font-size:10px;font-weight:700;white-space:nowrap
}
.empty-state{padding:24px 10px;text-align:center;color:#94a3b8;font-size:11px}

/* TABEL */
.activity-panel{margin-top:18px}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;white-space:nowrap}
th{text-align:left;padding:11px 10px;background:#f8fafc;color:#8492a6;font-size:10px;font-weight:700}
td{padding:12px 10px;border-bottom:1px solid #f0f2f5;color:#475569;font-size:11px}
tbody tr:last-child td{border-bottom:0}
.transaction-code{font-weight:700;color:#2c5d91}
.type-badge{display:inline-block;padding:6px 9px;border-radius:7px;font-size:9px;font-weight:700}
.type-offline{background:#eaf3ff;color:#2878d0}
.type-online{background:#f1edff;color:#8862d7}

/* INFO TAMBAHAN */
.info-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-top:18px}
.info-card{
    padding:14px 16px;border:1px solid var(--border);background:#fff;
    border-radius:12px;display:flex;align-items:center;gap:12px
}
.info-icon{
    width:36px;height:36px;display:flex;align-items:center;justify-content:center;
    border-radius:10px;background:#f1f5f9;color:#52718f;flex-shrink:0
}
.info-card strong{display:block;font-size:17px;color:#263e5a}
.info-card span{font-size:10px;color:#8794a7}

/* DRAWER */
.menu-overlay{
    position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:1000;
    opacity:0;visibility:hidden;pointer-events:none;transition:.25s
}
.menu-overlay.show{opacity:1;visibility:visible;pointer-events:auto}
.drawer{
    position:fixed;top:0;left:0;width:335px;max-width:86%;height:100vh;height:100dvh;
    background:#fff;z-index:1100;transform:translateX(-100%);transition:.28s;
    display:flex;flex-direction:column;box-shadow:8px 0 30px rgba(15,23,42,.12)
}
.drawer.show{transform:translateX(0)}
.drawer-header{
    min-height:75px;padding:14px 22px;border-bottom:1px solid #e5e7eb;
    display:flex;align-items:center;justify-content:space-between
}
.drawer-brand{display:flex;align-items:center;gap:10px}
.drawer-logo{width:43px;height:43px;border-radius:10px;background:#1677d2;overflow:hidden}
.drawer-logo img{width:100%;height:100%;object-fit:contain}
.drawer-brand-text{display:flex;flex-direction:column;gap:4px}
.drawer-brand-text strong{font-size:15px;font-weight:700;color:#172b45}
.drawer-brand-text span{font-size:11px;color:#64748b}
.drawer-close{
    width:34px;height:34px;border:0;border-radius:9px;
    background:#f1f5f9;font-size:22px;cursor:pointer;color:#334155
}
.drawer-user{
    margin:17px 18px 12px;padding:13px;border:1px solid #dbe4ee;
    background:#f8fafc;border-radius:12px;display:flex;align-items:center;gap:11px
}
.drawer-avatar{
    width:39px;height:39px;min-width:39px;border-radius:50%;background:#e0efff;
    color:#1265a7;display:flex;align-items:center;justify-content:center;
    font-size:14px;font-weight:700
}
.drawer-user-info{display:flex;flex-direction:column;gap:4px}
.drawer-user-info strong{font-size:13px;font-weight:700;color:#172b45}
.drawer-user-info span{font-size:11px;color:#64748b}
.drawer-menu{padding:9px 15px 20px;overflow-y:auto;flex:1}
.menu-label{
    padding:10px 12px 8px;margin-bottom:4px;font-size:10px;
    font-weight:700;color:#94a3b8;letter-spacing:1px
}
.menu-link{
    min-height:42px;display:flex;align-items:center;gap:11px;padding:10px 12px;
    margin-bottom:4px;border-radius:9px;color:#475569;font-size:13px;
    font-weight:400;transition:.2s
}
.menu-link:hover{background:#f1f5f9;color:#0879e8}
.menu-link.active{background:#e5f1ff;color:#0879e8;font-weight:700;position:relative}
.menu-link.active:before{
    content:"";position:absolute;left:0;top:8px;bottom:8px;
    width:3px;background:#0879e8;border-radius:0 4px 4px 0
}
.menu-icon{width:18px;min-width:18px;text-align:center;font-size:14px}
.drawer-footer{border-top:1px solid #e5e7eb;padding:12px 15px 17px}

/* TOMBOL LOGOUT POST */
.logout-button{
    width:100%;min-height:42px;padding:10px 12px;border:0;
    display:flex;align-items:center;gap:11px;border-radius:9px;
    background:transparent;color:#ef4444;font-size:13px;
    font-weight:500;text-align:left;cursor:pointer;transition:.2s
}
.logout-button::before{
    content:"↪";width:18px;min-width:18px;text-align:center;font-size:16px
}
.logout-button:hover{background:#fef2f2}
body.menu-open{overflow:hidden}

/* RESPONSIVE */
@media(max-width:1100px){
    .container{padding:24px 32px 35px}
    .dashboard-grid{grid-template-columns:minmax(0,1.5fr) minmax(260px,1fr);gap:15px}
    .stats-grid{gap:13px}
    .topbar{padding:0 25px}
}
@media(max-width:900px){
    .dashboard-grid{grid-template-columns:1fr}
    .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .right-column{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
    .right-column .panel+.panel{margin-top:0}
}
@media(max-width:600px){
    .topbar{padding:0 15px}
    .container{padding:19px 16px 28px}
    .page-heading{align-items:flex-start;flex-direction:column;margin-bottom:18px}
    .page-heading h1{font-size:21px}
    .stats-grid{gap:10px;margin-bottom:15px}
    .stat-card{padding:13px;min-height:112px}
    .stat-value{font-size:18px}
    .dashboard-grid{gap:14px}
    .right-column{display:flex;flex-direction:column;gap:14px}
    .right-column .panel+.panel{margin-top:0}
    .panel{padding:14px}
    .panel+.panel{margin-top:14px}
    .chart-wrap{height:220px}
    .info-grid{grid-template-columns:1fr;gap:10px;margin-top:14px}
    .topbar-user>div:last-child{display:none}
    .topbar-brand{font-size:14px}
}
</style>
</head>

<body>

<div class="menu-overlay" id="menuOverlay" onclick="closeMenu()"></div>

<aside class="drawer" id="drawer">

    <div class="drawer-header">
        <div class="drawer-brand">
            <div class="drawer-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin / Pemilik</span>
            </div>
        </div>

        <button type="button" class="drawer-close"
                onclick="closeMenu()" aria-label="Tutup menu">&times;</button>
    </div>

    <div class="drawer-user">
        <div class="drawer-avatar"><?= e($inisial) ?></div>
        <div class="drawer-user-info">
            <strong><?= e($namaUser) ?></strong>
            <span>Administrator</span>
        </div>
    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link active">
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

        <a href="retur.php" class="menu-link">
            <span class="menu-icon">↩️</span> Manajemen Retur
        </a>

        <a href="blog.php" class="menu-link">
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

        <a href="pengaturan.php" class="menu-link">
            <span class="menu-icon">⚙️</span>
            Pengaturan Toko
        </a>

    </nav>

    <div class="drawer-footer">
        <form action="../auth/logout.php" method="POST" style="margin:0;">
            <?= csrf_field(); ?>
            <button type="submit" class="logout-button">Logout</button>
        </form>
    </div>

</aside>

<header class="topbar">

    <div class="topbar-left">
        <button type="button" class="hamburger" id="hamburger"
                onclick="toggleMenu()" aria-label="Buka menu"
                aria-expanded="false" aria-controls="drawer">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="topbar-brand">
            <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo">
            <span><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>

    <div class="topbar-right">
        <div class="topbar-user">
            <div class="topbar-avatar"><?= e($inisial) ?></div>
            <div>
                <strong><?= e($namaUser) ?></strong>
                <span>Administrator</span>
            </div>
        </div>
    </div>

</header>

<main class="container">

    <div class="page-heading">
        <div>
            <h1>Dashboard</h1>
            <p>Selamat datang kembali, <?= e($namaUser) ?>. Berikut ringkasan aktivitas toko hari ini.</p>
        </div>

        <div class="date-chip">
            <i class="fa-regular fa-calendar"></i>
            <?= e(date('d F Y')) ?>
        </div>
    </div>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon blue">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <span class="stat-note">Hari ini</span>
            </div>
            <div class="stat-label">Total Penjualan</div>
            <div class="stat-value"><?= rupiah($totalPenjualanHariIni) ?></div>
            <div class="stat-note">Offline + online selesai</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon green">
                    <i class="fa-solid fa-receipt"></i>
                </div>
                <span class="stat-note">Hari ini</span>
            </div>
            <div class="stat-label">Total Transaksi</div>
            <div class="stat-value"><?= number_format($totalTransaksiHariIni, 0, ',', '.') ?></div>
            <div class="stat-note">Transaksi berhasil</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon orange">
                    <i class="fa-solid fa-box"></i>
                </div>
                <span class="stat-note">Katalog toko</span>
            </div>
            <div class="stat-label">Total Produk</div>
            <div class="stat-value"><?= number_format($totalProduk, 0, ',', '.') ?></div>
            <div class="stat-note"><?= number_format($totalKategori, 0, ',', '.') ?> kategori produk</div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <div class="stat-icon purple">
                    <i class="fa-solid fa-users"></i>
                </div>
                <span class="stat-note">Terdaftar</span>
            </div>
            <div class="stat-label">Total Pengguna</div>
            <div class="stat-value"><?= number_format($totalPengguna, 0, ',', '.') ?></div>
            <div class="stat-note">Akun pengguna toko</div>
        </div>

    </section>

    <section class="dashboard-grid">

        <div class="left-column">

            <div class="panel">

                <div class="panel-heading">
                    <div>
                        <h2>Tren Penjualan</h2>
                        <p>Perbandingan penjualan langsung dan pesanan online</p>
                    </div>

                    <select class="period-select"
                            onchange="ubahPeriode(this.value)"
                            aria-label="Pilih periode grafik">
                        <option value="7" <?= $periode === '7' ? 'selected' : '' ?>>7 Hari</option>
                        <option value="30" <?= $periode === '30' ? 'selected' : '' ?>>30 Hari</option>
                        <option value="12" <?= $periode === '12' ? 'selected' : '' ?>>12 Bulan</option>
                    </select>
                </div>

                <div class="chart-summary">
                    <div>
                        <strong><?= rupiah($totalGrafik) ?></strong>
                        <span>Total penjualan pada periode terpilih</span>
                    </div>
                </div>

                <div class="chart-legend">
                    <div class="legend-item">
                        <span class="legend-dot" style="background:#2878d0"></span>
                        Penjualan langsung
                    </div>

                    <div class="legend-item">
                        <span class="legend-dot" style="background:#8862d7"></span>
                        Pesanan online
                    </div>
                </div>

                <div class="chart-wrap">
                    <canvas id="salesChart"></canvas>
                    <div class="chart-tooltip" id="chartTooltip"></div>
                </div>

            </div>

            <div class="panel activity-panel">

                <div class="panel-heading">
                    <div>
                        <h2>Aktivitas Transaksi Terbaru</h2>
                        <p>Daftar transaksi terbaru dari toko</p>
                    </div>

                    <a href="laporan.php" style="font-size:10px;color:#2878d0;font-weight:700">
                        Lihat laporan <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>KODE TRANSAKSI</th>
                                <th>PELANGGAN / KASIR</th>
                                <th>JENIS</th>
                                <th>TANGGAL</th>
                                <th>TOTAL</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (count($aktivitas) > 0): ?>
                            <?php foreach ($aktivitas as $item): ?>
                                <tr>
                                    <td class="transaction-code"><?= e($item['kode']) ?></td>
                                    <td><?= e($item['pengguna']) ?></td>
                                    <td>
                                        <span class="type-badge <?= $item['jenis'] === 'Penjualan Langsung' ? 'type-offline' : 'type-online' ?>">
                                            <?= e($item['jenis']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= !empty($item['waktu'])
                                            ? e(date('d/m/Y H:i', strtotime($item['waktu'])))
                                            : '-' ?>
                                    </td>
                                    <td><strong><?= rupiah($item['total']) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="empty-state">
                                    Belum ada aktivitas transaksi.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>

        </div>

        <div class="right-column">

            <div class="panel">

                <div class="panel-heading">
                    <div>
                        <h2>Produk Terlaris</h2>
                        <p>5 produk dengan jumlah penjualan tertinggi</p>
                    </div>
                    <i class="fa-solid fa-chart-simple" style="color:#2878d0"></i>
                </div>

                <?php if (count($produkTerlaris) > 0): ?>

                    <div class="best-list">

                        <?php foreach ($produkTerlaris as $index => $produk): ?>

                            <?php
                            $persentase = (
                                (int)$produk['jumlah_terjual'] /
                                $jumlahTerlarisMaks
                            ) * 100;

                            $warna = [
                                '#e5ad38',
                                '#2878d0',
                                '#15945b',
                                '#8862d7',
                                '#e17c55'
                            ][$index] ?? '#2878d0';
                            ?>

                            <div class="best-item">

                                <div class="best-info">
                                    <div class="best-name-wrap">
                                        <div class="best-rank <?= $index === 0 ? 'first' : '' ?>">
                                            <?= str_pad($index + 1, 2, '0', STR_PAD_LEFT) ?>
                                        </div>

                                        <div style="min-width:0">
                                            <div class="best-name">
                                                <?= e($produk['nama_barang']) ?>
                                            </div>
                                        </div>
                                    </div>

                                    <span class="best-qty">
                                        <?= number_format($produk['jumlah_terjual'], 0, ',', '.') ?> terjual
                                    </span>
                                </div>

                                <div class="progress-track">
                                    <div class="progress-fill"
                                         style="width:<?= max(0, min(100, $persentase)) ?>%;background:<?= e($warna) ?>">
                                    </div>
                                </div>

                                <div class="best-omzet">
                                    Omzet <?= rupiah($produk['omzet']) ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="empty-state">
                        <i class="fa-solid fa-box-open"
                           style="font-size:25px;margin-bottom:10px;display:block"></i>
                        Belum ada data produk terjual.
                    </div>

                <?php endif; ?>

            </div>

            <div class="panel">

                <div class="panel-heading">
                    <div>
                        <h2>Perhatian Stok</h2>
                        <p>Produk yang perlu segera diperiksa</p>
                    </div>

                    <span style="background:#fff3e9;color:#c56b23;padding:6px 9px;border-radius:8px;font-size:10px;font-weight:700">
                        <?= number_format($totalStokMenipis, 0, ',', '.') ?> produk
                    </span>
                </div>

                <?php if (count($stokMenipis) > 0): ?>

                    <div class="stock-list">

                        <?php foreach ($stokMenipis as $item): ?>
                            <div class="stock-item">
                                <div>
                                    <div class="stock-name"><?= e($item['nama_barang']) ?></div>
                                    <div class="stock-caption">
                                        Minimum <?= e($item['stok_minimum']) ?> <?= e($item['satuan']) ?>
                                    </div>
                                </div>

                                <span class="stock-badge">
                                    <?= e($item['stok']) ?> <?= e($item['satuan']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="empty-state">
                        <i class="fa-solid fa-circle-check"
                           style="font-size:24px;color:#15945b;margin-bottom:9px;display:block"></i>
                        Semua stok produk dalam kondisi aman.
                    </div>

                <?php endif; ?>

                <a href="stok.php"
                   style="display:block;text-align:center;margin-top:15px;padding:10px;background:#f1f7ff;border-radius:9px;color:#2878d0;font-size:10px;font-weight:700">
                    Kelola stok produk <i class="fa-solid fa-arrow-right"></i>
                </a>

            </div>

        </div>

    </section>

    <section class="info-grid">

        <div class="info-card">
            <div class="info-icon">
                <i class="fa-solid fa-calendar-check"></i>
            </div>
            <div>
                <strong><?= rupiah($totalOmzetBulanIni) ?></strong>
                <span>Omzet bulan ini</span>
            </div>
        </div>

        <div class="info-card">
            <div class="info-icon">
                <i class="fa-solid fa-clock"></i>
            </div>
            <div>
                <strong><?= number_format($totalPesananMenunggu, 0, ',', '.') ?></strong>
                <span>Pesanan perlu diproses</span>
            </div>
        </div>

        <div class="info-card">
            <div class="info-icon">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div>
                <strong><?= number_format($totalStokMenipis, 0, ',', '.') ?></strong>
                <span>Produk stok menipis</span>
            </div>
        </div>

    </section>

</main>

<script>
// =========================================================
// DRAWER
// =========================================================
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

// =========================================================
// FILTER PERIODE
// =========================================================
function ubahPeriode(value) {
    if (!['7', '30', '12'].includes(value)) {
        return;
    }

    const url = new URL(window.location.href);
    url.searchParams.set('periode', value);
    window.location.href = url.toString();
}

// =========================================================
// DATA GRAFIK
// =========================================================
const labels = <?= json_encode($chartLabels, $jsonFlags) ?>;
const offlineData = <?= json_encode($chartOffline, $jsonFlags) ?>;
const onlineData = <?= json_encode($chartOnline, $jsonFlags) ?>;

const canvas = document.getElementById('salesChart');
const ctx = canvas.getContext('2d');
const tooltip = document.getElementById('chartTooltip');

let chartPoints = [];

function formatRupiah(value) {
    return 'Rp' + Number(value).toLocaleString('id-ID');
}

function formatSingkat(value) {
    if (value >= 1000000000) {
        return 'Rp' + (value / 1000000000).toFixed(1) + 'M';
    }

    if (value >= 1000000) {
        return 'Rp' + (value / 1000000).toFixed(1) + 'jt';
    }

    if (value >= 1000) {
        return 'Rp' + (value / 1000).toFixed(0) + 'rb';
    }

    return 'Rp' + value;
}

// =========================================================
// GAMBAR GRAFIK
// =========================================================
function drawChart() {
    const rect = canvas.getBoundingClientRect();

    if (rect.width <= 0 || rect.height <= 0) {
        return;
    }

    const dpr = window.devicePixelRatio || 1;

    canvas.width = Math.round(rect.width * dpr);
    canvas.height = Math.round(rect.height * dpr);

    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const width = rect.width;
    const height = rect.height;

    ctx.clearRect(0, 0, width, height);

    const padding = {
        top: 14,
        right: 12,
        bottom: 34,
        left: 65
    };

    const chartWidth = width - padding.left - padding.right;
    const chartHeight = height - padding.top - padding.bottom;

    const maxValue = Math.max(
        ...offlineData,
        ...onlineData,
        0
    );

    const batas = maxValue === 0
        ? 100
        : Math.ceil(maxValue * 1.2 / 5) * 5 || maxValue * 1.2;

    const x = index => {
        if (labels.length <= 1) {
            return padding.left + chartWidth / 2;
        }

        return padding.left + (index / (labels.length - 1)) * chartWidth;
    };

    const y = value => {
        return padding.top + chartHeight - (value / batas) * chartHeight;
    };

    // Garis bantu dan angka sumbu Y
    ctx.font = '10px Inter';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';

    for (let i = 0; i <= 4; i++) {
        const value = batas * i / 4;
        const yy = y(value);

        ctx.beginPath();
        ctx.strokeStyle = '#edf1f6';
        ctx.lineWidth = 1;
        ctx.setLineDash([4, 4]);
        ctx.moveTo(padding.left, yy);
        ctx.lineTo(width - padding.right, yy);
        ctx.stroke();
        ctx.setLineDash([]);

        ctx.fillStyle = '#94a3b8';
        ctx.fillText(formatSingkat(value), padding.left - 9, yy);
    }

    // Label sumbu X
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    ctx.fillStyle = '#94a3b8';

    let interval = 1;

    if (labels.length > 12) {
        interval = Math.ceil(labels.length / 7);
    }

    labels.forEach((label, index) => {
        if (index % interval === 0 || index === labels.length - 1) {
            ctx.fillText(label, x(index), height - 23);
        }
    });

    chartPoints = [];

    function drawSeries(data, color, fillColor, type) {
        const points = data.map((value, index) => ({
            x: x(index),
            y: y(value),
            value: Number(value)
        }));

        if (points.length === 0) {
            return;
        }

        // Area grafik
        ctx.beginPath();
        ctx.moveTo(points[0].x, padding.top + chartHeight);

        points.forEach(point => {
            ctx.lineTo(point.x, point.y);
        });

        ctx.lineTo(
            points[points.length - 1].x,
            padding.top + chartHeight
        );

        ctx.closePath();

        const gradient = ctx.createLinearGradient(
            0,
            padding.top,
            0,
            padding.top + chartHeight
        );

        gradient.addColorStop(0, fillColor);
        gradient.addColorStop(1, 'rgba(255,255,255,0)');

        ctx.fillStyle = gradient;
        ctx.fill();

        // Garis grafik
        ctx.beginPath();

        points.forEach((point, index) => {
            if (index === 0) {
                ctx.moveTo(point.x, point.y);
            } else {
                ctx.lineTo(point.x, point.y);
            }
        });

        ctx.strokeStyle = color;
        ctx.lineWidth = 2.6;
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        ctx.stroke();

        // Titik grafik
        points.forEach((point, index) => {
            ctx.beginPath();
            ctx.arc(point.x, point.y, 3.3, 0, Math.PI * 2);
            ctx.fillStyle = '#fff';
            ctx.fill();

            ctx.lineWidth = 2;
            ctx.strokeStyle = color;
            ctx.stroke();

            chartPoints.push({
                x: point.x,
                y: point.y,
                value: point.value,
                label: labels[index],
                type: type,
                color: color
            });
        });
    }

    drawSeries(
        offlineData,
        '#2878d0',
        'rgba(40,120,208,.15)',
        'Penjualan langsung'
    );

    drawSeries(
        onlineData,
        '#8862d7',
        'rgba(136,98,215,.13)',
        'Pesanan online'
    );
}

// =========================================================
// TOOLTIP GRAFIK
// =========================================================
canvas.addEventListener('mousemove', function(event) {
    const rect = canvas.getBoundingClientRect();
    const mouseX = event.clientX - rect.left;
    const mouseY = event.clientY - rect.top;

    let nearest = null;
    let distance = 18;

    chartPoints.forEach(point => {
        const d = Math.sqrt(
            Math.pow(point.x - mouseX, 2) +
            Math.pow(point.y - mouseY, 2)
        );

        if (d < distance) {
            distance = d;
            nearest = point;
        }
    });

    if (nearest) {
        // Gunakan textContent agar data tidak dieksekusi sebagai HTML.
        tooltip.replaceChildren();

        const title = document.createElement('strong');
        title.textContent = nearest.label;

        const type = document.createElement('div');
        type.textContent = nearest.type;

        const amount = document.createElement('div');
        amount.textContent = formatRupiah(nearest.value);

        tooltip.append(title, type, amount);
        tooltip.style.display = 'block';

        const left = Math.min(mouseX + 12, rect.width - 150);
        const top = Math.max(mouseY - 65, 0);

        tooltip.style.left = Math.max(0, left) + 'px';
        tooltip.style.top = top + 'px';
    } else {
        tooltip.style.display = 'none';
    }
});

canvas.addEventListener('mouseleave', function() {
    tooltip.style.display = 'none';
});

// Gambar ulang saat ukuran layar berubah
let resizeTimer;

window.addEventListener('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(drawChart, 100);
});

drawChart();
</script>

</body>
</html>
