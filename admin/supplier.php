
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


// =========================================================
// AUTHENTICATION
// =========================================================
if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

// =========================================================
// HELPER
// =========================================================
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function supplier_redirect(array $params = []): void
{
    $url = 'supplier.php';

    if ($params) {
        $url .= '?' . http_build_query($params);
    }

    header('Location: ' . $url);
    exit;
}

function supplier_flash(string $type, string $message): void
{
    $_SESSION['supplier_flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function supplier_panjang(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function supplier_post_int(string $key): int
{
    return filter_var(
        $_POST[$key] ?? null,
        FILTER_VALIDATE_INT
    ) ?: 0;
}

// =========================================================
// FLASH MESSAGE
// =========================================================
$pesan = '';
$tipePesan = '';

if (isset($_SESSION['supplier_flash'])) {
    $flash = $_SESSION['supplier_flash'];

    $pesan = (string) ($flash['message'] ?? '');
    $tipePesan = (string) ($flash['type'] ?? '');

    unset($_SESSION['supplier_flash']);
}

// =========================================================
// PROSES SEMUA PERUBAHAN DATA
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $redirectParams = [];

    if (isset($_POST['kembali_detail'])) {
        $idKembali = (int) ($_POST['id_supplier_kembali'] ?? 0);

        if ($idKembali > 0) {
            $redirectParams['detail'] = $idKembali;
        }
    }

    // -----------------------------------------------------
    // TAMBAH SUPPLIER
    // -----------------------------------------------------
    if (isset($_POST['tambah_supplier'])) {
        $nama_supplier = trim((string) ($_POST['nama_supplier'] ?? ''));
        $telepon = trim((string) ($_POST['telepon'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));

        if ($nama_supplier === '') {
            supplier_flash('error', 'Nama supplier wajib diisi.');
        } elseif (
            supplier_panjang($nama_supplier) > 100 ||
            supplier_panjang($telepon) > 30 ||
            supplier_panjang($alamat) > 500
        ) {
            supplier_flash('error', 'Data supplier melebihi batas panjang yang diizinkan.');
        } else {
            try {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_supplier
                     FROM supplier
                     WHERE nama_supplier = ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param($stmt, 's', $nama_supplier);
                mysqli_stmt_execute($stmt);

                $hasil = mysqli_stmt_get_result($stmt);
                $duplikat = mysqli_num_rows($hasil) > 0;

                mysqli_stmt_close($stmt);

                if ($duplikat) {
                    supplier_flash('error', 'Nama supplier tersebut sudah ada.');
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "INSERT INTO supplier
                         (nama_supplier, telepon, alamat)
                         VALUES (?, ?, ?)"
                    );

                    mysqli_stmt_bind_param(
                        $stmt,
                        'sss',
                        $nama_supplier,
                        $telepon,
                        $alamat
                    );

                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);

                    supplier_flash('success', 'Supplier berhasil ditambahkan.');
                }
            } catch (Throwable $e) {
                error_log('Supplier tambah: ' . $e->getMessage());
                supplier_flash('error', 'Gagal menambahkan supplier. Periksa kembali data supplier.');
            }
        }

        supplier_redirect();
    }

    // -----------------------------------------------------
    // EDIT SUPPLIER
    // -----------------------------------------------------
    if (isset($_POST['edit_supplier'])) {
        $id_supplier = supplier_post_int('id_supplier');
        $nama_supplier = trim((string) ($_POST['nama_supplier'] ?? ''));
        $telepon = trim((string) ($_POST['telepon'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));

        if ($id_supplier <= 0) {
            supplier_flash('error', 'ID supplier tidak valid.');
        } elseif ($nama_supplier === '') {
            supplier_flash('error', 'Nama supplier wajib diisi.');
        } elseif (
            supplier_panjang($nama_supplier) > 100 ||
            supplier_panjang($telepon) > 30 ||
            supplier_panjang($alamat) > 500
        ) {
            supplier_flash('error', 'Data supplier melebihi batas panjang yang diizinkan.');
        } else {
            try {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_supplier
                     FROM supplier
                     WHERE nama_supplier = ?
                     AND id_supplier <> ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'si',
                    $nama_supplier,
                    $id_supplier
                );

                mysqli_stmt_execute($stmt);
                $hasil = mysqli_stmt_get_result($stmt);
                $duplikat = mysqli_num_rows($hasil) > 0;
                mysqli_stmt_close($stmt);

                if ($duplikat) {
                    supplier_flash('error', 'Nama supplier tersebut sudah digunakan.');
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE supplier
                         SET nama_supplier = ?,
                             telepon = ?,
                             alamat = ?
                         WHERE id_supplier = ?"
                    );

                    mysqli_stmt_bind_param(
                        $stmt,
                        'sssi',
                        $nama_supplier,
                        $telepon,
                        $alamat,
                        $id_supplier
                    );

                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);

                    supplier_flash('success', 'Data supplier berhasil diperbarui.');
                }
            } catch (Throwable $e) {
                error_log('Supplier edit: ' . $e->getMessage());
                supplier_flash('error', 'Gagal memperbarui supplier. Silakan periksa kembali datanya.');
            }
        }

        supplier_redirect(
            $id_supplier > 0
                ? ['detail' => $id_supplier]
                : []
        );
    }

    // -----------------------------------------------------
    // HAPUS SUPPLIER
    // -----------------------------------------------------
    if (isset($_POST['hapus_supplier'])) {
        $id_supplier = supplier_post_int('id_supplier');

        if ($id_supplier <= 0) {
            supplier_flash('error', 'ID supplier tidak valid.');
            supplier_redirect();
        }

        try {
            mysqli_begin_transaction($conn);

            // Kunci data supplier agar tidak dihapus bersamaan.
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id_supplier
                 FROM supplier
                 WHERE id_supplier = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, 'i', $id_supplier);
            mysqli_stmt_execute($stmt);

            $hasil = mysqli_stmt_get_result($stmt);
            $supplierAda = mysqli_fetch_assoc($hasil);

            mysqli_stmt_close($stmt);

            if (!$supplierAda) {
                throw new RuntimeException('Supplier tidak ditemukan.');
            }

            // Supplier yang sudah digunakan pembelian tidak boleh dihapus.
            $stmt = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS jumlah
                 FROM pembelian
                 WHERE id_supplier = ?"
            );

            mysqli_stmt_bind_param($stmt, 'i', $id_supplier);
            mysqli_stmt_execute($stmt);

            $hasil = mysqli_stmt_get_result($stmt);
            $dataPembelian = mysqli_fetch_assoc($hasil);

            mysqli_stmt_close($stmt);

            if ((int) ($dataPembelian['jumlah'] ?? 0) > 0) {
                mysqli_rollback($conn);

                supplier_flash(
                    'error',
                    'Supplier tidak bisa dihapus karena sudah digunakan dalam data pembelian.'
                );

                supplier_redirect();
            }

            // Hapus relasi barang supplier terlebih dahulu.
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM supplier_barang
                 WHERE id_supplier = ?"
            );

            mysqli_stmt_bind_param($stmt, 'i', $id_supplier);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // Hapus supplier.
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM supplier
                 WHERE id_supplier = ?"
            );

            mysqli_stmt_bind_param($stmt, 'i', $id_supplier);
            mysqli_stmt_execute($stmt);

            $berhasil = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);

            if (!$berhasil) {
                throw new RuntimeException('Supplier gagal dihapus.');
            }

            mysqli_commit($conn);

            supplier_flash('success', 'Supplier berhasil dihapus.');

        } catch (Throwable $e) {
            mysqli_rollback($conn);

            error_log('Supplier hapus: ' . $e->getMessage());

            supplier_flash(
                'error',
                'Supplier gagal dihapus. Pastikan supplier tidak sedang digunakan oleh data lain.'
            );
        }

        supplier_redirect();
    }

    // -----------------------------------------------------
    // TAMBAH BARANG KE SUPPLIER
    // -----------------------------------------------------
    if (isset($_POST['tambah_barang_supplier'])) {
        $id_supplier = supplier_post_int('id_supplier');
        $id_barang = supplier_post_int('id_barang');

        $hargaInput = trim((string) ($_POST['harga_supplier'] ?? ''));

        $redirectParams = $id_supplier > 0
            ? ['detail' => $id_supplier]
            : [];

        if ($id_supplier <= 0 || $id_barang <= 0) {
            supplier_flash('error', 'Supplier dan barang harus dipilih.');
        } elseif (
            $hargaInput === '' ||
            !is_numeric($hargaInput) ||
            !is_finite((float) $hargaInput) ||
            (float) $hargaInput < 0
        ) {
            supplier_flash('error', 'Harga supplier tidak valid.');
        } else {
            $harga_supplier = (float) $hargaInput;

            try {
                mysqli_begin_transaction($conn);

                // Pastikan supplier tersedia.
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_supplier
                     FROM supplier
                     WHERE id_supplier = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($stmt, 'i', $id_supplier);
                mysqli_stmt_execute($stmt);

                $hasilSupplier = mysqli_stmt_get_result($stmt);
                $supplierAda = mysqli_fetch_assoc($hasilSupplier);

                mysqli_stmt_close($stmt);

                // Pastikan barang tersedia.
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_barang
                     FROM barang
                     WHERE id_barang = ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param($stmt, 'i', $id_barang);
                mysqli_stmt_execute($stmt);

                $hasilBarang = mysqli_stmt_get_result($stmt);
                $barangAda = mysqli_fetch_assoc($hasilBarang);

                mysqli_stmt_close($stmt);

                if (!$supplierAda || !$barangAda) {
                    throw new RuntimeException('Supplier atau barang tidak ditemukan.');
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_supplier
                     FROM supplier_barang
                     WHERE id_supplier = ?
                     AND id_barang = ?
                     LIMIT 1"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'ii',
                    $id_supplier,
                    $id_barang
                );

                mysqli_stmt_execute($stmt);

                $hasilCek = mysqli_stmt_get_result($stmt);
                $sudahAda = mysqli_num_rows($hasilCek) > 0;

                mysqli_stmt_close($stmt);

                if ($sudahAda) {
                    mysqli_rollback($conn);

                    supplier_flash(
                        'error',
                        'Barang tersebut sudah terdaftar pada supplier ini.'
                    );

                    supplier_redirect($redirectParams);
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO supplier_barang
                     (id_supplier, id_barang, harga_supplier)
                     VALUES (?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'iid',
                    $id_supplier,
                    $id_barang,
                    $harga_supplier
                );

                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                mysqli_commit($conn);

                supplier_flash(
                    'success',
                    'Barang berhasil ditambahkan ke supplier.'
                );

            } catch (Throwable $e) {
                mysqli_rollback($conn);

                error_log('Supplier tambah barang: ' . $e->getMessage());

                supplier_flash(
                    'error',
                    'Gagal menambahkan barang. Pastikan barang belum terdaftar pada supplier tersebut.'
                );
            }
        }

        supplier_redirect($redirectParams);
    }

    // -----------------------------------------------------
    // HAPUS BARANG DARI SUPPLIER
    // -----------------------------------------------------
    if (isset($_POST['hapus_barang_supplier'])) {
        $id_supplier = supplier_post_int('id_supplier');
        $id_barang = supplier_post_int('id_barang');

        if ($id_supplier <= 0 || $id_barang <= 0) {
            supplier_flash('error', 'Data supplier atau barang tidak valid.');
            supplier_redirect();
        }

        try {
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM supplier_barang
                 WHERE id_supplier = ?
                 AND id_barang = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'ii',
                $id_supplier,
                $id_barang
            );

            mysqli_stmt_execute($stmt);

            $berhasil = mysqli_stmt_affected_rows($stmt) > 0;

            mysqli_stmt_close($stmt);

            if ($berhasil) {
                supplier_flash(
                    'success',
                    'Barang berhasil dihapus dari supplier.'
                );
            } else {
                supplier_flash(
                    'error',
                    'Relasi barang supplier tidak ditemukan.'
                );
            }

        } catch (Throwable $e) {
            error_log('Supplier hapus barang: ' . $e->getMessage());

            supplier_flash(
                'error',
                'Gagal menghapus barang dari supplier.'
            );
        }

        supplier_redirect(['detail' => $id_supplier]);
    }
}

