<?php
/**
 * POST /api/device-status.php
 * Heartbeat / status koneksi ESP32.
 *
 * Header : X-API-Key
 * Body JSON:
 * {
 *   "device_id": "SMARTBIN-ESP32-01",
 *   "device_name": "SmartBin ESP32 Utama",
 *   "is_online": true,
 *   "firmware_version": "1.0.0",
 *   "wifi_rssi": -62
 * }
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('POST');
require_api_key();

$input = read_json_body();

$deviceId = trim((string) ($input['device_id'] ?? get_setting('device_id', 'SMARTBIN-ESP32-01')));
if ($deviceId === '' || strlen($deviceId) > 64 || !preg_match('/^[A-Za-z0-9._-]+$/', $deviceId)) {
    json_response([
        'success' => false,
        'message' => 'device_id tidak valid. Gunakan huruf, angka, titik, garis bawah, atau strip (maks. 64 karakter).',
    ], 422);
}

$deviceName = trim((string) ($input['device_name'] ?? get_setting('device_name', 'SmartBin ESP32 Utama')));
if ($deviceName === '') {
    $deviceName = 'SmartBin ESP32';
}
$deviceName = mb_substr($deviceName, 0, 100);

$isOnline = true;
if (array_key_exists('is_online', $input)) {
    $parsed = filter_var($input['is_online'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($parsed === null) {
        json_response([
            'success' => false,
            'message' => 'is_online harus berupa boolean (true/false).',
        ], 422);
    }
    $isOnline = $parsed;
}

$ipAddress = null;
if (!empty($input['ip_address'])) {
    $candidate = trim((string) $input['ip_address']);
    if (filter_var($candidate, FILTER_VALIDATE_IP)) {
        $ipAddress = $candidate;
    }
}
if ($ipAddress === null) {
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
}

$firmware = null;
if (!empty($input['firmware_version'])) {
    $firmware = mb_substr(trim((string) $input['firmware_version']), 0, 30);
}

$rssi = null;
if (array_key_exists('wifi_rssi', $input) && $input['wifi_rssi'] !== null && $input['wifi_rssi'] !== '') {
    if (!is_numeric($input['wifi_rssi'])) {
        json_response(['success' => false, 'message' => 'wifi_rssi harus berupa angka.'], 422);
    }
    $rssi = (int) $input['wifi_rssi'];
    if ($rssi < -150 || $rssi > 0) {
        json_response(['success' => false, 'message' => 'wifi_rssi di luar rentang wajar (-150 s.d. 0 dBm).'], 422);
    }
}

$stmt = db()->prepare(
    'INSERT INTO device_status
        (device_id, device_name, ip_address, firmware_version, wifi_rssi, is_online, last_seen, last_ping)
     VALUES
        (:device_id, :device_name, :ip, :fw, :rssi, :online, IF(:online2 = 1, NOW(), NULL), NOW())
     ON DUPLICATE KEY UPDATE
        device_name      = VALUES(device_name),
        ip_address       = VALUES(ip_address),
        firmware_version = COALESCE(VALUES(firmware_version), firmware_version),
        wifi_rssi        = COALESCE(VALUES(wifi_rssi), wifi_rssi),
        is_online        = VALUES(is_online),
        last_seen        = IF(VALUES(is_online) = 1, NOW(), last_seen),
        last_ping        = NOW()'
);

try {
    $stmt->execute([
        ':device_id'   => $deviceId,
        ':device_name' => $deviceName,
        ':ip'          => $ipAddress,
        ':fw'          => $firmware,
        ':rssi'        => $rssi,
        ':online'      => $isOnline ? 1 : 0,
        ':online2'     => $isOnline ? 1 : 0,
    ]);
} catch (Throwable $e) {
    json_response([
        'success' => false,
        'message' => 'Gagal memperbarui status perangkat.',
        'error'   => APP_DEBUG ? $e->getMessage() : null,
    ], 500);
}

$device = analytics_device_display();

json_response([
    'success' => true,
    'message' => $isOnline ? 'Status perangkat diterima.' : 'Perangkat ditandai offline.',
    'device'  => $device,
    'server_time' => date('Y-m-d H:i:s'),
]);
