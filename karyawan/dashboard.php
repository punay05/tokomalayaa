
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

mysqli_set_charset($conn, 'utf8mb4');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$idUser = (int) $_SESSION['id_user'];
$nama = $_SESSION['nama'] ?? 'Karyawan';
$email = $_SESSION['email'] ?? '';
$hariIni = date('Y-m-d');

$pesanAbsensi = '';
$jenisPesanAbsensi = 'info';

$pesanSetup = [];
$profil = null;
$jadwalHariIni = null;
$jadwalMendatang = [];
$totalJadwal = 0;
$absensiHariIni = null;
$totalDendaBulan = 0;
$riwayatAbsensi = [];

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

function tabelAda(mysqli $conn, string $tabel): bool
{
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $tabel)) {
        return false;
    }

    try {
        $sql = "SHOW TABLES LIKE '" .
            mysqli_real_escape_string($conn, $tabel) . "'";

        $result = mysqli_query($conn, $sql);

        return $result && mysqli_num_rows($result) > 0;
    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pemeriksaan tabel: ' . $e->getMessage());
        return false;
    }
}

function kolomAda(mysqli $conn, string $tabel, string $kolom): bool
{
    if (
        !preg_match('/^[a-zA-Z0-9_]+$/', $tabel) ||
        !preg_match('/^[a-zA-Z0-9_]+$/', $kolom)
    ) {
        return false;
    }

    try {
        $sql = "SHOW COLUMNS FROM `{$tabel}` LIKE '" .
            mysqli_real_escape_string($conn, $kolom) . "'";

        $result = mysqli_query($conn, $sql);

        return $result && mysqli_num_rows($result) > 0;
    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pemeriksaan kolom: ' . $e->getMessage());
        return false;
    }
}

function tanggalIndonesia(string $tanggal): string
{
    $bulan = [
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
        $bulan[(int) date('n', $timestamp)] . ' ' .
        date('Y', $timestamp);
}

function jam($value): string
{
    return $value ? substr((string) $value, 0, 5) : '—';
}

function rupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

// =========================================================
// CEK STATUS AKUN KARYAWAN
// =========================================================
if (tabelAda($conn, 'akun_karyawan_status')) {
    try {
        $stmt = $conn->prepare(
            'SELECT aktif
             FROM akun_karyawan_status
             WHERE id_user = ?
             LIMIT 1'
        );

        $stmt->bind_param('i', $idUser);
        $stmt->execute();

        $statusAkun = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($statusAkun && (int) $statusAkun['aktif'] !== 1) {
            $_SESSION = [];

            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();

                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }

            session_destroy();

            header('Location: ../auth/login.php');
            exit;
        }
    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pemeriksaan status akun: ' . $e->getMessage());
    }
}

// =========================================================
// CEK TABEL JADWAL
// =========================================================
foreach (['shift', 'jadwal_shift'] as $namaTabel) {
    if (!tabelAda($conn, $namaTabel)) {
        $pesanSetup[] = $namaTabel;
    }
}

// =========================================================
// AMBIL PROFIL KARYAWAN
// =========================================================
if (tabelAda($conn, 'profil_karyawan')) {
    try {
        $stmt = $conn->prepare(
            'SELECT jabatan, gaji_bulanan, target_hari_bulanan, aktif
             FROM profil_karyawan
             WHERE id_user = ?
             LIMIT 1'
        );

        $stmt->bind_param('i', $idUser);
        $stmt->execute();

        $profil = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pengambilan profil: ' . $e->getMessage());
    }
}

// =========================================================
// TOKEN CSRF
// =========================================================
$csrfAbsensi = csrf_token();

// =========================================================
// VALIDASI STRUKTUR TABEL ABSENSI
// =========================================================
$absensiTersedia = tabelAda($conn, 'absensi');

$kolomAbsensiWajib = [
    'id_absensi',
    'id_user',
    'id_jadwal',
    'tanggal',
    'jam_masuk',
    'jam_pulang',
    'status',
    'menit_terlambat',
    'denda'
];

if ($absensiTersedia) {
    foreach ($kolomAbsensiWajib as $kolomWajib) {
        if (!kolomAda($conn, 'absensi', $kolomWajib)) {
            $absensiTersedia = false;
            break;
        }
    }
}

