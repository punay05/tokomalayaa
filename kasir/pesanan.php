
<?php
// =========================================================
// TOKO MALAYA - PESANAN ONLINE KASIR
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

// =========================================================
// HELPER
// =========================================================

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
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

    return $labels[$status] ?? ucfirst((string)$status);
}

function status_class($status): string
{
    $classes = [
        'menunggu' => 'status-menunggu',
        'diproses' => 'status-diproses',
        'dikirim' => 'status-dikirim',
        'selesai' => 'status-selesai',
        'dibatalkan' => 'status-dibatalkan'
    ];

    return $classes[$status] ?? 'status-menunggu';
}

/**
 * Pemeriksaan kolom.
 *
 * SHOW COLUMNS pada MariaDB tidak menggunakan placeholder
 * prepared statement untuk bagian LIKE. Karena itu nama tabel
 * dan kolom divalidasi terlebih dahulu.
 */
function has_column(mysqli $conn, string $table, string $column): bool
{
    if (
        !preg_match('/^[a-zA-Z0-9_]+$/', $table) ||
        !preg_match('/^[a-zA-Z0-9_]+$/', $column)
    ) {
        return false;
    }

    try {
        $result = mysqli_query(
            $conn,
            "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'"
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

/**
 * Menghasilkan URL bukti pembayaran yang hanya mengarah
 * ke folder uploads/bukti_pembayaran.
 */
function bukti_pembayaran_url($path): string
{
    $path = trim((string)$path);

    if ($path === '') {
        return '';
    }

    $path = str_replace('\\', '/', $path);
    $path = ltrim($path, '/');

    if (
        strpos($path, 'uploads/bukti_pembayaran/') !== 0 ||
        strpos($path, '..') !== false ||
        !preg_match('/^[a-zA-Z0-9_\/.-]+$/', $path)
    ) {
        return '';
    }

    return '../' . $path;
}

// =========================================================
// KONEKSI DATABASE
// =========================================================

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('Koneksi database tidak tersedia pada kasir/pesanan.php.');
    http_response_code(500);
    exit('Terjadi kesalahan pada koneksi database.');
}

// =========================================================
// PROSES OTOMATIS VIA PHP CLI
// Jalankan melalui cron / Task Scheduler:
// php /path/to/tokomalaya/kasir/pesanan.php
// =========================================================

if (PHP_SAPI === 'cli') {
    if (!has_column($conn, 'pesanan', 'tanggal_dikirim')) {
        fwrite(
            STDERR,
            "Kolom tanggal_dikirim belum tersedia. Jalankan migrasi SQL terlebih dahulu.\n"
        );
        exit(1);
    }

    try {
        $sqlAuto = "
            UPDATE pesanan
            SET status = 'selesai'
            WHERE status = 'dikirim'
              AND tanggal_dikirim IS NOT NULL
              AND tanggal_dikirim <= DATE_SUB(NOW(), INTERVAL 2 HOUR)
        ";

        if (!mysqli_query($conn, $sqlAuto)) {
            throw new RuntimeException(mysqli_error($conn));
        }

        echo 'Pesanan otomatis selesai: ' .
            mysqli_affected_rows($conn) . PHP_EOL;

        exit(0);
    } catch (Throwable $e) {
        error_log('Otomatisasi pesanan gagal: ' . $e->getMessage());
        fwrite(STDERR, "Gagal memperbarui status pesanan.\n");
        exit(1);
    }
}

// =========================================================
// AUTH
// =========================================================

if (
    !isset($_SESSION['id_user'], $_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
) {
    header('Location: ../auth/login.php');
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Kasir';

// =========================================================
// PEMERIKSAAN STRUKTUR DATABASE
// =========================================================

$detail_has_catatan = has_column($conn, 'detail_pesanan', 'catatan');

$has_status_pembayaran = has_column($conn, 'pesanan', 'status_pembayaran');
$has_bukti_pembayaran = has_column($conn, 'pesanan', 'bukti_pembayaran');
$has_metode_pembayaran = has_column($conn, 'pesanan', 'metode_pembayaran');
$has_tanggal_dikirim = has_column($conn, 'pesanan', 'tanggal_dikirim');

$error = '';
$success = '';

// =========================================================
// CSRF DAN PROSES POST
// =========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

// =========================================================
// VERIFIKASI PEMBAYARAN QRIS
// =========================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['verifikasi_pembayaran'])
) {
    $id_verifikasi = (int)($_POST['id_pesanan'] ?? 0);
    $aksi = (string)($_POST['aksi_pembayaran'] ?? '');

    if (
        !$has_status_pembayaran ||
        !$has_bukti_pembayaran ||
        !$has_metode_pembayaran
    ) {
        $error = 'Kolom pembayaran QRIS belum lengkap.';
    } elseif (
        $id_verifikasi < 1 ||
        !in_array($aksi, ['setujui', 'tolak'], true)
    ) {
        $error = 'Permintaan verifikasi tidak valid.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $stmt = mysqli_prepare(
                $conn,
                "SELECT metode_pembayaran, status_pembayaran, bukti_pembayaran
                 FROM pesanan
                 WHERE id_pesanan = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmt, 'i', $id_verifikasi);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $payment = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (!$payment) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            if (strtoupper((string)$payment['metode_pembayaran']) !== 'QRIS') {
                throw new RuntimeException('Verifikasi hanya berlaku untuk QRIS.');
            }

            if (
                $aksi === 'setujui' &&
                trim((string)$payment['bukti_pembayaran']) === ''
            ) {
                throw new RuntimeException('Bukti pembayaran belum diunggah.');
            }

            if (
                !in_array(
                    (string)$payment['status_pembayaran'],
                    ['menunggu_verifikasi', 'ditolak'],
                    true
                )
            ) {
                throw new RuntimeException('Pembayaran sudah diproses sebelumnya.');
            }

            $status_baru = $aksi === 'setujui'
                ? 'terverifikasi'
                : 'ditolak';

            $update = mysqli_prepare(
                $conn,
                "UPDATE pesanan
                 SET status_pembayaran = ?
                 WHERE id_pesanan = ?
                   AND status_pembayaran IN ('menunggu_verifikasi', 'ditolak')"
            );

            if (!$update) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $update,
                'si',
                $status_baru,
                $id_verifikasi
            );

            if (!mysqli_stmt_execute($update)) {
                throw new RuntimeException(mysqli_stmt_error($update));
            }

            if (mysqli_stmt_affected_rows($update) !== 1) {
                mysqli_stmt_close($update);
                throw new RuntimeException('Status pembayaran tidak berubah.');
            }

            mysqli_stmt_close($update);
            mysqli_commit($conn);

            $nomor = str_pad((string)$id_verifikasi, 5, '0', STR_PAD_LEFT);

            $success = $aksi === 'setujui'
                ? "Pembayaran QRIS pesanan #{$nomor} disetujui. Pastikan dana benar-benar masuk."
                : "Bukti QRIS pesanan #{$nomor} ditolak.";
        } catch (Throwable $e) {
            mysqli_rollback($conn);

            if (
                in_array(
                    $e->getMessage(),
                    [
                        'Pesanan tidak ditemukan.',
                        'Verifikasi hanya berlaku untuk QRIS.',
                        'Bukti pembayaran belum diunggah.',
                        'Pembayaran sudah diproses sebelumnya.',
                        'Status pembayaran tidak berubah.'
                    ],
                    true
                )
            ) {
                $error = $e->getMessage();
            } else {
                error_log('Verifikasi QRIS gagal: ' . $e->getMessage());
                $error = 'Terjadi kesalahan saat memproses pembayaran.';
            }
        }
    }
}

