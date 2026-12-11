
<?php
// =========================================================
// KASIR - PENGELOLAAN PENGAJUAN RETUR
// =========================================================

require_once __DIR__ . "/../config/security.php";
require_once __DIR__ . "/../config/database.php";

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
// AUTH
// =========================================================

if (
    !isset($_SESSION['id_user'], $_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
) {
    header("Location: ../auth/login.php");
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Kasir';

// =========================================================
// HELPER
// =========================================================

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function status_label($status): string
{
    $labels = [
        'menunggu'  => 'Menunggu',
        'disetujui' => 'Disetujui',
        'diproses'  => 'Diproses',
        'ditolak'   => 'Ditolak',
        'selesai'   => 'Selesai'
    ];

    return $labels[$status] ?? ucfirst((string)$status);
}

function status_class($status): string
{
    $classes = [
        'menunggu'  => 'status-menunggu',
        'disetujui' => 'status-disetujui',
        'diproses'  => 'status-diproses',
        'ditolak'   => 'status-ditolak',
        'selesai'   => 'status-selesai'
    ];

    return $classes[$status] ?? 'status-menunggu';
}

function jenis_label($jenis): string
{
    return $jenis === 'uang' ? 'Retur Uang' : 'Retur Barang';
}

function metode_label($metode): string
{
    $labels = [
        'gopay'         => 'GoPay',
        'dana'          => 'DANA',
        'transfer_bank' => 'Transfer Bank'
    ];

    return $labels[$metode] ?? '-';
}

function bukti_retur_url($path): ?string
{
    $path = trim((string)$path);

    if ($path === '') {
        return null;
    }

    $path = str_replace('\\', '/', $path);

    if (
        preg_match('/^[a-z][a-z0-9+.-]*:/i', $path) ||
        strpos($path, "\0") !== false
    ) {
        return null;
    }

    $path = ltrim($path, '/');

    if (strpos($path, '../uploads/retur/') === 0) {
        $path = substr($path, strlen('../'));
    }

    if (strpos($path, 'uploads/retur/') === 0) {
        $filename = substr($path, strlen('uploads/retur/'));
    } else {
        $filename = $path;
    }

    if (
        $filename === '' ||
        basename($filename) !== $filename ||
        !preg_match('/^[a-zA-Z0-9._-]+$/', $filename)
    ) {
        return null;
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }

    $fullPath = dirname(__DIR__) . '/uploads/retur/' . $filename;

    if (!is_file($fullPath)) {
        return null;
    }

    return '../uploads/retur/' . rawurlencode($filename);
}

function gambar_barang_url($gambar): ?string
{
    $gambar = trim((string)$gambar);

    if ($gambar === '') {
        return null;
    }

    $filename = basename(str_replace('\\', '/', $gambar));

    if (
        $filename === '' ||
        $filename === '.' ||
        $filename === '..' ||
        !preg_match('/^[a-zA-Z0-9._-]+$/', $filename)
    ) {
        return null;
    }

    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        return null;
    }

    $fullPath = dirname(__DIR__) . '/uploads/' . $filename;

    if (!is_file($fullPath)) {
        return null;
    }

    return '../uploads/' . rawurlencode($filename);
}

function format_tanggal($tanggal): string
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime((string)$tanggal);

    return $timestamp ? date('d/m/Y H:i', $timestamp) : '-';
}

// =========================================================
// CSRF
// =========================================================

$csrf_token = csrf_token();

$error = '';
$success = '';

