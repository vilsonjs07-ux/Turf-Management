<?php
/**
 * POST /api/admin/walkin-booking.php
 * Staff / Owner quick walk-in or phone booking creation with FOR UPDATE overlap locking.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$turfId = isset($input['turf_id']) ? (int) $input['turf_id'] : 1;
$pitchId = isset($input['pitch_id']) ? (int) $input['pitch_id'] : 0;
$sportId = isset($input['sport_id']) && (int) $input['sport_id'] > 0 ? (int) $input['sport_id'] : null;
$startUtc = trim((string) ($input['start_utc'] ?? ''));
$endUtc = trim((string) ($input['end_utc'] ?? ''));
$customerName = trim((string) ($input['customer_name'] ?? ''));
$customerPhoneRaw = trim((string) ($input['customer_phone'] ?? ''));
$venueMethod = (string) ($input['payment_method'] ?? 'cash'); // cash | upi_venue | card_venue | pay_at_venue
$source = (string) ($input['booking_source'] ?? 'walk_in');

$actor = requireTurfAccess($turfId, 'walkin_booking');

if ($pitchId <= 0 || $startUtc === '' || $endUtc === '' || mb_strlen($customerName) < 2) {
    jsonError('Pitch, slot time, and player name are required.', 422);
}

$phone = normalizeIndianPhone($customerPhoneRaw);
if ($phone === null) {
    jsonError('Valid 10-digit player mobile number is required.', 422);
}

if (!in_array($venueMethod, ['cash', 'upi_venue', 'card_venue', 'pay_at_venue'], true)) {
    jsonError('Invalid walk-in payment method.', 422);
}
if (!in_array($source, ['walk_in', 'phone'], true)) {
    $source = 'walk_in';
}

$pdo = getDB();
$utcTz = new DateTimeZone('UTC');
$nowDt = new DateTimeImmutable('now', $utcTz);
$nowUtc = $nowDt->format('Y-m-d H:i:s');

$sDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $startUtc, $utcTz);
$eDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $endUtc, $utcTz);
if ($sDt === false || $eDt === false || $eDt <= $sDt) {
    jsonError('Invalid slot time range.', 422);
}

$pdo->beginTransaction();
try {
    $turfStmt = $pdo->prepare('SELECT * FROM turfs WHERE id = :tid LIMIT 1');
    $turfStmt->execute([':tid' => $turfId]);
    $turf = $turfStmt->fetch();
    if (!$turf) {
        throw new InvalidArgumentException('Turf not found.');
    }

    $conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
    if (count($conflictingIds) === 0) {
        throw new InvalidArgumentException('Pitch not found.');
    }

    $idPh = implode(',', array_fill(0, count($conflictingIds), '?'));
    $lockPitch = $pdo->prepare(
        "SELECT id, base_price FROM pitches WHERE turf_id = ? AND id IN ($idPh) AND is_active = 1 ORDER BY id ASC FOR UPDATE"
    );
    $lockPitch->execute([$turfId, ...$conflictingIds]);
    $targetPitch = null;
    foreach ($lockPitch->fetchAll() as $lp) {
        if ((int) $lp['id'] === $pitchId) {
            $targetPitch = $lp;
            break;
        }
    }
    if (!$targetPitch) {
        throw new InvalidArgumentException('Pitch could not be locked.');
    }

    $overlapStmt = $pdo->prepare(
        "SELECT bi.id FROM booking_items bi
         INNER JOIN bookings b ON b.id = bi.booking_id
         WHERE bi.pitch_id IN ($idPh) AND bi.start_utc < ? AND bi.end_utc > ?
           AND (b.status IN ('confirmed', 'checked_in', 'completed') OR (b.status = 'pending' AND b.hold_expires_at_utc > ?))
         LIMIT 1 FOR UPDATE"
    );
    $overlapStmt->execute([...$conflictingIds, $endUtc, $startUtc, $nowUtc]);
    if ($overlapStmt->fetch()) {
        throw new DomainException('This slot is already booked or held.');
    }

    $blockStmt = $pdo->prepare(
        "SELECT id FROM blocked_slots
         WHERE turf_id = ? AND (pitch_id IS NULL OR pitch_id IN ($idPh)) AND start_utc < ? AND end_utc > ?
         LIMIT 1 FOR UPDATE"
    );
    $blockStmt->execute([$turfId, ...$conflictingIds, $endUtc, $startUtc]);
    if ($blockStmt->fetch()) {
        throw new DomainException('This slot is currently blocked.');
    }

    // Link existing customer account if mobile already registered
    $uStmt = $pdo->prepare('SELECT id, email FROM users WHERE phone = :phone LIMIT 1');
    $uStmt->execute([':phone' => $phone]);
    $matchedUser = $uStmt->fetch();

    $tz = new DateTimeZone((string) $turf['timezone']);
    $pricing = calculateSlotPrice($pitchId, (float) $targetPitch['base_price'], $sDt->setTimezone($tz), loadActivePricingRules($turfId));

    $isPaidNow = $venueMethod !== 'pay_at_venue';
    $totals = calculateOrderTotals(
        $pricing['final_price'],
        0.0,
        (float) $turf['gst_rate_pct'],
        (float) $turf['platform_commission_pct'],
        $isPaidNow ? 'full_online' : 'pay_at_venue',
        0.0
    );

    $amountPaid = $isPaidNow ? $totals['total_amount'] : 0.00;
    $balanceDue = round(max(0.0, $totals['total_amount'] - $amountPaid), 2);
    $bookingCode = sprintf('MHX-%s-%s', $nowDt->format('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    $qrToken = bin2hex(random_bytes(24));

    $insB = $pdo->prepare(
        'INSERT INTO bookings (
            booking_code, turf_id, user_id, booked_by_user_id, booking_source,
            customer_name, customer_phone, customer_email, sport_id,
            start_utc, end_utc, status, hold_expires_at_utc, payment_mode,
            subtotal_amount, discount_amount, coupon_id, taxable_amount,
            cgst_amount, sgst_amount, tax_amount, total_amount,
            amount_paid, balance_due, platform_commission_amount, owner_net_amount,
            qr_token, notes
         ) VALUES (
            :code, :tid, :uid, :by_uid, :src,
            :cname, :cphone, :cemail, :sid,
            :sutc, :eutc, :status, NULL, :pmode,
            :sub, 0.00, NULL, :taxable,
            :cgst, :sgst, :tax, :total,
            :paid, :bal, :comm, :net,
            :qr, :notes
         )'
    );
    $insB->execute([
        ':code'    => $bookingCode,
        ':tid'     => $turfId,
        ':uid'     => $matchedUser ? (int) $matchedUser['id'] : null,
        ':by_uid'  => $actor['id'],
        ':src'     => $source,
        ':cname'   => $customerName,
        ':cphone'  => $phone,
        ':cemail'  => $matchedUser['email'] ?? null,
        ':sid'     => $sportId,
        ':sutc'    => $startUtc,
        ':eutc'    => $endUtc,
        ':status'  => BOOKING_CONFIRMED,
        ':pmode'   => 'pay_at_venue',
        ':sub'     => $totals['subtotal_amount'],
        ':taxable' => $totals['taxable_amount'],
        ':cgst'    => $totals['cgst_amount'],
        ':sgst'    => $totals['sgst_amount'],
        ':tax'     => $totals['tax_amount'],
        ':total'   => $totals['total_amount'],
        ':paid'    => $amountPaid,
        ':bal'     => $balanceDue,
        ':comm'    => $totals['platform_commission_amount'],
        ':net'     => $totals['owner_net_amount'],
        ':qr'      => $qrToken,
        ':notes'   => trim((string) ($input['notes'] ?? '')) ?: null,
    ]);

    $bookingId = (int) $pdo->lastInsertId();
    $invNo = sprintf('INV-MHX-%s-%05d', gmdate('Y'), $bookingId);
    $pdo->prepare('UPDATE bookings SET invoice_number = :inv WHERE id = :id')
        ->execute([':inv' => $invNo, ':id' => $bookingId]);

    $pdo->prepare(
        'INSERT INTO booking_items (booking_id, pitch_id, start_utc, end_utc, base_amount, surcharge_amount, item_total, pricing_snapshot_json)
         VALUES (:bid, :pid, :s, :e, :base, :sur, :tot, :snap)'
    )->execute([
        ':bid'  => $bookingId,
        ':pid'  => $pitchId,
        ':s'    => $startUtc,
        ':e'    => $endUtc,
        ':base' => $pricing['base_price'],
        ':sur'  => $pricing['surcharge_amount'],
        ':tot'  => $pricing['final_price'],
        ':snap' => json_encode(['base' => $pricing['base_price'], 'rules' => $pricing['applied_rules']]),
    ]);

    if ($isPaidNow) {
        $pdo->prepare(
            'INSERT INTO payments (booking_id, user_id, gateway, payment_type, amount, currency, status, method, verified_at_utc)
             VALUES (:bid, :uid, :gw, :ptype, :amt, :curr, :st, :meth, :vat)'
        )->execute([
            ':bid'   => $bookingId,
            ':uid'   => $matchedUser ? (int) $matchedUser['id'] : null,
            ':gw'    => $venueMethod,
            ':ptype' => 'full',
            ':amt'   => $amountPaid,
            ':curr'  => 'INR',
            ':st'    => 'captured',
            ':meth'  => $venueMethod,
            ':vat'   => $nowUtc,
        ]);
    }

    $pdo->commit();
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 409);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Walkin Booking Error] ' . $e->getMessage());
    jsonError('Could not create walk-in booking.', 500);
}

recordAuditLog($actor['id'], $actor['role'], 'booking.walkin_created', 'bookings', $bookingId, null, [
    'booking_code' => $bookingCode,
    'method'       => $venueMethod,
]);

jsonSuccess([
    'booking_id'   => $bookingId,
    'booking_code' => $bookingCode,
    'invoice'      => $invNo,
    'total_amount' => $totals['total_amount'],
], 201);
