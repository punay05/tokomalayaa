
<?php

/**
 * ==========================================
 * SECURITY CONFIGURATION - TOKO MALAYA
 * ==========================================
 */

// ==========================================
// SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    // Konfigurasi cookie sesi sebelum session_start().
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isSecure = (
        isset($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// ==========================================
// CSRF TOKEN
// ==========================================

function csrf_token(): string
{
    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

// ==========================================
// VERIFY CSRF
// ==========================================

function verify_csrf(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && !empty($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// ==========================================
// CSRF HIDDEN INPUT
// ==========================================

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') .
        '">';
}

// ==========================================
// REQUIRE CSRF
// ==========================================

function require_csrf(?string $token = null): void
{
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? null;
    }

    if (!verify_csrf($token)) {
        http_response_code(403);
        exit('Request tidak valid. Silakan muat ulang halaman dan coba lagi.');
    }
}

// ==========================================
// REGENERATE CSRF TOKEN
// ==========================================

function regenerate_csrf_token(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return $_SESSION['csrf_token'];
}

// ==========================================
// REGENERATE SESSION ID
// ==========================================

function regenerate_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    regenerate_csrf_token();
}
