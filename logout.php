<?php
/**
 * SMARTBIN IoT - Logout (POST + CSRF)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metode tidak diizinkan. Gunakan tombol logout pada aplikasi.');
}

verify_csrf();
logout_user();

session_start();
flash('success', 'Anda telah logout.');
redirect('login.php');
