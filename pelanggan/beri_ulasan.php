
<?php
/*
|--------------------------------------------------------------------------
| BERI ULASAN PELANGGAN
| Toko Malaya
|--------------------------------------------------------------------------
*/

// ========================================
// SECURITY, DATABASE & PENGATURAN TOKO
// ========================================

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

$pengaturanToko = ambilPengaturanToko($conn);

// ========================================
// CEK LOGIN DAN ROLE
// ========================================

if (!isset($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header('Location: ../index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];

if ($id_user <= 0) {
    header('Location: ../auth/login.php');
    exit;
}

$csrf_token = csrf_token();

// ========================================
// VALIDASI ID PESANAN
// ========================================

$id_pesanan = filter_input(
    INPUT_GET,
    'id_pesanan',
    FILTER_VALIDATE_INT
);

if (
    $id_pesanan === false ||
    $id_pesanan === null ||
    $id_pesanan < 1
) {
    header(
        'Location: pesanan.php?error=' .
        urlencode('Pesanan tidak valid.')
    );
    exit;
}

// ========================================
// FUNGSI HELPER
// ========================================

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka): string
{
    return 'Rp ' . number_format(
        (float) $angka,
        0,
        ',',
        '.'
    );
}

function jumlahKarakter(string $teks): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($teks, 'UTF-8')
        : strlen($teks);
}

/*
|--------------------------------------------------------------------------
| URL ASSET PENGATURAN TOKO
|--------------------------------------------------------------------------
*/

function ulasan_asset_url($path, string $fallback = ''): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return $fallback;
    }

    // URL eksternal atau data URI.
    if (
        preg_match(
            '~^(https?://|data:image/)~i',
            $path
        )
    ) {
        return $path;
    }

    // Tolak protokol atau format URL yang tidak diizinkan.
    if (
        preg_match('~^[a-z][a-z0-9+.-]*:~i', $path) ||
        strpos($path, '\\') !== false
    ) {
        return $fallback;
    }

    $path = str_replace('\\', '/', $path);

    $path = ltrim($path, '/');

    $segments = explode('/', $path);

    foreach ($segments as $segment) {
        if ($segment === '..' || $segment === '.') {
            return $fallback;
        }
    }

    return '../' . $path;
}

$nama_toko = trim(
    (string) ($pengaturanToko['nama_toko'] ?? '')
);

if ($nama_toko === '') {
    $nama_toko = 'Toko Malaya';
}

$logo_toko = ulasan_asset_url(
    $pengaturanToko['logo'] ?? '',
    '../assets/SembakoKu (3).png'
);

$favicon_toko = ulasan_asset_url(
    $pengaturanToko['favicon'] ?? '',
    '../assets/SembakoKu (3).png'
);

// ========================================
// CEK KONEKSI DATABASE
// ========================================

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log(
        '[Toko Malaya][beri_ulasan.php] Koneksi database tidak tersedia.'
    );

    http_response_code(500);
    exit('Koneksi database bermasalah.');
}

// ========================================
// CEK TABEL TESTIMONI
// ========================================

try {
    $cek_tabel = mysqli_query(
        $conn,
        "SHOW TABLES LIKE 'testimoni'"
    );

    if (
        !$cek_tabel ||
        mysqli_num_rows($cek_tabel) === 0
    ) {
        error_log(
            '[Toko Malaya][beri_ulasan.php] Tabel testimoni tidak ditemukan.'
        );

        http_response_code(500);
        exit('Fitur ulasan sementara tidak tersedia.');
    }

    mysqli_free_result($cek_tabel);

} catch (Throwable $e) {

    error_log(
        '[Toko Malaya][beri_ulasan.php] Cek tabel: ' .
        $e->getMessage()
    );

    http_response_code(500);
    exit('Terjadi kesalahan pada sistem ulasan.');
}

// ========================================
// AMBIL DATA PESANAN MILIK PELANGGAN
// ========================================

