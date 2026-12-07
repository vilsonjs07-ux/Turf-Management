<?php
/**
 * GET/POST /api/admin/customers.php
 * Customer directory with booking history and internal notes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$pdo = getDB();

if ($method === 'GET') {
    $turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 1;
    $user = requireTurfAccess($turfId);
    if (!in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
        jsonError('Forbidden.', 403);
    }

    $phone = trim((string) ($_GET['phone'] ?? ''));
    if ($phone !== '') {
        $histStmt = $pdo->prepare(
            'SELECT id, booking_code, status, booking_source, start_utc, total_amount, amount_paid, notes
             FROM bookings
             WHERE turf_id = :tid AND customer_phone = :phone
             ORDER BY start_utc DESC LIMIT 30'
        );
        $histStmt->execute([':tid' => $turfId, ':phone' => $phone]);
        jsonSuccess(['history' => $histStmt->fetchAll()]);
    }

    $q = trim((string) ($_GET['q'] ?? ''));
    $sql = "SELECT
                customer_phone,
                MAX(customer_name) AS customer_name,
                MAX(customer_email) AS customer_email,
                COUNT(*) AS total_bookings,
                SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN 1 ELSE 0 END) AS confirmed_bookings,
                COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN amount_paid ELSE 0 END), 0) AS total_spent,
                MAX(start_utc) AS last_visit_utc
            FROM bookings
            WHERE turf_id = :tid AND customer_phone <> ''";
    $params = [':tid' => $turfId];
    if ($q !== '') {
        $sql .= ' AND (customer_name LIKE :q1 OR customer_phone LIKE :q2)';
        $params[':q1'] = '%' . $q . '%';
        $params[':q2'] = '%' . $q . '%';
    }
    $sql .= ' GROUP BY customer_phone ORDER BY last_visit_utc DESC LIMIT 100';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    jsonSuccess(['customers' => $stmt->fetchAll()]);
}

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$turfId = (int) ($input['turf_id'] ?? 1);
$bookingId = (int) ($input['booking_id'] ?? 0);
$note = trim((string) ($input['notes'] ?? ''));

$user = requireTurfAccess($turfId);
if (!in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
    jsonError('Forbidden.', 403);
}

$upd = $pdo->prepare('UPDATE bookings SET notes = :notes WHERE id = :bid AND turf_id = :tid');
$upd->execute([':notes' => $note !== '' ? $note : null, ':bid' => $bookingId, ':tid' => $turfId]);

recordAuditLog($user['id'], $user['role'], 'customer.note_updated', 'bookings', $bookingId);
jsonSuccess(['saved' => true]);
