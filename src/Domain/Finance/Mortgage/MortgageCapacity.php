<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\MonetaryMath;

/** Capped-payment residual evaluation and bounded integer-principal capacity search. */
final class MortgageCapacity
{
    private const MAX_TOTAL_POSTINGS = 1_000_000;

    public function __construct(
        private readonly AmortizationScheduleGenerator $generator,
        private readonly int $maxTermMonths = 600,
        private readonly int $maxSearchIterations = 64,
    ) {
        if ($maxTermMonths <= 0 || $maxSearchIterations <= 0 || $maxSearchIterations > 64) {
            throw new \InvalidArgumentException('Invalid mortgage capacity work bounds');
        }
        if ($maxTermMonths > intdiv(self::MAX_TOTAL_POSTINGS, $maxSearchIterations)) {
            throw new \InvalidArgumentException('Mortgage capacity work bound is too large');
        }
    }

    public function evaluateResidual(
        int $principalCents,
        float $annualNominalRate,
        int $paymentCents,
        int $reportingMonth,
        ?int $fixationMonths = null,
    ): MortgageResidualResult {
        $this->assertPrincipalPaymentAndRate($principalCents, $annualNominalRate, $paymentCents);
        if ($reportingMonth <= 0 || $reportingMonth > $this->maxTermMonths) {
            throw new \InvalidArgumentException('Reporting month is outside the configured horizon');
        }
        if ($fixationMonths !== null && $fixationMonths <= 0) {
            throw new \InvalidArgumentException('Fixation months must be > 0');
        }
        $horizon = $fixationMonths === null
            ? $reportingMonth
            : min($reportingMonth, $fixationMonths);

        try {
            $entries = $this->generator->generateWithPayment(
                $principalCents,
                $annualNominalRate,
                $paymentCents,
                $horizon
            );
        } catch (NegativeAmortizationException) {
            return new MortgageResidualResult(
                state: 'infeasible',
                residualCents: null,
                payoffMonth: null,
                finalPaymentCents: null,
                requestedMonth: $reportingMonth,
                evaluatedThroughMonth: null,
                assumptionRequired: false,
                entries: [],
                engineVersion: EngineVersion::VERSION,
            );
        }

        $last = $entries[array_key_last($entries)] ?? null;
        if (!$last instanceof AmortizationEntry) {
            throw new \RuntimeException('Mortgage schedule ended without an entry');
        }
        if ($last->remainingBalanceCents === 0) {
            return new MortgageResidualResult(
                state: 'repaid',
                residualCents: 0,
                payoffMonth: $last->month,
                finalPaymentCents: $last->paymentCents,
                requestedMonth: $reportingMonth,
                evaluatedThroughMonth: $last->month,
                assumptionRequired: false,
                entries: $entries,
                engineVersion: EngineVersion::VERSION,
            );
        }

        $fixationLimited = $fixationMonths !== null && $fixationMonths < $reportingMonth;
        return new MortgageResidualResult(
            state: $fixationLimited ? 'fixation_limited' : 'beyond_horizon',
            residualCents: $last->remainingBalanceCents,
            payoffMonth: null,
            finalPaymentCents: null,
            requestedMonth: $reportingMonth,
            evaluatedThroughMonth: $last->month,
            assumptionRequired: $fixationLimited,
            entries: $entries,
            engineVersion: EngineVersion::VERSION,
        );
    }

