
<?php
date_default_timezone_set('Asia/Jakarta');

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


// ========================================
// AUTHENTICATION
// ========================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// ========================================
// HELPER FUNCTIONS
// ========================================
function e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($value): string
{
    return 'Rp' . number_format((float)$value, 0, ',', '.');
}

function crmTableExists(mysqli $conn, string $table): bool
{
    $allowedTables = [
        'users',
        'pesanan',
        'detail_pesanan'
    ];

    if (!in_array($table, $allowedTables, true)) {
        return false;
    }

    $tableSafe = mysqli_real_escape_string($conn, $table);

    $result = mysqli_query(
        $conn,
        "SHOW TABLES LIKE '{$tableSafe}'"
    );

    return $result && mysqli_num_rows($result) > 0;
}

function crmColumnExists(
    mysqli $conn,
    string $table,
    string $column
): bool {
    $allowed = [
        'pesanan' => [
            'id_pesanan',
            'id_user',
            'tanggal_pesanan',
            'total_harga',
            'status'
        ],
        'detail_pesanan' => [
            'id_pesanan',
            'jumlah'
        ],
        'users' => [
            'id_user',
            'nama',
            'email',
            'role'
        ]
    ];

    if (
        !isset($allowed[$table]) ||
        !in_array($column, $allowed[$table], true)
    ) {
        return false;
    }

    if (!crmTableExists($conn, $table)) {
        return false;
    }

    $tableSafe = str_replace('`', '``', $table);
    $columnSafe = mysqli_real_escape_string($conn, $column);

    $result = mysqli_query(
        $conn,
        "SHOW COLUMNS FROM `{$tableSafe}` LIKE '{$columnSafe}'"
    );

    return $result && mysqli_num_rows($result) > 0;
}

function crmPrepare(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Query CRM tidak dapat diproses.');
    }

    return $stmt;
}

function crmExecute(mysqli_stmt $stmt): void
{
    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException('Pengambilan data CRM gagal.');
    }
}

function crmDaysSince($date): ?int
{
    if (empty($date)) {
        return null;
    }

    $timestamp = strtotime((string)$date);

    if ($timestamp === false) {
        return null;
    }

    return max(
        0,
        (int)floor((time() - $timestamp) / 86400)
    );
}

function crmSegment(int $orders, ?int $days): string
{
    if ($orders >= 10) {
        return 'VIP';
    }

    if ($orders >= 5) {
        return 'Loyal';
    }

    if ($orders >= 1 && ($days === null || $days <= 90)) {
        return 'Potensial';
    }

    return 'Tidak Aktif';
}

function crmStatusClass($status): string
{
    $status = strtolower(trim((string)$status));

    $status = preg_replace(
        '/[^a-z0-9]+/',
        '-',
        $status
    );

    return 'status-' . trim($status, '-');
}

function crmFormatDate($date, bool $hasDate): string
{
    if (!$hasDate || empty($date)) {
        return '-';
    }

    $timestamp = strtotime((string)$date);

    if ($timestamp === false) {
        return '-';
    }

    return date('d/m/Y H:i', $timestamp);
}

// ========================================
// DATA AWAL
// ========================================
$nama_user = $_SESSION['nama'] ?? 'Admin';

$hasUsers = crmTableExists($conn, 'users');
$hasPesanan = crmTableExists($conn, 'pesanan');
$hasDetail = crmTableExists($conn, 'detail_pesanan');

$hasOrderDate = $hasPesanan
    && crmColumnExists($conn, 'pesanan', 'tanggal_pesanan');

$hasOrderTotal = $hasPesanan
    && crmColumnExists($conn, 'pesanan', 'total_harga');

$hasOrderStatus = $hasPesanan
    && crmColumnExists($conn, 'pesanan', 'status');

$hasOrderUser = $hasPesanan
    && crmColumnExists($conn, 'pesanan', 'id_user');

$hasOrderId = $hasPesanan
    && crmColumnExists($conn, 'pesanan', 'id_pesanan');

$hasDetailOrder = $hasDetail
    && crmColumnExists($conn, 'detail_pesanan', 'id_pesanan');

$hasDetailQty = $hasDetail
    && crmColumnExists($conn, 'detail_pesanan', 'jumlah');

$schemaReady = (
    $hasUsers &&
    $hasPesanan &&
    $hasOrderUser &&
    $hasOrderId &&
    $hasOrderTotal &&
    $hasOrderStatus
);

// ========================================
// FILTER DAN PARAMETER
// ========================================
$keyword = trim((string)($_GET['q'] ?? ''));
$keyword = mb_substr($keyword, 0, 100);

$segmentFilter = trim((string)($_GET['segment'] ?? ''));

$validSegments = [
    'VIP',
    'Loyal',
    'Potensial',
    'Tidak Aktif'
];

if (!in_array($segmentFilter, $validSegments, true)) {
    $segmentFilter = '';
}

$detailId = filter_input(
    INPUT_GET,
    'detail',
    FILTER_VALIDATE_INT
);

$detailId = $detailId !== false && $detailId !== null
    ? max(0, (int)$detailId)
    : 0;

// ========================================
// INISIALISASI DATA
// ========================================
$customers = [];
$filteredCustomers = [];

$customerStats = [
    'total' => 0,
    'active' => 0,
    'orders' => 0,
    'revenue' => 0,
    'new' => 0
];

