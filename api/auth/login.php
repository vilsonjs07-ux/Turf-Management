<?php
/**
 * POST /api/auth/login.php
 * Email + password login for Turf Owners, Ground Staff, and Super Admins
 * (and customers who have configured a password).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/rate_limit.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$email = strtolower(trim((string) ($input['email'] ?? '')));
$password = (string) ($input['password'] ?? '');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Please enter a valid email address.', 422);
}

if ($password === '') {
    jsonError('Please enter your password.', 422);
}

$ip = getClientIp();
$ipLimit = checkRateLimit('login_ip:' . $ip, 15, 900, 900);
if (!$ipLimit['allowed']) {
    jsonError(
        sprintf('Too many login attempts. Try again in %d minutes.', (int) ceil($ipLimit['retry_after_seconds'] / 60)),
        429,
        ['retry_after_seconds' => $ipLimit['retry_after_seconds']]
    );
}

$emailLimit = checkRateLimit('login_email:' . $email, 5, 900, 900);
if (!$emailLimit['allowed']) {
    jsonError(
        sprintf('Account temporarily locked due to repeated failures. Try again in %d minutes.', (int) ceil($emailLimit['retry_after_seconds'] / 60)),
        429,
        ['retry_after_seconds' => $emailLimit['retry_after_seconds']]
    );
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user || empty($user['password_hash']) || !password_verify($password, (string) $user['password_hash'])) {
    recordAuditLog(null, null, 'auth.login_failed', 'users', $user ? (int) $user['id'] : null, null, ['email' => $email]);
    jsonError('Invalid email or password.', 401);
}

if ($user['status'] !== 'active') {
    jsonError('Your account is currently ' . $user['status'] . '. Please contact support.', 403);
}

// Rehash transparently if PHP upgrades its default bcrypt/argon cost
if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
    $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
    $rehashStmt->execute([
        ':hash' => password_hash($password, PASSWORD_DEFAULT),
        ':id'   => (int) $user['id'],
    ]);
}

$updLogin = $pdo->prepare('UPDATE users SET last_login_at_utc = :now WHERE id = :id');
$updLogin->execute([':now' => utcNow(), ':id' => (int) $user['id']]);

clearRateLimit('login_email:' . $email);

loginUserSession($user);
$freshUser = currentUser();

recordAuditLog(
    (int) $user['id'],
    (string) $user['role'],
    'auth.password_login',
    'users',
    (int) $user['id']
);

jsonSuccess([
    'user'       => $freshUser,
    'csrf_token' => csrfToken(),
    'redirect'   => redirectPathForRole((string) $user['role']),
]);