// =========================================================
// PARAMETER PENCARIAN DAN DETAIL
// =========================================================
$cari = trim((string) ($_GET['cari'] ?? ''));

$idDetailSupplier = filter_var(
    $_GET['detail'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$idDetailSupplier || $idDetailSupplier < 1) {
    $idDetailSupplier = 0;
}

// =========================================================
// AMBIL DATA SUPPLIER
// =========================================================
$supplierList = [];
$jumlahSupplier = 0;

try {
    if ($cari !== '') {
        $keyword = '%' . $cari . '%';

        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                s.id_supplier,
                s.nama_supplier,
                s.telepon,
                s.alamat,
                COUNT(DISTINCT sb.id_barang) AS jumlah_barang
             FROM supplier s
             LEFT JOIN supplier_barang sb
                ON s.id_supplier = sb.id_supplier
             WHERE s.nama_supplier LIKE ?
                OR s.telepon LIKE ?
                OR s.alamat LIKE ?
             GROUP BY
                s.id_supplier,
                s.nama_supplier,
                s.telepon,
                s.alamat
             ORDER BY s.nama_supplier ASC"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'sss',
            $keyword,
            $keyword,
            $keyword
        );

        mysqli_stmt_execute($stmt);
        $resultSupplier = mysqli_stmt_get_result($stmt);

    } else {
        $resultSupplier = mysqli_query(
            $conn,
            "SELECT
                s.id_supplier,
                s.nama_supplier,
                s.telepon,
                s.alamat,
                COUNT(DISTINCT sb.id_barang) AS jumlah_barang
             FROM supplier s
             LEFT JOIN supplier_barang sb
                ON s.id_supplier = sb.id_supplier
             GROUP BY
                s.id_supplier,
                s.nama_supplier,
                s.telepon,
                s.alamat
             ORDER BY s.nama_supplier ASC"
        );
    }

    while ($row = mysqli_fetch_assoc($resultSupplier)) {
        $supplierList[] = $row;
    }

    $jumlahSupplier = count($supplierList);

    if (isset($stmt)) {
        mysqli_stmt_close($stmt);
    }

} catch (Throwable $e) {
    error_log('Supplier daftar: ' . $e->getMessage());

    $pesan = 'Data supplier gagal dimuat.';
    $tipePesan = 'error';
}

