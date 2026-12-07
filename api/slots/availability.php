<?php
/**
 * GET /api/slots/availability.php?turf_id=1&pitch_id=2&date=2026-12-03
 * Returns 14-day date strip and real-time pitch availability with dynamic slot prices.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('GET');

$turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 0;
$pitchId = isset($_GET['pitch_id']) && ctype_digit((string) $_GET['pitch_id']) ? (int) $_GET['pitch_id'] : 0;
$dateRaw = trim((string) ($_GET['date'] ?? ''));

if ($turfId <= 0 || $pitchId <= 0) {
    jsonError('Valid turf_id and pitch_id are required.', 422);
}

try {
    $pdo = getDB();
    $tzStmt = $pdo->prepare("SELECT timezone FROM turfs WHERE id = :tid AND approval_status = 'approved' AND is_active = 1 LIMIT 1");
    $tzStmt->execute([':tid' => $turfId]);
    $turfRow = $tzStmt->fetch();
    if (!$turfRow) {
        jsonError('Turf not found.', 404);
    }

    $tz = new DateTimeZone((string) $turfRow['timezone']);
    $todayLocal = new DateTimeImmutable('today', $tz);
    $selectedDate = $dateRaw !== '' ? $dateRaw : $todayLocal->format('Y-m-d');

    $dateStrip = [];
    for ($i = 0; $i < 14; $i++) {
        $d = $todayLocal->modify('+' . $i . ' days');
        $dateStrip[] = [
            'date'     => $d->format('Y-m-d'),
            'weekday'  => $d->format('D'),
            'day_num'  => $d->format('d'),
            'month'    => $d->format('M'),
            'is_today' => $i === 0,
        ];
    }

    $result = getDaySlotsAvailability($turfId, $pitchId, $selectedDate);
    $result['date_strip'] = $dateStrip;

    jsonSuccess($result);
} catch (InvalidArgumentException $e) {
    jsonError($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('[Availability Error] ' . $e->getMessage());
    jsonError('Could not load slot availability.', 500);
}
