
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
function returAdminE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function returAdminRupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function returAdminTanggal($tanggal, bool $denganWaktu = true): string
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime((string) $tanggal);

    if ($timestamp === false) {
        return '-';
    }

    return date($denganWaktu ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
}

function returAdminStatusLabel($status): string
{
    $labels = [
        'menunggu'  => 'Menunggu',
        'disetujui' => 'Disetujui',
        'diproses'  => 'Diproses',
        'ditolak'   => 'Ditolak',
        'selesai'   => 'Selesai',
    ];

    $status = (string) $status;

    return $labels[$status] ?? ucfirst($status);
}

function returAdminStatusClass($status): string
{
    $classes = [
        'menunggu'  => 'status-menunggu',
        'disetujui' => 'status-disetujui',
        'diproses'  => 'status-diproses',
        'ditolak'   => 'status-ditolak',
        'selesai'   => 'status-selesai',
    ];

    return $classes[(string) $status] ?? 'status-default';
}

function returAdminJenisLabel($jenis): string
{
    return $jenis === 'uang' ? 'Retur Uang' : 'Retur Barang';
}

function returAdminMetodeLabel($metode): string
{
    $labels = [
        'gopay'         => 'GoPay',
        'dana'          => 'DANA',
        'transfer_bank' => 'Transfer Bank',
    ];

    $metode = (string) $metode;

    return $labels[$metode] ?? ($metode !== '' ? $metode : '-');
}

function returAdminBuktiUrl($path): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return '';
    }

    $filename = basename(str_replace('\\', '/', $path));

    if (
        $filename === '' ||
        !preg_match('/^[a-zA-Z0-9._-]+\.(jpg|jpeg|png|webp)$/i', $filename)
    ) {
        return '';
    }

    $absolutePath = __DIR__ . '/../uploads/retur/' . $filename;

    if (!is_file($absolutePath)) {
        return '';
    }

    return '../uploads/retur/' . rawurlencode($filename);
}

function returAdminGambarBarangUrl($path): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return '';
    }

    $filename = basename(str_replace('\\', '/', $path));

    if (
        $filename === '' ||
        !preg_match('/^[a-zA-Z0-9._-]+\.(jpg|jpeg|png|webp)$/i', $filename)
    ) {
        return '';
    }

    $absolutePath = __DIR__ . '/../uploads/' . $filename;

    if (!is_file($absolutePath)) {
        return '';
    }

    return '../uploads/' . rawurlencode($filename);
}

/**
 * Menjalankan SELECT menggunakan prepared statement.
 */
function returAdminQuery(
    mysqli $conn,
    string $sql,
    string $types = '',
    array $params = []
): array {
    if (strlen($types) !== count($params)) {
        throw new RuntimeException('Jumlah parameter query tidak sesuai.');
    }

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query retur.');
    }

    try {
        if ($types !== '') {
            $bindParams = [$types];

            foreach ($params as $key => &$value) {
                $bindParams[] = &$value;
            }

            unset($value);

            if (!call_user_func_array([$stmt, 'bind_param'], $bindParams)) {
                throw new RuntimeException('Gagal mengikat parameter query retur.');
            }
        }

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException('Gagal menjalankan query retur.');
        }

        $result = mysqli_stmt_get_result($stmt);

        if ($result === false) {
            throw new RuntimeException('Gagal mengambil hasil query retur.');
        }

        return mysqli_fetch_all($result, MYSQLI_ASSOC);

    } finally {
        mysqli_stmt_close($stmt);
    }
}

// =====================================================
// FILTER STATUS
// =====================================================
$statusInput = $_GET['status'] ?? '';

$statusFilter = is_string($statusInput)
    ? trim($statusInput)
    : '';

$statusDiizinkan = [
    '',
    'menunggu',
    'disetujui',
    'diproses',
    'ditolak',
    'selesai',
];

if (!in_array($statusFilter, $statusDiizinkan, true)) {
    $statusFilter = '';
}

// =====================================================
// INISIALISASI DATA
// =====================================================
$dataRetur = [];
$detailRetur = [];

$statistik = [
    'total'      => 0,
    'menunggu'   => 0,
    'disetujui'  => 0,
    'diproses'   => 0,
    'ditolak'    => 0,
    'selesai'    => 0,
];

$totalRefundSemua = 0;
$pesanError = '';

