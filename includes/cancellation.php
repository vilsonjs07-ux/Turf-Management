<?php
/**
 * Shared Booking Cancellation & Refund Policy Evaluator.
 */

declare(strict_types=1);

require_once __DIR__ . '/payment_gateway.php';

if (!function_exists('computeCancellationRefund')) {
    /**
     * Evaluate turf cancellation tiers against hours remaining until kickoff.
     *
     * @param array<int, array{hours_before: int|float, refund_pct: int|float}> $policyTiers
     * @return array{hours_before_start: float, refund_pct: float, refund_amount: float}
     */
    function computeCancellationRefund(
        array $policyTiers,
        string $startUtc,
        float $amountPaid,
        ?string $referenceNowUtc = null
    ): array {
        $utc = new DateTimeZone('UTC');
        $startDt = new DateTimeImmutable($startUtc, $utc);
        $nowDt = $referenceNowUtc !== null
            ? new DateTimeImmutable($referenceNowUtc, $utc)
            : new DateTimeImmutable('now', $utc);

        $hoursBefore = ($startDt->getTimestamp() - $nowDt->getTimestamp()) / 3600.0;

        // Sort descending by hours_before
        usort($policyTiers, static fn (array $a, array $b): int => ((float) $b['hours_before']) <=> ((float) $a['hours_before']));

        $refundPct = 0.0;
        foreach ($policyTiers as $tier) {
            if ($hoursBefore >= (float) $tier['hours_before']) {
                $refundPct = (float) $tier['refund_pct'];
                break;
            }
        }

        $refundPct = max(0.0, min(100.0, $refundPct));
        $refundAmount = round($amountPaid * ($refundPct / 100.0), 2);

        return [
            'hours_before_start' => round($hoursBefore, 2),
            'refund_pct'         => $refundPct,
            'refund_amount'      => $refundAmount,
        ];
    }
}

