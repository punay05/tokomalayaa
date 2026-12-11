
<?php
// =========================================================
// SECURITY & DATABASE
// =========================================================

require_once __DIR__ . "/../config/security.php";
require_once __DIR__ . "/../config/database.php";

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


// =========================================================
// AUTH
// =========================================================

if (
    empty($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Admin';

$error = '';
$success = '';

// =========================================================
// HELPER
// =========================================================

function e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function barang_redirect_message(string $type, string $message): void
{
    $_SESSION['barang_flash'] = [
        'type' => $type,
        'message' => $message
    ];

    header("Location: barang.php");
    exit;
}

function hapus_file_gambar_barang(?string $namaFile): void
{
    if (empty($namaFile)) {
        return;
    }

    // Hanya izinkan nama file sederhana, bukan path.
    if (
        basename($namaFile) !== $namaFile ||
        !preg_match('/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$/i', $namaFile)
    ) {
        return;
    }

    $folder = realpath(__DIR__ . '/../uploads');

    if ($folder === false) {
        return;
    }

    $path = $folder . DIRECTORY_SEPARATOR . $namaFile;

    if (is_file($path)) {
        @unlink($path);
    }
}

function upload_gambar_barang(array $file): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [
            'success' => true,
            'filename' => null,
            'message' => ''
        ];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Gagal membaca file gambar.'
        ];
    }

    if (
        empty($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'File upload tidak valid.'
        ];
    }

    $ukuranMaksimal = 2 * 1024 * 1024;

    if (
        !isset($file['size']) ||
        $file['size'] <= 0 ||
        $file['size'] > $ukuranMaksimal
    ) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Ukuran gambar maksimal 2 MB.'
        ];
    }

    $ekstensi = strtolower(
        pathinfo($file['name'] ?? '', PATHINFO_EXTENSION)
    );

    $daftarTipe = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp'
    ];

    if (!isset($daftarTipe[$ekstensi])) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.'
        ];
    }

    // Periksa MIME berdasarkan isi file.
    if (!class_exists('finfo')) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Server belum mendukung validasi MIME gambar.'
        ];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if ($mime !== $daftarTipe[$ekstensi]) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Isi file tidak sesuai dengan format gambar.'
        ];
    }

    // Pastikan file benar-benar dapat dibaca sebagai gambar.
    $infoGambar = @getimagesize($file['tmp_name']);

    if ($infoGambar === false) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'File yang diunggah bukan gambar yang valid.'
        ];
    }

    $tipeGambar = [
        IMAGETYPE_JPEG => ['jpg', 'jpeg'],
        IMAGETYPE_PNG => ['png'],
        IMAGETYPE_WEBP => ['webp']
    ];

    if (
        !isset($tipeGambar[$infoGambar[2]]) ||
        !in_array($ekstensi, $tipeGambar[$infoGambar[2]], true)
    ) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Tipe gambar tidak sesuai.'
        ];
    }

    $folderUpload = __DIR__ . '/../uploads';

    if (
        !is_dir($folderUpload) &&
        !mkdir($folderUpload, 0755, true) &&
        !is_dir($folderUpload)
    ) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Folder upload tidak dapat dibuat.'
        ];
    }

    if (!is_writable($folderUpload)) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Folder upload tidak dapat ditulisi.'
        ];
    }

    try {
        $namaBaru = 'barang_' . bin2hex(random_bytes(16)) . '.' . $ekstensi;
    } catch (Throwable $e) {
        error_log('Gagal membuat nama file gambar: ' . $e->getMessage());

        return [
            'success' => false,
            'filename' => null,
            'message' => 'Gagal memproses nama file gambar.'
        ];
    }

    $tujuan = $folderUpload . DIRECTORY_SEPARATOR . $namaBaru;

    if (!move_uploaded_file($file['tmp_name'], $tujuan)) {
        return [
            'success' => false,
            'filename' => null,
            'message' => 'Gagal mengupload gambar.'
        ];
    }

    return [
        'success' => true,
        'filename' => $namaBaru,
        'message' => ''
    ];
}

function kategori_tersedia(mysqli $conn, int $idKategori): bool
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_kategori FROM kategori WHERE id_kategori = ? LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pemeriksaan kategori.');
    }

    mysqli_stmt_bind_param($stmt, "i", $idKategori);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $tersedia = $result && mysqli_num_rows($result) > 0;

    mysqli_stmt_close($stmt);

    return $tersedia;
}

function kode_barang_digunakan(
    mysqli $conn,
    string $kode,
    int $idKecuali = 0
): bool {
    if ($idKecuali > 0) {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_barang
             FROM barang
             WHERE kode_barang = ?
               AND id_barang != ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan pemeriksaan kode barang.');
        }

        mysqli_stmt_bind_param($stmt, "si", $kode, $idKecuali);
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id_barang
             FROM barang
             WHERE kode_barang = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan pemeriksaan kode barang.');
        }

        mysqli_stmt_bind_param($stmt, "s", $kode);
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $digunakan = $result && mysqli_num_rows($result) > 0;

    mysqli_stmt_close($stmt);

    return $digunakan;
}

