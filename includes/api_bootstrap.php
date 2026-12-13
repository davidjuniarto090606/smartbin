<?php
/**
 * SMARTBIN IoT - Bootstrap khusus REST API
 */

declare(strict_types=1);

define('SMARTBIN_API_REQUEST', true);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once BASE_PATH . '/includes/analytics.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('Access-Control-Allow-Origin: same-origin');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, X-CSRF-Token');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function require_method(string $method): void
{
    $current = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($current !== strtoupper($method)) {
        header('Allow: ' . strtoupper($method));
        json_response([
            'success' => false,
            'message' => 'Metode tidak diizinkan. Gunakan ' . strtoupper($method) . '.',
        ], 405);
    }
}
