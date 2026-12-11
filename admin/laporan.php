
<?php
// =====================================================
// SECURITY & DATABASE
// =====================================================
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

// =====================================================
// AUTH
// =====================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['admin', 'pemilik'], true)) {
    header('Location: ../index.php');
    exit;
}

$namaUser = $_SESSION['nama'] ?? 'Admin';

// =====================================================
// HELPER
// =====================================================
function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Menjalankan prepared statement dan mengembalikan seluruh baris.
 */
function laporanQuery(
    mysqli $conn,
    string $sql,
    string $types = '',
    array $params = []
): array {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query laporan.');
    }

    try {
        if ($types !== '') {
            if (strlen($types) !== count($params)) {
                throw new RuntimeException('Parameter query laporan tidak sesuai.');
            }

            $bindParams = [$types];

            foreach ($params as $key => &$value) {
                $bindParams[] = &$value;
            }
            unset($value);

            if (!call_user_func_array([$stmt, 'bind_param'], $bindParams)) {
                throw new RuntimeException('Gagal mengikat parameter laporan.');
            }
        }

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException('Gagal menjalankan query laporan.');
        }

        $result = mysqli_stmt_get_result($stmt);

        if (!$result) {
            throw new RuntimeException('Gagal mengambil hasil laporan.');
        }

        return mysqli_fetch_all($result, MYSQLI_ASSOC);
    } finally {
        mysqli_stmt_close($stmt);
    }
}

/**
 * Mengambil detail barang untuk beberapa penjualan/pesanan
 * sekaligus, kemudian mengelompokkan berdasarkan ID referensi.
 */
function ambilDetailBerkelompok(
    mysqli $conn,
    array $ids,
    string $jenis
): array {
    $ids = array_values(array_unique(array_filter(
        array_map('intval', $ids),
        static function ($id) {
            return $id > 0;
        }
    )));

    if (!$ids) {
        return [];
    }

    if ($jenis === 'penjualan') {
        $tabelDetail = 'detail_penjualan';
        $kolomRelasi = 'dp.id_penjualan';
        $kolomHarga = 'dp.harga_jual';
    } elseif ($jenis === 'pesanan') {
        $tabelDetail = 'detail_pesanan';
        $kolomRelasi = 'dp.id_pesanan';
        $kolomHarga = 'dp.harga';
    } else {
        return [];
    }

    $placeholder = implode(',', array_fill(0, count($ids), '?'));

    $sql = "
        SELECT
            {$kolomRelasi} AS id_referensi,
            b.nama_barang,
            dp.jumlah,
            {$kolomHarga} AS harga,
            dp.subtotal
        FROM {$tabelDetail} dp
        LEFT JOIN barang b
            ON dp.id_barang = b.id_barang
        WHERE {$kolomRelasi} IN ({$placeholder})
        ORDER BY {$kolomRelasi} ASC, b.nama_barang ASC
    ";

    $data = laporanQuery(
        $conn,
        $sql,
        str_repeat('i', count($ids)),
        $ids
    );

    $hasil = [];

    foreach ($data as $row) {
        $id = (int) $row['id_referensi'];

        unset($row['id_referensi']);

        if (!isset($hasil[$id])) {
            $hasil[$id] = [];
        }

        $hasil[$id][] = $row;
    }

    return $hasil;
}

// =====================================================
// FILTER PERIODE
// =====================================================
$periodeInput = $_GET['periode'] ?? 'harian';
$tanggalInput = $_GET['tanggal'] ?? date('Y-m-d');

$periode = is_string($periodeInput)
    ? $periodeInput
    : 'harian';

$tanggal = is_string($tanggalInput)
    ? trim($tanggalInput)
    : date('Y-m-d');

if (!in_array($periode, ['harian', 'mingguan', 'bulanan'], true)) {
    $periode = 'harian';
}

// Validasi tanggal secara ketat.
$tanggalValid = DateTime::createFromFormat('!Y-m-d', $tanggal);

$kesalahanTanggal = DateTime::getLastErrors();

if (
    !$tanggalValid ||
    ($kesalahanTanggal !== false && (
        $kesalahanTanggal['warning_count'] > 0 ||
        $kesalahanTanggal['error_count'] > 0
    )) ||
    $tanggalValid->format('Y-m-d') !== $tanggal
) {
    $tanggal = date('Y-m-d');
    $tanggalValid = new DateTime($tanggal);
}

