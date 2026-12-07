<?php
/**
 * POST /api/auth/language.php
 * Updates active session locale (and logged-in user's preferred_language).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/i18n.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$locale = trim((string) ($input['locale'] ?? 'en'));
$supported = array_keys(supportedLocales());

if (!in_array($locale, $supported, true)) {
    jsonError('Unsupported language.', 422);
}

ensureSessionStarted();
$_SESSION['locale'] = $locale;

$user = currentUser();
if ($user !== null) {
    $pdo = getDB();
    $stmt = $pdo->prepare('UPDATE users SET preferred_language = :lang WHERE id = :id');
    $stmt->execute([
        ':lang' => $locale,
        ':id'   => $user['id'],
    ]);
}

jsonSuccess([
    'locale' => $locale,
]);
