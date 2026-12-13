<?php
/**
 * SMARTBIN IoT - Helper functions
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

/* ---------------------------------------------------------------------
 * Output / URL helpers
 * ------------------------------------------------------------------- */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    if (APP_URL !== '') {
        return APP_URL . ($path !== '' ? '/' . $path : '');
    }
    return $path;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        json_response([
            'success' => false,
            'message' => 'Body request harus berupa JSON yang valid.',
        ], 400);
    }

    return $decoded;
}

/* ---------------------------------------------------------------------
 * Formatting
 * ------------------------------------------------------------------- */

function format_kg(float|string|null $value, int $decimals = 2): string
{
    $value = (float) $value;
    if ($value >= 1) {
        return number_format($value, $decimals, ',', '.') . ' kg';
    }
    return number_format($value * 1000, 0, ',', '.') . ' gram';
}

function format_number(float|string|null $value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, ',', '.');
}

function format_rupiah(float|string|null $value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return '-';
    }

    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];

    return date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y, H:i', $ts);
}

function format_date(?string $value): string
{
    if (!$value) {
        return '-';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return '-';
    }
    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    return date('d', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function time_ago(?string $value): string
{
    if (!$value) {
        return 'Belum pernah';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return 'Belum pernah';
    }

    $diff = time() - $ts;
    if ($diff < 0) {
        return 'Baru saja';
    }
    if ($diff < 60) {
        return $diff . ' detik lalu';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' jam lalu';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . ' hari lalu';
    }
    return format_date($value);
}

/* ---------------------------------------------------------------------
 * Settings & domain
 * ------------------------------------------------------------------- */

function settings_all(): array
{
    if (isset($GLOBALS['__settings_cache'])) {
        return $GLOBALS['__settings_cache'];
    }

    $cache = [];
    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        foreach ($rows as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        $cache = [];
    }

    $GLOBALS['__settings_cache'] = $cache;
    return $cache;
}

function get_setting(string $key, ?string $default = null): ?string
{
    $all = settings_all();
    return array_key_exists($key, $all) && $all[$key] !== null ? (string) $all[$key] : $default;
}

function set_setting(string $key, ?string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO system_settings (setting_key, setting_value)
         VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([':k' => $key, ':v' => $value]);

    clear_settings_cache();
}

function clear_settings_cache(): void
{
    unset($GLOBALS['__settings_cache']);
}

function is_demo_mode(): bool
{
    return get_setting('demo_mode', '0') === '1';
}

function current_source(): string
{
    return is_demo_mode() ? 'demo' : 'device';
}

function full_threshold(): float
{
    return (float) get_setting('full_threshold', '90');
}

function offline_timeout(): int
{
    return max(30, (int) get_setting('offline_timeout', '120'));
}

function get_containers(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    $rows = db()->query('SELECT * FROM containers ORDER BY id ASC')->fetchAll();
    foreach ($rows as $row) {
        $cache[(int) $row['id']] = $row;
    }
    return $cache;
}

function get_container(int $id): ?array
{
    return get_containers()[$id] ?? null;
}

function get_container_statuses(string $source): array
{
    $stmt = db()->prepare(
        'SELECT cs.*, c.code, c.name, c.category_type, c.color, c.description
         FROM container_status cs
         JOIN containers c ON c.id = cs.container_id
         WHERE cs.source = :src
         ORDER BY cs.container_id ASC'
    );
    $stmt->execute([':src' => $source]);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $result[(int) $row['container_id']] = $row;
    }
    return $result;
}

function compute_fill(float $weight, float $capacity): array
{
    $capacity = $capacity > 0 ? $capacity : 10.0;
    $percent = ($weight / $capacity) * 100;
    $percent = max(0, min(100, $percent));

    return [
        'fill_percentage' => round($percent, 2),
        'is_full'         => $percent >= full_threshold() ? 1 : 0,
    ];
}

function sync_container_status(int $containerId, string $source, float $weight, ?float $capacity = null): void
{
    $weight = max(0, $weight);
    $capacity = $capacity ?? (float) (get_container($containerId)['capacity_kg'] ?? 10);
    $fill = compute_fill($weight, $capacity);

    $stmt = db()->prepare(
        'INSERT INTO container_status
            (container_id, source, current_weight_kg, capacity_kg, fill_percentage, is_full, last_updated)
         VALUES (:cid, :src, :w, :cap, :fill, :full, NOW())
         ON DUPLICATE KEY UPDATE
            current_weight_kg = VALUES(current_weight_kg),
            capacity_kg      = VALUES(capacity_kg),
            fill_percentage  = VALUES(fill_percentage),
            is_full          = VALUES(is_full),
            last_updated     = VALUES(last_updated)'
    );
    $stmt->execute([
        ':cid'  => $containerId,
        ':src'  => $source,
        ':w'    => round($weight, 3),
        ':cap'  => $capacity,
        ':fill' => $fill['fill_percentage'],
        ':full' => $fill['is_full'],
    ]);
}

function get_categories(bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM waste_categories';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY container_id ASC, material_name ASC';

    $result = [];
    foreach (db()->query($sql)->fetchAll() as $row) {
        $result[] = $row;
    }
    return $result;
}

function find_category_by_material(string $material): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM waste_categories WHERE LOWER(material_name) = LOWER(:m) AND is_active = 1 LIMIT 1'
    );
    $stmt->execute([':m' => trim($material)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_category_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM waste_categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_device_status(): ?array
{
    $deviceId = get_setting('device_id', 'SMARTBIN-ESP32-01');
    $stmt = db()->prepare('SELECT * FROM device_status WHERE device_id = :id LIMIT 1');
    $stmt->execute([':id' => $deviceId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    $online = false;
    if (!empty($row['is_online']) && !empty($row['last_seen'])) {
        $online = (time() - strtotime($row['last_seen'])) <= offline_timeout();
    }

    $row['is_online'] = $online ? 1 : 0;
    $row['last_seen_ago'] = time_ago($row['last_seen']);
    return $row;
}

function mark_device_seen(array $payload = []): void
{
    $deviceId = trim((string) ($payload['device_id'] ?? get_setting('device_id', 'SMARTBIN-ESP32-01')));
    if ($deviceId === '') {
        $deviceId = 'SMARTBIN-ESP32-01';
    }

    $deviceName = trim((string) ($payload['device_name'] ?? get_setting('device_name', 'SmartBin ESP32 Utama')));
    $ip = $payload['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? null);
    $firmware = $payload['firmware_version'] ?? null;
    $rssi = isset($payload['wifi_rssi']) && is_numeric($payload['wifi_rssi']) ? (int) $payload['wifi_rssi'] : null;

    $stmt = db()->prepare(
        'INSERT INTO device_status
            (device_id, device_name, ip_address, firmware_version, wifi_rssi, is_online, last_seen, last_ping)
         VALUES (:id, :name, :ip, :fw, :rssi, 1, NOW(), NOW())
         ON DUPLICATE KEY UPDATE
            device_name      = VALUES(device_name),
            ip_address       = VALUES(ip_address),
            firmware_version = COALESCE(VALUES(firmware_version), firmware_version),
            wifi_rssi        = COALESCE(VALUES(wifi_rssi), wifi_rssi),
            is_online        = 1,
            last_seen        = NOW(),
            last_ping        = NOW()'
    );
    $stmt->execute([
        ':id'   => $deviceId,
        ':name' => $deviceName !== '' ? $deviceName : 'SmartBin ESP32',
        ':ip'   => $ip,
        ':fw'   => $firmware,
        ':rssi' => $rssi,
    ]);
}

/* ---------------------------------------------------------------------
 * API key
 * ------------------------------------------------------------------- */

function request_api_key(): ?string
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    foreach ($headers as $name => $value) {
        if (strcasecmp((string) $name, 'X-API-Key') === 0) {
            return trim((string) $value);
        }
    }

    if (!empty($_SERVER['HTTP_X_API_KEY'])) {
        return trim((string) $_SERVER['HTTP_X_API_KEY']);
    }

    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (is_string($auth) && stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }

    foreach (['api_key', 'apiKey'] as $key) {
        if (!empty($_GET[$key])) {
            return trim((string) $_GET[$key]);
        }
        if (!empty($_POST[$key])) {
            return trim((string) $_POST[$key]);
        }
    }

    return null;
}

function require_api_key(): void
{
    $expected = (string) get_setting('api_key', '');
    $provided = request_api_key();

    if ($expected === '' || $provided === null || !hash_equals($expected, $provided)) {
        json_response([
            'success' => false,
            'message' => 'API Key tidak valid atau tidak dikirim. Gunakan header X-API-Key.',
        ], 401);
    }
}

/**
 * Izinkan akses baca (GET) untuk admin yang login ATAU request dengan API Key.
 */
function require_view_auth(): void
{
    if (is_logged_in()) {
        return;
    }

    $expected = (string) get_setting('api_key', '');
    $provided = request_api_key();

    if ($expected !== '' && $provided !== null && hash_equals($expected, $provided)) {
        return;
    }

    json_response([
        'success' => false,
        'message' => 'Akses ditolak. Login sebagai admin atau sertakan API Key yang valid.',
    ], 401);
}

/**
 * Tentukan sumber data (device/demo) untuk request.
 */
function resolve_source(?string $requested = null): string
{
    if ($requested === 'device' || $requested === 'demo') {
        return $requested;
    }
    return current_source();
}

/* ---------------------------------------------------------------------
 * Session / auth
 * ------------------------------------------------------------------- */

function auth_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        if (defined('SMARTBIN_API_REQUEST') && SMARTBIN_API_REQUEST) {
            json_response(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.'], 401);
        }
        $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan login terlebih dahulu.'];
        redirect('login.php');
    }
}

function require_guest(): void
{
    if (is_logged_in()) {
        redirect('dashboard.php');
    }
}

function login_attempt(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = :u AND is_active = 1 LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $rehash = password_hash($password, PASSWORD_DEFAULT);
        $up = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
        $up->execute([':h' => $rehash, ':id' => $user['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ];
    $_SESSION['last_activity'] = time();

    $stmt = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
    $stmt->execute([':id' => $user['id']]);

    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/* ---------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        if (defined('SMARTBIN_API_REQUEST') && SMARTBIN_API_REQUEST) {
            json_response(['success' => false, 'message' => 'CSRF token tidak valid.'], 419);
        }
        exit('CSRF token tidak valid. Muat ulang halaman.');
    }
}

/* ---------------------------------------------------------------------
 * Flash message
 * ------------------------------------------------------------------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/* ---------------------------------------------------------------------
 * Pagination
 * ------------------------------------------------------------------- */

function paginate(int $total, int $page, int $perPage): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    return [
        'total'    => $total,
        'page'     => $page,
        'pages'    => $pages,
        'per_page' => $perPage,
        'offset'   => $offset,
        'from'     => $total === 0 ? 0 : $offset + 1,
        'to'       => min($total, $offset + $perPage),
    ];
}

/* ---------------------------------------------------------------------
 * Misc
 * ------------------------------------------------------------------- */

function source_label(?string $source): string
{
    return match ($source) {
        'device' => 'Perangkat',
        'demo'   => 'Demo',
        'manual' => 'Manual',
        default  => ucfirst((string) $source),
    };
}

function source_badge(?string $source): string
{
    return match ($source) {
        'device' => '<span class="badge badge-soft-success">Perangkat</span>',
        'demo'   => '<span class="badge badge-soft-warning">DEMO</span>',
        'manual' => '<span class="badge badge-soft-info">Manual</span>',
        default  => '<span class="badge badge-soft-secondary">' . e((string) $source) . '</span>',
    };
}

function category_badge(?string $type): string
{
    if ($type === 'valuable') {
        return '<span class="badge badge-soft-success">Bernilai Jual</span>';
    }
    return '<span class="badge badge-soft-warning">Non-Nilai Jual</span>';
}

function ensure_columns(): void
{
    // Placeholder untuk migrasi ringan di masa depan.
}

function post_int(string $key, int $default = 0): int
{
    return isset($_POST[$key]) && $_POST[$key] !== '' ? (int) $_POST[$key] : $default;
}

function post_float(string $key, float $default = 0.0): float
{
    return isset($_POST[$key]) && $_POST[$key] !== '' ? (float) str_replace(',', '.', (string) $_POST[$key]) : $default;
}
