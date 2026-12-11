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
// AUTHENTICATION
// =========================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../index.php');
    exit;
}

// =========================================================
// KONFIGURASI
// =========================================================
$namaUser = (string)($_SESSION['nama'] ?? 'Admin');
$inisial = strtoupper(substr($namaUser, 0, 1));

$uploadDir = __DIR__ . '/../uploads/blog/';
$uploadRelativeDir = 'uploads/blog/';

$kategoriDiizinkan = [
    'Berita Toko',
    'Tips Belanja',
    'Informasi Produk',
    'Promo & Penawaran',
    'Kebutuhan Sehari-hari'
];

// =========================================================
// HELPER
// =========================================================
function adminBlogEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function adminBlogLength(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function adminBlogSlugify(string $text): string
{
    if (function_exists('iconv')) {
        $converted = @iconv(
            'UTF-8',
            'ASCII//TRANSLIT//IGNORE',
            $text
        );

        if ($converted !== false) {
            $text = $converted;
        }
    }

    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);

    return trim($text, '-') ?: 'artikel';
}

function adminBlogFlashRedirect(
    string $message,
    string $type = 'success'
): void {
    $_SESSION['blog_flash'] = [
        'message' => $message,
        'type' => $type === 'error' ? 'error' : 'success'
    ];

    header('Location: blog.php');
    exit;
}

function adminBlogValidImagePath(?string $path): ?string
{
    if (!$path) {
        return null;
    }

    $path = str_replace('\\', '/', trim($path));

    if (strpos($path, 'uploads/blog/') !== 0) {
        return null;
    }

    $filename = substr($path, strlen('uploads/blog/'));

    if (
        $filename === '' ||
        strpos($filename, '/') !== false ||
        !preg_match(
            '/^blog_[0-9]{14}_[a-f0-9]{24}\.(jpg|png|webp)$/i',
            $filename
        )
    ) {
        return null;
    }

    return 'uploads/blog/' . $filename;
}

function adminBlogImageUrl(?string $path): ?string
{
    $validPath = adminBlogValidImagePath($path);

    return $validPath !== null ? '../' . $validPath : null;
}

function adminBlogDeleteImage(
    ?string $relativePath,
    string $uploadDir
): void {
    $validPath = adminBlogValidImagePath($relativePath);

    if ($validPath === null) {
        return;
    }

    $filename = basename($validPath);
    $basePath = realpath($uploadDir);
    $filePath = realpath($uploadDir . $filename);

    if (!$basePath || !$filePath) {
        return;
    }

    $prefix = rtrim($basePath, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR;

    if (
        strpos($filePath, $prefix) === 0 &&
        is_file($filePath) &&
        !@unlink($filePath)
    ) {
        error_log('[ADMIN BLOG] Gagal menghapus gambar: ' . $filename);
    }
}

function adminBlogSlugExists(
    mysqli $conn,
    string $slug,
    int $excludeId = 0
): bool {
    if ($excludeId > 0) {
        $sql = "SELECT id_blog
                FROM blog
                WHERE slug = ?
                  AND id_blog <> ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            throw new RuntimeException('Gagal memeriksa slug artikel.');
        }

        mysqli_stmt_bind_param($stmt, 'si', $slug, $excludeId);
    } else {
        $sql = "SELECT id_blog
                FROM blog
                WHERE slug = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            throw new RuntimeException('Gagal memeriksa slug artikel.');
        }

        mysqli_stmt_bind_param($stmt, 's', $slug);
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $exists = $result && mysqli_num_rows($result) > 0;

    mysqli_stmt_close($stmt);

    return $exists;
}

function adminBlogGenerateUniqueSlug(
    mysqli $conn,
    string $judul,
    int $excludeId = 0
): string {
    $base = adminBlogSlugify($judul);
    $slug = $base;
    $counter = 2;

    while (adminBlogSlugExists($conn, $slug, $excludeId)) {
        $slug = $base . '-' . $counter;
        $counter++;

        if ($counter > 10000) {
            throw new RuntimeException('Tidak dapat membuat slug unik.');
        }
    }

    return $slug;
}