// =====================================================
// AMBIL DATA RETUR
// =====================================================
try {
    // Statistik seluruh pengajuan, tidak terpengaruh filter.
    $sqlStatistik = "
        SELECT
            status,
            COUNT(*) AS jumlah
        FROM retur
        GROUP BY status
    ";

    $hasilStatistik = returAdminQuery($conn, $sqlStatistik);

    foreach ($hasilStatistik as $row) {
        $status = (string) ($row['status'] ?? '');
        $jumlah = (int) ($row['jumlah'] ?? 0);

        if (array_key_exists($status, $statistik)) {
            $statistik[$status] = $jumlah;
        }

        $statistik['total'] += $jumlah;
    }

    // =================================================
    // DAFTAR RETUR
    // =================================================
    $sqlRetur = "
        SELECT
            r.id_retur,
            r.id_pesanan,
            r.id_user,
            r.jenis_retur,
            r.metode_pengembalian,
            r.nomor_pengembalian,
            r.nama_pemilik,
            r.nama_bank,
            r.alasan,
            r.keterangan,
            r.bukti_retur,
            r.status,
            r.tanggal_pengajuan,
            r.tanggal_diproses,
            r.catatan_kasir,

            p.total_harga,
            p.tanggal_pesanan,
            p.alamat_pengiriman,
            p.status AS status_pesanan,

            u.nama,
            u.email

        FROM retur r

        INNER JOIN pesanan p
            ON r.id_pesanan = p.id_pesanan

        INNER JOIN users u
            ON r.id_user = u.id_user
    ";

    if ($statusFilter !== '') {
        $sqlRetur .= " WHERE r.status = ? ";
    }

    $sqlRetur .= " ORDER BY r.id_retur DESC ";

    if ($statusFilter !== '') {
        $dataRetur = returAdminQuery(
            $conn,
            $sqlRetur,
            's',
            [$statusFilter]
        );
    } else {
        $dataRetur = returAdminQuery($conn, $sqlRetur);
    }

    // =================================================
    // AMBIL DETAIL BARANG RETUR SECARA BATCH
    // =================================================
    $idsRetur = [];

    foreach ($dataRetur as $row) {
        $id = (int) ($row['id_retur'] ?? 0);

        if ($id > 0) {
            $idsRetur[] = $id;
        }
    }

    $idsRetur = array_values(array_unique($idsRetur));

    if (!empty($idsRetur)) {
        $placeholder = implode(
            ',',
            array_fill(0, count($idsRetur), '?')
        );

        $sqlDetail = "
            SELECT
                dr.id_retur,
                dr.id_detail,
                dr.jumlah_retur,
                dr.harga_satuan,
                dr.subtotal AS subtotal_refund,

                dp.id_pesanan,
                dp.jumlah AS jumlah_dibeli,

                b.nama_barang,
                b.satuan,
                b.gambar

            FROM detail_retur dr

            INNER JOIN retur r
                ON dr.id_retur = r.id_retur

            INNER JOIN detail_pesanan dp
                ON dr.id_detail = dp.id_detail
                AND dp.id_pesanan = r.id_pesanan

            LEFT JOIN barang b
                ON dp.id_barang = b.id_barang

            WHERE dr.id_retur IN ($placeholder)

            ORDER BY dr.id_retur DESC, dr.id_detail ASC
        ";

        $hasilDetail = returAdminQuery(
            $conn,
            $sqlDetail,
            str_repeat('i', count($idsRetur)),
            $idsRetur
        );

        foreach ($hasilDetail as $detail) {
            $idRetur = (int) $detail['id_retur'];

            if (!isset($detailRetur[$idRetur])) {
                $detailRetur[$idRetur] = [
                    'items' => [],
                    'total_refund' => 0,
                ];
            }

            $detailRetur[$idRetur]['items'][] = $detail;

            $detailRetur[$idRetur]['total_refund'] +=
                (float) $detail['subtotal_refund'];
        }
    }

    // =================================================
    // TOTAL REFUND SESUAI FILTER DAFTAR
    // =================================================
    foreach ($dataRetur as $row) {
        $idRetur = (int) $row['id_retur'];

        $totalRefundSemua +=
            (float) ($detailRetur[$idRetur]['total_refund'] ?? 0);
    }

} catch (Throwable $e) {
    error_log('[ADMIN RETUR] ' . $e->getMessage());

    $dataRetur = [];
    $detailRetur = [];
    $totalRefundSemua = 0;

    $pesanError = 'Data retur belum dapat dimuat. Silakan periksa koneksi database atau hubungi administrator.';
}

// =====================================================
// DATA TAMPILAN
// =====================================================
$inisial = strtoupper(substr((string) $namaUser, 0, 1));
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Retur - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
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
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 12px;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #d64b4b;
    text-align: left;
    font-family: inherit;
    font-size: 13px;
    cursor: pointer;
    transition: .2s;
}

.logout-button:hover {
    background: #fff1f1;
}

