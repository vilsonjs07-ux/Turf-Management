<?php
/**
 * POST /api/bookings/hold.php
 * Creates an 8-minute pending booking hold using transactional SELECT ... FOR UPDATE
 * row locking to prevent double bookings across full/split pitches.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();

$turfId = isset($input['turf_id']) ? (int) $input['turf_id'] : 0;
$pitchId = isset($input['pitch_id']) ? (int) $input['pitch_id'] : 0;
$sportId = isset($input['sport_id']) && (int) $input['sport_id'] > 0 ? (int) $input['sport_id'] : null;
$slots = is_array($input['slots'] ?? null) ? $input['slots'] : [];
$paymentMode = (string) ($input['payment_mode'] ?? 'full_online');

if ($turfId <= 0 || $pitchId <= 0) {
    jsonError('Valid turf_id and pitch_id are required.', 422);
}

if (!in_array($paymentMode, ['full_online', 'advance_deposit'], true)) {
    jsonError('Online customers must choose full_online or advance_deposit.', 422);
}

try {
    $hold = createBookingHold(
        $user,
        $turfId,
        $pitchId,
        $sportId,
        $slots,
        $paymentMode,
        'online'
    );

    recordAuditLog(
        $user['id'],
        $user['role'],
        'booking.hold_created',
        'bookings',
        $hold['booking_id'],
        null,
        [
            'booking_code' => $hold['booking_code'],
            'pitch_id'     => $pitchId,
            'slots_count'  => $hold['items_count'],
            'total_amount' => $hold['totals']['total_amount'],
        ]
    );

    $hold['checkout_url'] = './checkout.php?code=' . rawurlencode($hold['booking_code']);
    jsonSuccess($hold, 201);
} catch (DomainException $e) {
    // Slot conflict / race condition prevented at DB level
    jsonError($e->getMessage(), 409);
} catch (InvalidArgumentException $e) {
    jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('[Create Hold Error] ' . $e->getMessage());
    jsonError('Could not reserve selected slots. Please try again.', 500);
}
