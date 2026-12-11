
<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

$pengaturanToko = ambilPengaturanToko($conn);

// =========================================================
// AUTH
// =========================================================
if (
    empty($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'pelanggan'
) {
    header('Location: ../auth/login.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';
$csrf = csrf_token();

// =========================================================
// HELPER
// =========================================================
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/** Membentuk URL logo/favicon dari path yang disimpan Pengaturan Toko. */
function pesananAssetUrl(?string $path, string $fallback): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return $fallback;
    }

    if (
        $path !== strip_tags($path) ||
        str_contains($path, '..') ||
        preg_match('/[\x00-\x1F\x7F]/', $path)
    ) {
        return $fallback;
    }

    if (filter_var($path, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string) parse_url($path, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $path : $fallback;
    }

    $path = ltrim(str_replace('\\', '/', $path), '/');

    if (str_starts_with($path, 'uploads/') || str_starts_with($path, 'assets/')) {
        return '../' . $path;
    }

    return '../uploads/' . rawurlencode(basename($path));
}

$namaToko = trim((string) ($pengaturanToko['nama_toko'] ?? 'Toko Malaya'));
if ($namaToko === '') {
    $namaToko = 'Toko Malaya';
}

$logoToko = pesananAssetUrl(
    $pengaturanToko['logo'] ?? '',
    '../assets/SembakoKu (3).png'
);

$faviconToko = pesananAssetUrl(
    $pengaturanToko['favicon'] ?? '',
    $logoToko
);

$versiAsetToko = rawurlencode((string) ($pengaturanToko['updated_at'] ?? time()));

function status_class($status): string
{
    $classes = [
        'menunggu' => 'menunggu',
        'diproses' => 'diproses',
        'dikirim' => 'dikirim',
        'selesai' => 'selesai',
        'dibatalkan' => 'dibatalkan'
    ];

    return $classes[$status] ?? 'menunggu';
}

function status_label($status): string
{
    $labels = [
        'menunggu' => 'Menunggu',
        'diproses' => 'Diproses',
        'dikirim' => 'Dikirim',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst((string) $status);
}

function status_pembayaran_label($status): string
{
    $labels = [
        'belum_bayar' => 'Belum Bayar',
        'menunggu_verifikasi' => 'Menunggu Verifikasi',
        'terverifikasi' => 'Terverifikasi',
        'ditolak' => 'Bukti Ditolak'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
}

function redirect_pesanan(string $type, string $message): void
{
    header('Location: pesanan.php?' . $type . '=' . urlencode($message));
    exit;
}

/**
 * Pemeriksaan tabel.
 *
 * SHOW TABLES LIKE tidak menggunakan placeholder prepared statement
 * pada MariaDB yang digunakan aplikasi ini.
 */
function table_exists(mysqli $conn, string $table): bool
{
    $allowed = ['retur', 'keranjang', 'testimoni'];

    if (!in_array($table, $allowed, true)) {
        return false;
    }

    $table_safe = mysqli_real_escape_string($conn, $table);

    try {
        $result = mysqli_query(
            $conn,
            "SHOW TABLES LIKE '{$table_safe}'"
        );

        if (!$result) {
            error_log('Pemeriksaan tabel gagal: ' . mysqli_error($conn));
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);

        return $exists;
    } catch (Throwable $e) {
        error_log('Pemeriksaan tabel gagal: ' . $e->getMessage());
        return false;
    }
}

/**
 * Pemeriksaan kolom.
 *
 * Nama tabel dan kolom dibatasi menggunakan allowlist.
 * Placeholder tidak digunakan pada SHOW COLUMNS.
 */
function column_exists(mysqli $conn, string $table, string $column): bool
{
    $allowed = [
        'retur' => ['jenis_retur']
    ];

    if (
        !isset($allowed[$table]) ||
        !in_array($column, $allowed[$table], true)
    ) {
        return false;
    }

    try {
        $result = mysqli_query(
            $conn,
            "SHOW COLUMNS FROM `{$table}` LIKE '" .
            mysqli_real_escape_string($conn, $column) .
            "'"
        );

        if (!$result) {
            error_log('Pemeriksaan kolom gagal: ' . mysqli_error($conn));
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);

        return $exists;
    } catch (Throwable $e) {
        error_log('Pemeriksaan kolom gagal: ' . $e->getMessage());
        return false;
    }
}

// =========================================================
// CEK TABEL PENDUKUNG
// =========================================================
$retur_exists = table_exists($conn, 'retur');

$retur_has_jenis = $retur_exists
    ? column_exists($conn, 'retur', 'jenis_retur')
    : false;

$testimoni_exists = table_exists($conn, 'testimoni');
$keranjang_exists = table_exists($conn, 'keranjang');

// =========================================================
// UPLOAD BUKTI PEMBAYARAN QRIS
// =========================================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'upload_bukti_pembayaran'
) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        redirect_pesanan('error', 'Sesi keamanan tidak valid. Muat ulang halaman.');
    }

    $id_pesanan_upload = filter_input(
        INPUT_POST,
        'id_pesanan',
        FILTER_VALIDATE_INT
    );

    if (!$id_pesanan_upload || $id_pesanan_upload < 1) {
        redirect_pesanan('error', 'Data pesanan tidak valid.');
    }

    if (
        !isset($_FILES['bukti_pembayaran']) ||
        !is_array($_FILES['bukti_pembayaran'])
    ) {
        redirect_pesanan('error', 'Silakan pilih bukti pembayaran.');
    }

    $file = $_FILES['bukti_pembayaran'];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        redirect_pesanan(
            'error',
            'Upload gagal. Silakan pilih ulang file bukti pembayaran.'
        );
    }

    if (
        empty($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        redirect_pesanan('error', 'File upload tidak valid.');
    }

    $batas_ukuran = 3 * 1024 * 1024;

    if ($file['size'] <= 0 || $file['size'] > $batas_ukuran) {
        redirect_pesanan(
            'error',
            'Ukuran file harus lebih dari 0 dan maksimal 3 MB.'
        );
    }

    // Pastikan pesanan milik pelanggan yang sedang login.
    $stmt = mysqli_prepare($conn, "
        SELECT
            id_pesanan,
            metode_pembayaran,
            status,
            status_pembayaran,
            bukti_pembayaran
        FROM pesanan
        WHERE id_pesanan = ?
          AND id_user = ?
        LIMIT 1
    ");

    if (!$stmt) {
        error_log('Pesanan upload: gagal menyiapkan query pemeriksaan pesanan.');
        redirect_pesanan('error', 'Gagal memeriksa data pesanan.');
    }

    mysqli_stmt_bind_param($stmt, 'ii', $id_pesanan_upload, $id_user);
    mysqli_stmt_execute($stmt);

    $order_upload = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt)
    );

    mysqli_stmt_close($stmt);

    if (!$order_upload) {
        redirect_pesanan('error', 'Pesanan tidak ditemukan.');
    }

    if (
        strtoupper(trim((string) $order_upload['metode_pembayaran'])) !== 'QRIS'
    ) {
        redirect_pesanan(
            'error',
            'Upload bukti hanya berlaku untuk pembayaran QRIS.'
        );
    }

    if (
        in_array(
            $order_upload['status'],
            ['dibatalkan', 'selesai'],
            true
        )
    ) {
        redirect_pesanan(
            'error',
            'Pesanan ini sudah tidak dapat menerima bukti pembayaran.'
        );
    }

    $status_bayar = $order_upload['status_pembayaran'] ?? 'belum_bayar';

    if (!in_array($status_bayar, ['belum_bayar', 'ditolak'], true)) {
        redirect_pesanan(
            'error',
            'Bukti pembayaran tidak dapat diunggah pada status ini.'
        );
    }

    // Validasi MIME berdasarkan isi file.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed_types[$mime])) {
        redirect_pesanan('error', 'Format file harus JPG, PNG, atau WEBP.');
    }

    // Pastikan file benar-benar dapat dibaca sebagai gambar.
    $image_info = @getimagesize($file['tmp_name']);

    if (
        $image_info === false ||
        !isset($image_info['mime']) ||
        $image_info['mime'] !== $mime
    ) {
        redirect_pesanan('error', 'File yang dipilih bukan gambar yang valid.');
    }

    $folder_upload = __DIR__ . '/../uploads/bukti_pembayaran/';

    if (
        !is_dir($folder_upload) &&
        !mkdir($folder_upload, 0755, true)
    ) {
        error_log('Pesanan upload: gagal membuat folder bukti pembayaran.');
        redirect_pesanan('error', 'Folder upload tidak dapat dibuat.');
    }

    if (!is_writable($folder_upload)) {
        error_log('Pesanan upload: folder bukti pembayaran tidak writable.');
        redirect_pesanan('error', 'Folder upload tidak dapat digunakan.');
    }

    $nama_file = 'bukti_' . $id_user . '_' . $id_pesanan_upload . '_' .
        bin2hex(random_bytes(16)) . '.' . $allowed_types[$mime];

    $path_file = $folder_upload . $nama_file;
    $path_database = 'uploads/bukti_pembayaran/' . $nama_file;

    if (!move_uploaded_file($file['tmp_name'], $path_file)) {
        redirect_pesanan('error', 'Gagal menyimpan bukti pembayaran.');
    }

    // Update bersyarat untuk mencegah perubahan status yang sudah berubah.
    $stmt = mysqli_prepare($conn, "
        UPDATE pesanan
        SET
            bukti_pembayaran = ?,
            status_pembayaran = 'menunggu_verifikasi'
        WHERE id_pesanan = ?
          AND id_user = ?
          AND metode_pembayaran = 'QRIS'
          AND status NOT IN ('dibatalkan', 'selesai')
          AND status_pembayaran IN ('belum_bayar', 'ditolak')
    ");

    if (!$stmt) {
        @unlink($path_file);
        error_log('Pesanan upload: gagal menyiapkan query penyimpanan bukti.');
        redirect_pesanan('error', 'Gagal memproses bukti pembayaran.');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'sii',
        $path_database,
        $id_pesanan_upload,
        $id_user
    );

    mysqli_stmt_execute($stmt);

    $berhasil_upload = mysqli_stmt_affected_rows($stmt) === 1;

    mysqli_stmt_close($stmt);

    if (!$berhasil_upload) {
        @unlink($path_file);

        redirect_pesanan(
            'error',
            'Status pesanan berubah atau bukti tidak dapat disimpan. Muat ulang halaman.'
        );
    }

    // Hapus bukti lama hanya jika berada di folder bukti pembayaran.
    $bukti_lama = (string) ($order_upload['bukti_pembayaran'] ?? '');

    if ($bukti_lama !== '') {
        $nama_lama = basename($bukti_lama);

        if (
            $nama_lama !== '' &&
            $nama_lama === $bukti_lama &&
            preg_match(
                '/^bukti_[a-zA-Z0-9_-]+\.(jpg|png|webp)$/i',
                $nama_lama
            )
        ) {
            $path_lama = $folder_upload . $nama_lama;

            if (is_file($path_lama)) {
                @unlink($path_lama);
            }
        }
    }

    redirect_pesanan(
        'success',
        'Bukti pembayaran berhasil diunggah. Silakan tunggu verifikasi kasir.'
    );
}

