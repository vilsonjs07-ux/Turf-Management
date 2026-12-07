<?php
/**
 * Booking Confirmation & GST Invoice Page:
 * Booking ID, scannable QR code, Google Maps directions, Add to Calendar (.ics),
 * Share link, and printable GST receipt.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/qrcode.php';

$user = requireAuth(appPath('public/login.php'));
$code = trim((string) ($_GET['code'] ?? ''));

if ($code === '') {
    header('Location: ./index.php');
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT b.*, t.name AS turf_name, t.slug AS turf_slug, t.address_line1, t.area, t.city,
            t.pincode, t.google_maps_url, t.timezone, t.gstin AS turf_gstin, t.gst_rate_pct,
            s.name AS sport_name
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     LEFT JOIN sports s ON s.id = b.sport_id
     WHERE b.booking_code = :code
     LIMIT 1'
);
$stmt->execute([':code' => $code]);
$booking = $stmt->fetch();

if (!$booking) {
    http_response_code(404);
    renderPublicHeader('Booking Not Found', 'bookings');
    echo '<main class="container" style="padding:2rem 1rem;"><div class="alert alert-error">Booking not found.</div><a href="./index.php" class="btn btn-primary">Explore Turfs</a></main>';
    renderPublicFooter('bookings');
    exit;
}

if ((int) $booking['user_id'] !== $user['id'] && $user['role'] !== ROLE_SUPER_ADMIN) {
    requireTurfAccess((int) $booking['turf_id']);
}

$itemStmt = $pdo->prepare(
    'SELECT bi.*, p.name AS pitch_name, p.size_label
     FROM booking_items bi
     INNER JOIN pitches p ON p.id = bi.pitch_id
     WHERE bi.booking_id = :bid
     ORDER BY bi.start_utc ASC'
);
$itemStmt->execute([':bid' => (int) $booking['id']]);
$items = $itemStmt->fetchAll();

$tz = (string) $booking['timezone'];
$qrPayload = sprintf('MAHIX|%s|%s', $booking['booking_code'], substr((string) ($booking['qr_token'] ?? ''), 0, 16));
$qrSvg = renderQrSvg($qrPayload, 210);
$isConfirmed = in_array($booking['status'], [BOOKING_CONFIRMED, BOOKING_CHECKED_IN, BOOKING_COMPLETED], true);

renderPublicHeader('Booking Confirmation', 'bookings');
?>

<main class="container" style="padding-top: 1.5rem; padding-bottom: 4rem;">
    <div class="section-card" style="text-align: center;">
        <span class="pill <?= $isConfirmed ? '' : 'pill-accent' ?>" style="margin-bottom: 0.6rem;">
            <?= e(strtoupper($booking['status'])) ?>
        </span>
        <h1 style="margin: 0 0 0.25rem;"><?= $isConfirmed ? 'Booking Confirmed!' : 'Booking Status: ' . e(ucfirst($booking['status'])) ?></h1>
        <p class="turf-card-loc" style="margin: 0 0 1.25rem;">
            Booking ID: <strong><?= e($booking['booking_code']) ?></strong>
            <?php if (!empty($booking['invoice_number'])): ?>
                &middot; Invoice: <strong><?= e($booking['invoice_number']) ?></strong>
            <?php endif; ?>
        </p>

        <div style="display: inline-block; padding: 0.75rem; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px;">
            <?= $qrSvg ?>
        </div>
        <div class="turf-card-loc" style="margin-top: 0.5rem;">Show this QR pass at <?= e($booking['turf_name']) ?> check-in desk</div>

        <div class="tag-row" style="justify-content: center; margin-top: 1.15rem; gap: 0.65rem;">
            <?php if (!empty($booking['google_maps_url'])): ?>
                <a href="<?= e($booking['google_maps_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                    Directions &nearr;
                </a>
            <?php endif; ?>
            <a href="../api/bookings/calendar-ics.php?code=<?= e(rawurlencode((string) $booking['booking_code'])) ?>" class="btn btn-ghost btn-sm">
                Add to Calendar (.ics)
            </a>
            <button type="button" id="share-booking-btn" class="btn btn-ghost btn-sm">
                Share Booking
            </button>
            <a href="./invoice.php?code=<?= e(rawurlencode((string) $booking['booking_code'])) ?>" class="btn btn-ghost btn-sm">
                Tax Invoice (GST)
            </a>
            <button type="button" onclick="window.print()" class="btn btn-ghost btn-sm">
                Print Pass
            </button>
        </div>
        <div id="share-feedback" class="turf-card-loc" style="margin-top: 0.5rem;"></div>
    </div>

    <div class="section-card">
        <h2>Match &amp; Venue Details</h2>
        <p style="margin: 0 0 0.5rem;">
            <strong><?= e($booking['turf_name']) ?></strong><br>
            <span class="turf-card-loc"><?= e($booking['address_line1']) ?>, <?= e($booking['area']) ?>, <?= e($booking['city']) ?> - <?= e($booking['pincode']) ?></span>
        </p>
        <?php if (!empty($booking['sport_name'])): ?>
            <p style="margin: 0 0 0.85rem;"><strong>Sport:</strong> <?= e($booking['sport_name']) ?></p>
        <?php endif; ?>

        <div class="pitch-list">
            <?php foreach ($items as $it): ?>
                <div class="pitch-card">
                    <div>
                        <strong><?= e($it['pitch_name']) ?></strong>
                        <div class="turf-card-loc">
                            <?= e(utcToTurfLocal((string) $it['start_utc'], $tz, 'D, d M Y')) ?> &middot;
                            <?= e(utcToTurfLocal((string) $it['start_utc'], $tz, 'h:i A')) ?> - <?= e(utcToTurfLocal((string) $it['end_utc'], $tz, 'h:i A')) ?>
                        </div>
                    </div>
                    <strong>Rs <?= number_format((float) $it['item_total'], 2) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="section-card">
        <h2>GST Tax Invoice Summary</h2>
        <?php if (!empty($booking['turf_gstin'])): ?>
            <div class="turf-card-loc" style="margin-bottom: 0.75rem;">Supplier GSTIN: <?= e($booking['turf_gstin']) ?></div>
        <?php endif; ?>
        <div style="display: grid; gap: 0.45rem; font-size: 0.95rem;">
            <div style="display:flex; justify-content:space-between;"><span>Subtotal</span><span>Rs <?= number_format((float) $booking['subtotal_amount'], 2) ?></span></div>
            <?php if ((float) $booking['discount_amount'] > 0): ?>
                <div style="display:flex; justify-content:space-between; color: var(--color-success);"><span>Discount</span><span>- Rs <?= number_format((float) $booking['discount_amount'], 2) ?></span></div>
            <?php endif; ?>
            <div style="display:flex; justify-content:space-between;"><span>Taxable Value</span><span>Rs <?= number_format((float) $booking['taxable_amount'], 2) ?></span></div>
            <div style="display:flex; justify-content:space-between;"><span>CGST</span><span>Rs <?= number_format((float) $booking['cgst_amount'], 2) ?></span></div>
            <div style="display:flex; justify-content:space-between;"><span>SGST</span><span>Rs <?= number_format((float) $booking['sgst_amount'], 2) ?></span></div>
            <hr style="border:0; border-top:1px solid #e2e8f0; margin:0.3rem 0;">
            <div style="display:flex; justify-content:space-between;"><strong>Total Invoice Amount</strong><strong>Rs <?= number_format((float) $booking['total_amount'], 2) ?></strong></div>
            <div style="display:flex; justify-content:space-between; color: var(--color-success);"><strong>Amount Paid</strong><strong>Rs <?= number_format((float) $booking['amount_paid'], 2) ?></strong></div>
            <?php if ((float) $booking['balance_due'] > 0): ?>
                <div style="display:flex; justify-content:space-between; color: var(--color-accent-dark);"><strong>Balance Due at Venue</strong><strong>Rs <?= number_format((float) $booking['balance_due'], 2) ?></strong></div>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php renderPublicFooter('bookings'); ?>
<script>
    document.getElementById('share-booking-btn')?.addEventListener('click', async () => {
        const text = <?= json_encode(
            sprintf('Booked %s! Booking ID: %s', $booking['turf_name'], $booking['booking_code']),
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        ) ?>;
        const url = window.location.href;
        const feedback = document.getElementById('share-feedback');

        if (navigator.share) {
            try {
                await navigator.share({ title: 'Playspots Booking', text, url });
                return;
            } catch {}
        }

        if (navigator.clipboard) {
            await navigator.clipboard.writeText(`${text} - ${url}`);
            feedback.textContent = 'Booking details copied to clipboard!';
        }
    });
</script>