// =========================================================
// PROSES PERUBAHAN STATUS RETUR
// =========================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_retur'])
) {
    $token = (string)($_POST['csrf_token'] ?? '');

    if (
        $token === '' ||
        !hash_equals($csrf_token, $token)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {
        $id_retur = filter_var(
            $_POST['id_retur'] ?? null,
            FILTER_VALIDATE_INT
        );

        $aksi = (string)($_POST['aksi'] ?? '');
        $catatan = trim((string)($_POST['catatan_kasir'] ?? ''));

        if (!$id_retur || $id_retur < 1) {
            $error = 'Data retur tidak valid.';
        } elseif (!in_array($aksi, ['setujui', 'tolak', 'proses', 'selesai'], true)) {
            $error = 'Aksi retur tidak valid.';
        } elseif (mb_strlen($catatan) > 2000) {
            $error = 'Catatan kasir maksimal 2.000 karakter.';
        } else {
            $transisi = [
                'setujui' => [
                    'dari' => 'menunggu',
                    'ke'   => 'disetujui'
                ],
                'tolak' => [
                    'dari' => 'menunggu',
                    'ke'   => 'ditolak'
                ],
                'proses' => [
                    'dari' => 'disetujui',
                    'ke'   => 'diproses'
                ],
                'selesai' => [
                    'dari' => 'diproses',
                    'ke'   => 'selesai'
                ]
            ];

            $status_lama = $transisi[$aksi]['dari'];
            $status_baru = $transisi[$aksi]['ke'];

            try {
                mysqli_begin_transaction($conn);

                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_retur, status
                     FROM retur
                     WHERE id_retur = ?
                     LIMIT 1
                     FOR UPDATE"
                );

                if (!$stmt) {
                    throw new RuntimeException('Gagal menyiapkan pemeriksaan retur.');
                }

                mysqli_stmt_bind_param($stmt, 'i', $id_retur);
                mysqli_stmt_execute($stmt);

                $result = mysqli_stmt_get_result($stmt);
                $retur_sekarang = mysqli_fetch_assoc($result);

                mysqli_stmt_close($stmt);

                if (!$retur_sekarang) {
                    throw new RuntimeException('Pengajuan retur tidak ditemukan.');
                }

                if ($retur_sekarang['status'] !== $status_lama) {
                    throw new RuntimeException(
                        'Status retur sudah berubah. Silakan muat ulang halaman.'
                    );
                }

                $sql_update = "
                    UPDATE retur
                    SET
                        status = ?,
                        catatan_kasir = ?,
                        tanggal_diproses = CASE
                            WHEN ? = 'disetujui' THEN NOW()
                            ELSE tanggal_diproses
                        END
                    WHERE id_retur = ?
                      AND status = ?
                ";

                $up = mysqli_prepare($conn, $sql_update);

                if (!$up) {
                    throw new RuntimeException('Gagal menyiapkan perubahan status retur.');
                }

                mysqli_stmt_bind_param(
                    $up,
                    'sssis',
                    $status_baru,
                    $catatan,
                    $status_baru,
                    $id_retur,
                    $status_lama
                );

                if (!mysqli_stmt_execute($up)) {
                    mysqli_stmt_close($up);
                    throw new RuntimeException('Gagal memperbarui status retur.');
                }

                $affected = mysqli_stmt_affected_rows($up);
                mysqli_stmt_close($up);

                if ($affected !== 1) {
                    throw new RuntimeException(
                        'Perubahan status gagal. Silakan muat ulang halaman.'
                    );
                }

                mysqli_commit($conn);

                $nomor = str_pad((string)$id_retur, 5, '0', STR_PAD_LEFT);

                $pesan_aksi = [
                    'setujui' => 'disetujui',
                    'tolak'   => 'ditolak',
                    'proses'  => 'mulai diproses',
                    'selesai' => 'diselesaikan'
                ];

                $success = "Pengajuan retur #{$nomor} berhasil " .
                    $pesan_aksi[$aksi] . ".";

                if (function_exists('regenerate_csrf_token')) {
                    regenerate_csrf_token();
                    $csrf_token = csrf_token();
                }
            } catch (Throwable $e) {
                try {
                    mysqli_rollback($conn);
                } catch (Throwable $rollbackError) {
                    error_log('Rollback retur gagal: ' . $rollbackError->getMessage());
                }

                error_log('Kesalahan proses retur kasir: ' . $e->getMessage());

                $pesan_aman = [
                    'Pengajuan retur tidak ditemukan.',
                    'Status retur sudah berubah. Silakan muat ulang halaman.',
                    'Perubahan status gagal. Silakan muat ulang halaman.'
                ];

                $error = in_array($e->getMessage(), $pesan_aman, true)
                    ? $e->getMessage()
                    : 'Terjadi kesalahan saat memproses retur. Silakan coba kembali.';
            }
        }
    }
}

// =========================================================
// FILTER STATUS
// =========================================================

$filter_status = trim((string)($_GET['status'] ?? ''));

$status_valid = [
    '',
    'menunggu',
    'disetujui',
    'diproses',
    'ditolak',
    'selesai'
];

if (!in_array($filter_status, $status_valid, true)) {
    $filter_status = '';
}

// =========================================================
// STATISTIK RETUR
// =========================================================

$statistik = [
    'semua'     => 0,
    'menunggu'  => 0,
    'disetujui' => 0,
    'diproses'  => 0,
    'ditolak'   => 0,
    'selesai'   => 0
];

try {
    $res_stats = mysqli_query(
        $conn,
        "SELECT status, COUNT(*) AS jumlah
         FROM retur
         GROUP BY status"
    );

    if ($res_stats) {
        while ($row = mysqli_fetch_assoc($res_stats)) {
            $key = (string)$row['status'];

            if (array_key_exists($key, $statistik)) {
                $statistik[$key] = (int)$row['jumlah'];
            }
        }

        mysqli_free_result($res_stats);
    }
} catch (Throwable $e) {
    error_log('Gagal mengambil statistik retur: ' . $e->getMessage());
}

$statistik['semua'] =
    $statistik['menunggu'] +
    $statistik['disetujui'] +
    $statistik['diproses'] +
    $statistik['ditolak'] +
    $statistik['selesai'];

