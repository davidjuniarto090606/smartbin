<?php
/**
 * GET /api/containers.php
 * Informasi kedua kontainer dan rincian material.
 *
 * Query opsional: ?source=device|demo
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('GET');
require_view_auth();

$requested = isset($_GET['source']) ? (string) $_GET['source'] : null;
if ($requested === null) {
    $source = is_logged_in() ? current_source() : 'device';
} else {
    $source = resolve_source($requested);
}

json_response([
    'success'   => true,
    'source'    => $source,
    'demo_mode' => is_demo_mode(),
    'containers' => analytics_containers($source),
    'summary'   => analytics_summary($source),
    'device'    => analytics_device_display(),
    'last_update' => analytics_last_update($source),
    'server_time' => date('Y-m-d H:i:s'),
]);
