
<?php
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . "/../config/security.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/pengaturan_toko.php";
require_once __DIR__ . "/../config/midtrans_helper.php";

$pengaturanToko = ambilPengaturanToko($conn);

// ========================================
// AUTH
// ========================================
if (!isset($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header("Location: ../index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';

const BIAYA_PENGIRIMAN = 7500;

// ========================================
// HELPER
// ========================================
function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Membentuk URL aset logo/favicon sesuai format path Pengaturan Toko. */
function checkoutAssetUrl(?string $path, string $fallback): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return $fallback;
    }

    if ($path !== strip_tags($path) || str_contains($path, '..') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return $fallback;
    }

    if (filter_var($path, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string) parse_url($path, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $path : $fallback;
    }

    $path = ltrim(str_replace('\\', '/', $path), '/');

    if (str_starts_with($path, 'uploads/') || str_starts_with($path, 'assets/')) {
        return '../' . $path;
    }

    return '../uploads/' . rawurlencode(basename($path));
}

$namaTokoCheckout = trim((string) ($pengaturanToko['nama_toko'] ?? 'Toko Malaya'));
if ($namaTokoCheckout === '') {
    $namaTokoCheckout = 'Toko Malaya';
}

$logoTokoCheckout = checkoutAssetUrl(
    $pengaturanToko['logo'] ?? '',
    '../assets/SembakoKu (3).png'
);

$faviconTokoCheckout = checkoutAssetUrl(
    $pengaturanToko['favicon'] ?? '',
    $logoTokoCheckout
);

function hitungDiskonVoucher($voucher, $subtotal)
{
    if (!$voucher || $subtotal < (float)$voucher['minimal_belanja']) {
        return 0;
    }

    $diskon = 0;

    if ($voucher['jenis_voucher'] === 'gratis_ongkir') {
        $diskon = BIAYA_PENGIRIMAN;
    } elseif ($voucher['jenis_voucher'] === 'diskon_persen') {
        $diskon = $subtotal * ((float)$voucher['nilai_diskon'] / 100);

        $diskon = min(
            $diskon,
            (float)$voucher['maksimal_potongan'] > 0
                ? (float)$voucher['maksimal_potongan']
                : $diskon
        );

        $diskon = min($diskon, $subtotal);
    } elseif ($voucher['jenis_voucher'] === 'diskon_nominal') {
        $diskon = (float)$voucher['nilai_diskon'];

        if ((float)$voucher['maksimal_potongan'] > 0) {
            $diskon = min($diskon, (float)$voucher['maksimal_potongan']);
        }

        $diskon = min($diskon, $subtotal);
    }

    if (
        $voucher['jenis_voucher'] === 'gratis_ongkir' &&
        (float)$voucher['maksimal_potongan'] > 0
    ) {
        $diskon = min($diskon, (float)$voucher['maksimal_potongan']);
    }

    return round(max(0, $diskon), 2);
}

function hitungTotalCheckout($subtotal, $voucherOngkir, $voucherDiskon)
{
    $diskonOngkir = hitungDiskonVoucher($voucherOngkir, $subtotal);
    $diskonProduk = hitungDiskonVoucher($voucherDiskon, $subtotal);

    return [
        'diskon_ongkir' => $diskonOngkir,
        'diskon_produk' => $diskonProduk,
        'total' => round(
            max(
                0,
                $subtotal + BIAYA_PENGIRIMAN
                - $diskonOngkir
                - $diskonProduk
            ),
            2
        )
    ];
}

function ambilKeranjang($conn, $id_user)
{
    $sql = "
        SELECT
            k.id_keranjang,
            k.id_barang,
            k.jumlah,
            k.catatan,
            b.nama_barang,
            b.harga_jual,
            b.stok,
            b.satuan,
            b.gambar
        FROM keranjang k
        INNER JOIN barang b ON k.id_barang = b.id_barang
        WHERE k.id_user = ?
        ORDER BY k.id_keranjang DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $items = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $items;
}

function ambilVoucherTersedia($conn, $id_user)
{
    $sql = "
        SELECT
            uv.id_user_voucher,
            uv.id_voucher,
            uv.status AS status_klaim,
            v.nama_voucher,
            v.deskripsi,
            v.jenis_voucher,
            v.nilai_diskon,
            v.minimal_belanja,
            v.maksimal_potongan,
            v.tanggal_mulai,
            v.tanggal_berakhir
        FROM users_voucher uv
        INNER JOIN voucher v ON uv.id_voucher = v.id_voucher
        WHERE uv.id_user = ?
          AND uv.status = 'tersedia'
          AND v.status = 'aktif'
          AND v.tanggal_mulai <= NOW()
          AND v.tanggal_berakhir >= NOW()
        ORDER BY uv.tanggal_klaim DESC
    ";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id_user);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $vouchers = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $vouchers[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $vouchers;
}

// ========================================
// FILE BUKTI PEMBAYARAN
// ========================================
function hapusBuktiSementara($path)
{
    if (!is_string($path) || $path === '') {
        return;
    }

    $prefix = 'uploads/bukti_pembayaran/';

    if (strpos($path, $prefix) !== 0) {
        return;
    }

    $filename = substr($path, strlen($prefix));

    if (!preg_match('/^checkout_[0-9]+_[a-f0-9]{24}\.(jpg|png|webp)$/i', $filename)) {
        return;
    }

    $folder = realpath(__DIR__ . '/../uploads/bukti_pembayaran');

    if ($folder === false) {
        return;
    }

    $file = $folder . DIRECTORY_SEPARATOR . $filename;

    if (is_file($file)) {
        @unlink($file);
    }
}

function hapusDraftCheckout()
{
    if (!empty($_SESSION['checkout_draft']['proof_temp'])) {
        hapusBuktiSementara($_SESSION['checkout_draft']['proof_temp']);
    }

    unset($_SESSION['checkout_draft']);
}

function validasiDraftPemilik($draft, $id_user)
{
    return (
        is_array($draft) &&
        (int)($draft['id_user'] ?? 0) === (int)$id_user
    );
}

function validasiMasaBerlakuQRIS($draft)
{
    if (empty($draft['midtrans_expiry_time'])) {
        return;
    }

    $expiry = strtotime($draft['midtrans_expiry_time']);

    if ($expiry === false) {
        throw new Exception("Informasi masa berlaku QRIS tidak valid.");
    }

    if (time() >= $expiry) {
        throw new Exception(
            "QRIS sudah kedaluwarsa. Silakan batalkan checkout dan buat pembayaran baru."
        );
    }
}

// ========================================
// SIMPAN DRAFT MIDTRANS KE DATABASE
// ========================================
function simpanDraftMidtrans($conn, $draft)
{
    $sql = "
        INSERT INTO midtrans_payment_drafts (
            id_user,
            midtrans_order_id,
            gross_amount,
            midtrans_transaction_id,
            transaction_status,
            payment_type,
            midtrans_qr_url,
            midtrans_qr_string,
            midtrans_expiry_time
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new Exception("Gagal menyiapkan penyimpanan draft pembayaran.");
    }

    $idUser = (int)$draft['id_user'];
    $orderId = (string)$draft['midtrans_order_id'];

    // Nominal yang dikirim ke Midtrans berupa integer.
    $grossAmount = (int)round((float)$draft['total']);

    $transactionId = $draft['midtrans_transaction_id'] ?? null;
    $transactionStatus = $draft['midtrans_transaction_status'] ?? 'pending';
    $paymentType = 'qris';
    $qrUrl = $draft['midtrans_qr_url'] ?? null;
    $qrString = $draft['midtrans_qr_string'] ?? null;
    $expiry = $draft['midtrans_expiry_time'] ?? null;

    mysqli_stmt_bind_param(
        $stmt,
        "isissssss",
        $idUser,
        $orderId,
        $grossAmount,
        $transactionId,
        $transactionStatus,
        $paymentType,
        $qrUrl,
        $qrString,
        $expiry
    );

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new Exception("Gagal menyimpan draft pembayaran QRIS.");
    }

    mysqli_stmt_close($stmt);
}

// ========================================
// SINKRONISASI STATUS MIDTRANS
// ========================================
function sinkronisasiDraftMidtrans($conn, $draft, $status)
{
    $orderId = (string)$draft['midtrans_order_id'];
    $idUser = (int)$draft['id_user'];
    $grossAmount = (int)round((float)$draft['total']);

    // Pastikan draft memang milik pelanggan ini.
    $stmtCheck = mysqli_prepare(
        $conn,
        "SELECT id
         FROM midtrans_payment_drafts
         WHERE midtrans_order_id = ?
           AND id_user = ?
           AND gross_amount = ?
         LIMIT 1"
    );

    if (!$stmtCheck) {
        throw new Exception("Gagal memeriksa draft pembayaran.");
    }

    mysqli_stmt_bind_param(
        $stmtCheck,
        "sii",
        $orderId,
        $idUser,
        $grossAmount
    );

    mysqli_stmt_execute($stmtCheck);
    $resultCheck = mysqli_stmt_get_result($stmtCheck);
    $draftDb = mysqli_fetch_assoc($resultCheck);
    mysqli_stmt_close($stmtCheck);

    if (!$draftDb) {
        throw new Exception("Draft pembayaran tidak ditemukan di database.");
    }

    $transactionId = $status['transaction_id'] ?? null;
    $transactionStatus = strtolower(
        (string)($status['transaction_status'] ?? 'pending')
    );

    $statusCode = $status['status_code'] ?? null;
    $paymentType = $status['payment_type'] ?? 'qris';
    $fraudStatus = $status['fraud_status'] ?? null;

    $sql = "
        UPDATE midtrans_payment_drafts
        SET
            midtrans_transaction_id = ?,
            transaction_status = ?,
            status_code = ?,
            payment_type = ?,
            fraud_status = ?
        WHERE midtrans_order_id = ?
          AND id_user = ?
          AND gross_amount = ?
    ";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        throw new Exception("Gagal menyiapkan sinkronisasi pembayaran.");
    }

    mysqli_stmt_bind_param(
        $stmt,
        "ssssssii",
        $transactionId,
        $transactionStatus,
        $statusCode,
        $paymentType,
        $fraudStatus,
        $orderId,
        $idUser,
        $grossAmount
    );

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        throw new Exception("Gagal memperbarui status draft pembayaran.");
    }

    mysqli_stmt_close($stmt);
}

