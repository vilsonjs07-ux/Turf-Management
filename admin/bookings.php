<?php
/**
 * Bookings Table: Search, Filter, Pagination, CSV Export, and Cancel/Refund.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Bookings & CSV', 'bookings', $user, $activeTurf);
?>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
    <h1 style="margin:0;">Bookings Ledger</h1>
    <a id="export-csv-link" href="../api/admin/bookings-list.php?turf_id=<?= (int) $turfId ?>&export=csv" class="btn btn-primary btn-sm">
        Export CSV
    </a>
</div>

<div id="bk-alert" class="alert hidden"></div>

<section class="section-card">
    <form id="filter-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:0.65rem; align-items:end;">
        <div>
            <label class="form-label" for="f-q">Search</label>
            <input id="f-q" type="search" class="form-input" placeholder="Code, name, phone">
        </div>
        <div>
            <label class="form-label" for="f-status">Status</label>
            <select id="f-status" class="form-select">
                <option value="">All Statuses</option>
                <option value="confirmed">Confirmed</option>
                <option value="checked_in">Checked In</option>
                <option value="completed">Completed</option>
                <option value="pending">Pending Hold</option>
                <option value="cancelled">Cancelled</option>
                <option value="expired">Expired</option>
                <option value="no_show">No-Show</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="f-from">From Date</label>
            <input id="f-from" type="date" class="form-input">
        </div>
        <div>
            <label class="form-label" for="f-to">To Date</label>
            <input id="f-to" type="date" class="form-input">
        </div>
        <button type="submit" class="btn btn-accent">Filter</button>
    </form>
</section>

<section class="section-card">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code / Invoice</th>
                    <th>Player</th>
                    <th>Pitch &amp; Slot</th>
                    <th>Status</th>
                    <th>Total / Paid</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="bookings-tbody">
                <tr><td colspan="6">Loading...</td></tr>
            </tbody>
        </table>
    </div>
    <div id="pagination-bar" style="display:flex; justify-content:space-between; align-items:center; margin-top:1rem;"></div>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    let currentPage = 1;
    const alertEl = document.getElementById('bk-alert');
    const tbody = document.getElementById('bookings-tbody');
    const exportLink = document.getElementById('export-csv-link');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    function buildParams(extra = {}) {
        const p = new URLSearchParams({
            turf_id: String(turfId),
            page: String(currentPage),
        });
        const q = document.getElementById('f-q').value.trim();
        const st = document.getElementById('f-status').value;
        const fr = document.getElementById('f-from').value;
        const to = document.getElementById('f-to').value;
        if (q) p.set('q', q);
        if (st) p.set('status', st);
        if (fr) p.set('from', fr);
        if (to) p.set('to', to);
        Object.entries(extra).forEach(([k, v]) => p.set(k, v));
        return p;
    }

    async function loadTable() {
        const p = buildParams();
        exportLink.href = `../api/admin/bookings-list.php?${buildParams({ export: 'csv' }).toString()}`;

        try {
            const data = await MahixApi.get(`../api/admin/bookings-list.php?${p.toString()}`);
            const rows = data.bookings || [];
            if (rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="turf-card-loc">No bookings match your filters.</td></tr>';
            } else {
                tbody.innerHTML = rows.map((b) => `
                    <tr>
                        <td><strong>${esc(b.booking_code)}</strong><div class="turf-card-loc">${esc(b.invoice_number || b.booking_source)}</div></td>
                        <td>${esc(b.customer_name)}<div class="turf-card-loc">${esc(b.customer_phone)}</div></td>
                        <td>${esc(b.pitch_names)}<div class="turf-card-loc">${esc(b.display_date)} · ${esc(b.display_time)}</div></td>
                        <td><span class="pill">${esc(b.status.toUpperCase())}</span></td>
                        <td>Rs ${b.total_amount.toLocaleString('en-IN')}<div class="turf-card-loc">Paid: Rs ${b.amount_paid.toLocaleString('en-IN')}</div></td>
                        <td class="tag-row">
                            <a href="../public/invoice.php?code=${encodeURIComponent(b.booking_code)}" class="btn btn-ghost btn-sm" target="_blank">Invoice</a>
                            ${b.status === 'confirmed'
                                ? `<button type="button" class="btn btn-primary btn-sm js-act" data-act="check_in" data-id="${b.id}">Check In</button>`
                                : ''}
                            ${['confirmed', 'pending'].includes(b.status)
                                ? `<button type="button" class="btn btn-ghost btn-sm js-cancel" data-id="${b.id}" data-code="${esc(b.booking_code)}">Cancel/Refund</button>`
                                : ''}
                        </td>
                    </tr>
                `).join('');
            }

            document.getElementById('pagination-bar').innerHTML = `
                <span class="turf-card-loc">Page ${data.page} of ${data.total_pages} (${data.total} bookings)</span>
                <div class="tag-row">
                    <button type="button" class="btn btn-ghost btn-sm" id="prev-pg" ${data.page <= 1 ? 'disabled' : ''}>Prev</button>
                    <button type="button" class="btn btn-ghost btn-sm" id="next-pg" ${data.page >= data.total_pages ? 'disabled' : ''}>Next</button>
                </div>
            `;

            document.getElementById('prev-pg')?.addEventListener('click', () => { currentPage--; loadTable(); });
            document.getElementById('next-pg')?.addEventListener('click', () => { currentPage++; loadTable(); });

            tbody.querySelectorAll('.js-act').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    await MahixApi.post('../api/admin/booking-action.php', { booking_id: Number(btn.dataset.id), action: btn.dataset.act });
                    loadTable();
                });
            });

            tbody.querySelectorAll('.js-cancel').forEach((btn) => {
                btn.addEventListener('click', async () => {
                    const pct = window.prompt(`Cancel ${btn.dataset.code}? Leave blank for turf policy %, or enter manual override refund % (0-100):`, '');
                    if (pct === null) return;
                    try {
                        const res = await MahixApi.post('../api/admin/booking-action.php', {
                            booking_id: Number(btn.dataset.id),
                            action: 'cancel_refund',
                            override_refund_pct: pct.trim(),
                            reason: 'Cancelled by owner/admin',
                        });
                        alertEl.textContent = `Cancelled ${res.booking_code}. Refund: Rs ${res.refund_amount} (${res.refund_pct}%).`;
                        alertEl.className = 'alert alert-success';
                        loadTable();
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

    document.getElementById('filter-form').addEventListener('submit', (ev) => {
        ev.preventDefault();
        currentPage = 1;
        loadTable();
    });

    loadTable();
})();
</script>