// =========================================================
// PROSES ABSENSI MASUK / PULANG
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_absensi'])) {
    $aksiAbsensi = (string) $_POST['aksi_absensi'];

    if (!$absensiTersedia) {
        $pesanAbsensi = 'Struktur tabel absensi belum sesuai. Silakan hubungi admin.';
        $jenisPesanAbsensi = 'error';

    } elseif (!verify_csrf($_POST['csrf_absensi'] ?? '')) {
        $pesanAbsensi = 'Sesi formulir tidak valid. Muat ulang halaman.';
        $jenisPesanAbsensi = 'error';

    } elseif (!in_array($aksiAbsensi, ['masuk', 'pulang'], true)) {
        $pesanAbsensi = 'Aksi absensi tidak dikenal.';
        $jenisPesanAbsensi = 'error';

    } elseif ($pesanSetup) {
        $pesanAbsensi = 'Jadwal kerja belum tersedia.';
        $jenisPesanAbsensi = 'error';

    } else {
        $now = new DateTimeImmutable(
            'now',
            new DateTimeZone('Asia/Jakarta')
        );

        $tanggalAbsensi = $now->format('Y-m-d');
        $waktuAbsensi = $now->format('H:i:s');

        try {
            $conn->begin_transaction();

            $stmtJadwal = $conn->prepare(
                'SELECT j.id_jadwal, j.tanggal,
                        s.jam_mulai, s.jam_selesai
                 FROM jadwal_shift j
                 INNER JOIN shift s ON s.id_shift = j.id_shift
                 WHERE j.id_user = ?
                   AND j.tanggal = ?
                 ORDER BY s.jam_mulai ASC
                 LIMIT 1
                 FOR UPDATE'
            );

            $stmtJadwal->bind_param(
                'is',
                $idUser,
                $tanggalAbsensi
            );

            $stmtJadwal->execute();

            $jadwalAbsen = $stmtJadwal->get_result()->fetch_assoc();
            $stmtJadwal->close();

            if (!$jadwalAbsen) {
                throw new RuntimeException(
                    'Anda belum memiliki jadwal shift hari ini.'
                );
            }

            $idJadwalAbsen = (int) $jadwalAbsen['id_jadwal'];

            $stmtCek = $conn->prepare(
                'SELECT id_absensi, jam_masuk, jam_pulang, status
                 FROM absensi
                 WHERE id_user = ?
                   AND id_jadwal = ?
                 LIMIT 1
                 FOR UPDATE'
            );

            $stmtCek->bind_param(
                'ii',
                $idUser,
                $idJadwalAbsen
            );

            $stmtCek->execute();

            $absenLama = $stmtCek->get_result()->fetch_assoc();
            $stmtCek->close();

            if ($aksiAbsensi === 'masuk') {
                if ($absenLama && !empty($absenLama['jam_masuk'])) {
                    throw new RuntimeException(
                        'Absen masuk sudah tercatat pada ' .
                        substr($absenLama['jam_masuk'], 0, 5) . '.'
                    );
                }

                $waktuMulai = new DateTimeImmutable(
                    $tanggalAbsensi . ' ' . $jadwalAbsen['jam_mulai'],
                    new DateTimeZone('Asia/Jakarta')
                );

                $selisihDetik = $now->getTimestamp() -
                    $waktuMulai->getTimestamp();

                $menitTelat = $selisihDetik > 0
                    ? (int) ceil($selisihDetik / 60)
                    : 0;

                $terlambat = $selisihDetik > 600;

                $statusAbsen = $terlambat
                    ? 'Terlambat'
                    : (
                        $menitTelat > 0
                            ? 'Hadir (Toleransi)'
                            : 'Hadir'
                    );

                $gajiDasar = (float) ($profil['gaji_bulanan'] ?? 0);

                $dendaAbsen = (
                    $terlambat && $gajiDasar > 0
                )
                    ? round($gajiDasar * 0.02, 2)
                    : 0;

                if ($absenLama) {
                    $idAbsensiLama = (int) $absenLama['id_absensi'];

                    $stmtSimpan = $conn->prepare(
                        'UPDATE absensi
                         SET jam_masuk = ?,
                             status = ?,
                             menit_terlambat = ?,
                             denda = ?,
                             updated_at = NOW()
                         WHERE id_absensi = ?
                           AND id_user = ?
                           AND id_jadwal = ?'
                    );

                    $stmtSimpan->bind_param(
                        'ssidiii',
                        $waktuAbsensi,
                        $statusAbsen,
                        $menitTelat,
                        $dendaAbsen,
                        $idAbsensiLama,
                        $idUser,
                        $idJadwalAbsen
                    );

                } else {
                    $stmtSimpan = $conn->prepare(
                        'INSERT INTO absensi
                         (
                            id_user,
                            id_jadwal,
                            tanggal,
                            jam_masuk,
                            status,
                            menit_terlambat,
                            denda,
                            created_at,
                            updated_at
                         )
                         VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
                    );

                    $stmtSimpan->bind_param(
                        'iisssid',
                        $idUser,
                        $idJadwalAbsen,
                        $tanggalAbsensi,
                        $waktuAbsensi,
                        $statusAbsen,
                        $menitTelat,
                        $dendaAbsen
                    );
                }

                $stmtSimpan->execute();
                $stmtSimpan->close();

                $conn->commit();

                $pesanAbsensi = $terlambat
                    ? "Absen masuk berhasil. Anda terlambat {$menitTelat} menit."
                    : 'Absen masuk berhasil dicatat.';

                $jenisPesanAbsensi = 'success';

            } elseif ($aksiAbsensi === 'pulang') {
                if (!$absenLama || empty($absenLama['jam_masuk'])) {
                    throw new RuntimeException(
                        'Anda harus absen masuk terlebih dahulu.'
                    );
                }

                if (!empty($absenLama['jam_pulang'])) {
                    throw new RuntimeException(
                        'Absen pulang sudah tercatat.'
                    );
                }

                $idAbsensiLama = (int) $absenLama['id_absensi'];

                $stmtPulang = $conn->prepare(
                    'UPDATE absensi
                     SET jam_pulang = ?,
                         updated_at = NOW()
                     WHERE id_absensi = ?
                       AND id_user = ?
                       AND id_jadwal = ?
                       AND jam_pulang IS NULL'
                );

                $stmtPulang->bind_param(
                    'siii',
                    $waktuAbsensi,
                    $idAbsensiLama,
                    $idUser,
                    $idJadwalAbsen
                );

                $stmtPulang->execute();
                $berhasilPulang = $stmtPulang->affected_rows > 0;
                $stmtPulang->close();

                if (!$berhasilPulang) {
                    throw new RuntimeException(
                        'Absen pulang gagal disimpan. Silakan muat ulang halaman.'
                    );
                }

                $conn->commit();

                $pesanAbsensi = 'Absen pulang berhasil dicatat.';
                $jenisPesanAbsensi = 'success';
            }

        } catch (RuntimeException $e) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log('[Dashboard Karyawan] Rollback: ' . $rollbackError->getMessage());
            }

            $pesanAbsensi = $e->getMessage();
            $jenisPesanAbsensi = 'error';

        } catch (Throwable $e) {
            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log('[Dashboard Karyawan] Rollback: ' . $rollbackError->getMessage());
            }

            error_log('[Dashboard Karyawan] Proses absensi: ' . $e->getMessage());

            $pesanAbsensi = 'Terjadi kesalahan saat memproses absensi. Silakan coba kembali.';
            $jenisPesanAbsensi = 'error';
        }
    }
}

