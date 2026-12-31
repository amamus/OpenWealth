<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Investment;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Investment compounding with effective annual returns converted to monthly
 * rates: monthly_return = (1 + annual)^(1/12) - 1.
 *
 * Conventions (documented in FINANCIAL_MODEL.md):
 * - Contributions are end-of-month: growth is applied to the previous balance,
 *   then the contribution is added; a month-1 contribution earns no month-1 interest.
 * - The balance is rounded half-up to cents after growth each month (posting checkpoint).
 * - Negative monthly contributions represent withdrawals (supported from Milestone 2).
 * - Returns are assumptions, never guarantees.
 */
final class InvestmentProjector
{
    public function monthlyRate(float $effectiveAnnualReturn): float
    {
        if (!is_finite($effectiveAnnualReturn)) {
            throw new \InvalidArgumentException('effectiveAnnualReturn must be finite');
        }
        if ($effectiveAnnualReturn <= -1.0) {
            throw new \InvalidArgumentException('effectiveAnnualReturn must be > -1.0');
        }
        return pow(1 + $effectiveAnnualReturn, 1 / 12) - 1;
    }

    /** @return list<int> monthly balances in cents */
    public function projectMonthly(int $initialBalanceCents, int $monthlyContributionCents, float $effectiveAnnualReturn, int $months): array
    {
        MonetaryMath::validate($initialBalanceCents, $monthlyContributionCents);
        if ($initialBalanceCents < 0) {
            throw new \InvalidArgumentException('initialBalanceCents must be >= 0');
        }
        if ($months < 0) {
            throw new \InvalidArgumentException('months must be >= 0');
        }

        $rm = $this->monthlyRate($effectiveAnnualReturn);
        $balance = $initialBalanceCents;
        $balances = [];

        for ($month = 0; $month < $months; $month++) {
            $grown = MonetaryMath::post($balance * (1 + $rm));
            $balance = MonetaryMath::add($grown, $monthlyContributionCents);
            $balances[] = $balance;
        }

        return $balances;
    }
}
