/**
 * Turf Detail Page Controller (Gallery, Amenities, Pitches, Policies, Reviews).
 */
(() => {
    const root = document.getElementById('turf-detail-root');
    if (!root) return;

    const slug = root.dataset.slug || 'playspots';
    const skeleton = document.getElementById('detail-skeleton');
    const content = document.getElementById('detail-content');
    const errorBox = document.getElementById('detail-error');
    const mobileBookBar = document.getElementById('mobile-book-bar');

    const amenitySvgMap = {
        lightbulb: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6M10 22h4M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>',
        droplet: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>',
        restroom: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        car: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></svg>',
        shirt: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg>',
        medical: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M12 9v6M9 12h6"/></svg>',
        ball: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 2a15 15 0 0 0 0 20M2 12h20"/></svg>',
        bench: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12h16M6 12v6M18 12v6M4 9h16"/></svg>',
    };

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function resolveMediaSrc(path) {
        return String(path || '').startsWith('uploads/') ? `../${path}` : `./${path}`;
    }

    function renderGallery(images, turfName) {
        const activeImg = document.getElementById('gallery-active-img');
        const thumbs = document.getElementById('gallery-thumbs');
        const list = (images && images.length > 0)
            ? images
            : [{ file_path: 'assets/img/playspots-arena-night.webp', alt_text: turfName }];

        activeImg.src = resolveMediaSrc(list[0].file_path);
        activeImg.alt = list[0].alt_text || turfName;

        thumbs.innerHTML = '';
        list.forEach((img, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `gallery-thumb${idx === 0 ? ' is-active' : ''}`;
            btn.setAttribute('aria-label', `View photo ${idx + 1}`);
            btn.innerHTML = `<img src="${escapeHtml(resolveMediaSrc(img.file_path))}" alt="${escapeHtml(img.alt_text || turfName)}" loading="lazy">`;
            btn.addEventListener('click', () => {
                activeImg.src = resolveMediaSrc(img.file_path);
                activeImg.alt = img.alt_text || turfName;
                thumbs.querySelectorAll('.gallery-thumb').forEach((b) => b.classList.remove('is-active'));
                btn.classList.add('is-active');
            });
            thumbs.appendChild(btn);
        });
    }

    function renderDetail(data) {
        const { turf, images, pitches, sports, amenities, pricing_rules: rules, reviews } = data;
        document.title = `${turf.name} | Playspots`;

        renderGallery(images, turf.name);

        document.getElementById('turf-sports-row').innerHTML = (sports || [])
            .map((s) => `<span class="pill">${escapeHtml(s.name)}</span>`)
            .join('') + (turf.has_floodlights ? '<span class="pill pill-accent">LED Floodlights</span>' : '');

        document.getElementById('turf-name').textContent = turf.name;
        document.getElementById('turf-tagline').textContent = turf.tagline || '';
        document.getElementById('turf-rating-pill').textContent = `★ ${Number(turf.avg_rating).toFixed(1)} (${turf.review_count} reviews)`;
        document.getElementById('turf-hours-text').textContent = `Open ${turf.opening_time} - ${turf.closing_time} (${turf.timezone})`;
        document.getElementById('turf-description').textContent = turf.description || '';

        const addrParts = [turf.address_line1, turf.address_line2, turf.area, turf.city, turf.pincode].filter(Boolean);
        document.getElementById('turf-address').textContent = addrParts.join(', ');

        const mapLink = document.getElementById('turf-map-link');
        if (turf.google_maps_url) {
            mapLink.href = turf.google_maps_url;
        } else {
            mapLink.classList.add('hidden');
        }

        // Starting price
        const prices = (pitches || []).map((p) => Number(p.base_price)).filter((n) => n > 0);
        const minPrice = prices.length ? Math.min(...prices) : 0;
        const priceLabel = `Rs ${Math.round(minPrice).toLocaleString('en-IN')}`;
        document.getElementById('sidebar-starting-price').textContent = priceLabel;
        document.getElementById('mobile-starting-price').textContent = priceLabel;

        // Wire live slot picker
        if (window.MahixSlotPicker) {
            window.MahixSlotPicker.init(data, root.dataset.date || '', root.dataset.sport || '');
        }

        // Pricing notes
        const depositNote = turf.allow_advance_deposit
            ? `<div><strong>Advance Deposit:</strong> Pay ${Math.round(turf.advance_deposit_pct)}% online &amp; balance at venue.</div>`
            : '';
        const rulesSummary = (rules || []).slice(0, 3).map((r) => `<li>${escapeHtml(r.name)}</li>`).join('');
        document.getElementById('sidebar-pricing-notes').innerHTML = `
            ${depositNote}
            <div style="margin-top: 0.4rem;"><strong>GST:</strong> ${Number(turf.gst_rate_pct).toFixed(0)}% applicable on slot subtotal</div>
            ${rulesSummary ? `<ul style="margin: 0.5rem 0 0; padding-left: 1.15rem;">${rulesSummary}</ul>` : ''}
        `;

        // Amenities
        document.getElementById('amenities-grid').innerHTML = (amenities || []).map((a) => `
            <div class="amenity-item">
                <span>${amenitySvgMap[a.icon] || amenitySvgMap.ball}</span>
                <span>${escapeHtml(a.name)}</span>
            </div>
        `).join('');

        // Rules & cancellation
        document.getElementById('turf-rules').textContent = turf.rules || 'Standard turf footwear and fair-play rules apply.';
        document.getElementById('turf-cancellation-text').textContent = turf.cancellation_policy_text || '';
        document.getElementById('cancellation-tiers').innerHTML = (turf.cancellation_policy || []).map((tier) => {
            const label = tier.hours_before > 0
                ? `${tier.hours_before}h+ before: ${tier.refund_pct}% refund`
                : `Under cutoff: ${tier.refund_pct}% refund`;
            return `<span class="pill pill-muted">${escapeHtml(label)}</span>`;
        }).join('');

        // Reviews
        const reviewsWrap = document.getElementById('reviews-list');
        if (!reviews || reviews.length === 0) {
            reviewsWrap.innerHTML = '<p class="turf-card-loc" style="margin: 0;">No player reviews yet. Be the first after your match!</p>';
        } else {
            reviewsWrap.innerHTML = reviews.map((rev) => `
                <article class="review-item">
                    <div style="display: flex; justify-content: space-between; gap: 0.5rem;">
                        <strong>${escapeHtml(rev.author_name)}</strong>
                        <span class="pill">★ ${rev.rating}/5</span>
                    </div>
                    <small class="turf-card-loc">${escapeHtml(rev.display_date)}</small>
                    ${rev.title ? `<div style="font-weight: 600; margin-top: 0.35rem;">${escapeHtml(rev.title)}</div>` : ''}
                    <p style="margin: 0.25rem 0 0;">${escapeHtml(rev.comment || '')}</p>
                    ${rev.owner_reply ? `<div class="subcard" style="margin-top: 0.5rem; margin-bottom: 0;"><strong>Owner reply:</strong> ${escapeHtml(rev.owner_reply)}</div>` : ''}
                </article>
            `).join('');
        }

        skeleton.classList.add('hidden');
        content.classList.remove('hidden');
        mobileBookBar.classList.remove('hidden');

        if (window.location.hash) {
            const targetId = window.location.hash.slice(1);
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (targetEl) {
                requestAnimationFrame(() => {
                    targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            }
        }
    }

    async function loadDetail() {
        try {
            const data = await MahixApi.get(`../api/turfs/detail.php?slug=${encodeURIComponent(slug)}`);
            renderDetail(data);
        } catch (err) {
            skeleton.classList.add('hidden');
            errorBox.textContent = err.message;
            errorBox.classList.remove('hidden');
        }
    }

    loadDetail();
})();
