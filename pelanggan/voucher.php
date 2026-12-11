
<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

mysqli_query($conn, "SET time_zone = '+07:00'");

// ========================================
// PENGATURAN TOKO
// ========================================
$pengaturanToko = ambilPengaturanToko($conn);

$namaToko = trim((string) ($pengaturanToko['nama_toko'] ?? 'Toko Malaya'));
if ($namaToko === '') {
    $namaToko = 'Toko Malaya';
}

$taglineToko = trim((string) ($pengaturanToko['tagline'] ?? ''));
$deskripsiToko = trim((string) ($pengaturanToko['deskripsi'] ?? ''));

function voucherAssetUrl(?string $path, string $fallback): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return $fallback;
    }

    // Izinkan URL eksternal HTTPS/HTTP.
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }

    // Tolak skema selain HTTP/HTTPS.
    if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $path)) {
        return $fallback;
    }

    $path = str_replace('\\', '/', $path);

    // Tolak path traversal.
    foreach (explode('/', $path) as $segment) {
        if ($segment === '..') {
            return $fallback;
        }
    }

    if (str_starts_with($path, '/')) {
        return $path;
    }

    return '../' . ltrim($path, '/');
}

$logoToko = voucherAssetUrl(
    $pengaturanToko['logo'] ?? '',
    '../assets/SembakoKu (3).png'
);

$faviconToko = voucherAssetUrl(
    $pengaturanToko['favicon'] ?? '',
    '../assets/SembakoKu (3).png'
);

// ========================================
// AUTH
// ========================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header('Location: ../index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';
$csrf = csrf_token();

// ========================================
// HELPER
// ========================================
function voucherEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function voucherRupiah($angka): string
{
    return 'Rp' . number_format((float) $angka, 0, ',', '.');
}

function voucherTanggal($value): string
{
    if (empty($value)) {
        return '-';
    }

    $timestamp = strtotime($value);

    return $timestamp === false
        ? '-'
        : date('d M Y', $timestamp);
}

function nilaiVoucher(array $v): string
{
    if (($v['jenis_voucher'] ?? '') === 'gratis_ongkir') {
        return 'Gratis Ongkir hingga Rp7.500';
    }

    if (($v['jenis_voucher'] ?? '') === 'diskon_persen') {
        $nilai = number_format(
            (float) ($v['nilai_diskon'] ?? 0),
            0,
            ',',
            '.'
        ) . '%';

        if ((float) ($v['maksimal_potongan'] ?? 0) > 0) {
            return 'Diskon ' . $nilai . ' hingga ' .
                voucherRupiah($v['maksimal_potongan']);
        }

        return 'Diskon ' . $nilai;
    }

    if (($v['jenis_voucher'] ?? '') === 'diskon_nominal') {
        return 'Diskon ' . voucherRupiah($v['nilai_diskon'] ?? 0);
    }

    return 'Promo spesial';
}

function statusVoucher(array $v): string
{
    try {
        $zona = new DateTimeZone('Asia/Jakarta');
        $now = new DateTime('now', $zona);
        $mulai = new DateTime($v['tanggal_mulai'], $zona);
        $akhir = new DateTime($v['tanggal_berakhir'], $zona);
    } catch (Throwable $e) {
        return 'Tidak Valid';
    }

    if (($v['status'] ?? '') !== 'aktif') {
        return 'Nonaktif';
    }

    if ($now < $mulai) {
        return 'Belum Mulai';
    }

    if ($now > $akhir) {
        return 'Kedaluwarsa';
    }

    if (
        $v['kuota_total'] !== null &&
        (int) ($v['jumlah_klaim'] ?? 0) >= (int) $v['kuota_total']
    ) {
        return 'Kuota Habis';
    }

    return 'Aktif';
}

function flashVoucher(string $pesan, string $tipe = 'success'): void
{
    $_SESSION['flash_voucher'] = $pesan;
    $_SESSION['flash_voucher_type'] = $tipe;
}

function redirectVoucher(): void
{
    header('Location: voucher.php');
    exit;
}

// ========================================
// FLASH MESSAGE
// ========================================
$pesan = $_SESSION['flash_voucher'] ?? '';
$tipe_pesan = $_SESSION['flash_voucher_type'] ?? 'success';

unset(
    $_SESSION['flash_voucher'],
    $_SESSION['flash_voucher_type']
);