    public function largestPrincipal(
        int $paymentCents,
        float $annualNominalRate,
        int $termMonths,
        ?int $policyCapCents = null,
        ?int $fixationMonths = null,
    ): MortgageCapacityResult {
        if ($paymentCents <= 0 || $termMonths <= 0 || $termMonths > $this->maxTermMonths) {
            throw new \InvalidArgumentException('Invalid capacity payment or term');
        }
        MonetaryMath::validate($paymentCents);
        $this->assertRate($annualNominalRate);
        if ($policyCapCents !== null) {
            MonetaryMath::validate($policyCapCents);
            if ($policyCapCents <= 0) {
                throw new \InvalidArgumentException('Policy cap must be > 0');
            }
        }
        if ($fixationMonths !== null && $fixationMonths <= 0) {
            throw new \InvalidArgumentException('Fixation months must be > 0');
        }
        if ($fixationMonths !== null && $fixationMonths < $termMonths) {
            return new MortgageCapacityResult(
                state: 'fixation_limited',
                maximumPrincipalCents: null,
                upperBoundCents: null,
                nextCentPrincipalCents: null,
                capacityEvaluation: null,
                nextCentEvaluation: null,
                searchIterations: 0,
                evaluatedThroughMonth: $fixationMonths,
                assumptionRequired: true,
                engineVersion: EngineVersion::VERSION,
            );
        }

        // No capped-payment schedule can repay more than payment * term in principal.
        $upperBound = $termMonths > intdiv(MonetaryMath::MAX_CENTS, $paymentCents)
            ? MonetaryMath::MAX_CENTS
            : $paymentCents * $termMonths;
        if ($policyCapCents !== null) {
            $upperBound = min($upperBound, $policyCapCents);
        }

        $low = 0;
        $high = $upperBound;
        $best = 0;
        $bestEvaluation = null;
        $iterations = 0;
        while ($low <= $high) {
            $middle = $low + intdiv($high - $low, 2);
            if ($middle === 0) {
                $low = 1;
                continue;
            }
            $evaluation = $this->evaluateCandidate(
                $middle,
                $annualNominalRate,
                $paymentCents,
                $termMonths,
                $iterations
            );
            if ($evaluation->state === 'repaid') {
                $best = $middle;
                $bestEvaluation = $evaluation;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        $nextPrincipal = null;
        $nextEvaluation = null;
        if ($best === 0) {
            $state = 'infeasible';
            $nextPrincipal = 1;
            $nextEvaluation = $this->evaluateCandidate(
                1,
                $annualNominalRate,
                $paymentCents,
                $termMonths,
                $iterations
            );
            if ($nextEvaluation->state === 'repaid') {
                throw new \RuntimeException('Capacity search invariant failed at one cent');
            }
        } elseif ($policyCapCents !== null && $best === $policyCapCents) {
            $state = 'policy_capped';
        } elseif ($best === MonetaryMath::MAX_CENTS) {
            $state = 'envelope_capped';
        } else {
            $state = 'optimal';
            $nextPrincipal = $best + 1;
            $nextEvaluation = $this->evaluateCandidate(
                $nextPrincipal,
                $annualNominalRate,
                $paymentCents,
                $termMonths,
                $iterations
            );
            if ($nextEvaluation->state === 'repaid') {
                throw new \RuntimeException('Capacity search invariant failed at the next cent');
            }
        }

        return new MortgageCapacityResult(
            state: $state,
            maximumPrincipalCents: $best === 0 ? null : $best,
            upperBoundCents: $upperBound,
            nextCentPrincipalCents: $nextPrincipal,
            capacityEvaluation: $bestEvaluation,
            nextCentEvaluation: $nextEvaluation,
            searchIterations: $iterations,
            evaluatedThroughMonth: $termMonths,
            assumptionRequired: false,
            engineVersion: EngineVersion::VERSION,
        );
    }

    private function evaluateCandidate(
        int $principalCents,
        float $annualNominalRate,
        int $paymentCents,
        int $termMonths,
        int &$iterations,
    ): MortgageResidualResult {
        if ($iterations >= $this->maxSearchIterations) {
            throw new \OverflowException('Mortgage capacity search iteration bound exceeded');
        }
        $iterations++;
        return $this->evaluateResidual(
            $principalCents,
            $annualNominalRate,
            $paymentCents,
            $termMonths
        );
    }

    private function assertPrincipalPaymentAndRate(
        int $principalCents,
        float $annualNominalRate,
        int $paymentCents
    ): void {
        MonetaryMath::validate($principalCents, $paymentCents);
        if ($principalCents <= 0 || $paymentCents <= 0) {
            throw new \InvalidArgumentException('Principal and payment must be > 0');
        }
        $this->assertRate($annualNominalRate);
    }

    private function assertRate(float $annualNominalRate): void
    {
        if (!is_finite($annualNominalRate) || $annualNominalRate < 0.0) {
            throw new \InvalidArgumentException('Nominal rate must be finite and >= 0');
        }
    }
}
