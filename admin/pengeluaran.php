
<?php
/**
 * ADMIN - PENGELOLAAN PENGELUARAN
 * Keamanan:
 * - Security dan session terpusat
 * - Autentikasi dan otorisasi admin
 * - CSRF seluruh aksi POST
 * - Prepared statements
 * - Validasi input
 * - Post/Redirect/Get
 * - Error database dicatat ke log
 */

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


// =========================================================
// AUTENTIKASI
// =========================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (strtolower((string)($_SESSION['role'] ?? '')) !== 'admin') {
    header('Location: ../index.php');
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    error_log('[Toko Malaya][Pengeluaran] Koneksi database tidak tersedia.');
    http_response_code(500);
    exit('Terjadi kesalahan pada koneksi database.');
}

$conn->set_charset('utf8mb4');

// =========================================================
// HELPER
// =========================================================
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($value): string
{
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function tanggalIndonesia($tanggal, bool $denganJam = false): string
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime((string)$tanggal);

    if ($timestamp === false) {
        return '-';
    }

    return date($denganJam ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
}

function validasiTanggal(string $tanggal, string $format): ?DateTime
{
    $obj = DateTime::createFromFormat('!' . $format, $tanggal);
    $errors = DateTime::getLastErrors();

    if (
        !$obj ||
        ($errors !== false &&
            ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $obj->format($format) !== $tanggal
    ) {
        return null;
    }

    return $obj;
}

function redirectPengeluaran(string $query = ''): void
{
    header('Location: pengeluaran.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function catatErrorDatabase(Throwable $exception): void
{
    error_log(
        '[Toko Malaya][Pengeluaran] ' .
        get_class($exception) . ': ' . $exception->getMessage()
    );
}

function tutupStatement($stmt): void
{
    if ($stmt instanceof mysqli_stmt) {
        try {
            $stmt->close();
        } catch (Throwable $ignored) {
        }
    }
}

$nama_user = $_SESSION['nama'] ?? 'Admin';
$pesan = '';
$error = '';

// =========================================================
// FILTER TANGGAL
// =========================================================
$hariIni = date('Y-m-d');

$dariInput = $_GET['dari'] ?? date('Y-m-01');
$sampaiInput = $_GET['sampai'] ?? $hariIni;

$dariInput = is_string($dariInput) ? $dariInput : '';
$sampaiInput = is_string($sampaiInput) ? $sampaiInput : '';

$objDari = validasiTanggal($dariInput, 'Y-m-d');
$objSampai = validasiTanggal($sampaiInput, 'Y-m-d');

if (!$objDari || !$objSampai || $dariInput > $sampaiInput) {
    $dari = date('Y-m-01');
    $sampai = $hariIni;
} else {
    $dari = $dariInput;
    $sampai = $sampaiInput;
}

$queryFilter = http_build_query([
    'dari' => $dari,
    'sampai' => $sampai
]);

$awal = $dari . ' 00:00:00';

$tanggalAkhirObj = new DateTime($sampai);
$tanggalAkhirObj->modify('+1 day');
$akhir = $tanggalAkhirObj->format('Y-m-d') . ' 00:00:00';

// =========================================================
// PROSES POST
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    $aksi = is_string($aksi) ? $aksi : '';

    // Validasi CSRF terpusat
    try {
        require_csrf($_POST['csrf_token'] ?? null);
    } catch (Throwable $exception) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        error_log('[Toko Malaya][Pengeluaran] Validasi CSRF gagal.');
    }

    if ($error === '') {

        // =================================================
        // TAMBAH / EDIT
        // =================================================
        if ($aksi === 'simpan') {
            $id = filter_var(
                $_POST['id_pengeluaran'] ?? 0,
                FILTER_VALIDATE_INT
            );

            $tanggal = $_POST['tanggal_pengeluaran'] ?? '';
            $keterangan = $_POST['keterangan'] ?? '';
            $jumlahInput = $_POST['jumlah'] ?? '';

            $tanggal = is_string($tanggal) ? trim($tanggal) : '';
            $keterangan = is_string($keterangan) ? trim($keterangan) : '';

            $jumlahInput = (
                is_string($jumlahInput) || is_numeric($jumlahInput)
            ) ? trim((string)$jumlahInput) : '';

            $tanggalObj = validasiTanggal($tanggal, 'Y-m-d\TH:i');

            $panjangKeterangan = function_exists('mb_strlen')
                ? mb_strlen($keterangan, 'UTF-8')
                : strlen($keterangan);

            // Hanya menerima angka dan maksimal dua angka desimal.
            $jumlahNormal = str_replace(',', '.', $jumlahInput);

            $jumlahValid = (
                $jumlahNormal !== '' &&
                preg_match('/^\d{1,15}(\.\d{1,2})?$/', $jumlahNormal) &&
                is_numeric($jumlahNormal) &&
                is_finite((float)$jumlahNormal) &&
                (float)$jumlahNormal > 0
            );

            if (
                $id === false ||
                $id < 0 ||
                !$tanggalObj ||
                $keterangan === '' ||
                $panjangKeterangan > 255 ||
                !$jumlahValid
            ) {
                $error = 'Mohon periksa tanggal, keterangan, dan jumlah pengeluaran.';
            } else {
                $tanggalSql = $tanggalObj->format('Y-m-d H:i:s');
                $jumlah = (float)$jumlahNormal;
                $stmt = null;

                try {
                    if ($id > 0) {
                        $stmt = $conn->prepare(
                            "UPDATE pengeluaran
                             SET tanggal_pengeluaran = ?,
                                 keterangan = ?,
                                 jumlah = ?
                             WHERE id_pengeluaran = ?"
                        );

                        $stmt->bind_param(
                            'ssdi',
                            $tanggalSql,
                            $keterangan,
                            $jumlah,
                            $id
                        );
                    } else {
                        $idUser = (int)$_SESSION['id_user'];

                        $stmt = $conn->prepare(
                            "INSERT INTO pengeluaran
                             (tanggal_pengeluaran, keterangan, jumlah, id_user)
                             VALUES (?, ?, ?, ?)"
                        );

                        $stmt->bind_param(
                            'ssdi',
                            $tanggalSql,
                            $keterangan,
                            $jumlah,
                            $idUser
                        );
                    }

                    $stmt->execute();
                    tutupStatement($stmt);

                    redirectPengeluaran($queryFilter . '&status=tersimpan');

                } catch (Throwable $exception) {
                    tutupStatement($stmt);
                    catatErrorDatabase($exception);

                    $error = 'Pengeluaran gagal disimpan. Silakan coba kembali.';
                }
            }
        }

        // =================================================
        // HAPUS
        // =================================================
        elseif ($aksi === 'hapus') {
            $id = filter_var(
                $_POST['id_pengeluaran'] ?? 0,
                FILTER_VALIDATE_INT
            );

            if ($id === false || $id <= 0) {
                $error = 'Data pengeluaran tidak valid.';
            } else {
                $stmt = null;

                try {
                    $stmt = $conn->prepare(
                        "DELETE FROM pengeluaran
                         WHERE id_pengeluaran = ?"
                    );

                    $stmt->bind_param('i', $id);
                    $stmt->execute();

                    $affectedRows = $stmt->affected_rows;
                    tutupStatement($stmt);

                    if ($affectedRows > 0) {
                        redirectPengeluaran($queryFilter . '&status=terhapus');
                    }

                    $error = 'Data pengeluaran tidak ditemukan atau sudah dihapus.';

                } catch (Throwable $exception) {
                    tutupStatement($stmt);
                    catatErrorDatabase($exception);

                    $error = 'Pengeluaran gagal dihapus. Silakan coba kembali.';
                }
            }
        } else {
            $error = 'Aksi tidak dikenali.';
        }
    }
}

// =========================================================
// NOTIFIKASI
// =========================================================
$status = $_GET['status'] ?? '';

if ($status === 'tersimpan') {
    $pesan = 'Data pengeluaran berhasil disimpan.';
} elseif ($status === 'terhapus') {
    $pesan = 'Data pengeluaran berhasil dihapus.';
}

// =========================================================
// DATA PENGELUARAN
// =========================================================
$totalPengeluaran = 0;
$jumlahCatatan = 0;
$dataPengeluaran = [];

try {
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(jumlah), 0) AS total
         FROM pengeluaran
         WHERE tanggal_pengeluaran >= ?
           AND tanggal_pengeluaran < ?"
    );

    $stmt->bind_param('ss', $awal, $akhir);
    $stmt->execute();

    $hasilTotal = $stmt->get_result()->fetch_assoc();
    $totalPengeluaran = (float)($hasilTotal['total'] ?? 0);
    tutupStatement($stmt);

    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM pengeluaran
         WHERE tanggal_pengeluaran >= ?
           AND tanggal_pengeluaran < ?"
    );

    $stmt->bind_param('ss', $awal, $akhir);
    $stmt->execute();

    $hasilJumlah = $stmt->get_result()->fetch_assoc();
    $jumlahCatatan = (int)($hasilJumlah['total'] ?? 0);
    tutupStatement($stmt);

    $stmt = $conn->prepare(
        "SELECT id_pengeluaran, tanggal_pengeluaran, keterangan, jumlah
         FROM pengeluaran
         WHERE tanggal_pengeluaran >= ?
           AND tanggal_pengeluaran < ?
         ORDER BY tanggal_pengeluaran DESC, id_pengeluaran DESC"
    );

    $stmt->bind_param('ss', $awal, $akhir);
    $stmt->execute();

    $hasil = $stmt->get_result();

    while ($row = $hasil->fetch_assoc()) {
        $dataPengeluaran[] = $row;
    }

    tutupStatement($stmt);

} catch (Throwable $exception) {
    catatErrorDatabase($exception);
    $error = 'Data pengeluaran gagal dimuat. Periksa koneksi dan struktur database.';
}

