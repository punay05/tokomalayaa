
<?php
date_default_timezone_set('Asia/Jakarta');

// ======================================
// SECURITY & DATABASE
// ======================================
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


// ======================================
// HELPER
// ======================================
function e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka): string
{
    return 'Rp ' . number_format(
        (float)$angka,
        0,
        ',',
        '.'
    );
}

function tampilkanError(string $pesan): void
{
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Struk Tidak Ditemukan</title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">
        <style>
            body {
                font-family: Arial, sans-serif;
                background: #f5f5f5;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                margin: 0;
            }
            .error-box {
                background: white;
                padding: 30px;
                border-radius: 10px;
                text-align: center;
                max-width: 400px;
                box-shadow: 0 2px 12px rgba(0,0,0,.08);
            }
            .error-box h2 {
                color: #dc3545;
                margin-top: 0;
            }
            .error-box a {
                display: inline-block;
                margin-top: 15px;
                padding: 10px 18px;
                background: #1677d2;
                color: white;
                text-decoration: none;
                border-radius: 6px;
            }
        </style>
    </head>
    <body>
        <div class="error-box">
            <h2>Struk Tidak Ditemukan</h2>
            <p><?= e($pesan) ?></p>
            <a href="penjualan.php">Kembali ke Penjualan</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ======================================
// CEK LOGIN DAN ROLE
// ======================================
if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    header('Location: ../auth/login.php');
    exit;
}

$id_user = (int)$_SESSION['id_user'];

// ======================================
// VALIDASI ID PENJUALAN
// ======================================
$id_penjualan = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$id_penjualan || $id_penjualan <= 0) {
    tampilkanError('ID penjualan tidak valid.');
}

// ======================================
// CEK KONEKSI DATABASE
// ======================================
if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('Koneksi database tidak tersedia pada cetak_struk.php.');
    tampilkanError('Terjadi kesalahan saat mengambil data struk.');
}

// ======================================
// AMBIL DATA PENJUALAN
// Hanya kasir pemilik penjualan yang dapat
// melihat dan mencetak struk tersebut.
// ======================================
$sqlPenjualan = "
    SELECT
        p.id_penjualan,
        p.kode_penjualan,
        p.tanggal_penjualan,
        p.waktu_penjualan,
        p.total_penjualan,
        p.bayar,
        p.kembalian,
        u.nama AS nama_kasir
    FROM penjualan p
    JOIN users u
        ON p.id_user = u.id_user
    WHERE p.id_penjualan = ?
      AND p.id_user = ?
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $sqlPenjualan);

if (!$stmt) {
    error_log('Prepare data penjualan gagal: ' . mysqli_error($conn));
    tampilkanError('Terjadi kesalahan saat mengambil data struk.');
}

mysqli_stmt_bind_param(
    $stmt,
    'ii',
    $id_penjualan,
    $id_user
);

if (!mysqli_stmt_execute($stmt)) {
    error_log('Eksekusi data penjualan gagal: ' . mysqli_stmt_error($stmt));
    mysqli_stmt_close($stmt);
    tampilkanError('Terjadi kesalahan saat mengambil data struk.');
}

$result = mysqli_stmt_get_result($stmt);

if (!$result || mysqli_num_rows($result) === 0) {
    mysqli_stmt_close($stmt);
    tampilkanError('Data penjualan tidak ditemukan atau bukan milik akun kasir ini.');
}

$penjualan = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// ======================================
// AMBIL DETAIL PENJUALAN
// ======================================
$sqlDetail = "
    SELECT
        d.jumlah,
        d.harga_jual,
        d.subtotal,
        b.nama_barang
    FROM detail_penjualan d
    JOIN barang b
        ON d.id_barang = b.id_barang
    WHERE d.id_penjualan = ?
    ORDER BY d.id_detail_penjualan ASC
";

$stmtDetail = mysqli_prepare($conn, $sqlDetail);

if (!$stmtDetail) {
    error_log('Prepare detail penjualan gagal: ' . mysqli_error($conn));
    tampilkanError('Terjadi kesalahan saat mengambil detail struk.');
}

mysqli_stmt_bind_param(
    $stmtDetail,
    'i',
    $id_penjualan
);

if (!mysqli_stmt_execute($stmtDetail)) {
    error_log('Eksekusi detail penjualan gagal: ' . mysqli_stmt_error($stmtDetail));
    mysqli_stmt_close($stmtDetail);
    tampilkanError('Terjadi kesalahan saat mengambil detail struk.');
}

