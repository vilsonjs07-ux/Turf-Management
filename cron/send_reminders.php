<?php
/**
 * Cron Job (Every 15 Minutes):
 * Sends upcoming match reminders (within 2 hours of kickoff) to confirmed players.
 *
 * cPanel Cron Command:
 * */15 * * * * /usr/local/bin/php /home/USERNAME/public_html/cron/send_reminders.php >/dev/null 2>&1
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/sms.php';

if (PHP_SAPI !== 'cli') {
    $secret = (string) env('CRON_SECRET', '');
    $provided = (string) ($_GET['token'] ?? '');
    if ($secret === '' || $provided === '' || !hash_equals($secret, $provided)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$pdo = getDB();
$nowDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$nowUtc = $nowDt->format('Y-m-d H:i:s');
$windowEndUtc = $nowDt->modify('+2 hours')->format('Y-m-d H:i:s');

$stmt = $pdo->prepare(
    "SELECT b.id, b.booking_code, b.user_id, b.customer_name, b.customer_phone, b.customer_email,
            b.start_utc, b.end_utc, t.name AS turf_name, t.area, t.timezone,
            u.notification_prefs_json
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     LEFT JOIN users u ON u.id = b.user_id
     WHERE b.status = 'confirmed'
       AND b.reminder_sent_at_utc IS NULL
       AND b.start_utc > :now_utc
       AND b.start_utc <= :win_end
     ORDER BY b.start_utc ASC
     LIMIT 100"
);
$stmt->execute([
    ':now_utc' => $nowUtc,
    ':win_end' => $windowEndUtc,
]);
$bookings = $stmt->fetchAll();

$updStmt = $pdo->prepare('UPDATE bookings SET reminder_sent_at_utc = :sent_at WHERE id = :id');
$sentCount = 0;

foreach ($bookings as $b) {
    $prefs = $b['notification_prefs_json']
        ? json_decode((string) $b['notification_prefs_json'], true)
        : ['email' => true, 'sms' => true];

    $localTime = utcToTurfLocal((string) $b['start_utc'], (string) $b['timezone'], 'h:i A');
    $msg = sprintf(
        'Reminder: Your match at %s starts at %s. Booking ID: %s. Bring turf shoes!',
        $b['turf_name'],
        $localTime,
        $b['booking_code']
    );

    if (!empty($b['customer_phone']) && ($prefs['sms'] ?? true)) {
        $provider = strtolower((string) env('SMS_PROVIDER', 'log'));
        $res = $provider === 'twilio'
            ? dispatchTwilioSms((string) $b['customer_phone'], $msg)
            : ['sent' => true, 'provider' => 'log', 'message_id' => 'rem_sms_' . $b['id'], 'error' => null];
        if ($provider !== 'twilio') {
            error_log('[REMINDER SMS] To: ' . $b['customer_phone'] . ' | ' . $msg);
        }
        logNotificationRow(
            $b['user_id'] ? (int) $b['user_id'] : null,
            (int) $b['id'],
            'sms',
            (string) $b['customer_phone'],
            'match_reminder_sms',
            null,
            $msg,
            $res
        );
    }

    if (!empty($b['customer_email']) && ($prefs['email'] ?? true)) {
        sendEmailNotification(
            (string) $b['customer_email'],
            sprintf('Match Reminder: %s at %s', $b['turf_name'], $localTime),
            '<p>' . e($msg) . '</p>',
            $msg,
            $b['user_id'] ? (int) $b['user_id'] : null,
            (int) $b['id'],
            'match_reminder_email'
        );
    }

    $updStmt->execute([':sent_at' => $nowUtc, ':id' => (int) $b['id']]);
    $sentCount++;
}

$summary = sprintf("[%s UTC] Match reminders dispatched: %d\n", $nowUtc, $sentCount);
if (PHP_SAPI === 'cli') {
    echo $summary;
} else {
    header('Content-Type: text/plain; charset=utf-8');
    echo $summary;
}