// ========================================
// VALIDASI STATUS MIDTRANS
// ========================================
function cekStatusMidtrans($draft)
{
    $orderId = trim((string)($draft['midtrans_order_id'] ?? ''));

    if ($orderId === '') {
        throw new Exception("Order ID Midtrans tidak ditemukan.");
    }

    $status = midtransRequest(
        "GET",
        "/v2/" . rawurlencode($orderId) . "/status"
    );

    if (
        empty($status['order_id']) ||
        (string)$status['order_id'] !== $orderId
    ) {
        throw new Exception("Order ID transaksi Midtrans tidak sesuai.");
    }

    if (
        !empty($draft['midtrans_transaction_id']) &&
        !empty($status['transaction_id']) &&
        (string)$status['transaction_id'] !==
        (string)$draft['midtrans_transaction_id']
    ) {
        throw new Exception("Transaction ID Midtrans tidak sesuai.");
    }

    $transactionStatus = strtolower(
        (string)($status['transaction_status'] ?? '')
    );

    if ($transactionStatus === '') {
        throw new Exception("Status transaksi Midtrans tidak tersedia.");
    }

    $statusTerlarang = [
        'expire',
        'expired',
        'cancel',
        'cancelled',
        'deny',
        'failure',
        'refund',
        'partial_refund'
    ];

    if (in_array($transactionStatus, $statusTerlarang, true)) {
        throw new Exception(
            "Transaksi QRIS berstatus " .
            $transactionStatus .
            ". Pembayaran tidak dapat difinalisasi."
        );
    }

    if (
        isset($status['gross_amount']) &&
        (int)round((float)$status['gross_amount']) !==
        (int)round((float)$draft['total'])
    ) {
        throw new Exception("Nominal transaksi Midtrans tidak sesuai.");
    }

    return $status;
}

// ========================================
// CSRF
// ========================================
$csrfToken = csrf_token();

// ========================================
// DATA DRAFT
// ========================================
$draftSession = $_SESSION['checkout_draft'] ?? null;

if (
    $draftSession &&
    !validasiDraftPemilik($draftSession, $id_user)
) {
    hapusDraftCheckout();
}

// ========================================
// DATA KERANJANG
// ========================================
$cart_items = ambilKeranjang($conn, $id_user);

if (empty($cart_items)) {
    hapusDraftCheckout();
    header("Location: keranjang.php");
    exit;
}

$subtotal = 0;
$total_keranjang = 0;

foreach ($cart_items as $item) {
    $subtotal += (float)$item['harga_jual'] * (int)$item['jumlah'];
    $total_keranjang += (int)$item['jumlah'];
}

$subtotal = round($subtotal, 2);

// ========================================
// PERBARUI VOUCHER KEDALUWARSA
// ========================================
$stmt_expired = mysqli_prepare(
    $conn,
    "UPDATE users_voucher uv
     INNER JOIN voucher v ON uv.id_voucher = v.id_voucher
     SET uv.status = 'kedaluwarsa'
     WHERE uv.id_user = ?
       AND uv.status = 'tersedia'
       AND (
            v.status = 'nonaktif'
            OR v.tanggal_berakhir < NOW()
       )"
);

mysqli_stmt_bind_param($stmt_expired, "i", $id_user);
mysqli_stmt_execute($stmt_expired);
mysqli_stmt_close($stmt_expired);

// ========================================
// DATA VOUCHER
// ========================================
$voucher_tersedia = ambilVoucherTersedia($conn, $id_user);

$map_voucher = [];

foreach ($voucher_tersedia as $v) {
    $map_voucher[(int)$v['id_user_voucher']] = $v;
}

$error = '';

$alamat_input = trim($_POST['alamat_pengiriman'] ?? '');
$metode_input = strtoupper(trim($_POST['metode_pembayaran'] ?? ''));

$pilihan_ongkir = (int)($_POST['voucher_ongkir'] ?? 0);
$pilihan_diskon = (int)($_POST['voucher_diskon'] ?? 0);

$voucher_ongkir = $map_voucher[$pilihan_ongkir] ?? null;
$voucher_diskon = $map_voucher[$pilihan_diskon] ?? null;

if (
    $voucher_ongkir &&
    $voucher_ongkir['jenis_voucher'] !== 'gratis_ongkir'
) {
    $voucher_ongkir = null;
    $pilihan_ongkir = 0;
}

if (
    $voucher_diskon &&
    !in_array(
        $voucher_diskon['jenis_voucher'],
        ['diskon_persen', 'diskon_nominal'],
        true
    )
) {
    $voucher_diskon = null;
    $pilihan_diskon = 0;
}

$preview = hitungTotalCheckout(
    $subtotal,
    $voucher_ongkir,
    $voucher_diskon
);

