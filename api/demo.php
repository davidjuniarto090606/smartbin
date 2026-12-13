<?php
/**
 * POST /api/demo.php
 * Kontrol MODE DEMO (khusus admin, memerlukan sesi + CSRF).
 *
 * Body JSON: { "action": "enable" | "disable" | "generate" | "reset" }
 *
 * Data demo disimpan dengan source = 'demo' sehingga TIDAK PERNAH
 * tercampur dengan data perangkat asli (source = 'device').
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('POST');
require_login();
verify_csrf();

$input = read_json_body();
$action = (string) ($input['action'] ?? '');

$pdo = db();

if ($action === 'enable') {
    set_setting('demo_mode', '1');
    json_response([
        'success'   => true,
        'demo_mode' => true,
        'message'   => 'Mode DEMO diaktifkan. Dashboard akan menampilkan data simulasi berlabel DEMO.',
    ]);
}

if ($action === 'disable') {
    set_setting('demo_mode', '0');
    json_response([
        'success'   => true,
        'demo_mode' => false,
        'message'   => 'Mode DEMO dimatikan. Dashboard kembali menampilkan data perangkat.',
    ]);
}

if ($action === 'reset') {
    try {
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM waste_records WHERE source = 'demo'");
        $reset = $pdo->prepare(
            "UPDATE container_status
             SET current_weight_kg = 0, fill_percentage = 0, is_full = 0, last_updated = NULL
             WHERE source = 'demo'"
        );
        $reset->execute();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response([
            'success' => false,
            'message' => 'Gagal menghapus data demo.',
            'error'   => APP_DEBUG ? $e->getMessage() : null,
        ], 500);
    }

    set_setting('demo_mode', '0');
    set_setting('last_demo_generated', null);

    json_response([
        'success'   => true,
        'demo_mode' => false,
        'message'   => 'Seluruh data DEMO telah dihapus. Data perangkat asli tetap aman.',
    ]);
}

if ($action !== 'generate') {
    json_response([
        'success' => false,
        'message' => 'Action tidak dikenal. Gunakan enable, disable, generate, atau reset.',
    ], 422);
}

/* ---------------------------------------------------------------------
 * Generate data demo
 * ------------------------------------------------------------------- */

$categories = get_categories(true);
if (!$categories) {
    json_response(['success' => false, 'message' => 'Kategori sampah belum tersedia.'], 500);
}

$weightRanges = [
    'PCB'       => [0.05, 0.35],
    'Tembaga'   => [0.08, 0.60],
    'Kuningan'  => [0.08, 0.45],
    'Aluminium' => [0.10, 0.75],
    'Daun'      => [0.04, 0.25],
    'Kertas'    => [0.05, 0.40],
    'Plastik'   => [0.03, 0.22],
];

$count = random_int(110, 145);
$now = time();

try {
    $pdo->beginTransaction();

    $pdo->exec("DELETE FROM waste_records WHERE source = 'demo'");
    $pdo->exec(
        "UPDATE container_status
         SET current_weight_kg = 0, fill_percentage = 0, is_full = 0, last_updated = NULL
         WHERE source = 'demo'"
    );

    $insert = $pdo->prepare(
        'INSERT INTO waste_records
            (category_id, container_id, material_name, weight_kg, confidence, status, source, device_id, recorded_at)
         VALUES
            (:category_id, :container_id, :material, :weight, :confidence, :status, :source, NULL, :recorded_at)'
    );

    for ($i = 0; $i < $count; $i++) {
        $roll = random_int(1, 100);
        if ($roll <= 40) {
            $dayOffset = 0;
        } elseif ($roll <= 75) {
            $dayOffset = random_int(1, 3);
        } else {
            $dayOffset = random_int(4, 13);
        }

        $dayStart = strtotime(date('Y-m-d', $now - ($dayOffset * 86400)) . ' 00:00:00');
        $timestamp = $dayStart + random_int(7 * 3600, 20 * 3600);
        if ($timestamp > $now) {
            $timestamp = $now - random_int(0, 3600);
        }

        $category = $categories[array_rand($categories)];
        $range = $weightRanges[$category['material_name']] ?? [0.05, 0.5];
        $weight = random_int((int) round($range[0] * 1000), (int) round($range[1] * 1000)) / 1000;

        $confidence = random_int(800, 998) / 10;
        if (random_int(1, 100) <= 12) {
            $confidence = random_int(650, 800) / 10;
        }

        $status = random_int(1, 100) <= 95 ? 'stored' : 'pending';

        $insert->execute([
            ':category_id' => (int) $category['id'],
            ':container_id' => (int) $category['container_id'],
            ':material'    => $category['material_name'],
            ':weight'      => $weight,
            ':confidence'  => $confidence,
            ':status'      => $status,
            ':source'      => 'demo',
            ':recorded_at' => date('Y-m-d H:i:s', $timestamp),
        ]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response([
        'success' => false,
        'message' => 'Gagal membuat data demo.',
        'error'   => APP_DEBUG ? $e->getMessage() : null,
    ], 500);
}

// Sinkronkan berat kontainer demo berdasarkan 3 hari terakhir (maks. 92% kapasitas)
$containers = get_containers();
$stmt = $pdo->prepare(
    "SELECT COALESCE(SUM(weight_kg), 0)
     FROM waste_records
     WHERE source = 'demo' AND container_id = :cid
       AND recorded_at >= (NOW() - INTERVAL 3 DAY)"
);

foreach ($containers as $id => $container) {
    $stmt->execute([':cid' => $id]);
    $recentWeight = (float) $stmt->fetchColumn();
    $capacity = (float) $container['capacity_kg'];
    $weight = min($recentWeight, $capacity * 0.92);

    if ($weight < $capacity * 0.15) {
        $weight = round($capacity * (random_int(20, 45) / 100), 3);
    }

    sync_container_status($id, 'demo', $weight, $capacity);
}

set_setting('demo_mode', '1');
set_setting('last_demo_generated', date('Y-m-d H:i:s'));

$summary = analytics_summary('demo');

json_response([
    'success'      => true,
    'demo_mode'    => true,
    'message'      => 'Data DEMO berhasil dibuat (' . $count . ' catatan). Dashboard kini menampilkan mode simulasi.',
    'generated_at' => date('Y-m-d H:i:s'),
    'summary'      => $summary,
]);
