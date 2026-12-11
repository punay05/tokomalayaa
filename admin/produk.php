
<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';

// =========================================================
// IDENTITAS TOKO DARI PENGATURAN TOKO
// =========================================================
require_once __DIR__ . '/../config/pengaturan_toko.php';
$pengaturanToko = ambilPengaturanToko($conn);
$namaToko = trim((string)($pengaturanToko['nama_toko'] ?? '')) ?: 'Toko Malaya';
$logoToko = trim((string)($pengaturanToko['logo'] ?? ''));
$faviconToko = trim((string)($pengaturanToko['favicon'] ?? ''));
$taglineToko = trim((string)($pengaturanToko['tagline'] ?? ''));
$deskripsiToko = trim((string)($pengaturanToko['deskripsi'] ?? ''));
$alamatToko = trim((string)($pengaturanToko['alamat'] ?? ''));
$teleponToko = trim((string)($pengaturanToko['telepon'] ?? ''));
$emailToko = trim((string)($pengaturanToko['email'] ?? ''));
$whatsappToko = trim((string)($pengaturanToko['whatsapp'] ?? ''));
$logoToko = $logoToko !== '' ? $logoToko : '../assets/SembakoKu (3).png';
$faviconToko = $faviconToko !== '' ? $faviconToko : '../assets/SembakoKu (3).png';
if ($logoToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $logoToko)) {
    $logoToko = '../' . ltrim($logoToko, '/');
}
if ($faviconToko !== '' && !preg_match('~^(?:https?:)?//|^/|^\.\./~i', $faviconToko)) {
    $faviconToko = '../' . ltrim($faviconToko, '/');
}


date_default_timezone_set('Asia/Jakarta');

// =========================================================
// AUTH
// =========================================================
if (!isset($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Admin';
$inisial_user = strtoupper(substr($nama_user, 0, 1));

// =========================================================
// HELPER
// =========================================================
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function buatBarcode($id): string
{
    return 'TM' . str_pad((string)$id, 8, '0', STR_PAD_LEFT);
}

function barcodeTersedia($conn, $barcode, $id_barang = 0): bool
{
    $sql = "SELECT id_barang FROM barang WHERE barcode = ?";

    if ($id_barang > 0) {
        $sql .= " AND id_barang != ?";
    }

    $sql .= " LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return false;
    }

    if ($id_barang > 0) {
        mysqli_stmt_bind_param($stmt, "si", $barcode, $id_barang);
    } else {
        mysqli_stmt_bind_param($stmt, "s", $barcode);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $tersedia = !$result || mysqli_num_rows($result) === 0;

    mysqli_stmt_close($stmt);
    return $tersedia;
}

function kategoriTersedia($conn, int $id): bool
{
    if ($id <= 0) {
        return false;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_kategori FROM kategori WHERE id_kategori = ? LIMIT 1"
    );

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $tersedia = $result && mysqli_num_rows($result) > 0;

    mysqli_stmt_close($stmt);
    return $tersedia;
}

// Lengkapi barcode produk lama yang masih kosong.
function lengkapiBarcodeProduk($conn): void
{
    $result = mysqli_query(
        $conn,
        "SELECT id_barang FROM barang
         WHERE barcode IS NULL OR TRIM(barcode) = ''
         ORDER BY id_barang ASC"
    );

    if (!$result) {
        return;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $id = (int)$row['id_barang'];
        $barcode = buatBarcode($id);

        if (!barcodeTersedia($conn, $barcode)) {
            $barcode .= 'X' . $id;
        }

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE barang SET barcode = ?
             WHERE id_barang = ?
             AND (barcode IS NULL OR TRIM(barcode) = '')"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "si", $barcode, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }
}

// =========================================================
// UPLOAD GAMBAR AMAN
// =========================================================
$upload_dir = __DIR__ . '/../uploads/';
$upload_url = '../uploads/';

if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        die('Folder uploads tidak dapat dibuat. Periksa izin folder.');
    }
}

// Buat aturan Apache untuk mencegah file script dieksekusi.
$htaccess_path = $upload_dir . '.htaccess';

if (!file_exists($htaccess_path)) {
    $aturan_upload = <<<'HTACCESS'
Options -Indexes
<FilesMatch "\.(?i:php[0-9]?|phtml|phar|cgi|pl|asp|aspx|jsp|sh)$">
    Require all denied
</FilesMatch>
HTACCESS;

    @file_put_contents($htaccess_path, $aturan_upload);
}

function uploadGambar(string $field, string $upload_dir, &$error): ?string
{
    if (
        !isset($_FILES[$field]) ||
        !is_array($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    $file = $_FILES[$field];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Gagal mengupload gambar.";
        return null;
    }

    if (
        empty($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        $error = "File upload tidak valid.";
        return null;
    }

    $size = (int)$file['size'];

    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        $error = "Ukuran gambar harus lebih dari 0 dan maksimal 5 MB.";
        return null;
    }

    // Periksa MIME berdasarkan isi file, bukan nama file dari browser.
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        $error = "Format gambar harus JPG, JPEG, PNG, atau WEBP.";
        return null;
    }

    // Pastikan file benar-benar dapat dikenali sebagai gambar.
    $image_info = @getimagesize($file['tmp_name']);

    if (
        $image_info === false ||
        !isset($image_info['mime']) ||
        $image_info['mime'] !== $mime
    ) {
        $error = "File yang diupload bukan gambar yang valid.";
        return null;
    }

    if (
        $image_info[0] <= 0 ||
        $image_info[1] <= 0 ||
        $image_info[0] > 10000 ||
        $image_info[1] > 10000
    ) {
        $error = "Dimensi gambar tidak valid atau terlalu besar.";
        return null;
    }

    // Ekstensi ditentukan berdasarkan MIME sebenarnya.
    $ext = $allowed[$mime];

    try {
        $new_name = 'produk_' . bin2hex(random_bytes(16)) . '.' . $ext;
    } catch (Throwable $e) {
        $error = "Gagal membuat nama file gambar.";
        return null;
    }

    $destination = $upload_dir . $new_name;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = "Gambar gagal disimpan.";
        return null;
    }

    @chmod($destination, 0644);

    return $new_name;
}

function hapusGambarLokal(string $upload_dir, $filename): void
{
    $filename = basename((string)$filename);

    if ($filename === '') {
        return;
    }

    $path = $upload_dir . $filename;

    if (is_file($path)) {
        @unlink($path);
    }
}

// =========================================================
// PESAN
// =========================================================
$success = '';
$error = '';