function validasi_data_barang(array $data): string
{
    if ($data['kode_barang'] === '') {
        return 'Kode barang wajib diisi.';
    }

    if (mb_strlen($data['kode_barang']) > 100) {
        return 'Kode barang maksimal 100 karakter.';
    }

    if ($data['nama_barang'] === '') {
        return 'Nama barang wajib diisi.';
    }

    if (mb_strlen($data['nama_barang']) > 255) {
        return 'Nama barang maksimal 255 karakter.';
    }

    if ($data['id_kategori'] <= 0) {
        return 'Kategori wajib dipilih.';
    }

    if (
        !is_numeric($data['harga_beli']) ||
        !is_numeric($data['harga_jual']) ||
        !is_finite((float) $data['harga_beli']) ||
        !is_finite((float) $data['harga_jual']) ||
        (float) $data['harga_beli'] < 0 ||
        (float) $data['harga_jual'] < 0
    ) {
        return 'Harga beli dan harga jual harus berupa angka yang valid dan tidak boleh negatif.';
    }

    if (
        filter_var($data['stok'], FILTER_VALIDATE_INT) === false ||
        (int) $data['stok'] < 0
    ) {
        return 'Stok harus berupa bilangan bulat dan tidak boleh negatif.';
    }

    if ($data['satuan'] === '') {
        return 'Satuan wajib diisi.';
    }

    if (mb_strlen($data['satuan']) > 50) {
        return 'Satuan maksimal 50 karakter.';
    }

    if (
        filter_var($data['stok_minimum'], FILTER_VALIDATE_INT) === false ||
        (int) $data['stok_minimum'] < 0
    ) {
        return 'Stok minimum harus berupa bilangan bulat dan tidak boleh negatif.';
    }

    return '';
}

// =========================================================
// FLASH MESSAGE
// =========================================================

if (isset($_SESSION['barang_flash'])) {
    $flash = $_SESSION['barang_flash'];

    if (($flash['type'] ?? '') === 'success') {
        $success = $flash['message'] ?? '';
    } else {
        $error = $flash['message'] ?? '';
    }

    unset($_SESSION['barang_flash']);
}

