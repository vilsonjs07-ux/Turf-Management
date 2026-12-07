<?php
/**
 * Playspots Home Page: 5D interactive stadium showcase, highlights,
 * arena formats, live turf discovery, and contact CTA.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

renderPublicHeader('Home', 'home');
$todayIst = (new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE)))->format('Y-m-d');
?>

<section class="hero-section">
    <div class="container hero-inner-5d">
        <div class="hero-grid-5d">
            <div>
                <span class="hero-kicker">
                    <span class="live-pulse-dot" aria-hidden="true"></span>
                    <span><?= e(t('hero.badge')) ?></span>
                </span>
                <h1 class="hero-title">
                    <span class="hero-title-highlight"><?= e(t('hero.title')) ?></span>
                </h1>
                <p class="hero-subtitle"><?= e(t('hero.subtitle')) ?></p>

                <div class="hero-actions">
                    <a href="./turf.php?slug=playspots" class="btn btn-primary btn-shine"><?= e(t('hero.cta_book')) ?> &rarr;</a>
                    <a href="./contact.php" class="btn btn-ghost" style="color: #042464; border-color: #042464; background: rgba(255,255,255,0.78);"><?= e(t('hero.cta_contact')) ?></a>
                </div>

                <div class="hero-stats-row">
                    <div class="hero-stat-item">
                        <strong>FIFA 50mm</strong>
                        <span>Pro Artificial Grass</span>
                    </div>
                    <div class="hero-stat-item">
                        <strong>5v5 / 9v9</strong>
                        <span>Flexible Pitch Splits</span>
                    </div>
                    <div class="hero-stat-item">
                        <strong>4.8 ★</strong>
                        <span>Player Rated Venue</span>
                    </div>
                    <div class="hero-stat-item">
                        <strong>8-Min Lock</strong>
                        <span>UPI-First Checkout</span>
                    </div>
                </div>
            </div>

            <!-- Interactive 5D Floating Stadium Card -->
            <div class="stage-5d-wrap">
                <div id="hero-card-5d" class="card-5d">
                    <div class="float-layer-5d float-layer-top">
                        ★ 4.8 Rated &middot; Pitch A from Rs 1,200/hr
                    </div>
                    <div class="card-5d-media">
                        <img src="<?= e(assetUrl('assets/img/playspots-cricket-net.webp')) ?>" alt="Playspots enclosed green turf arena and practice wickets">
                    </div>
                    <div class="float-layer-5d float-layer-bottom">
                        LED Floodlights ON &middot; 06:00 &ndash; 23:00 IST
                    </div>
                </div>
            </div>
        </div>

        <form id="search-form" class="search-bar" role="search">
            <div>
                <label for="search-area" class="form-label"><?= e(t('search.area_placeholder')) ?></label>
                <input
                    id="search-area"
                    name="area"
                    type="search"
                    class="form-input"
                    placeholder="<?= e(t('search.area_placeholder')) ?>"
                >
            </div>

            <div>
                <label for="search-sport" class="form-label"><?= e(t('filters.sport')) ?></label>
                <select id="search-sport" name="sport" class="form-select">
                    <option value=""><?= e(t('search.all_sports')) ?></option>
                </select>
            </div>

            <div>
                <label for="search-date" class="form-label"><?= e(t('search.date')) ?></label>
                <input
                    id="search-date"
                    name="date"
                    type="date"
                    class="form-input"
                    min="<?= e($todayIst) ?>"
                    value="<?= e($todayIst) ?>"
                >
            </div>

            <button type="submit" class="btn btn-accent"><?= e(t('search.submit')) ?></button>
        </form>
    </div>
</section>

<!-- Why Playspots 5D Feature Highlights -->
<section class="container" aria-label="Venue highlights">
    <div class="features-strip">
        <article class="feature-box tilt-card-5d reveal-5d">
            <span class="feature-num">01</span>
            <h3>FIFA-Grade 50mm Turf</h3>
            <p>Shock-absorbing artificial grass engineered for zero waterlogging and crisp ball roll.</p>
        </article>
        <article class="feature-box tilt-card-5d reveal-5d">
            <span class="feature-num">02</span>
            <h3>5v5 Splits &amp; 9v9 Full Arena</h3>
            <p>Book Pitch A, Pitch B, combine both for full 9-a-side, or practice in the Box Cricket net.</p>
        </article>
        <article class="feature-box tilt-card-5d reveal-5d">
            <span class="feature-num">03</span>
            <h3>Glare-Free LED Floodlights</h3>
            <p>Evening and night matches lit from 6:00 PM to 11:00 PM with drinking water &amp; changing rooms.</p>
        </article>
        <article class="feature-box tilt-card-5d reveal-5d">
            <span class="feature-num">04</span>
            <h3>Instant UPI &amp; QR Check-in</h3>
            <p>8-minute slot lock, transparent GST pricing, 30% advance deposit option, and instant pass.</p>
        </article>
    </div>
</section>

<!-- Arena Modes 5D Showcase -->
<section class="container arenas-showcase" aria-label="Choose your pitch format">
    <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 1rem;">
        <h2 style="margin: 0;">Choose Your Arena Format</h2>
        <a href="./turf.php?slug=playspots" style="font-weight: 700;">View Live Calendar &rarr;</a>
    </div>
    <div class="arenas-grid">
        <article class="arena-card tilt-card-5d reveal-5d">
            <div class="arena-card-img">
                <img src="<?= e(assetUrl('assets/img/playspots-pitch-dusk.webp')) ?>" alt="Pitch A and Pitch B striped FIFA-grade turf at dusk" loading="lazy" style="object-position: center 62%;">
            </div>
            <div class="arena-card-body">
                <span class="pill">5-a-Side / 6v6</span>
                <h3 style="margin: 0;">Pitch A &amp; Pitch B Splits</h3>
                <p class="turf-card-loc" style="margin: 0;">Fast-paced 55 &times; 65 ft halves ideal for evening office or college games.</p>
                <div style="margin-top: auto; padding-top: 0.65rem; display: flex; justify-content: space-between; align-items: center;">
                    <strong>From Rs 1,200/hr</strong>
                    <a href="./turf.php?slug=playspots" class="btn btn-primary btn-sm">Pick Slot</a>
                </div>
            </div>
        </article>

        <article class="arena-card tilt-card-5d reveal-5d">
            <div class="arena-card-img">
                <img src="<?= e(assetUrl('assets/img/playspots-arena-night.webp')) ?>" alt="Full 9-a-side Floodlit Arena" loading="lazy">
            </div>
            <div class="arena-card-body">
                <span class="pill pill-accent">Full 9v9 / Box Cricket</span>
                <h3 style="margin: 0;">Full Arena (110 &times; 65 ft)</h3>
                <p class="turf-card-loc" style="margin: 0;">Combine Pitch A &amp; B for 18-player football matches or tournament box cricket.</p>
                <div style="margin-top: auto; padding-top: 0.65rem; display: flex; justify-content: space-between; align-items: center;">
                    <strong>From Rs 2,200/hr</strong>
                    <a href="./turf.php?slug=playspots" class="btn btn-primary btn-sm">Pick Slot</a>
                </div>
            </div>
        </article>

        <article class="arena-card tilt-card-5d reveal-5d">
            <div class="arena-card-img">
                <img src="<?= e(assetUrl('assets/img/playspots-cricket-net.webp')) ?>" alt="Dedicated Cricket Practice Net" loading="lazy" style="object-position: center 55%;">
            </div>
            <div class="arena-card-body">
                <span class="pill">Cricket Nets</span>
                <h3 style="margin: 0;">Dedicated Practice Net</h3>
                <p class="turf-card-loc" style="margin: 0;">High-density 70 &times; 14 ft astro mat strip built for batting &amp; bowling drills.</p>
                <div style="margin-top: auto; padding-top: 0.65rem; display: flex; justify-content: space-between; align-items: center;">
                    <strong>From Rs 700/hr</strong>
                    <a href="./turf.php?slug=playspots" class="btn btn-primary btn-sm">Pick Slot</a>
                </div>
            </div>
        </article>
    </div>
</section>

<main class="container discovery-layout" id="explore-turfs">
    <!-- Filters Sidebar -->
    <aside class="filters-panel" aria-label="<?= e(t('filters.title')) ?>">
        <div class="filters-header">
            <h2><?= e(t('filters.title')) ?></h2>
            <button type="button" id="reset-filters-btn" class="btn btn-ghost btn-sm"><?= e(t('filters.clear')) ?></button>
        </div>

        <div class="form-group">
            <label for="filter-max-price" class="form-label"><?= e(t('filters.max_price')) ?></label>
            <select id="filter-max-price" class="form-select">
                <option value=""><?= e(t('filters.any_price')) ?></option>
                <option value="800">Up to Rs 800/hr</option>
                <option value="1200">Up to Rs 1,200/hr</option>
                <option value="1800">Up to Rs 1,800/hr</option>
                <option value="2500">Up to Rs 2,500/hr</option>
            </select>
        </div>

        <div class="form-group">
            <label for="filter-min-rating" class="form-label"><?= e(t('filters.rating')) ?></label>
            <select id="filter-min-rating" class="form-select">
                <option value=""><?= e(t('filters.any_rating')) ?></option>
                <option value="4.5">4.5★ &amp; above</option>
                <option value="4.0">4.0★ &amp; above</option>
                <option value="3.5">3.5★ &amp; above</option>
            </select>
        </div>

        <div class="form-group">
            <label class="checkbox-row">
                <input type="checkbox" id="filter-floodlights">
                <span><?= e(t('filters.floodlights')) ?></span>
            </label>
        </div>

        <div class="form-group" style="margin-bottom: 0;">
            <span class="form-label"><?= e(t('filters.amenities')) ?></span>
            <div id="amenity-chips" class="amenity-chips"></div>
        </div>
    </aside>

    <!-- Results Grid -->
    <section aria-live="polite">
        <div class="results-meta">
            <div id="results-count" class="turf-card-loc">Loading turfs...</div>
        </div>

        <div id="results-error" class="alert alert-error hidden"></div>
        <div id="turf-grid" class="turf-grid"></div>

        <!-- Home Contact Callout -->
        <div class="section-card tilt-card-5d reveal-5d" style="margin-top: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <h2 style="margin: 0 0 0.25rem;">Planning a Corporate League or Birthday Match?</h2>
                <p style="margin: 0; color: var(--color-text-muted);">
                    Reach out to the <?= e(APP_NAME) ?> desk for multi-hour blocks, referee support, or general questions.
                </p>
            </div>
            <a href="./contact.php" class="btn btn-accent"><?= e(t('hero.cta_contact')) ?> &rarr;</a>
        </div>
    </section>
</main>

<script>
    window.MAHIX_I18N = {
        startingAt: <?= json_encode(t('turf.starting_at')) ?>,
        perHour: <?= json_encode(t('turf.per_hour')) ?>,
        floodlights: <?= json_encode(t('turf.floodlights')) ?>,
        viewSlots: <?= json_encode(t('turf.view_slots')) ?>,
        emptyTitle: <?= json_encode(t('turf.empty_title')) ?>,
        emptyBody: <?= json_encode(t('turf.empty_body')) ?>,
        allSports: <?= json_encode(t('search.all_sports')) ?>,
        clearFilters: <?= json_encode(t('filters.clear')) ?>
    };
</script>
<?php renderPublicFooter('home'); ?>
<script src="<?= e(assetUrl('assets/js/home.js')) ?>"></script>
<script src="<?= e(assetUrl('assets/js/effects-5d.js')) ?>"></script>
