<?php
/**
 * GET /api/auth/csrf.php
 * Issues/returns the active session CSRF token for AJAX clients.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/csrf.php';

requireHttpMethod('GET');
jsonSuccess([
    'csrf_token' => csrfToken(),
]);
