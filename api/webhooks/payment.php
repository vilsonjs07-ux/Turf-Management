<?php
/**
 * POST /api/webhooks/payment.php
 * Idempotent payment gateway webhook handler (Razorpay / Stripe).
 * Authenticated via gateway HMAC signature header (no browser session/CSRF).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/payment_gateway.php';

requireHttpMethod('POST');

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '') {
    jsonError('Empty webhook body.', 400);
}

$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $name = strtolower(str_replace('_', '-', substr($k, 5)));
        $headers[$name] = (string) $v;
    }
}

$gateway = isset($headers['x-razorpay-signature']) ? 'razorpay' : (isset($headers['stripe-signature']) ? 'stripe' : '');
if ($gateway === '' || !verifyWebhookSignature($gateway, $rawBody, $headers)) {
    error_log('[Webhook Auth Failed] Invalid or missing signature.');
    jsonError('Invalid webhook signature.', 401);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    jsonError('Invalid JSON payload.', 400);
}

try {
    if ($gateway === 'razorpay') {
        $eventName = (string) ($payload['event'] ?? '');
        $eventId = $headers['x-razorpay-event-id'] ?? ($eventName . '_' . hash('sha256', $rawBody));

        if (!in_array($eventName, ['payment.captured', 'order.paid'], true)) {
            jsonSuccess(['ignored' => true, 'event' => $eventName]);
        }

        $payEntity = $payload['payload']['payment']['entity'] ?? [];
        $orderId = (string) ($payEntity['order_id'] ?? '');
        $paymentId = (string) ($payEntity['id'] ?? '');
        $method = (string) ($payEntity['method'] ?? 'upi');

        if ($orderId === '' || $paymentId === '') {
            jsonError('Missing Razorpay order_id or payment_id.', 422);
        }

        $res = confirmBookingAfterVerifiedPayment($orderId, $paymentId, '', $method, $eventId, $payload);
        jsonSuccess([
            'processed'         => true,
            'booking_code'      => $res['booking']['booking_code'] ?? null,
            'already_confirmed' => $res['already_confirmed'],
        ]);
    }

    // Stripe webhook
    $eventId = (string) ($payload['id'] ?? '');
    $eventType = (string) ($payload['type'] ?? '');
    if ($eventType !== 'checkout.session.completed') {
        jsonSuccess(['ignored' => true, 'event' => $eventType]);
    }

    $sessionObj = $payload['data']['object'] ?? [];
    $orderId = (string) ($sessionObj['id'] ?? '');
    $paymentId = (string) ($sessionObj['payment_intent'] ?? $orderId);

    if ($orderId === '') {
        jsonError('Missing Stripe session ID.', 422);
    }

    $res = confirmBookingAfterVerifiedPayment($orderId, $paymentId, '', 'card_upi', $eventId, $payload);
    jsonSuccess([
        'processed'         => true,
        'booking_code'      => $res['booking']['booking_code'] ?? null,
        'already_confirmed' => $res['already_confirmed'],
    ]);
} catch (Throwable $e) {
    error_log('[Webhook Error] ' . $e->getMessage());
    jsonError($e->getMessage(), 500);
}
