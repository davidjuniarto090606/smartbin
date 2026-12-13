<?php
/**
 * POST /api/waste.php
 * Menerima data klasifikasi sampah dari ESP32.
 *
 * Header : X-API-Key
 * Body JSON:
 * {
 *   "material": "PCB",
 *   "container_id": 1,
 *   "weight": 0.5,
 *   "confidence": 95.5,
 *   "device_id": "SMARTBIN-ESP32-01"
 * }
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('POST');
require_api_key();

$input = read_json_body();

$materialName = trim((string) ($input['material'] ?? ($input['material_name'] ?? '')));
$category = null;

if (isset($input['category_id']) && $input['category_id'] !== '' && is_numeric($input['category_id'])) {
    $category = find_category_by_id((int) $input['category_id']);
}

if (!$category) {
    if ($materialName === '') {
        json_response([
            'success' => false,
            'message' => 'Field "material" wajib dikirim.',
        ], 422);
    }
    $category = find_category_by_material($materialName);
}

if (!$category) {
    $allowed = array_map(
        static fn ($c) => $c['material_name'],
        get_categories(true)
    );
    json_response([
        'success' => false,
        'message' => 'Material "' . $materialName . '" tidak dikenali atau tidak aktif.',
        'allowed_materials' => $allowed,
    ], 422);
}

$weightRaw = $input['weight'] ?? ($input['weight_kg'] ?? null);
if ($weightRaw === null || !is_numeric($weightRaw)) {
    json_response([
        'success' => false,
        'message' => 'Field "weight" wajib berupa angka (kg).',
    ], 422);
}

$weight = (float) $weightRaw;
if ($weight < 0) {
    json_response([
        'success' => false,
        'message' => 'Berat sampah tidak boleh bernilai negatif.',
    ], 422);
}
if ($weight > 1000) {
    json_response([
        'success' => false,
        'message' => 'Berat sampah melebihi batas wajar (maksimum 1000 kg).',
    ], 422);
}

$confidenceRaw = $input['confidence'] ?? 0;
if (!is_numeric($confidenceRaw)) {
    json_response([
        'success' => false,
        'message' => 'Field "confidence" harus berupa angka 0-100.',
    ], 422);
}
$confidence = (float) $confidenceRaw;
if ($confidence < 0 || $confidence > 100) {
    json_response([
        'success' => false,
        'message' => 'Tingkat kepercayaan AI harus berada di antara 0 dan 100.',
    ], 422);
}

$expectedContainer = (int) $category['container_id'];

if (isset($input['container_id']) && $input['container_id'] !== '' && is_numeric($input['container_id'])) {
    $sentContainer = (int) $input['container_id'];
    if ($sentContainer !== $expectedContainer) {
        $containerName = get_container($expectedContainer)['name'] ?? ('Kontainer ' . $expectedContainer);
        json_response([
            'success' => false,
            'message' => sprintf(
                'Material %s harus masuk ke kontainer %d (%s). Data ditolak.',
                $category['material_name'],
                $expectedContainer,
                $containerName
            ),
            'expected_container_id' => $expectedContainer,
        ], 422);
    }
}

$deviceId = trim((string) ($input['device_id'] ?? get_setting('device_id', 'SMARTBIN-ESP32-01')));
if ($deviceId === '') {
    $deviceId = 'SMARTBIN-ESP32-01';
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $insert = $pdo->prepare(
        'INSERT INTO waste_records
            (category_id, container_id, material_name, weight_kg, confidence, status, source, device_id, recorded_at)
         VALUES
            (:category_id, :container_id, :material, :weight, :confidence, :status, :source, :device_id, NOW())'
    );
    $insert->execute([
        ':category_id' => (int) $category['id'],
        ':container_id' => $expectedContainer,
        ':material'    => $category['material_name'],
        ':weight'      => round($weight, 3),
        ':confidence'  => round($confidence, 2),
        ':status'      => 'stored',
        ':source'      => 'device',
        ':device_id'   => $deviceId,
    ]);

    $recordId = (int) $pdo->lastInsertId();

    if ($weight > 0) {
        $lock = $pdo->prepare(
            "SELECT current_weight_kg, capacity_kg
             FROM container_status
             WHERE container_id = :cid AND source = 'device'
             FOR UPDATE"
        );
        $lock->execute([':cid' => $expectedContainer]);
        $current = $lock->fetch();

        $capacity = (float) ($current['capacity_kg'] ?? (get_container($expectedContainer)['capacity_kg'] ?? 10));
        $newWeight = (float) ($current['current_weight_kg'] ?? 0) + $weight;

        sync_container_status($expectedContainer, 'device', $newWeight, $capacity);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response([
        'success' => false,
        'message' => 'Gagal menyimpan data sampah.',
        'error'   => APP_DEBUG ? $e->getMessage() : null,
    ], 500);
}

mark_device_seen([
    'device_id' => $deviceId,
    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
    'firmware_version' => $input['firmware_version'] ?? null,
    'wifi_rssi' => $input['wifi_rssi'] ?? null,
]);

$demoDisabled = false;
if (is_demo_mode()) {
    set_setting('demo_mode', '0');
    $demoDisabled = true;
}

$statuses = get_container_statuses('device');
$status = $statuses[$expectedContainer] ?? null;

json_response([
    'success' => true,
    'message' => 'Data sampah berhasil disimpan.',
    'demo_mode_disabled' => $demoDisabled,
    'data' => [
        'id'              => $recordId,
        'material'        => $category['material_name'],
        'category_id'     => (int) $category['id'],
        'container_id'    => $expectedContainer,
        'container_code'  => get_container($expectedContainer)['code'] ?? null,
        'weight_kg'       => round($weight, 3),
        'confidence'      => round($confidence, 2),
        'status'          => 'stored',
        'source'          => 'device',
        'device_id'       => $deviceId,
        'recorded_at'     => date('Y-m-d H:i:s'),
        'container_status' => $status ? [
            'current_weight_kg' => (float) $status['current_weight_kg'],
            'capacity_kg'       => (float) $status['capacity_kg'],
            'fill_percentage'   => (float) $status['fill_percentage'],
            'is_full'           => (bool) $status['is_full'],
        ] : null,
    ],
]);