function adminBlogUploadImage(
    array $file,
    string $uploadDir,
    string $relativeDir
): array {
    if (!isset($file['error'])) {
        throw new RuntimeException('Data unggahan tidak valid.');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'Ukuran gambar melebihi batas server.',
            UPLOAD_ERR_FORM_SIZE => 'Ukuran gambar melebihi batas formulir.',
            UPLOAD_ERR_PARTIAL => 'Gambar hanya terunggah sebagian.',
            UPLOAD_ERR_NO_FILE => 'Silakan pilih gambar terlebih dahulu.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara server tidak tersedia.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menyimpan gambar.',
            UPLOAD_ERR_EXTENSION => 'Unggahan gambar dihentikan oleh server.'
        ];

        throw new RuntimeException(
            $messages[$file['error']] ?? 'Gambar gagal diunggah.'
        );
    }

    if (
        empty($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {
        throw new RuntimeException('File gambar tidak valid.');
    }

    $fileSize = (int)($file['size'] ?? 0);

    if ($fileSize < 1 || $fileSize > 4 * 1024 * 1024) {
        throw new RuntimeException('Ukuran gambar maksimal 4 MB.');
    }

    if (!class_exists('finfo')) {
        throw new RuntimeException('Server belum mendukung validasi gambar.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    }

    $imageInfo = @getimagesize($file['tmp_name']);

    if (
        !$imageInfo ||
        ($imageInfo['mime'] ?? '') !== $mime
    ) {
        throw new RuntimeException('Isi file bukan gambar yang valid.');
    }

    $width = (int)($imageInfo[0] ?? 0);
    $height = (int)($imageInfo[1] ?? 0);

    if (
        $width < 1 ||
        $height < 1 ||
        $width > 8000 ||
        $height > 8000
    ) {
        throw new RuntimeException('Dimensi gambar tidak valid atau terlalu besar.');
    }

    if (
        !is_dir($uploadDir) &&
        !mkdir($uploadDir, 0755, true) &&
        !is_dir($uploadDir)
    ) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat dibuat.');
    }

    if (!is_writable($uploadDir)) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat ditulisi.');
    }

    $filename = 'blog_'
        . date('YmdHis')
        . '_'
        . bin2hex(random_bytes(12))
        . '.'
        . $allowed[$mime];

    $destination = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Gambar tidak dapat disimpan.');
    }

    return [
        'relative' => $relativeDir . $filename,
        'absolute' => $destination
    ];
}

function adminBlogRemoveNewUpload(?string $absolutePath): void
{
    if (
        $absolutePath &&
        is_file($absolutePath)
    ) {
        @unlink($absolutePath);
    }
}