// =========================================================
// PROSES POST
// =========================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Semua aksi POST wajib memiliki token CSRF.
    require_csrf();

    $gambarBaru = null;
    $gambarLama = null;

    try {
        // -------------------------------------------------
        // TAMBAH BARANG
        // -------------------------------------------------

        if (isset($_POST['tambah_barang'])) {
            $data = [
                'kode_barang' => trim($_POST['kode_barang'] ?? ''),
                'nama_barang' => trim($_POST['nama_barang'] ?? ''),
                'id_kategori' => (int) ($_POST['id_kategori'] ?? 0),
                'harga_beli' => $_POST['harga_beli'] ?? '',
                'harga_jual' => $_POST['harga_jual'] ?? '',
                'stok' => $_POST['stok'] ?? '',
                'satuan' => trim($_POST['satuan'] ?? ''),
                'stok_minimum' => $_POST['stok_minimum'] ?? ''
            ];

            $pesanValidasi = validasi_data_barang($data);

            if ($pesanValidasi !== '') {
                barang_redirect_message('error', $pesanValidasi);
            }

            if (!kategori_tersedia($conn, $data['id_kategori'])) {
                barang_redirect_message('error', 'Kategori yang dipilih tidak ditemukan.');
            }

            if (kode_barang_digunakan($conn, $data['kode_barang'])) {
                barang_redirect_message('error', 'Kode barang sudah digunakan.');
            }

            $hasilUpload = upload_gambar_barang($_FILES['gambar'] ?? []);

            if (!$hasilUpload['success']) {
                barang_redirect_message('error', $hasilUpload['message']);
            }

            $gambarBaru = $hasilUpload['filename'] ?? '';

            $sql = "INSERT INTO barang (
                        kode_barang,
                        nama_barang,
                        gambar,
                        id_kategori,
                        harga_beli,
                        harga_jual,
                        stok,
                        satuan,
                        stok_minimum
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan query tambah barang.');
            }

            $hargaBeli = (float) $data['harga_beli'];
            $hargaJual = (float) $data['harga_jual'];
            $stok = (int) $data['stok'];
            $stokMinimum = (int) $data['stok_minimum'];
            $gambar = $gambarBaru ?? '';

            mysqli_stmt_bind_param(
                $stmt,
                "sssiddisi",
                $data['kode_barang'],
                $data['nama_barang'],
                $gambar,
                $data['id_kategori'],
                $hargaBeli,
                $hargaJual,
                $stok,
                $data['satuan'],
                $stokMinimum
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new RuntimeException('Gagal menyimpan barang.');
            }

            mysqli_stmt_close($stmt);

            barang_redirect_message('success', 'Barang berhasil ditambahkan.');
        }

        // -------------------------------------------------
        // EDIT BARANG
        // -------------------------------------------------

        if (isset($_POST['edit_barang'])) {
            $idBarang = (int) ($_POST['id_barang'] ?? 0);

            if ($idBarang <= 0) {
                barang_redirect_message('error', 'ID barang tidak valid.');
            }

            $data = [
                'kode_barang' => trim($_POST['kode_barang'] ?? ''),
                'nama_barang' => trim($_POST['nama_barang'] ?? ''),
                'id_kategori' => (int) ($_POST['id_kategori'] ?? 0),
                'harga_beli' => $_POST['harga_beli'] ?? '',
                'harga_jual' => $_POST['harga_jual'] ?? '',
                'stok' => $_POST['stok'] ?? '',
                'satuan' => trim($_POST['satuan'] ?? ''),
                'stok_minimum' => $_POST['stok_minimum'] ?? ''
            ];

            $pesanValidasi = validasi_data_barang($data);

            if ($pesanValidasi !== '') {
                barang_redirect_message('error', $pesanValidasi);
            }

            if (!kategori_tersedia($conn, $data['id_kategori'])) {
                barang_redirect_message('error', 'Kategori yang dipilih tidak ditemukan.');
            }

            if (kode_barang_digunakan($conn, $data['kode_barang'], $idBarang)) {
                barang_redirect_message('error', 'Kode barang sudah digunakan oleh barang lain.');
            }

            // Ambil gambar lama.
            $stmtLama = mysqli_prepare(
                $conn,
                "SELECT gambar FROM barang WHERE id_barang = ? LIMIT 1"
            );

            if (!$stmtLama) {
                throw new RuntimeException('Gagal menyiapkan query barang.');
            }

            mysqli_stmt_bind_param($stmtLama, "i", $idBarang);
            mysqli_stmt_execute($stmtLama);

            $resultLama = mysqli_stmt_get_result($stmtLama);
            $barangLama = mysqli_fetch_assoc($resultLama);

            mysqli_stmt_close($stmtLama);

            if (!$barangLama) {
                barang_redirect_message('error', 'Data barang tidak ditemukan.');
            }

            $gambarLama = $barangLama['gambar'] ?? '';
            $gambar = $gambarLama;

            // Upload gambar baru jika dipilih.
            $hasilUpload = upload_gambar_barang($_FILES['gambar'] ?? []);

            if (!$hasilUpload['success']) {
                barang_redirect_message('error', $hasilUpload['message']);
            }

            if (!empty($hasilUpload['filename'])) {
                $gambarBaru = $hasilUpload['filename'];
                $gambar = $gambarBaru;
            }

            $sql = "UPDATE barang SET
                        kode_barang = ?,
                        nama_barang = ?,
                        gambar = ?,
                        id_kategori = ?,
                        harga_beli = ?,
                        harga_jual = ?,
                        stok = ?,
                        satuan = ?,
                        stok_minimum = ?
                    WHERE id_barang = ?";

            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan query edit barang.');
            }

            $hargaBeli = (float) $data['harga_beli'];
            $hargaJual = (float) $data['harga_jual'];
            $stok = (int) $data['stok'];
            $stokMinimum = (int) $data['stok_minimum'];

            mysqli_stmt_bind_param(
                $stmt,
                "sssiddisii",
                $data['kode_barang'],
                $data['nama_barang'],
                $gambar,
                $data['id_kategori'],
                $hargaBeli,
                $hargaJual,
                $stok,
                $data['satuan'],
                $stokMinimum,
                $idBarang
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new RuntimeException('Gagal memperbarui barang.');
            }

            mysqli_stmt_close($stmt);

            // Hapus gambar lama hanya setelah update berhasil.
            if (!empty($gambarBaru) && !empty($gambarLama)) {
                hapus_file_gambar_barang($gambarLama);
            }

            barang_redirect_message('success', 'Barang berhasil diperbarui.');
        }

        // -------------------------------------------------
        // HAPUS BARANG
        // -------------------------------------------------

        if (isset($_POST['hapus_barang'])) {
            $idBarang = (int) ($_POST['id_barang'] ?? 0);

            if ($idBarang <= 0) {
                barang_redirect_message('error', 'ID barang tidak valid.');
            }

            $stmtGambar = mysqli_prepare(
                $conn,
                "SELECT gambar FROM barang WHERE id_barang = ? LIMIT 1"
            );

            if (!$stmtGambar) {
                throw new RuntimeException('Gagal menyiapkan query hapus barang.');
            }

            mysqli_stmt_bind_param($stmtGambar, "i", $idBarang);
            mysqli_stmt_execute($stmtGambar);

            $resultGambar = mysqli_stmt_get_result($stmtGambar);
            $dataGambar = mysqli_fetch_assoc($resultGambar);

            mysqli_stmt_close($stmtGambar);

            if (!$dataGambar) {
                barang_redirect_message('error', 'Barang tidak ditemukan.');
            }

            $stmtHapus = mysqli_prepare(
                $conn,
                "DELETE FROM barang WHERE id_barang = ?"
            );

            if (!$stmtHapus) {
                throw new RuntimeException('Gagal menyiapkan query hapus barang.');
            }

            mysqli_stmt_bind_param($stmtHapus, "i", $idBarang);

            if (!mysqli_stmt_execute($stmtHapus)) {
                throw new RuntimeException('Barang tidak dapat dihapus.');
            }

            mysqli_stmt_close($stmtHapus);

            hapus_file_gambar_barang($dataGambar['gambar'] ?? '');

            barang_redirect_message('success', 'Barang berhasil dihapus.');
        }

    } catch (Throwable $e) {
        // Hapus gambar baru jika proses database gagal.
        if (!empty($gambarBaru)) {
            hapus_file_gambar_barang($gambarBaru);
        }

        error_log(
            '[ADMIN BARANG] ' .
            $e->getMessage() .
            ' | File: ' . $e->getFile() .
            ' | Line: ' . $e->getLine()
        );

        barang_redirect_message(
            'error',
            'Terjadi kesalahan saat memproses data barang. Silakan periksa kembali dan coba lagi.'
        );
    }

    barang_redirect_message('error', 'Permintaan tidak dikenali.');
}