// =========================================================
// DATA EDIT
// =========================================================
$editData = null;

if (isset($_GET['edit'])) {
    $idEdit = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($idEdit !== false && $idEdit > 0) {
        $stmt = null;

        try {
            $stmt = $conn->prepare(
                "SELECT id_pengeluaran, tanggal_pengeluaran, keterangan, jumlah
                 FROM pengeluaran
                 WHERE id_pengeluaran = ?
                 LIMIT 1"
            );

            $stmt->bind_param('i', $idEdit);
            $stmt->execute();

            $editData = $stmt->get_result()->fetch_assoc();
            tutupStatement($stmt);

            if (!$editData) {
                $error = 'Data pengeluaran yang ingin diedit tidak ditemukan.';
            }

        } catch (Throwable $exception) {
            tutupStatement($stmt);
            catatErrorDatabase($exception);
            $error = 'Data pengeluaran gagal dimuat.';
        }

    } else {
        $error = 'ID pengeluaran tidak valid.';
    }
}

$tanggalForm = $editData
    ? date('Y-m-d\TH:i', strtotime($editData['tanggal_pengeluaran']))
    : date('Y-m-d\TH:i');

$keteranganForm = $editData['keterangan'] ?? '';
$jumlahForm = $editData['jumlah'] ?? '';

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pengeluaran - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f5f7fb;
    color: #334155;
    font-size: 13px;
}

