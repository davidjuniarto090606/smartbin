/* =====================================================================
   SMARTBIN IoT - Dashboard live view
   ===================================================================== */
(function () {
    'use strict';

    const initial = window.DASHBOARD_INITIAL || null;
    if (!initial || !window.SB) return;

    const state = { data: initial, dailyChart: null, containerChart: null };

    const containerIcon = {
        full: 'bi-exclamation-octagon-fill',
        ok: 'bi-check-circle-fill',
        empty: 'bi-dash-circle'
    };

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    function confidenceCell(value) {
        const level = value >= 90 ? 'high' : (value >= 75 ? 'mid' : 'low');
        return '<span class="confidence ' + level + '">' +
            '<span class="meter"><span style="width:' + Math.max(0, Math.min(100, value)) + '%"></span></span>' +
            '<span>' + SB.formatNumber(value, 1) + '%</span></span>';
    }

    function sourceBadge(source) {
        if (source === 'demo') return '<span class="badge badge-soft-warning">DEMO</span>';
        if (source === 'manual') return '<span class="badge badge-soft-info">Manual</span>';
        return '<span class="badge badge-soft-success">Perangkat</span>';
    }

    function renderContainers(containers) {
        containers.forEach(function (c) {
            const cid = c.id;
            setText('containerWeight' + cid, SB.formatKg(c.current_weight_kg));
            setText('containerCapacity' + cid, SB.formatKg(c.capacity_kg));
            setText('containerFill' + cid, SB.formatNumber(c.fill_percentage, 1) + '%');

            const bar = document.getElementById('containerBar' + cid);
            if (bar) {
                bar.style.width = Math.min(100, c.fill_percentage) + '%';
                bar.classList.toggle('is-full', !!c.is_full);
            }

            const badge = document.getElementById('containerBadge' + cid);
            if (badge) {
                badge.textContent = c.is_full ? 'PENUH' : 'TERSEDIA';
                badge.className = 'badge ' + (c.is_full ? 'badge-soft-danger' : 'badge-soft-success');
            }

            const status = document.getElementById('containerStatus' + cid);
            const statusText = document.getElementById('containerStatusText' + cid);
            if (status && statusText) {
                let cls = 'empty', text = 'Kosong', icon = containerIcon.empty;
                if (c.is_full) {
                    cls = 'full'; text = 'Penuh'; icon = containerIcon.full;
                } else if (c.current_weight_kg > 0) {
                    cls = 'ok'; text = 'Belum penuh'; icon = containerIcon.ok;
                }
                status.className = 'bin-status ' + cls;
                status.innerHTML = '<i class="bi ' + icon + '"></i><span id="containerStatusText' + cid + '">' + text + '</span>';
                statusText.textContent = text;
            }

            (c.materials || []).forEach(function (m) {
                const el = document.getElementById('matWeight' + cid + '-' + m.id);
                if (el) {
                    el.textContent = SB.formatKg(m.weight_kg);
                    el.className = m.weight_kg > 0 ? 'mat-weight' : 'mat-empty';
                }
            });
        });
    }

    function renderRecent(records) {
        const tbody = document.getElementById('recentTableBody');
        if (!tbody) return;

        if (!records || !records.length) {
            tbody.innerHTML =
                '<tr><td colspan="6"><div class="empty-state py-4">' +
                '<i class="bi bi-inbox"></i><h3>Belum ada data</h3>' +
                '<p>Data akan muncul setelah perangkat mengirim atau DEMO diaktifkan.</p>' +
                '</div></td></tr>';
            return;
        }

        tbody.innerHTML = records.map(function (r) {
            const typeLabel = r.category_type === 'valuable' ? 'Bernilai jual' : 'Non-nilai jual';
            const containerBadge = r.container_id === 1 ? 'badge-soft-success' : 'badge-soft-warning';
            return '<tr>' +
                '<td><div class="cell-strong">' + SB.escape(SB.formatDateTime(r.recorded_at)) + '</div></td>' +
                '<td><div class="cell-strong">' + SB.escape(r.material) + '</div>' +
                '<div class="cell-muted">' + typeLabel + '</div></td>' +
                '<td><span class="badge ' + containerBadge + '">' + SB.escape(r.container_code) + '</span></td>' +
                '<td class="cell-strong">' + SB.formatKg(r.weight_kg) + '</td>' +
                '<td>' + confidenceCell(r.confidence) + '</td>' +
                '<td>' + sourceBadge(r.source) + '</td>' +
                '</tr>';
        }).join('');
    }

    function renderDevice(data) {
        const device = data.device || {};
        const demo = !!data.demo_mode;
        const online = !!device.is_online && !demo;

        setText('deviceName', device.device_name || '-');
        setText('deviceId', device.device_id || '-');
        setText('deviceLastSeen', device.last_seen_ago || 'Belum pernah');
        setText('deviceFirmware', device.firmware_version || '-');
        setText('deviceIp', device.ip_address || '-');
        setText('deviceRssi', device.wifi_rssi !== null && device.wifi_rssi !== undefined ? device.wifi_rssi + ' dBm' : '-');
        setText('deviceLastUpdate', data.last_update ? SB.formatDateTime(data.last_update) : 'Belum ada data');

        const dot = document.getElementById('deviceStatusDot');
        if (dot) dot.className = 'status-dot ' + (demo ? 'is-demo' : (online ? 'is-online' : 'is-offline'));

        const badge = document.getElementById('deviceStatusBadge');
        if (badge) {
            badge.textContent = demo ? 'DEMO / offline' : (online ? 'Online' : 'Offline');
            badge.className = 'badge ' + (demo ? 'badge-soft-warning' : (online ? 'badge-soft-success' : 'badge-soft-secondary'));
        }

        SB.setDeviceState(device, demo);

        const heroUpdate = document.getElementById('heroLastUpdate');
        if (heroUpdate) heroUpdate.textContent = data.last_update ? SB.timeAgo(data.last_update) : 'Belum ada data';
    }

    function renderSummary(data) {
        const s = data.summary;
        setText('statTotal', SB.formatKg(s.total_weight_kg));
        setText('statTotalRecords', s.total_records + ' item tercatat');
        setText('statValuable', SB.formatKg(s.valuable_weight_kg));
        setText('statValuableRecords', s.valuable_records + ' item · Kontainer 1');
        setText('statNonValuable', SB.formatKg(s.non_valuable_weight_kg));
        setText('statNonValuableRecords', s.non_valuable_records + ' item · Kontainer 2');
        setText('statValue', SB.formatRupiah(s.estimated_value));
        setText('statConfidence', SB.formatNumber(s.avg_confidence, 1) + '%');
        setText('heroToday', SB.formatKg(s.today_weight_kg) + ' / ' + s.today_records + ' item');
        setText('todayWeight', SB.formatKg(s.today_weight_kg));
        setText('todayRecords', s.today_records + ' item');

        const fullCount = (data.containers || []).filter(function (c) { return c.is_full; }).length;
        setText('capacityAlert', fullCount > 0 ? fullCount + ' kontainer penuh' : 'Semua kontainer aman');
    }

    /* -----------------------------------------------------------------
     * Charts
     * --------------------------------------------------------------- */
    const centerTextPlugin = {
        id: 'centerText',
        afterDraw: function (chart) {
            if (chart.config.type !== 'doughnut') return;
            const ctx = chart.ctx;
            const meta = chart.getDatasetMeta(0);
            if (!meta.data.length) return;

            const total = (chart.data.datasets[0].data || []).reduce(function (a, b) {
                return a + (Number(b) || 0);
            }, 0);

            const x = (chart.chartArea.left + chart.chartArea.right) / 2;
            const y = (chart.chartArea.top + chart.chartArea.bottom) / 2;

            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            ctx.fillStyle = '#111827';
            ctx.font = '800 19px "Segoe UI", Arial, sans-serif';
            ctx.fillText(total > 0 ? SB.formatNumber(total, 1) + ' kg' : '0 kg', x, y - 7);

            ctx.fillStyle = '#9ca3af';
            ctx.font = '600 10px "Segoe UI", Arial, sans-serif';
            ctx.fillText(total > 0 ? 'TOTAL AKTUAL' : 'BELUM ADA DATA', x, y + 13);
            ctx.restore();
        }
    };

    function gradient(ctx, area, color) {
        if (!area) return color;
        const g = ctx.createLinearGradient(0, area.top, 0, area.bottom);
        g.addColorStop(0, color + '55');
        g.addColorStop(1, color + '05');
        return g;
    }

    function initCharts(data) {
        if (!window.Chart) return;

        const dailyEl = document.getElementById('dailyChart');
        if (dailyEl) {
            const ctx = dailyEl.getContext('2d');
            state.dailyChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.daily.labels,
                    datasets: [
                        {
                            label: 'Bernilai jual',
                            data: data.daily.valuable,
                            borderColor: '#16a34a',
                            backgroundColor: gradient(ctx, { top: 0, bottom: 280 }, '#16a34a'),
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            pointBackgroundColor: '#fff',
                            pointBorderColor: '#16a34a',
                            pointBorderWidth: 2
                        },
                        {
                            label: 'Non-nilai jual',
                            data: data.daily.non_valuable,
                            borderColor: '#d97706',
                            backgroundColor: 'transparent',
                            borderWidth: 2.5,
                            borderDash: [6, 5],
                            fill: false,
                            tension: 0.35,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            pointBackgroundColor: '#fff',
                            pointBorderColor: '#d97706',
                            pointBorderWidth: 2
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            padding: 10,
                            cornerRadius: 8,
                            callbacks: {
                                label: function (context) {
                                    return context.dataset.label + ': ' + SB.formatKg(context.parsed.y);
                                }
                            }
                        }
                    },
                    scales: {
                        x: { grid: { display: false }, border: { display: false } },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(226,232,229,.7)', drawTicks: false },
                            border: { display: false },
                            ticks: {
                                padding: 8,
                                callback: function (value) {
                                    return value >= 1 ? value + ' kg' : (value * 1000) + ' g';
                                }
                            }
                        }
                    }
                }
            });
        }

        const containerEl = document.getElementById('containerChart');
        if (containerEl) {
            const ctx = containerEl.getContext('2d');
            state.containerChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: data.container_chart.labels,
                    datasets: [{
                        data: data.container_chart.weights,
                        backgroundColor: data.container_chart.colors,
                        borderWidth: 4,
                        borderColor: '#ffffff',
                        hoverOffset: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '68%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            padding: 10,
                            cornerRadius: 8,
                            callbacks: {
                                label: function (context) {
                                    return context.label + ': ' + SB.formatKg(context.parsed);
                                }
                            }
                        }
                    }
                },
                plugins: [centerTextPlugin]
            });
        }
    }

    function updateCharts(data) {
        if (state.dailyChart) {
            state.dailyChart.data.labels = data.daily.labels;
            state.dailyChart.data.datasets[0].data = data.daily.valuable;
            state.dailyChart.data.datasets[1].data = data.daily.non_valuable;
            state.dailyChart.update('none');
        }
        if (state.containerChart) {
            state.containerChart.data.labels = data.container_chart.labels;
            state.containerChart.data.datasets[0].data = data.container_chart.weights;
            state.containerChart.data.datasets[0].backgroundColor = data.container_chart.colors;
            state.containerChart.update('none');
        }
    }

    function render(data) {
        state.data = data;
        renderSummary(data);
        renderContainers(data.containers || []);
        renderRecent(data.recent || []);
        renderDevice(data);
        updateCharts(data);
    }

    async function refresh() {
        try {
            const data = await SB.api('api/dashboard.php');
            if (data && data.success) {
                render(data);
            }
        } catch (e) {
            if (e.status === 401) {
                window.location.href = SB.url('login.php');
            }
        }
    }

    initCharts(initial);
    render(initial);

    setInterval(refresh, window.SMARTBIN.pollInterval || 15000);
})();
