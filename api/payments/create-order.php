<?php
/**
 * POST /api/payments/create-order.php
 * Creates a server-side payment order for an active pending booking hold.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/payment_gateway.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();
$bookingCode = trim((string) ($input['booking_code'] ?? ''));

if ($bookingCode === '') {
    jsonError('Booking code is required.', 422);
}

$pdo = getDB();
$nowUtc = utcNow();

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        'SELECT b.*, t.gst_rate_pct, t.platform_commission_pct, t.advance_deposit_pct, t.name AS turf_name
         FROM bookings b
         INNER JOIN turfs t ON t.id = b.turf_id
         WHERE b.booking_code = :code
         LIMIT 1
         FOR UPDATE'
    );
    $stmt->execute([':code' => $bookingCode]);
    $booking = $stmt->fetch();

    if (!$booking) {
        throw new InvalidArgumentException('Booking not found.');
    }
    if ((int) $booking['user_id'] !== $user['id']) {
        throw new RuntimeException('Forbidden.');
    }
    if ($booking['status'] !== BOOKING_PENDING) {
        throw new DomainException('This booking is already ' . $booking['status'] . '.');
    }
    if ($booking['hold_expires_at_utc'] !== null && $booking['hold_expires_at_utc'] <= $nowUtc) {
        $exp = $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = :id");
        $exp->execute([':id' => (int) $booking['id']]);
        $pdo->commit();
        jsonError('Your 8-minute slot hold has expired. Please re-select your slots.', 409);
    }

    $totals = calculateOrderTotals(
        (float) $booking['subtotal_amount'],
        (float) $booking['discount_amount'],
        (float) $booking['gst_rate_pct'],
        (float) $booking['platform_commission_pct'],
        (string) $booking['payment_mode'],
        (float) $booking['advance_deposit_pct']
    );

    $amountDueNow = $totals['amount_due_now'];
    $paymentType = $booking['payment_mode'] === 'advance_deposit' ? 'advance' : 'full';

    $order = createGatewayOrder($booking, $amountDueNow);

    $insPay = $pdo->prepare(
        'INSERT INTO payments (
            booking_id, user_id, gateway, payment_type, gateway_order_id,
            amount, currency, status
         ) VALUES (
            :bid, :uid, :gw, :ptype, :oid,
            :amt, :curr, :status
         )'
    );
    $insPay->execute([
        ':bid'    => (int) $booking['id'],
        ':uid'    => $user['id'],
        ':gw'     => $order['gateway'],
        ':ptype'  => $paymentType,
        ':oid'    => $order['gateway_order_id'],
        ':amt'    => $amountDueNow,
        ':curr'   => 'INR',
        ':status' => 'created',
    ]);

    $pdo->commit();

    $response = [
        'order' => $order,
        'prefill' => [
            'name'    => $booking['customer_name'],
            'contact' => $booking['customer_phone'],
            'email'   => $booking['customer_email'] ?? '',
        ],
        'turf_name'    => $booking['turf_name'],
        'booking_code' => $booking['booking_code'],
    ];

    if ($order['mode'] === 'mock' && APP_ENV === 'local') {
        $mockPaymentId = 'pay_mock_' . bin2hex(random_bytes(6));
        $secret = APP_KEY !== '' ? APP_KEY : 'mahix_local_mock_secret';
        $response['mock_verify_payload'] = [
            'gateway'            => 'mock',
            'gateway_order_id'   => $order['gateway_order_id'],
            'gateway_payment_id' => $mockPaymentId,
            'gateway_signature'  => hash_hmac('sha256', $order['gateway_order_id'] . '|' . $mockPaymentId, $secret),
        ];
    }

    jsonSuccess($response);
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
    error_log('[Create Payment Order Error] ' . $e->getMessage());
    jsonError('Could not initialize payment order. Please try again.', 500);
}