// =========================================================
// DATA BARANG UNTUK MODAL
// =========================================================
$semuaBarang = [];

try {
    $barangResult = mysqli_query(
        $conn,
        "SELECT
            id_barang,
            kode_barang,
            nama_barang,
            satuan
         FROM barang
         ORDER BY nama_barang ASC"
    );

    while ($barang = mysqli_fetch_assoc($barangResult)) {
        $semuaBarang[] = $barang;
    }

} catch (Throwable $e) {
    error_log('Supplier daftar barang: ' . $e->getMessage());
}

// =========================================================
// DETAIL SUPPLIER
// =========================================================
$detailSupplier = null;
$barangSupplier = [];

if ($idDetailSupplier > 0) {
    try {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                id_supplier,
                nama_supplier,
                telepon,
                alamat
             FROM supplier
             WHERE id_supplier = ?
             LIMIT 1"
        );

        mysqli_stmt_bind_param(
            $stmt,
            'i',
            $idDetailSupplier
        );

        mysqli_stmt_execute($stmt);

        $hasilSupplier = mysqli_stmt_get_result($stmt);
        $detailSupplier = mysqli_fetch_assoc($hasilSupplier);

        mysqli_stmt_close($stmt);

        if ($detailSupplier) {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT
                    sb.id_barang,
                    sb.harga_supplier,
                    b.kode_barang,
                    b.nama_barang,
                    b.satuan
                 FROM supplier_barang sb
                 INNER JOIN barang b
                    ON sb.id_barang = b.id_barang
                 WHERE sb.id_supplier = ?
                 ORDER BY b.nama_barang ASC"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'i',
                $idDetailSupplier
            );

            mysqli_stmt_execute($stmt);

            $hasilBarangSupplier = mysqli_stmt_get_result($stmt);

            while ($row = mysqli_fetch_assoc($hasilBarangSupplier)) {
                $barangSupplier[] = $row;
            }

            mysqli_stmt_close($stmt);
        }

    } catch (Throwable $e) {
        error_log('Supplier detail: ' . $e->getMessage());

        $pesan = 'Detail supplier gagal dimuat.';
        $tipePesan = 'error';
    }
}