try {

    $query_pesanan = "
        SELECT
            p.id_pesanan,
            p.tanggal_pesanan,
            p.total_harga,
            p.status
        FROM pesanan p
        WHERE p.id_pesanan = ?
          AND p.id_user = ?
          AND p.status = 'selesai'
        LIMIT 1
    ";

    $stmt_pesanan = mysqli_prepare(
        $conn,
        $query_pesanan
    );

    if (!$stmt_pesanan) {
        throw new RuntimeException(
            'Gagal menyiapkan query pesanan.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_pesanan,
        'ii',
        $id_pesanan,
        $id_user
    );

    mysqli_stmt_execute($stmt_pesanan);

    $result_pesanan = mysqli_stmt_get_result(
        $stmt_pesanan
    );

    $pesanan = $result_pesanan
        ? mysqli_fetch_assoc($result_pesanan)
        : null;

    mysqli_stmt_close($stmt_pesanan);

} catch (Throwable $e) {

    error_log(
        '[Toko Malaya][beri_ulasan.php] Ambil pesanan: ' .
        $e->getMessage()
    );

    http_response_code(500);
    exit('Data pesanan belum dapat dimuat.');
}

if (!$pesanan) {
    header(
        'Location: pesanan.php?error=' .
        urlencode('Pesanan tidak ditemukan atau belum selesai.')
    );
    exit;
}

// ========================================
// CEK APAKAH PESANAN SUDAH DIULAS
// ========================================

try {

    $stmt_ulasan = mysqli_prepare(
        $conn,
        "
        SELECT id_testimoni
        FROM testimoni
        WHERE id_pesanan = ?
        LIMIT 1
        "
    );

    if (!$stmt_ulasan) {
        throw new RuntimeException(
            'Gagal menyiapkan query ulasan.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_ulasan,
        'i',
        $id_pesanan
    );

    mysqli_stmt_execute($stmt_ulasan);

    $result_ulasan = mysqli_stmt_get_result(
        $stmt_ulasan
    );

    $sudah_diulas = $result_ulasan
        ? mysqli_fetch_assoc($result_ulasan)
        : null;

    mysqli_stmt_close($stmt_ulasan);

} catch (Throwable $e) {

    error_log(
        '[Toko Malaya][beri_ulasan.php] Cek ulasan: ' .
        $e->getMessage()
    );

    http_response_code(500);
    exit('Status ulasan belum dapat diperiksa.');
}

if ($sudah_diulas) {
    header(
        'Location: pesanan.php?error=' .
        urlencode('Pesanan ini sudah pernah diberi ulasan.')
    );
    exit;
}

// ========================================
// AMBIL DETAIL PRODUK
// ========================================

$produk = [];

try {

    $query_produk = "
        SELECT
            dp.id_detail,
            dp.jumlah,
            dp.harga,
            dp.subtotal,
            b.nama_barang,
            b.gambar,
            b.satuan
        FROM detail_pesanan dp
        INNER JOIN barang b
            ON dp.id_barang = b.id_barang
        WHERE dp.id_pesanan = ?
        ORDER BY dp.id_detail ASC
    ";

    $stmt_produk = mysqli_prepare(
        $conn,
        $query_produk
    );

    if (!$stmt_produk) {
        throw new RuntimeException(
            'Gagal menyiapkan query detail produk.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_produk,
        'i',
        $id_pesanan
    );

    mysqli_stmt_execute($stmt_produk);

    $result_produk = mysqli_stmt_get_result(
        $stmt_produk
    );

    if ($result_produk) {
        while ($row = mysqli_fetch_assoc($result_produk)) {
            $produk[] = $row;
        }
    }

    mysqli_stmt_close($stmt_produk);

} catch (Throwable $e) {

    error_log(
        '[Toko Malaya][beri_ulasan.php] Ambil detail produk: ' .
        $e->getMessage()
    );

    http_response_code(500);
    exit('Detail produk pesanan belum dapat dimuat.');
}

if (empty($produk)) {
    http_response_code(404);
    exit('Produk pada pesanan ini tidak ditemukan.');
}

// ========================================
// PROSES SIMPAN ULASAN
// ========================================

$error = '';
$rating_input = 0;
$komentar_input = '';

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['kirim_ulasan'])
) {

    // ------------------------------------
    // VALIDASI CSRF
    // ------------------------------------

    $token_post = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token_post) ||
        $token_post === '' ||
        !verify_csrf($token_post)
    ) {
        http_response_code(403);

        $error = 'Sesi keamanan tidak valid. Silakan muat ulang halaman.';

    } else {

        // ------------------------------------
        // VALIDASI INPUT RATING
        // ------------------------------------

        $rating_input = filter_var(
            $_POST['rating'] ?? null,
            FILTER_VALIDATE_INT
        );

        $komentar_input = trim(
            (string) ($_POST['komentar'] ?? '')
        );

        if (
            $rating_input === false ||
            $rating_input === null ||
            $rating_input < 1 ||
            $rating_input > 5
        ) {

            $rating_input = 0;

            $error = 'Silakan pilih rating bintang 1 sampai 5.';

        } elseif (
            jumlahKarakter($komentar_input) < 10
        ) {

            $error = 'Ulasan minimal terdiri dari 10 karakter.';

        } elseif (
            jumlahKarakter($komentar_input) > 1000
        ) {

            $error = 'Ulasan maksimal 1000 karakter.';

        } else {

            // ------------------------------------
            // SIMPAN DENGAN TRANSAKSI
            // ------------------------------------

            $transaksi_dimulai = false;

            $stmt_cek = null;
            $stmt_cek_ulasan = null;
            $stmt_insert = null;

            try {

                mysqli_begin_transaction($conn);
                $transaksi_dimulai = true;

                /*
                |--------------------------------------------------------------------------
                | KUNCI PESANAN DAN VALIDASI ULANG
                |--------------------------------------------------------------------------
                */

                $stmt_cek = mysqli_prepare(
                    $conn,
                    "
                    SELECT id_pesanan
                    FROM pesanan
                    WHERE id_pesanan = ?
                      AND id_user = ?
                      AND status = 'selesai'
                    LIMIT 1
                    FOR UPDATE
                    "
                );

                if (!$stmt_cek) {
                    throw new RuntimeException(
                        'Gagal memeriksa ulang pesanan.'
                    );
                }

                mysqli_stmt_bind_param(
                    $stmt_cek,
                    'ii',
                    $id_pesanan,
                    $id_user
                );

                mysqli_stmt_execute($stmt_cek);

                $result_cek = mysqli_stmt_get_result(
                    $stmt_cek
                );

                $valid = $result_cek
                    ? mysqli_fetch_assoc($result_cek)
                    : null;

                mysqli_stmt_close($stmt_cek);
                $stmt_cek = null;

                if (!$valid) {
                    throw new DomainException(
                        'Pesanan tidak valid atau belum selesai.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | CEK ULASAN ULANG DI DALAM TRANSAKSI
                |--------------------------------------------------------------------------
                */

                $stmt_cek_ulasan = mysqli_prepare(
                    $conn,
                    "
                    SELECT id_testimoni
                    FROM testimoni
                    WHERE id_pesanan = ?
                    LIMIT 1
                    "
                );

                if (!$stmt_cek_ulasan) {
                    throw new RuntimeException(
                        'Gagal memeriksa ulasan.'
                    );
                }

                mysqli_stmt_bind_param(
                    $stmt_cek_ulasan,
                    'i',
                    $id_pesanan
                );

                mysqli_stmt_execute($stmt_cek_ulasan);

                $result_cek_ulasan = mysqli_stmt_get_result(
                    $stmt_cek_ulasan
                );

                $ulasan_ada = $result_cek_ulasan
                    ? mysqli_fetch_assoc($result_cek_ulasan)
                    : null;

                mysqli_stmt_close($stmt_cek_ulasan);
                $stmt_cek_ulasan = null;

                if ($ulasan_ada) {
                    throw new DomainException(
                        'Pesanan ini sudah pernah diberi ulasan.'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | INSERT ULASAN
                |--------------------------------------------------------------------------
                */

                $stmt_insert = mysqli_prepare(
                    $conn,
                    "
                    INSERT INTO testimoni (
                        id_user,
                        id_pesanan,
                        rating,
                        komentar
                    )
                    VALUES (?, ?, ?, ?)
                    "
                );

                if (!$stmt_insert) {
                    throw new RuntimeException(
                        'Gagal menyiapkan penyimpanan ulasan.'
                    );
                }

                mysqli_stmt_bind_param(
                    $stmt_insert,
                    'iiis',
                    $id_user,
                    $id_pesanan,
                    $rating_input,
                    $komentar_input
                );

                mysqli_stmt_execute($stmt_insert);

                mysqli_stmt_close($stmt_insert);
                $stmt_insert = null;

                /*
                |--------------------------------------------------------------------------
                | COMMIT
                |--------------------------------------------------------------------------
                */

                mysqli_commit($conn);
                $transaksi_dimulai = false;

                header(
                    'Location: pesanan.php?success=' .
                    urlencode('Terima kasih! Ulasan kamu berhasil dikirim.')
                );
                exit;

            } catch (DomainException $e) {

                if ($stmt_cek instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_cek);
                }

                if ($stmt_cek_ulasan instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_cek_ulasan);
                }

                if ($stmt_insert instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_insert);
                }

                if ($transaksi_dimulai) {
                    mysqli_rollback($conn);
                    $transaksi_dimulai = false;
                }

                $error = $e->getMessage();

            } catch (Throwable $e) {

                if ($stmt_cek instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_cek);
                }

                if ($stmt_cek_ulasan instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_cek_ulasan);
                }

                if ($stmt_insert instanceof mysqli_stmt) {
                    mysqli_stmt_close($stmt_insert);
                }

                if ($transaksi_dimulai) {
                    try {
                        mysqli_rollback($conn);
                    } catch (Throwable $rollback_error) {
                        error_log(
                            '[Toko Malaya][beri_ulasan.php] Rollback: ' .
                            $rollback_error->getMessage()
                        );
                    }

                    $transaksi_dimulai = false;
                }

                // Duplikat jika terdapat unique constraint.
                if (
                    $e instanceof mysqli_sql_exception &&
                    (int) $e->getCode() === 1062
                ) {
                    $error = 'Pesanan ini sudah pernah diberi ulasan.';
                } else {
                    error_log(
                        '[Toko Malaya][beri_ulasan.php] Simpan ulasan: ' .
                        $e->getMessage()
                    );

                    $error = 'Ulasan gagal dikirim. Silakan coba kembali.';
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Beri Ulasan - <?= e($nama_toko); ?></title>

<link rel="icon" href="<?= e($favicon_toko); ?>">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: #f8fafc;
    color: #1f2937;
}

a {
    text-decoration: none;
}

/* NAVBAR */

.navbar {
    position: sticky;
    top: 0;
    z-index: 10;
    background: white;
    border-bottom: 1px solid #e5e7eb;
}

.navbar-inner {
    max-width: 1200px;
    min-height: 68px;
    margin: auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.logo {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #153b63;
    font-size: 20px;
    font-weight: bold;
}

.logo-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    background: #1677d2;
    border-radius: 10px;
    overflow: hidden;
}

.logo-icon img {
    width: 35px;
    height: 35px;
    object-fit: contain;
}

.back-link {
    color: #1677d2;
    font-size: 13px;
    font-weight: 600;
}

/* MAIN */

.main {
    max-width: 800px;
    margin: auto;
    padding: 30px 20px 50px;
}

.page-heading {
    margin-bottom: 22px;
}

.page-heading h1 {
    margin: 0 0 7px;
    color: #153b63;
    font-size: 26px;
}

.page-heading p {
    margin: 0;
    color: #6b7280;
    font-size: 13px;
    line-height: 1.6;
}

/* CARD */

.review-card {
    overflow: hidden;
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    box-shadow: 0 3px 12px #0f172a08;
}

.card-header {
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #fafafa;
    border-bottom: 1px solid #e5e7eb;
}

.order-number {
    color: #153b63;
    font-size: 14px;
    font-weight: bold;
}

.order-date {
    margin-top: 4px;
    color: #6b7280;
    font-size: 11px;
}

.status {
    padding: 6px 11px;
    border-radius: 20px;
    background: #dcfce7;
    color: #166534;
    font-size: 11px;
    font-weight: bold;
}

/* PRODUK */

.card-body {
    padding: 20px;
}

.section-title {
    margin: 0 0 14px;
    color: #153b63;
    font-size: 14px;
}

.product-list {
    display: flex;
    flex-direction: column;
}

.product-item {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 11px 0;
    border-bottom: 1px solid #f0f0f0;
}

.product-item:last-child {
    border-bottom: none;
}

.product-image {
    width: 55px;
    height: 55px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    overflow: hidden;
    background: #f8fafc;
    border: 1px solid #eee;
    border-radius: 7px;
}

.product-image img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.product-info {
    flex: 1;
    min-width: 0;
}

.product-name {
    margin-bottom: 5px;
    color: #1f2937;
    font-size: 13px;
    font-weight: bold;
}

.product-meta {
    color: #6b7280;
    font-size: 11px;
}

.product-price {
    color: #1677d2;
    font-size: 13px;
    font-weight: bold;
    white-space: nowrap;
}

.order-total {
    margin-top: 12px;
    padding-top: 13px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-top: 1px solid #e5e7eb;
}

.order-total span:first-child {
    color: #6b7280;
    font-size: 12px;
}

.order-total strong {
    color: #1677d2;
    font-size: 16px;
}

/* FORM */

.review-form {
    margin-top: 22px;
    padding-top: 22px;
    border-top: 1px solid #e5e7eb;
}

.form-label {
    display: block;
    margin-bottom: 12px;
    color: #153b63;
    font-size: 14px;
    font-weight: bold;
}

/* RATING */

.rating-area {
    margin-bottom: 24px;
}

.rating-stars {
    display: flex;
    flex-direction: row-reverse;
    justify-content: flex-end;
    gap: 7px;
}

.rating-stars input {
    display: none;
}

.rating-stars label {
    color: #d1d5db;
    font-size: 36px;
    cursor: pointer;
    transition: .15s;
}

.rating-stars label:hover,
.rating-stars label:hover ~ label,
.rating-stars input:checked ~ label {
    color: #f5a623;
}

.rating-caption {
    margin-top: 8px;
    color: #6b7280;
    font-size: 12px;
}

/* KOMENTAR */

textarea {
    width: 100%;
    min-height: 125px;
    padding: 13px;
    resize: vertical;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
    line-height: 1.6;
}

textarea:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px #1677d21a;
}

.char-count {
    margin-top: 6px;
    color: #9ca3af;
    font-size: 11px;
    text-align: right;
}

/* ALERT */

.alert {
    margin-bottom: 16px;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.5;
}

.alert-error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #fecaca;
}

