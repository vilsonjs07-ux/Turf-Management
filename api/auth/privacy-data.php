<?php
/**
 * GET  /api/auth/privacy-data.php?action=export -> DPDP / GDPR JSON data export
 * POST /api/auth/privacy-data.php               -> DPDP / GDPR account anonymisation/deletion
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$user = requireAuth();
$pdo = getDB();

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'export');
    if ($action !== 'export') {
        jsonError('Unsupported action.', 422);
    }

    $bStmt = $pdo->prepare(
        'SELECT booking_code, status, start_utc, end_utc, subtotal_amount, discount_amount,
                tax_amount, total_amount, amount_paid, balance_due, invoice_number, created_at
         FROM bookings WHERE user_id = :uid ORDER BY id DESC'
    );
    $bStmt->execute([':uid' => $user['id']]);

    $pStmt = $pdo->prepare(
        'SELECT gateway, payment_type, amount, currency, status, method, verified_at_utc, created_at
         FROM payments WHERE user_id = :uid ORDER BY id DESC'
    );
    $pStmt->execute([':uid' => $user['id']]);

    $rStmt = $pdo->prepare(
        'SELECT turf_id, rating, title, comment, created_at FROM reviews WHERE user_id = :uid ORDER BY id DESC'
    );
    $rStmt->execute([':uid' => $user['id']]);

    $exportPayload = [
        'exported_at_utc' => utcNow(),
        'profile'         => $user,
        'bookings'        => $bStmt->fetchAll(),
        'payments'        => $pStmt->fetchAll(),
        'reviews'         => $rStmt->fetchAll(),
    ];

    recordAuditLog($user['id'], $user['role'], 'privacy.data_exported', 'users', $user['id']);

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="playspots-data-export-' . $user['id'] . '.json"');
    echo json_encode($exportPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$confirmText = trim((string) ($input['confirm_delete'] ?? ''));
if ($confirmText !== 'DELETE') {
    jsonError('Type DELETE to confirm permanent account anonymisation.', 422);
}

$nowUtc = utcNow();

$upcomingStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM bookings
     WHERE user_id = :uid AND status IN ('confirmed', 'checked_in') AND end_utc > :now_utc"
);
$upcomingStmt->execute([':uid' => $user['id'], ':now_utc' => $nowUtc]);
if ((int) $upcomingStmt->fetchColumn() > 0) {
    jsonError('Please cancel or complete your upcoming bookings before deleting your account.', 409);
}

if ($user['role'] === ROLE_OWNER) {
    $turfStmt = $pdo->prepare("SELECT COUNT(*) FROM turfs WHERE owner_id = :uid AND is_active = 1");
    $turfStmt->execute([':uid' => $user['id']]);
    if ((int) $turfStmt->fetchColumn() > 0) {
        jsonError('Active turf owners must contact platform admin to transfer venue ownership before deletion.', 409);
    }
}

$pdo->beginTransaction();
try {
    // Anonymise personal identifiable fields while keeping GST financial rows intact
    $anonStmt = $pdo->prepare(
        "UPDATE users
         SET full_name = :anon_name,
             phone = NULL,
             email = NULL,
             password_hash = NULL,
             guardian_name = NULL,
             guardian_phone = NULL,
             notification_prefs_json = NULL,
             status = 'deleted',
             deleted_at_utc = :del_at
         WHERE id = :uid"
    );
    $anonStmt->execute([
        ':anon_name' => 'Deleted Player #' . $user['id'],
        ':del_at'    => $nowUtc,
        ':uid'       => $user['id'],
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Privacy Delete Error] ' . $e->getMessage());
    jsonError('Could not delete account.', 500);
}

recordAuditLog($user['id'], $user['role'], 'privacy.account_deleted', 'users', $user['id']);
logoutSession();

jsonSuccess([
    'deleted'  => true,
    'redirect' => './index.php',
]);