// =========================================================
// AMBIL KATEGORI
// =========================================================

$kategori = mysqli_query(
    $conn,
    "SELECT id_kategori, nama_kategori
     FROM kategori
     ORDER BY nama_kategori ASC"
);

if (!$kategori) {
    error_log('[ADMIN BARANG] Gagal mengambil kategori: ' . mysqli_error($conn));
    $error = 'Data kategori gagal dimuat.';
}

// =========================================================
// AMBIL DATA BARANG
// =========================================================

$queryBarang = "
    SELECT
        b.*,
        k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k
        ON b.id_kategori = k.id_kategori
    ORDER BY b.id_barang DESC
";

$resultBarang = mysqli_query($conn, $queryBarang);

if (!$resultBarang) {
    error_log('[ADMIN BARANG] Gagal mengambil barang: ' . mysqli_error($conn));
    $error = 'Data barang gagal dimuat.';
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Barang - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <link rel="stylesheet" href="../assets/layout.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body.admin {
            margin: 0;
            background: #f5f7fb;
        }

        /* DRAWER ADMIN */

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 335px;
            height: 100vh;
            background: #fff;
            z-index: 1001;
            display: flex;
            flex-direction: column;
            transform: translateX(-100%);
            transition: transform .28s ease;
            box-shadow: 4px 0 18px rgba(15, 23, 42, .10);
            overflow-y: auto;
        }

        .sidebar.active {
            transform: translateX(0);
        }

        .sidebar-overlay {
            position: fixed;
            inset: 0;
            z-index: 1000;
            background: rgba(15, 23, 42, .42);
            opacity: 0;
            visibility: hidden;
            transition: .25s ease;
        }

        .sidebar-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .drawer-topbar {
            min-height: 72px;
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 20px;
            border-bottom: 1px solid #edf0f3;
        }

        .drawer-toggle {
            width: 40px;
            height: 40px;
            border: 0;
            border-radius: 8px;
            background: #f1f5f9;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 5px;
        }

        .drawer-toggle span {
            width: 19px;
            height: 2px;
            border-radius: 2px;
            background: #334155;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }

        .brand img {
            width: 39px;
            height: 39px;
            object-fit: contain;
        }

        .brand-text {
            color: #1677d2;
            font-size: 18px;
            font-weight: 800;
        }

        .drawer-close {
            margin-left: auto;
            border: 0;
            background: transparent;
            color: #64748b;
            font-size: 25px;
            cursor: pointer;
        }

        .drawer-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 18px 22px;
            border-bottom: 1px solid #edf0f3;
        }

        .profile-icon {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #eaf3ff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .profile-name {
            color: #1f2937;
            font-size: 14px;
            font-weight: 700;
        }

        .profile-role {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 3px;
        }

        .drawer-menu {
            flex: 1;
            padding: 15px 14px;
        }

        .menu-label {
            padding: 14px 12px 8px;
            color: #94a3b8;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 13px;
            margin: 3px 0;
            border-radius: 8px;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: .2s ease;
        }

        .menu-link:hover,
        .menu-link.active {
            background: #eaf3ff;
            color: #1677d2;
        }

        .menu-icon {
            width: 22px;
            text-align: center;
            font-size: 16px;
        }

        .sidebar-bottom {
            padding: 15px 18px;
            border-top: 1px solid #edf0f3;
        }

        .sidebar-bottom form {
            margin: 0;
        }

        .sidebar-bottom button {
            width: 100%;
            border: 0;
            background: #fff1f2;
            color: #dc3545;
            padding: 12px 14px;
            border-radius: 8px;
            text-align: left;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .sidebar-bottom button:hover {
            background: #ffe4e6;
        }

        /* TOPBAR & CONTENT */

        .main-topbar {
            height: 68px;
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 0 25px;
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
        }

        .main-topbar .drawer-toggle {
            flex-shrink: 0;
        }

        .topbar-title {
            color: #1f2937;
            font-size: 15px;
            font-weight: 700;
        }

        .content {
            width: 100%;
            max-width: 1500px;
            margin: 0 auto;
            padding: 25px;
        }

        .page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .page-header h1 {
            margin: 0 0 6px;
            font-size: 26px;
            color: #1f2937;
        }

        .page-header p {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
        }

        /* BUTTON */

        .btn-primary {
            border: 0;
            background: #1677d2;
            color: #fff;
            padding: 10px 15px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-primary:hover,
        .btn-simpan:hover {
            background: #1268ba;
        }

        .btn-edit,
        .btn-hapus {
            border: 0;
            color: #fff;
            padding: 7px 11px;
            border-radius: 6px;
            font-size: 12px;
            cursor: pointer;
        }

        .btn-edit {
            background: #f59e0b;
        }

        .btn-edit:hover {
            background: #d97706;
        }

        .btn-hapus {
            background: #dc3545;
        }

        .btn-hapus:hover {
            background: #c82333;
        }

        /* ALERT */

        .alert {
            padding: 12px 14px;
            margin-bottom: 18px;
            border-radius: 7px;
            font-size: 13px;
        }

        .alert-success {
            background: #e8f7ee;
            border: 1px solid #b9e5c8;
            color: #176b35;
        }

        .alert-error {
            background: #fdecec;
            border: 1px solid #f3c2c2;
            color: #9b1c1c;
        }

        /* TABLE */

        .table-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow: hidden;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .data-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        .data-table th,
        .data-table td {
            padding: 11px 12px;
            border-bottom: 1px solid #edf0f3;
            text-align: left;
            font-size: 13px;
            vertical-align: middle;
        }

        .data-table th {
            background: #f8fafc;
            color: #374151;
            font-weight: bold;
            white-space: nowrap;
        }

        .data-table tbody tr:hover {
            background: #fafcff;
        }

        .data-table tbody tr:last-child td {
            border-bottom: 0;
        }

        .kode {
            color: #374151;
            font-weight: bold;
            white-space: nowrap;
        }

        .nama-barang {
            color: #1f2937;
            font-weight: bold;
        }

        .harga,
        .aksi {
            white-space: nowrap;
        }

        .stok {
            font-weight: bold;
        }

        .aksi form {
            display: inline;
            margin: 0;
        }

        .gambar-barang,
        .tanpa-gambar {
            width: 52px;
            height: 52px;
            border-radius: 7px;
        }

        .gambar-barang {
            display: block;
            object-fit: cover;
            border: 1px solid #e5e7eb;
        }

        .tanpa-gambar {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #94a3b8;
            font-size: 10px;
            text-align: center;
            border: 1px solid #e2e8f0;
        }

        /* MODAL */

        .modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 1100;
            padding: 25px 15px;
            background: rgba(15, 23, 42, .55);
            overflow-y: auto;
        }

        .modal-content {
            width: 600px;
            max-width: 100%;
            margin: 20px auto;
            background: #fff;
            border-radius: 10px;
            border: 1px solid #e5e7eb;
            overflow: hidden;
        }

        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 17px 20px;
            border-bottom: 1px solid #e5e7eb;
        }

        .modal-header h2 {
            margin: 0;
            color: #1f2937;
            font-size: 18px;
        }

        .close {
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            color: #6b7280;
            font-size: 23px;
            line-height: 1;
            cursor: pointer;
        }

        .close:hover {
            background: #f1f5f9;
            color: #1f2937;
        }

        .modal-body {
            padding: 20px;
        }

        /* FORM */

        .form-group {
            margin-bottom: 15px;
        }

        .form-group:last-child {
            margin-bottom: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            color: #374151;
            font-size: 13px;
            font-weight: bold;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            min-height: 40px;
            padding: 9px 11px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #fff;
            color: #1f2937;
            font-family: inherit;
            font-size: 13px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22, 119, 210, .10);
        }

        .form-group input[type="file"] {
            padding: 7px;
        }

        .form-hint {
            margin-top: 5px;
            color: #6b7280;
            font-size: 11px;
        }

        .btn-simpan {
            width: 100%;
            min-height: 42px;
            margin-top: 5px;
            border: 0;
            border-radius: 7px;
            background: #1677d2;
            color: #fff;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        .preview-gambar {
            width: 90px;
            height: 90px;
            margin-top: 10px;
            object-fit: cover;
            border-radius: 7px;
            border: 1px solid #e5e7eb;
        }

        .gambar-kosong {
            margin-top: 8px;
            color: #6b7280;
            font-size: 12px;
        }

        @media (max-width: 700px) {
            .sidebar {
                width: min(335px, 88vw);
            }

            .main-topbar {
                padding: 0 15px;
            }

            .content {
                padding: 18px 13px;
            }

            .page-header {
                align-items: stretch;
                flex-direction: column;
            }

            .btn-primary {
                width: 100%;
            }

            .modal {
                padding: 10px;
            }

            .modal-content {
                margin: 5px auto;
            }

            .modal-body {
                padding: 16px;
            }
        }
    </style>