$detailResult = mysqli_stmt_get_result($stmtDetail);

if (!$detailResult) {
    mysqli_stmt_close($stmtDetail);
    tampilkanError('Detail penjualan tidak dapat ditampilkan.');
}

// ======================================
// FORMAT TANGGAL
// Tetap menggunakan waktu_penjualan
// sebagai sumber waktu seperti kode awal.
// ======================================
$timestamp = strtotime(
    (string)$penjualan['waktu_penjualan']
);

$tanggalCetak = $timestamp !== false
    ? date('d/m/Y H:i', $timestamp)
    : e($penjualan['tanggal_penjualan'] . ' ' . $penjualan['waktu_penjualan']);

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Struk <?= e($penjualan['kode_penjualan']) ?>
    </title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #eee;
            font-family: "Courier New", monospace;
        }

        .struk {
            width: 80mm;
            margin: 20px auto;
            background: white;
            padding: 5mm;
            font-size: 12px;
        }

        .center {
            text-align: center;
        }

        .center h2 {
            margin: 0 0 3px;
            font-size: 20px;
        }

        .center p {
            margin: 2px 0;
        }

        .garis {
            border-top: 1px dashed #000;
            margin: 8px 0;
        }

        .info {
            font-size: 11px;
            line-height: 1.5;
        }

        .item {
            margin-bottom: 7px;
        }

        .item-name {
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .item-detail {
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin: 4px 0;
        }

        .total-row span:last-child {
            text-align: right;
        }

        .total-row.bold {
            font-weight: bold;
            font-size: 14px;
        }

        .footer {
            text-align: center;
            margin-top: 12px;
        }

        .btn-print {
            display: block;
            width: 80mm;
            margin: 15px auto;
            padding: 12px;
            border: none;
            border-radius: 5px;
            background: #198754;
            color: white;
            cursor: pointer;
            font-weight: bold;
        }

        @media print {
            @page {
                size: 80mm auto;
                margin: 0;
            }

            body {
                background: white;
            }

            .struk {
                width: 80mm;
                margin: 0;
                padding: 4mm;
            }

            .btn-print {
                display: none;
            }
        }
    </style>
</head>

<body>

<div class="struk">

    <!-- HEADER -->
    <div class="center">
        <h2><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p>TOKO SEMBAKO</p>
        <p>Selamat Berbelanja</p>
    </div>

    <div class="garis"></div>

    <!-- INFORMASI PENJUALAN -->
    <div class="info">
        <div>
            No:
            <?= e($penjualan['kode_penjualan']) ?>
        </div>

        <div>
            Tanggal:
            <?= e($tanggalCetak) ?>
        </div>

        <div>
            Kasir:
            <?= e($penjualan['nama_kasir']) ?>
        </div>
    </div>

    <div class="garis"></div>

    <!-- DETAIL BARANG -->
    <?php if (mysqli_num_rows($detailResult) > 0): ?>

        <?php while ($item = mysqli_fetch_assoc($detailResult)): ?>

            <div class="item">

                <div class="item-name">
                    <?= e($item['nama_barang']) ?>
                </div>

                <div class="item-detail">
                    <span>
                        <?= (int)$item['jumlah'] ?>
                        x
                        <?= rupiah($item['harga_jual']) ?>
                    </span>

                    <span>
                        <?= rupiah($item['subtotal']) ?>
                    </span>
                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="item">
            Detail barang tidak tersedia.
        </div>

    <?php endif; ?>

    <div class="garis"></div>

    <!-- TOTAL -->
    <div class="total-row bold">
        <span>TOTAL</span>
        <span>
            <?= rupiah($penjualan['total_penjualan']) ?>
        </span>
    </div>

    <div class="total-row">
        <span>BAYAR</span>
        <span>
            <?= rupiah($penjualan['bayar']) ?>
        </span>
    </div>

    <div class="total-row">
        <span>KEMBALI</span>
        <span>
            <?= rupiah($penjualan['kembalian']) ?>
        </span>
    </div>

    <div class="garis"></div>

    <!-- FOOTER -->
    <div class="footer">
        <p>TERIMA KASIH</p>
        <p>Selamat Berbelanja</p>
    </div>

</div>

<button
    type="button"
    class="btn-print"
    onclick="window.print()"
>
    CETAK STRUK
</button>

<script>
window.onload = function () {
    window.print();
};
</script>

</body>
</html>

<?php
mysqli_stmt_close($stmtDetail);
?>
