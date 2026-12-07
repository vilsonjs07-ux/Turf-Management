<?php
/**
 * Pricing Rules & Promo Coupons Management (Owner / Super Admin).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Pricing & Coupons', 'pricing', $user, $activeTurf);
?>

<h1 style="margin-top:0;">Pricing Rules &amp; Promo Coupons</h1>
<div id="pr-alert" class="alert hidden"></div>

<section class="section-card">
    <h2>Active Pricing Rules</h2>
    <div class="table-wrap" style="margin-bottom:1.25rem;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Rule</th>
                    <th>Type</th>
                    <th>Schedule / Date</th>
                    <th>Adjustment</th>
                    <th>Stackable</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="rules-tbody"><tr><td colspan="7">Loading...</td></tr></tbody>
        </table>
    </div>

    <h3>Add Pricing Rule</h3>
    <form id="rule-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap:0.65rem; align-items:end;">
        <div>
            <label class="form-label" for="r-name">Rule Name</label>
            <input id="r-name" type="text" class="form-input" placeholder="e.g. Weekend Night Surge" required>
        </div>
        <div>
            <label class="form-label" for="r-type">Rule Type</label>
            <select id="r-type" class="form-select">
                <option value="peak">Peak</option>
                <option value="off_peak">Off-Peak</option>
                <option value="weekend">Weekend</option>
                <option value="weekday">Weekday</option>
                <option value="floodlight">Floodlight</option>
                <option value="date_override">Date Override</option>
                <option value="holiday">Holiday</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="r-pitch">Pitch Scope</label>
            <select id="r-pitch" class="form-select"><option value="">All Pitches</option></select>
        </div>
        <div>
            <label class="form-label" for="r-days">Days</label>
            <select id="r-days" class="form-select">
                <option value="127">All Days</option>
                <option value="31">Weekdays (Mon-Fri)</option>
                <option value="96">Weekends (Sat-Sun)</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="r-date">Specific Date (optional)</label>
            <input id="r-date" type="date" class="form-input">
        </div>
        <div>
            <label class="form-label" for="r-start">Start Time</label>
            <input id="r-start" type="time" class="form-input" value="18:00">
        </div>
        <div>
            <label class="form-label" for="r-end">End Time</label>
            <input id="r-end" type="time" class="form-input" value="22:00">
        </div>
        <div>
            <label class="form-label" for="r-atype">Adjustment Type</label>
            <select id="r-atype" class="form-select">
                <option value="percent_add">Percent Add (+%)</option>
                <option value="percent_subtract">Percent Subtract (-%)</option>
                <option value="flat_add">Flat Add (+Rs)</option>
                <option value="flat_subtract">Flat Subtract (-Rs)</option>
                <option value="fixed_price">Fixed Override (Rs)</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="r-aval">Value</label>
            <input id="r-aval" type="number" step="0.01" min="0" class="form-input" required>
        </div>
        <div>
            <label class="checkbox-row" style="margin-bottom:0.5rem;">
                <input id="r-stack" type="checkbox" checked>
                <span>Stackable</span>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Add Rule</button>
        </div>
    </form>
</section>

<section class="section-card">
    <h2>Promo Coupons</h2>
    <div class="table-wrap" style="margin-bottom:1.25rem;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Discount</th>
                    <th>Min Booking</th>
                    <th>Used</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="coupons-tbody"><tr><td colspan="6">Loading...</td></tr></tbody>
        </table>
    </div>

    <h3>Create Coupon</h3>
    <form id="coupon-create-form" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap:0.65rem; align-items:end;">
        <div>
            <label class="form-label" for="c-code">Code</label>
            <input id="c-code" type="text" class="form-input" placeholder="WEEKEND15" required>
        </div>
        <div>
            <label class="form-label" for="c-type">Type</label>
            <select id="c-type" class="form-select">
                <option value="percent">Percent (%)</option>
                <option value="flat">Flat (Rs)</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="c-val">Value</label>
            <input id="c-val" type="number" step="0.01" min="1" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="c-max">Max Cap (Rs)</label>
            <input id="c-max" type="number" step="1" class="form-input" placeholder="300">
        </div>
        <div>
            <label class="form-label" for="c-min">Min Order (Rs)</label>
            <input id="c-min" type="number" step="1" class="form-input" value="800">
        </div>
        <div>
            <label class="form-label" for="c-days">Valid Days</label>
            <input id="c-days" type="number" min="1" class="form-input" value="30">
        </div>
        <button type="submit" class="btn btn-accent">Create Coupon</button>
    </form>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const alertEl = document.getElementById('pr-alert');
    let pitchesHydrated = false;

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    async function loadPricing() {
        const data = await MahixApi.get(`../api/admin/pricing-rules.php?turf_id=${turfId}`);
        if (!pitchesHydrated) {
            const pSel = document.getElementById('r-pitch');
            pSel.innerHTML = '<option value="">All Pitches</option>' + (data.pitches || [])
                .map((p) => `<option value="${p.id}">${esc(p.name)} (Rs ${p.base_price})</option>`)
                .join('');
            pitchesHydrated = true;
        }

        document.getElementById('rules-tbody').innerHTML = (data.rules || []).map((r) => `
            <tr>
                <td><strong>${esc(r.name)}</strong></td>
                <td>${esc(r.rule_type)}</td>
                <td>${r.specific_date ? esc(r.specific_date) : `Mask ${r.day_of_week_mask}`} · ${esc((r.start_time || '').slice(0,5))} - ${esc((r.end_time || '').slice(0,5))}</td>
                <td>${esc(r.adjustment_type)}: ${r.adjustment_value}</td>
                <td>${r.is_stackable ? 'Yes' : 'Exclusive'}</td>
                <td><span class="pill">${r.is_active ? 'Active' : 'Paused'}</span></td>
                <td class="tag-row">
                    <button type="button" class="btn btn-ghost btn-sm js-toggle-rule" data-id="${r.id}">${r.is_active ? 'Pause' : 'Enable'}</button>
                    <button type="button" class="btn btn-ghost btn-sm js-del-rule" data-id="${r.id}">Delete</button>
                </td>
            </tr>
        `).join('');

        document.getElementById('coupons-tbody').innerHTML = (data.coupons || []).map((c) => `
            <tr>
                <td><strong>${esc(c.code)}</strong><div class="turf-card-loc">${esc(c.description || '')}</div></td>
                <td>${c.discount_type === 'percent' ? `${c.discount_value}%` : `Rs ${c.discount_value}`}</td>
                <td>Rs ${c.min_booking_amount}</td>
                <td>${c.used_count}${c.usage_limit ? ` / ${c.usage_limit}` : ''}</td>
                <td><span class="pill">${c.is_active ? 'Active' : 'Paused'}</span></td>
                <td><button type="button" class="btn btn-ghost btn-sm js-toggle-coupon" data-id="${c.id}">${c.is_active ? 'Pause' : 'Enable'}</button></td>
            </tr>
        `).join('');

        document.querySelectorAll('.js-toggle-rule').forEach((b) => {
            b.addEventListener('click', async () => {
                await MahixApi.post('../api/admin/pricing-rules.php', { turf_id: turfId, action: 'toggle_rule', rule_id: Number(b.dataset.id) });
                loadPricing();
            });
        });
        document.querySelectorAll('.js-del-rule').forEach((b) => {
            b.addEventListener('click', async () => {
                if (!window.confirm('Delete this pricing rule?')) return;
                await MahixApi.post('../api/admin/pricing-rules.php', { turf_id: turfId, action: 'delete_rule', rule_id: Number(b.dataset.id) });
                loadPricing();
            });
        });
        document.querySelectorAll('.js-toggle-coupon').forEach((b) => {
            b.addEventListener('click', async () => {
                await MahixApi.post('../api/admin/pricing-rules.php', { turf_id: turfId, action: 'toggle_coupon', coupon_id: Number(b.dataset.id) });
                loadPricing();
            });
        });
    }

    document.getElementById('rule-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/pricing-rules.php', {
                turf_id: turfId,
                action: 'create_rule',
                name: document.getElementById('r-name').value.trim(),
                rule_type: document.getElementById('r-type').value,
                pitch_id: document.getElementById('r-pitch').value || null,
                day_of_week_mask: document.getElementById('r-days').value,
                specific_date: document.getElementById('r-date').value || null,
                start_time: document.getElementById('r-start').value ? document.getElementById('r-start').value + ':00' : null,
                end_time: document.getElementById('r-end').value ? document.getElementById('r-end').value + ':00' : null,
                adjustment_type: document.getElementById('r-atype').value,
                adjustment_value: Number(document.getElementById('r-aval').value),
                is_stackable: document.getElementById('r-stack').checked,
            });
            document.getElementById('rule-form').reset();
            alertEl.textContent = 'Pricing rule added (logged to audit trail).';
            alertEl.className = 'alert alert-success';
            loadPricing();
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    document.getElementById('coupon-create-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/pricing-rules.php', {
                turf_id: turfId,
                action: 'create_coupon',
                code: document.getElementById('c-code').value.trim(),
                discount_type: document.getElementById('c-type').value,
                discount_value: Number(document.getElementById('c-val').value),
                max_discount_amount: document.getElementById('c-max').value || null,
                min_booking_amount: Number(document.getElementById('c-min').value || 0),
                valid_days: Number(document.getElementById('c-days').value || 30),
            });
            document.getElementById('coupon-create-form').reset();
            alertEl.textContent = 'Promo coupon created.';
            alertEl.className = 'alert alert-success';
            loadPricing();
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    loadPricing();
})();
</script>
