<?php
/**
 * Payment Gateway Driver (Razorpay UPI-first / Stripe / Local Dev Simulator)
 * plus idempotent booking confirmation and invoice generation.
 */

declare(strict_types=1);

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/pricing.php';

if (!function_exists('activePaymentGateway')) {
    function activePaymentGateway(): string
    {
        $configured = strtolower((string) env('PAYMENT_GATEWAY', 'razorpay'));
        if ($configured === 'razorpay' && (string) env('RAZORPAY_KEY_ID', '') === '' && APP_ENV === 'local') {
            return 'mock';
        }
        if ($configured === 'stripe' && (string) env('STRIPE_SECRET_KEY', '') === '' && APP_ENV === 'local') {
            return 'mock';
        }
        return in_array($configured, ['razorpay', 'stripe', 'mock'], true) ? $configured : 'razorpay';
    }
}

if (!function_exists('createGatewayOrder')) {
    /**
     * Create a payment order/intent on the configured gateway.
     *
     * @return array<string, mixed>
     */
    function createGatewayOrder(array $booking, float $amountInr): array
    {
        $gateway = activePaymentGateway();
        $amountPaise = (int) round($amountInr * 100);

        if ($amountPaise <= 0) {
            throw new InvalidArgumentException('Payable amount must be greater than zero.');
        }

        if ($gateway === 'mock') {
            if (APP_ENV !== 'local') {
                throw new RuntimeException('Mock payment gateway is disabled outside local environment.');
            }
            $orderId = 'order_mock_' . bin2hex(random_bytes(8));
            return [
                'gateway'          => 'razorpay', // Stored under enum('razorpay','stripe',...) in payments
                'mode'             => 'mock',
                'gateway_order_id' => $orderId,
                'amount_paise'     => $amountPaise,
                'amount_inr'       => $amountInr,
                'currency'         => 'INR',
                'key_id'           => 'mock_local_key',
            ];
        }

        if ($gateway === 'razorpay') {
            $keyId = (string) env('RAZORPAY_KEY_ID', '');
            $keySecret = (string) env('RAZORPAY_KEY_SECRET', '');
            if ($keyId === '' || $keySecret === '') {
                throw new RuntimeException('Razorpay credentials are not configured.');
            }

            $payload = json_encode([
                'amount'          => $amountPaise,
                'currency'        => 'INR',
                'receipt'         => $booking['booking_code'],
                'payment_capture' => 1,
                'notes'           => [
                    'booking_code' => $booking['booking_code'],
                    'booking_id'   => (string) $booking['id'],
                ],
            ], JSON_THROW_ON_ERROR);

            $ch = curl_init('https://api.razorpay.com/v1/orders');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERPWD        => $keyId . ':' . $keySecret,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            ]);

            $resp = curl_exec($ch);
            $err = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resp === false || $err !== '') {
                throw new RuntimeException('Razorpay API connection failed: ' . $err);
            }

            $decoded = json_decode($resp, true);
            if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['id'])) {
                throw new RuntimeException('Razorpay order error: ' . ($decoded['error']['description'] ?? 'Unknown error'));
            }

            return [
                'gateway'          => 'razorpay',
                'mode'             => 'razorpay',
                'gateway_order_id' => $decoded['id'],
                'amount_paise'     => $amountPaise,
                'amount_inr'       => $amountInr,
                'currency'         => 'INR',
                'key_id'           => $keyId,
            ];
        }

        // Stripe Checkout Session (supports UPI/Cards in INR)
        $stripeSecret = (string) env('STRIPE_SECRET_KEY', '');
        if ($stripeSecret === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        $successUrl = APP_URL . '/confirmation.php?code=' . rawurlencode($booking['booking_code']) . '&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = APP_URL . '/checkout.php?code=' . rawurlencode($booking['booking_code']) . '&cancelled=1';

        $postFields = http_build_query([
            'mode'                                   => 'payment',
            'success_url'                            => $successUrl,
            'cancel_url'                             => $cancelUrl,
            'client_reference_id'                    => $booking['booking_code'],
            'line_items[0][price_data][currency]'    => 'inr',
            'line_items[0][price_data][unit_amount]' => $amountPaise,
            'line_items[0][price_data][product_data][name]' => APP_NAME . ' Booking ' . $booking['booking_code'],
            'line_items[0][quantity]'                => 1,
            'metadata[booking_code]'                 => $booking['booking_code'],
            'metadata[booking_id]'                   => (string) $booking['id'],
        ]);

        $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERPWD        => $stripeSecret . ':',
        ]);

        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $err !== '') {
            throw new RuntimeException('Stripe API connection failed: ' . $err);
        }

        $decoded = json_decode($resp, true);
        if ($httpCode < 200 || $httpCode >= 300 || empty($decoded['id'])) {
            throw new RuntimeException('Stripe session error: ' . ($decoded['error']['message'] ?? 'Unknown error'));
        }

        return [
            'gateway'          => 'stripe',
            'mode'             => 'stripe',
            'gateway_order_id' => $decoded['id'],
            'checkout_url'     => $decoded['url'] ?? null,
            'amount_paise'     => $amountPaise,
            'amount_inr'       => $amountInr,
            'currency'         => 'INR',
        ];
    }
}