// =========================================================
// AMBIL JADWAL HARI INI DAN MENDATANG
// =========================================================
if (!$pesanSetup) {
    try {
        $stmt = $conn->prepare(
            'SELECT j.id_jadwal, j.tanggal, j.catatan,
                    s.nama_shift, s.jam_mulai, s.jam_selesai
             FROM jadwal_shift j
             INNER JOIN shift s ON s.id_shift = j.id_shift
             WHERE j.id_user = ?
               AND j.tanggal = ?
             ORDER BY s.jam_mulai ASC
             LIMIT 1'
        );

        $stmt->bind_param('is', $idUser, $hariIni);
        $stmt->execute();

        $jadwalHariIni = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $stmt = $conn->prepare(
            'SELECT j.tanggal, j.catatan,
                    s.nama_shift, s.jam_mulai, s.jam_selesai
             FROM jadwal_shift j
             INNER JOIN shift s ON s.id_shift = j.id_shift
             WHERE j.id_user = ?
               AND j.tanggal >= ?
             ORDER BY j.tanggal ASC, s.jam_mulai ASC
             LIMIT 7'
        );

        $stmt->bind_param('is', $idUser, $hariIni);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $jadwalMendatang[] = $row;
        }

        $stmt->close();

        $stmt = $conn->prepare(
            'SELECT COUNT(*) AS total
             FROM jadwal_shift
             WHERE id_user = ?
               AND tanggal >= ?'
        );

        $stmt->bind_param('is', $idUser, $hariIni);
        $stmt->execute();

        $row = $stmt->get_result()->fetch_assoc();
        $totalJadwal = (int) ($row['total'] ?? 0);

        $stmt->close();

    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pengambilan jadwal: ' . $e->getMessage());
        $pesanSetup[] = 'data jadwal';
    }
}

