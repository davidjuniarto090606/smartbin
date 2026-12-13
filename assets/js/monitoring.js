/* =====================================================================
   SMARTBIN IoT - Monitoring live view
   ===================================================================== */
(function () {
    'use strict';

    const initial = window.MONITORING_INITIAL || null;
    if (!initial || !window.SB) return;

    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    function applyContainer(c) {
        const cid = c.id;
        const remaining = Math.max(0, c.capacity_kg - c.current_weight_kg);
        const items = (c.materials || []).reduce(function (acc, m) { return acc + (m.records || 0); }, 0);

        setText('monWeight' + cid, SB.formatKg(c.current_weight_kg));
        setText('monFill' + cid, SB.formatNumber(c.fill_percentage, 1) + '%');
        setText('monDetailWeight' + cid, SB.formatKg(c.current_weight_kg));
        setText('monDetailCapacity' + cid, SB.formatKg(c.capacity_kg));
        setText('monRemaining' + cid, SB.formatKg(remaining));
        setText('monItems' + cid, items + ' item');
        setText('monDetailFill' + cid, SB.formatNumber(c.fill_percentage, 1) + '%');

        const bar = document.getElementById('monBar' + cid);
        if (bar) {
            bar.style.width = Math.min(100, c.fill_percentage) + '%';
            bar.classList.toggle('is-full', !!c.is_full);
        }

        const badge = document.getElementById('monBadge' + cid);
        if (badge) {
            badge.textContent = c.is_full ? 'KONTAINER PENUH' : 'KONTAINER TERSEDIA';
            badge.className = 'badge ' + (c.is_full ? 'badge-soft-danger' : 'badge-soft-success');
        }

        const status = document.getElementById('monStatus' + cid);
        if (status) {
            let cls = 'empty';
            let icon = 'bi-dash-circle';
            let text = 'Kosong';

            if (c.is_full) {
                cls = 'full';
                icon = 'bi-exclamation-octagon-fill';
                text = 'Penuh, segera lakukan pengosongan';
            } else if (c.current_weight_kg > 0) {
                cls = 'ok';
                icon = remaining < c.capacity_kg * 0.2 ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill';
                text = remaining < c.capacity_kg * 0.2 ? 'Belum penuh, mendekati kapasitas' : 'Belum penuh';
            }

            status.className = 'bin-status ' + cls + ' mt-3';
            status.innerHTML = '<i class="bi ' + icon + '"></i><span id="monStatusText' + cid + '">' + text + '</span>';
        }

        (c.materials || []).forEach(function (m) {
            setText('monMat' + cid + '-' + m.id, SB.formatKg(m.weight_kg));
        });
    }

    function render(data) {
        const summary = data.summary || {};
        setText('monTotalAll', SB.formatKg(summary.total_weight_kg));
        setText('monTotalRecords', (summary.total_records || 0) + ' item');
        setText('monValue', SB.formatRupiah(summary.estimated_value));
        setText('monitorLastUpdate', data.last_update ? SB.formatDateTime(data.last_update) : 'Belum ada data');

        if (data.device) {
            SB.setDeviceState(data.device, data.demo_mode);
        }

        (data.containers || []).forEach(applyContainer);
    }

    async function refresh() {
        try {
            const data = await SB.api('api/containers.php');
            if (data && data.success) {
                render(data);
            }
        } catch (e) {
            if (e.status === 401) {
                window.location.href = SB.url('login.php');
            }
        }
    }

    render(initial);
    setInterval(refresh, window.SMARTBIN.pollInterval || 15000);
})();
