
<?php
/*
|--------------------------------------------------------------------------
| TAMBAH PRODUK KE KERANJANG
| Toko Malaya
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

/*
|--------------------------------------------------------------------------
| RESPONSE JSON
|--------------------------------------------------------------------------
*/

function json_response(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| CEK METODE REQUEST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    json_response(405, [
        'success' => false,
        'message' => 'Metode permintaan tidak diizinkan.'
    ]);
}

/*
|--------------------------------------------------------------------------
| CEK LOGIN DAN ROLE
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'pelanggan'
) {
    json_response(401, [
        'success' => false,
        'message' => 'Silakan login terlebih dahulu.'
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

/*
|--------------------------------------------------------------------------
| VALIDASI CSRF
|--------------------------------------------------------------------------
*/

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
        'message' => 'Sesi keamanan tidak valid. Muat ulang halaman dan coba kembali.'
    ]);
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID PRODUK
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| INISIALISASI STATEMENT
|--------------------------------------------------------------------------
*/

$transaction_started = false;

$stmt_barang = null;
$stmt_cek = null;
$stmt_update = null;
$stmt_insert = null;
$stmt_total = null;

/*
|--------------------------------------------------------------------------
| PROSES PENAMBAHAN PRODUK
|--------------------------------------------------------------------------
*/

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
    | AMBIL DAN KUNCI DATA BARANG
    |--------------------------------------------------------------------------
    */

    $query_barang = "
        SELECT
            id_barang,
            nama_barang,
            stok
        FROM barang
        WHERE id_barang = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt_barang = mysqli_prepare($conn, $query_barang);

    if (!$stmt_barang) {
        throw new RuntimeException(
            'Gagal menyiapkan pemeriksaan barang.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_barang,
        'i',
        $id_barang
    );

    mysqli_stmt_execute($stmt_barang);

    $result_barang = mysqli_stmt_get_result($stmt_barang);

    $barang = $result_barang
        ? mysqli_fetch_assoc($result_barang)
        : null;

    mysqli_stmt_close($stmt_barang);
    $stmt_barang = null;

    if (!$barang) {
        mysqli_rollback($conn);
        $transaction_started = false;

        json_response(404, [
            'success' => false,
            'message' => 'Produk tidak ditemukan.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI STOK
    |--------------------------------------------------------------------------
    */

    $stok = (int) $barang['stok'];

    if ($stok <= 0) {
        mysqli_rollback($conn);
        $transaction_started = false;

        json_response(422, [
            'success' => false,
            'message' => 'Stok produk sedang habis.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CEK PRODUK DALAM KERANJANG
    |--------------------------------------------------------------------------
    */

    $query_cek = "
        SELECT
            id_keranjang,
            jumlah
        FROM keranjang
        WHERE id_user = ?
          AND id_barang = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmt_cek = mysqli_prepare($conn, $query_cek);

    if (!$stmt_cek) {
        throw new RuntimeException(
            'Gagal menyiapkan pemeriksaan keranjang.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_cek,
        'ii',
        $id_user,
        $id_barang
    );

    mysqli_stmt_execute($stmt_cek);

    $result_cek = mysqli_stmt_get_result($stmt_cek);

    $keranjang = $result_cek
        ? mysqli_fetch_assoc($result_cek)
        : null;

    mysqli_stmt_close($stmt_cek);
    $stmt_cek = null;

    /*
    |--------------------------------------------------------------------------
    | PRODUK SUDAH ADA DI KERANJANG
    |--------------------------------------------------------------------------
    */

    if ($keranjang) {

        $jumlah_lama = (int) $keranjang['jumlah'];
        $jumlah_baru = $jumlah_lama + 1;

        if ($jumlah_lama < 0 || $jumlah_baru > $stok) {
            mysqli_rollback($conn);
            $transaction_started = false;

            json_response(422, [
                'success' => false,
                'message' => 'Jumlah sudah mencapai stok yang tersedia.'
            ]);
        }

        $id_keranjang = (int) $keranjang['id_keranjang'];

        $query_update = "
            UPDATE keranjang
            SET jumlah = ?
            WHERE id_keranjang = ?
              AND id_user = ?
              AND id_barang = ?
            LIMIT 1
        ";

        $stmt_update = mysqli_prepare($conn, $query_update);

        if (!$stmt_update) {
            throw new RuntimeException(
                'Gagal menyiapkan update keranjang.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt_update,
            'iiii',
            $jumlah_baru,
            $id_keranjang,
            $id_user,
            $id_barang
        );

        mysqli_stmt_execute($stmt_update);

        mysqli_stmt_close($stmt_update);
        $stmt_update = null;

    } else {

        /*
        |--------------------------------------------------------------------------
        | PRODUK BELUM ADA DI KERANJANG
        |--------------------------------------------------------------------------
        */

        $jumlah = 1;

        $query_insert = "
            INSERT INTO keranjang (
                id_user,
                id_barang,
                jumlah
            )
            VALUES (?, ?, ?)
        ";

        $stmt_insert = mysqli_prepare($conn, $query_insert);

        if (!$stmt_insert) {
            throw new RuntimeException(
                'Gagal menyiapkan penambahan keranjang.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt_insert,
            'iii',
            $id_user,
            $id_barang,
            $jumlah
        );

        mysqli_stmt_execute($stmt_insert);

        mysqli_stmt_close($stmt_insert);
        $stmt_insert = null;
    }

    /*
    |--------------------------------------------------------------------------
    | HITUNG TOTAL ITEM KERANJANG
    |--------------------------------------------------------------------------
    */

    $query_total = "
        SELECT COALESCE(SUM(jumlah), 0) AS total
        FROM keranjang
        WHERE id_user = ?
    ";

    $stmt_total = mysqli_prepare($conn, $query_total);

    if (!$stmt_total) {
        throw new RuntimeException(
            'Gagal menyiapkan penghitungan keranjang.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_total,
        'i',
        $id_user
    );

    mysqli_stmt_execute($stmt_total);

    $result_total = mysqli_stmt_get_result($stmt_total);

    $data_total = $result_total
        ? mysqli_fetch_assoc($result_total)
        : null;

    mysqli_stmt_close($stmt_total);
    $stmt_total = null;

    $total_keranjang = (int) ($data_total['total'] ?? 0);

    /*
    |--------------------------------------------------------------------------
    | COMMIT TRANSAKSI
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
        'message' => $barang['nama_barang'] .
            ' berhasil ditambahkan ke keranjang.',
        'total_keranjang' => $total_keranjang
    ]);

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | TUTUP STATEMENT
    |--------------------------------------------------------------------------
    */

    foreach (
        [
            $stmt_barang,
            $stmt_cek,
            $stmt_update,
            $stmt_insert,
            $stmt_total
        ] as $stmt
    ) {
        if ($stmt instanceof mysqli_stmt) {
            try {
                mysqli_stmt_close($stmt);
            } catch (Throwable $close_error) {
                error_log(
                    '[Toko Malaya][tambah_keranjang.php] Close statement: ' .
                    $close_error->getMessage()
                );
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ROLLBACK TRANSAKSI
    |--------------------------------------------------------------------------
    */

    if ($transaction_started) {
        try {
            mysqli_rollback($conn);
        } catch (Throwable $rollback_error) {
            error_log(
                '[Toko Malaya][tambah_keranjang.php] Rollback: ' .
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
        '[Toko Malaya][tambah_keranjang.php] ' .
        $e->getMessage()
    );

    json_response(500, [
        'success' => false,
        'message' => 'Terjadi kesalahan saat menambahkan produk. Silakan coba kembali.'
    ]);
}