</head>

<body class="admin">

<div class="sidebar-overlay" id="sidebarOverlay" onclick="tutupDrawer()"></div>

<!-- DRAWER -->

<aside class="sidebar" id="sidebar">

    <div class="drawer-topbar">
        <button
            type="button"
            class="drawer-toggle"
            onclick="tutupDrawer()"
            aria-label="Tutup menu"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="brand">
            <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">
            <div class="brand-text"><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></div>
        </div>

        <button
            type="button"
            class="drawer-close"
            onclick="tutupDrawer()"
            aria-label="Tutup drawer"
        >&times;</button>
    </div>

    <div class="drawer-profile">
        <div class="profile-icon">👤</div>
        <div>
            <div class="profile-name"><?= e($nama_user) ?></div>
            <div class="profile-role">Administrator</div>
        </div>
    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link">
            <span class="menu-icon">🏠</span>
            Dashboard
        </a>

        <a href="produk.php" class="menu-link active">
            <span class="menu-icon">📦</span>
            Produk dan Kategori
        </a>

        <a href="pengguna.php" class="menu-link">
            <span class="menu-icon">👥</span>
            Pengguna
        </a>

        <a href="stok.php" class="menu-link">
            <span class="menu-icon">📦</span>
            Stok & Supplier
        </a>

        <a href="pengeluaran.php" class="menu-link">
            <span class="menu-icon">🧾</span>
            Pengeluaran
        </a>

        <a href="laporan.php" class="menu-link">
            <span class="menu-icon">📊</span>
            Laporan
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php" class="menu-link">
            <span class="menu-icon">🗓️</span>
            Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php" class="menu-link">
            <span class="menu-icon">💰</span>
            Penggajian Karyawan
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php" class="menu-link">
            <span class="menu-icon">👤</span>
            Profil
        </a>

    </nav>

    <div class="sidebar-bottom">
        <form method="POST" action="../auth/logout.php">
            <?= csrf_field() ?>
            <button type="submit">🚪 &nbsp; Logout</button>
        </form>
    </div>

