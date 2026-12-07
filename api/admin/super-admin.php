<?php
/**
 * GET/POST /api/admin/super-admin.php
 * Platform-wide Super Admin operations:
 * - Turf approvals, KYC status, commission & GST config
 * - User management (suspend / activate)
 * - Platform-wide coupons (turf_id IS NULL)
 * - Owner payouts generation & UTR settlement
 * - Refunds / disputes & audit logs
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/cancellation.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$admin = requireRole([ROLE_SUPER_ADMIN]);
$pdo = getDB();

if ($method === 'GET') {
    $turfs = $pdo->query(
        'SELECT t.id, t.name, t.slug, t.area, t.city, t.approval_status, t.is_active,
                t.platform_commission_pct, t.gst_rate_pct, t.avg_rating, t.review_count,
                u.full_name AS owner_name, u.email AS owner_email,
                op.business_name, op.gstin, op.kyc_status
         FROM turfs t
         INNER JOIN users u ON u.id = t.owner_id
         LEFT JOIN owner_profiles op ON op.user_id = t.owner_id
         ORDER BY t.id ASC'
    )->fetchAll();

    $users = $pdo->query(
        "SELECT id, role, full_name, phone, email, status, is_phone_verified, is_email_verified, last_login_at_utc, created_at
         FROM users
         WHERE status <> 'deleted'
         ORDER BY id DESC
         LIMIT 100"
    )->fetchAll();

    $coupons = $pdo->query(
        'SELECT c.*, t.name AS turf_name
         FROM coupons c
         LEFT JOIN turfs t ON t.id = c.turf_id
         ORDER BY c.id DESC
         LIMIT 50'
    )->fetchAll();

    $payouts = $pdo->query(
        'SELECT p.*, t.name AS turf_name, u.full_name AS owner_name
         FROM payouts p
         INNER JOIN turfs t ON t.id = p.turf_id
         INNER JOIN users u ON u.id = p.owner_id
         ORDER BY p.id DESC
         LIMIT 50'
    )->fetchAll();

    $refunds = $pdo->query(
        'SELECT r.*, b.booking_code, b.customer_name, b.customer_phone, t.name AS turf_name
         FROM refunds r
         INNER JOIN bookings b ON b.id = r.booking_id
         INNER JOIN turfs t ON t.id = b.turf_id
         ORDER BY r.id DESC
         LIMIT 50'
    )->fetchAll();

    $auditLogs = $pdo->query(
        'SELECT a.*, u.full_name AS actor_name
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.actor_user_id
         ORDER BY a.id DESC
         LIMIT 40'
    )->fetchAll();

    $platformTotals = $pdo->query(
        "SELECT
            COUNT(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN 1 END) AS total_bookings,
            COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN amount_paid ELSE 0 END), 0) AS gmv_collected,
            COALESCE(SUM(CASE WHEN status IN ('confirmed', 'checked_in', 'completed') THEN platform_commission_amount ELSE 0 END), 0) AS total_commission
         FROM bookings"
    )->fetch();

    jsonSuccess([
        'platform_totals' => $platformTotals,
        'turfs'           => $turfs,
        'users'           => $users,
        'coupons'         => $coupons,
        'payouts'         => $payouts,
        'refunds'         => $refunds,
        'audit_logs'      => $auditLogs,
    ]);
}

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$action = (string) ($input['action'] ?? '');

if ($action === 'update_turf_governance') {
    $turfId = (int) ($input['turf_id'] ?? 0);
    $approvalStatus = (string) ($input['approval_status'] ?? 'approved');
    $commissionPct = (float) ($input['platform_commission_pct'] ?? 10.0);
    $gstPct = (float) ($input['gst_rate_pct'] ?? 18.0);
    $kycStatus = (string) ($input['kyc_status'] ?? 'verified');

    if ($turfId <= 0 || !in_array($approvalStatus, ['pending', 'approved', 'rejected', 'suspended'], true)) {
        jsonError('Valid turf_id and approval status are required.', 422);
    }

    $pdo->beginTransaction();
    try {
        $tStmt = $pdo->prepare('SELECT owner_id, approval_status, platform_commission_pct, gst_rate_pct FROM turfs WHERE id = :tid LIMIT 1 FOR UPDATE');
        $tStmt->execute([':tid' => $turfId]);
        $oldTurf = $tStmt->fetch();
        if (!$oldTurf) {
            throw new InvalidArgumentException('Turf not found.');
        }

        $pdo->prepare(
            'UPDATE turfs
             SET approval_status = :ast,
                 platform_commission_pct = :comm,
                 gst_rate_pct = :gst
             WHERE id = :tid'
        )->execute([
            ':ast'  => $approvalStatus,
            ':comm' => max(0.0, min(50.0, $commissionPct)),
            ':gst'  => max(0.0, min(28.0, $gstPct)),
            ':tid'  => $turfId,
        ]);

        if (in_array($kycStatus, ['pending', 'verified', 'rejected'], true)) {
            $pdo->prepare('UPDATE owner_profiles SET kyc_status = :kyc WHERE user_id = :uid')
                ->execute([':kyc' => $kycStatus, ':uid' => (int) $oldTurf['owner_id']]);
        }

        $pdo->commit();
        recordAuditLog($admin['id'], $admin['role'], 'superadmin.turf_updated', 'turfs', $turfId, $oldTurf, [
            'approval_status'         => $approvalStatus,
            'platform_commission_pct' => $commissionPct,
            'gst_rate_pct'            => $gstPct,
            'kyc_status'              => $kycStatus,
        ]);
        jsonSuccess(['updated' => true]);
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 404);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError('Could not update turf settings.', 500);
    }
}

if ($action === 'toggle_user_status') {
    $targetUserId = (int) ($input['user_id'] ?? 0);
    $newStatus = (string) ($input['status'] ?? 'suspended');

    if ($targetUserId <= 0 || $targetUserId === $admin['id']) {
        jsonError('Cannot modify your own account status.', 422);
    }
    if (!in_array($newStatus, ['active', 'suspended'], true)) {
        jsonError('Invalid user status.', 422);
    }

    $pdo->prepare("UPDATE users SET status = :st WHERE id = :id AND status <> 'deleted'")
        ->execute([':st' => $newStatus, ':id' => $targetUserId]);

    recordAuditLog($admin['id'], $admin['role'], 'superadmin.user_status', 'users', $targetUserId, null, ['status' => $newStatus]);
    jsonSuccess(['updated' => true]);
}

if ($action === 'create_platform_coupon') {
    $code = strtoupper(trim((string) ($input['code'] ?? '')));
    $discType = (string) ($input['discount_type'] ?? 'percent');
    $discVal = (float) ($input['discount_value'] ?? 0);
    $maxDisc = ($input['max_discount_amount'] ?? '') !== '' ? (float) $input['max_discount_amount'] : null;
    $minAmt = (float) ($input['min_booking_amount'] ?? 0);
    $validDays = max(1, (int) ($input['valid_days'] ?? 30));

    if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $code) || $discVal <= 0) {
        jsonError('Valid coupon code and positive discount value are required.', 422);
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $until = $now->modify('+' . $validDays . ' days');

    $pdo->prepare(
        'INSERT INTO coupons
         (turf_id, code, description, discount_type, discount_value, max_discount_amount, min_booking_amount, usage_limit, per_user_limit, valid_from_utc, valid_until_utc, is_active, created_by)
         VALUES (NULL, :code, :desc, :dtype, :dval, :maxd, :minb, NULL, 2, :vfrom, :vuntil, 1, :cby)'
    )->execute([
        ':code'   => $code,
        ':desc'   => trim((string) ($input['description'] ?? '')) ?: ('Platform promo ' . $code),
        ':dtype'  => in_array($discType, ['flat', 'percent'], true) ? $discType : 'percent',
        ':dval'   => $discVal,
        ':maxd'   => $maxDisc,
        ':minb'   => $minAmt,
        ':vfrom'  => $now->format('Y-m-d H:i:s'),
        ':vuntil' => $until->format('Y-m-d H:i:s'),
        ':cby'    => $admin['id'],
    ]);

    recordAuditLog($admin['id'], $admin['role'], 'superadmin.platform_coupon_created', 'coupons', (int) $pdo->lastInsertId(), null, ['code' => $code]);
    jsonSuccess(['created' => true], 201);
}

if ($action === 'generate_payout') {
    $turfId = (int) ($input['turf_id'] ?? 0);
    $periodStart = trim((string) ($input['period_start'] ?? ''));
    $periodEnd = trim((string) ($input['period_end'] ?? ''));
    $tdsPct = max(0.0, min(10.0, (float) ($input['tds_pct'] ?? 1.0)));

    if ($turfId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodEnd)) {
        jsonError('Valid turf_id and date range are required.', 422);
    }

    $tStmt = $pdo->prepare('SELECT id, owner_id, timezone FROM turfs WHERE id = :tid LIMIT 1');
    $tStmt->execute([':tid' => $turfId]);
    $turf = $tStmt->fetch();
    if (!$turf) {
        jsonError('Turf not found.', 404);
    }

    $startUtc = turfLocalToUtc($periodStart . ' 00:00:00', (string) $turf['timezone']);
    $endUtc = turfLocalToUtc($periodEnd . ' 23:59:59', (string) $turf['timezone']);

    // Sum online captured bookings in window (bookings with online gateway payments)
    $sumStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(b.taxable_amount), 0) AS gross_amt,
            COALESCE(SUM(b.platform_commission_amount), 0) AS comm_amt
         FROM bookings b
         WHERE b.turf_id = :tid
           AND b.booking_source = 'online'
           AND b.status IN ('confirmed', 'checked_in', 'completed')
           AND b.start_utc >= :sutc
           AND b.start_utc <= :eutc"
    );
    $sumStmt->execute([':tid' => $turfId, ':sutc' => $startUtc, ':eutc' => $endUtc]);
    $agg = $sumStmt->fetch();

    $gross = round((float) ($agg['gross_amt'] ?? 0), 2);
    $comm = round((float) ($agg['comm_amt'] ?? 0), 2);
    $tds = round($gross * ($tdsPct / 100.0), 2);
    $net = round(max(0.0, $gross - $comm - $tds), 2);

    if ($gross <= 0) {
        jsonError('No settled online bookings found in that date range.', 422);
    }

    $pdo->prepare(
        'INSERT INTO payouts (turf_id, owner_id, period_start_utc, period_end_utc, gross_amount, commission_amount, tds_amount, net_payout_amount, status)
         VALUES (:tid, :oid, :ps, :pe, :gross, :comm, :tds, :net, :st)'
    )->execute([
        ':tid'   => $turfId,
        ':oid'   => (int) $turf['owner_id'],
        ':ps'    => $startUtc,
        ':pe'    => $endUtc,
        ':gross' => $gross,
        ':comm'  => $comm,
        ':tds'   => $tds,
        ':net'   => $net,
        ':st'    => 'pending',
    ]);

    $pid = (int) $pdo->lastInsertId();
    recordAuditLog($admin['id'], $admin['role'], 'superadmin.payout_generated', 'payouts', $pid, null, ['net' => $net]);
    jsonSuccess(['payout_id' => $pid, 'net_payout_amount' => $net], 201);
}

if ($action === 'mark_payout_paid') {
    $payoutId = (int) ($input['payout_id'] ?? 0);
    $utr = trim((string) ($input['utr_reference'] ?? ''));
    if ($payoutId <= 0 || $utr === '') {
        jsonError('Payout ID and bank UTR reference are required.', 422);
    }

    $pdo->prepare(
        "UPDATE payouts
         SET status = 'paid',
             utr_reference = :utr,
             paid_at_utc = :pat,
             processed_by_user_id = :pby
         WHERE id = :pid"
    )->execute([
        ':utr' => mb_substr($utr, 0, 100),
        ':pat' => utcNow(),
        ':pby' => $admin['id'],
        ':pid' => $payoutId,
    ]);

    recordAuditLog($admin['id'], $admin['role'], 'superadmin.payout_paid', 'payouts', $payoutId, null, ['utr' => $utr]);
    jsonSuccess(['paid' => true]);
}

if ($action === 'resolve_refund') {
    $refundId = (int) ($input['refund_id'] ?? 0);
    $newStatus = (string) ($input['status'] ?? 'processed');
    if ($refundId <= 0 || !in_array($newStatus, ['processed', 'failed'], true)) {
        jsonError('Valid refund_id and status required.', 422);
    }

    $pdo->prepare('UPDATE refunds SET status = :st, processed_at_utc = :pat WHERE id = :id')
        ->execute([':st' => $newStatus, ':pat' => $newStatus === 'processed' ? utcNow() : null, ':id' => $refundId]);

    recordAuditLog($admin['id'], $admin['role'], 'superadmin.refund_resolved', 'refunds', $refundId, null, ['status' => $newStatus]);
    jsonSuccess(['updated' => true]);
}

jsonError('Unsupported Super Admin action.', 422);