// ========================================
// PROSES KLAIM VOUCHER
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flashVoucher(
            'Sesi keamanan tidak valid. Muat ulang halaman dan coba kembali.',
            'error'
        );
        redirectVoucher();
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi !== 'klaim') {
        flashVoucher('Permintaan tidak valid.', 'error');
        redirectVoucher();
    }

    $id_voucher = filter_input(
        INPUT_POST,
        'id_voucher',
        FILTER_VALIDATE_INT
    );

    if (!$id_voucher || $id_voucher <= 0) {
        flashVoucher('Voucher tidak valid.', 'error');
        redirectVoucher();
    }

    $transaksiDimulai = false;

    try {
        mysqli_begin_transaction($conn);
        $transaksiDimulai = true;

        /*
         * Kunci baris voucher.
         * Klaim voucher untuk voucher yang sama akan diproses bergantian
         * sehingga pemeriksaan kuota tidak berjalan bersamaan.
         */
        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                id_voucher,
                nama_voucher,
                status,
                tanggal_mulai,
                tanggal_berakhir,
                kuota_total
             FROM voucher
             WHERE id_voucher = ?
             LIMIT 1
             FOR UPDATE"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'Gagal menyiapkan pemeriksaan voucher.'
            );
        }

        mysqli_stmt_bind_param($stmt, 'i', $id_voucher);
        mysqli_stmt_execute($stmt);

        $voucher = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        mysqli_stmt_close($stmt);

        if (!$voucher) {
            throw new DomainException('Voucher tidak ditemukan.');
        }

        if (($voucher['status'] ?? '') !== 'aktif') {
            throw new DomainException(
                'Voucher sedang tidak aktif.'
            );
        }

        // Periksa periode voucher.
        try {
            $zona = new DateTimeZone('Asia/Jakarta');
            $now = new DateTime('now', $zona);
            $mulai = new DateTime($voucher['tanggal_mulai'], $zona);
            $akhir = new DateTime($voucher['tanggal_berakhir'], $zona);
        } catch (Throwable $e) {
            throw new DomainException(
                'Periode voucher tidak valid.'
            );
        }

        if ($now < $mulai || $now > $akhir) {
            throw new DomainException(
                'Voucher belum berlaku atau sudah kedaluwarsa.'
            );
        }

        // Periksa apakah pelanggan sudah pernah mengklaim.
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_user_voucher
             FROM users_voucher
             WHERE id_user = ?
               AND id_voucher = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'Gagal memeriksa klaim voucher.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt,
            'ii',
            $id_user,
            $id_voucher
        );

        mysqli_stmt_execute($stmt);

        $sudah = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        mysqli_stmt_close($stmt);

        if ($sudah) {
            throw new DomainException(
                'Kamu sudah pernah mengklaim voucher ini.'
            );
        }

        // Hitung seluruh klaim untuk memeriksa kuota.
        $stmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM users_voucher
             WHERE id_voucher = ?"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'Gagal memeriksa kuota voucher.'
            );
        }

        mysqli_stmt_bind_param($stmt, 'i', $id_voucher);
        mysqli_stmt_execute($stmt);

        $kuota = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        mysqli_stmt_close($stmt);

        if (
            $voucher['kuota_total'] !== null &&
            (int) ($kuota['total'] ?? 0) >=
                (int) $voucher['kuota_total']
        ) {
            throw new DomainException(
                'Kuota voucher sudah habis.'
            );
        }

        // Simpan klaim voucher.
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO users_voucher
                (id_voucher, id_user, status, tanggal_klaim)
             VALUES (?, ?, 'tersedia', NOW())"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'Gagal menyiapkan penyimpanan klaim voucher.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt,
            'ii',
            $id_voucher,
            $id_user
        );

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);

            throw new RuntimeException(
                'Gagal menyimpan klaim voucher.'
            );
        }

        mysqli_stmt_close($stmt);

        if (!mysqli_commit($conn)) {
            throw new RuntimeException(
                'Gagal menyelesaikan transaksi klaim voucher.'
            );
        }

        $transaksiDimulai = false;

        flashVoucher(
            'Voucher berhasil diklaim! Silakan gunakan saat checkout.'
        );

    } catch (DomainException $e) {
        if ($transaksiDimulai) {
            mysqli_rollback($conn);
        }

        flashVoucher($e->getMessage(), 'error');

    } catch (Throwable $e) {
        if ($transaksiDimulai) {
            mysqli_rollback($conn);
        }

        error_log(
            '[Voucher pelanggan] ' . $e->getMessage()
        );

        flashVoucher(
            'Terjadi kesalahan saat mengklaim voucher. Silakan coba kembali.',
            'error'
        );
    }

    redirectVoucher();
}

