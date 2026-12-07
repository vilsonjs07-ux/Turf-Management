<?php
/**
 * Public Rules & Policies Page:
 * Live Venue Ground Rules, Cancellation & Refund Policy, Terms of Service,
 * DPDP Privacy Policy, Sports Injury Waiver, and Under-18 Guardian Consent.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$pdo = getDB();
$turfStmt = $pdo->query(
    "SELECT name, rules, cancellation_policy_text, cancellation_policy_json,
            opening_time, closing_time, allow_advance_deposit, advance_deposit_pct
     FROM turfs
     WHERE approval_status = 'approved' AND is_active = 1
     ORDER BY id ASC
     LIMIT 1"
);
$turf = $turfStmt->fetch();

$venueName = $turf['name'] ?? APP_NAME;
$rulesText = trim((string) ($turf['rules'] ?? ''));
$cancelText = trim((string) ($turf['cancellation_policy_text'] ?? ''));
$cancelTiers = ($turf && !empty($turf['cancellation_policy_json']))
    ? (json_decode((string) $turf['cancellation_policy_json'], true) ?: [])
    : [];

renderPublicHeader('Rules & Policies', 'policies');
?>

<section class="hero-section" style="padding: 1.75rem 0 2rem;">
    <div class="container">
        <span class="hero-kicker"><?= e($venueName) ?> &middot; Player Guidelines</span>
        <h1 class="hero-title" style="margin-bottom: 0.35rem;">Ground Rules &amp; Policies</h1>
        <p class="hero-subtitle" style="margin-bottom: 0;">
            Clear turf safety rules, cancellation &amp; refund tiers, booking terms, and DPDP privacy commitments.
        </p>
    </div>
</section>

<main class="container" style="padding-top: 1.75rem; padding-bottom: 4rem;">
    <div class="detail-grid" style="margin-top: 0;">
        <div>
            <!-- 1. Venue Ground Rules -->
            <section class="section-card">
                <h2>1. Ground Rules &amp; Footwear Policy</h2>
                <?php if ($rulesText !== ''): ?>
                    <pre style="white-space: pre-wrap; font-family: inherit; margin: 0 0 1rem; color: var(--color-text); line-height: 1.65;"><?= e($rulesText) ?></pre>
                <?php else: ?>
                    <ul style="margin: 0 0 1rem; padding-left: 1.2rem; display: grid; gap: 0.45rem;">
                        <li>Only turf trainers (TF) or flat non-marking sports shoes are permitted. Metal studs are strictly prohibited.</li>
                        <li>Arrive 10 minutes before your slot; late arrivals do not extend the scheduled end time.</li>
                        <li>No smoking, alcohol, chewing gum, or glass bottles inside the playing arena.</li>
                    </ul>
                <?php endif; ?>
                <div class="subcard" style="margin-bottom: 0;">
                    <strong>Venue Hours:</strong>
                    <?= e($turf ? substr((string) $turf['opening_time'], 0, 5) : '06:00') ?> &ndash;
                    <?= e($turf ? substr((string) $turf['closing_time'], 0, 5) : '23:00') ?> IST
                    &middot; Gate check-in via booking QR pass.
                </div>
            </section>

            <!-- 2. Cancellation & Refund Policy -->
            <section class="section-card">
                <h2>2. Cancellation &amp; Refund Policy</h2>
                <p>
                    <?= e($cancelText !== '' ? $cancelText : 'Full refund (100%) if cancelled at least 24 hours before kickoff. 50% refund between 24 hours and 4 hours before slot start. No refund within 4 hours of kickoff.') ?>
                </p>
                <?php if (count($cancelTiers) > 0): ?>
                    <div class="tag-row" style="margin-bottom: 0.85rem;">
                        <?php foreach ($cancelTiers as $tier): ?>
                            <?php
                            $hrs = (int) ($tier['hours_before'] ?? 0);
                            $pct = (int) ($tier['refund_pct'] ?? 0);
                            $label = $hrs > 0
                                ? sprintf('%dh+ before kickoff: %d%% refund', $hrs, $pct)
                                : sprintf('Under cutoff: %d%% refund', $pct);
                            ?>
                            <span class="pill <?= $pct === 0 ? 'pill-accent' : '' ?>"><?= e($label) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p style="margin: 0; color: var(--color-text-muted); font-size: 0.94rem;">
                    Approved refunds are automatically initiated to your original UPI/card payment method via the payment gateway API.
                    Rescheduling is available up to 4 hours before kickoff from <a href="./my-bookings.php">My Bookings</a>.
                </p>
            </section>

            <!-- 3. Terms of Booking & Hold Policy -->
            <section class="section-card">
                <h2>3. Booking Terms &amp; 8-Minute Slot Hold</h2>
                <ul style="margin: 0; padding-left: 1.2rem; display: grid; gap: 0.45rem;">
                    <li>Selected slots are temporarily locked for <strong><?= (int) SLOT_HOLD_MINUTES ?> minutes</strong> during checkout and confirmed only upon verified online payment.</li>
                    <li>Unpaid holds expire automatically and return to public availability.</li>
                    <?php if ($turf && !empty($turf['allow_advance_deposit'])): ?>
                        <li>Advance deposit bookings require <strong><?= (int) round((float) $turf['advance_deposit_pct']) ?>%</strong> online upfront with the remaining balance settled at the venue before kickoff.</li>
                    <?php endif; ?>
                    <li>Booking the Full Arena reserves both split 5-a-side pitches simultaneously.</li>
                </ul>
            </section>

            <!-- 4. Privacy Policy -->
            <section class="section-card">
                <h2>4. Privacy Policy (DPDP Act 2023 / Data Rights)</h2>
                <p>
                    <?= e($venueName) ?> collects only the minimum information required to manage turf bookings,
                    verify your mobile number via OTP, issue GST-compliant invoices, and send booking alerts:
                    name, mobile number, optional email, and booking/payment metadata. Card and UPI credentials
                    are handled directly by our payment gateway and never stored on our servers.
                </p>
                <p style="margin-bottom: 0;">
                    You can export a copy of your data or request account anonymisation/deletion anytime from your
                    <a href="./profile.php">Profile &amp; Privacy Settings</a>, subject to statutory GST invoice retention rules.
                </p>
            </section>

            <!-- 5. Injury Waiver & Under-18 Guardian Consent -->
            <section class="section-card">
                <h2>5. Sports Injury Waiver &amp; Under-18 Guardian Consent</h2>
                <p>
                    Football and cricket are physical sports with inherent risks of sprains, collisions, or impact injuries.
                    By booking and stepping onto the turf, players confirm they are medically fit to play and assume standard athletic risks.
                </p>
                <p style="margin-bottom: 0;">
                    Players under 18 years of age must register with verifiable parent or guardian contact details and consent before participating in turf sessions.
                </p>
            </section>
        </div>

        <!-- Right Quick Actions Sidebar -->
        <aside>
            <section class="section-card" style="position: sticky; top: 84px;">
                <h2>Ready to Play?</h2>
                <p class="turf-card-loc">
                    Check live pitch availability or reach our venue team for tournament rules and bulk bookings.
                </p>
                <div style="display: grid; gap: 0.6rem;">
                    <a href="./turf.php?slug=playspots" class="btn btn-primary btn-block">Book a Slot Now &rarr;</a>
                    <a href="./my-bookings.php" class="btn btn-ghost btn-block">Manage My Bookings</a>
                    <a href="./contact.php" class="btn btn-accent btn-block">Contact Venue Desk</a>
                </div>
            </section>
        </aside>
    </div>
</main>

<?php renderPublicFooter('policies'); ?>
