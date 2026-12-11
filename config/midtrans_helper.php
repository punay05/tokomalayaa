
<?php

require_once __DIR__ . '/midtrans.php';

// ========================================
// MIDTRANS REQUEST
// ========================================
function midtransRequest($method, $endpoint, $payload = null)
{
    if (!function_exists('curl_init')) {
        throw new Exception('Layanan pembayaran tidak tersedia.');
    }

    // Validasi Server Key
    if (
        !defined('MIDTRANS_SERVER_KEY') ||
        trim(MIDTRANS_SERVER_KEY) === ''
    ) {
        error_log('Midtrans: Server Key belum dikonfigurasi.');
        throw new Exception('Konfigurasi pembayaran belum tersedia.');
    }

    // Validasi method
    $method = strtoupper(trim((string) $method));

    $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    if (!in_array($method, $allowedMethods, true)) {
        throw new Exception('Metode permintaan pembayaran tidak valid.');
    }

    // Validasi endpoint
    $endpoint = trim((string) $endpoint);

    if (
        $endpoint === '' ||
        $endpoint[0] !== '/' ||
        preg_match('/[\r\n]/', $endpoint) ||
        strpos($endpoint, '://') !== false
    ) {
        throw new Exception('Endpoint pembayaran tidak valid.');
    }

    $url = rtrim(MIDTRANS_API_URL, '/') . $endpoint;

    // Pastikan URL menggunakan HTTPS
    $urlInfo = parse_url($url);

    if (
        !is_array($urlInfo) ||
        ($urlInfo['scheme'] ?? '') !== 'https' ||
        empty($urlInfo['host'])
    ) {
        throw new Exception('Alamat layanan pembayaran tidak valid.');
    }

    $ch = curl_init($url);

    if ($ch === false) {
        throw new Exception('Gagal menginisialisasi layanan pembayaran.');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,

        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json'
        ],

        CURLOPT_USERPWD => MIDTRANS_SERVER_KEY . ':',
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,

        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 30,

        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];

    // Batasi protokol ke HTTPS jika didukung
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
        $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }

    // Encode payload
    if ($payload !== null) {
        if (!is_array($payload)) {
            curl_close($ch);
            throw new Exception('Data pembayaran tidak valid.');
        }

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            curl_close($ch);
            error_log('Midtrans: Gagal melakukan encoding JSON.');
            throw new Exception('Gagal memproses data pembayaran.');
        }

        $options[CURLOPT_POSTFIELDS] = $json;
    }

    curl_setopt_array($ch, $options);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    // ========================================
    // VALIDASI KONEKSI
    // ========================================
    if ($response === false) {
        error_log('Midtrans cURL error: ' . $curlError);

        throw new Exception(
            'Tidak dapat menghubungi layanan pembayaran. Silakan coba kembali.'
        );
    }

    // ========================================
    // DECODE RESPONSE
    // ========================================
    $result = json_decode($response, true);

    if (!is_array($result)) {
        error_log(
            'Midtrans memberikan respons tidak valid. HTTP: ' . $httpCode
        );

        throw new Exception(
            'Respons layanan pembayaran tidak valid.'
        );
    }

    // ========================================
    // VALIDASI HTTP STATUS
    // ========================================
    if ($httpCode < 200 || $httpCode >= 300) {
        $errorMessage = $result['status_message']
            ?? $result['message']
            ?? 'Tidak ada keterangan kesalahan.';

        if (!empty($result['error_messages'])) {
            $errorMessage = implode(
                ', ',
                (array) $result['error_messages']
            );
        }

        error_log(
            'Midtrans API error. HTTP: ' .
            $httpCode .
            ' | Detail: ' .
            $errorMessage
        );

        throw new Exception(
            'Permintaan pembayaran gagal. Silakan coba kembali.'
        );
    }

    return $result;
}


// ========================================
// MEMBUAT QRIS FORMAT ASPI
// ========================================
function midtransCreateQris(
    $orderId,
    $amount,
    $items = [],
    $customer = []
) {
    // ========================================
    // VALIDASI ORDER ID
    // ========================================
    $orderId = trim((string) $orderId);

    if (
        $orderId === '' ||
        strlen($orderId) > 50 ||
        preg_match('/[\x00-\x1F\x7F]/', $orderId)
    ) {
        throw new Exception('Order ID tidak valid.');
    }

    // ========================================
    // VALIDASI NOMINAL
    // ========================================
    if (
        !is_numeric($amount) ||
        !is_finite((float) $amount) ||
        (float) $amount <= 0 ||
        floor((float) $amount) != (float) $amount ||
        (float) $amount > PHP_INT_MAX
    ) {
        throw new Exception('Nominal transaksi tidak valid.');
    }

    $amount = (int) $amount;

    // ========================================
    // VALIDASI DATA TAMBAHAN
    // ========================================
    if (!is_array($items) || !is_array($customer)) {
        throw new Exception('Data transaksi tidak valid.');
    }

    // ========================================
    // PAYLOAD TRANSAKSI
    // ========================================
    $payload = [
        'payment_type' => 'qris',

        'transaction_details' => [
            'order_id' => $orderId,
            'gross_amount' => $amount
        ]
    ];

    if (!empty($items)) {
        $payload['item_details'] = $items;
    }

    if (!empty($customer)) {
        $payload['customer_details'] = $customer;
    }

    // ========================================
    // KIRIM TRANSAKSI KE MIDTRANS
    // ========================================
    $result = midtransRequest(
        'POST',
        '/v2/charge',
        $payload
    );

    // ========================================
    // AMBIL QRIS FORMAT ASPI
    // ========================================
    $qrUrl = null;

    if (
        !empty($result['actions']) &&
        is_array($result['actions'])
    ) {
        foreach ($result['actions'] as $action) {

            if (
                ($action['name'] ?? '') === 'generate-qr-code-v2' &&
                !empty($action['url'])
            ) {
                $candidateUrl = trim((string) $action['url']);
                $urlInfo = parse_url($candidateUrl);

                // Hanya menerima URL HTTPS
                if (
                    is_array($urlInfo) &&
                    ($urlInfo['scheme'] ?? '') === 'https' &&
                    !empty($urlInfo['host'])
                ) {
                    $qrUrl = $candidateUrl;
                }

                break;
            }
        }
    }

    // ========================================
    // VALIDASI TRANSACTION ID
    // ========================================
    if (empty($result['transaction_id'])) {
        error_log(
            'Midtrans QRIS: Transaction ID tidak ditemukan untuk order ' .
            $orderId
        );

        throw new Exception(
            'ID pembayaran tidak ditemukan pada respons layanan.'
        );
    }

    // ========================================
    // VALIDASI QR URL
    // ========================================
    if (empty($qrUrl)) {
        error_log(
            'Midtrans QRIS: URL generate-qr-code-v2 tidak tersedia untuk order ' .
            $orderId
        );

        throw new Exception(
            'QRIS belum tersedia. Silakan coba kembali.'
        );
    }

    // ========================================
    // HASIL TRANSAKSI
    // Struktur dipertahankan agar kompatibel
    // dengan pemanggil sebelumnya.
    // ========================================
    return [
        'order_id' => $result['order_id'] ?? $orderId,

        'transaction_id' => $result['transaction_id'],

        'transaction_status' =>
            $result['transaction_status'] ?? null,

        'qr_url' => $qrUrl,

        'qr_string' =>
            $result['qr_string'] ?? null,

        'response' => $result
    ];
}
