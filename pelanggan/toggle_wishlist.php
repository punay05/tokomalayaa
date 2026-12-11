
<?php
/*
|--------------------------------------------------------------------------
| TOGGLE WISHLIST PELANGGAN
| Toko Malaya
|--------------------------------------------------------------------------
*/

// ========================================
// SECURITY & DATABASE
// ========================================

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

// ========================================
// RESPONSE JSON
// ========================================

function json_response(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// ========================================
// CEK METODE REQUEST
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    json_response(405, [
        'success' => false,
        'message' => 'Metode permintaan tidak valid.'
    ]);
}

// ========================================
// CEK LOGIN DAN ROLE PELANGGAN
// ========================================

if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'pelanggan'
) {
    json_response(401, [
        'success' => false,
        'message' => 'Sesi pelanggan tidak ditemukan. Silakan login kembali.'
    ]);
}

$id_user = filter_var(
    $_SESSION['id_user'],
    FILTER_VALIDATE_INT
);

if ($id_user === false || $id_user === null || $id_user <= 0) {
    json_response(401, [
        'success' => false,
        'message' => 'Sesi pengguna tidak valid. Silakan login kembali.'
    ]);
}

// ========================================
// VALIDASI CSRF
// ========================================

$csrf_token = $_POST['csrf_token']
    ?? $_SERVER['HTTP_X_CSRF_TOKEN']
    ?? '';

if (
    !is_string($csrf_token) ||
    $csrf_token === '' ||
    !verify_csrf($csrf_token)
) {
    json_response(403, [
        'success' => false,
        'message' => 'Sesi keamanan tidak valid. Muat ulang halaman.'
    ]);
}

// ========================================
// VALIDASI ID PRODUK
// ========================================

$id_barang = filter_var(
    $_POST['id_barang'] ?? null,
    FILTER_VALIDATE_INT
);

if (
    $id_barang === false ||
    $id_barang === null ||
    $id_barang <= 0
) {
    json_response(422, [
        'success' => false,
        'message' => 'Produk tidak valid.'
    ]);
}

// ========================================
// CEK KONEKSI DATABASE
// ========================================

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log(
        '[Toko Malaya][toggle_wishlist.php] Koneksi database tidak tersedia.'
    );

    json_response(500, [
        'success' => false,
        'message' => 'Koneksi database bermasalah.'
    ]);
}

// ========================================
// INISIALISASI TRANSAKSI & STATEMENT
// ========================================

$transaction_started = false;

$stmt_produk = null;
$stmt_wishlist = null;
$stmt_delete = null;
$stmt_insert = null;

// ========================================
// PROSES TOGGLE WISHLIST
// ========================================