// =========================================================
// AMBIL DAFTAR RETUR
// =========================================================

$retur_list = [];
$gagal_ambil_retur = false;

try {
    $sql = "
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

    if ($filter_status !== '') {
        $sql .= " WHERE r.status = ?";
    }

    $sql .= " ORDER BY r.id_retur DESC";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan daftar retur.');
    }

    if ($filter_status !== '') {
        mysqli_stmt_bind_param($stmt, 's', $filter_status);
    }

    mysqli_stmt_execute($stmt);

    $result_retur = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result_retur)) {
        $retur_list[] = $row;
    }

    mysqli_stmt_close($stmt);
} catch (Throwable $e) {
    error_log('Gagal mengambil daftar retur: ' . $e->getMessage());
    $gagal_ambil_retur = true;
}

// =========================================================
// AMBIL DETAIL BARANG YANG DIPILIH UNTUK DIRETUR
// =========================================================

$detail_retur = [];
$total_refund_retur = [];

if (!empty($retur_list)) {
    try {
        $ids_retur = [];

        foreach ($retur_list as $item) {
            $id = (int)$item['id_retur'];

            if ($id > 0) {
                $ids_retur[] = $id;
            }
        }

        $ids_retur = array_values(array_unique($ids_retur));

        if (!empty($ids_retur)) {
            $placeholders = implode(
                ',',
                array_fill(0, count($ids_retur), '?')
            );

            $sql_detail = "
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

                INNER JOIN barang b
                    ON dp.id_barang = b.id_barang

                WHERE dr.id_retur IN ({$placeholders})

                ORDER BY dr.id_retur DESC, dr.id_detail ASC
            ";

            $stmt_detail = mysqli_prepare($conn, $sql_detail);

            if (!$stmt_detail) {
                throw new RuntimeException('Gagal menyiapkan detail barang retur.');
            }

            $types = str_repeat('i', count($ids_retur));
            $params = [$types];

            foreach ($ids_retur as $key => $value) {
                $params[] = &$ids_retur[$key];
            }

            call_user_func_array(
                'mysqli_stmt_bind_param',
                array_merge([$stmt_detail], $params)
            );

            mysqli_stmt_execute($stmt_detail);

            $result_detail = mysqli_stmt_get_result($stmt_detail);

            while ($row = mysqli_fetch_assoc($result_detail)) {
                $id = (int)$row['id_retur'];

                $row['jumlah_retur'] = (int)$row['jumlah_retur'];
                $row['jumlah_dibeli'] = (int)$row['jumlah_dibeli'];
                $row['harga_satuan'] = (float)$row['harga_satuan'];
                $row['subtotal_refund'] = (float)$row['subtotal_refund'];

                $detail_retur[$id][] = $row;

                if (!isset($total_refund_retur[$id])) {
                    $total_refund_retur[$id] = 0;
                }

                $total_refund_retur[$id] += $row['subtotal_refund'];
            }

            mysqli_stmt_close($stmt_detail);
        }
    } catch (Throwable $e) {
        error_log('Gagal mengambil detail barang retur: ' . $e->getMessage());
        $detail_retur = [];
        $total_refund_retur = [];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pengajuan Retur - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: #f4f7fb;
    color: #1f2937;
}

body.sidebar-open {
    overflow: hidden;
}

/* TOPBAR */

.kasir-topbar {
    position: sticky;
    top: 0;
    z-index: 900;
    min-height: 72px;
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fff;
    border-bottom: 1px solid #e5eaf0;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.hamburger {
    width: 42px;
    height: 42px;
    border: 1px solid #dbe3ec;
    border-radius: 9px;
    background: #fff;
    color: #1f2937;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 22px;
    line-height: 1;
}

.hamburger:hover {
    background: #eef6ff;
    border-color: #b9d7f2;
    color: #1677d2;
}

.topbar-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.topbar-logo {
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #eef6ff;
    border-radius: 10px;
    flex-shrink: 0;
}

.topbar-logo img {
    width: 34px;
    height: 34px;
    object-fit: contain;
}

.topbar-brand-text,
.topbar-user-info {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.topbar-brand-text strong {
    font-size: 17px;
}

.topbar-brand-text span {
    margin-top: 2px;
    color: #6b7280;
    font-size: 11px;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

.topbar-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e8f2fc;
    color: #1677d2;
    font-weight: bold;
}

.topbar-user-info strong {
    font-size: 13px;
}

.topbar-user-info span {
    font-size: 11px;
    color: #6b7280;
    margin-top: 2px;
}

/* CONTENT */

.content {
    width: 100%;
    min-height: calc(100vh - 72px);
    padding: 26px 30px;
    min-width: 0;
}

.page-container {
    max-width: 1400px;
    margin: 0 auto;
}

.page-header {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.page-header-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.page-header h1 {
    margin: 0 0 6px;
    font-size: 26px;
}

.page-header p {
    margin: 0;
    color: #6b7280;
    font-size: 14px;
    line-height: 1.5;
}

.btn-dashboard {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    background: #eef6ff;
    color: #1677d2;
    border: 1px solid #cfe3f8;
    padding: 10px 15px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: bold;
    white-space: nowrap;
}

.btn-dashboard:hover {
    background: #1677d2;
    color: #fff;
}

/* ALERT */

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 18px;
    font-size: 14px;
    line-height: 1.5;
}

.alert-success {
    background: #ecfdf3;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.alert-error {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

/* STATISTIK */

.stats {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 22px;
}

.stat-card {
    display: block;
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 10px;
    padding: 16px;
    text-decoration: none;
    color: inherit;
    box-shadow: 0 2px 8px rgba(0,0,0,.04);
    transition: transform .2s, border-color .2s;
}

.stat-card:hover {
    transform: translateY(-2px);
    border-color: #b9d7f2;
}

.stat-card.active {
    border: 2px solid #1677d2;
    padding: 15px;
    background: #eef6ff;
}

.stat-label {
    margin-bottom: 7px;
    color: #6b7280;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: .2px;
}

.stat-number {
    color: #1677d2;
    font-size: 23px;
    font-weight: bold;
}

/* TOOLBAR */

.toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 15px;
}

.toolbar-title {
    font-size: 17px;
    font-weight: bold;
}

.toolbar-count {
    color: #6b7280;
    font-size: 13px;
    font-weight: normal;
}

/* KARTU RETUR */

.return-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.return-card {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.return-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 17px 20px;
    border-bottom: 1px solid #edf0f3;
}

.return-number {
    font-size: 16px;
    font-weight: bold;
}

.return-date {
    margin-top: 5px;
    color: #6b7280;
    font-size: 12px;
}

.status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}

.status-menunggu {
    background: #fff7df;
    color: #946200;
}

.status-disetujui {
    background: #e8f3ff;
    color: #1264b3;
}

.status-diproses {
    background: #f0ebff;
    color: #6240b8;
}

.status-ditolak {
    background: #fdecec;
    color: #b4232c;
}

.status-selesai {
    background: #e8f8ef;
    color: #187044;
}

.return-body {
    padding: 20px;
}

/* INFORMASI PELANGGAN */

.customer-box {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 20px;
}

.info-box {
    padding: 12px 14px;
    border-radius: 8px;
    background: #f8fafc;
    border: 1px solid #edf0f3;
    min-width: 0;
}

.info-label {
    display: block;
    margin-bottom: 5px;
    color: #6b7280;
    font-size: 10px;
    text-transform: uppercase;
    font-weight: bold;
    letter-spacing: .3px;
}

.info-value {
    color: #374151;
    font-size: 13px;
    line-height: 1.5;
    word-break: break-word;
}

.address-box {
    grid-column: 1 / -1;
}

.return-type {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 11px;
    border-radius: 7px;
    background: #e8f3ff;
    color: #1264b3;
    font-size: 12px;
    font-weight: bold;
}

.return-type.money {
    background: #e8f8ef;
    color: #187044;
}

/* ALASAN */

.reason-box {
    padding: 14px;
    border-radius: 9px;
    border: 1px solid #f3dfad;
    background: #fffaf0;
    margin-bottom: 18px;
}

.reason-title {
    margin-bottom: 7px;
    color: #946200;
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
}

.reason-content {
    color: #765500;
    font-size: 13px;
    line-height: 1.6;
    word-break: break-word;
}

/* BUKTI */

.proof-box {
    padding: 14px;
    border: 1px solid #dbeafe;
    border-radius: 10px;
    background: #f8fbff;
    margin-bottom: 20px;
}

.proof-title {
    margin-bottom: 10px;
    color: #1e3a8a;
    font-size: 12px;
    font-weight: bold;
}

.proof-image {
    display: block;
    width: 100%;
    max-width: 260px;
    max-height: 220px;
    object-fit: contain;
    object-position: left center;
    border: 1px solid #dbeafe;
    border-radius: 8px;
    background: #fff;
}

.proof-link {
    display: inline-block;
    margin-top: 9px;
    color: #1d4ed8;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
}

.proof-link:hover {
    text-decoration: underline;
}

/* REFUND */

.refund-box {
    padding: 15px;
    border: 1px solid #bbf7d0;
    border-radius: 10px;
    background: #f0fdf4;
    margin-bottom: 20px;
}

.refund-heading {
    margin-bottom: 12px;
    color: #166534;
    font-size: 12px;
    font-weight: bold;
    text-transform: uppercase;
}

.refund-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.refund-item {
    min-width: 0;
}

.refund-label {
    display: block;
    margin-bottom: 4px;
    color: #64748b;
    font-size: 10px;
    font-weight: bold;
    text-transform: uppercase;
}

.refund-value {
    color: #166534;
    font-size: 13px;
    font-weight: bold;
    word-break: break-word;
}

.refund-amount {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #bbf7d0;
}

.refund-amount strong {
    display: block;
    margin-top: 4px;
    color: #15803d;
    font-size: 19px;
}

/* DETAIL BARANG */

.detail-title {
    margin: 0 0 10px;
    color: #374151;
    font-size: 14px;
    font-weight: bold;
}

.product-list {
    display: flex;
    flex-direction: column;
    margin-bottom: 20px;
}

.product-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1px solid #edf0f3;
}