function adminBlogGetPostString(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

// =========================================================
// PROSES POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    require_csrf();

    $aksi = adminBlogGetPostString('aksi');

    // =====================================================
    // HAPUS ARTIKEL
    // =====================================================
    if ($aksi === 'hapus') {

        $id = filter_var(
            $_POST['id_blog'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            adminBlogFlashRedirect('ID artikel tidak valid.', 'error');
        }

        $gambarLama = null;
        $transactionStarted = false;

        try {
            mysqli_begin_transaction($conn);
            $transactionStarted = true;

            $stmt = mysqli_prepare(
                $conn,
                "SELECT gambar
                 FROM blog
                 WHERE id_blog = ?
                 LIMIT 1
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan pengambilan artikel.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $row = $result ? mysqli_fetch_assoc($result) : null;

            mysqli_stmt_close($stmt);

            if (!$row) {
                throw new RuntimeException('Artikel tidak ditemukan.');
            }

            $gambarLama = $row['gambar'] ?? null;

            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM blog WHERE id_blog = ?"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan penghapusan artikel.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            $deleted = mysqli_stmt_affected_rows($stmt) > 0;

            mysqli_stmt_close($stmt);

            if (!$deleted) {
                throw new RuntimeException('Artikel gagal dihapus.');
            }

            mysqli_commit($conn);
            $transactionStarted = false;

            // File dihapus setelah penghapusan database berhasil.
            adminBlogDeleteImage($gambarLama, $uploadDir);

            adminBlogFlashRedirect('Artikel berhasil dihapus.');

        } catch (Throwable $e) {

            if ($transactionStarted) {
                try {
                    mysqli_rollback($conn);
                } catch (Throwable $rollbackError) {
                    error_log('[ADMIN BLOG ROLLBACK] ' . $rollbackError->getMessage());
                }
            }

            error_log('[ADMIN BLOG DELETE] ' . $e->getMessage());

            adminBlogFlashRedirect(
                $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Terjadi kesalahan saat menghapus artikel.',
                'error'
            );
        }
    }

    // =====================================================
    // SIMPAN ARTIKEL
    // =====================================================
    if ($aksi === 'simpan') {

        $id = filter_var(
            $_POST['id_blog'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $id = ($id && $id > 0) ? $id : 0;

        $judul = adminBlogGetPostString('judul');
        $kategori = adminBlogGetPostString('kategori', 'Berita Toko');
        $ringkasan = adminBlogGetPostString('ringkasan');
        $isi = adminBlogGetPostString('isi');

        $statusInput = adminBlogGetPostString('status', 'draft');
        $status = $statusInput === 'published' ? 'published' : 'draft';

        // -------------------------------------------------
        // VALIDASI INPUT
        // -------------------------------------------------
        if (
            $judul === '' ||
            $ringkasan === '' ||
            $isi === ''
        ) {
            adminBlogFlashRedirect(
                'Judul, ringkasan, dan isi artikel wajib diisi.',
                'error'
            );
        }

        if (adminBlogLength($judul) > 180) {
            adminBlogFlashRedirect(
                'Judul artikel maksimal 180 karakter.',
                'error'
            );
        }

        if (adminBlogLength($ringkasan) > 350) {
            adminBlogFlashRedirect(
                'Ringkasan artikel maksimal 350 karakter.',
                'error'
            );
        }

        if (!in_array($kategori, $kategoriDiizinkan, true)) {
            adminBlogFlashRedirect('Kategori artikel tidak valid.', 'error');
        }

        if (!in_array($statusInput, ['draft', 'published'], true)) {
            adminBlogFlashRedirect('Status artikel tidak valid.', 'error');
        }

        // -------------------------------------------------
        // AMBIL ARTIKEL LAMA
        // -------------------------------------------------
        $artikelLama = null;

        if ($id > 0) {
            try {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT
                        id_blog,
                        judul,
                        slug,
                        gambar,
                        published_at
                     FROM blog
                     WHERE id_blog = ?
                     LIMIT 1"
                );

                if (!$stmt) {
                    throw new RuntimeException('Gagal menyiapkan query artikel.');
                }

                mysqli_stmt_bind_param($stmt, 'i', $id);
                mysqli_stmt_execute($stmt);

                $result = mysqli_stmt_get_result($stmt);
                $artikelLama = $result ? mysqli_fetch_assoc($result) : null;

                mysqli_stmt_close($stmt);

            } catch (Throwable $e) {
                error_log('[ADMIN BLOG LOAD EDIT] ' . $e->getMessage());

                adminBlogFlashRedirect(
                    'Gagal mengambil data artikel.',
                    'error'
                );
            }

            if (!$artikelLama) {
                adminBlogFlashRedirect(
                    'Artikel yang ingin diedit tidak ditemukan.',
                    'error'
                );
            }
        }

        $gambarLama = $artikelLama['gambar'] ?? null;
        $gambar = $gambarLama;
        $fileBaruAbsolut = null;

        // -------------------------------------------------
        // UPLOAD GAMBAR BARU
        // -------------------------------------------------
        try {
            if (
                isset($_FILES['gambar']) &&
                ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE)
                    !== UPLOAD_ERR_NO_FILE
            ) {
                $upload = adminBlogUploadImage(
                    $_FILES['gambar'],
                    $uploadDir,
                    $uploadRelativeDir
                );

                $gambar = $upload['relative'];
                $fileBaruAbsolut = $upload['absolute'];
            }

        } catch (Throwable $e) {
            error_log('[ADMIN BLOG UPLOAD] ' . $e->getMessage());

            adminBlogFlashRedirect(
                $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Gagal mengunggah gambar.',
                'error'
            );
        }

        // -------------------------------------------------
        // GENERATE SLUG
        // -------------------------------------------------
        try {
            if (
                $artikelLama &&
                $judul === (string)$artikelLama['judul']
            ) {
                $slug = (string)$artikelLama['slug'];
            } else {
                $slug = adminBlogGenerateUniqueSlug(
                    $conn,
                    $judul,
                    $id
                );
            }

        } catch (Throwable $e) {
            error_log('[ADMIN BLOG SLUG] ' . $e->getMessage());

            adminBlogRemoveNewUpload($fileBaruAbsolut);

            adminBlogFlashRedirect(
                'Gagal membuat alamat artikel. Silakan coba lagi.',
                'error'
            );
        }

        // -------------------------------------------------
        // INSERT / UPDATE DATABASE
        // -------------------------------------------------
        $transactionStarted = false;

        try {
            mysqli_begin_transaction($conn);
            $transactionStarted = true;

            if ($id > 0) {

                // Kunci artikel yang diedit untuk mencegah perubahan bersamaan.
                $lockStmt = mysqli_prepare(
                    $conn,
                    "SELECT id_blog
                     FROM blog
                     WHERE id_blog = ?
                     LIMIT 1
                     FOR UPDATE"
                );

                if (!$lockStmt) {
                    throw new RuntimeException('Gagal mengunci artikel.');
                }

                mysqli_stmt_bind_param($lockStmt, 'i', $id);
                mysqli_stmt_execute($lockStmt);

                $lockResult = mysqli_stmt_get_result($lockStmt);
                $artikelMasihAda = $lockResult && mysqli_num_rows($lockResult) > 0;

                mysqli_stmt_close($lockStmt);

                if (!$artikelMasihAda) {
                    throw new RuntimeException('Artikel sudah tidak tersedia.');
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE blog SET
                        judul = ?,
                        slug = ?,
                        kategori = ?,
                        ringkasan = ?,
                        isi = ?,
                        gambar = ?,
                        status = ?,
                        published_at = IF(
                            ? = 'published',
                            COALESCE(published_at, NOW()),
                            NULL
                        ),
                        updated_at = NOW()
                     WHERE id_blog = ?"
                );

                if (!$stmt) {
                    throw new RuntimeException('Gagal menyiapkan update artikel.');
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssssssi',
                    $judul,
                    $slug,
                    $kategori,
                    $ringkasan,
                    $isi,
                    $gambar,
                    $status,
                    $status,
                    $id
                );

            } else {

                $idAdmin = (int)$_SESSION['id_user'];

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO blog (
                        id_admin,
                        judul,
                        slug,
                        kategori,
                        ringkasan,
                        isi,
                        gambar,
                        status,
                        published_at,
                        created_at,
                        updated_at
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?,
                        IF(? = 'published', NOW(), NULL),
                        NOW(),
                        NOW()
                    )"
                );

                if (!$stmt) {
                    throw new RuntimeException('Gagal menyiapkan insert artikel.');
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    'issssssss',
                    $idAdmin,
                    $judul,
                    $slug,
                    $kategori,
                    $ringkasan,
                    $isi,
                    $gambar,
                    $status,
                    $status
                );
            }

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);
            $transactionStarted = false;

            // Hapus gambar lama setelah update database berhasil.
            if (
                $id > 0 &&
                $fileBaruAbsolut &&
                $gambarLama &&
                $gambarLama !== $gambar
            ) {
                adminBlogDeleteImage($gambarLama, $uploadDir);
            }

            adminBlogFlashRedirect('Artikel berhasil disimpan.');

        } catch (Throwable $e) {

            if ($transactionStarted) {
                try {
                    mysqli_rollback($conn);
                } catch (Throwable $rollbackError) {
                    error_log('[ADMIN BLOG ROLLBACK] ' . $rollbackError->getMessage());
                }
            }

            error_log('[ADMIN BLOG SAVE] ' . $e->getMessage());

            // Jangan biarkan file baru menjadi file yatim jika DB gagal.
            adminBlogRemoveNewUpload($fileBaruAbsolut);

            $errorMessage = 'Artikel gagal disimpan. Silakan periksa data dan coba lagi.';

            if (stripos($e->getMessage(), 'duplicate entry') !== false) {
                $errorMessage = 'Alamat artikel sudah digunakan. Silakan ubah judul artikel.';
            } elseif ($e instanceof RuntimeException) {
                $errorMessage = $e->getMessage();
            }

            adminBlogFlashRedirect($errorMessage, 'error');
        }
    }

    adminBlogFlashRedirect('Aksi tidak dikenali.', 'error');
}

