<?php
/**
 * SMARTBIN IoT - Layout header + sidebar + topbar
 * Variabel opsional: $pageTitle, $pageSubtitle, $activePage
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

$pageTitle    = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$activePage   = $activePage ?? 'dashboard';
$user         = auth_user();
$device       = get_device_status();
$demoMode     = is_demo_mode();
$flashes      = take_flashes();

$appName = get_setting('app_name', APP_NAME);
$orgName = get_setting('organization', 'PBL Teknik Informatika');

$initials = 'AD';
if (!empty($user['full_name'])) {
    $parts = preg_split('/\s+/', trim((string) $user['full_name'])) ?: [];
    $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? 'D', 0, 1));
}

$navItems = [
    ['key' => 'dashboard',       'label' => 'Dashboard',             'icon' => 'bi-grid-1x2-fill',      'href' => 'dashboard.php'],
    ['key' => 'monitoring',      'label' => 'Monitoring Kontainer',  'icon' => 'bi-inboxes-fill',       'href' => 'monitoring.php'],
    ['key' => 'classifications', 'label' => 'Data Klasifikasi',      'icon' => 'bi-cpu-fill',           'href' => 'classifications.php'],
    ['key' => 'history',         'label' => 'Riwayat Pengumpulan',   'icon' => 'bi-clock-history',      'href' => 'history.php'],
    ['key' => 'reports',         'label' => 'Laporan Statistik',     'icon' => 'bi-bar-chart-line-fill', 'href' => 'reports.php'],
];
$bottomItems = [
    ['key' => 'settings', 'label' => 'Pengaturan', 'icon' => 'bi-gear-fill', 'href' => 'settings.php'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#14532d">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/style.css') ?>">
</head>
<body class="app-body">

<div class="app-shell">
    <aside class="sidebar" id="appSidebar" aria-label="Navigasi utama">
        <div class="sidebar-brand">
            <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="Logo SmartBin" width="42" height="42">
            <div class="brand-text">
                <strong><?= e($appName) ?></strong>
                <span>IoT Waste Monitoring</span>
            </div>
            <button type="button" class="btn-close-sidebar d-lg-none" id="sidebarClose" aria-label="Tutup menu">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="sidebar-section-label">Menu Utama</div>
        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <a class="nav-link <?= $activePage === $item['key'] ? 'active' : '' ?>"
                   href="<?= e(url($item['href'])) ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-section-label mt-3">Sistem</div>
        <nav class="sidebar-nav">
            <?php foreach ($bottomItems as $item): ?>
                <a class="nav-link <?= $activePage === $item['key'] ? 'active' : '' ?>"
                   href="<?= e(url($item['href'])) ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-device">
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="status-dot <?= $device && $device['is_online'] ? 'is-online' : 'is-offline' ?>" id="sidebarDeviceDot"></span>
                <span class="sidebar-device-title">Perangkat ESP32</span>
            </div>
            <strong id="sidebarDeviceState">
                <?= $demoMode ? 'Mode DEMO aktif' : ($device && $device['is_online'] ? 'Online' : 'Offline / belum terhubung') ?>
            </strong>
            <small id="sidebarDeviceSeen"><?= e($device['last_seen_ago'] ?? 'Belum ada koneksi') ?></small>
        </div>

        <div class="sidebar-footer">
            <span><?= e($orgName) ?></span>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="app-main">
        <header class="topbar">
            <div class="topbar-left">
                <button class="btn btn-icon d-lg-none" type="button" id="sidebarToggle" aria-label="Buka menu">
                    <i class="bi bi-list"></i>
                </button>
                <div>
                    <nav class="breadcrumb-line" aria-label="Breadcrumb">
                        <a href="<?= e(url('dashboard.php')) ?>">SmartBin</a>
                        <i class="bi bi-chevron-right"></i>
                        <span><?= e($pageTitle) ?></span>
                    </nav>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="page-subtitle"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="topbar-right">
                <span class="mode-pill <?= $demoMode ? 'mode-demo' : 'mode-live' ?>" id="liveModeBadge">
                    <span class="dot"></span>
                    <?= $demoMode ? 'DEMO MODE' : 'LIVE DATA' ?>
                </span>

                <span class="device-pill" id="liveDevicePill" title="Status koneksi ESP32">
                    <span class="status-dot <?= $device && $device['is_online'] ? 'is-online' : 'is-offline' ?>" id="liveDeviceDot"></span>
                    <span id="liveDeviceText"><?= $device && $device['is_online'] ? 'ESP32 Online' : 'ESP32 Offline' ?></span>
                </span>

                <div class="dropdown">
                    <button class="user-chip dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar"><?= e($initials) ?></span>
                        <span class="user-meta d-none d-md-flex">
                            <strong><?= e($user['full_name'] ?? 'Administrator') ?></strong>
                            <small><?= e(ucfirst($user['role'] ?? 'admin')) ?></small>
                        </span>
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li class="dropdown-header">
                            <strong><?= e($user['full_name'] ?? '') ?></strong><br>
                            <small class="text-muted">@<?= e($user['username'] ?? '') ?></small>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?= e(url('settings.php')) ?>">
                                <i class="bi bi-person-gear me-2"></i>Profil &amp; Pengaturan
                            </a>
                        </li>
                        <li>
                            <form method="post" action="<?= e(url('logout.php')) ?>" class="m-0">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Logout
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="page-content">
            <?php if ($flashes): ?>
                <div class="flash-stack" id="flashStack">
                    <?php foreach ($flashes as $flashItem): ?>
                        <?php
                        $type = in_array($flashItem['type'], ['success', 'danger', 'warning', 'info'], true)
                            ? $flashItem['type'] : 'info';
                        $icon = match ($type) {
                            'success' => 'bi-check-circle-fill',
                            'danger'  => 'bi-x-circle-fill',
                            'warning' => 'bi-exclamation-triangle-fill',
                            default   => 'bi-info-circle-fill',
                        };
                        ?>
                        <div class="alert alert-<?= e($type) ?> alert-dismissible fade show app-alert" role="alert">
                            <i class="bi <?= e($icon) ?>"></i>
                            <span><?= e($flashItem['message']) ?></span>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div id="globalAlert" class="d-none"></div>
