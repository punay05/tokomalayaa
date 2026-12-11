
<?php
// =====================================================
// SECURITY
// =====================================================
require_once __DIR__ . '/../config/security.php';

// =====================================================
// HANYA IZINKAN POST
// =====================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode permintaan tidak diizinkan.');
}

// =====================================================
// VALIDASI CSRF
// =====================================================
require_csrf();

// =====================================================
// HAPUS DATA SESSION
// =====================================================
$_SESSION = [];

// Hapus cookie session
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'],
            'secure'   => (bool) $params['secure'],
            'httponly' => (bool) $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]
    );
}

// Hancurkan session
session_destroy();

// =====================================================
// REDIRECT
// =====================================================
header('Location: ../index.php');
exit;
