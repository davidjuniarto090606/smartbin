<?php
/**
 * SMARTBIN IoT - Monitoring Kontainer
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once BASE_PATH . '/includes/analytics.php';

require_login();

$source = current_source();
$containers = analytics_containers($source);
$summary = analytics_summary($source);
$device = analytics_device_display();
$lastUpdate = analytics_last_update($source);
$demoMode = is_demo_mode();

$pageTitle = 'Monitoring Kontainer';
$pageSubtitle = 'Pemantauan berat dan kapasitas dua kontainer secara terpisah';
$activePage = 'monitoring';

$payload = [
    'source' => $source,
    'demo_mode' => $demoMode,
    'containers' => $containers,
    'summary' => $summary,
    'device' => $device,
    'last_update' => $lastUpdate,
    'threshold' => full_threshold(),
];

$pageScripts = '<script>window.MONITORING_INITIAL = ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>'
    . '<script src="' . e(url('assets/js/monitoring.js')) . '?v=' . (int) @filemtime(BASE_PATH . '/assets/js/monitoring.js') . '"></script>';

require BASE_PATH . '/includes/header.php';
?>

<?php if ($demoMode): ?>
    <div class="demo-banner">
        <div class="icon"><i class="bi bi-stars"></i></div>
        <div>
            <strong>Mode DEMO aktif</strong>
            <p>Kapasitas kontainer di bawah adalah simulasi (source: demo), bukan pembacaan sensor.</p>
        </div>
        <div class="actions">
            <button class="btn btn-sm btn-brand" data-demo-action="generate"><i class="bi bi-arrow-repeat me-1"></i>Generate ulang</button>
            <button class="btn btn-sm btn-outline-secondary" data-demo-action="disable"><i class="bi bi-stop-circle me-1"></i>Matikan demo</button>
        </div>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <span class="mode-pill <?= $demoMode ? 'mode-demo' : 'mode-live' ?>">
            <span class="dot"></span><?= $demoMode ? 'DEMO MODE' : 'LIVE DATA' ?>
        </span>
        <span class="device-pill">
            <span class="status-dot <?= $device['is_online'] ? 'is-online' : 'is-offline' ?>"></span>
            <?= $device['is_online'] ? 'ESP32 Online' : 'ESP32 Offline' ?>
        </span>
    </div>
    <div class="text-soft" style="font-size:11.5px">
        <i class="bi bi-clock-history me-1"></i> Pembaruan terakhir:
        <strong id="monitorLastUpdate"><?= e($lastUpdate ? format_datetime($lastUpdate) : 'Belum ada data') ?></strong>
        <span class="mx-2">·</span>
        <span class="live-indicator"><span class="pulse"></span>Auto refresh 15s</span>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Total Dua Kontainer</span>
            <span class="stat-icon"><i class="bi bi-boxes"></i></span>
        </div>
        <div class="stat-value" id="monTotalAll"><?= e(format_kg($summary['total_weight_kg'])) ?></div>
        <div class="stat-foot"><i class="bi bi-collection"></i><span id="monTotalRecords"><?= (int) $summary['total_records'] ?> item</span></div>
    </div>
    <?php foreach ($containers as $container): ?>
        <div class="stat-card <?= $container['id'] === 2 ? 'accent-amber' : '' ?>">
            <div class="stat-top">
                <span class="stat-label"><?= e($container['code']) ?> · <?= $container['id'] === 1 ? 'Bernilai Jual' : 'Non-Nilai Jual' ?></span>
                <span class="stat-icon <?= $container['id'] === 2 ? 'amber' : '' ?>"><i class="bi <?= $container['id'] === 1 ? 'bi-cpu' : 'bi-recycle' ?>"></i></span>
            </div>
            <div class="stat-value <?= $container['id'] === 2 ? 'text-amber' : 'text-green' ?>"
                 id="monWeight<?= (int) $container['id'] ?>"><?= e(format_kg($container['current_weight_kg'])) ?></div>
            <div class="stat-foot">
                <i class="bi bi-speedometer2"></i>
                <span><span id="monFill<?= (int) $container['id'] ?>"><?= e(format_number($container['fill_percentage'], 1)) ?>%</span> dari <?= e(format_kg($container['capacity_kg'])) ?></span>
            </div>
        </div>
    <?php endforeach; ?>
    <div class="stat-card accent-gray">
        <div class="stat-top">
            <span class="stat-label">Estimasi Nilai</span>
            <span class="stat-icon gray"><i class="bi bi-cash-coin"></i></span>
        </div>
        <div class="stat-value" id="monValue"><?= e(format_rupiah($summary['estimated_value'])) ?></div>
        <div class="stat-foot"><i class="bi bi-gem"></i><span>Material bernilai jual</span></div>
    </div>
</div>

<?php foreach ($containers as $container): ?>
    <?php
    $cid = (int) $container['id'];
    $isFull = (bool) $container['is_full'];
    $remaining = max(0, (float) $container['capacity_kg'] - (float) $container['current_weight_kg']);
    $statusClass = $isFull ? 'full' : ((float) $container['current_weight_kg'] > 0 ? 'ok' : 'empty');
    $totalItems = array_sum(array_column($container['materials'], 'records'));
    $materialTotal = array_sum(array_column($container['materials'], 'weight_kg'));
    ?>
    <section class="panel mb-4" style="--bin-color: <?= e($container['color']) ?>;">
        <div class="panel-head">
            <div class="d-flex align-items-start gap-3">
                <span class="bin-icon" style="--bin-color: <?= e($container['color']) ?>;"><i class="bi <?= $cid === 1 ? 'bi-cpu' : 'bi-recycle' ?>"></i></span>
                <div>
                    <div class="bin-code"><?= e($container['code']) ?> · KONTAINER <?= $cid ?></div>
                    <h2 class="bin-name mt-1" style="font-size:16px"><?= e($container['name']) ?></h2>
                    <p class="mb-0 mt-1"><?= e($container['description']) ?></p>
                </div>
            </div>
            <div class="text-end">
                <span class="badge <?= $isFull ? 'badge-soft-danger' : 'badge-soft-success' ?>" id="monBadge<?= $cid ?>">
                    <?= $isFull ? 'KONTAINER PENUH' : 'KONTAINER TERSEDIA' ?>
                </span>
                <div class="text-soft mt-2" style="font-size:11px">
                    <?= category_badge($container['category_type']) ?>
                </div>
            </div>
        </div>

        <div class="panel-body">
            <div class="row g-3 align-items-center">
                <div class="col-lg-4">
                    <div class="bin-metrics" style="margin:0">
                        <div class="bin-metric">
                            <span>Total Berat</span>
                            <strong id="monDetailWeight<?= $cid ?>"><?= e(format_kg($container['current_weight_kg'])) ?></strong>
                        </div>
                        <div class="bin-metric">
                            <span>Kapasitas</span>
                            <strong id="monDetailCapacity<?= $cid ?>"><?= e(format_kg($container['capacity_kg'])) ?></strong>
                        </div>
                        <div class="bin-metric">
                            <span>Sisa Kapasitas</span>
                            <strong id="monRemaining<?= $cid ?>"><?= e(format_kg($remaining)) ?></strong>
                        </div>
                        <div class="bin-metric">
                            <span>Jumlah Item</span>
                            <strong id="monItems<?= $cid ?>"><?= (int) $totalItems ?> item</strong>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:12px">
                        <span class="text-soft">Tingkat keterisian</span>
                        <strong id="monDetailFill<?= $cid ?>" style="color: <?= e($container['color']) ?>"><?= e(format_number($container['fill_percentage'], 1)) ?>%</strong>
                    </div>
                    <div class="progress-sb" style="height:12px; --bin-color: <?= e($container['color']) ?>">
                        <div class="bar <?= $isFull ? 'is-full' : '' ?>" id="monBar<?= $cid ?>" style="width: <?= (float) $container['fill_percentage'] ?>%; --bin-color: <?= e($container['color']) ?>"></div>
                    </div>
                    <div class="d-flex justify-content-between mt-2" style="font-size:11px;color:var(--sb-gray-400)">
                        <span>0 kg</span>
                        <span>Batas penuh: <?= e(format_number(full_threshold(), 0)) ?>%</span>
                        <span id="monCapacityLabel<?= $cid ?>"><?= e(format_kg($container['capacity_kg'])) ?></span>
                    </div>
                    <div class="bin-status <?= $statusClass ?> mt-3" id="monStatus<?= $cid ?>">
                        <i class="bi <?= $isFull ? 'bi-exclamation-octagon-fill' : ($remaining < ($container['capacity_kg'] * 0.2) ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') ?>"></i>
                        <span id="monStatusText<?= $cid ?>"><?= $isFull ? 'Penuh, segera lakukan pengosongan' : ((float) $container['current_weight_kg'] > 0 ? 'Belum penuh' : 'Kosong') ?></span>
                    </div>
                </div>
            </div>

            <div class="divider"></div>

            <div class="table-wrap">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Kategori</th>
                            <th>Harga Acuan</th>
                            <th>Berat Terkumpul</th>
                            <th>Jumlah Item</th>
                            <th>Kontribusi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($container['materials'] as $material): ?>
                            <?php
                            $contribution = $materialTotal > 0
                                ? ((float) $material['weight_kg'] / $materialTotal) * 100
                                : 0;
                            ?>
                            <tr>
                                <td class="cell-strong"><?= e($material['material']) ?></td>
                                <td><?= category_badge($container['category_type']) ?></td>
                                <td><?= $material['unit_price'] > 0 ? e(format_rupiah($material['unit_price']) . ' / kg') : '<span class="cell-muted">Tidak bernilai jual</span>' ?></td>
                                <td class="cell-strong" id="monMat<?= $cid ?>-<?= (int) $material['id'] ?>"><?= e(format_kg($material['weight_kg'])) ?></td>
                                <td><?= (int) $material['records'] ?> item</td>
                                <td>
                                    <div class="confidence">
                                        <span class="meter"><span style="width:<?= min(100, $contribution) ?>%; background: <?= e($container['color']) ?>"></span></span>
                                        <span><?= e(format_number($contribution, 1)) ?>%</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
<?php endforeach; ?>

<?php require BASE_PATH . '/includes/footer.php'; ?>
