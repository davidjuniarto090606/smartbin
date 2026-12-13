<?php
/**
 * SMARTBIN IoT - Bootstrap aplikasi
 * Selalu include file ini di awal setiap halaman.
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    session_name('smartbin_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '7200');

    session_start();
}

// Idle timeout 2 jam
if (is_logged_in()) {
    if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > 7200) {
        logout_user();
        if (defined('SMARTBIN_API_REQUEST') && SMARTBIN_API_REQUEST) {
            json_response(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.'], 401);
        }
        session_start();
        flash('warning', 'Sesi berakhir karena tidak ada aktivitas. Silakan login kembali.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
header_remove('X-Powered-By');
