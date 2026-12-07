<?php
/**
 * GET /api/admin/reports.php?turf_id=1&days=30
 * Revenue summary, time-slot utilisation breakdown, and repeat customer analytics.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('GET');

$turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 1;
$days = min(365, max(7, (int) ($_GET['days'] ?? 30)));
$user = requireTurfAccess($turfId, 'view_reports');

$pdo = getDB();
$turfStmt = $pdo->prepare('SELECT timezone FROM turfs WHERE id = :tid LIMIT 1');
$turfStmt->execute([':tid' => $turfId]);
$turf = $turfStmt->fetch();
if (!$turf) {
    jsonError('Turf not found.', 404);
}
$tz = (string) $turf['timezone'];

$sinceUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
    ->modify('-' . $days . ' days')
    ->format('Y-m-d H:i:s');

$revStmt = $pdo->prepare(
    "SELECT
        COUNT(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN 1 END) AS confirmed_count,
        COUNT(CASE WHEN status = 'no_show' THEN 1 END) AS no_show_count,
        COUNT(CASE WHEN status = 'cancelled' THEN 1 END) AS cancelled_count,
        COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN amount_paid ELSE 0 END), 0) AS collected_revenue,
        COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN platform_commission_amount ELSE 0 END), 0) AS platform_commission,
        COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN owner_net_amount ELSE 0 END), 0) AS owner_net_revenue
     FROM bookings
     WHERE turf_id = :tid AND start_utc >= :since"
);
$revStmt->execute([':tid' => $turfId, ':since' => $sinceUtc]);
$summary = $revStmt->fetch();

// Time-slot utilisation by hour (converted in PHP to turf timezone for accuracy across MariaDB/MySQL)
$itemsStmt = $pdo->prepare(
    "SELECT bi.start_utc, bi.item_total
     FROM booking_items bi
     INNER JOIN bookings b ON b.id = bi.booking_id
     WHERE b.turf_id = :tid
       AND b.status IN ('confirmed', 'checked_in', 'completed')
       AND bi.start_utc >= :since"
);
$itemsStmt->execute([':tid' => $turfId, ':since' => $sinceUtc]);
$hourBuckets = [];
foreach ($itemsStmt->fetchAll() as $it) {
    $hourLabel = utcToTurfLocal((string) $it['start_utc'], $tz, 'H:00');
    if (!isset($hourBuckets[$hourLabel])) {
        $hourBuckets[$hourLabel] = ['hour' => $hourLabel, 'slots' => 0, 'revenue' => 0.0];
    }
    $hourBuckets[$hourLabel]['slots']++;
    $hourBuckets[$hourLabel]['revenue'] += (float) $it['item_total'];
}
ksort($hourBuckets);

// Repeat customers
$repStmt = $pdo->prepare(
    "SELECT customer_phone, MAX(customer_name) AS customer_name, COUNT(*) AS visits,
            COALESCE(SUM(amount_paid), 0) AS total_paid
     FROM bookings
     WHERE turf_id = :tid
       AND status IN ('confirmed', 'checked_in', 'completed')
       AND customer_phone <> ''
       AND start_utc >= :since
     GROUP BY customer_phone
     ORDER BY visits DESC, total_paid DESC"
);
$repStmt->execute([':tid' => $turfId, ':since' => $sinceUtc]);
$allCustomers = $repStmt->fetchAll();
$repeatCustomers = array_values(array_filter($allCustomers, static fn (array $c): bool => (int) $c['visits'] >= 2));

jsonSuccess([
    'days'              => $days,
    'summary'           => $summary,
    'slot_utilisation'  => array_values($hourBuckets),
    'unique_customers'  => count($allCustomers),
    'repeat_count'      => count($repeatCustomers),
    'top_repeat_players'=> array_slice($repeatCustomers, 0, 10),
]);
