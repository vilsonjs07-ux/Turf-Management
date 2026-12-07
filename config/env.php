<?php
/**
 * Lightweight zero-dependency .env loader.
 *
 * Checks one level above the project root first (recommended for cPanel
 * shared hosting so secrets sit outside public_html), then falls back
 * to the project root (.env).
 */

declare(strict_types=1);

if (!function_exists('loadEnv')) {
    function loadEnv(?string $customPath = null): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }

        $rootDir = dirname(__DIR__);
        $candidates = $customPath !== null
            ? [$customPath]
            : [
                dirname($rootDir) . DIRECTORY_SEPARATOR . '.env',
                $rootDir . DIRECTORY_SEPARATOR . '.env',
            ];

        $envFile = null;
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $envFile = $candidate;
                break;
            }
        }

        if ($envFile === null) {
            $loaded = true;
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            $loaded = true;
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = trim(substr($trimmed, 7));
            }

            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));

            if ($key === '') {
                continue;
            }

            // Strip matching surrounding quotes ("..." or '...')
            $len = strlen($val);
            if ($len >= 2) {
                $first = $val[0];
                $last = $val[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $val = substr($val, 1, -1);
                } else {
                    // Strip inline comments on unquoted values
                    $commentPos = strpos($val, ' #');
                    if ($commentPos !== false) {
                        $val = trim(substr($val, 0, $commentPos));
                    }
                }
            }

            // Do not overwrite already-set server environment variables
            if (array_key_exists($key, $_ENV) || getenv($key) !== false) {
                continue;
            }

            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
            putenv($key . '=' . $val);
        }

        $loaded = true;
    }
}

if (!function_exists('env')) {
    /**
     * Retrieve an environment variable with type-safe defaults.
     */
    function env(string $key, mixed $default = null): mixed
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }

        if (is_string($val)) {
            $lower = strtolower($val);
            if ($lower === 'true' || $lower === '(true)') {
                return true;
            }
            if ($lower === 'false' || $lower === '(false)') {
                return false;
            }
            if ($lower === 'null' || $lower === '(null)') {
                return null;
            }
        }

        return $val;
    }
}
