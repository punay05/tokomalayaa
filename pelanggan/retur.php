
<?php
require_once __DIR__ . "/../config/security.php";
require_once __DIR__ . "/../config/database.php";

/* =====================================================
   AUTHENTICATION
===================================================== */
if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'pelanggan'
) {
    header("Location: ../auth/login.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Pelanggan';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/* =====================================================
   HELPER URL GAMBAR
===================================================== */
function url_gambar_produk($gambar): string
{
    $gambar = trim((string) $gambar);

    if ($gambar === '') {
        return '../assets/img/no-image.png';
    }

    // Hanya nama file atau path uploads yang diperbolehkan.
    $gambar = str_replace('\\', '/', $gambar);
    $gambar = ltrim($gambar, '/');

    if (
        strpos($gambar, '..') !== false ||
        preg_match('/^[a-z]+:/i', $gambar)
    ) {
        return '../assets/img/no-image.png';
    }

    if (strpos($gambar, 'uploads/') === 0) {
        return '../' . $gambar;
    }

    return '../uploads/' . basename($gambar);
}

function url_bukti_retur($path): string
{
    $path = trim((string) $path);

    if ($path === '') {
        return '';
    }

    $path = str_replace('\\', '/', $path);
    $nama_file = basename($path);

    if (
        $nama_file === '' ||
        !preg_match('/^retur_[0-9]+_[a-f0-9]+\\.(jpg|png|webp)$/i', $nama_file)
    ) {
        return '';
    }

    return '../uploads/retur/' . rawurlencode($nama_file);
}

/* =====================================================
   VALIDASI ID PESANAN
===================================================== */
$id_pesanan = filter_input(INPUT_GET, 'id_pesanan', FILTER_VALIDATE_INT);

if (!$id_pesanan || $id_pesanan <= 0) {
    header("Location: pesanan.php");
    exit;
}

/* =====================================================
   CSRF
===================================================== */
$csrf_token = csrf_token();

$pesan = '';
$jenis_pesan = 'error';

/* =====================================================
   AMBIL DATA PESANAN MILIK PELANGGAN
===================================================== */
$stmt = $conn->prepare("
    SELECT *
    FROM pesanan
    WHERE id_pesanan = ?
      AND id_user = ?
    LIMIT 1
");

$stmt->bind_param("ii", $id_pesanan, $id_user);
$stmt->execute();

$data_pesanan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data_pesanan) {
    header("Location: pesanan.php");
    exit;
}

/* =====================================================
   PROSES PENGAJUAN RETUR
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_retur'])) {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrf_token, $token)
    ) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {

        $jenis_retur = $_POST['jenis_retur'] ?? '';
        $alasan = trim($_POST['alasan'] ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');

        $metode = null;
        $nomor = null;
        $nama_pemilik = null;
        $nama_bank = null;

        $file_path_db = null;
        $file_path_server = null;
        $transaksi_aktif = false;

        $alasan_valid = [
            'Barang rusak',
            'Barang tidak sesuai',
            'Barang kurang',
            'Barang cacat',
            'Kesalahan pengiriman',
            'Lainnya'
        ];

        /* ---------------------------------------------
           VALIDASI FORM DASAR
        --------------------------------------------- */
        if (!in_array($jenis_retur, ['barang', 'uang'], true)) {
            $pesan = "Jenis retur tidak valid.";
        } elseif (!in_array($alasan, $alasan_valid, true)) {
            $pesan = "Silakan pilih alasan retur.";
        } elseif (strlen($keterangan) > 5000) {
            $pesan = "Keterangan maksimal 5000 karakter.";
        }

        /* ---------------------------------------------
           VALIDASI DATA PENGEMBALIAN UANG
        --------------------------------------------- */
        if ($pesan === '' && $jenis_retur === 'uang') {

            $metode = $_POST['metode_pengembalian'] ?? '';
            $nomor = trim($_POST['nomor_pengembalian'] ?? '');
            $nama_pemilik = trim($_POST['nama_pemilik'] ?? '');

            if (!in_array($metode, ['gopay', 'dana', 'transfer_bank'], true)) {
                $pesan = "Silakan pilih metode pengembalian uang.";
            } elseif ($nomor === '' || strlen($nomor) > 50) {
                $pesan = "Nomor tujuan pengembalian wajib diisi.";
            } elseif ($nama_pemilik === '' || strlen($nama_pemilik) > 100) {
                $pesan = "Nama pemilik akun atau rekening wajib diisi.";
            }

            if ($pesan === '' && $metode === 'transfer_bank') {
                $nama_bank = trim($_POST['nama_bank'] ?? '');

                if ($nama_bank === '' || strlen($nama_bank) > 100) {
                    $pesan = "Nama bank wajib diisi.";
                }
            }
        }

        /* ---------------------------------------------
           AMBIL PRODUK YANG DIPILIH
        --------------------------------------------- */
        $produk_dipilih = $_POST['produk_retur'] ?? [];
        $jumlah_input = $_POST['jumlah_retur'] ?? [];

        if (!is_array($produk_dipilih) || !is_array($jumlah_input)) {
            $pesan = "Data produk retur tidak valid.";
        }

        $produk_dipilih = is_array($produk_dipilih)
            ? array_values(array_unique($produk_dipilih))
            : [];

        if ($pesan === '' && count($produk_dipilih) === 0) {
            $pesan = "Pilih minimal satu produk yang ingin diretur.";
        }

        if (count($produk_dipilih) > 100) {
            $pesan = "Jumlah produk yang dipilih tidak valid.";
        }

        /* ---------------------------------------------
           MULAI TRANSAKSI
        --------------------------------------------- */
        if ($pesan === '') {

            try {
                $conn->begin_transaction();
                $transaksi_aktif = true;

                /*
                 * Kunci pesanan agar status dan pengajuan
                 * tidak berubah bersamaan dari proses lain.
                 */
                $stmt = $conn->prepare("
                    SELECT id_pesanan, status
                    FROM pesanan
                    WHERE id_pesanan = ?
                      AND id_user = ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->bind_param("ii", $id_pesanan, $id_user);
                $stmt->execute();

                $pesanan_terkunci = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$pesanan_terkunci) {
                    throw new RuntimeException("Pesanan tidak ditemukan.");
                }

                if ($pesanan_terkunci['status'] !== 'dikirim') {
                    throw new RuntimeException(
                        "Retur hanya dapat diajukan ketika pesanan berstatus dikirim."
                    );
                }

                /* Cek pengajuan retur sebelumnya */
                $stmt = $conn->prepare("
                    SELECT id_retur
                    FROM retur
                    WHERE id_pesanan = ?
                    LIMIT 1
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $id_pesanan);
                $stmt->execute();

                $retur_lama = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($retur_lama) {
                    throw new RuntimeException(
                        "Pesanan ini sudah memiliki pengajuan retur."
                    );
                }

                /* Ambil detail barang pesanan */
                $stmt = $conn->prepare("
                    SELECT
                        id_detail,
                        id_pesanan,
                        id_barang,
                        jumlah,
                        harga,
                        subtotal
                    FROM detail_pesanan
                    WHERE id_pesanan = ?
                    FOR UPDATE
                ");

                $stmt->bind_param("i", $id_pesanan);
                $stmt->execute();

                $result_detail = $stmt->get_result();

                $detail_pesanan = [];

                while ($row = $result_detail->fetch_assoc()) {
                    $detail_pesanan[(int) $row['id_detail']] = $row;
                }

                $stmt->close();

                if (empty($detail_pesanan)) {
                    throw new RuntimeException(
                        "Detail produk pesanan tidak ditemukan."
                    );
                }

                /* -----------------------------------------
                   VALIDASI PRODUK DAN JUMLAH RETUR
                ----------------------------------------- */
                $items_retur = [];
                $total_retur = 0;

                foreach ($produk_dipilih as $id_detail_input) {

                    if (
                        !is_scalar($id_detail_input) ||
                        !ctype_digit((string) $id_detail_input)
                    ) {
                        throw new RuntimeException(
                            "Data produk yang dipilih tidak valid."
                        );
                    }

                    $id_detail = (int) $id_detail_input;

                    if (
                        $id_detail <= 0 ||
                        !isset($detail_pesanan[$id_detail])
                    ) {
                        throw new RuntimeException(
                            "Produk yang dipilih tidak termasuk dalam pesanan ini."
                        );
                    }

                    $jumlah_retur = $jumlah_input[$id_detail] ?? null;

                    if (
                        !is_scalar($jumlah_retur) ||
                        filter_var(
                            $jumlah_retur,
                            FILTER_VALIDATE_INT
                        ) === false
                    ) {
                        throw new RuntimeException(
                            "Jumlah retur produk tidak valid."
                        );
                    }

                    $jumlah_retur = (int) $jumlah_retur;
                    $jumlah_dibeli = (int) $detail_pesanan[$id_detail]['jumlah'];

                    if (
                        $jumlah_retur <= 0 ||
                        $jumlah_retur > $jumlah_dibeli
                    ) {
                        throw new RuntimeException(
                            "Jumlah retur tidak boleh melebihi jumlah pembelian."
                        );
                    }

                    $harga_satuan = (float) $detail_pesanan[$id_detail]['harga'];
                    $subtotal_retur = $harga_satuan * $jumlah_retur;

                    $items_retur[] = [
                        'id_detail' => $id_detail,
                        'jumlah_retur' => $jumlah_retur,
                        'harga_satuan' => $harga_satuan,
                        'subtotal' => $subtotal_retur
                    ];

                    $total_retur += $subtotal_retur;
                }

                if (empty($items_retur)) {
                    throw new RuntimeException(
                        "Pilih minimal satu produk yang ingin diretur."
                    );
                }

                /* -----------------------------------------
                   VALIDASI DAN UPLOAD BUKTI RETUR
                ----------------------------------------- */
                if (
                    !isset($_FILES['bukti_retur']) ||
                    !is_array($_FILES['bukti_retur']) ||
                    $_FILES['bukti_retur']['error'] !== UPLOAD_ERR_OK
                ) {
                    throw new RuntimeException(
                        "Foto bukti retur wajib diunggah."
                    );
                }

                $file = $_FILES['bukti_retur'];

                if (
                    !isset($file['size']) ||
                    $file['size'] <= 0 ||
                    $file['size'] > 2 * 1024 * 1024
                ) {
                    throw new RuntimeException(
                        "Ukuran foto harus lebih dari 0 dan maksimal 2 MB."
                    );
                }

                $tmp_file = $file['tmp_name'];

                if (
                    !is_uploaded_file($tmp_file) ||
                    !is_file($tmp_file)
                ) {
                    throw new RuntimeException(
                        "File bukti retur tidak valid."
                    );
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($tmp_file);

                $format_diizinkan = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($format_diizinkan[$mime])) {
                    throw new RuntimeException(
                        "Format foto harus JPG, JPEG, PNG, atau WEBP."
                    );
                }

                $info_gambar = @getimagesize($tmp_file);

                if (
                    $info_gambar === false ||
                    ($info_gambar['mime'] ?? '') !== $mime
                ) {
                    throw new RuntimeException(
                        "File yang diunggah bukan gambar yang valid."
                    );
                }

                $folder = __DIR__ . '/../uploads/retur/';

                if (!is_dir($folder)) {
                    if (!mkdir($folder, 0755, true) && !is_dir($folder)) {
                        throw new RuntimeException(
                            "Folder upload retur gagal dibuat."
                        );
                    }
                }

                if (!is_writable($folder)) {
                    throw new RuntimeException(
                        "Folder upload retur tidak dapat ditulisi."
                    );
                }

                $nama_file = 'retur_' . $id_user . '_' .
                    bin2hex(random_bytes(12)) . '.' .
                    $format_diizinkan[$mime];

                $file_path_server = $folder . $nama_file;
                $file_path_db = 'uploads/retur/' . $nama_file;

                if (!move_uploaded_file($tmp_file, $file_path_server)) {
                    throw new RuntimeException(
                        "Foto bukti gagal diunggah."
                    );
                }

                /* -----------------------------------------
                   SIMPAN HEADER RETUR
                ----------------------------------------- */
                $stmt = $conn->prepare("
                    INSERT INTO retur (
                        id_pesanan,
                        id_user,
                        jenis_retur,
                        metode_pengembalian,
                        nomor_pengembalian,
                        nama_pemilik,
                        nama_bank,
                        alasan,
                        keterangan,
                        bukti_retur,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'menunggu')
                ");

                if (!$stmt) {
                    throw new RuntimeException(
                        "Gagal menyiapkan data pengajuan retur."
                    );
                }

                $stmt->bind_param(
                    "iissssssss",
                    $id_pesanan,
                    $id_user,
                    $jenis_retur,
                    $metode,
                    $nomor,
                    $nama_pemilik,
                    $nama_bank,
                    $alasan,
                    $keterangan,
                    $file_path_db
                );

                if (!$stmt->execute()) {
                    $stmt->close();

                    throw new RuntimeException(
                        "Pengajuan retur gagal disimpan."
                    );
                }

                $id_retur = (int) $conn->insert_id;
                $stmt->close();

                /* -----------------------------------------
                   SIMPAN DETAIL PRODUK RETUR
                ----------------------------------------- */
                $stmt_detail = $conn->prepare("
                    INSERT INTO detail_retur (
                        id_retur,
                        id_detail,
                        jumlah_retur,
                        harga_satuan,
                        subtotal
                    ) VALUES (?, ?, ?, ?, ?)
                ");

                if (!$stmt_detail) {
                    throw new RuntimeException(
                        "Gagal menyiapkan rincian produk retur."
                    );
                }

                foreach ($items_retur as $item) {

                    $id_detail = (int) $item['id_detail'];
                    $jumlah = (int) $item['jumlah_retur'];
                    $harga = (float) $item['harga_satuan'];
                    $subtotal = (float) $item['subtotal'];

                    $stmt_detail->bind_param(
                        "iiidd",
                        $id_retur,
                        $id_detail,
                        $jumlah,
                        $harga,
                        $subtotal
                    );

                    if (!$stmt_detail->execute()) {
                        $stmt_detail->close();

                        throw new RuntimeException(
                            "Rincian produk retur gagal disimpan."
                        );
                    }
                }

                $stmt_detail->close();

                /* -----------------------------------------
                   COMMIT TRANSAKSI
                ----------------------------------------- */
                $conn->commit();
                $transaksi_aktif = false;

                if (function_exists('regenerate_csrf_token')) {
                    regenerate_csrf_token();
                }

                $_SESSION['flash_retur'] = [
                    'pesan' => 'Pengajuan retur berhasil dikirim. Silakan tunggu pemeriksaan dari kasir.',
                    'jenis' => 'success'
                ];

                header("Location: retur.php?id_pesanan=" . $id_pesanan);
                exit;

            } catch (Throwable $e) {

                if ($transaksi_aktif) {
                    try {
                        $conn->rollback();
                    } catch (Throwable $rollback_error) {
                        error_log(
                            'Rollback retur gagal: ' .
                            $rollback_error->getMessage()
                        );
                    }
                }

                if (
                    $file_path_server !== null &&
                    is_file($file_path_server)
                ) {
                    @unlink($file_path_server);
                }

                error_log(
                    'Pengajuan retur pelanggan gagal: ' .
                    $e->getMessage()
                );

                if ($e instanceof RuntimeException) {
                    $pesan = $e->getMessage();
                } else {
                    $pesan = "Terjadi kesalahan saat menyimpan pengajuan retur. Silakan coba kembali.";
                }
            }
        }
    }
}

/* =====================================================
   FLASH MESSAGE
===================================================== */
if (isset($_SESSION['flash_retur'])) {
    $pesan = $_SESSION['flash_retur']['pesan'];
    $jenis_pesan = $_SESSION['flash_retur']['jenis'];

    unset($_SESSION['flash_retur']);
}

/* =====================================================
   AMBIL DETAIL BARANG PESANAN
===================================================== */
$stmt = $conn->prepare("
    SELECT
        dp.id_detail,
        dp.id_barang,
        dp.jumlah,
        dp.harga,
        dp.subtotal,
        b.nama_barang,
        b.gambar
    FROM detail_pesanan dp
    LEFT JOIN barang b ON dp.id_barang = b.id_barang
    WHERE dp.id_pesanan = ?
    ORDER BY dp.id_detail ASC
");

$stmt->bind_param("i", $id_pesanan);
$stmt->execute();

$result_detail = $stmt->get_result();
$detail_barang = [];

while ($row = $result_detail->fetch_assoc()) {
    $detail_barang[] = $row;
}

$stmt->close();

/* =====================================================
   CEK PENGAJUAN RETUR SEBELUMNYA
===================================================== */
$stmt = $conn->prepare("
    SELECT *
    FROM retur
    WHERE id_pesanan = ?
      AND id_user = ?
    LIMIT 1
");

$stmt->bind_param("ii", $id_pesanan, $id_user);
$stmt->execute();

$data_retur = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* =====================================================
   AMBIL DETAIL PRODUK RETUR SEBELUMNYA
===================================================== */
$detail_retur_lama = [];
$total_retur_lama = 0;

if ($data_retur) {

    $stmt = $conn->prepare("
        SELECT
            dr.id_detail_retur,
            dr.id_detail,
            dr.jumlah_retur,
            dr.harga_satuan,
            dr.subtotal,
            b.nama_barang
        FROM detail_retur dr
        INNER JOIN detail_pesanan dp
            ON dr.id_detail = dp.id_detail
        LEFT JOIN barang b
            ON dp.id_barang = b.id_barang
        WHERE dr.id_retur = ?
        ORDER BY dr.id_detail_retur ASC
    ");

    $id_retur_lama = (int) $data_retur['id_retur'];

    $stmt->bind_param("i", $id_retur_lama);
    $stmt->execute();

    $result_retur_lama = $stmt->get_result();

    while ($row = $result_retur_lama->fetch_assoc()) {
        $detail_retur_lama[] = $row;
        $total_retur_lama += (float) $row['subtotal'];
    }

    $stmt->close();
}

$boleh_retur = (
    $data_pesanan['status'] === 'dikirim' &&
    !$data_retur
);

$status_label = [
    'menunggu'  => 'Menunggu pemeriksaan kasir',
    'disetujui' => 'Pengajuan disetujui',
    'diproses'  => 'Retur sedang diproses',
    'ditolak'   => 'Pengajuan ditolak',
    'selesai'   => 'Retur selesai'
];

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ajukan Retur - Toko Malaya</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f7fb;
    color: #263445;
}

.container {
    max-width: 950px;
    margin: 35px auto;
    padding: 0 18px;
}

.header {
    margin-bottom: 22px;
}

.header h2 {
    color: #1677d2;
    margin-bottom: 7px;
}

.header p {
    color: #6b7280;
    font-size: 14px;
}

.card {
    background: #fff;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 20px;
    box-shadow: 0 3px 14px rgba(0,0,0,.05);
}

.card h3 {
    font-size: 17px;
    margin-bottom: 17px;
    color: #263445;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 14px;
}

.info-item small {
    display: block;
    color: #777;
    margin-bottom: 5px;
}

.info-item strong {
    font-size: 14px;
}

.product {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 0;
    border-bottom: 1px solid #eee;
}

.product:last-child {
    border-bottom: none;
}

.product img {
    width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 8px;
    background: #f1f1f1;
}

.product-info {
    flex: 1;
    min-width: 0;
    font-size: 14px;
}

.product-info small {
    display: block;
    color: #777;
    margin-top: 5px;
    line-height: 1.5;
}

.form-group {
    margin-bottom: 17px;
}

.form-group > label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d8dee8;
    border-radius: 7px;
    font-size: 14px;
    outline: none;
    background: #fff;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: #1677d2;
}

.form-group textarea {
    min-height: 100px;
    resize: vertical;
}

.radio-option {
    display: flex;
    gap: 12px;
    border: 1px solid #dce3ec;
    border-radius: 9px;
    padding: 15px;
    margin-bottom: 10px;
    cursor: pointer;
}

.radio-option:has(input:checked) {
    border-color: #1677d2;
    background: #f0f7ff;
}

.radio-option input {
    width: 18px;
    height: 18px;
    margin-top: 3px;
    accent-color: #1677d2;
}

.radio-option strong {
    display: block;
    margin-bottom: 5px;
}

.radio-option small {
    color: #6b7280;
    line-height: 1.5;
}

.hidden {
    display: none !important;
}

.alert {
    padding: 13px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 14px;
}

.alert.error {
    background: #feecec;
    color: #b42318;
}

.alert.success {
    background: #e8f7ee;
    color: #187443;
}

.status-box {
    border-radius: 9px;
    padding: 17px;
    background: #f0f7ff;
    border: 1px solid #cfe5ff;
    margin-bottom: 18px;
}

.status-box strong {
    display: block;
    margin-bottom: 7px;
    color: #1677d2;
}

.status-box p {
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 5px;
}

.status-box img {
    max-width: 220px;
    max-height: 220px;
    display: block;
    margin-top: 12px;
    border-radius: 8px;
}

.return-product {
    border: 1px solid #e1e7ef;
    border-radius: 9px;
    padding: 13px;
    margin-bottom: 12px;
}

.return-product.selected {
    border-color: #1677d2;
    background: #f5faff;
}

.return-product-top {
    display: flex;
    align-items: center;
    gap: 12px;
}

.return-product-top img {
    width: 58px;
    height: 58px;
    border-radius: 8px;
    object-fit: cover;
    background: #f1f1f1;
}

.return-product-info {
    flex: 1;
    min-width: 0;
}

.return-product-info strong {
    display: block;
    font-size: 14px;
}

.return-product-info small {
    display: block;
    color: #6b7280;
    font-size: 12px;
    margin-top: 5px;
}

.checkbox-product {
    width: 19px;
    height: 19px;
    accent-color: #1677d2;
    cursor: pointer;
    flex-shrink: 0;
}

.quantity-area {
    display: none;
    margin-top: 13px;
    padding-top: 12px;
    border-top: 1px solid #dce8f5;
}

.return-product.selected .quantity-area {
    display: block;
}

.quantity-area label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 7px;
}

.quantity-control {
    display: flex;
    align-items: center;
    gap: 12px;
}

.quantity-control input {
    width: 100px;
    padding: 9px;
    border: 1px solid #d8dee8;
    border-radius: 7px;
    font-size: 14px;
}

.quantity-control small {
    color: #6b7280;
}

.return-subtotal {
    margin-top: 9px;
    font-size: 13px;
    color: #1677d2;
    font-weight: 600;
}

.total-box {
    background: #f0f7ff;
    border: 1px solid #cfe5ff;
    border-radius: 9px;
    padding: 15px;
    margin-top: 15px;
}

.total-box .total-label {
    color: #5c6b7c;
    font-size: 13px;
    margin-bottom: 6px;
}

.total-box strong {
    font-size: 20px;
    color: #1677d2;
}

.btn {
    display: inline-block;
    border: none;
    border-radius: 7px;
    padding: 12px 19px;
    background: #1677d2;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.btn:hover {
    background: #0e65b8;
}

.btn:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.btn-back {
    background: #687586;
    margin-right: 8px;
}

.btn-back:hover {
    background: #505d6c;
}

.note {
    background: #fff8e6;
    border: 1px solid #f4dfaa;
    padding: 13px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.6;
    color: #805b12;
    margin-bottom: 18px;
}

.empty-product {
    color: #777;
    font-size: 14px;
    padding: 10px 0;
}

@media(max-width:600px) {
    .container {
        margin-top: 22px;
    }

    .card {
        padding: 17px;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

    .btn {
        width: 100%;
        text-align: center;
        margin: 5px 0;
    }

    .return-product-top img {
        width: 50px;
        height: 50px;
    }
}
</style>
</head>

<body>

<div class="container">

    <div class="header">
        <h2>Pengajuan Retur</h2>
        <p>Ajukan pengembalian barang atau uang untuk pesanan Anda.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= e($jenis_pesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3>Informasi Pesanan</h3>

        <div class="info-grid">
            <div class="info-item">
                <small>Nomor Pesanan</small>
                <strong>#<?= e($data_pesanan['id_pesanan']) ?></strong>
            </div>

            <div class="info-item">
                <small>Tanggal Pesanan</small>
                <strong>
                    <?= e(date('d-m-Y H:i', strtotime($data_pesanan['tanggal_pesanan']))) ?>
                </strong>
            </div>

            <div class="info-item">
                <small>Total Pesanan</small>
                <strong><?= rupiah($data_pesanan['total_harga']) ?></strong>
            </div>

            <div class="info-item">
                <small>Status Pesanan</small>
                <strong><?= e(ucfirst($data_pesanan['status'])) ?></strong>
            </div>
        </div>
    </div>

    <?php if ($data_retur): ?>

        <div class="card">
            <h3>Informasi Pengajuan Retur</h3>

            <div class="status-box">
                <strong>
                    <?= e($status_label[$data_retur['status']] ?? $data_retur['status']) ?>
                </strong>

                <p>
                    Jenis retur:
                    <b>
                        <?= $data_retur['jenis_retur'] === 'uang'
                            ? 'Retur Uang'
                            : 'Retur Barang' ?>
                    </b>
                </p>

                <p>Alasan: <?= e($data_retur['alasan']) ?></p>

                <?php if (!empty($data_retur['keterangan'])): ?>
                    <p>Keterangan: <?= nl2br(e($data_retur['keterangan'])) ?></p>
                <?php endif; ?>

                <?php if ($data_retur['jenis_retur'] === 'uang'): ?>
                    <p>
                        Metode:
                        <?= e(strtoupper(str_replace(
                            '_',
                            ' ',
                            $data_retur['metode_pengembalian'] ?? '-'
                        ))) ?>
                    </p>

                    <?php if (!empty($data_retur['nama_bank'])): ?>
                        <p>Bank: <?= e($data_retur['nama_bank']) ?></p>
                    <?php endif; ?>

                    <p>Nomor tujuan: <?= e($data_retur['nomor_pengembalian']) ?></p>
                    <p>Nama pemilik: <?= e($data_retur['nama_pemilik']) ?></p>
                <?php endif; ?>

                <?php if (!empty($detail_retur_lama)): ?>
                    <hr style="border:none;border-top:1px solid #d8e5f3;margin:15px 0">

                    <b>Produk yang diajukan untuk retur:</b>

                    <?php foreach ($detail_retur_lama as $item): ?>
                        <p style="margin-top:9px">
                            <?= e($item['nama_barang'] ?? 'Barang tidak ditemukan') ?>
                            <br>
                            Jumlah: <?= e($item['jumlah_retur']) ?>
                            × <?= rupiah($item['harga_satuan']) ?>
                            = <b><?= rupiah($item['subtotal']) ?></b>
                        </p>
                    <?php endforeach; ?>

                    <p style="margin-top:12px">
                        <b>Total nilai produk retur: <?= rupiah($total_retur_lama) ?></b>
                    </p>
                <?php endif; ?>

                <?php
                $url_bukti = url_bukti_retur($data_retur['bukti_retur'] ?? '');
                ?>

                <?php if ($url_bukti !== ''): ?>
                    <p style="margin-top:12px"><b>Foto bukti:</b></p>
                    <a href="<?= e($url_bukti) ?>" target="_blank" rel="noopener noreferrer">
                        <img src="<?= e($url_bukti) ?>" alt="Bukti retur">
                    </a>
                <?php endif; ?>

                <?php if (!empty($data_retur['catatan_kasir'])): ?>
                    <p style="margin-top:12px">
                        <b>Catatan kasir:</b><br>
                        <?= nl2br(e($data_retur['catatan_kasir'])) ?>
                    </p>
                <?php endif; ?>
            </div>

            <a href="pesanan.php" class="btn btn-back">Kembali ke Pesanan</a>
        </div>

    <?php elseif ($boleh_retur): ?>

        <div class="card">
            <h3>Barang dalam Pesanan</h3>

            <p style="font-size:13px;color:#6b7280;margin-bottom:15px">
                Pilih produk yang ingin diretur. Kamu dapat memilih lebih dari satu produk.
            </p>

            <?php if (count($detail_barang) > 0): ?>

                <?php foreach ($detail_barang as $item): ?>
                    <?php
                    $id_detail_item = (int) $item['id_detail'];
                    $jumlah_dibeli = (int) $item['jumlah'];
                    $harga_item = (float) $item['harga'];
                    ?>

                    <div class="return-product" id="product-<?= $id_detail_item ?>">

                        <div class="return-product-top">

                            <input
                                type="checkbox"
                                class="checkbox-product"
                                name="produk_retur[]"
                                value="<?= $id_detail_item ?>"
                                form="formRetur"
                                onchange="toggleProduk(this)"
                                aria-label="Pilih <?= e($item['nama_barang'] ?? 'barang') ?>"
                            >

                            <img
                                src="<?= e(url_gambar_produk($item['gambar'] ?? '')) ?>"
                                alt="<?= e($item['nama_barang'] ?? 'Barang') ?>"
                                onerror="this.style.display='none'"
                            >

                            <div class="return-product-info">
                                <strong>
                                    <?= e($item['nama_barang'] ?? 'Barang tidak ditemukan') ?>
                                </strong>

                                <small>
                                    Dibeli: <?= $jumlah_dibeli ?>
                                    | Harga satuan: <?= rupiah($harga_item) ?>
                                </small>

                                <small>
                                    Subtotal pembelian: <?= rupiah($item['subtotal']) ?>
                                </small>
                            </div>
                        </div>

                        <div class="quantity-area">

                            <label for="jumlah-<?= $id_detail_item ?>">
                                Jumlah yang ingin diretur
                            </label>

                            <div class="quantity-control">
                                <input
                                    type="number"
                                    id="jumlah-<?= $id_detail_item ?>"
                                    name="jumlah_retur[<?= $id_detail_item ?>]"
                                    form="formRetur"
                                    value="1"
                                    min="1"
                                    max="<?= $jumlah_dibeli ?>"
                                    step="1"
                                    disabled
                                    data-harga="<?= e($harga_item) ?>"
                                    oninput="hitungTotalRetur()"
                                >

                                <small>
                                    Maksimal <?= $jumlah_dibeli ?> buah
                                </small>
                            </div>

                            <div class="return-subtotal">
                                Nilai retur:
                                <span class="subtotal-item">
                                    <?= rupiah($harga_item) ?>
                                </span>
                            </div>

                        </div>
                    </div>

                <?php endforeach; ?>

            <?php else: ?>
                <p class="empty-product">Detail barang tidak ditemukan.</p>
            <?php endif; ?>

            <div class="total-box">
                <div class="total-label">Total nilai produk yang dipilih</div>
                <strong id="totalRetur">Rp 0</strong>
                <p style="font-size:12px;color:#6b7280;margin-top:6px">
                    Nilai dihitung berdasarkan harga pembelian dan jumlah produk yang dipilih.
                </p>
            </div>
        </div>

        <div class="card">
            <h3>Formulir Pengajuan Retur</h3>

            <div class="note">
                Pilih jenis penyelesaian retur yang Anda inginkan.
                Pengajuan akan diperiksa terlebih dahulu oleh kasir.
                Pastikan produk dan jumlah retur sudah benar.
            </div>

            <form
                id="formRetur"
                method="POST"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrf_token) ?>"
                >

                <div class="form-group">
                    <label>Jenis Retur</label>

                    <label class="radio-option">
                        <input
                            type="radio"
                            name="jenis_retur"
                            value="barang"
                            checked
                            onchange="aturFormRetur()"
                        >

                        <span>
                            <strong>Retur Barang</strong>
                            <small>
                                Saya ingin mendapatkan barang pengganti
                                dengan barang baru.
                            </small>
                        </span>
                    </label>

                    <label class="radio-option">
                        <input
                            type="radio"
                            name="jenis_retur"
                            value="uang"
                            onchange="aturFormRetur()"
                        >

                        <span>
                            <strong>Retur Uang (Refund)</strong>
                            <small>
                                Saya ingin uang dikembalikan melalui GoPay,
                                DANA, atau transfer bank.
                            </small>
                        </span>
                    </label>
                </div>

                <div id="formUang" class="hidden">

                    <div class="form-group">
                        <label>Metode Pengembalian Uang</label>

                        <select
                            name="metode_pengembalian"
                            id="metode_pengembalian"
                            onchange="aturMetode()"
                            disabled
                        >
                            <option value="">-- Pilih Metode --</option>
                            <option value="gopay">GoPay</option>
                            <option value="dana">DANA</option>
                            <option value="transfer_bank">Transfer Bank</option>
                        </select>
                    </div>

                    <div class="form-group hidden" id="bankGroup">
                        <label>Nama Bank</label>
                        <input
                            type="text"
                            name="nama_bank"
                            id="nama_bank"
                            placeholder="Contoh: BCA, BRI, BNI, Mandiri"
                            maxlength="100"
                            disabled
                        >
                    </div>

                    <div class="form-group">
                        <label id="labelNomor">
                            Nomor Telepon / Nomor Rekening
                        </label>

                        <input
                            type="text"
                            name="nomor_pengembalian"
                            id="nomor_pengembalian"
                            placeholder="Masukkan nomor tujuan"
                            maxlength="50"
                            disabled
                        >
                    </div>

                    <div class="form-group">
                        <label>Nama Pemilik Akun / Rekening</label>

                        <input
                            type="text"
                            name="nama_pemilik"
                            id="nama_pemilik"
                            placeholder="Masukkan nama pemilik"
                            maxlength="100"
                            disabled
                        >
                    </div>

                </div>

                <div class="form-group">
                    <label>Alasan Retur</label>

                    <select name="alasan" required>
                        <option value="">-- Pilih Alasan --</option>
                        <option value="Barang rusak">Barang rusak</option>
                        <option value="Barang tidak sesuai">Barang tidak sesuai</option>
                        <option value="Barang kurang">Barang kurang</option>
                        <option value="Barang cacat">Barang cacat</option>
                        <option value="Kesalahan pengiriman">Kesalahan pengiriman</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Keterangan</label>

                    <textarea
                        name="keterangan"
                        maxlength="5000"
                        placeholder="Jelaskan alasan dan kondisi barang yang ingin diretur..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label>Foto Bukti Retur</label>

                    <input
                        type="file"
                        name="bukti_retur"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        required
                    >

                    <small style="display:block;color:#777;margin-top:7px">
                        Format JPG, JPEG, PNG, atau WEBP. Maksimal 2 MB.
                    </small>
                </div>

                <div class="note">
                    Pastikan nomor GoPay, DANA, atau rekening yang dimasukkan
                    sudah benar. Toko akan menggunakan informasi tersebut
                    untuk proses pengembalian uang.
                </div>

                <a href="pesanan.php" class="btn btn-back">Kembali</a>

                <button
                    type="submit"
                    name="ajukan_retur"
                    value="1"
                    class="btn"
                    <?= count($detail_barang) === 0 ? 'disabled' : '' ?>
                >
                    Kirim Pengajuan Retur
                </button>

            </form>
        </div>

    <?php else: ?>

        <div class="card">
            <div class="status-box">
                <strong>Retur tidak dapat diajukan</strong>
                <p>
                    Pengajuan retur hanya dapat dilakukan ketika pesanan
                    berstatus dikirim dan belum pernah diajukan retur.
                </p>
            </div>

            <a href="pesanan.php" class="btn btn-back">Kembali ke Pesanan</a>
        </div>

    <?php endif; ?>

</div>

<script>
function formatRupiah(angka) {
    return 'Rp ' + Math.round(angka).toLocaleString('id-ID');
}

/* =====================================================
   PILIH PRODUK RETUR
===================================================== */
function toggleProduk(checkbox) {
    const card = checkbox.closest('.return-product');
    const inputJumlah = card.querySelector('input[type="number"]');

    if (checkbox.checked) {
        card.classList.add('selected');
        inputJumlah.disabled = false;
    } else {
        card.classList.remove('selected');
        inputJumlah.disabled = true;
    }

    hitungTotalRetur();
}

/* =====================================================
   HITUNG NILAI RETUR
===================================================== */
function hitungTotalRetur() {
    let total = 0;

    document.querySelectorAll('.return-product').forEach(function(card) {

        const checkbox = card.querySelector('.checkbox-product');
        const inputJumlah = card.querySelector('input[type="number"]');

        if (!checkbox || !inputJumlah || !checkbox.checked) {
            return;
        }

        const harga = parseFloat(inputJumlah.dataset.harga) || 0;
        const maksimal = parseInt(inputJumlah.max, 10) || 1;

        let jumlah = parseInt(inputJumlah.value, 10);

        if (isNaN(jumlah) || jumlah < 1) {
            jumlah = 1;
        }

        if (jumlah > maksimal) {
            jumlah = maksimal;
        }

        const subtotal = harga * jumlah;

        card.querySelector('.subtotal-item').textContent =
            formatRupiah(subtotal);

        total += subtotal;
    });

    document.getElementById('totalRetur').textContent =
        formatRupiah(total);
}

/* =====================================================
   FORM RETUR UANG
===================================================== */
function aturFormRetur() {
    const pilihan = document.querySelector(
        'input[name="jenis_retur"]:checked'
    );

    const jenis = pilihan ? pilihan.value : 'barang';

    const formUang = document.getElementById('formUang');
    const metode = document.getElementById('metode_pengembalian');
    const nomor = document.getElementById('nomor_pengembalian');
    const nama = document.getElementById('nama_pemilik');

    const aktif = jenis === 'uang';

    formUang.classList.toggle('hidden', !aktif);

    metode.disabled = !aktif;
    nomor.disabled = !aktif;
    nama.disabled = !aktif;

    metode.required = aktif;
    nomor.required = aktif;
    nama.required = aktif;

    aturMetode();
}

function aturMetode() {
    const metode = document.getElementById('metode_pengembalian').value;

    const bankGroup = document.getElementById('bankGroup');
    const bank = document.getElementById('nama_bank');
    const labelNomor = document.getElementById('labelNomor');
    const nomor = document.getElementById('nomor_pengembalian');

    const jenis = document.querySelector(
        'input[name="jenis_retur"]:checked'
    )?.value;

    const aktif = jenis === 'uang';
    const transferBank = aktif && metode === 'transfer_bank';

    bankGroup.classList.toggle('hidden', !transferBank);

    bank.disabled = !transferBank;
    bank.required = transferBank;

    if (transferBank) {
        labelNomor.textContent = 'Nomor Rekening';
        nomor.placeholder = 'Masukkan nomor rekening';
    } else if (metode === 'gopay') {
        labelNomor.textContent = 'Nomor Telepon GoPay';
        nomor.placeholder = 'Masukkan nomor telepon GoPay';
    } else if (metode === 'dana') {
        labelNomor.textContent = 'Nomor Telepon DANA';
        nomor.placeholder = 'Masukkan nomor telepon DANA';
    } else {
        labelNomor.textContent = 'Nomor Telepon / Nomor Rekening';
        nomor.placeholder = 'Masukkan nomor tujuan';
    }
}

/* =====================================================
   VALIDASI SEBELUM SUBMIT
===================================================== */
document.getElementById('formRetur')?.addEventListener('submit', function(event) {

    const produkDipilih = document.querySelectorAll(
        '.checkbox-product:checked'
    );

    if (produkDipilih.length === 0) {
        event.preventDefault();
        alert('Pilih minimal satu produk yang ingin diretur.');
        return;
    }

    for (const checkbox of produkDipilih) {

        const card = checkbox.closest('.return-product');
        const inputJumlah = card.querySelector('input[type="number"]');

        const jumlah = parseInt(inputJumlah.value, 10);
        const maksimal = parseInt(inputJumlah.max, 10);

        if (
            isNaN(jumlah) ||
            jumlah < 1 ||
            jumlah > maksimal
        ) {
            event.preventDefault();
            alert('Periksa kembali jumlah produk yang ingin diretur.');
            inputJumlah.focus();
            return;
        }
    }
});

aturFormRetur();
hitungTotalRetur();
</script>

</body>
</html>
