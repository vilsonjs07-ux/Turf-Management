<?php
/**
 * GET /api/admin/bookings-list.php
 * Search, filter, paginate, and export CSV of turf bookings (Owner / Super Admin).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('GET');

$turfId = isset($_GET['turf_id']) && ctype_digit((string) $_GET['turf_id']) ? (int) $_GET['turf_id'] : 1;
$user = requireTurfAccess($turfId);
if (!in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
    jsonError('Forbidden.', 403);
}

$pdo = getDB();
$turfStmt = $pdo->prepare('SELECT id, name, timezone FROM turfs WHERE id = :tid LIMIT 1');
$turfStmt->execute([':tid' => $turfId]);
$turf = $turfStmt->fetch();
if (!$turf) {
    jsonError('Turf not found.', 404);
}

$tz = (string) $turf['timezone'];
$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$source = trim((string) ($_GET['source'] ?? ''));
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$exportCsv = (($_GET['export'] ?? '') === 'csv');

$where = ['b.turf_id = :tid'];
$params = [':tid' => $turfId];

if ($q !== '') {
    $where[] = '(b.booking_code LIKE :q1 OR b.customer_name LIKE :q2 OR b.customer_phone LIKE :q3)';
    $like = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
}

if ($status !== '') {
    $where[] = 'b.status = :status';
    $params[':status'] = $status;
}

if ($source !== '') {
    $where[] = 'b.booking_source = :source';
    $params[':source'] = $source;
}

if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'b.start_utc >= :from_utc';
    $params[':from_utc'] = turfLocalToUtc($from . ' 00:00:00', $tz);
}

if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'b.start_utc <= :to_utc';
    $params[':to_utc'] = turfLocalToUtc($to . ' 23:59:59', $tz);
}

$whereSql = implode(' AND ', $where);

if ($exportCsv) {
    $csvStmt = $pdo->prepare(
        "SELECT b.booking_code, b.invoice_number, b.booking_source, b.status,
                b.customer_name, b.customer_phone, b.start_utc, b.end_utc,
                b.subtotal_amount, b.discount_amount, b.tax_amount, b.total_amount,
                b.amount_paid, b.balance_due,
                GROUP_CONCAT(p.name SEPARATOR ' / ') AS pitches
         FROM bookings b
         LEFT JOIN booking_items bi ON bi.booking_id = b.id
         LEFT JOIN pitches p ON p.id = bi.pitch_id
         WHERE $whereSql
         GROUP BY b.id
         ORDER BY b.start_utc DESC
         LIMIT 5000"
    );
    $csvStmt->execute($params);

    $safeCell = static function (mixed $v): string {
        $s = (string) ($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    };

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="playspots-bookings-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Booking Code', 'Invoice', 'Source', 'Status', 'Player Name', 'Phone',
        'Pitch', 'Start (Local)', 'End (Local)', 'Subtotal', 'Discount', 'GST',
        'Total', 'Paid', 'Balance Due'
    ]);
    foreach ($csvStmt->fetchAll() as $r) {
        fputcsv($out, [
            $safeCell($r['booking_code']),
            $safeCell($r['invoice_number']),
            $safeCell($r['booking_source']),
            $safeCell($r['status']),
            $safeCell($r['customer_name']),
            $safeCell($r['customer_phone']),
            $safeCell($r['pitches']),
            utcToTurfLocal((string) $r['start_utc'], $tz, 'Y-m-d H:i'),
            utcToTurfLocal((string) $r['end_utc'], $tz, 'Y-m-d H:i'),
            $r['subtotal_amount'],
            $r['discount_amount'],
            $r['tax_amount'],
            $r['total_amount'],
            $r['amount_paid'],
            $r['balance_due'],
        ]);
    }
    fclose($out);
    exit;
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(5, (int) ($_GET['per_page'] ?? 15)));
$offset = ($page - 1) * $perPage;

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM bookings b WHERE $whereSql");
$cntStmt->execute($params);
$totalRows = (int) $cntStmt->fetchColumn();

$listStmt = $pdo->prepare(
    "SELECT b.id, b.booking_code, b.invoice_number, b.booking_source, b.status,
            b.customer_name, b.customer_phone, b.start_utc, b.end_utc,
            b.total_amount, b.amount_paid, b.balance_due,
            GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS pitch_names
     FROM bookings b
     LEFT JOIN booking_items bi ON bi.booking_id = b.id
     LEFT JOIN pitches p ON p.id = bi.pitch_id
     WHERE $whereSql
     GROUP BY b.id
     ORDER BY b.start_utc DESC
     LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) {
    $listStmt->bindValue($k, $v);
}
$listStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$listStmt->bindValue(':off', $offset, PDO::PARAM_INT);
$listStmt->execute();

$rows = array_map(static function (array $r) use ($tz): array {
    return [
        'id'             => (int) $r['id'],
        'booking_code'   => $r['booking_code'],
        'invoice_number' => $r['invoice_number'],
        'booking_source' => $r['booking_source'],
        'status'         => $r['status'],
        'customer_name'  => $r['customer_name'],
        'customer_phone' => $r['customer_phone'],
        'pitch_names'    => $r['pitch_names'] ?? 'Pitch',
        'display_date'   => utcToTurfLocal((string) $r['start_utc'], $tz, 'd M Y'),
        'display_time'   => utcToTurfLocal((string) $r['start_utc'], $tz, 'h:i A')
            . ' - ' . utcToTurfLocal((string) $r['end_utc'], $tz, 'h:i A'),
        'total_amount'   => (float) $r['total_amount'],
        'amount_paid'    => (float) $r['amount_paid'],
        'balance_due'    => (float) $r['balance_due'],
    ];
}, $listStmt->fetchAll());

jsonSuccess([
    'bookings'    => $rows,
    'total'       => $totalRows,
    'page'        => $page,
    'per_page'    => $perPage,
    'total_pages' => max(1, (int) ceil($totalRows / $perPage)),
]);