// =========================================================
// UPDATE STATUS PESANAN
// =========================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_status'])
) {
    $id_pesanan_update = (int)($_POST['id_pesanan'] ?? 0);
    $status_baru = trim((string)($_POST['status_baru'] ?? ''));

    $status_valid = [
        'menunggu',
        'diproses',
        'dikirim',
        'selesai',
        'dibatalkan'
    ];

    if ($id_pesanan_update < 1) {
        $error = 'Pesanan tidak valid.';
    } elseif (!in_array($status_baru, $status_valid, true)) {
        $error = 'Status pesanan tidak valid.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $payment_select = $has_status_pembayaran
                ? 'status_pembayaran'
                : "'' AS status_pembayaran";

            $method_select = $has_metode_pembayaran
                ? 'metode_pembayaran'
                : "'' AS metode_pembayaran";

            $stmt = mysqli_prepare(
                $conn,
                "SELECT status, {$method_select}, {$payment_select}
                 FROM pesanan
                 WHERE id_pesanan = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmt, 'i', $id_pesanan_update);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $order_now = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (!$order_now) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            $status_lama = (string)$order_now['status'];

            $is_qris = strtoupper(
                (string)$order_now['metode_pembayaran']
            ) === 'QRIS';

            if (
                $is_qris &&
                in_array($status_baru, ['diproses', 'dikirim', 'selesai'], true) &&
                (string)$order_now['status_pembayaran'] !== 'terverifikasi'
            ) {
                throw new RuntimeException(
                    'Pesanan QRIS belum dapat diproses karena pembayaran belum terverifikasi.'
                );
            }

            $urutan = [
                'menunggu' => 1,
                'diproses' => 2,
                'dikirim' => 3,
                'selesai' => 4
            ];

            $boleh = false;

            if (
                $status_baru === 'dibatalkan' &&
                in_array($status_lama, ['menunggu', 'diproses'], true)
            ) {
                $boleh = true;
            }

            if (
                isset($urutan[$status_lama], $urutan[$status_baru]) &&
                $urutan[$status_baru] === $urutan[$status_lama] + 1
            ) {
                $boleh = true;
            }

            if (
                $status_baru === $status_lama ||
                in_array($status_lama, ['selesai', 'dibatalkan'], true)
            ) {
                $boleh = false;
            }

            if (!$boleh) {
                throw new RuntimeException('Perubahan status tidak diperbolehkan.');
            }

            if (
                $has_tanggal_dikirim &&
                $status_baru === 'dikirim'
            ) {
                $update = mysqli_prepare(
                    $conn,
                    "UPDATE pesanan
                     SET status = ?, tanggal_dikirim = NOW()
                     WHERE id_pesanan = ? AND status = ?"
                );
            } else {
                $update = mysqli_prepare(
                    $conn,
                    "UPDATE pesanan
                     SET status = ?
                     WHERE id_pesanan = ? AND status = ?"
                );
            }

            if (!$update) {
                throw new RuntimeException(mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $update,
                'sis',
                $status_baru,
                $id_pesanan_update,
                $status_lama
            );

            if (!mysqli_stmt_execute($update)) {
                throw new RuntimeException(mysqli_stmt_error($update));
            }

            if (mysqli_stmt_affected_rows($update) !== 1) {
                mysqli_stmt_close($update);
                throw new RuntimeException('Status pesanan gagal diperbarui.');
            }

            mysqli_stmt_close($update);
            mysqli_commit($conn);

            $nomor = str_pad(
                (string)$id_pesanan_update,
                5,
                '0',
                STR_PAD_LEFT
            );

            $success = "Status pesanan #{$nomor} berhasil diubah menjadi " .
                status_label($status_baru) . '.';
        } catch (Throwable $e) {
            mysqli_rollback($conn);

            $pesan_validasi = [
                'Pesanan tidak ditemukan.',
                'Pesanan QRIS belum dapat diproses karena pembayaran belum terverifikasi.',
                'Perubahan status tidak diperbolehkan.',
                'Status pesanan gagal diperbarui.'
            ];

            if (in_array($e->getMessage(), $pesan_validasi, true)) {
                $error = $e->getMessage();
            } else {
                error_log('Update status pesanan gagal: ' . $e->getMessage());
                $error = 'Terjadi kesalahan saat memperbarui status pesanan.';
            }
        }
    }
}