// ========================================
// JUMLAH KERANJANG
// ========================================
$total_keranjang = 0;

$stmt = mysqli_prepare(
    $conn,
    "SELECT COALESCE(SUM(jumlah), 0) AS total
     FROM keranjang
     WHERE id_user = ?"
);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $hasil = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    $total_keranjang = (int) ($hasil['total'] ?? 0);

    mysqli_stmt_close($stmt);
} else {
    error_log(
        '[Voucher pelanggan] Gagal mengambil jumlah keranjang: ' .
        mysqli_error($conn)
    );
}

// ========================================
// VOUCHER TERSEDIA
// ========================================
$daftar_voucher = [];

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        v.*,
        COALESCE(k.jumlah_klaim, 0) AS jumlah_klaim,
        mine.id_user_voucher
     FROM voucher v
     LEFT JOIN (
        SELECT
            id_voucher,
            COUNT(*) AS jumlah_klaim
        FROM users_voucher
        GROUP BY id_voucher
     ) k ON k.id_voucher = v.id_voucher
     LEFT JOIN (
        SELECT
            id_voucher,
            MAX(id_user_voucher) AS id_user_voucher
        FROM users_voucher
        WHERE id_user = ?
        GROUP BY id_voucher
     ) mine ON mine.id_voucher = v.id_voucher
     WHERE v.status = 'aktif'
     ORDER BY v.tanggal_mulai DESC"
);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $daftar_voucher[] = $row;
    }

    mysqli_stmt_close($stmt);
} else {
    error_log(
        '[Voucher pelanggan] Gagal mengambil daftar voucher: ' .
        mysqli_error($conn)
    );
}

// ========================================
// VOUCHER SAYA
// ========================================
$voucher_saya = [];

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        uv.id_user_voucher,
        uv.status AS status_klaim,
        uv.tanggal_klaim,
        uv.tanggal_digunakan,
        v.*
     FROM users_voucher uv
     INNER JOIN voucher v
        ON uv.id_voucher = v.id_voucher
     WHERE uv.id_user = ?
     ORDER BY uv.tanggal_klaim DESC"
);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $voucher_saya[] = $row;
    }

    mysqli_stmt_close($stmt);
} else {
    error_log(
        '[Voucher pelanggan] Gagal mengambil voucher pelanggan: ' .
        mysqli_error($conn)
    );
}

// ========================================
// STATISTIK VOUCHER
// ========================================
$total_tersedia = 0;

$zona = new DateTimeZone('Asia/Jakarta');
$sekarang = new DateTime('now', $zona);

