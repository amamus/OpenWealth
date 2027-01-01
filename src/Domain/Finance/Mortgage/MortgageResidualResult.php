<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/** Explicit residual/payoff state; null never means numeric zero. */
final class MortgageResidualResult
{
    /** @param list<AmortizationEntry> $entries */
    public function __construct(
        public readonly string $state,
        public readonly ?int $residualCents,
        public readonly ?int $payoffMonth,
        public readonly ?int $finalPaymentCents,
        public readonly int $requestedMonth,
        public readonly ?int $evaluatedThroughMonth,
        public readonly bool $assumptionRequired,
        public readonly array $entries,
        public readonly string $engineVersion,
    ) {
        if (!in_array($state, ['repaid', 'beyond_horizon', 'fixation_limited', 'infeasible'], true)) {
            throw new \InvalidArgumentException('Invalid mortgage residual state');
        }
        if ($requestedMonth <= 0 || ($evaluatedThroughMonth !== null && $evaluatedThroughMonth <= 0)) {
            throw new \InvalidArgumentException('Invalid mortgage residual month');
        }
        if ($residualCents !== null) {
            MonetaryMath::validate($residualCents);
        }
        if ($finalPaymentCents !== null) {
            MonetaryMath::validate($finalPaymentCents);
        }
        if (!array_is_list($entries)) {
            throw new \InvalidArgumentException('Mortgage entries must be a list');
        }
        foreach ($entries as $entry) {
            if (!$entry instanceof AmortizationEntry) {
                throw new \InvalidArgumentException('Invalid mortgage entry');
            }
        }
        if ($engineVersion === '') {
            throw new \InvalidArgumentException('Engine version is required');
        }
    }
}