// =========================================================
// DATA EDIT
// =========================================================
$edit = null;

if (isset($_GET['edit']) && !is_array($_GET['edit'])) {

    $idEdit = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if ($idEdit && $idEdit > 0) {
        try {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT *
                 FROM blog
                 WHERE id_blog = ?
                 LIMIT 1"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan query edit.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $idEdit);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $edit = $result ? mysqli_fetch_assoc($result) : null;

            mysqli_stmt_close($stmt);

        } catch (Throwable $e) {
            error_log('[ADMIN BLOG EDIT] ' . $e->getMessage());
            $edit = null;
        }
    }
}

// =========================================================
// FILTER ARTIKEL
// =========================================================
$filter = (
    isset($_GET['status']) &&
    is_string($_GET['status'])
) ? $_GET['status'] : 'semua';

if (!in_array($filter, ['semua', 'draft', 'published'], true)) {
    $filter = 'semua';
}

// =========================================================
// DAFTAR ARTIKEL
// =========================================================
$artikel = [];

try {
    if ($filter === 'semua') {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT *
             FROM blog
             ORDER BY created_at DESC, id_blog DESC"
        );
    } else {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT *
             FROM blog
             WHERE status = ?
             ORDER BY created_at DESC, id_blog DESC"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $filter);
        }
    }

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan daftar artikel.');
    }

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if ($result) {
        $artikel = mysqli_fetch_all($result, MYSQLI_ASSOC);
    }

    mysqli_stmt_close($stmt);

} catch (Throwable $e) {
    error_log('[ADMIN BLOG LIST] ' . $e->getMessage());
}

// =========================================================
// STATISTIK
// =========================================================
$totalArtikel = 0;
$totalPublished = 0;
$totalDraft = 0;

try {
    $result = mysqli_query(
        $conn,
        "SELECT
            COUNT(*) AS total,
            COALESCE(SUM(status = 'published'), 0) AS published,
            COALESCE(SUM(status = 'draft'), 0) AS draft
         FROM blog"
    );

    if ($result) {
        $stats = mysqli_fetch_assoc($result);

        $totalArtikel = (int)($stats['total'] ?? 0);
        $totalPublished = (int)($stats['published'] ?? 0);
        $totalDraft = (int)($stats['draft'] ?? 0);

        mysqli_free_result($result);
    }

} catch (Throwable $e) {
    error_log('[ADMIN BLOG STATS] ' . $e->getMessage());
}

// =========================================================
// FLASH MESSAGE
// =========================================================
$flash = $_SESSION['blog_flash'] ?? null;
unset($_SESSION['blog_flash']);