try {

    /*
    |--------------------------------------------------------------------------
    | MULAI TRANSAKSI
    |--------------------------------------------------------------------------
    */

    mysqli_begin_transaction($conn);
    $transaction_started = true;

    /*
    |--------------------------------------------------------------------------
    | KUNCI BARIS PRODUK
    |--------------------------------------------------------------------------
    */

    $query_produk = "
        SELECT id_barang
        FROM barang
        WHERE id_barang = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt_produk = mysqli_prepare($conn, $query_produk);

    if (!$stmt_produk) {
        throw new RuntimeException(
            'Gagal menyiapkan pemeriksaan produk.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_produk,
        'i',
        $id_barang
    );

    mysqli_stmt_execute($stmt_produk);
    mysqli_stmt_store_result($stmt_produk);

    $produk_ada = mysqli_stmt_num_rows($stmt_produk) > 0;

    mysqli_stmt_close($stmt_produk);
    $stmt_produk = null;

    if (!$produk_ada) {
        mysqli_rollback($conn);
        $transaction_started = false;

        json_response(404, [
            'success' => false,
            'message' => 'Produk tidak ditemukan.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | PERIKSA WISHLIST PELANGGAN
    |--------------------------------------------------------------------------
    */

    $query_wishlist = "
        SELECT id_wishlist
        FROM wishlist
        WHERE id_user = ?
          AND id_barang = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt_wishlist = mysqli_prepare($conn, $query_wishlist);

    if (!$stmt_wishlist) {
        throw new RuntimeException(
            'Gagal menyiapkan pemeriksaan wishlist.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_wishlist,
        'ii',
        $id_user,
        $id_barang
    );

    mysqli_stmt_execute($stmt_wishlist);
    mysqli_stmt_store_result($stmt_wishlist);

    $sudah_ada = mysqli_stmt_num_rows($stmt_wishlist) > 0;

    mysqli_stmt_close($stmt_wishlist);
    $stmt_wishlist = null;

    /*
    |--------------------------------------------------------------------------
    | JIKA SUDAH ADA, HAPUS WISHLIST
    |--------------------------------------------------------------------------
    */

    if ($sudah_ada) {

        $query_delete = "
            DELETE FROM wishlist
            WHERE id_user = ?
              AND id_barang = ?
        ";

        $stmt_delete = mysqli_prepare($conn, $query_delete);

        if (!$stmt_delete) {
            throw new RuntimeException(
                'Gagal menyiapkan penghapusan wishlist.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt_delete,
            'ii',
            $id_user,
            $id_barang
        );

        mysqli_stmt_execute($stmt_delete);

        $affected = mysqli_stmt_affected_rows($stmt_delete);

        mysqli_stmt_close($stmt_delete);
        $stmt_delete = null;

        if ($affected !== 1) {
            throw new RuntimeException(
                'Penghapusan wishlist tidak berhasil.'
            );
        }

        mysqli_commit($conn);
        $transaction_started = false;

        json_response(200, [
            'success' => true,
            'action' => 'removed',
            'message' => 'Produk dihapus dari Wishlist.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | JIKA BELUM ADA, TAMBAHKAN WISHLIST
    |--------------------------------------------------------------------------
    */

    $query_insert = "
        INSERT INTO wishlist (
            id_user,
            id_barang
        )
        VALUES (?, ?)
    ";

    $stmt_insert = mysqli_prepare($conn, $query_insert);

    if (!$stmt_insert) {
        throw new RuntimeException(
            'Gagal menyiapkan penambahan wishlist.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_insert,
        'ii',
        $id_user,
        $id_barang
    );

    mysqli_stmt_execute($stmt_insert);

    $inserted = mysqli_stmt_affected_rows($stmt_insert);

    mysqli_stmt_close($stmt_insert);
    $stmt_insert = null;

    if ($inserted !== 1) {
        throw new RuntimeException(
            'Penyimpanan wishlist tidak berhasil.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | COMMIT
    |--------------------------------------------------------------------------
    */

    mysqli_commit($conn);
    $transaction_started = false;

    /*
    |--------------------------------------------------------------------------
    | RESPONSE BERHASIL
    |--------------------------------------------------------------------------
    */

    json_response(200, [
        'success' => true,
        'action' => 'added',
        'message' => 'Produk berhasil ditambahkan ke Wishlist.'
    ]);

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | TUTUP STATEMENT
    |--------------------------------------------------------------------------
    */

    foreach (
        [
            $stmt_produk,
            $stmt_wishlist,
            $stmt_delete,
            $stmt_insert
        ] as $stmt
    ) {
        if ($stmt instanceof mysqli_stmt) {
            try {
                mysqli_stmt_close($stmt);
            } catch (Throwable $close_error) {
                error_log(
                    '[Toko Malaya][toggle_wishlist.php] Close statement: ' .
                    $close_error->getMessage()
                );
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ROLLBACK
    |--------------------------------------------------------------------------
    */

    if ($transaction_started) {
        try {
            mysqli_rollback($conn);
        } catch (Throwable $rollback_error) {
            error_log(
                '[Toko Malaya][toggle_wishlist.php] Rollback: ' .
                $rollback_error->getMessage()
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOG ERROR INTERNAL
    |--------------------------------------------------------------------------
    */

    error_log(
        '[Toko Malaya][toggle_wishlist.php] ' .
        $e->getMessage()
    );

    json_response(500, [
        'success' => false,
        'message' => 'Terjadi kesalahan saat memproses Wishlist. Silakan coba kembali.'
    ]);
}