.logout-button i {
    width: 19px;
    text-align: center;
}

/* =====================================================
   MAIN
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
    margin-bottom: 7px;
}

.page-header p {
    color: #8493a5;
    font-size: 13px;
}

/* =====================================================
   ALERT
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
   STATISTIK
===================================================== */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 19px;
}

.stat-card {
    min-height: 96px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(25, 55, 90, .035);
}

.stat-icon {
    width: 41px;
    height: 41px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    font-size: 16px;
}

.icon-blue {
    background: #eaf4ff;
    color: #0879e8;
}

.icon-orange {
    background: #fff3e6;
    color: #e58b28;
}

.icon-purple {
    background: #f1eaff;
    color: #8457cf;
}

.icon-green {
    background: #e8f7ef;
    color: #19965a;
}

.stat-info {
    min-width: 0;
}

.stat-info small {
    display: block;
    margin-bottom: 6px;
    color: #8796a8;
    font-size: 11px;
}

.stat-info strong {
    display: block;
    color: #203d5c;
    font-size: 18px;
    overflow-wrap: anywhere;
}

/* =====================================================
   SECTION CARD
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
    margin-bottom: 16px;
}

.section-header h3 {
    color: #203d5c;
    font-size: 14px;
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

.filter-group select {
    height: 38px;
    min-width: 210px;
    padding: 0 11px;
    border: 1px solid #dfe6ee;
    border-radius: 8px;
    outline: none;
    color: #34485e;
    background: #fff;
    font-size: 12px;
}

.filter-group select:focus {
    border-color: #0879e8;
}

.btn-filter,
.btn-reset {
    height: 38px;
    padding: 0 15px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border-radius: 8px;
    font-size: 12px;
    cursor: pointer;
    text-decoration: none;
}

.btn-filter {
    border: 0;
    background: #0879e8;
    color: #fff;
}

.btn-filter:hover {
    background: #0867c4;
}

.btn-reset {
    border: 1px solid #dfe6ee;
    background: #fff;
    color: #64778b;
}

.btn-reset:hover {
    background: #f5f8fc;
}

/* =====================================================
   STATUS
===================================================== */
.status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-menunggu {
    background: #fff4df;
    color: #c78319;
}

.status-disetujui {
    background: #e8f2ff;
    color: #2875c7;
}

.status-diproses {
    background: #f0eaff;
    color: #8154c4;
}

.status-ditolak {
    background: #ffeded;
    color: #cb4545;
}

.status-selesai {
    background: #e5f7ed;
    color: #18864f;
}

.status-default {
    background: #eef1f5;
    color: #68798b;
}

/* =====================================================
   TABLE
===================================================== */
.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.return-table {
    width: 100%;
    min-width: 820px;
    border-collapse: collapse;
}

.return-table th {
    padding: 12px 13px;
    background: #f5f8fc;
    color: #748398;
    font-size: 10px;
    font-weight: 700;
    text-align: left;
    white-space: nowrap;
    border-bottom: 1px solid #e8edf3;
}

.return-table td {
    padding: 13px;
    border-bottom: 1px solid #edf0f5;
    color: #52657a;
    font-size: 11px;
    vertical-align: middle;
}

.return-table tbody tr:hover {
    background: #fbfdff;
}

.return-table tbody tr:last-child td {
    border-bottom: none;
}

.return-id {
    color: #203d5c;
    font-weight: 700;
}

.customer-name {
    display: block;
    color: #344b63;
    font-weight: 700;
    margin-bottom: 4px;
}

.customer-email {
    color: #98a5b3;
    font-size: 10px;
}

.order-number {
    color: #52657a;
    font-weight: 600;
}

.type-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border-radius: 20px;
    background: #edf5ff;
    color: #2875c7;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.refund-value {
    color: #0879e8;
    font-weight: 700;
    white-space: nowrap;
}

.btn-detail {
    min-height: 33px;
    padding: 0 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid #cfe3fb;
    border-radius: 7px;
    background: #f0f7ff;
    color: #0879e8;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: .2s;
}

.btn-detail:hover {
    background: #0879e8;
    color: #fff;
    border-color: #0879e8;
}

.empty-data {
    padding: 32px 12px;
    text-align: center;
    color: #98a5b3;
    font-size: 12px;
}

.empty-data i {
    display: block;
    margin-bottom: 10px;
    font-size: 25px;
    color: #b7c3d0;
}

.page-note {
    margin-top: 8px;
    color: #98a5b3;
    font-size: 10px;
    line-height: 1.6;
}

