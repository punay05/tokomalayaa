
<?php
// =====================================================
// SECURITY & DATABASE
// =====================================================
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

// =====================================================
// AUTH
// =====================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['admin', 'pemilik'], true)) {
    header('Location: ../index.php');
    exit;
}

$namaUser = $_SESSION['nama'] ?? 'Admin';

// =====================================================
// HELPER
// =====================================================
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function pengaturanRedirect(string $message, string $type = 'success'): void
{
    $_SESSION['pengaturan_flash'] = [
        'message' => $message,
        'type' => $type
    ];

    header('Location: pengaturan.php');
    exit;
}

/**
 * Memastikan direktori upload tersedia.
 */
function siapkanDirektoriUpload(string $directory): void
{
    if (!is_dir($directory)) {
        if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Direktori upload tidak dapat dibuat.');
        }
    }

    if (!is_writable($directory)) {
        throw new RuntimeException('Direktori upload tidak dapat ditulisi.');
    }

    // Mencegah eksekusi file PHP pada server Apache.
    $htaccess = $directory . DIRECTORY_SEPARATOR . '.htaccess';

    if (!file_exists($htaccess)) {
        $content = "Options -Indexes\n"
            . "<FilesMatch \"\\.(php[0-9]?|phtml|phar|php-s|cgi|pl|py|sh)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n";

        @file_put_contents($htaccess, $content, LOCK_EX);
    }
}

/**
 * Memvalidasi dan menyimpan gambar.
 *
 * Logo:
 * JPEG, PNG, WEBP.
 *
 * Favicon:
 * JPEG, PNG, WEBP, ICO.
 */
function simpanGambarPengaturan(
    array $file,
    string $jenis,
    string $uploadDirectory
): ?string {
    if (
        !isset($file['error']) ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload ' . $jenis . ' gagal.');
    }

    $maxSize = 2 * 1024 * 1024;

    if (
        !isset($file['size']) ||
        (int) $file['size'] <= 0 ||
        (int) $file['size'] > $maxSize
    ) {
        throw new RuntimeException(
            'Ukuran ' . $jenis . ' maksimal 2 MB.'
        );
    }

    $tmpName = $file['tmp_name'] ?? '';

    if (!$tmpName || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('File upload ' . $jenis . ' tidak valid.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if ($jenis === 'favicon') {
        $allowed['image/x-icon'] = 'ico';
        $allowed['image/vnd.microsoft.icon'] = 'ico';
    }

    if (!isset($allowed[$mime])) {
        throw new RuntimeException(
            'Format ' . $jenis . ' tidak didukung.'
        );
    }

    // Selain ICO, pastikan file benar-benar dapat dibaca sebagai gambar.
    if ($mime !== 'image/x-icon' && $mime !== 'image/vnd.microsoft.icon') {
        $imageInfo = @getimagesize($tmpName);

        if (!$imageInfo || ($imageInfo['mime'] ?? '') !== $mime) {
            throw new RuntimeException('Isi file ' . $jenis . ' bukan gambar yang valid.');
        }
    }

    $extension = $allowed[$mime];

    $fileName = $jenis . '_' .
        bin2hex(random_bytes(16)) . '.' . $extension;

    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $destination)) {
        throw new RuntimeException('Gagal menyimpan file ' . $jenis . '.');
    }

    return 'uploads/pengaturan/' . $fileName;
}

/**
 * Menghapus file lama hanya jika lokasinya berada
 * di direktori upload pengaturan milik aplikasi.
 */
function hapusGambarLama(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }

    $prefix = 'uploads/pengaturan/';

    if (strpos($relativePath, $prefix) !== 0) {
        return;
    }

    $fileName = substr($relativePath, strlen($prefix));

    if (
        $fileName === '' ||
        basename($fileName) !== $fileName
    ) {
        return;
    }

    $baseDirectory = realpath(__DIR__ . '/../uploads/pengaturan');

    if ($baseDirectory === false) {
        return;
    }

    $filePath = $baseDirectory . DIRECTORY_SEPARATOR . $fileName;

    if (is_file($filePath)) {
        @unlink($filePath);
    }
}

