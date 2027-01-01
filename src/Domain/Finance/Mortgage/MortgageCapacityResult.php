<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/** Bounded capacity-search outcome with explicit policy/fixation limitations. */
final class MortgageCapacityResult
{
    public function __construct(
        public readonly string $state,
        public readonly ?int $maximumPrincipalCents,
        public readonly ?int $upperBoundCents,
        public readonly ?int $nextCentPrincipalCents,
        public readonly ?MortgageResidualResult $capacityEvaluation,
        public readonly ?MortgageResidualResult $nextCentEvaluation,
        public readonly int $searchIterations,
        public readonly ?int $evaluatedThroughMonth,
        public readonly bool $assumptionRequired,
        public readonly string $engineVersion,
    ) {
        if (!in_array($state, ['optimal', 'policy_capped', 'envelope_capped', 'infeasible', 'fixation_limited'], true)) {
            throw new \InvalidArgumentException('Invalid mortgage capacity state');
        }
        foreach ([$maximumPrincipalCents, $upperBoundCents, $nextCentPrincipalCents] as $amount) {
            if ($amount !== null) {
                MonetaryMath::validate($amount);
                if ($amount <= 0) {
                    throw new \InvalidArgumentException('Capacity principal bounds must be > 0 or null');
                }
            }
        }
        if ($searchIterations < 0 || ($evaluatedThroughMonth !== null && $evaluatedThroughMonth <= 0)) {
            throw new \InvalidArgumentException('Invalid capacity search metadata');
        }
        if ($engineVersion === '') {
            throw new \InvalidArgumentException('Engine version is required');
        }
    }
}
