<?php
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/pengaturan_toko.php';

// =========================================================
// PENGATURAN TOKO
// =========================================================
$pengaturanToko = ambilPengaturanToko($conn);

function profil_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Ubah path aset dari database menjadi URL relatif dari folder pelanggan.
 * Mendukung path seperti uploads/logo.png, assets/logo.png,
 * ../uploads/logo.png, maupun URL HTTP(S).
 */
function profil_asset_url(?string $path, string $fallback = ''): string
{
    $path = trim((string) $path);

    if ($path === '') {
        $path = trim($fallback);
    }

    if ($path === '') {
        return '';
    }

    if (preg_match('~^(https?://|data:)~i', $path)) {
        return $path;
    }

    $path = str_replace('\\', '/', $path);

    if (strpos($path, '../') === 0) {
        return $path;
    }

    $path = ltrim($path, '/');

    // Path relatif dari root aplikasi.
    return '../' . $path;
}

function profil_log(Throwable $exception): void
{
    error_log('[Pelanggan Profil] ' . $exception->getMessage());
}

function profil_error(string $message): void
{
    throw new RuntimeException($message);
}

function profil_initial(string $name): string
{
    $name = trim($name);

    if ($name === '') {
        return 'P';
    }

    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    }

    return strtoupper(substr($name, 0, 1));
}

function profil_file_path(string $filename, string $directory): ?string
{
    if (!preg_match('/^profil_[0-9]+_[a-f0-9]{16}\.(jpg|png|webp)$/i', $filename)) {
        return null;
    }

    return $directory . $filename;
}

// =========================================================
// AUTHENTICATION
// =========================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'pelanggan') {
    header('Location: ../index.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$upload_dir = __DIR__ . '/../uploads/profil/';
$upload_url = '../uploads/profil/';

$pesan = '';
$tipe_pesan = '';

// =========================================================
// FOLDER UPLOAD
// =========================================================
if (!is_dir($upload_dir)) {
    if (!@mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        error_log('[Pelanggan Profil] Folder upload tidak dapat dibuat.');
    }
}

// =========================================================
// AMBIL DATA PENGGUNA
// =========================================================
$data_user = null;

try {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_user, nama, email, password, foto_profil
         FROM users
         WHERE id_user = ?
         LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query pengguna.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id_user);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $data_user = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);
} catch (Throwable $exception) {
    profil_log($exception);
}

if (!$data_user) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]);
    }

    session_destroy();
    header('Location: ../auth/login.php');
    exit;
}

$nama = (string) $data_user['nama'];
$email = (string) $data_user['email'];
$foto_profil = (string) ($data_user['foto_profil'] ?? '');

// =========================================================
// HITUNG KERANJANG
// =========================================================
$total_keranjang = 0;

try {
    $cek_keranjang = mysqli_query($conn, "SHOW TABLES LIKE 'keranjang'");

    if ($cek_keranjang && mysqli_num_rows($cek_keranjang) > 0) {
        $stmt_cart = mysqli_prepare(
            $conn,
            "SELECT COALESCE(SUM(jumlah), 0) AS total
             FROM keranjang
             WHERE id_user = ?"
        );

        if ($stmt_cart) {
            mysqli_stmt_bind_param($stmt_cart, 'i', $id_user);
            mysqli_stmt_execute($stmt_cart);
            $result_cart = mysqli_stmt_get_result($stmt_cart);
            $data_cart = $result_cart ? mysqli_fetch_assoc($result_cart) : null;
            $total_keranjang = (int) ($data_cart['total'] ?? 0);
            mysqli_stmt_close($stmt_cart);
        }
    }
} catch (Throwable $exception) {
    profil_log($exception);
}

