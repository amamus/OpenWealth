<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance;

/**
 * Household balance sheet snapshot. Net wealth = total assets - total liabilities.
 * Amounts are integer cents.
 */
final class BalanceSheet
{
    public function __construct(
        public readonly int $totalAssetsCents,
        public readonly int $totalLiabilitiesCents,
    ) {
        MonetaryMath::validate($totalAssetsCents, $totalLiabilitiesCents);
        if ($totalAssetsCents < 0 || $totalLiabilitiesCents < 0) {
            throw new \InvalidArgumentException('Balance sheet totals must be >= 0');
        }
    }

    public function netWealthCents(): int
    {
        return $this->totalAssetsCents - $this->totalLiabilitiesCents;
    }
}
