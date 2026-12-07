<?php
/**
 * GET /api/bookings/my-list.php
 * Returns the authenticated customer's upcoming and past bookings
 * along with cancellation refund previews and review eligibility.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/cancellation.php';

requireHttpMethod('GET');
$user = requireAuth();

$pdo = getDB();
$nowUtc = utcNow();

// Expire stale holds owned by this user on read for crisp UI state
$expStmt = $pdo->prepare(
    "UPDATE bookings
     SET status = 'expired'
     WHERE user_id = :uid AND status = 'pending' AND hold_expires_at_utc <= :now_utc"
);
$expStmt->execute([':uid' => $user['id'], ':now_utc' => $nowUtc]);

$stmt = $pdo->prepare(
    'SELECT b.*, t.name AS turf_name, t.slug AS turf_slug, t.area, t.city,
            t.timezone, t.cancellation_policy_json,
            s.name AS sport_name,
            r.id AS review_id, r.rating AS review_rating, r.comment AS review_comment
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     LEFT JOIN sports s ON s.id = b.sport_id
     LEFT JOIN reviews r ON r.booking_id = b.id
     WHERE b.user_id = :uid
     ORDER BY b.start_utc DESC
     LIMIT 100'
);
$stmt->execute([':uid' => $user['id']]);
$rows = $stmt->fetchAll();

// Hydrate pitch info for each booking
$bookingIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
$itemsByBooking = [];
if (count($bookingIds) > 0) {
    $ph = implode(',', array_fill(0, count($bookingIds), '?'));
    $itStmt = $pdo->prepare(
        "SELECT bi.booking_id, bi.pitch_id, p.name AS pitch_name, bi.start_utc, bi.end_utc
         FROM booking_items bi
         INNER JOIN pitches p ON p.id = bi.pitch_id
         WHERE bi.booking_id IN ($ph)
         ORDER BY bi.start_utc ASC"
    );
    $itStmt->execute($bookingIds);
    foreach ($itStmt->fetchAll() as $it) {
        $itemsByBooking[(int) $it['booking_id']][] = $it;
    }
}

$upcoming = [];
$past = [];

foreach ($rows as $row) {
    $bid = (int) $row['id'];
    $tz = (string) $row['timezone'];
    $items = $itemsByBooking[$bid] ?? [];
    $firstItem = $items[0] ?? null;

    $tiers = json_decode((string) $row['cancellation_policy_json'], true) ?: [];
    $refundEval = computeCancellationRefund($tiers, (string) $row['start_utc'], (float) $row['amount_paid'], $nowUtc);

    $isUpcoming = in_array($row['status'], [BOOKING_PENDING, BOOKING_CONFIRMED, BOOKING_CHECKED_IN], true)
        && $row['end_utc'] > $nowUtc;

    $canCancel = in_array($row['status'], [BOOKING_PENDING, BOOKING_CONFIRMED], true)
        && $row['start_utc'] > $nowUtc;

    $canReschedule = $row['status'] === BOOKING_CONFIRMED
        && count($items) === 1
        && $refundEval['hours_before_start'] >= 4.0;

    $canReview = empty($row['review_id']) && (
        $row['status'] === BOOKING_COMPLETED
        || (in_array($row['status'], [BOOKING_CONFIRMED, BOOKING_CHECKED_IN], true) && $row['end_utc'] <= $nowUtc)
    );

    $formatted = [
        'id'                   => $bid,
        'booking_code'         => $row['booking_code'],
        'turf_id'              => (int) $row['turf_id'],
        'turf_name'            => $row['turf_name'],
        'turf_slug'            => $row['turf_slug'],
        'area'                 => $row['area'],
        'city'                 => $row['city'],
        'sport_name'           => $row['sport_name'],
        'pitch_id'             => $firstItem ? (int) $firstItem['pitch_id'] : null,
        'pitch_name'           => $firstItem ? $firstItem['pitch_name'] : 'Pitch',
        'slots_count'          => count($items),
        'status'               => $row['status'],
        'display_date'         => utcToTurfLocal((string) $row['start_utc'], $tz, 'D, d M Y'),
        'display_time'         => utcToTurfLocal((string) $row['start_utc'], $tz, 'h:i A')
            . ' - ' . utcToTurfLocal((string) $row['end_utc'], $tz, 'h:i A'),
        'total_amount'         => (float) $row['total_amount'],
        'amount_paid'          => (float) $row['amount_paid'],
        'balance_due'          => (float) $row['balance_due'],
        'can_cancel'           => $canCancel,
        'can_reschedule'       => $canReschedule,
        'can_review'           => $canReview,
        'review_rating'        => $row['review_rating'] !== null ? (int) $row['review_rating'] : null,
        'cancellation_preview' => $refundEval,
    ];

    if ($isUpcoming) {
        $upcoming[] = $formatted;
    } else {
        $past[] = $formatted;
    }
}

jsonSuccess([
    'upcoming' => $upcoming,
    'past'     => $past,
]);
