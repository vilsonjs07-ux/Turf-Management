<?php
/**
 * Checkout Page: 8-minute hold countdown timer, coupon code, GST breakdown,
 * and UPI-first payment gateway integration.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = requireAuth(appPath('public/login.php'));
$bookingCode = trim((string) ($_GET['code'] ?? ''));

renderPublicHeader('Checkout', 'book');
?>

<main class="container" style="padding-top: 1.5rem; padding-bottom: 4rem;" id="checkout-root" data-code="<?= e($bookingCode) ?>">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
        <h1 style="margin: 0;">Complete Your Booking</h1>
        <div id="hold-timer-pill" class="pill pill-accent" style="font-size: 0.95rem; padding: 0.35rem 0.9rem;">
            Slot Hold: <span id="hold-timer">--:--</span>
        </div>
    </div>

    <div id="checkout-error" class="alert alert-error hidden"></div>
    <div id="checkout-skeleton" class="section-card">
        <div class="skeleton" style="height: 24px; width: 50%; margin-bottom: 1rem;"></div>
        <div class="skeleton" style="height: 120px; width: 100%;"></div>
    </div>

    <div id="checkout-content" class="detail-grid hidden">
        <!-- Left: Slot summary & Coupon -->
        <div>
            <section class="section-card">
                <h2 id="co-turf-name" style="margin-bottom: 0.25rem;"></h2>
                <div id="co-turf-loc" class="turf-card-loc" style="margin-bottom: 1rem;"></div>
                <div id="co-items-list" class="pitch-list"></div>
            </section>

            <section class="section-card">
                <h2>Promo Coupon</h2>
                <form id="coupon-form" style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
                    <input
                        id="coupon-input"
                        type="text"
                        class="form-input"
                        style="flex: 1; min-width: 180px; text-transform: uppercase;"
                        placeholder="Enter code (e.g. MAHIX10)"
                    >
                    <button type="submit" id="apply-coupon-btn" class="btn btn-primary">Apply</button>
                    <button type="button" id="remove-coupon-btn" class="btn btn-ghost hidden">Remove</button>
                </form>
                <div id="coupon-msg" class="turf-card-loc" style="margin-top: 0.5rem;"></div>
            </section>
        </div>

        <!-- Right: GST Breakdown & UPI-first Pay CTA -->
        <aside class="section-card">
            <h2>Price Breakdown</h2>
            <div style="display: grid; gap: 0.5rem; font-size: 0.95rem;">
                <div style="display:flex; justify-content:space-between;">
                    <span>Slot Subtotal</span>
                    <strong id="pr-subtotal">Rs 0.00</strong>
                </div>
                <div id="pr-discount-row" class="hidden" style="display:flex; justify-content:space-between; color: var(--color-success);">
                    <span>Coupon Discount</span>
                    <strong id="pr-discount">- Rs 0.00</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span>CGST (<span id="pr-half-gst">9</span>%)</span>
                    <span id="pr-cgst">Rs 0.00</span>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span>SGST (<span id="pr-half-gst-2">9</span>%)</span>
                    <span id="pr-sgst">Rs 0.00</span>
                </div>
                <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 0.35rem 0;">
                <div style="display:flex; justify-content:space-between; font-size: 1.05rem;">
                    <strong>Grand Total</strong>
                    <strong id="pr-total">Rs 0.00</strong>
                </div>
                <div id="pr-balance-row" class="hidden" style="display:flex; justify-content:space-between; color: var(--color-text-muted);">
                    <span>Balance due at venue</span>
                    <span id="pr-balance">Rs 0.00</span>
                </div>
            </div>

            <div class="subcard" style="margin-top: 1rem;">
                <div style="font-size: 0.85rem; color: var(--color-text-muted);">Payable Now (UPI-First)</div>
                <div id="pr-due-now" style="font-size: 1.45rem; font-weight: 800; color: var(--color-primary-dark);">Rs 0.00</div>
                <div style="font-size: 0.82rem; color: var(--color-text-muted); margin-top: 0.25rem;">
                    UPI (GPay, PhonePe, Paytm, BHIM), Cards &amp; Netbanking
                </div>
            </div>

            <button type="button" id="pay-now-btn" class="btn btn-accent btn-block">
                Pay via UPI &amp; Confirm
            </button>

            <a id="reselect-link" href="./index.php" class="btn btn-ghost btn-block hidden" style="margin-top: 0.6rem;">
                Hold Expired — Select Slots Again
            </a>
        </aside>
    </div>
</main>

<?php renderPublicFooter('book'); ?>
<script>
(() => {
    const root = document.getElementById('checkout-root');
    const code = root.dataset.code || '';
    const errBox = document.getElementById('checkout-error');
    const skeleton = document.getElementById('checkout-skeleton');
    const content = document.getElementById('checkout-content');
    const timerEl = document.getElementById('hold-timer');
    const timerPill = document.getElementById('hold-timer-pill');
    const payBtn = document.getElementById('pay-now-btn');
    const reselectLink = document.getElementById('reselect-link');
    const couponInput = document.getElementById('coupon-input');
    const removeCouponBtn = document.getElementById('remove-coupon-btn');
    const couponMsg = document.getElementById('coupon-msg');

    let bookingState = null;
    let gatewayType = 'razorpay';
    let countdownHandle = null;
    let remainingSecs = 0;

    function fmtInr(val) {
        return 'Rs ' + Number(val || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function showError(msg) {
        errBox.textContent = msg;
        errBox.classList.remove('hidden');
    }

    function renderTotals(totals, gstRatePct) {
        const halfGst = (Number(gstRatePct || 18) / 2).toFixed(1).replace(/\.0$/, '');
        document.getElementById('pr-half-gst').textContent = halfGst;
        document.getElementById('pr-half-gst-2').textContent = halfGst;
        document.getElementById('pr-subtotal').textContent = fmtInr(totals.subtotal_amount);
        document.getElementById('pr-cgst').textContent = fmtInr(totals.cgst_amount);
        document.getElementById('pr-sgst').textContent = fmtInr(totals.sgst_amount);
        document.getElementById('pr-total').textContent = fmtInr(totals.total_amount);
        document.getElementById('pr-due-now').textContent = fmtInr(totals.amount_due_now);

        const discRow = document.getElementById('pr-discount-row');
        if (Number(totals.discount_amount) > 0) {
            document.getElementById('pr-discount').textContent = '- ' + fmtInr(totals.discount_amount);
            discRow.classList.remove('hidden');
        } else {
            discRow.classList.add('hidden');
        }

        const balRow = document.getElementById('pr-balance-row');
        if (Number(totals.balance_due) > 0) {
            document.getElementById('pr-balance').textContent = fmtInr(totals.balance_due);
            balRow.classList.remove('hidden');
        } else {
            balRow.classList.add('hidden');
        }
    }

    function startCountdown(seconds) {
        remainingSecs = Math.max(0, Number(seconds || 0));
        if (countdownHandle) clearInterval(countdownHandle);

        const tick = () => {
            const mins = String(Math.floor(remainingSecs / 60)).padStart(2, '0');
            const secs = String(remainingSecs % 60).padStart(2, '0');
            timerEl.textContent = `${mins}:${secs}`;

            if (remainingSecs <= 60) {
                timerPill.style.background = '#fee2e2';
                timerPill.style.color = '#b91c1c';
            }

            if (remainingSecs <= 0) {
                clearInterval(countdownHandle);
                payBtn.disabled = true;
                reselectLink.classList.remove('hidden');
                showError('Your 8-minute slot hold has expired. Please re-select available slots.');
                return;
            }
            remainingSecs -= 1;
        };

        tick();
        countdownHandle = setInterval(tick, 1000);
    }

    function loadScript(src) {
        return new Promise((resolve, reject) => {
            if (document.querySelector(`script[src="${src}"]`)) {
                resolve();
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.onload = resolve;
            s.onerror = () => reject(new Error('Failed to load payment SDK.'));
            document.head.appendChild(s);
        });
    }

    async function loadCheckout() {
        if (!code) {
            skeleton.classList.add('hidden');
            showError('Missing booking code.');
            return;
        }

        try {
            const data = await MahixApi.get(`../api/bookings/checkout-details.php?code=${encodeURIComponent(code)}`);
            bookingState = data.booking;
            gatewayType = data.gateway;

            if (bookingState.status === 'confirmed') {
                window.location.href = `./confirmation.php?code=${encodeURIComponent(bookingState.booking_code)}`;
                return;
            }

            document.getElementById('co-turf-name').textContent = bookingState.turf_name;
            document.getElementById('co-turf-loc').textContent = `${bookingState.area}, ${bookingState.city} · Booking ${bookingState.booking_code}`;
            reselectLink.href = `./turf.php?slug=${encodeURIComponent(bookingState.turf_slug)}`;

            document.getElementById('co-items-list').innerHTML = (data.items || []).map((it) => `
                <div class="pitch-card">
                    <div>
                        <strong>${escapeHtml(it.pitch_name)}</strong>
                        <div class="turf-card-loc">${escapeHtml(it.display_date)} · ${escapeHtml(it.display_range)}</div>
                    </div>
                    <strong>${fmtInr(it.item_total)}</strong>
                </div>
            `).join('');

            if (bookingState.coupon_code) {
                couponInput.value = bookingState.coupon_code;
                removeCouponBtn.classList.remove('hidden');
            }

            if (gatewayType === 'mock') {
                payBtn.textContent = 'Simulate UPI Payment & Confirm (Local Dev)';
            }

            renderTotals(bookingState.totals, bookingState.gst_rate_pct);
            skeleton.classList.add('hidden');
            content.classList.remove('hidden');

            if (bookingState.status !== 'pending' || bookingState.hold_seconds_remaining <= 0) {
                startCountdown(0);
            } else {
                startCountdown(bookingState.hold_seconds_remaining);
            }
        } catch (err) {
            skeleton.classList.add('hidden');
            showError(err.message);
        }
    }

    document.getElementById('coupon-form').addEventListener('submit', async (ev) => {
        ev.preventDefault();
        errBox.classList.add('hidden');
        couponMsg.textContent = '';

        try {
            const res = await MahixApi.post('../api/bookings/apply-coupon.php', {
                booking_code: code,
                coupon_code: couponInput.value.trim(),
            });
            renderTotals(res.totals, bookingState.gst_rate_pct);
            removeCouponBtn.classList.toggle('hidden', !res.coupon_code);
            couponMsg.textContent = res.coupon_code
                ? `Coupon ${res.coupon_code} applied!`
                : 'Coupon removed.';
        } catch (err) {
            showError(err.message);
        }
    });

    removeCouponBtn.addEventListener('click', async () => {
        couponInput.value = '';
        document.getElementById('coupon-form').dispatchEvent(new Event('submit'));
    });

    payBtn.addEventListener('click', async () => {
        errBox.classList.add('hidden');
        payBtn.disabled = true;
        const origLabel = payBtn.textContent;
        payBtn.textContent = 'Initializing payment...';

        try {
            const orderRes = await MahixApi.post('../api/payments/create-order.php', {
                booking_code: code,
            });
            const order = orderRes.order;

            if (order.mode === 'mock' && orderRes.mock_verify_payload) {
                const verifyRes = await MahixApi.post('../api/payments/verify.php', {
                    booking_code: code,
                    ...orderRes.mock_verify_payload,
                    method: 'upi',
                });
                window.location.href = verifyRes.confirmation_url;
                return;
            }

            if (order.mode === 'stripe' && order.checkout_url) {
                window.location.href = order.checkout_url;
                return;
            }

            if (order.mode === 'razorpay') {
                await loadScript('https://checkout.razorpay.com/v1/checkout.js');
                const rzp = new window.Razorpay({
                    key: order.key_id,
                    amount: order.amount_paise,
                    currency: order.currency,
                    name: 'Playspots',
                    description: `Booking ${orderRes.booking_code}`,
                    order_id: order.gateway_order_id,
                    prefill: orderRes.prefill,
                    config: {
                        display: {
                            blocks: {
                                upi: {
                                    name: 'Pay via UPI (Fastest)',
                                    instruments: [{ method: 'upi' }],
                                },
                            },
                            sequence: ['block.upi'],
                            preferences: { show_default_blocks: true },
                        },
                    },
                    theme: { color: '#800000' },
                    handler: async (response) => {
                        try {
                            const verifyRes = await MahixApi.post('../api/payments/verify.php', {
                                booking_code: code,
                                gateway: 'razorpay',
                                gateway_order_id: response.razorpay_order_id,
                                gateway_payment_id: response.razorpay_payment_id,
                                gateway_signature: response.razorpay_signature,
                                method: 'upi',
                            });
                            window.location.href = verifyRes.confirmation_url;
                        } catch (vErr) {
                            showError(vErr.message);
                            payBtn.disabled = false;
                            payBtn.textContent = origLabel;
                        }
                    },
                    modal: {
                        ondismiss: () => {
                            payBtn.disabled = false;
                            payBtn.textContent = origLabel;
                        },
                    },
                });
                rzp.open();
                return;
            }
        } catch (err) {
            showError(err.message);
            payBtn.disabled = false;
            payBtn.textContent = origLabel;
        }
    });

    loadCheckout();
})();
</script>
