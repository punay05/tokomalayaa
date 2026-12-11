
<?php
/**
 * =========================================================
 * PENGATURAN TOKO - CENTRAL CONFIGURATION
 * =========================================================
 *
 * Fungsi:
 * - Mengambil identitas dan informasi toko dari database.
 * - Menyediakan nilai default jika data belum tersedia.
 * - Menggunakan cache agar query hanya dilakukan sekali
 *   dalam satu request.
 *
 * Cara penggunaan:
 * require_once __DIR__ . '/../config/database.php';
 * require_once __DIR__ . '/../config/pengaturan_toko.php';
 *
 * $pengaturanToko = ambilPengaturanToko($conn);
 */

// =========================================================
// DEFAULT PENGATURAN TOKO
// =========================================================

function defaultPengaturanToko(): array
{
    return [
        'id'         => 0,
        'nama_toko'  => 'Toko Malaya',
        'tagline'    => '',
        'deskripsi'  => '',
        'logo'       => '',
        'favicon'    => '',
        'email'      => '',
        'telepon'    => '',
        'whatsapp'   => '',
        'alamat'     => '',
        'updated_at' => null
    ];
}

// =========================================================
// AMBIL PENGATURAN TOKO
// =========================================================

function ambilPengaturanToko(mysqli $conn): array
{
    static $cache = null;

    // Gunakan hasil sebelumnya jika sudah pernah diambil.
    if ($cache !== null) {
        return $cache;
    }

    $cache = defaultPengaturanToko();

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
                alamat,
                updated_at
            FROM pengaturan_toko
            ORDER BY id ASC
            LIMIT 1
        ";

        $result = mysqli_query($conn, $sql);

        if (!$result) {
            throw new RuntimeException(
                'Gagal mengambil pengaturan toko.'
            );
        }

        $data = mysqli_fetch_assoc($result);

        if ($data) {
            $cache = array_merge($cache, $data);

            // Pastikan nama toko tidak kosong.
            if (trim((string) $cache['nama_toko']) === '') {
                $cache['nama_toko'] = 'Toko Malaya';
            }
        }

        mysqli_free_result($result);

    } catch (Throwable $e) {
        // Detail error hanya masuk ke log server.
        // Jangan tampilkan informasi database kepada pengunjung.
        error_log(
            '[Pengaturan Toko] ' . $e->getMessage()
        );
    }

    return $cache;
}
