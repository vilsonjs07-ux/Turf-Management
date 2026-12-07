<?php
/**
 * POST /api/reviews/create.php
 * Submits a player review for a completed booking and updates turf rating stats.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

requireHttpMethod('POST');
requireCsrf();

$user = requireAuth();
$input = getJsonInput();

$bookingCode = trim((string) ($input['booking_code'] ?? ''));
$rating = isset($input['rating']) ? (int) $input['rating'] : 0;
$title = trim((string) ($input['title'] ?? ''));
$comment = trim((string) ($input['comment'] ?? ''));

if ($bookingCode === '' || $rating < 1 || $rating > 5) {
    jsonError('Booking code and a rating between 1 and 5 are required.', 422);
}

$pdo = getDB();
$nowUtc = utcNow();

$pdo->beginTransaction();
try {
    $bStmt = $pdo->prepare(
        'SELECT id, turf_id, user_id, status, end_utc
         FROM bookings
         WHERE booking_code = :code
         LIMIT 1
         FOR UPDATE'
    );
    $bStmt->execute([':code' => $bookingCode]);
    $booking = $bStmt->fetch();

    if (!$booking) {
        throw new InvalidArgumentException('Booking not found.');
    }
    if ((int) $booking['user_id'] !== $user['id']) {
        throw new RuntimeException('Forbidden.');
    }

    $eligible = $booking['status'] === BOOKING_COMPLETED
        || (in_array($booking['status'], [BOOKING_CONFIRMED, BOOKING_CHECKED_IN], true) && $booking['end_utc'] <= $nowUtc);

    if (!$eligible) {
        throw new DomainException('You can review only after your booked session has completed.');
    }

    if ($booking['status'] !== BOOKING_COMPLETED) {
        $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE id = :id")
            ->execute([':id' => (int) $booking['id']]);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM reviews WHERE booking_id = :bid LIMIT 1');
    $dupStmt->execute([':bid' => (int) $booking['id']]);
    if ($dupStmt->fetch()) {
        throw new DomainException('You have already submitted a review for this booking.');
    }

    $ins = $pdo->prepare(
        'INSERT INTO reviews (turf_id, booking_id, user_id, rating, title, comment, is_visible)
         VALUES (:tid, :bid, :uid, :rating, :title, :comment, 1)'
    );
    $ins->execute([
        ':tid'     => (int) $booking['turf_id'],
        ':bid'     => (int) $booking['id'],
        ':uid'     => $user['id'],
        ':rating'  => $rating,
        ':title'   => $title !== '' ? mb_substr($title, 0, 120) : null,
        ':comment' => $comment !== '' ? mb_substr($comment, 0, 1500) : null,
    ]);

    // Recalculate aggregate turf rating cleanly
    $aggStmt = $pdo->prepare(
        'SELECT COALESCE(AVG(rating), 0) AS avg_r, COUNT(*) AS cnt
         FROM reviews
         WHERE turf_id = :tid AND is_visible = 1'
    );
    $aggStmt->execute([':tid' => (int) $booking['turf_id']]);
    $agg = $aggStmt->fetch();

    $updTurf = $pdo->prepare(
        'UPDATE turfs SET avg_rating = :avg_r, review_count = :cnt WHERE id = :tid'
    );
    $updTurf->execute([
        ':avg_r' => round((float) $agg['avg_r'], 2),
        ':cnt'   => (int) $agg['cnt'],
        ':tid'   => (int) $booking['turf_id'],
    ]);

    $pdo->commit();

    jsonSuccess([
        'rating'       => $rating,
        'avg_rating'   => round((float) $agg['avg_r'], 2),
        'review_count' => (int) $agg['cnt'],
    ], 201);
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 409);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 422);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e->getMessage(), 403);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[Create Review Error] ' . $e->getMessage());
    jsonError('Could not save review.', 500);
}
