<?php
/**
 * POST /api/auth/logout.php
 * Destroys the active authenticated session and rotates cookie state.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('POST');
requireCsrf();

$user = currentUser();
if ($user !== null) {
    recordAuditLog($user['id'], $user['role'], 'auth.logout', 'users', $user['id']);
}

logoutSession();

jsonSuccess([
    'logged_out' => true,
]);