// =====================================================
// FLASH MESSAGE
// =====================================================
$flash = $_SESSION['pengaturan_flash'] ?? null;
unset($_SESSION['pengaturan_flash']);

// =====================================================
// DEFAULT DATA
// =====================================================
$pengaturan = [
    'id' => 0,
    'nama_toko' => 'Toko Malaya',
    'tagline' => '',
    'deskripsi' => '',
    'logo' => null,
    'favicon' => null,
    'email' => '',
    'telepon' => '',
    'whatsapp' => '',
    'alamat' => ''
];

$pesanError = '';
$uploadDirectory = __DIR__ . '/../uploads/pengaturan';

// =====================================================
// AMBIL PENGATURAN TOKO
// =====================================================
try {
    $sql = "
        SELECT
            id,
            nama_toko,
            tagline,
            deskripsi,
            logo,
            favicon,
            email,
            telepon,
            whatsapp,
            alamat
        FROM pengaturan_toko
        ORDER BY id ASC
        LIMIT 1
    ";

    $result = mysqli_query($conn, $sql);

    if (!$result) {
        throw new RuntimeException('Gagal mengambil pengaturan toko.');
    }

    $row = mysqli_fetch_assoc($result);

    if ($row) {
        $pengaturan = array_merge($pengaturan, $row);
    }

    mysqli_free_result($result);

} catch (Throwable $e) {
    error_log('[PENGATURAN TOKO] ' . $e->getMessage());

    $pesanError = 'Pengaturan toko belum dapat dimuat. Periksa koneksi database.';
}