/* BUTTON */

.form-actions {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.btn-cancel {
    padding: 11px 17px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    color: #4b5563;
    background: white;
    font-size: 12px;
    font-weight: bold;
}

.btn-submit {
    padding: 11px 19px;
    border: none;
    border-radius: 7px;
    background: #1677d2;
    color: white;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.btn-submit:hover {
    background: #125fa9;
}

/* FOOTER */

.footer {
    margin-top: 35px;
    padding: 20px 0;
    border-top: 1px solid #e5e7eb;
    color: #6b7280;
    font-size: 12px;
    text-align: center;
}

/* RESPONSIVE */

@media(max-width: 550px) {

    .navbar-inner {
        padding: 0 15px;
    }

    .logo {
        font-size: 17px;
    }

    .main {
        padding: 22px 13px 35px;
    }

    .page-heading h1 {
        font-size: 23px;
    }

    .card-header,
    .card-body {
        padding: 15px;
    }

    .product-image {
        width: 47px;
        height: 47px;
    }

    .product-price {
        font-size: 11px;
    }

    .rating-stars label {
        font-size: 32px;
    }

    .form-actions {
        flex-direction: column-reverse;
    }

    .btn-submit,
    .btn-cancel {
        width: 100%;
        text-align: center;
    }
}

</style>

</head>

<body>

<header class="navbar">

    <div class="navbar-inner">

        <a href="dashboard.php" class="logo">

            <span class="logo-icon">
                <img
                    src="<?= e($logo_toko); ?>"
                    alt="Logo <?= e($nama_toko); ?>"
                >
            </span>

            <span><?= e($nama_toko); ?></span>

        </a>

        <a href="pesanan.php" class="back-link">
            ← Kembali ke Pesanan
        </a>

    </div>

</header>

<main class="main">

    <div class="page-heading">

        <h1>Beri Ulasan</h1>

        <p>
            Bagikan pengalaman kamu setelah berbelanja di
            <?= e($nama_toko); ?>.
            Ulasan kamu membantu pelanggan lainnya.
        </p>

    </div>

    <div class="review-card">

        <div class="card-header">

            <div>

                <div class="order-number">
                    Pesanan #<?= str_pad(
                        (string) $id_pesanan,
                        5,
                        '0',
                        STR_PAD_LEFT
                    ); ?>
                </div>

                <div class="order-date">
                    <?= e(date(
                        'd/m/Y H:i',
                        strtotime($pesanan['tanggal_pesanan'])
                    )); ?>
                </div>

            </div>

            <span class="status">
                ✓ Selesai
            </span>

        </div>

        <div class="card-body">

            <h3 class="section-title">
                Produk yang Dibeli
            </h3>

            <div class="product-list">

                <?php foreach ($produk as $item): ?>

                    <?php
                    $gambar = trim((string) ($item['gambar'] ?? ''));
                    $nama_file_gambar = basename($gambar);

                    $path_gambar = __DIR__ . '/../uploads/' . $nama_file_gambar;
                    $url_gambar = '../uploads/' . rawurlencode($nama_file_gambar);

                    $gambar_ada = (
                        $gambar !== '' &&
                        $nama_file_gambar === $gambar &&
                        is_file($path_gambar)
                    );
                    ?>

                    <div class="product-item">

                        <div class="product-image">

                            <?php if ($gambar_ada): ?>

                                <img
                                    src="<?= e($url_gambar); ?>"
                                    alt="<?= e($item['nama_barang']); ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                📦

                            <?php endif; ?>

                        </div>

                        <div class="product-info">

                            <div class="product-name">
                                <?= e($item['nama_barang']); ?>
                            </div>

                            <div class="product-meta">

                                <?= (int) $item['jumlah']; ?>

                                <?= e($item['satuan']); ?>

                                × <?= rupiah($item['harga']); ?>

                            </div>

                        </div>

                        <div class="product-price">
                            <?= rupiah($item['subtotal']); ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <div class="order-total">

                <span>Total Pembayaran</span>

                <strong>
                    <?= rupiah($pesanan['total_harga']); ?>
                </strong>

            </div>

            <!-- FORM ULASAN -->

            <form
                method="POST"
                action="beri_ulasan.php?id_pesanan=<?= (int) $id_pesanan; ?>"
                class="review-form"
            >

                <?php if ($error !== ''): ?>

                    <div class="alert alert-error">
                        ⚠ <?= e($error); ?>
                    </div>

                <?php endif; ?>

                <div class="rating-area">

                    <label class="form-label">
                        Bagaimana pengalaman belanja kamu?
                    </label>

                    <div class="rating-stars">

                        <?php for ($bintang = 5; $bintang >= 1; $bintang--): ?>

                            <input
                                type="radio"
                                name="rating"
                                id="star<?= $bintang; ?>"
                                value="<?= $bintang; ?>"
                                <?= $rating_input === $bintang ? 'checked' : ''; ?>
                                <?= $bintang === 5 ? 'required' : ''; ?>
                            >

                            <label
                                for="star<?= $bintang; ?>"
                                title="<?= e([
                                    1 => 'Tidak puas',
                                    2 => 'Kurang puas',
                                    3 => 'Cukup puas',
                                    4 => 'Puas',
                                    5 => 'Sangat puas'
                                ][$bintang]); ?>"
                            >★</label>

                        <?php endfor; ?>

                    </div>

                    <div class="rating-caption" id="ratingCaption">
                        Pilih bintang sesuai pengalaman kamu.
                    </div>

                </div>

                <div>

                    <label class="form-label" for="komentar">
                        Tulis Ulasan Kamu
                    </label>

                    <textarea
                        name="komentar"
                        id="komentar"
                        maxlength="1000"
                        minlength="10"
                        placeholder="Ceritakan pengalaman kamu setelah berbelanja di <?= e($nama_toko); ?>..."
                        required
                    ><?= e($komentar_input); ?></textarea>

                    <div class="char-count">
                        <span id="charCount"><?= jumlahKarakter($komentar_input); ?></span>/1000 karakter
                    </div>

                </div>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrf_token); ?>"
                >

                <div class="form-actions">

                    <a href="pesanan.php" class="btn-cancel">
                        Batal
                    </a>

                    <button
                        type="submit"
                        name="kirim_ulasan"
                        value="1"
                        class="btn-submit"
                    >
                        ★ Kirim Ulasan
                    </button>

                </div>

            </form>

        </div>

    </div>

    <footer class="footer">

        © <?= date('Y'); ?> <?= e($nama_toko); ?>.
        Belanja kebutuhan sehari-hari dengan mudah.

    </footer>

</main>

<script>

// ========================================
// HITUNG KARAKTER KOMENTAR
// ========================================

const komentar = document.getElementById('komentar');
const charCount = document.getElementById('charCount');

komentar.addEventListener('input', function() {
    charCount.textContent = this.value.length;
});

// ========================================
// KETERANGAN RATING
// ========================================

const ratingInputs = document.querySelectorAll('input[name="rating"]');
const ratingCaption = document.getElementById('ratingCaption');

const ratingText = {
    1: 'Sangat tidak puas',
    2: 'Kurang puas',
    3: 'Cukup puas',
    4: 'Puas',
    5: 'Sangat puas'
};

ratingInputs.forEach(function(input) {

    input.addEventListener('change', function() {
        ratingCaption.textContent = ratingText[this.value];
    });

});

// Tampilkan keterangan jika rating sudah terpilih.
const ratingTerpilih = document.querySelector('input[name="rating"]:checked');

if (ratingTerpilih) {
    ratingCaption.textContent = ratingText[ratingTerpilih.value];
}

</script>

</body>
</html>
