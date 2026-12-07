<?php
/**
 * GET /api/admin/dashboard-stats.php?turf_id=1
 * Returns today's bookings, revenue, utilisation %, no-shows, and upcoming check-ins.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('GET');

$turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 1;
$user = requireTurfAccess($turfId);

$pdo = getDB();
$turfStmt = $pdo->prepare('SELECT * FROM turfs WHERE id = :tid LIMIT 1');
$turfStmt->execute([':tid' => $turfId]);
$turf = $turfStmt->fetch();
if (!$turf) {
    jsonError('Turf not found.', 404);
}

$tz = new DateTimeZone((string) $turf['timezone']);
$utcTz = new DateTimeZone('UTC');
$todayLocal = new DateTimeImmutable('today', $tz);
$todayYmd = $todayLocal->format('Y-m-d');
$dayStartUtc = $todayLocal->setTimezone($utcTz)->format('Y-m-d H:i:s');
$dayEndUtc = $todayLocal->modify('+1 day')->setTimezone($utcTz)->format('Y-m-d H:i:s');

$statsStmt = $pdo->prepare(
    "SELECT
        COUNT(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN 1 END) AS today_bookings,
        COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN amount_paid ELSE 0 END), 0) AS today_revenue,
        COUNT(CASE WHEN status = 'no_show' THEN 1 END) AS today_no_shows
     FROM bookings
     WHERE turf_id = :tid
       AND start_utc >= :ds
       AND start_utc < :de"
);
$statsStmt->execute([':tid' => $turfId, ':ds' => $dayStartUtc, ':de' => $dayEndUtc]);
$stats = $statsStmt->fetch();

// Utilisation % = booked pitch-slots today / total active pitch-slots today
$boundaries = generateDaySlotBoundaries($turf, $todayYmd);
$pitchCountStmt = $pdo->prepare('SELECT COUNT(*) FROM pitches WHERE turf_id = :tid AND is_active = 1');
$pitchCountStmt->execute([':tid' => $turfId]);
$pitchCount = max(1, (int) $pitchCountStmt->fetchColumn());
$totalSlotCapacity = max(1, count($boundaries) * $pitchCount);

$bookedItemsStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM booking_items bi
     INNER JOIN bookings b ON b.id = bi.booking_id
     WHERE b.turf_id = :tid
       AND b.status IN ('confirmed', 'checked_in', 'completed')
       AND bi.start_utc >= :ds
       AND bi.start_utc < :de"
);
$bookedItemsStmt->execute([':tid' => $turfId, ':ds' => $dayStartUtc, ':de' => $dayEndUtc]);
$bookedSlotCount = (int) $bookedItemsStmt->fetchColumn();
$utilisationPct = min(100.0, round(($bookedSlotCount / $totalSlotCapacity) * 100.0, 1));

// Recent & today's active queue
$queueStmt = $pdo->prepare(
    "SELECT b.id, b.booking_code, b.customer_name, b.customer_phone, b.booking_source,
            b.start_utc, b.end_utc, b.status, b.total_amount, b.amount_paid, b.balance_due,
            GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS pitch_name
     FROM bookings b
     LEFT JOIN booking_items bi ON bi.booking_id = b.id
     LEFT JOIN pitches p ON p.id = bi.pitch_id
     WHERE b.turf_id = :tid
       AND b.start_utc >= :ds
       AND b.status IN ('confirmed', 'checked_in', 'pending')
     GROUP BY b.id
     ORDER BY b.start_utc ASC
     LIMIT 15"
);
$queueStmt->execute([':tid' => $turfId, ':ds' => $dayStartUtc]);
$queue = array_map(static function (array $r) use ($turf): array {
    return [
        'id'             => (int) $r['id'],
        'booking_code'   => $r['booking_code'],
        'customer_name'  => $r['customer_name'],
        'customer_phone' => $r['customer_phone'],
        'booking_source' => $r['booking_source'],
        'pitch_name'     => $r['pitch_name'] ?? 'Pitch',
        'display_time'   => utcToTurfLocal((string) $r['start_utc'], (string) $turf['timezone'], 'd M, h:i A')
            . ' - ' . utcToTurfLocal((string) $r['end_utc'], (string) $turf['timezone'], 'h:i A'),
        'status'         => $r['status'],
        'balance_due'    => (float) $r['balance_due'],
    ];
}, $queueStmt->fetchAll());

jsonSuccess([
    'today_date'      => $todayYmd,
    'today_bookings'  => (int) ($stats['today_bookings'] ?? 0),
    'today_revenue'   => (float) ($stats['today_revenue'] ?? 0),
    'utilisation_pct' => $utilisationPct,
    'today_no_shows'  => (int) ($stats['today_no_shows'] ?? 0),
    'upcoming_queue'  => $queue,
]);