/* =====================================================
   DETAIL MODAL
===================================================== */
.detail-modal {
    width: min(850px, calc(100% - 30px));
    max-width: 850px;
    max-height: 88vh;
    padding: 0;
    margin: auto;
    border: 0;
    border-radius: 14px;
    background: #fff;
    color: #24364b;
    box-shadow: 0 20px 65px rgba(15, 35, 60, .25);
    overflow: hidden;
}

.detail-modal::backdrop {
    background: rgba(15, 30, 48, .58);
    backdrop-filter: blur(2px);
}

.modal-header {
    position: sticky;
    top: 0;
    z-index: 2;
    padding: 17px 21px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-bottom: 1px solid #e9eef4;
    background: #fff;
}

.modal-header h2 {
    color: #173b63;
    font-size: 17px;
}

.modal-header p {
    margin-top: 5px;
    color: #8a99a9;
    font-size: 11px;
}

.modal-close {
    width: 34px;
    height: 34px;
    flex-shrink: 0;
    border: 0;
    border-radius: 8px;
    background: #f1f4f8;
    color: #64778b;
    cursor: pointer;
    font-size: 15px;
}

.modal-close:hover {
    background: #ffecec;
    color: #d64b4b;
}

.modal-body {
    max-height: calc(88vh - 75px);
    overflow-y: auto;
    padding: 20px;
}

.modal-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 15px;
    margin-bottom: 16px;
    border: 1px solid #e6edf5;
    border-radius: 10px;
    background: #fbfcfe;
}

.modal-summary small {
    display: block;
    margin-bottom: 5px;
    color: #8a99a9;
    font-size: 10px;
}

.modal-summary strong {
    color: #203d5c;
    font-size: 14px;
}

.modal-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
    margin-bottom: 14px;
}

.modal-box {
    min-width: 0;
    padding: 14px;
    border: 1px solid #e9eef4;
    border-radius: 10px;
    background: #fff;
}

.modal-box.full {
    grid-column: 1 / -1;
}

.modal-box h3 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 11px;
    color: #29435e;
    font-size: 12px;
}

.modal-box h3 i {
    color: #0879e8;
}

.modal-info-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 0;
    border-bottom: 1px solid #f0f2f6;
    font-size: 11px;
}

.modal-info-row:last-child {
    border-bottom: none;
}

.modal-info-row span:first-child {
    color: #8a99a9;
    flex-shrink: 0;
}

.modal-info-row span:last-child {
    color: #52657a;
    text-align: right;
    overflow-wrap: anywhere;
}

.modal-text {
    color: #52657a;
    font-size: 11px;
    line-height: 1.7;
    overflow-wrap: anywhere;
    white-space: pre-line;
}

.modal-text + .modal-text {
    margin-top: 8px;
}

.detail-items-table {
    width: 100%;
    min-width: 590px;
    border-collapse: collapse;
}

.detail-items-table th {
    padding: 10px;
    background: #f5f8fc;
    color: #748398;
    font-size: 10px;
    text-align: left;
    white-space: nowrap;
}

.detail-items-table td {
    padding: 10px;
    border-bottom: 1px solid #edf0f5;
    color: #52657a;
    font-size: 11px;
    vertical-align: middle;
}

.detail-items-table tr:last-child td {
    border-bottom: none;
}

.product-cell {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 150px;
}

.product-image,
.product-placeholder {
    width: 36px;
    height: 36px;
    flex-shrink: 0;
    border: 1px solid #e5ebf2;
    border-radius: 7px;
    background: #f5f8fc;
}

.product-image {
    object-fit: cover;
}

.product-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #a0adba;
}

.product-name {
    color: #344b63;
    font-weight: 600;
}

.refund-total {
    margin-top: 12px;
    padding: 13px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-radius: 9px;
    background: #eaf4ff;
}

.refund-total span {
    color: #526d89;
    font-size: 11px;
}

.refund-total strong {
    color: #0879e8;
    font-size: 15px;
    white-space: nowrap;
}

.proof-link {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #0879e8;
    text-decoration: none;
    font-size: 11px;
    font-weight: 600;
}

.proof-link:hover {
    text-decoration: underline;
}

.proof-image {
    display: block;
    max-width: 220px;
    max-height: 190px;
    margin-top: 10px;
    object-fit: contain;
    border: 1px solid #e5ebf2;
    border-radius: 8px;
    background: #f5f8fc;
}

.no-proof {
    color: #98a5b3;
    font-size: 11px;
}

/* =====================================================
   RESPONSIVE
===================================================== */
@media (max-width: 1000px) {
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

    .stat-card {
        min-height: 90px;
        padding: 12px;
        gap: 9px;
    }

    .stat-icon {
        width: 36px;
        height: 36px;
        font-size: 14px;
    }

    .stat-info strong {
        font-size: 15px;
    }

    .section-card {
        padding: 15px;
    }

    .modal-body {
        padding: 14px;
    }
}

