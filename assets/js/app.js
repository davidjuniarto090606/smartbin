/* =====================================================================
   SMARTBIN IoT - Global app script
   ===================================================================== */
(function () {
    'use strict';

    const CONFIG = window.SMARTBIN || {};
    const baseUrl = (CONFIG.baseUrl || '').replace(/\/$/, '');
    const csrfToken = CONFIG.csrfToken || '';

    const SB = {
        url(path) {
            const clean = String(path || '').replace(/^\//, '');
            return baseUrl ? baseUrl + '/' + clean : clean;
        },

        async api(path, options = {}) {
            const headers = Object.assign(
                { 'Accept': 'application/json' },
                options.headers || {}
            );

            if (csrfToken && options.method && options.method.toUpperCase() !== 'GET') {
                headers['X-CSRF-Token'] = csrfToken;
            }

            const response = await fetch(SB.url(path), Object.assign({}, options, {
                headers,
                credentials: 'same-origin'
            }));

            let data = null;
            const contentType = response.headers.get('content-type') || '';
            if (contentType.includes('application/json')) {
                data = await response.json();
            } else {
                const text = await response.text();
                data = { success: false, message: 'Respon server tidak valid.', raw: text };
            }

            if (!response.ok) {
                const error = new Error(data && data.message ? data.message : 'Permintaan gagal (' + response.status + ')');
                error.status = response.status;
                error.data = data;
                throw error;
            }

            return data;
        },

        postJson(path, payload) {
            return SB.api(path, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload || {})
            });
        },

        toast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            if (!container || !window.bootstrap) {
                return;
            }

            const icons = {
                success: 'bi-check-circle-fill',
                danger: 'bi-x-circle-fill',
                warning: 'bi-exclamation-triangle-fill',
                info: 'bi-info-circle-fill'
            };
            const colors = {
                success: 'text-success',
                danger: 'text-danger',
                warning: 'text-warning',
                info: 'text-primary'
            };

            const el = document.createElement('div');
            el.className = 'toast align-items-center border-0 shadow-sm';
            el.setAttribute('role', 'alert');
            el.setAttribute('aria-live', 'assertive');
            el.setAttribute('aria-atomic', 'true');
            el.innerHTML =
                '<div class="d-flex">' +
                '<div class="toast-body d-flex align-items-center gap-2">' +
                '<i class="bi ' + (icons[type] || icons.info) + ' ' + (colors[type] || colors.info) + ' fs-6"></i>' +
                '<span></span>' +
                '</div>' +
                '<button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>' +
                '</div>';
            el.querySelector('.toast-body span').textContent = message;
            container.appendChild(el);

            const toast = new bootstrap.Toast(el, { delay: 4200 });
            toast.show();
            el.addEventListener('hidden.bs.toast', () => el.remove());
        },

        formatKg(value) {
            const num = Number(value) || 0;
            if (num >= 1) {
                return num.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' kg';
            }
            return Math.round(num * 1000).toLocaleString('id-ID') + ' gram';
        },

        formatNumber(value, decimals = 2) {
            return (Number(value) || 0).toLocaleString('id-ID', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals
            });
        },

        formatRupiah(value) {
            return 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID');
        },

        formatDateTime(value) {
            if (!value) return '-';
            const date = new Date(String(value).replace(' ', 'T'));
            if (isNaN(date.getTime())) return value;
            return date.toLocaleString('id-ID', {
                day: '2-digit', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit'
            }).replace(/\./g, ':');
        },

        timeAgo(value) {
            if (!value) return 'Belum pernah';
            const date = new Date(String(value).replace(' ', 'T'));
            if (isNaN(date.getTime())) return 'Belum pernah';
            const diff = Math.floor((Date.now() - date.getTime()) / 1000);
            if (diff < 0) return 'Baru saja';
            if (diff < 60) return diff + ' detik lalu';
            if (diff < 3600) return Math.floor(diff / 60) + ' menit lalu';
            if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu';
            if (diff < 604800) return Math.floor(diff / 86400) + ' hari lalu';
            return date.toLocaleDateString('id-ID');
        },

        escape(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },

        setText(id, value) {
            const el = document.getElementById(id);
            if (el) el.textContent = value;
        },

        setHtml(id, value) {
            const el = document.getElementById(id);
            if (el) el.innerHTML = value;
        },

        setDeviceState(device, demoMode) {
            const online = !!(device && device.is_online);
            const dot = document.getElementById('liveDeviceDot');
            const sidebarDot = document.getElementById('sidebarDeviceDot');
            const text = document.getElementById('liveDeviceText');
            const sidebarState = document.getElementById('sidebarDeviceState');
            const sidebarSeen = document.getElementById('sidebarDeviceSeen');
            const badge = document.getElementById('liveModeBadge');

            if (demoMode) {
                if (dot) { dot.className = 'status-dot is-demo'; }
                if (sidebarDot) { sidebarDot.className = 'status-dot is-demo'; }
                if (text) text.textContent = 'ESP32 Offline';
                if (sidebarState) sidebarState.textContent = 'Mode DEMO aktif';
                if (sidebarSeen) sidebarSeen.textContent = 'Data simulasi, bukan perangkat asli';
                if (badge) {
                    badge.className = 'mode-pill mode-demo';
                    badge.innerHTML = '<span class="dot"></span>DEMO MODE';
                }
            } else {
                if (dot) { dot.className = 'status-dot ' + (online ? 'is-online' : 'is-offline'); }
                if (sidebarDot) { sidebarDot.className = 'status-dot ' + (online ? 'is-online' : 'is-offline'); }
                if (text) text.textContent = online ? 'ESP32 Online' : 'ESP32 Offline';
                if (sidebarState) sidebarState.textContent = online ? 'Online' : 'Offline / belum terhubung';
                if (sidebarSeen) sidebarSeen.textContent = device && device.last_seen_ago ? device.last_seen_ago : 'Belum ada koneksi';
                if (badge) {
                    badge.className = 'mode-pill mode-live';
                    badge.innerHTML = '<span class="dot"></span>LIVE DATA';
                }
            }
        },

        async refreshStatus() {
            try {
                const data = await SB.api('api/status.php');
                if (data && data.success) {
                    SB.setDeviceState(data.device, data.demo_mode);
                }
            } catch (e) {
                if (e.status === 401) {
                    window.location.href = SB.url('login.php');
                }
            }
        }
    };

    window.SB = SB;

    /* -----------------------------------------------------------------
     * Sidebar (mobile)
     * --------------------------------------------------------------- */
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    function openSidebar() {
        if (sidebar) sidebar.classList.add('is-open');
        if (backdrop) backdrop.classList.add('is-open');
    }
    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('is-open');
        if (backdrop) backdrop.classList.remove('is-open');
    }

    document.getElementById('sidebarToggle')?.addEventListener('click', openSidebar);
    document.getElementById('sidebarClose')?.addEventListener('click', closeSidebar);
    backdrop?.addEventListener('click', closeSidebar);
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 992) closeSidebar();
    });

    /* -----------------------------------------------------------------
     * Clock
     * --------------------------------------------------------------- */
    function tickClock() {
        const el = document.getElementById('footerClock');
        if (el) {
            el.textContent = new Date().toLocaleString('id-ID', {
                day: '2-digit', month: '2-digit', year: 'numeric',
                hour: '2-digit', minute: '2-digit'
            }).replace(/\./g, ':');
        }
    }
    tickClock();
    setInterval(tickClock, 30000);

    /* -----------------------------------------------------------------
     * Demo actions (global)
     * --------------------------------------------------------------- */
    document.querySelectorAll('[data-demo-action]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const action = btn.getAttribute('data-demo-action');
            const confirmMessages = {
                generate: 'Isi data DEMO baru? Data demo lama akan diganti. Data perangkat asli tidak tersentuh.',
                reset: 'Hapus semua data DEMO? Data perangkat asli tidak akan dihapus.'
            };

            if (confirmMessages[action] && !window.confirm(confirmMessages[action])) {
                return;
            }

            const original = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Memproses...';

            try {
                const result = await SB.postJson('api/demo.php', { action: action });
                SB.toast(result.message || 'Aksi demo berhasil.', 'success');
                setTimeout(() => window.location.reload(), 700);
            } catch (e) {
                SB.toast(e.message || 'Gagal menjalankan aksi demo.', 'danger');
                btn.disabled = false;
                btn.innerHTML = original;
            }
        });
    });

    /* -----------------------------------------------------------------
     * Tooltips
     * --------------------------------------------------------------- */
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        new bootstrap.Tooltip(el);
    });

    /* -----------------------------------------------------------------
     * Auto refresh status badge
     * --------------------------------------------------------------- */
    if (document.querySelector('.app-shell')) {
        setInterval(SB.refreshStatus, 30000);
    }

    /* -----------------------------------------------------------------
     * Chart.js defaults
     * --------------------------------------------------------------- */
    if (window.Chart) {
        Chart.defaults.font.family = '"Segoe UI", system-ui, -apple-system, Arial, sans-serif';
        Chart.defaults.font.size = 11;
        Chart.defaults.color = '#6b7280';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.pointStyle = 'rectRounded';
        Chart.defaults.plugins.legend.labels.boxWidth = 8;
        Chart.defaults.plugins.legend.labels.boxHeight = 8;
        Chart.defaults.plugins.legend.labels.padding = 16;
    }
})();
