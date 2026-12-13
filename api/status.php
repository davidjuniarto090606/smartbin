<?php
/**
 * GET /api/status.php
 * Status ringkas untuk badge navbar (memerlukan sesi admin).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/api_bootstrap.php';

require_method('GET');
require_login();

$device = analytics_device_display();

json_response([
    'success'     => true,
    'demo_mode'   => is_demo_mode(),
    'source'      => current_source(),
    'device'      => $device,
    'last_update' => analytics_last_update(current_source()),
    'server_time' => date('Y-m-d H:i:s'),
]);
