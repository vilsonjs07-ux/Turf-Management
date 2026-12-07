<?php
/**
 * Pricing Engine: evaluates base pitch rates, time-of-day/weekday/weekend/
 * floodlight/date-override rules in the turf's local timezone, GST breakdown,
 * coupons, advance deposits, and platform commission.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

if (!function_exists('loadActivePricingRules')) {
    /**
     * Fetch active pricing rules for a turf (sorted by priority ASC, id ASC).
     *
     * @return array<int, array<string, mixed>>
     */
    function loadActivePricingRules(int $turfId): array
    {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, turf_id, pitch_id, name, rule_type, day_of_week_mask,
                    specific_date, start_time, end_time, adjustment_type,
                    adjustment_value, priority, is_stackable
             FROM pricing_rules
             WHERE turf_id = :turf_id AND is_active = 1
             ORDER BY priority ASC, id ASC'
        );
        $stmt->execute([':turf_id' => $turfId]);
        return $stmt->fetchAll();
    }
}

if (!function_exists('calculateSlotPrice')) {
    /**
     * Compute exact price for a single slot on a pitch in the turf's local timezone.
     *
     * @param array<int, array<string, mixed>> $allTurfRules
     * @return array{
     *   base_price: float,
     *   surcharge_amount: float,
     *   final_price: float,
     *   is_peak: bool,
     *   has_floodlight_charge: bool,
     *   applied_rules: array<int, array<string, mixed>>
     * }
     */
    function calculateSlotPrice(
        int $pitchId,
        float $basePrice,
        DateTimeImmutable $localSlotStart,
        array $allTurfRules
    ): array {
        $localDate = $localSlotStart->format('Y-m-d');
        $localTime = $localSlotStart->format('H:i:s');
        // ISO-8601 day of week: 1 (Mon) .. 7 (Sun) -> bitmask 1, 2, 4, 8, 16, 32, 64
        $dayBit = 1 << ((int) $localSlotStart->format('N') - 1);

        // Separate date-specific overrides from recurring rules so overrides take precedence
        $matchingOverrides = [];
        $matchingRecurring = [];

        foreach ($allTurfRules as $rule) {
            if ($rule['pitch_id'] !== null && (int) $rule['pitch_id'] !== $pitchId) {
                continue;
            }

            if (!empty($rule['specific_date'])) {
                if ($rule['specific_date'] !== $localDate) {
                    continue;
                }
            } elseif ($rule['day_of_week_mask'] !== null) {
                if (((int) $rule['day_of_week_mask'] & $dayBit) === 0) {
                    continue;
                }
            }

            if (!empty($rule['start_time']) && !empty($rule['end_time'])) {
                $rStart = (string) $rule['start_time'];
                $rEnd = (string) $rule['end_time'];
                if ($rStart <= $rEnd) {
                    if ($localTime < $rStart || $localTime >= $rEnd) {
                        continue;
                    }
                } else {
                    // Overnight window support (e.g. 22:00 - 02:00)
                    if ($localTime < $rStart && $localTime >= $rEnd) {
                        continue;
                    }
                }
            }

            if (in_array($rule['rule_type'], ['date_override', 'holiday'], true) || !empty($rule['specific_date'])) {
                $matchingOverrides[] = $rule;
            } else {
                $matchingRecurring[] = $rule;
            }
        }

        $orderedCandidates = array_merge($matchingOverrides, $matchingRecurring);

        $runningPrice = $basePrice;
        $appliedRules = [];
        $isPeak = false;
        $hasFloodlight = false;

        foreach ($orderedCandidates as $rule) {
            $adjType = (string) $rule['adjustment_type'];
            $adjVal = (float) $rule['adjustment_value'];
            $delta = 0.0;

            switch ($adjType) {
                case 'fixed_price':
                    $delta = round($adjVal - $runningPrice, 2);
                    $runningPrice = $adjVal;
                    break;
                case 'flat_add':
                    $delta = round($adjVal, 2);
                    $runningPrice += $delta;
                    break;
                case 'flat_subtract':
                    $delta = round(-$adjVal, 2);
                    $runningPrice += $delta;
                    break;
                case 'percent_add':
                    $delta = round($basePrice * ($adjVal / 100.0), 2);
                    $runningPrice += $delta;
                    break;
                case 'percent_subtract':
                    $delta = round(-($basePrice * ($adjVal / 100.0)), 2);
                    $runningPrice += $delta;
                    break;
            }

            if (in_array($rule['rule_type'], ['peak', 'weekend', 'holiday'], true)) {
                $isPeak = true;
            }
            if ($rule['rule_type'] === 'floodlight') {
                $hasFloodlight = true;
            }

            $appliedRules[] = [
                'id'        => (int) $rule['id'],
                'name'      => $rule['name'],
                'rule_type' => $rule['rule_type'],
                'delta'     => $delta,
            ];

            if (!(bool) $rule['is_stackable']) {
                break;
            }
        }

        $finalPrice = max(0.0, round($runningPrice, 2));
        $surcharge = round($finalPrice - $basePrice, 2);

        return [
            'base_price'            => round($basePrice, 2),
            'surcharge_amount'      => $surcharge,
            'final_price'           => $finalPrice,
            'is_peak'               => $isPeak,
            'has_floodlight_charge' => $hasFloodlight,
            'applied_rules'         => $appliedRules,
        ];
    }
}

if (!function_exists('calculateOrderTotals')) {
    /**
     * Compute subtotal, coupon discount, taxable amount, CGST/SGST, total,
     * payable-now amount (full or advance deposit), and platform commission.
     *
     * @return array<string, float>
     */
    function calculateOrderTotals(
        float $subtotal,
        float $discountAmount,
        float $gstRatePct,
        float $commissionPct,
        string $paymentMode,
        float $advanceDepositPct
    ): array {
        $subtotal = round(max(0.0, $subtotal), 2);
        $discount = round(min($subtotal, max(0.0, $discountAmount)), 2);
        $taxable = round($subtotal - $discount, 2);

        $halfGstRate = ($gstRatePct / 2.0) / 100.0;
        $cgst = round($taxable * $halfGstRate, 2);
        $sgst = round($taxable * $halfGstRate, 2);
        $taxTotal = round($cgst + $sgst, 2);
        $grandTotal = round($taxable + $taxTotal, 2);

        $amountDueNow = $grandTotal;
        if ($paymentMode === 'advance_deposit') {
            $amountDueNow = round($grandTotal * ($advanceDepositPct / 100.0), 2);
        } elseif ($paymentMode === 'pay_at_venue') {
            $amountDueNow = 0.0;
        }
        $balanceDue = round(max(0.0, $grandTotal - $amountDueNow), 2);

        $commission = round($taxable * ($commissionPct / 100.0), 2);
        $ownerNet = round(max(0.0, $taxable - $commission), 2);

        return [
            'subtotal_amount'            => $subtotal,
            'discount_amount'            => $discount,
            'taxable_amount'             => $taxable,
            'cgst_amount'                => $cgst,
            'sgst_amount'                => $sgst,
            'tax_amount'                 => $taxTotal,
            'total_amount'               => $grandTotal,
            'amount_due_now'             => $amountDueNow,
            'balance_due'                => $balanceDue,
            'platform_commission_amount' => $commission,
            'owner_net_amount'           => $ownerNet,
        ];
    }
}
