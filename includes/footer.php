<?php
/**
 * SMARTBIN IoT - Layout footer
 * Variabel opsional: $pageScripts (string HTML)
 */

declare(strict_types=1);

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

$footerText = get_setting('footer_text', 'SMARTBIN IoT © 2026 | PBL Teknik Informatika');
?>
        </main>

        <footer class="app-footer">
            <span><?= e($footerText) ?></span>
            <span class="footer-meta">
                <i class="bi bi-shield-lock"></i> Admin Panel
                <span class="footer-sep">·</span>
                <span id="footerClock"><?= e(date('d/m/Y H:i')) ?></span>
            </span>
        </footer>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastContainer"></div>

<script src="<?= e(url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.js')) ?>"></script>
<script>
    window.SMARTBIN = {
        baseUrl: <?= json_encode(url(''), JSON_UNESCAPED_SLASHES) ?>,
        csrfToken: <?= json_encode(csrf_token(), JSON_UNESCAPED_SLASHES) ?>,
        demoMode: <?= is_demo_mode() ? 'true' : 'false' ?>,
        fullThreshold: <?= json_encode(full_threshold()) ?>,
        pollInterval: 15000
    };
</script>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= (int) @filemtime(BASE_PATH . '/assets/js/app.js') ?>"></script>
<?= $pageScripts ?? '' ?>
</body>
</html>