$segmentCounts = [
    'VIP' => 0,
    'Loyal' => 0,
    'Potensial' => 0,
    'Tidak Aktif' => 0
];

$topCustomers = [];
$latestOrders = [];
$history = [];
$selectedCustomer = null;

$crmError = false;

// ========================================
// PENGOLAHAN DATA CRM
// ========================================
try {
    if (!$hasUsers) {
        throw new RuntimeException('Tabel pengguna tidak tersedia.');
    }

    // ========================================
    // AMBIL DATA PELANGGAN
    // ========================================
    if ($schemaReady) {
        $dateExpr = $hasOrderDate
            ? 'MAX(CASE WHEN p.status = \'selesai\' THEN p.tanggal_pesanan END)'
            : 'NULL';

        $countExpr = "
            COUNT(
                DISTINCT CASE
                    WHEN p.status = 'selesai'
                    THEN p.id_pesanan
                END
            )
        ";

        $totalExpr = "
            COALESCE(
                SUM(
                    CASE
                        WHEN p.status = 'selesai'
                        THEN p.total_harga
                        ELSE 0
                    END
                ),
                0
            )
        ";

        $sqlCustomers = "
            SELECT
                u.id_user,
                u.nama,
                u.email,
                {$countExpr} AS total_transaksi,
                {$totalExpr} AS total_belanja,
                {$dateExpr} AS transaksi_terakhir
            FROM users u
            LEFT JOIN pesanan p
                ON p.id_user = u.id_user
            WHERE u.role = 'pelanggan'
            GROUP BY
                u.id_user,
                u.nama,
                u.email
            ORDER BY
                total_belanja DESC,
                total_transaksi DESC,
                u.nama ASC
        ";

    } else {
        // Tetap tampilkan akun pelanggan meskipun
        // tabel atau kolom pesanan belum lengkap.
        $sqlCustomers = "
            SELECT
                id_user,
                nama,
                email,
                0 AS total_transaksi,
                0 AS total_belanja,
                NULL AS transaksi_terakhir
            FROM users
            WHERE role = 'pelanggan'
            ORDER BY nama ASC
        ";
    }

    $resultCustomers = mysqli_query($conn, $sqlCustomers);

    if (!$resultCustomers) {
        throw new RuntimeException('Data pelanggan gagal diambil.');
    }

    while ($row = mysqli_fetch_assoc($resultCustomers)) {
        $row['id_user'] = (int)$row['id_user'];
        $row['total_transaksi'] = (int)$row['total_transaksi'];
        $row['total_belanja'] = (float)$row['total_belanja'];

        $days = crmDaysSince($row['transaksi_terakhir']);

        $row['hari_sejak_transaksi'] = $days;
        $row['segment'] = crmSegment(
            $row['total_transaksi'],
            $days
        );

        $row['is_active'] = (
            $days !== null &&
            $days <= 90 &&
            $row['total_transaksi'] > 0
        );

        $customers[] = $row;
    }

    mysqli_free_result($resultCustomers);

    // ========================================
    // STATISTIK PELANGGAN
    // ========================================
    $customerStats['total'] = count($customers);

    foreach ($customers as $customer) {
        if ($customer['is_active']) {
            $customerStats['active']++;
        }

        $customerStats['orders'] += $customer['total_transaksi'];
        $customerStats['revenue'] += $customer['total_belanja'];

        if ($customer['total_transaksi'] === 0) {
            $customerStats['new']++;
        }

        $segmentCounts[$customer['segment']]++;
    }

    // ========================================
    // LIMA PELANGGAN TERATAS
    // ========================================
    $topCustomers = array_slice($customers, 0, 5);

    // ========================================
    // PENGATURAN JUMLAH ITEM PESANAN
    // ========================================
    $detailCountJoin = '';
    $itemCountExpr = '0 AS jumlah_item';

    if ($hasDetailOrder && $hasDetailQty) {
        $detailCountJoin = "
            LEFT JOIN (
                SELECT
                    id_pesanan,
                    SUM(jumlah) AS jumlah_item
                FROM detail_pesanan
                GROUP BY id_pesanan
            ) dp
                ON dp.id_pesanan = p.id_pesanan
        ";

        $itemCountExpr = 'COALESCE(dp.jumlah_item, 0) AS jumlah_item';
    }

    // ========================================
    // PESANAN PELANGGAN TERBARU
    // ========================================
    if ($schemaReady) {
        $dateSelect = $hasOrderDate
            ? 'p.tanggal_pesanan'
            : "'-' AS tanggal_pesanan";

        $orderBy = $hasOrderDate
            ? 'p.tanggal_pesanan DESC, p.id_pesanan DESC'
            : 'p.id_pesanan DESC';

        $sqlLatest = "
            SELECT
                p.id_pesanan,
                {$dateSelect},
                p.total_harga,
                p.status,
                u.nama,
                u.email,
                {$itemCountExpr}
            FROM pesanan p
            INNER JOIN users u
                ON u.id_user = p.id_user
            {$detailCountJoin}
            WHERE u.role = 'pelanggan'
            ORDER BY {$orderBy}
            LIMIT 5
        ";

        $resultLatest = mysqli_query($conn, $sqlLatest);

        if (!$resultLatest) {
            throw new RuntimeException('Pesanan terbaru gagal diambil.');
        }

        while ($row = mysqli_fetch_assoc($resultLatest)) {
            $latestOrders[] = $row;
        }

        mysqli_free_result($resultLatest);
    }

    // ========================================
    // DETAIL PELANGGAN
    // ========================================
    if ($detailId > 0) {
        $stmt = crmPrepare(
            $conn,
            "
            SELECT
                id_user,
                nama,
                email
            FROM users
            WHERE id_user = ?
                AND role = 'pelanggan'
            LIMIT 1
            "
        );

        mysqli_stmt_bind_param($stmt, 'i', $detailId);
        crmExecute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        $selectedCustomer = $result
            ? mysqli_fetch_assoc($result)
            : null;

        if ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);

        // ========================================
        // RIWAYAT PESANAN PELANGGAN
        // ========================================
        if ($selectedCustomer && $schemaReady) {
            $historyItemJoin = '';
            $historyItemExpr = '0 AS jumlah_item';

            if ($hasDetailOrder && $hasDetailQty) {
                $historyItemJoin = "
                    LEFT JOIN (
                        SELECT
                            id_pesanan,
                            SUM(jumlah) AS jumlah_item
                        FROM detail_pesanan
                        GROUP BY id_pesanan
                    ) dp
                        ON dp.id_pesanan = p.id_pesanan
                ";

                $historyItemExpr = 'COALESCE(dp.jumlah_item, 0) AS jumlah_item';
            }

            $dateHistory = $hasOrderDate
                ? 'p.tanggal_pesanan'
                : "'-' AS tanggal_pesanan";

            $historyOrderBy = $hasOrderDate
                ? 'p.tanggal_pesanan DESC, p.id_pesanan DESC'
                : 'p.id_pesanan DESC';

            $stmt = crmPrepare(
                $conn,
                "
                SELECT
                    p.id_pesanan,
                    {$dateHistory},
                    p.total_harga,
                    p.status,
                    {$historyItemExpr}
                FROM pesanan p
                {$historyItemJoin}
                WHERE p.id_user = ?
                ORDER BY {$historyOrderBy}
                "
            );

            mysqli_stmt_bind_param($stmt, 'i', $detailId);
            crmExecute($stmt);

            $result = mysqli_stmt_get_result($stmt);

            while ($result && ($row = mysqli_fetch_assoc($result))) {
                $history[] = $row;
            }

            if ($result) {
                mysqli_free_result($result);
            }

            mysqli_stmt_close($stmt);
        }
    }

} catch (Throwable $e) {
    $crmError = true;

    // Detail kesalahan hanya dicatat di server.
    error_log(
        '[CRM Pelanggan] ' . $e->getMessage()
    );
}