if (!function_exists('cancelBookingAndRefund')) {
    /**
     * Cancel a booking inside a transaction and trigger gateway refund if applicable.
     *
     * @return array<string, mixed>
     */
    function cancelBookingAndRefund(
        int $bookingId,
        array $actorUser,
        string $reason,
        ?float $overrideRefundPct = null
    ): array {
        $pdo = getDB();
        $nowUtc = utcNow();

        $pdo->beginTransaction();
        $refundInput = null;

        try {
            $bStmt = $pdo->prepare(
                'SELECT b.*, t.cancellation_policy_json, t.name AS turf_name, t.timezone
                 FROM bookings b
                 INNER JOIN turfs t ON t.id = b.turf_id
                 WHERE b.id = :bid
                 LIMIT 1
                 FOR UPDATE'
            );
            $bStmt->execute([':bid' => $bookingId]);
            $booking = $bStmt->fetch();

            if (!$booking) {
                throw new InvalidArgumentException('Booking not found.');
            }
            if (in_array($booking['status'], [BOOKING_CANCELLED, BOOKING_EXPIRED, BOOKING_COMPLETED], true)) {
                throw new DomainException('This booking cannot be cancelled (status: ' . $booking['status'] . ').');
            }

            $tiers = json_decode((string) $booking['cancellation_policy_json'], true) ?: [];
            $amountPaid = (float) $booking['amount_paid'];
            $eval = computeCancellationRefund($tiers, (string) $booking['start_utc'], $amountPaid, $nowUtc);

            if ($overrideRefundPct !== null) {
                $pct = max(0.0, min(100.0, $overrideRefundPct));
                $eval['refund_pct'] = $pct;
                $eval['refund_amount'] = round($amountPaid * ($pct / 100.0), 2);
            }

            if ($booking['status'] === BOOKING_PENDING) {
                $eval['refund_pct'] = 0.0;
                $eval['refund_amount'] = 0.0;
            }

            $updBooking = $pdo->prepare(
                'UPDATE bookings
                 SET status = :status,
                     hold_expires_at_utc = NULL,
                     cancelled_at_utc = :cat,
                     cancelled_by_user_id = :cby,
                     cancellation_reason = :reason
                 WHERE id = :bid'
            );
            $updBooking->execute([
                ':status' => BOOKING_CANCELLED,
                ':cat'    => $nowUtc,
                ':cby'    => $actorUser['id'],
                ':reason' => substr($reason, 0, 255),
                ':bid'    => $bookingId,
            ]);

            if ($eval['refund_amount'] > 0) {
                $payStmt = $pdo->prepare(
                    "SELECT * FROM payments
                     WHERE booking_id = :bid AND status = 'captured'
                     ORDER BY id DESC
                     LIMIT 1
                     FOR UPDATE"
                );
                $payStmt->execute([':bid' => $bookingId]);
                $payment = $payStmt->fetch();

                if ($payment) {
                    $refundInput = [
                        'payment_id'         => (int) $payment['id'],
                        'gateway'            => (string) $payment['gateway'],
                        'gateway_payment_id' => $payment['gateway_payment_id'],
                        'payment_amount'     => (float) $payment['amount'],
                        'refund_amount'      => min((float) $payment['amount'], $eval['refund_amount']),
                        'refund_pct'         => $eval['refund_pct'],
                    ];
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Execute external gateway refund outside DB lock, then persist refund record
        $refundRecord = null;
        if ($refundInput !== null) {
            if (in_array($refundInput['gateway'], ['razorpay', 'stripe'], true)) {
                $gwRes = createGatewayRefund(
                    $refundInput['gateway'],
                    $refundInput['gateway_payment_id'],
                    $refundInput['refund_amount'],
                    $reason
                );
            } else {
                // Venue cash/UPI refund settled manually
                $gwRes = [
                    'ok'                => true,
                    'gateway_refund_id' => null,
                    'status'            => 'processed',
                    'raw'               => ['venue_manual_refund' => true],
                    'error'             => null,
                ];
            }

            $insRef = $pdo->prepare(
                'INSERT INTO refunds (
                    payment_id, booking_id, gateway_refund_id, amount,
                    refund_pct_applied, reason, status, initiated_by_user_id,
                    raw_response_json, processed_at_utc
                 ) VALUES (
                    :pid, :bid, :grid, :amt,
                    :pct, :reason, :status, :uid,
                    :raw, :pat
                 )'
            );
            $insRef->execute([
                ':pid'    => $refundInput['payment_id'],
                ':bid'    => $bookingId,
                ':grid'   => $gwRes['gateway_refund_id'],
                ':amt'    => $refundInput['refund_amount'],
                ':pct'    => $refundInput['refund_pct'],
                ':reason' => substr($reason, 0, 255),
                ':status' => $gwRes['status'],
                ':uid'    => $actorUser['id'],
                ':raw'    => json_encode($gwRes['raw'], JSON_UNESCAPED_UNICODE),
                ':pat'    => $gwRes['status'] === 'processed' ? utcNow() : null,
            ]);

            if ($gwRes['ok']) {
                $newPayStatus = $refundInput['refund_amount'] >= $refundInput['payment_amount']
                    ? 'refunded'
                    : 'partially_refunded';
                $updPay = $pdo->prepare('UPDATE payments SET status = :st WHERE id = :pid');
                $updPay->execute([':st' => $newPayStatus, ':pid' => $refundInput['payment_id']]);
            }

            $refundRecord = [
                'amount'            => $refundInput['refund_amount'],
                'refund_pct'        => $refundInput['refund_pct'],
                'status'            => $gwRes['status'],
                'gateway_refund_id' => $gwRes['gateway_refund_id'],
                'error'             => $gwRes['error'],
            ];
        }

        recordAuditLog(
            $actorUser['id'],
            $actorUser['role'],
            'booking.cancelled',
            'bookings',
            $bookingId,
            ['status' => $booking['status']],
            ['status' => BOOKING_CANCELLED, 'reason' => $reason, 'refund' => $refundRecord]
        );

        if (!empty($booking['customer_email'])) {
            $msg = sprintf(
                'Your booking %s at %s has been cancelled.%s',
                $booking['booking_code'],
                $booking['turf_name'],
                $refundRecord ? sprintf(' Refund of Rs %s (%s) initiated.', number_format($refundRecord['amount'], 2), $refundRecord['status']) : ''
            );
            sendEmailNotification(
                (string) $booking['customer_email'],
                'Booking Cancelled: ' . $booking['booking_code'],
                '<p>' . e($msg) . '</p>',
                $msg,
                $booking['user_id'] ? (int) $booking['user_id'] : null,
                $bookingId,
                'booking_cancelled'
            );
        }

        return [
            'booking_code'       => $booking['booking_code'],
            'status'             => BOOKING_CANCELLED,
            'hours_before_start' => $eval['hours_before_start'],
            'refund_pct'         => $eval['refund_pct'],
            'refund_amount'      => $eval['refund_amount'],
            'refund'             => $refundRecord,
        ];
    }
}
