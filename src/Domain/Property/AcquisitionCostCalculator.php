<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Property acquisition costs. Transaction costs are never part of the market
 * value of the acquired property (MasterImplementationPrompt.md section 14).
 * All amounts are integer cents.
 */
final class AcquisitionCostCalculator
{
    /** @return array{priceCents: int, costsCents: int} */
    public function priceFromTotalBudget(int $totalBudgetCents, float $costRate): array
    {
        if (!is_finite($costRate)) {
            throw new \InvalidArgumentException('costRate must be finite');
        }
        MonetaryMath::validate($totalBudgetCents);
        if ($totalBudgetCents <= 0) {
            throw new \InvalidArgumentException('totalBudgetCents must be > 0');
        }
        if ($costRate < 0.0) {
            throw new \InvalidArgumentException('costRate must be >= 0');
        }
        $priceCents = MonetaryMath::post($totalBudgetCents / (1 + $costRate));
        if ($priceCents <= 0) {
            throw new \InvalidArgumentException('Derived purchase price must be > 0');
        }
        return [
            'priceCents' => $priceCents,
            // Costs derive from the budget so price + costs always equal the budget exactly.
            'costsCents' => $totalBudgetCents - $priceCents,
        ];
    }

    public function totalBudgetFromPrice(int $priceCents, float $costRate): int
    {
        if (!is_finite($costRate)) {
            throw new \InvalidArgumentException('costRate must be finite');
        }
        MonetaryMath::validate($priceCents);
        if ($priceCents <= 0) {
            throw new \InvalidArgumentException('priceCents must be > 0');
        }
        if ($costRate < 0.0) {
            throw new \InvalidArgumentException('costRate must be >= 0');
        }
        return MonetaryMath::post($priceCents * (1 + $costRate));
    }
}
