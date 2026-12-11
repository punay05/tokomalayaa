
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


mysqli_set_charset($conn, 'utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// =========================================================
// AUTHENTICATION
// =========================================================
if (empty($_SESSION['id_user'])) {
    header('Location: ../auth/login.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'karyawan') {
    header('Location: ../index.php');
    exit;
}

$idUser = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Karyawan';

$tahunIni = (int) date('Y');
$tanggalHariIni = date('Y-m-d');
$tanggalMaksimum = $tahunIni . '-12-31';

$pesan = '';
$jenisPesan = 'info';

$riwayatPengajuan = [];

$jatahCuti = 12;
$cutiTerpakai = 0;
$cutiMenunggu = 0;
$sisaCuti = 12;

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

function tanggalIndonesia(string $tanggal): string
{
    $namaBulan = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $timestamp = strtotime($tanggal);

    if (!$timestamp) {
        return $tanggal;
    }

    return (int) date('j', $timestamp) . ' ' .
        $namaBulan[(int) date('n', $timestamp)] . ' ' .
        date('Y', $timestamp);
}

function formatTanggalPengajuan($tanggal): string
{
    if (empty($tanggal)) {
        return '—';
    }

    $timestamp = strtotime((string) $tanggal);

    return $timestamp
        ? date('d/m/Y H:i', $timestamp)
        : '—';
}

function ambilJatahCuti(
    mysqli $conn,
    int $idUser,
    int $tahun
): array {
    $sql = 'SELECT total_jatah, cuti_terpakai
            FROM jatah_cuti_tahunan
            WHERE id_user = ?
              AND tahun = ?
            LIMIT 1';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $idUser, $tahun);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return [12, 0];
    }

    return [
        (int) $row['total_jatah'],
        (int) $row['cuti_terpakai']
    ];
}

function jumlahCutiMenunggu(
    mysqli $conn,
    int $idUser,
    int $tahun
): int {
    $sql = "SELECT COALESCE(SUM(jumlah_hari), 0) AS total
            FROM pengajuan_cuti_izin
            WHERE id_user = ?
              AND YEAR(tanggal_mulai) = ?
              AND jenis_pengajuan = 'cuti'
              AND status = 'Menunggu'";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $idUser, $tahun);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int) ($row['total'] ?? 0);
}

// =========================================================
// PERSIAPAN JATAH CUTI TAHUN BERJALAN
// =========================================================
try {
    $sqlJatah = "INSERT INTO jatah_cuti_tahunan
                    (id_user, tahun, total_jatah, cuti_terpakai)
                 VALUES (?, ?, 12, 0)
                 ON DUPLICATE KEY UPDATE id_user = VALUES(id_user)";

    $stmtJatah = $conn->prepare($sqlJatah);
    $stmtJatah->bind_param('ii', $idUser, $tahunIni);
    $stmtJatah->execute();
    $stmtJatah->close();

} catch (Throwable $ex) {
    error_log('[Pengajuan Cuti] Persiapan jatah cuti: ' . $ex->getMessage());

    $pesan = 'Informasi jatah cuti belum dapat dimuat. Silakan hubungi admin.';
    $jenisPesan = 'error';
}

// =========================================================
// PROSES PENGAJUAN CUTI / IZIN
// =========================================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['kirim_pengajuan'])
) {
    $tanggalMulai = trim((string) ($_POST['tanggal_mulai'] ?? ''));
    $tanggalSelesai = trim((string) ($_POST['tanggal_selesai'] ?? ''));
    $alasan = trim((string) ($_POST['alasan'] ?? ''));

    if (!verify_csrf($_POST['csrf_pengajuan'] ?? '')) {
        $pesan = 'Sesi formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $jenisPesan = 'error';

    } else {
        $formatMulai = DateTime::createFromFormat('!Y-m-d', $tanggalMulai);
        $formatSelesai = DateTime::createFromFormat('!Y-m-d', $tanggalSelesai);

        $tanggalValid = (
            $formatMulai !== false &&
            $formatMulai->format('Y-m-d') === $tanggalMulai &&
            $formatSelesai !== false &&
            $formatSelesai->format('Y-m-d') === $tanggalSelesai
        );

        if (!$tanggalValid) {
            $pesan = 'Tanggal mulai atau tanggal selesai tidak valid.';
            $jenisPesan = 'error';

        } elseif ($alasan === '') {
            $pesan = 'Alasan pengajuan wajib diisi.';
            $jenisPesan = 'error';

        } elseif (mb_strlen($alasan, 'UTF-8') > 2000) {
            $pesan = 'Alasan pengajuan maksimal 2.000 karakter.';
            $jenisPesan = 'error';

        } elseif ($tanggalSelesai < $tanggalMulai) {
            $pesan = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
            $jenisPesan = 'error';

        } elseif (
            (int) $formatMulai->format('Y') !== $tahunIni ||
            (int) $formatSelesai->format('Y') !== $tahunIni
        ) {
            $pesan = 'Pengajuan harus berada dalam tahun kalender berjalan.';
            $jenisPesan = 'error';

        } elseif ($tanggalMulai < $tanggalHariIni) {
            $pesan = 'Tanggal pengajuan tidak boleh berada di masa lalu.';
            $jenisPesan = 'error';

        } else {
            // Menghitung hari kalender, termasuk Sabtu dan Minggu.
            $jumlahHari = (int) $formatMulai->diff($formatSelesai)->days + 1;

            $transaksiDimulai = false;

            try {
                $conn->begin_transaction();
                $transaksiDimulai = true;

                // Mengunci jatah cuti selama transaksi.
                $sqlLock = 'SELECT total_jatah, cuti_terpakai
                            FROM jatah_cuti_tahunan
                            WHERE id_user = ?
                              AND tahun = ?
                            FOR UPDATE';

                $stmtLock = $conn->prepare($sqlLock);
                $stmtLock->bind_param('ii', $idUser, $tahunIni);
                $stmtLock->execute();

                $dataJatah = $stmtLock->get_result()->fetch_assoc();
                $stmtLock->close();

                if (!$dataJatah) {
                    throw new RuntimeException(
                        'Data jatah cuti belum tersedia.'
                    );
                }

                $totalJatah = (int) $dataJatah['total_jatah'];
                $cutiTerpakaiSaatIni = (int) $dataJatah['cuti_terpakai'];

                // Menghitung pengajuan cuti yang masih menunggu.
                $cutiMenungguSaatIni = jumlahCutiMenunggu(
                    $conn,
                    $idUser,
                    $tahunIni
                );

                $sisaCutiSaatIni = max(
                    0,
                    $totalJatah - $cutiTerpakaiSaatIni - $cutiMenungguSaatIni
                );

                // Memeriksa tanggal yang bertumpang tindih.
                $sqlBentrok = "SELECT COUNT(*) AS total
                               FROM pengajuan_cuti_izin
                               WHERE id_user = ?
                                 AND status IN ('Menunggu', 'Disetujui')
                                 AND tanggal_mulai <= ?
                                 AND tanggal_selesai >= ?";

                $stmtBentrok = $conn->prepare($sqlBentrok);
                $stmtBentrok->bind_param(
                    'iss',
                    $idUser,
                    $tanggalSelesai,
                    $tanggalMulai
                );

                $stmtBentrok->execute();

                $dataBentrok = $stmtBentrok->get_result()->fetch_assoc();
                $stmtBentrok->close();

                if ((int) ($dataBentrok['total'] ?? 0) > 0) {
                    throw new DomainException(
                        'Tanggal pengajuan bertumpang tindih dengan pengajuan yang masih menunggu atau sudah disetujui.'
                    );
                }

                // Mempertahankan aturan otomatis cuti atau izin.
                $jenisPengajuan = (
                    $jumlahHari <= $sisaCutiSaatIni
                ) ? 'cuti' : 'izin';

                $sqlInsert = 'INSERT INTO pengajuan_cuti_izin
                                (
                                    id_user,
                                    jenis_pengajuan,
                                    tanggal_mulai,
                                    tanggal_selesai,
                                    jumlah_hari,
                                    alasan
                                )
                              VALUES (?, ?, ?, ?, ?, ?)';

                $stmtInsert = $conn->prepare($sqlInsert);
                $stmtInsert->bind_param(
                    'isssis',
                    $idUser,
                    $jenisPengajuan,
                    $tanggalMulai,
                    $tanggalSelesai,
                    $jumlahHari,
                    $alasan
                );

                $stmtInsert->execute();
                $stmtInsert->close();

                $conn->commit();
                $transaksiDimulai = false;

                if ($jenisPengajuan === 'cuti') {
                    $pesan = 'Pengajuan cuti berhasil dikirim dan menunggu persetujuan admin.';
                } else {
                    $pesan = 'Sisa jatah cuti tidak mencukupi. Pengajuan otomatis dicatat sebagai izin dan menunggu persetujuan admin.';
                }

                $jenisPesan = 'success';

            } catch (DomainException $ex) {
                if ($transaksiDimulai) {
                    $conn->rollback();
                    $transaksiDimulai = false;
                }

                $pesan = $ex->getMessage();
                $jenisPesan = 'error';

            } catch (Throwable $ex) {
                if ($transaksiDimulai) {
                    try {
                        $conn->rollback();
                    } catch (Throwable $rollbackError) {
                        error_log('[Pengajuan Cuti] Rollback: ' . $rollbackError->getMessage());
                    }
                }

                error_log('[Pengajuan Cuti] Simpan pengajuan: ' . $ex->getMessage());

                $pesan = 'Pengajuan gagal disimpan. Silakan coba kembali atau hubungi admin.';
                $jenisPesan = 'error';
            }
        }
    }
}

