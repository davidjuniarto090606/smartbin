<?php
/**
 * SMARTBIN IoT - Pengaturan
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

require_login();

$user = auth_user();
$currentUserId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $redirectHash = 'profile';

    try {
        switch ($action) {
            case 'update_profile':
                $fullName = trim((string) ($_POST['full_name'] ?? ''));
                $username = trim((string) ($_POST['username'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));

                if ($fullName === '' || mb_strlen($fullName) > 100) {
                    throw new RuntimeException('Nama lengkap wajib diisi (maks. 100 karakter).');
                }
                if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                    throw new RuntimeException('Username 3-50 karakter, hanya huruf, angka, titik, garis bawah, atau strip.');
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Format email tidak valid.');
                }
                $stmt = db()->prepare('SELECT id FROM users WHERE username = :u AND id <> :id LIMIT 1');
                $stmt->execute([':u' => $username, ':id' => $currentUserId]);
                if ($stmt->fetch()) {
                    throw new RuntimeException('Username sudah digunakan oleh akun lain.');
                }

                $stmt = db()->prepare('UPDATE users SET full_name = :n, username = :u, email = :e WHERE id = :id');
                $stmt->execute([
                    ':n' => $fullName,
                    ':u' => $username,
                    ':e' => $email !== '' ? $email : null,
                    ':id' => $currentUserId,
                ]);

                $_SESSION['user']['full_name'] = $fullName;
                $_SESSION['user']['username'] = $username;
                $_SESSION['user']['email'] = $email !== '' ? $email : null;

                flash('success', 'Profil admin berhasil diperbarui.');
                $redirectHash = 'profile';
                break;

            case 'update_password':
                $currentPassword = (string) ($_POST['current_password'] ?? '');
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

                $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
                $stmt->execute([':id' => $currentUserId]);
                $row = $stmt->fetch();

                if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
                    throw new RuntimeException('Password saat ini tidak sesuai.');
                }
                if (strlen($newPassword) < 8) {
                    throw new RuntimeException('Password baru minimal 8 karakter.');
                }
                if ($newPassword !== $confirmPassword) {
                    throw new RuntimeException('Konfirmasi password baru tidak sama.');
                }
                if ($newPassword === $currentPassword) {
                    throw new RuntimeException('Password baru harus berbeda dari password saat ini.');
                }

                $stmt = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
                $stmt->execute([
                    ':h' => password_hash($newPassword, PASSWORD_DEFAULT),
                    ':id' => $currentUserId,
                ]);

                flash('success', 'Password berhasil diubah.');
                $redirectHash = 'password';
                break;

            case 'update_capacity':
                foreach ([1, 2] as $containerId) {
                    $capacity = post_float('capacity_' . $containerId, 0);
                    if ($capacity <= 0 || $capacity > 1000) {
                        throw new RuntimeException('Kapasitas kontainer ' . $containerId . ' harus antara 0.1 dan 1000 kg.');
                    }

                    $stmt = db()->prepare('UPDATE containers SET capacity_kg = :cap WHERE id = :id');
                    $stmt->execute([':cap' => round($capacity, 2), ':id' => $containerId]);

                    $statusStmt = db()->prepare('SELECT source, current_weight_kg FROM container_status WHERE container_id = :id');
                    $statusStmt->execute([':id' => $containerId]);
                    foreach ($statusStmt->fetchAll() as $statusRow) {
                        sync_container_status(
                            $containerId,
                            $statusRow['source'],
                            (float) $statusRow['current_weight_kg'],
                            $capacity
                        );
                    }
                }

                flash('success', 'Kapasitas kontainer berhasil diperbarui.');
                $redirectHash = 'capacity';
                break;

            case 'update_esp32':
                $deviceId = trim((string) ($_POST['device_id'] ?? ''));
                $deviceName = trim((string) ($_POST['device_name'] ?? ''));
                $apiKey = trim((string) ($_POST['api_key'] ?? ''));
                $threshold = post_float('full_threshold', 90);
                $timeout = post_int('offline_timeout', 120);
                $serverUrl = trim((string) ($_POST['esp32_server_url'] ?? ''));

                if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $deviceId)) {
                    throw new RuntimeException('Device ID 3-64 karakter, hanya huruf, angka, titik, garis bawah, atau strip.');
                }
                if ($deviceName === '' || mb_strlen($deviceName) > 100) {
                    throw new RuntimeException('Nama perangkat wajib diisi (maks. 100 karakter).');
                }
                if (strlen($apiKey) < 16 || strlen($apiKey) > 128 || preg_match('/\s/', $apiKey)) {
                    throw new RuntimeException('API Key minimal 16 karakter, maksimal 128, tanpa spasi.');
                }
                if ($threshold < 50 || $threshold > 100) {
                    throw new RuntimeException('Ambang penuh harus antara 50% dan 100%.');
                }
                if ($timeout < 30 || $timeout > 3600) {
                    throw new RuntimeException('Timeout offline harus antara 30 dan 3600 detik.');
                }
                if ($serverUrl !== '' && !filter_var($serverUrl, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException('URL server ESP32 tidak valid.');
                }

                set_setting('device_id', $deviceId);
                set_setting('device_name', $deviceName);
                set_setting('api_key', $apiKey);
                set_setting('full_threshold', (string) $threshold);
                set_setting('offline_timeout', (string) $timeout);
                set_setting('esp32_server_url', $serverUrl);

                $update = db()->prepare(
                    'INSERT INTO device_status (device_id, device_name)
                     VALUES (:id, :name)
                     ON DUPLICATE KEY UPDATE device_name = VALUES(device_name)'
                );
                $update->execute([':id' => $deviceId, ':name' => $deviceName]);

                flash('success', 'Pengaturan koneksi ESP32 berhasil disimpan.');
                $redirectHash = 'esp32';
                break;

            case 'update_system':
                $appName = trim((string) ($_POST['app_name'] ?? ''));
                $tagline = trim((string) ($_POST['app_tagline'] ?? ''));
                $organization = trim((string) ($_POST['organization'] ?? ''));
                $footer = trim((string) ($_POST['footer_text'] ?? ''));

                if ($appName === '' || mb_strlen($appName) > 60) {
                    throw new RuntimeException('Nama aplikasi wajib diisi (maks. 60 karakter).');
                }
                if (mb_strlen($tagline) > 120) {
                    throw new RuntimeException('Tagline maksimal 120 karakter.');
                }
                if (mb_strlen($organization) > 100) {
                    throw new RuntimeException('Nama organisasi maksimal 100 karakter.');
                }
                if ($footer === '' || mb_strlen($footer) > 150) {
                    throw new RuntimeException('Footer wajib diisi (maks. 150 karakter).');
                }

                set_setting('app_name', $appName);
                set_setting('app_tagline', $tagline);
                set_setting('organization', $organization);
                set_setting('footer_text', $footer);

                flash('success', 'Informasi sistem berhasil diperbarui.');
                $redirectHash = 'system';
                break;

            default:
                throw new RuntimeException('Aksi pengaturan tidak dikenal.');
        }
    } catch (Throwable $e) {
        flash('danger', $e->getMessage());
    }

    redirect('settings.php#' . $redirectHash);
}

$pageTitle = 'Pengaturan';
$pageSubtitle = 'Profil admin, kapasitas kontainer, koneksi ESP32, dan informasi sistem';
$activePage = 'settings';

$freshUser = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
$freshUser->execute([':id' => $currentUserId]);
$profile = $freshUser->fetch() ?: [];

$containers = get_containers();
$device = get_device_status();
$apiKey = (string) get_setting('api_key', '');
$threshold = full_threshold();
$timeout = offline_timeout();
$demoMode = is_demo_mode();
$lastDemo = get_setting('last_demo_generated');

$demoStmt = db()->query("SELECT COUNT(*) AS c, COALESCE(SUM(weight_kg), 0) AS w FROM waste_records WHERE source = 'demo'");
$demoStats = $demoStmt->fetch() ?: ['c' => 0, 'w' => 0];

$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$computedBase = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($scriptDir === '' ? '' : $scriptDir);
$siteBase = APP_URL !== '' ? APP_URL : $computedBase;

require BASE_PATH . '/includes/header.php';
?>

<div class="settings-grid">
    <aside class="settings-nav">
        <a href="#profile" class="active"><i class="bi bi-person-badge"></i>Profil Admin</a>
        <a href="#password"><i class="bi bi-shield-lock"></i>Password</a>
        <a href="#capacity"><i class="bi bi-inboxes"></i>Kapasitas Kontainer</a>
        <a href="#esp32"><i class="bi bi-cpu"></i>Koneksi ESP32</a>
        <a href="#system"><i class="bi bi-sliders"></i>Informasi Sistem</a>
        <a href="#demo"><i class="bi bi-stars"></i>Mode Demo</a>
    </aside>

    <div>
        <section class="panel settings-card" id="profile">
            <div class="panel-head">
                <div>
                    <h2>Profil Admin</h2>
                    <p>Informasi akun yang digunakan untuk login</p>
                </div>
                <span class="badge badge-soft-success"><?= e(ucfirst($profile['role'] ?? 'admin')) ?></span>
            </div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="panel-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="full_name">Nama Lengkap</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100"
                               value="<?= e($profile['full_name'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="usernameProfile">Username</label>
                        <div class="input-group">
                            <span class="input-group-text">@</span>
                            <input type="text" class="form-control" id="usernameProfile" name="username" maxlength="50"
                                   value="<?= e($profile['username'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="150"
                               value="<?= e($profile['email'] ?? '') ?>" placeholder="admin@smartbin.local">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Login Terakhir</label>
                        <input type="text" class="form-control" value="<?= e(format_datetime($profile['last_login_at'] ?? null)) ?>" readonly>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Simpan Profil</button>
                </div>
            </form>
        </section>

        <section class="panel settings-card" id="password">
            <div class="panel-head">
                <div>
                    <h2>Ubah Password</h2>
                    <p>Gunakan password kuat minimal 8 karakter</p>
                </div>
            </div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="panel-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_password">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="current_password">Password Saat Ini</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="new_password">Password Baru</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="confirm_password">Konfirmasi Password Baru</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required autocomplete="new-password">
                    </div>
                </div>
                <div class="form-text mt-2">Password disimpan menggunakan bcrypt (password_hash), tidak pernah disimpan sebagai teks biasa.</div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-brand"><i class="bi bi-key me-1"></i>Ubah Password</button>
                </div>
            </form>
        </section>

        <section class="panel settings-card" id="capacity">
            <div class="panel-head">
                <div>
                    <h2>Kapasitas Kontainer</h2>
                    <p>Tepat dua kontainer sesuai aturan sistem SmartBin</p>
                </div>
            </div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="panel-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_capacity">
                <div class="row g-3">
                    <?php foreach ($containers as $container): ?>
                        <div class="col-md-6">
                            <div class="bin-metric" style="padding:16px">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge <?= $container['id'] === 1 ? 'badge-soft-success' : 'badge-soft-warning' ?>">
                                        <?= e($container['code']) ?>
                                    </span>
                                    <?= category_badge($container['category_type']) ?>
                                </div>
                                <label class="form-label" for="capacity_<?= (int) $container['id'] ?>">
                                    <?= e($container['name']) ?> (kg)
                                </label>
                                <input type="number" step="0.1" min="0.1" max="1000" class="form-control"
                                       id="capacity_<?= (int) $container['id'] ?>"
                                       name="capacity_<?= (int) $container['id'] ?>"
                                       value="<?= e(number_format((float) $container['capacity_kg'], 2, '.', '')) ?>"
                                       required>
                                <div class="form-text mt-1">
                                    Material:
                                    <?php
                                    $names = array_map(
                                        static fn ($c) => $c['material_name'],
                                        array_filter(get_categories(false), static fn ($c) => (int) $c['container_id'] === (int) $container['id'])
                                    );
                                    echo e(implode(', ', $names));
                                    ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="alert alert-info d-flex align-items-center gap-2 mt-3 mb-0" style="font-size:12px">
                    <i class="bi bi-info-circle-fill"></i>
                    <span>Perubahan kapasitas langsung menghitung ulang persentase dan status penuh kedua kontainer.</span>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Simpan Kapasitas</button>
                </div>
            </form>
        </section>

        <section class="panel settings-card" id="esp32">
            <div class="panel-head">
                <div>
                    <h2>Koneksi ESP32 &amp; API</h2>
                    <p>API Key diperlukan perangkat untuk mengirim data</p>
                </div>
                <span class="status-dot <?= $device && $device['is_online'] ? 'is-online' : 'is-offline' ?>"></span>
            </div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="panel-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_esp32">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="device_id">Device ID</label>
                        <input type="text" class="form-control" id="device_id" name="device_id" maxlength="64"
                               value="<?= e(get_setting('device_id', 'SMARTBIN-ESP32-01')) ?>" required>
                        <div class="form-text">Harus sama dengan DEVICE_ID pada firmware ESP32.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="device_name">Nama Perangkat</label>
                        <input type="text" class="form-control" id="device_name" name="device_name" maxlength="100"
                               value="<?= e(get_setting('device_name', 'SmartBin ESP32 Utama')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="api_key">API Key Perangkat</label>
                        <div class="input-group">
                            <input type="password" class="form-control input-api-key" id="api_key" name="api_key"
                                   minlength="16" maxlength="128" value="<?= e($apiKey) ?>" required>
                            <button class="btn btn-outline-secondary" type="button" id="toggleApiKey" aria-label="Tampilkan API key">
                                <i class="bi bi-eye"></i>
                            </button>
                            <button class="btn btn-outline-secondary" type="button" id="generateApiKey" title="Generate API key baru">
                                <i class="bi bi-arrow-repeat"></i>
                            </button>
                        </div>
                        <div class="form-text">
                            Jangan gunakan nilai default di lingkungan nyata. API key juga dipakai pada header
                            <span class="code-inline">X-API-Key</span> request ESP32.
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="full_threshold">Ambang Penuh (%)</label>
                        <input type="number" step="1" min="50" max="100" class="form-control" id="full_threshold"
                               name="full_threshold" value="<?= e(format_number($threshold, 0)) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="offline_timeout">Timeout Offline (detik)</label>
                        <input type="number" step="1" min="30" max="3600" class="form-control" id="offline_timeout"
                               name="offline_timeout" value="<?= (int) $timeout ?>" required>
                        <div class="form-text">Perangkat dianggap offline jika tidak mengirim data melewati batas ini.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="esp32_server_url">URL Server untuk ESP32</label>
                        <input type="url" class="form-control" id="esp32_server_url" name="esp32_server_url"
                               value="<?= e(get_setting('esp32_server_url', $siteBase)) ?>" placeholder="http://192.168.1.10/smart_bin">
                        <div class="form-text">Disimpan sebagai catatan konfigurasi firmware.</div>
                    </div>
                </div>

                <div class="divider"></div>

                <h3 class="section-title"><i class="bi bi-link-45deg"></i>Endpoint API</h3>
                <div class="row g-2" style="font-size:11.5px">
                    <div class="col-md-6"><span class="code-inline">POST</span> <?= e($siteBase) ?>/api/waste.php</div>
                    <div class="col-md-6"><span class="code-inline">POST</span> <?= e($siteBase) ?>/api/container-status.php</div>
                    <div class="col-md-6"><span class="code-inline">POST</span> <?= e($siteBase) ?>/api/device-status.php</div>
                    <div class="col-md-6"><span class="code-inline">GET</span> <?= e($siteBase) ?>/api/dashboard.php</div>
                    <div class="col-md-6"><span class="code-inline">GET</span> <?= e($siteBase) ?>/api/containers.php</div>
                    <div class="col-md-6"><span class="code-inline">GET</span> <?= e($siteBase) ?>/api/status.php</div>
                </div>

                <div class="mt-3">
                    <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Simpan Koneksi</button>
                </div>
            </form>
        </section>

        <section class="panel settings-card" id="system">
            <div class="panel-head">
                <div>
                    <h2>Informasi Sistem</h2>
                    <p>Nama aplikasi dan identitas pada footer</p>
                </div>
            </div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="panel-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_system">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="app_name">Nama Aplikasi</label>
                        <input type="text" class="form-control" id="app_name" name="app_name" maxlength="60"
                               value="<?= e(get_setting('app_name', APP_NAME)) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="organization">Organisasi</label>
                        <input type="text" class="form-control" id="organization" name="organization" maxlength="100"
                               value="<?= e(get_setting('organization', 'PBL Teknik Informatika')) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="app_tagline">Tagline</label>
                        <input type="text" class="form-control" id="app_tagline" name="app_tagline" maxlength="120"
                               value="<?= e(get_setting('app_tagline', 'Sistem Pengelolaan Limbah Berbasis IoT')) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="footer_text">Teks Footer</label>
                        <input type="text" class="form-control" id="footer_text" name="footer_text" maxlength="150"
                               value="<?= e(get_setting('footer_text', 'SMARTBIN IoT © 2026 | PBL Teknik Informatika')) ?>" required>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-brand"><i class="bi bi-save me-1"></i>Simpan Informasi</button>
                </div>
            </form>
        </section>

        <section class="panel settings-card" id="demo">
            <div class="panel-head">
                <div>
                    <h2>Mode Demo</h2>
                    <p>Data simulasi terpisah dari data perangkat asli</p>
                </div>
                <span class="mode-pill <?= $demoMode ? 'mode-demo' : 'mode-live' ?>">
                    <span class="dot"></span><?= $demoMode ? 'DEMO AKTIF' : 'NONAKTIF' ?>
                </span>
            </div>
            <div class="panel-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="bin-metric">
                            <span>Catatan Demo</span>
                            <strong><?= number_format((int) $demoStats['c'], 0, ',', '.') ?> item</strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="bin-metric">
                            <span>Berat Demo</span>
                            <strong><?= e(format_kg((float) $demoStats['w'])) ?></strong>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="bin-metric">
                            <span>Terakhir dibuat</span>
                            <strong style="font-size:12.5px"><?= e($lastDemo ? format_datetime($lastDemo) : 'Belum pernah') ?></strong>
                        </div>
                    </div>
                </div>

                <div class="alert alert-warning d-flex gap-2" style="font-size:12px">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span>
                        Saat mode demo aktif, dashboard, monitoring, klasifikasi, dan laporan menampilkan data
                        <strong>source = demo</strong>. Data perangkat asli tetap tersimpan dan tidak dihapus.
                        Jika perangkat mengirim data baru, mode demo otomatis dimatikan.
                    </span>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <?php if ($demoMode): ?>
                        <button class="btn btn-brand" data-demo-action="generate"><i class="bi bi-arrow-repeat me-1"></i>Generate Ulang Data Demo</button>
                        <button class="btn btn-outline-secondary" data-demo-action="disable"><i class="bi bi-stop-circle me-1"></i>Matikan Mode Demo</button>
                        <button class="btn btn-soft-danger" data-demo-action="reset"><i class="bi bi-trash3 me-1"></i>Hapus Data Demo</button>
                    <?php else: ?>
                        <button class="btn btn-brand" data-demo-action="generate"><i class="bi bi-stars me-1"></i>Aktifkan &amp; Isi Data Demo</button>
                        <button class="btn btn-outline-secondary" data-demo-action="enable"><i class="bi bi-toggle-on me-1"></i>Aktifkan Mode Demo Saja</button>
                    <?php endif; ?>
                </div>

                <div class="form-text mt-3">
                    Data dummy hanya dibuat untuk kebutuhan presentasi. Gunakan tombol hapus sebelum pengujian perangkat nyata.
                </div>
            </div>
        </section>
    </div>
</div>

<?php
$pageScripts = <<<'HTML'
<script>
    (function () {
        const toggle = document.getElementById('toggleApiKey');
        const input = document.getElementById('api_key');
        if (toggle && input) {
            toggle.addEventListener('click', function () {
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            });
        }

        const generate = document.getElementById('generateApiKey');
        if (generate && input) {
            generate.addEventListener('click', function () {
                if (!window.crypto || !window.crypto.getRandomValues) return;
                const bytes = new Uint8Array(24);
                window.crypto.getRandomValues(bytes);
                const hex = Array.from(bytes).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
                input.value = 'sb_' + hex;
                input.type = 'text';
                SB.toast('API key baru dibuat. Klik Simpan Koneksi untuk menerapkan.', 'info');
            });
        }

        document.querySelectorAll('.settings-nav a').forEach(function (link) {
            link.addEventListener('click', function () {
                document.querySelectorAll('.settings-nav a').forEach(function (l) { l.classList.remove('active'); });
                link.classList.add('active');
            });
        });
    })();
</script>
HTML;

require BASE_PATH . '/includes/footer.php';
?>