// =========================================================
// PROSES FORM POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!verify_csrf($_POST['csrf_token'] ?? '')) {
            profil_error('Sesi formulir tidak valid atau telah kedaluwarsa. Muat ulang halaman.');
        }

        $aksi = (string) ($_POST['aksi'] ?? '');

        // -------------------------------------------------
        // UPLOAD / GANTI FOTO
        // -------------------------------------------------
        if ($aksi === 'upload_foto') {
            if (!isset($_FILES['foto_profil']) || !is_array($_FILES['foto_profil'])) {
                profil_error('Silakan pilih foto terlebih dahulu.');
            }

            $file = $_FILES['foto_profil'];

            if (is_array($file['error'] ?? null)) {
                profil_error('Data upload tidak valid.');
            }

            $upload_error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

            if ($upload_error !== UPLOAD_ERR_OK) {
                if ($upload_error === UPLOAD_ERR_INI_SIZE || $upload_error === UPLOAD_ERR_FORM_SIZE) {
                    profil_error('Ukuran foto terlalu besar.');
                } elseif ($upload_error === UPLOAD_ERR_NO_FILE) {
                    profil_error('Silakan pilih foto terlebih dahulu.');
                } elseif ($upload_error === UPLOAD_ERR_PARTIAL) {
                    profil_error('Upload foto tidak selesai. Silakan coba kembali.');
                }

                profil_error('Foto gagal diupload.');
            }

            $tmp_name = (string) ($file['tmp_name'] ?? '');

            if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
                profil_error('File upload tidak valid.');
            }

            if (!isset($file['size']) || (int) $file['size'] <= 0 || (int) $file['size'] > 2 * 1024 * 1024) {
                profil_error('Ukuran foto maksimal 2 MB.');
            }

            if (!is_dir($upload_dir) || !is_writable($upload_dir)) {
                profil_error('Folder penyimpanan foto tidak tersedia.');
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            if (!$finfo) {
                profil_error('File foto tidak dapat diperiksa.');
            }

            $mime = finfo_file($finfo, $tmp_name);
            finfo_close($finfo);

            $mime_allowed = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($mime_allowed[$mime])) {
                profil_error('Format foto harus JPG, JPEG, atau WEBP.');
            }

            $image_info = @getimagesize($tmp_name);

            if (
                $image_info === false ||
                empty($image_info[0]) ||
                empty($image_info[1]) ||
                $image_info[0] > 10000 ||
                $image_info[1] > 10000
            ) {
                profil_error('File atau dimensi foto tidak valid.');
            }

            $nama_file_baru = 'profil_' . $id_user . '_' . bin2hex(random_bytes(8)) . '.' . $mime_allowed[$mime];
            $tujuan = $upload_dir . $nama_file_baru;

            if (!move_uploaded_file($tmp_name, $tujuan)) {
                profil_error('Foto gagal diupload.');
            }

            $stmt_upload = mysqli_prepare(
                $conn,
                "UPDATE users SET foto_profil = ? WHERE id_user = ?"
            );

            if (!$stmt_upload) {
                @unlink($tujuan);
                profil_error('Foto gagal disimpan ke database.');
            }

            mysqli_stmt_bind_param($stmt_upload, 'si', $nama_file_baru, $id_user);
            $berhasil = mysqli_stmt_execute($stmt_upload);
            mysqli_stmt_close($stmt_upload);

            if (!$berhasil) {
                @unlink($tujuan);
                profil_error('Foto gagal disimpan ke database.');
            }

            $foto_lama_path = profil_file_path($foto_profil, $upload_dir);

            if ($foto_lama_path !== null && is_file($foto_lama_path) && $foto_lama_path !== $tujuan) {
                @unlink($foto_lama_path);
            }

            $foto_profil = $nama_file_baru;
            $pesan = 'Foto profil berhasil diperbarui.';
            $tipe_pesan = 'success';
        }

        // -------------------------------------------------
        // HAPUS FOTO
        // -------------------------------------------------
        elseif ($aksi === 'hapus_foto') {
            if ($foto_profil === '') {
                profil_error('Tidak ada foto profil yang dapat dihapus.');
            }

            $stmt_delete = mysqli_prepare(
                $conn,
                "UPDATE users SET foto_profil = NULL WHERE id_user = ?"
            );

            if (!$stmt_delete) {
                profil_error('Foto profil gagal dihapus.');
            }

            mysqli_stmt_bind_param($stmt_delete, 'i', $id_user);
            $berhasil = mysqli_stmt_execute($stmt_delete);
            mysqli_stmt_close($stmt_delete);

            if (!$berhasil) {
                profil_error('Foto profil gagal dihapus.');
            }

            $foto_lama_path = profil_file_path($foto_profil, $upload_dir);

            if ($foto_lama_path !== null && is_file($foto_lama_path)) {
                @unlink($foto_lama_path);
            }

            $foto_profil = '';
            $pesan = 'Foto profil berhasil dihapus.';
            $tipe_pesan = 'success';
        }

        // -------------------------------------------------
        // UPDATE INFORMASI PROFIL
        // -------------------------------------------------
        elseif ($aksi === 'update_profil') {
            $nama_baru = trim((string) ($_POST['nama'] ?? ''));
            $email_baru = trim((string) ($_POST['email'] ?? ''));

            $panjang_nama = function_exists('mb_strlen')
                ? mb_strlen($nama_baru, 'UTF-8')
                : strlen($nama_baru);

            if ($nama_baru === '') {
                profil_error('Nama tidak boleh kosong.');
            }

            if ($panjang_nama > 100) {
                profil_error('Nama maksimal 100 karakter.');
            }

            if ($email_baru === '' || !filter_var($email_baru, FILTER_VALIDATE_EMAIL)) {
                profil_error('Format email tidak valid.');
            }

            if (strlen($email_baru) > 150) {
                profil_error('Email maksimal 150 karakter.');
            }

            $stmt_update = mysqli_prepare(
                $conn,
                "UPDATE users SET nama = ?, email = ? WHERE id_user = ?"
            );

            if (!$stmt_update) {
                profil_error('Profil gagal diperbarui.');
            }

            mysqli_stmt_bind_param($stmt_update, 'ssi', $nama_baru, $email_baru, $id_user);
            $berhasil = mysqli_stmt_execute($stmt_update);
            $error_number = mysqli_stmt_errno($stmt_update);
            mysqli_stmt_close($stmt_update);

            if (!$berhasil) {
                if ($error_number === 1062) {
                    profil_error('Email tersebut sudah digunakan oleh akun lain.');
                }

                profil_error('Profil gagal diperbarui.');
            }

            $nama = $nama_baru;
            $email = $email_baru;
            $data_user['nama'] = $nama_baru;
            $data_user['email'] = $email_baru;

            $_SESSION['nama'] = $nama_baru;
            $_SESSION['email'] = $email_baru;

            $pesan = 'Profil berhasil diperbarui.';
            $tipe_pesan = 'success';
        }

        // -------------------------------------------------
        // UPDATE PASSWORD
        // -------------------------------------------------
        elseif ($aksi === 'update_password') {
            $password_lama = $_POST['password_lama'] ?? '';
            $password_baru = $_POST['password_baru'] ?? '';
            $konfirmasi = $_POST['konfirmasi_password'] ?? '';

            if (!is_string($password_lama) || $password_lama === '') {
                profil_error('Password lama wajib diisi.');
            }

            if (!is_string($password_baru) || $password_baru === '') {
                profil_error('Password baru wajib diisi.');
            }

            if (strlen($password_baru) < 6) {
                profil_error('Password baru minimal 6 karakter.');
            }

            if (strlen($password_baru) > 4096) {
                profil_error('Password baru terlalu panjang.');
            }

            if (!is_string($konfirmasi) || $password_baru !== $konfirmasi) {
                profil_error('Konfirmasi password tidak cocok.');
            }

            $password_db = (string) ($data_user['password'] ?? '');

            if ($password_db === '' || !password_verify($password_lama, $password_db)) {
                profil_error('Password lama tidak benar.');
            }

            $password_hash = password_hash($password_baru, PASSWORD_DEFAULT);

            if ($password_hash === false) {
                profil_error('Password baru gagal diproses.');
            }

            $stmt_password = mysqli_prepare(
                $conn,
                "UPDATE users SET password = ? WHERE id_user = ?"
            );

            if (!$stmt_password) {
                profil_error('Password gagal diubah.');
            }

            mysqli_stmt_bind_param($stmt_password, 'si', $password_hash, $id_user);
            $berhasil = mysqli_stmt_execute($stmt_password);
            mysqli_stmt_close($stmt_password);

            if (!$berhasil) {
                profil_error('Password gagal diubah.');
            }

            $data_user['password'] = $password_hash;
            $pesan = 'Password berhasil diubah.';
            $tipe_pesan = 'success';
        } else {
            profil_error('Aksi tidak dikenali.');
        }
    } catch (RuntimeException $exception) {
        $pesan = $exception->getMessage();
        $tipe_pesan = 'error';
    } catch (Throwable $exception) {
        profil_log($exception);
        $pesan = 'Terjadi kesalahan pada sistem. Silakan coba kembali.';
        $tipe_pesan = 'error';
    }
}

