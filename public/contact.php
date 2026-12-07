<?php
/**
 * Public Contact Page: Venue location, phone, Google Maps directions,
 * operating hours, and inquiry form.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';

$user = currentUser();
$pdo = getDB();
$turfStmt = $pdo->query(
    "SELECT name, address_line1, address_line2, area, city, state, pincode,
            contact_phone, google_maps_url, opening_time, closing_time,
            has_floodlights, floodlight_start_time, timezone
     FROM turfs
     WHERE approval_status = 'approved' AND is_active = 1
     ORDER BY id ASC
     LIMIT 1"
);
$turf = $turfStmt->fetch();

$venueName = $turf['name'] ?? APP_NAME;
$addrParts = $turf
    ? array_filter([$turf['address_line1'], $turf['address_line2'], $turf['area'], $turf['city'], $turf['state'], $turf['pincode']])
    : ['Kolkata, West Bengal'];
$fullAddress = implode(', ', $addrParts);
$phoneDisplay = $turf['contact_phone'] ?? '+919800000002';
$openTime = $turf ? substr((string) $turf['opening_time'], 0, 5) : '06:00';
$closeTime = $turf ? substr((string) $turf['closing_time'], 0, 5) : '23:00';
$floodTime = ($turf && !empty($turf['floodlight_start_time'])) ? substr((string) $turf['floodlight_start_time'], 0, 5) : '18:00';

$prefillPhone = '';
if ($user && !empty($user['phone'])) {
    $prefillPhone = preg_replace('/^\+91/', '', (string) $user['phone']) ?? '';
}

renderPublicHeader('Contact Us', 'contact');
?>

<section class="hero-section" style="padding: 1.75rem 0 2rem;">
    <div class="container">
        <span class="hero-kicker"><?= e($venueName) ?> &middot; Support &amp; Venue Desk</span>
        <h1 class="hero-title" style="margin-bottom: 0.35rem;">Get in Touch</h1>
        <p class="hero-subtitle" style="margin-bottom: 0;">
            Questions about slot availability, corporate tournaments, coaching clinics, or refunds? Reach our ground team directly.
        </p>
    </div>
</section>

<main class="container" style="padding-top: 1.75rem; padding-bottom: 4rem;">
    <div class="detail-grid" style="margin-top: 0;">
        <!-- Left: Contact Inquiry Form -->
        <section class="section-card" aria-labelledby="contact-form-heading">
            <h2 id="contact-form-heading">Send Us a Message</h2>
            <div id="contact-alert" class="alert hidden" role="alert" aria-live="polite"></div>

            <form id="contact-form" novalidate>
                <div class="form-group">
                    <label for="c-name" class="form-label">Full Name</label>
                    <input
                        id="c-name"
                        name="full_name"
                        type="text"
                        class="form-input"
                        maxlength="120"
                        value="<?= e($user['full_name'] ?? '') ?>"
                        placeholder="Your name"
                        required
                    >
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.85rem;">
                    <div class="form-group">
                        <label for="c-phone" class="form-label">Mobile Number (India)</label>
                        <div class="input-prefix-wrap">
                            <span class="input-prefix">+91</span>
                            <input
                                id="c-phone"
                                name="phone"
                                type="tel"
                                inputmode="numeric"
                                maxlength="10"
                                class="form-input"
                                value="<?= e($prefillPhone) ?>"
                                placeholder="9876543210"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="c-email" class="form-label">Email (optional)</label>
                        <input
                            id="c-email"
                            name="email"
                            type="email"
                            class="form-input"
                            value="<?= e($user['email'] ?? '') ?>"
                            placeholder="you@example.in"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="c-topic" class="form-label">Inquiry Topic</label>
                    <select id="c-topic" name="topic" class="form-select">
                        <option value="Slot Booking Inquiry">Slot Booking Inquiry</option>
                        <option value="Corporate / Group Tournament">Corporate / Group Tournament</option>
                        <option value="Cancellation & Refund Support">Cancellation &amp; Refund Support</option>
                        <option value="Partnership / Feedback">Partnership / Feedback</option>
                        <option value="General Inquiry">General Inquiry</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="c-msg" class="form-label">Message</label>
                    <textarea
                        id="c-msg"
                        name="message"
                        rows="4"
                        maxlength="2000"
                        class="form-input"
                        placeholder="Tell us your preferred date, pitch size (5v5 / 9v9 / cricket), or question..."
                        required
                    ></textarea>
                </div>

                <button type="submit" id="contact-submit-btn" class="btn btn-primary">
                    Send Message
                </button>
            </form>
        </section>

        <!-- Right: Venue Contact & Hours -->
        <aside>
            <section class="section-card">
                <h2>Visit <?= e($venueName) ?></h2>
                <p style="margin: 0 0 0.85rem; color: var(--color-text-muted);">
                    <?= e($fullAddress) ?>
                </p>

                <div class="subcard" style="display: grid; gap: 0.45rem; font-size: 0.94rem;">
                    <div><strong>Phone:</strong> <a href="tel:<?= e($phoneDisplay) ?>"><?= e($phoneDisplay) ?></a></div>
                    <div><strong>Daily Hours:</strong> <?= e($openTime) ?> &ndash; <?= e($closeTime) ?> IST</div>
                    <?php if ($turf && !empty($turf['has_floodlights'])): ?>
                        <div><strong>LED Floodlights:</strong> From <?= e($floodTime) ?> IST</div>
                    <?php endif; ?>
                </div>

                <div style="display: grid; gap: 0.6rem;">
                    <?php if ($turf && !empty($turf['google_maps_url'])): ?>
                        <a href="<?= e($turf['google_maps_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-accent btn-block">
                            Open Directions in Google Maps &nearr;
                        </a>
                    <?php endif; ?>
                    <a href="./turf.php?slug=playspots" class="btn btn-ghost btn-block">
                        View Live Slot Availability
                    </a>
                </div>
            </section>

            <section class="section-card">
                <h2>Quick Support Notes</h2>
                <ul style="margin: 0; padding-left: 1.15rem; color: var(--color-text-muted); font-size: 0.94rem; display: grid; gap: 0.45rem;">
                    <li>Need to reschedule or cancel? Manage bookings directly in <a href="./my-bookings.php">My Bookings</a>.</li>
                    <li>Bulk tournament bookings (3+ hours) are eligible for custom group pricing.</li>
                    <li>Read our <a href="./policies.php">Refund Policy, DPDP Privacy &amp; Safety Waiver</a>.</li>
                </ul>
            </section>
        </aside>
    </div>
</main>

<?php renderPublicFooter('contact'); ?>
<script>
(() => {
    const form = document.getElementById('contact-form');
    const alertBox = document.getElementById('contact-alert');
    const btn = document.getElementById('contact-submit-btn');

    function showAlert(msg, type = 'error') {
        alertBox.textContent = msg;
        alertBox.className = `alert ${type === 'success' ? 'alert-success' : 'alert-error'}`;
    }

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        alertBox.className = 'alert hidden';
        btn.disabled = true;
        btn.textContent = 'Sending...';

        try {
            const res = await MahixApi.post('../api/turfs/contact.php', {
                full_name: document.getElementById('c-name').value.trim(),
                phone: document.getElementById('c-phone').value.trim(),
                email: document.getElementById('c-email').value.trim(),
                topic: document.getElementById('c-topic').value,
                message: document.getElementById('c-msg').value.trim(),
            });
            showAlert(res.message, 'success');
            document.getElementById('c-msg').value = '';
        } catch (err) {
            showAlert(err.message);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Send Message';
        }
    });
})();
</script>