.product-item:last-child {
    border-bottom: none;
}

.product-image {
    width: 50px;
    height: 50px;
    border-radius: 8px;
    overflow: hidden;
    background: #f3f4f6;
    flex-shrink: 0;
}

.product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.product-no-image {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #9ca3af;
    font-size: 20px;
}

.product-info {
    flex: 1;
    min-width: 0;
}

.product-name {
    margin-bottom: 4px;
    font-size: 13px;
    font-weight: bold;
}

.product-meta {
    color: #6b7280;
    font-size: 12px;
    line-height: 1.6;
}

.product-subtotal {
    color: #1677d2;
    font-size: 13px;
    font-weight: bold;
    white-space: nowrap;
    padding-top: 2px;
}

/* CATATAN KASIR */

.cashier-note {
    padding: 12px 14px;
    background: #f8fafc;
    border: 1px solid #e5eaf0;
    border-radius: 9px;
    margin-bottom: 18px;
}

.cashier-note-title {
    margin-bottom: 6px;
    color: #64748b;
    font-size: 10px;
    font-weight: bold;
    text-transform: uppercase;
}

.cashier-note-content {
    color: #374151;
    font-size: 13px;
    line-height: 1.5;
}

/* FOOTER DAN AKSI */

.return-footer {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    padding: 16px 20px;
    border-top: 1px solid #edf0f3;
    background: #fafbfc;
}

