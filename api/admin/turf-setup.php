<?php
/**
 * GET/POST /api/admin/turf-setup.php
 * Manage venue profile, hours, sports, amenities, pitches, holidays/blocks, and secure photo uploads.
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

    $turfStmt = $pdo->prepare('SELECT * FROM turfs WHERE id = :tid LIMIT 1');
    $turfStmt->execute([':tid' => $turfId]);
    $turf = $turfStmt->fetch();

    $pitches = $pdo->prepare('SELECT * FROM pitches WHERE turf_id = :tid ORDER BY sort_order ASC, id ASC');
    $pitches->execute([':tid' => $turfId]);

    $allSports = $pdo->query('SELECT * FROM sports WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
    $selSports = $pdo->prepare('SELECT sport_id FROM turf_sports WHERE turf_id = :tid');
    $selSports->execute([':tid' => $turfId]);

    $allAmenities = $pdo->query('SELECT * FROM amenities WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
    $selAmenities = $pdo->prepare('SELECT amenity_id FROM turf_amenities WHERE turf_id = :tid');
    $selAmenities->execute([':tid' => $turfId]);

    $images = $pdo->prepare('SELECT * FROM turf_images WHERE turf_id = :tid ORDER BY is_primary DESC, sort_order ASC');
    $images->execute([':tid' => $turfId]);

    $blocks = $pdo->prepare(
        'SELECT bs.*, p.name AS pitch_name FROM blocked_slots bs
         LEFT JOIN pitches p ON p.id = bs.pitch_id
         WHERE bs.turf_id = :tid AND bs.end_utc >= UTC_TIMESTAMP()
         ORDER BY bs.start_utc ASC LIMIT 50'
    );
    $blocks->execute([':tid' => $turfId]);

    jsonSuccess([
        'turf'             => $turf,
        'pitches'          => $pitches->fetchAll(),
        'all_sports'       => $allSports,
        'selected_sports'  => array_map('intval', $selSports->fetchAll(PDO::FETCH_COLUMN)),
        'all_amenities'    => $allAmenities,
        'selected_amenities'=> array_map('intval', $selAmenities->fetchAll(PDO::FETCH_COLUMN)),
        'images'           => $images->fetchAll(),
        'blocked_slots'    => $blocks->fetchAll(),
    ]);
}

requireHttpMethod('POST');
requireCsrf();

$isMultipart = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
$input = $isMultipart ? $_POST : getJsonInput();
$turfId = isset($input['turf_id']) ? (int) $input['turf_id'] : 1;
$action = (string) ($input['action'] ?? '');

$user = requireTurfAccess($turfId);
if (!in_array($user['role'], [ROLE_OWNER, ROLE_SUPER_ADMIN], true)) {
    jsonError('Forbidden.', 403);
}

if ($action === 'upload_image') {
    if (empty($_FILES['photo']) || !is_array($_FILES['photo'])) {
        jsonError('Please select an image file.', 422);
    }

    $file = $_FILES['photo'];
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        jsonError('Upload failed with error code ' . (int) $file['error'], 400);
    }
    if ((int) $file['size'] > MAX_UPLOAD_SIZE_BYTES) {
        jsonError('Image size must be 5 MB or less.', 422);
    }

    $tmpPath = (string) $file['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowedMimes[$mime])) {
        jsonError('Only JPG, PNG, and WebP images are allowed.', 422);
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        jsonError('Uploaded file is not a valid image.', 422);
    }

    $uploadDir = UPLOADS_PATH . DIRECTORY_SEPARATOR . 'turfs';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        jsonError('Failed to prepare upload storage.', 500);
    }

    $randName = bin2hex(random_bytes(16));
    $targetExt = $allowedMimes[$mime];
    $savedRelative = 'uploads/turfs/' . $randName . '.' . $targetExt;
    $destPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $savedRelative);

    // Resize & re-encode with GD when available (strips EXIF and enforces max 1400px width)
    $resized = false;
    if (function_exists('imagecreatetruecolor')) {
        $srcImg = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png'  => @imagecreatefrompng($tmpPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default      => false,
        };
        if ($srcImg !== false) {
            $w = imagesx($srcImg);
            $h = imagesy($srcImg);
            $maxW = 1400;
            $newW = $w > $maxW ? $maxW : $w;
            $newH = (int) round($h * ($newW / max(1, $w)));
            $dst = imagecreatetruecolor($newW, $newH);
            imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $newW, $newH, $w, $h);

            if (function_exists('imagewebp')) {
                $targetExt = 'webp';
                $savedRelative = 'uploads/turfs/' . $randName . '.webp';
                $destPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $savedRelative);
                $resized = imagewebp($dst, $destPath, 82);
            } else {
                $targetExt = 'jpg';
                $savedRelative = 'uploads/turfs/' . $randName . '.jpg';
                $destPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $savedRelative);
                $resized = imagejpeg($dst, $destPath, 85);
            }
            imagedestroy($srcImg);
            imagedestroy($dst);
        }
    }

    if (!$resized && !move_uploaded_file($tmpPath, $destPath)) {
        jsonError('Failed to store uploaded image.', 500);
    }

    $alt = trim((string) ($input['alt_text'] ?? 'Turf venue photo'));
    $ins = $pdo->prepare(
        'INSERT INTO turf_images (turf_id, file_path, alt_text, is_primary, sort_order)
         VALUES (:tid, :path, :alt, 0, 10)'
    );
    $ins->execute([
        ':tid'  => $turfId,
        ':path' => $savedRelative,
        ':alt'  => mb_substr($alt !== '' ? $alt : 'Turf venue photo', 0, 160),
    ]);

    recordAuditLog($user['id'], $user['role'], 'turf.image_uploaded', 'turf_images', (int) $pdo->lastInsertId());
    jsonSuccess(['file_path' => $savedRelative], 201);
}

if ($action === 'set_primary_image') {
    $imgId = (int) ($input['image_id'] ?? 0);
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE turf_images SET is_primary = 0 WHERE turf_id = :tid')->execute([':tid' => $turfId]);
    $pdo->prepare('UPDATE turf_images SET is_primary = 1 WHERE id = :id AND turf_id = :tid')->execute([':id' => $imgId, ':tid' => $turfId]);
    $pdo->commit();
    jsonSuccess(['primary_set' => true]);
}

if ($action === 'delete_image') {
    $imgId = (int) ($input['image_id'] ?? 0);
    $sel = $pdo->prepare('SELECT file_path FROM turf_images WHERE id = :id AND turf_id = :tid LIMIT 1');
    $sel->execute([':id' => $imgId, ':tid' => $turfId]);
    $row = $sel->fetch();
    if ($row) {
        $pdo->prepare('DELETE FROM turf_images WHERE id = :id')->execute([':id' => $imgId]);
        if (str_starts_with((string) $row['file_path'], 'uploads/')) {
            $abs = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $row['file_path']);
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }
    jsonSuccess(['deleted' => true]);
}

if ($action === 'save_turf') {
    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare(
            'UPDATE turfs
             SET name = :name,
                 tagline = :tagline,
                 description = :descr,
                 opening_time = :open_t,
                 closing_time = :close_t,
                 has_floodlights = :flood,
                 floodlight_start_time = :fstart,
                 rules = :rules,
                 cancellation_policy_text = :ctext,
                 allow_advance_deposit = :adv,
                 advance_deposit_pct = :adv_pct
             WHERE id = :tid'
        );
        $upd->execute([
            ':name'    => trim((string) ($input['name'] ?? 'Playspots')),
            ':tagline' => trim((string) ($input['tagline'] ?? '')),
            ':descr'   => trim((string) ($input['description'] ?? '')),
            ':open_t'  => (string) ($input['opening_time'] ?? '06:00:00'),
            ':close_t' => (string) ($input['closing_time'] ?? '23:00:00'),
            ':flood'   => !empty($input['has_floodlights']) ? 1 : 0,
            ':fstart'  => trim((string) ($input['floodlight_start_time'] ?? '')) ?: null,
            ':rules'   => trim((string) ($input['rules'] ?? '')),
            ':ctext'   => trim((string) ($input['cancellation_policy_text'] ?? '')),
            ':adv'     => !empty($input['allow_advance_deposit']) ? 1 : 0,
            ':adv_pct' => max(10.0, min(90.0, (float) ($input['advance_deposit_pct'] ?? 30))),
            ':tid'     => $turfId,
        ]);

        if (is_array($input['sport_ids'] ?? null)) {
            $pdo->prepare('DELETE FROM turf_sports WHERE turf_id = :tid')->execute([':tid' => $turfId]);
            $insS = $pdo->prepare('INSERT INTO turf_sports (turf_id, sport_id) VALUES (:tid, :sid)');
            foreach ($input['sport_ids'] as $sid) {
                $insS->execute([':tid' => $turfId, ':sid' => (int) $sid]);
            }
        }

        if (is_array($input['amenity_ids'] ?? null)) {
            $pdo->prepare('DELETE FROM turf_amenities WHERE turf_id = :tid')->execute([':tid' => $turfId]);
            $insA = $pdo->prepare('INSERT INTO turf_amenities (turf_id, amenity_id) VALUES (:tid, :aid)');
            foreach ($input['amenity_ids'] as $aid) {
                $insA->execute([':tid' => $turfId, ':aid' => (int) $aid]);
            }
        }

        $pdo->commit();
        recordAuditLog($user['id'], $user['role'], 'turf.updated', 'turfs', $turfId);
        jsonSuccess(['saved' => true]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError('Failed to save turf settings.', 500);
    }
}

if ($action === 'save_pitch') {
    $pitchId = isset($input['pitch_id']) && (int) $input['pitch_id'] > 0 ? (int) $input['pitch_id'] : 0;
    $name = trim((string) ($input['name'] ?? ''));
    $basePrice = (float) ($input['base_price'] ?? 0);
    $parentId = !empty($input['parent_pitch_id']) ? (int) $input['parent_pitch_id'] : null;
    $pitchType = (string) ($input['pitch_type'] ?? '5v5');
    $sizeLabel = trim((string) ($input['size_label'] ?? ''));
    $capacity = max(2, (int) ($input['capacity'] ?? 10));
    $isActive = isset($input['is_active']) ? (!empty($input['is_active']) ? 1 : 0) : 1;

    if ($name === '' || $basePrice <= 0) {
        jsonError('Pitch name and positive base price are required.', 422);
    }

    if ($pitchId > 0) {
        $pdo->prepare(
            'UPDATE pitches
             SET name = :name, base_price = :bp, parent_pitch_id = :parent, pitch_type = :ptype,
                 size_label = :sz, capacity = :cap, is_active = :act
             WHERE id = :id AND turf_id = :tid'
        )->execute([
            ':name'   => $name,
            ':bp'     => $basePrice,
            ':parent' => $parentId === $pitchId ? null : $parentId,
            ':ptype'  => $pitchType,
            ':sz'     => $sizeLabel,
            ':cap'    => $capacity,
            ':act'    => $isActive,
            ':id'     => $pitchId,
            ':tid'    => $turfId,
        ]);
        recordAuditLog($user['id'], $user['role'], 'pitch.updated', 'pitches', $pitchId);
        jsonSuccess(['pitch_id' => $pitchId]);
    }

    $ins = $pdo->prepare(
        'INSERT INTO pitches (turf_id, parent_pitch_id, name, pitch_type, size_label, capacity, base_price, is_active, sort_order)
         VALUES (:tid, :parent, :name, :ptype, :sz, :cap, :bp, 1, 10)'
    );
    $ins->execute([
        ':tid'    => $turfId,
        ':parent' => $parentId,
        ':name'   => $name,
        ':ptype'  => $pitchType,
        ':sz'     => $sizeLabel,
        ':cap'    => $capacity,
        ':bp'     => $basePrice,
    ]);
    $newPid = (int) $pdo->lastInsertId();
    recordAuditLog($user['id'], $user['role'], 'pitch.created', 'pitches', $newPid);
    jsonSuccess(['pitch_id' => $newPid], 201);
}

jsonError('Unsupported action.', 422);
