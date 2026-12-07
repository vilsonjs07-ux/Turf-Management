<?php
/**
 * POST /api/auth/profile.php
 * Updates customer name, email, language, and notification preferences.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();

$fullName = trim((string) ($input['full_name'] ?? ''));
$emailRaw = strtolower(trim((string) ($input['email'] ?? '')));
$lang = trim((string) ($input['preferred_language'] ?? 'en'));
$prefs = is_array($input['notification_prefs'] ?? null) ? $input['notification_prefs'] : [];

if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
    jsonError('Full name must be between 2 and 120 characters.', 422);
}

$email = null;
if ($emailRaw !== '') {
    if (!filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
        jsonError('Please enter a valid email address.', 422);
    }
    $email = $emailRaw;
}

if (!in_array($lang, ['en', APP_SECONDARY_LOCALE ?: 'ta'], true)) {
    $lang = 'en';
}

$cleanPrefs = [
    'email'    => (bool) ($prefs['email'] ?? true),
    'sms'      => (bool) ($prefs['sms'] ?? true),
    'whatsapp' => (bool) ($prefs['whatsapp'] ?? false),
];

$pdo = getDB();
if ($email !== null) {
    $dupStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1');
    $dupStmt->execute([':email' => $email, ':id' => $user['id']]);
    if ($dupStmt->fetch()) {
        jsonError('This email address is already linked to another account.', 409);
    }
}

$upd = $pdo->prepare(
    'UPDATE users
     SET full_name = :name,
         email = :email,
         preferred_language = :lang,
         notification_prefs_json = :prefs
     WHERE id = :id'
);
$upd->execute([
    ':name'  => $fullName,
    ':email' => $email,
    ':lang'  => $lang,
    ':prefs' => json_encode($cleanPrefs),
    ':id'    => $user['id'],
]);

ensureSessionStarted();
$_SESSION['locale'] = $lang;

recordAuditLog($user['id'], $user['role'], 'profile.updated', 'users', $user['id']);

jsonSuccess([
    'message' => 'Profile and notification preferences saved.',
]);
