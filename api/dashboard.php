<?php
/**
 * GET /api/dashboard.php
 * Ringkasan dashboard untuk website (sesi admin) atau perangkat (API Key).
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

json_response(dashboard_payload($source));
