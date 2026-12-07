<?php
/**
 * POST /api/auth/request-otp.php
 * Sends a 6-digit phone OTP with DB-backed rate limiting.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rate_limit.php';
require_once __DIR__ . '/../../includes/sms.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$rawPhone = (string) ($input['phone'] ?? '');
$purpose = (string) ($input['purpose'] ?? 'login');

if (!in_array($purpose, ['login', 'register', 'verify_phone', 'booking_action'], true)) {
    jsonError('Invalid OTP purpose.', 422);
}

$phone = normalizeIndianPhone($rawPhone);
if ($phone === null) {
    jsonError('Please enter a valid 10-digit Indian mobile number.', 422);
}

$ip = getClientIp();

// Rate-limit by IP and by normalized phone number
$ipLimit = checkRateLimit('otp_req_ip:' . $ip, 10, 900, 900);
if (!$ipLimit['allowed']) {
    jsonError(
        sprintf('Too many OTP requests from this network. Try again in %d minutes.', (int) ceil($ipLimit['retry_after_seconds'] / 60)),
        429,
        ['retry_after_seconds' => $ipLimit['retry_after_seconds']]
    );
}

$phoneLimit = checkRateLimit('otp_req_phone:' . $phone, 3, 600, 900);
if (!$phoneLimit['allowed']) {
    jsonError(
        sprintf('Too many OTP requests for this number. Try again in %d minutes.', (int) ceil($phoneLimit['retry_after_seconds'] / 60)),
        429,
        ['retry_after_seconds' => $phoneLimit['retry_after_seconds']]
    );
}

$pdo = getDB();

// Check if an account already exists for this phone
$userStmt = $pdo->prepare('SELECT id, status FROM users WHERE phone = :phone LIMIT 1');
$userStmt->execute([':phone' => $phone]);
$existingUser = $userStmt->fetch();

if ($existingUser && in_array($existingUser['status'], ['suspended', 'deleted'], true)) {
    jsonError('This account is inactive. Please contact support.', 403);
}

$otpCode = (string) random_int(100000, 999999);
$otpHash = password_hash($otpCode, PASSWORD_DEFAULT);
$expiresAtUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->modify('+' . OTP_EXPIRY_MINUTES . ' minutes')
    ->format('Y-m-d H:i:s');

$pdo->beginTransaction();
try {
    // Invalidate any prior unconsumed OTPs for the same phone & purpose
    $invalidateStmt = $pdo->prepare(
        'UPDATE otp_codes
         SET consumed_at_utc = :now_utc
         WHERE phone = :phone AND purpose = :purpose AND consumed_at_utc IS NULL'
    );
    $invalidateStmt->execute([
        ':now_utc' => utcNow(),
        ':phone'   => $phone,
        ':purpose' => $purpose,
    ]);

    $insertStmt = $pdo->prepare(
        'INSERT INTO otp_codes (phone, purpose, otp_hash, attempts, max_attempts, expires_at_utc, ip_address)
         VALUES (:phone, :purpose, :otp_hash, 0, :max_attempts, :expires_at, :ip)'
    );
    $insertStmt->execute([
        ':phone'        => $phone,
        ':purpose'      => $purpose,
        ':otp_hash'     => $otpHash,
        ':max_attempts' => OTP_MAX_ATTEMPTS,
        ':expires_at'   => $expiresAtUtc,
        ':ip'           => $ip,
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Request OTP Error] ' . $e->getMessage());
    jsonError('Could not generate verification code. Please try again.', 500);
}

$smsResult = sendOtpSms($phone, $otpCode, $existingUser ? (int) $existingUser['id'] : null);
if (!$smsResult['sent']) {
    jsonError('Failed to send OTP SMS. Please try again shortly.', 502);
}

$responseData = [
    'phone'              => $phone,
    'is_existing_user'   => (bool) $existingUser,
    'expires_in_seconds' => OTP_EXPIRY_MINUTES * 60,
    'message'            => 'Verification code sent to ' . $phone,
];

// Expose OTP in JSON strictly in local dev + log provider mode
if (APP_ENV === 'local' && APP_DEBUG && strtolower((string) env('SMS_PROVIDER', 'log')) === 'log') {
    $responseData['dev_otp'] = $otpCode;
}

jsonSuccess($responseData);
