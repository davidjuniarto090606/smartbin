<?php
/**
 * SMARTBIN IoT - Laporan Statistik
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once BASE_PATH . '/includes/analytics.php';

require_login();

$pageTitle = 'Laporan Statistik';
$pageSubtitle = 'Analisis pengumpulan sampah harian, mingguan, dan bulanan';
$activePage = 'reports';

$requestedSource = (string) ($_GET['source'] ?? current_source());
if (!in_array($requestedSource, ['device', 'demo'], true)) {
    $requestedSource = current_source();
}
$source = $requestedSource;
$demoMode = is_demo_mode();

$summary = analytics_summary($source);
$materials = analytics_materials($source);
$containers = analytics_containers($source);
$daily30 = analytics_daily($source, 30);
$daily14 = analytics_daily($source, 14);

$periodStmt = db()->prepare(
    'SELECT
        COALESCE(SUM(CASE WHEN DATE(recorded_at) = CURDATE() THEN weight_kg ELSE 0 END), 0) AS today,
        COALESCE(SUM(CASE WHEN recorded_at >= (CURDATE() - INTERVAL 6 DAY) THEN weight_kg ELSE 0 END), 0) AS week,
        COALESCE(SUM(CASE WHEN YEAR(recorded_at) = YEAR(CURDATE()) AND MONTH(recorded_at) = MONTH(CURDATE()) THEN weight_kg ELSE 0 END), 0) AS month,
        COALESCE(SUM(weight_kg), 0) AS total
     FROM waste_records
     WHERE source = :src'
);
$periodStmt->execute([':src' => $source]);
$periods = $periodStmt->fetch() ?: ['today' => 0, 'week' => 0, 'month' => 0, 'total' => 0];

$containerTotalsStmt = db()->prepare(
    'SELECT container_id, COALESCE(SUM(weight_kg), 0) AS weight, COUNT(*) AS records
     FROM waste_records
     WHERE source = :src
     GROUP BY container_id'
);
$containerTotalsStmt->execute([':src' => $source]);
$containerTotals = [];
foreach ($containerTotalsStmt->fetchAll() as $row) {
    $containerTotals[(int) $row['container_id']] = [
        'weight' => (float) $row['weight'],
        'records' => (int) $row['records'],
    ];
}

$materialChart = [
    'labels' => array_map(static fn ($m) => $m['material'], $materials),
    'weights' => array_map(static fn ($m) => $m['weight_kg'], $materials),
    'colors' => array_map(static fn ($m) => $m['container_id'] === 1 ? '#16a34a' : '#d97706', $materials),
];

$chartPayload = [
    'daily30' => $daily30,
    'daily14' => $daily14,
    'containers' => array_map(static fn ($c) => [
        'label' => $c['code'] . ' · ' . $c['name'],
        'weight' => $containerTotals[$c['id']]['weight'] ?? 0,
        'current' => $c['current_weight_kg'],
        'fill' => $c['fill_percentage'],
        'color' => $c['color'],
    ], $containers),
    'materials' => $materialChart,
];

$pageScripts = '<script>window.REPORT_DATA = ' . json_encode($chartPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>'
    . '<script src="' . e(url('assets/js/reports.js')) . '?v=' . (int) @filemtime(BASE_PATH . '/assets/js/reports.js') . '"></script>';

$periodLabel = match (true) {
    $source === 'demo' => 'Data DEMO (simulasi)',
    default => 'Data perangkat ESP32',
};

require BASE_PATH . '/includes/header.php';
?>

<?php if ($source === 'demo'): ?>
    <div class="demo-banner">
        <div class="icon"><i class="bi bi-stars"></i></div>
        <div>
            <strong>Laporan mode DEMO</strong>
            <p>Angka pada laporan ini dihitung dari data simulasi. Data perangkat asli tidak tercampur.</p>
        </div>
        <div class="actions">
            <button class="btn btn-sm btn-outline-secondary" data-demo-action="disable"><i class="bi bi-stop-circle me-1"></i>Matikan demo</button>
        </div>
    </div>
<?php endif; ?>

<form method="get" action="<?= e(url('reports.php')) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <span class="text-soft" style="font-size:12px"><i class="bi bi-database me-1"></i>Sumber data:</span>
    <select class="form-select" name="source" style="max-width:230px" onchange="this.form.submit()">
        <option value="device" <?= $source === 'device' ? 'selected' : '' ?>>Perangkat ESP32 (real)</option>
        <option value="demo" <?= $source === 'demo' ? 'selected' : '' ?>>Data DEMO (simulasi)</option>
    </select>
    <span class="mode-pill <?= $source === 'demo' ? 'mode-demo' : 'mode-live' ?>">
        <span class="dot"></span><?= $source === 'demo' ? 'DEMO DATA' : 'LIVE DATA' ?>
    </span>
    <span class="text-soft ms-auto" style="font-size:11.5px"><i class="bi bi-info-circle me-1"></i><?= e($periodLabel) ?></span>
</form>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Total Harian</span>
            <span class="stat-icon"><i class="bi bi-calendar-day"></i></span>
        </div>
        <div class="stat-value"><?= e(format_kg((float) $periods['today'])) ?></div>
        <div class="stat-foot"><i class="bi bi-calendar3"></i><span><?= e(format_date(date('Y-m-d'))) ?></span></div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Total Mingguan</span>
            <span class="stat-icon"><i class="bi bi-calendar-week"></i></span>
        </div>
        <div class="stat-value text-green"><?= e(format_kg((float) $periods['week'])) ?></div>
        <div class="stat-foot"><i class="bi bi-calendar-range"></i><span>7 hari terakhir</span></div>
    </div>

    <div class="stat-card accent-amber">
        <div class="stat-top">
            <span class="stat-label">Total Bulanan</span>
            <span class="stat-icon amber"><i class="bi bi-calendar-month"></i></span>
        </div>
        <div class="stat-value text-amber"><?= e(format_kg((float) $periods['month'])) ?></div>
        <div class="stat-foot"><i class="bi bi-calendar3"></i><span><?= e(date('F Y')) ?></span></div>
    </div>

    <div class="stat-card accent-gray">
        <div class="stat-top">
            <span class="stat-label">Total Keseluruhan</span>
            <span class="stat-icon gray"><i class="bi bi-infinity"></i></span>
        </div>
        <div class="stat-value"><?= e(format_kg((float) $periods['total'])) ?></div>
        <div class="stat-foot"><i class="bi bi-collection"></i><span><?= number_format((int) $summary['total_records'], 0, ',', '.') ?> item</span></div>
    </div>
</div>

<div class="chart-grid">
    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Perkembangan Berat Sampah</h2>
                <p>Akumulasi harian 30 hari terakhir per kontainer</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="chart-wrap"><canvas id="trendChart"></canvas></div>
            <div class="chart-legend">
                <span class="item"><span class="swatch" style="background:#16a34a"></span>Kontainer 1 · Bernilai jual</span>
                <span class="item"><span class="swatch" style="background:#d97706"></span>Kontainer 2 · Non-nilai jual</span>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Perbandingan Kontainer</h2>
                <p>Total berat terkumpul sepanjang waktu</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="chart-wrap sm"><canvas id="reportContainerChart"></canvas></div>
            <div class="chart-legend">
                <?php foreach ($containers as $container): ?>
                    <span class="item">
                        <span class="swatch" style="background:<?= e($container['color']) ?>"></span>
                        <?= e($container['code']) ?> · <?= e(format_kg($containerTotals[$container['id']]['weight'] ?? 0)) ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>

<div class="chart-grid" style="grid-template-columns:1.3fr 1fr">
    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Statistik Setiap Material</h2>
                <p>Total berat material yang berhasil diklasifikasikan</p>
            </div>
        </div>
        <div class="panel-body">
            <div class="chart-wrap"><canvas id="materialChart"></canvas></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <h2>Ringkasan Kontainer</h2>
                <p>Data historis dan status aktual</p>
            </div>
        </div>
        <div class="panel-body">
            <?php foreach ($containers as $container): ?>
                <?php $ct = $containerTotals[$container['id']] ?? ['weight' => 0, 'records' => 0]; ?>
                <div class="mini-stat">
                    <span class="icon" style="<?= $container['id'] === 2 ? 'background:var(--sb-amber-50);color:var(--sb-amber-600)' : '' ?>">
                        <i class="bi <?= $container['id'] === 1 ? 'bi-cpu' : 'bi-recycle' ?>"></i>
                    </span>
                    <div class="txt">
                        <span><?= e($container['code']) ?> · <?= e($container['name']) ?></span>
                        <strong><?= e(format_kg($ct['weight'])) ?> terkumpul</strong>
                    </div>
                    <span class="val"><?= (int) $ct['records'] ?> item</span>
                </div>
                <div class="d-flex justify-content-between mt-2 mb-1" style="font-size:11px;color:var(--sb-gray-500)">
                    <span>Berat aktual: <strong><?= e(format_kg($container['current_weight_kg'])) ?></strong></span>
                    <span><?= e(format_number($container['fill_percentage'], 1)) ?>% terisi</span>
                </div>
                <div class="progress-sb mb-3" style="--bin-color:<?= e($container['color']) ?>">
                    <div class="bar" style="width:<?= (float) $container['fill_percentage'] ?>%; --bin-color:<?= e($container['color']) ?>"></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<section class="panel mt-1">
    <div class="panel-head">
        <div>
            <h2>Rekap Material</h2>
            <p>Detail berat, jumlah item, dan estimasi nilai</p>
        </div>
    </div>
    <div class="table-wrap mt-3">
        <table class="table-modern">
            <thead>
                <tr>
                    <th style="width:56px">No</th>
                    <th>Material</th>
                    <th>Kontainer</th>
                    <th>Total Berat</th>
                    <th>Jumlah Item</th>
                    <th>Rata-rata Kepercayaan</th>
                    <th>Estimasi Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$materials): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-bar-chart"></i>
                                <h3>Belum ada statistik</h3>
                                <p>Data akan muncul setelah ada sampah yang tercatat.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($materials as $i => $m): ?>
                        <tr>
                            <td class="cell-muted"><?= $i + 1 ?></td>
                            <td class="cell-strong"><?= e($m['material']) ?></td>
                            <td>
                                <span class="badge <?= $m['container_id'] === 1 ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                                    <?= e($m['container_name']) ?>
                                </span>
                            </td>
                            <td class="cell-strong"><?= e(format_kg($m['weight_kg'])) ?></td>
                            <td><?= (int) $m['records'] ?> item</td>
                            <td><?= e(format_number($m['avg_confidence'], 1)) ?>%</td>
                            <td><?= $m['value_rupiah'] > 0 ? e(format_rupiah($m['value_rupiah'])) : '<span class="cell-muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require BASE_PATH . '/includes/footer.php'; ?>