.total-label {
    color: #6b7280;
    font-size: 11px;
}

.total-value {
    margin-top: 3px;
    color: #1677d2;
    font-size: 19px;
    font-weight: bold;
}

.action-area {
    width: min(100%, 520px);
}

.action-form {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.action-form textarea {
    width: 100%;
    min-height: 65px;
    resize: vertical;
    padding: 10px 12px;
    border: 1px solid #d5dde6;
    border-radius: 8px;
    background: #fff;
    color: #374151;
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

.action-form textarea:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px rgba(22,119,210,.10);
}

.action-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.btn-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 36px;
    padding: 9px 13px;
    border: 1px solid transparent;
    border-radius: 7px;
    cursor: pointer;
    font-family: inherit;
    font-size: 12px;
    font-weight: bold;
}

.btn-approve,
.btn-finish {
    background: #15803d;
    color: #fff;
}

.btn-approve:hover,
.btn-finish:hover {
    background: #166534;
}

.btn-reject {
    background: #fff;
    border-color: #fecaca;
    color: #b91c1c;
}

.btn-reject:hover {
    background: #fef2f2;
}

.btn-process {
    background: #1677d2;
    color: #fff;
}

.btn-process:hover {
    background: #1264b3;
}

.action-help {
    margin-top: 8px;
    color: #64748b;
    font-size: 11px;
    line-height: 1.5;
}

.finished-info,
.rejected-info {
    padding: 10px 13px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
}

.finished-info {
    background: #e8f8ef;
    color: #187044;
}

.rejected-info {
    background: #fdecec;
    color: #b4232c;
}

/* EMPTY STATE */

