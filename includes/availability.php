<?php
/**
 * Availability & Double-Booking Prevention Engine.
 *
 * Enforces:
 * - Bidirectional parent_pitch_id overlap blocking (full arena <-> split pitches)
 * - Automatic exclusion of expired pending holds (hold_expires_at_utc <= UTC_TIMESTAMP())
 * - Transactional SELECT ... FOR UPDATE locking before creating 8-minute holds
 */

declare(strict_types=1);

require_once __DIR__ . '/pricing.php';

if (!function_exists('getConflictingPitchIds')) {
    /**
     * Return sorted unique pitch IDs that conflict with $pitchId:
     * itself, its parent_pitch_id (if split), and any child pitches (if parent).
     *
     * @return array<int, int>
     */
    function getConflictingPitchIds(PDO $pdo, int $turfId, int $pitchId): array
    {
        $stmt = $pdo->prepare(
            'SELECT id, parent_pitch_id
             FROM pitches
             WHERE id = :pid AND turf_id = :tid AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':pid' => $pitchId, ':tid' => $turfId]);
        $pitch = $stmt->fetch();

        if (!$pitch) {
            return [];
        }

        $ids = [(int) $pitch['id']];
        if ($pitch['parent_pitch_id'] !== null) {
            $ids[] = (int) $pitch['parent_pitch_id'];
        }

        $childStmt = $pdo->prepare(
            'SELECT id FROM pitches WHERE turf_id = :tid AND parent_pitch_id = :pid AND is_active = 1'
        );
        $childStmt->execute([':tid' => $turfId, ':pid' => $pitchId]);
        foreach ($childStmt->fetchAll() as $child) {
            $ids[] = (int) $child['id'];
        }

        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}

if (!function_exists('generateDaySlotBoundaries')) {
    /**
     * Build local slot boundaries for a given turf and local date (Y-m-d).
     *
     * @return array<int, array{local_start: DateTimeImmutable, local_end: DateTimeImmutable, start_utc: string, end_utc: string}>
     */
    function generateDaySlotBoundaries(array $turf, string $localDateYmd): array
    {
        $tz = new DateTimeZone((string) $turf['timezone']);
        $utcTz = new DateTimeZone('UTC');
        $durationMins = max(30, (int) $turf['slot_duration_mins']);

        $openStr = (string) $turf['opening_time'];
        $closeStr = (string) $turf['closing_time'];

        $startLocal = new DateTimeImmutable($localDateYmd . ' ' . $openStr, $tz);
        $endLocal = new DateTimeImmutable($localDateYmd . ' ' . $closeStr, $tz);
        if ($endLocal <= $startLocal) {
            $endLocal = $endLocal->modify('+1 day');
        }

        $slots = [];
        $cursor = $startLocal;
        while ($cursor->modify('+' . $durationMins . ' minutes') <= $endLocal) {
            $slotEnd = $cursor->modify('+' . $durationMins . ' minutes');
            $slots[] = [
                'local_start' => $cursor,
                'local_end'   => $slotEnd,
                'start_utc'   => $cursor->setTimezone($utcTz)->format('Y-m-d H:i:s'),
                'end_utc'     => $slotEnd->setTimezone($utcTz)->format('Y-m-d H:i:s'),
            ];
            $cursor = $slotEnd;
        }

        return $slots;
    }
}

