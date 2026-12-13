<?php
/**
 * SMARTBIN IoT - Riwayat Pengumpulan
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

require_login();

$pageTitle = 'Riwayat Pengumpulan';
$pageSubtitle = 'Seluruh riwayat sampah yang masuk ke SmartBin';
$activePage = 'history';

$categories = get_categories(false);
$containers = get_containers();

function valid_date(?string $value): ?string
{
    if (!$value) {
        return null;
    }
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? $value : null;
}

$dateFrom = valid_date($_GET['date_from'] ?? null);
$dateTo = valid_date($_GET['date_to'] ?? null);
$materialFilter = trim((string) ($_GET['material'] ?? ''));
$containerFilter = (string) ($_GET['container'] ?? '');
$sourceFilter = (string) ($_GET['source'] ?? 'all');
if (!in_array($sourceFilter, ['all', 'device', 'demo', 'manual'], true)) {
    $sourceFilter = 'all';
}
$perPage = (int) ($_GET['per_page'] ?? 20);
if (!in_array($perPage, [10, 20, 50, 100], true)) {
    $perPage = 20;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

$where = ['1 = 1'];
$params = [];

if ($dateFrom) {
    $where[] = 'wr.recorded_at >= :date_from';
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo) {
    $where[] = 'wr.recorded_at <= :date_to';
    $params[':date_to'] = $dateTo . ' 23:59:59';
}
if ($materialFilter !== '') {
    $where[] = 'wr.material_name = :material';
    $params[':material'] = $materialFilter;
}
if (in_array($containerFilter, ['1', '2'], true)) {
    $where[] = 'wr.container_id = :container';
    $params[':container'] = (int) $containerFilter;
}
if ($sourceFilter !== 'all') {
    $where[] = 'wr.source = :source';
    $params[':source'] = $sourceFilter;
}

$whereSql = implode(' AND ', $where);

$aggStmt = db()->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(wr.weight_kg), 0) AS weight,
            COALESCE(SUM(CASE WHEN wr.container_id = 1 THEN wr.weight_kg ELSE 0 END), 0) AS valuable,
            COALESCE(SUM(CASE WHEN wr.container_id = 2 THEN wr.weight_kg ELSE 0 END), 0) AS non_valuable
     FROM waste_records wr
     WHERE $whereSql"
);
$aggStmt->execute($params);
$agg = $aggStmt->fetch() ?: ['total' => 0, 'weight' => 0, 'valuable' => 0, 'non_valuable' => 0];

$pg = paginate((int) $agg['total'], $page, $perPage);

$stmt = db()->prepare(
    "SELECT wr.id, wr.recorded_at, wr.material_name, wr.container_id, wr.weight_kg,
            wr.confidence, wr.status, wr.source, wr.device_id,
            c.code AS container_code, c.name AS container_name, c.category_type
     FROM waste_records wr
     JOIN containers c ON c.id = wr.container_id
     WHERE $whereSql
     ORDER BY wr.recorded_at DESC, wr.id DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

$filters = [
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'material' => $materialFilter,
    'container' => $containerFilter,
    'source' => $sourceFilter,
    'per_page' => $perPage,
];

function history_url(array $overrides = []): string
{
    global $filters;
    $query = array_merge($filters, $overrides);
    $query = array_filter($query, static fn ($v) => $v !== '' && $v !== null);
    return url('history.php') . ($query ? '?' . http_build_query($query) : '');
}

$periodLabel = 'Semua periode';
if ($dateFrom && $dateTo) {
    $periodLabel = format_date($dateFrom) . ' – ' . format_date($dateTo);
} elseif ($dateFrom) {
    $periodLabel = 'Sejak ' . format_date($dateFrom);
} elseif ($dateTo) {
    $periodLabel = 'Sampai ' . format_date($dateTo);
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportStmt = db()->prepare(
        "SELECT wr.id, wr.recorded_at, wr.material_name, wr.container_id, wr.weight_kg,
                wr.confidence, wr.status, wr.source, wr.device_id,
                c.code AS container_code, c.category_type
         FROM waste_records wr
         JOIN containers c ON c.id = wr.container_id
         WHERE $whereSql
         ORDER BY wr.recorded_at DESC, wr.id DESC"
    );
    $exportStmt->execute($params);

    $filename = 'riwayat_smartbin_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No', 'Tanggal Waktu', 'Material', 'Kategori', 'Kontainer', 'Berat (kg)', 'Kepercayaan (%)', 'Status', 'Sumber', 'Device']);
    $no = 1;
    while ($row = $exportStmt->fetch()) {
        fputcsv($out, [
            $no++,
            $row['recorded_at'],
            $row['material_name'],
            $row['category_type'] === 'valuable' ? 'Bernilai Jual' : 'Non-Nilai Jual',
            $row['container_code'],
            number_format((float) $row['weight_kg'], 3, '.', ''),
            number_format((float) $row['confidence'], 2, '.', ''),
            $row['status'],
            source_label($row['source']),
            $row['device_id'],
        ]);
    }
    fclose($out);
    exit;
}

require BASE_PATH . '/includes/header.php';
?>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Total Berat Periode</span>
            <span class="stat-icon"><i class="bi bi-speedometer2"></i></span>
        </div>
        <div class="stat-value"><?= e(format_kg((float) $agg['weight'])) ?></div>
        <div class="stat-foot"><i class="bi bi-calendar-range"></i><span><?= e($periodLabel) ?></span></div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-label">Bernilai Jual</span>
            <span class="stat-icon"><i class="bi bi-gem"></i></span>
        </div>
        <div class="stat-value text-green"><?= e(format_kg((float) $agg['valuable'])) ?></div>
        <div class="stat-foot"><i class="bi bi-inboxes"></i><span>Kontainer 1</span></div>
    </div>

    <div class="stat-card accent-amber">
        <div class="stat-top">
            <span class="stat-label">Non-Nilai Jual</span>
            <span class="stat-icon amber"><i class="bi bi-bag-x"></i></span>
        </div>
        <div class="stat-value text-amber"><?= e(format_kg((float) $agg['non_valuable'])) ?></div>
        <div class="stat-foot"><i class="bi bi-inboxes"></i><span>Kontainer 2</span></div>
    </div>

    <div class="stat-card accent-gray">
        <div class="stat-top">
            <span class="stat-label">Jumlah Catatan</span>
            <span class="stat-icon gray"><i class="bi bi-collection"></i></span>
        </div>
        <div class="stat-value"><?= number_format((int) $agg['total'], 0, ',', '.') ?></div>
        <div class="stat-foot"><i class="bi bi-database-check"></i><span>item tersimpan</span></div>
    </div>
</div>

<section class="panel mt-3">
    <div class="panel-head">
        <div>
            <h2>Riwayat Pengumpulan</h2>
            <p>Filter berdasarkan tanggal, material, kontainer, dan sumber data</p>
        </div>
        <div class="panel-tools">
            <a class="btn btn-sm btn-brand" href="<?= e(history_url(['export' => 'csv', 'page' => null])) ?>">
                <i class="bi bi-filetype-csv me-1"></i>Export CSV
            </a>
        </div>
    </div>

    <form method="get" action="<?= e(url('history.php')) ?>" class="table-toolbar">
        <div style="min-width:150px">
            <label class="form-label mb-1" style="font-size:10.5px">Dari tanggal</label>
            <input type="date" class="form-control" name="date_from" value="<?= e($dateFrom ?? '') ?>">
        </div>
        <div style="min-width:150px">
            <label class="form-label mb-1" style="font-size:10.5px">Sampai tanggal</label>
            <input type="date" class="form-control" name="date_to" value="<?= e($dateTo ?? '') ?>">
        </div>

        <div style="min-width:140px">
            <label class="form-label mb-1" style="font-size:10.5px">Material</label>
            <select class="form-select" name="material">
                <option value="">Semua</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category['material_name']) ?>" <?= $materialFilter === $category['material_name'] ? 'selected' : '' ?>>
                        <?= e($category['material_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="min-width:150px">
            <label class="form-label mb-1" style="font-size:10.5px">Kontainer</label>
            <select class="form-select" name="container">
                <option value="">Semua</option>
                <?php foreach ($containers as $container): ?>
                    <option value="<?= (int) $container['id'] ?>" <?= $containerFilter === (string) $container['id'] ? 'selected' : '' ?>>
                        <?= e($container['code']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="min-width:135px">
            <label class="form-label mb-1" style="font-size:10.5px">Sumber</label>
            <select class="form-select" name="source">
                <option value="all" <?= $sourceFilter === 'all' ? 'selected' : '' ?>>Semua</option>
                <option value="device" <?= $sourceFilter === 'device' ? 'selected' : '' ?>>Perangkat</option>
                <option value="demo" <?= $sourceFilter === 'demo' ? 'selected' : '' ?>>DEMO</option>
                <option value="manual" <?= $sourceFilter === 'manual' ? 'selected' : '' ?>>Manual</option>
            </select>
        </div>

        <div style="min-width:90px">
            <label class="form-label mb-1" style="font-size:10.5px">Per halaman</label>
            <select class="form-select" name="per_page">
                <?php foreach ([10, 20, 50, 100] as $pp): ?>
                    <option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="d-flex gap-2 align-self-end">
            <button type="submit" class="btn btn-brand"><i class="bi bi-funnel me-1"></i>Terapkan</button>
            <a class="btn btn-outline-secondary" href="<?= e(url('history.php')) ?>" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table-modern">
            <thead>
                <tr>
                    <th style="width:56px">No</th>
                    <th>Tanggal &amp; Waktu</th>
                    <th>Material</th>
                    <th>Kategori</th>
                    <th>Kontainer</th>
                    <th>Berat</th>
                    <th>Kepercayaan</th>
                    <th>Status</th>
                    <th>Sumber</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$records): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <i class="bi bi-clock-history"></i>
                                <h3>Riwayat belum tersedia</h3>
                                <p>Belum ada data yang sesuai filter pada periode ini.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($records as $index => $record): ?>
                        <?php
                        $confidence = (float) $record['confidence'];
                        $confidenceClass = $confidence >= 90 ? 'high' : ($confidence >= 75 ? 'mid' : 'low');
                        $statusMap = [
                            'stored'  => ['Tersimpan', 'badge-soft-success'],
                            'pending' => ['Menunggu', 'badge-soft-warning'],
                            'failed'  => ['Gagal', 'badge-soft-danger'],
                        ];
                        $statusInfo = $statusMap[$record['status']] ?? [$record['status'], 'badge-soft-secondary'];
                        ?>
                        <tr>
                            <td class="cell-muted"><?= $pg['offset'] + $index + 1 ?></td>
                            <td><div class="cell-strong"><?= e(format_datetime($record['recorded_at'])) ?></div></td>
                            <td>
                                <div class="cell-strong"><?= e($record['material_name']) ?></div>
                                <div class="cell-muted"><?= e($record['device_id'] ?: '—') ?></div>
                            </td>
                            <td><?= category_badge($record['category_type']) ?></td>
                            <td>
                                <span class="badge <?= (int) $record['container_id'] === 1 ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                                    <?= e($record['container_code']) ?>
                                </span>
                                <div class="cell-muted mt-1"><?= e($record['container_name']) ?></div>
                            </td>
                            <td class="cell-strong"><?= e(format_kg($record['weight_kg'])) ?></td>
                            <td>
                                <span class="confidence <?= $confidenceClass ?>">
                                    <span class="meter"><span style="width:<?= min(100, max(0, $confidence)) ?>%"></span></span>
                                    <span><?= e(format_number($confidence, 1)) ?>%</span>
                                </span>
                            </td>
                            <td><span class="badge <?= e($statusInfo[1]) ?>"><?= e($statusInfo[0]) ?></span></td>
                            <td><?= source_badge($record['source']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="pagination-bar">
        <span>Menampilkan <?= $pg['from'] ?>–<?= $pg['to'] ?> dari <?= number_format($pg['total'], 0, ',', '.') ?> data</span>
        <?php if ($pg['pages'] > 1): ?>
            <nav aria-label="Pagination riwayat">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?= $pg['page'] <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(history_url(['page' => max(1, $pg['page'] - 1)])) ?>"><i class="bi bi-chevron-left"></i></a>
                    </li>
                    <?php
                    $start = max(1, $pg['page'] - 2);
                    $end = min($pg['pages'], $pg['page'] + 2);
                    if ($start > 1) {
                        echo '<li class="page-item"><a class="page-link" href="' . e(history_url(['page' => 1])) . '">1</a></li>';
                        if ($start > 2) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                    }
                    for ($p = $start; $p <= $end; $p++) {
                        echo '<li class="page-item ' . ($p === $pg['page'] ? 'active' : '') . '">'
                            . '<a class="page-link" href="' . e(history_url(['page' => $p])) . '">' . $p . '</a></li>';
                    }
                    if ($end < $pg['pages']) {
                        if ($end < $pg['pages'] - 1) echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                        echo '<li class="page-item"><a class="page-link" href="' . e(history_url(['page' => $pg['pages']])) . '">' . $pg['pages'] . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?= $pg['page'] >= $pg['pages'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(history_url(['page' => min($pg['pages'], $pg['page'] + 1)])) ?>"><i class="bi bi-chevron-right"></i></a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/includes/footer.php'; ?>