// =====================================================
// HITUNG RENTANG PERIODE
// =====================================================
if ($periode === 'harian') {
    $tanggalAwal = $tanggal;
    $tanggalAkhir = $tanggal;

    $labelPeriode = $tanggalValid->format('d F Y');
} elseif ($periode === 'mingguan') {
    $awal = new DateTime($tanggal);
    $awal->modify('monday this week');

    $akhir = clone $awal;
    $akhir->modify('sunday this week');

    $tanggalAwal = $awal->format('Y-m-d');
    $tanggalAkhir = $akhir->format('Y-m-d');

    $labelPeriode = $awal->format('d/m/Y')
        . ' - '
        . $akhir->format('d/m/Y');
} else {
    $awal = new DateTime($tanggal);
    $awal->modify('first day of this month');

    $akhir = clone $awal;
    $akhir->modify('last day of this month');

    $tanggalAwal = $awal->format('Y-m-d');
    $tanggalAkhir = $akhir->format('Y-m-d');

    $labelPeriode = $awal->format('F Y');
}

// Rentang akhir eksklusif.
$tanggalMulaiSQL = $tanggalAwal . ' 00:00:00';

$tanggalAkhirObj = new DateTime($tanggalAkhir);
$tanggalAkhirObj->modify('+1 day');

$tanggalAkhirSQL = $tanggalAkhirObj->format('Y-m-d') . ' 00:00:00';

// =====================================================
// INISIALISASI DATA
// =====================================================
$dataPenjualan = [];
$dataPesanan = [];
$dataPengeluaran = [];

$detailPenjualan = [];
$detailPesanan = [];

$totalPenjualanLangsung = 0;
$totalPesananOnline = 0;
$totalPengeluaran = 0;
$totalHPP = 0;

$jumlahPenjualan = 0;
$jumlahPesanan = 0;

$pesanError = '';

// =====================================================
// AMBIL DATA LAPORAN
// =====================================================
try {
    // -------------------------------------------------
    // PENJUALAN LANGSUNG
    // -------------------------------------------------
    $sqlPenjualan = "
        SELECT
            p.id_penjualan,
            p.kode_penjualan,
            p.waktu_penjualan,
            p.total_penjualan,
            p.bayar,
            p.kembalian,
            u.nama AS nama_kasir,
            COALESCE(hpp.total_hpp, 0) AS hpp
        FROM penjualan p
        LEFT JOIN users u
            ON p.id_user = u.id_user
        LEFT JOIN (
            SELECT
                dp.id_penjualan,
                SUM(
                    dp.jumlah * COALESCE(b.harga_beli, 0)
                ) AS total_hpp
            FROM detail_penjualan dp
            LEFT JOIN barang b
                ON dp.id_barang = b.id_barang
            GROUP BY dp.id_penjualan
        ) hpp
            ON hpp.id_penjualan = p.id_penjualan
        WHERE p.waktu_penjualan >= ?
          AND p.waktu_penjualan < ?
        ORDER BY p.waktu_penjualan DESC
    ";

    $dataPenjualan = laporanQuery(
        $conn,
        $sqlPenjualan,
        'ss',
        [$tanggalMulaiSQL, $tanggalAkhirSQL]
    );

    foreach ($dataPenjualan as $row) {
        $totalPenjualanLangsung += (float) $row['total_penjualan'];
        $totalHPP += (float) $row['hpp'];
    }

    $jumlahPenjualan = count($dataPenjualan);

    // -------------------------------------------------
    // PESANAN ONLINE
    // -------------------------------------------------
    $sqlPesanan = "
        SELECT
            p.id_pesanan,
            p.tanggal_pesanan,
            p.total_harga,
            p.status,
            p.metode_pembayaran,
            p.status_pembayaran,
            u.nama AS nama_pelanggan,
            COALESCE(hpp.total_hpp, 0) AS hpp
        FROM pesanan p
        LEFT JOIN users u
            ON p.id_user = u.id_user
        LEFT JOIN (
            SELECT
                dp.id_pesanan,
                SUM(
                    dp.jumlah * COALESCE(b.harga_beli, 0)
                ) AS total_hpp
            FROM detail_pesanan dp
            LEFT JOIN barang b
                ON dp.id_barang = b.id_barang
            GROUP BY dp.id_pesanan
        ) hpp
            ON hpp.id_pesanan = p.id_pesanan
        WHERE p.status = 'selesai'
          AND p.tanggal_pesanan >= ?
          AND p.tanggal_pesanan < ?
          AND (
                UPPER(COALESCE(p.metode_pembayaran, '')) <> 'QRIS'
                OR p.status_pembayaran = 'terverifikasi'
          )
        ORDER BY p.tanggal_pesanan DESC
    ";

    $dataPesanan = laporanQuery(
        $conn,
        $sqlPesanan,
        'ss',
        [$tanggalMulaiSQL, $tanggalAkhirSQL]
    );

    foreach ($dataPesanan as $row) {
        $totalPesananOnline += (float) $row['total_harga'];
        $totalHPP += (float) $row['hpp'];
    }

    $jumlahPesanan = count($dataPesanan);

    // -------------------------------------------------
    // PENGELUARAN
    // -------------------------------------------------
    $sqlPengeluaran = "
        SELECT
            id_pengeluaran,
            tanggal_pengeluaran,
            keterangan,
            jumlah
        FROM pengeluaran
        WHERE tanggal_pengeluaran >= ?
          AND tanggal_pengeluaran < ?
        ORDER BY tanggal_pengeluaran DESC
    ";

    $dataPengeluaran = laporanQuery(
        $conn,
        $sqlPengeluaran,
        'ss',
        [$tanggalMulaiSQL, $tanggalAkhirSQL]
    );

    foreach ($dataPengeluaran as $row) {
        $totalPengeluaran += (float) $row['jumlah'];
    }

    // -------------------------------------------------
    // DETAIL BARANG: BATCH QUERY
    // -------------------------------------------------
    $idsPenjualan = array_column(
        $dataPenjualan,
        'id_penjualan'
    );

    $idsPesanan = array_column(
        $dataPesanan,
        'id_pesanan'
    );

    $detailPenjualan = ambilDetailBerkelompok(
        $conn,
        $idsPenjualan,
        'penjualan'
    );

    $detailPesanan = ambilDetailBerkelompok(
        $conn,
        $idsPesanan,
        'pesanan'
    );

} catch (Throwable $e) {
    error_log(
        '[LAPORAN ADMIN] ' . $e->getMessage()
    );

    $pesanError = 'Data laporan belum dapat dimuat. Silakan periksa koneksi database atau hubungi administrator.';
}

