<?php
/**
 * Super Admin Console:
 * Turf approvals, commissions & GST rates, owner KYC, users, platform coupons,
 * owner payouts (with UTR settlement), refunds/disputes, and audit logs.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$admin = requireRole([ROLE_SUPER_ADMIN]);
$activeTurf = resolveSelectedTurf($admin);

renderAdminHeader('Platform Admin', 'superadmin', $admin, $activeTurf);
?>

<h1 style="margin-top:0;">Super Admin Platform Console</h1>
<div id="sa-alert" class="alert hidden"></div>

<section class="kpi-grid">
    <div class="kpi-card"><div class="kpi-label">Platform Bookings</div><div class="kpi-val" id="sa-bk">--</div></div>
    <div class="kpi-card"><div class="kpi-label">Total GMV Collected</div><div class="kpi-val" id="sa-gmv">Rs --</div></div>
    <div class="kpi-card"><div class="kpi-label">Platform Commission</div><div class="kpi-val" id="sa-comm">Rs --</div></div>
</section>

<!-- Turf Governance & Commissions -->
<section class="section-card">
    <h2>Turf Approvals, KYC &amp; Commission Rates</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Turf &amp; Owner</th>
                    <th>Approval</th>
                    <th>KYC</th>
                    <th>Commission %</th>
                    <th>GST %</th>
                    <th>Save</th>
                </tr>
            </thead>
            <tbody id="sa-turfs-body"><tr><td colspan="6">Loading...</td></tr></tbody>
        </table>
    </div>
</section>

<!-- Owner Payouts -->
<section class="section-card">
    <h2>Owner Payout Settlements</h2>
    <form id="payout-gen-form" style="display:flex; flex-wrap:wrap; gap:0.65rem; align-items:end; margin-bottom:1rem;">
        <div>
            <label class="form-label" for="po-turf">Turf</label>
            <select id="po-turf" class="form-select"></select>
        </div>
        <div>
            <label class="form-label" for="po-start">Period Start</label>
            <input id="po-start" type="date" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="po-end">Period End</label>
            <input id="po-end" type="date" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="po-tds">TDS %</label>
            <input id="po-tds" type="number" step="0.1" min="0" max="10" value="1.0" class="form-input" style="max-width:110px;">
        </div>
        <button type="submit" class="btn btn-primary">Generate Payout Batch</button>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Turf / Owner</th>
                    <th>Gross</th>
                    <th>Commission + TDS</th>
                    <th>Net Payout</th>
                    <th>Status / UTR</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="sa-payouts-body"></tbody>
        </table>
    </div>
</section>

<!-- Platform-wide Coupons -->
<section class="section-card">
    <h2>Platform-Wide Coupons</h2>
    <form id="sa-coupon-form" style="display:flex; flex-wrap:wrap; gap:0.65rem; align-items:end; margin-bottom:1rem;">
        <div>
            <label class="form-label" for="sac-code">Code</label>
            <input id="sac-code" type="text" class="form-input" placeholder="PLAYINDIA20" required>
        </div>
        <div>
            <label class="form-label" for="sac-type">Type</label>
            <select id="sac-type" class="form-select">
                <option value="percent">Percent (%)</option>
                <option value="flat">Flat (Rs)</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="sac-val">Value</label>
            <input id="sac-val" type="number" min="1" step="0.01" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="sac-max">Max Cap (Rs)</label>
            <input id="sac-max" type="number" min="0" class="form-input" placeholder="300">
        </div>
        <button type="submit" class="btn btn-accent">Create Platform Coupon</button>
    </form>
    <div id="sa-coupons-list" class="tag-row"></div>
</section>

<!-- Users Management -->
<section class="section-card">
    <h2>Platform Users</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Contact</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="sa-users-body"></tbody>
        </table>
    </div>
</section>

<!-- Refunds / Disputes & Audit Log -->
<div class="detail-grid">
    <section class="section-card">
        <h2>Refunds &amp; Disputes</h2>
        <div id="sa-refunds-list" class="pitch-list"></div>
    </section>

    <section class="section-card">
        <h2>Recent Audit Trail</h2>
        <div id="sa-audit-list" class="pitch-list"></div>
    </section>
</div>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const alertEl = document.getElementById('sa-alert');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    function showAlert(msg, type = 'error') {
        alertEl.textContent = msg;
        alertEl.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
    }

    async function loadPlatform() {
        const data = await MahixApi.get('../api/admin/super-admin.php');
        const pt = data.platform_totals || {};
        document.getElementById('sa-bk').textContent = String(pt.total_bookings || 0);
        document.getElementById('sa-gmv').textContent = 'Rs ' + Number(pt.gmv_collected || 0).toLocaleString('en-IN');
        document.getElementById('sa-comm').textContent = 'Rs ' + Number(pt.total_commission || 0).toLocaleString('en-IN');

        // Turfs table + payout dropdown
        const turfs = data.turfs || [];
        document.getElementById('po-turf').innerHTML = turfs.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('');
        document.getElementById('sa-turfs-body').innerHTML = turfs.map((t) => `
            <tr>
                <td><strong>${esc(t.name)}</strong><div class="turf-card-loc">${esc(t.owner_name)} (${esc(t.gstin || 'No GSTIN')})</div></td>
                <td>
                    <select class="form-select js-t-ast" data-id="${t.id}">
                        ${['approved', 'pending', 'rejected', 'suspended'].map((st) => `<option value="${st}" ${t.approval_status === st ? 'selected' : ''}>${st}</option>`).join('')}
                    </select>
                </td>
                <td>
                    <select class="form-select js-t-kyc" data-id="${t.id}">
                        ${['verified', 'pending', 'rejected'].map((k) => `<option value="${k}" ${t.kyc_status === k ? 'selected' : ''}>${k}</option>`).join('')}
                    </select>
                </td>
                <td><input type="number" step="0.5" class="form-input js-t-comm" data-id="${t.id}" value="${t.platform_commission_pct}" style="max-width:90px;"></td>
                <td><input type="number" step="0.5" class="form-input js-t-gst" data-id="${t.id}" value="${t.gst_rate_pct}" style="max-width:90px;"></td>
                <td><button type="button" class="btn btn-primary btn-sm js-save-turf" data-id="${t.id}">Save</button></td>
            </tr>
        `).join('');

        // Payouts
        const payouts = data.payouts || [];
        document.getElementById('sa-payouts-body').innerHTML = payouts.length === 0
            ? '<tr><td colspan="6" class="turf-card-loc">No payout batches generated yet.</td></tr>'
            : payouts.map((p) => `
                <tr>
                    <td><strong>${esc(p.turf_name)}</strong><div class="turf-card-loc">${esc(p.owner_name)}</div></td>
                    <td>Rs ${Number(p.gross_amount).toLocaleString('en-IN')}</td>
                    <td>Rs ${(Number(p.commission_amount) + Number(p.tds_amount)).toLocaleString('en-IN')}</td>
                    <td><strong>Rs ${Number(p.net_payout_amount).toLocaleString('en-IN')}</strong></td>
                    <td><span class="pill">${esc(p.status.toUpperCase())}</span><div class="turf-card-loc">${esc(p.utr_reference || '')}</div></td>
                    <td>${p.status !== 'paid' ? `<button type="button" class="btn btn-accent btn-sm js-mark-paid" data-id="${p.id}">Mark Paid (UTR)</button>` : 'Settled'}</td>
                </tr>
            `).join('');

        // Coupons
        document.getElementById('sa-coupons-list').innerHTML = (data.coupons || []).map((c) => `
            <span class="pill ${c.turf_id ? 'pill-muted' : ''}">
                ${esc(c.code)} (${c.turf_name ? esc(c.turf_name) : 'PLATFORM'})
            </span>
        `).join('');

        // Users
        document.getElementById('sa-users-body').innerHTML = (data.users || []).map((u) => `
            <tr>
                <td><strong>${esc(u.full_name)}</strong></td>
                <td><span class="pill pill-muted">${esc(u.role)}</span></td>
                <td>${esc(u.phone || '')} ${esc(u.email || '')}</td>
                <td><span class="pill">${esc(u.status)}</span></td>
                <td>
                    ${u.role !== 'super_admin'
                        ? `<button type="button" class="btn btn-ghost btn-sm js-user-toggle" data-id="${u.id}" data-next="${u.status === 'active' ? 'suspended' : 'active'}">${u.status === 'active' ? 'Suspend' : 'Activate'}</button>`
                        : ''}
                </td>
            </tr>
        `).join('');

        // Refunds
        const refunds = data.refunds || [];
        document.getElementById('sa-refunds-list').innerHTML = refunds.length === 0
            ? '<p class="turf-card-loc">No refunds or disputes recorded.</p>'
            : refunds.map((r) => `
                <div class="pitch-card">
                    <div>
                        <strong>${esc(r.booking_code)}</strong> (${esc(r.turf_name)})
                        <div class="turf-card-loc">Rs ${r.amount} (${r.refund_pct_applied}%) · ${esc(r.reason)}</div>
                    </div>
                    <div class="tag-row">
                        <span class="pill">${esc(r.status.toUpperCase())}</span>
                        ${r.status !== 'processed' ? `<button type="button" class="btn btn-primary btn-sm js-res-ref" data-id="${r.id}">Mark Processed</button>` : ''}
                    </div>
                </div>
            `).join('');

        // Audit log
        document.getElementById('sa-audit-list').innerHTML = (data.audit_logs || []).slice(0, 15).map((a) => `
            <div class="pitch-card">
                <div>
                    <strong>${esc(a.action)}</strong> <span class="turf-card-loc">by ${esc(a.actor_name || 'System')} (${esc(a.actor_role || '-')})</span>
                    <div class="turf-card-loc">${esc(a.entity_type)} #${a.entity_id ?? ''} · ${esc(a.created_at)}</div>
                </div>
            </div>
        `).join('');

        bindEvents();
    }

    function bindEvents() {
        document.querySelectorAll('.js-save-turf').forEach((b) => {
            b.addEventListener('click', async () => {
                const tid = Number(b.dataset.id);
                try {
                    await MahixApi.post('../api/admin/super-admin.php', {
                        action: 'update_turf_governance',
                        turf_id: tid,
                        approval_status: document.querySelector(`.js-t-ast[data-id="${tid}"]`).value,
                        kyc_status: document.querySelector(`.js-t-kyc[data-id="${tid}"]`).value,
                        platform_commission_pct: Number(document.querySelector(`.js-t-comm[data-id="${tid}"]`).value),
                        gst_rate_pct: Number(document.querySelector(`.js-t-gst[data-id="${tid}"]`).value),
                    });
                    showAlert('Turf governance & commission updated.', 'success');
                    loadPlatform();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });

        document.querySelectorAll('.js-user-toggle').forEach((b) => {
            b.addEventListener('click', async () => {
                try {
                    await MahixApi.post('../api/admin/super-admin.php', {
                        action: 'toggle_user_status',
                        user_id: Number(b.dataset.id),
                        status: b.dataset.next,
                    });
                    loadPlatform();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });

        document.querySelectorAll('.js-mark-paid').forEach((b) => {
            b.addEventListener('click', async () => {
                const utr = window.prompt('Enter Bank / IMPS / NEFT UTR Reference:');
                if (!utr) return;
                try {
                    await MahixApi.post('../api/admin/super-admin.php', {
                        action: 'mark_payout_paid',
                        payout_id: Number(b.dataset.id),
                        utr_reference: utr,
                    });
                    showAlert('Payout marked as paid.', 'success');
                    loadPlatform();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });

        document.querySelectorAll('.js-res-ref').forEach((b) => {
            b.addEventListener('click', async () => {
                await MahixApi.post('../api/admin/super-admin.php', {
                    action: 'resolve_refund',
                    refund_id: Number(b.dataset.id),
                    status: 'processed',
                });
                loadPlatform();
            });
        });
    }

    document.getElementById('payout-gen-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const res = await MahixApi.post('../api/admin/super-admin.php', {
                action: 'generate_payout',
                turf_id: Number(document.getElementById('po-turf').value),
                period_start: document.getElementById('po-start').value,
                period_end: document.getElementById('po-end').value,
                tds_pct: Number(document.getElementById('po-tds').value || 0),
            });
            showAlert(`Payout batch generated: Rs ${res.net_payout_amount}`, 'success');
            loadPlatform();
        } catch (err) {
            showAlert(err.message);
        }
    });

    document.getElementById('sa-coupon-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/super-admin.php', {
                action: 'create_platform_coupon',
                code: document.getElementById('sac-code').value.trim(),
                discount_type: document.getElementById('sac-type').value,
                discount_value: Number(document.getElementById('sac-val').value),
                max_discount_amount: document.getElementById('sac-max').value || null,
            });
            document.getElementById('sa-coupon-form').reset();
            showAlert('Platform coupon created.', 'success');
            loadPlatform();
        } catch (err) {
            showAlert(err.message);
        }
    });

    const today = new Date().toISOString().slice(0, 10);
    const monthStart = today.slice(0, 8) + '01';
    document.getElementById('po-start').value = monthStart;
    document.getElementById('po-end').value = today;

    loadPlatform();
})();
</script>