</aside>

<!-- TOPBAR -->

<header class="main-topbar">
    <button
        type="button"
        class="drawer-toggle"
        id="drawerOpen"
        onclick="bukaDrawer()"
        aria-label="Buka menu"
        aria-expanded="false"
    >
        <span></span>
        <span></span>
        <span></span>
    </button>

    <div class="topbar-title">Panel Administrator</div>
</header>

<!-- KONTEN -->

<main class="content">

    <div class="page-header">
        <div>
            <h1>Data Barang</h1>
            <p>Kelola data barang yang tersedia di <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
        </div>

        <button
            type="button"
            class="btn-primary"
            onclick="bukaModalTambah()"
        >
            + Tambah Barang
        </button>
    </div>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="table-card">
        <div class="table-wrapper">

            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Gambar</th>
                        <th>Kode</th>
                        <th>Nama Barang</th>
                        <th>Kategori</th>
                        <th>Harga Beli</th>
                        <th>Harga Jual</th>
                        <th>Stok</th>
                        <th>Satuan</th>
                        <th>Stok Minimum</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                <?php
                $no = 1;

                if ($resultBarang && mysqli_num_rows($resultBarang) > 0):
                    while ($item = mysqli_fetch_assoc($resultBarang)):
                ?>
                    <tr>
                        <td><?= $no++ ?></td>

                        <td>
                            <?php if (!empty($item['gambar'])): ?>
                                <img
                                    src="../uploads/<?= rawurlencode(basename($item['gambar'])) ?>"
                                    class="gambar-barang"
                                    alt="Gambar <?= e($item['nama_barang']) ?>"
                                >
                            <?php else: ?>
                                <div class="tanpa-gambar">Tidak ada</div>
                            <?php endif; ?>
                        </td>

                        <td class="kode"><?= e($item['kode_barang']) ?></td>
                        <td class="nama-barang"><?= e($item['nama_barang']) ?></td>
                        <td><?= e($item['nama_kategori'] ?? '-') ?></td>

                        <td class="harga">
                            Rp <?= number_format((float) $item['harga_beli'], 0, ',', '.') ?>
                        </td>

                        <td class="harga">
                            Rp <?= number_format((float) $item['harga_jual'], 0, ',', '.') ?>
                        </td>

                        <td class="stok">
                            <?= number_format((float) $item['stok'], 0, ',', '.') ?>
                        </td>

                        <td><?= e($item['satuan']) ?></td>

                        <td>
                            <?= number_format((float) $item['stok_minimum'], 0, ',', '.') ?>
                        </td>

                        <td class="aksi">

                            <button
                                type="button"
                                class="btn-edit"
                                onclick='bukaModalEdit(<?= json_encode(
                                    [
                                        'id_barang' => (int) $item['id_barang'],
                                        'kode_barang' => $item['kode_barang'],
                                        'nama_barang' => $item['nama_barang'],
                                        'id_kategori' => (int) $item['id_kategori'],
                                        'harga_beli' => $item['harga_beli'],
                                        'harga_jual' => $item['harga_jual'],
                                        'stok' => $item['stok'],
                                        'satuan' => $item['satuan'],
                                        'stok_minimum' => $item['stok_minimum'],
                                        'gambar' => $item['gambar']
                                    ],
                                    JSON_HEX_TAG |
                                    JSON_HEX_AMP |
                                    JSON_HEX_APOS |
                                    JSON_HEX_QUOT |
                                    JSON_UNESCAPED_UNICODE |
                                    JSON_INVALID_UTF8_SUBSTITUTE
                                ) ?>)'
                            >
                                Edit
                            </button>

                            <form
                                method="POST"
                                onsubmit="return konfirmasiHapus();"
                            >
                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="id_barang"
                                    value="<?= (int) $item['id_barang'] ?>"
                                >

                                <button
                                    type="submit"
                                    name="hapus_barang"
                                    class="btn-hapus"
                                >
                                    Hapus
                                </button>
                            </form>

                        </td>
                    </tr>

                <?php
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="11" style="text-align:center;padding:30px;color:#6b7280;">
                            Belum ada data barang.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>

        </div>
    </div>