// =========================================================
// DATA TAMPILAN
// =========================================================
$nama_toko = trim((string) ($pengaturanToko['nama_toko'] ?? 'Toko Malaya'));
if ($nama_toko === '') {
    $nama_toko = 'Toko Malaya';
}

$logo_toko = profil_asset_url(
    $pengaturanToko['logo'] ?? '',
    'assets/SembakoKu (3).png'
);

$favicon_toko = profil_asset_url(
    $pengaturanToko['favicon'] ?? '',
    $pengaturanToko['logo'] ?? 'assets/SembakoKu (3).png'
);

$foto_lama_path = profil_file_path($foto_profil, $upload_dir);
$foto_ada = $foto_lama_path !== null && is_file($foto_lama_path);
$foto_url = $foto_ada
    ? $upload_url . rawurlencode($foto_profil) . '?v=' . (string) @filemtime($foto_lama_path)
    : '';

$inisial = profil_initial($nama);
$token_csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - <?= profil_e($nama_toko) ?></title>
    <?php if ($favicon_toko !== ''): ?>
        <link rel="icon" href="<?= profil_e($favicon_toko) ?>">
    <?php endif; ?>

    <style>
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#f8fafc;color:#1f2937}
        body.menu-open{overflow:hidden}
        .navbar{position:sticky;top:0;z-index:1000;background:#fff;border-bottom:1px solid #e5e7eb;box-shadow:0 2px 10px rgba(15,23,42,.05)}
        .navbar-inner{position:relative;max-width:1200px;min-height:72px;margin:0 auto;padding:0 24px;display:flex;align-items:center;justify-content:space-between;gap:22px}
        .logo{display:flex;align-items:center;gap:10px;color:#153b63;text-decoration:none;flex-shrink:0}
        .logo-icon{width:42px;height:42px;display:flex;align-items:center;justify-content:center;background:#1677d2;border-radius:11px;overflow:hidden}
        .logo-icon img{width:36px;height:36px;object-fit:contain}
        .logo-text{font-size:20px;font-weight:bold}
        .menu-toggle{display:none;width:42px;height:42px;padding:0;border:1px solid #dbe3ec;border-radius:9px;background:#fff;cursor:pointer;align-items:center;justify-content:center;flex-direction:column;gap:5px;flex-shrink:0}
        .menu-toggle span{display:block;width:19px;height:2px;border-radius:5px;background:#1677d2;transition:transform .25s ease,opacity .2s ease}
        .menu-toggle.active span:nth-child(1){transform:translateY(7px) rotate(45deg)}
        .menu-toggle.active span:nth-child(2){opacity:0}
        .menu-toggle.active span:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
        .nav-menu{display:flex;align-items:center;gap:28px;margin-left:auto}
        .nav-menu a{position:relative;padding:26px 0;color:#4b5563;text-decoration:none;font-size:14px;font-weight:600;transition:color .2s ease}
        .nav-menu a:hover,.nav-menu a.active{color:#1677d2}
        .nav-menu a.active:after{content:"";position:absolute;left:0;right:0;bottom:17px;height:2px;background:#1677d2;border-radius:2px}
        .mobile-only{display:none}
        .nav-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
        .cart-button{position:relative;display:flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:9px;background:#f1f6fc;color:#1677d2;text-decoration:none;font-size:20px;transition:.2s ease;flex-shrink:0}
        .cart-button:hover{background:#e3effb;transform:translateY(-1px)}
        .cart-badge{position:absolute;top:-5px;right:-5px;min-width:19px;height:19px;padding:0 5px;display:flex;align-items:center;justify-content:center;background:#dc3545;color:#fff;border-radius:20px;font-size:10px;font-weight:bold}
        .profile-button{display:flex;align-items:center;gap:8px;padding:7px 12px 7px 8px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:9px;color:#1677d2;text-decoration:none;font-size:13px;font-weight:600}
        .profile-button:hover{border-color:#1677d2}
        .nav-profile-photo,.nav-profile-initial{width:28px;height:28px;border-radius:50%;flex-shrink:0}
        .nav-profile-photo{object-fit:cover;display:block}
        .nav-profile-initial{display:flex;align-items:center;justify-content:center;background:#e8f2fc;color:#1677d2;font-size:12px;font-weight:bold}
        .logout-form{margin:0}
        .logout-button{display:flex;align-items:center;justify-content:center;padding:10px 14px;border-radius:8px;background:#fff;border:1px solid #dbe3ec;color:#6b7280;font-size:13px;font-weight:bold;cursor:pointer;transition:.2s ease}
        .logout-button:hover{background:#f8fafc;color:#dc3545;border-color:#f1b5bc}
        .main{max-width:1200px;margin:0 auto;padding:40px 24px 60px}
        .page-header{margin-bottom:28px}
        .page-header h1{margin:0 0 7px;color:#153b63;font-size:28px}
        .page-header p{margin:0;color:#6b7280;font-size:14px}
        .alert{padding:13px 16px;margin-bottom:22px;border-radius:9px;font-size:14px;font-weight:600}
        .alert.success{color:#166534;background:#dcfce7;border:1px solid #bbf7d0}
        .alert.error{color:#b91c1c;background:#fee2e2;border:1px solid #fecaca}
        .profile-layout{display:grid;grid-template-columns:330px minmax(0,1fr);gap:24px;align-items:start}
        .profile-card,.form-card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;box-shadow:0 3px 12px rgba(15,23,42,.04)}
        .profile-card{padding:28px;text-align:center}
        .avatar-area{display:flex;flex-direction:column;align-items:center}
        .avatar{width:110px;height:110px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;background:#e8f2fc;color:#1677d2;border-radius:50%;font-size:42px;font-weight:bold;overflow:hidden;border:4px solid #fff;box-shadow:0 0 0 1px #dbe3ec,0 5px 15px rgba(15,23,42,.08)}
        .avatar img{width:100%;height:100%;object-fit:cover;display:block}
        .photo-actions{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:8px;margin-bottom:20px}
        .photo-button{position:relative;display:inline-flex;align-items:center;justify-content:center;min-height:35px;padding:8px 13px;border-radius:7px;font-family:inherit;font-size:12px;font-weight:bold;cursor:pointer;transition:.2s ease}
        .photo-button.primary{background:#1677d2;border:1px solid #1677d2;color:#fff}
        .photo-button.primary:hover{background:#1267b8;border-color:#1267b8}
        .photo-button.delete{background:#fff;border:1px solid #f1b5bc;color:#dc3545}
        .photo-button.delete:hover{background:#fff5f6}
        .photo-button input[type=file]{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}
        .photo-hint{margin:0 0 18px;color:#9ca3af;font-size:10px;line-height:1.5}
        .profile-card h2{margin:0 0 7px;color:#153b63;font-size:21px}
        .profile-email{margin:0;color:#6b7280;font-size:13px;word-break:break-word}
        .role-badge{display:inline-flex;align-items:center;justify-content:center;margin-top:18px;padding:7px 13px;background:#e8f2fc;color:#1677d2;border-radius:20px;font-size:12px;font-weight:bold}
        .profile-info{margin-top:26px;padding-top:22px;border-top:1px solid #edf0f3;text-align:left}
        .info-row{display:flex;align-items:flex-start;gap:12px;margin-bottom:17px}
        .info-row:last-child{margin-bottom:0}
        .info-icon{width:34px;height:34px;flex-shrink:0;display:flex;align-items:center;justify-content:center;background:#f1f6fc;border-radius:8px;font-size:16px}
        .info-content{min-width:0}
        .info-label{margin-bottom:3px;color:#9ca3af;font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:.4px}
        .info-value{color:#374151;font-size:13px;font-weight:600;word-break:break-word}
        .forms{display:flex;flex-direction:column;gap:24px}
        .form-card{padding:28px}
        .form-header{margin-bottom:24px;padding-bottom:17px;border-bottom:1px solid #edf0f3}
        .form-header h2{margin:0 0 5px;color:#153b63;font-size:19px}
        .form-header p{margin:0;color:#6b7280;font-size:13px}
        .form-group{margin-bottom:18px}
        .form-group:last-of-type{margin-bottom:22px}
        .form-group label{display:block;margin-bottom:7px;color:#374151;font-size:13px;font-weight:bold}
        .form-control{width:100%;min-height:45px;padding:11px 13px;border:1px solid #dbe3ec;border-radius:8px;outline:none;background:#fff;color:#1f2937;font-family:inherit;font-size:14px;transition:.2s ease}
        .form-control:focus{border-color:#1677d2;box-shadow:0 0 0 3px rgba(22,119,210,.09)}
        .input-wrap{position:relative}
        .password-input{padding-right:45px}
        .toggle-password{position:absolute;top:50%;right:11px;transform:translateY(-50%);width:30px;height:30px;border:0;background:transparent;color:#6b7280;cursor:pointer;font-size:16px}
        .toggle-password:hover{color:#1677d2}
        .form-hint{margin-top:6px;color:#9ca3af;font-size:11px}
        .button{display:inline-flex;align-items:center;justify-content:center;min-height:43px;padding:10px 18px;border:0;border-radius:8px;background:#1677d2;color:#fff;font-family:inherit;font-size:13px;font-weight:bold;cursor:pointer;transition:.2s ease}
        .button:hover{background:#1267b8;transform:translateY(-1px)}
        .footer{max-width:1200px;margin:0 auto;padding:0 24px 35px;color:#9ca3af;text-align:center;font-size:12px}
        @media(max-width:1050px){.profile-button{display:none}.nav-menu{gap:18px}.nav-menu a{font-size:13px}}
        @media(max-width:950px){.profile-layout{grid-template-columns:280px minmax(0,1fr)}}
        @media(max-width:900px){
            .navbar-inner{min-height:66px;padding:0 20px;gap:12px}
            .logo-icon{width:39px;height:39px}.logo-icon img{width:33px;height:33px}.logo-text{font-size:18px}
            .menu-toggle{display:flex;margin-left:auto}
            .nav-menu{position:absolute;top:100%;left:0;right:0;display:none;flex-direction:column;align-items:stretch;gap:0;margin:0;padding:10px 20px 16px;background:#fff;border-top:1px solid #edf0f3;border-bottom:1px solid #e5e7eb;box-shadow:0 8px 15px rgba(15,23,42,.08);z-index:1001}
            .nav-menu.active{display:flex}
            .nav-menu a{display:flex;align-items:center;min-height:44px;padding:11px 5px;border-bottom:1px solid #f1f3f5;font-size:14px}
            .nav-menu a:last-child{border-bottom:0}
            .nav-menu a.active:after{display:none}
            .nav-menu a.active{color:#1677d2;background:#f1f6fc;padding-left:12px;border-radius:7px}
            .nav-menu .mobile-only{display:flex}
            .nav-right{gap:8px}.profile-button{display:none}
            .cart-button{width:40px;height:40px}
            .logout-button{min-width:40px;min-height:40px;padding:9px 11px}
            .profile-layout{grid-template-columns:1fr}
            .profile-info{max-width:420px;margin-left:auto;margin-right:auto}
        }
        @media(max-width:600px){
            .navbar-inner{min-height:62px;padding:0 13px;gap:8px}
            .logo{gap:7px}.logo-icon{width:35px;height:35px;border-radius:9px}.logo-icon img{width:30px;height:30px}.logo-text{font-size:16px}
            .menu-toggle{width:37px;height:37px;border-radius:8px;gap:4px}
            .menu-toggle span{width:17px}
            .menu-toggle.active span:nth-child(1){transform:translateY(6px) rotate(45deg)}
            .menu-toggle.active span:nth-child(3){transform:translateY(-6px) rotate(-45deg)}
            .nav-right{gap:7px}.cart-button{width:37px;height:37px;font-size:18px}
            .logout-button{width:37px;min-width:37px;height:37px;min-height:37px;padding:0;font-size:0;border-radius:8px}
            .logout-button:before{content:"↪";font-size:19px}
            .main{padding:30px 15px 45px}.page-header h1{font-size:24px}
            .profile-card,.form-card{padding:22px}.footer{padding:0 15px 30px}
        }
        @media(max-width:430px){
            .navbar-inner{padding:0 10px;gap:6px}.logo{gap:6px}.logo-text{font-size:15px}
            .logo-icon{width:33px;height:33px}.logo-icon img{width:28px;height:28px}
            .menu-toggle,.cart-button,.logout-button{width:35px;min-width:35px;height:35px;min-height:35px}
            .nav-right{gap:5px}.main{padding-top:25px}
            .profile-card,.form-card{padding:18px}.form-header h2{font-size:17px}
            .photo-actions{flex-direction:column}.photo-button{width:100%;max-width:180px}
        }
    </style>
</head>
<body>

<header class="navbar">
    <div class="navbar-inner">
        <a href="dashboard.php" class="logo">
            <span class="logo-icon">
                <?php if ($logo_toko !== ''): ?>
                    <img src="<?= profil_e($logo_toko) ?>" alt="Logo <?= profil_e($nama_toko) ?>">
                <?php else: ?>
                    <span aria-hidden="true">🏪</span>
                <?php endif; ?>
            </span>
            <span class="logo-text"><?= profil_e($nama_toko) ?></span>
        </a>

        <button type="button" class="menu-toggle" id="menuToggle"
            aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="navMenu">
            <span></span><span></span><span></span>
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php">Beranda</a>
            <a href="produk.php">Produk</a>
            <a href="wishlist.php">Wishlist</a>
            <a href="pesanan.php">Pesanan</a>
            <a href="voucher.php">Voucher</a>
            <a href="profil.php" class="mobile-only active">Profil Saya</a>
            <form method="POST" action="../auth/logout.php" class="logout-form mobile-only">
                <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                <button type="submit" class="logout-button">Logout</button>
            </form>
        </nav>

        <div class="nav-right">
            <a href="keranjang.php" class="cart-button" title="Keranjang" aria-label="Keranjang">
                🛒
                <?php if ($total_keranjang > 0): ?>
                    <span class="cart-badge"><?= $total_keranjang > 99 ? '99+' : $total_keranjang ?></span>
                <?php endif; ?>
            </a>

            <a href="profil.php" class="profile-button">
                <?php if ($foto_ada && $foto_url !== ''): ?>
                    <img src="<?= profil_e($foto_url) ?>" alt="Foto profil" class="nav-profile-photo">
                <?php else: ?>
                    <span class="nav-profile-initial"><?= profil_e($inisial) ?></span>
                <?php endif; ?>
                <span><?= profil_e($nama) ?></span>
            </a>

            <form method="POST" action="../auth/logout.php" class="logout-form">
                <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                <button type="submit" class="logout-button">Keluar</button>
            </form>
        </div>
    </div>
</header>

<main class="main">
    <div class="page-header">
        <h1>Profil Saya</h1>
        <p>Kelola foto, informasi, dan keamanan akun <?= profil_e($nama_toko) ?>.</p>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= $tipe_pesan === 'success' ? 'success' : 'error' ?>" role="alert">
            <?= profil_e($pesan) ?>
        </div>
    <?php endif; ?>

    <div class="profile-layout">
        <section class="profile-card">
            <div class="avatar-area">
                <div class="avatar">
                    <?php if ($foto_ada && $foto_url !== ''): ?>
                        <img src="<?= profil_e($foto_url) ?>" alt="Foto profil <?= profil_e($nama) ?>">
                    <?php else: ?>
                        <?= profil_e($inisial) ?>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" id="formFoto">
                    <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                    <input type="hidden" name="aksi" value="upload_foto">
                    <div class="photo-actions">
                        <label class="photo-button primary">
                            📷 <?= $foto_ada ? 'Ganti Foto' : 'Tambah Foto' ?>
                            <input type="file" name="foto_profil" id="foto_profil"
                                accept="image/jpeg,image/png,image/webp" required>
                        </label>
                    </div>
                </form>

                <p class="photo-hint">JPG, PNG, atau WEBP<br>Maksimal 2 MB</p>

                <?php if ($foto_ada): ?>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                        <input type="hidden" name="aksi" value="hapus_foto">
                        <button type="submit" class="photo-button delete"
                            onclick="return confirm('Yakin ingin menghapus foto profil?')">
                            🗑 Hapus Foto
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <h2><?= profil_e($nama) ?></h2>
            <p class="profile-email"><?= profil_e($email) ?></p>
            <span class="role-badge">Pelanggan</span>

            <div class="profile-info">
                <div class="info-row">
                    <div class="info-icon">👤</div>
                    <div class="info-content">
                        <div class="info-label">Nama</div>
                        <div class="info-value"><?= profil_e($nama) ?></div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-icon">✉️</div>
                    <div class="info-content">
                        <div class="info-label">Email</div>
                        <div class="info-value"><?= profil_e($email) ?></div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-icon">🛒</div>
                    <div class="info-content">
                        <div class="info-label">Keranjang</div>
                        <div class="info-value"><?= $total_keranjang ?> item</div>
                    </div>
                </div>
            </div>
        </section>

        <div class="forms">
            <section class="form-card">
                <div class="form-header">
                    <h2>Informasi Profil</h2>
                    <p>Perbarui nama dan email yang digunakan pada akun kamu.</p>
                </div>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                    <input type="hidden" name="aksi" value="update_profil">

                    <div class="form-group">
                        <label for="nama">Nama Lengkap</label>
                        <input type="text" id="nama" name="nama" class="form-control"
                            value="<?= profil_e($nama) ?>" placeholder="Masukkan nama lengkap"
                            autocomplete="name" maxlength="100" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control"
                            value="<?= profil_e($email) ?>" placeholder="Masukkan email"
                            autocomplete="email" maxlength="150" required>
                    </div>

                    <button type="submit" class="button">Simpan Perubahan</button>
                </form>
            </section>

            <section class="form-card">
                <div class="form-header">
                    <h2>Keamanan Akun</h2>
                    <p>Gunakan password yang kuat untuk menjaga keamanan akun.</p>
                </div>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= profil_e($token_csrf) ?>">
                    <input type="hidden" name="aksi" value="update_password">

                    <div class="form-group">
                        <label for="password_lama">Password Lama</label>
                        <div class="input-wrap">
                            <input type="password" id="password_lama" name="password_lama"
                                class="form-control password-input" placeholder="Masukkan password lama"
                                autocomplete="current-password" required>
                            <button type="button" class="toggle-password"
                                onclick="togglePassword('password_lama', this)"
                                aria-label="Tampilkan password lama">👁</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password_baru">Password Baru</label>
                        <div class="input-wrap">
                            <input type="password" id="password_baru" name="password_baru"
                                class="form-control password-input" placeholder="Masukkan password baru"
                                autocomplete="new-password" minlength="6" required>
                            <button type="button" class="toggle-password"
                                onclick="togglePassword('password_baru', this)"
                                aria-label="Tampilkan password baru">👁</button>
                        </div>
                        <div class="form-hint">Password minimal 6 karakter.</div>
                    </div>

                    <div class="form-group">
                        <label for="konfirmasi_password">Konfirmasi Password Baru</label>
                        <div class="input-wrap">
                            <input type="password" id="konfirmasi_password" name="konfirmasi_password"
                                class="form-control password-input" placeholder="Ulangi password baru"
                                autocomplete="new-password" minlength="6" required>
                            <button type="button" class="toggle-password"
                                onclick="togglePassword('konfirmasi_password', this)"
                                aria-label="Tampilkan konfirmasi password">👁</button>
                        </div>
                    </div>

                    <button type="submit" class="button">Ubah Password</button>
                </form>
            </section>
        </div>
    </div>
</main>

<footer class="footer">
    &copy; <?= date('Y') ?> <?= profil_e($nama_toko) ?>. Semua hak dilindungi.
</footer>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

function closeMenu() {
    navMenu.classList.remove('active');
    menuToggle.classList.remove('active');
    menuToggle.setAttribute('aria-expanded', 'false');
    menuToggle.setAttribute('aria-label', 'Buka menu navigasi');
    document.body.classList.remove('menu-open');
}

function toggleMenu() {
    const isOpen = navMenu.classList.toggle('active');
    menuToggle.classList.toggle('active', isOpen);
    menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    menuToggle.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    document.body.classList.toggle('menu-open', isOpen);
}

menuToggle.addEventListener('click', toggleMenu);

navMenu.querySelectorAll('a').forEach(function(link) {
    link.addEventListener('click', closeMenu);
});

document.addEventListener('click', function(event) {
    if (
        navMenu.classList.contains('active') &&
        !navMenu.contains(event.target) &&
        !menuToggle.contains(event.target)
    ) {
        closeMenu();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') closeMenu();
});

window.addEventListener('resize', function() {
    if (window.innerWidth > 900) closeMenu();
});

// Preview dan validasi awal foto sebelum dikirim ke server.
const inputFoto = document.getElementById('foto_profil');

inputFoto.addEventListener('change', function() {
    const file = this.files && this.files[0];

    if (!file) return;

    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

    if (!allowedTypes.includes(file.type)) {
        alert('Foto harus berformat JPG, PNG, atau WEBP.');
        this.value = '';
        return;
    }

    if (file.size <= 0 || file.size > 2 * 1024 * 1024) {
        alert('Ukuran foto maksimal 2 MB.');
        this.value = '';
        return;
    }

    const reader = new FileReader();

    reader.onload = function(event) {
        const avatar = document.querySelector('.avatar');
        if (!avatar) return;

        const img = document.createElement('img');
        img.src = event.target.result;
        img.alt = 'Preview foto profil';
        avatar.replaceChildren(img);
    };

    reader.readAsDataURL(file);

    if (confirm('Gunakan foto ini sebagai foto profil?')) {
        document.getElementById('formFoto').submit();
    } else {
        this.value = '';
        window.location.reload();
    }
});

function togglePassword(id, button) {
    const input = document.getElementById(id);
    if (!input) return;

    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? '🙈' : '👁';
    button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
}
</script>

</body>
</html>
