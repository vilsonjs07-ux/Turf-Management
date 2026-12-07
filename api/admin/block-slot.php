<?php
/**
 * POST /api/admin/block-slot.php
 * Create or remove manual slot blocks (maintenance, holiday, weather, private event).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/availability.php';

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$turfId = isset($input['turf_id']) ? (int) $input['turf_id'] : 1;
$action = (string) ($input['action'] ?? 'create');
$actor = requireTurfAccess($turfId, 'block_slots');

$pdo = getDB();

if ($action === 'delete') {
    $blockId = isset($input['block_id']) ? (int) $input['block_id'] : 0;
    if ($blockId <= 0) {
        jsonError('Valid block_id is required.', 422);
    }

    $del = $pdo->prepare('DELETE FROM blocked_slots WHERE id = :id AND turf_id = :tid');
    $del->execute([':id' => $blockId, ':tid' => $turfId]);
    if ($del->rowCount() === 0) {
        jsonError('Block not found.', 404);
    }

    recordAuditLog($actor['id'], $actor['role'], 'slot.unblocked', 'blocked_slots', $blockId);
    jsonSuccess(['unblocked' => true]);
}

$pitchIdRaw = $input['pitch_id'] ?? null;
$pitchId = ($pitchIdRaw !== null && $pitchIdRaw !== '' && (int) $pitchIdRaw > 0) ? (int) $pitchIdRaw : null;
$startUtc = trim((string) ($input['start_utc'] ?? ''));
$endUtc = trim((string) ($input['end_utc'] ?? ''));
$reason = trim((string) ($input['reason'] ?? 'Maintenance / Private Block'));
$blockType = (string) ($input['block_type'] ?? 'maintenance');

if (!in_array($blockType, ['maintenance', 'holiday', 'private_event', 'weather', 'other'], true)) {
    $blockType = 'other';
}

if ($startUtc === '' || $endUtc === '' || $startUtc >= $endUtc) {
    jsonError('Valid start_utc and end_utc are required.', 422);
}

$nowUtc = utcNow();

if ($pitchId !== null) {
    $conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
    if (count($conflictingIds) === 0) {
        jsonError('Pitch not found.', 404);
    }
    $idPh = implode(',', array_fill(0, count($conflictingIds), '?'));
    $chk = $pdo->prepare(
        "SELECT b.booking_code FROM booking_items bi
         INNER JOIN bookings b ON b.id = bi.booking_id
         WHERE bi.pitch_id IN ($idPh) AND bi.start_utc < ? AND bi.end_utc > ?
           AND b.status IN ('confirmed', 'checked_in')
         LIMIT 1"
    );
    $chk->execute([...$conflictingIds, $endUtc, $startUtc]);
} else {
    $chk = $pdo->prepare(
        "SELECT booking_code FROM bookings
         WHERE turf_id = :tid AND start_utc < :e AND end_utc > :s
           AND status IN ('confirmed', 'checked_in')
         LIMIT 1"
    );
    $chk->execute([':tid' => $turfId, ':e' => $endUtc, ':s' => $startUtc]);
}

$conflict = $chk->fetch();
if ($conflict) {
    jsonError('Cannot block slot: confirmed booking ' . $conflict['booking_code'] . ' overlaps this time. Cancel it first.', 409);
}

$ins = $pdo->prepare(
    'INSERT INTO blocked_slots (turf_id, pitch_id, start_utc, end_utc, reason, block_type, created_by_user_id)
     VALUES (:tid, :pid, :s, :e, :reason, :btype, :uid)'
);
$ins->execute([
    ':tid'    => $turfId,
    ':pid'    => $pitchId,
    ':s'      => $startUtc,
    ':e'      => $endUtc,
    ':reason' => mb_substr($reason !== '' ? $reason : 'Blocked', 0, 255),
    ':btype'  => $blockType,
    ':uid'    => $actor['id'],
]);

$blockId = (int) $pdo->lastInsertId();
recordAuditLog($actor['id'], $actor['role'], 'slot.blocked', 'blocked_slots', $blockId, null, [
    'pitch_id'  => $pitchId,
    'start_utc' => $startUtc,
    'end_utc'   => $endUtc,
    'reason'    => $reason,
]);

jsonSuccess(['block_id' => $blockId], 201);
