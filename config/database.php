<?php
/**
 * SMARTBIN IoT - Koneksi database (PDO singleton)
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once BASE_PATH . '/config/config.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        if (defined('SMARTBIN_API_REQUEST') && SMARTBIN_API_REQUEST) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Koneksi database gagal. Pastikan MySQL berjalan dan database smartbin_db sudah diimpor.',
                'error'   => APP_DEBUG ? $e->getMessage() : null,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(500);
        $detail = APP_DEBUG ? htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') : 'Aktifkan APP_DEBUG untuk detail.';
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Database Error</title>'
            . '<style>body{font-family:system-ui,Arial,sans-serif;background:#f4f7f5;color:#1f2937;padding:40px}'
            . '.card{max-width:720px;margin:auto;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:28px}'
            . 'h1{color:#166534;font-size:22px}code{background:#f3f4f6;padding:2px 6px;border-radius:4px}'
            . 'pre{background:#111827;color:#d1fae5;padding:16px;border-radius:10px;overflow:auto;font-size:12px}</style></head><body>'
            . '<div class="card"><h1>Database belum siap</h1>'
            . '<p>Koneksi ke database <code>' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') . '</code> gagal.</p>'
            . '<ol><li>Jalankan MySQL dari Laragon.</li>'
            . '<li>Impor <code>database/smartbin_db.sql</code> melalui phpMyAdmin atau terminal.</li>'
            . '<li>Periksa konfigurasi <code>.env</code> (DB_HOST, DB_USER, DB_PASS).</li></ol>'
            . '<pre>' . htmlspecialchars((string) $detail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>'
            . '</div></body></html>';
        exit;
    }

    return $pdo;
}
