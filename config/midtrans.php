<?php

/**
 * KONFIGURASI MIDTRANS
 * Kredensial tidak disimpan langsung di file ini.
 */

if (!function_exists('midtrans_get_env')) {
    function midtrans_get_env(string $name, string $default = ''): string
    {
        $value = getenv($name);

        if ($value === false || trim((string) $value) === '') {
            $value = $_SERVER[$name] ?? '';
        }

        if (trim((string) $value) === '') {
            $value = $_ENV[$name] ?? '';
        }

        if (!is_string($value) && !is_numeric($value)) {
            return $default;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : $default;
    }
}

// MODE
$midtransProduction = filter_var(
    midtrans_get_env('MIDTRANS_IS_PRODUCTION', 'false'),
    FILTER_VALIDATE_BOOLEAN
);

if (!defined('MIDTRANS_IS_PRODUCTION')) {
    define('MIDTRANS_IS_PRODUCTION', $midtransProduction);
}

// CREDENTIALS
if (!defined('MIDTRANS_SERVER_KEY')) {
    define(
        'MIDTRANS_SERVER_KEY',
        midtrans_get_env('MIDTRANS_SERVER_KEY')
    );
}

if (!defined('MIDTRANS_CLIENT_KEY')) {
    define(
        'MIDTRANS_CLIENT_KEY',
        midtrans_get_env('MIDTRANS_CLIENT_KEY')
    );
}

if (!defined('MIDTRANS_SIGNATURE_KEY')) {
    define(
        'MIDTRANS_SIGNATURE_KEY',
        midtrans_get_env('MIDTRANS_SIGNATURE_KEY')
    );
}

// API URL
if (MIDTRANS_IS_PRODUCTION) {
    $apiUrl = 'https://api.midtrans.com';
    $snapUrl = 'https://app.midtrans.com/snap/v1';
} else {
    $apiUrl = 'https://api.sandbox.midtrans.com';
    $snapUrl = 'https://app.sandbox.midtrans.com/snap/v1';
}

if (!defined('MIDTRANS_API_URL')) {
    define('MIDTRANS_API_URL', $apiUrl);
}

if (!defined('MIDTRANS_SNAP_URL')) {
    define('MIDTRANS_SNAP_URL', $snapUrl);
}
