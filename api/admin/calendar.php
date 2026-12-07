<?php
/**
 * GET /api/admin/calendar.php?turf_id=1&pitch_id=2&view=day|week&date=YYYY-MM-DD
 * Returns colour-coded bookings, blocked slots, and open slots for day or week view.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('GET');

$turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 1;
$user = requireTurfAccess($turfId, 'calendar_view');

$pdo = getDB();
$turfStmt = $pdo->prepare('SELECT * FROM turfs WHERE id = :tid LIMIT 1');
$turfStmt->execute([':tid' => $turfId]);
$turf = $turfStmt->fetch();
if (!$turf) {
    jsonError('Turf not found.', 404);
}

$pitchesStmt = $pdo->prepare('SELECT id, parent_pitch_id, name, pitch_type, base_price FROM pitches WHERE turf_id = :tid AND is_active = 1 ORDER BY sort_order ASC');
$pitchesStmt->execute([':tid' => $turfId]);
$pitches = $pitchesStmt->fetchAll();
if (count($pitches) === 0) {
    jsonError('No active pitches found.', 404);
}

$pitchId = isset($_GET['pitch_id']) && ctype_digit((string) $_GET['pitch_id']) ? (int) $_GET['pitch_id'] : (int) $pitches[0]['id'];
$view = (string) ($_GET['view'] ?? 'day');
if (!in_array($view, ['day', 'week'], true)) {
    $view = 'day';
}

$tz = new DateTimeZone((string) $turf['timezone']);
$todayStr = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
$dateStr = trim((string) ($_GET['date'] ?? $todayStr));
$baseDate = DateTimeImmutable::createFromFormat('Y-m-d', $dateStr, $tz);
if ($baseDate === false) {
    $baseDate = new DateTimeImmutable('today', $tz);
    $dateStr = $todayStr;
}

$daysCount = $view === 'week' ? 7 : 1;
$conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
$idPh = implode(',', array_fill(0, count($conflictingIds), '?'));
$nowUtc = utcNow();

$days = [];
for ($d = 0; $d < $daysCount; $d++) {
    $curDate = $baseDate->modify('+' . $d . ' days');
    $ymd = $curDate->format('Y-m-d');
    $boundaries = generateDaySlotBoundaries($turf, $ymd);
    if (count($boundaries) === 0) {
        $days[] = ['date' => $ymd, 'label' => $curDate->format('D, d M'), 'slots' => []];
        continue;
    }

    $dayStartUtc = $boundaries[0]['start_utc'];
    $dayEndUtc = $boundaries[count($boundaries) - 1]['end_utc'];

    $bStmt = $pdo->prepare(
        "SELECT b.id, b.booking_code, b.customer_name, b.customer_phone, b.status,
                b.booking_source, b.balance_due, bi.pitch_id, p.name AS pitch_name,
                bi.start_utc, bi.end_utc
         FROM booking_items bi
         INNER JOIN bookings b ON b.id = bi.booking_id
         INNER JOIN pitches p ON p.id = bi.pitch_id
         WHERE bi.pitch_id IN ($idPh)
           AND bi.start_utc < ?
           AND bi.end_utc > ?
           AND (b.status IN ('confirmed', 'checked_in', 'completed') OR (b.status = 'pending' AND b.hold_expires_at_utc > ?))"
    );
    $bStmt->execute([...$conflictingIds, $dayEndUtc, $dayStartUtc, $nowUtc]);
    $bookings = $bStmt->fetchAll();

    $blkStmt = $pdo->prepare(
        "SELECT id, pitch_id, start_utc, end_utc, reason, block_type
         FROM blocked_slots
         WHERE turf_id = ? AND (pitch_id IS NULL OR pitch_id IN ($idPh)) AND start_utc < ? AND end_utc > ?"
    );
    $blkStmt->execute([$turfId, ...$conflictingIds, $dayEndUtc, $dayStartUtc]);
    $blocks = $blkStmt->fetchAll();

    $allRules = loadActivePricingRules($turfId);
    $basePrice = 0.0;
    foreach ($pitches as $p) {
        if ((int) $p['id'] === $pitchId) {
            $basePrice = (float) $p['base_price'];
            break;
        }
    }

    $slots = [];
    foreach ($boundaries as $b) {
        $sUtc = $b['start_utc'];
        $eUtc = $b['end_utc'];
        $pricing = calculateSlotPrice($pitchId, $basePrice, $b['local_start'], $allRules);

        $matchedBooking = null;
        foreach ($bookings as $bk) {
            if ($bk['start_utc'] < $eUtc && $bk['end_utc'] > $sUtc) {
                $matchedBooking = [
                    'booking_id'     => (int) $bk['id'],
                    'booking_code'   => $bk['booking_code'],
                    'customer_name'  => $bk['customer_name'],
                    'customer_phone' => $bk['customer_phone'],
                    'status'         => $bk['status'],
                    'source'         => $bk['booking_source'],
                    'pitch_name'     => $bk['pitch_name'],
                    'balance_due'    => (float) $bk['balance_due'],
                ];
                break;
            }
        }

        $matchedBlock = null;
        foreach ($blocks as $bl) {
            if ($bl['start_utc'] < $eUtc && $bl['end_utc'] > $sUtc) {
                $matchedBlock = [
                    'block_id'   => (int) $bl['id'],
                    'reason'     => $bl['reason'],
                    'block_type' => $bl['block_type'],
                    'is_turf_wide' => $bl['pitch_id'] === null,
                ];
                break;
            }
        }

        $state = 'available';
        if ($matchedBooking !== null) {
            $state = $matchedBooking['status'];
        } elseif ($matchedBlock !== null) {
            $state = 'blocked';
        } elseif ($sUtc <= $nowUtc) {
            $state = 'past';
        }

        $slots[] = [
            'start_utc'     => $sUtc,
            'end_utc'       => $eUtc,
            'display_range' => $b['local_start']->format('h:i A') . ' - ' . $b['local_end']->format('h:i A'),
            'state'         => $state,
            'price'         => $pricing['final_price'],
            'booking'       => $matchedBooking,
            'block'         => $matchedBlock,
        ];
    }

    $days[] = [
        'date'  => $ymd,
        'label' => $curDate->format('D, d M'),
        'slots' => $slots,
    ];
}

jsonSuccess([
    'view'             => $view,
    'date'             => $dateStr,
    'selected_pitch_id'=> $pitchId,
    'pitches'          => $pitches,
    'days'             => $days,
]);
