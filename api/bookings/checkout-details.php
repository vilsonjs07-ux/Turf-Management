<?php
/**
 * GET /api/bookings/checkout-details.php?code=MHX-...
 * Returns pending booking summary, hold timer remaining, items, and payment config.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/payment_gateway.php';

requireHttpMethod('GET');
$user = requireAuth();

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    jsonError('Booking code is required.', 422);
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT b.*, t.name AS turf_name, t.slug AS turf_slug, t.area, t.city,
            t.timezone, t.gst_rate_pct, t.allow_advance_deposit, t.advance_deposit_pct,
            c.code AS coupon_code
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     LEFT JOIN coupons c ON c.id = b.coupon_id
     WHERE b.booking_code = :code
     LIMIT 1'
);
$stmt->execute([':code' => $code]);
$booking = $stmt->fetch();

if (!$booking) {
    jsonError('Booking not found.', 404);
}

if ((int) $booking['user_id'] !== $user['id'] && $user['role'] !== ROLE_SUPER_ADMIN) {
    jsonError('Forbidden.', 403);
}

$nowDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$nowUtc = $nowDt->format('Y-m-d H:i:s');

// Auto-mark expired if hold elapsed
if ($booking['status'] === BOOKING_PENDING && $booking['hold_expires_at_utc'] !== null && $booking['hold_expires_at_utc'] <= $nowUtc) {
    $expUpd = $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = :id AND status = 'pending'");
    $expUpd->execute([':id' => (int) $booking['id']]);
    $booking['status'] = BOOKING_EXPIRED;
}

$holdSecondsRemaining = 0;
if ($booking['status'] === BOOKING_PENDING && $booking['hold_expires_at_utc'] !== null) {
    $expDt = new DateTimeImmutable((string) $booking['hold_expires_at_utc'], new DateTimeZone('UTC'));
    $holdSecondsRemaining = max(0, $expDt->getTimestamp() - $nowDt->getTimestamp());
}

$itemStmt = $pdo->prepare(
    'SELECT bi.*, p.name AS pitch_name, p.size_label
     FROM booking_items bi
     INNER JOIN pitches p ON p.id = bi.pitch_id
     WHERE bi.booking_id = :bid
     ORDER BY bi.start_utc ASC'
);
$itemStmt->execute([':bid' => (int) $booking['id']]);
$items = [];
foreach ($itemStmt->fetchAll() as $it) {
    $items[] = [
        'pitch_name'    => $it['pitch_name'],
        'size_label'    => $it['size_label'],
        'display_date'  => utcToTurfLocal((string) $it['start_utc'], (string) $booking['timezone'], 'D, d M Y'),
        'display_range' => utcToTurfLocal((string) $it['start_utc'], (string) $booking['timezone'], 'h:i A')
            . ' - ' . utcToTurfLocal((string) $it['end_utc'], (string) $booking['timezone'], 'h:i A'),
        'base_amount'      => (float) $it['base_amount'],
        'surcharge_amount' => (float) $it['surcharge_amount'],
        'item_total'       => (float) $it['item_total'],
    ];
}

$totals = calculateOrderTotals(
    (float) $booking['subtotal_amount'],
    (float) $booking['discount_amount'],
    (float) $booking['gst_rate_pct'],
    (float) $booking['platform_commission_amount'] > 0 && (float) $booking['taxable_amount'] > 0
        ? round(((float) $booking['platform_commission_amount'] / (float) $booking['taxable_amount']) * 100, 2)
        : DEFAULT_PLATFORM_COMMISSION_PCT,
    (string) $booking['payment_mode'],
    (float) $booking['advance_deposit_pct']
);

jsonSuccess([
    'booking' => [
        'id'                     => (int) $booking['id'],
        'booking_code'           => $booking['booking_code'],
        'status'                 => $booking['status'],
        'turf_id'                => (int) $booking['turf_id'],
        'turf_name'              => $booking['turf_name'],
        'turf_slug'              => $booking['turf_slug'],
        'area'                   => $booking['area'],
        'city'                   => $booking['city'],
        'payment_mode'           => $booking['payment_mode'],
        'coupon_code'            => $booking['coupon_code'],
        'gst_rate_pct'           => (float) $booking['gst_rate_pct'],
        'advance_deposit_pct'    => (float) $booking['advance_deposit_pct'],
        'hold_expires_at_utc'    => $booking['hold_expires_at_utc'],
        'hold_seconds_remaining' => $holdSecondsRemaining,
        'totals'                 => $totals,
    ],
    'items'   => $items,
    'gateway' => activePaymentGateway(),
]);
