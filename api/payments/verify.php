<?php
/**
 * POST /api/payments/verify.php
 * Server-side payment signature verification and booking confirmation.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/payment_gateway.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();

$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$gateway = strtolower(trim((string) ($input['gateway'] ?? activePaymentGateway())));
$orderId = trim((string) ($input['gateway_order_id'] ?? ''));
$paymentId = trim((string) ($input['gateway_payment_id'] ?? ''));
$signature = trim((string) ($input['gateway_signature'] ?? ''));
$method = trim((string) ($input['method'] ?? 'upi'));

if ($bookingCode === '' || $orderId === '' || $paymentId === '' || $signature === '') {
    jsonError('Incomplete payment verification parameters.', 422);
}

$pdo = getDB();
$ownStmt = $pdo->prepare(
    'SELECT b.id, b.user_id, p.id AS payment_row_id
     FROM bookings b
     INNER JOIN payments p ON p.booking_id = b.id
     WHERE b.booking_code = :code AND p.gateway_order_id = :oid
     LIMIT 1'
);
$ownStmt->execute([':code' => $bookingCode, ':oid' => $orderId]);
$row = $ownStmt->fetch();

if (!$row) {
    jsonError('Matching booking/payment order not found.', 404);
}
if ((int) $row['user_id'] !== $user['id']) {
    jsonError('Forbidden.', 403);
}

if (!verifyGatewayPaymentSignature($gateway, $orderId, $paymentId, $signature)) {
    $failStmt = $pdo->prepare("UPDATE payments SET status = 'failed' WHERE id = :pid AND status = 'created'");
    $failStmt->execute([':pid' => (int) $row['payment_row_id']]);
    recordAuditLog($user['id'], $user['role'], 'payment.signature_invalid', 'bookings', (int) $row['id']);
    jsonError('Payment signature verification failed.', 400);
}

try {
    $res = confirmBookingAfterVerifiedPayment(
        $orderId,
        $paymentId,
        $signature,
        $method !== '' ? $method : 'upi',
        null,
        ['verified_via' => 'checkout_callback', 'gateway' => $gateway]
    );

    jsonSuccess([
        'booking_code'      => $res['booking']['booking_code'],
        'status'            => $res['booking']['status'],
        'invoice_number'    => $res['booking']['invoice_number'],
        'already_confirmed' => $res['already_confirmed'],
        'confirmation_url'  => './confirmation.php?code=' . rawurlencode((string) $res['booking']['booking_code']),
    ]);
} catch (DomainException $e) {
    jsonError($e->getMessage(), 409);
} catch (Throwable $e) {
    error_log('[Verify Payment Error] ' . $e->getMessage());
    jsonError('Could not finalize booking confirmation.', 500);
}
