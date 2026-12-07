<?php
/**
 * Staff Management & Role-Based Permissions (Owner / Super Admin).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin_layout.php';

$user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER]);
$activeTurf = resolveSelectedTurf($user);
$turfId = $activeTurf ? (int) $activeTurf['id'] : 1;

renderAdminHeader('Staff Management', 'staff', $user, $activeTurf);
?>

<h1 style="margin-top:0;">Staff &amp; Gate Permissions</h1>
<div id="st-alert" class="alert hidden"></div>

<section class="section-card">
    <h2>Assigned Staff</h2>
    <div id="staff-list" class="pitch-list" style="margin-bottom:1.25rem;">Loading...</div>

    <h3>Add Ground Staff</h3>
    <form id="staff-form" style="display:grid; gap:0.75rem; max-width:560px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:0.65rem;">
            <div>
                <label class="form-label" for="s-name">Full Name</label>
                <input id="s-name" type="text" class="form-input" required>
            </div>
            <div>
                <label class="form-label" for="s-title">Role Title</label>
                <input id="s-title" type="text" class="form-input" value="Shift Attendant">
            </div>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:0.65rem;">
            <div>
                <label class="form-label" for="s-email">Work Email</label>
                <input id="s-email" type="email" class="form-input" required>
            </div>
            <div>
                <label class="form-label" for="s-phone">Mobile (optional)</label>
                <input id="s-phone" type="tel" class="form-input">
            </div>
        </div>
        <div>
            <label class="form-label" for="s-pass">Password (min 8 chars for new account)</label>
            <input id="s-pass" type="password" class="form-input" minlength="8">
        </div>
        <div class="subcard">
            <span class="form-label">Permissions</span>
            <label class="checkbox-row"><input id="sp-cal" type="checkbox" checked><span>View Calendar</span></label>
            <label class="checkbox-row"><input id="sp-wi" type="checkbox" checked><span>Create Walk-in Bookings</span></label>
            <label class="checkbox-row"><input id="sp-chk" type="checkbox" checked><span>Check-in &amp; Collect Venue Balance</span></label>
            <label class="checkbox-row"><input id="sp-blk" type="checkbox"><span>Block / Unblock Slots</span></label>
            <label class="checkbox-row" style="margin-bottom:0;"><input id="sp-rep" type="checkbox"><span>View Revenue Reports</span></label>
        </div>
        <button type="submit" class="btn btn-primary">Add Staff Member</button>
    </form>
</section>

<?php renderAdminFooter(); ?>
<script>
(() => {
    const turfId = <?= (int) $turfId ?>;
    const alertEl = document.getElementById('st-alert');

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    async function loadStaff() {
        const data = await MahixApi.get(`../api/admin/staff.php?turf_id=${turfId}`);
        document.getElementById('staff-list').innerHTML = (data.staff || []).map((st) => {
            const p = st.permissions || {};
            return `
                <div class="pitch-card" style="align-items:flex-start;">
                    <div>
                        <strong>${esc(st.full_name)}</strong> <span class="pill pill-muted">${esc(st.role_title)}</span>
                        <div class="turf-card-loc">${esc(st.email)} · ${esc(st.phone || 'No phone')}</div>
                        <div class="tag-row" style="margin-top:0.5rem;">
                            <label class="checkbox-row"><input type="checkbox" class="js-p-${st.id}" data-k="calendar_view" ${p.calendar_view ? 'checked' : ''}><span>Calendar</span></label>
                            <label class="checkbox-row"><input type="checkbox" class="js-p-${st.id}" data-k="walkin_booking" ${p.walkin_booking ? 'checked' : ''}><span>Walk-in</span></label>
                            <label class="checkbox-row"><input type="checkbox" class="js-p-${st.id}" data-k="checkin" ${p.checkin ? 'checked' : ''}><span>Check-in</span></label>
                            <label class="checkbox-row"><input type="checkbox" class="js-p-${st.id}" data-k="block_slots" ${p.block_slots ? 'checked' : ''}><span>Block</span></label>
                            <label class="checkbox-row"><input type="checkbox" class="js-p-${st.id}" data-k="view_reports" ${p.view_reports ? 'checked' : ''}><span>Reports</span></label>
                        </div>
                    </div>
                    <div class="tag-row">
                        <button type="button" class="btn btn-primary btn-sm js-save-st" data-id="${st.id}" data-act="${st.is_active ? 1 : 0}">Save Permissions</button>
                    </div>
                </div>
            `;
        }).join('');

        document.querySelectorAll('.js-save-st').forEach((b) => {
            b.addEventListener('click', async () => {
                const sid = Number(b.dataset.id);
                const perms = {};
                document.querySelectorAll(`.js-p-${sid}`).forEach((cb) => { perms[cb.dataset.k] = cb.checked; });
                await MahixApi.post('../api/admin/staff.php', {
                    turf_id: turfId,
                    action: 'update_permissions',
                    staff_id: sid,
                    is_active: Number(b.dataset.act) === 1,
                    permissions: perms,
                });
                alertEl.textContent = 'Staff permissions updated.';
                alertEl.className = 'alert alert-success';
            });
        });
    }

    document.getElementById('staff-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/admin/staff.php', {
                turf_id: turfId,
                action: 'add_staff',
                full_name: document.getElementById('s-name').value.trim(),
                role_title: document.getElementById('s-title').value.trim(),
                email: document.getElementById('s-email').value.trim(),
                phone: document.getElementById('s-phone').value.trim(),
                password: document.getElementById('s-pass').value,
                permissions: {
                    calendar_view: document.getElementById('sp-cal').checked,
                    walkin_booking: document.getElementById('sp-wi').checked,
                    checkin: document.getElementById('sp-chk').checked,
                    block_slots: document.getElementById('sp-blk').checked,
                    view_reports: document.getElementById('sp-rep').checked,
                },
            });
            document.getElementById('staff-form').reset();
            alertEl.textContent = 'Staff account saved.';
            alertEl.className = 'alert alert-success';
            loadStaff();
        } catch (err) {
            alertEl.textContent = err.message;
            alertEl.className = 'alert alert-error';
        }
    });

    loadStaff();
})();
</script>