// =========================================================
// PROSES POST + VALIDASI CSRF
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $error = "Sesi keamanan tidak valid atau telah kedaluwarsa. Muat ulang halaman, lalu coba kembali.";
    } else {

        $action = $_POST['action'] ?? '';

        // -------------------------------------------------
        // TAMBAH PRODUK
        // -------------------------------------------------
        if ($action === 'tambah') {

            $kode = trim($_POST['kode_barang'] ?? '');
            $barcode = trim($_POST['barcode'] ?? '');
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);
            $beli_raw = $_POST['harga_beli'] ?? '0';
            $jual_raw = $_POST['harga_jual'] ?? '0';
            $stok_raw = $_POST['stok'] ?? '0';
            $minimum_raw = $_POST['stok_minimum'] ?? '5';
            $satuan = trim($_POST['satuan'] ?? '');

            if (
                !is_numeric($beli_raw) ||
                !is_numeric($jual_raw) ||
                !is_numeric($stok_raw) ||
                !is_numeric($minimum_raw)
            ) {
                $error = "Harga dan stok harus berupa angka.";
            } else {
                $beli = (float)$beli_raw;
                $jual = (float)$jual_raw;
                $stok = (int)$stok_raw;
                $minimum = (int)$minimum_raw;
            }

            if (
                $error === '' &&
                (
                    $kode === '' ||
                    $nama === '' ||
                    $kategori <= 0 ||
                    $satuan === '' ||
                    $beli < 0 ||
                    $jual < 0 ||
                    $stok < 0 ||
                    $minimum < 0 ||
                    $stok != (float)$stok_raw ||
                    $minimum != (float)$minimum_raw
                )
            ) {
                $error = "Data produk belum lengkap atau tidak valid.";
            }

            if ($error === '' && !kategoriTersedia($conn, $kategori)) {
                $error = "Kategori yang dipilih tidak ditemukan.";
            }

            // Cek kode barang.
            if ($error === '') {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_barang FROM barang WHERE kode_barang = ? LIMIT 1"
                );

                if (!$stmt) {
                    $error = "Gagal memeriksa kode barang.";
                } else {
                    mysqli_stmt_bind_param($stmt, "s", $kode);
                    mysqli_stmt_execute($stmt);

                    $result = mysqli_stmt_get_result($stmt);

                    if ($result && mysqli_num_rows($result) > 0) {
                        $error = "Kode barang sudah digunakan.";
                    }

                    mysqli_stmt_close($stmt);
                }
            }

            // Cek barcode jika diisi.
            if ($error === '' && $barcode !== '') {
                if (!barcodeTersedia($conn, $barcode)) {
                    $error = "Barcode tersebut sudah digunakan produk lain.";
                }
            }

            $gambar = null;

            if ($error === '') {
                $gambar = uploadGambar('gambar', $upload_dir, $error);
            }

            if ($error === '') {
                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO barang
                    (
                        kode_barang, barcode, nama_barang, gambar,
                        id_kategori, harga_beli, harga_jual,
                        stok, satuan, stok_minimum
                    )
                    VALUES (?, NULLIF(?, ''), ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                if (!$stmt) {
                    $error = "Gagal menyiapkan penyimpanan produk.";
                } else {
                    mysqli_stmt_bind_param(
                        $stmt,
                        "ssssiddisi",
                        $kode,
                        $barcode,
                        $nama,
                        $gambar,
                        $kategori,
                        $beli,
                        $jual,
                        $stok,
                        $satuan,
                        $minimum
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        $id_baru = (int)mysqli_insert_id($conn);

                        if ($barcode === '') {
                            $barcode_baru = buatBarcode($id_baru);

                            if (!barcodeTersedia($conn, $barcode_baru)) {
                                $barcode_baru .= 'X' . $id_baru;
                            }

                            $update = mysqli_prepare(
                                $conn,
                                "UPDATE barang SET barcode = ? WHERE id_barang = ?"
                            );

                            if ($update) {
                                mysqli_stmt_bind_param(
                                    $update,
                                    "si",
                                    $barcode_baru,
                                    $id_baru
                                );

                                mysqli_stmt_execute($update);
                                mysqli_stmt_close($update);
                            }

                            $barcode = $barcode_baru;
                        }

                        $success = "Produk berhasil ditambahkan. Barcode: " . $barcode;
                    } else {
                        $error = "Produk gagal ditambahkan. Periksa kembali data.";
                        hapusGambarLokal($upload_dir, $gambar);
                    }

                    mysqli_stmt_close($stmt);
                }
            }
        }

        // -------------------------------------------------
        // EDIT PRODUK
        // -------------------------------------------------
        elseif ($action === 'edit') {

            $id = (int)($_POST['id_barang'] ?? 0);
            $kode = trim($_POST['kode_barang'] ?? '');
            $nama = trim($_POST['nama_barang'] ?? '');
            $kategori = (int)($_POST['id_kategori'] ?? 0);
            $beli_raw = $_POST['harga_beli'] ?? '0';
            $jual_raw = $_POST['harga_jual'] ?? '0';
            $stok_raw = $_POST['stok'] ?? '0';
            $minimum_raw = $_POST['stok_minimum'] ?? '5';
            $satuan = trim($_POST['satuan'] ?? '');

            if (
                !is_numeric($beli_raw) ||
                !is_numeric($jual_raw) ||
                !is_numeric($stok_raw) ||
                !is_numeric($minimum_raw)
            ) {
                $error = "Harga dan stok harus berupa angka.";
            } else {
                $beli = (float)$beli_raw;
                $jual = (float)$jual_raw;
                $stok = (int)$stok_raw;
                $minimum = (int)$minimum_raw;
            }

            if (
                $error === '' &&
                (
                    $id <= 0 ||
                    $kode === '' ||
                    $nama === '' ||
                    $kategori <= 0 ||
                    $satuan === '' ||
                    $beli < 0 ||
                    $jual < 0 ||
                    $stok < 0 ||
                    $minimum < 0 ||
                    $stok != (float)$stok_raw ||
                    $minimum != (float)$minimum_raw
                )
            ) {
                $error = "Data produk belum lengkap atau tidak valid.";
            }

            if ($error === '' && !kategoriTersedia($conn, $kategori)) {
                $error = "Kategori yang dipilih tidak ditemukan.";
            }

            // Cek kode barang.
            if ($error === '') {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT id_barang FROM barang
                     WHERE kode_barang = ? AND id_barang != ? LIMIT 1"
                );

                if (!$stmt) {
                    $error = "Gagal memeriksa kode barang.";
                } else {
                    mysqli_stmt_bind_param($stmt, "si", $kode, $id);
                    mysqli_stmt_execute($stmt);

                    $result = mysqli_stmt_get_result($stmt);

                    if ($result && mysqli_num_rows($result) > 0) {
                        $error = "Kode barang sudah digunakan produk lain.";
                    }

                    mysqli_stmt_close($stmt);
                }
            }

            // Ambil data produk dan gambar lama.
            $gambar_lama = null;

            if ($error === '') {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT gambar FROM barang WHERE id_barang = ? LIMIT 1"
                );

                if (!$stmt) {
                    $error = "Gagal mengambil data produk.";
                } else {
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);

                    $result = mysqli_stmt_get_result($stmt);
                    $old = mysqli_fetch_assoc($result);

                    mysqli_stmt_close($stmt);

                    if (!$old) {
                        $error = "Produk tidak ditemukan.";
                    } else {
                        $gambar_lama = $old['gambar'];
                    }
                }
            }

            $gambar_baru = null;

            if ($error === '') {
                $gambar_baru = uploadGambar('gambar', $upload_dir, $error);
            }

            if ($error === '') {

                if ($gambar_baru !== null) {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE barang SET
                            kode_barang = ?,
                            nama_barang = ?,
                            gambar = ?,
                            id_kategori = ?,
                            harga_beli = ?,
                            harga_jual = ?,
                            stok = ?,
                            satuan = ?,
                            stok_minimum = ?
                         WHERE id_barang = ?"
                    );

                    if ($stmt) {
                        mysqli_stmt_bind_param(
                            $stmt,
                            "sssiddisii",
                            $kode,
                            $nama,
                            $gambar_baru,
                            $kategori,
                            $beli,
                            $jual,
                            $stok,
                            $satuan,
                            $minimum,
                            $id
                        );
                    }
                } else {
                    $stmt = mysqli_prepare(
                        $conn,
                        "UPDATE barang SET
                            kode_barang = ?,
                            nama_barang = ?,
                            id_kategori = ?,
                            harga_beli = ?,
                            harga_jual = ?,
                            stok = ?,
                            satuan = ?,
                            stok_minimum = ?
                         WHERE id_barang = ?"
                    );

                    if ($stmt) {
                        mysqli_stmt_bind_param(
                            $stmt,
                            "ssiddisii",
                            $kode,
                            $nama,
                            $kategori,
                            $beli,
                            $jual,
                            $stok,
                            $satuan,
                            $minimum,
                            $id
                        );
                    }
                }

                if (isset($stmt) && $stmt) {
                    if (mysqli_stmt_execute($stmt)) {

                        if ($gambar_baru && $gambar_lama) {
                            hapusGambarLokal($upload_dir, $gambar_lama);
                        }

                        $success = "Produk berhasil diperbarui. Barcode tetap dipertahankan.";
                    } else {
                        $error = "Produk gagal diperbarui.";

                        if ($gambar_baru) {
                            hapusGambarLokal($upload_dir, $gambar_baru);
                        }
                    }

                    mysqli_stmt_close($stmt);
                } else {
                    $error = "Gagal menyiapkan perubahan produk.";

                    if ($gambar_baru) {
                        hapusGambarLokal($upload_dir, $gambar_baru);
                    }
                }
            }
        }

        // -------------------------------------------------
        // HAPUS PRODUK
        // -------------------------------------------------
        elseif ($action === 'hapus') {

            $id = (int)($_POST['id_barang'] ?? 0);

            if ($id <= 0) {
                $error = "ID produk tidak valid.";
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT gambar FROM barang WHERE id_barang = ? LIMIT 1"
                );

                if (!$stmt) {
                    $error = "Gagal mengambil data produk.";
                } else {
                    mysqli_stmt_bind_param($stmt, "i", $id);
                    mysqli_stmt_execute($stmt);

                    $result = mysqli_stmt_get_result($stmt);
                    $data = mysqli_fetch_assoc($result);

                    mysqli_stmt_close($stmt);

                    if (!$data) {
                        $error = "Produk tidak ditemukan.";
                    } else {
                        $stmt = mysqli_prepare(
                            $conn,
                            "DELETE FROM barang WHERE id_barang = ?"
                        );

                        if (!$stmt) {
                            $error = "Gagal menyiapkan penghapusan produk.";
                        } else {
                            mysqli_stmt_bind_param($stmt, "i", $id);

                            if (mysqli_stmt_execute($stmt)) {
                                hapusGambarLokal($upload_dir, $data['gambar']);
                                $success = "Produk berhasil dihapus.";
                            } else {
                                $error = "Produk tidak dapat dihapus karena sudah digunakan dalam transaksi.";
                            }

                            mysqli_stmt_close($stmt);
                        }
                    }
                }
            }
        } else {
            $error = "Aksi tidak dikenali.";
        }
    }
}

