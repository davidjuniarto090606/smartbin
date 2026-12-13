<?php
/**
 * SMARTBIN IoT - Analytics queries
 * Semua query selalu memfilter kolom `source` agar data DEMO
 * tidak pernah tercampur dengan data perangkat asli.
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

function analytics_summary(string $source): array
{
    $stmt = db()->prepare(
        'SELECT
            COUNT(*) AS total_records,
            COALESCE(SUM(weight_kg), 0) AS total_weight,
            COALESCE(SUM(CASE WHEN container_id = 1 THEN weight_kg ELSE 0 END), 0) AS valuable_weight,
            COALESCE(SUM(CASE WHEN container_id = 2 THEN weight_kg ELSE 0 END), 0) AS non_valuable_weight,
            COALESCE(SUM(CASE WHEN container_id = 1 THEN 1 ELSE 0 END), 0) AS valuable_records,
            COALESCE(SUM(CASE WHEN container_id = 2 THEN 1 ELSE 0 END), 0) AS non_valuable_records,
            COALESCE(AVG(confidence), 0) AS avg_confidence
         FROM waste_records
         WHERE source = :src'
    );
    $stmt->execute([':src' => $source]);
    $summary = $stmt->fetch() ?: [];

    $valueStmt = db()->prepare(
        'SELECT COALESCE(SUM(wr.weight_kg * wc.unit_price), 0) AS estimated_value
         FROM waste_records wr
         LEFT JOIN waste_categories wc ON wc.id = wr.category_id
         WHERE wr.source = :src'
    );
    $valueStmt->execute([':src' => $source]);
    $summary['estimated_value'] = (float) ($valueStmt->fetchColumn() ?: 0);

    $todayStmt = db()->prepare(
        'SELECT COUNT(*) AS c, COALESCE(SUM(weight_kg), 0) AS w
         FROM waste_records
         WHERE source = :src AND DATE(recorded_at) = CURDATE()'
    );
    $todayStmt->execute([':src' => $source]);
    $today = $todayStmt->fetch() ?: ['c' => 0, 'w' => 0];
    $summary['today_records'] = (int) $today['c'];
    $summary['today_weight'] = (float) $today['w'];

    return [
        'total_records'        => (int) ($summary['total_records'] ?? 0),
        'total_weight_kg'      => (float) ($summary['total_weight'] ?? 0),
        'valuable_weight_kg'   => (float) ($summary['valuable_weight'] ?? 0),
        'non_valuable_weight_kg' => (float) ($summary['non_valuable_weight'] ?? 0),
        'valuable_records'     => (int) ($summary['valuable_records'] ?? 0),
        'non_valuable_records' => (int) ($summary['non_valuable_records'] ?? 0),
        'avg_confidence'       => round((float) ($summary['avg_confidence'] ?? 0), 2),
        'estimated_value'      => (float) ($summary['estimated_value'] ?? 0),
        'today_records'        => (int) ($summary['today_records'] ?? 0),
        'today_weight_kg'      => (float) ($summary['today_weight'] ?? 0),
    ];
}

function analytics_containers(string $source): array
{
    $statuses = get_container_statuses($source);
    $containers = get_containers();
    $categories = get_categories(false);

    $stmt = db()->prepare(
        'SELECT container_id, COALESCE(category_id, 0) AS category_id, material_name,
                SUM(weight_kg) AS weight_kg, COUNT(*) AS records
         FROM waste_records
         WHERE source = :src
         GROUP BY container_id, category_id, material_name'
    );
    $stmt->execute([':src' => $source]);
    $aggregates = $stmt->fetchAll();

    $materialsByContainer = [];
    foreach ($aggregates as $row) {
        $materialsByContainer[(int) $row['container_id']][] = $row;
    }

    $threshold = full_threshold();
    $result = [];

    foreach ($containers as $id => $container) {
        $status = $statuses[$id] ?? null;
        $capacity = (float) ($status['capacity_kg'] ?? $container['capacity_kg']);
        $weight = (float) ($status['current_weight_kg'] ?? 0);
        $fill = compute_fill($weight, $capacity);

        $materials = [];
        foreach ($categories as $category) {
            if ((int) $category['container_id'] !== $id) {
                continue;
            }

            $weightForMaterial = 0.0;
            $recordsForMaterial = 0;
            foreach ($materialsByContainer[$id] ?? [] as $agg) {
                if ((int) $agg['category_id'] === (int) $category['id']
                    || strcasecmp($agg['material_name'], $category['material_name']) === 0) {
                    $weightForMaterial += (float) $agg['weight_kg'];
                    $recordsForMaterial += (int) $agg['records'];
                }
            }

            $materials[] = [
                'id'          => (int) $category['id'],
                'material'    => $category['material_name'],
                'weight_kg'   => round($weightForMaterial, 3),
                'records'     => $recordsForMaterial,
                'unit_price'  => (float) $category['unit_price'],
            ];
        }

        $statusLabel = 'Kosong';
        if ($weight > 0) {
            $statusLabel = $fill['is_full'] ? 'Penuh' : 'Belum penuh';
        }

        $result[] = [
            'id'               => $id,
            'code'             => $container['code'],
            'name'             => $container['name'],
            'description'      => $container['description'],
            'category_type'    => $container['category_type'],
            'color'            => $container['color'],
            'current_weight_kg' => round($weight, 3),
            'capacity_kg'      => $capacity,
            'fill_percentage'  => $fill['fill_percentage'],
            'is_full'          => (bool) $fill['is_full'],
            'status_label'     => $statusLabel,
            'last_updated'     => $status['last_updated'] ?? null,
            'materials'        => $materials,
        ];
    }

    return $result;
}

function analytics_daily(string $source, int $days = 7): array
{
    $days = max(2, min(90, $days));
    $start = new DateTimeImmutable('today -' . ($days - 1) . ' days');

    $stmt = db()->prepare(
        'SELECT DATE(recorded_at) AS d, container_id, SUM(weight_kg) AS w
         FROM waste_records
         WHERE source = :src AND recorded_at >= :start
         GROUP BY DATE(recorded_at), container_id'
    );
    $stmt->execute([
        ':src'   => $source,
        ':start' => $start->format('Y-m-d 00:00:00'),
    ]);

    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['d']][(int) $row['container_id']] = (float) $row['w'];
    }

    $labels = [];
    $valuable = [];
    $nonValuable = [];
    $totals = [];

    for ($i = 0; $i < $days; $i++) {
        $date = $start->add(new DateInterval('P' . $i . 'D'));
        $key = $date->format('Y-m-d');
        $v = $map[$key][1] ?? 0.0;
        $n = $map[$key][2] ?? 0.0;

        $labels[] = $date->format('d/m');
        $valuable[] = round($v, 3);
        $nonValuable[] = round($n, 3);
        $totals[] = round($v + $n, 3);
    }

    return [
        'labels'       => $labels,
        'valuable'     => $valuable,
        'non_valuable' => $nonValuable,
        'totals'       => $totals,
    ];
}

function analytics_materials(string $source): array
{
    $stmt = db()->prepare(
        'SELECT wr.material_name, wr.container_id, c.name AS container_name, c.category_type,
                SUM(wr.weight_kg) AS weight_kg, COUNT(*) AS records,
                AVG(wr.confidence) AS avg_confidence,
                COALESCE(SUM(wr.weight_kg * wc.unit_price), 0) AS value_rupiah
         FROM waste_records wr
         JOIN containers c ON c.id = wr.container_id
         LEFT JOIN waste_categories wc ON wc.id = wr.category_id
         WHERE wr.source = :src
         GROUP BY wr.material_name, wr.container_id, c.name, c.category_type
         ORDER BY weight_kg DESC'
    );
    $stmt->execute([':src' => $source]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'material'       => $row['material_name'],
            'container_id'   => (int) $row['container_id'],
            'container_name' => $row['container_name'],
            'category_type'  => $row['category_type'],
            'weight_kg'      => round((float) $row['weight_kg'], 3),
            'records'        => (int) $row['records'],
            'avg_confidence' => round((float) $row['avg_confidence'], 2),
            'value_rupiah'   => (float) $row['value_rupiah'],
        ];
    }
    return $rows;
}

function analytics_recent(string $source, int $limit = 8): array
{
    $limit = max(1, min(50, $limit));
    $stmt = db()->prepare(
        "SELECT wr.id, wr.recorded_at, wr.material_name, wr.container_id, wr.weight_kg,
                wr.confidence, wr.status, wr.source, wr.device_id,
                c.code AS container_code, c.name AS container_name, c.category_type
         FROM waste_records wr
         JOIN containers c ON c.id = wr.container_id
         WHERE wr.source = :src
         ORDER BY wr.recorded_at DESC, wr.id DESC
         LIMIT $limit"
    );
    $stmt->execute([':src' => $source]);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = [
            'id'             => (int) $row['id'],
            'recorded_at'    => $row['recorded_at'],
            'material'       => $row['material_name'],
            'container_id'   => (int) $row['container_id'],
            'container_code' => $row['container_code'],
            'container_name' => $row['container_name'],
            'category_type'  => $row['category_type'],
            'weight_kg'      => (float) $row['weight_kg'],
            'confidence'     => (float) $row['confidence'],
            'status'         => $row['status'],
            'source'         => $row['source'],
        ];
    }
    return $rows;
}

function analytics_last_update(string $source): ?string
{
    $stmt = db()->prepare(
        'SELECT MAX(recorded_at) FROM waste_records WHERE source = :src'
    );
    $stmt->execute([':src' => $source]);
    $lastRecord = $stmt->fetchColumn() ?: null;

    $stmt = db()->prepare(
        'SELECT MAX(last_updated) FROM container_status WHERE source = :src'
    );
    $stmt->execute([':src' => $source]);
    $lastStatus = $stmt->fetchColumn() ?: null;

    $candidates = array_filter([$lastRecord, $lastStatus]);
    if (!$candidates) {
        return null;
    }
    return max($candidates);
}

function analytics_device_display(): array
{
    $device = get_device_status();
    if (!$device) {
        return [
            'device_id' => get_setting('device_id', 'SMARTBIN-ESP32-01'),
            'device_name' => get_setting('device_name', 'SmartBin ESP32 Utama'),
            'is_online' => 0,
            'last_seen' => null,
            'last_seen_ago' => 'Belum pernah terhubung',
            'firmware_version' => null,
            'ip_address' => null,
            'wifi_rssi' => null,
        ];
    }

    return [
        'device_id'        => $device['device_id'],
        'device_name'      => $device['device_name'],
        'is_online'        => (int) $device['is_online'],
        'last_seen'        => $device['last_seen'],
        'last_seen_ago'    => $device['last_seen_ago'],
        'firmware_version' => $device['firmware_version'],
        'ip_address'       => $device['ip_address'],
        'wifi_rssi'        => $device['wifi_rssi'] !== null ? (int) $device['wifi_rssi'] : null,
    ];
}

function dashboard_payload(string $source): array
{
    $summary = analytics_summary($source);
    $containers = analytics_containers($source);
    $daily = analytics_daily($source, 7);
    $materials = analytics_materials($source);
    $recent = analytics_recent($source, 8);
    $device = analytics_device_display();
    $lastUpdate = analytics_last_update($source);

    $containerChart = [
        'labels' => array_map(static fn ($c) => $c['code'] . ' · ' . $c['name'], $containers),
        'weights' => array_map(static fn ($c) => $c['current_weight_kg'], $containers),
        'percentages' => array_map(static fn ($c) => $c['fill_percentage'], $containers),
        'colors' => array_map(static fn ($c) => $c['color'], $containers),
    ];

    return [
        'success'      => true,
        'source'       => $source,
        'demo_mode'    => is_demo_mode(),
        'server_time'  => date('Y-m-d H:i:s'),
        'last_update'  => $lastUpdate,
        'summary'      => $summary,
        'containers'   => $containers,
        'device'       => $device,
        'daily'        => $daily,
        'materials'    => $materials,
        'recent'       => $recent,
        'container_chart' => $containerChart,
        'threshold'    => full_threshold(),
        'has_data'     => $summary['total_records'] > 0,
    ];
}
