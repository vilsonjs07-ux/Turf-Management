<?php
/**
 * POST /api/bookings/apply-coupon.php
 * Validates and applies (or removes) a promo coupon on a pending non-expired booking.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/pricing.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();
$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$couponCode = strtoupper(trim((string) ($input['coupon_code'] ?? '')));

if ($bookingCode === '') {
    jsonError('Booking code is required.', 422);
}

$pdo = getDB();
$nowUtc = utcNow();

$pdo->beginTransaction();
try {
    $bStmt = $pdo->prepare(
        'SELECT b.*, t.gst_rate_pct, t.platform_commission_pct, t.advance_deposit_pct
         FROM bookings b
         INNER JOIN turfs t ON t.id = b.turf_id
         WHERE b.booking_code = :code
         LIMIT 1
         FOR UPDATE'
    );
    $bStmt->execute([':code' => $bookingCode]);
    $booking = $bStmt->fetch();

    if (!$booking) {
        throw new InvalidArgumentException('Booking not found.');
    }
    if ((int) $booking['user_id'] !== $user['id']) {
        throw new RuntimeException('Forbidden.');
    }
    if ($booking['status'] !== BOOKING_PENDING || ($booking['hold_expires_at_utc'] !== null && $booking['hold_expires_at_utc'] <= $nowUtc)) {
        throw new DomainException('Slot hold has expired or booking is no longer pending.');
    }

    $subtotal = (float) $booking['subtotal_amount'];
    $couponId = null;
    $discount = 0.0;

    if ($couponCode !== '') {
        $cStmt = $pdo->prepare(
            'SELECT * FROM coupons WHERE code = :code AND is_active = 1 LIMIT 1 FOR UPDATE'
        );
        $cStmt->execute([':code' => $couponCode]);
        $coupon = $cStmt->fetch();

        if (!$coupon) {
            throw new InvalidArgumentException('Coupon code is invalid or inactive.');
        }
        if ($coupon['turf_id'] !== null && (int) $coupon['turf_id'] !== (int) $booking['turf_id']) {
            throw new InvalidArgumentException('This coupon is not valid for this venue.');
        }
        if ($nowUtc < $coupon['valid_from_utc'] || $nowUtc > $coupon['valid_until_utc']) {
            throw new InvalidArgumentException('This coupon has expired or is not yet active.');
        }
        if ($subtotal < (float) $coupon['min_booking_amount']) {
            throw new InvalidArgumentException(
                sprintf('Minimum booking subtotal of Rs %s is required for %s.', number_format((float) $coupon['min_booking_amount'], 0), $couponCode)
            );
        }
        if ($coupon['usage_limit'] !== null && (int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
            throw new InvalidArgumentException('This coupon has reached its maximum usage limit.');
        }

        $userUseStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM bookings
             WHERE user_id = :uid AND coupon_id = :cid AND status IN ('confirmed', 'checked_in', 'completed')"
        );
        $userUseStmt->execute([':uid' => $user['id'], ':cid' => (int) $coupon['id']]);
        if ((int) $userUseStmt->fetchColumn() >= (int) $coupon['per_user_limit']) {
            throw new InvalidArgumentException('You have already used this coupon the maximum number of times.');
        }

        $couponId = (int) $coupon['id'];
        if ($coupon['discount_type'] === 'flat') {
            $discount = (float) $coupon['discount_value'];
        } else {
            $discount = round($subtotal * ((float) $coupon['discount_value'] / 100.0), 2);
            if ($coupon['max_discount_amount'] !== null) {
                $discount = min($discount, (float) $coupon['max_discount_amount']);
            }
        }
        $discount = min($subtotal, max(0.0, round($discount, 2)));
    }

    $totals = calculateOrderTotals(
        $subtotal,
        $discount,
        (float) $booking['gst_rate_pct'],
        (float) $booking['platform_commission_pct'],
        (string) $booking['payment_mode'],
        (float) $booking['advance_deposit_pct']
    );

    $upd = $pdo->prepare(
        'UPDATE bookings
         SET coupon_id = :cid,
             discount_amount = :disc,
             taxable_amount = :taxable,
             cgst_amount = :cgst,
             sgst_amount = :sgst,
             tax_amount = :tax,
             total_amount = :total,
             balance_due = :bal,
             platform_commission_amount = :comm,
             owner_net_amount = :net
         WHERE id = :bid'
    );
    $upd->execute([
        ':cid'     => $couponId,
        ':disc'    => $totals['discount_amount'],
        ':taxable' => $totals['taxable_amount'],
        ':cgst'    => $totals['cgst_amount'],
        ':sgst'    => $totals['sgst_amount'],
        ':tax'     => $totals['tax_amount'],
        ':total'   => $totals['total_amount'],
        ':bal'     => $totals['total_amount'],
        ':comm'    => $totals['platform_commission_amount'],
        ':net'     => $totals['owner_net_amount'],
        ':bid'     => (int) $booking['id'],
    ]);

    $pdo->commit();

    jsonSuccess([
        'coupon_code' => $couponCode !== '' ? $couponCode : null,
        'totals'      => $totals,
    ]);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 422);
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 409);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 403);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Apply Coupon Error] ' . $e->getMessage());
    jsonError('Could not apply coupon.', 500);
}