// =====================================================
// PROSES SIMPAN
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadedFiles = [];

    try {
        // Validasi CSRF dari config/security.php.
        require_csrf();

        if (!isset($conn) || !($conn instanceof mysqli)) {
            throw new RuntimeException('Koneksi database tidak tersedia.');
        }

        $namaToko = trim((string) ($_POST['nama_toko'] ?? ''));
        $tagline = trim((string) ($_POST['tagline'] ?? ''));
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $telepon = trim((string) ($_POST['telepon'] ?? ''));
        $whatsapp = trim((string) ($_POST['whatsapp'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));

        // ---------------------------------------------
        // VALIDASI INPUT
        // ---------------------------------------------
        if ($namaToko === '') {
            throw new RuntimeException('Nama toko wajib diisi.');
        }

        if (mb_strlen($namaToko) > 150) {
            throw new RuntimeException('Nama toko maksimal 150 karakter.');
        }

        if (mb_strlen($tagline) > 255) {
            throw new RuntimeException('Tagline maksimal 255 karakter.');
        }

        if (mb_strlen($email) > 150) {
            throw new RuntimeException('Email maksimal 150 karakter.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Format email tidak valid.');
        }

        if (mb_strlen($telepon) > 30 || mb_strlen($whatsapp) > 30) {
            throw new RuntimeException('Nomor telepon maksimal 30 karakter.');
        }

        if (
            preg_match('/[\x00-\x1F\x7F]/', $telepon) ||
            preg_match('/[\x00-\x1F\x7F]/', $whatsapp)
        ) {
            throw new RuntimeException('Nomor kontak mengandung karakter tidak valid.');
        }

        // ---------------------------------------------
        // SIAPKAN DIREKTORI
        // ---------------------------------------------
        siapkanDirektoriUpload($uploadDirectory);

        // Ambil data lama untuk mempertahankan gambar
        // apabila pengguna tidak mengunggah gambar baru.
        $logoLama = $pengaturan['logo'] ?? null;
        $faviconLama = $pengaturan['favicon'] ?? null;

        $logoBaru = $logoLama;
        $faviconBaru = $faviconLama;

        // ---------------------------------------------
        // UPLOAD LOGO
        // ---------------------------------------------
        $hasilLogo = simpanGambarPengaturan(
            $_FILES['logo'] ?? [],
            'logo',
            $uploadDirectory
        );

        if ($hasilLogo !== null) {
            $logoBaru = $hasilLogo;
            $uploadedFiles[] = $hasilLogo;
        }

        // ---------------------------------------------
        // UPLOAD FAVICON
        // ---------------------------------------------
        $hasilFavicon = simpanGambarPengaturan(
            $_FILES['favicon'] ?? [],
            'favicon',
            $uploadDirectory
        );

        if ($hasilFavicon !== null) {
            $faviconBaru = $hasilFavicon;
            $uploadedFiles[] = $hasilFavicon;
        }

        // ---------------------------------------------
        // SIMPAN KE DATABASE
        // ---------------------------------------------
        mysqli_begin_transaction($conn);

        if ((int) $pengaturan['id'] > 0) {
            $sqlUpdate = "
                UPDATE pengaturan_toko
                SET
                    nama_toko = ?,
                    tagline = ?,
                    deskripsi = ?,
                    logo = ?,
                    favicon = ?,
                    email = ?,
                    telepon = ?,
                    whatsapp = ?,
                    alamat = ?
                WHERE id = ?
            ";

            $stmt = mysqli_prepare($conn, $sqlUpdate);

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan penyimpanan pengaturan.');
            }

            $idPengaturan = (int) $pengaturan['id'];

            mysqli_stmt_bind_param(
                $stmt,
                'sssssssssi',
                $namaToko,
                $tagline,
                $deskripsi,
                $logoBaru,
                $faviconBaru,
                $email,
                $telepon,
                $whatsapp,
                $alamat,
                $idPengaturan
            );

        } else {
            $sqlInsert = "
                INSERT INTO pengaturan_toko (
                    nama_toko,
                    tagline,
                    deskripsi,
                    logo,
                    favicon,
                    email,
                    telepon,
                    whatsapp,
                    alamat
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = mysqli_prepare($conn, $sqlInsert);

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan data pengaturan.');
            }

            mysqli_stmt_bind_param(
                $stmt,
                'sssssssss',
                $namaToko,
                $tagline,
                $deskripsi,
                $logoBaru,
                $faviconBaru,
                $email,
                $telepon,
                $whatsapp,
                $alamat
            );
        }

        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            throw new RuntimeException('Gagal menyimpan pengaturan toko.');
        }

        mysqli_stmt_close($stmt);

        mysqli_commit($conn);

        // Hapus gambar lama setelah penyimpanan berhasil.
        if ($logoBaru !== $logoLama) {
            hapusGambarLama($logoLama);
        }

        if ($faviconBaru !== $faviconLama) {
            hapusGambarLama($faviconLama);
        }

        pengaturanRedirect('Pengaturan toko berhasil disimpan.');

    } catch (Throwable $e) {
        try {
            if (isset($conn) && $conn instanceof mysqli) {
                mysqli_rollback($conn);
            }
        } catch (Throwable $rollbackError) {
            error_log('[PENGATURAN ROLLBACK] ' . $rollbackError->getMessage());
        }

        // Hapus file baru jika penyimpanan database gagal.
        foreach ($uploadedFiles as $relativePath) {
            hapusGambarLama($relativePath);
        }

        error_log('[PENGATURAN TOKO] ' . $e->getMessage());

        $pesanError = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Terjadi kesalahan saat menyimpan pengaturan toko.';
    }
}

// =====================================================
// INISIALISASI TAMPILAN
// =====================================================
$inisial = strtoupper(substr($namaUser, 0, 1));

$logoPreview = !empty($pengaturan['logo'])
    ? '../' . ltrim($pengaturan['logo'], '/')
    : '../assets/SembakoKu (3).png';

