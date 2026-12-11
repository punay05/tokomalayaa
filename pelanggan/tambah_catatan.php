
<?php
/*
|--------------------------------------------------------------------------
| TAMBAH / UPDATE CATATAN KERANJANG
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

function json_response(
    int $status,
    bool $success,
    string $message
): void {
    http_response_code($status);

    echo json_encode(
        [
            'success' => $success,
            'message' => $message
        ],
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

    json_response(
        405,
        false,
        'Metode permintaan tidak diizinkan.'
    );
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
    json_response(
        401,
        false,
        'Anda belum login sebagai pelanggan.'
    );
}

$id_user = filter_var(
    $_SESSION['id_user'],
    FILTER_VALIDATE_INT
);

if ($id_user === false || $id_user === null || $id_user <= 0) {
    json_response(
        401,
        false,
        'Sesi pengguna tidak valid. Silakan login kembali.'
    );
}

/*
|--------------------------------------------------------------------------
| VALIDASI CSRF
|--------------------------------------------------------------------------
| Token dapat dikirim melalui:
| - POST csrf_token
| - Header X-CSRF-Token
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
    json_response(
        403,
        false,
        'Sesi keamanan tidak valid. Muat ulang halaman dan coba kembali.'
    );
}

/*
|--------------------------------------------------------------------------
| VALIDASI ID KERANJANG
|--------------------------------------------------------------------------
*/

$id_keranjang_input = $_POST['id_keranjang'] ?? null;

$id_keranjang = filter_var(
    $id_keranjang_input,
    FILTER_VALIDATE_INT
);

if (
    $id_keranjang === false ||
    $id_keranjang === null ||
    $id_keranjang <= 0
) {
    json_response(
        422,
        false,
        'Data keranjang tidak valid.'
    );
}

/*
|--------------------------------------------------------------------------
| VALIDASI CATATAN
|--------------------------------------------------------------------------
*/

$catatan_input = $_POST['catatan'] ?? '';

if (!is_string($catatan_input)) {
    json_response(
        422,
        false,
        'Format catatan tidak valid.'
    );
}

$catatan = trim($catatan_input);

if (function_exists('mb_strlen')) {
    $panjang_catatan = mb_strlen($catatan, 'UTF-8');
} else {
    $panjang_catatan = strlen($catatan);
}

if ($panjang_catatan > 500) {
    json_response(
        422,
        false,
        'Catatan maksimal 500 karakter.'
    );
}

/*
|--------------------------------------------------------------------------
| UPDATE CATATAN
|--------------------------------------------------------------------------
| Kepemilikan item diverifikasi langsung pada UPDATE.
| Dengan demikian, pengguna tidak dapat mengubah catatan
| milik pengguna lain hanya dengan mengganti ID keranjang.
|--------------------------------------------------------------------------
*/

$stmt_update = null;

try {

    $query_update = "
        UPDATE keranjang
        SET catatan = ?
        WHERE id_keranjang = ?
          AND id_user = ?
        LIMIT 1
    ";

    $stmt_update = mysqli_prepare($conn, $query_update);

    if (!$stmt_update) {
        throw new RuntimeException(
            'Gagal menyiapkan query update catatan.'
        );
    }

    mysqli_stmt_bind_param(
        $stmt_update,
        'sii',
        $catatan,
        $id_keranjang,
        $id_user
    );

    if (!mysqli_stmt_execute($stmt_update)) {
        throw new RuntimeException(
            'Gagal menjalankan query update catatan.'
        );
    }

    $affected_rows = mysqli_stmt_affected_rows($stmt_update);

    mysqli_stmt_close($stmt_update);
    $stmt_update = null;

    /*
    |--------------------------------------------------------------------------
    | CEK HASIL UPDATE
    |--------------------------------------------------------------------------
    | affected_rows = 0 dapat berarti:
    | 1. Item tidak ditemukan atau bukan milik pengguna.
    | 2. Catatan memang tidak berubah.
    |
    | Karena itu, lakukan pemeriksaan keberadaan item jika
    | UPDATE tidak mengubah data.
    |--------------------------------------------------------------------------
    */

    if ($affected_rows === 0) {

        $query_check = "
            SELECT id_keranjang
            FROM keranjang
            WHERE id_keranjang = ?
              AND id_user = ?
            LIMIT 1
        ";

        $stmt_check = mysqli_prepare($conn, $query_check);

        if (!$stmt_check) {
            throw new RuntimeException(
                'Gagal menyiapkan pemeriksaan keranjang.'
            );
        }

        mysqli_stmt_bind_param(
            $stmt_check,
            'ii',
            $id_keranjang,
            $id_user
        );

        if (!mysqli_stmt_execute($stmt_check)) {
            throw new RuntimeException(
                'Gagal memeriksa keberadaan keranjang.'
            );
        }

        $result_check = mysqli_stmt_get_result($stmt_check);

        $item_ditemukan = (
            $result_check &&
            mysqli_num_rows($result_check) > 0
        );

        mysqli_stmt_close($stmt_check);
        $stmt_check = null;

        if (!$item_ditemukan) {
            json_response(
                404,
                false,
                'Item keranjang tidak ditemukan atau bukan milik Anda.'
            );
        }
    }

    json_response(
        200,
        true,
        'Catatan berhasil disimpan.'
    );

} catch (Throwable $e) {

    if ($stmt_update instanceof mysqli_stmt) {
        mysqli_stmt_close($stmt_update);
    }

    if (isset($stmt_check) && $stmt_check instanceof mysqli_stmt) {
        mysqli_stmt_close($stmt_check);
    }

    /*
    |--------------------------------------------------------------------------
    | LOG ERROR INTERNAL
    |--------------------------------------------------------------------------
    | Detail database tidak ditampilkan kepada pengguna.
    |--------------------------------------------------------------------------
    */

    error_log(
        '[Toko Malaya][tambah_catatan.php] ' .
        $e->getMessage()
    );

    json_response(
        500,
        false,
        'Terjadi kesalahan saat menyimpan catatan. Silakan coba kembali.'
    );
}
