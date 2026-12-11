
<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// ========================================
// RESPONSE JSON
// ========================================
function responseJson(
    bool $success,
    string $message,
    array $data = [],
    int $status = 200
): void {
    http_response_code($status);

    echo json_encode(
        array_merge([
            'success' => $success,
            'message' => $message
        ], $data),
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// ========================================
// VALIDASI METODE REQUEST
// ========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    responseJson(
        false,
        'Metode permintaan tidak diizinkan.',
        [],
        405
    );
}

// ========================================
// CEK LOGIN DAN ROLE
// ========================================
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

// ========================================
// CEK KONEKSI DATABASE
// ========================================
if (!isset($conn) || !($conn instanceof mysqli)) {
    responseJson(
        false,
        'Koneksi database tidak tersedia.',
        [],
        500
    );
}

mysqli_set_charset($conn, 'utf8mb4');

// ========================================
// VALIDASI CSRF
// ========================================
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (!verify_csrf($csrfToken)) {
    responseJson(
        false,
        'Sesi keamanan tidak valid atau telah kedaluwarsa. Muat ulang halaman.',
        [],
        403
    );
}

// ========================================
// AMBIL DATA JSON
// ========================================
$rawInput = file_get_contents('php://input');

if ($rawInput === false || $rawInput === '') {
    responseJson(
        false,
        'Data penjualan tidak ditemukan.',
        [],
        400
    );
}

$input = json_decode($rawInput, true);

if (
    !is_array($input) ||
    json_last_error() !== JSON_ERROR_NONE
) {
    responseJson(
        false,
        'Format data penjualan tidak valid.',
        [],
        400
    );
}

// ========================================
// AMBIL DATA INPUT
// ========================================
$items = $input['items'] ?? [];
$bayarInput = $input['bayar'] ?? null;

if (!is_array($items) || count($items) === 0) {
    responseJson(
        false,
        'Belum ada barang dalam penjualan.',
        [],
        422
    );
}

// Batasi jumlah jenis barang dalam satu penjualan.
if (count($items) > 100) {
    responseJson(
        false,
        'Jumlah jenis barang dalam penjualan melebihi batas.',
        [],
        422
    );
}

if (
    !is_numeric($bayarInput) ||
    !is_finite((float)$bayarInput) ||
    (float)$bayarInput < 0
) {
    responseJson(
        false,
        'Nominal pembayaran tidak valid.',
        [],
        422
    );
}

$bayar = (float)$bayarInput;

// ========================================
// NORMALISASI ITEM
// ========================================
$itemsNormal = [];

