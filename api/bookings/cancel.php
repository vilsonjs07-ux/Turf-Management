<?php
/**
 * POST /api/bookings/cancel.php
 * Customer booking cancellation with configurable policy refund calculation.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/cancellation.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();
$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$reason = trim((string) ($input['reason'] ?? 'Cancelled by player'));

if ($bookingCode === '') {
    jsonError('Booking code is required.', 422);
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, user_id FROM bookings WHERE booking_code = :code LIMIT 1');
$stmt->execute([':code' => $bookingCode]);
$row = $stmt->fetch();

if (!$row) {
    jsonError('Booking not found.', 404);
}
if ((int) $row['user_id'] !== $user['id']) {
    jsonError('Forbidden.', 403);
}

try {
    $res = cancelBookingAndRefund((int) $row['id'], $user, $reason !== '' ? $reason : 'Cancelled by player');
    jsonSuccess($res);
} catch (DomainException $e) {
    jsonError($e->getMessage(), 409);
} catch (InvalidArgumentException $e) {
    jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('[Customer Cancel Error] ' . $e->getMessage());
    jsonError('Could not cancel booking.', 500);
}
