<?php
/**
 * Revenue, Time-Slot Utilisation & Repeat Customer Reports.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER, ROLE_STAFF]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;
requireTurfAccess($turfId, 'view_reports');

renderAdminHeader('Reports & Analytics', 'reports', $user, $activeTurf);
?>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.25rem;">
    <h1 style="margin:0;">Revenue &amp; Utilisation Reports</h1>
    <select id="rep-days" class="form-select" style="max-width:190px;">
        <option value="7">Last 7 Days</option>
        <option value="30" selected>Last 30 Days</option>
        <option value="90">Last 90 Days</option>
    </select>
</div>

<section class="kpi-grid">
    <div class="kpi-card"><div class="kpi-label">Collected Revenue</div><div class="kpi-val" id="rep-rev">Rs --</div></div>
    <div class="kpi-card"><div class="kpi-label">Owner Net (Excl. Comm.)</div><div class="kpi-val" id="rep-net">Rs --</div></div>
    <div class="kpi-card"><div class="kpi-label">Confirmed Matches</div><div class="kpi-val" id="rep-cnt">--</div></div>
    <div class="kpi-card"><div class="kpi-label">Repeat Players</div><div class="kpi-val" id="rep-repeat">--</div></div>
</section>

<div class="detail-grid">
    <section class="section-card">
        <h2>Utilisation by Time Slot</h2>
        <div id="slot-bars" style="display:grid; gap:0.75rem;">Loading...</div>
    </section>

    <section class="section-card">
        <h2>Top Repeat Customers</h2>
        <div id="repeat-list" class="pitch-list">Loading...</div>
    </section>
</div>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const daysSel = document.getElementById('rep-days');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    async function loadReports() {
        const data = await MahixApi.get(`../api/admin/reports.php?turf_id=${turfId}&days=${daysSel.value}`);
        const s = data.summary || {};
        document.getElementById('rep-rev').textContent = 'Rs ' + Number(s.collected_revenue || 0).toLocaleString('en-IN');
        document.getElementById('rep-net').textContent = 'Rs ' + Number(s.owner_net_revenue || 0).toLocaleString('en-IN');
        document.getElementById('rep-cnt').textContent = String(s.confirmed_count || 0);
        document.getElementById('rep-repeat').textContent = `${data.repeat_count} / ${data.unique_customers}`;

        const buckets = data.slot_utilisation || [];
        const maxSlots = Math.max(1, ...buckets.map((b) => b.slots));
        document.getElementById('slot-bars').innerHTML = buckets.length === 0
            ? '<p class="turf-card-loc">No slot activity in this period.</p>'
            : buckets.map((b) => `
                <div>
                    <div style="display:flex; justify-content:space-between; font-size:0.9rem; margin-bottom:0.2rem;">
                        <strong>${esc(b.hour)}</strong>
                        <span>${b.slots} slots · Rs ${Math.round(b.revenue).toLocaleString('en-IN')}</span>
                    </div>
                    <div class="bar-track"><div class="bar-fill" style="width:${Math.round((b.slots / maxSlots) * 100)}%"></div></div>
                </div>
            `).join('');

        const reps = data.top_repeat_players || [];
        document.getElementById('repeat-list').innerHTML = reps.length === 0
            ? '<p class="turf-card-loc">No repeat customers yet in this period.</p>'
            : reps.map((r) => `
                <div class="pitch-card">
                    <div><strong>${esc(r.customer_name)}</strong><div class="turf-card-loc">${esc(r.customer_phone)}</div></div>
                    <div style="text-align:right;"><strong>${r.visits} visits</strong><div class="turf-card-loc">Rs ${Number(r.total_paid).toLocaleString('en-IN')}</div></div>
                </div>
            `).join('');
    }

    daysSel.addEventListener('change', loadReports);
    loadReports();
})();
</script>
