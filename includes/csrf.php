<?php
/**
 * CSRF Protection Helpers.
 *
 * Ensures every state-changing POST/PUT/PATCH/DELETE request carries a valid
 * per-session cryptographically random CSRF token.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('ensureSessionStarted')) {
    function ensureSessionStarted(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_SAPI === 'cli') {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        $cookieSecure = SESSION_SECURE && $isHttps;

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $cookieSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        // Enforce server-side idle timeout
        $now = time();
        if (isset($_SESSION['_last_activity']) && ($now - (int) $_SESSION['_last_activity']) > SESSION_LIFETIME) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last_activity'] = $now;
    }
}

if (!function_exists('csrfToken')) {
    function csrfToken(): string
    {
        ensureSessionStarted();
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('rotateCsrfToken')) {
    function rotateCsrfToken(): string
    {
        ensureSessionStarted();
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('csrfField')) {
    function csrfField(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(csrfToken()) . '">';
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $providedToken = null): bool
    {
        ensureSessionStarted();
        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        if ($providedToken === null) {
            $providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf_token'] ?? '');
            if ($providedToken === '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
                $raw = file_get_contents('php://input');
                if ($raw !== false && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded) && isset($decoded['_csrf_token']) && is_string($decoded['_csrf_token'])) {
                        $providedToken = $decoded['_csrf_token'];
                    }
                }
            }
        }

        if (!is_string($providedToken) || $providedToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $providedToken);
    }
}

if (!function_exists('requireCsrf')) {
    function requireCsrf(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        if (!verifyCsrfToken()) {
            if (isApiRequest()) {
                jsonError('Invalid or expired CSRF token. Please refresh and try again.', 403);
            }
            http_response_code(403);
            exit('403 Forbidden: Invalid CSRF token.');
        }
    }
}
