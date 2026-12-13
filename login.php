<?php
/**
 * SMARTBIN IoT - Login Admin
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

require_guest();

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'first' => time()];
    if (($attempts['count'] ?? 0) >= 6 && (time() - (int) ($attempts['first'] ?? 0)) < 600) {
        $error = 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (login_attempt($username, $password)) {
        unset($_SESSION['login_attempts']);
        flash('success', 'Selamat datang, ' . ($_SESSION['user']['full_name'] ?? 'Administrator') . '.');
        redirect('dashboard.php');
    } else {
        if ((time() - (int) ($attempts['first'] ?? 0)) > 600) {
            $attempts = ['count' => 0, 'first' => time()];
        }
        $attempts['count'] = (int) ($attempts['count'] ?? 0) + 1;
        $attempts['first'] = $attempts['first'] ?? time();
        $_SESSION['login_attempts'] = $attempts;

        $error = 'Username atau password salah.';
    }
}

$appName = get_setting('app_name', APP_NAME);
$tagline = get_setting('app_tagline', 'Sistem Pengelolaan Limbah Berbasis IoT');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#14532d">
    <title>Login Admin · <?= e($appName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/logo.svg')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(BASE_PATH . '/assets/css/style.css') ?>">
</head>
<body>

<div class="login-page">
    <section class="login-visual">
        <div class="login-brand">
            <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="Logo SmartBin" width="46" height="46">
            <div>
                <strong><?= e($appName) ?></strong>
                <span>IoT Waste Monitoring</span>
            </div>
        </div>

        <div class="login-copy">
            <span class="badge-iot"><i class="bi bi-cpu"></i> ESP32 · Computer Vision Ready</span>
            <h1>Kelola limbah dengan data yang akurat.</h1>
            <p>
                SmartBin memilah sampah ke dalam dua kontainer: material bernilai jual
                (PCB, tembaga, kuningan, aluminium) dan sampah non-nilai jual
                (daun, kertas, plastik). Pantau kapasitas, riwayat, dan statistik
                pengumpulan secara real-time.
            </p>
            <div class="login-badges">
                <span><i class="bi bi-inboxes"></i> 2 Kontainer</span>
                <span><i class="bi bi-graph-up-arrow"></i> Statistik Otomatis</span>
                <span><i class="bi bi-shield-check"></i> REST API Aman</span>
            </div>
        </div>

        <div class="small text-white-50 position-relative" style="z-index:1;">
            <?= e(get_setting('organization', 'PBL Teknik Informatika')) ?> · <?= date('Y') ?>
        </div>
    </section>

    <section class="login-form-side">
        <div class="login-card">
            <h2>Masuk ke Dashboard</h2>
            <p class="sub">Gunakan akun administrator untuk mengakses panel SmartBin.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2" role="alert">
                    <i class="bi bi-x-circle-fill"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="on" novalidate>
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="username" name="username"
                               value="<?= e($username) ?>" placeholder="Masukkan username"
                               autocomplete="username" required autofocus>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="Masukkan password" autocomplete="current-password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePassword" tabindex="-1" aria-label="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand btn-lg w-100 mt-2">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Login
                </button>
            </form>

            <div class="demo-credential">
                <i class="bi bi-info-circle me-1"></i>
                Akun demo hasil import database: <strong>admin</strong> / <strong>admin123</strong>.
                Ganti password setelah login pertama.
            </div>

            <div class="login-footer">
                <?= e($tagline) ?><br>
                <?= e($appName) ?> © <?= date('Y') ?>
            </div>
        </div>
    </section>
</div>

<script>
    (function () {
        const btn = document.getElementById('togglePassword');
        const input = document.getElementById('password');
        if (!btn || !input) return;
        btn.addEventListener('click', function () {
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.innerHTML = isPassword ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            btn.setAttribute('aria-label', isPassword ? 'Sembunyikan password' : 'Tampilkan password');
        });
    })();
</script>
</body>
</html>
