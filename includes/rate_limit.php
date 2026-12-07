<?php
/**
 * DB-backed Rate Limiter.
 *
 * Uses InnoDB row locking (SELECT ... FOR UPDATE) on rate_limits so concurrent
 * brute-force or OTP-flood requests cannot bypass thresholds.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('checkRateLimit')) {
    /**
     * Check and increment a rate-limit bucket.
     *
     * @return array{allowed: bool, remaining: int, retry_after_seconds: int}
     */
    function checkRateLimit(
        string $rateKey,
        int $maxAttempts,
        int $windowSeconds,
        int $blockSeconds = 900,
        bool $increment = true
    ): array {
        $pdo = getDB();
        $nowDt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $nowStr = $nowDt->format('Y-m-d H:i:s');
        $key = substr($rateKey, 0, 191);

        $startedTxn = !$pdo->inTransaction();
        if ($startedTxn) {
            $pdo->beginTransaction();
        }

        try {
            $stmt = $pdo->prepare(
                'SELECT id, attempts, window_start_utc, blocked_until_utc
                 FROM rate_limits
                 WHERE rate_key = :rate_key
                 FOR UPDATE'
            );
            $stmt->execute([':rate_key' => $key]);
            $row = $stmt->fetch();

            if ($row && !empty($row['blocked_until_utc'])) {
                $blockedUntil = new DateTimeImmutable($row['blocked_until_utc'], new DateTimeZone('UTC'));
                if ($blockedUntil > $nowDt) {
                    if ($startedTxn) {
                        $pdo->commit();
                    }
                    return [
                        'allowed'             => false,
                        'remaining'           => 0,
                        'retry_after_seconds' => $blockedUntil->getTimestamp() - $nowDt->getTimestamp(),
                    ];
                }
            }

            if (!$row) {
                if ($increment) {
                    $ins = $pdo->prepare(
                        'INSERT INTO rate_limits (rate_key, attempts, window_start_utc, blocked_until_utc)
                         VALUES (:rate_key, 1, :window_start, NULL)'
                    );
                    $ins->execute([
                        ':rate_key'     => $key,
                        ':window_start' => $nowStr,
                    ]);
                }
                if ($startedTxn) {
                    $pdo->commit();
                }
                return [
                    'allowed'             => true,
                    'remaining'           => max(0, $maxAttempts - ($increment ? 1 : 0)),
                    'retry_after_seconds' => 0,
                ];
            }

            $windowStart = new DateTimeImmutable($row['window_start_utc'], new DateTimeZone('UTC'));
            $windowExpired = ($nowDt->getTimestamp() - $windowStart->getTimestamp()) >= $windowSeconds;
            $currentAttempts = $windowExpired ? 0 : (int) $row['attempts'];

            if (!$increment) {
                if ($startedTxn) {
                    $pdo->commit();
                }
                return [
                    'allowed'             => $currentAttempts < $maxAttempts,
                    'remaining'           => max(0, $maxAttempts - $currentAttempts),
                    'retry_after_seconds' => 0,
                ];
            }

            $newAttempts = $currentAttempts + 1;
            $newWindowStart = $windowExpired ? $nowStr : $row['window_start_utc'];
            $blockedUntilStr = null;
            $allowed = true;
            $retryAfter = 0;

            if ($newAttempts > $maxAttempts) {
                $allowed = false;
                $blockedUntilStr = $nowDt->modify('+' . $blockSeconds . ' seconds')->format('Y-m-d H:i:s');
                $retryAfter = $blockSeconds;
            }

            $upd = $pdo->prepare(
                'UPDATE rate_limits
                 SET attempts = :attempts,
                     window_start_utc = :window_start,
                     blocked_until_utc = :blocked_until
                 WHERE id = :id'
            );
            $upd->execute([
                ':attempts'      => $newAttempts,
                ':window_start'  => $newWindowStart,
                ':blocked_until' => $blockedUntilStr,
                ':id'            => (int) $row['id'],
            ]);

            if ($startedTxn) {
                $pdo->commit();
            }

            return [
                'allowed'             => $allowed,
                'remaining'           => $allowed ? max(0, $maxAttempts - $newAttempts) : 0,
                'retry_after_seconds' => $retryAfter,
            ];
        } catch (Throwable $e) {
            if ($startedTxn && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

if (!function_exists('clearRateLimit')) {
    function clearRateLimit(string $rateKey): void
    {
        $pdo = getDB();
        $stmt = $pdo->prepare('DELETE FROM rate_limits WHERE rate_key = :rate_key');
        $stmt->execute([':rate_key' => substr($rateKey, 0, 191)]);
    }
}