// =========================================================
// AMBIL DATA ABSENSI
// =========================================================
if ($absensiTersedia) {
    try {
        $stmtHari = $conn->prepare(
            'SELECT a.*, j.id_jadwal, s.nama_shift,
                    s.jam_mulai, s.jam_selesai
             FROM absensi a
             INNER JOIN jadwal_shift j ON j.id_jadwal = a.id_jadwal
             INNER JOIN shift s ON s.id_shift = j.id_shift
             WHERE a.id_user = ?
               AND a.tanggal = ?
             ORDER BY a.id_absensi DESC
             LIMIT 1'
        );

        $stmtHari->bind_param('is', $idUser, $hariIni);
        $stmtHari->execute();

        $absensiHariIni = $stmtHari->get_result()->fetch_assoc();
        $stmtHari->close();

        $awalBulan = date('Y-m-01');
        $akhirBulan = date('Y-m-t');

        $stmtDenda = $conn->prepare(
            'SELECT COALESCE(SUM(denda), 0) AS total_denda
             FROM absensi
             WHERE id_user = ?
               AND tanggal >= ?
               AND tanggal <= ?'
        );

        $stmtDenda->bind_param(
            'iss',
            $idUser,
            $awalBulan,
            $akhirBulan
        );

        $stmtDenda->execute();

        $rowDenda = $stmtDenda->get_result()->fetch_assoc();
        $totalDendaBulan = (float) ($rowDenda['total_denda'] ?? 0);

        $stmtDenda->close();

        $stmtRiwayat = $conn->prepare(
            'SELECT a.tanggal, a.jam_masuk, a.jam_pulang,
                    a.status, a.menit_terlambat, a.denda,
                    s.nama_shift
             FROM absensi a
             INNER JOIN jadwal_shift j ON j.id_jadwal = a.id_jadwal
             INNER JOIN shift s ON s.id_shift = j.id_shift
             WHERE a.id_user = ?
             ORDER BY a.tanggal DESC, a.id_absensi DESC
             LIMIT 10'
        );

        $stmtRiwayat->bind_param('i', $idUser);
        $stmtRiwayat->execute();

        $result = $stmtRiwayat->get_result();

        while ($row = $result->fetch_assoc()) {
            $riwayatAbsensi[] = $row;
        }

        $stmtRiwayat->close();

    } catch (Throwable $e) {
        error_log('[Dashboard Karyawan] Pengambilan absensi: ' . $e->getMessage());
        $absensiTersedia = false;
    }
}

// =========================================================
// DATA TAMPILAN
// =========================================================
$hari = [
    1 => 'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu'
];

$namaHariIni = $hari[(int) date('N')];
$namaJabatan = $profil['jabatan'] ?? 'Karyawan';

$targetHari = isset($profil['target_hari_bulanan'])
    ? (int) $profil['target_hari_bulanan']
    : null;

$statusMasuk = !empty($absensiHariIni['jam_masuk']);
$statusPulang = !empty($absensiHariIni['jam_pulang']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard Karyawan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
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
    --radius: 14px;
    --shadow: 0 3px 14px rgba(15, 23, 42, .045);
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
    color: inherit;
    text-decoration: none;
}

button {
    font: inherit;
}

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
    font-size: 16px;
    font-weight: 750;
    color: #15324f;
}

.brand-text span {
    color: var(--muted);
    font-size: 12px;
}

.user-area {
    display: flex;
    align-items: center;
    gap: 15px;
}

.user-greeting {
    color: var(--muted);
    font-size: 13px;
}

.user-greeting strong {
    color: var(--text);
}

.logout {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 9px 13px;
    border-radius: 9px;
    background: var(--danger-soft);
    color: var(--danger);
    font-size: 13px;
    font-weight: 650;
    transition: .2s;
}

.logout:hover {
    background: #fee2e2;
}

.container {
    max-width: 1180px;
    margin: 25px auto;
    padding: 0 22px;
}

.page-heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 20px;
}

.page-heading h1 {
    margin: 0 0 6px;
    font-size: 23px;
    font-weight: 750;
    color: #172b45;
}

.page-heading p {
    margin: 0;
    color: var(--muted);
    font-size: 13px;
    line-height: 1.6;
}

.date-label {
    flex-shrink: 0;
    padding: 9px 12px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 10px;
    color: #475569;
    font-size: 12px;
}

