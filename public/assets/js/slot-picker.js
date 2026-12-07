/**
 * Interactive Slot Picker: Pitch-size selector, 14-day date strip, colour-coded
 * hourly slots, live total calculation (with GST), and 8-minute hold creation.
 */
window.MahixSlotPicker = (() => {
    let turfData = null;
    let pitchesList = [];
    let selectedPitchId = null;
    let selectedDate = '';
    let currentSlots = [];
    const selectedSlotMap = new Map(); // key: start_utc -> slot object

    const sportSelect = () => document.getElementById('booking-sport-select');
    const pitchGrid = () => document.getElementById('pitch-selector-grid');
    const dateStrip = () => document.getElementById('date-strip');
    const slotGrid = () => document.getElementById('slot-grid');
    const slotError = () => document.getElementById('slot-grid-error');
    const summaryBar = () => document.getElementById('slot-summary-bar');
    const mobileBar = () => document.getElementById('mobile-book-bar');
    const checkoutBtn = () => document.getElementById('hold-checkout-btn');

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function getPaymentMode() {
        const checked = document.querySelector('input[name="payment_mode"]:checked');
        return checked ? checked.value : 'full_online';
    }

    function updateSummaryBar() {
        const count = selectedSlotMap.size;
        if (count === 0) {
            summaryBar().classList.add('hidden');
            mobileBar().classList.remove('hidden');
            return;
        }

        mobileBar().classList.add('hidden');
        summaryBar().classList.remove('hidden');

        let subtotal = 0;
        selectedSlotMap.forEach((s) => {
            subtotal += Number(s.final_price);
        });
        subtotal = Math.round(subtotal * 100) / 100;

        const gstPct = Number(turfData?.gst_rate_pct || 18);
        const gstAmt = Math.round(subtotal * (gstPct / 100) * 100) / 100;
        const grandTotal = Math.round((subtotal + gstAmt) * 100) / 100;

        const mode = getPaymentMode();
        const advPct = Number(turfData?.advance_deposit_pct || 30);
        const dueNow = mode === 'advance_deposit'
            ? Math.round(grandTotal * (advPct / 100) * 100) / 100
            : grandTotal;

        const pitchObj = pitchesList.find((p) => p.id === selectedPitchId);
        document.getElementById('summary-slots-text').textContent =
            `${count} slot${count > 1 ? 's' : ''} · ${pitchObj ? pitchObj.name : ''}`;
        document.getElementById('summary-tax-text').textContent =
            `Subtotal Rs ${subtotal.toLocaleString('en-IN')} + ${gstPct}% GST (Rs ${gstAmt.toLocaleString('en-IN')})`;
        document.getElementById('summary-due-now').textContent =
            `Rs ${dueNow.toLocaleString('en-IN')}`;
        document.getElementById('summary-total-note').textContent =
            mode === 'advance_deposit'
                ? `Pay now (${advPct}% of Rs ${grandTotal.toLocaleString('en-IN')})`
                : 'Total incl. GST (8-min hold)';
    }

    function renderPitchSelector() {
        const pitchNamesById = {};
        pitchesList.forEach((p) => { pitchNamesById[p.id] = p.name; });

        pitchGrid().innerHTML = pitchesList.map((p) => {
            const isSelected = p.id === selectedPitchId;
            const splitInfo = p.parent_pitch_id
                ? `<div style="font-size:0.78rem; color: var(--color-text-muted);">Split of ${escapeHtml(pitchNamesById[p.parent_pitch_id] || 'Full Arena')}</div>`
                : '';
            return `
                <button type="button" class="pitch-option-btn${isSelected ? ' is-selected' : ''}" data-pitch-id="${p.id}">
                    <div style="font-weight: 700;">${escapeHtml(p.name)}</div>
                    <div style="font-size: 0.84rem; color: var(--color-text-muted);">${escapeHtml(p.size_label || '')} · Up to ${p.capacity}</div>
                    ${splitInfo}
                    <div style="margin-top: 0.35rem; font-weight: 700; color: var(--color-primary-dark);">Rs ${Math.round(p.base_price).toLocaleString('en-IN')}/hr base</div>
                </button>
            `;
        }).join('');

        pitchGrid().querySelectorAll('.pitch-option-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const nextId = Number(btn.dataset.pitchId);
                if (nextId !== selectedPitchId) {
                    selectedPitchId = nextId;
                    selectedSlotMap.clear();
                    renderPitchSelector();
                    updateSummaryBar();
                    loadAvailability();
                }
            });
        });
    }

    function renderDateStrip(strip) {
        if (!strip || strip.length === 0) return;
        dateStrip().innerHTML = strip.map((d) => `
            <button
                type="button"
                role="tab"
                aria-selected="${d.date === selectedDate ? 'true' : 'false'}"
                class="date-pill-btn${d.date === selectedDate ? ' is-selected' : ''}"
                data-date="${escapeHtml(d.date)}"
            >
                <span class="d-day">${d.is_today ? 'Today' : escapeHtml(d.weekday)}</span>
                <span class="d-num">${escapeHtml(d.day_num)}</span>
                <span class="d-mon">${escapeHtml(d.month)}</span>
            </button>
        `).join('');

        dateStrip().querySelectorAll('.date-pill-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                selectedDate = btn.dataset.date;
                selectedSlotMap.clear();
                updateSummaryBar();
                loadAvailability();
            });
        });
    }

    function renderSlots(slots) {
        currentSlots = slots || [];
        if (currentSlots.length === 0) {
            slotGrid().innerHTML = '<p class="turf-card-loc">No slots configured for this date.</p>';
            return;
        }

        slotGrid().innerHTML = currentSlots.map((slot) => {
            const isSelected = selectedSlotMap.has(slot.start_utc);
            const classes = ['slot-btn'];
            if (slot.status === 'booked') classes.push('is-booked');
            else if (slot.status === 'past') classes.push('is-past');
            else {
                if (slot.is_peak || slot.has_floodlight_charge) classes.push('is-peak');
                if (isSelected) classes.push('is-selected');
            }

            const disabled = slot.status !== 'available' ? 'disabled' : '';
            const priceLabel = slot.status === 'available'
                ? `Rs ${Math.round(slot.final_price).toLocaleString('en-IN')}`
                : (slot.unavailable_reason || 'Unavailable');

            return `
                <button
                    type="button"
                    class="${classes.join(' ')}"
                    data-start="${escapeHtml(slot.start_utc)}"
                    ${disabled}
                    aria-pressed="${isSelected ? 'true' : 'false'}"
                    title="${escapeHtml(slot.display_range)}"
                >
                    <span class="slot-time">${escapeHtml(slot.display_label)}</span>
                    <span class="slot-price">${escapeHtml(priceLabel)}</span>
                </button>
            `;
        }).join('');

        slotGrid().querySelectorAll('.slot-btn:not(:disabled)').forEach((btn) => {
            btn.addEventListener('click', () => {
                const startUtc = btn.dataset.start;
                const slotObj = currentSlots.find((s) => s.start_utc === startUtc);
                if (!slotObj) return;

                if (selectedSlotMap.has(startUtc)) {
                    selectedSlotMap.delete(startUtc);
                } else {
                    if (selectedSlotMap.size >= 8) {
                        slotError().textContent = 'You can select up to 8 slots in a single booking.';
                        slotError().classList.remove('hidden');
                        return;
                    }
                    slotError().classList.add('hidden');
                    selectedSlotMap.set(startUtc, slotObj);
                }
                renderSlots(currentSlots);
                updateSummaryBar();
            });
        });
    }

    async function loadAvailability() {
        slotError().classList.add('hidden');
        slotGrid().innerHTML = Array.from({ length: 8 })
            .map(() => '<div class="skeleton" style="height: 62px;"></div>')
            .join('');

        try {
            const params = new URLSearchParams({
                turf_id: String(turfData.id),
                pitch_id: String(selectedPitchId),
            });
            if (selectedDate) params.set('date', selectedDate);

            const data = await MahixApi.get(`../api/slots/availability.php?${params.toString()}`);
            selectedDate = data.date;
            renderDateStrip(data.date_strip);
            renderSlots(data.slots);
        } catch (err) {
            slotGrid().innerHTML = '';
            slotError().textContent = err.message;
            slotError().classList.remove('hidden');
        }
    }

    async function handleHoldAndCheckout() {
        if (selectedSlotMap.size === 0) return;

        const btn = checkoutBtn();
        btn.disabled = true;
        btn.textContent = 'Holding slots...';
        slotError().classList.add('hidden');

        try {
            const slots = Array.from(selectedSlotMap.values()).map((s) => ({
                start_utc: s.start_utc,
                end_utc: s.end_utc,
            }));

            const payload = {
                turf_id: turfData.id,
                pitch_id: selectedPitchId,
                sport_id: Number(sportSelect().value) || null,
                slots,
                payment_mode: getPaymentMode(),
            };

            const res = await MahixApi.post('../api/bookings/hold.php', payload);
            window.location.href = res.checkout_url;
        } catch (err) {
            if (err.status === 401) {
                const currentRelative = `./turf.php?slug=${encodeURIComponent(turfData.slug)}&date=${encodeURIComponent(selectedDate)}`;
                window.location.href = `./login.php?next=${encodeURIComponent(currentRelative)}`;
                return;
            }
            slotError().textContent = err.message;
            slotError().classList.remove('hidden');
            if (err.status === 409) {
                selectedSlotMap.clear();
                updateSummaryBar();
                loadAvailability();
            }
        } finally {
            btn.disabled = false;
            btn.textContent = 'Proceed to Checkout \u2192';
        }
    }

    function init(detailData, initialDate, initialSport) {
        turfData = detailData.turf;
        pitchesList = detailData.pitches || [];
        selectedDate = initialDate || '';

        const sports = detailData.sports || [];
        sportSelect().innerHTML = sports.map((s) => `<option value="${s.id}" data-slug="${escapeHtml(s.slug || '')}">${escapeHtml(s.name)}</option>`).join('');
        if (initialSport) {
            const matchedSport = sports.find((s) => (s.slug || '').toLowerCase() === initialSport.toLowerCase());
            if (matchedSport) {
                sportSelect().value = String(matchedSport.id);
            }
        }

        if (pitchesList.length > 0) {
            // Match default pitch to selected sport if cricket, else prefer first 5v5 split
            let preferred = null;
            if ((initialSport || '').toLowerCase() === 'cricket') {
                preferred = pitchesList.find((p) => p.pitch_type === 'cricket_net' || p.pitch_type === 'cricket_full');
            }
            if (!preferred) {
                preferred = pitchesList.find((p) => p.pitch_type === '5v5') || pitchesList[0];
            }
            selectedPitchId = preferred.id;
            renderPitchSelector();
            loadAvailability();
        }

        const modeWrap = document.getElementById('payment-mode-wrap');
        modeWrap.classList.remove('hidden');
        const advOpt = document.getElementById('advance-deposit-option');
        if (!turfData.allow_advance_deposit) {
            advOpt.classList.add('hidden');
        } else {
            document.getElementById('advance-deposit-label').textContent =
                `Pay ${Math.round(turfData.advance_deposit_pct)}% Advance Online (balance at venue)`;
        }

        document.querySelectorAll('input[name="payment_mode"]').forEach((r) => {
            r.addEventListener('change', updateSummaryBar);
        });

        checkoutBtn().addEventListener('click', handleHoldAndCheckout);
    }

    return { init };
})();