// =========================================================
// FILTER STATUS
// =========================================================

$filter_status = trim((string)($_GET['status'] ?? ''));

$status_filter_valid = [
    '',
    'menunggu',
    'diproses',
    'dikirim',
    'selesai',
    'dibatalkan'
];

if (!in_array($filter_status, $status_filter_valid, true)) {
    $filter_status = '';
}

// =========================================================
// AMBIL DAFTAR PESANAN
// =========================================================

$pesanan = [];

$method_select = $has_metode_pembayaran
    ? 'p.metode_pembayaran'
    : "'' AS metode_pembayaran";

$payment_select = $has_status_pembayaran
    ? 'p.status_pembayaran'
    : "'' AS status_pembayaran";

$proof_select = $has_bukti_pembayaran
    ? 'p.bukti_pembayaran'
    : "'' AS bukti_pembayaran";

$sql = "
    SELECT
        p.id_pesanan,
        p.id_user,
        p.tanggal_pesanan,
        p.total_harga,
        p.alamat_pengiriman,
        {$method_select},
        p.status,
        {$payment_select},
        {$proof_select},
        u.nama,
        u.email,
        COUNT(DISTINCT dp.id_detail) AS jumlah_jenis_barang,
        COALESCE(SUM(dp.jumlah), 0) AS total_barang
    FROM pesanan p
    INNER JOIN users u
        ON p.id_user = u.id_user
    LEFT JOIN detail_pesanan dp
        ON p.id_pesanan = dp.id_pesanan
";

if ($filter_status !== '') {
    $sql .= " WHERE p.status = ?";
}

$sql .= "
    GROUP BY
        p.id_pesanan,
        p.id_user,
        p.tanggal_pesanan,
        p.total_harga,
        p.alamat_pengiriman,
        p.status,
        u.nama,
        u.email
";

if ($has_metode_pembayaran) {
    $sql .= ', p.metode_pembayaran';
}

if ($has_status_pembayaran) {
    $sql .= ', p.status_pembayaran';
}

if ($has_bukti_pembayaran) {
    $sql .= ', p.bukti_pembayaran';
}

$sql .= ' ORDER BY p.id_pesanan DESC';

try {
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException(mysqli_error($conn));
    }

    if ($filter_status !== '') {
        mysqli_stmt_bind_param($stmt, 's', $filter_status);
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $pesanan[] = $row;
    }

    mysqli_stmt_close($stmt);
} catch (Throwable $e) {
    error_log('Pengambilan daftar pesanan gagal: ' . $e->getMessage());
    $error = 'Gagal mengambil daftar pesanan.';
}

// =========================================================
// DETAIL BARANG PESANAN
// =========================================================

$detail_pesanan = [];

if (!empty($pesanan)) {
    $ids = array_map(
        static fn($order) => (int)$order['id_pesanan'],
        $pesanan
    );

    $ids = array_values(
        array_filter($ids, static fn($id) => $id > 0)
    );

    if (!empty($ids)) {
        // Nilai ID berasal dari database dan telah dikonversi menjadi integer.
        $id_list = implode(',', $ids);

        $catatan_select = $detail_has_catatan
            ? 'dp.catatan'
            : "'' AS catatan";

        $sql_detail = "
            SELECT
                dp.id_detail,
                dp.id_pesanan,
                dp.id_barang,
                dp.jumlah,
                {$catatan_select},
                dp.harga,
                dp.subtotal,
                b.nama_barang,
                b.satuan,
                b.gambar
            FROM detail_pesanan dp
            INNER JOIN barang b
                ON dp.id_barang = b.id_barang
            WHERE dp.id_pesanan IN ({$id_list})
            ORDER BY dp.id_detail ASC
        ";

        try {
            $res_detail = mysqli_query($conn, $sql_detail);

            while ($row = mysqli_fetch_assoc($res_detail)) {
                $detail_pesanan[(int)$row['id_pesanan']][] = $row;
            }

            mysqli_free_result($res_detail);
        } catch (Throwable $e) {
            error_log('Pengambilan detail pesanan gagal: ' . $e->getMessage());
            $error = 'Gagal mengambil detail barang pesanan.';
        }
    }
}

// =========================================================
// STATISTIK
// =========================================================

$statistik = [
    'semua' => 0,
    'menunggu' => 0,
    'diproses' => 0,
    'dikirim' => 0,
    'selesai' => 0,
    'dibatalkan' => 0
];

try {
    $res_stats = mysqli_query(
        $conn,
        "SELECT status, COUNT(*) AS jumlah
         FROM pesanan
         GROUP BY status"
    );

    while ($row = mysqli_fetch_assoc($res_stats)) {
        $key = (string)$row['status'];

        if (array_key_exists($key, $statistik)) {
            $statistik[$key] = (int)$row['jumlah'];
        }
    }

    mysqli_free_result($res_stats);
} catch (Throwable $e) {
    error_log('Pengambilan statistik pesanan gagal: ' . $e->getMessage());
}

$statistik['semua'] =
    $statistik['menunggu'] +
    $statistik['diproses'] +
    $statistik['dikirim'] +
    $statistik['selesai'] +
    $statistik['dibatalkan'];

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pesanan Online - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#f5f7fa;color:#263445}
body.sidebar-open{overflow:hidden}

