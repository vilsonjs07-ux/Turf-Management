<?php
/**
 * GET/POST /api/admin/staff.php
 * Manage ground staff accounts and granular JSON permissions (Owner / Super Admin).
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

    $stmt = $pdo->prepare(
        'SELECT s.id, s.turf_id, s.user_id, s.role_title, s.permissions_json, s.is_active,
                u.full_name, u.email, u.phone, u.status AS user_status
         FROM staff s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.turf_id = :tid
         ORDER BY s.id ASC'
    );
    $stmt->execute([':tid' => $turfId]);
    $rows = array_map(static function (array $r): array {
        $r['permissions'] = json_decode((string) $r['permissions_json'], true) ?: [];
        unset($r['permissions_json']);
        return $r;
    }, $stmt->fetchAll());

    jsonSuccess(['staff' => $rows]);
}

requireHttpMethod('POST');
requireCsrf();

$input = getJsonInput();
$turfId = (int) ($input['turf_id'] ?? 1);
$action = (string) ($input['action'] ?? '');

$actor = requireTurfAccess($turfId);
if (!in_array($actor['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
    jsonError('Forbidden.', 403);
}

$sanitizePerms = static function (array $raw): array {
    return [
        'calendar_view'  => !empty($raw['calendar_view']),
        'walkin_booking' => !empty($raw['walkin_booking']),
        'checkin'        => !empty($raw['checkin']),
        'block_slots'    => !empty($raw['block_slots']),
        'view_reports'   => !empty($raw['view_reports']),
    ];
};

if ($action === 'add_staff') {
    $name = trim((string) ($input['full_name'] ?? ''));
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $phone = normalizeIndianPhone((string) ($input['phone'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $roleTitle = trim((string) ($input['role_title'] ?? 'Ground Staff'));
    $perms = $sanitizePerms(is_array($input['permissions'] ?? null) ? $input['permissions'] : []);

    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonError('Valid staff name and email are required.', 422);
    }

    $pdo->beginTransaction();
    try {
        $uStmt = $pdo->prepare('SELECT id, role FROM users WHERE email = :email LIMIT 1');
        $uStmt->execute([':email' => $email]);
        $existing = $uStmt->fetch();

        if ($existing) {
            $staffUserId = (int) $existing['id'];
            if ($existing['role'] === ROLE_CUSTOMER) {
                $pdo->prepare("UPDATE users SET role = 'staff' WHERE id = :id")->execute([':id' => $staffUserId]);
            }
        } else {
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('Password must be at least 8 characters for a new staff account.');
            }
            $insU = $pdo->prepare(
                "INSERT INTO users (role, full_name, phone, email, password_hash, is_email_verified, status)
                 VALUES ('staff', :name, :phone, :email, :hash, 1, 'active')"
            );
            $insU->execute([
                ':name'  => $name,
                ':phone' => $phone,
                ':email' => $email,
                ':hash'  => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $staffUserId = (int) $pdo->lastInsertId();
        }

        $insS = $pdo->prepare(
            'INSERT INTO staff (turf_id, user_id, role_title, permissions_json, is_active, added_by_user_id)
             VALUES (:tid, :uid, :title, :perms, 1, :by_uid)
             ON DUPLICATE KEY UPDATE role_title = VALUES(role_title), permissions_json = VALUES(permissions_json), is_active = 1'
        );
        $insS->execute([
            ':tid'    => $turfId,
            ':uid'    => $staffUserId,
            ':title'  => mb_substr($roleTitle ?: 'Ground Staff', 0, 80),
            ':perms'  => json_encode($perms),
            ':by_uid' => $actor['id'],
        ]);

        $pdo->commit();
        recordAuditLog($actor['id'], $actor['role'], 'staff.added', 'staff', $staffUserId, null, ['email' => $email]);
        jsonSuccess(['user_id' => $staffUserId], 201);
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 422);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[Add Staff Error] ' . $e->getMessage());
        jsonError('Could not add staff member.', 500);
    }
}

if ($action === 'update_permissions') {
    $staffId = (int) ($input['staff_id'] ?? 0);
    $perms = $sanitizePerms(is_array($input['permissions'] ?? null) ? $input['permissions'] : []);
    $isActive = !empty($input['is_active']) ? 1 : 0;

    $pdo->prepare('UPDATE staff SET permissions_json = :perms, is_active = :act WHERE id = :id AND turf_id = :tid')
        ->execute([':perms' => json_encode($perms), ':act' => $isActive, ':id' => $staffId, ':tid' => $turfId]);

    recordAuditLog($actor['id'], $actor['role'], 'staff.permissions_updated', 'staff', $staffId, null, $perms);
    jsonSuccess(['updated' => true]);
}

jsonError('Unsupported action.', 422);