$namaAdmin = $_SESSION['nama'] ?? 'Admin';

$inisialAdmin = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr($namaAdmin, 0, 1, 'UTF-8'), 'UTF-8')
    : strtoupper(substr($namaAdmin, 0, 1));
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Supplier - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f5f7fb;
    color: #172033;
}

body.menu-open {
    overflow: hidden;
}

a {
    text-decoration: none;
}

/* =========================================================
   DRAWER ADMIN
========================================================= */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,.45);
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
    box-shadow: 8px 0 30px rgba(15,23,42,.12);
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
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 700;
}

.drawer-user-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.drawer-user-info strong {
    font-size: 13px;
    color: #172b45;
    overflow-wrap: anywhere;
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
    transition: .2s;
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
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.logout-link:hover {
    background: #fef2f2;
}

/* =========================================================
   TOPBAR
========================================================= */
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
    gap: 13px;
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #111827;
}

.logo {
    width: 44px;
    height: 44px;
    object-fit: contain;
    border-radius: 9px;
}

.brand-text {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.brand-text strong {
    font-size: 17px;
}

.brand-text small {
    color: #64748b;
    font-size: 12px;
}

.top-user {
    display: flex;
    align-items: center;
    gap: 11px;
    border: 1px solid #e2e8f0;
    padding: 6px 10px;
    border-radius: 12px;
}

.user-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    text-align: right;
}

.user-info strong {
    font-size: 14px;
}

.user-info small {
    color: #64748b;
    font-size: 12px;
}

.avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: grid;
    place-items: center;
    font-weight: bold;
    flex-shrink: 0;
}

.hamburger {
    border: 0;
    background: #f1f5f9;
    border-radius: 9px;
    width: 40px;
    height: 40px;
    font-size: 22px;
    cursor: pointer;
    color: #334155;
}

/* =========================================================
   KONTEN
========================================================= */
.main {
    max-width: 1200px;
    margin: auto;
    padding: 30px 24px 50px;
}

.page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 22px;
}

.page-header h1 {
    font-size: 26px;
    color: #102a43;
}

.page-header p {
    margin-top: 6px;
    color: #64748b;
    font-size: 14px;
}

.page-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 38px;
    padding: 9px 13px;
    border: 0;
    border-radius: 7px;
    font-size: 13px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    transition: .2s;
    font-family: inherit;
}

.btn:hover {
    transform: translateY(-1px);
}

.btn-primary {
    background: #1677d2;
    color: #fff;
}

.btn-primary:hover {
    background: #1265b3;
}

.btn-edit {
    background: #f59e0b;
    color: #fff;
}

.btn-edit:hover {
    background: #d97706;
}

.btn-delete {
    background: #dc2626;
    color: #fff;
}

.btn-delete:hover {
    background: #b91c1c;
}

.btn-detail {
    background: #0f766e;
    color: #fff;
}

.btn-detail:hover {
    background: #115e59;
}

.btn-secondary {
    background: #e5e7eb;
    color: #374151;
}