/* TOPBAR */
.kasir-topbar{position:sticky;top:0;z-index:900;min-height:65px;padding:0 25px;display:flex;align-items:center;justify-content:space-between;background:#fff;border-bottom:1px solid #e5eaf0}
.topbar-left{display:flex;align-items:center;gap:12px}
.hamburger{width:38px;height:38px;border:1px solid #dbe3ec;border-radius:8px;background:#fff;color:#1f2937;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:20px}
.hamburger:hover{background:#eef6ff;color:#1677d2}
.topbar-brand{display:flex;align-items:center;gap:9px}
.topbar-logo{width:36px;height:36px;display:flex;align-items:center;justify-content:center;background:#eef6ff;border-radius:9px}
.topbar-logo img{width:31px;height:31px;object-fit:contain}
.topbar-brand-text,.topbar-user-info{display:flex;flex-direction:column}
.topbar-brand-text strong{font-size:15px}
.topbar-brand-text span,.topbar-user-info span{margin-top:2px;color:#7b8794;font-size:10px}
.topbar-user{display:flex;align-items:center;gap:9px}
.topbar-avatar{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#e8f2fc;color:#1677d2;font-weight:bold}
.topbar-user-info strong{font-size:12px}

/* CONTENT */
.content{width:100%;min-height:calc(100vh - 65px);padding:30px 25px 45px}
.page-container{width:100%;max-width:1200px;margin:0 auto}
.page-header{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:18px}
.page-header h1{margin:0 0 5px;font-size:23px;color:#1f2937}
.page-header p{margin:0;color:#7b8794;font-size:12px;line-height:1.5}
.btn-dashboard{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;background:#fff;color:#1677d2;border:1px solid #d8e7f5;padding:8px 12px;border-radius:7px;font-size:11px;font-weight:bold;white-space:nowrap}
.btn-dashboard:hover{background:#1677d2;color:#fff}

/* ALERT */
.alert{padding:10px 13px;border-radius:7px;margin-bottom:13px;font-size:12px;line-height:1.5}
.alert-success{background:#ecfdf3;color:#166534;border:1px solid #bbf7d0}
.alert-error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}

/* FILTER */
.filter-tabs-wrapper{margin-bottom:16px;border-bottom:1px solid #e1e7ee;overflow-x:auto;scrollbar-width:thin}
.filter-tabs{display:flex;align-items:center;gap:21px;min-width:max-content}
.filter-tab{position:relative;display:inline-flex;align-items:center;gap:6px;padding:11px 1px;color:#778393;text-decoration:none;font-size:12px;font-weight:600;white-space:nowrap}
.filter-tab:hover,.filter-tab.active{color:#1677d2}
.filter-tab.active:after{content:"";position:absolute;bottom:-1px;left:0;right:0;height:2px;border-radius:2px 2px 0 0;background:#1677d2}
.tab-count{min-width:19px;height:19px;padding:0 5px;display:inline-flex;align-items:center;justify-content:center;border-radius:20px;background:#f0f3f7;color:#64748b;font-size:10px;font-weight:bold}
.filter-tab.active .tab-count{background:#e5f1ff;color:#1677d2}

/* TOOLBAR */
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:11px}
.toolbar-title{color:#334155;font-size:13px;font-weight:bold}
.toolbar-count{color:#94a3b8;font-size:11px;font-weight:normal}

/* ORDER CARD */
.order-list{display:flex;flex-direction:column;gap:11px}
.order-card{background:#fff;border:1px solid #e7ebf0;border-radius:9px;overflow:hidden;transition:border-color .2s,box-shadow .2s}
.order-card:hover{border-color:#d2e1ef;box-shadow:0 3px 10px rgba(15,23,42,.035)}
.order-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 15px;border-bottom:1px solid #f0f2f5}
.order-header-left{min-width:0}
.order-number{font-size:13px;font-weight:bold;color:#263445}
.order-date{margin-top:4px;color:#8994a3;font-size:10px}
.status{display:inline-flex;align-items:center;justify-content:center;padding:5px 9px;border-radius:20px;font-size:10px;font-weight:bold;white-space:nowrap}
.status-menunggu{background:#fff7df;color:#946200}
.status-diproses{background:#e8f3ff;color:#1264b3}
.status-dikirim{background:#f0ebff;color:#6240b8}
.status-selesai{background:#e8f8ef;color:#187044}
.status-dibatalkan{background:#fdecec;color:#b4232c}

/* SUMMARY */
.order-body{padding:13px 15px}
.order-summary{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(100px,.8fr) minmax(85px,.65fr) minmax(120px,.9fr);align-items:center;gap:12px}
.summary-item{min-width:0}
.summary-label{margin-bottom:4px;color:#929dac;font-size:9px;font-weight:bold;text-transform:uppercase;letter-spacing:.3px}
.summary-value{color:#354255;font-size:12px;font-weight:600;line-height:1.4;overflow-wrap:anywhere}
.summary-total{color:#1677d2;font-size:14px;font-weight:bold}
.payment-summary{display:flex;align-items:center;flex-wrap:wrap;gap:5px}
.payment-status-mini{display:inline-flex;align-items:center;padding:3px 6px;border-radius:5px;background:#fff7df;color:#946200;font-size:9px;font-weight:bold}
.payment-status-mini.approved{background:#e8f8ef;color:#187044}
.payment-status-mini.rejected{background:#fdecec;color:#b4232c}

/* DETAIL */
.detail-toggle-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:12px;padding-top:10px;border-top:1px solid #f0f2f5}
.detail-hint{color:#929dac;font-size:10px}
.btn-detail-toggle{display:inline-flex;align-items:center;gap:6px;padding:6px 9px;border:1px solid #dce9f6;border-radius:6px;background:#f8fbff;color:#1677d2;font-size:10px;font-weight:bold;cursor:pointer}
.btn-detail-toggle:hover{background:#eaf4ff}
.detail-arrow{display:inline-block;transition:transform .2s}
.btn-detail-toggle.active .detail-arrow{transform:rotate(180deg)}
.detail-content{display:none;padding-top:13px}
.detail-content.show{display:block}
.detail-section{padding:11px 0;border-top:1px solid #f0f2f5}
.detail-section:first-child{border-top:0;padding-top:0}
.detail-section-title{margin-bottom:9px;color:#475569;font-size:11px;font-weight:bold}

/* CUSTOMER */
.customer-details{display:grid;grid-template-columns:1fr 1fr;gap:8px 18px}
.customer-detail{min-width:0;display:flex;gap:7px;font-size:11px;line-height:1.5}
.customer-detail-label{flex:0 0 105px;color:#929dac}
.customer-detail-value{min-width:0;color:#475569;overflow-wrap:anywhere}
.customer-address{grid-column:1/-1}

/* PRODUCT */
.product-list{display:flex;flex-direction:column}
.product-item{display:flex;align-items:flex-start;gap:10px;padding:9px 0;border-bottom:1px solid #f0f2f5}
.product-item:last-child{border-bottom:none}
.product-image{width:43px;height:43px;border-radius:6px;overflow:hidden;background:#f3f4f6;flex-shrink:0}
.product-image img{width:100%;height:100%;object-fit:cover}
.product-no-image{width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#9ca3af;font-size:17px}
.product-info{flex:1;min-width:0}
.product-name{margin-bottom:3px;color:#354255;font-size:11px;font-weight:bold}
.product-meta{color:#8994a3;font-size:10px;line-height:1.5}
.product-note{margin-top:6px;padding:6px 8px;border-radius:5px;background:#fff8e8;border:1px solid #f3dfad;color:#765500;font-size:10px;line-height:1.5}
.product-note-label{display:block;margin-bottom:2px;font-size:9px;font-weight:bold}
.product-subtotal{color:#1677d2;font-size:11px;font-weight:bold;white-space:nowrap;padding-top:2px}

/* QRIS */
.qris-detail{padding:10px 11px;border:1px solid #e3ebf5;border-radius:7px;background:#fafcff}
.qris-detail-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px}
.qris-title{color:#475569;font-size:11px;font-weight:bold}
.qris-status-pill{display:inline-flex;align-items:center;padding:4px 7px;border-radius:20px;background:#fff7df;color:#946200;font-size:9px;font-weight:bold}
.qris-status-pill.is-approved{background:#e8f8ef;color:#187044}
.qris-status-pill.is-rejected{background:#fdecec;color:#b4232c}
.qris-proof-link{display:inline-flex;align-items:center;gap:5px;margin-bottom:8px;padding:6px 8px;border:1px solid #d8e7f5;border-radius:5px;background:#fff;color:#1677d2;font-size:10px;font-weight:bold;text-decoration:none}
.qris-proof-link:hover{background:#eef6ff}
.qris-proof-missing{margin-bottom:8px;color:#a16207;font-size:10px}
.qris-payment-actions{display:flex;flex-wrap:wrap;gap:7px;padding-top:8px;border-top:1px solid #e6edf5}
.qris-action-btn{display:inline-flex;align-items:center;justify-content:center;min-height:30px;padding:6px 9px;border:1px solid transparent;border-radius:5px;font-family:inherit;font-size:10px;font-weight:bold;cursor:pointer}
.qris-action-approve{background:#15803d;border-color:#15803d;color:#fff}
.qris-action-reject{background:#fff;border-color:#fecaca;color:#b91c1c}
.qris-action-approve:hover{background:#166534}
.qris-action-reject:hover{background:#fff1f2}
.qris-payment-note{margin-top:7px;color:#8994a3;font-size:9px;line-height:1.5}

/* FOOTER */
.order-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 15px;border-top:1px solid #f0f2f5;background:#fcfdfe}
.footer-total{display:flex;align-items:center;gap:8px}
.total-label{color:#929dac;font-size:10px}
.total-value{color:#1677d2;font-size:13px;font-weight:bold}
.status-form{display:flex;align-items:center;gap:6px}
.status-form select{min-width:135px;padding:7px 8px;border:1px solid #dce2e9;border-radius:5px;background:#fff;color:#475569;font-family:inherit;font-size:10px}
.btn-update{border:0;border-radius:5px;padding:8px 11px;background:#1677d2;color:#fff;cursor:pointer;font-family:inherit;font-size:10px;font-weight:bold}
.btn-update:hover{background:#1264b3}
.footer-status-note{color:#8994a3;font-size:10px}

/* EMPTY */
.empty-state{background:#fff;border:1px solid #e7ebf0;border-radius:9px;padding:45px 20px;text-align:center}
.empty-icon{margin-bottom:9px;font-size:36px}
.empty-state h2{margin:0 0 6px;font-size:16px}
.empty-state p{margin:0;color:#8994a3;font-size:11px}

/* RESPONSIVE */
@media(max-width:850px){
    .order-summary{grid-template-columns:1.3fr 1fr;row-gap:12px}
    .summary-total{font-size:13px}
}
@media(max-width:650px){
    .kasir-topbar{padding:0 15px}
    .topbar-brand-text,.topbar-user-info{display:none}
    .content{padding:22px 15px 35px}
    .page-header{align-items:flex-start}
    .page-header h1{font-size:20px}
    .page-header p{font-size:11px}
    .filter-tabs{gap:17px}
    .order-header,.order-body{padding-left:12px;padding-right:12px}
    .order-footer{align-items:flex-start;flex-direction:column;padding:11px 12px}
    .footer-total{width:100%;justify-content:space-between}
    .status-form{width:100%}
    .status-form select{flex:1;min-width:0}
    .customer-details{grid-template-columns:1fr;gap:7px}
    .customer-address{grid-column:auto}
    .detail-hint{max-width:45%;line-height:1.4}
}
@media(max-width:400px){
    .order-summary{grid-template-columns:1fr 1fr;gap:11px 8px}
    .summary-label{font-size:8px}
    .summary-value{font-size:11px}
    .order-header{align-items:flex-start}
    .status{font-size:9px;padding:4px 7px}
    .customer-detail{flex-direction:column;gap:1px}
    .customer-detail-label{flex-basis:auto}
    .product-subtotal{font-size:10px}
}
</style>
</head>

<body class="kasir">

<?php include __DIR__ . '/sidebar.php'; ?>

<header class="kasir-topbar">
    <div class="topbar-left">
        <button
            type="button"
            class="hamburger"
            onclick="toggleSidebar()"
            aria-label="Buka menu"
            aria-expanded="false"
        >☰</button>

        <div class="topbar-brand">
            <div class="topbar-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div class="topbar-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Kasir</span>
            </div>
        </div>
    </div>

    <div class="topbar-user">
        <div class="topbar-avatar">
            <?= e(strtoupper(substr($nama_user, 0, 1))); ?>
        </div>

        <div class="topbar-user-info">
            <strong><?= e($nama_user); ?></strong>
            <span>Kasir</span>
        </div>
    </div>
</header>

<main class="content">
<div class="page-container">

    <div class="page-header">
        <div>
            <h1>Pesanan Online</h1>
            <p>Kelola pesanan pelanggan <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
        </div>

        <a href="dashboard.php" class="btn-dashboard">← Dashboard</a>
    </div>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success">✓ <?= e($success); ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">⚠ <?= e($error); ?></div>
    <?php endif; ?>

    <?php if (!$has_tanggal_dikirim): ?>
        <div class="alert alert-error">
            Kolom <strong>tanggal_dikirim</strong> belum tersedia.
            Fitur penyelesaian otomatis setelah 2 jam belum dapat berjalan.
            Jalankan migrasi SQL yang disediakan setelah kode ini.
        </div>
    <?php endif; ?>

    <?php if (!$detail_has_catatan): ?>
        <div class="alert alert-error">
            Kolom <strong>catatan</strong> pada <strong>detail_pesanan</strong>
            belum tersedia. Catatan produk tidak dapat ditampilkan.
        </div>
    <?php endif; ?>

    <!-- FILTER STATUS -->
    <div class="filter-tabs-wrapper">
        <nav class="filter-tabs">
            <?php
            $tab_items = [
                '' => ['Semua', $statistik['semua']],
                'menunggu' => ['Menunggu', $statistik['menunggu']],
                'diproses' => ['Diproses', $statistik['diproses']],
                'dikirim' => ['Dikirim', $statistik['dikirim']],
                'selesai' => ['Selesai', $statistik['selesai']],
                'dibatalkan' => ['Dibatalkan', $statistik['dibatalkan']]
            ];

            foreach ($tab_items as $key => $tab):
                $href = $key === ''
                    ? 'pesanan.php'
                    : 'pesanan.php?status=' . urlencode($key);
            ?>
                <a
                    href="<?= e($href); ?>"
                    class="filter-tab <?= $filter_status === $key ? 'active' : ''; ?>"
                >
                    <?= e($tab[0]); ?>
                    <span class="tab-count"><?= (int)$tab[1]; ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="toolbar">
        <div class="toolbar-title">
            <?= $filter_status === ''
                ? 'Semua Pesanan'
                : 'Pesanan ' . e(status_label($filter_status)); ?>

            <span class="toolbar-count">
                (<?= count($pesanan); ?> pesanan)
            </span>
        </div>
    </div>

    <?php if (empty($pesanan)): ?>
        <div class="empty-state">
            <div class="empty-icon">📦</div>
            <h2>Belum Ada Pesanan</h2>
            <p>Tidak ada pesanan dengan status yang dipilih.</p>
        </div>
    <?php else: ?>

        <div class="order-list">

        <?php foreach ($pesanan as $order): ?>
            <?php
            $id = (int)$order['id_pesanan'];
            $status = (string)$order['status'];

            $tanggal_raw = strtotime((string)$order['tanggal_pesanan']);
            $tanggal = $tanggal_raw
                ? date('d/m/Y H:i', $tanggal_raw)
                : (string)$order['tanggal_pesanan'];

            $metode = (string)($order['metode_pembayaran'] ?? '');
            $status_qris = (string)($order['status_pembayaran'] ?? '');
            $items = $detail_pesanan[$id] ?? [];

            $detail_id = 'detail-pesanan-' . $id;

            $qris_class = $status_qris === 'terverifikasi'
                ? 'is-approved'
                : ($status_qris === 'ditolak' ? 'is-rejected' : '');

            $qris_mini_class = $status_qris === 'terverifikasi'
                ? 'approved'
                : ($status_qris === 'ditolak' ? 'rejected' : '');

            $jumlah_barang = (int)$order['total_barang'];
            $jumlah_jenis = (int)$order['jumlah_jenis_barang'];
            ?>

            <article class="order-card">

                <div class="order-header">
                    <div class="order-header-left">
                        <div class="order-number">
                            Pesanan #<?= str_pad((string)$id, 5, '0', STR_PAD_LEFT); ?>
                        </div>

                        <div class="order-date"><?= e($tanggal); ?></div>
                    </div>

                    <span class="status <?= e(status_class($status)); ?>">
                        <?= e(status_label($status)); ?>
                    </span>
                </div>

                <div class="order-body">

                    <div class="order-summary">
                        <div class="summary-item">
                            <div class="summary-label">Pelanggan</div>
                            <div class="summary-value"><?= e($order['nama']); ?></div>
                        </div>

                        <div class="summary-item">
                            <div class="summary-label">Pembayaran</div>

                            <div class="summary-value payment-summary">
                                <?= e($metode !== '' ? $metode : 'Belum ditentukan'); ?>

                                <?php if (strtoupper($metode) === 'QRIS'): ?>
                                    <span class="payment-status-mini <?= e($qris_mini_class); ?>">
                                        <?= $status_qris === 'terverifikasi'
                                            ? 'Terverifikasi'
                                            : ($status_qris === 'ditolak'
                                                ? 'Ditolak'
                                                : 'Belum diverifikasi'); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="summary-item">
                            <div class="summary-label">Jumlah Barang</div>
                            <div class="summary-value">
                                <?= $jumlah_barang; ?> barang
                                (<?= $jumlah_jenis; ?> jenis)
                            </div>
                        </div>

                        <div class="summary-item">
                            <div class="summary-label">Total Pembayaran</div>
                            <div class="summary-total">
                                <?= rupiah($order['total_harga']); ?>
                            </div>
                        </div>
                    </div>

                    <!-- TOGGLE DETAIL -->
                    <div class="detail-toggle-row">
                        <span class="detail-hint">
                            Informasi pelanggan, alamat, barang, dan pembayaran
                        </span>

                        <button
                            type="button"
                            class="btn-detail-toggle"
                            aria-expanded="false"
                            aria-controls="<?= e($detail_id); ?>"
                            onclick="toggleDetail(this, '<?= e($detail_id); ?>')"
                        >
                            <span class="detail-button-text">Lihat Detail</span>
                            <span class="detail-arrow">⌄</span>
                        </button>
                    </div>

                    <div class="detail-content" id="<?= e($detail_id); ?>">

                        <!-- INFORMASI PELANGGAN -->
                        <div class="detail-section">
                            <div class="detail-section-title">Informasi Pelanggan</div>

                            <div class="customer-details">
                                <div class="customer-detail">
                                    <span class="customer-detail-label">Nama Pelanggan</span>
                                    <span class="customer-detail-value"><?= e($order['nama']); ?></span>
                                </div>

                                <div class="customer-detail">
                                    <span class="customer-detail-label">Email</span>
                                    <span class="customer-detail-value"><?= e($order['email']); ?></span>
                                </div>

                                <div class="customer-detail customer-address">
                                    <span class="customer-detail-label">Alamat Pengiriman</span>
                                    <span class="customer-detail-value">
                                        <?= nl2br(e($order['alamat_pengiriman'])); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- DETAIL BARANG -->
                        <div class="detail-section">
                            <div class="detail-section-title">
                                Detail Barang (<?= count($items); ?> jenis)
                            </div>

                            <div class="product-list">
                                <?php if (!empty($items)): ?>
                                    <?php foreach ($items as $item): ?>
                                        <?php
                                        $gambar = basename(trim((string)($item['gambar'] ?? '')));
                                        $path_gambar = '../uploads/' . $gambar;
                                        $gambar_tersedia = (
                                            $gambar !== '' &&
                                            $gambar !== '.' &&
                                            $gambar !== '..' &&
                                            is_file(__DIR__ . '/../uploads/' . $gambar)
                                        );

                                        $catatan = trim((string)($item['catatan'] ?? ''));
                                        ?>

                                        <div class="product-item">
                                            <div class="product-image">
                                                <?php if ($gambar_tersedia): ?>
                                                    <img
                                                        src="<?= e($path_gambar); ?>"
                                                        alt="<?= e($item['nama_barang']); ?>"
                                                    >
                                                <?php else: ?>
                                                    <div class="product-no-image">📦</div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="product-info">
                                                <div class="product-name">
                                                    <?= e($item['nama_barang']); ?>
                                                </div>

                                                <div class="product-meta">
                                                    <?= (int)$item['jumlah']; ?>
                                                    <?= e($item['satuan']); ?>
                                                    × <?= rupiah($item['harga']); ?>
                                                </div>

                                                <?php if ($catatan !== ''): ?>
                                                    <div class="product-note">
                                                        <span class="product-note-label">
                                                            📝 Catatan Produk
                                                        </span>
                                                        <?= nl2br(e($catatan)); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <div class="product-subtotal">
                                                <?= rupiah($item['subtotal']); ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="product-meta">
                                        Detail barang tidak ditemukan.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- VERIFIKASI QRIS -->
                        <?php if (strtoupper($metode) === 'QRIS'): ?>
                            <div class="detail-section">
                                <div class="detail-section-title">
                                    Verifikasi Pembayaran QRIS
                                </div>

                                <div class="qris-detail">
                                    <div class="qris-detail-top">
                                        <span class="qris-title">Status Pembayaran</span>

                                        <span class="qris-status-pill <?= e($qris_class); ?>">
                                            <?= $status_qris === 'terverifikasi'
                                                ? '✓ Terverifikasi'
                                                : ($status_qris === 'ditolak'
                                                    ? '✕ Ditolak'
                                                    : '◷ Menunggu Verifikasi'); ?>
                                        </span>
                                    </div>

                                    <?php
                                    $bukti_url = bukti_pembayaran_url(
                                        $order['bukti_pembayaran'] ?? ''
                                    );
                                    ?>

                                    <?php if ($bukti_url !== ''): ?>
                                        <a
                                            class="qris-proof-link"
                                            href="<?= e($bukti_url); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            ↗ Lihat Bukti Pembayaran
                                        </a>
                                    <?php else: ?>
                                        <div class="qris-proof-missing">
                                            ⚠ Bukti pembayaran belum tersedia.
                                        </div>
                                    <?php endif; ?>

                                    <?php if (
                                        in_array(
                                            $status_qris,
                                            ['menunggu_verifikasi', 'ditolak'],
                                            true
                                        ) &&
                                        $bukti_url !== ''
                                    ): ?>
                                        <form
                                            method="post"
                                            class="qris-payment-actions"
                                            onsubmit="return confirm('Pastikan dana QRIS benar-benar masuk. Lanjutkan?');"
                                        >
                                            <?= csrf_field(); ?>

                                            <input
                                                type="hidden"
                                                name="id_pesanan"
                                                value="<?= $id; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="verifikasi_pembayaran"
                                                value="1"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi_pembayaran"
                                                value="setujui"
                                            >

                                            <button
                                                type="submit"
                                                class="qris-action-btn qris-action-approve"
                                                onclick="this.form.aksi_pembayaran.value='setujui'"
                                            >
                                                ✓ Setujui
                                            </button>

                                            <button
                                                type="submit"
                                                class="qris-action-btn qris-action-reject"
                                                onclick="this.form.aksi_pembayaran.value='tolak'"
                                            >
                                                ✕ Tolak Bukti
                                            </button>
                                        </form>

                                        <div class="qris-payment-note">
                                            Periksa mutasi merchant atau bank terlebih dahulu.
                                            Screenshot saja bukan bukti dana telah masuk.
                                        </div>
                                    <?php elseif ($status_qris === 'terverifikasi'): ?>
                                        <div class="qris-payment-note">
                                            Pembayaran telah ditandai terverifikasi oleh kasir.
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

                <!-- FOOTER PESANAN -->
                <div class="order-footer">
                    <div class="footer-total">
                        <span class="total-label">Total</span>
                        <span class="total-value">
                            <?= rupiah($order['total_harga']); ?>
                        </span>
                    </div>

                    <?php if ($status === 'menunggu'): ?>
                        <form
                            method="post"
                            class="status-form"
                            onsubmit="return confirm('Ubah status pesanan ini?');"
                        >
                            <?= csrf_field(); ?>

                            <input type="hidden" name="id_pesanan" value="<?= $id; ?>">

                            <select name="status_baru" required>
                                <option value="">Pilih Status</option>
                                <option value="diproses">Diproses</option>
                                <option value="dibatalkan">Batalkan</option>
                            </select>

                            <button
                                type="submit"
                                name="update_status"
                                value="1"
                                class="btn-update"
                            >
                                Update
                            </button>
                        </form>

                    <?php elseif ($status === 'diproses'): ?>
                        <form
                            method="post"
                            class="status-form"
                            onsubmit="return confirm('Ubah status pesanan ini?');"
                        >
                            <?= csrf_field(); ?>

                            <input type="hidden" name="id_pesanan" value="<?= $id; ?>">

                            <select name="status_baru" required>
                                <option value="">Pilih Status</option>
                                <option value="dikirim">Dikirim</option>
                                <option value="dibatalkan">Batalkan</option>
                            </select>

                            <button
                                type="submit"
                                name="update_status"
                                value="1"
                                class="btn-update"
                            >
                                Update
                            </button>
                        </form>

                    <?php elseif ($status === 'dikirim'): ?>
                        <span class="footer-status-note">
                            ⏳ Otomatis selesai 2 jam setelah dikirim
                        </span>

                    <?php elseif ($status === 'selesai'): ?>
                        <span class="footer-status-note">
                            ✓ Pesanan telah selesai
                        </span>

                    <?php elseif ($status === 'dibatalkan'): ?>
                        <span class="footer-status-note">
                            Pesanan dibatalkan
                        </span>
                    <?php endif; ?>
                </div>

            </article>
        <?php endforeach; ?>

        </div>
    <?php endif; ?>

</div>
</main>

<script>
// =========================================================
// TOGGLE DETAIL PESANAN
// =========================================================

function toggleDetail(button, detailId) {
    const detail = document.getElementById(detailId);

    if (!detail) return;

    const isOpen = detail.classList.contains('show');

    if (isOpen) {
        detail.classList.remove('show');
        button.classList.remove('active');
        button.setAttribute('aria-expanded', 'false');

        button.querySelector('.detail-button-text').textContent =
            'Lihat Detail';
    } else {
        detail.classList.add('show');
        button.classList.add('active');
        button.setAttribute('aria-expanded', 'true');

        button.querySelector('.detail-button-text').textContent =
            'Tutup Detail';
    }
}

// =========================================================
// SIDEBAR
// =========================================================

function openSidebar() {
    const sidebar = document.getElementById('kasirSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const button = document.querySelector('.hamburger');

    if (!sidebar || !overlay) return;

    sidebar.classList.add('show');
    overlay.classList.add('show');
    document.body.classList.add('sidebar-open');

    if (button) {
        button.setAttribute('aria-expanded', 'true');
    }
}

function closeSidebar() {
    const sidebar = document.getElementById('kasirSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const button = document.querySelector('.hamburger');

    if (!sidebar || !overlay) return;

    sidebar.classList.remove('show');
    overlay.classList.remove('show');
    document.body.classList.remove('sidebar-open');

    if (button) {
        button.setAttribute('aria-expanded', 'false');
    }
}

function toggleSidebar() {
    const sidebar = document.getElementById('kasirSidebar');

    if (!sidebar) return;

    sidebar.classList.contains('show')
        ? closeSidebar()
        : openSidebar();
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeSidebar();
    }
});
</script>

</body>
</html>
