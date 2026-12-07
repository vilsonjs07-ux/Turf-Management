<?php
/**
 * GET /api/auth/me.php
 * Returns the authenticated user profile (or null) and active CSRF token.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('GET');

$user = currentUser();
$staffAssignments = [];

if ($user !== null && $user['role'] === ROLE_STAFF) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT s.turf_id, t.name AS turf_name, s.role_title, s.permissions_json
         FROM staff s
         INNER JOIN turfs t ON t.id = s.turf_id
         WHERE s.user_id = :uid AND s.is_active = 1'
    );
    $stmt->execute([':uid' => $user['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $staffAssignments[] = [
            'turf_id'     => (int) $row['turf_id'],
            'turf_name'   => $row['turf_name'],
            'role_title'  => $row['role_title'],
            'permissions' => json_decode((string) $row['permissions_json'], true) ?: [],
        ];
    }
}

jsonSuccess([
    'user'              => $user,
    'staff_assignments' => $staffAssignments,
    'csrf_token'        => csrfToken(),
]);
