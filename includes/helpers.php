<?php
/**
 * Shared Application Helpers: JSON responses, escaping, UTC/local time,
 * phone normalization, input parsing, and audit logging.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (!function_exists('e')) {
    /**
     * HTML-escape any string safely for output.
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('isApiRequest')) {
    function isApiRequest(): bool
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        return str_contains($uri, '/api/')
            || str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    }
}

if (!function_exists('jsonResponse')) {
    /**
     * Emit standardized JSON API response: {success, data, error}.
     */
    function jsonResponse(bool $success, mixed $data = null, ?string $error = null, int $statusCode = 200): never
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode([
            'success' => $success,
            'data'    => $data,
            'error'   => $error,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('jsonSuccess')) {
    function jsonSuccess(mixed $data = null, int $statusCode = 200): never
    {
        jsonResponse(true, $data, null, $statusCode);
    }
}

if (!function_exists('jsonError')) {
    function jsonError(string $message, int $statusCode = 400, mixed $data = null): never
    {
        jsonResponse(false, $data, $message, $statusCode);
    }
}

if (!function_exists('getJsonInput')) {
    /**
     * Read JSON body or fallback to $_POST cleanly.
     *
     * @return array<string, mixed>
     */
    function getJsonInput(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            if ($raw === false || trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                jsonError('Invalid JSON request payload.', 400);
            }
            return $decoded;
        }

        return $_POST;
    }
}

if (!function_exists('requireHttpMethod')) {
    function requireHttpMethod(string ...$allowedMethods): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $allowed = array_map('strtoupper', $allowedMethods);
        if (!in_array($method, $allowed, true)) {
            if (isApiRequest()) {
                jsonError('Method not allowed.', 405);
            }
            http_response_code(405);
            exit('Method Not Allowed');
        }
    }
}

if (!function_exists('basePath')) {
    /**
     * Resolve the installation base URL path (e.g. "/turf" on XAMPP or "" on domain root).
     */
    function basePath(): string
    {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        foreach (['/api/', '/public/', '/admin/', '/cron/'] as $marker) {
            $pos = strpos($script, $marker);
            if ($pos !== false) {
                return substr($script, 0, $pos);
            }
        }
        return '';
    }
}

if (!function_exists('appPath')) {
    function appPath(string $relativePath): string
    {
        return basePath() . '/' . ltrim($relativePath, '/');
    }
}

if (!function_exists('assetUrl')) {
    /**
     * Resolve public asset URL: switches to .min.css / .min.js in production
     * and appends a filemtime query parameter for safe long-lived browser caching.
     */
    function assetUrl(string $publicRelativePath, string $prefix = './'): string
    {
        $clean = ltrim($publicRelativePath, '/');
        if (APP_ENV === 'production') {
            $minCandidate = preg_replace('/\.(css|js)$/', '.min.$1', $clean);
            if ($minCandidate !== null && $minCandidate !== $clean) {
                $absMin = PUBLIC_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $minCandidate);
                if (is_file($absMin)) {
                    $clean = $minCandidate;
                }
            }
        }

        $absFile = PUBLIC_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $ver = is_file($absFile) ? (string) filemtime($absFile) : '1';
        return appPath('public/' . $clean) . '?v=' . $ver;
    }
}

if (!function_exists('versionedMediaPath')) {
    /**
     * Append a ?v=<filemtime> cache-buster to a relative turf media path
     * (either uploads/... under ROOT_PATH or assets/... under PUBLIC_PATH).
     */
    function versionedMediaPath(string $relativePath): string
    {
        $clean = ltrim($relativePath, '/');
        if ($clean === '' || str_contains($clean, '?')) {
            return $clean;
        }
        $baseDir = str_starts_with($clean, 'uploads/') ? ROOT_PATH : PUBLIC_PATH;
        $absFile = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $ver = is_file($absFile) ? (string) filemtime($absFile) : '1';
        return $clean . '?v=' . $ver;
    }
}

if (!function_exists('getClientIp')) {
    /**
     * Resolve client IP safely (uses REMOTE_ADDR to prevent header spoofing).
     */
    function getClientIp(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }
}

if (!function_exists('normalizeIndianPhone')) {
    /**
     * Normalize Indian mobile numbers to E.164 (+91XXXXXXXXXX).
     * Returns null if invalid.
     */
    function normalizeIndianPhone(string $rawPhone): ?string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?? '';

        if (strlen($digits) === 10 && preg_match('/^[6-9]\d{9}$/', $digits)) {
            return '+91' . $digits;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0') && preg_match('/^0[6-9]\d{9}$/', $digits)) {
            return '+91' . substr($digits, 1);
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91') && preg_match('/^91[6-9]\d{9}$/', $digits)) {
            return '+' . $digits;
        }

        return null;
    }
}

if (!function_exists('utcNow')) {
    function utcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('utcToTurfLocal')) {
    function utcToTurfLocal(string $utcDateTime, string $timezone = APP_TIMEZONE, string $format = 'd M Y, h:i A'): string
    {
        $dt = new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone($timezone))->format($format);
    }
}

if (!function_exists('turfLocalToUtc')) {
    function turfLocalToUtc(string $localDateTime, string $timezone = APP_TIMEZONE): string
    {
        $dt = new DateTimeImmutable($localDateTime, new DateTimeZone($timezone));
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('recordAuditLog')) {
    /**
     * Write an immutable entry to audit_logs. Fails silently to error_log if logging fails
     * so secondary telemetry never breaks an already-committed operation unless inside a txn.
     */
    function recordAuditLog(
        ?int $actorUserId,
        ?string $actorRole,
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs
                 (actor_user_id, actor_role, action, entity_type, entity_id, old_values_json, new_values_json, ip_address, user_agent)
                 VALUES (:actor_id, :actor_role, :action, :entity_type, :entity_id, :old_json, :new_json, :ip, :ua)'
            );
            $stmt->execute([
                ':actor_id'    => $actorUserId,
                ':actor_role'  => $actorRole,
                ':action'      => substr($action, 0, 100),
                ':entity_type' => substr($entityType, 0, 60),
                ':entity_id'   => $entityId,
                ':old_json'    => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                ':new_json'    => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                ':ip'          => getClientIp(),
                ':ua'          => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        } catch (Throwable $e) {
            error_log('[AuditLog Error] ' . $e->getMessage());
        }
    }
}
