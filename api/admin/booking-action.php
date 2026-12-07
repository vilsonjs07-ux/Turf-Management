<?php
/**
 * POST /api/admin/booking-action.php
 * Handles check-in (with optional balance collection), complete, no-show,
 * and owner/admin cancel + refund actions.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/cancellation.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$bookingId = isset($input['booking_id']) ? (int) $input['booking_id'] : 0;
$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$action = (string) ($input['action'] ?? '');

if ($bookingId <= 0 && $bookingCode === '') {
    jsonError('Booking ID or booking code is required.', 422);
}

$pdo = getDB();
$bStmt = $pdo->prepare(
    $bookingId > 0
        ? 'SELECT * FROM bookings WHERE id = :val LIMIT 1'
        : 'SELECT * FROM bookings WHERE booking_code = :val LIMIT 1'
);
$bStmt->execute([':val' => $bookingId > 0 ? $bookingId : $bookingCode]);
$booking = $bStmt->fetch();

if (!$booking) {
    jsonError('Booking not found.', 404);
}

$bid = (int) $booking['id'];
$turfId = (int) $booking['turf_id'];

if ($action === 'cancel_refund') {
    $actor = requireTurfAccess($turfId);
    if (!in_array($actor['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
        jsonError('Only turf owner or admin can issue cancellations/refunds.', 403);
    }
    $reason = trim((string) ($input['reason'] ?? 'Cancelled by venue management'));
    $overridePct = isset($input['override_refund_pct']) && $input['override_refund_pct'] !== ''
        ? (float) $input['override_refund_pct']
        : null;

    try {
        $res = cancelBookingAndRefund($bid, $actor, $reason, $overridePct);
        jsonSuccess($res);
    } catch (Throwable $e) {
        jsonError($e->getMessage(), 409);
    }
}

$actor = requireTurfAccess($turfId, 'checkin');
$nowUtc = utcNow();

if ($action === 'check_in') {
    if ($booking['status'] !== BOOKING_CONFIRMED) {
        jsonError('Only confirmed bookings can be checked in (current: ' . $booking['status'] . ').', 409);
    }

    $collectMethod = trim((string) ($input['collect_balance_method'] ?? ''));
    $balanceDue = (float) $booking['balance_due'];

    $pdo->beginTransaction();
    try {
        $newPaid = (float) $booking['amount_paid'];
        $newBal = $balanceDue;

        if ($balanceDue > 0 && in_array($collectMethod, ['cash', 'upi_venue', 'card_venue'], true)) {
            $pdo->prepare(
                'INSERT INTO payments (booking_id, user_id, gateway, payment_type, amount, currency, status, method, verified_at_utc)
                 VALUES (:bid, :uid, :gw, :ptype, :amt, :curr, :st, :meth, :vat)'
            )->execute([
                ':bid'   => $bid,
                ':uid'   => $booking['user_id'],
                ':gw'    => $collectMethod,
                ':ptype' => 'balance',
                ':amt'   => $balanceDue,
                ':curr'  => 'INR',
                ':st'    => 'captured',
                ':meth'  => $collectMethod,
                ':vat'   => $nowUtc,
            ]);
            $newPaid = round($newPaid + $balanceDue, 2);
            $newBal = 0.00;
        }

        $pdo->prepare(
            "UPDATE bookings
             SET status = 'checked_in',
                 checked_in_at_utc = :cat,
                 amount_paid = :paid,
                 balance_due = :bal
             WHERE id = :bid"
        )->execute([
            ':cat'  => $nowUtc,
            ':paid' => $newPaid,
            ':bal'  => $newBal,
            ':bid'  => $bid,
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError('Check-in failed.', 500);
    }

    recordAuditLog($actor['id'], $actor['role'], 'booking.checked_in', 'bookings', $bid, null, [
        'collect_method' => $collectMethod ?: null,
    ]);
    jsonSuccess(['status' => BOOKING_CHECKED_IN, 'booking_code' => $booking['booking_code']]);
}

if ($action === 'complete') {
    if (!in_array($booking['status'], [BOOKING_CONFIRMED, BOOKING_CHECKED_IN], true)) {
        jsonError('Cannot mark as completed from status ' . $booking['status'], 409);
    }
    $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = :bid")->execute([':bid' => $bid]);
    recordAuditLog($actor['id'], $actor['role'], 'booking.completed', 'bookings', $bid);
    jsonSuccess(['status' => BOOKING_COMPLETED]);
}

if ($action === 'no_show') {
    if ($booking['status'] !== BOOKING_CONFIRMED) {
        jsonError('Only un-checked-in confirmed bookings can be marked as no-show.', 409);
    }
    $pdo->prepare("UPDATE bookings SET status = 'no_show' WHERE id = :bid")->execute([':bid' => $bid]);
    recordAuditLog($actor['id'], $actor['role'], 'booking.no_show', 'bookings', $bid);
    jsonSuccess(['status' => BOOKING_NO_SHOW]);
}

jsonError('Unsupported booking action.', 422);
