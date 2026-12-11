
<?php
date_default_timezone_set('Asia/Jakarta');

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


// =====================================================
// AUTHENTICATION
// =====================================================
if (
    empty($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    header('Location: ../auth/login.php');
    exit;
}

// =====================================================
// HELPER
// =====================================================
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rp($value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function statusPembayaranLabel($status): string
{
    return ucwords(str_replace('_', ' ', (string) $status));
}

/**
 * Menghasilkan URL bukti pembayaran hanya jika:
 * - Path sesuai pola folder bukti yang digunakan checkout.
 * - Nama file sesuai pola nama yang dibuat sistem.
 * - File benar-benar tersedia di folder penyimpanan.
 */
function urlBuktiPembayaran($path): string
{
    $path = trim((string) ($path ?? ''));

    $prefix = 'uploads/bukti_pembayaran/';

    if (strpos($path, $prefix) !== 0) {
        return '';
    }

    $filename = substr($path, strlen($prefix));

    if (
        !preg_match(
            '/^checkout_[0-9]+_[a-f0-9]{24}\.(jpg|png|webp)$/i',
            $filename
        )
    ) {
        return '';
    }

    $folder = realpath(__DIR__ . '/../uploads/bukti_pembayaran');

    if ($folder === false) {
        return '';
    }

    $file = $folder . DIRECTORY_SEPARATOR . $filename;

    if (!is_file($file)) {
        return '';
    }

    $realFile = realpath($file);

    if (
        $realFile === false ||
        strpos($realFile, $folder . DIRECTORY_SEPARATOR) !== 0
    ) {
        return '';
    }

    return '../uploads/bukti_pembayaran/' . rawurlencode($filename);
}

// =====================================================
// VARIABEL
// =====================================================
$error = '';
$success = '';

$id_kasir = (int) $_SESSION['id_user'];
$name = $_SESSION['nama'] ?? 'Kasir';

// =====================================================
// PROSES VERIFIKASI PEMBAYARAN
// =====================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Semua tindakan verifikasi wajib POST + CSRF.
    require_csrf();

    $id = filter_var(
        $_POST['id_pesanan'] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = (string) ($_POST['aksi'] ?? '');
    $alasan = trim((string) ($_POST['alasan_penolakan'] ?? ''));

    if (!$id || $id <= 0) {

        $error = 'ID pesanan tidak valid.';

    } elseif (!in_array($action, ['setujui', 'tolak'], true)) {

        $error = 'Tindakan verifikasi tidak valid.';

    } elseif (
        $action === 'tolak' &&
        ($alasan === '' || mb_strlen($alasan, 'UTF-8') > 250)
    ) {

        $error = 'Alasan penolakan wajib diisi dan maksimal 250 karakter.';

    } else {

        // ---------------------------------------------
        // AMBIL DATA PESANAN
        // ---------------------------------------------
        $stmt = mysqli_prepare(
            $conn,
            "SELECT
                id_pesanan,
                metode_pembayaran,
                status,
                status_pembayaran,
                bukti_pembayaran
             FROM pesanan
             WHERE id_pesanan = ?
             LIMIT 1"
        );

        if (!$stmt) {

            error_log(
                'Prepare select verifikasi pembayaran gagal: ' .
                mysqli_error($conn)
            );

            $error = 'Terjadi kesalahan saat memeriksa pesanan.';

        } else {

            mysqli_stmt_bind_param($stmt, 'i', $id);

            if (!mysqli_stmt_execute($stmt)) {

                error_log(
                    'Execute select verifikasi pembayaran gagal: ' .
                    mysqli_stmt_error($stmt)
                );

                $error = 'Data pesanan gagal diperiksa.';

                $order = null;

            } else {

                $resultOrder = mysqli_stmt_get_result($stmt);
                $order = $resultOrder
                    ? mysqli_fetch_assoc($resultOrder)
                    : null;
            }

            mysqli_stmt_close($stmt);

            // -----------------------------------------
            // VALIDASI PESANAN
            // -----------------------------------------
            if ($error === '') {

                if (!$order) {

                    $error = 'Pesanan tidak ditemukan.';

                } elseif (
                    strtoupper((string) $order['metode_pembayaran']) !== 'QRIS'
                ) {

                    $error = 'Verifikasi ini hanya berlaku untuk pembayaran QRIS.';

                } elseif (
                    (string) $order['status_pembayaran'] !== 'menunggu_verifikasi'
                ) {

                    $error = 'Pesanan ini tidak sedang menunggu verifikasi pembayaran.';

                } elseif (
                    $action === 'setujui' &&
                    trim((string) $order['bukti_pembayaran']) === ''
                ) {

                    $error = 'Bukti pembayaran belum tersedia.';

                } elseif (
                    $action === 'setujui' &&
                    urlBuktiPembayaran($order['bukti_pembayaran']) === ''
                ) {

                    $error = 'File bukti pembayaran tidak tersedia atau tidak valid.';

                }
            }

            // -----------------------------------------
            // UPDATE STATUS PEMBAYARAN
            // -----------------------------------------
            if ($error === '') {

                $newPaymentStatus = (
                    $action === 'setujui'
                ) ? 'terverifikasi' : 'ditolak';

                /*
                 * Update bersyarat:
                 * - ID harus cocok.
                 * - Metode harus QRIS.
                 * - Status sebelumnya harus menunggu_verifikasi.
                 *
                 * Kondisi ini mencegah dua kasir memutuskan
                 * pembayaran yang sama secara bersamaan.
                 *
                 * Persetujuan juga memastikan bukti masih terisi.
                 */

                if ($action === 'setujui') {

                    $update = mysqli_prepare(
                        $conn,
                        "UPDATE pesanan
                         SET status_pembayaran = ?
                         WHERE id_pesanan = ?
                           AND metode_pembayaran = 'QRIS'
                           AND status_pembayaran = 'menunggu_verifikasi'
                           AND bukti_pembayaran IS NOT NULL
                           AND bukti_pembayaran <> ''"
                    );

                } else {

                    $update = mysqli_prepare(
                        $conn,
                        "UPDATE pesanan
                         SET status_pembayaran = ?
                         WHERE id_pesanan = ?
                           AND metode_pembayaran = 'QRIS'
                           AND status_pembayaran = 'menunggu_verifikasi'"
                    );
                }

                if (!$update) {

                    error_log(
                        'Prepare update pembayaran gagal: ' .
                        mysqli_error($conn)
                    );

                    $error = 'Status pembayaran gagal diperbarui.';

                } else {

                    mysqli_stmt_bind_param(
                        $update,
                        'si',
                        $newPaymentStatus,
                        $id
                    );

                    if (!mysqli_stmt_execute($update)) {

                        error_log(
                            'Execute update pembayaran gagal: ' .
                            mysqli_stmt_error($update)
                        );

                        $error = 'Status pembayaran gagal diperbarui.';

                    } elseif (mysqli_stmt_affected_rows($update) === 1) {

                        if ($action === 'setujui') {

                            $success =
                                'Pembayaran pesanan #' . $id .
                                ' berhasil disetujui. Pesanan tetap menunggu proses kasir.';

                        } else {

                            $success =
                                'Bukti pembayaran pesanan #' . $id .
                                ' berhasil ditolak. Pelanggan dapat mengunggah bukti baru.';
                        }

                    } else {

                        $error =
                            'Status pembayaran sudah berubah atau pesanan tidak lagi memenuhi syarat. Muat ulang halaman.';
                    }

                    mysqli_stmt_close($update);
                }
            }
        }
    }
}

// =====================================================
// AMBIL DATA PESANAN QRIS
// =====================================================
$sql = "
    SELECT
        p.id_pesanan,
        p.tanggal_pesanan,
        p.total_harga,
        p.alamat_pengiriman,
        p.metode_pembayaran,
        p.status,
        p.status_pembayaran,
        p.bukti_pembayaran,
        u.nama AS nama_pelanggan
    FROM pesanan p
    LEFT JOIN users u
        ON u.id_user = p.id_user
    WHERE p.metode_pembayaran = 'QRIS'
    ORDER BY
        CASE
            WHEN p.status_pembayaran = 'menunggu_verifikasi' THEN 0
            ELSE 1
        END,
        p.tanggal_pesanan DESC
";

$result = mysqli_query($conn, $sql);

if (!$result) {

    error_log(
        'Query daftar verifikasi pembayaran gagal: ' .
        mysqli_error($conn)
    );

    http_response_code(500);
    exit('Data pembayaran gagal dimuat. Silakan coba kembali.');
}

$orders = [];

while ($row = mysqli_fetch_assoc($result)) {
    $orders[] = $row;
}

mysqli_free_result($result);

// =====================================================
// HITUNG JUMLAH MENUNGGU VERIFIKASI
// =====================================================
$waitingCount = 0;

foreach ($orders as $order) {
    if (
        (string) $order['status_pembayaran'] === 'menunggu_verifikasi'
    ) {
        $waitingCount++;
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Verifikasi Pembayaran QRIS - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        /* ========================================
           RESET DAN DASAR
        ======================================== */
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f7fb;
            color: #172b4d;
            font-family: Arial, Helvetica, sans-serif;
        }

        /* ========================================
           TOPBAR
        ======================================== */
        .top {
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: 18px max(20px, calc((100% - 1180px) / 2));
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .brand {
            font-size: 21px;
            font-weight: 800;
            color: #174477;
        }

        .sub {
            font-size: 13px;
            color: #64748b;
            margin-top: 5px;
        }

        .top a {
            color: #176dcc;
            text-decoration: none;
            font-weight: 700;
        }

        .top a:hover {
            text-decoration: underline;
        }

        /* ========================================
           LAYOUT UTAMA
        ======================================== */
        .wrap {
            max-width: 1180px;
            margin: 28px auto;
            padding: 0 18px;
        }

        .heading {
            display: flex;
            justify-content: space-between;
            align-items: end;
            gap: 15px;
            margin-bottom: 20px;
        }

        .heading h1 {
            margin: 0;
            font-size: 27px;
        }

        .muted {
            color: #64748b;
            font-size: 14px;
        }

        /* ========================================
           NOTIFIKASI
        ======================================== */
        .notice {
            padding: 13px 15px;
            border-radius: 10px;
            margin: 14px 0;
            line-height: 1.5;
        }

        .err {
            background: #fff1f2;
            color: #9f1239;
            border: 1px solid #fecdd3;
        }

        .ok {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        /* ========================================
           DAFTAR PESANAN
        ======================================== */
        .list {
            display: grid;
            gap: 16px;
        }

        .order {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px #0f172a08;
        }

        .order-head {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            border-bottom: 1px solid #edf1f5;
            padding-bottom: 14px;
            margin-bottom: 16px;
        }

        .order-head h2 {
            font-size: 18px;
            margin: 0 0 5px;
        }

        .amount {
            font-size: 21px;
            font-weight: 800;
            color: #1672ce;
            margin-bottom: 7px;
        }

        /* ========================================
           STATUS PEMBAYARAN
        ======================================== */
        .pill {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 999px;
            background: #fff7ed;
            color: #9a3412;
            font-size: 12px;
            font-weight: 700;
        }

        .pill.good {
            background: #dcfce7;
            color: #166534;
        }

        .pill.bad {
            background: #fee2e2;
            color: #991b1b;
        }

        /* ========================================
           DETAIL PESANAN DAN BUKTI
        ======================================== */
        .grid {
            display: grid;
            grid-template-columns: minmax(220px, 320px) 1fr;
            gap: 20px;
        }

        .proof {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            min-height: 160px;
            padding: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .proof img {
            display: block;
            max-width: 100%;
            max-height: 420px;
            object-fit: contain;
            border-radius: 6px;
        }

        .proof a {
            display: block;
        }

        .no-proof {
            color: #9f1239;
            text-align: center;
            font-size: 14px;
            line-height: 1.5;
        }

        .details p {
            margin: 7px 0;
            line-height: 1.45;
            overflow-wrap: anywhere;
        }

        /* ========================================
           TOMBOL AKSI
        ======================================== */
        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .btn {
            border: 0;
            border-radius: 9px;
            padding: 11px 15px;
            font-weight: 700;
            cursor: pointer;
            font-size: 14px;
            transition: .2s ease;
        }

        .btn:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        .approve {
            background: #16834a;
            color: #fff;
        }

        .approve:hover:not(:disabled) {
            background: #116b3c;
        }

        .reject {
            background: #fff;
            color: #b42318;
            border: 1px solid #fecaca;
        }

        .reject:hover {
            background: #fff1f2;
        }

        .reason {
            width: 100%;
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            margin-top: 8px;
            font: inherit;
        }

        .reason:focus {
            outline: none;
            border-color: #1672ce;
            box-shadow: 0 0 0 3px rgba(22, 114, 206, .1);
        }

        .actions form {
            flex: 1;
            min-width: 220px;
        }

        /* ========================================
           KONDISI KOSONG
        ======================================== */
        .empty {
            padding: 35px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            text-align: center;
            color: #64748b;
        }

        /* ========================================
           RESPONSIVE
        ======================================== */
        @media (max-width: 700px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .heading {
                align-items: start;
                flex-direction: column;
            }

            .wrap {
                margin-top: 20px;
            }

            .order {
                padding: 15px;
            }

            .top {
                padding: 15px 18px;
                align-items: flex-start;
                flex-direction: column;
            }

            .actions {
                flex-direction: column;
            }

            .actions form {
                width: 100%;
            }
        }
    </style>
</head>

<body>

    <!-- ========================================
         TOPBAR
    ======================================== -->
    <header class="top">
        <div>
            <div class="brand"><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?> · Kasir</div>
            <div class="sub">Verifikasi bukti pembayaran QRIS</div>
        </div>

        <div class="muted">
            Masuk sebagai <strong><?= e($name) ?></strong>
            ·
            <a href="pesanan.php">Kembali ke Pesanan</a>
        </div>
    </header>

    <!-- ========================================
         KONTEN UTAMA
    ======================================== -->
    <main class="wrap">

        <div class="heading">
            <div>
                <h1>Verifikasi Pembayaran</h1>
                <p class="muted">
                    Periksa nominal dan bukti pembayaran sebelum menyetujui pembayaran.
                </p>
            </div>

            <span class="pill">
                <?= (int) $waitingCount ?> menunggu verifikasi
            </span>
        </div>

        <!-- NOTIFIKASI -->
        <?php if ($error !== ''): ?>
            <div class="notice err" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div class="notice ok" role="status">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <!-- DAFTAR PESANAN -->
        <?php if (empty($orders)): ?>

            <div class="empty">
                Belum ada pesanan dengan metode pembayaran QRIS.
            </div>

        <?php else: ?>

            <div class="list">

                <?php foreach ($orders as $o): ?>

                    <?php
                    $id_pesanan = (int) $o['id_pesanan'];

                    $status_bayar = (string) (
                        $o['status_pembayaran'] ?? ''
                    );

                    $path_bukti = trim(
                        (string) ($o['bukti_pembayaran'] ?? '')
                    );

                    $url_bukti = urlBuktiPembayaran($path_bukti);

                    $status_class = '';

                    if ($status_bayar === 'terverifikasi') {
                        $status_class = 'good';
                    } elseif ($status_bayar === 'ditolak') {
                        $status_class = 'bad';
                    }

                    ?>

                    <article class="order">

                        <!-- HEADER PESANAN -->
                        <div class="order-head">

                            <div>
                                <h2>
                                    Pesanan #<?= $id_pesanan ?>
                                    ·
                                    <?= e($o['nama_pelanggan'] ?? 'Pelanggan') ?>
                                </h2>

                                <div class="muted">
                                    <?= e($o['tanggal_pesanan']) ?>
                                </div>
                            </div>

                            <div>
                                <div class="amount">
                                    <?= rp($o['total_harga']) ?>
                                </div>

                                <span class="pill <?= e($status_class) ?>">
                                    <?= e(statusPembayaranLabel($status_bayar)) ?>
                                </span>
                            </div>

                        </div>

                        <!-- DETAIL DAN BUKTI -->
                        <div class="grid">

                            <!-- BUKTI PEMBAYARAN -->
                            <div>

                                <div class="proof">

                                    <?php if ($url_bukti !== ''): ?>

                                        <a
                                            href="<?= e($url_bukti) ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label="Lihat bukti pembayaran pesanan <?= $id_pesanan ?>"
                                        >
                                            <img
                                                src="<?= e($url_bukti) ?>"
                                                alt="Bukti pembayaran pesanan <?= $id_pesanan ?>"
                                                loading="lazy"
                                            >
                                        </a>

                                    <?php else: ?>

                                        <div class="no-proof">
                                            Bukti pembayaran tidak tersedia atau file tidak valid.
                                        </div>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <!-- DETAIL PESANAN -->
                            <div class="details">

                                <p>
                                    <strong>Alamat pengiriman:</strong>
                                    <br>
                                    <?= nl2br(e($o['alamat_pengiriman'])) ?>
                                </p>

                                <p>
                                    <strong>Status pesanan:</strong>
                                    <?= e($o['status']) ?>
                                </p>

                                <p>
                                    <strong>Metode pembayaran:</strong>
                                    <?= e($o['metode_pembayaran']) ?>
                                </p>

                                <p>
                                    <strong>Status pembayaran:</strong>
                                    <?= e(statusPembayaranLabel($status_bayar)) ?>
                                </p>

                                <!-- FORM VERIFIKASI -->
                                <?php if ($status_bayar === 'menunggu_verifikasi'): ?>

                                    <div class="actions">

                                        <!-- SETUJUI -->
                                        <form
                                            method="POST"
                                            action="verifikasi_pembayaran.php"
                                            onsubmit="return confirm('Pastikan dana pembayaran benar-benar telah diterima. Setujui pembayaran ini?');"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_pesanan"
                                                value="<?= $id_pesanan ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi"
                                                value="setujui"
                                            >

                                            <button
                                                class="btn approve"
                                                type="submit"
                                                <?= $url_bukti === '' ? 'disabled title="Bukti pembayaran tidak tersedia atau tidak valid"' : '' ?>
                                            >
                                                ✓ Setujui Pembayaran
                                            </button>

                                        </form>

                                        <!-- TOLAK -->
                                        <form
                                            method="POST"
                                            action="verifikasi_pembayaran.php"
                                            onsubmit="return confirm('Tolak bukti pembayaran ini?');"
                                        >

                                            <?= csrf_field() ?>

                                            <input
                                                type="hidden"
                                                name="id_pesanan"
                                                value="<?= $id_pesanan ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi"
                                                value="tolak"
                                            >

                                            <label
                                                class="muted"
                                                for="alasan-<?= $id_pesanan ?>"
                                            >
                                                Alasan penolakan
                                            </label>

                                            <input
                                                class="reason"
                                                id="alasan-<?= $id_pesanan ?>"
                                                name="alasan_penolakan"
                                                type="text"
                                                required
                                                maxlength="250"
                                                placeholder="Contoh: nominal tidak sesuai"
                                            >

                                            <button
                                                class="btn reject"
                                                style="margin-top: 8px"
                                                type="submit"
                                            >
                                                Tolak Bukti
                                            </button>

                                        </form>

                                    </div>

                                <?php elseif ($status_bayar === 'ditolak'): ?>

                                    <p class="muted">
                                        Bukti pembayaran ditolak. Pelanggan dapat mengunggah bukti pembayaran baru melalui halaman pesanan.
                                    </p>

                                    <p class="muted">
                                        Catatan: alasan penolakan belum disimpan permanen karena skema kolom catatan belum dikonfirmasi.
                                    </p>

                                <?php elseif ($status_bayar === 'terverifikasi'): ?>

                                    <p class="muted">
                                        Pembayaran sudah disetujui. Lanjutkan pemrosesan pesanan melalui halaman Pesanan.
                                    </p>

                                <?php else: ?>

                                    <p class="muted">
                                        Status pembayaran ini tidak memiliki tindakan verifikasi yang tersedia.
                                    </p>

                                <?php endif; ?>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </main>

</body>
</html>
