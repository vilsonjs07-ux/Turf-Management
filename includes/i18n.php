<?php
/**
 * Simple JSON-backed Translation Helper (English + Regional Locale).
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (!function_exists('supportedLocales')) {
    /**
     * @return array<string, string>
     */
    function supportedLocales(): array
    {
        $secondary = APP_SECONDARY_LOCALE ?: 'ta';
        $labels = [
            'en' => 'English',
            'ta' => 'தமிழ்',
        ];

        $result = ['en' => 'English'];
        if (isset($labels[$secondary])) {
            $result[$secondary] = $labels[$secondary];
        }
        return $result;
    }
}

if (!function_exists('currentLocale')) {
    function currentLocale(): string
    {
        ensureSessionStarted();
        $supported = array_keys(supportedLocales());

        if (isset($_GET['lang']) && is_string($_GET['lang']) && in_array($_GET['lang'], $supported, true)) {
            $_SESSION['locale'] = $_GET['lang'];
        }

        if (!empty($_SESSION['locale']) && in_array($_SESSION['locale'], $supported, true)) {
            return (string) $_SESSION['locale'];
        }

        $user = currentUser();
        if ($user && in_array($user['preferred_language'], $supported, true)) {
            $_SESSION['locale'] = $user['preferred_language'];
            return (string) $user['preferred_language'];
        }

        return 'en';
    }
}

if (!function_exists('loadTranslations')) {
    /**
     * @return array<string, string>
     */
    function loadTranslations(string $locale): array
    {
        static $cache = [];
        if (isset($cache[$locale])) {
            return $cache[$locale];
        }

        $enFile = LANG_PATH . DIRECTORY_SEPARATOR . 'en.json';
        $base = is_file($enFile) ? (json_decode((string) file_get_contents($enFile), true) ?: []) : [];

        if ($locale !== 'en') {
            $locFile = LANG_PATH . DIRECTORY_SEPARATOR . basename($locale) . '.json';
            if (is_file($locFile)) {
                $override = json_decode((string) file_get_contents($locFile), true) ?: [];
                $base = array_merge($base, $override);
            }
        }

        $cache[$locale] = $base;
        return $base;
    }
}

if (!function_exists('t')) {
    function t(string $key, ?string $fallback = null): string
    {
        $dict = loadTranslations(currentLocale());
        return $dict[$key] ?? ($fallback ?? $key);
    }
}
