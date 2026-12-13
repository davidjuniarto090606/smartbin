/* =====================================================================
   SMARTBIN IoT - Reports charts
   ===================================================================== */
(function () {
    'use strict';

    const data = window.REPORT_DATA || null;
    if (!data || !window.Chart) return;

    Chart.defaults.font.family = '"Segoe UI", system-ui, -apple-system, Arial, sans-serif';
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#6b7280';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.pointStyle = 'rectRounded';
    Chart.defaults.plugins.legend.labels.boxWidth = 8;
    Chart.defaults.plugins.legend.labels.boxHeight = 8;

    const centerTextPlugin = {
        id: 'reportCenterText',
        afterDraw: function (chart) {
            if (chart.config.type !== 'doughnut') return;
            const ctx = chart.ctx;
            const total = (chart.data.datasets[0].data || []).reduce(function (a, b) {
                return a + (Number(b) || 0);
            }, 0);
            const x = (chart.chartArea.left + chart.chartArea.right) / 2;
            const y = (chart.chartArea.top + chart.chartArea.bottom) / 2;

            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = '#111827';
            ctx.font = '800 18px "Segoe UI", Arial, sans-serif';
            ctx.fillText(Number(total).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' kg', x, y - 7);
            ctx.fillStyle = '#9ca3af';
            ctx.font = '600 10px "Segoe UI", Arial, sans-serif';
            ctx.fillText('TOTAL TERKUMPUL', x, y + 12);
            ctx.restore();
        }
    };

    function kg(value) {
        return Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' kg';
    }

    /* Trend chart ------------------------------------------------------ */
    const trendEl = document.getElementById('trendChart');
    if (trendEl) {
        new Chart(trendEl.getContext('2d'), {
            type: 'bar',
            data: {
                labels: data.daily30.labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Kontainer 1 · Bernilai jual',
                        data: data.daily30.valuable,
                        backgroundColor: 'rgba(22, 163, 74, .78)',
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.72,
                        stack: 'sampah'
                    },
                    {
                        type: 'bar',
                        label: 'Kontainer 2 · Non-nilai jual',
                        data: data.daily30.non_valuable,
                        backgroundColor: 'rgba(217, 119, 6, .72)',
                        borderRadius: 4,
                        barPercentage: 0.7,
                        categoryPercentage: 0.72,
                        stack: 'sampah'
                    },
                    {
                        type: 'line',
                        label: 'Total',
                        data: data.daily30.totals,
                        borderColor: '#0f172a',
                        backgroundColor: 'transparent',
                        borderWidth: 1.8,
                        tension: 0.35,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y'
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
                                return context.dataset.label + ': ' + kg(context.parsed.y);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        stacked: true,
                        grid: { display: false },
                        border: { display: false },
                        ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 }
                    },
                    y: {
                        stacked: true,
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

    /* Container doughnut ---------------------------------------------- */
    const containerEl = document.getElementById('reportContainerChart');
    if (containerEl) {
        const labels = data.containers.map(function (c) { return c.label; });
        const weights = data.containers.map(function (c) { return c.weight; });
        const colors = data.containers.map(function (c) { return c.color; });

        new Chart(containerEl.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: weights,
                    backgroundColor: colors,
                    borderColor: '#ffffff',
                    borderWidth: 4,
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
                                return context.label + ': ' + kg(context.parsed);
                            }
                        }
                    }
                }
            },
            plugins: [centerTextPlugin]
        });
    }

    /* Material chart --------------------------------------------------- */
    const materialEl = document.getElementById('materialChart');
    if (materialEl) {
        new Chart(materialEl.getContext('2d'), {
            type: 'bar',
            data: {
                labels: data.materials.labels,
                datasets: [{
                    label: 'Total berat',
                    data: data.materials.weights,
                    backgroundColor: data.materials.colors,
                    borderRadius: 6,
                    barPercentage: 0.62,
                    categoryPercentage: 0.8
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 10,
                        cornerRadius: 8,
                        callbacks: {
                            label: function (context) {
                                return kg(context.parsed.x);
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grid: { color: 'rgba(226,232,229,.7)', drawTicks: false },
                        border: { display: false },
                        ticks: {
                            callback: function (value) {
                                return value >= 1 ? value + ' kg' : (value * 1000) + ' g';
                            }
                        }
                    },
                    y: { grid: { display: false }, border: { display: false } }
                }
            }
        });
    }
})();