foreach ($voucher_saya as $v) {
    if (($v['status_klaim'] ?? '') !== 'tersedia') {
        continue;
    }

    try {
        $akhir = new DateTime(
            $v['tanggal_berakhir'],
            $zona
        );

        if (
            $sekarang <= $akhir &&
            ($v['status'] ?? '') === 'aktif'
        ) {
            $total_tersedia++;
        }
    } catch (Throwable $e) {
        // Tanggal tidak valid tidak dihitung.
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Voucher - <?= voucherEscape($namaToko); ?></title>

    <link rel="icon" href="<?= voucherEscape($faviconToko); ?>">

    <?php if ($deskripsiToko !== ''): ?>
        <meta
            name="description"
            content="<?= voucherEscape($deskripsiToko); ?>"
        >
    <?php elseif ($taglineToko !== ''): ?>
        <meta
            name="description"
            content="<?= voucherEscape($taglineToko); ?>"
        >
    <?php endif; ?>

    <style>
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f8fafc;
            color: #1f2937;
        }

        body.menu-open { overflow: hidden; }
        a { text-decoration: none; }

        /* NAVBAR */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
            box-shadow: 0 2px 10px rgba(15,23,42,.05);
        }

        .navbar-inner {
            position: relative;
            max-width: 1200px;
            min-height: 72px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 22px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #153b63;
            flex-shrink: 0;
        }

        .logo-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1677d2;
            border-radius: 11px;
            overflow: hidden;
        }

        .logo-icon img {
            width: 36px;
            height: 36px;
            object-fit: contain;
        }

        .logo-text {
            font-size: 20px;
            font-weight: bold;
        }

        .menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            padding: 9px;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            background: #fff;
            cursor: pointer;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 5px;
        }

        .menu-toggle span {
            display: block;
            width: 19px;
            height: 2px;
            background: #1677d2;
            border-radius: 3px;
            transition: .25s ease;
        }

        .menu-toggle.active span:nth-child(1) {
            transform: translateY(7px) rotate(45deg);
        }

        .menu-toggle.active span:nth-child(2) {
            opacity: 0;
        }

        .menu-toggle.active span:nth-child(3) {
            transform: translateY(-7px) rotate(-45deg);
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 28px;
            margin-left: auto;
        }

        .nav-menu a {
            position: relative;
            padding: 26px 0;
            color: #4b5563;
            font-size: 14px;
            font-weight: 600;
            transition: color .2s ease;
            white-space: nowrap;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            color: #1677d2;
        }

        .nav-menu a.active::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: 17px;
            height: 2px;
            background: #1677d2;
            border-radius: 2px;
        }

        .mobile-only {
            display: none !important;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .cart-button {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 42px;
            height: 42px;
            border-radius: 9px;
            background: #f1f6fc;
            color: #1677d2;
            font-size: 20px;
            transition: .2s ease;
            flex-shrink: 0;
        }

        .cart-button:hover {
            background: #e3effb;
            transform: translateY(-1px);
        }

        .cart-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            min-width: 19px;
            height: 19px;
            padding: 0 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #dc3545;
            color: #fff;
            border-radius: 20px;
            font-size: 10px;
            font-weight: bold;
        }

        .profile-button {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 9px 13px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            color: #374151;
            font-size: 13px;
            font-weight: 600;
        }

        .profile-button:hover {
            border-color: #1677d2;
            color: #1677d2;
        }

        .logout-button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 10px 14px;
            border-radius: 8px;
            background: #fff;
            border: 1px solid #dbe3ec;
            color: #6b7280;
            font-size: 13px;
            font-weight: bold;
            flex-shrink: 0;
            cursor: pointer;
        }

        .logout-button:hover {
            background: #f8fafc;
            color: #dc3545;
            border-color: #f1b5bc;
        }

        .logout-form {
            margin: 0;
            padding: 0;
        }

        .mobile-logout-form {
            display: none;
        }

        /* MAIN */
        .main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 28px 24px 50px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin: 0 0 9px;
            color: #153b63;
            font-size: 28px;
        }

        .page-header p {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
            line-height: 1.6;
        }

        .alert {
            padding: 13px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 13px;
        }

        .alert-success {
            background: #e8f7ed;
            color: #198754;
            border: 1px solid #c9ead3;
        }

        .alert-error {
            background: #fcebec;
            color: #dc3545;
            border: 1px solid #f3c8cc;
        }

        /* STATISTIK */
        .stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 35px;
        }

        .stat {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(15,23,42,.04);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 11px;
            background: #e8f2fc;
            font-size: 21px;
        }

        .stat-label {
            display: block;
            margin-bottom: 5px;
            color: #6b7280;
            font-size: 13px;
        }

        .stat-value {
            display: block;
            color: #153b63;
            font-size: 23px;
            font-weight: bold;
        }

        /* SECTION */
        .section {
            margin-top: 35px;
        }

        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 17px;
        }

        .section-title h2 {
            margin: 0 0 6px;
            color: #153b63;
            font-size: 22px;
        }

        .section-title p {
            margin: 0;
            color: #6b7280;
            font-size: 13px;
            line-height: 1.5;
        }

        /* VOUCHER TERSEDIA */
        .voucher-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .voucher-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 13px;
            padding: 18px;
            box-shadow: 0 3px 12px rgba(15,23,42,.04);
            transition: .2s ease;
        }

        .voucher-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(15,23,42,.07);
        }

        .voucher-main {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .voucher-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #eaf8f0;
            border-radius: 10px;
            font-size: 23px;
        }

        .voucher-icon.diskon {
            background: #fff3e8;
        }

        .voucher-info {
            flex: 1;
            min-width: 0;
        }

        .voucher-info h3 {
            margin: 0 0 6px;
            color: #153b63;
            font-size: 15px;
            line-height: 1.4;
        }

        .voucher-value {
            color: #1677d2;
            font-size: 14px;
            font-weight: bold;
            line-height: 1.5;
        }

        .voucher-desc {
            margin-top: 6px;
            color: #6b7280;
            font-size: 12px;
            line-height: 1.5;
        }

        .status {
            flex-shrink: 0;
            padding: 6px 10px;
            border-radius: 20px;
            background: #e8f7ed;
            color: #198754;
            font-size: 10px;
            font-weight: bold;
            white-space: nowrap;
        }

        .status.warning {
            background: #fff4df;
            color: #a66a08;
        }

        .status.danger {
            background: #fcebec;
            color: #dc3545;
        }

        .voucher-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 16px;
            padding-top: 13px;
            border-top: 1px solid #edf0f3;
        }

        .terms-link {
            padding: 0;
            border: 0;
            background: none;
            color: #1677d2;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .terms-link:hover {
            text-decoration: underline;
        }

        .claim-button {
            padding: 10px 15px;
            border: 0;
            border-radius: 8px;
            background: #1677d2;
            color: #fff;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: .2s ease;
        }

        .claim-button:hover {
            background: #125ca3;
        }

        .claim-button:disabled {
            background: #e8f7ed;
            color: #198754;
            cursor: default;
        }

        .terms {
            display: none;
            margin-top: 14px;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 9px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.8;
        }

        .terms.open {
            display: block;
        }

        .terms strong {
            color: #334155;
        }

        /* VOUCHER SAYA */
        .my-voucher {
            padding: 17px 18px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 11px;
            box-shadow: 0 3px 10px rgba(15,23,42,.03);
        }

        .my-voucher + .my-voucher {
            margin-top: 12px;
        }

        .my-voucher-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .my-voucher h3 {
            margin: 0 0 6px;
            color: #153b63;
            font-size: 15px;
        }

        .my-voucher p {
            margin: 0;
            color: #1677d2;
            font-size: 13px;
            font-weight: bold;
        }

        .my-voucher-date {
            margin-top: 9px;
            color: #9ca3af;
            font-size: 11px;
        }

        .empty {
            grid-column: 1 / -1;
            padding: 45px 20px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            color: #6b7280;
            text-align: center;
            font-size: 13px;
        }

        /* FOOTER */
        .footer {
            width: 100%;
            min-height: 72px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8fafc;
            border-top: 1px solid #e5e7eb;
            padding: 18px 24px;
            margin: 0;
        }

        .footer-bottom {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            text-align: right;
            color: #9ca3af;
            font-size: 14px;
            font-weight: normal;
        }

        @media (max-width: 1050px) {
            .profile-button {
                display: none;
            }
        }

        @media (max-width: 900px) {
            .navbar-inner {
                min-height: 66px;
                padding: 0 20px;
                gap: 12px;
            }

            .logo-icon {
                width: 39px;
                height: 39px;
            }

            .logo-icon img {
                width: 33px;
                height: 33px;
            }

            .logo-text {
                font-size: 18px;
            }

            .menu-toggle {
                display: flex;
                margin-left: auto;
            }

            .nav-menu {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                margin: 0;
                padding: 10px 20px 16px;
                background: #fff;
                border-top: 1px solid #edf0f4;
                border-bottom: 1px solid #e5e7eb;
                box-shadow: 0 8px 15px rgba(15,23,42,.08);
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                max-height: calc(100vh - 66px);
                overflow-y: auto;
            }

            .nav-menu.active {
                display: flex;
            }

            .nav-menu a {
                display: block;
                padding: 14px 5px;
                border-bottom: 1px solid #f1f3f5;
                font-size: 14px;
            }

            .nav-menu a:last-child {
                border-bottom: none;
            }

            .nav-menu a.active::after {
                display: none;
            }

            .mobile-only {
                display: block !important;
            }

            .mobile-logout-form {
                display: block;
                border-bottom: 1px solid #f1f3f5;
            }

            .mobile-logout-button {
                width: 100%;
                display: block;
                padding: 14px 5px;
                border: 0;
                background: transparent;
                color: #4b5563;
                text-align: left;
                font-family: inherit;
                font-size: 14px;
                font-weight: 600;
                cursor: pointer;
            }

            .mobile-logout-button:hover {
                color: #dc3545;
            }

            .nav-right {
                gap: 8px;
                margin-left: 0;
            }

            .profile-button {
                display: none;
            }

            .cart-button {
                width: 40px;
                height: 40px;
            }

            .logout-form.desktop-logout {
                display: block;
            }

            .logout-button {
                padding: 10px 12px;
            }

            .voucher-list {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .voucher-list {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .navbar-inner {
                min-height: 62px;
                padding: 0 13px;
                gap: 8px;
            }

            .logo {
                gap: 7px;
            }

            .logo-icon {
                width: 36px;
                height: 36px;
                border-radius: 9px;
            }

            .logo-icon img {
                width: 30px;
                height: 30px;
            }

            .logo-text {
                font-size: 16px;
            }

            .menu-toggle {
                width: 37px;
                height: 37px;
                padding: 8px;
            }

            .nav-right {
                gap: 7px;
            }

            .cart-button {
                width: 37px;
                height: 37px;
                font-size: 19px;
            }

            .logout-button {
                width: 37px;
                height: 37px;
                padding: 0;
                font-size: 0;
            }

            .logout-button::before {
                content: "↪";
                font-size: 19px;
            }

            .nav-menu {
                padding-left: 15px;
                padding-right: 15px;
            }

            .main {
                padding: 22px 14px 40px;
            }

            .page-header h1 {
                font-size: 25px;
            }

            .stats {
                gap: 12px;
            }

            .stat {
                padding: 15px;
            }

            .section-title h2 {
                font-size: 20px;
            }

            .voucher-list {
                grid-template-columns: 1fr;
            }

            .footer {
                padding: 18px 14px;
            }

            .footer-bottom {
                text-align: center;
                font-size: 12px;
            }
        }

        @media (max-width: 430px) {
            .stats {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .stat {
                padding: 14px;
            }

            .voucher-card {
                padding: 14px;
            }

            .voucher-main {
                gap: 10px;
            }

            .voucher-icon {
                width: 43px;
                height: 43px;
                font-size: 21px;
            }

            .voucher-info h3 {
                font-size: 14px;
            }

            .voucher-value {
                font-size: 13px;
            }

            .status {
                padding: 5px 7px;
                font-size: 9px;
            }

            .my-voucher-top {
                align-items: flex-start;
            }
        }

        @media (max-width: 380px) {
            .navbar-inner {
                padding: 0 10px;
                gap: 6px;
            }

            .logo {
                gap: 5px;
            }

            .logo-text {
                font-size: 14px;
            }

            .logo-icon {
                width: 33px;
                height: 33px;
            }

            .logo-icon img {
                width: 28px;
                height: 28px;
            }

            .menu-toggle {
                width: 35px;
                height: 35px;
            }

            .cart-button,
            .logout-button {
                width: 35px;
                height: 35px;
            }
        }
    </style>
</head>

<body>
    <header class="navbar">
        <div class="navbar-inner">

            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <img
                        src="<?= voucherEscape($logoToko); ?>"
                        alt="<?= voucherEscape($namaToko); ?>"
                    >
                </div>

                <div class="logo-text">
                    <?= voucherEscape($namaToko); ?>
                </div>
            </a>

            <button
                type="button"
                class="menu-toggle"
                id="menuToggle"
                aria-label="Buka menu navigasi"
                aria-expanded="false"
                aria-controls="navMenu"
            >
                <span></span>
                <span></span>
                <span></span>
            </button>

            <nav class="nav-menu" id="navMenu">
                <a href="dashboard.php">Beranda</a>
                <a href="produk.php">Produk</a>
                <a href="wishlist.php">Wishlist</a>
                <a href="pesanan.php">Pesanan</a>
                <a href="voucher.php" class="active">Voucher</a>
                <a href="profil.php" class="mobile-only">Profil Saya</a>

                <form
                    method="POST"
                    action="../auth/logout.php"
                    class="logout-form mobile-logout-form"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= voucherEscape($csrf); ?>"
                    >

                    <button
                        type="submit"
                        class="mobile-logout-button"
                    >
                        Logout
                    </button>
                </form>
            </nav>

            <div class="nav-right">
                <a
                    href="keranjang.php"
                    class="cart-button"
                    title="Keranjang"
                    aria-label="Keranjang"
                >
                    🛒

                    <?php if ($total_keranjang > 0): ?>
                        <span class="cart-badge">
                            <?= $total_keranjang; ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="profil.php" class="profile-button">
                    👤 <?= voucherEscape($nama); ?>
                </a>

                <form
                    method="POST"
                    action="../auth/logout.php"
                    class="logout-form desktop-logout"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= voucherEscape($csrf); ?>"
                    >

                    <button type="submit" class="logout-button">
                        Logout
                    </button>
                </form>
            </div>

        </div>
    </header>

    <main class="main">

        <section class="page-header">
            <h1>Voucher & Promo 🎟️</h1>

            <p>
                Klaim voucher dan nikmati berbagai promo menarik
                saat berbelanja di <?= voucherEscape($namaToko); ?>.
            </p>
        </section>

        <?php if ($pesan !== ''): ?>
            <div class="alert <?= $tipe_pesan === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <?= voucherEscape($pesan); ?>
            </div>
        <?php endif; ?>

        <section class="stats">
            <div class="stat">
                <div class="stat-icon">🎟️</div>

                <div>
                    <span class="stat-label">Total Voucher Saya</span>
                    <strong class="stat-value">
                        <?= count($voucher_saya); ?>
                    </strong>
                </div>
            </div>

            <div class="stat">
                <div class="stat-icon">🎁</div>

                <div>
                    <span class="stat-label">Siap Digunakan</span>
                    <strong class="stat-value">
                        <?= $total_tersedia; ?>
                    </strong>
                </div>
            </div>
        </section>

        <!-- VOUCHER TERSEDIA -->
        <section class="section">
            <div class="section-header">
                <div class="section-title">
                    <h2>Voucher Tersedia</h2>
                    <p>
                        Pilih dan klaim voucher yang ingin kamu gunakan.
                    </p>
                </div>
            </div>

            <div class="voucher-list">
                <?php
                $ada = false;

                foreach ($daftar_voucher as $v):
                    $status = statusVoucher($v);

                    if (
                        in_array(
                            $status,
                            ['Kedaluwarsa', 'Nonaktif', 'Tidak Valid'],
                            true
                        )
                    ) {
                        continue;
                    }

                    $ada = true;

                    $sudah_klaim = !empty($v['id_user_voucher']);

                    $icon = ($v['jenis_voucher'] ?? '') === 'gratis_ongkir'
                        ? '🚚'
                        : '🏷️';

                    $icon_class = ($v['jenis_voucher'] ?? '') === 'gratis_ongkir'
                        ? ''
                        : 'diskon';

                    $status_class = '';

                    if ($status === 'Belum Mulai') {
                        $status_class = 'warning';
                    } elseif ($status === 'Kuota Habis') {
                        $status_class = 'danger';
                    }

                    $syarat = trim((string) ($v['deskripsi'] ?? ''));
                ?>

                    <article class="voucher-card">

                        <div class="voucher-main">
                            <div class="voucher-icon <?= voucherEscape($icon_class); ?>">
                                <?= $icon; ?>
                            </div>

                            <div class="voucher-info">
                                <h3>
                                    <?= voucherEscape($v['nama_voucher']); ?>
                                </h3>

                                <div class="voucher-value">
                                    <?= voucherEscape(nilaiVoucher($v)); ?>
                                </div>

                                <div class="voucher-desc">
                                    Minimal belanja
                                    <?= voucherRupiah($v['minimal_belanja']); ?>
                                </div>
                            </div>

                            <span class="status <?= voucherEscape($status_class); ?>">
                                <?= voucherEscape($status); ?>
                            </span>
                        </div>

                        <div class="voucher-bottom">

                            <button
                                type="button"
                                class="terms-link"
                                onclick="toggleTerms(<?= (int) $v['id_voucher']; ?>, this)"
                                aria-expanded="false"
                            >
                                Baca S&K +
                            </button>

                            <?php if ($sudah_klaim): ?>

                                <button
                                    type="button"
                                    class="claim-button"
                                    disabled
                                >
                                    ✓ Sudah Diklaim
                                </button>

                            <?php elseif ($status === 'Aktif'): ?>

                                <form method="POST" action="voucher.php">
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= voucherEscape($csrf); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="klaim"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_voucher"
                                        value="<?= (int) $v['id_voucher']; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="claim-button"
                                    >
                                        Klaim Voucher
                                    </button>
                                </form>

                            <?php else: ?>

                                <button
                                    type="button"
                                    class="claim-button"
                                    disabled
                                >
                                    <?= voucherEscape($status); ?>
                                </button>

                            <?php endif; ?>

                        </div>

                        <div
                            class="terms"
                            id="terms-<?= (int) $v['id_voucher']; ?>"
                        >
                            <strong>Syarat dan Ketentuan</strong><br>

                            1. Voucher berlaku untuk pelanggan
                            <?= voucherEscape($namaToko); ?>.<br>

                            2. Minimal transaksi:
                            <strong>
                                <?= voucherRupiah($v['minimal_belanja']); ?>
                            </strong><br>

                            3. Periode:
                            <?= voucherTanggal($v['tanggal_mulai']); ?>
                            -
                            <?= voucherTanggal($v['tanggal_berakhir']); ?>
                            <br>

                            <?php if ((float) $v['maksimal_potongan'] > 0): ?>
                                4. Maksimal potongan:
                                <strong>
                                    <?= voucherRupiah($v['maksimal_potongan']); ?>
                                </strong><br>
                            <?php endif; ?>

                            <?php if ($v['kuota_total'] !== null): ?>
                                5. Kuota terbatas sebanyak
                                <?= (int) $v['kuota_total']; ?>
                                voucher.<br>
                            <?php endif; ?>

                            <?php if ($syarat !== ''): ?>
                                <br>
                                <strong>Ketentuan tambahan:</strong><br>
                                <?= nl2br(voucherEscape($syarat)); ?>
                            <?php endif; ?>
                        </div>

                    </article>

                <?php endforeach; ?>

                <?php if (!$ada): ?>
                    <div class="empty">
                        Belum ada voucher yang tersedia saat ini.
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- VOUCHER SAYA -->
        <section class="section">
            <div class="section-header">
                <div class="section-title">
                    <h2>Voucher Saya</h2>
                    <p>
                        Daftar voucher yang sudah berhasil kamu klaim.
                    </p>
                </div>
            </div>

            <?php if (count($voucher_saya) > 0): ?>

                <?php foreach ($voucher_saya as $v): ?>
                    <?php
                    $status_label = 'Tersedia';
                    $status_class = '';

                    if (($v['status_klaim'] ?? '') === 'digunakan') {
                        $status_label = 'Sudah Digunakan';

                    } elseif (($v['status_klaim'] ?? '') === 'kedaluwarsa') {
                        $status_label = 'Kedaluwarsa';
                        $status_class = 'danger';

                    } else {
                        try {
                            $akhir = new DateTime(
                                $v['tanggal_berakhir'],
                                $zona
                            );

                            if (
                                $sekarang > $akhir ||
                                ($v['status'] ?? '') !== 'aktif'
                            ) {
                                $status_label = 'Kedaluwarsa';
                                $status_class = 'danger';
                            }
                        } catch (Throwable $e) {
                            $status_label = 'Tidak Valid';
                            $status_class = 'danger';
                        }
                    }
                    ?>

                    <div class="my-voucher">
                        <div class="my-voucher-top">

                            <div>
                                <h3>
                                    <?= voucherEscape($v['nama_voucher']); ?>
                                </h3>

                                <p>
                                    <?= voucherEscape(nilaiVoucher($v)); ?>
                                </p>

                                <div class="my-voucher-date">
                                    Diklaim pada
                                    <?= voucherTanggal($v['tanggal_klaim']); ?>
                                </div>
                            </div>

                            <span class="status <?= voucherEscape($status_class); ?>">
                                <?= voucherEscape($status_label); ?>
                            </span>

                        </div>
                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty">
                    Kamu belum memiliki voucher.
                    Yuk, klaim voucher yang tersedia!
                </div>

            <?php endif; ?>
        </section>

    </main>

    <footer class="footer">
        <div class="footer-bottom">
            © <?= date('Y'); ?>
            <?= voucherEscape($namaToko); ?>.
            Semua hak dilindungi.
        </div>
    </footer>

    <script>
        function toggleTerms(id, button) {
            const box = document.getElementById('terms-' + id);

            if (!box) {
                return;
            }

            const terbuka = box.classList.toggle('open');

            button.textContent = terbuka
                ? 'Tutup S&K −'
                : 'Baca S&K +';

            button.setAttribute(
                'aria-expanded',
                terbuka ? 'true' : 'false'
            );
        }

        const menuToggle = document.getElementById('menuToggle');
        const navMenu = document.getElementById('navMenu');

        function openMenu() {
            navMenu.classList.add('active');
            menuToggle.classList.add('active');

            menuToggle.setAttribute('aria-expanded', 'true');
            menuToggle.setAttribute(
                'aria-label',
                'Tutup menu navigasi'
            );

            document.body.classList.add('menu-open');
        }

        function closeMenu() {
            navMenu.classList.remove('active');
            menuToggle.classList.remove('active');

            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.setAttribute(
                'aria-label',
                'Buka menu navigasi'
            );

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
            link.addEventListener('click', closeMenu);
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
