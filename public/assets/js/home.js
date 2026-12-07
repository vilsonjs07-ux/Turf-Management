/**
 * Home Discovery Page Controller (AJAX Search + Filters + Skeletons).
 */
(() => {
    const searchForm = document.getElementById('search-form');
    const areaInput = document.getElementById('search-area');
    const sportSelect = document.getElementById('search-sport');
    const dateInput = document.getElementById('search-date');
    const maxPriceSelect = document.getElementById('filter-max-price');
    const minRatingSelect = document.getElementById('filter-min-rating');
    const floodlightsCheck = document.getElementById('filter-floodlights');
    const amenityChipsWrap = document.getElementById('amenity-chips');
    const resetBtn = document.getElementById('reset-filters-btn');
    const grid = document.getElementById('turf-grid');
    const countLabel = document.getElementById('results-count');
    const errorBox = document.getElementById('results-error');
    const labels = window.MAHIX_I18N || {};

    const selectedAmenities = new Set();
    let facetsHydrated = false;

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    function renderSkeletons() {
        grid.innerHTML = Array.from({ length: 2 }).map(() => `
            <article class="turf-card" aria-hidden="true">
                <div class="turf-card-media skeleton"></div>
                <div class="turf-card-body">
                    <div class="skeleton" style="height: 24px; width: 65%;"></div>
                    <div class="skeleton" style="height: 16px; width: 85%;"></div>
                    <div class="skeleton" style="height: 36px; width: 100%; margin-top: 0.75rem;"></div>
                </div>
            </article>
        `).join('');
    }

    function hydrateFacets(facets) {
        if (facetsHydrated || !facets) {
            return;
        }
        facetsHydrated = true;

        const currentSport = sportSelect.value;
        sportSelect.innerHTML = `<option value="">${escapeHtml(labels.allSports || 'All Sports')}</option>`;
        (facets.sports || []).forEach((s) => {
            const opt = document.createElement('option');
            opt.value = s.slug;
            opt.textContent = s.name;
            if (s.slug === currentSport) {
                opt.selected = true;
            }
            sportSelect.appendChild(opt);
        });

        amenityChipsWrap.innerHTML = '';
        (facets.amenities || []).forEach((a) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'chip-toggle';
            btn.dataset.slug = a.slug;
            btn.setAttribute('aria-pressed', 'false');
            btn.textContent = a.name;
            btn.addEventListener('click', () => {
                if (selectedAmenities.has(a.slug)) {
                    selectedAmenities.delete(a.slug);
                    btn.classList.remove('is-selected');
                    btn.setAttribute('aria-pressed', 'false');
                } else {
                    selectedAmenities.add(a.slug);
                    btn.classList.add('is-selected');
                    btn.setAttribute('aria-pressed', 'true');
                }
                loadTurfs();
            });
            amenityChipsWrap.appendChild(btn);
        });
    }

    function renderTurfs(turfs) {
        if (!turfs || turfs.length === 0) {
            countLabel.textContent = '0 venues found';
            grid.innerHTML = `
                <div class="empty-state" style="grid-column: 1 / -1;">
                    <h3 style="margin-top: 0;">${escapeHtml(labels.emptyTitle || 'No turfs found')}</h3>
                    <p style="color: var(--color-text-muted);">${escapeHtml(labels.emptyBody || 'Try adjusting your filters.')}</p>
                    <button type="button" id="empty-reset-btn" class="btn btn-primary">${escapeHtml(labels.clearFilters || 'Reset')}</button>
                </div>
            `;
            document.getElementById('empty-reset-btn')?.addEventListener('click', resetAll);
            return;
        }

        const dateText = dateInput.value ? ` · ${dateInput.value}` : '';
        countLabel.textContent = `${turfs.length} venue${turfs.length > 1 ? 's' : ''} available${dateText}`;
        const dateParam = dateInput.value ? `&date=${encodeURIComponent(dateInput.value)}` : '';
        const sportParam = sportSelect.value ? `&sport=${encodeURIComponent(sportSelect.value)}` : '';

        grid.innerHTML = turfs.map((turf) => {
            const sportPills = (turf.sports || [])
                .map((s) => `<span class="pill">${escapeHtml(s.name)}</span>`)
                .join('');
            const floodBadge = turf.has_floodlights
                ? `<span class="pill pill-accent">${escapeHtml(labels.floodlights || 'Floodlights')}</span>`
                : '';

            return `
                <article class="turf-card">
                    <a href="./turf.php?slug=${encodeURIComponent(turf.slug)}${dateParam}${sportParam}" class="turf-card-media">
                        <img
                            src="${turf.primary_image.startsWith('uploads/') ? '../' + escapeHtml(turf.primary_image) : './' + escapeHtml(turf.primary_image)}"
                            alt="${escapeHtml(turf.primary_image_alt)}"
                            loading="lazy"
                        >
                        <span class="turf-rating-badge">★ ${Number(turf.avg_rating).toFixed(1)} (${turf.review_count})</span>
                    </a>
                    <div class="turf-card-body">
                        <h3 class="turf-card-title">
                            <a href="./turf.php?slug=${encodeURIComponent(turf.slug)}${dateParam}${sportParam}">${escapeHtml(turf.name)}</a>
                        </h3>
                        <div class="turf-card-loc">${escapeHtml(turf.area)}, ${escapeHtml(turf.city)} &middot; ${escapeHtml(turf.opening_time)} - ${escapeHtml(turf.closing_time)}</div>
                        <p style="margin: 0; font-size: 0.94rem; color: var(--color-text-muted);">${escapeHtml(turf.tagline || '')}</p>
                        <div class="tag-row">
                            ${sportPills}
                            ${floodBadge}
                        </div>
                        <div class="turf-card-footer">
                            <div class="price-block">
                                <small>${escapeHtml(labels.startingAt || 'Starting from')}</small>
                                <strong>Rs ${Math.round(turf.min_price_per_hr).toLocaleString('en-IN')}</strong>
                                <small style="display:inline;">${escapeHtml(labels.perHour || '/ hr')}</small>
                            </div>
                            <a href="./turf.php?slug=${encodeURIComponent(turf.slug)}${dateParam}${sportParam}#slot-selector-anchor" class="btn btn-accent">
                                ${escapeHtml(labels.viewSlots || 'View Turf & Slots')}
                            </a>
                        </div>
                    </div>
                </article>
            `;
        }).join('');
    }

    async function loadTurfs() {
        errorBox.classList.add('hidden');
        renderSkeletons();

        const params = new URLSearchParams();
        if (areaInput.value.trim()) params.set('area', areaInput.value.trim());
        if (sportSelect.value) params.set('sport', sportSelect.value);
        if (dateInput.value) params.set('date', dateInput.value);
        if (maxPriceSelect.value) params.set('max_price', maxPriceSelect.value);
        if (minRatingSelect.value) params.set('min_rating', minRatingSelect.value);
        if (floodlightsCheck.checked) params.set('floodlights', '1');
        if (selectedAmenities.size > 0) params.set('amenities', Array.from(selectedAmenities).join(','));

        try {
            const data = await MahixApi.get(`../api/turfs/list.php?${params.toString()}`);
            hydrateFacets(data.facets);
            renderTurfs(data.turfs);
        } catch (err) {
            grid.innerHTML = '';
            errorBox.textContent = err.message;
            errorBox.classList.remove('hidden');
            countLabel.textContent = 'Could not load venues';
        }
    }

    function resetAll() {
        areaInput.value = '';
        sportSelect.value = '';
        maxPriceSelect.value = '';
        minRatingSelect.value = '';
        floodlightsCheck.checked = false;
        selectedAmenities.clear();
        amenityChipsWrap.querySelectorAll('.chip-toggle').forEach((btn) => {
            btn.classList.remove('is-selected');
            btn.setAttribute('aria-pressed', 'false');
        });
        loadTurfs();
    }

    searchForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const submitBtn = searchForm.querySelector('button[type="submit"]');
        const origText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Searching...';
        }
        try {
            await loadTurfs();
            document.getElementById('explore-turfs')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = origText;
            }
        }
    });

    [sportSelect, dateInput, maxPriceSelect, minRatingSelect, floodlightsCheck].forEach((el) => {
        el.addEventListener('change', loadTurfs);
    });

    resetBtn.addEventListener('click', resetAll);

    loadTurfs();
})();