// =========================================================
// AMBIL INFORMASI JATAH CUTI TERBARU
// =========================================================
try {
    [$jatahCuti, $cutiTerpakai] = ambilJatahCuti(
        $conn,
        $idUser,
        $tahunIni
    );

    $cutiMenunggu = jumlahCutiMenunggu(
        $conn,
        $idUser,
        $tahunIni
    );

    $sisaCuti = max(
        0,
        $jatahCuti - $cutiTerpakai - $cutiMenunggu
    );

} catch (Throwable $ex) {
    error_log('[Pengajuan Cuti] Ambil jatah cuti: ' . $ex->getMessage());

    if ($pesan === '') {
        $pesan = 'Informasi jatah cuti belum dapat dimuat.';
        $jenisPesan = 'error';
    }
}

// =========================================================
// AMBIL RIWAYAT PENGAJUAN
// =========================================================
try {
    $sqlRiwayat = 'SELECT *
                   FROM pengajuan_cuti_izin
                   WHERE id_user = ?
                   ORDER BY tanggal_pengajuan DESC
                   LIMIT 30';

    $stmtRiwayat = $conn->prepare($sqlRiwayat);
    $stmtRiwayat->bind_param('i', $idUser);
    $stmtRiwayat->execute();

    $resultRiwayat = $stmtRiwayat->get_result();

    while ($row = $resultRiwayat->fetch_assoc()) {
        $riwayatPengajuan[] = $row;
    }

    $stmtRiwayat->close();

} catch (Throwable $ex) {
    error_log('[Pengajuan Cuti] Riwayat: ' . $ex->getMessage());

    if ($pesan === '') {
        $pesan = 'Riwayat pengajuan belum dapat dimuat.';
        $jenisPesan = 'error';
    }
}