.welcome {
    position: relative;
    overflow: hidden;
    padding: 23px 25px;
    margin-bottom: 18px;
    border-radius: var(--radius);
    color: white;
    background: linear-gradient(115deg, #155e9a, #1677d2);
}

.welcome::after {
    content: "";
    position: absolute;
    width: 190px;
    height: 190px;
    right: -55px;
    top: -95px;
    border: 25px solid rgba(255,255,255,.08);
    border-radius: 50%;
}

.welcome h2 {
    position: relative;
    z-index: 1;
    margin: 0 0 7px;
    font-size: 20px;
    font-weight: 700;
}

.welcome p {
    position: relative;
    z-index: 1;
    margin: 0;
    color: #e5f1ff;
    font-size: 13px;
    line-height: 1.6;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 19px;
}

.stat {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 17px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    min-width: 0;
}

.stat-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--primary-soft);
    font-size: 20px;
}

.stat-info {
    min-width: 0;
}

.stat-label {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 5px;
}

.stat-value {
    color: #17324f;
    font-size: 18px;
    font-weight: 750;
    overflow-wrap: anywhere;
}

.stat-note {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
}

.main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr);
    gap: 17px;
    align-items: start;
}

.column {
    min-width: 0;
}

.card {
    padding: 19px;
    margin-bottom: 16px;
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
    font-weight: 700;
}

.card-meta {
    color: var(--muted);
    font-size: 11px;
    white-space: nowrap;
}

.card-description {
    margin: -5px 0 15px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

.shift-box {
    padding: 16px;
    background: #f5f9ff;
    border: 1px solid #dceafa;
    border-radius: 11px;
}

.shift-name {
    margin-bottom: 8px;
    color: #173b62;
    font-size: 17px;
    font-weight: 750;
}

.shift-time {
    color: #1768b4;
    font-size: 14px;
    font-weight: 650;
}

.shift-note {
    margin-top: 12px;
    padding: 10px 11px;
    border-radius: 8px;
    background: rgba(255,255,255,.8);
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

.pill {
    display: inline-flex;
    align-items: center;
    padding: 5px 9px;
    margin-top: 12px;
    border-radius: 20px;
    background: #dcfce7;
    color: #166534;
    font-size: 11px;
    font-weight: 650;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 420px;
    border-collapse: collapse;
}

th,
td {
    padding: 11px 9px;
    border-bottom: 1px solid #edf0f4;
    text-align: left;
    vertical-align: middle;
    font-size: 12px;
}

th {
    color: #64748b;
    background: #f8fafc;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .035em;
}

td {
    color: #475569;
}

tbody tr:last-child td {
    border-bottom: 0;
}

.table-main {
    color: #263b53;
    font-weight: 650;
}

.table-sub {
    margin-top: 4px;
    color: #94a3b8;
    font-size: 11px;
    line-height: 1.5;
}

.profile-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.profile-item {
    padding: 12px;
    border-radius: 10px;
    background: #f8fafc;
    min-width: 0;
}

.profile-item.full {
    grid-column: 1 / -1;
}

.profile-label {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 11px;
}

.profile-value {
    color: #243b53;
    font-size: 13px;
    font-weight: 650;
    overflow-wrap: anywhere;
}

.attendance-status {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 13px;
}

.attendance-item {
    padding: 12px;
    border-radius: 10px;
    background: #f8fafc;
}

.attendance-item span {
    display: block;
    margin-bottom: 6px;
    color: var(--muted);
    font-size: 11px;
}

.attendance-item strong {
    color: #263b53;
    font-size: 14px;
}

.attendance-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 14px;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 9px 13px;
    border: 0;
    border-radius: 9px;
    background: var(--primary);
    color: white;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition: .2s;
}

.btn:hover {
    background: var(--primary-dark);
}

.btn-green {
    background: var(--success);
}

.btn-green:hover {
    background: #166534;
}

.btn:disabled,
.btn-disabled {
    background: #cbd5e1 !important;
    color: #64748b !important;
    cursor: not-allowed !important;
}

.alert {
    padding: 12px 13px;
    margin-bottom: 13px;
    border: 1px solid transparent;
    border-radius: 9px;
    font-size: 12px;
    line-height: 1.6;
}

.alert-warning {
    background: var(--warning-soft);
    border-color: #fde68a;
    color: #92400e;
}

.alert-error {
    background: var(--danger-soft);
    border-color: #fecaca;
    color: #991b1b;
}

.alert-success {
    background: var(--success-soft);
    border-color: #bbf7d0;
    color: #166534;
}

.alert-info {
    background: var(--primary-soft);
    border-color: #bfdbfe;
    color: #1e40af;
}

.empty {
    padding: 22px 12px;
    text-align: center;
    color: #94a3b8;
    font-size: 12px;
    line-height: 1.6;
}

.leave-card {
    background: #fbfdff;
    border-color: #dceafa;
}

.leave-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
}