// ========================================
// FUNGSI SIMPAN PESANAN
// ========================================
function simpanPesanan(
    $conn,
    $id_user,
    $draft,
    $bukti_pembayaran = null
) {
    mysqli_begin_transaction($conn);

    try {
        $sql = "
            SELECT
                k.id_barang,
                k.jumlah,
                k.catatan,
                b.nama_barang,
                b.harga_jual,
                b.stok
            FROM keranjang k
            INNER JOIN barang b ON k.id_barang = b.id_barang
            WHERE k.id_user = ?
            FOR UPDATE
        ";

        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $id_user);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);

        $items = [];
        $subtotalSekarang = 0;

        while ($row = mysqli_fetch_assoc($result)) {
            $items[] = $row;
            $subtotalSekarang +=
                (float)$row['harga_jual'] * (int)$row['jumlah'];
        }

        mysqli_stmt_close($stmt);

        if (empty($items)) {
            throw new Exception("Keranjang sudah kosong.");
        }

        if (
            round($subtotalSekarang, 2) !==
            round((float)$draft['subtotal'], 2)
        ) {
            throw new Exception(
                "Isi atau harga keranjang berubah. Silakan ulangi checkout."
            );
        }

        foreach ($items as $item) {
            if (
                (int)$item['jumlah'] <= 0 ||
                (int)$item['jumlah'] > (int)$item['stok']
            ) {
                throw new Exception(
                    "Stok produk " . $item['nama_barang'] .
                    " tidak mencukupi."
                );
            }
        }

        // Validasi voucher
        $voucherOngkir = null;
        $voucherDiskon = null;

        $voucherIds = [
            (int)$draft['voucher_ongkir'],
            (int)$draft['voucher_diskon']
        ];

        if (
            $voucherIds[0] > 0 &&
            $voucherIds[0] === $voucherIds[1]
        ) {
            throw new Exception(
                "Voucher yang sama tidak dapat digunakan dua kali."
            );
        }

        foreach ($voucherIds as $index => $voucherId) {
            if ($voucherId <= 0) {
                continue;
            }

            $sqlVoucher = "
                SELECT
                    uv.id_user_voucher,
                    uv.status AS status_klaim,
                    v.jenis_voucher,
                    v.nilai_diskon,
                    v.minimal_belanja,
                    v.maksimal_potongan,
                    v.status AS status_voucher,
                    v.tanggal_mulai,
                    v.tanggal_berakhir
                FROM users_voucher uv
                INNER JOIN voucher v ON uv.id_voucher = v.id_voucher
                WHERE uv.id_user_voucher = ?
                  AND uv.id_user = ?
                FOR UPDATE
            ";

            $stmtV = mysqli_prepare($conn, $sqlVoucher);

            mysqli_stmt_bind_param(
                $stmtV,
                "ii",
                $voucherId,
                $id_user
            );

            mysqli_stmt_execute($stmtV);
            $resV = mysqli_stmt_get_result($stmtV);
            $v = mysqli_fetch_assoc($resV);

            mysqli_stmt_close($stmtV);

            if (
                !$v ||
                $v['status_klaim'] !== 'tersedia' ||
                $v['status_voucher'] !== 'aktif' ||
                strtotime($v['tanggal_mulai']) > time() ||
                strtotime($v['tanggal_berakhir']) < time()
            ) {
                throw new Exception(
                    "Voucher sudah tidak tersedia. Silakan ulangi checkout."
                );
            }

            if ($subtotalSekarang < (float)$v['minimal_belanja']) {
                throw new Exception(
                    "Minimal belanja voucher tidak terpenuhi."
                );
            }

            if ($index === 0) {
                if ($v['jenis_voucher'] !== 'gratis_ongkir') {
                    throw new Exception("Voucher gratis ongkir tidak valid.");
                }

                $voucherOngkir = $v;
            } else {
                if (
                    !in_array(
                        $v['jenis_voucher'],
                        ['diskon_persen', 'diskon_nominal'],
                        true
                    )
                ) {
                    throw new Exception("Voucher diskon tidak valid.");
                }

                $voucherDiskon = $v;
            }
        }

        // Hitung ulang total
        $hasilHitung = hitungTotalCheckout(
            $subtotalSekarang,
            $voucherOngkir,
            $voucherDiskon
        );

        $total = $hasilHitung['total'];

        if (
            $total <= 0 ||
            round($total, 2) !== round((float)$draft['total'], 2)
        ) {
            throw new Exception(
                "Total pembayaran berubah. Silakan ulangi checkout."
            );
        }

        $idVoucherOngkir = $voucherIds[0] > 0 ? $voucherIds[0] : null;
        $idVoucherDiskon = $voucherIds[1] > 0 ? $voucherIds[1] : null;
        $idVoucherUtama = $idVoucherOngkir ?? $idVoucherDiskon;

        $metode = $draft['metode'];

        $statusPembayaran = $metode === 'QRIS'
            ? 'menunggu_verifikasi'
            : 'belum_bayar';

        $statusPesanan = 'menunggu';

        $midOrder = $metode === 'QRIS'
            ? $draft['midtrans_order_id']
            : null;

        $midTransaction = $metode === 'QRIS'
            ? $draft['midtrans_transaction_id']
            : null;

        $midQr = $metode === 'QRIS'
            ? $draft['midtrans_qr_url']
            : null;

        $midStatus = $metode === 'QRIS'
            ? $draft['midtrans_transaction_status']
            : null;

        $midExpiry = $metode === 'QRIS'
            ? $draft['midtrans_expiry_time']
            : null;

        $sqlPesanan = "
            INSERT INTO pesanan
            (
                id_user,
                total_harga,
                subtotal_belanja,
                biaya_pengiriman,
                diskon_pengiriman,
                id_user_voucher,
                id_user_voucher_ongkir,
                id_user_voucher_diskon,
                alamat_pengiriman,
                metode_pembayaran,
                status,
                status_pembayaran,
                bukti_pembayaran,
                midtrans_order_id,
                midtrans_transaction_id,
                midtrans_qr_url,
                midtrans_transaction_status,
                midtrans_expiry_time
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $biaya = BIAYA_PENGIRIMAN;
        $diskonOngkir = $hasilHitung['diskon_ongkir'];

        $stmtP = mysqli_prepare($conn, $sqlPesanan);

        if (!$stmtP) {
            throw new Exception(
                "Gagal menyiapkan data pesanan."
            );
        }

        mysqli_stmt_bind_param(
            $stmtP,
            "iddddiiissssssssss",
            $id_user,
            $total,
            $subtotalSekarang,
            $biaya,
            $diskonOngkir,
            $idVoucherUtama,
            $idVoucherOngkir,
            $idVoucherDiskon,
            $draft['alamat'],
            $metode,
            $statusPesanan,
            $statusPembayaran,
            $bukti_pembayaran,
            $midOrder,
            $midTransaction,
            $midQr,
            $midStatus,
            $midExpiry
        );

        if (!mysqli_stmt_execute($stmtP)) {
            throw new Exception("Gagal menyimpan pesanan.");
        }

        $idPesanan = mysqli_insert_id($conn);
        mysqli_stmt_close($stmtP);

        // Detail pesanan
        $stmtD = mysqli_prepare(
            $conn,
            "INSERT INTO detail_pesanan
             (
                id_pesanan,
                id_barang,
                jumlah,
                catatan,
                harga,
                subtotal
             )
             VALUES (?, ?, ?, ?, ?, ?)"
        );

        if (!$stmtD) {
            throw new Exception("Gagal menyiapkan detail pesanan.");
        }

        // Kurangi stok
        $stmtS = mysqli_prepare(
            $conn,
            "UPDATE barang
             SET stok = stok - ?
             WHERE id_barang = ?
               AND stok >= ?"
        );

        if (!$stmtS) {
            throw new Exception("Gagal menyiapkan pengurangan stok.");
        }

        foreach ($items as $item) {
            $idBarang = (int)$item['id_barang'];
            $jumlah = (int)$item['jumlah'];
            $harga = (float)$item['harga_jual'];
            $catatan = trim($item['catatan'] ?? '');
            $subtotalItem = $harga * $jumlah;

            mysqli_stmt_bind_param(
                $stmtD,
                "iiisdd",
                $idPesanan,
                $idBarang,
                $jumlah,
                $catatan,
                $harga,
                $subtotalItem
            );

            if (!mysqli_stmt_execute($stmtD)) {
                throw new Exception("Gagal menyimpan detail produk.");
            }

            mysqli_stmt_bind_param(
                $stmtS,
                "iii",
                $jumlah,
                $idBarang,
                $jumlah
            );

            if (
                !mysqli_stmt_execute($stmtS) ||
                mysqli_stmt_affected_rows($stmtS) !== 1
            ) {
                throw new Exception("Stok produk tidak mencukupi.");
            }
        }

        mysqli_stmt_close($stmtD);
        mysqli_stmt_close($stmtS);

        // Tandai voucher digunakan
        foreach ($voucherIds as $voucherId) {
            if ($voucherId <= 0) {
                continue;
            }

            $stmtU = mysqli_prepare(
                $conn,
                "UPDATE users_voucher
                 SET status = 'digunakan',
                     tanggal_digunakan = NOW(),
                     id_pesanan = ?
                 WHERE id_user_voucher = ?
                   AND id_user = ?
                   AND status = 'tersedia'"
            );

            mysqli_stmt_bind_param(
                $stmtU,
                "iii",
                $idPesanan,
                $voucherId,
                $id_user
            );

            mysqli_stmt_execute($stmtU);

            if (mysqli_stmt_affected_rows($stmtU) !== 1) {
                mysqli_stmt_close($stmtU);
                throw new Exception("Voucher gagal digunakan.");
            }

            mysqli_stmt_close($stmtU);
        }

        // Kosongkan keranjang
        $stmtDel = mysqli_prepare(
            $conn,
            "DELETE FROM keranjang WHERE id_user = ?"
        );

        mysqli_stmt_bind_param($stmtDel, "i", $id_user);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);

        mysqli_commit($conn);

        return $idPesanan;

    } catch (Throwable $ex) {
        mysqli_rollback($conn);
        throw $ex;
    }
}

