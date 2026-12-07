<?php
/**
 * Authentication, Session Management & Role-Based Access Control (RBAC).
 */

declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

if (!function_exists('loginUserSession')) {
    /**
     * Establish an authenticated session for a user with session ID regeneration
     * and CSRF token rotation to prevent session fixation.
     */
    function loginUserSession(array $user): void
    {
        ensureSessionStarted();
        session_regenerate_id(true);
        rotateCsrfToken();

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_role'] = (string) $user['role'];
        $_SESSION['_last_activity'] = time();
        $_SESSION['_auth_time'] = time();
    }
}

if (!function_exists('logoutSession')) {
    function logoutSession(): void
    {
        ensureSessionStarted();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'],
                    'domain'   => $params['domain'],
                    'secure'   => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }
}

if (!function_exists('currentUser')) {
    /**
     * Return the currently authenticated active user row (safe public fields) or null.
     * Re-validates against DB so suspended/deleted accounts lose access immediately.
     */
    function currentUser(): ?array
    {
        static $cachedUser = false;
        if ($cachedUser !== false) {
            return $cachedUser;
        }

        ensureSessionStarted();
        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) && !ctype_digit((string) $userId)) {
            $cachedUser = null;
            return null;
        }

        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, role, full_name, phone, email, preferred_language,
                    notification_prefs_json, is_phone_verified, is_email_verified,
                    is_minor, status, last_login_at_utc, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $userId]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            $_SESSION = [];
            $cachedUser = null;
            return null;
        }

        $user['id'] = (int) $user['id'];
        $user['is_phone_verified'] = (bool) $user['is_phone_verified'];
        $user['is_email_verified'] = (bool) $user['is_email_verified'];
        $user['is_minor'] = (bool) $user['is_minor'];
        $user['notification_prefs'] = $user['notification_prefs_json']
            ? json_decode((string) $user['notification_prefs_json'], true)
            : ['email' => true, 'sms' => true, 'whatsapp' => false];
        unset($user['notification_prefs_json']);

        $_SESSION['user_role'] = $user['role'];
        $cachedUser = $user;
        return $cachedUser;
    }
}

if (!function_exists('hasRole')) {
    function hasRole(string|array $roles): bool
    {
        $user = currentUser();
        if (!$user) {
            return false;
        }
        $allowed = is_array($roles) ? $roles : [$roles];
        return in_array($user['role'], $allowed, true);
    }
}

if (!function_exists('redirectPathForRole')) {
    function redirectPathForRole(string $role): string
    {
        return match ($role) {
            ROLE_SUPER_ADMIN => appPath('admin/index.php'),
            ROLE_OWNER       => appPath('admin/index.php'),
            ROLE_STAFF       => appPath('admin/index.php'),
            default          => appPath('public/index.php'),
        };
    }
}

if (!function_exists('requireAuth')) {
    function requireAuth(?string $loginRedirect = null): array
    {
        $user = currentUser();
        if ($user) {
            return $user;
        }

        if (isApiRequest()) {
            jsonError('Authentication required.', 401);
        }

        $target = $loginRedirect ?? (str_contains($_SERVER['REQUEST_URI'] ?? '', '/admin/')
            ? appPath('admin/login.php')
            : appPath('public/login.php'));
        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('requireRole')) {
    /**
     * Enforce that the logged-in user holds one of the allowed roles.
     *
     * @param array<int, string> $allowedRoles
     */
    function requireRole(array $allowedRoles): array
    {
        $user = requireAuth();
        if (!in_array($user['role'], $allowedRoles, true)) {
            if (isApiRequest()) {
                jsonError('Forbidden: insufficient permissions.', 403);
            }
            http_response_code(403);
            $who = e((string) ($user['full_name'] ?: $user['email'] ?: $user['phone'] ?: 'User'));
            $roleLabel = e((string) $user['role']);
            $adminLoginUrl = e(appPath('admin/login.php'));
            $homeUrl = e(appPath('public/index.php'));
            $cssUrl = e(assetUrl('assets/css/app.css'));
            echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Forbidden | Playspots</title>
    <link rel="stylesheet" href="{$cssUrl}">
</head>
<body>
    <main class="auth-shell">
        <section class="auth-card">
            <h1 class="auth-title" style="margin-top:0;">403 Forbidden: You do not have permission to access this resource.</h1>
            <p class="auth-subtitle">You are currently signed in as <strong>{$who}</strong> (role: <code>{$roleLabel}</code>).</p>
            <div style="display:flex; flex-wrap:wrap; gap:0.75rem; margin-top:1.25rem;">
                <a href="{$adminLoginUrl}" class="btn btn-primary">Owner / Admin Sign In</a>
                <a href="{$homeUrl}" class="btn btn-ghost">Back to Storefront</a>
            </div>
        </section>
    </main>
</body>
</html>
HTML;
            exit;
        }
        return $user;
    }
}

if (!function_exists('getStaffPermissions')) {
    /**
     * Load active staff permissions for a user on a given turf.
     *
     * @return array<string, bool>|null
     */
    function getStaffPermissions(int $userId, int $turfId): ?array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT permissions_json
             FROM staff
             WHERE user_id = :user_id AND turf_id = :turf_id AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':turf_id' => $turfId,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $perms = json_decode((string) $row['permissions_json'], true);
        return is_array($perms) ? $perms : [];
    }
}

if (!function_exists('requireTurfAccess')) {
    /**
     * Verify a user can manage a specific turf (super_admin, turf owner, or permitted staff).
     */
    function requireTurfAccess(int $turfId, ?string $requiredStaffPermission = null): array
    {
        $user = requireRole([ROLE_SUPER_ADMIN, ROLE_OWNER, ROLE_STAFF]);

        if ($user['role'] === ROLE_SUPER_ADMIN) {
            return $user;
        }

        $pdo = getDB();
        if ($user['role'] === ROLE_OWNER) {
            $stmt = $pdo->prepare('SELECT id FROM turfs WHERE id = :turf_id AND owner_id = :owner_id LIMIT 1');
            $stmt->execute([':turf_id' => $turfId, ':owner_id' => $user['id']]);
            if ($stmt->fetch()) {
                return $user;
            }
        }

        if ($user['role'] === ROLE_STAFF) {
            $perms = getStaffPermissions($user['id'], $turfId);
            if ($perms !== null) {
                if ($requiredStaffPermission === null || !empty($perms[$requiredStaffPermission])) {
                    $user['staff_permissions'] = $perms;
                    return $user;
                }
            }
        }

        if (isApiRequest()) {
            jsonError('Forbidden: you do not have access to this turf.', 403);
        }
        http_response_code(403);
        exit('403 Forbidden');
    }
}