// =====================================================
// TOTAL DAN LABA RUGI
// =====================================================
$totalPendapatan = $totalPenjualanLangsung + $totalPesananOnline;

$labaKotor = $totalPendapatan - $totalHPP;
$labaBersih = $labaKotor - $totalPengeluaran;

$totalTransaksi = $jumlahPenjualan + $jumlahPesanan;

$inisial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($namaUser, 0, 1, 'UTF-8'), 'UTF-8')
    : strtoupper(substr($namaUser, 0, 1));

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Laporan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f5f7fb;
    color: #24364b;
}

/* =====================================================
   TOPBAR
===================================================== */
.topbar {
    height: 72px;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    background: #fff;
    border-bottom: 1px solid #e3e9f1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 28px;
    z-index: 900;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.menu-btn {
    width: 39px;
    height: 39px;
    border: 1px solid #e3e9f1;
    border-radius: 9px;
    background: #fff;
    color: #38516c;
    font-size: 17px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.menu-btn:hover {
    background: #f1f6fc;
    color: #0879e8;
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
}

.brand-logo {
    width: 43px;
    height: 43px;
    object-fit: contain;
}

.brand-text strong {
    display: block;
    font-size: 16px;
    color: #173b63;
}

.brand-text small {
    display: block;
    margin-top: 3px;
    font-size: 11px;
    color: #8998a9;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #536579;
    font-size: 13px;
}

.user-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #e5f1ff;
    color: #0879e8;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: bold;
}

/* =====================================================
   DRAWER
===================================================== */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(19, 38, 59, .35);
    z-index: 999;
    opacity: 0;
    visibility: hidden;
    transition: .25s;
}

.menu-overlay.show {
    opacity: 1;
    visibility: visible;
}

.drawer {
    width: 335px;
    max-width: 86%;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #fff;
    z-index: 1000;
    transform: translateX(-100%);
    transition: .28s ease;
    display: flex;
    flex-direction: column;
    box-shadow: 8px 0 30px rgba(20, 48, 80, .08);
}

.drawer.show {
    transform: translateX(0);
}

.drawer-header {
    min-height: 75px;
    padding: 14px 22px;
    border-bottom: 1px solid #edf0f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.drawer-brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.drawer-brand img {
    width: 43px;
    height: 43px;
    object-fit: contain;
}

.drawer-brand strong {
    display: block;
    color: #173b63;
    font-size: 15px;
}

.drawer-brand small {
    display: block;
    margin-top: 3px;
    color: #8998a9;
    font-size: 11px;
}

.close-drawer {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: #f3f6fa;
    color: #64778b;
    cursor: pointer;
    font-size: 15px;
}

.drawer-profile {
    margin: 17px 18px 12px;
    padding: 13px;
    border: 1px solid #e9eef5;
    border-radius: 11px;
    display: flex;
    align-items: center;
    gap: 11px;
    background: #fbfcfe;
}

.drawer-profile .user-avatar {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
}

.drawer-profile strong {
    display: block;
    font-size: 13px;
    color: #29435e;
}

.drawer-profile small {
    display: block;
    margin-top: 4px;
    color: #8a99a9;
    font-size: 11px;
}

.drawer-menu {
    flex: 1;
    overflow-y: auto;
    padding: 9px 15px 20px;
}

.menu-label {
    padding: 12px 11px 9px;
    color: #9aa8b8;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1px;
}

.drawer-menu a {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    margin-bottom: 4px;
    border-radius: 9px;
    text-decoration: none;
    color: #62758a;
    font-size: 13px;
    transition: .2s;
}