// =========================================================
// TANDAI PESANAN SELESAI
// =========================================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['aksi'] ?? '') === 'tandai_selesai'
) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        redirect_pesanan('error', 'Sesi keamanan tidak valid. Muat ulang halaman.');
    }

    $id_pesanan_post = filter_input(
        INPUT_POST,
        'id_pesanan',
        FILTER_VALIDATE_INT
    );

    if (!$id_pesanan_post || $id_pesanan_post < 1) {
        redirect_pesanan('error', 'Data pesanan tidak valid.');
    }

    if ($retur_exists && $retur_has_jenis) {
        $sql_update = "
            UPDATE pesanan
            SET status = 'selesai'
            WHERE id_pesanan = ?
              AND id_user = ?
              AND status = 'dikirim'
              AND NOT EXISTS (
                  SELECT 1
                  FROM retur r
                  WHERE r.id_pesanan = pesanan.id_pesanan
                    AND (
                        r.status IN ('menunggu', 'disetujui', 'diproses')
                        OR (
                            r.status = 'selesai'
                            AND r.jenis_retur <> 'barang'
                        )
                    )
              )
        ";
    } elseif ($retur_exists) {
        $sql_update = "
            UPDATE pesanan
            SET status = 'selesai'
            WHERE id_pesanan = ?
              AND id_user = ?
              AND status = 'dikirim'
              AND NOT EXISTS (
                  SELECT 1
                  FROM retur r
                  WHERE r.id_pesanan = pesanan.id_pesanan
                    AND r.status IN (
                        'menunggu',
                        'disetujui',
                        'diproses',
                        'selesai'
                    )
              )
        ";
    } else {
        $sql_update = "
            UPDATE pesanan
            SET status = 'selesai'
            WHERE id_pesanan = ?
              AND id_user = ?
              AND status = 'dikirim'
        ";
    }

    $stmt = mysqli_prepare($conn, $sql_update);

    if (!$stmt) {
        error_log('Pesanan selesai: gagal menyiapkan query perubahan status.');
        redirect_pesanan('error', 'Gagal memproses pesanan.');
    }

    mysqli_stmt_bind_param($stmt, 'ii', $id_pesanan_post, $id_user);
    mysqli_stmt_execute($stmt);

    $berhasil = mysqli_stmt_affected_rows($stmt) === 1;

    mysqli_stmt_close($stmt);

    if ($berhasil) {
        redirect_pesanan(
            'success',
            'Pesanan berhasil diselesaikan. Terima kasih sudah berbelanja!'
        );
    }

    redirect_pesanan(
        'error',
        'Pesanan belum dapat diselesaikan. Periksa kembali status pesanan atau retur.'
    );
}