if (!function_exists('verifyGatewayPaymentSignature')) {
    function verifyGatewayPaymentSignature(string $gateway, string $orderId, string $paymentId, string $signature): bool
    {
        if ($gateway === 'mock') {
            if (APP_ENV !== 'local') {
                return false;
            }
            $secret = APP_KEY !== '' ? APP_KEY : 'mahix_local_mock_secret';
            $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
            return hash_equals($expected, $signature);
        }

        if ($gateway === 'razorpay') {
            $secret = (string) env('RAZORPAY_KEY_SECRET', '');
            if ($secret === '') {
                return false;
            }
            $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
            return hash_equals($expected, $signature);
        }

        return false;
    }
}

if (!function_exists('verifyWebhookSignature')) {
    function verifyWebhookSignature(string $gateway, string $rawBody, array $headers): bool
    {
        if ($gateway === 'razorpay') {
            $secret = (string) env('RAZORPAY_WEBHOOK_SECRET', '');
            $sig = $headers['x-razorpay-signature'] ?? '';
            if ($secret === '' || $sig === '') {
                return false;
            }
            $expected = hash_hmac('sha256', $rawBody, $secret);
            return hash_equals($expected, $sig);
        }

        if ($gateway === 'stripe') {
            $secret = (string) env('STRIPE_WEBHOOK_SECRET', '');
            $sigHeader = $headers['stripe-signature'] ?? '';
            if ($secret === '' || $sigHeader === '') {
                return false;
            }

            $parts = [];
            foreach (explode(',', $sigHeader) as $item) {
                $kv = explode('=', trim($item), 2);
                if (count($kv) === 2) {
                    $parts[$kv[0]] = $kv[1];
                }
            }
            if (empty($parts['t']) || empty($parts['v1'])) {
                return false;
            }
            // Reject stale timestamps (> 5 minutes)
            if (abs(time() - (int) $parts['t']) > 300) {
                return false;
            }
            $signedPayload = $parts['t'] . '.' . $rawBody;
            $expected = hash_hmac('sha256', $signedPayload, $secret);
            return hash_equals($expected, $parts['v1']);
        }

        return false;
    }
}