body.menu-open {
    overflow: hidden;
}

button, input {
    font: inherit;
}

a {
    color: inherit;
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
    font-size: 22px;
    cursor: pointer;
}

.hamburger:hover {
    background: #e2e8f0;
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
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
    font-size: 16px;
    color: #111827;
}

.brand-text span {
    font-size: 11px;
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

.top-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
}

.top-user-info {
    display: flex;
    flex-direction: column;
}

.top-user-info strong {
    font-size: 13px;
    font-weight: 600;
}

.top-user-info span {
    font-size: 11px;
    color: #64748b;
    margin-top: 2px;
}

/* DRAWER */
.menu-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15,23,42,.45);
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
    transition: transform .28s ease;
    display: flex;
    flex-direction: column;
    box-shadow: 8px 0 30px rgba(15,23,42,.12);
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
    font-size: 14px;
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
    color: #334155;
    font-size: 22px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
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
    border-radius: 50%;
    background: #e0efff;
    color: #1265a7;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 600;
}

.drawer-user-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}

.drawer-user-info strong {
    font-size: 13px;
    color: #172b45;
    overflow-wrap: anywhere;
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
    font-weight: 600;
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
    text-decoration: none;
    transition: .2s;
}

.menu-link:hover {
    background: #f1f5f9;
    color: #0879e8;
}

