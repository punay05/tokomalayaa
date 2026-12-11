
<?php
// ========================================
// SECURITY & DATABASE
// ========================================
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


// ========================================
// CEK LOGIN
// ========================================
if (
    !isset($_SESSION['id_user']) ||
    ($_SESSION['role'] ?? '') !== 'kasir'
) {
    header("Location: ../auth/login.php");
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Kasir';
$csrfToken = csrf_token();

// ========================================
// HELPER ESCAPE
// ========================================
function e($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Penjualan - <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" href="<?= htmlspecialchars($faviconToko, ENT_QUOTES, 'UTF-8'); ?>">

    <script src="https://unpkg.com/html5-qrcode"></script>

    <style>
        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background: #f4f7fb;
            color: #1f2937;
        }

        body.sidebar-open {
            overflow: hidden;
        }

        /* TOPBAR */

        .topbar {
            position: sticky;
            top: 0;
            z-index: 900;
            height: 72px;
            display: flex;
            align-items: center;
            background: #fff;
            border-bottom: 1px solid #e8edf3;
            padding: 0 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
        }

        .topbar-left {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .hamburger {
            width: 42px;
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e0e6ed;
            border-radius: 9px;
            background: #fff;
            color: #1f2937;
            font-size: 22px;
            cursor: pointer;
        }

        .hamburger:hover {
            background: #f4f8fc;
        }

        .topbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: #1f2937;
        }

        .topbar-logo {
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #1677d2;
            border-radius: 9px;
            overflow: hidden;
            flex-shrink: 0;
        }

        .topbar-logo img {
            width: 32px;
            height: 32px;
            object-fit: contain;
        }

        .topbar-brand-text {
            display: flex;
            flex-direction: column;
            line-height: 1.1;
        }

        .topbar-brand-text strong {
            font-size: 17px;
        }

        .topbar-brand-text span {
            margin-top: 3px;
            font-size: 11px;
            color: #7b8794;
        }

        .topbar-right {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .topbar-user {
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .topbar-avatar {
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #e8f3ff;
            color: #1677d2;
            font-size: 14px;
            font-weight: bold;
        }

        .topbar-user-info {
            display: flex;
            flex-direction: column;
        }

        .topbar-user-info strong {
            font-size: 13px;
            color: #263238;
        }

        .topbar-user-info span {
            margin-top: 2px;
            font-size: 11px;
            color: #7b8794;
        }

        /* CONTENT */

        .content {
            width: 100%;
            max-width: 1250px;
            min-height: calc(100vh - 72px);
            padding: 30px 25px 45px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
            padding: 20px 22px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
        }

        .page-header h1 {
            margin: 0 0 5px;
            font-size: 25px;
            color: #1f2937;
        }

        .page-header p {
            margin: 0;
            color: #6b7280;
            font-size: 14px;
        }

        .dashboard-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 15px;
            border-radius: 8px;
            background: #f1f7fd;
            color: #1677d2;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .dashboard-link:hover {
            background: #e5f1fc;
        }

        /* MAIN LAYOUT */

        .kasir-layout {
            display: grid;
            grid-template-columns: minmax(0,1.6fr) minmax(320px,.8fr);
            gap: 20px;
            align-items: start;
        }

        .left-column {
            display: flex;
            flex-direction: column;
            gap: 20px;
            min-width: 0;
        }

        .card {
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,.04);
            min-width: 0;
        }

        .card h3 {
            margin: 0 0 18px;
            color: #1f2937;
            font-size: 17px;
        }

        /* SEARCH */

        .search-box {
            position: relative;
        }

        .search-input {
            width: 100%;
            height: 48px;
            padding: 0 15px;
            border: 1px solid #d5dde6;
            border-radius: 8px;
            outline: none;
            background: #fff;
            color: #1f2937;
            font-size: 15px;
            transition: border-color .2s, box-shadow .2s;
        }

        .search-input::placeholder {
            color: #9aa5b1;
        }

        .search-input:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22,119,210,.10);
        }

        .hasil-pencarian {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            background: #fff;
            border: 1px solid #dfe5ec;
            border-radius: 8px;
            z-index: 200;
            max-height: 350px;
            overflow-y: auto;
            display: none;
            box-shadow: 0 10px 25px rgba(15,23,42,.10);
        }

        .hasil-item {
            padding: 13px 15px;
            border-bottom: 1px solid #edf0f3;
            cursor: pointer;
            transition: background .15s;
        }

        .hasil-item:hover {
            background: #f4f8fc;
        }

        .hasil-item:last-child {
            border-bottom: none;
        }

        .nama-barang {
            margin-bottom: 4px;
            font-weight: bold;
            color: #263238;
            font-size: 14px;
        }

        .detail-barang {
            color: #6b7280;
            font-size: 13px;
        }

        .harga-barang {
            color: #1677d2;
            font-weight: bold;
        }

        .tidak-ditemukan {
            padding: 15px;
            text-align: center;
            color: #777;
            font-size: 13px;
        }

        /* BARCODE */

        .scan-actions {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            flex-wrap: wrap;
        }

        .btn-scan {
            min-height: 42px;
            padding: 0 15px;
            border: none;
            border-radius: 8px;
            background: #1677d2;
            color: #fff;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: background .2s;
        }

        .btn-scan:hover {
            background: #125ca3;
        }

        .scan-hint {
            margin: 10px 0 0;
            color: #7b8794;
            font-size: 12px;
            line-height: 1.5;
        }

        .barcode-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 2000;
            background: rgba(15,23,42,.65);
            align-items: center;
            justify-content: center;
            padding: 15px;
        }

        .barcode-modal.show {
            display: flex;
        }

        .barcode-modal-content {
            width: 100%;
            max-width: 480px;
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 15px 40px rgba(0,0,0,.2);
        }

        .barcode-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .barcode-modal-header h3 {
            margin: 0;
            font-size: 17px;
        }

        .btn-tutup-scan {
            border: none;
            background: #fee2e2;
            color: #dc2626;
            border-radius: 7px;
            width: 34px;
            height: 34px;
            font-size: 20px;
            cursor: pointer;
        }

        #barcodeReader {
            width: 100%;
            overflow: hidden;
            border-radius: 8px;
        }

        #barcodeReader video {
            border-radius: 8px;
        }

        .scan-status {
            margin-top: 12px;
            font-size: 13px;
            color: #64748b;
            text-align: center;
            line-height: 1.5;
        }

        /* TABLE */

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th {
            background: #f5f7fa;
            color: #526173;
            font-size: 12px;
            font-weight: bold;
            padding: 12px;
            text-align: left;
            white-space: nowrap;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #edf0f3;
            font-size: 13px;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tbody tr:hover {
            background: #fafbfd;
        }

        .qty-input {
            width: 65px;
            padding: 8px;
            border: 1px solid #cfd8e3;
            border-radius: 6px;
            outline: none;
            font-size: 13px;
        }

        .qty-input:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 2px rgba(22,119,210,.08);
        }

        .btn-hapus {
            width: 32px;
            height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 6px;
            background: #fee2e2;
            color: #dc3545;
            font-size: 18px;
            cursor: pointer;
        }

        .btn-hapus:hover {
            background: #fecaca;
        }

        .empty-cart {
            padding: 30px 15px !important;
            text-align: center;
            color: #8a96a3;
        }

        /* TOTAL */

        .total-box {
            margin-top: 18px;
            padding-top: 18px;
            border-top: 2px solid #edf0f3;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            font-size: 21px;
            font-weight: bold;
            color: #1f2937;
        }

        .total-box span:last-child {
            color: #1677d2;
            white-space: nowrap;
        }

        /* PAYMENT */

        .payment-group {
            margin-bottom: 16px;
        }

        .payment-group:last-of-type {
            margin-bottom: 0;
        }

        .payment label {
            display: block;
            margin-bottom: 7px;
            color: #374151;
            font-size: 13px;
            font-weight: bold;
        }

        .payment input {
            width: 100%;
            height: 46px;
            padding: 0 13px;
            border: 1px solid #d5dde6;
            border-radius: 8px;
            background: #fff;
            color: #1f2937;
            font-size: 16px;
            outline: none;
        }

        .payment input:focus {
            border-color: #1677d2;
            box-shadow: 0 0 0 3px rgba(22,119,210,.10);
        }

        .payment input[readonly] {
            background: #f7f9fb;
            color: #526173;
        }

        .payment input.kembalian {
            background: #f0fdf4;
            border-color: #bbf7d0;
            color: #15803d;
        }

        .btn-cetak {
            width: 100%;
            min-height: 48px;
            margin-top: 17px;
            border: none;
            border-radius: 8px;
            background: #1677d2;
            color: #fff;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            transition: background .2s, transform .1s;
        }

        .btn-cetak:hover {
            background: #1267b8;
        }

        .btn-cetak:active {
            transform: translateY(1px);
        }

        .btn-cetak:disabled {
            opacity: .6;
            cursor: not-allowed;
        }

        /* RECEIPT */

        .struk-preview {
            width: 100%;
            max-width: 350px;
            margin: 10px auto 0;
            background: #fff;
            border: 1px dashed #b8c1ca;
            border-radius: 6px;
            padding: 20px;
            font-family: "Courier New", monospace;
            font-size: 13px;
            color: #1f2937;
        }

        .struk-header {
            text-align: center;
            margin-bottom: 15px;
        }

        .struk-header h2 {
            margin: 0;
            font-size: 20px;
        }

        .struk-header p {
            margin: 3px 0;
        }

        .garis {
            border-top: 1px dashed #333;
            margin: 10px 0;
        }

        .struk-item {
            margin-bottom: 8px;
        }

        .struk-item-name {
            font-weight: bold;
            word-break: break-word;
        }

        .struk-item-detail {
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .struk-total {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            font-weight: bold;
            margin: 5px 0;
        }

        .struk-footer {
            text-align: center;
            margin-top: 15px;
        }

        .struk-footer p {
            margin: 3px 0;
        }

        /* RESPONSIVE */

        @media (max-width: 1050px) {
            .kasir-layout {
                grid-template-columns: 1fr;
            }

            .struk-preview {
                max-width: 400px;
            }
        }

        @media (max-width: 700px) {
            .topbar {
                padding: 0 15px;
            }

            .topbar-brand-text span,
            .topbar-user-info {
                display: none;
            }

            .content {
                padding: 22px 15px 35px;
            }

            .page-header {
                align-items: flex-start;
                padding: 17px;
                flex-direction: column;
            }

            .dashboard-link {
                width: 100%;
            }

            .card {
                padding: 16px;
            }
        }

        @media (max-width: 480px) {
            .topbar {
                height: 64px;
            }

            .topbar-logo {
                width: 35px;
                height: 35px;
            }

            .topbar-logo img {
                width: 29px;
                height: 29px;
            }

            .topbar-brand-text strong {
                font-size: 15px;
            }

            .hamburger {
                width: 39px;
                height: 39px;
                font-size: 20px;
            }

            .content {
                min-height: calc(100vh - 64px);
                padding: 22px 15px 35px;
            }

            .page-header h1 {
                font-size: 21px;
            }

            .page-header p {
                font-size: 13px;
            }

            .card h3 {
                font-size: 16px;
            }

            .total-box {
                font-size: 18px;
            }

            .struk-preview {
                padding: 15px;
                font-size: 12px;
            }

            .kasir-sidebar {
                width: min(280px,86vw);
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<!-- TOPBAR -->

<header class="topbar">

    <div class="topbar-left">

        <button
            type="button"
            class="hamburger"
            onclick="toggleSidebar()"
            aria-label="Buka menu"
            title="Menu"
        >
            ☰
        </button>

        <a href="dashboard.php" class="topbar-brand">

            <div class="topbar-logo">
                <img
                    src="<?= htmlspecialchars($logoToko, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="Logo <?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>

            <div class="topbar-brand-text">
                <strong><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></strong>
                <span>Panel Kasir</span>
            </div>

        </a>

    </div>

    <div class="topbar-right">

        <div class="topbar-user">

            <div class="topbar-avatar">
                <?= e(strtoupper(substr($nama_user, 0, 1))) ?>
            </div>

            <div class="topbar-user-info">
                <strong><?= e($nama_user) ?></strong>
                <span>Kasir</span>
            </div>

        </div>

    </div>

</header>


<!-- CONTENT -->

<main class="content">

    <div class="page-header">

        <div>
            <h1>Transaksi Penjualan</h1>

            <p>
                Kelola transaksi penjualan pelanggan melalui kasir.
            </p>
        </div>

        <div class="page-header-right">
            <a href="dashboard.php" class="dashboard-link">
                ← Dashboard
            </a>
        </div>

    </div>


    <div class="kasir-layout">

        <div class="left-column">

            <!-- CARI BARANG -->

            <div class="card">

                <h3>Cari Barang</h3>

                <div class="search-box">

                    <input
                        type="text"
                        id="cariBarang"
                        class="search-input"
                        placeholder="Ketik nama, kode, atau scan barcode..."
                        autocomplete="off"
                        autofocus
                    >

                    <div
                        id="hasilPencarian"
                        class="hasil-pencarian"
                    ></div>

                </div>

                <div class="scan-actions">

                    <button
                        type="button"
                        class="btn-scan"
                        onclick="bukaScanner()"
                    >
                        ▦ Scan Barcode dengan Kamera
                    </button>

                </div>

                <p class="scan-hint">
                    Scanner USB: arahkan scanner ke barcode produk.
                    Produk otomatis masuk ke keranjang setelah scanner mengirim Enter.
                </p>

            </div>


            <!-- DAFTAR BELANJA -->

            <div class="card">

                <h3>Daftar Belanja</h3>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Barang</th>
                                <th>Harga</th>
                                <th>Qty</th>
                                <th>Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody id="tabelBarang">

                            <tr>
                                <td colspan="6" class="empty-cart">
                                    Belum ada barang
                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

                <div class="total-box">
                    <span>TOTAL</span>
                    <span id="total">Rp 0</span>
                </div>

            </div>


            <!-- PEMBAYARAN -->

            <div class="card payment">

                <h3>Pembayaran</h3>

                <div class="payment-group">
                    <label for="totalBayar">Total Belanja</label>

                    <input
                        type="text"
                        id="totalBayar"
                        value="Rp 0"
                        readonly
                    >
                </div>

                <div class="payment-group">
                    <label for="bayar">Uang Dibayar</label>

                    <input
                        type="number"
                        id="bayar"
                        placeholder="Masukkan uang pelanggan"
                        min="0"
                        step="1"
                        oninput="hitungKembalian()"
                    >
                </div>

                <div class="payment-group">
                    <label for="kembalian">Kembalian</label>

                    <input
                        type="text"
                        id="kembalian"
                        value="Rp 0"
                        readonly
                        class="kembalian"
                    >
                </div>

                <button
                    type="button"
                    class="btn-cetak"
                    id="btnCetak"
                    onclick="cetakStruk()"
                >
                    Cetak Struk
                </button>

            </div>

        </div>


        <!-- PREVIEW STRUK -->

        <div class="card">

            <h3>Preview Struk</h3>

            <div id="strukPreview" class="struk-preview">

                <div class="struk-header">
                    <h2><?= htmlspecialchars($namaToko, ENT_QUOTES, 'UTF-8'); ?></h2>
                    <p>TOKO SEMBAKO</p>
                    <p>Selamat Berbelanja</p>
                </div>

                <div class="garis"></div>

                <div>
                    Kasir: <?= e($nama_user) ?>
                </div>

                <div>
                    <?= date('d/m/Y H:i') ?>
                </div>

                <div class="garis"></div>

                <div id="strukItems">
                    <div style="text-align:center;">
                        Belum ada barang
                    </div>
                </div>

                <div class="garis"></div>

                <div class="struk-total">
                    <span>TOTAL</span>
                    <span id="strukTotal">Rp 0</span>
                </div>

                <div class="struk-total">
                    <span>BAYAR</span>
                    <span id="strukBayar">Rp 0</span>
                </div>

                <div class="struk-total">
                    <span>KEMBALI</span>
                    <span id="strukKembalian">Rp 0</span>
                </div>

                <div class="garis"></div>

                <div class="struk-footer">
                    <p>TERIMA KASIH</p>
                    <p>Selamat Berbelanja</p>
                </div>

            </div>

        </div>

    </div>

</main>


<!-- MODAL SCANNER -->

<div class="barcode-modal" id="barcodeModal">

    <div class="barcode-modal-content">

        <div class="barcode-modal-header">

            <h3>Scan Barcode Produk</h3>

            <button
                type="button"
                class="btn-tutup-scan"
                onclick="tutupScanner()"
                aria-label="Tutup scanner"
            >
                ×
            </button>

        </div>

        <div id="barcodeReader"></div>

        <div class="scan-status" id="scanStatus">
            Menyiapkan kamera...
        </div>

    </div>

</div>


<script>

// ========================================
// TOKEN CSRF
// ========================================
const CSRF_TOKEN = <?= json_encode(
    $csrfToken,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;


// ========================================
// VARIABEL
// ========================================
let keranjang = [];

let timerPencarian = null;

let html5QrCode = null;

let scannerAktif = false;

let sedangMemprosesScan = false;

let transaksiSedangDisimpan = false;

let requestPencarian = null;


// ========================================
// FORMAT RUPIAH
// ========================================
function formatRupiah(angka) {

    const nilai = Number(angka);

    if (!Number.isFinite(nilai)) {
        return 'Rp 0';
    }

    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0
    }).format(nilai);

}


// ========================================
// ELEMEN INPUT
// ========================================
const inputCari = document.getElementById('cariBarang');

const hasilPencarian = document.getElementById('hasilPencarian');


// ========================================
// VALIDASI DATA PRODUK
// ========================================
function validasiBarang(barang) {

    if (!barang || typeof barang !== 'object') {
        return false;
    }

    const id = Number(barang.id_barang);

    const harga = Number(barang.harga_jual);

    if (
        !Number.isSafeInteger(id) ||
        id <= 0 ||
        !Number.isFinite(harga) ||
        harga < 0
    ) {
        return false;
    }

    if (
        typeof barang.nama_barang !== 'string' ||
        barang.nama_barang.trim() === ''
    ) {
        return false;
    }

    return true;

}


// ========================================
// INPUT PENCARIAN MANUAL
// ========================================
inputCari.addEventListener('input', function() {

    const keyword = this.value.trim();

    clearTimeout(timerPencarian);

    if (requestPencarian) {
        requestPencarian.abort();
        requestPencarian = null;
    }

    if (keyword.length === 0) {
        tutupHasil();
        return;
    }

    timerPencarian = setTimeout(function() {
        cariBarang(keyword);
    }, 250);

});


// ========================================
// CARI BARANG
// ========================================
async function cariBarang(keyword) {

    const controller = new AbortController();

    requestPencarian = controller;

    try {

        const response = await fetch(
            'cari_barang.php?q=' + encodeURIComponent(keyword),
            {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
                headers: {
                    'Accept': 'application/json'
                }
            }
        );

        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }

        const data = await response.json();

        if (inputCari.value.trim() !== keyword) {
            return;
        }

        hasilPencarian.innerHTML = '';

        if (
            !data.success ||
            !Array.isArray(data.barang) ||
            data.barang.length === 0
        ) {

            hasilPencarian.innerHTML = `
                <div class="tidak-ditemukan">
                    Barang tidak ditemukan
                </div>
            `;

            hasilPencarian.style.display = 'block';

            return;

        }

        data.barang.forEach(barang => {

            if (!validasiBarang(barang)) {
                return;
            }

            const div = document.createElement('div');

            div.className = 'hasil-item';

            const nama = document.createElement('div');

            nama.className = 'nama-barang';

            nama.textContent = barang.nama_barang;

            const detail = document.createElement('div');

            detail.className = 'detail-barang';

            const harga = document.createElement('span');

            harga.className = 'harga-barang';

            harga.textContent = formatRupiah(barang.harga_jual);

            detail.appendChild(harga);

            detail.appendChild(
                document.createTextNode(
                    ' / ' + (barang.satuan || '')
                )
            );

            div.appendChild(nama);

            div.appendChild(detail);

            div.addEventListener('click', function() {
                tambahKeKeranjang(barang);
            });

            hasilPencarian.appendChild(div);

        });

        if (hasilPencarian.children.length === 0) {

            hasilPencarian.innerHTML = `
                <div class="tidak-ditemukan">
                    Barang tidak ditemukan
                </div>
            `;

        }

        hasilPencarian.style.display = 'block';

    } catch (error) {

        if (error.name !== 'AbortError') {
            console.error('Error pencarian:', error);
        }

    } finally {

        if (requestPencarian === controller) {
            requestPencarian = null;
        }

    }

}


// ========================================
// TAMBAH KE KERANJANG
// ========================================
function tambahKeKeranjang(barang) {

    if (!validasiBarang(barang)) {
        alert('Data barang tidak valid.');
        return;
    }

    const idBarang = Number(barang.id_barang);

    const index = keranjang.findIndex(
        item => Number(item.id_barang) === idBarang
    );

    if (index >= 0) {

        if (keranjang[index].jumlah >= 999999) {
            alert('Jumlah barang sudah mencapai batas.');
            return;
        }

        keranjang[index].jumlah++;

    } else {

        keranjang.push({

            id_barang: idBarang,

            kode_barang: String(barang.kode_barang || ''),

            barcode: String(barang.barcode || ''),

            nama_barang: String(barang.nama_barang),

            harga_jual: Number(barang.harga_jual),

            satuan: String(barang.satuan || ''),

            jumlah: 1

        });

    }

    renderKeranjang();

    inputCari.value = '';

    tutupHasil();

    inputCari.focus();

}


// ========================================
// RENDER KERANJANG
// ========================================
function renderKeranjang() {

    const tbody = document.getElementById('tabelBarang');

    tbody.innerHTML = '';

    if (keranjang.length === 0) {

        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="empty-cart">
                    Belum ada barang
                </td>
            </tr>
        `;

        updateTotal();

        return;

    }

    keranjang.forEach((item, index) => {

        const subtotal = item.harga_jual * item.jumlah;

        const row = document.createElement('tr');

        row.innerHTML = `
            <td>${index + 1}</td>

            <td>
                <strong>${escapeHtml(item.nama_barang)}</strong>
            </td>

            <td>${formatRupiah(item.harga_jual)}</td>

            <td>
                <input
                    type="number"
                    min="1"
                    max="999999"
                    step="1"
                    class="qty-input"
                    value="${item.jumlah}"
                    aria-label="Jumlah barang"
                >
            </td>

            <td>${formatRupiah(subtotal)}</td>

            <td>
                <button
                    type="button"
                    class="btn-hapus"
                    aria-label="Hapus barang"
                >
                    ×
                </button>
            </td>
        `;

        const qtyInput = row.querySelector('.qty-input');

        qtyInput.addEventListener('change', function() {
            ubahQty(index, this.value);
        });

        qtyInput.addEventListener('keydown', function(event) {

            if (event.key === 'Enter') {
                event.preventDefault();
                this.blur();
            }

        });

        const btnHapus = row.querySelector('.btn-hapus');

        btnHapus.addEventListener('click', function() {
            hapusBarang(index);
        });

        tbody.appendChild(row);

    });

    updateTotal();

}


// ========================================
// UBAH QTY
// ========================================
function ubahQty(index, jumlah) {

    jumlah = Number(jumlah);

    if (
        !Number.isSafeInteger(jumlah) ||
        jumlah < 1 ||
        jumlah > 999999
    ) {
        jumlah = 1;
    }

    if (!keranjang[index]) {
        return;
    }

    keranjang[index].jumlah = jumlah;

    renderKeranjang();

}


// ========================================
// HAPUS BARANG
// ========================================
function hapusBarang(index) {

    if (!keranjang[index]) {
        return;
    }

    keranjang.splice(index, 1);

    renderKeranjang();

    inputCari.focus();

}


// ========================================
// HITUNG TOTAL
// ========================================
function hitungTotal() {

    let total = 0;

    keranjang.forEach(item => {

        total += item.harga_jual * item.jumlah;

    });

    return total;

}


// ========================================
// UPDATE TOTAL
// ========================================
function updateTotal() {

    const total = hitungTotal();

    document.getElementById('total').innerText =
        formatRupiah(total);

    document.getElementById('totalBayar').value =
        formatRupiah(total);

    hitungKembalian();

    updateStruk();

}


// ========================================
// HITUNG KEMBALIAN
// ========================================
function hitungKembalian() {

    const total = hitungTotal();

    const bayar = Number(
        document.getElementById('bayar').value
    ) || 0;

    const kembalian = Math.max(bayar - total, 0);

    document.getElementById('kembalian').value =
        formatRupiah(kembalian);

    updateStruk();

}


// ========================================
// UPDATE PREVIEW STRUK
// ========================================
function updateStruk() {

    const container = document.getElementById('strukItems');

    container.innerHTML = '';

    if (keranjang.length === 0) {

        const empty = document.createElement('div');

        empty.style.textAlign = 'center';

        empty.textContent = 'Belum ada barang';

        container.appendChild(empty);

    } else {

        keranjang.forEach(item => {

            const subtotal = item.harga_jual * item.jumlah;

            const div = document.createElement('div');

            div.className = 'struk-item';

            const nama = document.createElement('div');

            nama.className = 'struk-item-name';

            nama.textContent = item.nama_barang;

            const detail = document.createElement('div');

            detail.className = 'struk-item-detail';

            const kiri = document.createElement('span');

            kiri.textContent =
                item.jumlah + ' x ' + formatRupiah(item.harga_jual);

            const kanan = document.createElement('span');

            kanan.textContent = formatRupiah(subtotal);

            detail.appendChild(kiri);

            detail.appendChild(kanan);

            div.appendChild(nama);

            div.appendChild(detail);

            container.appendChild(div);

        });

    }

    const total = hitungTotal();

    const bayar = Number(
        document.getElementById('bayar').value
    ) || 0;

    const kembalian = Math.max(bayar - total, 0);

    document.getElementById('strukTotal').innerText =
        formatRupiah(total);

    document.getElementById('strukBayar').innerText =
        formatRupiah(bayar);

    document.getElementById('strukKembalian').innerText =
        formatRupiah(kembalian);

}


// ========================================
// CETAK STRUK DAN SIMPAN TRANSAKSI
// ========================================
async function cetakStruk() {

    if (transaksiSedangDisimpan) {
        return;
    }

    if (keranjang.length === 0) {

        alert('Belum ada barang.');

        inputCari.focus();

        return;

    }

    const total = hitungTotal();

    const bayarInput = document.getElementById('bayar');

    const bayar = Number(bayarInput.value);

    if (
        !Number.isSafeInteger(bayar) ||
        bayar < 0
    ) {

        alert('Masukkan nominal pembayaran yang valid.');

        bayarInput.focus();

        return;

    }

    if (bayar < total) {

        alert('Uang pembayaran kurang.');

        bayarInput.focus();

        return;

    }

    if (!Number.isSafeInteger(total) || total <= 0) {

        alert('Total transaksi tidak valid.');

        return;

    }

    // Salin data keranjang agar tidak berubah selama request.
    const itemsTransaksi = keranjang.map(item => ({
        id_barang: Number(item.id_barang),
        jumlah: Number(item.jumlah)
    }));

    for (const item of itemsTransaksi) {

        if (
            !Number.isSafeInteger(item.id_barang) ||
            item.id_barang <= 0 ||
            !Number.isSafeInteger(item.jumlah) ||
            item.jumlah <= 0
        ) {

            alert('Data barang dalam keranjang tidak valid.');

            return;

        }

    }

    const printWindow = window.open(
        '',
        '_blank',
        'width=450,height=700'
    );

    if (!printWindow) {

        alert(
            'Popup diblokir browser. ' +
            'Silakan izinkan popup untuk halaman ini.'
        );

        return;

    }

    transaksiSedangDisimpan = true;

    const tombolCetak = document.getElementById('btnCetak');

    tombolCetak.disabled = true;

    tombolCetak.innerText = 'Menyimpan Transaksi...';

    try {

        const response = await fetch(
            'simpan_penjualan.php',
            {

                method: 'POST',

                credentials: 'same-origin',

                cache: 'no-store',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },

                body: JSON.stringify({

                    items: itemsTransaksi,

                    bayar: bayar,

                    csrf_token: CSRF_TOKEN

                })

            }
        );

        let result;

        try {

            result = await response.json();

        } catch (jsonError) {

            throw new Error(
                'Respons server tidak valid. Periksa file simpan_penjualan.php.'
            );

        }

        if (!response.ok) {

            throw new Error(
                result.message || 'Permintaan transaksi gagal.'
            );

        }

        if (
            !result ||
            result.success !== true ||
            !result.id_penjualan
        ) {

            throw new Error(
                result.message || 'Transaksi gagal disimpan.'
            );

        }

        const idPenjualan = Number(result.id_penjualan);

        if (
            !Number.isSafeInteger(idPenjualan) ||
            idPenjualan <= 0
        ) {

            throw new Error('ID transaksi yang diterima tidak valid.');

        }

        // Transaksi berhasil disimpan.
        printWindow.location.href =
            'cetak_struk.php?id=' + encodeURIComponent(idPenjualan);

        keranjang = [];

        bayarInput.value = '';

        renderKeranjang();

        inputCari.focus();

    } catch (error) {

        if (printWindow && !printWindow.closed) {
            printWindow.close();
        }

        console.error('Transaksi:', error);

        alert(
            error.message ||
            'Terjadi kesalahan saat menyimpan transaksi.'
        );

    } finally {

        transaksiSedangDisimpan = false;

        tombolCetak.disabled = false;

        tombolCetak.innerText = 'Cetak Struk';

    }

}


// ========================================
// TUTUP HASIL PENCARIAN
// ========================================
function tutupHasil() {

    hasilPencarian.style.display = 'none';

}


// ========================================
// ESCAPE HTML
// ========================================
function escapeHtml(text) {

    const div = document.createElement('div');

    div.textContent = text ?? '';

    return div.innerHTML;

}


// ========================================
// SCAN BARCODE USB
// ========================================
inputCari.addEventListener('keydown', async function(event) {

    if (event.key === 'Enter') {

        event.preventDefault();

        clearTimeout(timerPencarian);

        const kode = this.value.trim();

        if (!kode) {
            return;
        }

        if (requestPencarian) {
            requestPencarian.abort();
            requestPencarian = null;
        }

        tutupHasil();

        await prosesBarcode(kode);

    }

});


// ========================================
// PROSES BARCODE
// ========================================
async function prosesBarcode(kode) {

    try {

        const response = await fetch(
            'cari_barang.php?q=' + encodeURIComponent(kode),
            {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json'
                }
            }
        );

        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }

        const data = await response.json();

        if (
            !data.success ||
            !Array.isArray(data.barang)
        ) {

            alert(data.message || 'Produk tidak ditemukan.');

            return false;

        }

        const barcodeDicari = String(kode).trim();

        const barang = data.barang.find(item => {

            return (
                String(item.barcode || '').trim() === barcodeDicari
            );

        });

        if (!barang) {

            inputCari.value = kode;

            await cariBarang(kode);

            alert(
                'Barcode tidak ditemukan. ' +
                'Silakan periksa barcode atau pilih produk dari pencarian.'
            );

            return false;

        }

        if (!validasiBarang(barang)) {

            alert('Data produk tidak valid.');

            return false;

        }

        tambahKeKeranjang(barang);

        return true;

    } catch (error) {

        console.error('Error proses barcode:', error);

        alert(
            'Terjadi kesalahan saat membaca barcode.'
        );

        return false;

    }

}


// ========================================
// BUKA SCANNER KAMERA
// ========================================
async function bukaScanner() {

    if (typeof Html5Qrcode === 'undefined') {

        alert(
            'Library scanner belum berhasil dimuat. ' +
            'Periksa koneksi internet terlebih dahulu.'
        );

        return;

    }

    if (scannerAktif) {
        return;
    }

    document.getElementById('barcodeModal')
        .classList.add('show');

    document.getElementById('scanStatus').innerText =
        'Meminta akses kamera...';

    try {

        html5QrCode = new Html5Qrcode('barcodeReader');

        scannerAktif = true;

        await html5QrCode.start(

            { facingMode: 'environment' },

            {
                fps: 10,

                qrbox: {
                    width: 250,
                    height: 130
                }
            },

            async function(decodedText) {

                if (sedangMemprosesScan) {
                    return;
                }

                sedangMemprosesScan = true;

                document.getElementById('scanStatus')
                    .innerText = 'Barcode terbaca.';

                try {

                    await hentikanKamera();

                    document.getElementById('barcodeModal')
                        .classList.remove('show');

                    inputCari.value = decodedText;

                    await prosesBarcode(decodedText);

                } finally {

                    sedangMemprosesScan = false;

                    inputCari.focus();

                }

            },

            function() {
                // Abaikan frame yang belum menemukan barcode.
            }

        );

        document.getElementById('scanStatus')
            .innerText = 'Arahkan kamera ke barcode produk.';

    } catch (error) {

        console.error('Kamera gagal:', error);

        try {
            await hentikanKamera();
        } catch (e) {}

        document.getElementById('scanStatus')
            .innerText = 'Kamera gagal dibuka. Periksa izin kamera.';

        alert(
            'Kamera tidak dapat dibuka. ' +
            'Pastikan izin kamera sudah diberikan dan halaman dibuka melalui localhost atau HTTPS.'
        );

    }

}


// ========================================
// HENTIKAN KAMERA
// ========================================
async function hentikanKamera() {

    if (html5QrCode && scannerAktif) {

        try {

            await html5QrCode.stop();

        } catch (error) {

            console.error(
                'Gagal menghentikan kamera:',
                error
            );

        }

        try {

            await html5QrCode.clear();

        } catch (error) {

            console.error(
                'Gagal membersihkan scanner:',
                error
            );

        }

    }

    scannerAktif = false;

    html5QrCode = null;

}


// ========================================
// TUTUP MODAL SCANNER
// ========================================
async function tutupScanner() {

    await hentikanKamera();

    document.getElementById('barcodeModal')
        .classList.remove('show');

    sedangMemprosesScan = false;

    inputCari.focus();

}


// ========================================
// KLIK DI LUAR PENCARIAN
// ========================================
document.addEventListener('click', function(event) {

    const searchBox = document.querySelector('.search-box');

    if (
        searchBox &&
        !searchBox.contains(event.target)
    ) {

        tutupHasil();

    }

});


// ========================================
// ESCAPE KEY
// ========================================
document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        tutupHasil();

        if (
            document.getElementById('barcodeModal')
                .classList.contains('show')
        ) {

            tutupScanner();

        }

    }

});


// ========================================
// INISIALISASI
// ========================================
renderKeranjang();

</script>

</body>
</html>