// ========================================
// PROSES POST
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf($_POST['csrf_checkout'] ?? null);
        $action = $_POST['action'] ?? '';

        // ========================================
        // BATALKAN CHECKOUT
        // ========================================
        if ($action === 'cancel_checkout') {
            hapusDraftCheckout();

            header("Location: keranjang.php");
            exit;
        }

        // ========================================
        // PERSIAPAN QRIS
        // ========================================
        elseif ($action === 'prepare_qris') {
            $alamat = trim($_POST['alamat_pengiriman'] ?? '');
            $metode = strtoupper(trim($_POST['metode_pembayaran'] ?? ''));

            $idOngkir = (int)($_POST['voucher_ongkir'] ?? 0);
            $idDiskon = (int)($_POST['voucher_diskon'] ?? 0);

            if ($alamat === '') {
                throw new Exception("Alamat pengiriman wajib diisi.");
            }

            if ($metode !== 'QRIS') {
                throw new Exception("Metode pembayaran tidak valid.");
            }

            if ($idOngkir > 0 && $idOngkir === $idDiskon) {
                throw new Exception("Voucher yang sama tidak dapat digunakan dua kali.");
            }

            $vOngkir = $map_voucher[$idOngkir] ?? null;
            $vDiskon = $map_voucher[$idDiskon] ?? null;

            if (
                $idOngkir > 0 &&
                (!$vOngkir || $vOngkir['jenis_voucher'] !== 'gratis_ongkir')
            ) {
                throw new Exception("Voucher gratis ongkir tidak valid.");
            }

            if (
                $idDiskon > 0 &&
                (
                    !$vDiskon ||
                    !in_array(
                        $vDiskon['jenis_voucher'],
                        ['diskon_persen', 'diskon_nominal'],
                        true
                    )
                )
            ) {
                throw new Exception("Voucher diskon tidak valid.");
            }

            foreach ([$vOngkir, $vDiskon] as $v) {
                if ($v && $subtotal < (float)$v['minimal_belanja']) {
                    throw new Exception("Minimal belanja voucher tidak terpenuhi.");
                }
            }

            $hasil = hitungTotalCheckout(
                $subtotal,
                $vOngkir,
                $vDiskon
            );

            if ($hasil['total'] <= 0) {
                throw new Exception("Total pembayaran tidak valid.");
            }

            $midOrderId =
                "TM-DRAFT-" .
                $id_user . "-" .
                date("YmdHis") . "-" .
                bin2hex(random_bytes(3));

            $mid = midtransCreateQris(
                $midOrderId,
                (int)round($hasil['total'])
            );

            if (empty($mid['qr_url'])) {
                throw new Exception("QRIS Midtrans gagal dibuat.");
            }

            $expiry = null;

            if (!empty($mid['response']['expiry_time'])) {
                $ts = strtotime($mid['response']['expiry_time']);

                if ($ts !== false) {
                    $expiry = date('Y-m-d H:i:s', $ts);
                }
            }

            $draftBaru = [
                'id_user' => $id_user,
                'alamat' => $alamat,
                'metode' => 'QRIS',
                'subtotal' => $subtotal,
                'total' => $hasil['total'],
                'diskon_ongkir' => $hasil['diskon_ongkir'],
                'diskon_produk' => $hasil['diskon_produk'],
                'voucher_ongkir' => $idOngkir,
                'voucher_diskon' => $idDiskon,
                'midtrans_order_id' => $midOrderId,
                'midtrans_transaction_id' => $mid['transaction_id'] ?? null,
                'midtrans_qr_url' => $mid['qr_url'],
                'midtrans_qr_string' => $mid['qr_string'] ?? null,
                'midtrans_transaction_status' =>
                    $mid['transaction_status'] ?? 'pending',
                'midtrans_expiry_time' => $expiry,
                'proof_temp' => null,
                'created_at' => time()
            ];

            // Simpan ke database sebelum menyimpan session.
            // Webhook dapat menemukan order_id meskipun pesanan
            // belum dibuat di tabel pesanan.
            simpanDraftMidtrans($conn, $draftBaru);

            // Hapus bukti lama setelah QRIS baru berhasil dibuat
            // dan draft baru berhasil tersimpan.
            if (!empty($_SESSION['checkout_draft']['proof_temp'])) {
                hapusBuktiSementara(
                    $_SESSION['checkout_draft']['proof_temp']
                );
            }

            $_SESSION['checkout_draft'] = $draftBaru;

            header("Location: checkout.php?step=payment");
            exit;
        }

        // ========================================
        // UPLOAD BUKTI PEMBAYARAN
        // ========================================
        elseif ($action === 'upload_proof') {
            $draft = $_SESSION['checkout_draft'] ?? null;

            if (
                !$draft ||
                !validasiDraftPemilik($draft, $id_user) ||
                ($draft['metode'] ?? '') !== 'QRIS'
            ) {
                throw new Exception(
                    "Data pembayaran tidak ditemukan. Silakan ulangi checkout."
                );
            }

            validasiMasaBerlakuQRIS($draft);

            if (
                !isset($_FILES['bukti_pembayaran']) ||
                $_FILES['bukti_pembayaran']['error'] === UPLOAD_ERR_NO_FILE
            ) {
                throw new Exception("Pilih bukti pembayaran terlebih dahulu.");
            }

            $file = $_FILES['bukti_pembayaran'];

            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Gagal mengunggah bukti pembayaran.");
            }

            if (
                !is_uploaded_file($file['tmp_name']) ||
                $file['size'] <= 0 ||
                $file['size'] > 3 * 1024 * 1024
            ) {
                throw new Exception("Ukuran bukti pembayaran maksimal 3 MB.");
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed[$mime])) {
                throw new Exception("Format bukti harus JPG, PNG, atau WEBP.");
            }

            $folder = __DIR__ . '/../uploads/bukti_pembayaran/';

            if (
                !is_dir($folder) &&
                !mkdir($folder, 0775, true)
            ) {
                throw new Exception(
                    "Folder penyimpanan bukti tidak dapat dibuat."
                );
            }

            $filename =
                'checkout_' .
                $id_user . '_' .
                bin2hex(random_bytes(12)) .
                '.' . $allowed[$mime];

            if (
                !move_uploaded_file(
                    $file['tmp_name'],
                    $folder . $filename
                )
            ) {
                throw new Exception("Bukti pembayaran gagal disimpan.");
            }

            $newProof = 'uploads/bukti_pembayaran/' . $filename;

            if (!empty($draft['proof_temp'])) {
                hapusBuktiSementara($draft['proof_temp']);
            }

            $_SESSION['checkout_draft']['proof_temp'] = $newProof;

            header("Location: checkout.php?step=payment&uploaded=1");
            exit;
        }

        // ========================================
        // FINALISASI QRIS
        // ========================================
        elseif ($action === 'finalize_qris') {
            $draft = $_SESSION['checkout_draft'] ?? null;

            if (
                !$draft ||
                !validasiDraftPemilik($draft, $id_user) ||
                ($draft['metode'] ?? '') !== 'QRIS'
            ) {
                throw new Exception(
                    "Data checkout tidak ditemukan. Silakan ulangi checkout."
                );
            }

            if (empty($draft['proof_temp'])) {
                throw new Exception("Unggah bukti pembayaran terlebih dahulu.");
            }

            validasiMasaBerlakuQRIS($draft);

            $proofPath = $draft['proof_temp'];
            $fullProofPath = __DIR__ . '/../' . $proofPath;

            if (!is_file($fullProofPath)) {
                throw new Exception(
                    "File bukti pembayaran tidak ditemukan. Unggah ulang bukti."
                );
            }

            // Periksa status transaksi langsung ke Midtrans.
            $statusMidtrans = cekStatusMidtrans($draft);

            // Perbarui status terbaru dari Midtrans ke session.
            $_SESSION['checkout_draft']['midtrans_transaction_status'] =
                strtolower((string)(
                    $statusMidtrans['transaction_status'] ?? 'pending'
                ));

            if (!empty($statusMidtrans['transaction_id'])) {
                $_SESSION['checkout_draft']['midtrans_transaction_id'] =
                    $statusMidtrans['transaction_id'];
            }

            if (!empty($statusMidtrans['expiry_time'])) {
                $ts = strtotime($statusMidtrans['expiry_time']);

                if ($ts !== false) {
                    $_SESSION['checkout_draft']['midtrans_expiry_time'] =
                        date('Y-m-d H:i:s', $ts);

                    validasiMasaBerlakuQRIS($_SESSION['checkout_draft']);
                }
            }

            $draft = $_SESSION['checkout_draft'];

            // Sinkronkan status gateway ke tabel draft.
            sinkronisasiDraftMidtrans(
                $conn,
                $draft,
                $statusMidtrans
            );

            // Pesanan dibuat satu kali dan stok dikurangi di fungsi ini.
            simpanPesanan(
                $conn,
                $id_user,
                $draft,
                $proofPath
            );

            // Bukti tidak dihapus karena sudah menjadi bukti pesanan.
            unset($_SESSION['checkout_draft']);

            header(
                "Location: pesanan.php?success=" .
                urlencode(
                    "Pesanan berhasil dibuat dan menunggu verifikasi pembayaran."
                )
            );
            exit;
        }

        // ========================================
        // COD
        // ========================================
        elseif ($action === 'create_cod') {
            $alamat = trim($_POST['alamat_pengiriman'] ?? '');

            $idOngkir = (int)($_POST['voucher_ongkir'] ?? 0);
            $idDiskon = (int)($_POST['voucher_diskon'] ?? 0);

            if ($alamat === '') {
                throw new Exception("Alamat pengiriman wajib diisi.");
            }

            if ($idOngkir > 0 && $idOngkir === $idDiskon) {
                throw new Exception("Voucher yang sama tidak dapat digunakan dua kali.");
            }

            $vOngkir = $map_voucher[$idOngkir] ?? null;
            $vDiskon = $map_voucher[$idDiskon] ?? null;

            if (
                $idOngkir > 0 &&
                (!$vOngkir || $vOngkir['jenis_voucher'] !== 'gratis_ongkir')
            ) {
                throw new Exception("Voucher gratis ongkir tidak valid.");
            }

            if (
                $idDiskon > 0 &&
                (
                    !$vDiskon ||
                    !in_array(
                        $vDiskon['jenis_voucher'],
                        ['diskon_persen', 'diskon_nominal'],
                        true
                    )
                )
            ) {
                throw new Exception("Voucher diskon tidak valid.");
            }

            foreach ([$vOngkir, $vDiskon] as $v) {
                if ($v && $subtotal < (float)$v['minimal_belanja']) {
                    throw new Exception("Minimal belanja voucher tidak terpenuhi.");
                }
            }

            $hasil = hitungTotalCheckout(
                $subtotal,
                $vOngkir,
                $vDiskon
            );

            $draftCOD = [
                'id_user' => $id_user,
                'alamat' => $alamat,
                'metode' => 'COD',
                'subtotal' => $subtotal,
                'total' => $hasil['total'],
                'voucher_ongkir' => $idOngkir,
                'voucher_diskon' => $idDiskon
            ];

            simpanPesanan(
                $conn,
                $id_user,
                $draftCOD,
                null
            );

            hapusDraftCheckout();

            header(
                "Location: pesanan.php?success=" .
                urlencode("Pesanan COD berhasil dibuat.")
            );
            exit;
        }

        else {
            throw new Exception("Aksi checkout tidak valid.");
        }

    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}