.menu-link.active {
    background: #e5f1ff;
    color: #0879e8;
    font-weight: 600;
    position: relative;
}

.menu-link.active:before {
    content: "";
    position: absolute;
    left: 0;
    top: 7px;
    bottom: 7px;
    width: 3px;
    background: #0879e8;
    border-radius: 0 4px 4px 0;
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
    transition: .2s;
}

.logout-link:hover {
    background: #fef2f2;
}

/* KONTEN */
.main {
    max-width: 1250px;
    margin: auto;
    padding: 30px 24px 55px;
}

.page-header {
    margin-bottom: 22px;
}

.page-header-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

.page-header h1 {
    font-size: 25px;
    font-weight: 600;
    color: #102a43;
    margin-bottom: 7px;
}

.page-header p {
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
}

.date-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: #e5f1ff;
    color: #0879e8;
    border-radius: 10px;
    padding: 10px 13px;
    font-size: 12px;
    white-space: nowrap;
}

/* RINGKASAN */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.summary-card {
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 3px 12px rgba(15,23,42,.04);
    min-width: 0;
}

.summary-label {
    color: #64748b;
    font-size: 12px;
    font-weight: 500;
}

.summary-value {
    margin-top: 15px;
    font-size: 23px;
    font-weight: 600;
    color: #102a43;
    overflow-wrap: anywhere;
}

.summary-card.total .summary-value {
    color: #d97706;
}

.summary-note {
    color: #94a3b8;
    font-size: 11px;
    margin-top: 8px;
}

/* PANEL */
.panel {
    background: #fff;
    border: 1px solid #e3e9f1;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(15,23,42,.04);
    min-width: 0;
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    margin-bottom: 20px;
}

.panel-header h2 {
    color: #102a43;
    font-size: 16px;
    font-weight: 600;
}

.panel-header p {
    color: #64748b;
    font-size: 12px;
    margin-top: 5px;
    line-height: 1.5;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.form-group {
    min-width: 0;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #374151;
    font-size: 12px;
    font-weight: 500;
}

.form-group input {
    width: 100%;
    min-width: 0;
    height: 42px;
    padding: 10px 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    background: #fff;
    color: #172033;
    outline: none;
    font-size: 13px;
    transition: .2s;
}

.form-group input:focus {
    border-color: #1677d2;
    box-shadow: 0 0 0 3px rgba(22,119,210,.1);
}

.form-help {
    display: block;
    margin-top: 6px;
    color: #94a3b8;
    font-size: 11px;
    line-height: 1.5;
}

/* TOMBOL */
.actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 20px;
}

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 7px;
    min-height: 38px;
    padding: 9px 14px;
    border: 0;
    border-radius: 8px;
    text-decoration: none;
    font-size: 12px;
    font-weight: 500;
    cursor: pointer;
    transition: .2s;
}

.btn-primary {
    color: #fff;
    background: #1677d2;
}

.btn-primary:hover {
    background: #1265b3;
}

.btn-light {
    color: #475569;
    background: #f1f5f9;
}

.btn-light:hover {
    background: #e2e8f0;
}

.btn-warning {
    color: #92400e;
    background: #fef3c7;
}

.btn-warning:hover {
    background: #fde68a;
}

.btn-danger {
    color: #b91c1c;
    background: #fee2e2;
}

.btn-danger:hover {
    background: #fecaca;
}

.btn-small {
    min-height: 32px;
    padding: 7px 10px;
    font-size: 11px;
}

