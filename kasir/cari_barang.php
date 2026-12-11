
<?php
// =========================================================
// SECURITY & DATABASE
// =========================================================
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

// =========================================================
// RESPONSE JSON
// =========================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function responseJson(
    bool $success,
    string $message = '',
    array $barang = [],
    int $statusCode = 200
): void {
    http_response_code($statusCode);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'barang' => $barang
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    exit;
}

// =========================================================
// CEK METODE REQUEST
// =========================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');

    responseJson(
        false,
        'Metode permintaan tidak diizinkan.',
        [],
        405
    );
}

// =========================================================
// CEK LOGIN DAN ROLE
// =========================================================
if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    responseJson(
        false,
        'Akses ditolak. Silakan login sebagai kasir.',
        [],
        403
    );
}

// =========================================================
// CEK KONEKSI DATABASE
// =========================================================
if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('Koneksi database tidak tersedia pada cari_barang.php.');

    responseJson(
        false,
        'Koneksi database tidak tersedia.',
        [],
        500
    );
}

if (!mysqli_set_charset($conn, 'utf8mb4')) {
    error_log('Gagal mengatur charset database: ' . mysqli_error($conn));

    responseJson(
        false,
        'Terjadi kesalahan koneksi database.',
        [],
        500
    );
}

// =========================================================
// VALIDASI KATA KUNCI
// =========================================================
if (
    !isset($_GET['q']) ||
    !is_string($_GET['q'])
) {
    responseJson(
        false,
        'Kata kunci pencarian tidak valid.',
        [],
        400
    );
}

$q = trim($_GET['q']);

if ($q === '') {
    responseJson(
        true,
        'Masukkan nama, kode, atau barcode produk.',
        []
    );
}

// Batasi maksimal 100 karakter.
if (function_exists('mb_strlen') && function_exists('mb_substr')) {
    if (mb_strlen($q, 'UTF-8') > 100) {
        $q = mb_substr($q, 0, 100, 'UTF-8');
    }
} else {
    if (strlen($q) > 300) {
        responseJson(
            false,
            'Kata kunci pencarian terlalu panjang.',
            [],
            400
        );
    }
}

// =========================================================
// PERSIAPAN PENCARIAN
// =========================================================
$keyword = '%' . $q . '%';

// =========================================================
// QUERY BARANG
// =========================================================
$sql = "
    SELECT
        id_barang,
        kode_barang,
        barcode,
        nama_barang,
        harga_jual,
        satuan
    FROM barang
    WHERE
        barcode = ?
        OR kode_barang = ?
        OR barcode LIKE ?
        OR kode_barang LIKE ?
        OR nama_barang LIKE ?
    ORDER BY
        CASE
            WHEN barcode = ? THEN 1
            WHEN kode_barang = ? THEN 2
            ELSE 3
        END ASC,
        nama_barang ASC
    LIMIT 20
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    error_log('Prepare cari barang gagal: ' . mysqli_error($conn));

    responseJson(
        false,
        'Gagal menyiapkan pencarian produk.',
        [],
        500
    );
}

// =========================================================
// BIND PARAMETER
// =========================================================
if (!mysqli_stmt_bind_param(
    $stmt,
    'sssssss',
    $q,
    $q,
    $keyword,
    $keyword,
    $keyword,
    $q,
    $q
)) {
    error_log('Bind parameter cari barang gagal: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    responseJson(
        false,
        'Terjadi kesalahan saat mencari produk.',
        [],
        500
    );
}

// =========================================================
// EKSEKUSI QUERY
// =========================================================
if (!mysqli_stmt_execute($stmt)) {
    error_log('Eksekusi cari barang gagal: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    responseJson(
        false,
        'Terjadi kesalahan saat mencari produk.',
        [],
        500
    );
}

// =========================================================
// AMBIL HASIL QUERY
// =========================================================
if (!mysqli_stmt_bind_result(
    $stmt,
    $id_barang,
    $kode_barang,
    $barcode,
    $nama_barang,
    $harga_jual,
    $satuan
)) {
    error_log('Bind hasil cari barang gagal: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    responseJson(
        false,
        'Gagal membaca hasil pencarian.',
        [],
        500
    );
}

$barang = [];

while (mysqli_stmt_fetch($stmt)) {
    $barang[] = [
        'id_barang' => (int)$id_barang,
        'kode_barang' => (string)$kode_barang,
        'barcode' => (string)($barcode ?? ''),
        'nama_barang' => (string)$nama_barang,
        'harga_jual' => (float)$harga_jual,
        'satuan' => (string)$satuan
    ];
}

mysqli_stmt_close($stmt);

// =========================================================
// RESPONSE
// =========================================================
if (count($barang) === 0) {
    responseJson(
        false,
        'Produk tidak ditemukan.',
        []
    );
}

responseJson(
    true,
    'Produk berhasil ditemukan.',
    $barang
);