</main>

<!-- MODAL TAMBAH -->

<div class="modal" id="modalTambah">
    <div class="modal-content">

        <div class="modal-header">
            <h2>Tambah Barang</h2>
            <span class="close" onclick="tutupModalTambah()">&times;</span>
        </div>

        <div class="modal-body">

            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label>Kode Barang</label>
                    <input type="text" name="kode_barang" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label>Nama Barang</label>
                    <input type="text" name="nama_barang" maxlength="255" required>
                </div>

                <div class="form-group">
                    <label>Kategori</label>
                    <select name="id_kategori" required>
                        <option value="">-- Pilih Kategori --</option>

                        <?php
                        if ($kategori):
                            mysqli_data_seek($kategori, 0);
                            while ($kat = mysqli_fetch_assoc($kategori)):
                        ?>
                            <option value="<?= (int) $kat['id_kategori'] ?>">
                                <?= e($kat['nama_kategori']) ?>
                            </option>
                        <?php
                            endwhile;
                        endif;
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Harga Beli</label>
                    <input type="number" name="harga_beli" min="0" step="1" required>
                </div>

                <div class="form-group">
                    <label>Harga Jual</label>
                    <input type="number" name="harga_jual" min="0" step="1" required>
                </div>

                <div class="form-group">
                    <label>Stok</label>
                    <input type="number" name="stok" min="0" step="1" required>
                </div>

                <div class="form-group">
                    <label>Satuan</label>
                    <input
                        type="text"
                        name="satuan"
                        maxlength="50"
                        placeholder="Contoh: pcs, kg, liter"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Stok Minimum</label>
                    <input type="number" name="stok_minimum" min="0" step="1" required>
                </div>

                <div class="form-group">
                    <label>Gambar Barang</label>
                    <input
                        type="file"
                        name="gambar"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                    <div class="form-hint">
                        Format JPG, JPEG, PNG, atau WEBP. Maksimal 2 MB.
                    </div>
                </div>

                <button
                    type="submit"
                    name="tambah_barang"
                    class="btn-simpan"
                >
                    Simpan Barang
                </button>
            </form>

        </div>
    </div>
</div>

<!-- MODAL EDIT -->