/* FILTER */
.filter-form {
    display: flex;
    align-items: end;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.filter-form .form-group {
    flex: 1;
    min-width: 155px;
    max-width: 230px;
}

/* TABEL */
.table-wrap {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
}

table {
    width: 100%;
    min-width: 720px;
    border-collapse: collapse;
}

thead th {
    padding: 13px;
    text-align: left;
    background: #f8fafc;
    border-bottom: 1px solid #e5e7eb;
    color: #475569;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

tbody td {
    padding: 13px;
    border-bottom: 1px solid #edf0f4;
    color: #475569;
    font-size: 12px;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: none;
}

tbody tr:hover {
    background: #fafcff;
}

.cell-number {
    font-weight: 500;
    color: #334155;
    white-space: nowrap;
}

.cell-description {
    min-width: 190px;
    max-width: 360px;
    overflow-wrap: anywhere;
}

.table-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.table-actions form {
    display: inline;
}

.empty {
    text-align: center;
    padding: 38px 15px;
    color: #94a3b8;
    line-height: 1.7;
    font-size: 12px;
}

.empty strong {
    display: block;
    font-weight: 500;
    color: #64748b;
}

/* NOTIFIKASI */
.notice {
    padding: 12px 15px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 12px;
    line-height: 1.6;
}

.notice.success {
    color: #166534;
    background: #dcfce7;
    border: 1px solid #bbf7d0;
}

.notice.error {
    color: #991b1b;
    background: #fee2e2;
    border: 1px solid #fecaca;
}

/* RESPONSIVE */
@media (max-width: 900px) {
    .form-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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
        font-size: 23px;
    }

    .page-header-top {
        align-items: flex-start;
    }

    .summary-grid {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 17px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .filter-form .form-group {
        max-width: none;
        flex-basis: 100%;
    }
}

@media (max-width: 480px) {
    .drawer {
        width: min(320px, 88vw);
    }

    .page-header-top {
        flex-direction: column;
    }

    .date-badge {
        white-space: normal;
    }

    .panel-header {
        align-items: flex-start;
    }

    .summary-card {
        padding: 17px;
    }

    .summary-value {
        font-size: 21px;
    }

    .actions .btn {
        flex: 1;
    }
}
</style>
</head>

<body>

<!-- OVERLAY -->
<div
    class="menu-overlay"
    id="menuOverlay"
    onclick="closeMenu()"
    aria-hidden="true"
></div>

<!-- DRAWER -->
<aside class="drawer" id="drawer" aria-label="Menu navigasi">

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

        <button
            type="button"
            class="drawer-close"
            onclick="closeMenu()"
            aria-label="Tutup menu"
        >×</button>
    </div>

    <div class="drawer-user">
        <div class="drawer-avatar">
            <?= e(strtoupper(substr($nama_user, 0, 1))) ?>
        </div>

        <div class="drawer-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

    <nav class="drawer-menu">

        <div class="menu-label">MENU UTAMA</div>

        <a href="dashboard.php" class="menu-link">
            <span class="menu-icon">🏠</span>Dashboard
        </a>

        <a href="produk.php" class="menu-link">
            <span class="menu-icon">📦</span>Produk dan Kategori
        </a>

        <a href="voucher.php" class="menu-link">
            <span class="menu-icon">🎟️</span>Promo & Voucher
        </a>

        <a href="pengguna.php" class="menu-link">
            <span class="menu-icon">👥</span>Pengguna
        </a>

        <a href="crm_pelanggan.php" class="menu-link">
            <span class="menu-icon">💙</span>CRM
        </a>

        <a href="stok.php" class="menu-link">
            <span class="menu-icon">📦</span>Stok & Supplier
        </a>

        <a href="pengeluaran.php" class="menu-link active" aria-current="page">
            <span class="menu-icon">🧾</span>Pengeluaran
        </a>

        <a href="laporan.php" class="menu-link">
            <span class="menu-icon">📊</span>Laporan
        </a>

        <a href="retur.php" class="menu-link">
            <span class="menu-icon">↩️</span>Manajemen Retur
        </a>

        <a href="blog.php" class="menu-link">
            <span class="menu-icon">📰</span>Blog / Berita
        </a>

        <div class="menu-label">KEPEGAWAIAN</div>

        <a href="jadwal_karyawan.php" class="menu-link">
            <span class="menu-icon">🗓️</span>Jadwal Shift Karyawan
        </a>

        <a href="penggajian.php" class="menu-link">
            <span class="menu-icon">💰</span>Penggajian Karyawan
        </a>

        <a href="pengajuan_cuti.php" class="menu-link">
            <span class="menu-icon">📝</span>Pengajuan Cuti & Izin
        </a>

        <div class="menu-label">AKUN</div>

        <a href="profil.php" class="menu-link">
            <span class="menu-icon">👤</span>Profil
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
            onsubmit="return confirm('Apakah kamu yakin ingin keluar?');"
        >
            <?= csrf_field(); ?>

            <button type="submit" class="logout-link">
                <span class="menu-icon">🚪</span>Keluar
            </button>
        </form>
    </div>

</aside>

<!-- TOPBAR -->
<header class="topbar">

    <div class="topbar-left">
        <button
            type="button"
            class="hamburger"
            onclick="toggleMenu()"
            id="menuButton"
            aria-label="Buka menu"
            aria-controls="drawer"
            aria-expanded="false"
        >☰</button>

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
            <?= e(strtoupper(substr($nama_user, 0, 1))) ?>
        </div>

        <div class="top-user-info">
            <strong><?= e($nama_user) ?></strong>
            <span>Admin / Pemilik</span>
        </div>
    </div>

</header>

<!-- KONTEN -->
<main class="main">

    <section class="page-header">
        <div class="page-header-top">
            <div>
                <h1>Pengeluaran</h1>
                <p>Kelola dan catat pengeluaran operasional <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.</p>
            </div>

            <div class="date-badge">
                📅 <?= e(tanggalIndonesia($hariIni)) ?>
            </div>
        </div>
    </section>

    <?php if ($pesan !== ''): ?>
        <div class="notice success">
            ✓ <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="notice error">
            ⚠ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN -->
    <section class="summary-grid">

        <div class="summary-card total">
            <div class="summary-label">Total Pengeluaran</div>

            <div class="summary-value">
                <?= rupiah($totalPengeluaran) ?>
            </div>

            <div class="summary-note">
                Total pengeluaran sesuai periode yang dipilih
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Jumlah Catatan</div>

            <div class="summary-value">
                <?= number_format($jumlahCatatan, 0, ',', '.') ?> catatan
            </div>

            <div class="summary-note">
                Jumlah pengeluaran pada periode terpilih
            </div>
        </div>

    </section>

    <!-- FORM TAMBAH / EDIT -->
    <section class="panel">

        <div class="panel-header">
            <div>
                <h2><?= $editData ? 'Edit Pengeluaran' : 'Tambah Pengeluaran' ?></h2>

                <p>
                    <?= $editData
                        ? 'Perbarui informasi pengeluaran yang dipilih.'
                        : 'Masukkan pengeluaran agar tercatat di laporan keuangan.' ?>
                </p>
            </div>
        </div>

        <form
            method="post"
            action="pengeluaran.php<?= $editData ? '?edit=' . (int)$editData['id_pengeluaran'] : '' ?>"
        >

            <?= csrf_field(); ?>

            <input type="hidden" name="aksi" value="simpan">

            <input
                type="hidden"
                name="id_pengeluaran"
                value="<?= (int)($editData['id_pengeluaran'] ?? 0) ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="tanggal_pengeluaran">Tanggal dan Waktu</label>

                    <input
                        type="datetime-local"
                        id="tanggal_pengeluaran"
                        name="tanggal_pengeluaran"
                        value="<?= e($tanggalForm) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="keterangan">Keterangan Pengeluaran</label>

                    <input
                        type="text"
                        id="keterangan"
                        name="keterangan"
                        maxlength="255"
                        placeholder="Contoh: listrik, transportasi, sewa toko"
                        value="<?= e($keteranganForm) ?>"
                        required
                    >

                    <span class="form-help">
                        Jelaskan biaya yang dikeluarkan.
                    </span>
                </div>

                <div class="form-group">
                    <label for="jumlah">Jumlah Pengeluaran (Rp)</label>

                    <input
                        type="number"
                        id="jumlah"
                        name="jumlah"
                        min="0.01"
                        max="999999999999999"
                        step="0.01"
                        placeholder="Contoh: 150000"
                        value="<?= e($jumlahForm) ?>"
                        required
                    >

                    <span class="form-help">
                        Masukkan nominal tanpa simbol Rp.
                    </span>
                </div>

            </div>

            <div class="actions">

                <button type="submit" class="btn btn-primary">
                    <?= $editData ? '💾 Simpan Perubahan' : '＋ Simpan Pengeluaran' ?>
                </button>

                <?php if ($editData): ?>
                    <a
                        class="btn btn-light"
                        href="pengeluaran.php?<?= e($queryFilter) ?>"
                    >
                        Batal Edit
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- RIWAYAT -->
    <section class="panel">

        <div class="panel-header">
            <div>
                <h2>Riwayat Pengeluaran</h2>
                <p>Gunakan filter tanggal untuk melihat catatan pada periode tertentu.</p>
            </div>
        </div>

        <form method="get" action="pengeluaran.php" class="filter-form">

            <div class="form-group">
                <label for="dari">Dari Tanggal</label>

                <input
                    type="date"
                    id="dari"
                    name="dari"
                    value="<?= e($dari) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="sampai">Sampai Tanggal</label>

                <input
                    type="date"
                    id="sampai"
                    name="sampai"
                    value="<?= e($sampai) ?>"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary">
                Tampilkan
            </button>

            <a href="pengeluaran.php" class="btn btn-light">
                Reset
            </a>

        </form>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th style="width:60px">No.</th>
                        <th style="width:160px">Tanggal</th>
                        <th>Keterangan</th>
                        <th style="width:180px">Jumlah</th>
                        <th style="width:155px">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($dataPengeluaran) > 0): ?>

                    <?php foreach ($dataPengeluaran as $index => $row): ?>

                        <tr>
                            <td><?= $index + 1 ?></td>

                            <td>
                                <?= e(tanggalIndonesia($row['tanggal_pengeluaran'], true)) ?>
                            </td>

                            <td class="cell-description">
                                <?= e($row['keterangan']) ?>
                            </td>

                            <td class="cell-number">
                                <?= rupiah($row['jumlah']) ?>
                            </td>

                            <td>
                                <div class="table-actions">

                                    <a
                                        class="btn btn-warning btn-small"
                                        href="pengeluaran.php?edit=<?= (int)$row['id_pengeluaran'] ?>&amp;<?= e($queryFilter) ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="post"
                                        action="pengeluaran.php?<?= e($queryFilter) ?>"
                                        onsubmit="return confirm('Yakin ingin menghapus catatan pengeluaran ini?');"
                                    >

                                        <?= csrf_field(); ?>

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="hapus"
                                        >

                                        <input
                                            type="hidden"
                                            name="id_pengeluaran"
                                            value="<?= (int)$row['id_pengeluaran'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-danger btn-small"
                                        >
                                            Hapus
                                        </button>

                                    </form>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">
                            <div class="empty">
                                <strong>Belum ada pengeluaran</strong>
                                <p>Tidak ada catatan pada periode tanggal yang dipilih.</p>
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

                <?php if (count($dataPengeluaran) > 0): ?>
                    <tfoot>
                        <tr>
                            <td
                                colspan="3"
                                style="text-align:right;font-weight:600;padding:16px 13px;background:#f8fafc"
                            >
                                Total Periode
                            </td>

                            <td
                                colspan="2"
                                class="cell-number"
                                style="background:#f8fafc;padding:16px 13px"
                            >
                                <?= rupiah($totalPengeluaran) ?>
                            </td>
                        </tr>
                    </tfoot>
                <?php endif; ?>

            </table>

        </div>

    </section>

</main>

<script>
function openMenu() {
    document.getElementById('drawer').classList.add('show');
    document.getElementById('menuOverlay').classList.add('show');
    document.body.classList.add('menu-open');

    document.getElementById('menuOverlay').setAttribute('aria-hidden', 'false');
    document.getElementById('menuButton').setAttribute('aria-expanded', 'true');
}

function closeMenu() {
    document.getElementById('drawer').classList.remove('show');
    document.getElementById('menuOverlay').classList.remove('show');
    document.body.classList.remove('menu-open');

    document.getElementById('menuOverlay').setAttribute('aria-hidden', 'true');
    document.getElementById('menuButton').setAttribute('aria-expanded', 'false');
}

function toggleMenu() {
    if (document.getElementById('drawer').classList.contains('show')) {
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
</script>

</body>
</html>