// ========================================
// FILTER DATA PELANGGAN
// ========================================
$filteredCustomers = array_values(
    array_filter(
        $customers,
        function ($customer) use ($keyword, $segmentFilter) {
            $matchKeyword = (
                $keyword === '' ||
                stripos((string)$customer['nama'], $keyword) !== false ||
                stripos((string)$customer['email'], $keyword) !== false
            );

            $matchSegment = (
                $segmentFilter === '' ||
                $customer['segment'] === $segmentFilter
            );

            return $matchKeyword && $matchSegment;
        }
    )
);

// ========================================
// RINGKASAN DETAIL PELANGGAN
// ========================================
$historyCompletedCount = 0;
$historyCompletedRevenue = 0;

foreach ($history as $item) {
    if (strtolower((string)$item['status']) === 'selesai') {
        $historyCompletedCount++;
        $historyCompletedRevenue += (float)$item['total_harga'];
    }
}

// ========================================
// URL FILTER DETAIL
// ========================================
$detailQuery = [];

if ($keyword !== '') {
    $detailQuery['q'] = $keyword;
}

if ($segmentFilter !== '') {
    $detailQuery['segment'] = $segmentFilter;
}

$detailQueryString = http_build_query($detailQuery);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CRM Pelanggan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, Helvetica, sans-serif;
        }

        body {
            background: #f5f7fb;
            color: #1e293b;
        }

        body.menu-open,
        body.modal-open {
            overflow: hidden;
        }

        button,
        input,
        select {
            font-family: inherit;
        }

        /* TOPBAR */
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
            gap: 14px;
        }

        .hamburger {
            width: 42px;
            height: 42px;
            border: 0;
            border-radius: 10px;
            background: #f1f5f9;
            color: #1e293b;
            font-size: 23px;
            cursor: pointer;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: #111827;
        }

        .brand-logo,
        .drawer-logo {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: #1677d2;
            overflow: hidden;
        }

        .brand-logo img,
        .drawer-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
        }

        .brand-text strong {
            font-size: 17px;
            font-weight: 800;
        }

        .brand-text span {
            font-size: 12px;
            color: #64748b;
            margin-top: 3px;
        }

        .top-user {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 6px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
        }

        .top-avatar,
        .drawer-avatar {
            border-radius: 50%;
            background: #e0efff;
            color: #1265a7;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .top-avatar {
            width: 38px;
            height: 38px;
        }

        .top-user-info,
        .drawer-user-info {
            display: flex;
            flex-direction: column;
        }

        .top-user-info strong {
            font-size: 14px;
        }

        .top-user-info span,
        .drawer-user-info span {
            font-size: 12px;
            color: #64748b;
            margin-top: 2px;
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
            border-radius: 0;
            background: transparent;
            flex-shrink: 0;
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
            font-size: 14px;
        }

        .drawer-user-info strong {
            font-size: 13px;
            font-weight: 700;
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
            font-weight: 400;
            transition: .2s;
            text-decoration: none;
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
            font-size: 13px;
            text-align: left;
            cursor: pointer;
        }

        .logout-link:hover {
            background: #fef2f2;
        }

        /* LAYOUT */
        .main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 22px 24px 36px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 15px;
            margin-bottom: 15px;
        }

        .page-header h1 {
            font-size: 27px;
            color: #102a43;
            margin-bottom: 7px;
        }

        .page-header p {
            font-size: 13px;
            color: #64748b;
            line-height: 1.5;
        }

        .eyebrow {
            font-size: 11px;
            color: #1677d2;
            font-weight: 800;
            letter-spacing: .8px;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        /* STATISTIK */
        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 11px;
            margin-bottom: 13px;
        }

        .stat-card,
        .panel {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 14px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, .035);
        }

        .stat-card {
            padding: 13px 15px;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 7px;
        }

        .stat-icon {
            width: 30px;
            height: 30px;
            border-radius: 10px;
            background: #eaf3ff;
            color: #1677d2;
            display: grid;
            place-items: center;
            font-size: 17px;
        }

        .stat-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 600;
        }

        .stat-number {
            font-size: 22px;
            font-weight: 800;
            color: #173b63;
            overflow-wrap: anywhere;
        }

        .stat-note {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 5px;
        }

        /* OVERVIEW */
        .overview-grid {
            display: grid;
            grid-template-columns: 1.15fr .85fr;
            gap: 13px;
            margin-bottom: 13px;
        }

        .panel {
            padding: 15px;
        }

        .panel-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 11px;
        }

        .panel-head h2 {
            font-size: 16px;
            color: #173b63;
            margin-bottom: 5px;
        }

        .panel-head p {
            font-size: 12px;
            color: #94a3b8;
            line-height: 1.5;
        }

        /* SEGMENTASI */
        .segment-list {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        .segment-box {
            border: 1px solid #e8edf4;
            border-radius: 10px;
            padding: 10px 11px;
        }

        .segment-box strong {
            display: block;
            font-size: 20px;
            color: #173b63;
            margin-bottom: 4px;
        }

        .segment-box small {
            display: none;
        }

        /* TOP CUSTOMER */
        .top-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .top-item {
            display: grid;
            grid-template-columns: 28px 1fr auto;
            gap: 8px;
            align-items: center;
        }

        .rank {
            width: 29px;
            height: 29px;
            border-radius: 9px;
            background: #eff6ff;
            color: #1677d2;
            display: grid;
            place-items: center;
            font-size: 11px;
            font-weight: 800;
        }

        .top-name {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            overflow-wrap: anywhere;
        }

        .top-sub {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 4px;
        }

        .top-value {
            font-size: 12px;
            font-weight: 700;
            color: #173b63;
            white-space: nowrap;
        }

        /* SEARCH */
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 15px;
        }

        .search-form {
            display: flex;
            gap: 8px;
            flex: 1;
            max-width: 650px;
        }

        .search-form input,
        .search-form select {
            height: 40px;
            border: 1px solid #dbe4ee;
            border-radius: 9px;
            padding: 0 12px;
            background: #fff;
            font-size: 12px;
            outline: none;
        }

        .search-form input {
            flex: 1;
            min-width: 160px;
        }

        .search-form input:focus,
        .search-form select:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22, 119, 210, .1);
        }

        .btn {
            min-height: 40px;
            padding: 0 14px;
            border: 0;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-primary {
            background: #1677d2;
            color: #fff;
        }

        .btn-light {
            background: #f1f5f9;
            color: #475569;
        }

        /* TABEL */
        .table-wrap {
            overflow-x: auto;
            width: 100%;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 620px;
        }

        thead th {
            padding: 10px 11px;
            text-align: left;
            background: #f8fafc;
            color: #64748b;
            font-size: 11px;
            border-bottom: 1px solid #e5e7eb;
        }

        tbody td {
            padding: 10px 11px;
            border-bottom: 1px solid #eef2f7;
            color: #334155;
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fbfdff;
        }

        .customer-name {
            font-weight: 700;
            color: #1e293b;
        }

        .customer-cell {
            min-width: 190px;
        }

        .customer-cell .muted {
            margin-top: 3px;
        }

        .customer-total {
            font-weight: 700;
            color: #173b63;
            white-space: nowrap;
        }

        .customer-count {
            color: #475569;
            white-space: nowrap;
        }

        .data-count {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 3px;
        }

        .muted {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 4px;
            overflow-wrap: anywhere;
        }

        /* BADGE */
        .badge {
            display: inline-flex;
            padding: 6px 9px;
            border-radius: 7px;
            font-size: 10px;
            font-weight: 800;
            white-space: nowrap;
        }

        .badge-vip {
            background: #fff4dc;
            color: #a16207;
        }

        .badge-loyal {
            background: #eaf3ff;
            color: #1769aa;
        }

        .badge-potensial {
            background: #ecfdf5;
            color: #047857;
        }

        .badge-tidak-aktif {
            background: #f1f5f9;
            color: #64748b;
        }

        .status {
            display: inline-flex;
            padding: 5px 8px;
            border-radius: 7px;
            font-size: 10px;
            font-weight: 700;
            background: #f1f5f9;
            color: #64748b;
            white-space: nowrap;
        }

        .status-selesai {
            background: #ecfdf5;
            color: #047857;
        }

        .status-diproses,
        .status-menunggu,
        .status-dikirim {
            background: #fff7ed;
            color: #c2410c;
        }

        .detail-link {
            color: #1677d2;
            text-decoration: none;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .detail-link:hover {
            text-decoration: underline;
        }

        /* TAMPILKAN SEMUA */
        .customer-extra-row {
            display: none;
        }

        .customer-extra-row.show {
            display: table-row;
        }

        .show-all-wrap {
            display: flex;
            justify-content: center;
            padding-top: 12px;
        }

        .show-all-btn {
            border: 0;
            background: #f1f7ff;
            color: #1677d2;
            border-radius: 9px;
            padding: 9px 15px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .show-all-btn:hover {
            background: #e5f1ff;
        }

        .show-all-arrow {
            font-size: 15px;
            line-height: 1;
            transition: transform .2s;
        }

        .show-all-btn[aria-expanded="true"] .show-all-arrow {
            transform: rotate(180deg);
        }

        /* KOMPONEN TAMBAHAN */
        .empty {
            text-align: center;
            padding: 34px 15px;
            color: #94a3b8;
            font-size: 12px;
        }

        .section-gap {
            margin-top: 13px;
        }

        .customer-meta {
            font-size: 12px;
            color: #64748b;
            margin-top: 5px;
            overflow-wrap: anywhere;
        }

        .notice {
            padding: 14px 16px;
            background: #fff8e8;
            border: 1px solid #f5dfaa;
            border-radius: 10px;
            color: #8a5b08;
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .footer-note {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 8px;
            line-height: 1.4;
        }

        /* MODAL */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .55);
            z-index: 1500;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            overflow-y: auto;
        }

        .modal-box {
            width: min(900px, 100%);
            max-height: 88vh;
            overflow: auto;
            background: #fff;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 20px 60px rgba(15, 23, 42, .25);
            animation: modalIn .2s ease;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            margin-bottom: 17px;
        }

        .modal-header h2 {
            font-size: 19px;
            color: #173b63;
        }

        .modal-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 9px;
            background: #f1f5f9;
            color: #475569;
            font-size: 23px;
            line-height: 1;
            cursor: pointer;
            flex-shrink: 0;
        }

        .modal-summary {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 18px;
        }

        .modal-summary > div {
            padding: 12px 14px;
            border: 1px solid #e8edf4;
            background: #f8fafc;
            border-radius: 10px;
        }

        .modal-summary span {
            display: block;
            font-size: 11px;
            color: #64748b;
            margin-bottom: 5px;
        }

        .modal-summary strong {
            font-size: 16px;
            color: #173b63;
            overflow-wrap: anywhere;
        }

        .modal-section-title {
            font-size: 14px;
            color: #173b63;
            margin-bottom: 9px;
        }

        @keyframes modalIn {
            from {
                opacity: 0;
                transform: translateY(8px) scale(.99);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        /* RESPONSIVE */
        @media (max-width: 950px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .overview-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .topbar {
                padding: 0 15px;
            }

            .brand-text,
            .top-user-info {
                display: none;
            }

            .top-user {
                border: 0;
                padding: 4px;
            }

            .main {
                padding: 18px 15px 30px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-header h1 {
                font-size: 24px;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-number {
                font-size: 21px;
            }

            .panel {
                padding: 15px;
            }

            .toolbar {
                align-items: stretch;
                flex-direction: column;
            }

            .search-form {
                max-width: none;
                flex-direction: column;
            }

            .search-form input,
            .search-form select {
                width: 100%;
                height: 40px;
            }

            .segment-list {
                gap: 8px;
            }

            .modal-overlay {
                padding: 10px;
            }

            .modal-box {
                padding: 15px;
                max-height: 92vh;
            }

            .modal-summary {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 390px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .segment-list {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <!-- OVERLAY DRAWER -->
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
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="drawer-brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Panel Admin / Pemilik</span>
                </div>
            </div>

            <button
                type="button"
                class="drawer-close"
                onclick="closeMenu()"
                aria-label="Tutup menu"
            >
                ×
            </button>
        </div>

        <div class="drawer-user">
            <div class="drawer-avatar">
                <?= e(mb_strtoupper(mb_substr($nama_user, 0, 1))) ?>
            </div>

            <div class="drawer-user-info">
                <strong><?= e($nama_user) ?></strong>
                <span>Admin / Pemilik</span>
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

            <a href="crm_pelanggan.php" class="menu-link active" aria-current="page">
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
                onsubmit="return confirm('Apakah kamu yakin ingin keluar?');"
            >
                <?= csrf_field(); ?>

                <button type="submit" class="logout-link">
                    <span class="menu-icon">🚪</span>
                    Keluar
                </button>
            </form>
        </div>

    </aside>

    <!-- TOPBAR -->
    <header class="topbar">

        <div class="topbar-left">

            <button
                type="button"
                class="hamburger"
                onclick="toggleMenu()"
                aria-label="Buka menu"
                aria-controls="drawer"
                aria-expanded="false"
                id="menuToggle"
            >
                ☰
            </button>

            <a href="dashboard.php" class="brand">
                <div class="brand-logo">
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Panel Admin</span>
                </div>
            </a>

        </div>

        <div class="top-user">

            <div class="top-avatar">
                <?= e(mb_strtoupper(mb_substr($nama_user, 0, 1))) ?>
            </div>

            <div class="top-user-info">
                <strong><?= e($nama_user) ?></strong>
                <span>Admin</span>
            </div>

        </div>

    </header>

    <!-- KONTEN UTAMA -->
    <main class="main">

        <div class="page-header">
            <div>
                <div class="eyebrow">
                    Customer Relationship Management
                </div>

                <h1>CRM Pelanggan</h1>

                <p>
                    Kenali aktivitas, riwayat pembelian, dan segmentasi
                    pelanggan <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
                </p>
            </div>
        </div>

        <!-- PERINGATAN DATABASE -->
        <?php if (!$schemaReady): ?>
            <div class="notice">
                Data pesanan belum dapat dianalisis karena tabel
                <b>pesanan</b> atau kolom pentingnya belum tersedia.
                CRM masih dapat menampilkan data akun pelanggan.
                Statistik transaksi membutuhkan kolom
                <b>id_pesanan</b>, <b>id_user</b>,
                <b>total_harga</b>, dan <b>status</b>
                pada tabel pesanan.
            </div>
        <?php endif; ?>

        <?php if ($crmError): ?>
            <div class="notice">
                Sebagian data CRM tidak dapat dimuat.
                Silakan periksa kembali koneksi database dan struktur tabel.
                Detail kesalahan telah dicatat pada log server.
            </div>
        <?php endif; ?>

        <!-- STATISTIK -->
        <section class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Pelanggan</span>
                    <span class="stat-icon">👥</span>
                </div>

                <div class="stat-number">
                    <?= number_format($customerStats['total']) ?>
                </div>

                <div class="stat-note">
                    Akun dengan role pelanggan
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Pelanggan Aktif</span>
                    <span class="stat-icon">⚡</span>
                </div>

                <div class="stat-number">
                    <?= number_format($customerStats['active']) ?>
                </div>

                <div class="stat-note">
                    Transaksi selesai dalam 90 hari terakhir
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Transaksi Selesai</span>
                    <span class="stat-icon">🧾</span>
                </div>

                <div class="stat-number">
                    <?= number_format($customerStats['orders']) ?>
                </div>

                <div class="stat-note">
                    Pesanan berstatus selesai
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Total Belanja Pelanggan</span>
                    <span class="stat-icon">💰</span>
                </div>

                <div class="stat-number" style="font-size:22px">
                    <?= rupiah($customerStats['revenue']) ?>
                </div>

                <div class="stat-note">
                    Akumulasi pesanan selesai
                </div>
            </div>

        </section>

        <!-- OVERVIEW CRM -->
        <section class="overview-grid">

            <!-- SEGMENTASI -->
            <div class="panel">

                <div class="panel-head">
                    <div>
                        <h2>Segmentasi Pelanggan</h2>
                        <p>
                            Pengelompokan berdasarkan jumlah transaksi selesai.
                        </p>
                    </div>
                </div>

                <div class="segment-list">

                    <div class="segment-box">
                        <strong>
                            <?= number_format($segmentCounts['VIP']) ?>
                        </strong>

                        <span class="badge badge-vip">VIP</span>
                    </div>

                    <div class="segment-box">
                        <strong>
                            <?= number_format($segmentCounts['Loyal']) ?>
                        </strong>

                        <span class="badge badge-loyal">Loyal</span>
                    </div>

                    <div class="segment-box">
                        <strong>
                            <?= number_format($segmentCounts['Potensial']) ?>
                        </strong>

                        <span class="badge badge-potensial">Potensial</span>
                    </div>

                    <div class="segment-box">
                        <strong>
                            <?= number_format($segmentCounts['Tidak Aktif']) ?>
                        </strong>

                        <span class="badge badge-tidak-aktif">Tidak Aktif</span>
                    </div>

                </div>

            </div>

            <!-- TOP CUSTOMER -->
            <div class="panel">

                <div class="panel-head">
                    <div>
                        <h2>Pelanggan dengan Pembelian Terbanyak</h2>
                        <p>
                            Diurutkan berdasarkan total belanja selesai.
                        </p>
                    </div>
                </div>

                <div class="top-list">

                    <?php if ($topCustomers): ?>

                        <?php foreach ($topCustomers as $i => $customer): ?>

                            <div class="top-item">

                                <div class="rank">
                                    <?= str_pad(
                                        (string)($i + 1),
                                        2,
                                        '0',
                                        STR_PAD_LEFT
                                    ) ?>
                                </div>

                                <div>
                                    <div class="top-name">
                                        <?= e($customer['nama']) ?>
                                    </div>

                                    <div class="top-sub">
                                        <?= number_format($customer['total_transaksi']) ?>
                                        transaksi selesai
                                    </div>
                                </div>

                                <div class="top-value">
                                    <?= rupiah($customer['total_belanja']) ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="empty">
                            Belum ada data pembelian pelanggan.
                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </section>

        <!-- DATA PELANGGAN -->
        <section class="panel">

            <div class="panel-head">
                <div>
                    <h2>Data Pelanggan</h2>

                    <p>
                        Informasi utama pelanggan dan ringkasan pembeliannya.
                    </p>

                    <div class="data-count">
                        <?= number_format(count($filteredCustomers)) ?>
                        pelanggan ditampilkan
                    </div>
                </div>
            </div>

            <!-- SEARCH DAN FILTER -->
            <div class="toolbar">

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="q"
                        maxlength="100"
                        value="<?= e($keyword) ?>"
                        placeholder="Cari nama atau email pelanggan..."
                    >

                    <select name="segment">
                        <option value="">Semua Segmentasi</option>

                        <?php foreach ($validSegments as $segment): ?>
                            <option
                                value="<?= e($segment) ?>"
                                <?= $segmentFilter === $segment ? 'selected' : '' ?>
                            >
                                <?= e($segment) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button class="btn btn-primary" type="submit">
                        Terapkan
                    </button>

                    <?php if ($keyword !== '' || $segmentFilter !== ''): ?>
                        <a class="btn btn-light" href="crm_pelanggan.php">
                            Reset
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <!-- TABEL PELANGGAN -->
            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>Nama Pelanggan</th>
                            <th>Transaksi</th>
                            <th>Total Belanja</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($filteredCustomers): ?>

                            <?php foreach ($filteredCustomers as $index => $customer): ?>

                                <?php
                                $badgeClass = 'badge-' . strtolower(
                                    str_replace(' ', '-', $customer['segment'])
                                );

                                $detailUrl = 'crm_pelanggan.php?detail='
                                    . (int)$customer['id_user'];

                                if ($detailQueryString !== '') {
                                    $detailUrl .= '&' . $detailQueryString;
                                }
                                ?>

                                <tr class="<?= $index >= 5 ? 'customer-extra-row' : '' ?>">

                                    <td class="customer-cell">
                                        <div class="customer-name">
                                            <?= e($customer['nama']) ?>
                                        </div>

                                        <div class="muted">
                                            <?= e($customer['email']) ?>
                                        </div>
                                    </td>

                                    <td class="customer-count">
                                        <?= number_format($customer['total_transaksi']) ?>
                                        kali
                                    </td>

                                    <td class="customer-total">
                                        <?= rupiah($customer['total_belanja']) ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= e($badgeClass) ?>">
                                            <?= e($customer['segment']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            class="detail-link"
                                            href="<?= e($detailUrl) ?>"
                                        >
                                            Detail →
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5">
                                    <div class="empty">
                                        Pelanggan tidak ditemukan.
                                    </div>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- TOMBOL LIHAT SEMUA -->
            <?php if (count($filteredCustomers) > 5): ?>

                <div class="show-all-wrap">

                    <button
                        type="button"
                        class="show-all-btn"
                        id="toggleCustomers"
                        aria-expanded="false"
                        onclick="toggleCustomersList()"
                    >
                        <span id="toggleCustomersText">
                            Lihat semua pelanggan
                        </span>

                        <span class="show-all-arrow">
                            ⌄
                        </span>
                    </button>

                </div>

            <?php endif; ?>

        </section>

        <!-- PELANGGAN TIDAK DITEMUKAN -->
        <?php if ($detailId > 0 && !$selectedCustomer): ?>

            <div class="notice section-gap">
                Data pelanggan yang diminta tidak ditemukan.
            </div>

        <?php endif; ?>

        <!-- MODAL DETAIL PELANGGAN -->
        <?php if ($selectedCustomer): ?>

            <div
                class="modal-overlay"
                id="customerModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="modalTitle"
                onclick="if(event.target === this) closeCustomerModal()"
            >

                <div class="modal-box">

                    <div class="modal-header">

                        <div>
                            <h2 id="modalTitle">
                                Detail Pelanggan
                            </h2>

                            <div class="customer-meta">
                                <?= e($selectedCustomer['nama']) ?>
                                ·
                                <?= e($selectedCustomer['email']) ?>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="modal-close"
                            onclick="closeCustomerModal()"
                            aria-label="Tutup"
                        >
                            ×
                        </button>

                    </div>

                    <!-- RINGKASAN -->
                    <div class="modal-summary">

                        <div>
                            <span>Total Transaksi Selesai</span>
                            <strong>
                                <?= number_format($historyCompletedCount) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Total Belanja Selesai</span>
                            <strong>
                                <?= rupiah($historyCompletedRevenue) ?>
                            </strong>
                        </div>

                    </div>

                    <!-- RIWAYAT -->
                    <h3 class="modal-section-title">
                        Riwayat Pesanan
                    </h3>

                    <div class="table-wrap">

                        <table>

                            <thead>
                                <tr>
                                    <th>ID Pesanan</th>
                                    <th>Tanggal</th>
                                    <th>Jumlah Item</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if ($history): ?>

                                    <?php foreach ($history as $item): ?>

                                        <tr>

                                            <td>
                                                #<?= (int)$item['id_pesanan'] ?>
                                            </td>

                                            <td>
                                                <?= e(
                                                    crmFormatDate(
                                                        $item['tanggal_pesanan'],
                                                        $hasOrderDate
                                                    )
                                                ) ?>
                                            </td>

                                            <td>
                                                <?= number_format((int)$item['jumlah_item']) ?>
                                                item
                                            </td>

                                            <td>
                                                <b>
                                                    <?= rupiah($item['total_harga']) ?>
                                                </b>
                                            </td>

                                            <td>
                                                <span class="status <?= e(crmStatusClass($item['status'])) ?>">
                                                    <?= e(ucfirst((string)$item['status'])) ?>
                                                </span>
                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td colspan="5">
                                            <div class="empty">
                                                Pelanggan ini belum memiliki riwayat pesanan
                                                atau data pesanan belum tersedia.
                                            </div>
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- PESANAN PELANGGAN TERBARU -->
        <section class="panel section-gap">

            <div class="panel-head">
                <div>
                    <h2>Transaksi Pelanggan Terbaru</h2>

                    <p>
                        Pesanan terbaru dari akun pelanggan, termasuk
                        status yang masih berjalan.
                    </p>
                </div>
            </div>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>ID Pesanan</th>
                            <th>Pelanggan</th>
                            <th>Tanggal</th>
                            <th>Jumlah Item</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($latestOrders): ?>

                            <?php foreach ($latestOrders as $order): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$order['id_pesanan'] ?>
                                    </td>

                                    <td>
                                        <div class="customer-name">
                                            <?= e($order['nama']) ?>
                                        </div>

                                        <div class="muted">
                                            <?= e($order['email']) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= e(
                                            crmFormatDate(
                                                $order['tanggal_pesanan'],
                                                $hasOrderDate
                                            )
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= number_format((int)$order['jumlah_item']) ?>
                                        item
                                    </td>

                                    <td>
                                        <b>
                                            <?= rupiah($order['total_harga']) ?>
                                        </b>
                                    </td>

                                    <td>
                                        <span class="status <?= e(crmStatusClass($order['status'])) ?>">
                                            <?= e(ucfirst((string)$order['status'])) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6">
                                    <div class="empty">
                                        Belum ada pesanan pelanggan.
                                    </div>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="footer-note">
                Pelanggan aktif dihitung dari transaksi berstatus selesai
                dalam 90 hari terakhir. Segmentasi pelanggan ditentukan
                berdasarkan jumlah transaksi berstatus selesai.
            </div>

        </section>

    </main>

    <!-- JAVASCRIPT -->
    <script>
        // ========================================
        // POSISI SCROLL
        // ========================================
        try {
            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }

            const savedScroll = sessionStorage.getItem(
                'crmCustomerScrollY'
            );

            if (savedScroll !== null) {
                sessionStorage.removeItem('crmCustomerScrollY');

                window.addEventListener('load', function () {
                    const y = parseInt(savedScroll, 10);

                    if (Number.isFinite(y) && y >= 0) {
                        window.scrollTo(0, y);
                    }
                }, { once: true });
            }
        } catch (error) {
            // Penyimpanan scroll bersifat opsional.
        }

        // ========================================
        // SIMPAN SCROLL SEBELUM DETAIL
        // ========================================
        document.addEventListener('click', function (event) {
            const detailLink = event.target.closest('.detail-link');

            if (!detailLink) {
                return;
            }

            try {
                sessionStorage.setItem(
                    'crmCustomerScrollY',
                    String(window.scrollY)
                );
            } catch (error) {
                // Tidak mengganggu navigasi jika storage gagal.
            }
        });

        // ========================================
        // DRAWER ADMIN
        // ========================================
        const drawer = document.getElementById('drawer');
        const overlay = document.getElementById('menuOverlay');
        const menuToggle = document.getElementById('menuToggle');

        function openMenu() {
            drawer.classList.add('show');
            overlay.classList.add('show');
            document.body.classList.add('menu-open');

            menuToggle.setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            drawer.classList.remove('show');
            overlay.classList.remove('show');
            document.body.classList.remove('menu-open');

            menuToggle.setAttribute('aria-expanded', 'false');
        }

        function toggleMenu() {
            if (drawer.classList.contains('show')) {
                closeMenu();
            } else {
                openMenu();
            }
        }

        // ========================================
        // MODAL DETAIL
        // ========================================
        const customerModal = document.getElementById('customerModal');

        if (customerModal) {
            document.body.classList.add('modal-open');
        }

        function closeCustomerModal() {
            const modal = document.getElementById('customerModal');

            if (!modal) {
                return;
            }

            modal.remove();
            document.body.classList.remove('modal-open');

            const url = new URL(window.location.href);
            url.searchParams.delete('detail');

            window.history.replaceState(
                {},
                '',
                url.pathname + url.search + url.hash
            );
        }

        // ========================================
        // TAMPILKAN SEMUA PELANGGAN
        // ========================================
        function toggleCustomersList() {
            const rows = document.querySelectorAll(
                '.customer-extra-row'
            );

            const button = document.getElementById(
                'toggleCustomers'
            );

            const label = document.getElementById(
                'toggleCustomersText'
            );

            if (!button || !label) {
                return;
            }

            const expanded = (
                button.getAttribute('aria-expanded') === 'true'
            );

            rows.forEach(function (row) {
                row.classList.toggle('show', !expanded);
            });

            button.setAttribute(
                'aria-expanded',
                String(!expanded)
            );

            label.textContent = expanded
                ? 'Lihat semua pelanggan'
                : 'Tampilkan lebih sedikit';
        }

        // ========================================
        // TUTUP DENGAN ESCAPE
        // ========================================
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeMenu();
                closeCustomerModal();
            }
        });
    </script>

</body>
</html>