if (!function_exists('confirmBookingAfterVerifiedPayment')) {
    /**
     * Idempotent payment confirmation: marks payment captured, confirms booking,
     * increments coupon usage, assigns GST invoice number, and sends confirmation alerts.
     *
     * @return array{booking: array<string, mixed>, already_confirmed: bool}
     */
    function confirmBookingAfterVerifiedPayment(
        string $gatewayOrderId,
        string $gatewayPaymentId,
        string $signature,
        ?string $method = null,
        ?string $webhookEventId = null,
        ?array $rawPayload = null
    ): array {
        $pdo = getDB();
        $nowUtc = utcNow();

        $pdo->beginTransaction();
        try {
            // If webhook_event_id already processed, exit idempotently
            if ($webhookEventId !== null) {
                $dupEvtStmt = $pdo->prepare('SELECT booking_id FROM payments WHERE webhook_event_id = :wid LIMIT 1');
                $dupEvtStmt->execute([':wid' => $webhookEventId]);
                $dupRow = $dupEvtStmt->fetch();
                if ($dupRow) {
                    $bStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :bid LIMIT 1');
                    $bStmt->execute([':bid' => (int) $dupRow['booking_id']]);
                    $bRow = $bStmt->fetch();
                    $pdo->commit();
                    return ['booking' => $bRow ?: [], 'already_confirmed' => true];
                }
            }

            $payStmt = $pdo->prepare(
                'SELECT * FROM payments WHERE gateway_order_id = :oid LIMIT 1 FOR UPDATE'
            );
            $payStmt->execute([':oid' => $gatewayOrderId]);
            $payment = $payStmt->fetch();

            if (!$payment) {
                throw new RuntimeException('Payment order record not found.');
            }

            $bookStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :bid LIMIT 1 FOR UPDATE');
            $bookStmt->execute([':bid' => (int) $payment['booking_id']]);
            $booking = $bookStmt->fetch();
            if (!$booking) {
                throw new RuntimeException('Associated booking not found.');
            }

            // Idempotency check if payment already captured & booking already confirmed
            if ($payment['status'] === 'captured' && in_array($booking['status'], [BOOKING_CONFIRMED, BOOKING_CHECKED_IN, BOOKING_COMPLETED], true)) {
                if ($webhookEventId !== null && empty($payment['webhook_event_id'])) {
                    $updEvt = $pdo->prepare('UPDATE payments SET webhook_event_id = :wid WHERE id = :pid');
                    $updEvt->execute([':wid' => $webhookEventId, ':pid' => (int) $payment['id']]);
                }
                $pdo->commit();
                return ['booking' => $booking, 'already_confirmed' => true];
            }

            if (in_array($booking['status'], [BOOKING_CANCELLED], true)) {
                throw new RuntimeException('Booking was cancelled prior to payment verification.');
            }

            // If hold expired before verification, confirm ONLY if slots are still free; otherwise flag conflict
            if ($booking['status'] === BOOKING_EXPIRED || ($booking['status'] === BOOKING_PENDING && $booking['hold_expires_at_utc'] !== null && $booking['hold_expires_at_utc'] <= $nowUtc)) {
                $itemStmt = $pdo->prepare('SELECT pitch_id, start_utc, end_utc FROM booking_items WHERE booking_id = :bid');
                $itemStmt->execute([':bid' => (int) $booking['id']]);
                $items = $itemStmt->fetchAll();

                foreach ($items as $it) {
                    $conflictCheck = $pdo->prepare(
                        "SELECT bi.id
                         FROM booking_items bi
                         INNER JOIN bookings b ON b.id = bi.booking_id
                         INNER JOIN pitches p_target ON p_target.id = :target_pid
                         INNER JOIN pitches p_busy ON p_busy.id = bi.pitch_id
                         WHERE b.id <> :self_bid
                           AND (
                               p_busy.id = p_target.id
                               OR p_busy.parent_pitch_id = p_target.id
                               OR p_busy.id = p_target.parent_pitch_id
                           )
                           AND bi.start_utc < :end_utc
                           AND bi.end_utc > :start_utc
                           AND (b.status IN ('confirmed', 'checked_in', 'completed') OR (b.status = 'pending' AND b.hold_expires_at_utc > :now_utc))
                         LIMIT 1"
                    );
                    $conflictCheck->execute([
                        ':target_pid' => (int) $it['pitch_id'],
                        ':self_bid'   => (int) $booking['id'],
                        ':end_utc'    => $it['end_utc'],
                        ':start_utc'  => $it['start_utc'],
                        ':now_utc'    => $nowUtc,
                    ]);
                    if ($conflictCheck->fetch()) {
                        throw new DomainException('Slot hold expired and was taken by another booking before payment completed. Manual refund required.');
                    }
                }
            }

            // Update payment as captured
            $updPay = $pdo->prepare(
                'UPDATE payments
                 SET gateway_payment_id = :gpid,
                     gateway_signature = :gsig,
                     webhook_event_id = COALESCE(webhook_event_id, :wid),
                     status = :status,
                     method = COALESCE(:method, method),
                     raw_payload_json = COALESCE(:raw_json, raw_payload_json),
                     verified_at_utc = :verified_at
                 WHERE id = :pid'
            );
            $updPay->execute([
                ':gpid'        => $gatewayPaymentId,
                ':gsig'        => $signature !== '' ? $signature : null,
                ':wid'         => $webhookEventId,
                ':status'      => 'captured',
                ':method'      => $method,
                ':raw_json'    => $rawPayload !== null ? json_encode($rawPayload, JSON_UNESCAPED_UNICODE) : null,
                ':verified_at' => $nowUtc,
                ':pid'         => (int) $payment['id'],
            ]);

            $newAmountPaid = round((float) $booking['amount_paid'] + (float) $payment['amount'], 2);
            $newBalanceDue = round(max(0.0, (float) $booking['total_amount'] - $newAmountPaid), 2);
            $invoiceNumber = $booking['invoice_number'] ?: sprintf('INV-MHX-%s-%05d', gmdate('Y'), (int) $booking['id']);

            $updBooking = $pdo->prepare(
                'UPDATE bookings
                 SET status = :status,
                     hold_expires_at_utc = NULL,
                     amount_paid = :paid,
                     balance_due = :bal,
                     invoice_number = :inv
                 WHERE id = :bid'
            );
            $updBooking->execute([
                ':status' => BOOKING_CONFIRMED,
                ':paid'   => $newAmountPaid,
                ':bal'    => $newBalanceDue,
                ':inv'    => $invoiceNumber,
                ':bid'    => (int) $booking['id'],
            ]);

            if (!empty($booking['coupon_id'])) {
                $updCoupon = $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE id = :cid');
                $updCoupon->execute([':cid' => (int) $booking['coupon_id']]);
            }

            $freshStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = :bid LIMIT 1');
            $freshStmt->execute([':bid' => (int) $booking['id']]);
            $confirmedBooking = $freshStmt->fetch();

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        recordAuditLog(
            $confirmedBooking['user_id'] ? (int) $confirmedBooking['user_id'] : null,
            'customer',
            'booking.confirmed',
            'bookings',
            (int) $confirmedBooking['id'],
            null,
            [
                'booking_code'       => $confirmedBooking['booking_code'],
                'invoice_number'     => $confirmedBooking['invoice_number'],
                'gateway_payment_id' => $gatewayPaymentId,
                'amount_paid'        => $confirmedBooking['amount_paid'],
            ]
        );

        dispatchBookingConfirmationAlerts((int) $confirmedBooking['id']);

        return ['booking' => $confirmedBooking, 'already_confirmed' => false];
    }
}

if (!function_exists('createGatewayRefund')) {
    /**
     * Initiate a refund via Razorpay / Stripe / local mock driver.
     *
     * @return array{ok: bool, gateway_refund_id: ?string, status: string, raw: array<string, mixed>, error: ?string}
     */
    function createGatewayRefund(string $gateway, ?string $gatewayPaymentId, float $amountInr, string $reason): array
    {
        $amountPaise = (int) round($amountInr * 100);
        if ($amountPaise <= 0 || empty($gatewayPaymentId)) {
            return [
                'ok'                => false,
                'gateway_refund_id' => null,
                'status'            => 'failed',
                'raw'               => [],
                'error'             => 'Invalid refund amount or missing gateway payment ID.',
            ];
        }

        if (APP_ENV === 'local' && str_starts_with($gatewayPaymentId, 'pay_mock_')) {
            return [
                'ok'                => true,
                'gateway_refund_id' => 'rfnd_mock_' . bin2hex(random_bytes(6)),
                'status'            => 'processed',
                'raw'               => ['mock' => true, 'amount_paise' => $amountPaise, 'reason' => $reason],
                'error'             => null,
            ];
        }

        if ($gateway === 'razorpay') {
            $keyId = (string) env('RAZORPAY_KEY_ID', '');
            $keySecret = (string) env('RAZORPAY_KEY_SECRET', '');
            if ($keyId === '' || $keySecret === '') {
                return ['ok' => false, 'gateway_refund_id' => null, 'status' => 'failed', 'raw' => [], 'error' => 'Razorpay keys missing.'];
            }

            $url = sprintf('https://api.razorpay.com/v1/payments/%s/refund', rawurlencode($gatewayPaymentId));
            $payload = json_encode(['amount' => $amountPaise, 'notes' => ['reason' => $reason]], JSON_THROW_ON_ERROR);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERPWD        => $keyId . ':' . $keySecret,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            ]);
            $resp = curl_exec($ch);
            $err = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $decoded = is_string($resp) ? (json_decode($resp, true) ?: []) : [];
            if ($resp === false || $err !== '' || $httpCode < 200 || $httpCode >= 300 || empty($decoded['id'])) {
                return [
                    'ok'                => false,
                    'gateway_refund_id' => null,
                    'status'            => 'failed',
                    'raw'               => $decoded,
                    'error'             => $err !== '' ? $err : ($decoded['error']['description'] ?? 'Razorpay refund failed.'),
                ];
            }

            return [
                'ok'                => true,
                'gateway_refund_id' => (string) $decoded['id'],
                'status'            => ($decoded['status'] ?? '') === 'processed' ? 'processed' : 'initiated',
                'raw'               => $decoded,
                'error'             => null,
            ];
        }

        if ($gateway === 'stripe') {
            $stripeSecret = (string) env('STRIPE_SECRET_KEY', '');
            if ($stripeSecret === '') {
                return ['ok' => false, 'gateway_refund_id' => null, 'status' => 'failed', 'raw' => [], 'error' => 'Stripe secret missing.'];
            }

            $ch = curl_init('https://api.stripe.com/v1/refunds');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query([
                    'payment_intent' => $gatewayPaymentId,
                    'amount'         => $amountPaise,
                ]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERPWD        => $stripeSecret . ':',
            ]);
            $resp = curl_exec($ch);
            $err = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $decoded = is_string($resp) ? (json_decode($resp, true) ?: []) : [];
            if ($resp === false || $err !== '' || $httpCode < 200 || $httpCode >= 300 || empty($decoded['id'])) {
                return [
                    'ok'                => false,
                    'gateway_refund_id' => null,
                    'status'            => 'failed',
                    'raw'               => $decoded,
                    'error'             => $err !== '' ? $err : ($decoded['error']['message'] ?? 'Stripe refund failed.'),
                ];
            }

            return [
                'ok'                => true,
                'gateway_refund_id' => (string) $decoded['id'],
                'status'            => ($decoded['status'] ?? '') === 'succeeded' ? 'processed' : 'initiated',
                'raw'               => $decoded,
                'error'             => null,
            ];
        }

        return ['ok' => false, 'gateway_refund_id' => null, 'status' => 'failed', 'raw' => [], 'error' => 'Unsupported refund gateway.'];
    }
}

