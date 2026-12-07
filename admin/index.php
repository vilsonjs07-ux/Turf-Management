<?php
/**
 * Owner / Super Admin Dashboard (KPI cards + Upcoming Check-in Queue).
 * Staff accounts are routed directly to calendar.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER, ROLE_STAFF]);
if ($user['role'] === ROLE_STAFF) {
    header('Location: ./calendar.php');
    exit;
}

$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Dashboard', 'dashboard', $user, $activeTurf);
?>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1.25rem;">
    <h1 style="margin:0;">Dashboard Overview</h1>
    <div class="tag-row">
        <a href="./calendar.php" class="btn btn-accent btn-sm">+ Quick Walk-in</a>
        <a href="./bookings.php" class="btn btn-ghost btn-sm">All Bookings</a>
    </div>
</div>

<div id="dash-alert" class="alert hidden"></div>

<section class="kpi-grid" aria-label="Today's venue metrics">
    <div class="kpi-card">
        <div class="kpi-label">Today's Bookings</div>
        <div class="kpi-val" id="kpi-bookings">--</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Today's Revenue</div>
        <div class="kpi-val" id="kpi-revenue">Rs --</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Today's Utilisation</div>
        <div class="kpi-val" id="kpi-util">--%</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Today's No-Shows</div>
        <div class="kpi-val" id="kpi-noshows">--</div>
    </div>
</section>

<section class="section-card">
    <h2>Upcoming &amp; Active Check-ins</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Booking ID</th>
                    <th>Player</th>
                    <th>Pitch &amp; Time</th>
                    <th>Status</th>
                    <th>Balance Due</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="queue-body">
                <tr><td colspan="6">Loading...</td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const alertEl = document.getElementById('dash-alert');
    const tbody = document.getElementById('queue-body');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    async function loadStats() {
        try {
            const data = await MahixApi.get(`../api/admin/dashboard-stats.php?turf_id=${turfId}`);
            document.getElementById('kpi-bookings').textContent = String(data.today_bookings);
            document.getElementById('kpi-revenue').textContent = 'Rs ' + Number(data.today_revenue).toLocaleString('en-IN');
            document.getElementById('kpi-util').textContent = `${data.utilisation_pct}%`;
            document.getElementById('kpi-noshows').textContent = String(data.today_no_shows);

            const rows = data.upcoming_queue || [];
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="turf-card-loc">No upcoming bookings in queue today.</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map((r) => `
                <tr>
                    <td><strong>${esc(r.booking_code)}</strong><div class="turf-card-loc">${esc(r.booking_source)}</div></td>
                    <td>${esc(r.customer_name)}<div class="turf-card-loc">${esc(r.customer_phone)}</div></td>
                    <td>${esc(r.pitch_name)}<div class="turf-card-loc">${esc(r.display_time)}</div></td>
                    <td><span class="pill">${esc(r.status.toUpperCase())}</span></td>
                    <td>${r.balance_due > 0 ? `<strong>Rs ${r.balance_due}</strong>` : 'Paid'}</td>
                    <td>
                        ${r.status === 'confirmed'
                            ? `<button type="button" class="btn btn-primary btn-sm js-checkin" data-id="${r.id}" data-bal="${r.balance_due}">Check In</button>`
                            : ''}
                    </td>
                </tr>
            `).join('');

            tbody.querySelectorAll('.js-checkin').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const bal = Number(btn.dataset.bal || 0);
                    let method = '';
                    if (bal > 0) {
                        method = window.prompt(`Balance Rs ${bal} due at venue. Enter collection method (cash / upi_venue / card_venue):`, 'upi_venue') || '';
                    }
                    try {
                        await MahixApi.post('../api/admin/booking-action.php', {
                            booking_id: Number(btn.dataset.id),
                            action: 'check_in',
                            collect_balance_method: method,
                        });
                        loadStats();
                    } catch (err) {
                        alertEl.textContent = err.message;
                        alertEl.className = 'alert alert-error';
                    }
                });
            });
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    }

    loadStats();
})();
</script>