$faviconPreview = !empty($pengaturan['favicon'])
    ? '../' . ltrim($pengaturan['favicon'], '/')
    : '';

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pengaturan Toko - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<?php if ($faviconPreview !== ''): ?>
<link rel="icon" href="<?= e($faviconPreview) ?>">
<?php endif; ?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f5f7fb;
    color: #24364b;
}

/* =====================================================
   TOPBAR
===================================================== */
.topbar {
    height: 72px;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    background: #fff;
    border-bottom: 1px solid #e3e9f1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 28px;
    z-index: 900;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.menu-btn {
    width: 39px;
    height: 39px;
    border: 1px solid #e3e9f1;
    border-radius: 9px;
    background: #fff;
    color: #38516c;
    font-size: 17px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.menu-btn:hover {
    background: #f1f6fc;
    color: #0879e8;
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
}

.brand-logo {
    width: 43px;
    height: 43px;
    object-fit: contain;
}

.brand-text strong {
    display: block;
    font-size: 16px;
    color: #173b63;
}

.brand-text small {
    display: block;
    margin-top: 3px;
    font-size: 11px;
    color: #8998a9;
}

.topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #536579;
    font-size: 13px;
}

.user-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #e5f1ff;
    color: #0879e8;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: bold;
}

/* =====================================================
   DRAWER
===================================================== */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(19, 38, 59, .35);
    z-index: 999;
    opacity: 0;
    visibility: hidden;
    transition: .25s;
}

.menu-overlay.show {
    opacity: 1;
    visibility: visible;
}

.drawer {
    width: 335px;
    max-width: 86%;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #fff;
    z-index: 1000;
    transform: translateX(-100%);
    transition: .28s ease;
    display: flex;
    flex-direction: column;
    box-shadow: 8px 0 30px rgba(20, 48, 80, .08);
}

.drawer.show {
    transform: translateX(0);
}

.drawer-header {
    min-height: 75px;
    padding: 14px 22px;
    border-bottom: 1px solid #edf0f5;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.drawer-brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.drawer-brand img {
    width: 43px;
    height: 43px;
    object-fit: contain;
}

.drawer-brand strong {
    display: block;
    color: #173b63;
    font-size: 15px;
}

.drawer-brand small {
    display: block;
    margin-top: 3px;
    color: #8998a9;
    font-size: 11px;
}

.close-drawer {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: #f3f6fa;
    color: #64778b;
    cursor: pointer;
    font-size: 15px;
}

.drawer-profile {
    margin: 17px 18px 12px;
    padding: 13px;
    border: 1px solid #e9eef5;
    border-radius: 11px;
    display: flex;
    align-items: center;
    gap: 11px;
    background: #fbfcfe;
}

.drawer-profile .user-avatar {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
}

.drawer-profile strong {
    display: block;
    font-size: 13px;
    color: #29435e;
}

.drawer-profile small {
    display: block;
    margin-top: 4px;
    color: #8a99a9;
    font-size: 11px;
}

.drawer-menu {
    flex: 1;
    overflow-y: auto;
    padding: 9px 15px 20px;
}

.menu-label {
    padding: 12px 11px 9px;
    color: #9aa8b8;
    font-size: 10px;
    font-weight: bold;
    letter-spacing: 1px;
}

.drawer-menu a {
    min-height: 42px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    margin-bottom: 4px;
    border-radius: 9px;
    text-decoration: none;
    color: #62758a;
    font-size: 13px;
    transition: .2s;
}

.drawer-menu a i,
.drawer-menu a .menu-icon {
    width: 19px;
    text-align: center;
    font-size: 14px;
}

.drawer-menu a:hover {
    color: #0879e8;
    background: #f0f6ff;
}

.drawer-menu a.active {
    color: #0879e8;
    background: #e5f1ff;
    font-weight: bold;
}

.drawer-footer {
    padding: 12px 15px 17px;
    border-top: 1px solid #edf0f5;
}

