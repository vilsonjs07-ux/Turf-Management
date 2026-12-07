<?php
/**
 * GET/POST /api/admin/pricing-rules.php
 * Manage dynamic pricing rules and turf promo coupons (Owner / Super Admin).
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

    $rules = $pdo->prepare('SELECT * FROM pricing_rules WHERE turf_id = :tid ORDER BY priority ASC, id ASC');
    $rules->execute([':tid' => $turfId]);

    $pitches = $pdo->prepare('SELECT id, name, base_price FROM pitches WHERE turf_id = :tid ORDER BY sort_order ASC');
    $pitches->execute([':tid' => $turfId]);

    $coupons = $pdo->prepare('SELECT * FROM coupons WHERE turf_id = :tid ORDER BY id DESC');
    $coupons->execute([':tid' => $turfId]);

    jsonSuccess([
        'rules'   => $rules->fetchAll(),
        'pitches' => $pitches->fetchAll(),
        'coupons' => $coupons->fetchAll(),
    ]);
}

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$turfId = isset($input['turf_id']) ? (int) $input['turf_id'] : 1;
$action = (string) ($input['action'] ?? '');

$user = requireTurfAccess($turfId);
if (!in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
    jsonError('Forbidden.', 403);
}

if ($action === 'create_rule') {
    $name = trim((string) ($input['name'] ?? ''));
    $ruleType = (string) ($input['rule_type'] ?? 'peak');
    $pitchId = !empty($input['pitch_id']) ? (int) $input['pitch_id'] : null;
    $dayMask = isset($input['day_of_week_mask']) && $input['day_of_week_mask'] !== '' ? (int) $input['day_of_week_mask'] : 127;
    $specificDate = trim((string) ($input['specific_date'] ?? '')) ?: null;
    $startTime = trim((string) ($input['start_time'] ?? '')) ?: null;
    $endTime = trim((string) ($input['end_time'] ?? '')) ?: null;
    $adjType = (string) ($input['adjustment_type'] ?? 'percent_add');
    $adjVal = (float) ($input['adjustment_value'] ?? 0);
    $priority = (int) ($input['priority'] ?? 20);
    $isStackable = !empty($input['is_stackable']) ? 1 : 0;

    if ($name === '' || $adjVal < 0) {
        jsonError('Rule name and non-negative adjustment value are required.', 422);
    }

    $ins = $pdo->prepare(
        'INSERT INTO pricing_rules
         (turf_id, pitch_id, name, rule_type, day_of_week_mask, specific_date, start_time, end_time, adjustment_type, adjustment_value, priority, is_stackable, is_active)
         VALUES (:tid, :pid, :name, :rtype, :mask, :sdate, :stime, :etime, :atype, :aval, :prio, :stack, 1)'
    );
    $ins->execute([
        ':tid'   => $turfId,
        ':pid'   => $pitchId,
        ':name'  => mb_substr($name, 0, 120),
        ':rtype' => $ruleType,
        ':mask'  => $specificDate ? null : $dayMask,
        ':sdate' => $specificDate,
        ':stime' => $startTime,
        ':etime' => $endTime,
        ':atype' => $adjType,
        ':aval'  => $adjVal,
        ':prio'  => $priority,
        ':stack' => $isStackable,
    ]);

    $id = (int) $pdo->lastInsertId();
    recordAuditLog($user['id'], $user['role'], 'pricing_rule.created', 'pricing_rules', $id, null, $input);
    jsonSuccess(['rule_id' => $id], 201);
}

if ($action === 'toggle_rule') {
    $ruleId = (int) ($input['rule_id'] ?? 0);
    $pdo->prepare('UPDATE pricing_rules SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND turf_id = :tid')
        ->execute([':id' => $ruleId, ':tid' => $turfId]);
    recordAuditLog($user['id'], $user['role'], 'pricing_rule.toggled', 'pricing_rules', $ruleId);
    jsonSuccess(['toggled' => true]);
}

if ($action === 'delete_rule') {
    $ruleId = (int) ($input['rule_id'] ?? 0);
    $pdo->prepare('DELETE FROM pricing_rules WHERE id = :id AND turf_id = :tid')
        ->execute([':id' => $ruleId, ':tid' => $turfId]);
    recordAuditLog($user['id'], $user['role'], 'pricing_rule.deleted', 'pricing_rules', $ruleId);
    jsonSuccess(['deleted' => true]);
}

if ($action === 'create_coupon') {
    $code = strtoupper(trim((string) ($input['code'] ?? '')));
    $discType = (string) ($input['discount_type'] ?? 'percent');
    $discVal = (float) ($input['discount_value'] ?? 0);
    $maxDisc = ($input['max_discount_amount'] ?? '') !== '' ? (float) $input['max_discount_amount'] : null;
    $minAmt = (float) ($input['min_booking_amount'] ?? 0);
    $usageLimit = ($input['usage_limit'] ?? '') !== '' ? (int) $input['usage_limit'] : null;
    $validDays = max(1, (int) ($input['valid_days'] ?? 30));

    if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $code) || $discVal <= 0) {
        jsonError('Coupon code (3-30 alphanumeric chars) and positive discount value are required.', 422);
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $until = $now->modify('+' . $validDays . ' days');

    $ins = $pdo->prepare(
        'INSERT INTO coupons
         (turf_id, code, description, discount_type, discount_value, max_discount_amount, min_booking_amount, usage_limit, per_user_limit, valid_from_utc, valid_until_utc, is_active, created_by)
         VALUES (:tid, :code, :desc, :dtype, :dval, :maxd, :minb, :ulim, 2, :vfrom, :vuntil, 1, :cby)'
    );
    $ins->execute([
        ':tid'    => $turfId,
        ':code'   => $code,
        ':desc'   => trim((string) ($input['description'] ?? '')) ?: ($code . ' discount'),
        ':dtype'  => in_array($discType, ['flat', 'percent'], true) ? $discType : 'percent',
        ':dval'   => $discVal,
        ':maxd'   => $maxDisc,
        ':minb'   => $minAmt,
        ':ulim'   => $usageLimit,
        ':vfrom'  => $now->format('Y-m-d H:i:s'),
        ':vuntil' => $until->format('Y-m-d H:i:s'),
        ':cby'    => $user['id'],
    ]);

    $cid = (int) $pdo->lastInsertId();
    recordAuditLog($user['id'], $user['role'], 'coupon.created', 'coupons', $cid, null, ['code' => $code]);
    jsonSuccess(['coupon_id' => $cid], 201);
}

if ($action === 'toggle_coupon') {
    $couponId = (int) ($input['coupon_id'] ?? 0);
    $pdo->prepare('UPDATE coupons SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id AND turf_id = :tid')
        ->execute([':id' => $couponId, ':tid' => $turfId]);
    recordAuditLog($user['id'], $user['role'], 'coupon.toggled', 'coupons', $couponId);
    jsonSuccess(['toggled' => true]);
}

jsonError('Unsupported action.', 422);
