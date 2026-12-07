<?php
/**
 * Cron Job (Every 1 Minute):
 * Releases expired 8-minute pending slot holds and prunes stale OTP records.
 *
 * cPanel Cron Command:
 * * * * * * /usr/local/bin/php /home/USERNAME/public_html/cron/release_holds.php >/dev/null 2>&1
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

if (PHP_SAPI !== 'cli') {
    $secret = (string) env('CRON_SECRET', '');
    $provided = (string) ($_GET['token'] ?? '');
    if ($secret === '' || $provided === '' || !hash_equals($secret, $provided)) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$pdo = getDB();
$nowUtc = utcNow();

// 1. Mark expired pending holds as 'expired'
$holdStmt = $pdo->prepare(
    "UPDATE bookings
     SET status = 'expired'
     WHERE status = 'pending'
       AND hold_expires_at_utc IS NOT NULL
       AND hold_expires_at_utc <= :now_utc"
);
$holdStmt->execute([':now_utc' => $nowUtc]);
$releasedCount = $holdStmt->rowCount();

// 2. Mark abandoned payment orders tied to newly expired holds as 'failed'
$payStmt = $pdo->prepare(
    "UPDATE payments p
     INNER JOIN bookings b ON b.id = p.booking_id
     SET p.status = 'failed'
     WHERE b.status = 'expired' AND p.status = 'created'"
);
$payStmt->execute();

// 3. Prune OTP records older than 24 hours
$otpCutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->modify('-24 hours')
    ->format('Y-m-d H:i:s');
$otpStmt = $pdo->prepare('DELETE FROM otp_codes WHERE expires_at_utc < :cutoff');
$otpStmt->execute([':cutoff' => $otpCutoff]);
$prunedOtps = $otpStmt->rowCount();

$summary = sprintf("[%s UTC] Released holds: %d | Pruned OTPs: %d\n", $nowUtc, $releasedCount, $prunedOtps);
if (PHP_SAPI === 'cli') {
    echo $summary;
} else {
    header('Content-Type: text/plain; charset=utf-8');
    echo $summary;
}