foreach ($items as $item) {
    if (!is_array($item)) {
        responseJson(
            false,
            'Data barang tidak valid.',
            [],
            422
        );
    }

    $idBarang = filter_var(
        $item['id_barang'] ?? null,
        FILTER_VALIDATE_INT
    );

    $jumlah = filter_var(
        $item['jumlah'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $idBarang === false ||
        $idBarang === null ||
        $idBarang <= 0 ||
        $jumlah === false ||
        $jumlah === null ||
        $jumlah <= 0
    ) {
        responseJson(
            false,
            'ID barang atau jumlah barang tidak valid.',
            [],
            422
        );
    }

    // Gabungkan ID barang yang sama.
    if (!isset($itemsNormal[$idBarang])) {
        $itemsNormal[$idBarang] = 0;
    }

    $itemsNormal[$idBarang] += $jumlah;

    if ($itemsNormal[$idBarang] > 100000) {
        responseJson(
            false,
            'Jumlah barang tidak valid.',
            [],
            422
        );
    }
}

if (count($itemsNormal) === 0) {
    responseJson(
        false,
        'Barang penjualan tidak valid.',
        [],
        422
    );
}

// ========================================
// MULAI TRANSAKSI DATABASE
// ========================================
try {
    if (!mysqli_begin_transaction($conn)) {
        throw new Exception(
            'Gagal memulai proses penyimpanan penjualan.'
        );
    }

    $total = 0;
    $barangTransaksi = [];

    // ====================================
    // PREPARE QUERY BARANG
    // ====================================
    $stmtBarang = mysqli_prepare(
        $conn,
        "SELECT
            id_barang,
            kode_barang,
            nama_barang,
            harga_jual,
            stok
         FROM barang
         WHERE id_barang = ?
         FOR UPDATE"
    );

    if (!$stmtBarang) {
        throw new Exception(
            'Gagal menyiapkan pemeriksaan barang.'
        );
    }

    // ====================================
    // VALIDASI BARANG DAN STOK
    // ====================================
    foreach ($itemsNormal as $idBarang => $jumlah) {
        mysqli_stmt_bind_param(
            $stmtBarang,
            'i',
            $idBarang
        );

        if (!mysqli_stmt_execute($stmtBarang)) {
            throw new Exception(
                'Gagal memeriksa data barang.'
            );
        }

        $resultBarang = mysqli_stmt_get_result($stmtBarang);

        if (!$resultBarang) {
            throw new Exception(
                'Gagal membaca data barang.'
            );
        }

        $barang = mysqli_fetch_assoc($resultBarang);

        if (!$barang) {
            throw new Exception(
                'Barang dengan ID ' . $idBarang . ' tidak ditemukan.'
            );
        }

        $stokTersedia = (int)$barang['stok'];

        if ($stokTersedia < $jumlah) {
            throw new Exception(
                'Stok ' . $barang['nama_barang'] .
                ' tidak mencukupi. Stok tersedia: ' .
                $stokTersedia .
                ', jumlah yang dijual: ' .
                $jumlah . '.'
            );
        }

        $hargaJual = (float)$barang['harga_jual'];

        if (!is_finite($hargaJual) || $hargaJual < 0) {
            throw new Exception(
                'Harga barang ' . $barang['nama_barang'] .
                ' tidak valid.'
            );
        }

        $subtotal = $hargaJual * $jumlah;

        if (!is_finite($subtotal) || $subtotal < 0) {
            throw new Exception(
                'Subtotal barang tidak valid.'
            );
        }

        $total += $subtotal;

        if (!is_finite($total)) {
            throw new Exception(
                'Total penjualan tidak valid.'
            );
        }

        $barangTransaksi[] = [
            'id_barang' => (int)$barang['id_barang'],
            'jumlah' => $jumlah,
            'harga_jual' => $hargaJual,
            'subtotal' => $subtotal
        ];
    }

    mysqli_stmt_close($stmtBarang);

    // ====================================
    // VALIDASI PEMBAYARAN
    // ====================================
    if ($bayar < $total) {
        throw new Exception(
            'Pembayaran kurang. Total penjualan: Rp ' .
            number_format($total, 0, ',', '.')
        );
    }

    $kembalian = $bayar - $total;

    // ====================================
    // GENERATE KODE PENJUALAN
    // ====================================
    $kodePenjualan = 'PJ-' .
        date('YmdHis') . '-' .
        strtoupper(bin2hex(random_bytes(3)));

    $tanggalPenjualan = date('Y-m-d');
    $idUser = (int)$_SESSION['id_user'];

    // ====================================
    // SIMPAN DATA PENJUALAN
    // ====================================
    $stmtPenjualan = mysqli_prepare(
        $conn,
        "INSERT INTO penjualan (
            kode_penjualan,
            tanggal_penjualan,
            waktu_penjualan,
            id_user,
            total_penjualan,
            bayar,
            kembalian
        ) VALUES (?, ?, NOW(), ?, ?, ?, ?)"
    );

    if (!$stmtPenjualan) {
        throw new Exception(
            'Gagal menyiapkan penyimpanan penjualan.'
        );
    }

    mysqli_stmt_bind_param(
        $stmtPenjualan,
        'ssiddd',
        $kodePenjualan,
        $tanggalPenjualan,
        $idUser,
        $total,
        $bayar,
        $kembalian
    );

    if (!mysqli_stmt_execute($stmtPenjualan)) {
        throw new Exception(
            'Gagal menyimpan data penjualan.'
        );
    }

    $idPenjualan = (int)mysqli_insert_id($conn);

    mysqli_stmt_close($stmtPenjualan);

    if ($idPenjualan <= 0) {
        throw new Exception(
            'ID penjualan tidak berhasil dibuat.'
        );
    }

    // ====================================
    // SIAPKAN DETAIL PENJUALAN
    // ====================================
    $stmtDetail = mysqli_prepare(
        $conn,
        "INSERT INTO detail_penjualan (
            id_penjualan,
            id_barang,
            jumlah,
            harga_jual,
            subtotal
        ) VALUES (?, ?, ?, ?, ?)"
    );

    if (!$stmtDetail) {
        throw new Exception(
            'Gagal menyiapkan detail penjualan.'
        );
    }

    // ====================================
    // SIAPKAN UPDATE STOK
    // ====================================
    $stmtStok = mysqli_prepare(
        $conn,
        "UPDATE barang
         SET stok = stok - ?
         WHERE id_barang = ?
           AND stok >= ?"
    );

    if (!$stmtStok) {
        throw new Exception(
            'Gagal menyiapkan pembaruan stok.'
        );
    }

    // ====================================
    // SIMPAN DETAIL DAN KURANGI STOK
    // ====================================
    foreach ($barangTransaksi as $item) {
        $idBarang = $item['id_barang'];
        $jumlah = $item['jumlah'];
        $hargaJual = $item['harga_jual'];
        $subtotal = $item['subtotal'];

        // Simpan detail penjualan.
        mysqli_stmt_bind_param(
            $stmtDetail,
            'iiidd',
            $idPenjualan,
            $idBarang,
            $jumlah,
            $hargaJual,
            $subtotal
        );

        if (!mysqli_stmt_execute($stmtDetail)) {
            throw new Exception(
                'Gagal menyimpan detail penjualan.'
            );
        }

        // Kurangi stok secara aman.
        mysqli_stmt_bind_param(
            $stmtStok,
            'iii',
            $jumlah,
            $idBarang,
            $jumlah
        );

        if (!mysqli_stmt_execute($stmtStok)) {
            throw new Exception(
                'Gagal memperbarui stok barang.'
            );
        }

        if (mysqli_stmt_affected_rows($stmtStok) !== 1) {
            throw new Exception(
                'Stok barang berubah atau tidak mencukupi.'
            );
        }
    }

    mysqli_stmt_close($stmtDetail);
    mysqli_stmt_close($stmtStok);

    // ====================================
    // COMMIT
    // ====================================
    if (!mysqli_commit($conn)) {
        throw new Exception(
            'Gagal menyelesaikan penyimpanan penjualan.'
        );
    }

    // ====================================
    // RESPONSE BERHASIL
    // ====================================
    responseJson(
        true,
        'Penjualan berhasil disimpan.',
        [
            'kode_penjualan' => $kodePenjualan,
            'id_penjualan' => $idPenjualan,
            'total' => $total,
            'bayar' => $bayar,
            'kembalian' => $kembalian
        ]
    );

} catch (Throwable $e) {
    // ====================================
    // ROLLBACK JIKA GAGAL
    // ====================================
    try {
        mysqli_rollback($conn);
    } catch (Throwable $rollbackError) {
        error_log(
            'Rollback penjualan gagal: ' .
            $rollbackError->getMessage()
        );
    }

    error_log(
        'Kesalahan simpan_penjualan.php: ' .
        $e->getMessage()
    );

    // Pesan validasi ditampilkan ke kasir.
    $message = $e->getMessage();

    responseJson(
        false,
        $message,
        [],
        422
    );
}