// =========================================================
// LENGKAPI BARCODE PRODUK LAMA
// =========================================================
lengkapiBarcodeProduk($conn);

// =========================================================
// KATEGORI
// =========================================================
$kategori_list = [];

$result_kategori = mysqli_query(
    $conn,
    "SELECT id_kategori, nama_kategori
     FROM kategori ORDER BY nama_kategori ASC"
);

if ($result_kategori) {
    while ($row = mysqli_fetch_assoc($result_kategori)) {
        $kategori_list[] = $row;
    }
}

// =========================================================
// FILTER
// =========================================================
$search = trim($_GET['search'] ?? '');
$filter_kategori = (int)($_GET['kategori'] ?? 0);

$where = "
    FROM barang b
    LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== '') {
    $where .= "
        AND (
            b.kode_barang LIKE ?
            OR b.nama_barang LIKE ?
            OR b.barcode LIKE ?
        )
    ";

    $keyword = '%' . $search . '%';
    array_push($params, $keyword, $keyword, $keyword);
    $types .= "sss";
}

if ($filter_kategori > 0) {
    $where .= " AND b.id_kategori = ?";
    $params[] = $filter_kategori;
    $types .= "i";
}

// =========================================================
// STATISTIK
// =========================================================
$total_produk = 0;
$total_stok = 0;
$stok_menipis = 0;

$stmt_stat = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total_produk,
        COALESCE(SUM(b.stok),0) AS total_stok,
        COALESCE(SUM(
            CASE WHEN b.stok <= b.stok_minimum THEN 1 ELSE 0 END
        ),0) AS stok_menipis
     " . $where
);

if ($stmt_stat) {
    if ($params) {
        mysqli_stmt_bind_param($stmt_stat, $types, ...$params);
    }

    mysqli_stmt_execute($stmt_stat);
    $result = mysqli_stmt_get_result($stmt_stat);
    $stat = mysqli_fetch_assoc($result);

    $total_produk = (int)($stat['total_produk'] ?? 0);
    $total_stok = (int)($stat['total_stok'] ?? 0);
    $stok_menipis = (int)($stat['stok_menipis'] ?? 0);

    mysqli_stmt_close($stmt_stat);
}

// =========================================================
// DATA PRODUK
// =========================================================
$produk = [];