// =========================================================
// NOTIFIKASI
// =========================================================
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// =========================================================
// JUMLAH KERANJANG
// =========================================================
$total_keranjang = 0;

if ($keranjang_exists) {
    $stmt = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(jumlah), 0) AS total
        FROM keranjang
        WHERE id_user = ?
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);

        $cart = mysqli_fetch_assoc(
            mysqli_stmt_get_result($stmt)
        );

        $total_keranjang = (int) ($cart['total'] ?? 0);

        mysqli_stmt_close($stmt);
    }
}

// =========================================================
// DATA PESANAN
// =========================================================
$pesanan = [];

if ($retur_exists) {
    $jenis_retur_select = $retur_has_jenis
        ? 'r.jenis_retur'
        : 'NULL AS jenis_retur';

    $sql_pesanan = "
        SELECT
            p.id_pesanan,
            p.tanggal_pesanan,
            p.total_harga,
            p.metode_pembayaran,
            p.status,
            p.status_pembayaran,
            p.bukti_pembayaran,
            r.id_retur,
            r.status AS status_retur,
            $jenis_retur_select
        FROM pesanan p
        LEFT JOIN retur r
            ON r.id_retur = (
                SELECT MAX(r2.id_retur)
                FROM retur r2
                WHERE r2.id_pesanan = p.id_pesanan
            )
        WHERE p.id_user = ?
        ORDER BY p.id_pesanan DESC
    ";
} else {
    $sql_pesanan = "
        SELECT
            p.id_pesanan,
            p.tanggal_pesanan,
            p.total_harga,
            p.metode_pembayaran,
            p.status,
            p.status_pembayaran,
            p.bukti_pembayaran,
            NULL AS id_retur,
            NULL AS status_retur,
            NULL AS jenis_retur
        FROM pesanan p
        WHERE p.id_user = ?
        ORDER BY p.id_pesanan DESC
    ";
}

$stmt = mysqli_prepare($conn, $sql_pesanan);

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $pesanan[] = $row;
    }

    mysqli_stmt_close($stmt);
} else {
    error_log('Pesanan pelanggan: gagal mengambil daftar pesanan.');
    $error = 'Data pesanan belum dapat dimuat. Silakan coba kembali.';
}

// =========================================================
// DETAIL BARANG PESANAN
// =========================================================
$detail_pesanan = [];

if (!empty($pesanan)) {
    $stmt = mysqli_prepare($conn, "
        SELECT
            dp.id_detail,
            dp.id_pesanan,
            dp.jumlah,
            dp.harga,
            dp.subtotal,
            b.nama_barang,
            b.satuan,
            b.gambar
        FROM detail_pesanan dp
        INNER JOIN pesanan p
            ON p.id_pesanan = dp.id_pesanan
        LEFT JOIN barang b
            ON b.id_barang = dp.id_barang
        WHERE p.id_user = ?
        ORDER BY dp.id_detail ASC
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);

        $result_detail = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result_detail)) {
            $detail_pesanan[(int) $row['id_pesanan']][] = $row;
        }

        mysqli_stmt_close($stmt);
    } else {
        error_log('Pesanan pelanggan: gagal mengambil detail barang.');
    }
}

// =========================================================
// PESANAN YANG SUDAH DIULAS
// =========================================================
$pesanan_sudah_diulas = [];