.drawer-menu a i,
.drawer-menu a .menu-icon {
    width: 19px;
    text-align: center;
    font-size: 14px;
}

.drawer-menu a:hover {
    color: #0879e8;
    background: #f0f6ff;
}

.drawer-menu a.active {
    color: #0879e8;
    background: #e5f1ff;
    font-weight: bold;
}

.drawer-footer {
    padding: 12px 15px 17px;
    border-top: 1px solid #edf0f5;
}

.logout-form {
    margin: 0;
}

.logout-button {
    width: 100%;
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #d64b4b;
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.logout-button:hover {
    background: #fff1f1;
}

.logout-button .menu-icon {
    width: 19px;
    text-align: center;
}

/* =====================================================
   MAIN CONTENT
===================================================== */
.main {
    max-width: 1250px;
    margin: 0 auto;
    padding: 105px 24px 55px;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

.page-header h1 {
    color: #173b63;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 7px;
}

.page-header p {
    color: #8493a5;
    font-size: 13px;
}

.btn-print {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 15px;
    border: 0;
    border-radius: 8px;
    background: #0879e8;
    color: #fff;
    font-size: 12px;
    cursor: pointer;
    transition: .2s;
}

.btn-print:hover {
    background: #0867c4;
}

/* =====================================================
   ERROR
===================================================== */
.alert-error {
    padding: 13px 15px;
    margin-bottom: 18px;
    border: 1px solid #f3caca;
    border-radius: 9px;
    background: #fff1f1;
    color: #bd3939;
    font-size: 12px;
    line-height: 1.6;
}

/* =====================================================
   SUMMARY CARDS
===================================================== */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.stat-card {
    min-height: 112px;
    padding: 17px;
    display: flex;
    align-items: center;
    gap: 13px;
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 13px;
    box-shadow: 0 2px 8px rgba(25, 55, 90, .035);
}

.stat-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    font-size: 17px;
}

.icon-blue {
    background: #eaf4ff;
    color: #0879e8;
}

.icon-green {
    background: #e8f7ef;
    color: #19965a;
}

.icon-orange {
    background: #fff3e6;
    color: #e58b28;
}

.icon-purple {
    background: #f1eaff;
    color: #8457cf;
}

.stat-info {
    min-width: 0;
}

.stat-info small {
    display: block;
    margin-bottom: 7px;
    color: #8796a8;
    font-size: 11px;
}

.stat-info strong {
    display: block;
    color: #203d5c;
    font-size: 16px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

/* =====================================================
   SECTION
===================================================== */
.section-card {
    padding: 19px 20px;
    margin-bottom: 17px;
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 13px;
    box-shadow: 0 2px 8px rgba(25, 55, 90, .035);
}

.section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.section-header h3 {
    color: #203d5c;
    font-size: 14px;
    font-weight: 700;
}

.section-header p {
    margin-top: 5px;
    color: #8a99a9;
    font-size: 11px;
}

/* =====================================================
   FILTER
===================================================== */
.filter-form {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 12px;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.filter-group label {
    color: #718196;
    font-size: 11px;
    font-weight: 600;
}

.filter-group select,
.filter-group input {
    height: 38px;
    min-width: 165px;
    padding: 0 11px;
    border: 1px solid #dfe6ee;
    border-radius: 8px;
    outline: none;
    color: #34485e;
    background: #fff;
    font-size: 12px;
}

.filter-group select:focus,
.filter-group input:focus {
    border-color: #0879e8;
}

.btn-filter {
    height: 38px;
    padding: 0 16px;
    border: 0;
    border-radius: 8px;
    background: #0879e8;
    color: #fff;
    font-size: 12px;
    cursor: pointer;
}

.btn-filter:hover {
    background: #0867c4;
}

/* =====================================================
   PROFIT TABLE
===================================================== */
.profit-table {
    width: 100%;
    border-collapse: collapse;
}

.profit-table td {
    padding: 12px 5px;
    border-bottom: 1px solid #edf0f5;
    color: #596d82;
    font-size: 12px;
}

.profit-table td:last-child {
    text-align: right;
    color: #344b63;
    font-weight: 600;
}

.profit-table tr:last-child td {
    border-bottom: none;
}

.profit-table .total-row td {
    padding-top: 14px;
    color: #0879e8;
    font-size: 13px;
    font-weight: bold;
}

.profit-table .profit-row td:last-child {
    color: <?= $labaBersih >= 0 ? "'#15945b'" : "'#dc4545'" ?>;
    font-size: 15px;
}

/* =====================================================
   HISTORY
===================================================== */
.history-details {
    overflow: hidden;
    border: 1px solid #e5ebf2;
    border-radius: 10px;
}

.history-details summary {
    list-style: none;
    min-height: 51px;
    padding: 13px 15px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    cursor: pointer;
    background: #fff;
    color: #344b63;
    font-size: 12px;
    font-weight: 600;
}

.history-details summary::-webkit-details-marker {
    display: none;
}

.history-details summary:hover {
    background: #f8fbff;
}

.history-details[open] > summary {
    border-bottom: 1px solid #edf0f5;
    background: #f8fbff;
}

.summary-left {
    display: flex;
    align-items: center;
    gap: 10px;
}

.summary-left i {
    color: #0879e8;
}

.summary-count {
    color: #8b99a8;
    font-size: 11px;
    font-weight: normal;
}

.history-content {
    padding: 13px;
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

.data-table th {
    padding: 11px 12px;
    background: #f5f8fc;
    color: #748398;
    font-size: 10px;
    text-align: left;
    font-weight: 600;
    white-space: nowrap;
}

.data-table td {
    padding: 11px 12px;
    border-bottom: 1px solid #edf0f5;
    color: #52657a;
    font-size: 11px;
    vertical-align: middle;
}

.data-table tr:last-child td {
    border-bottom: none;
}

.data-table td details summary {
    color: #0879e8;
    cursor: pointer;
    font-size: 11px;
}

.detail-items {
    min-width: 260px;
    margin-top: 9px;
    padding: 11px;
    border-radius: 8px;
    background: #f5f8fc;
}

.detail-items table {
    width: 100%;
    border-collapse: collapse;
}

.detail-items th,
.detail-items td {
    padding: 7px;
    border-bottom: 1px solid #e5ebf2;
    text-align: left;
    font-size: 10px;
}

.detail-items th {
    color: #8795a5;
}

.detail-items td {
    color: #52657a;
}

.empty-data {
    padding: 22px 12px;
    text-align: center;
    color: #98a5b3;
    font-size: 12px;
}

.note {
    margin-top: 5px;
    color: #98a5b3;
    font-size: 10px;
    line-height: 1.6;
}

/* =====================================================
   RESPONSIVE
===================================================== */
@media (max-width: 1100px) {
    .stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    .topbar {
        padding: 0 16px;
    }

    .brand-logo {
        width: 38px;
        height: 38px;
    }

    .brand-text strong {
        font-size: 14px;
    }

    .main {
        padding: 96px 17px 35px;
    }

    .page-header h1 {
        font-size: 23px;
    }

    .stat-grid {
        gap: 11px;
    }

    .stat-card {
        min-height: 94px;
        padding: 12px;
        gap: 9px;
    }

    .stat-icon {
        width: 36px;
        height: 36px;
        font-size: 14px;
    }

    .stat-info strong {
        font-size: 13px;
    }

    .stat-info small {
        font-size: 10px;
    }

    .section-card {
        padding: 15px;
    }
}

@media (max-width: 480px) {
    .brand-text small {
        display: none;
    }

    .topbar-user span {
        display: none;
    }

    .page-header {
        align-items: flex-start;
    }

    .page-header h1 {
        font-size: 21px;
    }

    .page-header p {
        max-width: 230px;
        line-height: 1.5;
    }

    .btn-print {
        padding: 9px 11px;
        font-size: 11px;
        white-space: nowrap;
    }

    .stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .stat-card {
        align-items: flex-start;
        flex-direction: column;
        min-height: 115px;
    }

    .filter-form {
        align-items: stretch;
    }

    .filter-group,
    .filter-group select,
    .filter-group input,
    .btn-filter {
        width: 100%;
    }

    .profit-table td {
        font-size: 11px;
    }
}

/* =====================================================
   PRINT
===================================================== */
@media print {
    body {
        background: #fff;
    }

    .drawer,
    .topbar,
    .menu-overlay,
    .filter-section,
    .btn-print {
        display: none !important;
    }

    .main {
        max-width: none;
        margin: 0;
        padding: 10px;
    }

    .history-details > .history-content {
        display: block !important;
    }

    .history-details summary {
        background: #f2f2f2;
    }

    .section-card,
    .stat-card {
        box-shadow: none;
        break-inside: avoid;
    }

    .history-details {
        break-inside: avoid;
    }
}
</style>
</head>

<body>

<!-- =====================================================
     DRAWER OVERLAY
===================================================== -->
<div
    class="menu-overlay"
    id="menuOverlay"
    onclick="closeMenu()"
></div>

<!-- =====================================================
     DRAWER
===================================================== -->
<aside class="drawer" id="drawer">

    <div class="drawer-header">

        <div class="drawer-brand">
            <img
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div>
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>
        </div>

        <button
            type="button"
            class="close-drawer"
            onclick="closeMenu()"
            aria-label="Tutup menu"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

    </div>

    <div class="drawer-profile">

        <div class="user-avatar"><?= e($inisial) ?></div>

        <div>
            <strong><?= e($namaUser) ?></strong>
            <small><?= e(ucfirst($role)) ?></small>
        </div>

    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php">
            <span class="menu-icon">🏠</span>
            Dashboard
        </a>

        <a href="produk.php">
            <span class="menu-icon">📦</span>
            Produk dan Kategori
        </a>

        <a href="voucher.php">
            <span class="menu-icon">🎟️</span>
            Promo & Voucher
        </a>

        <a href="pengguna.php">
            <span class="menu-icon">👥</span>
            Pengguna
        </a>

        <a href="crm_pelanggan.php">
            <span class="menu-icon">💙</span>
            CRM
        </a>

        <a href="stok.php">
            <span class="menu-icon">📦</span>
            Stok & Supplier
        </a>

        <a href="pengeluaran.php">
            <span class="menu-icon">🧾</span>
            Pengeluaran
        </a>

        <a href="laporan.php" class="active" aria-current="page">
            <span class="menu-icon">📊</span>
            Laporan
        </a>

        <a href="retur.php">
            <span class="menu-icon">↩️</span>
            Manajemen Retur
        </a>

        <a href="blog.php">
            <span class="menu-icon">📰</span>
            Blog / Berita
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php">
            <span class="menu-icon">🗓️</span>
            Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php">
            <span class="menu-icon">💰</span>
            Penggajian Karyawan
        </a>

        <a href="pengajuan_cuti.php">
            <span class="menu-icon">📝</span>
            Pengajuan Cuti & Izin
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php">
            <span class="menu-icon">👤</span>
            Profil
        </a>

        <a href="pengaturan.php" class="menu-link">
            <span class="menu-icon">⚙️</span>
            Pengaturan Toko
        </a>

    </nav>

    <div class="drawer-footer">

        <form
            action="../auth/logout.php"
            method="POST"
            class="logout-form"
            onsubmit="return confirm('Apakah kamu yakin ingin keluar?');"
        >
            <?= csrf_field(); ?>

            <button type="submit" class="logout-button">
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
            type="button"
            class="menu-btn"
            onclick="toggleMenu()"
            aria-label="Buka menu"
            aria-controls="drawer"
            aria-expanded="false"
            id="menuButton"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="brand">

            <img
                class="brand-logo"
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>

        </div>

    </div>

    <div class="topbar-user">

        <div class="user-avatar"><?= e($inisial) ?></div>

        <span>Halo, <?= e($namaUser) ?></span>

    </div>

</header>

<!-- =====================================================
     MAIN
===================================================== -->
<main class="main">

    <div class="page-header">

        <div>
            <h1>Laporan Keuangan</h1>
            <p>Ringkasan keuangan dan aktivitas transaksi toko</p>
        </div>

        <button
            type="button"
            class="btn-print"
            onclick="window.print()"
        >
            <i class="fa-solid fa-print"></i>
            Cetak
        </button>

    </div>

    <?php if ($pesanError !== ''): ?>
        <div class="alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= e($pesanError) ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN -->
    <div class="stat-grid">

        <div class="stat-card">
            <div class="stat-icon icon-blue">
                <i class="fa-solid fa-wallet"></i>
            </div>

            <div class="stat-info">
                <small>Total Pendapatan</small>
                <strong><?= rupiah($totalPendapatan) ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-green">
                <i class="fa-solid fa-chart-line"></i>
            </div>

            <div class="stat-info">
                <small>Laba Bersih</small>
                <strong><?= rupiah($labaBersih) ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-orange">
                <i class="fa-solid fa-money-bill-transfer"></i>
            </div>

            <div class="stat-info">
                <small>Total Pengeluaran</small>
                <strong><?= rupiah($totalPengeluaran) ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-purple">
                <i class="fa-solid fa-receipt"></i>
            </div>

            <div class="stat-info">
                <small>Total Transaksi</small>
                <strong>
                    <?= number_format($totalTransaksi, 0, ',', '.') ?>
                </strong>
            </div>
        </div>

    </div>

    <!-- FILTER -->
    <div class="section-card filter-section">

        <div class="section-header">
            <div>
                <h3>Filter Laporan</h3>
                <p>Pilih periode untuk melihat laporan keuangan</p>
            </div>
        </div>

        <form method="GET" class="filter-form">

            <div class="filter-group">

                <label for="periode">Periode</label>

                <select name="periode" id="periode">

                    <option
                        value="harian"
                        <?= $periode === 'harian' ? 'selected' : '' ?>
                    >
                        Harian
                    </option>

                    <option
                        value="mingguan"
                        <?= $periode === 'mingguan' ? 'selected' : '' ?>
                    >
                        Mingguan
                    </option>

                    <option
                        value="bulanan"
                        <?= $periode === 'bulanan' ? 'selected' : '' ?>
                    >
                        Bulanan
                    </option>

                </select>

            </div>

            <div class="filter-group">

                <label for="tanggal">Tanggal Acuan</label>

                <input
                    type="date"
                    name="tanggal"
                    id="tanggal"
                    value="<?= e($tanggal) ?>"
                    required
                >

            </div>

            <button type="submit" class="btn-filter">
                <i class="fa-solid fa-filter"></i>
                Tampilkan
            </button>

        </form>

    </div>

    <!-- LABA RUGI -->
    <div class="section-card">

        <div class="section-header">
            <div>
                <h3>Ringkasan Laba Rugi</h3>
                <p>Periode <?= e($labelPeriode) ?></p>
            </div>
        </div>

        <table class="profit-table">

            <tr>
                <td>Pendapatan Penjualan Langsung</td>
                <td><?= rupiah($totalPenjualanLangsung) ?></td>
            </tr>

            <tr>
                <td>Pendapatan Pesanan Online</td>
                <td><?= rupiah($totalPesananOnline) ?></td>
            </tr>

            <tr class="total-row">
                <td>Total Pendapatan</td>
                <td><?= rupiah($totalPendapatan) ?></td>
            </tr>

            <tr>
                <td>Harga Pokok Penjualan (HPP)</td>
                <td><?= rupiah($totalHPP) ?></td>
            </tr>

            <tr>
                <td>Laba Kotor</td>
                <td><?= rupiah($labaKotor) ?></td>
            </tr>

            <tr>
                <td>Total Pengeluaran Operasional</td>
                <td><?= rupiah($totalPengeluaran) ?></td>
            </tr>

            <tr class="total-row profit-row">
                <td>Laba Bersih</td>
                <td><?= rupiah($labaBersih) ?></td>
            </tr>

        </table>

    </div>

    <!-- RIWAYAT PENJUALAN LANGSUNG -->
    <div class="section-card">

        <div class="section-header">
            <div>
                <h3>Riwayat Penjualan Langsung</h3>
                <p>Penjualan kasir selama periode laporan</p>
            </div>
        </div>

        <details class="history-details">

            <summary>

                <span class="summary-left">
                    <i class="fa-solid fa-store"></i>
                    Lihat Riwayat Penjualan
                </span>

                <span class="summary-count">
                    <?= count($dataPenjualan) ?> penjualan
                    &nbsp;
                    <i class="fa-solid fa-chevron-down"></i>
                </span>

            </summary>

            <div class="history-content">

                <?php if ($dataPenjualan): ?>

                    <table class="data-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Kode Penjualan</th>
                                <th>Tanggal</th>
                                <th>Kasir</th>
                                <th>Total</th>
                                <th>HPP</th>
                                <th>Detail</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($dataPenjualan as $i => $p): ?>

                            <tr>

                                <td><?= $i + 1 ?></td>

                                <td><?= e($p['kode_penjualan']) ?></td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($p['waktu_penjualan'])
                                    )) ?>
                                </td>

                                <td><?= e($p['nama_kasir'] ?? '-') ?></td>

                                <td><?= rupiah($p['total_penjualan']) ?></td>

                                <td><?= rupiah($p['hpp']) ?></td>

                                <td>

                                    <details>

                                        <summary>Lihat barang</summary>

                                        <div class="detail-items">

                                            <?php
                                            $detailBarang = $detailPenjualan[
                                                (int) $p['id_penjualan']
                                            ] ?? [];
                                            ?>

                                            <?php if ($detailBarang): ?>

                                                <table>

                                                    <thead>
                                                        <tr>
                                                            <th>Nama Barang</th>
                                                            <th>Jumlah</th>
                                                            <th>Harga</th>
                                                            <th>Subtotal</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>

                                                    <?php foreach ($detailBarang as $d): ?>

                                                        <tr>
                                                            <td>
                                                                <?= e($d['nama_barang'] ?? '-') ?>
                                                            </td>

                                                            <td>
                                                                <?= (int) $d['jumlah'] ?>
                                                            </td>

                                                            <td>
                                                                <?= rupiah($d['harga'] ?? 0) ?>
                                                            </td>

                                                            <td>
                                                                <?= rupiah($d['subtotal']) ?>
                                                            </td>
                                                        </tr>

                                                    <?php endforeach; ?>

                                                    </tbody>

                                                </table>

                                            <?php else: ?>

                                                <p class="empty-data">
                                                    Detail barang tidak tersedia.
                                                </p>

                                            <?php endif; ?>

                                        </div>

                                    </details>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-data">
                        Belum ada penjualan langsung pada periode ini.
                    </div>

                <?php endif; ?>

            </div>

        </details>

    </div>

    <!-- RIWAYAT PESANAN ONLINE -->
    <div class="section-card">

        <div class="section-header">
            <div>
                <h3>Riwayat Pesanan Online</h3>
                <p>Pesanan pelanggan yang telah selesai</p>
            </div>
        </div>

        <details class="history-details">

            <summary>

                <span class="summary-left">
                    <i class="fa-solid fa-cart-shopping"></i>
                    Lihat Riwayat Pesanan Online
                </span>

                <span class="summary-count">
                    <?= count($dataPesanan) ?> pesanan
                    &nbsp;
                    <i class="fa-solid fa-chevron-down"></i>
                </span>

            </summary>

            <div class="history-content">

                <?php if ($dataPesanan): ?>

                    <table class="data-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>ID Pesanan</th>
                                <th>Tanggal</th>
                                <th>Pelanggan</th>
                                <th>Metode Pembayaran</th>
                                <th>Total</th>
                                <th>HPP</th>
                                <th>Detail</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($dataPesanan as $i => $p): ?>

                            <tr>

                                <td><?= $i + 1 ?></td>

                                <td>#<?= (int) $p['id_pesanan'] ?></td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($p['tanggal_pesanan'])
                                    )) ?>
                                </td>

                                <td><?= e($p['nama_pelanggan'] ?? '-') ?></td>

                                <td>
                                    <?= e($p['metode_pembayaran'] ?: '-') ?>
                                </td>

                                <td><?= rupiah($p['total_harga']) ?></td>

                                <td><?= rupiah($p['hpp']) ?></td>

                                <td>

                                    <details>

                                        <summary>Lihat barang</summary>

                                        <div class="detail-items">

                                            <?php
                                            $detailBarang = $detailPesanan[
                                                (int) $p['id_pesanan']
                                            ] ?? [];
                                            ?>

                                            <?php if ($detailBarang): ?>

                                                <table>

                                                    <thead>
                                                        <tr>
                                                            <th>Nama Barang</th>
                                                            <th>Jumlah</th>
                                                            <th>Harga</th>
                                                            <th>Subtotal</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>

                                                    <?php foreach ($detailBarang as $d): ?>

                                                        <tr>
                                                            <td>
                                                                <?= e($d['nama_barang'] ?? '-') ?>
                                                            </td>

                                                            <td>
                                                                <?= (int) $d['jumlah'] ?>
                                                            </td>

                                                            <td>
                                                                <?= rupiah($d['harga'] ?? 0) ?>
                                                            </td>

                                                            <td>
                                                                <?= rupiah($d['subtotal']) ?>
                                                            </td>
                                                        </tr>

                                                    <?php endforeach; ?>

                                                    </tbody>

                                                </table>

                                            <?php else: ?>

                                                <p class="empty-data">
                                                    Detail barang tidak tersedia.
                                                </p>

                                            <?php endif; ?>

                                        </div>

                                    </details>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-data">
                        Belum ada pesanan online yang selesai pada periode ini.
                    </div>

                <?php endif; ?>

            </div>

        </details>

    </div>

    <!-- RIWAYAT PENGELUARAN -->
    <div class="section-card">

        <div class="section-header">
            <div>
                <h3>Riwayat Pengeluaran</h3>
                <p>Daftar pengeluaran operasional toko</p>
            </div>
        </div>

        <details class="history-details">

            <summary>

                <span class="summary-left">
                    <i class="fa-solid fa-money-bill-transfer"></i>
                    Lihat Riwayat Pengeluaran
                </span>

                <span class="summary-count">
                    <?= count($dataPengeluaran) ?> pengeluaran
                    &nbsp;
                    <i class="fa-solid fa-chevron-down"></i>
                </span>

            </summary>

            <div class="history-content">

                <?php if ($dataPengeluaran): ?>

                    <table class="data-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Tanggal</th>
                                <th>Keterangan</th>
                                <th>Jumlah</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($dataPengeluaran as $i => $p): ?>

                            <tr>

                                <td><?= $i + 1 ?></td>

                                <td>
                                    <?= e(date(
                                        'd/m/Y',
                                        strtotime($p['tanggal_pengeluaran'])
                                    )) ?>
                                </td>

                                <td><?= e($p['keterangan']) ?></td>

                                <td><?= rupiah($p['jumlah']) ?></td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-data">
                        Belum ada pengeluaran pada periode ini.
                    </div>

                <?php endif; ?>

            </div>

        </details>

    </div>

    <p class="note">
        Catatan: Perhitungan HPP menggunakan harga beli barang yang tersimpan
        saat ini, bukan harga beli historis ketika barang dijual.
        Karena itu, nilai laba merupakan estimasi berdasarkan data harga beli
        yang tersedia.
    </p>

</main>

<script>
// =====================================================
// DRAWER MENU
// =====================================================
const drawer = document.getElementById('drawer');
const menuOverlay = document.getElementById('menuOverlay');
const menuButton = document.getElementById('menuButton');

function openMenu() {
    drawer.classList.add('show');
    menuOverlay.classList.add('show');
    menuButton.setAttribute('aria-expanded', 'true');
}

function closeMenu() {
    drawer.classList.remove('show');
    menuOverlay.classList.remove('show');
    menuButton.setAttribute('aria-expanded', 'false');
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