$stmt_produk = mysqli_prepare(
    $conn,
    "SELECT
        b.id_barang,
        b.kode_barang,
        b.barcode,
        b.nama_barang,
        b.gambar,
        b.id_kategori,
        b.harga_beli,
        b.harga_jual,
        b.stok,
        b.satuan,
        b.stok_minimum,
        k.nama_kategori
     " . $where . "
     ORDER BY b.id_barang DESC"
);

if ($stmt_produk) {
    if ($params) {
        mysqli_stmt_bind_param($stmt_produk, $types, ...$params);
    }

    mysqli_stmt_execute($stmt_produk);
    $result = mysqli_stmt_get_result($stmt_produk);

    while ($row = mysqli_fetch_assoc($result)) {
        $produk[] = $row;
    }

    mysqli_stmt_close($stmt_produk);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Produk - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f4f7fb;
    color: #1f2937;
}

button, input, select { font-family: inherit; }
a { text-decoration: none; color: inherit; }

/* TOPBAR */
.topbar {
    height: 72px;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 24px;
    position: sticky;
    top: 0;
    z-index: 900;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.menu-button {
    width: 42px;
    height: 42px;
    border: 0;
    border-radius: 10px;
    background: #f1f5f9;
    font-size: 23px;
    cursor: pointer;
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.brand-logo {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: #1677d2;
    overflow: hidden;
}

.brand-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.brand-text {
    display: flex;
    flex-direction: column;
    line-height: 1.2;
}

.brand-text strong { font-size: 17px; color: #111827; }
.brand-text span { font-size: 12px; color: #64748b; margin-top: 3px; }

.top-user {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
}

.top-avatar, .drawer-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.top-user-info {
    display: flex;
    flex-direction: column;
}

.top-user-info strong { font-size: 14px; }
.top-user-info span { font-size: 12px; color: #64748b; margin-top: 2px; }

/* DRAWER ADMIN */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, .45);
    opacity: 0;
    visibility: hidden;
    z-index: 1000;
    transition: .25s;
}

.menu-overlay.show { opacity: 1; visibility: visible; }

.drawer {
    position: fixed;
    top: 0;
    left: 0;
    bottom: 0;
    width: 335px;
    max-width: 86%;
    background: #fff;
    z-index: 1100;
    overflow: hidden;
    transform: translateX(-100%);
    transition: transform .28s ease;
    box-shadow: 8px 0 30px #0f172a20;
    display: flex;
    flex-direction: column;
}

.drawer.show { transform: translateX(0); }

.drawer-header {
    min-height: 75px;
    padding: 14px 22px;
    border-bottom: 1px solid #edf0f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.drawer-brand { display: flex; align-items: center; gap: 10px; }

.drawer-logo {
    width: 43px;
    height: 43px;
    object-fit: contain;
    flex-shrink: 0;
}

.drawer-logo img { width: 100%; height: 100%; object-fit: contain; }

.drawer-brand-text strong {
    display: block;
    color: #173b63;
    font-size: 15px;
}

.drawer-brand-text span {
    display: block;
    margin-top: 3px;
    color: #8998a9;
    font-size: 11px;
}

.drawer-close {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: #f1f5f9;
    font-size: 22px;
    cursor: pointer;
    color: #475569;
    display: flex;
    align-items: center;
    justify-content: center;
}

.drawer-close:hover { background: #e2e8f0; }

.drawer-user {
    margin: 17px 18px 12px;
    padding: 13px;
    border: 1px solid #e9eef5;
    border-radius: 11px;
    display: flex;
    align-items: center;
    gap: 11px;
    background: #fbfcfe;
}

.drawer-avatar { width: 39px; height: 39px; flex-shrink: 0; font-size: 14px; }

.drawer-user-info { display: flex; flex-direction: column; min-width: 0; }

.drawer-user-info strong {
    display: block;
    font-size: 13px;
    color: #29435e;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.drawer-user-info span {
    display: block;
    margin-top: 4px;
    color: #8a99a9;
    font-size: 11px;
}

.drawer-menu { flex: 1; overflow-y: auto; padding: 9px 15px 20px; }

.menu-label {
    padding: 12px 11px 9px;
    color: #9aa8b8;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1px;
}

.menu-link {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    margin-bottom: 4px;
    border-radius: 9px;
    color: #62758a;
    font-size: 13px;
    transition: .2s;
}

.menu-link:hover { color: #0879e8; background: #f0f6ff; }
.menu-link.active { color: #0879e8; background: #e5f1ff; font-weight: bold; }

.menu-icon { width: 19px; min-width: 19px; text-align: center; font-size: 14px; }

.drawer-footer { padding: 12px 15px 17px; border-top: 1px solid #edf0f5; }

.logout-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 12px;
    border-radius: 9px;
    color: #d64b4b;
    font-size: 13px;
}

.logout-link:hover { background: #fff1f2; }

/* KONTEN */
.main { max-width: 1250px; margin: 0 auto; padding: 30px 24px 50px; }

.combined-tabs {
    display: flex;
    gap: 10px;
    margin-bottom: 22px;
    border-bottom: 1px solid #e2e8f0;
    padding-bottom: 10px;
}

.combined-tab {
    padding: 12px 18px;
    border: 1px solid #dbe4ee;
    border-radius: 10px;
    background: #fff;
    color: #475569;
    font-weight: bold;
    cursor: pointer;
}

.combined-tab.active { background: #1677d2; color: #fff; border-color: #1677d2; }
.combined-panel[hidden] { display: none !important; }

.category-frame {
    width: 100%;
    height: calc(100vh - 220px);
    min-height: 720px;
    border: 0;
    border-radius: 12px;
}

.page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.page-title h1 { font-size: 28px; color: #172b4d; }
.page-title p { margin-top: 7px; color: #64748b; font-size: 14px; }

.btn-primary {
    border: 0;
    background: #1677d2;
    color: #fff;
    padding: 11px 17px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
}

.btn-primary:hover, .btn-filter:hover, .btn-save:hover { background: #1266b4; }

.alert { padding: 13px 15px; border-radius: 9px; margin-bottom: 20px; font-size: 13px; }
.alert-success { background: #ecfdf3; border: 1px solid #bbf7d0; color: #166534; }
.alert-error { background: #fff1f2; border: 1px solid #fecdd3; color: #be123c; }

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 22px;
}

.stat-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 13px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    border-radius: 11px;
    background: #e8f3ff;
    color: #1677d2;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.stat-content span { display: block; color: #64748b; font-size: 12px; margin-bottom: 5px; }
.stat-content strong { font-size: 21px; color: #172b4d; }

.filter-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 13px;
    padding: 16px;
    margin-bottom: 18px;
}

.filter-form { display: grid; grid-template-columns: minmax(0, 1fr) 220px auto auto; gap: 10px; }

.input, .select {
    width: 100%;
    height: 42px;
    border: 1px solid #dbe2ea;
    border-radius: 8px;
    padding: 0 12px;
    background: #fff;
    color: #1f2937;
    outline: none;
    font-size: 13px;
}

.input:focus, .select:focus { border-color: #1677d2; box-shadow: 0 0 0 3px #1677d21a; }

.btn-filter {
    height: 42px;
    border: 0;
    border-radius: 8px;
    padding: 0 17px;
    background: #1677d2;
    color: #fff;
    font-weight: bold;
    cursor: pointer;
}

.btn-reset {
    height: 42px;
    padding: 0 15px;
    border: 1px solid #dbe2ea;
    background: #fff;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.table-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 13px; overflow: hidden; }

.table-header {
    padding: 17px 19px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
}

.table-header strong { font-size: 15px; color: #172b4d; }
.table-header span { color: #64748b; font-size: 12px; }

.table-wrapper { width: 100%; overflow-x: auto; }

table { width: 100%; border-collapse: collapse; min-width: 1250px; }
thead { background: #f8fafc; }

th {
    padding: 13px 14px;
    text-align: left;
    color: #64748b;
    font-size: 11px;
    text-transform: uppercase;
    white-space: nowrap;
}

td { padding: 13px 14px; border-top: 1px solid #eef2f7; font-size: 13px; vertical-align: middle; }

.product-info { display: flex; align-items: center; gap: 11px; min-width: 220px; }

.product-image {
    width: 48px;
    height: 48px;
    border-radius: 9px;
    border: 1px solid #e5e7eb;
    object-fit: cover;
    background: #f8fafc;
}

.product-name { display: flex; flex-direction: column; gap: 4px; }
.product-name strong { font-size: 13px; }
.product-name span { color: #94a3b8; font-size: 11px; }

.code, .barcode-text { font-family: Consolas, monospace; font-size: 12px; color: #475569; }
.barcode-text { font-weight: bold; color: #172b4d; white-space: nowrap; }

.category { display: inline-block; padding: 5px 8px; border-radius: 6px; background: #f1f5f9; color: #475569; font-size: 11px; }
.price { font-weight: bold; white-space: nowrap; }
.stock { font-weight: bold; }
.stock.good { color: #15803d; }
.stock.warning { color: #dc2626; }
.stock-badge { margin-left: 5px; padding: 3px 6px; border-radius: 5px; font-size: 9px; background: #fee2e2; color: #b91c1c; }

.action-buttons { display: flex; align-items: center; gap: 6px; }

.btn-action {
    border: 0;
    width: 34px;
    height: 34px;
    border-radius: 7px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-edit { background: #e8f3ff; color: #1677d2; }
.btn-delete { background: #fff1f2; color: #dc3545; }

.btn-print-barcode {
    border: 0;
    background: #e8f3ff;
    color: #1265a7;
    border-radius: 7px;
    padding: 8px 10px;
    font-size: 11px;
    font-weight: bold;
    cursor: pointer;
    white-space: nowrap;
    margin-top: 5px;
}

.empty { padding: 50px 20px; text-align: center; color: #64748b; }

/* MODAL */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: #0f172a8c;
    z-index: 1200;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal-overlay.show { display: flex; }

.modal {
    width: min(680px, 100%);
    max-height: 92vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 20px 60px #0f172a40;
}

.modal-header {
    padding: 18px 20px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.modal-header h2 { font-size: 18px; color: #172b4d; }

.modal-close {
    width: 34px;
    height: 34px;
    border: 0;
    border-radius: 7px;
    background: #f1f5f9;
    cursor: pointer;
    font-size: 19px;
}

.modal-body { padding: 20px; }

.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-group.full { grid-column: 1 / -1; }
.form-group label { font-size: 12px; font-weight: bold; color: #475569; }
.form-help { color: #94a3b8; font-size: 10px; margin-top: 2px; }

.modal-footer {
    padding: 15px 20px;
    border-top: 1px solid #e5e7eb;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

.btn-secondary {
    height: 40px;
    padding: 0 15px;
    border: 1px solid #dbe2ea;
    background: #fff;
    border-radius: 8px;
    cursor: pointer;
}

.btn-save {
    height: 40px;
    padding: 0 17px;
    border: 0;
    background: #1677d2;
    color: #fff;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

.preview-image {
    width: 75px;
    height: 75px;
    border-radius: 9px;
    object-fit: cover;
    border: 1px solid #e5e7eb;
    margin-top: 8px;
}

.barcode-tools { display: flex; gap: 8px; flex-wrap: wrap; }

.btn-scan {
    border: 0;
    background: #1677d2;
    color: #fff;
    border-radius: 8px;
    padding: 10px 13px;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.btn-auto {
    border: 1px solid #1677d2;
    background: #e8f3ff;
    color: #1265a7;
    border-radius: 8px;
    padding: 10px 13px;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

#barcodeReader { width: 100%; max-width: 440px; margin: 15px auto; }
.scan-note { font-size: 12px; color: #64748b; line-height: 1.5; }

/* RESPONSIVE */
@media(max-width: 850px) {
    .stats { grid-template-columns: 1fr 1fr; }
    .filter-form { grid-template-columns: 1fr 1fr; }
    .filter-form .input { grid-column: 1 / -1; }
}

@media(max-width: 650px) {
    .topbar { height: 64px; padding: 0 15px; }
    .brand-text, .top-user-info { display: none; }
    .top-user { border: 0; padding: 4px; }
    .main { padding: 22px 15px 40px; }
    .page-header { flex-direction: column; }
    .page-header .btn-primary { width: 100%; }
    .stats, .filter-form, .form-grid { grid-template-columns: 1fr; }
    .filter-form .input, .form-group.full { grid-column: auto; }
}
</style>
</head>

<body>

<div class="menu-overlay" id="menuOverlay" onclick="closeMenu()"></div>

<!-- DRAWER ADMIN -->
<aside class="drawer" id="drawer">
    <div class="drawer-header">
        <div class="drawer-brand">
            <div class="drawer-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="drawer-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin / Pemilik</span>
            </div>
        </div>
        <button class="drawer-close" type="button" onclick="closeMenu()">×</button>
    </div>

    <div class="drawer-user">
        <div class="drawer-avatar"><?= e($inisial_user) ?></div>
        <div class="drawer-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

    <nav class="drawer-menu">
        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link"><span class="menu-icon">🏠</span>Dashboard</a>
        <a href="produk.php" class="menu-link active"><span class="menu-icon">📦</span>Produk dan Kategori</a>
        <a href="voucher.php" class="menu-link"><span class="menu-icon">🎟️</span>Promo & Voucher</a>
        <a href="pengguna.php" class="menu-link"><span class="menu-icon">👥</span>Pengguna</a>
        <a href="crm_pelanggan.php" class="menu-link"><span class="menu-icon">💙</span>CRM</a>
        <a href="stok.php" class="menu-link"><span class="menu-icon">📦</span>Stok & Supplier</a>
        <a href="pengeluaran.php" class="menu-link"><span class="menu-icon">🧾</span>Pengeluaran</a>
        <a href="laporan.php" class="menu-link"><span class="menu-icon">📊</span>Laporan</a>
        <a href="retur.php" class="menu-link"><span class="menu-icon">↩️</span>Manajemen Retur</a>
        <a href="blog.php" class="menu-link"><span class="menu-icon">📰</span>Blog / Berita</a>

        <div class="menu-label">KEPEGAWAIAN</div>
        <a href="jadwal_karyawan.php" class="menu-link"><span class="menu-icon">🗓️</span>Jadwal Shift Karyawan</a>
        <a href="penggajian.php" class="menu-link"><span class="menu-icon">💰</span>Penggajian Karyawan</a>
        <a href="pengajuan_cuti.php" class="menu-link"><span class="menu-icon">📝</span>Pengajuan Cuti & Izin</a>

        <div class="menu-label">AKUN</div>
        <a href="profil.php" class="menu-link"><span class="menu-icon">👤</span>Profil</a>
        <a href="pengaturan.php" class="menu-link"><span class="menu-icon">⚙️</span>Pengaturan Toko</a>
    </nav>

    <div class="drawer-footer">
        <form action="../auth/logout.php" method="POST" style="margin:0;">
            <?= csrf_field(); ?>
            <button type="submit" class="logout-button">Logout</button>
        </form>
    </div>
</aside>

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-left">
        <button class="menu-button" type="button" onclick="toggleMenu()">☰</button>

        <a href="dashboard.php" class="brand">
            <div class="brand-logo">
                <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Admin</span>
            </div>
        </a>
    </div>

    <div class="top-user">
        <div class="top-avatar"><?= e($inisial_user) ?></div>
        <div class="top-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>
</header>

<main class="main">

    <div class="combined-tabs">
        <button class="combined-tab active" id="tabProduk" onclick="switchCombinedTab('produk')">Produk</button>
        <button class="combined-tab" id="tabKategori" onclick="switchCombinedTab('kategori')">Kategori</button>
    </div>

    <section id="panelProduk">

        <div class="page-header">
            <div class="page-title">
                <h1>Produk</h1>
                <p>Kelola produk, harga, stok, dan barcode <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
            </div>
            <button class="btn-primary" type="button" onclick="openTambahModal()">＋ Tambah Produk</button>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">✓ <?= e($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error">⚠ <?= e($error) ?></div>
        <?php endif; ?>

        <div class="stats">
            <div class="stat-card">
                <div class="stat-icon">📦</div>
                <div class="stat-content">
                    <span>Total Produk</span>
                    <strong><?= number_format($total_produk) ?></strong>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🏷️</div>
                <div class="stat-content">
                    <span>Total Stok</span>
                    <strong><?= number_format($total_stok) ?></strong>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon" style="background:#fff1f2;color:#dc2626">⚠️</div>
                <div class="stat-content">
                    <span>Stok Menipis</span>
                    <strong><?= number_format($stok_menipis) ?></strong>
                </div>
            </div>
        </div>

        <!-- FILTER -->
        <div class="filter-card">
            <form method="GET" class="filter-form">
                <input class="input" name="search"
                    placeholder="Cari nama, kode barang, atau barcode..."
                    value="<?= e($search) ?>">

                <select class="select" name="kategori">
                    <option value="0">Semua Kategori</option>
                    <?php foreach ($kategori_list as $k): ?>
                        <option value="<?= (int)$k['id_kategori'] ?>"
                            <?= $filter_kategori == $k['id_kategori'] ? 'selected' : '' ?>>
                            <?= e($k['nama_kategori']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button class="btn-filter" type="submit">Cari</button>

                <?php if ($search !== '' || $filter_kategori > 0): ?>
                    <a href="produk.php" class="btn-reset">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- TABEL PRODUK -->
        <div class="table-card">
            <div class="table-header">
                <strong>Daftar Produk</strong>
                <span><?= count($produk) ?> produk</span>
            </div>

            <div class="table-wrapper">
                <?php if (!$produk): ?>
                    <div class="empty">
                        📦<br><br>
                        <strong>Produk belum ditemukan</strong>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Produk</th>
                                <th>Barcode</th>
                                <th>Kategori</th>
                                <th>Harga Beli</th>
                                <th>Harga Jual</th>
                                <th>Stok</th>
                                <th>Satuan</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($produk as $item): ?>
                            <?php
                                $gambar = basename(trim((string)$item['gambar']));
                                $gambar_src = $gambar !== ''
                                    ? $upload_url . rawurlencode($gambar)
                                    : "../assets/SembakoKu (3).png";

                                $stok_warning = (int)$item['stok'] <= (int)$item['stok_minimum'];
                            ?>

                            <tr>
                                <td>
                                    <div class="product-info">
                                        <img class="product-image"
                                            src="<?= e($gambar_src) ?>"
                                            onerror="this.src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>""
                                            alt="<?= e($item['nama_barang']) ?>">

                                        <div class="product-name">
                                            <strong><?= e($item['nama_barang']) ?></strong>
                                            <span class="code"><?= e($item['kode_barang']) ?></span>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <div class="barcode-text"><?= e($item['barcode']) ?></div>
                                    <button class="btn-print-barcode" type="button"
                                        onclick='cetakBarcode(
                                            <?= json_encode($item['barcode'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,
                                            <?= json_encode($item['nama_barang'], JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>
                                        )'>
                                        🖨️ Cetak Barcode
                                    </button>
                                </td>

                                <td><span class="category"><?= e($item['nama_kategori'] ?? '-') ?></span></td>
                                <td class="price"><?= rupiah($item['harga_beli']) ?></td>
                                <td class="price"><?= rupiah($item['harga_jual']) ?></td>

                                <td>
                                    <span class="stock <?= $stok_warning ? 'warning' : 'good' ?>">
                                        <?= number_format($item['stok']) ?>
                                        <?php if ($stok_warning): ?>
                                            <span class="stock-badge">Menipis</span>
                                        <?php endif; ?>
                                    </span>
                                </td>

                                <td><?= e($item['satuan']) ?></td>

                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-action btn-edit" type="button"
                                            onclick='openEditModal(<?= json_encode($item, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'
                                            title="Edit Produk">✏️</button>

                                        <form method="POST"
                                            onsubmit="return confirm('Yakin ingin menghapus produk ini?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="hapus">
                                            <input type="hidden" name="id_barang" value="<?= (int)$item['id_barang'] ?>">
                                            <button class="btn-action btn-delete" type="submit" title="Hapus Produk">🗑️</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- PANEL KATEGORI -->
    <section id="panelKategori" hidden>
        <iframe class="category-frame" data-src="kategori.php?embed=1" title="Manajemen Kategori"></iframe>
    </section>
</main>

<!-- MODAL TAMBAH PRODUK -->
<div class="modal-overlay" id="modalTambah">
    <div class="modal">
        <div class="modal-header">
            <h2>Tambah Produk</h2>
            <button class="modal-close" type="button" onclick="closeModal('modalTambah')">×</button>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="tambah">

            <div class="modal-body">
                <div class="form-grid">

                    <div class="form-group">
                        <label>Kode Barang *</label>
                        <input class="input" name="kode_barang" placeholder="Contoh: BRG001" required maxlength="100">
                    </div>

                    <div class="form-group">
                        <label>Nama Barang *</label>
                        <input class="input" name="nama_barang" placeholder="Nama produk" required maxlength="255">
                    </div>

                    <div class="form-group full">
                        <label>Barcode Produk</label>
                        <input class="input" name="barcode" id="barcodeTambah"
                            placeholder="Scan barcode asli atau kosongkan untuk otomatis" autocomplete="off">

                        <div class="barcode-tools">
                            <button type="button" class="btn-scan" onclick="bukaScanner('barcodeTambah')">📷 Scan Barcode Kamera</button>
                            <button type="button" class="btn-auto" onclick="kosongkanBarcode()">✨ Gunakan Barcode Otomatis</button>
                        </div>

                        <span class="form-help">
                            Scanner USB juga bisa digunakan. Klik kolom barcode, lalu scan produk.
                            Jika dikosongkan, sistem akan membuat barcode internal <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
                        </span>
                    </div>

                    <div class="form-group full">
                        <label>Kategori *</label>
                        <select class="select" name="id_kategori" required>
                            <option value="">Pilih kategori</option>
                            <?php foreach ($kategori_list as $k): ?>
                                <option value="<?= (int)$k['id_kategori'] ?>"><?= e($k['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Harga Beli</label>
                        <input class="input" type="number" name="harga_beli" min="0" step="0.01" value="0">
                    </div>

                    <div class="form-group">
                        <label>Harga Jual *</label>
                        <input class="input" type="number" name="harga_jual" min="0" step="0.01" value="0" required>
                    </div>

                    <div class="form-group">
                        <label>Stok</label>
                        <input class="input" type="number" name="stok" min="0" step="1" value="0">
                    </div>

                    <div class="form-group">
                        <label>Satuan *</label>
                        <input class="input" name="satuan" placeholder="pcs / kg / liter" required maxlength="50">
                    </div>

                    <div class="form-group">
                        <label>Stok Minimum</label>
                        <input class="input" type="number" name="stok_minimum" min="0" step="1" value="5">
                    </div>

                    <div class="form-group">
                        <label>Gambar Produk</label>
                        <input class="input" type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <span class="form-help">Format JPG, PNG, WEBP. Maksimal 5 MB.</span>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn-secondary" type="button" onclick="closeModal('modalTambah')">Batal</button>
                <button class="btn-save" type="submit">Simpan Produk</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT PRODUK -->
<div class="modal-overlay" id="modalEdit">
    <div class="modal">
        <div class="modal-header">
            <h2>Edit Produk</h2>
            <button class="modal-close" type="button" onclick="closeModal('modalEdit')">×</button>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id_barang" id="edit_id_barang">

            <div class="modal-body">
                <div class="form-grid">

                    <div class="form-group">
                        <label>Kode Barang *</label>
                        <input class="input" name="kode_barang" id="edit_kode_barang" required maxlength="100">
                    </div>

                    <div class="form-group">
                        <label>Nama Barang *</label>
                        <input class="input" name="nama_barang" id="edit_nama_barang" required maxlength="255">
                    </div>

                    <div class="form-group full">
                        <label>Kategori *</label>
                        <select class="select" name="id_kategori" id="edit_id_kategori" required>
                            <option value="">Pilih kategori</option>
                            <?php foreach ($kategori_list as $k): ?>
                                <option value="<?= (int)$k['id_kategori'] ?>"><?= e($k['nama_kategori']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Harga Beli</label>
                        <input class="input" type="number" name="harga_beli" id="edit_harga_beli" min="0" step="0.01" required>
                    </div>

                    <div class="form-group">
                        <label>Harga Jual *</label>
                        <input class="input" type="number" name="harga_jual" id="edit_harga_jual" min="0" step="0.01" required>
                    </div>

                    <div class="form-group">
                        <label>Stok</label>
                        <input class="input" type="number" name="stok" id="edit_stok" min="0" step="1" required>
                    </div>

                    <div class="form-group">
                        <label>Satuan *</label>
                        <input class="input" name="satuan" id="edit_satuan" required maxlength="50">
                    </div>

                    <div class="form-group">
                        <label>Stok Minimum</label>
                        <input class="input" type="number" name="stok_minimum" id="edit_stok_minimum" min="0" step="1" required>
                    </div>

                    <div class="form-group">
                        <label>Ganti Gambar</label>
                        <input class="input" type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <span class="form-help">Kosongkan jika tidak ingin mengganti. Maksimal 5 MB.</span>
                    </div>

                    <div class="form-group full">
                        <label>Barcode Produk</label>
                        <input class="input" id="edit_barcode" readonly>
                        <span class="form-help">Barcode tetap dipertahankan saat produk diedit.</span>
                    </div>

                    <div class="form-group full">
                        <label>Gambar Saat Ini</label>
                        <img id="edit_preview" class="preview-image" src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Preview gambar produk">
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button class="btn-secondary" type="button" onclick="closeModal('modalEdit')">Batal</button>
                <button class="btn-save" type="submit">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SCAN KAMERA -->
<div class="modal-overlay" id="modalScanner">
    <div class="modal">
        <div class="modal-header">
            <h2>Scan Barcode Produk</h2>
            <button class="modal-close" type="button" onclick="tutupScanner()">×</button>
        </div>

        <div class="modal-body">
            <p class="scan-note">
                Arahkan kamera ke barcode produk. Pastikan barcode terlihat jelas
                dan berada di dalam kotak pemindai.
            </p>

            <div id="barcodeReader"></div>
            <div id="scanStatus" class="scan-note" style="text-align:center">Menyiapkan kamera...</div>
        </div>

        <div class="modal-footer">
            <button class="btn-secondary" type="button" onclick="tutupScanner()">Tutup</button>
        </div>
    </div>
</div>

<script>
// DRAWER
const drawer = document.getElementById('drawer');
const overlay = document.getElementById('menuOverlay');

function openMenu() {
    drawer.classList.add('show');
    overlay.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeMenu() {
    drawer.classList.remove('show');
    overlay.classList.remove('show');

    if (!document.querySelector('.modal-overlay.show')) {
        document.body.style.overflow = '';
    }
}

function toggleMenu() {
    drawer.classList.contains('show') ? closeMenu() : openMenu();
}

// MODAL
function openModal(id) {
    closeMenu();
    document.getElementById(id).classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal(id) {
    document.getElementById(id).classList.remove('show');

    if (!document.querySelector('.modal-overlay.show')) {
        document.body.style.overflow = '';
    }
}

function openTambahModal() {
    openModal('modalTambah');
}

function openEditModal(item) {
    document.getElementById('edit_id_barang').value = item.id_barang || '';
    document.getElementById('edit_kode_barang').value = item.kode_barang || '';
    document.getElementById('edit_nama_barang').value = item.nama_barang || '';
    document.getElementById('edit_id_kategori').value = item.id_kategori || '';
    document.getElementById('edit_harga_beli').value = item.harga_beli || 0;
    document.getElementById('edit_harga_jual').value = item.harga_jual || 0;
    document.getElementById('edit_stok').value = item.stok || 0;
    document.getElementById('edit_satuan').value = item.satuan || '';
    document.getElementById('edit_stok_minimum').value = item.stok_minimum || 0;
    document.getElementById('edit_barcode').value = item.barcode || '';

    const preview = document.getElementById('edit_preview');
    const gambar = item.gambar ? String(item.gambar).split('/').pop() : '';

    preview.src = gambar
        ? '../uploads/' + encodeURIComponent(gambar)
        : '../assets/<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?> (3).png';

    openModal('modalEdit');
}

// BARCODE
function kosongkanBarcode() {
    document.getElementById('barcodeTambah').value = '';
    document.getElementById('barcodeTambah').focus();
}

let html5Scanner = null;
let targetBarcodeInput = null;

async function bukaScanner(inputId) {
    if (typeof Html5Qrcode === 'undefined') {
        alert('Library kamera belum berhasil dimuat. Periksa koneksi internet.');
        return;
    }

    targetBarcodeInput = document.getElementById(inputId);
    openModal('modalScanner');

    document.getElementById('scanStatus').textContent = 'Meminta izin kamera...';

    try {
        html5Scanner = new Html5Qrcode('barcodeReader');

        await html5Scanner.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: { width: 280, height: 130 },
                aspectRatio: 1.777
            },
            async function(decodedText) {
                if (targetBarcodeInput) {
                    targetBarcodeInput.value = decodedText;
                }

                document.getElementById('scanStatus').textContent =
                    'Barcode berhasil dibaca: ' + decodedText;

                await tutupScanner();
                alert('Barcode berhasil dipindai!');
            },
            function() {}
        );

        document.getElementById('scanStatus').textContent =
            'Kamera aktif. Arahkan ke barcode produk.';

    } catch (error) {
        document.getElementById('scanStatus').textContent =
            'Kamera tidak dapat dibuka. Periksa izin kamera browser.';

        console.error(error);
    }
}

async function tutupScanner() {
    if (html5Scanner) {
        try {
            if (html5Scanner.isScanning) {
                await html5Scanner.stop();
            }

            html5Scanner.clear();
        } catch (error) {
            console.log(error);
        }

        html5Scanner = null;
    }

    closeModal('modalScanner');
}

// CETAK BARCODE
function cetakBarcode(kode, nama) {
    if (!kode) {
        alert('Barcode belum tersedia.');
        return;
    }

    const popup = window.open('', '_blank', 'width=600,height=500');

    if (!popup) {
        alert('Popup diblokir. Izinkan popup untuk mencetak barcode.');
        return;
    }

    const safeKode = String(kode).replace(/[&<>"']/g, c => ({
        '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'
    })[c]);

    const safeNama = String(nama).replace(/[&<>"']/g, c => ({
        '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'
    })[c]);

    popup.document.write(`
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <title>Cetak Barcode</title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">
            <style>
                body{font-family:Arial;text-align:center;padding:20px}
                .label{width:320px;margin:20px auto;padding:15px;border:1px dashed #aaa}
                h3{font-size:15px;margin:0 0 10px}
                svg{max-width:100%;height:auto}
                p{font-size:13px}
                @media print{
                    body{padding:0}
                    .label{border:none}
                    .no-print{display:none}
                }
            </style>
        </head>
        <body>
            <div class="label">
                <h3>${safeNama}</h3>
                <svg id="barcode"></svg>
                <p>${safeKode}</p>
            </div>

            <button class="no-print" onclick="window.print()">Cetak Barcode</button>

            <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>
            <script>
                window.onload = function(){
                    if(typeof JsBarcode === 'undefined'){
                        alert('Library barcode gagal dimuat. Periksa koneksi internet.');
                        return;
                    }

                    JsBarcode('#barcode', ${JSON.stringify(String(kode))}, {
                        format:'CODE128',
                        lineColor:'#000',
                        width:2,
                        height:75,
                        displayValue:false,
                        margin:5
                    });
                };
            <\/script>
        </body>
        </html>
    `);

    popup.document.close();
}

// TAB PRODUK DAN KATEGORI
function switchCombinedTab(tab) {
    const isProduk = tab === 'produk';

    document.getElementById('panelProduk').hidden = !isProduk;
    document.getElementById('panelKategori').hidden = isProduk;

    document.getElementById('tabProduk').classList.toggle('active', isProduk);
    document.getElementById('tabKategori').classList.toggle('active', !isProduk);

    if (!isProduk) {
        const frame = document.querySelector('.category-frame');

        if (frame && !frame.getAttribute('src')) {
            frame.src = frame.dataset.src;
        }
    }

    try {
        sessionStorage.setItem('produkKategoriTab', tab);
    } catch (e) {}
}

// TUTUP MODAL DENGAN KLIK LUAR / ESC
document.querySelectorAll('.modal-overlay').forEach(function(el) {
    el.addEventListener('click', function(event) {
        if (event.target === el) {
            if (el.id === 'modalScanner') {
                tutupScanner();
            } else {
                el.classList.remove('show');

                if (!document.querySelector('.modal-overlay.show')) {
                    document.body.style.overflow = '';
                }
            }
        }
    });
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();

        if (document.getElementById('modalScanner').classList.contains('show')) {
            tutupScanner();
        } else {
            document.querySelectorAll('.modal-overlay.show').forEach(function(el) {
                el.classList.remove('show');
            });

            document.body.style.overflow = '';
        }
    }
});

// PULIHKAN TAB TERAKHIR
try {
    const lastTab = sessionStorage.getItem('produkKategoriTab');

    if (lastTab === 'kategori') {
        switchCombinedTab('kategori');
    }
} catch (e) {}
</script>

</body>
</html>