.btn-secondary:hover {
    background: #d1d5db;
}

.alert {
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 13px;
    border: 1px solid transparent;
}

.alert-success {
    background: #ecfdf3;
    color: #166534;
    border-color: #bbf7d0;
}

.alert-error {
    background: #fef2f2;
    color: #991b1b;
    border-color: #fecaca;
}

.info-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    padding: 17px 18px;
    margin-bottom: 18px;
}

.info-card span {
    display: block;
    color: #6b7280;
    font-size: 13px;
    margin-bottom: 5px;
}

.info-card strong {
    display: block;
    font-size: 24px;
    color: #111827;
}

.search-box {
    display: flex;
    gap: 8px;
    align-items: center;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    padding: 14px;
    margin-bottom: 18px;
}

.search-box input {
    flex: 1;
    min-width: 0;
    height: 38px;
    padding: 8px 11px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    font-size: 13px;
    outline: none;
}

.search-box input:focus,
.form-group input:focus,
.form-group textarea:focus,
.form-group select:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 2px rgba(22,119,210,.10);
}

.table-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    overflow: hidden;
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.data-table th,
.data-table td {
    padding: 12px 14px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
    vertical-align: middle;
    font-size: 13px;
}

.data-table th {
    background: #f8fafc;
    color: #374151;
    font-size: 12px;
    font-weight: bold;
    white-space: nowrap;
}

.data-table td {
    color: #374151;
}

.data-table tbody tr:hover {
    background: #f8fafc;
}

.data-table tbody tr:last-child td {
    border-bottom: none;
}

.supplier-name {
    font-weight: bold;
    color: #111827;
}

.badge {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    border-radius: 20px;
    background: #e8f1fb;
    color: #1677d2;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}

.aksi {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.empty-row {
    text-align: center !important;
    padding: 30px !important;
    color: #6b7280 !important;
}

.detail-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    padding: 20px;
    margin-bottom: 20px;
}

.detail-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 20px;
}

.detail-top h2 {
    margin-bottom: 7px;
    font-size: 20px;
    color: #111827;
}

.detail-info {
    color: #6b7280;
    font-size: 13px;
    line-height: 1.7;
}

.detail-card h3 {
    margin-bottom: 12px;
    font-size: 16px;
    color: #111827;
}

.detail-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.detail-table {
    width: 100%;
    overflow-x: auto;
}

.detail-table table {
    width: 100%;
    min-width: 700px;
    border-collapse: collapse;
}

.detail-table th,
.detail-table td {
    padding: 11px 12px;
    border: 1px solid #e5e7eb;
    text-align: left;
    font-size: 13px;
}

.detail-table th {
    background: #f8fafc;
    color: #374151;
}

.harga {
    font-weight: bold;
    white-space: nowrap;
}

/* =========================================================
   MODAL
========================================================= */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 2000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15,23,42,.55);
}

.modal-content {
    width: 600px;
    max-width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 10px;
    padding: 22px;
    box-shadow: 0 15px 40px rgba(0,0,0,.18);
}

.modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
}

.modal-header h2 {
    font-size: 19px;
    color: #111827;
}

.close {
    color: #6b7280;
    font-size: 27px;
    line-height: 1;
    cursor: pointer;
}

.close:hover {
    color: #111827;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    margin-bottom: 6px;
    color: #374151;
    font-size: 13px;
    font-weight: bold;
}

.form-group input,
.form-group textarea,
.form-group select {
    width: 100%;
    padding: 10px 11px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    font-family: Arial, sans-serif;
    font-size: 13px;
    outline: none;
}

.form-group textarea {
    min-height: 90px;
    resize: vertical;
}

.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
}

.modal-info {
    margin-bottom: 18px;
    padding: 11px 12px;
    background: #f8fafc;
    border-radius: 7px;
    color: #6b7280;
    font-size: 13px;
}

.modal-info strong {
    color: #111827;
}

/* =========================================================
   RESPONSIVE
========================================================= */
@media(max-width:768px) {
    .main {
        padding: 22px 14px 35px;
    }

    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .page-header h1 {
        font-size: 23px;
    }

    .search-box {
        flex-wrap: wrap;
    }

    .search-box input {
        flex-basis: 100%;
    }

    .detail-top {
        flex-direction: column;
    }

    .detail-actions {
        justify-content: flex-start;
    }

    .detail-card {
        padding: 16px;
    }

    .topbar {
        padding: 0 14px;
    }

    .brand-text,
    .user-info {
        display: none;
    }

    .top-user {
        border: 0;
    }
}

@media(max-width:480px) {
    .page-actions,
    .page-actions .btn {
        width: 100%;
    }

    .search-box {
        align-items: stretch;
        flex-direction: column;
    }

    .search-box .btn {
        width: 100%;
    }

    .modal {
        padding: 10px;
    }

    .modal-content {
        padding: 17px;
    }
}
</style>
</head>

<body>