.drawer-footer button {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 12px;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #d64b4b;
    text-align: left;
    font-size: 13px;
    cursor: pointer;
}

.drawer-footer button:hover {
    background: #fff1f1;
}

/* =====================================================
   MAIN
===================================================== */
.main {
    max-width: 1150px;
    margin: 0 auto;
    padding: 105px 24px 55px;
}

.page-header {
    margin-bottom: 22px;
}

.page-header h1 {
    color: #173b63;
    font-size: 27px;
    margin-bottom: 7px;
}

.page-header p {
    color: #8493a5;
    font-size: 13px;
    line-height: 1.6;
}

/* =====================================================
   ALERT
===================================================== */
.alert {
    padding: 13px 15px;
    margin-bottom: 18px;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
}

.alert-success {
    border: 1px solid #bde8ce;
    background: #effbf3;
    color: #187344;
}

.alert-error {
    border: 1px solid #f3caca;
    background: #fff1f1;
    color: #bd3939;
}

/* =====================================================
   CARD
===================================================== */
.section-card {
    padding: 22px;
    margin-bottom: 18px;
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 13px;
    box-shadow: 0 2px 8px rgba(25, 55, 90, .035);
}

.section-header {
    margin-bottom: 20px;
}

.section-header h3 {
    color: #203d5c;
    font-size: 15px;
    margin-bottom: 6px;
}

.section-header p {
    color: #8a99a9;
    font-size: 11px;
    line-height: 1.6;
}

/* =====================================================
   FORM
===================================================== */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    color: #53677e;
    font-size: 12px;
    font-weight: 600;
}

.form-group label span {
    color: #dc4545;
}

.form-control {
    width: 100%;
    min-height: 42px;
    padding: 10px 12px;
    border: 1px solid #dfe6ee;
    border-radius: 8px;
    outline: none;
    background: #fff;
    color: #34485e;
    font-size: 12px;
    transition: .2s;
}

.form-control:focus {
    border-color: #0879e8;
    box-shadow: 0 0 0 3px rgba(8, 121, 232, .08);
}

textarea.form-control {
    min-height: 105px;
    resize: vertical;
    line-height: 1.6;
}

.help-text {
    color: #98a5b3;
    font-size: 10px;
    line-height: 1.5;
}

/* =====================================================
   IMAGE UPLOAD
===================================================== */
.image-upload-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

.image-upload-box {
    min-width: 0;
    padding: 17px;
    border: 1px solid #e5ebf2;
    border-radius: 11px;
    background: #fbfcfe;
}

.image-upload-box h4 {
    color: #344b63;
    font-size: 12px;
    margin-bottom: 12px;
}

.image-preview {
    width: 100%;
    height: 145px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 13px;
    padding: 12px;
    border: 1px dashed #d5dfeb;
    border-radius: 9px;
    background: #fff;
    overflow: hidden;
}

.image-preview img {
    max-width: 100%;
    max-height: 115px;
    object-fit: contain;
}

.image-preview.favicon-preview {
    height: 115px;
}

.image-preview.favicon-preview img {
    width: 64px;
    height: 64px;
    object-fit: contain;
}

.upload-input {
    width: 100%;
    color: #687b90;
    font-size: 11px;
}

.upload-input::file-selector-button {
    padding: 8px 10px;
    margin-right: 8px;
    border: 0;
    border-radius: 7px;
    background: #eaf4ff;
    color: #0879e8;
    font-size: 11px;
    cursor: pointer;
}

/* =====================================================
   ACTIONS
===================================================== */
.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #edf0f5;
}

.btn-save {
    min-height: 41px;
    padding: 0 18px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 0;
    border-radius: 8px;
    background: #0879e8;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
}

.btn-save:hover {
    background: #0867c4;
}

.note {
    margin-top: 8px;
    color: #98a5b3;
    font-size: 10px;
    line-height: 1.6;
}

