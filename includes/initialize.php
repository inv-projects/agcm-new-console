<?php
declare(strict_types=1);

// =========================
// Error / debug settings
// (Turn display_errors OFF on live server)
// =========================
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

// =========================
// Session bootstrap
// =========================
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// =========================
// Basic security headers
// =========================
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

// =========================
// DB connection
// =========================
$DB_HOST = "localhost";
$DB_USER = "agcm89_erpconsole2025";
$DB_PASS = "MvLB5jupj)J@NscV";
$DB_NAME = "agcm89_erpconsole2025";

/** @var mysqli $con */
$con = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($con->connect_error) {
    http_response_code(500);
    die("DB connection failed: " . htmlspecialchars($con->connect_error));
}
if (function_exists('mysqli_set_charset')) {
    mysqli_set_charset($con, 'utf8mb4');
}

// =========================
// Helper functions
// =========================

if (!function_exists('is_logged_in')) {
    /**
     * Check if admin user is logged in.
     * Session key: $_SESSION['admin_user']['id']
     */
    function is_logged_in(): bool
    {
        return !empty($_SESSION['admin_user']['id']);
    }
}

if (!function_exists('current_user')) {
    /**
     * Get current logged in admin user record from session.
     */
    function current_user(): ?array
    {
        return $_SESSION['admin_user'] ?? null;
    }
}

if (!function_exists('redirect')) {
    /**
     * Simple redirect helper.
     */
    function redirect(string $to): never
    {
        header("Location: $to");
        exit;
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Generate / fetch CSRF token for forms (login, masters, etc.).
     */
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }
}

if (!function_exists('verify_csrf')) {
    /**
     * Validate CSRF token from POST.
     */
    function verify_csrf(?string $t): bool
    {
        if (empty($_SESSION['csrf']) || empty($t)) {
            return false;
        }
        return hash_equals($_SESSION['csrf'], $t);
    }
}