if (!is_array($flash)) {
    $flash = null;
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Blog / Berita - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
    >

    <style>
        :root {
            --blue: #2878d0;
            --text: #1e293b;
            --muted: #718096;
            --border: #e8edf3;
            --bg: #f5f7fb;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 13px;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        /* TOPBAR */
        .topbar {
            height: 68px;
            background: #fff;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 36px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .topbar-left,
        .topbar-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .hamburger {
            width: 38px;
            height: 38px;
            border: 0;
            border-radius: 10px;
            background: #f1f5f9;
            color: #334155;
            cursor: pointer;
            font-size: 17px;
        }

        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 16px;
            color: #193b62;
        }

        .topbar-brand img {
            width: 36px;
            height: 36px;
            object-fit: contain;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .topbar-avatar,
        .drawer-avatar {
            width: 35px;
            height: 35px;
            background: #eaf3ff;
            color: var(--blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
        }

        .topbar-user strong {
            font-size: 12px;
            display: block;
        }

        .topbar-user span {
            color: var(--muted);
            font-size: 10px;
        }

        /* MAIN */
        .container {
            max-width: 1250px;
            margin: auto;
            padding: 30px 24px 50px;
        }

        .heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
            margin-bottom: 22px;
        }

        .heading h1 {
            font-size: 23px;
            margin: 0;
            color: #1d3553;
        }

        .heading p {
            color: var(--muted);
            margin: 6px 0 0;
            font-size: 12px;
        }

        /* STATISTICS */
        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            margin-bottom: 18px;
        }

        .stat,
        .panel {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 13px;
            padding: 17px;
        }

        .stat span {
            font-size: 11px;
            color: var(--muted);
        }

        .stat strong {
            display: block;
            font-size: 23px;
            margin-top: 7px;
            color: #1d3553;
        }

        /* CONTENT */
        .layout {
            display: grid;
            grid-template-columns: minmax(300px, .8fr) minmax(0, 1.5fr);
            gap: 16px;
            align-items: start;
        }

        .panel h2 {
            font-size: 15px;
            margin: 0 0 15px;
            color: #243b57;
        }

        /* FORM */
        .field {
            margin-bottom: 13px;
        }

        .field label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            margin-bottom: 6px;
        }

        .field input,
        .field select,
        .field textarea {
            width: 100%;
            border: 1px solid #dbe3ec;
            border-radius: 8px;
            padding: 10px 11px;
            outline: none;
            background: #fff;
            color: #334155;
        }

        .field textarea {
            min-height: 130px;
            resize: vertical;
            line-height: 1.6;
        }

        .field input:focus,
        .field select:focus,
        .field textarea:focus {
            border-color: #7db4ed;
            box-shadow: 0 0 0 3px #eaf3ff;
        }

        .hint {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 5px;
        }

        .preview {
            max-width: 100%;
            max-height: 120px;
            border-radius: 8px;
            margin-top: 8px;
            object-fit: cover;
        }

        /* BUTTONS */
        .btn {
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            cursor: pointer;
            font-size: 11px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }

        .btn-primary {
            background: var(--blue);
            color: #fff;
        }

        .btn-light {
            background: #f1f5f9;
            color: #475569;
        }

        .btn-danger {
            background: #fff1f2;
            color: #dc3545;
        }

        .btn:hover {
            filter: brightness(.97);
        }

        .form-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* FILTER */
        .filter {
            display: flex;
            gap: 7px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }

        .filter a {
            padding: 7px 11px;
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 10px;
            color: #64748b;
        }

        .filter a.active {
            background: #eaf3ff;
            color: #1768b7;
            border-color: #cfe3fa;
            font-weight: 700;
        }

        /* ARTICLE LIST */
        .article {
            display: grid;
            grid-template-columns: 92px minmax(0, 1fr) auto;
            gap: 13px;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #f0f2f5;
        }

        .article:last-child {
            border-bottom: 0;
        }

        .thumb {
            width: 92px;
            height: 72px;
            border-radius: 8px;
            background: #f1f5f9;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
        }

        .thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .article h3 {
            font-size: 12px;
            margin: 0 0 5px;
            color: #334155;
        }

        .article p {
            font-size: 10px;
            color: #7b8797;
            line-height: 1.5;
            margin: 0 0 6px;
        }

        .meta {
            font-size: 10px;
            color: #94a3b8;
        }

        .badge {
            display: inline-block;
            padding: 4px 7px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 700;
        }

        .published {
            background: #e8f8ef;
            color: #16834f;
        }

        .draft {
            background: #fff5e8;
            color: #b7791f;
        }

        .actions {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .actions form {
            margin: 0;
        }

        /* ALERT */
        .alert {
            padding: 11px 13px;
            border-radius: 9px;
            margin-bottom: 14px;
            font-size: 11px;
        }

        .alert.success {
            background: #eaf8ef;
            color: #167447;
        }

        .alert.error {
            background: #fff0f0;
            color: #c0392b;
        }

        .empty {
            padding: 30px 10px;
            text-align: center;
            color: #94a3b8;
            font-size: 11px;
        }

        /* DRAWER */
        .menu-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .45);
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: .25s;
        }

        .menu-overlay.show {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .drawer {
            position: fixed;
            top: 0;
            left: 0;
            width: 335px;
            max-width: 86%;
            height: 100vh;
            height: 100dvh;
            background: #fff;
            z-index: 1100;
            transform: translateX(-100%);
            transition: .28s;
            display: flex;
            flex-direction: column;
            box-shadow: 8px 0 30px rgba(15, 23, 42, .12);
        }

        .drawer.show {
            transform: translateX(0);
        }

        .drawer-header {
            min-height: 75px;
            padding: 14px 22px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .drawer-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .drawer-logo {
            width: 43px;
            height: 43px;
            border-radius: 10px;
            background: #1677d2;
            overflow: hidden;
        }

        .drawer-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .drawer-brand-text {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .drawer-brand-text strong {
            font-size: 15px;
            font-weight: 700;
            color: #172b45;
        }

        .drawer-brand-text span {
            font-size: 11px;
            color: #64748b;
        }

        .drawer-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 9px;
            background: #f1f5f9;
            font-size: 22px;
            cursor: pointer;
            color: #334155;
        }

        .drawer-user {
            margin: 17px 18px 12px;
            padding: 13px;
            border: 1px solid #dbe4ee;
            background: #f8fafc;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .drawer-avatar {
            width: 39px;
            height: 39px;
            min-width: 39px;
        }

        .drawer-user-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .drawer-user-info strong {
            font-size: 13px;
            color: #172b45;
        }

        .drawer-user-info span {
            font-size: 11px;
            color: #64748b;
        }

        .drawer-menu {
            padding: 9px 15px 20px;
            overflow-y: auto;
            flex: 1;
        }

        .menu-label {
            padding: 10px 12px 8px;
            margin-bottom: 4px;
            font-size: 10px;
            font-weight: 700;
            color: #94a3b8;
            letter-spacing: 1px;
        }

        .menu-link {
            min-height: 42px;
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 10px 12px;
            margin-bottom: 4px;
            border-radius: 9px;
            color: #475569;
            font-size: 13px;
        }

        .menu-link:hover,
        .menu-link.active {
            background: #e5f1ff;
            color: #0879e8;
            font-weight: 700;
        }

        .menu-icon {
            width: 18px;
            min-width: 18px;
            text-align: center;
            font-size: 14px;
        }

        .drawer-footer {
            border-top: 1px solid #e5e7eb;
            padding: 12px 15px 17px;
        }

        .logout-form {
            margin: 0;
        }

        .logout-link {
            width: 100%;
            min-height: 42px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 11px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            color: #ef4444;
            font-size: 13px;
            font-family: inherit;
            text-align: left;
            cursor: pointer;
        }

        .logout-link:hover {
            background: #fff1f2;
        }

        .menu-open {
            overflow: hidden;
        }

        /* RESPONSIVE */
        @media (max-width: 950px) {
            .layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .topbar {
                padding: 0 15px;
            }

            .topbar-user > div:last-child {
                display: none;
            }

            .container {
                padding: 22px 15px 40px;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
            }

            .heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .article {
                grid-template-columns: 70px minmax(0, 1fr);
            }

            .thumb {
                width: 70px;
                height: 65px;
            }

            .actions {
                grid-column: 2;
                justify-content: flex-start;
            }

            .article h3 {
                font-size: 11px;
            }
        }

        @media (max-width: 420px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .article {
                grid-template-columns: 58px minmax(0, 1fr);
            }

            .thumb {
                width: 58px;
                height: 58px;
            }
        }
    </style>
</head>

<body>

    <!-- DRAWER OVERLAY -->
    <div
        class="menu-overlay"
        id="menuOverlay"
        onclick="closeMenu()"
    ></div>

    <!-- DRAWER -->
    <aside class="drawer" id="drawer">

        <div class="drawer-header">

            <div class="drawer-brand">

                <div class="drawer-logo">
                    <img
                        src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                        alt="<?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="drawer-brand-text">
                    <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <span>Panel Admin / Pemilik</span>
                </div>

            </div>

            <button
                class="drawer-close"
                type="button"
                onclick="closeMenu()"
                aria-label="Tutup menu"
            >
                &times;
            </button>

        </div>

        <div class="drawer-user">

            <div class="drawer-avatar">
                <?= adminBlogEscape($inisial) ?>
            </div>

            <div class="drawer-user-info">
                <strong><?= adminBlogEscape($namaUser) ?></strong>
                <span>Administrator</span>
            </div>

        </div>

        <nav class="drawer-menu">

            <div class="menu-label">MENU UTAMA</div>

            <a href="dashboard.php" class="menu-link">
                <span class="menu-icon">🏠</span>
                Dashboard
            </a>

            <a href="produk.php" class="menu-link">
                <span class="menu-icon">📦</span>
                Produk dan Kategori
            </a>

            <a href="voucher.php" class="menu-link">
                <span class="menu-icon">🎟️</span>
                Promo & Voucher
            </a>

            <a href="pengguna.php" class="menu-link">
                <span class="menu-icon">👥</span>
                Pengguna
            </a>

            <a href="crm_pelanggan.php" class="menu-link">
                <span class="menu-icon">💙</span>
                CRM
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

            <a href="retur.php" class="menu-link">
                <span class="menu-icon">↩️</span>
                Manajemen Retur
            </a>

            <a
                href="blog.php"
                class="menu-link active"
                aria-current="page"
            >
                <span class="menu-icon">📰</span>
                Blog / Berita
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

            <a href="pengajuan_cuti.php" class="menu-link">
                <span class="menu-icon">📝</span>
                Pengajuan Cuti & Izin
            </a>

            <div class="menu-label">AKUN</div>

            <a href="profil.php" class="menu-link">
                <span class="menu-icon">👤</span>
                Profil
            </a>

            <a href="pengaturan.php" class="menu-link">
                <span class="menu-icon">⚙️</span>
                Pengaturan Toko
            </a>

        </nav>

        <div class="drawer-footer">

            <form
                action="../auth/logout.php"
                method="POST"
                class="logout-form"
                onsubmit="return confirm('Apakah kamu yakin ingin keluar?')"
            >
                <?= csrf_field() ?>

                <button type="submit" class="logout-link">
                    <span class="menu-icon">🚪</span>
                    Keluar
                </button>
            </form>

        </div>

    </aside>

    <!-- TOPBAR -->
    <header class="topbar">

        <div class="topbar-left">

            <button
                class="hamburger"
                id="hamburger"
                type="button"
                onclick="toggleMenu()"
                aria-label="Buka menu"
                aria-expanded="false"
                aria-controls="drawer"
            >
                <i class="fa-solid fa-bars"></i>
            </button>

            <a href="dashboard.php" class="topbar-brand">

                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt=""
                >

                <span><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></span>

            </a>

        </div>

        <div class="topbar-right">

            <div class="topbar-user">

                <div class="topbar-avatar">
                    <?= adminBlogEscape($inisial) ?>
                </div>

                <div>
                    <strong><?= adminBlogEscape($namaUser) ?></strong>
                    <span>Administrator</span>
                </div>

            </div>

        </div>

    </header>

    <!-- MAIN CONTENT -->
    <main class="container">

        <div class="heading">

            <div>
                <h1>Blog / Berita</h1>

                <p>
                    Buat dan kelola artikel yang akan dibaca pelanggan dan pengunjung.
                </p>
            </div>

            <a
                class="btn btn-light"
                href="../blog.php"
                target="_blank"
                rel="noopener noreferrer"
            >
                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                Lihat halaman publik
            </a>

        </div>

        <!-- FLASH MESSAGE -->
        <?php if ($flash): ?>

            <div class="alert <?= ($flash['type'] ?? '') === 'error' ? 'error' : 'success' ?>">
                <?= adminBlogEscape($flash['message'] ?? '') ?>
            </div>

        <?php endif; ?>

        <!-- STATISTICS -->
        <div class="stats">

            <div class="stat">
                <span>Total Artikel</span>
                <strong><?= $totalArtikel ?></strong>
            </div>

            <div class="stat">
                <span>Dipublikasikan</span>
                <strong><?= $totalPublished ?></strong>
            </div>

            <div class="stat">
                <span>Draft</span>
                <strong><?= $totalDraft ?></strong>
            </div>

        </div>

        <!-- CONTENT LAYOUT -->
        <div class="layout">

            <!-- FORM ARTIKEL -->
            <section class="panel">

                <h2>
                    <?= $edit ? 'Edit Artikel' : 'Tulis Artikel Baru' ?>
                </h2>

                <form method="post" enctype="multipart/form-data">

                    <?= csrf_field() ?>

                    <input
                        type="hidden"
                        name="aksi"
                        value="simpan"
                    >

                    <input
                        type="hidden"
                        name="id_blog"
                        value="<?= (int)($edit['id_blog'] ?? 0) ?>"
                    >

                    <div class="field">

                        <label for="judul">Judul Artikel *</label>

                        <input
                            type="text"
                            id="judul"
                            name="judul"
                            maxlength="180"
                            required
                            value="<?= adminBlogEscape($edit['judul'] ?? '') ?>"
                            placeholder="Contoh: Tips Belanja Hemat Bulanan"
                        >

                    </div>

                    <div class="field">

                        <label for="kategori">Kategori</label>

                        <select name="kategori" id="kategori">

                            <?php foreach ($kategoriDiizinkan as $kat): ?>

                                <option
                                    value="<?= adminBlogEscape($kat) ?>"
                                    <?= ($edit['kategori'] ?? 'Berita Toko') === $kat ? 'selected' : '' ?>
                                >
                                    <?= adminBlogEscape($kat) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="field">

                        <label for="ringkasan">Ringkasan Artikel *</label>

                        <textarea
                            name="ringkasan"
                            id="ringkasan"
                            maxlength="350"
                            required
                            style="min-height:75px"
                            placeholder="Ringkasan singkat yang tampil pada daftar berita."
                        ><?= adminBlogEscape($edit['ringkasan'] ?? '') ?></textarea>

                    </div>

                    <div class="field">

                        <label for="isi">Isi Artikel *</label>

                        <textarea
                            name="isi"
                            id="isi"
                            required
                            style="min-height:190px"
                            placeholder="Tulis isi berita atau artikel di sini..."
                        ><?= adminBlogEscape($edit['isi'] ?? '') ?></textarea>

                        <div class="hint">
                            Gunakan baris baru untuk memisahkan paragraf.
                        </div>

                    </div>

                    <div class="field">

                        <label for="gambar">Gambar Sampul</label>

                        <input
                            type="file"
                            name="gambar"
                            id="gambar"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >

                        <div class="hint">
                            Format JPG, PNG, WEBP. Maksimal 4 MB.
                        </div>

                        <?php
                        $gambarEditUrl = adminBlogImageUrl(
                            $edit['gambar'] ?? null
                        );
                        ?>

                        <?php if ($gambarEditUrl): ?>

                            <img
                                class="preview"
                                src="<?= adminBlogEscape($gambarEditUrl) ?>"
                                alt="Gambar artikel saat ini"
                            >

                        <?php endif; ?>

                    </div>

                    <div class="field">

                        <label for="status">Status Artikel</label>

                        <select name="status" id="status">

                            <option
                                value="draft"
                                <?= ($edit['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>
                            >
                                Draft
                            </option>

                            <option
                                value="published"
                                <?= ($edit['status'] ?? '') === 'published' ? 'selected' : '' ?>
                            >
                                Dipublikasikan
                            </option>

                        </select>

                    </div>

                    <div class="form-actions">

                        <button class="btn btn-primary" type="submit">
                            <i class="fa-solid fa-floppy-disk"></i>

                            <?= $edit ? 'Simpan Perubahan' : 'Simpan Artikel' ?>
                        </button>

                        <?php if ($edit): ?>

                            <a class="btn btn-light" href="blog.php">
                                Batal
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            </section>

            <!-- DAFTAR ARTIKEL -->
            <section class="panel">

                <h2>Daftar Artikel</h2>

                <div class="filter">

                    <a
                        class="<?= $filter === 'semua' ? 'active' : '' ?>"
                        href="blog.php"
                    >
                        Semua
                    </a>

                    <a
                        class="<?= $filter === 'published' ? 'active' : '' ?>"
                        href="?status=published"
                    >
                        Dipublikasikan
                    </a>

                    <a
                        class="<?= $filter === 'draft' ? 'active' : '' ?>"
                        href="?status=draft"
                    >
                        Draft
                    </a>

                </div>

                <?php if ($artikel): ?>

                    <?php foreach ($artikel as $item): ?>

                        <?php
                        $gambarArtikelUrl = adminBlogImageUrl(
                            $item['gambar'] ?? null
                        );
                        ?>

                        <article class="article">

                            <div class="thumb">

                                <?php if ($gambarArtikelUrl): ?>

                                    <img
                                        src="<?= adminBlogEscape($gambarArtikelUrl) ?>"
                                        alt=""
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <i class="fa-regular fa-image"></i>

                                <?php endif; ?>

                            </div>

                            <div>

                                <h3>
                                    <?= adminBlogEscape($item['judul']) ?>
                                </h3>

                                <p>
                                    <?= adminBlogEscape($item['ringkasan']) ?>
                                </p>

                                <div class="meta">

                                    <?= adminBlogEscape($item['kategori']) ?>

                                    ·

                                    <?= !empty($item['created_at'])
                                        ? adminBlogEscape(
                                            date(
                                                'd M Y',
                                                strtotime($item['created_at'])
                                            )
                                        )
                                        : '-' ?>

                                    ·

                                    <span class="badge <?= ($item['status'] ?? '') === 'published' ? 'published' : 'draft' ?>">

                                        <?= ($item['status'] ?? '') === 'published'
                                            ? 'Dipublikasikan'
                                            : 'Draft' ?>

                                    </span>

                                </div>

                            </div>

                            <div class="actions">

                                <a
                                    class="btn btn-light"
                                    href="?edit=<?= (int)$item['id_blog'] ?>"
                                    title="Edit"
                                    aria-label="Edit artikel"
                                >
                                    <i class="fa-solid fa-pen"></i>
                                </a>

                                <?php if (($item['status'] ?? '') === 'published'): ?>

                                    <a
                                        class="btn btn-light"
                                        href="../admin/baca_blog.php?id=<?= (int)$item['id_blog'] ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        title="Lihat artikel publik"
                                        aria-label="Lihat artikel publik"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                    </a>

                                <?php endif; ?>

                                <form
                                    method="post"
                                    onsubmit="return confirm('Yakin ingin menghapus artikel ini?')"
                                >

                                    <?= csrf_field() ?>

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="hapus"
                                    >

                                    <input
                                        type="hidden"
                                        name="id_blog"
                                        value="<?= (int)$item['id_blog'] ?>"
                                    >

                                    <button
                                        class="btn btn-danger"
                                        type="submit"
                                        title="Hapus"
                                        aria-label="Hapus artikel"
                                    >
                                        <i class="fa-solid fa-trash"></i>
                                    </button>

                                </form>

                            </div>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty">
                        Belum ada artikel pada kategori status ini.
                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

    <!-- JAVASCRIPT DRAWER -->
    <script>
        const drawer = document.getElementById('drawer');
        const overlay = document.getElementById('menuOverlay');
        const hamburger = document.getElementById('hamburger');

        function openMenu() {
            drawer.classList.add('show');
            overlay.classList.add('show');

            document.body.classList.add('menu-open');

            hamburger.setAttribute('aria-expanded', 'true');
        }

        function closeMenu() {
            drawer.classList.remove('show');
            overlay.classList.remove('show');

            document.body.classList.remove('menu-open');

            hamburger.setAttribute('aria-expanded', 'false');
        }

        function toggleMenu() {
            drawer.classList.contains('show')
                ? closeMenu()
                : openMenu();
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeMenu();
            }
        });
    </script>

</body>
</html>