<!-- OVERLAY -->
<div
    class="menu-overlay"
    id="overlay"
    onclick="closeMenu()"
></div>

<!-- =====================================================
     DRAWER ADMIN
===================================================== -->
<aside class="drawer" id="drawer">

    <div class="drawer-header">

        <div class="drawer-brand">
            <div class="drawer-logo">
                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>

            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin</span>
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
            <?= e($inisialAdmin) ?>
        </div>

        <div class="drawer-user-info">
            <strong><?= e($namaAdmin) ?></strong>
            <span>Admin</span>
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

        <a href="stok.php" class="menu-link active" aria-current="page">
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

    </nav>

    <div class="drawer-footer">

        <form
            method="post"
            action="../auth/logout.php"
            class="logout-form"
            onsubmit="return confirm('Yakin ingin keluar?')"
        >
            <?= csrf_field() ?>

            <button type="submit" class="logout-link">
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
            class="hamburger"
            type="button"
            onclick="toggleMenu()"
            aria-label="Buka menu"
            aria-expanded="false"
            aria-controls="drawer"
            id="hamburger"
        >☰</button>

        <a href="dashboard.php" class="brand">

            <img
                class="logo"
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>

        </a>

    </div>

    <div class="top-user">

        <div class="user-info">
            <strong><?= e($namaAdmin) ?></strong>
            <small>Admin</small>
        </div>

        <div class="avatar">
            <?= e($inisialAdmin) ?>
        </div>

    </div>

</header>

<!-- =====================================================
     KONTEN UTAMA