if (!function_exists('getDaySlotsAvailability')) {
    /**
     * Compute full slot grid with availability status and dynamic pricing for a turf/pitch/date.
     *
     * @return array<string, mixed>
     */
    function getDaySlotsAvailability(int $turfId, int $pitchId, string $localDateYmd): array
    {
        $pdo = getDB();

        $turfStmt = $pdo->prepare(
            "SELECT id, name, slug, timezone, opening_time, closing_time, slot_duration_mins,
                    has_floodlights, floodlight_start_time, allow_advance_deposit,
                    advance_deposit_pct, gst_rate_pct, platform_commission_pct
             FROM turfs
             WHERE id = :tid AND approval_status = 'approved' AND is_active = 1
             LIMIT 1"
        );
        $turfStmt->execute([':tid' => $turfId]);
        $turf = $turfStmt->fetch();
        if (!$turf) {
            throw new InvalidArgumentException('Turf not found or inactive.');
        }

        $pitchStmt = $pdo->prepare(
            'SELECT id, turf_id, parent_pitch_id, name, pitch_type, base_price, size_label, capacity
             FROM pitches
             WHERE id = :pid AND turf_id = :tid AND is_active = 1
             LIMIT 1'
        );
        $pitchStmt->execute([':pid' => $pitchId, ':tid' => $turfId]);
        $pitch = $pitchStmt->fetch();
        if (!$pitch) {
            throw new InvalidArgumentException('Selected pitch not found.');
        }

        $tz = new DateTimeZone((string) $turf['timezone']);
        $dateCheck = DateTimeImmutable::createFromFormat('Y-m-d', $localDateYmd, $tz);
        if ($dateCheck === false || $dateCheck->format('Y-m-d') !== $localDateYmd) {
            throw new InvalidArgumentException('Invalid date format. Expected YYYY-MM-DD.');
        }

        $boundaries = generateDaySlotBoundaries($turf, $localDateYmd);
        if (count($boundaries) === 0) {
            return [
                'turf'  => $turf,
                'pitch' => $pitch,
                'date'  => $localDateYmd,
                'slots' => [],
            ];
        }

        $dayStartUtc = $boundaries[0]['start_utc'];
        $dayEndUtc = $boundaries[count($boundaries) - 1]['end_utc'];
        $nowUtc = utcNow();

        $conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
        $idPh = implode(',', array_fill(0, count($conflictingIds), '?'));

        // Active confirmed/checked_in/completed bookings OR non-expired pending holds
        $busySql = "SELECT bi.start_utc, bi.end_utc, b.status
                    FROM booking_items bi
                    INNER JOIN bookings b ON b.id = bi.booking_id
                    WHERE bi.pitch_id IN ($idPh)
                      AND bi.start_utc < ?
                      AND bi.end_utc > ?
                      AND (
                          b.status IN ('confirmed', 'checked_in', 'completed')
                          OR (b.status = 'pending' AND b.hold_expires_at_utc > ?)
                      )";
        $busyStmt = $pdo->prepare($busySql);
        $busyStmt->execute([...$conflictingIds, $dayEndUtc, $dayStartUtc, $nowUtc]);
        $busyRanges = $busyStmt->fetchAll();

        // Owner/staff blocked slots (turf-wide NULL pitch_id OR conflicting pitch IDs)
        $blockSql = "SELECT start_utc, end_utc, block_type, reason
                     FROM blocked_slots
                     WHERE turf_id = ?
                       AND (pitch_id IS NULL OR pitch_id IN ($idPh))
                       AND start_utc < ?
                       AND end_utc > ?";
        $blockStmt = $pdo->prepare($blockSql);
        $blockStmt->execute([$turfId, ...$conflictingIds, $dayEndUtc, $dayStartUtc]);
        $blockedRanges = $blockStmt->fetchAll();

        $allRules = loadActivePricingRules($turfId);
        $basePrice = (float) $pitch['base_price'];

        $slots = [];
        foreach ($boundaries as $b) {
            $sUtc = $b['start_utc'];
            $eUtc = $b['end_utc'];

            $status = 'available';
            $unavailableReason = null;

            if ($sUtc <= $nowUtc) {
                $status = 'past';
                $unavailableReason = 'Time passed';
            } else {
                foreach ($blockedRanges as $blk) {
                    if ($blk['start_utc'] < $eUtc && $blk['end_utc'] > $sUtc) {
                        $status = 'booked';
                        $unavailableReason = 'Blocked';
                        break;
                    }
                }
                if ($status === 'available') {
                    foreach ($busyRanges as $busy) {
                        if ($busy['start_utc'] < $eUtc && $busy['end_utc'] > $sUtc) {
                            $status = 'booked';
                            $unavailableReason = $busy['status'] === 'pending' ? 'Held' : 'Booked';
                            break;
                        }
                    }
                }
            }

            $pricing = calculateSlotPrice($pitchId, $basePrice, $b['local_start'], $allRules);

            $slots[] = [
                'start_utc'             => $sUtc,
                'end_utc'               => $eUtc,
                'local_start'           => $b['local_start']->format('H:i'),
                'local_end'             => $b['local_end']->format('H:i'),
                'display_label'         => $b['local_start']->format('h:i A'),
                'display_range'         => $b['local_start']->format('h:i A') . ' - ' . $b['local_end']->format('h:i A'),
                'status'                => $status,
                'unavailable_reason'    => $unavailableReason,
                'base_price'            => $pricing['base_price'],
                'surcharge_amount'      => $pricing['surcharge_amount'],
                'final_price'           => $pricing['final_price'],
                'is_peak'               => $pricing['is_peak'],
                'has_floodlight_charge' => $pricing['has_floodlight_charge'],
                'applied_rules'         => $pricing['applied_rules'],
            ];
        }

        return [
            'turf'  => [
                'id'                    => (int) $turf['id'],
                'name'                  => $turf['name'],
                'slug'                  => $turf['slug'],
                'timezone'              => $turf['timezone'],
                'slot_duration_mins'    => (int) $turf['slot_duration_mins'],
                'allow_advance_deposit' => (bool) $turf['allow_advance_deposit'],
                'advance_deposit_pct'   => (float) $turf['advance_deposit_pct'],
                'gst_rate_pct'          => (float) $turf['gst_rate_pct'],
            ],
            'pitch' => [
                'id'              => (int) $pitch['id'],
                'parent_pitch_id' => $pitch['parent_pitch_id'] !== null ? (int) $pitch['parent_pitch_id'] : null,
                'name'            => $pitch['name'],
                'pitch_type'      => $pitch['pitch_type'],
                'base_price'      => $basePrice,
            ],
            'date'  => $localDateYmd,
            'slots' => $slots,
        ];
    }
}