if ($testimoni_exists) {
    $stmt = mysqli_prepare($conn, "
        SELECT id_pesanan
        FROM testimoni
        WHERE id_user = ?
    ");

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $id_user);
        mysqli_stmt_execute($stmt);

        $result_ulasan = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result_ulasan)) {
            $pesanan_sudah_diulas[] = (int) $row['id_pesanan'];
        }

        mysqli_stmt_close($stmt);
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pesanan Saya - <?= e($namaToko) ?></title>
<link rel="icon" href="<?= e($faviconToko) ?>?v=<?= e($versiAsetToko) ?>">
<link rel="shortcut icon" href="<?= e($faviconToko) ?>?v=<?= e($versiAsetToko) ?>">

<style>
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#f8fafc;color:#1f2937}
body.menu-open{overflow:hidden}
a{text-decoration:none}

/* NAVBAR */
.navbar{position:sticky;top:0;z-index:1000;background:#fff;border-bottom:1px solid #e5e7eb;box-shadow:0 2px 10px rgba(15,23,42,.05)}
.navbar-inner{position:relative;max-width:1200px;min-height:72px;margin:0 auto;padding:0 24px;display:flex;align-items:center;justify-content:space-between;gap:22px}
.logo{display:flex;align-items:center;gap:10px;color:#153b63;flex-shrink:0}
.logo-icon{width:42px;height:42px;display:flex;align-items:center;justify-content:center;background:#1677d2;border-radius:11px;overflow:hidden}
.logo-icon img{width:36px;height:36px;object-fit:contain}
.logo-text{font-size:20px;font-weight:bold}
.nav-menu{display:flex;align-items:center;gap:25px;margin-left:auto}
.nav-menu a{position:relative;padding:26px 0;color:#4b5563;font-size:14px;font-weight:600;white-space:nowrap}
.nav-menu a:hover,.nav-menu a.active{color:#1677d2}
.nav-menu a.active:after{content:"";position:absolute;left:0;right:0;bottom:17px;height:2px;background:#1677d2;border-radius:2px}
.nav-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
.cart-button{position:relative;display:flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:9px;background:#f1f6fc;color:#1677d2;font-size:20px;flex-shrink:0}
.cart-badge{position:absolute;top:-5px;right:-5px;min-width:19px;height:19px;padding:0 5px;display:flex;align-items:center;justify-content:center;background:#dc3545;color:#fff;border-radius:20px;font-size:10px;font-weight:bold}
.profile-button{display:flex;align-items:center;gap:8px;padding:9px 13px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:9px;color:#374151;font-size:13px;font-weight:600}
.profile-button:hover{border-color:#1677d2;color:#1677d2}
.logout-button{display:flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:8px;background:#fff;border:1px solid #dbe3ec;color:#6b7280;font-size:13px;font-weight:bold}
.logout-button:hover{background:#f8fafc;color:#dc3545;border-color:#f1b5bc}
.mobile-logout-form,.logout-form{margin:0;padding:0;border:0;background:transparent}
button.logout-button,button.mobile-logout-link{font-family:inherit;cursor:pointer}
button.logout-button{appearance:none}
.menu-toggle{display:none;width:40px;height:40px;padding:9px;border:1px solid #e5e7eb;border-radius:9px;background:#fff;cursor:pointer;flex-shrink:0;align-items:center;justify-content:center;flex-direction:column;gap:5px}
.menu-toggle span{display:block;width:19px;height:2px;border-radius:3px;background:#153b63;transition:.25s}
.menu-toggle.active span:nth-child(1){transform:translateY(7px) rotate(45deg)}
.menu-toggle.active span:nth-child(2){opacity:0}
.menu-toggle.active span:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
.mobile-profile-link,.mobile-logout-form{display:none}
.mobile-logout-link{border:0;background:transparent;padding:13px 12px;font-size:14px;font-weight:600;text-align:left;width:100%}

/* MAIN */
.main{max-width:1050px;margin:0 auto;padding:30px 24px 50px}
.page-header{margin-bottom:22px}
.page-header h1{margin:0 0 6px;color:#153b63;font-size:27px}
.page-header p{margin:0;color:#6b7280;font-size:13px}
.alert{margin-bottom:15px;padding:11px 14px;border-radius:8px;font-size:13px}
.alert-success{background:#dcfce7;color:#166534}
.alert-error{background:#fee2e2;color:#991b1b}

/* ORDER */
.order-list{display:flex;flex-direction:column;gap:13px}
.order-card{background:#fff;border:1px solid #e5e7eb;border-radius:11px;overflow:hidden}
.order-header{min-height:57px;padding:12px 17px;display:flex;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #edf0f4}
.order-number{color:#153b63;font-size:14px;font-weight:bold}
.order-date{margin-top:4px;color:#8490a0;font-size:11px}
.status,.payment-badge{display:inline-flex;align-items:center;justify-content:center;padding:6px 10px;border-radius:20px;font-size:11px;font-weight:bold;white-space:nowrap}
.menunggu,.payment-belum,.retur-menunggu{background:#fef3c7;color:#92400e}
.diproses,.payment-menunggu,.retur-disetujui{background:#dbeafe;color:#1e40af}
.dikirim,.retur-diproses{background:#ede9fe;color:#5b21b6}
.selesai,.payment-terverifikasi,.retur-selesai{background:#dcfce7;color:#166534}
.dibatalkan,.payment-ditolak,.retur-ditolak{background:#fee2e2;color:#991b1b}
.order-body{padding:15px 17px}
.order-summary{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 25px}
.summary-item{display:flex;flex-direction:column;gap:5px}
.summary-label{color:#8490a0;font-size:11px}
.summary-value{color:#374151;font-size:13px;font-weight:600}
.summary-total{color:#1677d2;font-size:17px;font-weight:bold}
.payment-status{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.payment-note{margin-top:14px;padding:11px 12px;border-radius:8px;background:#eff6ff;color:#1e40af;font-size:12px;line-height:1.6}
.payment-note.warning{background:#fff7ed;color:#9a3412}
.payment-note.success{background:#dcfce7;color:#166534}

/* UPLOAD */
.upload-proof{margin-top:14px;padding-top:13px;border-top:1px solid #edf0f4}
.upload-proof label{display:block;margin-bottom:7px;color:#153b63;font-size:12px;font-weight:bold}
.upload-proof input[type=file]{width:100%;max-width:420px;padding:9px;background:#fff;border:1px solid #dbe3ec;border-radius:7px;font-size:12px}
.upload-help{margin:6px 0 10px;color:#8490a0;font-size:11px}
.btn-upload{padding:10px 15px;border:0;border-radius:7px;background:#1677d2;color:#fff;font-size:12px;font-weight:bold;cursor:pointer}
.btn-upload:hover{background:#125ca3}
.proof-preview{margin-top:10px}
.proof-preview a{color:#1677d2;font-size:12px;font-weight:bold;text-decoration:underline}

/* DETAIL */
.detail-toggle{margin-top:16px;width:100%;padding:11px 13px;display:flex;align-items:center;justify-content:space-between;gap:10px;background:#f8fbff;border:1px solid #dbeafe;border-radius:8px;color:#1677d2;font-size:12px;font-weight:bold;cursor:pointer}
.detail-toggle:hover{background:#eff6ff}
.detail-toggle-left{display:flex;align-items:center;gap:8px}
.detail-count{padding:3px 8px;background:#e0efff;color:#125ca3;border-radius:20px;font-size:10px}
.detail-arrow{font-size:15px;transition:transform .2s}
.detail-toggle[aria-expanded=true] .detail-arrow{transform:rotate(180deg)}
.detail-panel{display:none;margin-top:10px;padding:12px;background:#fafcff;border:1px solid #edf0f4;border-radius:8px}
.detail-panel.open{display:block}
.detail-heading{margin:0 0 10px;color:#153b63;font-size:12px;font-weight:bold}
.product-item{display:flex;align-items:center;gap:11px;padding:10px 0;border-bottom:1px solid #edf0f4}
.product-item:last-child{border-bottom:none}
.product-image{width:48px;height:48px;flex-shrink:0;display:flex;align-items:center;justify-content:center;overflow:hidden;background:#fff;border:1px solid #e5e7eb;border-radius:7px;color:#94a3b8;font-size:20px}
.product-image img{width:100%;height:100%;object-fit:contain}
.product-info{flex:1;min-width:0}
.product-name{margin-bottom:5px;color:#1f2937;font-size:12px;font-weight:600;overflow-wrap:anywhere}
.product-meta{color:#8490a0;font-size:11px;line-height:1.5}
.product-subtotal{color:#1677d2;font-size:12px;font-weight:bold;white-space:nowrap}
.detail-empty{padding:12px 0;color:#8490a0;font-size:12px}

/* FOOTER ORDER */
.order-footer{min-height:58px;padding:11px 17px;display:flex;align-items:center;justify-content:flex-end;gap:9px;flex-wrap:wrap;border-top:1px solid #edf0f4;background:#fafbfc}
.btn-selesai,.btn-ulasan,.btn-sudah-ulasan,.btn-retur,.status-retur{display:inline-flex;align-items:center;justify-content:center;padding:9px 12px;border-radius:7px;font-size:12px;font-weight:bold}
.btn-selesai{border:0;background:#15803d;color:#fff;cursor:pointer}
.btn-ulasan{background:#1677d2;color:#fff}
.btn-sudah-ulasan{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
.btn-retur{background:#fff7ed;color:#c2410c;border:1px solid #fed7aa}
.status-retur{font-size:11px}

/* EMPTY / FOOTER */
.empty-state{padding:55px 20px;background:#fff;border:1px solid #e5e7eb;border-radius:11px;text-align:center}
.empty-icon{margin-bottom:10px;font-size:42px}
.empty-state h2{margin:0 0 8px;color:#153b63;font-size:19px}
.empty-state p{color:#6b7280;font-size:13px}
.btn-shopping{display:inline-block;margin-top:10px;padding:10px 16px;border-radius:7px;background:#1677d2;color:#fff;font-size:12px;font-weight:bold}
.footer{margin-top:35px;padding:20px 0;border-top:1px solid #e5e7eb;color:#6b7280;font-size:12px;text-align:center}

/* RESPONSIVE */
@media(max-width:1050px){
    .navbar-inner{gap:14px;padding:0 18px}
    .nav-menu{gap:15px}
    .nav-menu a{font-size:13px}
    .profile-button{display:none}
}
@media(max-width:900px){
    .navbar-inner{min-height:66px;padding:0 16px;gap:12px}
    .logo-text{font-size:18px}
    .logo-icon{width:39px;height:39px}
    .logo-icon img{width:33px;height:33px}
    .menu-toggle{display:flex;margin-left:auto}
    .nav-menu{position:absolute;top:calc(100% + 1px);left:0;right:0;z-index:1100;display:none;flex-direction:column;align-items:stretch;gap:0;margin:0;padding:8px 16px 14px;background:#fff;border-top:1px solid #edf0f4;border-bottom:1px solid #e5e7eb;box-shadow:0 10px 18px rgba(15,23,42,.09)}
    .nav-menu.active{display:flex}
    .nav-menu a{display:block;padding:13px 12px;border-radius:7px;font-size:14px}
    .nav-menu a:hover,.nav-menu a.active{background:#f1f6fc}
    .nav-menu a.active:after{display:none}
    .nav-right{margin-left:0;gap:8px}
    .profile-button,.logout-button{display:none}
    .mobile-profile-link,.mobile-logout-form{display:block}
    .mobile-profile-link{margin-top:5px;border-top:1px solid #edf0f4}
    .mobile-logout-link{color:#dc3545!important}
    .main{padding:25px 18px 40px}
}
@media(max-width:600px){
    .navbar-inner{min-height:62px;padding:0 12px;gap:8px}
    .logo{gap:7px}
    .logo-text{font-size:16px}
    .logo-icon{width:36px;height:36px}
    .logo-icon img{width:31px;height:31px}
    .menu-toggle{width:37px;height:37px;padding:8px}
    .nav-right{gap:7px}
    .cart-button{width:37px;height:37px;font-size:18px}
    .main{padding:22px 14px 35px}
}
@media(max-width:480px){
    .page-header h1{font-size:23px}
    .order-summary{grid-template-columns:1fr 1fr;gap:13px 12px}
    .order-header{padding:11px 13px}
    .order-body{padding:13px}
    .order-footer{padding:11px 13px;justify-content:flex-start}
    .btn-selesai,.btn-ulasan,.btn-sudah-ulasan,.btn-retur{padding:9px 10px}
    .product-item{gap:8px}
    .product-image{width:42px;height:42px}
    .product-subtotal{font-size:11px}
}
@media(max-width:360px){
    .logo-text{font-size:14px}
    .navbar-inner{padding:0 9px;gap:6px}
    .nav-right{gap:5px}
    .order-summary{gap:12px 8px}
    .summary-value{font-size:12px}
    .summary-total{font-size:15px}
}
</style>
</head>

<body>

<header class="navbar">
    <div class="navbar-inner">

        <a href="dashboard.php" class="logo">
            <div class="logo-icon">
                <img src="<?= e($logoToko) ?>?v=<?= e($versiAsetToko) ?>" alt="Logo <?= e($namaToko) ?>">
            </div>
            <div class="logo-text"><?= e($namaToko) ?></div>
        </a>

        <button
            type="button"
            class="menu-toggle"
            id="menuToggle"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="navMenu"
        >
            <span></span><span></span><span></span>
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php">Beranda</a>
            <a href="produk.php">Produk</a>
            <a href="wishlist.php">Wishlist</a>
            <a href="pesanan.php" class="active">Pesanan</a>
            <a href="voucher.php">Voucher</a>
            <a href="profil.php" class="mobile-profile-link">Profil Saya</a>
            <form method="POST" action="../auth/logout.php" class="mobile-logout-form" onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                <?= csrf_field(); ?>
                <button type="submit" class="mobile-logout-link">Logout</button>
            </form>
        </nav>

        <div class="nav-right">
            <a href="keranjang.php" class="cart-button" title="Keranjang" aria-label="Keranjang belanja">
                🛒
                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge"><?= $total_keranjang ?></span>
                <?php endif; ?>
            </a>

            <a href="profil.php" class="profile-button">
                👤 <?= e($nama) ?>
            </a>

            <form method="POST" action="../auth/logout.php" class="logout-form" onsubmit="return confirm('Apakah kamu yakin ingin keluar?')">
                <?= csrf_field(); ?>
                <button type="submit" class="logout-button">Logout</button>
            </form>
        </div>

    </div>
</header>

<main class="main">

    <div class="page-header">
        <h1>Pesanan Saya</h1>
        <p>Lihat riwayat dan pantau status pesanan kamu di <?= e($namaToko) ?>.</p>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">✓ <?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error">⚠ <?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$retur_exists): ?>
        <div class="alert alert-error">
            ⚠ Tabel retur belum tersedia. Fitur pengajuan retur belum dapat digunakan.
        </div>
    <?php endif; ?>

    <?php if (empty($pesanan)): ?>

        <div class="empty-state">
            <div class="empty-icon">📦</div>
            <h2>Belum Ada Pesanan</h2>
            <p>Yuk mulai belanja kebutuhan sehari-hari di <?= e($namaToko) ?>.</p>
            <a href="produk.php" class="btn-shopping">Mulai Belanja</a>
        </div>

    <?php else: ?>

        <div class="order-list">

            <?php foreach ($pesanan as $order): ?>
                <?php
                    $id_pesanan = (int) $order['id_pesanan'];
                    $status = (string) $order['status'];
                    $status_retur = $order['status_retur'] ?? null;
                    $jenis_retur = $order['jenis_retur'] ?? '';

                    $metode_pembayaran = strtoupper(
                        trim((string) ($order['metode_pembayaran'] ?? ''))
                    );

                    $status_bayar = $order['status_pembayaran'] ?? 'belum_bayar';
                    $tanggal_timestamp = strtotime($order['tanggal_pesanan']);

                    $tanggal = $tanggal_timestamp
                        ? date('d/m/Y H:i', $tanggal_timestamp)
                        : '-';

                    $is_qris = $metode_pembayaran === 'QRIS';
                    $bukti = trim((string) ($order['bukti_pembayaran'] ?? ''));

                    // Hanya tampilkan URL bukti yang berada di folder bukti pembayaran.
                    $bukti_url = '';

                    if (
                        $bukti !== '' &&
                        preg_match(
                            '#^uploads/bukti_pembayaran/(bukti_[a-zA-Z0-9_-]+\.(jpg|png|webp))$#i',
                            $bukti
                        )
                    ) {
                        $bukti_url = '../' . $bukti;
                    }

                    $daftar_detail = $detail_pesanan[$id_pesanan] ?? [];
                    $jumlah_jenis = count($daftar_detail);
                    $jumlah_total = 0;

                    foreach ($daftar_detail as $item_detail) {
                        $jumlah_total += (int) $item_detail['jumlah'];
                    }
                ?>

                <article class="order-card">

                    <div class="order-header">
                        <div>
                            <div class="order-number">
                                Pesanan #<?= str_pad($id_pesanan, 5, '0', STR_PAD_LEFT) ?>
                            </div>
                            <div class="order-date"><?= e($tanggal) ?></div>
                        </div>

                        <span class="status <?= e(status_class($status)) ?>">
                            <?= e(status_label($status)) ?>
                        </span>
                    </div>

                    <div class="order-body">

                        <div class="order-summary">

                            <div class="summary-item">
                                <span class="summary-label">Metode Pembayaran</span>
                                <span class="summary-value"><?= e($metode_pembayaran ?: '-') ?></span>
                            </div>

                            <div class="summary-item">
                                <span class="summary-label">Total Pembayaran</span>
                                <span class="summary-total"><?= rupiah($order['total_harga']) ?></span>
                            </div>

                            <div class="summary-item">
                                <span class="summary-label">Jumlah Barang</span>
                                <span class="summary-value">
                                    <?= $jumlah_total ?> barang (<?= $jumlah_jenis ?> jenis)
                                </span>
                            </div>

                            <?php if ($is_qris): ?>
                                <div class="summary-item">
                                    <span class="summary-label">Status Pembayaran</span>
                                    <span class="payment-status">
                                        <?php
                                            $payment_class = 'payment-belum';

                                            if ($status_bayar === 'menunggu_verifikasi') {
                                                $payment_class = 'payment-menunggu';
                                            } elseif ($status_bayar === 'terverifikasi') {
                                                $payment_class = 'payment-terverifikasi';
                                            } elseif ($status_bayar === 'ditolak') {
                                                $payment_class = 'payment-ditolak';
                                            }
                                        ?>
                                        <span class="payment-badge <?= e($payment_class) ?>">
                                            <?= e(status_pembayaran_label($status_bayar)) ?>
                                        </span>
                                    </span>
                                </div>
                            <?php endif; ?>

                        </div>

                        <!-- DETAIL BARANG -->
                        <button
                            type="button"
                            class="detail-toggle"
                            aria-expanded="false"
                            aria-controls="detail-<?= $id_pesanan ?>"
                            onclick="toggleDetail(this)"
                        >
                            <span class="detail-toggle-left">
                                <span>📦</span>
                                <span>Lihat Detail Barang</span>
                                <span class="detail-count"><?= $jumlah_jenis ?> jenis</span>
                            </span>
                            <span class="detail-arrow">⌄</span>
                        </button>

                        <div class="detail-panel" id="detail-<?= $id_pesanan ?>">
                            <div class="detail-heading">Barang yang Dibeli</div>

                            <?php if (!empty($daftar_detail)): ?>

                                <?php foreach ($daftar_detail as $detail): ?>
                                    <?php
                                        $gambar = trim((string) ($detail['gambar'] ?? ''));
                                        $path_gambar = '';
                                        $file_gambar = '';

                                        // Tolak path traversal dan karakter path yang tidak diharapkan.
                                        if (
                                            $gambar !== '' &&
                                            !str_contains($gambar, '..') &&
                                            !str_contains($gambar, '\\') &&
                                            preg_match('#^[a-zA-Z0-9._/-]+$#', $gambar)
                                        ) {
                                            $gambar_rel = ltrim($gambar, '/');
                                            $file_gambar = __DIR__ . '/../uploads/' . $gambar_rel;
                                            $path_gambar = '../uploads/' . $gambar_rel;
                                        }

                                        $nama_barang = $detail['nama_barang'] ?? 'Barang tidak tersedia';
                                    ?>

                                    <div class="product-item">

                                        <div class="product-image">
                                            <?php if ($file_gambar !== '' && is_file($file_gambar)): ?>
                                                <img src="<?= e($path_gambar) ?>" alt="<?= e($nama_barang) ?>">
                                            <?php else: ?>
                                                📦
                                            <?php endif; ?>
                                        </div>

                                        <div class="product-info">
                                            <div class="product-name"><?= e($nama_barang) ?></div>
                                            <div class="product-meta">
                                                <?= (int) $detail['jumlah'] ?>
                                                <?= e($detail['satuan'] ?? '') ?>
                                                × <?= rupiah($detail['harga']) ?>
                                            </div>
                                        </div>

                                        <div class="product-subtotal">
                                            <?= rupiah($detail['subtotal']) ?>
                                        </div>

                                    </div>
                                <?php endforeach; ?>

                            <?php else: ?>
                                <div class="detail-empty">Detail barang tidak ditemukan.</div>
                            <?php endif; ?>
                        </div>

                        <!-- STATUS PEMBAYARAN QRIS -->
                        <?php if ($is_qris): ?>

                            <?php if ($status_bayar === 'terverifikasi'): ?>
                                <div class="payment-note success">
                                    ✓ Pembayaran kamu sudah diverifikasi oleh kasir.
                                </div>

                            <?php elseif ($status_bayar === 'menunggu_verifikasi'): ?>
                                <div class="payment-note">
                                    ✓ Bukti pembayaran sudah diterima.
                                    Silakan tunggu kasir memeriksa pembayaran kamu.
                                </div>

                                <?php if ($bukti_url !== ''): ?>
                                    <div class="proof-preview">
                                        <a href="<?= e($bukti_url) ?>" target="_blank" rel="noopener noreferrer">
                                            Lihat bukti pembayaran
                                        </a>
                                    </div>
                                <?php endif; ?>

                            <?php elseif ($status_bayar === 'ditolak'): ?>
                                <div class="payment-note warning">
                                    Bukti pembayaran sebelumnya ditolak oleh kasir.
                                    Silakan unggah kembali bukti pembayaran yang benar.
                                </div>

                                <?php if ($bukti_url !== ''): ?>
                                    <div class="proof-preview">
                                        <a href="<?= e($bukti_url) ?>" target="_blank" rel="noopener noreferrer">
                                            Lihat bukti pembayaran sebelumnya
                                        </a>
                                    </div>
                                <?php endif; ?>

                            <?php elseif ($status_bayar === 'belum_bayar'): ?>
                                <div class="payment-note warning">
                                    Pembayaran QRIS belum dikonfirmasi.
                                    Jika kamu sudah melakukan pembayaran, silakan unggah bukti pembayaran.
                                </div>
                            <?php endif; ?>

                            <?php if (
                                in_array($status_bayar, ['belum_bayar', 'ditolak'], true) &&
                                !in_array($status, ['dibatalkan', 'selesai'], true)
                            ): ?>
                                <form
                                    method="POST"
                                    action="pesanan.php"
                                    enctype="multipart/form-data"
                                    class="upload-proof"
                                >
                                    <input type="hidden" name="aksi" value="upload_bukti_pembayaran">
                                    <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                                    <label for="bukti_<?= $id_pesanan ?>">Upload Bukti Pembayaran</label>

                                    <input
                                        type="file"
                                        name="bukti_pembayaran"
                                        id="bukti_<?= $id_pesanan ?>"
                                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                        required
                                    >

                                    <p class="upload-help">
                                        Format JPG, PNG, atau WEBP. Maksimal 3 MB.
                                    </p>

                                    <button type="submit" class="btn-upload">
                                        ↑ Kirim Bukti Pembayaran
                                    </button>
                                </form>
                            <?php endif; ?>

                        <?php endif; ?>

                    </div>

                    <!-- AKSI PESANAN -->
                    <div class="order-footer">

                        <?php if ($status === 'dikirim'): ?>

                            <?php if (!$status_retur): ?>

                                <?php if ($retur_exists): ?>
                                    <a href="retur.php?id_pesanan=<?= $id_pesanan ?>" class="btn-retur">
                                        ↩ Ajukan Retur
                                    </a>
                                <?php endif; ?>

                                <form
                                    method="POST"
                                    action="pesanan.php"
                                    onsubmit="return confirm('Pastikan barang sudah diterima dan tidak ingin mengajukan retur. Tandai pesanan selesai?');"
                                >
                                    <input type="hidden" name="aksi" value="tandai_selesai">
                                    <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                                    <button type="submit" class="btn-selesai">
                                        ✓ Tandai Selesai
                                    </button>
                                </form>

                            <?php elseif ($status_retur === 'menunggu'): ?>
                                <span class="status-retur retur-menunggu">
                                    ⏳ Retur Menunggu Pemeriksaan
                                </span>

                            <?php elseif ($status_retur === 'disetujui'): ?>
                                <span class="status-retur retur-disetujui">
                                    ✓ Retur Disetujui
                                </span>

                            <?php elseif ($status_retur === 'diproses'): ?>
                                <span class="status-retur retur-diproses">
                                    📦 Retur Sedang Diproses
                                </span>

                            <?php elseif ($status_retur === 'ditolak'): ?>
                                <span class="status-retur retur-ditolak">
                                    ✕ Retur Ditolak
                                </span>

                                <form
                                    method="POST"
                                    action="pesanan.php"
                                    onsubmit="return confirm('Retur ditolak. Tandai pesanan ini selesai?');"
                                >
                                    <input type="hidden" name="aksi" value="tandai_selesai">
                                    <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                                    <button type="submit" class="btn-selesai">
                                        ✓ Tandai Selesai
                                    </button>
                                </form>

                            <?php elseif ($status_retur === 'selesai'): ?>

                                <?php if ($jenis_retur === 'barang'): ?>
                                    <span class="status-retur retur-selesai">
                                        ✓ Barang Pengganti Telah Dikirim
                                    </span>

                                    <form
                                        method="POST"
                                        action="pesanan.php"
                                        onsubmit="return confirm('Apakah barang pengganti sudah kamu terima? Tandai pesanan selesai?');"
                                    >
                                        <input type="hidden" name="aksi" value="tandai_selesai">
                                        <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

                                        <button type="submit" class="btn-selesai">
                                            ✓ Konfirmasi Barang Diterima
                                        </button>
                                    </form>

                                <?php else: ?>
                                    <span class="status-retur retur-selesai">
                                        ✓ Pengembalian Uang Selesai
                                    </span>
                                <?php endif; ?>

                            <?php endif; ?>

                        <?php endif; ?>

                        <?php if ($status === 'selesai'): ?>

                            <?php if (in_array($id_pesanan, $pesanan_sudah_diulas, true)): ?>
                                <span class="btn-sudah-ulasan">✓ Sudah Diulas</span>
                            <?php else: ?>
                                <a
                                    href="beri_ulasan.php?id_pesanan=<?= $id_pesanan ?>"
                                    class="btn-ulasan"
                                >
                                    ★ Beri Ulasan
                                </a>
                            <?php endif; ?>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <footer class="footer">
        © <?= date('Y') ?> <?= e($namaToko) ?>. Belanja kebutuhan sehari-hari dengan mudah.
    </footer>

</main>

<script>
function toggleDetail(button) {
    const panelId = button.getAttribute('aria-controls');
    const panel = document.getElementById(panelId);

    if (!panel) return;

    const sedangTerbuka = button.getAttribute('aria-expanded') === 'true';

    button.setAttribute('aria-expanded', sedangTerbuka ? 'false' : 'true');
    panel.classList.toggle('open', !sedangTerbuka);

    const label = button.querySelector('.detail-toggle-left span:nth-child(2)');

    if (label) {
        label.textContent = sedangTerbuka
            ? 'Lihat Detail Barang'
            : 'Tutup Detail Barang';
    }
}

// HAMBURGER MENU
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

function openMenu() {
    navMenu.classList.add('active');
    menuToggle.classList.add('active');
    menuToggle.setAttribute('aria-expanded', 'true');
    menuToggle.setAttribute('aria-label', 'Tutup menu navigasi');
    document.body.classList.add('menu-open');
}

function closeMenu() {
    navMenu.classList.remove('active');
    menuToggle.classList.remove('active');
    menuToggle.setAttribute('aria-expanded', 'false');
    menuToggle.setAttribute('aria-label', 'Buka menu navigasi');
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

navMenu.querySelectorAll('a, button').forEach(function(link) {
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