.empty-state {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 12px;
    padding: 60px 20px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.empty-icon {
    margin-bottom: 12px;
    font-size: 45px;
}

.empty-state h2 {
    margin: 0 0 8px;
    font-size: 19px;
}

.empty-state p {
    margin: 0;
    color: #6b7280;
    font-size: 13px;
}

/* RESPONSIVE */

@media(max-width:1100px) {
    .stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media(max-width:800px) {
    .content {
        padding: 20px;
    }

    .customer-box {
        grid-template-columns: 1fr;
    }

    .address-box {
        grid-column: auto;
    }

    .return-header,
    .return-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .action-area {
        width: 100%;
    }
}

@media(max-width:650px) {
    .kasir-topbar {
        padding: 0 14px;
    }

    .topbar-brand-text,
    .topbar-user-info {
        display: none;
    }

    .content {
        padding: 15px 12px;
    }

    .page-header {
        padding: 17px;
    }

    .page-header-top {
        align-items: flex-start;
        flex-direction: column;
    }

    .btn-dashboard {
        width: 100%;
    }

    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }

    .stat-card {
        padding: 13px;
    }

    .stat-card.active {
        padding: 12px;
    }

    .stat-number {
        font-size: 19px;
    }

    .return-header,
    .return-body,
    .return-footer {
        padding: 15px;
    }

    .refund-grid {
        grid-template-columns: 1fr;
    }

    .action-buttons {
        flex-direction: column;
    }

    .btn-action {
        width: 100%;
    }
}

@media(max-width:400px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .product-image {
        width: 44px;
        height: 44px;
    }

    .product-subtotal {
        font-size: 11px;
    }
}
</style>
</head>

<body class="kasir">

<?php include __DIR__ . "/sidebar.php"; ?>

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
                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                >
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
        <div class="page-header-top">
            <div>
                <h1>Pengajuan Retur</h1>
                <p>
                    Kelola pengajuan retur barang dan pengembalian uang
                    dari pelanggan <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
                </p>
            </div>

            <a href="dashboard.php" class="btn-dashboard">
                ← Dashboard
            </a>
        </div>
    </div>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success">
            ✓ <?= e($success); ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">
            ⚠ <?= e($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($gagal_ambil_retur): ?>
        <div class="alert alert-error">
            Data pengajuan retur gagal dimuat. Silakan muat ulang halaman.
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->

    <div class="stats">
        <?php
        $stat_cards = [
            '' => ['SEMUA', $statistik['semua']],
            'menunggu' => ['MENUNGGU', $statistik['menunggu']],
            'disetujui' => ['DISETUJUI', $statistik['disetujui']],
            'diproses' => ['DIPROSES', $statistik['diproses']],
            'ditolak' => ['DITOLAK', $statistik['ditolak']],
            'selesai' => ['SELESAI', $statistik['selesai']]
        ];

        foreach ($stat_cards as $key => $card):
            $href = $key === ''
                ? 'retur.php'
                : 'retur.php?status=' . urlencode($key);
        ?>
            <a
                href="<?= e($href); ?>"
                class="stat-card <?= $filter_status === $key ? 'active' : ''; ?>"
            >
                <div class="stat-label"><?= e($card[0]); ?></div>
                <div class="stat-number"><?= (int)$card[1]; ?></div>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- JUDUL DAFTAR -->

    <div class="toolbar">
        <div class="toolbar-title">
            <?= $filter_status === ''
                ? 'Semua Pengajuan Retur'
                : 'Retur ' . e(status_label($filter_status)); ?>

            <span class="toolbar-count">
                (<?= count($retur_list); ?> pengajuan)
            </span>
        </div>
    </div>

    <!-- DAFTAR RETUR -->

    <?php if (empty($retur_list)): ?>

        <div class="empty-state">
            <div class="empty-icon">↩️</div>
            <h2>Belum Ada Pengajuan Retur</h2>
            <p>
                Belum ada pengajuan retur dengan status yang dipilih.
            </p>
        </div>

    <?php else: ?>

        <div class="return-list">

        <?php foreach ($retur_list as $item): ?>

            <?php
            $id_retur = (int)$item['id_retur'];
            $id_pesanan = (int)$item['id_pesanan'];

            $status = (string)$item['status'];
            $jenis = (string)$item['jenis_retur'];

            $tanggal = format_tanggal($item['tanggal_pengajuan']);

            // Detail hanya berisi barang yang dipilih pelanggan.
            $items = $detail_retur[$id_retur] ?? [];

            // Total refund berasal dari subtotal detail retur.
            $nominal_refund = (float)($total_refund_retur[$id_retur] ?? 0);

            $bukti_url = bukti_retur_url($item['bukti_retur'] ?? '');

            $nomor_retur = str_pad((string)$id_retur, 5, '0', STR_PAD_LEFT);
            $nomor_pesanan = str_pad((string)$id_pesanan, 5, '0', STR_PAD_LEFT);
            ?>

            <article class="return-card">

                <!-- HEADER RETUR -->

                <div class="return-header">
                    <div>
                        <div class="return-number">
                            Retur #<?= e($nomor_retur); ?>
                        </div>

                        <div class="return-date">
                            Diajukan <?= e($tanggal); ?>
                        </div>

                        <div style="margin-top:9px;">
                            <span class="return-type <?= $jenis === 'uang' ? 'money' : ''; ?>">
                                <?= $jenis === 'uang' ? '💰' : '📦'; ?>
                                <?= e(jenis_label($jenis)); ?>
                            </span>
                        </div>
                    </div>

                    <span class="status <?= e(status_class($status)); ?>">
                        <?= e(status_label($status)); ?>
                    </span>
                </div>

                <!-- BODY RETUR -->

                <div class="return-body">

                    <!-- INFORMASI PELANGGAN -->

                    <div class="customer-box">
                        <div class="info-box">
                            <span class="info-label">Pelanggan</span>
                            <div class="info-value">
                                <?= e($item['nama']); ?>
                            </div>
                        </div>

                        <div class="info-box">
                            <span class="info-label">Email</span>
                            <div class="info-value">
                                <?= e($item['email']); ?>
                            </div>
                        </div>

                        <div class="info-box">
                            <span class="info-label">Nomor Pesanan</span>
                            <div class="info-value">
                                Pesanan #<?= e($nomor_pesanan); ?>
                            </div>
                        </div>

                        <div class="info-box">
                            <span class="info-label">Tanggal Pesanan</span>
                            <div class="info-value">
                                <?= e(format_tanggal($item['tanggal_pesanan'])); ?>
                            </div>
                        </div>
                    </div>

                    <!-- ALASAN -->

                    <div class="reason-box">
                        <div class="reason-title">Alasan Retur</div>

                        <div class="reason-content">
                            <strong><?= e($item['alasan']); ?></strong>

                            <?php if (trim((string)$item['keterangan']) !== ''): ?>
                                <br>
                                <?= nl2br(e($item['keterangan'])); ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- BUKTI RETUR -->

                    <div class="proof-box">
                        <div class="proof-title">
                            📷 Bukti Foto Retur Pelanggan
                        </div>

                        <?php if ($bukti_url !== null): ?>
                            <a
                                href="<?= e($bukti_url); ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <img
                                    src="<?= e($bukti_url); ?>"
                                    alt="Bukti retur pelanggan"
                                    class="proof-image"
                                >
                            </a>

                            <a
                                href="<?= e($bukti_url); ?>"
                                class="proof-link"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                ↗ Lihat bukti ukuran penuh
                            </a>
                        <?php else: ?>
                            <div class="info-value">
                                Bukti foto tidak ditemukan atau format file tidak valid.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- INFORMASI REFUND -->

                    <?php if ($jenis === 'uang'): ?>

                        <div class="refund-box">
                            <div class="refund-heading">
                                💰 Informasi Pengembalian Uang
                            </div>

                            <div class="refund-grid">
                                <div class="refund-item">
                                    <span class="refund-label">
                                        Metode Pengembalian
                                    </span>
                                    <div class="refund-value">
                                        <?= e(metode_label((string)$item['metode_pengembalian'])); ?>
                                    </div>
                                </div>

                                <div class="refund-item">
                                    <span class="refund-label">
                                        Nomor Tujuan
                                    </span>
                                    <div class="refund-value">
                                        <?= e($item['nomor_pengembalian'] ?: '-'); ?>
                                    </div>
                                </div>

                                <div class="refund-item">
                                    <span class="refund-label">
                                        Nama Pemilik
                                    </span>
                                    <div class="refund-value">
                                        <?= e($item['nama_pemilik'] ?: '-'); ?>
                                    </div>
                                </div>

                                <?php if ($item['metode_pengembalian'] === 'transfer_bank'): ?>
                                    <div class="refund-item">
                                        <span class="refund-label">Nama Bank</span>
                                        <div class="refund-value">
                                            <?= e($item['nama_bank'] ?: '-'); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="refund-amount">
                                <span class="refund-label">
                                    Nominal Pengembalian
                                </span>

                                <strong>
                                    <?= rupiah($nominal_refund); ?>
                                </strong>
                            </div>
                        </div>

                    <?php endif; ?>

                    <!-- ALAMAT PENGIRIMAN -->

                    <div class="info-box address-box" style="margin-bottom:20px;">
                        <span class="info-label">Alamat Pengiriman</span>
                        <div class="info-value">
                            <?= nl2br(e($item['alamat_pengiriman'])); ?>
                        </div>
                    </div>

                    <!-- DETAIL BARANG YANG DIRETUR -->

                    <div class="detail-title">
                        Barang yang Diajukan untuk Retur
                    </div>

                    <div class="product-list">

                        <?php if (!empty($items)): ?>

                            <?php foreach ($items as $barang): ?>

                                <?php
                                $gambar_url = gambar_barang_url(
                                    $barang['gambar'] ?? ''
                                );
                                ?>

                                <div class="product-item">

                                    <div class="product-image">
                                        <?php if ($gambar_url !== null): ?>
                                            <img
                                                src="<?= e($gambar_url); ?>"
                                                alt="<?= e($barang['nama_barang']); ?>"
                                            >
                                        <?php else: ?>
                                            <div class="product-no-image">📦</div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="product-info">
                                        <div class="product-name">
                                            <?= e($barang['nama_barang']); ?>
                                        </div>

                                        <div class="product-meta">
                                            Jumlah dibeli:
                                            <?= (int)$barang['jumlah_dibeli']; ?>
                                            <?= e($barang['satuan']); ?>
                                            <br>

                                            Jumlah diretur:
                                            <strong>
                                                <?= (int)$barang['jumlah_retur']; ?>
                                                <?= e($barang['satuan']); ?>
                                            </strong>
                                            <br>

                                            Harga satuan:
                                            <?= rupiah($barang['harga_satuan']); ?>
                                        </div>
                                    </div>

                                    <div class="product-subtotal">
                                        <?= rupiah($barang['subtotal_refund']); ?>
                                    </div>

                                </div>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <div class="product-meta">
                                Detail barang retur tidak ditemukan.
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- CATATAN KASIR -->

                    <?php if (trim((string)$item['catatan_kasir']) !== ''): ?>
                        <div class="cashier-note">
                            <div class="cashier-note-title">Catatan Kasir</div>
                            <div class="cashier-note-content">
                                <?= nl2br(e($item['catatan_kasir'])); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- FOOTER RETUR -->

                <div class="return-footer">

                    <div>
                        <div class="total-label">
                            <?= $jenis === 'uang'
                                ? 'Total Pengembalian Uang'
                                : 'Total Pesanan'; ?>
                        </div>

                        <div class="total-value">
                            <?= $jenis === 'uang'
                                ? rupiah($nominal_refund)
                                : rupiah($item['total_harga']); ?>
                        </div>
                    </div>

                    <div class="action-area">

                        <?php if ($status === 'menunggu'): ?>

                            <form
                                method="post"
                                class="action-form"
                                onsubmit="return confirm('Apakah kamu yakin ingin memproses keputusan retur ini?');"
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrf_token); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_retur"
                                    value="<?= $id_retur; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="update_retur"
                                    value="1"
                                >

                                <textarea
                                    name="catatan_kasir"
                                    maxlength="2000"
                                    placeholder="Catatan kasir (opsional). Contoh: Pengajuan retur telah diperiksa."
                                ></textarea>

                                <div class="action-buttons">
                                    <button
                                        type="submit"
                                        name="aksi"
                                        value="setujui"
                                        class="btn-action btn-approve"
                                    >
                                        ✓ Setujui Retur
                                    </button>

                                    <button
                                        type="submit"
                                        name="aksi"
                                        value="tolak"
                                        class="btn-action btn-reject"
                                    >
                                        ✕ Tolak Retur
                                    </button>
                                </div>

                                <div class="action-help">
                                    Periksa alasan, barang yang dipilih, jumlah retur,
                                    dan bukti foto pelanggan sebelum menyetujui atau menolak retur.
                                </div>
                            </form>

                        <?php elseif ($status === 'disetujui'): ?>

                            <form
                                method="post"
                                class="action-form"
                                onsubmit="return confirm('Mulai proses retur ini?');"
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrf_token); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_retur"
                                    value="<?= $id_retur; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="update_retur"
                                    value="1"
                                >

                                <textarea
                                    name="catatan_kasir"
                                    maxlength="2000"
                                    placeholder="Catatan proses (opsional)."
                                ></textarea>

                                <button
                                    type="submit"
                                    name="aksi"
                                    value="proses"
                                    class="btn-action btn-process"
                                >
                                    ↻ Mulai Proses Retur
                                </button>

                                <div class="action-help">
                                    <?php if ($jenis === 'uang'): ?>
                                        Pastikan data rekening atau dompet digital pelanggan
                                        benar sebelum mengirim pengembalian uang.
                                    <?php else: ?>
                                        Siapkan barang pengganti sebelum melanjutkan proses pengiriman.
                                    <?php endif; ?>
                                </div>
                            </form>

                        <?php elseif ($status === 'diproses'): ?>

                            <form
                                method="post"
                                class="action-form"
                                onsubmit="return confirm('Tandai retur ini sudah selesai? Pastikan uang sudah dikirim atau barang pengganti sudah dikirim.');"
                            >
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($csrf_token); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_retur"
                                    value="<?= $id_retur; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="update_retur"
                                    value="1"
                                >

                                <textarea
                                    name="catatan_kasir"
                                    maxlength="2000"
                                    placeholder="Catatan penyelesaian. Contoh: Dana telah dikirim ke pelanggan."
                                ></textarea>

                                <button
                                    type="submit"
                                    name="aksi"
                                    value="selesai"
                                    class="btn-action btn-finish"
                                >
                                    ✓ Selesaikan Retur
                                </button>

                                <div class="action-help">
                                    <?php if ($jenis === 'uang'): ?>
                                        Klik selesai hanya setelah pengembalian uang
                                        benar-benar berhasil dikirim.
                                    <?php else: ?>
                                        Klik selesai hanya setelah barang pengganti
                                        benar-benar dikirim kepada pelanggan.
                                    <?php endif; ?>
                                </div>
                            </form>

                        <?php elseif ($status === 'selesai'): ?>

                            <div class="finished-info">
                                ✓ Retur telah selesai diproses.
                            </div>

                        <?php elseif ($status === 'ditolak'): ?>

                            <div class="rejected-info">
                                ✕ Pengajuan retur telah ditolak.
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </article>

        <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>
</main>

<script>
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
