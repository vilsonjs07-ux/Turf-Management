<?php
/**
 * Customer Bookings Dashboard: Upcoming/Past tabs, Cancel (with refund preview),
 * Reschedule, Rebook, QR Pass link, and Completed Match Reviews.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = requireAuth(appPath('public/login.php'));
renderPublicHeader('My Bookings', 'bookings');
?>

<main class="container" style="padding-top: 1.5rem; padding-bottom: 4rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
        <h1 style="margin: 0;">My Bookings</h1>
        <a href="./turf.php?slug=playspots#slot-selector-anchor" class="btn btn-primary btn-sm">+ Book New Slot</a>
    </div>

    <div id="mb-alert" class="alert hidden" role="alert"></div>

    <!-- Upcoming / Past Tabs -->
    <div class="tag-row" style="margin-bottom: 1.25rem;" role="tablist">
        <button type="button" class="btn btn-primary btn-sm" id="tab-upcoming" role="tab" aria-selected="true">
            Upcoming (<span id="count-upcoming">0</span>)
        </button>
        <button type="button" class="btn btn-ghost btn-sm" id="tab-past" role="tab" aria-selected="false">
            Past (<span id="count-past">0</span>)
        </button>
    </div>

    <div id="bookings-list">
        <div class="section-card"><div class="skeleton" style="height: 96px;"></div></div>
    </div>

    <!-- Reschedule Drawer / Panel -->
    <section id="reschedule-panel" class="section-card hidden" style="border: 2px solid var(--color-primary);">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h2 style="margin: 0;">Reschedule Booking <span id="rs-code"></span></h2>
            <button type="button" id="rs-close-btn" class="btn btn-ghost btn-sm">Close</button>
        </div>
        <p class="turf-card-loc">Pick a new date and an available slot on <strong id="rs-pitch"></strong>.</p>
        <div class="form-group" style="max-width: 240px;">
            <label for="rs-date" class="form-label">New Date</label>
            <input type="date" id="rs-date" class="form-input">
        </div>
        <div id="rs-slots-grid" class="slot-grid"></div>
    </section>

    <!-- Review Drawer / Panel -->
    <section id="review-panel" class="section-card hidden" style="border: 2px solid var(--color-accent);">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <h2 style="margin: 0;">Rate Your Match (<span id="rv-code"></span>)</h2>
            <button type="button" id="rv-close-btn" class="btn btn-ghost btn-sm">Close</button>
        </div>
        <form id="review-form" style="margin-top: 0.75rem;">
            <div class="form-group" style="max-width: 220px;">
                <label for="rv-rating" class="form-label">Rating</label>
                <select id="rv-rating" class="form-select" required>
                    <option value="5">★★★★★ (5 - Excellent)</option>
                    <option value="4">★★★★☆ (4 - Very Good)</option>
                    <option value="3">★★★☆☆ (3 - Good)</option>
                    <option value="2">★★☆☆☆ (2 - Fair)</option>
                    <option value="1">★☆☆☆☆ (1 - Poor)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="rv-title" class="form-label">Headline (optional)</label>
                <input id="rv-title" type="text" maxlength="120" class="form-input" placeholder="e.g. Great floodlights & surface">
            </div>
            <div class="form-group">
                <label for="rv-comment" class="form-label">Review</label>
                <textarea id="rv-comment" rows="3" maxlength="1500" class="form-input" placeholder="Share how the pitch, lighting, and check-in went..."></textarea>
            </div>
            <button type="submit" class="btn btn-accent">Submit Review</button>
        </form>
    </section>
</main>

<?php renderPublicFooter('bookings'); ?>
<script>
(() => {
    const listEl = document.getElementById('bookings-list');
    const alertEl = document.getElementById('mb-alert');
    const tabUp = document.getElementById('tab-upcoming');
    const tabPast = document.getElementById('tab-past');
    const rsPanel = document.getElementById('reschedule-panel');
    const rvPanel = document.getElementById('review-panel');

    let state = { upcoming: [], past: [] };
    let activeTab = 'upcoming';
    let rsTarget = null;
    let rvBookingCode = '';

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s ?? '';
        return d.innerHTML;
    }

    function showAlert(msg, type = 'error') {
        alertEl.textContent = msg;
        alertEl.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function renderList() {
        const items = state[activeTab] || [];
        document.getElementById('count-upcoming').textContent = String((state.upcoming || []).length);
        document.getElementById('count-past').textContent = String((state.past || []).length);

        if (items.length === 0) {
            listEl.innerHTML = `
                <div class="empty-state">
                    <h3 style="margin-top:0;">No ${activeTab} bookings</h3>
                    <p class="turf-card-loc">Ready for a match? Browse open slots on Playspots.</p>
                    <a href="./turf.php?slug=playspots#slot-selector-anchor" class="btn btn-accent">Find Slots</a>
                </div>
            `;
            return;
        }

        listEl.innerHTML = items.map((b) => {
            const primaryLink = b.status === 'pending'
                ? `<a href="./checkout.php?code=${encodeURIComponent(b.booking_code)}" class="btn btn-accent btn-sm">Resume Checkout</a>`
                : `<a href="./confirmation.php?code=${encodeURIComponent(b.booking_code)}" class="btn btn-primary btn-sm">Pass &amp; Invoice</a>`;

            const cancelBtn = b.can_cancel
                ? `<button type="button" class="btn btn-ghost btn-sm js-cancel" data-code="${esc(b.booking_code)}" data-pct="${b.cancellation_preview.refund_pct}" data-amt="${b.cancellation_preview.refund_amount}">Cancel</button>`
                : '';

            const reschedBtn = b.can_reschedule
                ? `<button type="button" class="btn btn-ghost btn-sm js-resched" data-code="${esc(b.booking_code)}" data-turf="${b.turf_id}" data-pitch="${b.pitch_id}" data-pitch-name="${esc(b.pitch_name)}">Reschedule</button>`
                : '';

            const reviewBtn = b.can_review
                ? `<button type="button" class="btn btn-accent btn-sm js-review" data-code="${esc(b.booking_code)}">Write Review</button>`
                : (b.review_rating ? `<span class="pill">Reviewed ★ ${b.review_rating}/5</span>` : '');

            return `
                <article class="section-card">
                    <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.5rem;">
                        <div>
                            <strong style="font-size:1.1rem;">${esc(b.turf_name)}</strong>
                            <span class="pill pill-muted">${esc(b.booking_code)}</span>
                        </div>
                        <span class="pill ${b.status === 'cancelled' || b.status === 'expired' ? 'pill-accent' : ''}">${esc(b.status.toUpperCase())}</span>
                    </div>
                    <div class="turf-card-loc" style="margin-bottom:0.65rem;">
                        ${esc(b.pitch_name)} &middot; ${esc(b.display_date)} &middot; ${esc(b.display_time)}
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.75rem;">
                        <div>
                            <strong>Paid: Rs ${Number(b.amount_paid).toLocaleString('en-IN')}</strong>
                            ${b.balance_due > 0 ? `<span class="turf-card-loc"> · Balance at venue: Rs ${Number(b.balance_due).toLocaleString('en-IN')}</span>` : ''}
                        </div>
                        <div class="tag-row">
                            ${primaryLink}
                            ${reschedBtn}
                            ${cancelBtn}
                            ${reviewBtn}
                            <a href="./turf.php?slug=${encodeURIComponent(b.turf_slug)}" class="btn btn-ghost btn-sm">Rebook</a>
                        </div>
                    </div>
                </article>
            `;
        }).join('');

        listEl.querySelectorAll('.js-cancel').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const code = btn.dataset.code;
                const pct = btn.dataset.pct;
                const amt = btn.dataset.amt;
                const ok = window.confirm(
                    `Cancel booking ${code}?\nPolicy refund: ${pct}% (Rs ${amt}). Proceed?`
                );
                if (!ok) return;
                try {
                    const res = await MahixApi.post('../api/bookings/cancel.php', { booking_code: code });
                    showAlert(`Booking ${res.booking_code} cancelled. Refund amount: Rs ${res.refund_amount} (${res.refund_pct}%).`, 'success');
                    await loadBookings();
                } catch (err) {
                    showAlert(err.message);
                }
            });
        });

        listEl.querySelectorAll('.js-resched').forEach((btn) => {
            btn.addEventListener('click', () => {
                rsTarget = {
                    code: btn.dataset.code,
                    turfId: Number(btn.dataset.turf),
                    pitchId: Number(btn.dataset.pitch),
                    pitchName: btn.dataset.pitchName,
                };
                document.getElementById('rs-code').textContent = rsTarget.code;
                document.getElementById('rs-pitch').textContent = rsTarget.pitchName;
                const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
                document.getElementById('rs-date').value = tomorrow;
                rsPanel.classList.remove('hidden');
                rvPanel.classList.add('hidden');
                loadRescheduleSlots();
                rsPanel.scrollIntoView({ behavior: 'smooth' });
            });
        });

        listEl.querySelectorAll('.js-review').forEach((btn) => {
            btn.addEventListener('click', () => {
                rvBookingCode = btn.dataset.code;
                document.getElementById('rv-code').textContent = rvBookingCode;
                rvPanel.classList.remove('hidden');
                rsPanel.classList.add('hidden');
                rvPanel.scrollIntoView({ behavior: 'smooth' });
            });
        });
    }

    async function loadRescheduleSlots() {
        if (!rsTarget) return;
        const grid = document.getElementById('rs-slots-grid');
        grid.innerHTML = '<div class="skeleton" style="height:56px;"></div>';
        const d = document.getElementById('rs-date').value;
        try {
            const data = await MahixApi.get(`../api/slots/availability.php?turf_id=${rsTarget.turfId}&pitch_id=${rsTarget.pitchId}&date=${encodeURIComponent(d)}`);
            const available = (data.slots || []).filter((s) => s.status === 'available');
            if (available.length === 0) {
                grid.innerHTML = '<p class="turf-card-loc">No open slots on this date.</p>';
                return;
            }
            grid.innerHTML = available.map((s) => `
                <button type="button" class="slot-btn" data-start="${esc(s.start_utc)}" data-end="${esc(s.end_utc)}">
                    <span class="slot-time">${esc(s.display_label)}</span>
                    <span class="slot-price">Rs ${Math.round(s.final_price)}</span>
                </button>
            `).join('');

            grid.querySelectorAll('.slot-btn').forEach((b) => {
                b.addEventListener('click', async () => {
                    if (!window.confirm(`Move ${rsTarget.code} to ${d} ${b.querySelector('.slot-time').textContent}?`)) return;
                    try {
                        const res = await MahixApi.post('../api/bookings/reschedule.php', {
                            booking_code: rsTarget.code,
                            start_utc: b.dataset.start,
                            end_utc: b.dataset.end,
                        });
                        window.location.href = res.confirmation_url;
                    } catch (err) {
                        showAlert(err.message);
                    }
                });
            });
        } catch (err) {
            grid.innerHTML = `<p class="alert alert-error">${esc(err.message)}</p>`;
        }
    }

    document.getElementById('rs-date').addEventListener('change', loadRescheduleSlots);
    document.getElementById('rs-close-btn').addEventListener('click', () => rsPanel.classList.add('hidden'));
    document.getElementById('rv-close-btn').addEventListener('click', () => rvPanel.classList.add('hidden'));

    document.getElementById('review-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            await MahixApi.post('../api/reviews/create.php', {
                booking_code: rvBookingCode,
                rating: Number(document.getElementById('rv-rating').value),
                title: document.getElementById('rv-title').value.trim(),
                comment: document.getElementById('rv-comment').value.trim(),
            });
            rvPanel.classList.add('hidden');
            showAlert('Thank you! Your review has been published.', 'success');
            await loadBookings();
        } catch (err) {
            showAlert(err.message);
        }
    });

    tabUp.addEventListener('click', () => {
        activeTab = 'upcoming';
        tabUp.className = 'btn btn-primary btn-sm';
        tabPast.className = 'btn btn-ghost btn-sm';
        renderList();
    });

    tabPast.addEventListener('click', () => {
        activeTab = 'past';
        tabPast.className = 'btn btn-primary btn-sm';
        tabUp.className = 'btn btn-ghost btn-sm';
        renderList();
    });

    async function loadBookings() {
        try {
            state = await MahixApi.get('../api/bookings/my-list.php');
            renderList();
        } catch (err) {
            showAlert(err.message);
        }
    }

    loadBookings();
})();
</script>
