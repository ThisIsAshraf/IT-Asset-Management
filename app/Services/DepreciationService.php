<?php

namespace App\Services;

use DateTimeImmutable;

final class DepreciationService
{
    /**
     * Default Useful Lifespans (in months) by Category Code when no custom override is saved:
     * 1: Laptop (36 months / 3 yrs)
     * 2: Monitor (48 months / 4 yrs)
     * 3: Headphone (24 months / 2 yrs)
     * 4: Mini PC (48 months / 4 yrs)
     * 5: Desktop PC (48 months / 4 yrs)
     * 6, 7: Peripherals / Accessories (24 months / 2 yrs)
     * 8: Printer (60 months / 5 yrs)
     * 9: Networking (60 months / 5 yrs)
     */
    public static function getDefaultLifeMonths(int $categoryCode): int
    {
        return match ($categoryCode) {
            1       => 36,
            2, 4, 5 => 48,
            3, 6, 7 => 24,
            8, 9    => 60,
            default => 36,
        };
    }

    /**
     * Resolve effective Useful Lifespan (in months) for a category code, checking custom setting overrides first.
     */
    public static function getUsefulLifeMonths(int $categoryCode): int
    {
        $custom = function_exists('setting')
            ? (int)setting('category_lifespan_' . $categoryCode, '0')
            : 0;

        if ($custom >= 1 && $custom <= 360) {
            return $custom;
        }

        return self::getDefaultLifeMonths($categoryCode);
    }

    /**
     * Straight-Line Depreciation Calculation.
     * Salvage value default is 10% of purchase cost.
     */
    public static function calculate(float $cost, ?string $startDateStr, int $categoryCode): array
    {
        $usefulMonths = self::getUsefulLifeMonths($categoryCode);

        $startDate = $startDateStr ? new DateTimeImmutable($startDateStr) : new DateTimeImmutable();
        $now       = new DateTimeImmutable();
        $interval  = $startDate->diff($now);
        $ageMonths = ($interval->y * 12) + $interval->m;
        if ($now < $startDate) {
            $ageMonths = 0;
        }

        if ($cost <= 0.0) {
            return [
                'initial_cost'    => 0.0,
                'salvage_value'   => 0.0,
                'useful_months'   => $usefulMonths,
                'age_months'      => $ageMonths,
                'monthly_rate'    => 0.0,
                'accumulated'     => 0.0,
                'current_value'   => 0.0,
                'depreciated_pct' => 0,
            ];
        }

        $salvageValue    = round($cost * 0.10, 2); // 10% residual salvage floor
        $depreciableBase = max(0.0, $cost - $salvageValue);
        $monthlyRate     = $usefulMonths > 0 ? ($depreciableBase / $usefulMonths) : 0.0;

        $accumulated    = min($depreciableBase, round($monthlyRate * $ageMonths, 2));
        $currentValue   = max($salvageValue, round($cost - $accumulated, 2));
        $depreciatedPct = $cost > 0 ? (int)round(($accumulated / $cost) * 100) : 0;

        return [
            'initial_cost'    => $cost,
            'salvage_value'   => $salvageValue,
            'useful_months'   => $usefulMonths,
            'age_months'      => $ageMonths,
            'monthly_rate'    => round($monthlyRate, 2),
            'accumulated'     => $accumulated,
            'current_value'   => $currentValue,
            'depreciated_pct' => min(100, $depreciatedPct),
        ];
    }
}