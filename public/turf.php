<?php
/**
 * Turf Detail Page: Gallery, map link, amenities, pitch splits, rules,
 * cancellation policy, reviews, and sticky mobile "Book now" CTA.
 * (Interactive live slot grid & 8-minute hold attach here in Phase 4.)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$slug = trim((string) ($_GET['slug'] ?? 'playspots'));
$selectedDate = trim((string) ($_GET['date'] ?? ''));
$selectedSport = trim((string) ($_GET['sport'] ?? ''));

renderPublicHeader('Turf Details', 'book');
?>

<main class="container detail-shell" id="turf-detail-root" data-slug="<?= e($slug) ?>" data-date="<?= e($selectedDate) ?>" data-sport="<?= e($selectedSport) ?>">
    <div style="margin-bottom: 1rem;">
        <a href="./index.php" class="btn btn-ghost btn-sm">&larr; Back to Turfs</a>
    </div>

    <div id="detail-error" class="alert alert-error hidden"></div>

    <!-- Loading Skeleton -->
    <div id="detail-skeleton">
        <div class="gallery-main skeleton"></div>
        <div class="skeleton" style="height: 36px; width: 55%; margin: 1rem 0;"></div>
        <div class="skeleton" style="height: 20px; width: 75%; margin-bottom: 1.5rem;"></div>
        <div class="skeleton" style="height: 200px; width: 100%;"></div>
    </div>

    <!-- Hydrated Content -->
    <div id="detail-content" class="hidden">
        <!-- Gallery -->
        <section aria-label="Venue photo gallery">
            <div class="gallery-main">
                <img id="gallery-active-img" src="<?= e(assetUrl('assets/img/playspots-arena-night.webp')) ?>" alt="Playspots Turf">
            </div>
            <div id="gallery-thumbs" class="gallery-thumbs" role="list"></div>
        </section>

        <div class="detail-grid">
            <!-- Left Main Column -->
            <div>
                <section class="section-card">
                    <div class="tag-row" id="turf-sports-row" style="margin-bottom: 0.6rem;"></div>
                    <h1 id="turf-name" style="margin: 0 0 0.35rem; font-size: clamp(1.5rem, 3.2vw, 2.1rem);"></h1>
                    <p id="turf-tagline" style="margin: 0 0 0.85rem; color: var(--color-text-muted);"></p>

                    <div class="tag-row" style="align-items: center; gap: 0.85rem;">
                        <span id="turf-rating-pill" class="pill"></span>
                        <span id="turf-hours-text" class="turf-card-loc"></span>
                    </div>

                    <hr style="border: 0; border-top: 1px solid #f1f5f9; margin: 1rem 0;">

                    <p id="turf-description" style="margin: 0 0 1rem;"></p>

                    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0.75rem; align-items: center;">
                        <div>
                            <strong style="display: block;">Location</strong>
                            <span id="turf-address" class="turf-card-loc"></span>
                        </div>
                        <a id="turf-map-link" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm">
                            <?= e(t('turf.open_maps')) ?> &nearr;
                        </a>
                    </div>
                </section>

                <!-- Pitch Options & Interactive Slot Selector -->
                <section class="section-card" id="slot-selector-anchor">
                    <h2>Select Sport, Pitch &amp; Time Slots</h2>

                    <div class="form-group">
                        <label for="booking-sport-select" class="form-label">Sport</label>
                        <select id="booking-sport-select" class="form-select" style="max-width: 280px;"></select>
                    </div>

                    <div class="form-group">
                        <span class="form-label">Pitch / Arena Size</span>
                        <div id="pitch-selector-grid" class="pitch-selector-grid"></div>
                    </div>

                    <div class="form-group">
                        <span class="form-label">Select Date</span>
                        <div id="date-strip" class="date-strip" role="tablist" aria-label="Available booking dates"></div>
                    </div>

                    <div class="slot-legend" aria-label="Slot colour legend">
                        <span class="legend-item"><span class="legend-dot is-available"></span> Available</span>
                        <span class="legend-item"><span class="legend-dot is-peak"></span> Peak / Floodlight</span>
                        <span class="legend-item"><span class="legend-dot is-selected"></span> Selected</span>
                        <span class="legend-item"><span class="legend-dot is-booked"></span> Booked / Unavailable</span>
                    </div>

                    <div id="slot-grid-error" class="alert alert-error hidden"></div>
                    <div id="slot-grid" class="slot-grid" aria-live="polite"></div>

                    <div id="payment-mode-wrap" class="subcard hidden" style="margin-top: 1rem; margin-bottom: 0;">
                        <span class="form-label">Payment Preference</span>
                        <div class="tag-row" style="gap: 1rem;">
                            <label class="checkbox-row" style="margin-bottom: 0;">
                                <input type="radio" name="payment_mode" value="full_online" checked>
                                <span>Pay Full Amount Online</span>
                            </label>
                            <label class="checkbox-row" style="margin-bottom: 0;" id="advance-deposit-option">
                                <input type="radio" name="payment_mode" value="advance_deposit">
                                <span id="advance-deposit-label">Pay 30% Advance Online (balance at venue)</span>
                            </label>
                        </div>
                    </div>
                </section>

                <!-- Amenities -->
                <section class="section-card">
                    <h2><?= e(t('turf.amenities_title')) ?></h2>
                    <div id="amenities-grid" class="amenity-grid"></div>
                </section>

                <!-- Ground Rules & Cancellation Policy -->
                <section class="section-card">
                    <h2><?= e(t('turf.rules_title')) ?></h2>
                    <pre id="turf-rules" style="white-space: pre-wrap; font-family: inherit; margin: 0 0 1.25rem; color: var(--color-text);"></pre>

                    <h2><?= e(t('turf.cancellation_title')) ?></h2>
                    <p id="turf-cancellation-text" style="margin: 0 0 0.75rem;"></p>
                    <div id="cancellation-tiers" class="tag-row"></div>
                </section>

                <!-- Reviews -->
                <section class="section-card">
                    <h2><?= e(t('turf.reviews_title')) ?></h2>
                    <div id="reviews-list"></div>
                </section>
            </div>

            <!-- Desktop Sticky Summary Sidebar -->
            <aside class="section-card" style="position: sticky; top: 84px;">
                <div class="price-block" style="margin-bottom: 0.9rem;">
                    <small><?= e(t('turf.starting_at')) ?></small>
                    <strong id="sidebar-starting-price">Rs --</strong>
                    <small style="display:inline;"><?= e(t('turf.per_hour')) ?></small>
                </div>

                <div id="sidebar-pricing-notes" class="subcard" style="font-size: 0.9rem;"></div>

                <a href="#slot-selector-anchor" class="btn btn-accent btn-block" id="desktop-book-cta">
                    <?= e(t('turf.book_now')) ?>
                </a>
                <p style="font-size: 0.85rem; color: var(--color-text-muted); margin: 0.75rem 0 0;">
                    Transparent pricing: GST &amp; any floodlight surcharge shown upfront before payment.
                </p>
            </aside>
        </div>
    </div>
</main>

<!-- Sticky Mobile Book Now Bar (visible before slots are selected) -->
<div class="sticky-mobile-cta hidden" id="mobile-book-bar">
    <div class="price-block">
        <small><?= e(t('turf.starting_at')) ?></small>
        <strong id="mobile-starting-price">Rs --</strong>
        <small style="display:inline;"><?= e(t('turf.per_hour')) ?></small>
    </div>
    <a href="#slot-selector-anchor" class="btn btn-accent" id="mobile-book-cta">
        <?= e(t('turf.book_now')) ?>
    </a>
</div>

<!-- Live Slot Selection Summary Bar (appears when 1+ slots selected) -->
<div class="slot-summary-bar hidden" id="slot-summary-bar" role="region" aria-label="Selected slots summary">
    <div class="container slot-summary-inner">
        <div>
            <div id="summary-slots-text" style="font-weight: 700;">0 slots selected</div>
            <div id="summary-tax-text" style="font-size: 0.84rem; color: #cbd5e1;">Subtotal + GST</div>
        </div>
        <div style="display: flex; align-items: center; gap: 0.85rem;">
            <div style="text-align: right;">
                <div id="summary-due-now" style="font-size: 1.15rem; font-weight: 800; color: #ffffff;">Rs 0</div>
                <div id="summary-total-note" style="font-size: 0.78rem; color: #dbeafe;"></div>
            </div>
            <button type="button" id="hold-checkout-btn" class="btn btn-primary">
                Proceed to Checkout &rarr;
            </button>
        </div>
    </div>
</div>

<?php renderPublicFooter('book'); ?>
<script src="<?= e(assetUrl('assets/js/slot-picker.js')) ?>"></script>
<script src="<?= e(assetUrl('assets/js/turf-detail.js')) ?>"></script>
