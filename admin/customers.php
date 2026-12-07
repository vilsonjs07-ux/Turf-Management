<?php
/**
 * Customers Directory: Player history & venue notes (Owner / Super Admin).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Customers', 'customers', $user, $activeTurf);
?>

<h1 style="margin-top:0;">Customers &amp; Booking History</h1>

<section class="section-card">
    <form id="cust-search-form" style="display:flex; flex-wrap:wrap; gap:0.65rem; max-width:460px; margin-bottom:1rem;">
        <input id="cust-q" type="search" class="form-input" style="flex:1 1 200px; min-width:0;" placeholder="Search player name or mobile">
        <button type="submit" class="btn btn-primary">Search</button>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Player</th>
                    <th>Bookings</th>
                    <th>Total Paid</th>
                    <th>History &amp; Notes</th>
                </tr>
            </thead>
            <tbody id="cust-tbody"><tr><td colspan="4">Loading...</td></tr></tbody>
        </table>
    </div>
</section>

<section id="cust-history-panel" class="section-card hidden">
    <h2 id="ch-title">Booking History</h2>
    <div id="ch-list" class="pitch-list"></div>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const tbody = document.getElementById('cust-tbody');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    async function loadCustomers() {
        const q = document.getElementById('cust-q').value.trim();
        const data = await MahixApi.get(`../api/admin/customers.php?turf_id=${turfId}&q=${encodeURIComponent(q)}`);
        const list = data.customers || [];
        if (list.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="turf-card-loc">No customers found.</td></tr>';
            return;
        }
        tbody.innerHTML = list.map((c) => `
            <tr>
                <td><strong>${esc(c.customer_name)}</strong><div class="turf-card-loc">${esc(c.customer_phone)}</div></td>
                <td>${c.confirmed_bookings} confirmed / ${c.total_bookings} total</td>
                <td>Rs ${Number(c.total_spent).toLocaleString('en-IN')}</td>
                <td><button type="button" class="btn btn-ghost btn-sm js-hist" data-phone="${esc(c.customer_phone)}" data-name="${esc(c.customer_name)}">View History</button></td>
            </tr>
        `).join('');

        tbody.querySelectorAll('.js-hist').forEach((b) => {
            b.addEventListener('click', () => loadHistory(b.dataset.phone, b.dataset.name));
        });
    }

    async function loadHistory(phone, name) {
        const data = await MahixApi.get(`../api/admin/customers.php?turf_id=${turfId}&phone=${encodeURIComponent(phone)}`);
        document.getElementById('ch-title').textContent = `${name} (${phone}) — Booking History`;
        const panel = document.getElementById('cust-history-panel');
        panel.classList.remove('hidden');

        document.getElementById('ch-list').innerHTML = (data.history || []).map((h) => `
            <div class="pitch-card">
                <div>
                    <strong>${esc(h.booking_code)}</strong> <span class="pill">${esc(h.status.toUpperCase())}</span>
                    <div class="turf-card-loc">Paid Rs ${h.amount_paid} · Note: ${esc(h.notes || 'None')}</div>
                </div>
                <button type="button" class="btn btn-ghost btn-sm js-note" data-id="${h.id}" data-note="${esc(h.notes || '')}">Edit Note</button>
            </div>
        `).join('');

        document.querySelectorAll('.js-note').forEach((b) => {
            b.addEventListener('click', async () => {
                const note = window.prompt('Internal customer/booking note:', b.dataset.note || '');
                if (note === null) return;
                await MahixApi.post('../api/admin/customers.php', { turf_id: turfId, booking_id: Number(b.dataset.id), notes: note });
                loadHistory(phone, name);
            });
        });
        panel.scrollIntoView({ behavior: 'smooth' });
    }

    document.getElementById('cust-search-form').addEventListener('submit', (ev) => {
        ev.preventDefault();
        loadCustomers();
    });
    loadCustomers();
})();
</script>
