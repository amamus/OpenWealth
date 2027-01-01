<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Bounded capacity-search outcome with replayable scenario and candidate evidence.
 *
 * The ordered candidate log includes discarded and duplicate positions. Immutable
 * evidence may be reused for identical deterministic steps; replay proves a valid
 * mathematical path and logged-position count, not distinct physical executions.
 */
final class MortgageCapacityResult
{
    /** @param list<MortgageCapacityCandidate> $candidates */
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
        public readonly float $annualNominalRate,
        public readonly int $paymentCents,
        public readonly int $termMonths,
        public readonly ?int $fixationMonths,
        public readonly ?int $policyCapCents,
        public readonly array $candidates,
    ) {
        if (!in_array($state, ['optimal', 'policy_capped', 'envelope_capped', 'infeasible', 'fixation_limited'], true)) {
            throw new \InvalidArgumentException('Invalid mortgage capacity state');
        }
        if (!is_finite($annualNominalRate) || $annualNominalRate < 0.0) {
            throw new \InvalidArgumentException('Capacity nominal rate must be finite and >= 0');
        }
        MonetaryMath::validate($paymentCents);
        if ($paymentCents <= 0) {
            throw new \InvalidArgumentException('Capacity payment must be > 0');
        }
        MortgageEvidenceLimits::validateHorizon($termMonths);
        if ($fixationMonths !== null && $fixationMonths <= 0) {
            throw new \InvalidArgumentException('Fixation months must be > 0');
        }
        if ($policyCapCents !== null) {
            MonetaryMath::validate($policyCapCents);
            if ($policyCapCents <= 0) {
                throw new \InvalidArgumentException('Policy cap must be > 0');
            }
        }
        if ($engineVersion !== EngineVersion::VERSION) {
            throw new \InvalidArgumentException('Unsupported mortgage capacity engine version');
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
        MortgageEvidenceLimits::validateCandidateCount($searchIterations);
        if ($evaluatedThroughMonth !== null) {
            MortgageEvidenceLimits::validateHorizon($evaluatedThroughMonth);
        }
        if ($assumptionRequired !== ($state === 'fixation_limited')) {
            throw new \InvalidArgumentException('Capacity assumption metadata contradicts its state');
        }

        $candidateCount = count($candidates);
        MortgageEvidenceLimits::validateCandidateCount($candidateCount);
        if (!array_is_list($candidates)) {
            throw new \InvalidArgumentException('Capacity candidates must be a list');
        }
        $aggregatePostings = 0;
        $postingBound = intdiv(MortgageEvidenceLimits::MAX_TOTAL_POSTING_CALCULATIONS, 2);
        foreach ($candidates as $candidate) {
            if (!$candidate instanceof MortgageCapacityCandidate) {
                throw new \InvalidArgumentException('Invalid capacity candidate');
            }
            $aggregatePostings += count($candidate->evaluation->entries)
                + ($candidate->evaluation->failure === null ? 0 : 1);
            if ($aggregatePostings > $postingBound) {
                throw new \InvalidArgumentException('Aggregate capacity evidence work bound exceeded');
            }
        }
        MortgageEvidenceLimits::validateVerificationPostings($aggregatePostings);

        [$expectedUpperBound, $upperBoundLowered] = $this->deriveUpperBound();
        if ($upperBoundCents !== $expectedUpperBound) {
            throw new \InvalidArgumentException('Capacity upper bound contradicts its scenario');
        }
        $derived = $this->replay($candidates, $expectedUpperBound, $upperBoundLowered);
        foreach ([
            'state',
            'maximumPrincipalCents',
            'nextCentPrincipalCents',
            'capacityEvaluation',
            'nextCentEvaluation',
            'searchIterations',
            'evaluatedThroughMonth',
            'assumptionRequired',
        ] as $field) {
            if ($this->{$field} !== $derived[$field]) {
                throw new \InvalidArgumentException('Capacity metadata contradicts replayed evidence: ' . $field);
            }
        }
    }

    /** @return array{0: int, 1: bool} */
    private function deriveUpperBound(): array
    {
        $productExceedsEnvelope = $this->termMonths > intdiv(MonetaryMath::MAX_CENTS, $this->paymentCents);
        $upperBound = $productExceedsEnvelope
            ? MonetaryMath::MAX_CENTS
            : $this->paymentCents * $this->termMonths;
        $upperBoundLowered = $productExceedsEnvelope;
        if ($this->policyCapCents !== null && $this->policyCapCents < $upperBound) {
            $upperBound = $this->policyCapCents;
            $upperBoundLowered = true;
        }
        return [$upperBound, $upperBoundLowered];
    }

    /**
     * @param list<MortgageCapacityCandidate> $candidates
     * @return array<string, mixed>
     */
    private function replay(array $candidates, int $upperBound, bool $upperBoundLowered): array
    {
        $index = 0;
        $evaluatedThroughMonth = null;
        $derived = $this->fixationMonths !== null && $this->fixationMonths < $this->termMonths
            ? $this->replayFixation(
                $candidates,
                $upperBound,
                $upperBoundLowered,
                $index,
                $evaluatedThroughMonth
            )
            : $this->replayFullTerm($candidates, $upperBound, $index, $evaluatedThroughMonth);
        if ($index !== count($candidates)) {
            throw new \InvalidArgumentException('Capacity candidate log contains unevaluated extra entries');
        }
        return $derived;
    }

    /**
     * @param list<MortgageCapacityCandidate> $candidates
     * @return array<string, mixed>
     */
    private function replayFixation(
        array $candidates,
        int $upperBound,
        bool $upperBoundLowered,
        int &$index,
        ?int &$evaluatedThroughMonth,
    ): array {
        $minimumEvaluation = $this->takeCandidate($candidates, $index, 1, $evaluatedThroughMonth);
        if ($minimumEvaluation->state === 'infeasible') {
            return $this->derivedResult(
                'infeasible',
                null,
                1,
                null,
                $minimumEvaluation,
                $index,
                $evaluatedThroughMonth
            );
        }

        $upperEvaluation = null;
        if ($upperBoundLowered) {
            $upperEvaluation = $upperBound === 1
                ? $minimumEvaluation
                : $this->takeCandidate($candidates, $index, $upperBound, $evaluatedThroughMonth);
        }
        if ($upperEvaluation?->state === 'repaid') {
            if ($this->policyCapCents !== null && $upperBound === $this->policyCapCents) {
                $state = 'policy_capped';
            } elseif ($upperBound === MonetaryMath::MAX_CENTS) {
                $state = 'envelope_capped';
            } else {
                throw new \InvalidArgumentException('Lowered capacity bound has no binding cap');
            }
            return $this->derivedResult(
                $state,
                $upperBound,
                null,
                $upperEvaluation,
                null,
                $index,
                $evaluatedThroughMonth
            );
        }

        return $this->derivedResult(
            'fixation_limited',
            null,
            null,
            null,
            null,
            $index,
            $evaluatedThroughMonth
        );
    }

    /**
     * @param list<MortgageCapacityCandidate> $candidates
     * @return array<string, mixed>
     */
    private function replayFullTerm(
        array $candidates,
        int $upperBound,
        int &$index,
        ?int &$evaluatedThroughMonth,
    ): array {
        $low = 0;
        $high = $upperBound;
        $best = 0;
        $bestEvaluation = null;
        while ($low <= $high) {
            $middle = $low + intdiv($high - $low, 2);
            if ($middle === 0) {
                $low = 1;
                continue;
            }
            $evaluation = $this->takeCandidate($candidates, $index, $middle, $evaluatedThroughMonth);
            if ($evaluation->state === 'repaid') {
                $best = $middle;
                $bestEvaluation = $evaluation;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        if ($best === 0) {
            $nextEvaluation = $this->takeCandidate($candidates, $index, 1, $evaluatedThroughMonth);
            if ($nextEvaluation->state === 'repaid' || $nextEvaluation->assumptionRequired) {
                throw new \InvalidArgumentException('Capacity search invariant failed at one cent');
            }
            return $this->derivedResult(
                'infeasible',
                null,
                1,
                null,
                $nextEvaluation,
                $index,
                $evaluatedThroughMonth
            );
        }
        if ($this->policyCapCents !== null && $best === $this->policyCapCents) {
            return $this->derivedResult(
                'policy_capped',
                $best,
                null,
                $bestEvaluation,
                null,
                $index,
                $evaluatedThroughMonth
            );
        }
        if ($best === MonetaryMath::MAX_CENTS) {
            return $this->derivedResult(
                'envelope_capped',
                $best,
                null,
                $bestEvaluation,
                null,
                $index,
                $evaluatedThroughMonth
            );
        }
        if ($best > MonetaryMath::MAX_CENTS) {
            throw new \InvalidArgumentException('Optimal capacity principal exceeds the monetary envelope');
        }

        $nextPrincipal = MonetaryMath::add($best, 1);
        $nextEvaluation = $this->takeCandidate($candidates, $index, $nextPrincipal, $evaluatedThroughMonth);
        if ($nextEvaluation->state === 'repaid' || $nextEvaluation->assumptionRequired) {
            throw new \InvalidArgumentException('Capacity search invariant failed at the next cent');
        }
        return $this->derivedResult(
            'optimal',
            $best,
            $nextPrincipal,
            $bestEvaluation,
            $nextEvaluation,
            $index,
            $evaluatedThroughMonth
        );
    }

    /**
     * @param list<MortgageCapacityCandidate> $candidates
     */
    private function takeCandidate(
        array $candidates,
        int &$index,
        int $expectedPrincipal,
        ?int &$evaluatedThroughMonth,
    ): MortgageResidualResult {
        if (!isset($candidates[$index])) {
            throw new \InvalidArgumentException('Capacity candidate log ended before replay completed');
        }
        $candidate = $candidates[$index];
        if (!$candidate instanceof MortgageCapacityCandidate) {
            throw new \InvalidArgumentException('Invalid capacity candidate');
        }
        $evaluation = $candidate->evaluation;
        if (
            $candidate->principalCents !== $expectedPrincipal
            || $evaluation->principalCents !== $expectedPrincipal
            || $evaluation->annualNominalRate !== $this->annualNominalRate
            || $evaluation->paymentCents !== $this->paymentCents
            || $evaluation->requestedMonth !== $this->termMonths
            || $evaluation->fixationMonths !== $this->fixationMonths
            || $evaluation->engineVersion !== $this->engineVersion
        ) {
            throw new \InvalidArgumentException('Capacity candidate principal or scenario contradicts replay');
        }
        $index++;
        if (
            $evaluation->evaluatedThroughMonth !== null
            && ($evaluatedThroughMonth === null || $evaluation->evaluatedThroughMonth > $evaluatedThroughMonth)
        ) {
            $evaluatedThroughMonth = $evaluation->evaluatedThroughMonth;
        }
        return $evaluation;
    }

    /** @return array<string, mixed> */
    private function derivedResult(
        string $state,
        ?int $maximumPrincipalCents,
        ?int $nextCentPrincipalCents,
        ?MortgageResidualResult $capacityEvaluation,
        ?MortgageResidualResult $nextCentEvaluation,
        int $searchIterations,
        ?int $evaluatedThroughMonth,
    ): array {
        return [
            'state' => $state,
            'maximumPrincipalCents' => $maximumPrincipalCents,
            'nextCentPrincipalCents' => $nextCentPrincipalCents,
            'capacityEvaluation' => $capacityEvaluation,
            'nextCentEvaluation' => $nextCentEvaluation,
            'searchIterations' => $searchIterations,
            'evaluatedThroughMonth' => $evaluatedThroughMonth,
            'assumptionRequired' => $state === 'fixation_limited',
        ];
    }
}