/* =====================================================
   RESPONSIVE
===================================================== */
@media (max-width: 700px) {
    .topbar {
        padding: 0 16px;
    }

    .brand-logo {
        width: 38px;
        height: 38px;
    }

    .brand-text strong {
        font-size: 14px;
    }

    .main {
        padding: 96px 17px 35px;
    }

    .page-header h1 {
        font-size: 23px;
    }

    .section-card {
        padding: 16px;
    }

    .form-grid,
    .image-upload-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 480px) {
    .brand-text small {
        display: none;
    }

    .topbar-user span {
        display: none;
    }

    .page-header h1 {
        font-size: 21px;
    }

    .form-actions {
        flex-direction: column;
    }

    .btn-save {
        width: 100%;
    }
}
</style>
</head>

<body>

<!-- =====================================================
     OVERLAY
===================================================== -->
<div
    class="menu-overlay"
    id="menuOverlay"
    onclick="closeMenu()"
></div>

<!-- =====================================================
     DRAWER
===================================================== -->
<aside class="drawer" id="drawer">

    <div class="drawer-header">
        <div class="drawer-brand">
            <img src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>">

            <div>
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>
        </div>

        <button
            type="button"
            class="close-drawer"
            onclick="closeMenu()"
            aria-label="Tutup menu"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <div class="drawer-profile">
        <div class="user-avatar"><?= e($inisial) ?></div>

        <div>
            <strong><?= e($namaUser) ?></strong>
            <small><?= e(ucfirst($role)) ?></small>
        </div>
    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php">
            <span class="menu-icon">🏠</span>
            Dashboard
        </a>

        <a href="produk.php">
            <span class="menu-icon">📦</span>
            Produk dan Kategori
        </a>

        <a href="voucher.php">
            <span class="menu-icon">🎟️</span>
            Promo & Voucher
        </a>

        <a href="pengguna.php">
            <span class="menu-icon">👥</span>
            Pengguna
        </a>

        <a href="crm_pelanggan.php">
            <span class="menu-icon">💙</span>
            CRM
        </a>

        <a href="stok.php">
            <span class="menu-icon">📦</span>
            Stok & Supplier
        </a>

        <a href="pengeluaran.php">
            <span class="menu-icon">🧾</span>
            Pengeluaran
        </a>

        <a href="laporan.php">
            <span class="menu-icon">📊</span>
            Laporan
        </a>

        <a href="retur.php">
            <span class="menu-icon">↩️</span>
            Manajemen Retur
        </a>

        <a href="blog.php">
            <span class="menu-icon">📰</span>
            Blog / Berita
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php">
            <span class="menu-icon">🗓️</span>
            Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php">
            <span class="menu-icon">💰</span>
            Penggajian Karyawan
        </a>

        <a href="pengajuan_cuti.php">
            <span class="menu-icon">📝</span>
            Pengajuan Cuti & Izin
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php">
            <span class="menu-icon">👤</span>
            Profil
        </a>

        <a href="pengaturan.php" class="active" aria-current="page">
            <span class="menu-icon">⚙️</span>
            Pengaturan Toko
        </a>


    </nav>

    <div class="drawer-footer">
        <form method="POST" action="../auth/logout.php">
            <?= csrf_field() ?>

            <button
                type="submit"
                onclick="return confirm('Yakin ingin keluar?')"
            >
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Keluar</span>
            </button>
        </form>
    </div>

</aside>

<!-- =====================================================
     TOPBAR
===================================================== -->
<header class="topbar">

    <div class="topbar-left">

        <button
            type="button"
            class="menu-btn"
            onclick="toggleMenu()"
            aria-label="Buka menu"
            aria-controls="drawer"
            aria-expanded="false"
            id="menuButton"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="brand">
            <img
                class="brand-logo"
                src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
            >

            <div class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <small>Panel Admin</small>
            </div>
        </div>

    </div>

    <div class="topbar-user">
        <div class="user-avatar"><?= e($inisial) ?></div>
        <span>Halo, <?= e($namaUser) ?></span>
    </div>

