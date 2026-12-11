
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


mysqli_query($conn, "SET time_zone = '+07:00'");
mysqli_set_charset($conn, 'utf8mb4');

/* =========================================================
   AUTH
========================================================= */
if (!isset($_SESSION['id_user'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

/* =========================================================
   HELPER
========================================================= */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value): string
{
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function tanggal($value): string
{
    if (!$value) {
        return '-';
    }

    $timestamp = strtotime($value);

    return $timestamp === false
        ? '-'
        : date('d/m/Y H:i', $timestamp);
}

function inputDatetime($value): string
{
    if (!$value) {
        return '';
    }

    $timestamp = strtotime($value);

    return $timestamp === false
        ? ''
        : date('Y-m-d\TH:i', $timestamp);
}

function jenis_label($jenis): string
{
    switch ($jenis) {
        case 'gratis_ongkir':
            return 'Gratis Ongkir';

        case 'diskon_persen':
            return 'Diskon Persen';

        case 'diskon_nominal':
            return 'Diskon Nominal';

        default:
            return ucfirst((string)$jenis);
    }
}

function statusVoucher($voucher): array
{
    if (($voucher['status'] ?? '') !== 'aktif') {
        return [
            'label' => 'Nonaktif',
            'class' => 'inactive'
        ];
    }

    $sekarang = time();
    $mulai = strtotime($voucher['tanggal_mulai'] ?? '');
    $berakhir = strtotime($voucher['tanggal_berakhir'] ?? '');

    if ($mulai !== false && $sekarang < $mulai) {
        return [
            'label' => 'Belum Mulai',
            'class' => 'waiting'
        ];
    }

    if ($berakhir !== false && $sekarang > $berakhir) {
        return [
            'label' => 'Kedaluwarsa',
            'class' => 'expired'
        ];
    }

    $kuota = $voucher['kuota_total'] ?? null;

    if (
        $kuota !== null &&
        (int)$kuota > 0 &&
        (int)($voucher['jumlah_klaim'] ?? 0) >= (int)$kuota
    ) {
        return [
            'label' => 'Kuota Habis',
            'class' => 'expired'
        ];
    }

    return [
        'label' => 'Aktif',
        'class' => 'active'
    ];
}

function panjangTeks(string $teks): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($teks, 'UTF-8')
        : strlen($teks);
}

function validasiTanggalVoucher(string $tanggal): ?DateTime
{
    $obj = DateTime::createFromFormat('!Y-m-d\TH:i', $tanggal);
    $errors = DateTime::getLastErrors();

    if (
        !$obj ||
        ($errors !== false && (
            $errors['warning_count'] > 0 ||
            $errors['error_count'] > 0
        )) ||
        $obj->format('Y-m-d\TH:i') !== $tanggal
    ) {
        return null;
    }

    return $obj;
}

function flashVoucher(string $pesan, string $tipe = 'success'): void
{
    $_SESSION['flash_voucher'] = $pesan;
    $_SESSION['flash_voucher_type'] = $tipe;

    header("Location: voucher.php");
    exit;
}

/* =========================================================
   USER DAN CSRF
========================================================= */
$nama_user = $_SESSION['nama'] ?? 'Admin';
$csrf = csrf_token();

/* =========================================================
   FLASH MESSAGE
========================================================= */
$pesan = $_SESSION['flash_voucher'] ?? '';
$tipe_pesan = $_SESSION['flash_voucher_type'] ?? 'success';

unset(
    $_SESSION['flash_voucher'],
    $_SESSION['flash_voucher_type']
);

/* =========================================================
   PROSES FORM
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flashVoucher(
            'Sesi keamanan tidak valid atau telah kedaluwarsa. Silakan coba kembali.',
            'error'
        );
    }

    $aksi = trim((string)($_POST['aksi'] ?? ''));

    /* =====================================================
       TAMBAH / EDIT VOUCHER
    ===================================================== */
    if ($aksi === 'simpan') {

        $id_voucher = filter_var(
            $_POST['id_voucher'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $id_voucher = $id_voucher === false ? 0 : (int)$id_voucher;

        $nama = trim((string)($_POST['nama_voucher'] ?? ''));
        $deskripsi = trim((string)($_POST['deskripsi'] ?? ''));
        $jenis = trim((string)($_POST['jenis_voucher'] ?? ''));

        $nilai_input = trim((string)($_POST['nilai_diskon'] ?? ''));
        $minimal_input = trim((string)($_POST['minimal_belanja'] ?? '0'));
        $maksimal = trim((string)($_POST['maksimal_potongan'] ?? ''));
        $kuota = trim((string)($_POST['kuota_total'] ?? ''));

        $tanggal_mulai = trim((string)($_POST['tanggal_mulai'] ?? ''));
        $tanggal_berakhir = trim((string)($_POST['tanggal_berakhir'] ?? ''));

        $status = trim((string)($_POST['status'] ?? 'aktif'));

        if ($id_voucher < 0) {
            flashVoucher('ID voucher tidak valid.', 'error');
        }

        if ($nama === '' || panjangTeks($nama) > 100) {
            flashVoucher(
                'Nama voucher wajib diisi dan maksimal 100 karakter.',
                'error'
            );
        }

        if (panjangTeks($deskripsi) > 5000) {
            flashVoucher('Deskripsi voucher terlalu panjang.', 'error');
        }

        $jenis_valid = [
            'gratis_ongkir',
            'diskon_persen',
            'diskon_nominal'
        ];

        if (!in_array($jenis, $jenis_valid, true)) {
            flashVoucher('Jenis voucher tidak valid.', 'error');
        }

        if (!in_array($status, ['aktif', 'nonaktif'], true)) {
            flashVoucher('Status voucher tidak valid.', 'error');
        }

        if (
            $nilai_input === '' ||
            !is_numeric($nilai_input) ||
            !is_finite((float)$nilai_input)
        ) {
            flashVoucher('Nilai diskon harus berupa angka yang valid.', 'error');
        }

        if (
            $minimal_input === '' ||
            !is_numeric($minimal_input) ||
            !is_finite((float)$minimal_input)
        ) {
            flashVoucher('Minimal belanja harus berupa angka yang valid.', 'error');
        }

        $nilai = (float)$nilai_input;
        $minimal = (float)$minimal_input;

        if ($nilai < 0 || $minimal < 0) {
            flashVoucher('Nilai diskon dan minimal belanja tidak boleh negatif.', 'error');
        }

        if (
            $nilai > 999999999999 ||
            $minimal > 999999999999
        ) {
            flashVoucher('Nilai voucher terlalu besar.', 'error');
        }

        /* VALIDASI TANGGAL */
        $mulai_obj = validasiTanggalVoucher($tanggal_mulai);
        $akhir_obj = validasiTanggalVoucher($tanggal_berakhir);

        if (!$mulai_obj || !$akhir_obj) {
            flashVoucher(
                'Tanggal mulai dan berakhir wajib diisi dengan format yang benar.',
                'error'
            );
        }

        if ($akhir_obj <= $mulai_obj) {
            flashVoucher(
                'Tanggal berakhir harus setelah tanggal mulai.',
                'error'
            );
        }

        $tanggal_mulai_db = $mulai_obj->format('Y-m-d H:i:s');
        $tanggal_berakhir_db = $akhir_obj->format('Y-m-d H:i:s');

        /* VALIDASI MAKSIMAL POTONGAN */
        $maksimal_db = null;

        if ($maksimal !== '') {
            if (
                !is_numeric($maksimal) ||
                !is_finite((float)$maksimal) ||
                (float)$maksimal <= 0 ||
                (float)$maksimal > 999999999999
            ) {
                flashVoucher(
                    'Maksimal potongan harus berupa angka lebih dari nol.',
                    'error'
                );
            }

            $maksimal_db = (float)$maksimal;
        }

        /* VALIDASI KUOTA */
        $kuota_db = null;

        if ($kuota !== '') {
            if (
                !ctype_digit($kuota) ||
                (int)$kuota <= 0 ||
                (int)$kuota > 2147483647
            ) {
                flashVoucher(
                    'Kuota harus berupa bilangan bulat lebih dari nol.',
                    'error'
                );
            }

            $kuota_db = (int)$kuota;
        }

        /* VALIDASI JENIS VOUCHER */
        if ($jenis === 'gratis_ongkir') {

            $nilai = 0;
            $minimal = 150000;
            $maksimal_db = 7500;

        } elseif ($jenis === 'diskon_persen') {

            if ($nilai <= 0 || $nilai > 100) {
                flashVoucher(
                    'Diskon persen harus antara 1 sampai 100.',
                    'error'
                );
            }

        } elseif ($jenis === 'diskon_nominal') {

            if ($nilai <= 0) {
                flashVoucher(
                    'Nominal diskon harus lebih dari nol.',
                    'error'
                );
            }
        }

        /* SIMPAN DENGAN TRANSAKSI */
        try {

            mysqli_begin_transaction($conn);

            if ($id_voucher > 0) {

                $cek = mysqli_prepare(
                    $conn,
                    "SELECT id_voucher
                     FROM voucher
                     WHERE id_voucher = ?
                     FOR UPDATE"
                );

                mysqli_stmt_bind_param($cek, 'i', $id_voucher);
                mysqli_stmt_execute($cek);

                $hasil_cek = mysqli_stmt_get_result($cek);
                $ada = mysqli_num_rows($hasil_cek) > 0;

                mysqli_stmt_close($cek);

                if (!$ada) {
                    throw new RuntimeException('Voucher tidak ditemukan.');
                }

                /* Pastikan kuota tidak lebih kecil dari jumlah klaim */
                if ($kuota_db !== null) {

                    $stmt_kuota = mysqli_prepare(
                        $conn,
                        "SELECT COUNT(*) AS jumlah_klaim
                         FROM users_voucher
                         WHERE id_voucher = ?"
                    );

                    mysqli_stmt_bind_param(
                        $stmt_kuota,
                        'i',
                        $id_voucher
                    );

                    mysqli_stmt_execute($stmt_kuota);

                    $hasil_kuota = mysqli_stmt_get_result($stmt_kuota);
                    $data_kuota = mysqli_fetch_assoc($hasil_kuota);

                    mysqli_stmt_close($stmt_kuota);

                    $jumlah_klaim = (int)($data_kuota['jumlah_klaim'] ?? 0);

                    if ($kuota_db < $jumlah_klaim) {
                        throw new RuntimeException(
                            'Kuota baru tidak boleh lebih kecil dari jumlah voucher yang sudah diklaim (' .
                            number_format($jumlah_klaim) .
                            ').'
                        );
                    }
                }

                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE voucher SET
                        nama_voucher = ?,
                        deskripsi = ?,
                        jenis_voucher = ?,
                        nilai_diskon = ?,
                        minimal_belanja = ?,
                        maksimal_potongan = ?,
                        kuota_total = ?,
                        tanggal_mulai = ?,
                        tanggal_berakhir = ?,
                        status = ?
                     WHERE id_voucher = ?"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'sssdddisssi',
                    $nama,
                    $deskripsi,
                    $jenis,
                    $nilai,
                    $minimal,
                    $maksimal_db,
                    $kuota_db,
                    $tanggal_mulai_db,
                    $tanggal_berakhir_db,
                    $status,
                    $id_voucher
                );

            } else {

                $stmt = mysqli_prepare(
                    $conn,
                    "INSERT INTO voucher (
                        nama_voucher,
                        deskripsi,
                        jenis_voucher,
                        nilai_diskon,
                        minimal_belanja,
                        maksimal_potongan,
                        kuota_total,
                        tanggal_mulai,
                        tanggal_berakhir,
                        status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'sssdddisss',
                    $nama,
                    $deskripsi,
                    $jenis,
                    $nilai,
                    $minimal,
                    $maksimal_db,
                    $kuota_db,
                    $tanggal_mulai_db,
                    $tanggal_berakhir_db,
                    $status
                );
            }

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            flashVoucher(
                $id_voucher > 0
                    ? 'Voucher berhasil diperbarui.'
                    : 'Voucher berhasil ditambahkan.'
            );

        } catch (Throwable $e) {

            try {
                mysqli_rollback($conn);
            } catch (Throwable $rollbackError) {
                error_log('[ADMIN VOUCHER ROLLBACK] ' . $rollbackError->getMessage());
            }

            error_log('[ADMIN VOUCHER SIMPAN] ' . $e->getMessage());

            if ($e instanceof RuntimeException) {
                flashVoucher($e->getMessage(), 'error');
            }

            flashVoucher(
                'Terjadi kesalahan saat menyimpan voucher. Silakan coba kembali.',
                'error'
            );
        }
    }

    /* =====================================================
       UBAH STATUS VOUCHER
    ===================================================== */
    elseif ($aksi === 'ubah_status') {

        $id_voucher = filter_var(
            $_POST['id_voucher'] ?? 0,
            FILTER_VALIDATE_INT
        );

        $id_voucher = $id_voucher === false ? 0 : (int)$id_voucher;

        $status_baru = trim((string)($_POST['status_baru'] ?? ''));

        if (
            $id_voucher <= 0 ||
            !in_array($status_baru, ['aktif', 'nonaktif'], true)
        ) {
            flashVoucher('Data perubahan status tidak valid.', 'error');
        }

        try {

            mysqli_begin_transaction($conn);

            $cek = mysqli_prepare(
                $conn,
                "SELECT id_voucher
                 FROM voucher
                 WHERE id_voucher = ?
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($cek, 'i', $id_voucher);
            mysqli_stmt_execute($cek);

            $hasil = mysqli_stmt_get_result($cek);
            $ada = mysqli_num_rows($hasil) > 0;

            mysqli_stmt_close($cek);

            if (!$ada) {
                throw new RuntimeException('Voucher tidak ditemukan.');
            }

            /* Cek kuota jika voucher akan diaktifkan */
            if ($status_baru === 'aktif') {

                $cek_kuota = mysqli_prepare(
                    $conn,
                    "SELECT
                        v.kuota_total,
                        COUNT(uv.id_user_voucher) AS jumlah_klaim
                     FROM voucher v
                     LEFT JOIN users_voucher uv
                        ON uv.id_voucher = v.id_voucher
                     WHERE v.id_voucher = ?
                     GROUP BY v.id_voucher, v.kuota_total"
                );

                mysqli_stmt_bind_param(
                    $cek_kuota,
                    'i',
                    $id_voucher
                );

                mysqli_stmt_execute($cek_kuota);

                $hasil_kuota = mysqli_stmt_get_result($cek_kuota);
                $data_kuota = mysqli_fetch_assoc($hasil_kuota);

                mysqli_stmt_close($cek_kuota);

                if (
                    $data_kuota &&
                    $data_kuota['kuota_total'] !== null &&
                    (int)$data_kuota['jumlah_klaim'] >= (int)$data_kuota['kuota_total']
                ) {
                    throw new RuntimeException(
                        'Voucher tidak dapat diaktifkan karena kuotanya sudah habis.'
                    );
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE voucher
                 SET status = ?
                 WHERE id_voucher = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                'si',
                $status_baru,
                $id_voucher
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            flashVoucher(
                $status_baru === 'aktif'
                    ? 'Voucher berhasil diaktifkan.'
                    : 'Voucher berhasil dinonaktifkan.'
            );

        } catch (Throwable $e) {

            try {
                mysqli_rollback($conn);
            } catch (Throwable $rollbackError) {
                error_log('[ADMIN VOUCHER STATUS ROLLBACK] ' . $rollbackError->getMessage());
            }

            error_log('[ADMIN VOUCHER STATUS] ' . $e->getMessage());

            if ($e instanceof RuntimeException) {
                flashVoucher($e->getMessage(), 'error');
            }

            flashVoucher(
                'Terjadi kesalahan saat mengubah status voucher.',
                'error'
            );
        }
    }

    else {
        flashVoucher('Aksi yang diminta tidak dikenali.', 'error');
    }
}

/* =========================================================
   DATA EDIT
========================================================= */
$data_edit = null;
$error_data = '';

if (isset($_GET['edit'])) {

    $id_edit = filter_var(
        $_GET['edit'],
        FILTER_VALIDATE_INT
    );

    if ($id_edit === false || (int)$id_edit <= 0) {
        flashVoucher('ID voucher tidak valid.', 'error');
    }

    try {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT *
             FROM voucher
             WHERE id_voucher = ?"
        );

        $id_edit = (int)$id_edit;

        mysqli_stmt_bind_param($stmt, 'i', $id_edit);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $data_edit = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if (!$data_edit) {
            flashVoucher('Voucher tidak ditemukan.', 'error');
        }

    } catch (Throwable $e) {

        error_log('[ADMIN VOUCHER EDIT] ' . $e->getMessage());

        flashVoucher(
            'Data voucher gagal dimuat. Silakan coba kembali.',
            'error'
        );
    }
}

/* =========================================================
   DATA VOUCHER
========================================================= */
$daftar_voucher = [];

try {

    $sql = "
        SELECT
            v.*,
            COALESCE(k.jumlah_klaim, 0) AS jumlah_klaim,
            COALESCE(k.jumlah_digunakan, 0) AS jumlah_digunakan
        FROM voucher v
        LEFT JOIN (
            SELECT
                id_voucher,
                COUNT(*) AS jumlah_klaim,
                SUM(
                    CASE
                        WHEN status = 'digunakan' THEN 1
                        ELSE 0
                    END
                ) AS jumlah_digunakan
            FROM users_voucher
            GROUP BY id_voucher
        ) k ON k.id_voucher = v.id_voucher
        ORDER BY v.tanggal_dibuat DESC
    ";

    $q = mysqli_query($conn, $sql);

    if (!$q) {
        throw new RuntimeException('Query daftar voucher gagal.');
    }

    while ($row = mysqli_fetch_assoc($q)) {

        $row['jumlah_klaim'] = (int)($row['jumlah_klaim'] ?? 0);
        $row['jumlah_digunakan'] = (int)($row['jumlah_digunakan'] ?? 0);

        $daftar_voucher[] = $row;
    }

    mysqli_free_result($q);

} catch (Throwable $e) {

    error_log('[ADMIN VOUCHER DATA] ' . $e->getMessage());

    $error_data = 'Data voucher gagal dimuat. Silakan muat ulang halaman.';
}

/* =========================================================
   STATISTIK
========================================================= */
$total_voucher = count($daftar_voucher);
$total_aktif = 0;
$total_nonaktif = 0;
$total_digunakan = 0;

foreach ($daftar_voucher as $v) {

    if ($v['status'] === 'aktif') {
        $total_aktif++;
    } else {
        $total_nonaktif++;
    }

    $total_digunakan += $v['jumlah_digunakan'];
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Promo & Voucher - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #f5f7fb;
    color: #172033;
}

body.menu-open {
    overflow: hidden;
}

a {
    color: inherit;
    text-decoration: none;
}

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

.hamburger {
    width: 42px;
    height: 42px;
    border: none;
    border-radius: 10px;
    background: #f1f5f9;
    color: #1e293b;
    font-size: 23px;
    cursor: pointer;
}

.hamburger:hover {
    background: #e2e8f0;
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
    display: flex;
    align-items: center;
    justify-content: center;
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

.brand-text strong {
    font-size: 17px;
    font-weight: 800;
    color: #111827;
}

.brand-text span {
    font-size: 12px;
    color: #64748b;
    margin-top: 3px;
}

.top-user {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
}

.top-avatar,
.drawer-avatar {
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
}

.top-avatar {
    width: 38px;
    height: 38px;
}

.top-user-info,
.drawer-user-info {
    display: flex;
    flex-direction: column;
}

.top-user-info strong {
    font-size: 14px;
}

.top-user-info span {
    font-size: 12px;
    color: #64748b;
    margin-top: 2px;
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
    background: #fff;
    z-index: 1100;
    transform: translateX(-100%);
    transition: transform .28s ease;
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

.drawer-logo {
    width: 43px;
    height: 43px;
    background: transparent;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
}

.drawer-logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.drawer-brand-text {
    display: flex;
    flex-direction: column;
}

.drawer-brand-text strong {
    color: #173b63;
    font-size: 15px;
    font-weight: 700;
}

.drawer-brand-text span {
    margin-top: 3px;
    color: #8998a9;
    font-size: 11px;
}

.drawer-close {
    width: 34px;
    height: 34px;
    border: none;
    border-radius: 8px;
    background: #f1f5f9;
    color: #475569;
    font-size: 23px;
    cursor: pointer;
}

.drawer-close:hover {
    background: #e2e8f0;
}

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

.drawer-avatar {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    font-size: 14px;
}

.drawer-user-info strong {
    font-size: 13px;
    color: #29435e;
    font-weight: 700;
}

.drawer-user-info span {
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
    font-weight: 700;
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

.menu-link:hover {
    color: #0879e8;
    background: #f0f6ff;
}

.menu-link.active {
    color: #0879e8;
    background: #e5f1ff;
    font-weight: 700;
}

.menu-icon {
    width: 19px;
    min-width: 19px;
    text-align: center;
    font-size: 14px;
}

.drawer-footer {
    padding: 12px 15px 17px;
    border-top: 1px solid #edf0f5;
    background: #fff;
}

.logout-form {
    margin: 0;
    width: 100%;
}

.logout-link {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 12px;
    border: none;
    border-radius: 9px;
    background: transparent;
    color: #d64b4b;
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.logout-link:hover {
    background: #fff1f2;
}

/* MAIN */
.main {
    max-width: 1250px;
    margin: auto;
    padding: 30px 24px 55px;
}

.page-header {
    margin-bottom: 22px;
}

.page-header h1 {
    font-size: 29px;
    color: #102a43;
    margin-bottom: 7px;
}

.page-header p {
    color: #64748b;
    font-size: 14px;
}

.welcome {
    background: linear-gradient(135deg, #1667aa, #195b96);
    color: #fff;
    border-radius: 16px;
    padding: 24px 26px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.welcome h2 {
    font-size: 21px;
    margin-bottom: 7px;
}

.welcome p {
    color: #dbeafe;
    font-size: 13px;
    line-height: 1.6;
}

.today-box {
    min-width: 170px;
    padding: 13px 15px;
    border: 1px solid rgba(255,255,255,.25);
    background: rgba(255,255,255,.10);
    border-radius: 12px;
    text-align: right;
}

.today-box span {
    display: block;
    color: #dbeafe;
    font-size: 11px;
    margin-bottom: 4px;
}

.today-box strong {
    font-size: 14px;
}

/* STATISTIK */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}

.stat-card {
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 14px;
    padding: 18px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
    min-height: 125px;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.stat-title {
    color: #64748b;
    font-size: 12px;
    font-weight: 700;
}

.stat-icon {
    width: 39px;
    height: 39px;
    border-radius: 10px;
    background: #eaf4ff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.stat-value {
    margin-top: 13px;
    color: #155fa0;
    font-size: 25px;
    font-weight: 800;
}

.stat-card.warning .stat-icon {
    background: #fff7df;
}

.stat-card.warning .stat-value {
    color: #b77900;
}

.stat-card.success .stat-icon {
    background: #e9f9f2;
}

.stat-card.success .stat-value {
    color: #059669;
}

/* CARD */
.card {
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 14px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, .04);
    margin-bottom: 20px;
}

.card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 20px;
}

.card-header h2 {
    font-size: 18px;
    color: #1e293b;
}

.card-header p {
    margin-top: 5px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.5;
}

/* BUTTON */
.btn {
    border: none;
    border-radius: 9px;
    padding: 11px 16px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn-primary {
    background: #1677d2;
    color: #fff;
}

.btn-primary:hover {
    background: #0f5fae;
}

.btn-light {
    background: #f1f5f9;
    color: #475569;
}

.btn-light:hover {
    background: #e2e8f0;
}

.btn-danger {
    background: #fff0f0;
    color: #dc2626;
}

.btn-success {
    background: #e9f9f2;
    color: #047857;
}

/* ALERT */
.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
    font-weight: 600;
}

.alert.success {
    color: #047857;
    background: #e9f9f2;
    border: 1px solid #bbf7d0;
}

.alert.error {
    color: #b91c1c;
    background: #fef2f2;
    border: 1px solid #fecaca;
}

/* FORM */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-size: 12px;
    font-weight: 700;
    color: #475569;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid #dbe3ec;
    border-radius: 9px;
    outline: none;
    background: #fff;
    color: #1e293b;
    font-family: inherit;
    font-size: 13px;
}

.form-group textarea {
    min-height: 85px;
    resize: vertical;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px rgba(22,119,210,.10);
}

.form-group input:read-only {
    background: #f1f5f9;
    color: #64748b;
}

.form-hint {
    color: #94a3b8;
    font-size: 11px;
    line-height: 1.5;
}

.form-actions {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 20px;
}

.info-voucher {
    display: none;
    padding: 12px 14px;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    color: #1d4ed8;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
}

.info-voucher.show {
    display: block;
}

/* TABLE */
.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.voucher-table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

.voucher-table th {
    padding: 13px 11px;
    background: #f8fafc;
    color: #64748b;
    border-bottom: 1px solid #e5e7eb;
    font-size: 11px;
    text-align: left;
    white-space: nowrap;
}

.voucher-table td {
    padding: 14px 11px;
    border-bottom: 1px solid #eef2f7;
    color: #334155;
    font-size: 12px;
    vertical-align: middle;
}

.voucher-table tr:last-child td {
    border-bottom: none;
}

.voucher-name {
    color: #1e293b;
    font-size: 13px;
    font-weight: 700;
}

.voucher-description {
    color: #94a3b8;
    font-size: 11px;
    margin-top: 4px;
    max-width: 230px;
    line-height: 1.5;
}

.type-badge,
.status-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 9px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.type-badge {
    background: #e8f3ff;
    color: #1677d2;
}

.status-badge.active {
    background: #e9f9f2;
    color: #047857;
}

.status-badge.waiting {
    background: #fff7df;
    color: #a16207;
}

.status-badge.expired {
    background: #fff0f0;
    color: #dc2626;
}

.status-badge.inactive {
    background: #f1f5f9;
    color: #64748b;
}

.quota-info {
    color: #334155;
    font-weight: 700;
    white-space: nowrap;
}

.action-group {
    display: flex;
    align-items: center;
    gap: 6px;
}

.action-group form {
    margin: 0;
}

.action-group .btn {
    padding: 8px 10px;
    font-size: 11px;
}

.empty-state {
    padding: 35px 10px !important;
    text-align: center;
    color: #94a3b8 !important;
    font-size: 12px !important;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 700px) {
    .topbar {
        padding: 0 15px;
    }

    .brand-text,
    .top-user-info {
        display: none;
    }

    .top-user {
        border: none;
        padding: 4px;
    }

    .main {
        padding: 24px 15px 40px;
    }

    .page-header h1 {
        font-size: 25px;
    }

    .welcome {
        flex-direction: column;
        align-items: flex-start;
    }

    .today-box {
        width: 100%;
        text-align: left;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .card {
        padding: 17px;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 13px;
        min-height: 115px;
    }

    .stat-value {
        font-size: 21px;
    }

    .card-header {
        flex-direction: column;
    }

    .card-header .btn {
        width: 100%;
    }
}
</style>
</head>

<body>

<!-- OVERLAY -->
<div class="menu-overlay" id="menuOverlay" onclick="closeMenu()"></div>

<!-- DRAWER -->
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

        <button type="button" class="drawer-close" onclick="closeMenu()" aria-label="Tutup menu">×</button>
    </div>

    <div class="drawer-user">

        <div class="drawer-avatar">
            <?= e(function_exists('mb_substr') ? mb_strtoupper(mb_substr($nama_user, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($nama_user, 0, 1))) ?>
        </div>

        <div class="drawer-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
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

        <a href="voucher.php" class="menu-link active" aria-current="page">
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

        <a href="blog.php" class="menu-link">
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
        <form action="../auth/logout.php"
              method="POST"
              class="logout-form"
              onsubmit="return confirm('Apakah kamu yakin ingin keluar?');">

            <?= csrf_field(); ?>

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

        <button type="button"
                class="hamburger"
                onclick="toggleMenu()"
                aria-label="Buka menu"
                aria-expanded="false"
                id="hamburgerButton">
            ☰
        </button>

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

        <div class="top-avatar">
            <?= e(function_exists('mb_substr') ? mb_strtoupper(mb_substr($nama_user, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($nama_user, 0, 1))) ?>
        </div>

        <div class="top-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>

    </div>

</header>

<!-- MAIN -->
<main class="main">

    <div class="page-header">
        <h1>Promo & Voucher</h1>
        <p>
            Kelola voucher diskon dan gratis ongkir untuk pelanggan <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
        </p>
    </div>

    <section class="welcome">

        <div>
            <h2>Kelola Promo Toko 🎟️</h2>

            <p>
                Buat promo menarik, atur periode penggunaan,
                dan pantau jumlah voucher yang sudah digunakan pelanggan.
            </p>
        </div>

        <div class="today-box">
            <span>Tanggal hari ini</span>
            <strong><?= e(date('d F Y')) ?></strong>
        </div>

    </section>

    <!-- ALERT -->
    <?php if ($pesan !== ''): ?>
        <div class="alert <?= $tipe_pesan === 'error' ? 'error' : 'success' ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error_data !== ''): ?>
        <div class="alert error">
            <?= e($error_data) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->
    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-title">Total Voucher</span>
                <div class="stat-icon">🎟️</div>
            </div>
            <div class="stat-value"><?= number_format($total_voucher) ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-top">
                <span class="stat-title">Voucher Aktif</span>
                <div class="stat-icon">✅</div>
            </div>
            <div class="stat-value"><?= number_format($total_aktif) ?></div>
        </div>

        <div class="stat-card warning">
            <div class="stat-top">
                <span class="stat-title">Voucher Nonaktif</span>
                <div class="stat-icon">⏸️</div>
            </div>
            <div class="stat-value"><?= number_format($total_nonaktif) ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-title">Total Digunakan</span>
                <div class="stat-icon">🛍️</div>
            </div>
            <div class="stat-value"><?= number_format($total_digunakan) ?></div>
        </div>

    </section>

    <!-- FORM TAMBAH / EDIT -->
    <section class="card" id="formVoucher">

        <div class="card-header">

            <div>
                <h2>
                    <?= $data_edit ? 'Edit Voucher' : 'Tambah Voucher Baru' ?>
                </h2>

                <p>
                    Isi informasi voucher yang akan diberikan kepada pelanggan.
                </p>
            </div>

            <?php if ($data_edit): ?>
                <a href="voucher.php" class="btn btn-light">
                    Batal Edit
                </a>
            <?php endif; ?>

        </div>

        <form method="POST" action="voucher.php">

            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="aksi" value="simpan">

            <input type="hidden"
                   name="id_voucher"
                   value="<?= (int)($data_edit['id_voucher'] ?? 0) ?>">

            <div class="form-grid">

                <div class="form-group">
                    <label for="namaVoucher">Nama Voucher</label>

                    <input type="text"
                           id="namaVoucher"
                           name="nama_voucher"
                           placeholder="Contoh: PROMOHEMAT"
                           maxlength="100"
                           required
                           value="<?= e($data_edit['nama_voucher'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="jenisVoucher">Jenis Voucher</label>

                    <select name="jenis_voucher"
                            id="jenisVoucher"
                            onchange="aturJenisVoucher()"
                            required>

                        <option value="">-- Pilih Jenis Voucher --</option>

                        <option value="gratis_ongkir"
                            <?= (($data_edit['jenis_voucher'] ?? '') === 'gratis_ongkir') ? 'selected' : '' ?>>
                            Gratis Ongkir
                        </option>

                        <option value="diskon_persen"
                            <?= (($data_edit['jenis_voucher'] ?? '') === 'diskon_persen') ? 'selected' : '' ?>>
                            Diskon Persen
                        </option>

                        <option value="diskon_nominal"
                            <?= (($data_edit['jenis_voucher'] ?? '') === 'diskon_nominal') ? 'selected' : '' ?>>
                            Diskon Nominal
                        </option>

                    </select>
                </div>

                <div class="form-group full">
                    <label for="deskripsiVoucher">Deskripsi</label>

                    <textarea name="deskripsi"
                              id="deskripsiVoucher"
                              maxlength="5000"
                              placeholder="Deskripsi singkat voucher..."><?= e($data_edit['deskripsi'] ?? '') ?></textarea>
                </div>

                <div class="form-group" id="nilaiGroup">
                    <label for="nilaiDiskon">Nilai Diskon</label>

                    <input type="number"
                           name="nilai_diskon"
                           id="nilaiDiskon"
                           min="0"
                           step="0.01"
                           required
                           value="<?= e($data_edit['nilai_diskon'] ?? '0') ?>">

                    <span class="form-hint" id="nilaiHint">
                        Masukkan nilai diskon sesuai jenis voucher.
                    </span>
                </div>

                <div class="form-group">
                    <label for="minimalBelanja">Minimal Belanja</label>

                    <input type="number"
                           name="minimal_belanja"
                           id="minimalBelanja"
                           min="0"
                           step="1"
                           required
                           value="<?= e($data_edit['minimal_belanja'] ?? '0') ?>">
                </div>

                <div class="form-group" id="maksimalGroup">
                    <label for="maksimalPotongan">Maksimal Potongan</label>

                    <input type="number"
                           name="maksimal_potongan"
                           id="maksimalPotongan"
                           min="0"
                           step="1"
                           value="<?= e($data_edit['maksimal_potongan'] ?? '') ?>">

                    <span class="form-hint">
                        Kosongkan jika tidak ada batas maksimal.
                    </span>
                </div>

                <div class="form-group">
                    <label for="kuotaTotal">Kuota Voucher</label>

                    <input type="number"
                           name="kuota_total"
                           id="kuotaTotal"
                           min="1"
                           step="1"
                           placeholder="Kosongkan jika tidak terbatas"
                           value="<?= e($data_edit['kuota_total'] ?? '') ?>">

                    <span class="form-hint">
                        Jumlah maksimal voucher yang dapat diklaim.
                    </span>
                </div>

                <div class="form-group">
                    <label for="tanggalMulai">Tanggal Mulai</label>

                    <input type="datetime-local"
                           name="tanggal_mulai"
                           id="tanggalMulai"
                           required
                           value="<?= e(inputDatetime($data_edit['tanggal_mulai'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="tanggalBerakhir">Tanggal Berakhir</label>

                    <input type="datetime-local"
                           name="tanggal_berakhir"
                           id="tanggalBerakhir"
                           required
                           value="<?= e(inputDatetime($data_edit['tanggal_berakhir'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="statusVoucher">Status</label>

                    <select name="status" id="statusVoucher" required>

                        <option value="aktif"
                            <?= (($data_edit['status'] ?? 'aktif') === 'aktif') ? 'selected' : '' ?>>
                            Aktif
                        </option>

                        <option value="nonaktif"
                            <?= (($data_edit['status'] ?? '') === 'nonaktif') ? 'selected' : '' ?>>
                            Nonaktif
                        </option>

                    </select>
                </div>

                <div class="form-group full">
                    <div class="info-voucher" id="infoVoucher">
                        Voucher gratis ongkir berlaku untuk minimal belanja Rp150.000
                        dengan potongan ongkir maksimal Rp7.500.
                    </div>
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn btn-primary">
                    <?= $data_edit ? '💾 Simpan Perubahan' : '＋ Tambahkan Voucher' ?>
                </button>

                <?php if ($data_edit): ?>
                    <a href="voucher.php" class="btn btn-light">
                        Batal
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- DAFTAR VOUCHER -->
    <section class="card">

        <div class="card-header">

            <div>
                <h2>Daftar Voucher</h2>

                <p>
                    Semua voucher yang telah dibuat dan status penggunaannya.
                </p>
            </div>

            <a href="#formVoucher" class="btn btn-primary">
                ＋ Voucher Baru
            </a>

        </div>

        <div class="table-wrap">

            <table class="voucher-table">

                <thead>
                    <tr>
                        <th>Voucher</th>
                        <th>Jenis</th>
                        <th>Nilai</th>
                        <th>Minimal Belanja</th>
                        <th>Periode</th>
                        <th>Kuota</th>
                        <th>Digunakan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($daftar_voucher) > 0): ?>

                    <?php foreach ($daftar_voucher as $v): ?>

                        <?php
                        $status_info = statusVoucher($v);

                        if ($v['jenis_voucher'] === 'gratis_ongkir') {
                            $nilai_tampil = 'Potongan Rp7.500';
                        } elseif ($v['jenis_voucher'] === 'diskon_persen') {
                            $nilai_tampil = number_format((float)$v['nilai_diskon'], 0) . '%';
                        } else {
                            $nilai_tampil = rupiah($v['nilai_diskon']);
                        }

                        $kuota_tampil = $v['kuota_total'] === null
                            ? 'Tidak terbatas'
                            : number_format((int)$v['jumlah_klaim']) . ' / ' .
                                number_format((int)$v['kuota_total']);
                        ?>

                        <tr>

                            <td>
                                <div class="voucher-name">
                                    <?= e($v['nama_voucher']) ?>
                                </div>

                                <div class="voucher-description">
                                    <?= e($v['deskripsi'] ?: 'Tidak ada deskripsi') ?>
                                </div>
                            </td>

                            <td>
                                <span class="type-badge">
                                    <?= e(jenis_label($v['jenis_voucher'])) ?>
                                </span>
                            </td>

                            <td>
                                <strong><?= e($nilai_tampil) ?></strong>

                                <?php if (
                                    $v['maksimal_potongan'] !== null &&
                                    $v['jenis_voucher'] !== 'gratis_ongkir'
                                ): ?>
                                    <div class="voucher-description">
                                        Maks. <?= rupiah($v['maksimal_potongan']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?= rupiah($v['minimal_belanja']) ?>
                            </td>

                            <td>
                                <?= e(tanggal($v['tanggal_mulai'])) ?>
                                <div class="voucher-description">
                                    s.d. <?= e(tanggal($v['tanggal_berakhir'])) ?>
                                </div>
                            </td>

                            <td>
                                <div class="quota-info">
                                    <?= e($kuota_tampil) ?>
                                </div>
                                <div class="voucher-description">Sudah diklaim</div>
                            </td>

                            <td>
                                <strong>
                                    <?= number_format($v['jumlah_digunakan']) ?>
                                </strong>
                                <div class="voucher-description">
                                    Voucher terpakai
                                </div>
                            </td>

                            <td>
                                <span class="status-badge <?= e($status_info['class']) ?>">
                                    <?= e($status_info['label']) ?>
                                </span>
                            </td>

                            <td>
                                <div class="action-group">

                                    <a href="voucher.php?edit=<?= (int)$v['id_voucher'] ?>"
                                       class="btn btn-light">
                                        ✏️ Edit
                                    </a>

                                    <form method="POST"
                                          action="voucher.php"
                                          onsubmit="return confirm('Yakin ingin mengubah status voucher ini?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($csrf) ?>">

                                        <input type="hidden"
                                               name="aksi"
                                               value="ubah_status">

                                        <input type="hidden"
                                               name="id_voucher"
                                               value="<?= (int)$v['id_voucher'] ?>">

                                        <input type="hidden"
                                               name="status_baru"
                                               value="<?= $v['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>">

                                        <?php if ($v['status'] === 'aktif'): ?>

                                            <button type="submit" class="btn btn-danger">
                                                Nonaktifkan
                                            </button>

                                        <?php else: ?>

                                            <button type="submit" class="btn btn-success">
                                                Aktifkan
                                            </button>

                                        <?php endif; ?>

                                    </form>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty-state">
                            Belum ada voucher. Silakan tambahkan voucher pertama.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>
/* =========================================================
   DRAWER
========================================================= */
function openMenu() {
    document.getElementById('drawer').classList.add('show');
    document.getElementById('menuOverlay').classList.add('show');
    document.body.classList.add('menu-open');

    document.getElementById('hamburgerButton')
        .setAttribute('aria-expanded', 'true');
}

function closeMenu() {
    document.getElementById('drawer').classList.remove('show');
    document.getElementById('menuOverlay').classList.remove('show');
    document.body.classList.remove('menu-open');

    document.getElementById('hamburgerButton')
        .setAttribute('aria-expanded', 'false');
}

function toggleMenu() {
    const drawer = document.getElementById('drawer');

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

/* =========================================================
   JENIS VOUCHER
========================================================= */
function aturJenisVoucher() {

    const jenis = document.getElementById('jenisVoucher').value;

    const nilai = document.getElementById('nilaiDiskon');
    const minimal = document.getElementById('minimalBelanja');
    const maksimal = document.getElementById('maksimalPotongan');

    const maksimalGroup = document.getElementById('maksimalGroup');
    const nilaiHint = document.getElementById('nilaiHint');
    const info = document.getElementById('infoVoucher');

    if (jenis === 'gratis_ongkir') {

        nilai.value = 0;
        nilai.readOnly = true;

        minimal.value = 150000;
        minimal.readOnly = true;

        maksimal.value = 7500;
        maksimal.readOnly = true;

        maksimalGroup.style.display = 'none';

        nilaiHint.textContent =
            'Gratis ongkir dengan potongan maksimal Rp7.500.';

        info.classList.add('show');

    } else if (jenis === 'diskon_persen') {

        nilai.readOnly = false;
        minimal.readOnly = false;
        maksimal.readOnly = false;

        maksimalGroup.style.display = 'flex';

        nilai.min = 1;
        nilai.max = 100;
        nilai.step = 1;

        nilaiHint.textContent =
            'Masukkan persentase diskon, misalnya 10 untuk 10%.';

        info.classList.remove('show');

    } else if (jenis === 'diskon_nominal') {

        nilai.readOnly = false;
        minimal.readOnly = false;
        maksimal.readOnly = false;

        maksimalGroup.style.display = 'flex';

        nilai.min = 1;
        nilai.removeAttribute('max');
        nilai.step = 1;

        nilaiHint.textContent =
            'Masukkan nominal potongan dalam rupiah.';

        info.classList.remove('show');

    } else {

        nilai.readOnly = false;
        minimal.readOnly = false;
        maksimal.readOnly = false;

        maksimalGroup.style.display = 'flex';

        info.classList.remove('show');
    }
}

aturJenisVoucher();

/* =========================================================
   SCROLL KE FORM EDIT
========================================================= */
<?php if ($data_edit): ?>
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('formVoucher').scrollIntoView({
        behavior: 'smooth',
        block: 'start'
    });
});
<?php endif; ?>
</script>

</body>
</html>
