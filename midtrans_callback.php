
<?php
/**
 * MIDTRANS CALLBACK / WEBHOOK
 * Lokasi: /midtrans_callback.php
 *
 * Tugas:
 * - Memverifikasi signature notifikasi Midtrans.
 * - Memvalidasi order ID dan nominal pembayaran.
 * - Memperbarui midtrans_payment_drafts.
 * - Menyinkronkan status gateway ke pesanan jika sudah tersedia.
 *
 * Catatan:
 * - Tidak membuat pesanan.
 * - Tidak mengurangi stok.
 * - Tidak mengubah status_pembayaran internal.
 * - Tidak menghapus atau mengganti bukti pembayaran manual.
 */

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/midtrans.php';

// ========================================
// RESPONSE JSON
// ========================================
function callbackResponse($httpCode, $success, $message)
{
    http_response_code($httpCode);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode([
        'success' => (bool)$success,
        'message' => (string)$message
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ========================================
// KONVERSI NOMINAL KE SATUAN SEN
// Tanpa operasi floating point.
// ========================================
function callbackAmountToCents($amount)
{
    $amount = trim((string)$amount);

    if (!preg_match('/^([0-9]+)(?:\.([0-9]{1,2}))?$/', $amount, $match)) {
        return false;
    }

    $whole = $match[1];
    $fraction = isset($match[2])
        ? str_pad($match[2], 2, '0')
        : '00';

    // Cegah angka terlalu besar.
    if (strlen($whole) > 13) {
        return false;
    }

    return ((int)$whole * 100) + (int)$fraction;
}

// ========================================
// PRIORITAS STATUS
// Mencegah notifikasi lama menurunkan status.
// ========================================
function callbackStatusRank($status, $fraudStatus = '')
{
    $status = strtolower(trim((string)$status));
    $fraudStatus = strtolower(trim((string)$fraudStatus));

    if ($status === 'settlement') {
        return 3;
    }

    if ($status === 'capture') {
        return $fraudStatus === 'accept' ? 3 : 1;
    }

    if (in_array($status, ['refund', 'partial_refund'], true)) {
        return 4;
    }

    if (in_array(
        $status,
        ['expire', 'cancel', 'cancelled', 'deny', 'failure'],
        true
    )) {
        return 2;
    }

    if ($status === 'pending') {
        return 1;
    }

    return 0;
}

// ========================================
// VALIDASI REQUEST
// ========================================
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    callbackResponse(405, false, 'Metode request tidak diizinkan.');
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('Midtrans callback: koneksi database tidak tersedia.');
    callbackResponse(500, false, 'Layanan sementara tidak tersedia.');
}

if (
    !defined('MIDTRANS_SERVER_KEY') ||
    trim((string)MIDTRANS_SERVER_KEY) === ''
) {
    error_log('Midtrans callback: Server Key belum dikonfigurasi.');
    callbackResponse(500, false, 'Konfigurasi pembayaran belum tersedia.');
}

// Batasi ukuran notifikasi.
$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($contentLength > 65536) {
    callbackResponse(413, false, 'Ukuran notifikasi terlalu besar.');
}

// ========================================
// BACA JSON MIDTRANS
// ========================================
$rawBody = file_get_contents('php://input');

if ($rawBody === false || trim($rawBody) === '') {
    callbackResponse(400, false, 'Data notifikasi kosong.');
}

$data = json_decode($rawBody, true);

if (!is_array($data)) {
    callbackResponse(400, false, 'Format notifikasi tidak valid.');
}

// ========================================
// AMBIL DATA NOTIFIKASI
// ========================================
$orderId = trim((string)($data['order_id'] ?? ''));
$statusCode = trim((string)($data['status_code'] ?? ''));
$grossAmount = trim((string)($data['gross_amount'] ?? ''));
$signatureKey = trim((string)($data['signature_key'] ?? ''));

$transactionId = trim((string)($data['transaction_id'] ?? ''));
$transactionStatus = strtolower(
    trim((string)($data['transaction_status'] ?? ''))
);

$paymentType = strtolower(
    trim((string)($data['payment_type'] ?? ''))
);

$fraudStatus = strtolower(
    trim((string)($data['fraud_status'] ?? ''))
);

// ========================================
// VALIDASI DATA WAJIB
// ========================================
if (
    $orderId === '' ||
    strlen($orderId) > 100 ||
    $statusCode === '' ||
    !preg_match('/^[0-9]{3}$/', $statusCode) ||
    $grossAmount === '' ||
    $signatureKey === '' ||
    $transactionStatus === '' ||
    $paymentType === ''
) {
    callbackResponse(400, false, 'Data notifikasi tidak lengkap.');
}

if (
    preg_match('/[\x00-\x1F\x7F]/', $orderId) ||
    preg_match('/[\r\n]/', $grossAmount)
) {
    callbackResponse(400, false, 'Data notifikasi tidak valid.');
}

// ========================================
// VALIDASI SIGNATURE SHA512
// Rumus resmi Midtrans:
// order_id + status_code + gross_amount + ServerKey
// ========================================
$expectedSignature = hash(
    'sha512',
    $orderId .
    $statusCode .
    $grossAmount .
    MIDTRANS_SERVER_KEY
);

if (!hash_equals($expectedSignature, $signatureKey)) {
    error_log(
        'Midtrans callback: signature tidak valid untuk order ' .
        $orderId
    );

    callbackResponse(403, false, 'Signature notifikasi tidak valid.');
}

// ========================================
// VALIDASI NOMINAL
// ========================================
$incomingAmountCents = callbackAmountToCents($grossAmount);

if ($incomingAmountCents === false || $incomingAmountCents <= 0) {
    callbackResponse(400, false, 'Nominal pembayaran tidak valid.');
}

// ========================================
// VALIDASI TIPE PEMBAYARAN
// Proyek ini menggunakan QRIS.
// ========================================
if ($paymentType !== 'qris') {
    error_log(
        'Midtrans callback: payment type tidak sesuai untuk order ' .
        $orderId
    );

    callbackResponse(422, false, 'Tipe pembayaran tidak sesuai.');
}

// ========================================
// VALIDASI STATUS TRANSAKSI
// ========================================
$allowedStatuses = [
    'pending',
    'settlement',
    'capture',
    'expire',
    'cancel',
    'cancelled',
    'deny',
    'failure',
    'refund',
    'partial_refund'
];

if (!in_array($transactionStatus, $allowedStatuses, true)) {
    error_log(
        'Midtrans callback: status tidak dikenali untuk order ' .
        $orderId
    );

    callbackResponse(422, false, 'Status transaksi tidak dikenali.');
}

// ========================================
// VALIDASI EXPIRY TIME
// ========================================
$expiryTime = null;

if (!empty($data['expiry_time'])) {
    $expiryTimestamp = strtotime((string)$data['expiry_time']);

    if ($expiryTimestamp !== false) {
        $expiryTime = date('Y-m-d H:i:s', $expiryTimestamp);
    }
}

// ========================================
// PROSES DATABASE
// ========================================
$transactionStarted = false;

try {
    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    // ------------------------------------
    // Cari draft dan kunci baris.
    // ------------------------------------
    $sqlDraft = "
        SELECT
            id,
            id_user,
            midtrans_order_id,
            gross_amount,
            midtrans_transaction_id,
            transaction_status,
            status_code,
            payment_type,
            fraud_status
        FROM midtrans_payment_drafts
        WHERE midtrans_order_id = ?
        LIMIT 1
        FOR UPDATE
    ";

    $stmtDraft = mysqli_prepare($conn, $sqlDraft);

    if (!$stmtDraft) {
        throw new Exception('Gagal menyiapkan pemeriksaan draft.');
    }

    mysqli_stmt_bind_param($stmtDraft, 's', $orderId);
    mysqli_stmt_execute($stmtDraft);

    $resultDraft = mysqli_stmt_get_result($stmtDraft);
    $draft = mysqli_fetch_assoc($resultDraft);

    mysqli_stmt_close($stmtDraft);

    if (!$draft) {
        throw new RuntimeException('DRAFT_NOT_FOUND');
    }

    // ------------------------------------
    // Cocokkan nominal dengan draft.
    // ------------------------------------
    $draftAmountCents = callbackAmountToCents(
        $draft['gross_amount']
    );

    if (
        $draftAmountCents === false ||
        $draftAmountCents !== $incomingAmountCents
    ) {
        throw new RuntimeException('AMOUNT_MISMATCH');
    }

    // ------------------------------------
    // Tentukan apakah status baru boleh
    // menggantikan status yang tersimpan.
    // ------------------------------------
    $oldStatus = strtolower(
        (string)($draft['transaction_status'] ?? '')
    );

    $oldFraudStatus = strtolower(
        (string)($draft['fraud_status'] ?? '')
    );

    $oldRank = callbackStatusRank(
        $oldStatus,
        $oldFraudStatus
    );

    $newRank = callbackStatusRank(
        $transactionStatus,
        $fraudStatus
    );

    // Status yang lebih rendah tidak boleh
    // menimpa status yang lebih tinggi.
    $shouldUpdate = ($newRank >= $oldRank);

    if ($shouldUpdate) {
        $sqlUpdateDraft = "
            UPDATE midtrans_payment_drafts
            SET
                midtrans_transaction_id = ?,
                transaction_status = ?,
                status_code = ?,
                payment_type = ?,
                fraud_status = ?,
                midtrans_expiry_time =
                    COALESCE(?, midtrans_expiry_time)
            WHERE id = ?
              AND midtrans_order_id = ?
        ";

        $stmtUpdate = mysqli_prepare($conn, $sqlUpdateDraft);

        if (!$stmtUpdate) {
            throw new Exception('Gagal menyiapkan pembaruan draft.');
        }

        $stmtUpdate->bind_param(
            'ssssssis',
            $transactionId,
            $transactionStatus,
            $statusCode,
            $paymentType,
            $fraudStatus,
            $expiryTime,
            $draft['id'],
            $orderId
        );

        if (!$stmtUpdate->execute()) {
            mysqli_stmt_close($stmtUpdate);
            throw new Exception('Gagal memperbarui draft pembayaran.');
        }

        mysqli_stmt_close($stmtUpdate);

        $effectiveTransactionId = $transactionId;
        $effectiveTransactionStatus = $transactionStatus;
        $effectiveExpiryTime = $expiryTime;
    } else {
        // Pertahankan status yang lebih tinggi.
        $effectiveTransactionId =
            $draft['midtrans_transaction_id'] ?: $transactionId;

        $effectiveTransactionStatus = $oldStatus;
        $effectiveExpiryTime = null;
    }

    // ------------------------------------
    // Sinkronkan ke pesanan jika sudah ada.
    //
    // Tidak mengubah:
    // - status pesanan
    // - status_pembayaran
    // - bukti pembayaran
    // - stok barang
    // ------------------------------------
    $sqlPesanan = "
        UPDATE pesanan
        SET
            midtrans_transaction_id = ?,
            midtrans_transaction_status = ?,
            midtrans_expiry_time =
                COALESCE(?, midtrans_expiry_time)
        WHERE midtrans_order_id = ?
          AND id_user = ?
    ";

    $stmtPesanan = mysqli_prepare($conn, $sqlPesanan);

    if (!$stmtPesanan) {
        throw new Exception('Gagal menyiapkan sinkronisasi pesanan.');
    }

    $idUser = (int)$draft['id_user'];

    $stmtPesanan->bind_param(
        'ssssi',
        $effectiveTransactionId,
        $effectiveTransactionStatus,
        $effectiveExpiryTime,
        $orderId,
        $idUser
    );

    if (!$stmtPesanan->execute()) {
        mysqli_stmt_close($stmtPesanan);
        throw new Exception('Gagal menyinkronkan status pesanan.');
    }

    mysqli_stmt_close($stmtPesanan);

    // ------------------------------------
    // Commit
    // ------------------------------------
    mysqli_commit($conn);
    $transactionStarted = false;

    callbackResponse(
        200,
        true,
        'Notifikasi pembayaran berhasil diproses.'
    );

} catch (RuntimeException $ex) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }

    if ($ex->getMessage() === 'DRAFT_NOT_FOUND') {
        error_log(
            'Midtrans callback: draft tidak ditemukan untuk order ' .
            $orderId
        );

        callbackResponse(404, false, 'Draft pembayaran tidak ditemukan.');
    }

    if ($ex->getMessage() === 'AMOUNT_MISMATCH') {
        error_log(
            'Midtrans callback: nominal tidak cocok untuk order ' .
            $orderId
        );

        callbackResponse(422, false, 'Nominal pembayaran tidak cocok.');
    }

    error_log(
        'Midtrans callback runtime error: ' . $ex->getMessage()
    );

    callbackResponse(500, false, 'Gagal memproses notifikasi pembayaran.');

} catch (Throwable $ex) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }

    error_log(
        'Midtrans callback error: ' . $ex->getMessage()
    );

    callbackResponse(
        500,
        false,
        'Terjadi kesalahan saat memproses pembayaran.'
    );
}
