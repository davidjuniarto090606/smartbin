<?php
/**
 * SMARTBIN IoT - Konfigurasi aplikasi
 *
 * Nilai sensitif dibaca dari file .env (tidak di-commit ke Git).
 * Salin .env.example menjadi .env lalu sesuaikan.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

/**
 * Parser .env sederhana (KEY=VALUE, mendukung tanda kutip).
 */
function load_env_file(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);

        if ($key === '') {
            continue;
        }

        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

load_env_file(BASE_PATH . '/.env');

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

define('APP_ENV', env('APP_ENV', 'local'));
define('APP_DEBUG', filter_var(env('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN));
define('APP_TIMEZONE', env('APP_TIMEZONE', 'Asia/Jakarta'));
define('APP_NAME', env('APP_NAME', 'SMARTBIN IoT'));
define('APP_URL', rtrim((string) env('APP_URL', ''), '/'));
define('APP_KEY', env('APP_KEY', 'smartbin-local-secret'));

define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env('DB_PORT', '3306'));
define('DB_NAME', env('DB_NAME', 'smartbin_db'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));

date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

ini_set('log_errors', '1');
if (!is_dir(BASE_PATH . '/storage')) {
    @mkdir(BASE_PATH . '/storage', 0775, true);
}
ini_set('error_log', BASE_PATH . '/storage/php-error.log');
