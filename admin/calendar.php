<?php
/**
 * Owner & Staff Calendar (Day/Week view), Block Slots, Walk-in Booking & Check-in.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER, ROLE_STAFF]);
$activeTurf = resolveSelectedTurf($user);
if (!$activeTurf) {
    exit('No turf assigned.');
}
$turfId = (int) $activeTurf['id'];
requireTurfAccess($turfId, 'calendar_view');

$todayLocal = (new DateTimeImmutable('today', new DateTimeZone((string) $activeTurf['timezone'])))->format('Y-m-d');
renderAdminHeader('Calendar & Walk-in', 'calendar', $user, $activeTurf);
?>

<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem; margin-bottom:1rem;">
    <h1 style="margin:0;">Turf Calendar &amp; Gate Desk</h1>

    <!-- Quick QR / Booking Code Check-in -->
    <form id="quick-checkin-form" style="display:flex; gap:0.5rem; flex-wrap:wrap; max-width:100%;">
        <input id="quick-code" type="text" class="form-input" style="flex:1 1 200px; min-width:0;" placeholder="Booking code (MHX-...)" required>
        <button type="submit" class="btn btn-primary btn-sm">Quick Check-in</button>
    </form>
</div>

<div id="cal-alert" class="alert hidden"></div>

<section class="section-card">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(min(170px, 100%), 1fr)); gap:0.75rem; align-items:end; margin-bottom:1rem;">
        <div style="min-width:0;">
            <label for="cal-pitch" class="form-label">Pitch</label>
            <select id="cal-pitch" class="form-select"></select>
        </div>
        <div style="min-width:0;">
            <label for="cal-date" class="form-label">Date</label>
            <input id="cal-date" type="date" class="form-input" value="<?= e($todayLocal) ?>">
        </div>
        <div style="min-width:0;">
            <label for="cal-view" class="form-label">View</label>
            <select id="cal-view" class="form-select">
                <option value="day">Day View</option>
                <option value="week">Week View (7 Days)</option>
            </select>
        </div>
    </div>

    <div id="cal-days-container">Loading calendar...</div>
</section>

<!-- Walk-in Modal / Inline Panel -->
<section id="walkin-panel" class="section-card hidden" style="border: 2px solid var(--color-primary);">
    <div style="display:flex; justify-content:space-between; align-items:center;">
        <h2 style="margin:0;">Quick Walk-in Booking</h2>
        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('walkin-panel').classList.add('hidden')">Close</button>
    </div>
    <p id="wi-slot-label" class="turf-card-loc"></p>
    <form id="walkin-form" style="display:grid; gap:0.75rem; max-width:520px;">
        <input type="hidden" id="wi-start">
        <input type="hidden" id="wi-end">
        <div>
            <label class="form-label" for="wi-name">Player Name</label>
            <input id="wi-name" type="text" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="wi-phone">Mobile Number (10 digits)</label>
            <input id="wi-phone" type="tel" class="form-input" required>
        </div>
        <div>
            <label class="form-label" for="wi-method">Payment Collected</label>
            <select id="wi-method" class="form-select">
                <option value="upi_venue">UPI at Venue</option>
                <option value="cash">Cash</option>
                <option value="card_venue">Card at Venue</option>
                <option value="pay_at_venue">Collect Later</option>
            </select>
        </div>
        <button type="submit" class="btn btn-accent">Confirm Walk-in Booking</button>
    </form>
</section>

<!-- Block Slot Panel -->
<section id="block-panel" class="section-card hidden" style="border: 2px solid var(--color-danger);">
    <div style="display:flex; justify-content:space-between; align-items:center;">
        <h2 style="margin:0;">Block Slot</h2>
        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('block-panel').classList.add('hidden')">Close</button>
    </div>
    <p id="blk-slot-label" class="turf-card-loc"></p>
    <form id="block-form" style="display:grid; gap:0.75rem; max-width:520px;">
        <input type="hidden" id="blk-start">
        <input type="hidden" id="blk-end">
        <div>
            <label class="form-label" for="blk-type">Block Type</label>
            <select id="blk-type" class="form-select">
                <option value="maintenance">Maintenance</option>
                <option value="private_event">Private Event / Tournament</option>
                <option value="weather">Weather / Rain</option>
                <option value="holiday">Holiday</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="blk-scope">Scope</label>
            <select id="blk-scope" class="form-select">
                <option value="pitch">Selected Pitch Only</option>
                <option value="turf">Entire Turf (All Pitches)</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="blk-reason">Reason</label>
            <input id="blk-reason" type="text" class="form-input" placeholder="e.g. Turf brushing &amp; net repair" required>
        </div>
        <button type="submit" class="btn" style="background:var(--color-danger); color:#fff;">Block Time Slot</button>
    </form>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const pitchSel = document.getElementById('cal-pitch');
    const dateInp = document.getElementById('cal-date');
    const viewSel = document.getElementById('cal-view');
    const daysWrap = document.getElementById('cal-days-container');
    const alertEl = document.getElementById('cal-alert');
    let pitchesHydrated = false;

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    function showAlert(msg, type = 'error') {
        alertEl.textContent = msg;
        alertEl.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
    }

    async function loadCalendar() {
        alertEl.className = 'alert hidden';
        const params = new URLSearchParams({
            turf_id: String(turfId),
            date: dateInp.value,
            view: viewSel.value,
        });
        if (pitchSel.value) params.set('pitch_id', pitchSel.value);

        try {
            const data = await MahixApi.get(`../api/admin/calendar.php?${params.toString()}`);
            if (!pitchesHydrated) {
                pitchSel.innerHTML = (data.pitches || [])
                    .map((p) => `<option value="${p.id}">${esc(p.name)}</option>`)
                    .join('');
                pitchSel.value = String(data.selected_pitch_id);
                pitchesHydrated = true;
            }

            daysWrap.innerHTML = (data.days || []).map((day) => {
                const slotsHtml = (day.slots || []).map((s) => {
                    let info = `Rs ${Math.round(s.price)}`;
                    let actions = '';

                    if (s.booking) {
                        info = `<strong>${esc(s.booking.booking_code)}</strong> · ${esc(s.booking.customer_name)} (${esc(s.booking.customer_phone)}) · ${esc(s.booking.pitch_name)}`;
                        if (s.booking.status === 'confirmed') {
                            actions += `<button type="button" class="btn btn-primary btn-sm js-act" data-act="check_in" data-id="${s.booking.booking_id}" data-bal="${s.booking.balance_due}">Check In</button> `;
                            actions += `<button type="button" class="btn btn-ghost btn-sm js-act" data-act="no_show" data-id="${s.booking.booking_id}">No-Show</button>`;
                        } else if (s.booking.status === 'checked_in') {
                            actions += `<button type="button" class="btn btn-primary btn-sm js-act" data-act="complete" data-id="${s.booking.booking_id}">Complete</button>`;
                        }
                    } else if (s.block) {
                        info = `<strong>Blocked (${esc(s.block.block_type)})</strong>: ${esc(s.block.reason)}`;
                        actions = `<button type="button" class="btn btn-ghost btn-sm js-unblock" data-bid="${s.block.block_id}">Unblock</button>`;
                    } else if (s.state === 'available') {
                        actions = `
                            <button type="button" class="btn btn-accent btn-sm js-open-wi" data-start="${esc(s.start_utc)}" data-end="${esc(s.end_utc)}" data-lbl="${esc(day.label + ' ' + s.display_range)}">Walk-in</button>
                            <button type="button" class="btn btn-ghost btn-sm js-open-blk" data-start="${esc(s.start_utc)}" data-end="${esc(s.end_utc)}" data-lbl="${esc(day.label + ' ' + s.display_range)}">Block</button>
                        `;
                    }

                    return `
                        <div class="cal-slot st-${esc(s.state)}">
                            <div>
                                <strong>${esc(s.display_range)}</strong>
                                <span class="pill pill-muted" style="margin-left:0.4rem;">${esc(s.state.toUpperCase())}</span>
                                <div style="font-size:0.88rem; margin-top:0.2rem;">${info}</div>
                            </div>
                            <div class="tag-row">${actions}</div>
                        </div>
                    `;
                }).join('');

                return `<div style="margin-bottom:1.25rem;"><h3 style="margin:0 0 0.6rem;">${esc(day.label)}</h3><div class="cal-grid">${slotsHtml}</div></div>`;
            }).join('');

            bindSlotHandlers();
        } catch (err) {
            showAlert(err.message);
        }
    }

    function bindSlotHandlers() {
        daysWrap.querySelectorAll('.js-open-wi').forEach((b) => {
            b.addEventListener('click', () => {
                document.getElementById('wi-start').value = b.dataset.start;
                document.getElementById('wi-end').value = b.dataset.end;
                document.getElementById('wi-slot-label').textContent = b.dataset.lbl;
                document.getElementById('walkin-panel').classList.remove('hidden');
                document.getElementById('block-panel').classList.add('hidden');
                document.getElementById('walkin-panel').scrollIntoView({ behavior: 'smooth' });
            });
        });

        daysWrap.querySelectorAll('.js-open-blk').forEach((b) => {
            b.addEventListener('click', () => {
                document.getElementById('blk-start').value = b.dataset.start;
                document.getElementById('blk-end').value = b.dataset.end;
                document.getElementById('blk-slot-label').textContent = b.dataset.lbl;
                document.getElementById('block-panel').classList.remove('hidden');
                document.getElementById('walkin-panel').classList.add('hidden');
                document.getElementById('block-panel').scrollIntoView({ behavior: 'smooth' });
            });
        });

        daysWrap.querySelectorAll('.js-unblock').forEach((b) => {
            b.addEventListener('click', async () => {
                try {
                    await MahixApi.post('../api/admin/block-slot.php', {
                        turf_id: turfId,
                        action: 'delete',
                        block_id: Number(b.dataset.bid),
                    });
                    loadCalendar();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });

        daysWrap.querySelectorAll('.js-act').forEach((b) => {
            b.addEventListener('click', async () => {
                const act = b.dataset.act;
                let method = '';
                if (act === 'check_in' && Number(b.dataset.bal || 0) > 0) {
                    method = window.prompt(`Balance Rs ${b.dataset.bal} due. Collection method (cash / upi_venue / card_venue):`, 'upi_venue') || '';
                }
                try {
                    await MahixApi.post('../api/admin/booking-action.php', {
                        booking_id: Number(b.dataset.id),
                        action: act,
                        collect_balance_method: method,
                    });
                    loadCalendar();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });
    }

    document.getElementById('walkin-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const res = await MahixApi.post('../api/admin/walkin-booking.php', {
                turf_id: turfId,
                pitch_id: Number(pitchSel.value),
                start_utc: document.getElementById('wi-start').value,
                end_utc: document.getElementById('wi-end').value,
                customer_name: document.getElementById('wi-name').value.trim(),
                customer_phone: document.getElementById('wi-phone').value.trim(),
                payment_method: document.getElementById('wi-method').value,
            });
            document.getElementById('walkin-panel').classList.add('hidden');
            document.getElementById('walkin-form').reset();
            showAlert(`Walk-in ${res.booking_code} confirmed!`, 'success');
            loadCalendar();
        } catch (err) {
            showAlert(err.message);
        }
    });

    document.getElementById('block-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/block-slot.php', {
                turf_id: turfId,
                action: 'create',
                pitch_id: document.getElementById('blk-scope').value === 'turf' ? null : Number(pitchSel.value),
                start_utc: document.getElementById('blk-start').value,
                end_utc: document.getElementById('blk-end').value,
                block_type: document.getElementById('blk-type').value,
                reason: document.getElementById('blk-reason').value.trim(),
            });
            document.getElementById('block-panel').classList.add('hidden');
            document.getElementById('block-form').reset();
            showAlert('Slot blocked successfully.', 'success');
            loadCalendar();
        } catch (err) {
            showAlert(err.message);
        }
    });

    document.getElementById('quick-checkin-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const code = document.getElementById('quick-code').value.trim();
            await MahixApi.post('../api/admin/booking-action.php', {
                booking_code: code,
                action: 'check_in',
            });
            document.getElementById('quick-code').value = '';
            showAlert(`Checked in ${code}!`, 'success');
            loadCalendar();
        } catch (err) {
            showAlert(err.message);
        }
    });

    [pitchSel, dateInp, viewSel].forEach((el) => el.addEventListener('change', loadCalendar));
    loadCalendar();
})();
</script>