</header>

<!-- =====================================================
     MAIN CONTENT
===================================================== -->
<main class="main">

    <div class="page-header">
        <h1>Pengaturan Toko</h1>
        <p>
            Kelola identitas, informasi kontak, dan tampilan toko.
        </p>
    </div>

    <?php if ($flash && !empty($flash['message'])): ?>
        <div class="alert alert-<?= e($flash['type'] ?? 'success') ?>" role="alert">
            <i class="fa-solid fa-circle-check"></i>
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($pesanError !== ''): ?>
        <div class="alert alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= e($pesanError) ?>
        </div>
    <?php endif; ?>

    <form
        method="POST"
        action="pengaturan.php"
        enctype="multipart/form-data"
    >

        <?= csrf_field() ?>

        <!-- IDENTITAS TOKO -->
        <section class="section-card">

            <div class="section-header">
                <h3>
                    <i class="fa-solid fa-store"></i>
                    Identitas Toko
                </h3>

                <p>
                    Informasi utama yang menggambarkan identitas toko.
                </p>
            </div>

            <div class="form-grid">

                <div class="form-group full">
                    <label for="nama_toko">
                        Nama Toko <span>*</span>
                    </label>

                    <input
                        type="text"
                        id="nama_toko"
                        name="nama_toko"
                        class="form-control"
                        maxlength="150"
                        value="<?= e($pengaturan['nama_toko']) ?>"
                        placeholder="Masukkan nama toko"
                        required
                    >
                </div>

                <div class="form-group full">
                    <label for="tagline">Tagline Toko</label>

                    <input
                        type="text"
                        id="tagline"
                        name="tagline"
                        class="form-control"
                        maxlength="255"
                        value="<?= e($pengaturan['tagline']) ?>"
                        placeholder="Contoh: Belanja mudah dan hemat"
                    >
                </div>

                <div class="form-group full">
                    <label for="deskripsi">Deskripsi Toko</label>

                    <textarea
                        id="deskripsi"
                        name="deskripsi"
                        class="form-control"
                        placeholder="Tuliskan deskripsi singkat toko..."
                    ><?= e($pengaturan['deskripsi']) ?></textarea>
                </div>

            </div>

        </section>

        <!-- LOGO DAN FAVICON -->
        <section class="section-card">

            <div class="section-header">
                <h3>
                    <i class="fa-solid fa-images"></i>
                    Identitas Visual
                </h3>

                <p>
                    Unggah logo dan favicon yang digunakan untuk identitas toko.
                </p>
            </div>

            <div class="image-upload-grid">

                <div class="image-upload-box">

                    <h4>Logo Toko</h4>

                    <div class="image-preview">
                        <img
                            src="<?= e($logoPreview) ?>"
                            id="logoPreview"
                            alt="Pratinjau logo toko"
                        >
                    </div>

                    <input
                        type="file"
                        name="logo"
                        id="logo"
                        class="upload-input"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <p class="help-text">
                        Format JPG, PNG, atau WEBP. Maksimal 2 MB.
                        Kosongkan jika tidak ingin mengganti logo.
                    </p>

                </div>

                <div class="image-upload-box">

                    <h4>Favicon</h4>

                    <div class="image-preview favicon-preview">
                        <img
                            src="<?= e($faviconPreview !== '' ? $faviconPreview : $logoPreview) ?>"
                            id="faviconPreview"
                            alt="Pratinjau favicon"
                        >
                    </div>

                    <input
                        type="file"
                        name="favicon"
                        id="favicon"
                        class="upload-input"
                        accept=".jpg,.jpeg,.png,.webp,.ico,image/jpeg,image/png,image/webp,image/x-icon"
                    >

                    <p class="help-text">
                        Format ICO, PNG, JPG, atau WEBP. Maksimal 2 MB.
                        Kosongkan jika tidak ingin mengganti favicon.
                    </p>

                </div>

            </div>

        </section>

        <!-- KONTAK TOKO -->
        <section class="section-card">

            <div class="section-header">
                <h3>
                    <i class="fa-solid fa-address-card"></i>
                    Informasi Kontak
                </h3>

                <p>
                    Informasi yang dapat digunakan pelanggan untuk menghubungi toko.
                </p>
            </div>

            <div class="form-grid">

                <div class="form-group">
                    <label for="email">Email Toko</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        maxlength="150"
                        value="<?= e($pengaturan['email']) ?>"
                        placeholder="email@contoh.com"
                    >
                </div>

                <div class="form-group">
                    <label for="telepon">Nomor Telepon</label>

                    <input
                        type="text"
                        id="telepon"
                        name="telepon"
                        class="form-control"
                        maxlength="30"
                        value="<?= e($pengaturan['telepon']) ?>"
                        placeholder="Contoh: 021123456"
                    >
                </div>

                <div class="form-group full">
                    <label for="whatsapp">Nomor WhatsApp</label>

                    <input
                        type="text"
                        id="whatsapp"
                        name="whatsapp"
                        class="form-control"
                        maxlength="30"
                        value="<?= e($pengaturan['whatsapp']) ?>"
                        placeholder="Contoh: 628123456789"
                    >

                    <p class="help-text">
                        Masukkan nomor WhatsApp dengan kode negara jika diperlukan.
                    </p>
                </div>

                <div class="form-group full">
                    <label for="alamat">Alamat Toko</label>

                    <textarea
                        id="alamat"
                        name="alamat"
                        class="form-control"
                        placeholder="Masukkan alamat lengkap toko..."
                    ><?= e($pengaturan['alamat']) ?></textarea>
                </div>

            </div>

        </section>

        <!-- ACTION -->
        <div class="form-actions">

            <button type="submit" class="btn-save">
                <i class="fa-solid fa-floppy-disk"></i>
                Simpan Pengaturan
            </button>

        </div>

        <p class="note">
            Pastikan informasi yang dimasukkan sudah benar sebelum menyimpan.
            File gambar dibatasi maksimal 2 MB per file.
        </p>

    </form>