if (!function_exists('createBookingHold')) {
    /**
     * Atomically lock target + parent/child pitch rows, check overlaps, and create
     * a pending 8-minute slot hold in bookings + booking_items.
     *
     * @param array<int, array{start_utc: string, end_utc: string}> $requestedSlots
     * @return array<string, mixed>
     */
    function createBookingHold(
        array $user,
        int $turfId,
        int $pitchId,
        ?int $sportId,
        array $requestedSlots,
        string $paymentMode = 'full_online',
        string $bookingSource = 'online'
    ): array {
        if (count($requestedSlots) === 0 || count($requestedSlots) > 8) {
            throw new InvalidArgumentException('Select between 1 and 8 slots per booking.');
        }

        if (!in_array($paymentMode, ['full_online', 'advance_deposit', 'pay_at_venue'], true)) {
            throw new InvalidArgumentException('Invalid payment mode.');
        }

        $pdo = getDB();
        $pdo->beginTransaction();

        try {
            // 1. Fetch & validate turf (lock happens at conflicting pitch-tree level below)
            $turfStmt = $pdo->prepare(
                "SELECT id, name, slug, timezone, opening_time, closing_time, slot_duration_mins,
                        allow_advance_deposit, advance_deposit_pct, gst_rate_pct, platform_commission_pct
                 FROM turfs
                 WHERE id = :tid AND approval_status = 'approved' AND is_active = 1
                 LIMIT 1"
            );
            $turfStmt->execute([':tid' => $turfId]);
            $turf = $turfStmt->fetch();
            if (!$turf) {
                throw new RuntimeException('Turf is not available for booking.');
            }

            if ($paymentMode === 'advance_deposit' && !(bool) $turf['allow_advance_deposit']) {
                $paymentMode = 'full_online';
            }

            // 2. Resolve and lock all conflicting pitch rows in deterministic ID order
            $conflictingIds = getConflictingPitchIds($pdo, $turfId, $pitchId);
            if (count($conflictingIds) === 0) {
                throw new InvalidArgumentException('Selected pitch does not exist or is inactive.');
            }

            $idPh = implode(',', array_fill(0, count($conflictingIds), '?'));
            $lockPitchesStmt = $pdo->prepare(
                "SELECT id, parent_pitch_id, base_price
                 FROM pitches
                 WHERE turf_id = ? AND id IN ($idPh) AND is_active = 1
                 ORDER BY id ASC
                 FOR UPDATE"
            );
            $lockPitchesStmt->execute([$turfId, ...$conflictingIds]);
            $lockedPitches = $lockPitchesStmt->fetchAll();

            $targetPitch = null;
            foreach ($lockedPitches as $lp) {
                if ((int) $lp['id'] === $pitchId) {
                    $targetPitch = $lp;
                    break;
                }
            }
            if ($targetPitch === null) {
                throw new InvalidArgumentException('Target pitch could not be locked.');
            }

            // 3. Validate sport belongs to turf (if specified)
            if ($sportId !== null) {
                $sportStmt = $pdo->prepare(
                    'SELECT 1 FROM turf_sports WHERE turf_id = :tid AND sport_id = :sid LIMIT 1'
                );
                $sportStmt->execute([':tid' => $turfId, ':sid' => $sportId]);
                if (!$sportStmt->fetch()) {
                    throw new InvalidArgumentException('Selected sport is not offered at this turf.');
                }
            }

            // 4. Normalize and validate every requested slot against turf's local schedule
            $tz = new DateTimeZone((string) $turf['timezone']);
            $utcTz = new DateTimeZone('UTC');
            $nowDt = new DateTimeImmutable('now', $utcTz);
            $nowUtc = $nowDt->format('Y-m-d H:i:s');
            $durationMins = max(30, (int) $turf['slot_duration_mins']);

            $normalizedSlots = [];
            $seenKeys = [];
            $validDayCache = [];

            foreach ($requestedSlots as $slot) {
                $sRaw = trim((string) ($slot['start_utc'] ?? ''));
                $eRaw = trim((string) ($slot['end_utc'] ?? ''));

                $sDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $sRaw, $utcTz);
                $eDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $eRaw, $utcTz);
                if ($sDt === false || $eDt === false || $eDt <= $sDt) {
                    throw new InvalidArgumentException('Invalid slot timestamp.');
                }

                $diffMins = (int) (($eDt->getTimestamp() - $sDt->getTimestamp()) / 60);
                if ($diffMins !== $durationMins) {
                    throw new InvalidArgumentException('Slot duration mismatch.');
                }

                if ($sDt <= $nowDt) {
                    throw new InvalidArgumentException('Cannot book a slot that has already started.');
                }

                $key = $sDt->format('Y-m-d H:i:s');
                if (isset($seenKeys[$key])) {
                    throw new InvalidArgumentException('Duplicate slot selected.');
                }
                $seenKeys[$key] = true;

                // Ensure slot matches an official operating boundary in turf timezone
                $localStart = $sDt->setTimezone($tz);
                $localDate = $localStart->format('Y-m-d');
                if (!isset($validDayCache[$localDate])) {
                    $validDayCache[$localDate] = [];
                    foreach (generateDaySlotBoundaries($turf, $localDate) as $b) {
                        $validDayCache[$localDate][$b['start_utc']] = $b['end_utc'];
                    }
                    // Also check previous local date in case closing time crosses midnight
                    $prevDate = $localStart->modify('-1 day')->format('Y-m-d');
                    foreach (generateDaySlotBoundaries($turf, $prevDate) as $b) {
                        $validDayCache[$localDate][$b['start_utc']] = $b['end_utc'];
                    }
                }

                $sUtcStr = $sDt->format('Y-m-d H:i:s');
                $eUtcStr = $eDt->format('Y-m-d H:i:s');
                if (($validDayCache[$localDate][$sUtcStr] ?? null) !== $eUtcStr) {
                    throw new InvalidArgumentException('Requested slot falls outside turf operating schedule.');
                }

                $normalizedSlots[] = [
                    'start_utc'   => $sUtcStr,
                    'end_utc'     => $eUtcStr,
                    'local_start' => $localStart,
                ];
            }

            usort($normalizedSlots, static fn (array $a, array $b): int => strcmp($a['start_utc'], $b['start_utc']));

            // 5. Overlap check with FOR UPDATE (prevents double booking at DB level)
            $overlapBookingStmt = $pdo->prepare(
                "SELECT bi.id
                 FROM booking_items bi
                 INNER JOIN bookings b ON b.id = bi.booking_id
                 WHERE bi.pitch_id IN ($idPh)
                   AND bi.start_utc < ?
                   AND bi.end_utc > ?
                   AND (
                       b.status IN ('confirmed', 'checked_in', 'completed')
                       OR (b.status = 'pending' AND b.hold_expires_at_utc > ?)
                   )
                 LIMIT 1
                 FOR UPDATE"
            );

            $overlapBlockStmt = $pdo->prepare(
                "SELECT id
                 FROM blocked_slots
                 WHERE turf_id = ?
                   AND (pitch_id IS NULL OR pitch_id IN ($idPh))
                   AND start_utc < ?
                   AND end_utc > ?
                 LIMIT 1
                 FOR UPDATE"
            );

            $allRules = loadActivePricingRules($turfId);
            $basePrice = (float) $targetPitch['base_price'];
            $subtotal = 0.0;
            $pricedItems = [];

            foreach ($normalizedSlots as $ns) {
                $overlapBookingStmt->execute([...$conflictingIds, $ns['end_utc'], $ns['start_utc'], $nowUtc]);
                if ($overlapBookingStmt->fetch()) {
                    throw new DomainException('One or more selected slots were just booked or held by another player.');
                }

                $overlapBlockStmt->execute([$turfId, ...$conflictingIds, $ns['end_utc'], $ns['start_utc']]);
                if ($overlapBlockStmt->fetch()) {
                    throw new DomainException('One or more selected slots are blocked by venue management.');
                }

                $pricing = calculateSlotPrice($pitchId, $basePrice, $ns['local_start'], $allRules);
                $subtotal += $pricing['final_price'];

                $pricedItems[] = [
                    'start_utc'             => $ns['start_utc'],
                    'end_utc'               => $ns['end_utc'],
                    'base_amount'           => $pricing['base_price'],
                    'surcharge_amount'      => $pricing['surcharge_amount'],
                    'item_total'            => $pricing['final_price'],
                    'pricing_snapshot_json' => json_encode([
                        'base'  => $pricing['base_price'],
                        'rules' => $pricing['applied_rules'],
                    ], JSON_UNESCAPED_UNICODE),
                ];
            }

            // 6. Compute GST, Advance Deposit, Commission
            $totals = calculateOrderTotals(
                $subtotal,
                0.0,
                (float) $turf['gst_rate_pct'],
                (float) $turf['platform_commission_pct'],
                $paymentMode,
                (float) $turf['advance_deposit_pct']
            );

            $holdExpiresUtc = $nowDt->modify('+' . SLOT_HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s');
            $bookingStartUtc = $pricedItems[0]['start_utc'];
            $bookingEndUtc = $pricedItems[count($pricedItems) - 1]['end_utc'];
            $bookingCode = sprintf('MHX-%s-%s', $nowDt->format('Ymd'), strtoupper(bin2hex(random_bytes(3))));
            $qrToken = bin2hex(random_bytes(24));

            // 7. Insert pending hold booking + items
            $insBooking = $pdo->prepare(
                'INSERT INTO bookings (
                    booking_code, turf_id, user_id, booked_by_user_id, booking_source,
                    customer_name, customer_phone, customer_email, sport_id,
                    start_utc, end_utc, status, hold_expires_at_utc, payment_mode,
                    subtotal_amount, discount_amount, coupon_id, taxable_amount,
                    cgst_amount, sgst_amount, tax_amount, total_amount,
                    amount_paid, balance_due, platform_commission_amount, owner_net_amount,
                    qr_token
                 ) VALUES (
                    :code, :turf_id, :user_id, :booked_by, :source,
                    :cname, :cphone, :cemail, :sport_id,
                    :start_utc, :end_utc, :status, :hold_exp, :pmode,
                    :subtotal, :discount, NULL, :taxable,
                    :cgst, :sgst, :tax, :total,
                    0.00, :balance_due, :commission, :owner_net,
                    :qr_token
                 )'
            );
            $insBooking->execute([
                ':code'        => $bookingCode,
                ':turf_id'     => $turfId,
                ':user_id'     => $user['id'],
                ':booked_by'   => $user['id'],
                ':source'      => $bookingSource,
                ':cname'       => $user['full_name'],
                ':cphone'      => $user['phone'] ?? '',
                ':cemail'      => $user['email'] ?? null,
                ':sport_id'    => $sportId,
                ':start_utc'   => $bookingStartUtc,
                ':end_utc'     => $bookingEndUtc,
                ':status'      => BOOKING_PENDING,
                ':hold_exp'    => $holdExpiresUtc,
                ':pmode'       => $paymentMode,
                ':subtotal'    => $totals['subtotal_amount'],
                ':discount'    => $totals['discount_amount'],
                ':taxable'     => $totals['taxable_amount'],
                ':cgst'        => $totals['cgst_amount'],
                ':sgst'        => $totals['sgst_amount'],
                ':tax'         => $totals['tax_amount'],
                ':total'       => $totals['total_amount'],
                ':balance_due' => $totals['total_amount'],
                ':commission'  => $totals['platform_commission_amount'],
                ':owner_net'   => $totals['owner_net_amount'],
                ':qr_token'    => $qrToken,
            ]);

            $bookingId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO booking_items (
                    booking_id, pitch_id, start_utc, end_utc,
                    base_amount, surcharge_amount, item_total, pricing_snapshot_json
                 ) VALUES (
                    :booking_id, :pitch_id, :start_utc, :end_utc,
                    :base_amt, :surcharge, :item_total, :snapshot
                 )'
            );

            foreach ($pricedItems as $item) {
                $insItem->execute([
                    ':booking_id' => $bookingId,
                    ':pitch_id'   => $pitchId,
                    ':start_utc'  => $item['start_utc'],
                    ':end_utc'    => $item['end_utc'],
                    ':base_amt'   => $item['base_amount'],
                    ':surcharge'  => $item['surcharge_amount'],
                    ':item_total' => $item['item_total'],
                    ':snapshot'   => $item['pricing_snapshot_json'],
                ]);
            }

            $pdo->commit();

            return [
                'booking_id'             => $bookingId,
                'booking_code'           => $bookingCode,
                'status'                 => BOOKING_PENDING,
                'hold_expires_at_utc'    => $holdExpiresUtc,
                'hold_seconds_remaining' => SLOT_HOLD_MINUTES * 60,
                'payment_mode'           => $paymentMode,
                'totals'                 => $totals,
                'items_count'            => count($pricedItems),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