// ========================================
// STATUS TAHAP CHECKOUT
// ========================================
$draft = $_SESSION['checkout_draft'] ?? null;

$stepPayment = (
    isset($_GET['step']) &&
    $_GET['step'] === 'payment' &&
    $draft &&
    validasiDraftPemilik($draft, $id_user) &&
    ($draft['metode'] ?? '') === 'QRIS'
);

if (
    $draft &&
    validasiDraftPemilik($draft, $id_user) &&
    ($draft['metode'] ?? '') === 'QRIS'
) {
    $stepPayment = true;
}

$proofUploaded = (
    $stepPayment &&
    !empty($draft['proof_temp']) &&
    is_file(__DIR__ . '/../' . $draft['proof_temp'])
);

$qrisExpired = false;

if ($stepPayment && !empty($draft['midtrans_expiry_time'])) {
    $expiryTimestamp = strtotime($draft['midtrans_expiry_time']);

    if ($expiryTimestamp !== false && time() >= $expiryTimestamp) {
        $qrisExpired = true;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout - <?= e($namaTokoCheckout); ?></title>
<link rel="icon" href="<?= e($faviconTokoCheckout); ?>?v=<?= e($pengaturanToko['updated_at'] ?? time()); ?>">
<link rel="shortcut icon" href="<?= e($faviconTokoCheckout); ?>?v=<?= e($pengaturanToko['updated_at'] ?? time()); ?>">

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

body.menu-open {
    overflow: hidden;
}

.navbar {
    position: sticky;
    top: 0;
    z-index: 1000;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    box-shadow: 0 2px 10px rgba(15,23,42,.05);
}

.navbar-inner {
    position: relative;
    max-width: 1200px;
    min-height: 72px;
    margin: auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    gap: 25px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #153b63;
    text-decoration: none;
    flex-shrink: 0;
}

.logo-icon {
    width: 42px;
    height: 42px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #1677d2;
    border-radius: 11px;
    overflow: hidden;
}

.logo-icon img {
    width: 36px;
    height: 36px;
    object-fit: contain;
}

.logo-text {
    font-size: 20px;
    font-weight: bold;
}

.hamburger {
    display: none;
    width: 40px;
    height: 40px;
    padding: 0;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 5px;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    background: #fff;
    cursor: pointer;
    flex-shrink: 0;
}

.hamburger span {
    display: block;
    width: 19px;
    height: 2px;
    border-radius: 5px;
    background: #153b63;
    transition: .25s;
}

.hamburger.active span:nth-child(1) {
    transform: translateY(7px) rotate(45deg);
}

.hamburger.active span:nth-child(2) {
    opacity: 0;
}

.hamburger.active span:nth-child(3) {
    transform: translateY(-7px) rotate(-45deg);
}

.nav-menu {
    display: flex;
    align-items: center;
    gap: 28px;
    margin-left: auto;
}

.nav-menu a {
    padding: 26px 0;
    color: #4b5563;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
}

.nav-menu a:hover {
    color: #1677d2;
}

.mobile-profile-link,
.mobile-logout-link {
    display: none;
}

.mobile-logout-form,
.logout-form {
    margin: 0;
}

.mobile-logout-link,
.logout-button {
    font-family: inherit;
    cursor: pointer;
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-left: 0;
}

.cart-button {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    border-radius: 9px;
    background: #f1f6fc;
    color: #1677d2;
    text-decoration: none;
    font-size: 20px;
    flex-shrink: 0;
}

.cart-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    min-width: 19px;
    height: 19px;
    padding: 0 5px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #dc3545;
    color: white;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
}

.profile-button,
.logout-button {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 13px;
    background: #f8fafc;
    border: 1px solid #e5e7eb;
    border-radius: 9px;
    color: #374151;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
}

.logout-button {
    background: #fff;
    color: #6b7280;
}

button.logout-button {
    appearance: none;
}

.main {
    max-width: 1200px;
    margin: auto;
    padding: 28px 24px 50px;
}

.page-title {
    margin: 0 0 22px;
    color: #153b63;
    font-size: 26px;
}

.checkout-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    gap: 20px;
    align-items: start;
}

.card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 13px;
    padding: 20px;
    box-shadow: 0 3px 12px rgba(15,23,42,.04);
}

.card + .card {
    margin-top: 20px;
}

.card-title {
    margin: 0 0 18px;
    color: #153b63;
    font-size: 19px;
}

.error-alert {
    margin-bottom: 20px;
    padding: 13px 15px;
    background: #fff1f2;
    border: 1px solid #fecdd3;
    border-radius: 9px;
    color: #be123c;
    font-size: 13px;
    line-height: 1.5;
}

.success-alert {
    margin-bottom: 18px;
    padding: 13px 15px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    border-radius: 9px;
    color: #047857;
    font-size: 13px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group:last-child {
    margin-bottom: 0;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #374151;
    font-size: 13px;
    font-weight: bold;
}

.form-group textarea,
.form-group select,
.form-group input {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #dbe3ec;
    border-radius: 8px;
    background: #fff;
    color: #374151;
    font-family: Arial, sans-serif;
    font-size: 13px;
    outline: none;
}

.form-group textarea {
    min-height: 110px;
    resize: vertical;
    line-height: 1.5;
}

.form-group textarea:focus,
.form-group select:focus,
.form-group input:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px rgba(22,119,210,.08);
}

.checkout-product {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 0;
    border-bottom: 1px solid #eef0f3;
}

.checkout-product:first-of-type {
    padding-top: 0;
}

.checkout-product:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.checkout-product-image {
    width: 72px;
    height: 72px;
    flex-shrink: 0;
    object-fit: cover;
    background: #f3f4f6;
    border-radius: 8px;
    border: 1px solid #eef0f3;
}

.checkout-product-info {
    flex: 1;
    min-width: 0;
}

.checkout-product-name {
    margin-bottom: 5px;
    color: #1f2937;
    font-size: 14px;
    font-weight: bold;
    line-height: 1.4;
}

.checkout-product-meta {
    color: #6b7280;
    font-size: 12px;
    line-height: 1.5;
}

.checkout-product-note {
    margin-top: 7px;
    padding: 7px 9px;
    background: #fff8e1;
    border: 1px solid #f1df9a;
    border-radius: 6px;
    color: #795548;
    font-size: 11px;
    line-height: 1.5;
    word-break: break-word;
}

.checkout-product-price {
    flex-shrink: 0;
    color: #1f2937;
    font-size: 13px;
    font-weight: bold;
    text-align: right;
    white-space: nowrap;
}

.summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 10px 0;
    color: #6b7280;
    font-size: 13px;
}

.summary-row strong {
    color: #374151;
}

.summary-row.discount span:last-child {
    color: #15945a;
    font-weight: bold;
}

.summary-row.total {
    margin-top: 8px;
    padding-top: 16px;
    border-top: 1px solid #e5e7eb;
    color: #153b63;
    font-size: 17px;
    font-weight: bold;
}

.summary-row.total span:last-child {
    color: #1677d2;
}

.btn-checkout {
    width: 100%;
    margin-top: 18px;
    padding: 13px 18px;
    border: 0;
    border-radius: 8px;
    background: #1677d2;
    color: #fff;
    font-family: Arial, sans-serif;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
    transition: .2s;
}

.btn-checkout:hover {
    background: #125ca3;
}

.btn-checkout:disabled {
    opacity: .65;
    cursor: not-allowed;
}

