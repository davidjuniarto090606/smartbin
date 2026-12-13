<?php
/**
 * POST /api/container-status.php
 * Menerima berat / kapasitas kedua kontainer dari ESP32.
 *
 * Header : X-API-Key
 * Body JSON (pilihan 1 - array):
 * {
 *   "containers": [
 *     { "container_id": 1, "weight_kg": 2.40 },
 *     { "container_id": 2, "weight_kg": 1.15 }
 *   ]
 * }
 *
 * Body JSON (pilihan 2 - objek):
 * {
 *   "container_id": 1,
 *   "weight_kg": 2.40
 * }
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('POST');
require_api_key();

$input = read_json_body();
$items = [];

if (isset($input['containers']) && is_array($input['containers'])) {
    $containersInput = $input['containers'];

    if (array_is_list($containersInput)) {
        $items = $containersInput;
    } else {
        foreach ($containersInput as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!isset($row['container_id']) && is_numeric($key)) {
                $row['container_id'] = (int) $key;
            }
            $items[] = $row;
        }
    }
} elseif (isset($input['container_id'])) {
    $items = [$input];
}

if (!$items) {
    json_response([
        'success' => false,
        'message' => 'Kirim data kontainer melalui field "containers" atau "container_id".',
    ], 422);
}

$validated = [];
$seen = [];

foreach ($items as $index => $row) {
    if (!is_array($row)) {
        json_response([
            'success' => false,
            'message' => 'Format data kontainer ke-' . ($index + 1) . ' tidak valid.',
        ], 422);
    }

    $containerId = $row['container_id'] ?? null;
    if (!is_numeric($containerId) || !in_array((int) $containerId, [1, 2], true)) {
        json_response([
            'success' => false,
            'message' => 'container_id harus 1 atau 2. Kontainer lain tidak tersedia.',
        ], 422);
    }
    $containerId = (int) $containerId;

    if (isset($seen[$containerId])) {
        json_response([
            'success' => false,
            'message' => 'container_id ' . $containerId . ' dikirim lebih dari sekali.',
        ], 422);
    }
    $seen[$containerId] = true;

    $weightRaw = $row['weight_kg'] ?? ($row['weight'] ?? null);
    if ($weightRaw === null || !is_numeric($weightRaw)) {
        json_response([
            'success' => false,
            'message' => 'weight_kg untuk kontainer ' . $containerId . ' wajib berupa angka.',
        ], 422);
    }
    $weight = (float) $weightRaw;
    if ($weight < 0) {
        json_response([
            'success' => false,
            'message' => 'Berat kontainer tidak boleh bernilai negatif.',
        ], 422);
    }
    if ($weight > 1000) {
        json_response([
            'success' => false,
            'message' => 'Berat kontainer melebihi batas wajar (maksimum 1000 kg).',
        ], 422);
    }

    $capacity = (float) (get_container($containerId)['capacity_kg'] ?? 10);
    if (isset($row['capacity_kg']) && $row['capacity_kg'] !== '') {
        if (!is_numeric($row['capacity_kg']) || (float) $row['capacity_kg'] <= 0) {
            json_response([
                'success' => false,
                'message' => 'capacity_kg harus berupa angka lebih besar dari 0.',
            ], 422);
        }
        $capacity = (float) $row['capacity_kg'];
        if ($capacity > 1000) {
            json_response(['success' => false, 'message' => 'capacity_kg terlalu besar.'], 422);
        }
    }

    $validated[] = [
        'container_id' => $containerId,
        'weight_kg'    => round($weight, 3),
        'capacity_kg'  => $capacity,
    ];
}

$pdo = db();

try {
    $pdo->beginTransaction();
    foreach ($validated as $item) {
        sync_container_status($item['container_id'], 'device', $item['weight_kg'], $item['capacity_kg']);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response([
        'success' => false,
        'message' => 'Gagal memperbarui status kontainer.',
        'error'   => APP_DEBUG ? $e->getMessage() : null,
    ], 500);
}

mark_device_seen([
    'device_id' => $input['device_id'] ?? null,
    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
    'firmware_version' => $input['firmware_version'] ?? null,
    'wifi_rssi' => $input['wifi_rssi'] ?? null,
]);

if (is_demo_mode()) {
    set_setting('demo_mode', '0');
}

json_response([
    'success' => true,
    'message' => 'Status kontainer berhasil diperbarui.',
    'source'  => 'device',
    'data'    => analytics_containers('device'),
    'updated_at' => date('Y-m-d H:i:s'),
]);
