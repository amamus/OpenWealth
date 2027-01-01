<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Bounded capacity-search outcome with explicit policy/fixation limitations.
 *
 * evaluatedThroughMonth is the maximum month in actual entries from every evaluation,
 * including discarded candidates. It is not a claim that every candidate reached that
 * month; null means that no evaluation retained a posting.
 */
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
        if ($upperBoundCents === null) {
            throw new \InvalidArgumentException('Capacity upper bound is required');
        }
        foreach ([$maximumPrincipalCents, $upperBoundCents, $nextCentPrincipalCents] as $amount) {
            if ($amount !== null) {
                MonetaryMath::validate($amount);
                if ($amount <= 0) {
                    throw new \InvalidArgumentException('Capacity principal bounds must be > 0 or null');
                }
            }
        }
        if ($maximumPrincipalCents !== null && $maximumPrincipalCents > $upperBoundCents) {
            throw new \InvalidArgumentException('Capacity maximum cannot exceed its upper bound');
        }
        if ($searchIterations < 1 || ($evaluatedThroughMonth !== null && $evaluatedThroughMonth <= 0)) {
            throw new \InvalidArgumentException('Invalid capacity search metadata');
        }
        if ($maximumPrincipalCents !== null && $evaluatedThroughMonth === null) {
            throw new \InvalidArgumentException('A proven maximum requires actual posted entries');
        }
        if ($assumptionRequired !== ($state === 'fixation_limited')) {
            throw new \InvalidArgumentException('Capacity assumption metadata contradicts its state');
        }
        if ($engineVersion === '') {
            throw new \InvalidArgumentException('Engine version is required');
        }

        switch ($state) {
            case 'policy_capped':
            case 'envelope_capped':
                $expectedMaximum = $state === 'envelope_capped'
                    ? MonetaryMath::MAX_CENTS
                    : $upperBoundCents;
                if (
                    $maximumPrincipalCents !== $expectedMaximum
                    || $upperBoundCents !== $expectedMaximum
                    || !$this->isRepaidEvaluation($capacityEvaluation)
                    || $nextCentPrincipalCents !== null
                    || $nextCentEvaluation !== null
                ) {
                    throw new \InvalidArgumentException('Invalid capped capacity evidence');
                }
                return;

            case 'optimal':
                if (
                    $maximumPrincipalCents === null
                    || !$this->isRepaidEvaluation($capacityEvaluation)
                    || $nextCentPrincipalCents !== $maximumPrincipalCents + 1
                    || $nextCentEvaluation === null
                    || $nextCentEvaluation->state === 'repaid'
                    || $nextCentEvaluation->assumptionRequired
                ) {
                    throw new \InvalidArgumentException('Invalid optimal capacity evidence');
                }
                return;

            case 'infeasible':
                if (
                    $maximumPrincipalCents !== null
                    || $capacityEvaluation !== null
                    || $nextCentPrincipalCents !== 1
                    || $nextCentEvaluation === null
                    || $nextCentEvaluation->state === 'repaid'
                    || $nextCentEvaluation->assumptionRequired
                ) {
                    throw new \InvalidArgumentException('Invalid infeasible capacity evidence');
                }
                return;

            case 'fixation_limited':
                if (
                    $maximumPrincipalCents !== null
                    || $capacityEvaluation !== null
                    || $nextCentPrincipalCents !== null
                    || $nextCentEvaluation !== null
                    || $evaluatedThroughMonth === null
                ) {
                    throw new \InvalidArgumentException('Invalid fixation-limited capacity evidence');
                }
                return;
        }
    }

    private function isRepaidEvaluation(?MortgageResidualResult $evaluation): bool
    {
        return $evaluation !== null
            && $evaluation->state === 'repaid'
            && !$evaluation->assumptionRequired
            && $evaluation->evaluatedThroughMonth !== null;
    }
}