.leave-text {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

.leave-button {
    flex-shrink: 0;
}

.fine-value {
    color: #173b62;
    font-size: 23px;
    font-weight: 750;
}

.fine-caption {
    margin-top: 5px;
    color: var(--muted);
    font-size: 11px;
}

.footer {
    padding: 12px 0 24px;
    color: #94a3b8;
    text-align: center;
    font-size: 11px;
}

@media (max-width: 850px) {
    .main-grid {
        grid-template-columns: 1fr;
    }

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
        font-size: 16px;
    }
}

@media (max-width: 600px) {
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

    .user-greeting {
        display: none;
    }

    .logout {
        padding: 8px 10px;
        font-size: 11px;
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
        font-size: 20px;
    }

    .date-label {
        font-size: 11px;
    }

    .welcome {
        padding: 19px;
    }

    .welcome h2 {
        font-size: 17px;
    }

    .welcome p {
        font-size: 12px;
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
        font-size: 16px;
    }

    .card {
        padding: 15px;
        margin-bottom: 13px;
    }

    .card-title {
        font-size: 14px;
    }

    .card-meta {
        font-size: 10px;
    }

    .leave-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .leave-button {
        width: 100%;
    }

    .leave-button .btn {
        width: 100%;
    }

    .attendance-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
    }

    .attendance-actions form,
    .attendance-actions button {
        width: 100%;
    }

    .profile-grid {
        gap: 8px;
    }

    .profile-item {
        padding: 10px;
    }

    .attendance-item {
        padding: 10px;
    }
}
</style>
</head>

<body>

<header class="topbar">
    <div class="topbar-inner">

        <a class="brand" href="dashboard.php">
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

        <div class="user-area">
            <span class="user-greeting">
                Halo, <strong><?= e($nama) ?></strong>
            </span>

            <form method="POST" action="../auth/logout.php" style="margin:0;display:inline-flex;">
                <?= csrf_field(); ?>
                <button
                    type="submit"
                    class="logout"
                    style="border:0;font-family:inherit;text-decoration:none;cursor:pointer;"
                    onclick="return confirm('Yakin ingin keluar dari akun?')"
                >
                    Keluar
                </button>
            </form>
        </div>

    </div>
</header>

