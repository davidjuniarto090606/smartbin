<?php
/**
 * SMARTBIN IoT - Data Klasifikasi Sampah
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

require_login();

$pageTitle = 'Data Klasifikasi Sampah';
$pageSubtitle = 'Seluruh hasil klasifikasi material dari perangkat dan simulasi';
$activePage = 'classifications';

$categories = get_categories(false);
$containers = get_containers();

$search = trim((string) ($_GET['search'] ?? ''));
$materialFilter = trim((string) ($_GET['material'] ?? ''));
$containerFilter = (string) ($_GET['container'] ?? '');
$sourceFilter = (string) ($_GET['source'] ?? current_source());
if (!in_array($sourceFilter, ['all', 'device', 'demo', 'manual'], true)) {
    $sourceFilter = current_source();
}
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($statusFilter, ['', 'stored', 'pending', 'failed'], true)) {
    $statusFilter = '';
}
$perPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [10, 25, 50, 100], true)) {
    $perPage = 10;
}
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['1 = 1'];
$params = [];

if ($search !== '') {
    $where[] = '(wr.material_name LIKE :search OR wr.device_id LIKE :search OR wr.status LIKE :search)';
    $params[':search'] = '%' . $search . '%';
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
if ($statusFilter !== '') {
    $where[] = 'wr.status = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(wr.weight_kg), 0) AS weight FROM waste_records wr WHERE $whereSql");
$countStmt->execute($params);
$countRow = $countStmt->fetch() ?: ['total' => 0, 'weight' => 0];

$pg = paginate((int) $countRow['total'], $page, $perPage);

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
    'search' => $search,
    'material' => $materialFilter,
    'container' => $containerFilter,
    'source' => $sourceFilter,
    'status' => $statusFilter,
    'per_page' => $perPage,
];

function classifications_url(array $overrides = []): string
{
    global $filters;
    $query = array_merge($filters, $overrides);
    $query = array_filter($query, static fn ($v) => $v !== '' && $v !== null);
    return url('classifications.php') . ($query ? '?' . http_build_query($query) : '');
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportStmt = db()->prepare(
        "SELECT wr.id, wr.recorded_at, wr.material_name, wr.container_id, wr.weight_kg,
                wr.confidence, wr.status, wr.source,
                c.code AS container_code, c.category_type
         FROM waste_records wr
         JOIN containers c ON c.id = wr.container_id
         WHERE $whereSql
         ORDER BY wr.recorded_at DESC, wr.id DESC"
    );
    $exportStmt->execute($params);

    $filename = 'klasifikasi_smartbin_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No', 'Tanggal Waktu', 'Material', 'Kategori', 'Kontainer', 'Berat (kg)', 'Kepercayaan AI (%)', 'Status', 'Sumber']);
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
        ]);
    }
    fclose($out);
    exit;
}

$pageScripts = '';

require BASE_PATH . '/includes/header.php';
?>

<div class="row g-3 mb-1">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Data Sesuai Filter</span>
                <span class="stat-icon"><i class="bi bi-funnel-fill"></i></span>
            </div>
            <div class="stat-value"><?= number_format((int) $countRow['total'], 0, ',', '.') ?></div>
            <div class="stat-foot"><i class="bi bi-collection"></i><span>catatan ditemukan</span></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Total Berat Filter</span>
                <span class="stat-icon"><i class="bi bi-speedometer"></i></span>
            </div>
            <div class="stat-value text-green"><?= e(format_kg((float) $countRow['weight'])) ?></div>
            <div class="stat-foot"><i class="bi bi-check2-circle"></i><span>akumulasi berat</span></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card accent-amber">
            <div class="stat-top">
                <span class="stat-label">Sumber Aktif</span>
                <span class="stat-icon amber"><i class="bi bi-broadcast"></i></span>
            </div>
            <div class="stat-value" style="font-size:19px">
                <?= $sourceFilter === 'all' ? 'Semua Sumber' : e(source_label($sourceFilter)) ?>
            </div>
            <div class="stat-foot">
                <?= $sourceFilter === 'demo' ? '<span class="badge badge-soft-warning">DATA DEMO</span>' : '<i class="bi bi-shield-check"></i><span>Data terpisah per sumber</span>' ?>
            </div>
        </div>
    </div>
</div>

<section class="panel mt-3">
    <div class="panel-head">
        <div>
            <h2>Data Klasifikasi</h2>
            <p>Gunakan pencarian, filter kategori, kontainer, dan sumber data</p>
        </div>
        <div class="panel-tools">
            <a class="btn btn-sm btn-brand-soft" href="<?= e(classifications_url(['export' => 'csv', 'page' => null])) ?>">
                <i class="bi bi-filetype-csv me-1"></i>Export CSV
            </a>
        </div>
    </div>

    <form method="get" action="<?= e(url('classifications.php')) ?>" class="table-toolbar">
        <div class="search-group">
            <i class="bi bi-search"></i>
            <input type="search" class="form-control" name="search" value="<?= e($search) ?>" placeholder="Cari material atau device...">
        </div>

        <select class="form-select" name="material" style="max-width:150px">
            <option value="">Semua Material</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e($category['material_name']) ?>" <?= $materialFilter === $category['material_name'] ? 'selected' : '' ?>>
                    <?= e($category['material_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="form-select" name="container" style="max-width:160px">
            <option value="">Semua Kontainer</option>
            <?php foreach ($containers as $container): ?>
                <option value="<?= (int) $container['id'] ?>" <?= $containerFilter === (string) $container['id'] ? 'selected' : '' ?>>
                    <?= e($container['code']) ?> · <?= e($container['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select class="form-select" name="source" style="max-width:140px">
            <option value="all" <?= $sourceFilter === 'all' ? 'selected' : '' ?>>Semua Sumber</option>
            <option value="device" <?= $sourceFilter === 'device' ? 'selected' : '' ?>>Perangkat</option>
            <option value="demo" <?= $sourceFilter === 'demo' ? 'selected' : '' ?>>DEMO</option>
            <option value="manual" <?= $sourceFilter === 'manual' ? 'selected' : '' ?>>Manual</option>
        </select>

        <select class="form-select" name="status" style="max-width:150px">
            <option value="">Semua Status</option>
            <option value="stored" <?= $statusFilter === 'stored' ? 'selected' : '' ?>>Tersimpan</option>
            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Menunggu</option>
            <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Gagal</option>
        </select>

        <select class="form-select" name="per_page" style="max-width:100px">
            <?php foreach ([10, 25, 50, 100] as $pp): ?>
                <option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?>/hal</option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn btn-brand"><i class="bi bi-funnel me-1"></i>Terapkan</button>
        <a href="<?= e(url('classifications.php')) ?>" class="btn btn-outline-secondary" title="Reset filter"><i class="bi bi-arrow-counterclockwise"></i></a>
    </form>

    <div class="table-wrap">
        <table class="table-modern">
            <thead>
                <tr>
                    <th style="width:56px">No</th>
                    <th>Tanggal &amp; Waktu</th>
                    <th>Nama Material</th>
                    <th>Kategori Material</th>
                    <th>Jenis Kontainer</th>
                    <th>Berat</th>
                    <th>Tingkat Kepercayaan AI</th>
                    <th>Status Penyimpanan</th>
                    <th>Sumber</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$records): ?>
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <i class="bi bi-search"></i>
                                <h3>Tidak ada data</h3>
                                <p>Ubah filter atau pastikan perangkat sudah mengirim data.</p>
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
            <nav aria-label="Pagination data klasifikasi">
                <ul class="pagination pagination-sm">
                    <li class="page-item <?= $pg['page'] <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(classifications_url(['page' => max(1, $pg['page'] - 1)])) ?>"><i class="bi bi-chevron-left"></i></a>
                    </li>
                    <?php
                    $start = max(1, $pg['page'] - 2);
                    $end = min($pg['pages'], $pg['page'] + 2);
                    if ($start > 1) {
                        echo '<li class="page-item"><a class="page-link" href="' . e(classifications_url(['page' => 1])) . '">1</a></li>';
                        if ($start > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                        }
                    }
                    for ($p = $start; $p <= $end; $p++) {
                        echo '<li class="page-item ' . ($p === $pg['page'] ? 'active' : '') . '">'
                            . '<a class="page-link" href="' . e(classifications_url(['page' => $p])) . '">' . $p . '</a></li>';
                    }
                    if ($end < $pg['pages']) {
                        if ($end < $pg['pages'] - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">…</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="' . e(classifications_url(['page' => $pg['pages']])) . '">' . $pg['pages'] . '</a></li>';
                    }
                    ?>
                    <li class="page-item <?= $pg['page'] >= $pg['pages'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e(classifications_url(['page' => min($pg['pages'], $pg['page'] + 1)])) ?>"><i class="bi bi-chevron-right"></i></a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</section>

<?php require BASE_PATH . '/includes/footer.php'; ?>