$csrf = csrf_token();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pengajuan Cuti dan Izin - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <style>
        :root {
            --primary: #1677d2;
            --primary-dark: #125da6;
            --primary-soft: #eff6ff;

            --success: #15803d;
            --success-soft: #f0fdf4;

            --danger: #b91c1c;
            --danger-soft: #fef2f2;

            --warning: #a16207;
            --warning-soft: #fffbeb;

            --text: #1e293b;
            --muted: #64748b;
            --border: #e5eaf1;
            --background: #f5f7fb;
            --white: #ffffff;

            --radius: 15px;
            --shadow: 0 4px 16px rgba(15, 23, 42, .045);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            font-size: 14px;
        }

        a {
            text-decoration: none;
        }

        button,
        input,
        textarea {
            font: inherit;
        }

        /* =====================================
           HEADER
        ===================================== */

        .topbar {
            width: 100%;
            min-height: 70px;
            background: var(--white);
            border-bottom: 1px solid var(--border);
        }

        .topbar-inner {
            max-width: 1180px;
            min-height: 70px;
            padding: 0 22px;
            margin: auto;

            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
        }

        .brand-logo {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: var(--primary);

            display: flex;
            align-items: center;
            justify-content: center;

            overflow: hidden;
            flex-shrink: 0;
        }

        .brand-logo img {
            width: 35px;
            height: 35px;
            object-fit: contain;
        }

        .brand-text {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .brand-text strong {
            color: #15324f;
            font-size: 16px;
            font-weight: 750;
        }

        .brand-text span {
            color: var(--muted);
            font-size: 12px;
        }

        .top-actions {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .top-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;

            padding: 9px 13px;
            border-radius: 9px;

            background: var(--primary-soft);
            color: #155da5;

            font-size: 12px;
            font-weight: 700;
            transition: .2s;
        }

        .top-link:hover {
            background: #dbeafe;
        }

        .logout {
            background: var(--danger-soft);
            color: var(--danger);
        }

        .logout:hover {
            background: #fee2e2;
        }

        /* =====================================
           MAIN CONTAINER
        ===================================== */

        .container {
            max-width: 1180px;
            margin: 27px auto;
            padding: 0 22px;
        }

        .page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .page-heading h1 {
            margin: 0 0 7px;
            color: #172b45;
            font-size: 24px;
            font-weight: 750;
        }

        .page-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .year-label {
            flex-shrink: 0;
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: white;
            color: #475569;
            font-size: 12px;
            font-weight: 650;
        }

        /* =====================================
           WELCOME BANNER
        ===================================== */

        .welcome {
            position: relative;
            overflow: hidden;

            padding: 22px 24px;
            margin-bottom: 18px;

            border-radius: var(--radius);
            background: linear-gradient(115deg, #155e9a, #1677d2);
            color: white;
        }

        .welcome::after {
            content: "";
            position: absolute;

            width: 180px;
            height: 180px;

            right: -50px;
            top: -95px;

            border: 24px solid rgba(255,255,255,.08);
            border-radius: 50%;
        }

        .welcome h2 {
            position: relative;
            z-index: 1;

            margin: 0 0 7px;
            font-size: 19px;
            font-weight: 750;
        }

        .welcome p {
            position: relative;
            z-index: 1;

            max-width: 650px;
            margin: 0;

            color: #e5f1ff;
            font-size: 12px;
            line-height: 1.7;
        }

        /* =====================================
           ALERT
        ===================================== */

        .alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;

            padding: 13px 15px;
            margin-bottom: 17px;

            border: 1px solid transparent;
            border-radius: 10px;

            font-size: 12px;
            line-height: 1.7;
        }

        .alert-icon {
            flex-shrink: 0;
            font-size: 16px;
        }

        .alert.success {
            background: var(--success-soft);
            border-color: #bbf7d0;
            color: #166534;
        }

        .alert.error {
            background: var(--danger-soft);
            border-color: #fecaca;
            color: #991b1b;
        }

        .alert.info {
            background: var(--primary-soft);
            border-color: #bfdbfe;
            color: #1e40af;
        }

        .alert.warning {
            background: var(--warning-soft);
            border-color: #fde68a;
            color: #92400e;
        }

        /* =====================================
           STATISTICS
        ===================================== */

        .stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        .stat {
            display: flex;
            align-items: center;
            gap: 13px;

            min-width: 0;
            padding: 17px;

            background: var(--white);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .stat-icon {
            width: 44px;
            height: 44px;

            display: flex;
            align-items: center;
            justify-content: center;

            flex-shrink: 0;
            border-radius: 12px;

            background: var(--primary-soft);
            font-size: 20px;
        }

        .stat-info {
            min-width: 0;
        }

        .stat-label {
            margin-bottom: 5px;
            color: var(--muted);
            font-size: 11px;
        }

        .stat-value {
            color: #17324f;
            font-size: 21px;
            font-weight: 750;
        }

        .stat-note {
            margin-top: 4px;
            color: #94a3b8;
            font-size: 10px;
            line-height: 1.5;
        }

        /* =====================================
           CONTENT CARDS
        ===================================== */

        .card {
            padding: 20px;
            margin-bottom: 17px;

            background: var(--white);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 15px;
        }

        .card-title {
            display: flex;
            align-items: center;
            gap: 9px;

            margin: 0;
            color: #20364f;
            font-size: 15px;
            font-weight: 750;
        }

        .card-subtitle {
            margin: -5px 0 15px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }

        .card-meta {
            color: var(--muted);
            font-size: 11px;
            white-space: nowrap;
        }

        /* =====================================
           LEAVE BALANCE BAR
        ===================================== */

        .balance-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 15px;
            margin-bottom: 8px;

            color: var(--muted);
            font-size: 11px;
        }

        .balance-info strong {
            color: #334155;
            font-weight: 700;
        }

        .balance-track {
            height: 8px;
            overflow: hidden;
            border-radius: 20px;
            background: #eaf0f7;
        }

        .balance-fill {
            height: 100%;
            max-width: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #1677d2, #55a4ef);
            transition: width .3s ease;
        }

        .balance-note {
            margin-top: 10px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.6;
        }

        /* =====================================
           RULES
        ===================================== */

        .rules {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 17px;
        }

        .rule-item {
            display: flex;
            align-items: flex-start;
            gap: 9px;

            padding: 12px;
            border: 1px solid #e5edf7;
            border-radius: 10px;
            background: #f8fbff;
        }

        .rule-icon {
            flex-shrink: 0;
            font-size: 16px;
        }

        .rule-text {
            color: #475569;
            font-size: 11px;
            line-height: 1.6;
        }

        .rule-text strong {
            display: block;
            margin-bottom: 3px;
            color: #243b53;
            font-size: 12px;
        }

        /* =====================================
           FORM
        ===================================== */

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #334155;
            font-size: 12px;
            font-weight: 700;
        }

        .required {
            color: #dc2626;
        }

        .form-control {
            width: 100%;
            min-height: 43px;
            padding: 10px 12px;

            border: 1px solid #cbd5e1;
            border-radius: 9px;

            background: white;
            color: #1e293b;

            font-size: 13px;
            outline: none;
            transition: .2s;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(22,119,210,.10);
        }

        textarea.form-control {
            min-height: 115px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-help {
            color: #94a3b8;
            font-size: 11px;
            line-height: 1.5;
        }

        .form-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 3px;
        }

        .form-footer-note {
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;

            min-height: 40px;
            padding: 10px 16px;

            border: 0;
            border-radius: 9px;

            background: var(--primary);
            color: white;

            font-size: 12px;
            font-weight: 750;

            cursor: pointer;
            transition: .2s;
        }

        .btn:hover {
            background: var(--primary-dark);
        }

        .btn:focus-visible {
            outline: 3px solid rgba(22,119,210,.25);
            outline-offset: 2px;
        }

        /* =====================================
           HISTORY TABLE
        ===================================== */

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 760px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 12px 10px;
            border-bottom: 1px solid #edf0f4;
            text-align: left;
            vertical-align: top;
            font-size: 12px;
        }

        th {
            background: #f8fafc;
            color: #64748b;

            font-size: 10px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .035em;
        }

        td {
            color: #475569;
            line-height: 1.6;
        }

        tbody tr:hover {
            background: #fafcff;
        }

        tbody tr:last-child td {
            border-bottom: 0;
        }

        .type-label {
            display: inline-flex;
            padding: 5px 9px;
            border-radius: 20px;

            background: #eff6ff;
            color: #1d4ed8;

            font-size: 10px;
            font-weight: 750;
        }

        .type-label.izin {
            background: #fff7ed;
            color: #c2410c;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 5px 9px;
            border-radius: 20px;

            font-size: 10px;
            font-weight: 750;
            white-space: nowrap;
        }

        .badge.menunggu {
            background: #fef3c7;
            color: #92400e;
        }

        .badge.disetujui {
            background: #dcfce7;
            color: #166534;
        }

        .badge.ditolak {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge.lainnya {
            background: #e2e8f0;
            color: #475569;
        }

        .empty {
            padding: 28px 14px;
            text-align: center;
            color: #94a3b8;
            font-size: 12px;
            line-height: 1.7;
        }

        .empty-icon {
            display: block;
            margin-bottom: 8px;
            font-size: 27px;
        }

        /* =====================================
           FOOTER
        ===================================== */

        .footer {
            padding: 12px 0 25px;
            color: #94a3b8;
            text-align: center;
            font-size: 11px;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 850px) {
            .stats {
                gap: 10px;
            }

            .stat {
                padding: 13px;
            }

            .stat-icon {
                width: 38px;
                height: 38px;
                font-size: 17px;
            }

            .stat-value {
                font-size: 18px;
            }
        }

        @media (max-width: 650px) {
            .topbar-inner {
                min-height: 64px;
                padding: 0 14px;
            }

            .brand-logo {
                width: 38px;
                height: 38px;
            }

            .brand-logo img {
                width: 31px;
                height: 31px;
            }

            .brand-text strong {
                font-size: 14px;
            }

            .brand-text span {
                font-size: 10px;
            }

            .top-actions {
                gap: 6px;
            }

            .top-link {
                padding: 8px 9px;
                font-size: 10px;
            }

            .container {
                margin: 19px auto;
                padding: 0 13px;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 9px;
                margin-bottom: 15px;
            }

            .page-heading h1 {
                font-size: 21px;
            }

            .page-heading p {
                font-size: 12px;
            }

            .welcome {
                padding: 18px;
            }

            .welcome h2 {
                font-size: 17px;
            }

            .stats {
                grid-template-columns: 1fr;
                gap: 9px;
                margin-bottom: 14px;
            }

            .stat {
                padding: 12px;
            }

            .stat-value {
                font-size: 17px;
            }

            .card {
                padding: 16px;
                margin-bottom: 13px;
            }

            .card-title {
                font-size: 14px;
            }

            .rules {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            .form-group.full {
                grid-column: auto;
            }

            .form-footer {
                align-items: stretch;
                flex-direction: column;
            }

            .form-footer .btn {
                width: 100%;
            }

            .year-label {
                font-size: 11px;
            }
        }

        @media (max-width: 380px) {
            .brand {
                gap: 7px;
            }

            .brand-text strong {
                font-size: 12px;
            }

            .top-link {
                padding: 7px;
                font-size: 9px;
            }

            .stat {
                gap: 10px;
            }
        }
    </style>
</head>

<body>

<!-- =====================================
     HEADER
===================================== -->
<header class="topbar">
    <div class="topbar-inner">

        <a href="dashboard.php" class="brand">
            <span class="brand-logo">
                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </span>

            <span class="brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Portal Karyawan</span>
            </span>
        </a>

        <nav class="top-actions">
            <a href="dashboard.php" class="top-link">
                ← Dashboard
            </a>

            <form method="POST" action="../auth/logout.php" style="margin:0;display:inline-flex;">
                <?= csrf_field(); ?>
                <button
                    type="submit"
                    class="top-link logout"
                    style="border:0;font-family:inherit;text-decoration:none;cursor:pointer;"
                    onclick="return confirm('Yakin ingin keluar dari akun?')"
                >
                    Keluar
                </button>
            </form>
        </nav>

    </div>
</header>

<main class="container">

    <!-- =====================================
         JUDUL HALAMAN
    ====================================== -->
    <section class="page-heading">
        <div>
            <h1>Pengajuan Cuti dan Izin</h1>

            <p>
                Kelola pengajuan cuti dan izin serta pantau status
                permohonan Anda di sini.
            </p>
        </div>

        <div class="year-label">
            📅 Tahun <?= $tahunIni ?>
        </div>
    </section>

    <!-- =====================================
         WELCOME
    ====================================== -->
    <section class="welcome">
        <h2>Halo, <?= e($nama) ?> 👋</h2>

        <p>
            Gunakan halaman ini untuk mengajukan cuti atau izin.
            Pastikan tanggal dan alasan pengajuan sudah benar
            sebelum mengirimkan permohonan.
        </p>
    </section>

    <!-- =====================================
         PESAN SISTEM
    ====================================== -->
    <?php if ($pesan !== ''): ?>
        <div class="alert <?= e($jenisPesan) ?>">
            <span class="alert-icon">
                <?= $jenisPesan === 'success'
                    ? '✓'
                    : ($jenisPesan === 'error' ? '!' : 'ℹ') ?>
            </span>

            <div><?= e($pesan) ?></div>
        </div>
    <?php endif; ?>

    <!-- =====================================
         RINGKASAN JATAH CUTI
    ====================================== -->
    <section class="stats">

        <article class="stat">
            <div class="stat-icon">📅</div>

            <div class="stat-info">
                <div class="stat-label">Total Jatah Cuti</div>

                <div class="stat-value">
                    <?= (int) $jatahCuti ?> hari
                </div>

                <div class="stat-note">
                    Jatah cuti tahun <?= $tahunIni ?>
                </div>
            </div>
        </article>

        <article class="stat">
            <div class="stat-icon">📝</div>

            <div class="stat-info">
                <div class="stat-label">Cuti Terpakai</div>

                <div class="stat-value">
                    <?= (int) $cutiTerpakai ?> hari
                </div>

                <div class="stat-note">
                    Cuti yang telah digunakan
                </div>
            </div>
        </article>

        <article class="stat">
            <div class="stat-icon">🌿</div>

            <div class="stat-info">
                <div class="stat-label">Sisa Cuti Tersedia</div>

                <div class="stat-value">
                    <?= (int) $sisaCuti ?> hari
                </div>

                <div class="stat-note">
                    Termasuk pengurangan pengajuan yang menunggu
                </div>
            </div>
        </article>

    </section>

    <!-- =====================================
         KARTU FORMULIR
    ====================================== -->
    <section class="card">

        <div class="card-header">
            <h2 class="card-title">
                📝 Formulir Pengajuan
            </h2>

            <span class="card-meta">
                Wajib diisi
            </span>
        </div>

        <!-- Informasi sisa cuti -->
        <div class="balance-info">
            <span>Penggunaan jatah cuti</span>

            <strong>
                <?= (int) ($jatahCuti - $sisaCuti) ?>
                / <?= (int) $jatahCuti ?> hari
            </strong>
        </div>

        <?php
        $persentaseCuti = $jatahCuti > 0
            ? min(100, max(0, (($jatahCuti - $sisaCuti) / $jatahCuti) * 100))
            : 0;
        ?>

        <div
            class="balance-track"
            role="progressbar"
            aria-label="Penggunaan jatah cuti"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="<?= (int) $persentaseCuti ?>"
        >
            <div
                class="balance-fill"
                style="width: <?= (float) $persentaseCuti ?>%;"
            ></div>
        </div>

        <div class="balance-note">
            Sisa cuti dihitung setelah memperhitungkan cuti yang sudah
            digunakan dan pengajuan cuti yang masih menunggu persetujuan.
        </div>

        <!-- Ketentuan -->
        <div class="rules" style="margin-top: 18px;">

            <div class="rule-item">
                <span class="rule-icon">🌿</span>

                <div class="rule-text">
                    <strong>Cuti Tahunan</strong>
                    Jatah cuti tahunan sebanyak 12 hari.
                    Cuti yang disetujui tidak dikenakan potongan gaji.
                </div>
            </div>

            <div class="rule-item">
                <span class="rule-icon">📌</span>

                <div class="rule-text">
                    <strong>Pengajuan Izin</strong>
                    Jika jumlah hari melebihi sisa cuti,
                    pengajuan otomatis dicatat sebagai izin.
                </div>
            </div>

            <div class="rule-item">
                <span class="rule-icon">💰</span>

                <div class="rule-text">
                    <strong>Ketentuan Potongan</strong>
                    Izin yang disetujui mengikuti ketentuan
                    potongan 10% gaji bulanan per hari.
                </div>
            </div>

            <div class="rule-item">
                <span class="rule-icon">⏳</span>

                <div class="rule-text">
                    <strong>Persetujuan Admin</strong>
                    Semua pengajuan harus menunggu pemeriksaan
                    dan persetujuan admin.
                </div>
            </div>

        </div>

        <div class="alert info">
            <span class="alert-icon">ℹ</span>

            <div>
                Penghitungan jumlah hari menggunakan hari kalender,
                termasuk Sabtu dan Minggu. Pengajuan hanya dapat
                dilakukan untuk tanggal pada tahun berjalan dan
                tidak boleh berada di masa lalu.
            </div>
        </div>

        <!-- FORM -->
        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_pengajuan"
                value="<?= e($csrf) ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="tanggal_mulai">
                        Tanggal Mulai
                        <span class="required">*</span>
                    </label>

                    <input
                        class="form-control"
                        type="date"
                        id="tanggal_mulai"
                        name="tanggal_mulai"
                        min="<?= e($tanggalHariIni) ?>"
                        max="<?= e($tanggalMaksimum) ?>"
                        required
                    >

                    <span class="form-help">
                        Pilih hari pertama cuti atau izin.
                    </span>
                </div>

                <div class="form-group">
                    <label for="tanggal_selesai">
                        Tanggal Selesai
                        <span class="required">*</span>
                    </label>

                    <input
                        class="form-control"
                        type="date"
                        id="tanggal_selesai"
                        name="tanggal_selesai"
                        min="<?= e($tanggalHariIni) ?>"
                        max="<?= e($tanggalMaksimum) ?>"
                        required
                    >

                    <span class="form-help">
                        Pilih hari terakhir cuti atau izin.
                    </span>
                </div>

                <div class="form-group full">
                    <label for="alasan">
                        Alasan Pengajuan
                        <span class="required">*</span>
                    </label>

                    <textarea
                        class="form-control"
                        id="alasan"
                        name="alasan"
                        maxlength="2000"
                        placeholder="Tuliskan alasan pengajuan cuti atau izin secara jelas..."
                        required
                    ></textarea>

                    <span class="form-help">
                        Maksimal 2.000 karakter. Berikan alasan yang
                        jelas agar admin dapat mempertimbangkan pengajuan.
                    </span>
                </div>

                <div class="form-group full">
                    <div class="form-footer">

                        <span class="form-footer-note">
                            Pastikan seluruh data sudah benar sebelum dikirim.
                        </span>

                        <button
                            type="submit"
                            name="kirim_pengajuan"
                            value="1"
                            class="btn"
                            onclick="return confirm('Apakah Anda yakin ingin mengirim pengajuan ini?')"
                        >
                            Kirim Pengajuan →
                        </button>

                    </div>
                </div>

            </div>
        </form>

    </section>

    <!-- =====================================
         RIWAYAT PENGAJUAN
    ====================================== -->
    <section class="card">

        <div class="card-header">
            <h2 class="card-title">
                📋 Riwayat Pengajuan
            </h2>

            <span class="card-meta">
                Maksimal 30 pengajuan
            </span>
        </div>

        <?php if (empty($riwayatPengajuan)): ?>

            <div class="empty">
                <span class="empty-icon">📭</span>

                <strong>Belum ada pengajuan</strong>

                <div>
                    Riwayat pengajuan cuti atau izin Anda
                    akan muncul di bagian ini.
                </div>
            </div>

        <?php else: ?>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>Tanggal Pengajuan</th>
                            <th>Jenis</th>
                            <th>Periode</th>
                            <th>Jumlah</th>
                            <th>Alasan</th>
                            <th>Status</th>
                            <th>Catatan Admin</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($riwayatPengajuan as $item): ?>

                        <?php
                        $status = (string) ($item['status'] ?? '');
                        $jenis = strtolower((string) ($item['jenis_pengajuan'] ?? ''));

                        if ($status === 'Menunggu') {
                            $kelasStatus = 'menunggu';
                        } elseif ($status === 'Disetujui') {
                            $kelasStatus = 'disetujui';
                        } elseif ($status === 'Ditolak') {
                            $kelasStatus = 'ditolak';
                        } else {
                            $kelasStatus = 'lainnya';
                        }
                        ?>

                        <tr>

                            <td>
                                <?= e(formatTanggalPengajuan(
                                    $item['tanggal_pengajuan'] ?? null
                                )) ?>
                            </td>

                            <td>
                                <span class="type-label <?= $jenis === 'izin' ? 'izin' : '' ?>">
                                    <?= $jenis === 'cuti' ? 'Cuti' : 'Izin' ?>
                                </span>
                            </td>

                            <td>
                                <strong>
                                    <?= e(tanggalIndonesia($item['tanggal_mulai'])) ?>
                                </strong>

                                <div style="color:#94a3b8; font-size:11px; margin-top:3px;">
                                    sampai
                                    <?= e(tanggalIndonesia($item['tanggal_selesai'])) ?>
                                </div>
                            </td>

                            <td>
                                <strong>
                                    <?= (int) $item['jumlah_hari'] ?> hari
                                </strong>
                            </td>

                            <td style="max-width:220px;">
                                <?= nl2br(e($item['alasan'])) ?>
                            </td>

                            <td>
                                <span class="badge <?= e($kelasStatus) ?>">
                                    <?= e($status ?: 'Tidak diketahui') ?>
                                </span>
                            </td>

                            <td style="max-width:200px;">
                                <?= !empty($item['catatan_admin'])
                                    ? nl2br(e($item['catatan_admin']))
                                    : '—' ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        <?php endif; ?>

    </section>

    <footer class="footer">
        © <?= date('Y') ?> <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?> · Portal Karyawan
    </footer>

</main>

<script>
(function () {
    const tanggalMulai = document.getElementById('tanggal_mulai');
    const tanggalSelesai = document.getElementById('tanggal_selesai');

    if (!tanggalMulai || !tanggalSelesai) {
        return;
    }

    tanggalMulai.addEventListener('change', function () {
        tanggalSelesai.min = this.value || tanggalSelesai.min;

        if (
            tanggalSelesai.value &&
            this.value &&
            tanggalSelesai.value < this.value
        ) {
            tanggalSelesai.value = this.value;
        }
    });

    tanggalSelesai.addEventListener('change', function () {
        if (
            tanggalMulai.value &&
            this.value &&
            this.value < tanggalMulai.value
        ) {
            this.value = tanggalMulai.value;
        }
    });
})();
</script>

</body>
</html>