.btn-back {
    display: block;
    width: 100%;
    margin-top: 10px;
    padding: 11px 18px;
    border: 1px solid #dbe3ec;
    border-radius: 8px;
    background: #fff;
    color: #6b7280;
    text-align: center;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
}

.btn-back:hover {
    border-color: #1677d2;
    color: #1677d2;
    background: #f8fafc;
}

.voucher-hint {
    margin: -10px 0 14px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

.payment-info {
    margin-top: 12px;
    padding: 12px;
    border: 1px solid #bfdbfe;
    border-radius: 9px;
    background: #eff6ff;
    color: #1e40af;
    font-size: 12px;
    line-height: 1.6;
}

.payment-info strong {
    display: block;
    margin-bottom: 3px;
}

.qris-stage {
    max-width: 600px;
    margin: 0 auto;
}

.qris-header {
    padding: 18px 20px;
    background: #d92736;
    border-radius: 13px 13px 0 0;
    text-align: center;
    color: white;
}

.qris-header h2 {
    margin: 0;
    font-size: 27px;
    letter-spacing: 2px;
}

.qris-header p {
    margin: 5px 0 0;
    font-size: 11px;
    letter-spacing: 1px;
}

.qris-body {
    padding: 22px;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-top: 0;
    border-radius: 0 0 13px 13px;
    text-align: center;
}

.qris-brand {
    margin-bottom: 17px;
    color: #153b63;
    font-size: 14px;
    font-weight: bold;
}

.qris-image-wrap {
    width: 280px;
    max-width: 100%;
    margin: 0 auto;
    padding: 14px;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(15,23,42,.06);
}

.qris-image {
    display: block;
    width: 100%;
    height: auto;
    min-height: 220px;
    object-fit: contain;
}

.qris-total {
    margin-top: 15px;
    padding-top: 14px;
    border-top: 1px solid #e5e7eb;
}

.qris-total-label {
    color: #64748b;
    font-size: 12px;
}

.qris-total-value {
    margin-top: 5px;
    color: #d92736;
    font-size: 26px;
    font-weight: bold;
}

.qris-instruction {
    margin: 17px auto 0;
    max-width: 440px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.7;
}

.qris-expiry {
    margin-top: 12px;
    padding: 10px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 8px;
    color: #9a3412;
    font-size: 12px;
}

.proof-status {
    margin-top: 16px;
    padding: 12px;
    border-radius: 9px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #047857;
    font-size: 12px;
    line-height: 1.6;
}

.proof-pending {
    background: #fff7ed;
    border-color: #fed7aa;
    color: #9a3412;
}

.expired-alert {
    margin-top: 16px;
    padding: 13px;
    border-radius: 9px;
    background: #fff1f2;
    border: 1px solid #fecdd3;
    color: #be123c;
    font-size: 12px;
    line-height: 1.6;
}

.steps {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin: 0 0 22px;
    flex-wrap: wrap;
}

.step {
    padding: 9px 13px;
    border-radius: 20px;
    background: #e2e8f0;
    color: #64748b;
    font-size: 11px;
    font-weight: bold;
}

.step.active {
    background: #1677d2;
    color: white;
}

.step.done {
    background: #dcfce7;
    color: #15803d;
}

.qris-actions {
    max-width: 600px;
    margin: 18px auto 0;
}

@media(max-width:1050px) {
    .profile-button {
        display: none;
    }
}

@media(max-width:950px) {
    .checkout-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width:900px) {
    .navbar-inner {
        min-height: 66px;
        padding: 0 15px;
        gap: 12px;
    }

    .logo {
        margin-right: 0;
    }

    .logo-text {
        font-size: 17px;
    }

    .logo-icon {
        width: 38px;
        height: 38px;
    }

    .logo-icon img {
        width: 32px;
        height: 32px;
    }

    .hamburger {
        display: flex;
    }

    .nav-menu {
        position: absolute;
        top: calc(100% + 1px);
        left: 0;
        right: 0;
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 0;
        margin: 0;
        padding: 8px 15px 14px;
        background: #fff;
        border-bottom: 1px solid #e5e7eb;
        box-shadow: 0 8px 15px rgba(15,23,42,.08);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transform: translateY(-8px);
        transition: opacity .2s ease, transform .2s ease, visibility .2s;
    }

    .nav-menu.active {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
        transform: translateY(0);
    }

    .nav-menu a {
        display: block;
        padding: 13px 12px;
        border-radius: 7px;
        font-size: 14px;
    }

    .nav-menu a:hover {
        background: #f1f6fc;
    }

    .mobile-profile-link,
    .mobile-logout-link {
        display: block;
    }

    .mobile-logout-form {
        width: 100%;
    }

    button.mobile-logout-link {
        width: 100%;
        padding: 13px 12px;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: #4b5563;
        text-align: left;
        font-size: 14px;
        font-weight: 600;
    }

    button.mobile-logout-link:hover {
        background: #f1f6fc;
        color: #1677d2;
    }

    .nav-right {
        margin-left: auto;
        gap: 8px;
    }

    .profile-button,
    .logout-button {
        display: none;
    }

    .main {
        padding: 22px 15px 40px;
    }

    .page-title {
        font-size: 23px;
    }
}

@media(max-width:600px) {
    .navbar-inner {
        min-height: 62px;
        padding: 0 12px;
        gap: 10px;
    }

    .logo {
        gap: 7px;
    }

    .logo-text {
        font-size: 16px;
    }

    .logo-icon {
        width: 35px;
        height: 35px;
    }

    .logo-icon img {
        width: 29px;
        height: 29px;
    }

    .hamburger {
        width: 37px;
        height: 37px;
    }

    .cart-button {
        width: 38px;
        height: 38px;
    }

    .main {
        padding: 19px 12px 32px;
    }

    .page-title {
        margin-bottom: 17px;
        font-size: 22px;
    }

    .card {
        padding: 16px;
        border-radius: 11px;
    }

    .card-title {
        margin-bottom: 15px;
        font-size: 17px;
    }

    .checkout-product {
        gap: 10px;
        padding: 12px 0;
    }

    .checkout-product-image {
        width: 58px;
        height: 58px;
    }

    .checkout-product-name {
        font-size: 13px;
    }

    .checkout-product-meta {
        font-size: 11px;
    }

    .checkout-product-price {
        font-size: 11px;
    }

    .checkout-product-note {
        font-size: 10px;
    }

    .summary-row {
        font-size: 12px;
    }

    .summary-row.total {
        font-size: 15px;
    }

    .steps {
        gap: 6px;
        margin-bottom: 17px;
    }

    .step {
        padding: 8px 10px;
        font-size: 10px;
    }

    .qris-body {
        padding: 17px;
    }

    .qris-image-wrap {
        width: 250px;
    }

    .qris-total-value {
        font-size: 23px;
    }

    .qris-header h2 {
        font-size: 24px;
    }

    .qris-actions {
        margin-top: 15px;
    }
}

@media(max-width:360px) {
    .logo-text {
        font-size: 14px;
    }

    .nav-right {
        gap: 6px;
    }

    .checkout-product {
        flex-wrap: wrap;
    }

    .checkout-product-price {
        width: 100%;
        padding-left: 68px;
        text-align: left;
    }
}
</style>
</head>

<body>

<header class="navbar">
    <div class="navbar-inner">

        <a href="dashboard.php" class="logo">
            <div class="logo-icon">
                <img
                    src="<?= e($logoTokoCheckout); ?>"
                    alt="<?= e($namaTokoCheckout); ?>"
                >
            </div>
            <div class="logo-text"><?= e($namaTokoCheckout); ?></div>
        </a>

        <button
            type="button"
            class="hamburger"
            id="hamburger"
            aria-label="Buka menu navigasi"
            aria-expanded="false"
            aria-controls="navMenu"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php">Beranda</a>
            <a href="produk.php">Produk</a>
            <a href="pesanan.php">Pesanan</a>
            <a href="voucher.php">Voucher</a>
            <a href="profil.php" class="mobile-profile-link">Profil Saya</a>
            <form method="POST" action="../auth/logout.php" class="mobile-logout-form">
                <?= csrf_field(); ?>
                <button type="submit" class="mobile-logout-link">Logout</button>
            </form>
        </nav>

        <div class="nav-right">

            <a href="keranjang.php" class="cart-button" title="Keranjang">
                🛒
                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge">
                        <?= $total_keranjang; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="profil.php" class="profile-button">
                👤 <?= e($nama); ?>
            </a>

            <form method="POST" action="../auth/logout.php" class="logout-form">
                <?= csrf_field(); ?>
                <button type="submit" class="logout-button">Logout</button>
            </form>

        </div>
    </div>
</header>

<main class="main">

    <h1 class="page-title">Checkout</h1>

    <?php if ($error !== ''): ?>
        <div class="error-alert">
            <?= e($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($stepPayment && $draft): ?>

        <div class="steps">
            <span class="step done">1. Pilih Metode</span>
            <span class="step active">2. Lakukan Pembayaran</span>
            <span class="step <?= $proofUploaded ? 'done' : ''; ?>">
                3. Unggah Bukti
            </span>
            <span class="step">4. Buat Pesanan</span>
        </div>

        <section class="qris-stage">

            <div class="qris-header">
                <h2>QRIS</h2>
                <p>PEMBAYARAN <?= e(strtoupper($namaTokoCheckout)); ?></p>
            </div>

            <div class="qris-body">

                <div class="qris-brand">
                    <?= e(strtoupper($namaTokoCheckout)); ?>
                </div>

                <div class="qris-image-wrap">

                    <img
                        src="<?= e($draft['midtrans_qr_url']); ?>"
                        alt="QRIS Pembayaran Midtrans"
                        class="qris-image"
                    >

                    <div class="qris-total">
                        <div class="qris-total-label">
                            Total yang harus dibayar
                        </div>

                        <div class="qris-total-value">
                            <?= rupiah($draft['total']); ?>
                        </div>
                    </div>

                </div>

                <p class="qris-instruction">
                    Scan kode QRIS menggunakan aplikasi mobile banking
                    atau e-wallet yang mendukung QRIS. Pastikan nominal
                    pembayaran sesuai dengan total yang tertera.
                </p>

                <?php if (!empty($draft['midtrans_expiry_time'])): ?>
                    <div class="qris-expiry">
                        Batas pembayaran:
                        <strong>
                            <?= e(
                                date(
                                    'd-m-Y H:i',
                                    strtotime($draft['midtrans_expiry_time'])
                                )
                            ); ?>
                        </strong>
                    </div>
                <?php endif; ?>

                <?php if ($qrisExpired): ?>
                    <div class="expired-alert">
                        QRIS ini sudah melewati batas waktu pembayaran.
                        Silakan batalkan checkout dan buat QRIS baru.
                    </div>
                <?php endif; ?>

            </div>
        </section>

        <section class="card qris-actions">

            <h2 class="card-title">
                Unggah Bukti Pembayaran
            </h2>

            <?php if (isset($_GET['uploaded']) && $proofUploaded): ?>
                <div class="success-alert">
                    Bukti pembayaran berhasil diunggah.
                    Kamu bisa melanjutkan ke tahap Buat Pesanan.
                </div>
            <?php endif; ?>

            <?php if ($proofUploaded): ?>
                <div class="proof-status">
                    <strong>
                        ✓ Bukti pembayaran sudah diunggah.
                    </strong>
                    <br>
                    File:
                    <?= e(basename($draft['proof_temp'])); ?>
                    <br>
                    Jika ingin mengganti bukti, pilih file baru di bawah.
                </div>
            <?php else: ?>
                <div class="proof-status proof-pending">
                    Kamu sudah mendapatkan QRIS. Setelah melakukan
                    pembayaran, unggah bukti pembayaran untuk melanjutkan.
                </div>
            <?php endif; ?>

            <?php if (!$qrisExpired): ?>
                <form
                    method="POST"
                    enctype="multipart/form-data"
                    style="margin-top:18px;"
                >
                    <input
                        type="hidden"
                        name="csrf_checkout"
                        value="<?= e($csrfToken); ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="upload_proof"
                    >

                    <div class="form-group">
                        <label for="bukti_pembayaran">
                            Pilih Bukti Pembayaran
                        </label>

                        <input
                            type="file"
                            id="bukti_pembayaran"
                            name="bukti_pembayaran"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            required
                        >

                        <small style="display:block;margin-top:7px;color:#64748b;font-size:11px;">
                            Format JPG, PNG, atau WEBP. Maksimal 3 MB.
                        </small>
                    </div>

                    <button type="submit" class="btn-checkout">
                        <?= $proofUploaded
                            ? 'Ganti Bukti Pembayaran'
                            : 'Unggah Bukti Pembayaran'; ?>
                    </button>
                </form>
            <?php endif; ?>

            <form method="POST" style="margin-top:10px;">
                <input
                    type="hidden"
                    name="csrf_checkout"
                    value="<?= e($csrfToken); ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="finalize_qris"
                >

                <button
                    type="submit"
                    class="btn-checkout"
                    <?= (!$proofUploaded || $qrisExpired) ? 'disabled' : ''; ?>
                    onclick="return confirm('Buat pesanan sekarang? Pastikan pembayaran dan bukti sudah benar.');"
                >
                    Buat Pesanan
                </button>
            </form>

            <form
                method="POST"
                onsubmit="return confirm('Kembali ke keranjang akan membatalkan QRIS sementara dan menghapus bukti pembayaran sementara. Lanjutkan?');"
            >
                <input
                    type="hidden"
                    name="csrf_checkout"
                    value="<?= e($csrfToken); ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="cancel_checkout"
                >

                <button type="submit" class="btn-back">
                    Kembali ke Keranjang
                </button>
            </form>

        </section>

    <?php else: ?>

        <div class="steps">
            <span class="step active">1. Pilih Metode</span>
            <span class="step">2. Lakukan Pembayaran</span>
            <span class="step">3. Unggah Bukti</span>
            <span class="step">4. Buat Pesanan</span>
        </div>

        <form method="POST" action="" id="checkout-form">

            <input
                type="hidden"
                name="csrf_checkout"
                value="<?= e($csrfToken); ?>"
            >

            <input
                type="hidden"
                name="action"
                id="checkout-action"
                value=""
            >

            <div class="checkout-grid">

                <div>

                    <section class="card">

                        <h2 class="card-title">
                            Informasi Pengiriman
                        </h2>

                        <div class="form-group">
                            <label for="alamat_pengiriman">
                                Alamat Pengiriman
                            </label>

                            <textarea
                                id="alamat_pengiriman"
                                name="alamat_pengiriman"
                                placeholder="Masukkan alamat lengkap pengiriman..."
                                required
                            ><?= e($alamat_input); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="metode_pembayaran">
                                Metode Pembayaran
                            </label>

                            <select
                                id="metode_pembayaran"
                                name="metode_pembayaran"
                                required
                            >
                                <option value="">
                                    -- Pilih Pembayaran --
                                </option>

                                <option
                                    value="COD"
                                    <?= $metode_input === 'COD' ? 'selected' : ''; ?>
                                >
                                    COD
                                </option>

                                <option
                                    value="QRIS"
                                    <?= $metode_input === 'QRIS' ? 'selected' : ''; ?>
                                >
                                    QRIS (Midtrans)
                                </option>
                            </select>
                        </div>

                        <div
                            class="payment-info"
                            id="qris-info"
                            style="display:none;"
                        >
                            <strong>
                                Pembayaran QRIS melalui Midtrans
                            </strong>

                            Setelah memilih QRIS, kamu akan diarahkan
                            ke tahap pembayaran. Setelah membayar,
                            unggah bukti pembayaran, kemudian tekan
                            Buat Pesanan.
                        </div>

                    </section>

                    <section class="card">

                        <h2 class="card-title">
                            Voucher & Promo
                        </h2>

                        <p class="voucher-hint">
                            Pilih maksimal satu voucher gratis ongkir
                            dan satu voucher diskon belanja.
                        </p>

                        <div class="form-group">
                            <label for="voucher_ongkir">
                                Voucher Gratis Ongkir
                            </label>

                            <select
                                name="voucher_ongkir"
                                id="voucher_ongkir"
                            >
                                <option value="0">
                                    Tanpa voucher gratis ongkir
                                </option>

                                <?php foreach ($voucher_tersedia as $v): ?>
                                    <?php if ($v['jenis_voucher'] !== 'gratis_ongkir') continue; ?>

                                    <option
                                        value="<?= (int)$v['id_user_voucher']; ?>"
                                        <?= $pilihan_ongkir === (int)$v['id_user_voucher']
                                            ? 'selected'
                                            : ''; ?>
                                    >
                                        <?= e($v['nama_voucher']); ?>
                                        - Minimal <?= rupiah($v['minimal_belanja']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="voucher_diskon">
                                Voucher Diskon Belanja
                            </label>

                            <select
                                name="voucher_diskon"
                                id="voucher_diskon"
                            >
                                <option value="0">
                                    Tanpa voucher diskon
                                </option>

                                <?php foreach ($voucher_tersedia as $v): ?>
                                    <?php
                                    if (
                                        !in_array(
                                            $v['jenis_voucher'],
                                            ['diskon_persen', 'diskon_nominal'],
                                            true
                                        )
                                    ) {
                                        continue;
                                    }
                                    ?>

                                    <option
                                        value="<?= (int)$v['id_user_voucher']; ?>"
                                        <?= $pilihan_diskon === (int)$v['id_user_voucher']
                                            ? 'selected'
                                            : ''; ?>
                                    >
                                        <?= e($v['nama_voucher']); ?>
                                        - Minimal <?= rupiah($v['minimal_belanja']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if (empty($voucher_tersedia)): ?>
                            <div class="payment-info">
                                Kamu belum memiliki voucher.
                                <a href="voucher.php">
                                    Klaim voucher sekarang
                                </a>.
                            </div>
                        <?php endif; ?>

                    </section>

                    <section class="card">

                        <h2 class="card-title">
                            Produk yang Dibeli
                        </h2>

                        <?php foreach ($cart_items as $item): ?>
                            <?php
                            $harga = (float)$item['harga_jual'];
                            $jumlah = (int)$item['jumlah'];
                            $gambar = trim($item['gambar'] ?? '');

                            $gambarSrc = "../uploads/" .
                                ltrim($gambar, '/');
                            ?>

                            <div class="checkout-product">

                                <?php if ($gambar !== ''): ?>
                                    <img
                                        src="<?= e($gambarSrc); ?>"
                                        alt="<?= e($item['nama_barang']); ?>"
                                        class="checkout-product-image"
                                        onerror="this.onerror=null;this.src='../assets/no-image.png';"
                                    >
                                <?php else: ?>
                                    <img
                                        src="../assets/no-image.png"
                                        alt="Tidak ada gambar"
                                        class="checkout-product-image"
                                    >
                                <?php endif; ?>

                                <div class="checkout-product-info">

                                    <div class="checkout-product-name">
                                        <?= e($item['nama_barang']); ?>
                                    </div>

                                    <div class="checkout-product-meta">
                                        <?= $jumlah; ?>
                                        <?= e($item['satuan'] ?? 'Pcs'); ?>
                                        × <?= rupiah($harga); ?>
                                    </div>

                                    <?php if (trim($item['catatan'] ?? '') !== ''): ?>
                                        <div class="checkout-product-note">
                                            📝
                                            <?= nl2br(e($item['catatan'])); ?>
                                        </div>
                                    <?php endif; ?>

                                </div>

                                <div class="checkout-product-price">
                                    <?= rupiah($harga * $jumlah); ?>
                                </div>

                            </div>
                        <?php endforeach; ?>

                    </section>

                </div>

                <div>

                    <section class="card">

                        <h2 class="card-title">
                            Ringkasan Pesanan
                        </h2>

                        <div class="summary-row">
                            <span>Subtotal Belanja</span>
                            <strong><?= rupiah($subtotal); ?></strong>
                        </div>

                        <div class="summary-row">
                            <span>Biaya Pengiriman</span>
                            <strong><?= rupiah(BIAYA_PENGIRIMAN); ?></strong>
                        </div>

                        <div class="summary-row discount">
                            <span>Diskon Pengiriman</span>
                            <span id="diskon-ongkir-text">
                                - <?= rupiah($preview['diskon_ongkir']); ?>
                            </span>
                        </div>

                        <div class="summary-row discount">
                            <span>Diskon Produk</span>
                            <span id="diskon-produk-text">
                                - <?= rupiah($preview['diskon_produk']); ?>
                            </span>
                        </div>

                        <div class="summary-row total">
                            <span>Total Pembayaran</span>
                            <span id="total-text">
                                <?= rupiah($preview['total']); ?>
                            </span>
                        </div>

                        <button
                            type="submit"
                            class="btn-checkout"
                            id="btn-qris"
                            style="display:none;"
                        >
                            Lanjut ke Lakukan Pembayaran
                        </button>

                        <button
                            type="submit"
                            class="btn-checkout"
                            id="btn-cod"
                            style="display:none;"
                        >
                            Buat Pesanan COD
                        </button>

                        <a href="keranjang.php" class="btn-back">
                            Kembali ke Keranjang
                        </a>

                    </section>

                </div>

            </div>

        </form>

    <?php endif; ?>

</main>

<script>
// ========================================
// HAMBURGER NAVBAR
// ========================================
(function () {
    const hamburger = document.getElementById('hamburger');
    const navMenu = document.getElementById('navMenu');

    if (!hamburger || !navMenu) return;

    function bukaMenu() {
        navMenu.classList.add('active');
        hamburger.classList.add('active');
        document.body.classList.add('menu-open');
        hamburger.setAttribute('aria-expanded', 'true');
        hamburger.setAttribute('aria-label', 'Tutup menu navigasi');
    }

    function tutupMenu() {
        navMenu.classList.remove('active');
        hamburger.classList.remove('active');
        document.body.classList.remove('menu-open');
        hamburger.setAttribute('aria-expanded', 'false');
        hamburger.setAttribute('aria-label', 'Buka menu navigasi');
    }

    hamburger.addEventListener('click', function (event) {
        event.stopPropagation();

        if (navMenu.classList.contains('active')) {
            tutupMenu();
        } else {
            bukaMenu();
        }
    });

    navMenu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', tutupMenu);
    });

    document.addEventListener('click', function (event) {
        if (
            !navMenu.contains(event.target) &&
            !hamburger.contains(event.target)
        ) {
            tutupMenu();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            tutupMenu();
        }
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 900) {
            tutupMenu();
        }
    });
})();

// ========================================
// CHECKOUT DAN PERHITUNGAN VOUCHER
// ========================================
(function () {

    const payment = document.getElementById('metode_pembayaran');
    const qrisInfo = document.getElementById('qris-info');

    const btnQris = document.getElementById('btn-qris');
    const btnCod = document.getElementById('btn-cod');

    const form = document.getElementById('checkout-form');

    if (!payment || !form) {
        return;
    }

    const actionInput = document.getElementById('checkout-action');

    const subtotal = <?= json_encode((float)$subtotal); ?>;
    const ongkirNormal = <?= BIAYA_PENGIRIMAN; ?>;

    const ongkirSelect = document.getElementById('voucher_ongkir');
    const diskonSelect = document.getElementById('voucher_diskon');

    const vouchers = <?= json_encode(
        array_values($voucher_tersedia),
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ); ?>;

    function rupiah(value) {
        return 'Rp ' + Math.round(value).toLocaleString('id-ID');
    }

    function cariVoucher(id) {
        return vouchers.find(function (v) {
            return String(v.id_user_voucher) === String(id);
        }) || null;
    }

    function hitungDiskon(voucher, isOngkir) {
        if (
            !voucher ||
            subtotal < Number(voucher.minimal_belanja)
        ) {
            return 0;
        }

        let diskon = 0;

        const jenis = voucher.jenis_voucher;
        const nilai = Number(voucher.nilai_diskon);
        const maksimal = Number(voucher.maksimal_potongan);

        if (jenis === 'gratis_ongkir') {
            diskon = ongkirNormal;
        } else if (jenis === 'diskon_persen') {
            diskon = subtotal * nilai / 100;
        } else if (jenis === 'diskon_nominal') {
            diskon = nilai;
        }

        if (maksimal > 0) {
            diskon = Math.min(diskon, maksimal);
        }

        diskon = isOngkir
            ? Math.min(diskon, ongkirNormal)
            : Math.min(diskon, subtotal);

        return Math.max(0, diskon);
    }

    function updateSummary() {
        const vo = cariVoucher(ongkirSelect.value);
        const vd = cariVoucher(diskonSelect.value);

        const diskonOngkir = hitungDiskon(vo, true);
        const diskonProduk = hitungDiskon(vd, false);

        const total = Math.max(
            0,
            subtotal + ongkirNormal - diskonOngkir - diskonProduk
        );

        document.getElementById(
            'diskon-ongkir-text'
        ).textContent = '- ' + rupiah(diskonOngkir);

        document.getElementById(
            'diskon-produk-text'
        ).textContent = '- ' + rupiah(diskonProduk);

        document.getElementById(
            'total-text'
        ).textContent = rupiah(total);
    }

    function togglePayment() {
        const selected = payment.value;

        qrisInfo.style.display =
            selected === 'QRIS' ? 'block' : 'none';

        btnQris.style.display =
            selected === 'QRIS' ? 'block' : 'none';

        btnCod.style.display =
            selected === 'COD' ? 'block' : 'none';
    }

    payment.addEventListener('change', togglePayment);
    ongkirSelect.addEventListener('change', updateSummary);
    diskonSelect.addEventListener('change', updateSummary);

    form.addEventListener('submit', function (event) {
        if (!form.reportValidity()) {
            event.preventDefault();
            return;
        }

        const submitter = event.submitter;

        if (submitter === btnQris) {
            actionInput.value = 'prepare_qris';
        } else if (submitter === btnCod) {
            actionInput.value = 'create_cod';
        } else {
            event.preventDefault();
            alert('Pilih metode pembayaran terlebih dahulu.');
            return;
        }

        submitter.disabled = true;

        if (actionInput.value === 'prepare_qris') {
            submitter.textContent = 'Menyiapkan QRIS...';
        } else {
            submitter.textContent = 'Membuat Pesanan...';
        }
    });

    togglePayment();
    updateSummary();

})();
</script>

</body>
</html>
