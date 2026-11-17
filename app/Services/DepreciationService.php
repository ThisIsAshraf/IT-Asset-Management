<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

final class DepreciationService
{
    /**
     * Default Useful Lifespans (in months) by Category Code when no custom override is saved.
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
     * Resolve base Useful Lifespan (in months) configured for a category code.
     */
    public static function getCategoryLifeMonths(int $categoryCode): int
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
     * Resolve effective Useful Lifespan (in months) & Salvage Floor % for a specific asset:
     * 1. Explicit per-asset `useful_life_months` override (highest priority)
     * 2. Condition-based scaling (`fair` / Refurbished = 67% lifespan & 5% salvage; `damaged` = 50% lifespan & 0% salvage)
     * 3. Category default lifespan & 10% salvage floor
     *
     * @return array{months: int, salvage_pct: float, basis: string}
     */
    public static function resolveAssetPolicy(
        int $categoryCode,
        string $conditionStatus = 'good',
        ?int $customLifeMonths = null
    ): array {
        $catMonths = self::getCategoryLifeMonths($categoryCode);
        $cond      = strtolower(trim($conditionStatus));

        $salvagePct = match ($cond) {
            'fair'    => 0.05, // Refurbished / Used: 5% residual floor
            'damaged' => 0.00, // Damaged: depreciates to 0
            default   => 0.10, // New / Good: 10% residual floor
        };

        if ($customLifeMonths !== null && $customLifeMonths >= 1 && $customLifeMonths <= 360) {
            return [
                'months'      => $customLifeMonths,
                'salvage_pct' => $salvagePct,
                'basis'       => 'Custom Asset Override',
            ];
        }

        if ($cond === 'fair') {
            return [
                'months'      => max(6, (int)round($catMonths * (2 / 3))), // e.g., 36 -> 24 months
                'salvage_pct' => $salvagePct,
                'basis'       => 'Refurbished / Fair (67% of Category)',
            ];
        }

        if ($cond === 'damaged') {
            return [
                'months'      => max(6, (int)round($catMonths * 0.5)), // e.g., 36 -> 18 months
                'salvage_pct' => $salvagePct,
                'basis'       => 'Damaged Condition (50% of Category)',
            ];
        }

        return [
            'months'      => $catMonths,
            'salvage_pct' => $salvagePct,
            'basis'       => 'Category Standard (' . ucfirst($cond ?: 'good') . ')',
        ];
    }

    /**
     * Straight-Line Depreciation Calculation with per-asset lifespan & condition support.
     */
    public static function calculate(
        float $cost,
        ?string $startDateStr,
        int $categoryCode,
        string $conditionStatus = 'good',
        ?int $customLifeMonths = null
    ): array {
        $policy       = self::resolveAssetPolicy($categoryCode, $conditionStatus, $customLifeMonths);
        $usefulMonths = $policy['months'];
        $salvagePct   = $policy['salvage_pct'];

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
                'salvage_pct'     => (int)round($salvagePct * 100),
                'useful_months'   => $usefulMonths,
                'policy_basis'    => $policy['basis'],
                'age_months'      => $ageMonths,
                'monthly_rate'    => 0.0,
                'accumulated'     => 0.0,
                'current_value'   => 0.0,
                'depreciated_pct' => 0,
            ];
        }

        $salvageValue    = round($cost * $salvagePct, 2);
        $depreciableBase = max(0.0, $cost - $salvageValue);
        $monthlyRate     = $usefulMonths > 0 ? ($depreciableBase / $usefulMonths) : 0.0;

        $accumulated    = min($depreciableBase, round($monthlyRate * $ageMonths, 2));
        $currentValue   = max($salvageValue, round($cost - $accumulated, 2));
        $depreciatedPct = $cost > 0 ? (int)round(($accumulated / $cost) * 100) : 0;

        return [
            'initial_cost'    => $cost,
            'salvage_value'   => $salvageValue,
            'salvage_pct'     => (int)round($salvagePct * 100),
            'useful_months'   => $usefulMonths,
            'policy_basis'    => $policy['basis'],
            'age_months'      => $ageMonths,
            'monthly_rate'    => round($monthlyRate, 2),
            'accumulated'     => $accumulated,
            'current_value'   => $currentValue,
            'depreciated_pct' => min(100, $depreciatedPct),
        ];
    }
}