<main class="container">

    <!-- JUDUL HALAMAN -->
    <section class="page-heading">
        <div>
            <h1>Dashboard Karyawan</h1>
            <p>Ringkasan informasi kerja, jadwal, dan absensi Anda.</p>
        </div>

        <div class="date-label">
            📅 <?= e($namaHariIni) ?>, <?= e(tanggalIndonesia($hariIni)) ?>
        </div>
    </section>

    <!-- SAPAAN -->
    <section class="welcome">
        <h2>Selamat datang, <?= e($nama) ?> 👋</h2>
        <p>
            Semoga aktivitas kerja Anda hari ini berjalan lancar.
            Berikut informasi aktivitas kerja Anda.
        </p>
    </section>

    <!-- PESAN JIKA TABEL JADWAL BELUM TERSEDIA -->
    <?php if ($pesanSetup): ?>
        <div class="alert alert-warning">
            <strong>Data jadwal belum dapat ditampilkan.</strong><br>
            Tabel atau data berikut belum tersedia:
            <?= e(implode(', ', array_unique($pesanSetup))) ?>.
            Silakan hubungi admin untuk pemeriksaan database.
        </div>
    <?php endif; ?>

    <!-- RINGKASAN -->
    <section class="stats">

        <article class="stat">
            <div class="stat-icon">📅</div>
            <div class="stat-info">
                <div class="stat-label">Jadwal Mendatang</div>
                <div class="stat-value"><?= (int) $totalJadwal ?></div>
                <div class="stat-note">Mulai hari ini</div>
            </div>
        </article>

        <article class="stat">
            <div class="stat-icon">🧑‍💼</div>
            <div class="stat-info">
                <div class="stat-label">Jabatan</div>
                <div class="stat-value"><?= e($namaJabatan) ?></div>
                <div class="stat-note">Berdasarkan profil karyawan</div>
            </div>
        </article>

        <article class="stat">
            <div class="stat-icon">🎯</div>
            <div class="stat-info">
                <div class="stat-label">Target Hari Kerja</div>
                <div class="stat-value">
                    <?= $targetHari !== null ? $targetHari . ' hari' : 'Belum diatur' ?>
                </div>
                <div class="stat-note">Target per bulan</div>
            </div>
        </article>

    </section>

    <div class="main-grid">

        <!-- KOLOM KIRI -->
        <div class="column">

            <!-- 1. SHIFT HARI INI -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">🕘 Shift Hari Ini</h2>
                    <span class="card-meta"><?= e(date('d/m/Y')) ?></span>
                </div>

                <?php if ($pesanSetup): ?>

                    <div class="empty">
                        Informasi jadwal belum tersedia.
                    </div>

                <?php elseif ($jadwalHariIni): ?>

                    <div class="shift-box">
                        <div class="shift-name">
                            <?= e($jadwalHariIni['nama_shift']) ?>
                        </div>

                        <div class="shift-time">
                            <?= e(jam($jadwalHariIni['jam_mulai'])) ?>
                            – <?= e(jam($jadwalHariIni['jam_selesai'])) ?>
                        </div>

                        <span class="pill">Jadwal tersedia</span>

                        <?php if (!empty($jadwalHariIni['catatan'])): ?>
                            <div class="shift-note">
                                <strong>Catatan admin:</strong><br>
                                <?= e($jadwalHariIni['catatan']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>

                    <div class="empty">
                        Belum ada shift yang dijadwalkan untuk hari ini.
                    </div>

                <?php endif; ?>
            </section>

            <!-- 2. JADWAL MENDATANG -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">📆 Jadwal Mendatang</h2>
                    <span class="card-meta">7 jadwal terdekat</span>
                </div>

                <?php if ($pesanSetup): ?>

                    <div class="empty">
                        Data jadwal belum tersedia.
                    </div>

                <?php elseif (!$jadwalMendatang): ?>

                    <div class="empty">
                        Belum ada jadwal mendatang.
                    </div>

                <?php else: ?>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Shift</th>
                                    <th>Jam</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($jadwalMendatang as $jadwal): ?>
                                    <tr>
                                        <td>
                                            <span class="table-main">
                                                <?= e(tanggalIndonesia($jadwal['tanggal'])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="table-main">
                                                <?= e($jadwal['nama_shift']) ?>
                                            </span>

                                            <?php if (!empty($jadwal['catatan'])): ?>
                                                <div class="table-sub">
                                                    <?= e($jadwal['catatan']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= e(jam($jadwal['jam_mulai'])) ?>
                                            –
                                            <?= e(jam($jadwal['jam_selesai'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>
            </section>

            <!-- 3. ABSENSI HARI INI -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">🕒 Absensi Hari Ini</h2>
                    <span class="card-meta">Toleransi 10 menit</span>
                </div>

                <?php if (!$absensiTersedia): ?>

                    <div class="alert alert-warning">
                        Tabel absensi belum tersedia atau strukturnya belum sesuai.
                        Silakan hubungi admin.
                    </div>

                <?php elseif (!$jadwalHariIni): ?>

                    <div class="empty">
                        Anda belum memiliki jadwal shift hari ini.
                    </div>

                <?php else: ?>

                    <p class="card-description">
                        Shift:
                        <strong><?= e($jadwalHariIni['nama_shift']) ?></strong>
                        (<?= e(jam($jadwalHariIni['jam_mulai'])) ?>
                        – <?= e(jam($jadwalHariIni['jam_selesai'])) ?>)
                    </p>

                    <?php if ($pesanAbsensi !== ''): ?>
                        <div class="alert alert-<?= e($jenisPesanAbsensi) ?>">
                            <?= e($pesanAbsensi) ?>
                        </div>
                    <?php endif; ?>

                    <div class="attendance-status">

                        <div class="attendance-item">
                            <span>Jam Masuk</span>
                            <strong>
                                <?= e(jam($absensiHariIni['jam_masuk'] ?? null)) ?>
                            </strong>
                        </div>

                        <div class="attendance-item">
                            <span>Jam Pulang</span>
                            <strong>
                                <?= e(jam($absensiHariIni['jam_pulang'] ?? null)) ?>
                            </strong>
                        </div>

                        <div class="attendance-item">
                            <span>Status</span>
                            <strong>
                                <?= e($absensiHariIni['status'] ?? 'Belum absen') ?>
                            </strong>
                        </div>

                        <div class="attendance-item">
                            <span>Denda Hari Ini</span>
                            <strong>
                                <?= e(rupiah($absensiHariIni['denda'] ?? 0)) ?>
                            </strong>
                        </div>

                    </div>

                    <div class="attendance-actions">

                        <form method="POST">
                            <input
                                type="hidden"
                                name="csrf_absensi"
                                value="<?= e($csrfAbsensi) ?>"
                            >

                            <input
                                type="hidden"
                                name="aksi_absensi"
                                value="masuk"
                            >

                            <button
                                type="submit"
                                class="btn"
                                <?= $statusMasuk ? 'disabled' : '' ?>
                            >
                                <?= $statusMasuk ? '✓ Sudah Masuk' : 'Absen Masuk' ?>
                            </button>
                        </form>

                        <form method="POST">
                            <input
                                type="hidden"
                                name="csrf_absensi"
                                value="<?= e($csrfAbsensi) ?>"
                            >

                            <input
                                type="hidden"
                                name="aksi_absensi"
                                value="pulang"
                            >

                            <button
                                type="submit"
                                class="btn btn-green"
                                <?= (!$statusMasuk || $statusPulang) ? 'disabled' : '' ?>
                            >
                                <?= $statusPulang ? '✓ Sudah Pulang' : 'Absen Pulang' ?>
                            </button>
                        </form>

                    </div>

                <?php endif; ?>
            </section>

            <!-- 4. RIWAYAT ABSENSI -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">📋 Riwayat Absensi</h2>
                    <span class="card-meta">10 data terakhir</span>
                </div>

                <?php if (!$absensiTersedia): ?>

                    <div class="empty">
                        Data absensi belum tersedia atau strukturnya belum sesuai.
                    </div>

                <?php elseif (!$riwayatAbsensi): ?>

                    <div class="empty">
                        Belum ada riwayat absensi.
                    </div>

                <?php else: ?>

                    <div class="table-wrap">
                        <table style="min-width: 520px;">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Shift</th>
                                    <th>Masuk / Pulang</th>
                                    <th>Status</th>
                                    <th>Denda</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($riwayatAbsensi as $riwayat): ?>
                                    <tr>
                                        <td>
                                            <?= e(tanggalIndonesia($riwayat['tanggal'])) ?>
                                        </td>

                                        <td>
                                            <?= e($riwayat['nama_shift']) ?>
                                        </td>

                                        <td>
                                            <?= e(jam($riwayat['jam_masuk'])) ?>
                                            /
                                            <?= e(jam($riwayat['jam_pulang'])) ?>
                                        </td>

                                        <td>
                                            <?= e($riwayat['status']) ?>

                                            <?php if ((int) $riwayat['menit_terlambat'] > 10): ?>
                                                <div class="table-sub">
                                                    <?= (int) $riwayat['menit_terlambat'] ?>
                                                    menit terlambat
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?= e(rupiah($riwayat['denda'])) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>
            </section>

        </div>

        <!-- KOLOM KANAN -->
        <div class="column">

            <!-- 5. PENGAJUAN CUTI / IZIN -->
            <section class="card leave-card">
                <div class="card-header">
                    <h2 class="card-title">📝 Pengajuan Cuti / Izin</h2>
                </div>

                <div class="leave-content">
                    <div class="leave-text">
                        Ajukan cuti atau izin apabila Anda tidak dapat masuk kerja.
                        Pengajuan akan diperiksa oleh admin.
                    </div>

                    <div class="leave-button">
                        <a href="pengajuan_cuti.php" class="btn">
                            Ajukan Sekarang
                        </a>
                    </div>
                </div>
            </section>

            <!-- 6. INFORMASI KARYAWAN -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">👤 Informasi Karyawan</h2>
                </div>

                <div class="profile-grid">

                    <div class="profile-item">
                        <span class="profile-label">Nama</span>
                        <strong class="profile-value">
                            <?= e($nama) ?>
                        </strong>
                    </div>

                    <div class="profile-item">
                        <span class="profile-label">Jabatan</span>
                        <strong class="profile-value">
                            <?= e($namaJabatan) ?>
                        </strong>
                    </div>

                    <div class="profile-item full">
                        <span class="profile-label">Email</span>
                        <strong class="profile-value">
                            <?= e($email !== '' ? $email : 'Belum tersedia') ?>
                        </strong>
                    </div>

                </div>

                <p class="card-description" style="margin: 13px 0 0;">
                    Jika terdapat informasi yang tidak sesuai, silakan hubungi admin.
                </p>
            </section>

            <!-- 7. DENDA -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">💸 Denda Bulan Ini</h2>
                </div>

                <div class="fine-value">
                    <?= e(rupiah($totalDendaBulan)) ?>
                </div>

                <div class="fine-caption">
                    Total denda keterlambatan bulan <?= e(date('F Y')) ?>.
                </div>
            </section>

            <!-- 8. KEAMANAN AKUN -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">🔐 Keamanan Akun</h2>
                </div>

                <p class="card-description" style="margin: 0;">
                    Jangan membagikan kata sandi kepada orang lain.
                    Jika akun mengalami kendala atau informasi kerja tidak sesuai,
                    hubungi admin <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>.
                </p>
            </section>

        </div>
    </div>

    <footer class="footer">
        © <?= date('Y') ?> <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?> · Portal Karyawan
    </footer>

</main>

</body>
</html>