<div class="modal" id="modalEdit">
    <div class="modal-content">

        <div class="modal-header">
            <h2>Edit Barang</h2>
            <span class="close" onclick="tutupModalEdit()">&times;</span>
        </div>

        <div class="modal-body">

            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>

                <input type="hidden" name="id_barang" id="edit_id_barang">

                <div class="form-group">
                    <label>Kode Barang</label>
                    <input
                        type="text"
                        name="kode_barang"
                        id="edit_kode_barang"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Nama Barang</label>
                    <input
                        type="text"
                        name="nama_barang"
                        id="edit_nama_barang"
                        maxlength="255"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Kategori</label>
                    <select name="id_kategori" id="edit_id_kategori" required>
                        <option value="">-- Pilih Kategori --</option>

                        <?php
                        if ($kategori):
                            mysqli_data_seek($kategori, 0);
                            while ($kat = mysqli_fetch_assoc($kategori)):
                        ?>
                            <option value="<?= (int) $kat['id_kategori'] ?>">
                                <?= e($kat['nama_kategori']) ?>
                            </option>
                        <?php
                            endwhile;
                        endif;
                        ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Harga Beli</label>
                    <input
                        type="number"
                        name="harga_beli"
                        id="edit_harga_beli"
                        min="0"
                        step="1"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Harga Jual</label>
                    <input
                        type="number"
                        name="harga_jual"
                        id="edit_harga_jual"
                        min="0"
                        step="1"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Stok</label>
                    <input
                        type="number"
                        name="stok"
                        id="edit_stok"
                        min="0"
                        step="1"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Satuan</label>
                    <input
                        type="text"
                        name="satuan"
                        id="edit_satuan"
                        maxlength="50"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Stok Minimum</label>
                    <input
                        type="number"
                        name="stok_minimum"
                        id="edit_stok_minimum"
                        min="0"
                        step="1"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Ganti Gambar</label>
                    <input
                        type="file"
                        name="gambar"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <div class="form-hint">
                        Kosongkan jika tidak ingin mengganti gambar.
                    </div>

                    <div id="gambar_lama"></div>
                </div>

                <button
                    type="submit"
                    name="edit_barang"
                    class="btn-simpan"
                >
                    Simpan Perubahan
                </button>
            </form>

        </div>
    </div>
</div>

<script>
// =========================================================
// DRAWER
// =========================================================

const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
const drawerOpen = document.getElementById('drawerOpen');

function bukaDrawer() {
    sidebar.classList.add('active');
    sidebarOverlay.classList.add('active');
    drawerOpen.setAttribute('aria-expanded', 'true');
    document.body.classList.add('menu-open');
}

function tutupDrawer() {
    sidebar.classList.remove('active');
    sidebarOverlay.classList.remove('active');
    drawerOpen.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('menu-open');
}

// =========================================================
// MODAL TAMBAH
// =========================================================

function bukaModalTambah() {
    document.getElementById('modalTambah').style.display = 'block';
}

function tutupModalTambah() {
    document.getElementById('modalTambah').style.display = 'none';
}

// =========================================================
// MODAL EDIT
// =========================================================

function bukaModalEdit(data) {
    document.getElementById('modalEdit').style.display = 'block';

    document.getElementById('edit_id_barang').value = data.id_barang ?? '';
    document.getElementById('edit_kode_barang').value = data.kode_barang ?? '';
    document.getElementById('edit_nama_barang').value = data.nama_barang ?? '';
    document.getElementById('edit_id_kategori').value = data.id_kategori ?? '';
    document.getElementById('edit_harga_beli').value = data.harga_beli ?? 0;
    document.getElementById('edit_harga_jual').value = data.harga_jual ?? 0;
    document.getElementById('edit_stok').value = data.stok ?? 0;
    document.getElementById('edit_satuan').value = data.satuan ?? '';
    document.getElementById('edit_stok_minimum').value = data.stok_minimum ?? 0;

    const gambarLama = document.getElementById('gambar_lama');
    gambarLama.replaceChildren();

    if (data.gambar) {
        const img = document.createElement('img');

        img.src = '../uploads/' + encodeURIComponent(data.gambar);
        img.alt = 'Gambar barang';
        img.className = 'preview-gambar';

        gambarLama.appendChild(img);
    } else {
        const keterangan = document.createElement('div');

        keterangan.className = 'gambar-kosong';
        keterangan.textContent = 'Tidak ada gambar.';

        gambarLama.appendChild(keterangan);
    }
}

function tutupModalEdit() {
    document.getElementById('modalEdit').style.display = 'none';
}

// =========================================================
// KONFIRMASI HAPUS
// =========================================================

function konfirmasiHapus() {
    return confirm('Apakah kamu yakin ingin menghapus barang ini?');
}

// =========================================================
// TUTUP MODAL KLIK DI LUAR
// =========================================================

window.addEventListener('click', function(event) {
    const modalTambah = document.getElementById('modalTambah');
    const modalEdit = document.getElementById('modalEdit');

    if (event.target === modalTambah) {
        tutupModalTambah();
    }

    if (event.target === modalEdit) {
        tutupModalEdit();
    }
});

// =========================================================
// TOMBOL ESCAPE
// =========================================================

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        tutupDrawer();
        tutupModalTambah();
        tutupModalEdit();
    }
});
</script>

</body>
</html>
