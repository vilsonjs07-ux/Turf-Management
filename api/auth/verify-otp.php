<?php
/**
 * POST /api/auth/verify-otp.php
 * Verifies a 6-digit phone OTP, creates customer accounts on first login
 * (enforcing DPDP terms/waiver & under-18 guardian consent), and starts a session.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rate_limit.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$rawPhone = (string) ($input['phone'] ?? '');
$otpInput = trim((string) ($input['otp'] ?? ''));
$purpose = (string) ($input['purpose'] ?? 'login');

if (!in_array($purpose, ['login', 'register', 'verify_phone', 'booking_action'], true)) {
    jsonError('Invalid OTP purpose.', 422);
}

$phone = normalizeIndianPhone($rawPhone);
if ($phone === null) {
    jsonError('Invalid mobile number.', 422);
}

if (!preg_match('/^\d{6}$/', $otpInput)) {
    jsonError('Please enter the 6-digit verification code.', 422);
}

$ip = getClientIp();
$verifyLimit = checkRateLimit('otp_verify:' . $phone . ':' . $ip, 8, 900, 900);
if (!$verifyLimit['allowed']) {
    jsonError(
        sprintf('Too many failed verification attempts. Try again in %d minutes.', (int) ceil($verifyLimit['retry_after_seconds'] / 60)),
        429,
        ['retry_after_seconds' => $verifyLimit['retry_after_seconds']]
    );
}

$pdo = getDB();
$nowUtc = utcNow();

$pdo->beginTransaction();
try {
    $otpStmt = $pdo->prepare(
        'SELECT id, otp_hash, attempts, max_attempts, expires_at_utc
         FROM otp_codes
         WHERE phone = :phone AND purpose = :purpose AND consumed_at_utc IS NULL
         ORDER BY id DESC
         LIMIT 1
         FOR UPDATE'
    );
    $otpStmt->execute([
        ':phone'   => $phone,
        ':purpose' => $purpose,
    ]);
    $otpRow = $otpStmt->fetch();

    if (!$otpRow) {
        $pdo->rollBack();
        jsonError('No active OTP found. Please request a new code.', 400);
    }

    if ($otpRow['expires_at_utc'] < $nowUtc) {
        $expStmt = $pdo->prepare('UPDATE otp_codes SET consumed_at_utc = :now WHERE id = :id');
        $expStmt->execute([':now' => $nowUtc, ':id' => (int) $otpRow['id']]);
        $pdo->commit();
        jsonError('This OTP has expired. Please request a new code.', 400);
    }

    if ((int) $otpRow['attempts'] >= (int) $otpRow['max_attempts']) {
        $pdo->rollBack();
        jsonError('Maximum OTP attempts exceeded. Please request a new code.', 429);
    }

    if (!password_verify($otpInput, (string) $otpRow['otp_hash'])) {
        $incStmt = $pdo->prepare('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = :id');
        $incStmt->execute([':id' => (int) $otpRow['id']]);
        $pdo->commit();
        $remaining = max(0, (int) $otpRow['max_attempts'] - ((int) $otpRow['attempts'] + 1));
        jsonError(
            $remaining > 0
                ? sprintf('Incorrect OTP. %d attempt(s) remaining.', $remaining)
                : 'Incorrect OTP. Maximum attempts reached; please request a new code.',
            401
        );
    }

    // Consume the OTP immediately so it cannot be replayed
    $consumeStmt = $pdo->prepare('UPDATE otp_codes SET consumed_at_utc = :now WHERE id = :id');
    $consumeStmt->execute([':now' => $nowUtc, ':id' => (int) $otpRow['id']]);

    // Fetch or create user
    $userStmt = $pdo->prepare('SELECT * FROM users WHERE phone = :phone LIMIT 1 FOR UPDATE');
    $userStmt->execute([':phone' => $phone]);
    $user = $userStmt->fetch();

    if ($user) {
        if ($user['status'] !== 'active') {
            $pdo->rollBack();
            jsonError('Your account is currently ' . $user['status'] . '. Please contact support.', 403);
        }

        $updUser = $pdo->prepare(
            'UPDATE users SET is_phone_verified = 1, last_login_at_utc = :now WHERE id = :id'
        );
        $updUser->execute([':now' => $nowUtc, ':id' => (int) $user['id']]);
    } else {
        // Registration validation for first-time customer
        $fullName = trim((string) ($input['full_name'] ?? ''));
        $acceptTerms = filter_var($input['accept_terms'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $acceptWaiver = filter_var($input['accept_waiver'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isMinor = filter_var($input['is_minor'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $guardianName = trim((string) ($input['guardian_name'] ?? ''));
        $guardianPhone = normalizeIndianPhone((string) ($input['guardian_phone'] ?? ''));

        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
            $pdo->rollBack();
            jsonError('Please enter your full name (2-120 characters) to create your account.', 422);
        }

        if (!$acceptTerms || !$acceptWaiver) {
            $pdo->rollBack();
            jsonError('You must accept the Terms, Privacy Policy, and Injury Waiver to register.', 422);
        }

        if ($isMinor) {
            if (mb_strlen($guardianName) < 2) {
                $pdo->rollBack();
                jsonError('Guardian full name is required for players under 18.', 422);
            }
            if ($guardianPhone === null || $guardianPhone === $phone) {
                $pdo->rollBack();
                jsonError('A valid parent/guardian mobile number (different from player number) is required for under-18 players.', 422);
            }
        }

        $insUser = $pdo->prepare(
            'INSERT INTO users
             (role, full_name, phone, preferred_language, notification_prefs_json,
              is_phone_verified, is_minor, guardian_name, guardian_phone, guardian_consent_at_utc,
              terms_accepted_at_utc, privacy_accepted_at_utc, waiver_accepted_at_utc, status, last_login_at_utc)
             VALUES
             (:role, :full_name, :phone, :lang, :prefs,
              1, :is_minor, :guardian_name, :guardian_phone, :guardian_consent_at,
              :terms_at, :privacy_at, :waiver_at, :status, :login_at)'
        );
        $insUser->execute([
            ':role'                => ROLE_CUSTOMER,
            ':full_name'           => $fullName,
            ':phone'               => $phone,
            ':lang'                => 'en',
            ':prefs'               => json_encode(['email' => true, 'sms' => true, 'whatsapp' => false]),
            ':is_minor'            => $isMinor ? 1 : 0,
            ':guardian_name'       => $isMinor ? $guardianName : null,
            ':guardian_phone'      => $isMinor ? $guardianPhone : null,
            ':guardian_consent_at' => $isMinor ? $nowUtc : null,
            ':terms_at'            => $nowUtc,
            ':privacy_at'          => $nowUtc,
            ':waiver_at'           => $nowUtc,
            ':status'              => 'active',
            ':login_at'            => $nowUtc,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $fetchNew = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $fetchNew->execute([':id' => $newId]);
        $user = $fetchNew->fetch();
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Verify OTP Error] ' . $e->getMessage());
    jsonError('Verification failed. Please try again.', 500);
}

clearRateLimit('otp_verify:' . $phone . ':' . $ip);
clearRateLimit('otp_req_phone:' . $phone);

loginUserSession($user);
$freshUser = currentUser();

recordAuditLog(
    (int) $user['id'],
    (string) $user['role'],
    'auth.otp_login',
    'users',
    (int) $user['id']
);

jsonSuccess([
    'user'       => $freshUser,
    'csrf_token' => csrfToken(),
    'redirect'   => redirectPathForRole((string) $user['role']),
]);
