<?php
/**
 * SMARTBIN IoT - Dashboard Utama
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once BASE_PATH . '/includes/analytics.php';

require_login();

$source = current_source();
$data = dashboard_payload($source);
$summary = $data['summary'];
$containers = $data['containers'];
$device = $data['device'];
$demoMode = is_demo_mode();

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan real-time pengelolaan limbah SmartBin';
$activePage = 'dashboard';

$lastUpdate = $data['last_update'];
$isOnline = (bool) $device['is_online'];

$pageScripts = '<script>window.DASHBOARD_INITIAL = ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>'
    . '<script src="' . e(url('assets/js/dashboard.js')) . '?v=' . (int) @filemtime(BASE_PATH . '/assets/js/dashboard.js') . '"></script>';

require BASE_PATH . '/includes/header.php';
?>

<?php if ($demoMode): ?>
    <div class="demo-banner" id="demoBanner">
        <div class="icon"><i class="bi bi-stars"></i></div>
        <div>
            <strong>Mode DEMO aktif</strong>
            <p>Seluruh angka di halaman ini berasal dari data simulasi (source: demo), bukan dari perangkat ESP32.</p>
        </div>
        <div class="actions">
            <button class="btn btn-sm btn-brand" data-demo-action="generate">
                <i class="bi bi-arrow-repeat me-1"></i>Generate ulang
            </button>
            <button class="btn btn-sm btn-outline-secondary" data-demo-action="disable">
                <i class="bi bi-stop-circle me-1"></i>Matikan demo
            </button>
            <button class="btn btn-sm btn-soft-danger" data-demo-action="reset">
                <i class="bi bi-trash3 me-1"></i>Hapus data demo
            </button>
        </div>
    </div>
<?php elseif (!$isOnline): ?>
    <div class="demo-banner" style="background:linear-gradient(100deg,#f8fafc,#eef2f0);border-color:var(--sb-gray-200);color:var(--sb-gray-700);" id="offlineBanner">
        <div class="icon" style="background:var(--sb-gray-100);color:var(--sb-gray-500);"><i class="bi bi-wifi-off"></i></div>
        <div>
            <strong>Perangkat ESP32 belum terhubung</strong>
            <p>Menampilkan data perangkat yang sudah tersimpan. Tidak ada status palsu &mdash; gunakan mode DEMO untuk presentasi.</p>
        </div>
        <div class="actions">
            <button class="btn btn-sm btn-brand" data-demo-action="generate">
                <i class="bi bi-play-circle me-1"></i>Aktifkan &amp; isi DEMO
            </button>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('settings.php#esp32')) ?>">
                <i class="bi bi-code-slash me-1"></i>Konfigurasi API
            </a>
        </div>
    </div>
<?php endif; ?>

<section class="hero-card">
    <span class="hero-eyebrow">Smart Waste Sorting System</span>
    <h2>Selamat datang, <?= e(auth_user()['full_name'] ?? 'Administrator') ?></h2>
    <p>
        Sistem memantau dua kontainer: material bernilai jual (PCB, tembaga, kuningan, aluminium)
        dan sampah non-nilai jual (daun, kertas, plastik).
    </p>
    <div class="hero-meta">
        <span class="hero-chip"><i class="bi bi-circle-fill" style="font-size:7px"></i> <?= $demoMode ? 'Sumber: Data DEMO' : 'Sumber: Perangkat ESP32' ?></span>
        <span class="hero-chip"><i class="bi bi-clock-history"></i> Pembaruan: <span id="heroLastUpdate"><?= e($lastUpdate ? time_ago($lastUpdate) : 'Belum ada data') ?></span></span>
        <span class="hero-chip"><i class="bi bi-calendar-check"></i> Hari ini: <span id="heroToday"><?= e(format_kg($summary['today_weight_kg'])) ?> / <?= (int) $summary['today_records'] ?> item</span></span>
    </div>
</section>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Total Sampah Terkumpul</span>
            <span class="stat-icon"><i class="bi bi-trash3-fill"></i></span>
        </div>
        <div class="stat-value" id="statTotal"><?= e(format_kg($summary['total_weight_kg'])) ?></div>
        <div class="stat-foot">
            <i class="bi bi-collection"></i>
            <span id="statTotalRecords"><?= (int) $summary['total_records'] ?> item tercatat</span>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Bernilai Jual</span>
            <span class="stat-icon"><i class="bi bi-gem"></i></span>
        </div>
        <div class="stat-value text-green" id="statValuable"><?= e(format_kg($summary['valuable_weight_kg'])) ?></div>
        <div class="stat-foot">
            <i class="bi bi-inboxes"></i>
            <span id="statValuableRecords"><?= (int) $summary['valuable_records'] ?> item · Kontainer 1</span>
        </div>
    </div>

    <div class="stat-card accent-amber">
        <div class="stat-top">
            <span class="stat-label">Non-Nilai Jual</span>
            <span class="stat-icon amber"><i class="bi bi-bag-x"></i></span>
        </div>
        <div class="stat-value text-amber" id="statNonValuable"><?= e(format_kg($summary['non_valuable_weight_kg'])) ?></div>
        <div class="stat-foot">
            <i class="bi bi-inboxes"></i>
            <span id="statNonValuableRecords"><?= (int) $summary['non_valuable_records'] ?> item · Kontainer 2</span>
        </div>
    </div>

    <div class="stat-card accent-gray">
        <div class="stat-top">
            <span class="stat-label">Estimasi Nilai Material</span>
            <span class="stat-icon gray"><i class="bi bi-cash-coin"></i></span>
        </div>
        <div class="stat-value" id="statValue"><?= e(format_rupiah($summary['estimated_value'])) ?></div>
        <div class="stat-foot">
            <i class="bi bi-cpu"></i>
            <span>Rata-rata keyakinan AI: <span id="statConfidence"><?= e(format_number($summary['avg_confidence'], 1)) ?>%</span></span>
        </div>
    </div>
</div>

<div class="container-grid">
    <?php foreach ($containers as $container): ?>
        <?php
        $cid = (int) $container['id'];
        $isFull = (bool) $container['is_full'];
        $statusClass = $isFull ? 'full' : ((float) $container['current_weight_kg'] > 0 ? 'ok' : 'empty');
        $statusText = $isFull ? 'Penuh' : ((float) $container['current_weight_kg'] > 0 ? 'Belum penuh' : 'Kosong');
        ?>
        <article class="bin-card" style="--bin-color: <?= e($container['color']) ?>;" data-container-id="<?= $cid ?>">
            <div class="bin-head">
                <div class="bin-identity">
                    <span class="bin-icon"><i class="bi <?= $cid === 1 ? 'bi-cpu' : 'bi-recycle' ?>"></i></span>
                    <div>
                        <div class="bin-code"><?= e($container['code']) ?></div>
                        <h3 class="bin-name"><?= e($container['name']) ?></h3>
                        <div class="bin-type"><?= category_badge($container['category_type']) ?></div>
                    </div>
                </div>
                <span class="badge <?= $isFull ? 'badge-soft-danger' : 'badge-soft-success' ?>" id="containerBadge<?= $cid ?>">
                    <?= $isFull ? 'PENUH' : 'TERSEDIA' ?>
                </span>
            </div>

            <div class="bin-metrics">
                <div class="bin-metric">
                    <span>Berat Saat Ini</span>
                    <strong id="containerWeight<?= $cid ?>"><?= e(format_kg($container['current_weight_kg'])) ?></strong>
                </div>
                <div class="bin-metric">
                    <span>Kapasitas</span>
                    <strong id="containerCapacity<?= $cid ?>"><?= e(format_kg($container['capacity_kg'])) ?></strong>
                </div>
            </div>

            <div class="progress-sb">
                <div class="bar <?= $isFull ? 'is-full' : '' ?>" id="containerBar<?= $cid ?>" style="width: <?= (float) $container['fill_percentage'] ?>%"></div>
            </div>

            <div class="bin-foot">
                <span><strong id="containerFill<?= $cid ?>"><?= e(format_number($container['fill_percentage'], 1)) ?>%</strong> terisi</span>
                <span class="bin-status <?= $statusClass ?>" id="containerStatus<?= $cid ?>">
                    <i class="bi <?= $isFull ? 'bi-exclamation-octagon-fill' : 'bi-check-circle-fill' ?>"></i>
                    <span id="containerStatusText<?= $cid ?>"><?= $statusText ?></span>
                </span>
            </div>

            <div class="material-list">
                <?php foreach ($container['materials'] as $material): ?>
                    <div class="material-row">
                        <span class="mat-name">
                            <span class="mat-dot"></span>
                            <?= e($material['material']) ?>
                        </span>
                        <span class="<?= $material['weight_kg'] > 0 ? 'mat-weight' : 'mat-empty' ?>"
                              id="matWeight<?= $cid ?>-<?= (int) $material['id'] ?>">
                            <?= e(format_kg($material['weight_kg'])) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<div class="chart-grid">
    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Pengumpulan Sampah 7 Hari Terakhir</h2>
                <p>Perbandingan berat material per kontainer</p>
            </div>
            <span class="live-indicator"><span class="pulse"></span>Auto refresh</span>
        </div>
        <div class="panel-body">
            <div class="chart-wrap"><canvas id="dailyChart"></canvas></div>
            <div class="chart-legend">
                <span class="item"><span class="swatch" style="background:#16a34a"></span>Bernilai jual</span>
                <span class="item"><span class="swatch" style="background:#d97706"></span>Non-nilai jual</span>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Perbandingan Kontainer</h2>
                <p>Berat aktual masing-masing kontainer</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="chart-wrap sm"><canvas id="containerChart"></canvas></div>
            <div class="chart-legend">
                <?php foreach ($containers as $container): ?>
                    <span class="item">
                        <span class="swatch" style="background: <?= e($container['color']) ?>"></span>
                        <?= e($container['code']) ?> &middot; <?= e(format_kg($container['current_weight_kg'])) ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>

<div class="row g-3 mt-1">
    <div class="col-xl-8">
        <section class="panel h-100">
            <div class="panel-head">
                <div>
                    <h2>Klasifikasi Terbaru</h2>
                    <p>8 data terakhir dari sumber <?= $demoMode ? 'DEMO' : 'perangkat' ?></p>
                </div>
                <a class="btn btn-sm btn-brand-soft" href="<?= e(url('classifications.php')) ?>">
                    Lihat semua <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>
            <div class="table-wrap mt-3">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Material</th>
                            <th>Kontainer</th>
                            <th>Berat</th>
                            <th>Kepercayaan</th>
                            <th>Sumber</th>
                        </tr>
                    </thead>
                    <tbody id="recentTableBody">
                        <?php if (!$data['recent']): ?>
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state py-4">
                                        <i class="bi bi-inbox"></i>
                                        <h3>Belum ada data</h3>
                                        <p>Data akan muncul setelah perangkat mengirim atau DEMO diaktifkan.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($data['recent'] as $record): ?>
                                <tr>
                                    <td>
                                        <div class="cell-strong"><?= e(format_datetime($record['recorded_at'])) ?></div>
                                    </td>
                                    <td>
                                        <div class="cell-strong"><?= e($record['material']) ?></div>
                                        <div class="cell-muted"><?= $record['category_type'] === 'valuable' ? 'Bernilai jual' : 'Non-nilai jual' ?></div>
                                    </td>
                                    <td>
                                        <span class="badge <?= $record['container_id'] === 1 ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                                            <?= e($record['container_code']) ?>
                                        </span>
                                    </td>
                                    <td class="cell-strong"><?= e(format_kg($record['weight_kg'])) ?></td>
                                    <td><?= e(format_number($record['confidence'], 1)) ?>%</td>
                                    <td><?= source_badge($record['source']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="col-xl-4">
        <section class="panel h-100">
            <div class="panel-head">
                <div>
                    <h2>Status Perangkat</h2>
                    <p>Koneksi ESP32 &amp; pembaruan data</p>
                </div>
                <span class="status-dot <?= $isOnline ? 'is-online' : 'is-offline' ?>" id="deviceStatusDot"></span>
            </div>
            <div class="panel-body">
                <div class="info-list">
                    <div class="info-row">
                        <span class="k">Nama perangkat</span>
                        <span class="v" id="deviceName"><?= e($device['device_name']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">Device ID</span>
                        <span class="v" id="deviceId"><?= e($device['device_id']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">Status koneksi</span>
                        <span class="v">
                            <span class="badge <?= $demoMode ? 'badge-soft-warning' : ($isOnline ? 'badge-soft-success' : 'badge-soft-secondary') ?>" id="deviceStatusBadge">
                                <?= $demoMode ? 'DEMO / offline' : ($isOnline ? 'Online' : 'Offline') ?>
                            </span>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="k">Terakhir terlihat</span>
                        <span class="v" id="deviceLastSeen"><?= e($device['last_seen_ago']) ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">Firmware</span>
                        <span class="v" id="deviceFirmware"><?= e($device['firmware_version'] ?: '-') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">IP address</span>
                        <span class="v" id="deviceIp"><?= e($device['ip_address'] ?: '-') ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">Sinyal Wi-Fi</span>
                        <span class="v" id="deviceRssi"><?= $device['wifi_rssi'] !== null ? e($device['wifi_rssi'] . ' dBm') : '-' ?></span>
                    </div>
                    <div class="info-row">
                        <span class="k">Pembaruan data terakhir</span>
                        <span class="v" id="deviceLastUpdate"><?= e($lastUpdate ? format_datetime($lastUpdate) : 'Belum ada data') ?></span>
                    </div>
                </div>

                <div class="divider"></div>

                <div class="mini-stat">
                    <span class="icon"><i class="bi bi-calendar-day"></i></span>
                    <div class="txt">
                        <span>Hari ini</span>
                        <strong id="todayWeight"><?= e(format_kg($summary['today_weight_kg'])) ?></strong>
                    </div>
                    <span class="val" id="todayRecords"><?= (int) $summary['today_records'] ?> item</span>
                </div>
                <div class="mini-stat">
                    <span class="icon amber"><i class="bi bi-speedometer2"></i></span>
                    <div class="txt">
                        <span>Status kapasitas</span>
                        <strong id="capacityAlert">
                            <?php
                            $fullCount = count(array_filter($containers, static fn ($c) => $c['is_full']));
                            echo $fullCount > 0 ? $fullCount . ' kontainer penuh' : 'Semua kontainer aman';
                            ?>
                        </strong>
                    </div>
                    <span class="val"><?= (int) full_threshold() ?>%</span>
                </div>

                <a class="btn btn-brand-soft w-100 mt-3" href="<?= e(url('monitoring.php')) ?>">
                    <i class="bi bi-inboxes me-1"></i>Buka Monitoring Kontainer
                </a>
            </div>
        </section>
    </div>
</div>

<?php require BASE_PATH . '/includes/footer.php'; ?>
