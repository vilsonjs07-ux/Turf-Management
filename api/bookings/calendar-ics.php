<?php
/**
 * GET /api/bookings/calendar-ics.php?code=MHX-...
 * Generates an RFC-5545 .ics calendar invite for a confirmed booking.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('GET');
$user = requireAuth();

$code = trim((string) ($_GET['code'] ?? ''));
if ($code === '') {
    http_response_code(422);
    exit('Booking code is required.');
}

$pdo = getDB();
$stmt = $pdo->prepare(
    'SELECT b.booking_code, b.turf_id, b.user_id, b.start_utc, b.end_utc, b.status,
            t.name AS turf_name, t.address_line1, t.area, t.city, t.pincode
     FROM bookings b
     INNER JOIN turfs t ON t.id = b.turf_id
     WHERE b.booking_code = :code
     LIMIT 1'
);
$stmt->execute([':code' => $code]);
$b = $stmt->fetch();

if (!$b) {
    http_response_code(404);
    exit('Booking not found.');
}
if ((int) $b['user_id'] !== $user['id'] && $user['role'] !== ROLE_SUPER_ADMIN) {
    requireTurfAccess((int) $b['turf_id']);
}

$dtStart = (new DateTimeImmutable((string) $b['start_utc'], new DateTimeZone('UTC')))->format('Ymd\THis\Z');
$dtEnd = (new DateTimeImmutable((string) $b['end_utc'], new DateTimeZone('UTC')))->format('Ymd\THis\Z');
$dtStamp = gmdate('Ymd\THis\Z');
$location = sprintf('%s, %s, %s - %s', $b['address_line1'], $b['area'], $b['city'], $b['pincode']);

$ics = implode("\r\n", [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Playspots//Booking//EN',
    'BEGIN:VEVENT',
    'UID:' . $b['booking_code'] . '@mahixturf.in',
    'DTSTAMP:' . $dtStamp,
    'DTSTART:' . $dtStart,
    'DTEND:' . $dtEnd,
    'SUMMARY:' . APP_NAME . ' Match (' . $b['booking_code'] . ')',
    'LOCATION:' . str_replace([',', ';'], ['\,', '\;'], $location),
    'DESCRIPTION:Show QR code at ' . $b['turf_name'] . ' reception for check-in.',
    'END:VEVENT',
    'END:VCALENDAR',
    '',
]);

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9\-]/', '', (string) $b['booking_code']) . '.ics"');
echo $ics;