@media (max-width: 520px) {
    .brand-text small {
        display: none;
    }

    .topbar-user span {
        display: none;
    }

    .page-header h1 {
        font-size: 21px;
    }

    .stat-grid {
        gap: 10px;
    }

    .stat-card {
        align-items: flex-start;
        flex-direction: column;
        min-height: 105px;
    }

    .filter-form {
        align-items: stretch;
    }

    .filter-group,
    .filter-group select,
    .btn-filter,
    .btn-reset {
        width: 100%;
    }

    .modal-grid {
        grid-template-columns: 1fr;
    }

    .modal-box.full {
        grid-column: auto;
    }

    .modal-header {
        padding: 14px;
    }

    .modal-header h2 {
        font-size: 15px;
    }

    .refund-total strong {
        font-size: 13px;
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
        <div class="user-avatar"><?= returAdminE($inisial) ?></div>

        <div>
            <strong><?= returAdminE($namaUser) ?></strong>
            <small><?= returAdminE(ucfirst($role)) ?></small>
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

        <a href="retur.php" class="menu-link active" aria-current="page">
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

        <a href="profil.php" class="menu-link">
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
            onsubmit="return confirm('Yakin ingin keluar?');"
        >
            <?= csrf_field(); ?>

            <button type="submit" class="logout-button">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Keluar</span>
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
        <div class="user-avatar"><?= returAdminE($inisial) ?></div>
        <span>Halo, <?= returAdminE($namaUser) ?></span>
    </div>

</header>

<!-- =====================================================
     MAIN CONTENT
===================================================== -->
<main class="main">

    <div class="page-header">
        <div>
            <h1>Manajemen Retur</h1>
            <p>Monitoring pengajuan retur barang dan pengembalian dana pelanggan.</p>
        </div>
    </div>

    <?php if ($pesanError !== ''): ?>
        <div class="alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= returAdminE($pesanError) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <div class="stat-grid">

        <div class="stat-card">
            <div class="stat-icon icon-blue">
                <i class="fa-solid fa-rotate"></i>
            </div>

            <div class="stat-info">
                <small>Total Pengajuan Retur</small>
                <strong><?= number_format($statistik['total'], 0, ',', '.') ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-orange">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div class="stat-info">
                <small>Menunggu</small>
                <strong><?= number_format($statistik['menunggu'], 0, ',', '.') ?></strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-purple">
                <i class="fa-solid fa-gears"></i>
            </div>

            <div class="stat-info">
                <small>Sedang Diproses</small>
                <strong>
                    <?= number_format(
                        $statistik['disetujui'] + $statistik['diproses'],
                        0,
                        ',',
                        '.'
                    ) ?>
                </strong>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-green">
                <i class="fa-solid fa-money-bill-wave"></i>
            </div>

            <div class="stat-info">
                <small>Total Refund pada Daftar</small>
                <strong><?= returAdminRupiah($totalRefundSemua) ?></strong>
            </div>
        </div>

    </div>

    <!-- FILTER -->
    <section class="section-card">

        <div class="section-header">
            <div>
                <h3>Filter Pengajuan Retur</h3>
                <p>Pilih status untuk menyaring daftar pengajuan.</p>
            </div>
        </div>

        <form method="GET" class="filter-form">

            <div class="filter-group">
                <label for="status">Status Retur</label>

                <select name="status" id="status">
                    <option value="" <?= $statusFilter === '' ? 'selected' : '' ?>>
                        Semua Status
                    </option>

                    <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : '' ?>>
                        Menunggu
                    </option>

                    <option value="disetujui" <?= $statusFilter === 'disetujui' ? 'selected' : '' ?>>
                        Disetujui
                    </option>

                    <option value="diproses" <?= $statusFilter === 'diproses' ? 'selected' : '' ?>>
                        Diproses
                    </option>

                    <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : '' ?>>
                        Ditolak
                    </option>

                    <option value="selesai" <?= $statusFilter === 'selesai' ? 'selected' : '' ?>>
                        Selesai
                    </option>
                </select>
            </div>

            <button type="submit" class="btn-filter">
                <i class="fa-solid fa-filter"></i>
                Tampilkan
            </button>

            <?php if ($statusFilter !== ''): ?>
                <a href="retur.php" class="btn-reset">
                    <i class="fa-solid fa-rotate-left"></i>
                    Reset Filter
                </a>
            <?php endif; ?>

        </form>

    </section>

    <!-- DAFTAR RETUR -->
    <section class="section-card">

        <div class="section-header">
            <div>
                <h3>Daftar Pengajuan Retur</h3>

                <p>
                    <?= count($dataRetur) ?> pengajuan ditampilkan
                    <?php if ($statusFilter !== ''): ?>
                        dengan status <?= returAdminE(returAdminStatusLabel($statusFilter)) ?>.
                    <?php else: ?>
                        dari seluruh status.
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <?php if (!$pesanError && !empty($dataRetur)): ?>

            <div class="table-wrap">

                <table class="return-table">

                    <thead>
                        <tr>
                            <th>ID Retur</th>
                            <th>Pelanggan</th>
                            <th>Pesanan</th>
                            <th>Tanggal Pengajuan</th>
                            <th>Jenis</th>
                            <th>Refund</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($dataRetur as $retur): ?>

                            <?php
                            $idRetur = (int) $retur['id_retur'];

                            $detailData = $detailRetur[$idRetur] ?? [
                                'items' => [],
                                'total_refund' => 0,
                            ];

                            $items = $detailData['items'];
                            $totalRefund = (float) $detailData['total_refund'];

                            $buktiUrl = returAdminBuktiUrl(
                                $retur['bukti_retur'] ?? ''
                            );

                            $templateId = 'detail-retur-' . $idRetur;
                            ?>

                            <tr>
                                <td>
                                    <span class="return-id">#<?= $idRetur ?></span>
                                </td>

                                <td>
                                    <span class="customer-name">
                                        <?= returAdminE($retur['nama'] ?? '-') ?>
                                    </span>

                                    <span class="customer-email">
                                        <?= returAdminE($retur['email'] ?? '-') ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="order-number">
                                        #<?= (int) $retur['id_pesanan'] ?>
                                    </span>
                                </td>

                                <td>
                                    <?= returAdminE(
                                        returAdminTanggal($retur['tanggal_pengajuan'])
                                    ) ?>
                                </td>

                                <td>
                                    <span class="type-badge">
                                        <?= returAdminE(
                                            returAdminJenisLabel($retur['jenis_retur'])
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="refund-value">
                                        <?= returAdminRupiah($totalRefund) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="status-badge <?= returAdminStatusClass($retur['status']) ?>">
                                        <?= returAdminE(
                                            returAdminStatusLabel($retur['status'])
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="btn-detail"
                                        onclick="openDetail('<?= returAdminE($templateId) ?>')"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                        Lihat Detail
                                    </button>
                                </td>
                            </tr>

                            <!-- TEMPLATE DETAIL UNTUK MODAL -->
                            <template id="<?= returAdminE($templateId) ?>">

                                <div class="modal-summary">
                                    <div>
                                        <small>Nomor Pengajuan</small>
                                        <strong>#<?= $idRetur ?></strong>
                                    </div>

                                    <div>
                                        <small>Nomor Pesanan</small>
                                        <strong>#<?= (int) $retur['id_pesanan'] ?></strong>
                                    </div>

                                    <div>
                                        <small>Status Retur</small>
                                        <span class="status-badge <?= returAdminStatusClass($retur['status']) ?>">
                                            <?= returAdminE(
                                                returAdminStatusLabel($retur['status'])
                                            ) ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="modal-grid">

                                    <!-- INFORMASI PELANGGAN -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-user"></i>
                                            Informasi Pelanggan
                                        </h3>

                                        <div class="modal-info-row">
                                            <span>Nama</span>
                                            <span><?= returAdminE($retur['nama'] ?? '-') ?></span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Email</span>
                                            <span><?= returAdminE($retur['email'] ?? '-') ?></span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>ID Pelanggan</span>
                                            <span><?= (int) $retur['id_user'] ?></span>
                                        </div>
                                    </div>

                                    <!-- INFORMASI PESANAN -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-receipt"></i>
                                            Informasi Pesanan
                                        </h3>

                                        <div class="modal-info-row">
                                            <span>Tanggal Pesanan</span>
                                            <span>
                                                <?= returAdminE(
                                                    returAdminTanggal($retur['tanggal_pesanan'])
                                                ) ?>
                                            </span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Status Pesanan</span>
                                            <span>
                                                <?= returAdminE(
                                                    ucfirst((string) ($retur['status_pesanan'] ?? '-'))
                                                ) ?>
                                            </span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Total Pesanan</span>
                                            <span>
                                                <?= returAdminRupiah($retur['total_harga']) ?>
                                            </span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Alamat Pengiriman</span>
                                            <span>
                                                <?= returAdminE($retur['alamat_pengiriman'] ?? '-') ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- INFORMASI PENGAJUAN -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-clipboard-list"></i>
                                            Informasi Pengajuan
                                        </h3>

                                        <div class="modal-info-row">
                                            <span>Jenis Retur</span>
                                            <span>
                                                <?= returAdminE(
                                                    returAdminJenisLabel($retur['jenis_retur'])
                                                ) ?>
                                            </span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Tanggal Pengajuan</span>
                                            <span>
                                                <?= returAdminE(
                                                    returAdminTanggal($retur['tanggal_pengajuan'])
                                                ) ?>
                                            </span>
                                        </div>

                                        <div class="modal-info-row">
                                            <span>Tanggal Diproses</span>
                                            <span>
                                                <?= returAdminE(
                                                    returAdminTanggal($retur['tanggal_diproses'])
                                                ) ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- INFORMASI PENGEMBALIAN -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-building-columns"></i>
                                            Informasi Pengembalian
                                        </h3>

                                        <?php if (($retur['jenis_retur'] ?? '') === 'uang'): ?>

                                            <div class="modal-info-row">
                                                <span>Metode</span>
                                                <span>
                                                    <?= returAdminE(
                                                        returAdminMetodeLabel(
                                                            $retur['metode_pengembalian'] ?? ''
                                                        )
                                                    ) ?>
                                                </span>
                                            </div>

                                            <div class="modal-info-row">
                                                <span>Nomor Tujuan</span>
                                                <span>
                                                    <?= returAdminE(
                                                        $retur['nomor_pengembalian'] ?: '-'
                                                    ) ?>
                                                </span>
                                            </div>

                                            <div class="modal-info-row">
                                                <span>Nama Pemilik</span>
                                                <span>
                                                    <?= returAdminE(
                                                        $retur['nama_pemilik'] ?: '-'
                                                    ) ?>
                                                </span>
                                            </div>

                                            <?php if (!empty($retur['nama_bank'])): ?>
                                                <div class="modal-info-row">
                                                    <span>Nama Bank</span>
                                                    <span>
                                                        <?= returAdminE($retur['nama_bank']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>

                                        <?php else: ?>

                                            <p class="modal-text">
                                                Pengajuan ini merupakan retur barang.
                                                Informasi rekening pengembalian dana tidak diperlukan.
                                            </p>

                                        <?php endif; ?>
                                    </div>

                                    <!-- ALASAN DAN KETERANGAN -->
                                    <div class="modal-box full">
                                        <h3>
                                            <i class="fa-solid fa-comment-dots"></i>
                                            Alasan dan Keterangan Retur
                                        </h3>

                                        <p class="modal-text">
                                            <strong>Alasan:</strong><br>
                                            <?= nl2br(returAdminE($retur['alasan'] ?? '-')) ?>
                                        </p>

                                        <?php if (!empty($retur['keterangan'])): ?>
                                            <p class="modal-text">
                                                <strong>Keterangan pelanggan:</strong><br>
                                                <?= nl2br(returAdminE($retur['keterangan'])) ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                    <!-- DETAIL BARANG -->
                                    <div class="modal-box full">
                                        <h3>
                                            <i class="fa-solid fa-box-open"></i>
                                            Barang yang Diretur
                                        </h3>

                                        <?php if (!empty($items)): ?>

                                            <div class="table-wrap">
                                                <table class="detail-items-table">
                                                    <thead>
                                                        <tr>
                                                            <th>Produk</th>
                                                            <th>Jumlah Dibeli</th>
                                                            <th>Jumlah Diretur</th>
                                                            <th>Harga Satuan</th>
                                                            <th>Subtotal Refund</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>
                                                        <?php foreach ($items as $item): ?>

                                                            <?php
                                                            $gambarUrl = returAdminGambarBarangUrl(
                                                                $item['gambar'] ?? ''
                                                            );
                                                            ?>

                                                            <tr>
                                                                <td>
                                                                    <div class="product-cell">

                                                                        <?php if ($gambarUrl !== ''): ?>
                                                                            <img
                                                                                src="<?= returAdminE($gambarUrl) ?>"
                                                                                alt="<?= returAdminE($item['nama_barang'] ?? 'Produk') ?>"
                                                                                class="product-image"
                                                                                loading="lazy"
                                                                            >
                                                                        <?php else: ?>
                                                                            <div class="product-placeholder">
                                                                                <i class="fa-solid fa-image"></i>
                                                                            </div>
                                                                        <?php endif; ?>

                                                                        <span class="product-name">
                                                                            <?= returAdminE($item['nama_barang'] ?? 'Produk tidak tersedia') ?>
                                                                        </span>

                                                                    </div>
                                                                </td>

                                                                <td>
                                                                    <?= (int) $item['jumlah_dibeli'] ?>
                                                                    <?= returAdminE($item['satuan'] ?? '') ?>
                                                                </td>

                                                                <td>
                                                                    <strong>
                                                                        <?= (int) $item['jumlah_retur'] ?>
                                                                        <?= returAdminE($item['satuan'] ?? '') ?>
                                                                    </strong>
                                                                </td>

                                                                <td>
                                                                    <?= returAdminRupiah($item['harga_satuan']) ?>
                                                                </td>

                                                                <td>
                                                                    <?= returAdminRupiah($item['subtotal_refund']) ?>
                                                                </td>
                                                            </tr>

                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="refund-total">
                                                <span>Total Refund Berdasarkan Barang yang Diretur</span>
                                                <strong><?= returAdminRupiah($totalRefund) ?></strong>
                                            </div>

                                        <?php else: ?>

                                            <p class="no-proof">
                                                Detail barang retur tidak tersedia.
                                            </p>

                                        <?php endif; ?>
                                    </div>

                                    <!-- BUKTI RETUR -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-image"></i>
                                            Bukti Retur
                                        </h3>

                                        <?php if ($buktiUrl !== ''): ?>

                                            <a
                                                href="<?= returAdminE($buktiUrl) ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="proof-link"
                                            >
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                                Buka bukti retur
                                            </a>

                                            <a
                                                href="<?= returAdminE($buktiUrl) ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <img
                                                    src="<?= returAdminE($buktiUrl) ?>"
                                                    alt="Bukti pengajuan retur"
                                                    class="proof-image"
                                                    loading="lazy"
                                                >
                                            </a>

                                        <?php else: ?>

                                            <p class="no-proof">
                                                Bukti retur tidak tersedia atau file tidak ditemukan.
                                            </p>

                                        <?php endif; ?>
                                    </div>

                                    <!-- CATATAN KASIR -->
                                    <div class="modal-box">
                                        <h3>
                                            <i class="fa-solid fa-note-sticky"></i>
                                            Catatan Kasir
                                        </h3>

                                        <?php if (!empty($retur['catatan_kasir'])): ?>

                                            <p class="modal-text">
                                                <?= nl2br(returAdminE($retur['catatan_kasir'])) ?>
                                            </p>

                                        <?php else: ?>

                                            <p class="no-proof">
                                                Belum ada catatan dari kasir.
                                            </p>

                                        <?php endif; ?>
                                    </div>

                                </div>

                            </template>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php elseif (!$pesanError): ?>

            <div class="empty-data">
                <i class="fa-solid fa-inbox"></i>

                <?php if ($statusFilter !== ''): ?>
                    Tidak ada pengajuan retur dengan status
                    <?= returAdminE(returAdminStatusLabel($statusFilter)) ?>.
                <?php else: ?>
                    Belum ada pengajuan retur dari pelanggan.
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </section>

    <p class="page-note">
        Halaman ini hanya digunakan untuk memantau pengajuan retur.
        Perubahan status dan tindak lanjut pengajuan tetap dilakukan melalui
        halaman retur kasir. Nilai refund dihitung dari subtotal barang
        yang diajukan pada tabel detail retur.
    </p>

</main>

<!-- =====================================================
     MODAL DETAIL
===================================================== -->
<dialog class="detail-modal" id="detailModal" aria-labelledby="modalTitle">

    <div class="modal-header">
        <div>
            <h2 id="modalTitle">Detail Pengajuan Retur</h2>
            <p>Informasi lengkap pengajuan retur pelanggan.</p>
        </div>

        <button
            type="button"
            class="modal-close"
            onclick="closeDetail()"
            aria-label="Tutup detail"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <div class="modal-body" id="modalBody"></div>

</dialog>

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

// =====================================================
// MODAL DETAIL RETUR
// =====================================================
const detailModal = document.getElementById('detailModal');
const modalBody = document.getElementById('modalBody');

function openDetail(templateId) {
    const template = document.getElementById(templateId);

    if (!template) {
        return;
    }

    modalBody.replaceChildren(
        template.content.cloneNode(true)
    );

    if (typeof detailModal.showModal === 'function') {
        detailModal.showModal();
    } else {
        alert('Browser tidak mendukung tampilan detail ini.');
    }
}

function closeDetail() {
    if (detailModal.open) {
        detailModal.close();
    }
}

// Tutup modal jika pengguna mengklik area luar modal.
detailModal.addEventListener('click', function(event) {
    if (event.target === detailModal) {
        closeDetail();
    }
});

// Tutup drawer dengan tombol Escape.
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();
    }
});
</script>

</body>
</html>
