<?php
/**
 * POST /api/bookings/reschedule.php
 * Atomically reschedules a confirmed booking to a new available slot
 * (using SELECT ... FOR UPDATE overlap protection and linking rescheduled_from_booking_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();
$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$newStartUtc = trim((string) ($input['start_utc'] ?? ''));
$newEndUtc = trim((string) ($input['end_utc'] ?? ''));

if ($bookingCode === '' || $newStartUtc === '' || $newEndUtc === '') {
    jsonError('booking_code, start_utc, and end_utc are required.', 422);
}

$pdo = getDB();
$utcTz = new DateTimeZone('UTC');
$nowDt = new DateTimeImmutable('now', $utcTz);
$nowUtc = $nowDt->format('Y-m-d H:i:s');

$pdo->beginTransaction();
try {
    $bStmt = $pdo->prepare(
        'SELECT b.*, t.timezone, t.opening_time, t.closing_time, t.slot_duration_mins,
                t.gst_rate_pct, t.platform_commission_pct, t.advance_deposit_pct
         FROM bookings b
         INNER JOIN turfs t ON t.id = b.turf_id
         WHERE b.booking_code = :code
         LIMIT 1
         FOR UPDATE'
    );
    $bStmt->execute([':code' => $bookingCode]);
    $old = $bStmt->fetch();

    if (!$old) {
        throw new InvalidArgumentException('Booking not found.');
    }
    if ((int) $old['user_id'] !== $user['id']) {
        throw new RuntimeException('Forbidden.');
    }
    if ($old['status'] !== BOOKING_CONFIRMED) {
        throw new DomainException('Only confirmed bookings can be rescheduled.');
    }

    $oldStartDt = new DateTimeImmutable((string) $old['start_utc'], $utcTz);
    if (($oldStartDt->getTimestamp() - $nowDt->getTimestamp()) < (4 * 3600)) {
        throw new DomainException('Rescheduling is only allowed at least 4 hours before kickoff.');
    }

    $itemStmt = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = :bid ORDER BY start_utc ASC');
    $itemStmt->execute([':bid' => (int) $old['id']]);
    $oldItems = $itemStmt->fetchAll();
    if (count($oldItems) !== 1) {
        throw new DomainException('Multi-slot bookings must be cancelled and rebooked.');
    }

    $pitchId = (int) $oldItems[0]['pitch_id'];
    $turfId = (int) $old['turf_id'];

    // Validate new slot
    $sDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $newStartUtc, $utcTz);
    $eDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $newEndUtc, $utcTz);
    if ($sDt === false || $eDt === false || $eDt <= $sDt || $sDt <= $nowDt) {
        throw new InvalidArgumentException('Selected reschedule time must be in the future.');
    }

    $durationMins = max(30, (int) $old['slot_duration_mins']);
    if ((int) (($eDt->getTimestamp() - $sDt->getTimestamp()) / 60) !== $durationMins) {
        throw new InvalidArgumentException('Reschedule slot duration does not match venue slot length.');
    }

    // Lock conflicting pitches
    $conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
    $idPh = implode(',', array_fill(0, count($conflictingIds), '?'));
    $lockPitchStmt = $pdo->prepare(
        "SELECT id, base_price FROM pitches WHERE turf_id = ? AND id IN ($idPh) AND is_active = 1 ORDER BY id ASC FOR UPDATE"
    );
    $lockPitchStmt->execute([$turfId, ...$conflictingIds]);
    $lockedPitches = $lockPitchStmt->fetchAll();
    $basePrice = 0.0;
    foreach ($lockedPitches as $lp) {
        if ((int) $lp['id'] === $pitchId) {
            $basePrice = (float) $lp['base_price'];
            break;
        }
    }

    // Check overlap excluding old booking itself
    $overlapStmt = $pdo->prepare(
        "SELECT bi.id
         FROM booking_items bi
         INNER JOIN bookings b ON b.id = bi.booking_id
         WHERE b.id <> ?
           AND bi.pitch_id IN ($idPh)
           AND bi.start_utc < ?
           AND bi.end_utc > ?
           AND (b.status IN ('confirmed', 'checked_in', 'completed') OR (b.status = 'pending' AND b.hold_expires_at_utc > ?))
         LIMIT 1
         FOR UPDATE"
    );
    $overlapStmt->execute([(int) $old['id'], ...$conflictingIds, $newEndUtc, $newStartUtc, $nowUtc]);
    if ($overlapStmt->fetch()) {
        throw new DomainException('The chosen new slot is no longer available.');
    }

    $blockStmt = $pdo->prepare(
        "SELECT id FROM blocked_slots
         WHERE turf_id = ? AND (pitch_id IS NULL OR pitch_id IN ($idPh)) AND start_utc < ? AND end_utc > ?
         LIMIT 1 FOR UPDATE"
    );
    $blockStmt->execute([$turfId, ...$conflictingIds, $newEndUtc, $newStartUtc]);
    if ($blockStmt->fetch()) {
        throw new DomainException('The chosen new slot is blocked by venue management.');
    }

    $tz = new DateTimeZone((string) $old['timezone']);
    $localStart = $sDt->setTimezone($tz);
    $pricing = calculateSlotPrice($pitchId, $basePrice, $localStart, loadActivePricingRules($turfId));

    $totals = calculateOrderTotals(
        $pricing['final_price'],
        0.0,
        (float) $old['gst_rate_pct'],
        (float) $old['platform_commission_pct'],
        (string) $old['payment_mode'],
        (float) $old['advance_deposit_pct']
    );

    $carriedPaid = (float) $old['amount_paid'];
    $newBalanceDue = round(max(0.0, $totals['total_amount'] - $carriedPaid), 2);

    // Mark old booking cancelled due to reschedule
    $updOld = $pdo->prepare(
        "UPDATE bookings
         SET status = 'cancelled',
             cancelled_at_utc = :cat,
             cancelled_by_user_id = :cby,
             cancellation_reason = 'Rescheduled to new slot'
         WHERE id = :bid"
    );
    $updOld->execute([':cat' => $nowUtc, ':cby' => $user['id'], ':bid' => (int) $old['id']]);

    $newCode = sprintf('MHX-%s-%s', $nowDt->format('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    $newQr = bin2hex(random_bytes(24));

    $insNew = $pdo->prepare(
        'INSERT INTO bookings (
            booking_code, turf_id, user_id, booked_by_user_id, booking_source,
            customer_name, customer_phone, customer_email, sport_id,
            start_utc, end_utc, status, hold_expires_at_utc, payment_mode,
            subtotal_amount, discount_amount, coupon_id, taxable_amount,
            cgst_amount, sgst_amount, tax_amount, total_amount,
            amount_paid, balance_due, platform_commission_amount, owner_net_amount,
            invoice_number, qr_token, rescheduled_from_booking_id
         ) VALUES (
            :code, :turf_id, :user_id, :booked_by, :source,
            :cname, :cphone, :cemail, :sport_id,
            :start_utc, :end_utc, :status, NULL, :pmode,
            :subtotal, 0.00, NULL, :taxable,
            :cgst, :sgst, :tax, :total,
            :paid, :bal, :comm, :net,
            NULL, :qr, :resched_from
         )'
    );
    $insNew->execute([
        ':code'         => $newCode,
        ':turf_id'      => $turfId,
        ':user_id'      => $user['id'],
        ':booked_by'    => $user['id'],
        ':source'       => $old['booking_source'],
        ':cname'        => $old['customer_name'],
        ':cphone'       => $old['customer_phone'],
        ':cemail'       => $old['customer_email'],
        ':sport_id'     => $old['sport_id'],
        ':start_utc'    => $newStartUtc,
        ':end_utc'      => $newEndUtc,
        ':status'       => BOOKING_CONFIRMED,
        ':pmode'        => $old['payment_mode'],
        ':subtotal'     => $totals['subtotal_amount'],
        ':taxable'      => $totals['taxable_amount'],
        ':cgst'         => $totals['cgst_amount'],
        ':sgst'         => $totals['sgst_amount'],
        ':tax'          => $totals['tax_amount'],
        ':total'        => $totals['total_amount'],
        ':paid'         => $carriedPaid,
        ':bal'          => $newBalanceDue,
        ':comm'         => $totals['platform_commission_amount'],
        ':net'          => $totals['owner_net_amount'],
        ':qr'           => $newQr,
        ':resched_from' => (int) $old['id'],
    ]);

    $newBookingId = (int) $pdo->lastInsertId();
    $newInvoice = sprintf('INV-MHX-%s-%05d', gmdate('Y'), $newBookingId);
    $pdo->prepare('UPDATE bookings SET invoice_number = :inv WHERE id = :id')
        ->execute([':inv' => $newInvoice, ':id' => $newBookingId]);

    $insItem = $pdo->prepare(
        'INSERT INTO booking_items (
            booking_id, pitch_id, start_utc, end_utc,
            base_amount, surcharge_amount, item_total, pricing_snapshot_json
         ) VALUES (:bid, :pid, :s, :e, :base, :sur, :tot, :snap)'
    );
    $insItem->execute([
        ':bid'  => $newBookingId,
        ':pid'  => $pitchId,
        ':s'    => $newStartUtc,
        ':e'    => $newEndUtc,
        ':base' => $pricing['base_price'],
        ':sur'  => $pricing['surcharge_amount'],
        ':tot'  => $pricing['final_price'],
        ':snap' => json_encode(['base' => $pricing['base_price'], 'rules' => $pricing['applied_rules']]),
    ]);

    $pdo->commit();
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 409);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 422);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 403);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Reschedule Error] ' . $e->getMessage());
    jsonError('Could not reschedule booking.', 500);
}

recordAuditLog(
    $user['id'],
    $user['role'],
    'booking.rescheduled',
    'bookings',
    $newBookingId,
    ['from_booking_code' => $old['booking_code']],
    ['to_booking_code' => $newCode, 'new_start_utc' => $newStartUtc]
);

jsonSuccess([
    'new_booking_code' => $newCode,
    'balance_due'      => $newBalanceDue,
    'confirmation_url' => './confirmation.php?code=' . rawurlencode($newCode),
]);