</main>

<script>
// =====================================================
// DRAWER MENU
// =====================================================
const drawer = document.getElementById('drawer');
const menuOverlay = document.getElementById('menuOverlay');
const menuButton = document.getElementById('menuButton');

function openMenu() {
    drawer.classList.add('show');
    menuOverlay.classList.add('show');
    menuButton.setAttribute('aria-expanded', 'true');
}

function closeMenu() {
    drawer.classList.remove('show');
    menuOverlay.classList.remove('show');
    menuButton.setAttribute('aria-expanded', 'false');
}

function toggleMenu() {
    if (drawer.classList.contains('show')) {
        closeMenu();
    } else {
        openMenu();
    }
}

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeMenu();
    }
});

// =====================================================
// IMAGE PREVIEW
// =====================================================
function previewImage(inputId, previewId) {
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);

    input.addEventListener('change', function() {
        const file = this.files && this.files[0];

        if (!file) {
            return;
        }

        const allowedTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/x-icon',
            'image/vnd.microsoft.icon'
        ];

        if (!allowedTypes.includes(file.type)) {
            alert('Format file gambar tidak didukung.');
            this.value = '';
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran gambar maksimal 2 MB.');
            this.value = '';
            return;
        }

        if (file.type === 'image/x-icon' || file.type === 'image/vnd.microsoft.icon') {
            // Pratinjau ICO dapat berbeda dukungannya antar-browser.
            preview.src = URL.createObjectURL(file);
            return;
        }

        const reader = new FileReader();

        reader.onload = function(event) {
            preview.src = event.target.result;
        };

        reader.readAsDataURL(file);
    });
}

previewImage('logo', 'logoPreview');
previewImage('favicon', 'faviconPreview');
</script>

</body>
</html>