if (!function_exists('dispatchBookingConfirmationAlerts')) {
    function dispatchBookingConfirmationAlerts(int $bookingId): void
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT b.*, t.name AS turf_name, t.area, t.city, t.timezone
             FROM bookings b
             INNER JOIN turfs t ON t.id = b.turf_id
             WHERE b.id = :bid
             LIMIT 1'
        );
        $stmt->execute([':bid' => $bookingId]);
        $b = $stmt->fetch();
        if (!$b) {
            return;
        }

        $localStart = utcToTurfLocal((string) $b['start_utc'], (string) $b['timezone'], 'd M Y, h:i A');
        $localEnd = utcToTurfLocal((string) $b['end_utc'], (string) $b['timezone'], 'h:i A');

        if (!empty($b['customer_email'])) {
            $subj = sprintf('Booking Confirmed: %s (%s)', $b['booking_code'], $b['turf_name']);
            $html = sprintf(
                '<h2>Booking Confirmed!</h2><p>Hi %s,</p><p>Your slot at <strong>%s</strong> (%s, %s) is confirmed.</p><ul><li><strong>Booking ID:</strong> %s</li><li><strong>When:</strong> %s - %s</li><li><strong>Paid:</strong> Rs %s</li><li><strong>Balance at venue:</strong> Rs %s</li><li><strong>Invoice:</strong> %s</li></ul>',
                e($b['customer_name']),
                e($b['turf_name']),
                e($b['area']),
                e($b['city']),
                e($b['booking_code']),
                e($localStart),
                e($localEnd),
                number_format((float) $b['amount_paid'], 2),
                number_format((float) $b['balance_due'], 2),
                e($b['invoice_number'])
            );
            sendEmailNotification(
                (string) $b['customer_email'],
                $subj,
                $html,
                '',
                $b['user_id'] ? (int) $b['user_id'] : null,
                $bookingId,
                'booking_confirmed'
            );
        }

        if (!empty($b['customer_phone'])) {
            $smsText = sprintf(
                '%s Confirmed! ID: %s at %s on %s-%s. Paid Rs %s.',
                APP_NAME,
                $b['booking_code'],
                $b['turf_name'],
                $localStart,
                $localEnd,
                number_format((float) $b['amount_paid'], 0)
            );
            $provider = strtolower((string) env('SMS_PROVIDER', 'log'));
            $res = $provider === 'twilio'
                ? dispatchTwilioSms((string) $b['customer_phone'], $smsText)
                : ['sent' => true, 'provider' => 'log', 'message_id' => 'sms_conf_' . $bookingId, 'error' => null];
            if ($provider !== 'twilio') {
                error_log('[BOOKING CONFIRM SMS] To: ' . $b['customer_phone'] . ' | ' . $smsText);
            }
            logNotificationRow(
                $b['user_id'] ? (int) $b['user_id'] : null,
                $bookingId,
                'sms',
                (string) $b['customer_phone'],
                'booking_confirmed_sms',
                null,
                $smsText,
                $res
            );
        }
    }
}
