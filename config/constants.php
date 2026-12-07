<?php
/**
 * Application Constants & Environment Bootstrap.
 *
 * Include this file at the entry point of public pages, API endpoints,
 * admin pages, and CLI cron scripts.
 */

declare(strict_types=1);

require_once __DIR__ . '/env.php';
loadEnv();

// Core Directory Paths
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'config');
define('INCLUDES_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'includes');
define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public');
define('ADMIN_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'admin');
define('API_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'api');
define('UPLOADS_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('LANG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'lang');
define('LOG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'logs');

// Application Identity & Environment
define('APP_NAME', (string) env('APP_NAME', 'Playspots'));
define('APP_ENV', (string) env('APP_ENV', 'production'));
define('APP_DEBUG', (bool) env('APP_DEBUG', false));
define('APP_URL', rtrim((string) env('APP_URL', 'http://localhost/turf/public'), '/'));
define('APP_TIMEZONE', (string) env('APP_TIMEZONE', 'Asia/Kolkata'));
define('DB_TIMEZONE', 'UTC');
define('APP_SECONDARY_LOCALE', (string) env('APP_SECONDARY_LOCALE', 'ta'));

// Error Reporting: strictly suppress visible errors in production
if (APP_ENV === 'production' || !APP_DEBUG) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
} else {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}
ini_set('log_errors', '1');
if (is_dir(LOG_PATH) || @mkdir(LOG_PATH, 0750, true)) {
    ini_set('error_log', LOG_PATH . DIRECTORY_SEPARATOR . 'php_error.log');
}

// Default PHP runtime timezone to UTC so all DateTime calculations start from UTC;
// convert to the turf's display timezone (e.g. Asia/Kolkata) at presentation time.
date_default_timezone_set(DB_TIMEZONE);

// Currency & Regional Defaults
define('DEFAULT_CURRENCY', (string) env('DEFAULT_CURRENCY', 'INR'));
define('CURRENCY_SYMBOL', (string) env('CURRENCY_SYMBOL', 'Rs'));

// Session & Security Settings
define('APP_KEY', (string) env('APP_KEY', ''));
define('SESSION_NAME', (string) env('SESSION_NAME', 'mahix_sid'));
define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', 7200));
define('SESSION_SECURE', (bool) env('SESSION_SECURE', APP_ENV === 'production'));

// Booking & Auth Rules
define('SLOT_HOLD_MINUTES', (int) env('SLOT_HOLD_MINUTES', 8));
define('OTP_EXPIRY_MINUTES', (int) env('OTP_EXPIRY_MINUTES', 5));
define('OTP_MAX_ATTEMPTS', (int) env('OTP_MAX_ATTEMPTS', 5));
define('DEFAULT_PLATFORM_COMMISSION_PCT', (float) env('DEFAULT_PLATFORM_COMMISSION_PCT', 10.00));
define('DEFAULT_GST_RATE_PCT', (float) env('DEFAULT_GST_RATE_PCT', 18.00));
define('MAX_UPLOAD_SIZE_BYTES', 5 * 1024 * 1024); // 5 MB

// User Roles
define('ROLE_CUSTOMER', 'customer');
define('ROLE_OWNER', 'owner');
define('ROLE_STAFF', 'staff');
define('ROLE_SUPER_ADMIN', 'super_admin');

// Booking Statuses
define('BOOKING_PENDING', 'pending');
define('BOOKING_CONFIRMED', 'confirmed');
define('BOOKING_CHECKED_IN', 'checked_in');
define('BOOKING_COMPLETED', 'completed');
define('BOOKING_CANCELLED', 'cancelled');
define('BOOKING_EXPIRED', 'expired');
define('BOOKING_NO_SHOW', 'no_show');