===================================================== -->
<main class="main">

    <div class="page-header">

        <div>
            <h1>Supplier</h1>
            <p>Kelola supplier dan barang yang disediakan.</p>
        </div>

        <div class="page-actions">

            <button
                type="button"
                class="btn btn-primary"
                onclick="bukaModalTambah()"
            >
                + Tambah Supplier
            </button>

        </div>

    </div>

    <!-- ALERT -->
    <?php if ($pesan !== ''): ?>

        <div
            class="alert <?= $tipePesan === 'success' ? 'alert-success' : 'alert-error' ?>"
            role="status"
        >
            <?= e($pesan) ?>
        </div>

    <?php endif; ?>

    <!-- =================================================
         DETAIL SUPPLIER
    ================================================== -->
    <?php if ($detailSupplier): ?>

        <section class="detail-card">

            <div class="detail-top">

                <div>

                    <h2><?= e($detailSupplier['nama_supplier']) ?></h2>

                    <div class="detail-info">

                        Telepon:
                        <?= trim((string) $detailSupplier['telepon']) !== ''
                            ? e($detailSupplier['telepon'])
                            : '-'
                        ?>

                        <br>

                        Alamat:
                        <?= trim((string) $detailSupplier['alamat']) !== ''
                            ? nl2br(e($detailSupplier['alamat']))
                            : '-'
                        ?>

                    </div>

                </div>

                <div class="detail-actions">

                    <a href="supplier.php" class="btn btn-secondary">
                        ← Kembali
                    </a>

                    <button
                        type="button"
                        class="btn btn-primary"
                        onclick="bukaModalBarang()"
                    >
                        + Tambah Barang
                    </button>

                </div>

            </div>

            <h3>Barang yang Disediakan Supplier</h3>

            <div class="detail-table">

                <?php if (count($barangSupplier) > 0): ?>

                    <table>

                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Kode Barang</th>
                                <th>Nama Barang</th>
                                <th>Satuan</th>
                                <th>Harga Supplier</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($barangSupplier as $index => $barang): ?>

                                <tr>

                                    <td><?= $index + 1 ?></td>

                                    <td><?= e($barang['kode_barang']) ?></td>

                                    <td>
                                        <strong><?= e($barang['nama_barang']) ?></strong>
                                    </td>

                                    <td><?= e($barang['satuan']) ?></td>

                                    <td class="harga">
                                        Rp <?= number_format(
                                            (float) $barang['harga_supplier'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?>
                                    </td>

                                    <td>

                                        <form
                                            method="post"
                                            onsubmit="return confirm('Yakin ingin menghapus barang ini dari supplier?')"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_supplier"
                                                value="<?= (int) $detailSupplier['id_supplier'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="id_barang"
                                                value="<?= (int) $barang['id_barang'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="hapus_barang_supplier"
                                                class="btn btn-delete"
                                            >
                                                Hapus
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php else: ?>

                    <div class="empty-row">
                        Supplier ini belum memiliki barang yang disediakan.
                        <br><br>
                        Klik <strong>+ Tambah Barang</strong> untuk menambahkan barang.
                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php elseif ($idDetailSupplier > 0): ?>

        <div class="alert alert-error">
            Supplier yang diminta tidak ditemukan.
        </div>

    <?php endif; ?>

    <!-- =================================================
         TOTAL SUPPLIER
    ================================================== -->
    <div class="info-card">
        <span>Total Supplier</span>
        <strong><?= (int) $jumlahSupplier ?></strong>
    </div>

    <!-- =================================================
         PENCARIAN
    ================================================== -->
    <form method="get" class="search-box">

        <input
            type="text"
            name="cari"
            placeholder="Cari nama, telepon, atau alamat supplier..."
            value="<?= e($cari) ?>"
        >

        <button type="submit" class="btn btn-primary">
            Cari
        </button>

        <?php if ($cari !== ''): ?>

            <a href="supplier.php" class="btn btn-secondary">
                Reset
            </a>

        <?php endif; ?>

    </form>

    <!-- =================================================
         TABEL SUPPLIER
    ================================================== -->
    <section class="table-card">

        <div class="table-wrapper">

            <table class="data-table">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Supplier</th>
                        <th>Telepon</th>
                        <th>Alamat</th>
                        <th>Produk Disuplai</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($supplierList) > 0): ?>

                        <?php foreach ($supplierList as $index => $supplier): ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td>
                                    <div class="supplier-name">
                                        <?= e($supplier['nama_supplier']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= trim((string) $supplier['telepon']) !== ''
                                        ? e($supplier['telepon'])
                                        : '-'
                                    ?>
                                </td>

                                <td>
                                    <?= trim((string) $supplier['alamat']) !== ''
                                        ? nl2br(e($supplier['alamat']))
                                        : '-'
                                    ?>
                                </td>

                                <td>
                                    <span class="badge">
                                        <?= (int) $supplier['jumlah_barang'] ?> produk
                                    </span>
                                </td>

                                <td>

                                    <div class="aksi">

                                        <a
                                            href="supplier.php?detail=<?= (int) $supplier['id_supplier'] ?>"
                                            class="btn btn-detail"
                                        >
                                            Kelola Barang
                                        </a>

                                        <button
                                            type="button"
                                            class="btn btn-edit"
                                            onclick="bukaModalEdit(
                                                <?= (int) $supplier['id_supplier'] ?>,
                                                <?= e(json_encode($supplier['nama_supplier'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>,
                                                <?= e(json_encode($supplier['telepon'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>,
                                                <?= e(json_encode($supplier['alamat'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>
                                            )"
                                        >
                                            Edit
                                        </button>

                                        <form
                                            method="post"
                                            onsubmit="return confirm('Yakin ingin menghapus supplier ini?')"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_supplier"
                                                value="<?= (int) $supplier['id_supplier'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="hapus_supplier"
                                                class="btn btn-delete"
                                            >
                                                Hapus
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-row">
                                Belum ada data supplier.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<!-- =====================================================
     MODAL TAMBAH SUPPLIER
===================================================== -->
<div class="modal" id="modalTambah">

    <div class="modal-content">

        <div class="modal-header">

            <h2>Tambah Supplier</h2>

            <span
                class="close"
                onclick="tutupModalTambah()"
                role="button"
                tabindex="0"
                aria-label="Tutup modal"
            >&times;</span>

        </div>

        <form method="post">

            <?= csrf_field() ?>

            <div class="form-group">

                <label for="tambah_nama_supplier">
                    Nama Supplier
                </label>

                <input
                    type="text"
                    id="tambah_nama_supplier"
                    name="nama_supplier"
                    maxlength="100"
                    placeholder="Masukkan nama supplier"
                    required
                >

            </div>

            <div class="form-group">

                <label for="tambah_telepon">
                    Nomor Telepon
                </label>

                <input
                    type="text"
                    id="tambah_telepon"
                    name="telepon"
                    maxlength="30"
                    placeholder="Contoh: 081234567890"
                >

            </div>

            <div class="form-group">

                <label for="tambah_alamat">
                    Alamat
                </label>

                <textarea
                    id="tambah_alamat"
                    name="alamat"
                    maxlength="500"
                    placeholder="Masukkan alamat supplier"
                ></textarea>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="tutupModalTambah()"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    name="tambah_supplier"
                    class="btn btn-primary"
                >
                    Simpan Supplier
                </button>

            </div>

        </form>

    </div>

</div>

<!-- =====================================================
     MODAL EDIT SUPPLIER
===================================================== -->
<div class="modal" id="modalEdit">

    <div class="modal-content">

        <div class="modal-header">

            <h2>Edit Supplier</h2>

            <span
                class="close"
                onclick="tutupModalEdit()"
                role="button"
                tabindex="0"
                aria-label="Tutup modal"
            >&times;</span>

        </div>

        <form method="post">

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="id_supplier"
                id="edit_id_supplier"
            >

            <div class="form-group">

                <label for="edit_nama_supplier">
                    Nama Supplier
                </label>

                <input
                    type="text"
                    name="nama_supplier"
                    id="edit_nama_supplier"
                    maxlength="100"
                    required
                >

            </div>

            <div class="form-group">

                <label for="edit_telepon">
                    Nomor Telepon
                </label>

                <input
                    type="text"
                    name="telepon"
                    id="edit_telepon"
                    maxlength="30"
                >

            </div>

            <div class="form-group">

                <label for="edit_alamat">
                    Alamat
                </label>

                <textarea
                    name="alamat"
                    id="edit_alamat"
                    maxlength="500"
                ></textarea>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="tutupModalEdit()"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    name="edit_supplier"
                    class="btn btn-primary"
                >
                    Simpan Perubahan
                </button>

            </div>

        </form>

    </div>

</div>

<!-- =====================================================
     MODAL TAMBAH BARANG SUPPLIER
===================================================== -->
<?php if ($detailSupplier): ?>

<div class="modal" id="modalBarang">

    <div class="modal-content">

        <div class="modal-header">

            <h2>Tambah Barang Supplier</h2>

            <span
                class="close"
                onclick="tutupModalBarang()"
                role="button"
                tabindex="0"
                aria-label="Tutup modal"
            >&times;</span>

        </div>

        <div class="modal-info">

            Supplier:
            <strong><?= e($detailSupplier['nama_supplier']) ?></strong>

        </div>

        <form method="post">

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="id_supplier"
                value="<?= (int) $detailSupplier['id_supplier'] ?>"
            >

            <div class="form-group">

                <label for="pilih_barang">
                    Pilih Barang
                </label>

                <select
                    name="id_barang"
                    id="pilih_barang"
                    required
                >

                    <option value="">
                        -- Pilih Barang --
                    </option>

                    <?php foreach ($semuaBarang as $barang): ?>

                        <option value="<?= (int) $barang['id_barang'] ?>">

                            <?= e($barang['kode_barang']) ?>
                            -
                            <?= e($barang['nama_barang']) ?>
                            (<?= e($barang['satuan']) ?>)

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="harga_supplier">
                    Harga Supplier
                </label>

                <input
                    type="number"
                    name="harga_supplier"
                    id="harga_supplier"
                    min="0"
                    step="0.01"
                    placeholder="Contoh: 15000"
                    required
                >

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    onclick="tutupModalBarang()"
                >
                    Batal
                </button>

                <button
                    type="submit"
                    name="tambah_barang_supplier"
                    class="btn btn-primary"
                >
                    Tambahkan Barang
                </button>

            </div>

        </form>

    </div>

</div>

<?php endif; ?>

<!-- =====================================================
     JAVASCRIPT
===================================================== -->
<script>
const drawer = document.getElementById('drawer');
const overlay = document.getElementById('overlay');
const hamburger = document.getElementById('hamburger');

function openMenu() {
    drawer.classList.add('show');
    overlay.classList.add('show');
    document.body.classList.add('menu-open');

    hamburger.setAttribute('aria-expanded', 'true');
    hamburger.setAttribute('aria-label', 'Tutup menu');
}

function closeMenu() {
    drawer.classList.remove('show');
    overlay.classList.remove('show');
    document.body.classList.remove('menu-open');

    hamburger.setAttribute('aria-expanded', 'false');
    hamburger.setAttribute('aria-label', 'Buka menu');
}

function toggleMenu() {
    if (drawer.classList.contains('show')) {
        closeMenu();
    } else {
        openMenu();
    }
}

// =========================================================
// MODAL TAMBAH
// =========================================================
function bukaModalTambah() {
    document.getElementById('modalTambah').style.display = 'flex';
}

function tutupModalTambah() {
    document.getElementById('modalTambah').style.display = 'none';
}

// =========================================================
// MODAL EDIT
// =========================================================
function bukaModalEdit(id, nama, telepon, alamat) {
    document.getElementById('edit_id_supplier').value = id;
    document.getElementById('edit_nama_supplier').value = nama;
    document.getElementById('edit_telepon').value = telepon;
    document.getElementById('edit_alamat').value = alamat;

    document.getElementById('modalEdit').style.display = 'flex';
}

function tutupModalEdit() {
    document.getElementById('modalEdit').style.display = 'none';
}

// =========================================================
// MODAL BARANG
// =========================================================
function bukaModalBarang() {
    const modal = document.getElementById('modalBarang');

    if (modal) {
        modal.style.display = 'flex';
    }
}

function tutupModalBarang() {
    const modal = document.getElementById('modalBarang');

    if (modal) {
        modal.style.display = 'none';
    }
}

// =========================================================
// TUTUP MODAL DENGAN KLIK DI LUAR
// =========================================================
window.addEventListener('click', function(event) {
    const modalTambah = document.getElementById('modalTambah');
    const modalEdit = document.getElementById('modalEdit');
    const modalBarang = document.getElementById('modalBarang');

    if (event.target === modalTambah) {
        tutupModalTambah();
    }

    if (event.target === modalEdit) {
        tutupModalEdit();
    }

    if (modalBarang && event.target === modalBarang) {
        tutupModalBarang();
    }
});

// =========================================================
// TUTUP MODAL DAN DRAWER DENGAN ESCAPE
// =========================================================
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();
        tutupModalTambah();
        tutupModalEdit();
        tutupModalBarang();
    }
});
</script>

</body>
</html>
