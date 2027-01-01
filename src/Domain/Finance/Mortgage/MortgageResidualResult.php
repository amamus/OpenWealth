<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\MonetaryMath;

/** Explicit residual/payoff state with self-contained, verifiable schedule evidence. */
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
        public readonly int $principalCents,
        public readonly float $annualNominalRate,
        public readonly int $paymentCents,
        public readonly ?int $fixationMonths,
        public readonly ?MortgageFailureEvidence $failure,
    ) {
        if (!in_array($state, ['repaid', 'beyond_horizon', 'fixation_limited', 'infeasible'], true)) {
            throw new \InvalidArgumentException('Invalid mortgage residual state');
        }
        MortgageEvidenceLimits::validateHorizon($requestedMonth);
        if ($fixationMonths !== null && $fixationMonths <= 0) {
            throw new \InvalidArgumentException('Fixation months must be > 0');
        }
        MonetaryMath::validate($principalCents, $paymentCents);
        if ($principalCents <= 0 || $paymentCents <= 0) {
            throw new \InvalidArgumentException('Residual principal and payment must be > 0');
        }
        if (!is_finite($annualNominalRate) || $annualNominalRate < 0.0) {
            throw new \InvalidArgumentException('Residual nominal rate must be finite and >= 0');
        }
        if ($engineVersion !== EngineVersion::VERSION) {
            throw new \InvalidArgumentException('Unsupported mortgage evidence engine version');
        }
        if ($assumptionRequired !== ($state === 'fixation_limited')) {
            throw new \InvalidArgumentException('Residual assumption metadata contradicts its state');
        }
        if ($residualCents !== null) {
            MonetaryMath::validate($residualCents);
        }
        if ($finalPaymentCents !== null) {
            MonetaryMath::validate($finalPaymentCents);
        }
        if ($payoffMonth !== null) {
            MortgageEvidenceLimits::validateHorizon($payoffMonth);
        }
        if ($evaluatedThroughMonth !== null) {
            MortgageEvidenceLimits::validateHorizon($evaluatedThroughMonth);
        }

        $entryCount = count($entries);
        if ($entryCount > MortgageEvidenceLimits::MAX_TERM_MONTHS || !array_is_list($entries)) {
            throw new \InvalidArgumentException('Mortgage entries exceed the evidence work bound or are not a list');
        }
        $horizon = $fixationMonths === null
            ? $requestedMonth
            : min($requestedMonth, $fixationMonths);
        $verificationPostings = $entryCount + ($failure === null ? 0 : 1);
        if ($verificationPostings > $horizon) {
            throw new \InvalidArgumentException('Mortgage entries and failure evidence exceed the effective horizon');
        }
        MortgageEvidenceLimits::validateVerificationPostings($verificationPostings);

        $monthlyRate = $annualNominalRate / 12;
        $openingBalance = $principalCents;
        $last = null;
        foreach ($entries as $index => $entry) {
            if (!$entry instanceof AmortizationEntry) {
                throw new \InvalidArgumentException('Invalid mortgage entry');
            }
            $isFinal = $state === 'repaid' && $index === $entryCount - 1;
            $this->verifyEntry($entry, $index + 1, $openingBalance, $monthlyRate, $isFinal);
            $openingBalance = $entry->remainingBalanceCents;
            $last = $entry;
        }

        switch ($state) {
            case 'repaid':
                if (
                    $failure !== null
                    || !$last instanceof AmortizationEntry
                    || $last->remainingBalanceCents !== 0
                    || $residualCents !== 0
                    || $payoffMonth !== $last->month
                    || $finalPaymentCents !== $last->paymentCents
                    || $evaluatedThroughMonth !== $last->month
                ) {
                    throw new \InvalidArgumentException('Invalid repaid residual evidence');
                }
                return;

            case 'beyond_horizon':
                if (
                    $failure !== null
                    || !$last instanceof AmortizationEntry
                    || ($fixationMonths !== null && $fixationMonths < $requestedMonth)
                    || $last->month !== $requestedMonth
                    || $evaluatedThroughMonth !== $requestedMonth
                    || $residualCents !== $last->remainingBalanceCents
                    || $payoffMonth !== null
                    || $finalPaymentCents !== null
                ) {
                    throw new \InvalidArgumentException('Invalid beyond-horizon residual evidence');
                }
                return;

            case 'fixation_limited':
                if (
                    $failure !== null
                    || !$last instanceof AmortizationEntry
                    || $fixationMonths === null
                    || $fixationMonths >= $requestedMonth
                    || $last->month !== $fixationMonths
                    || $evaluatedThroughMonth !== $fixationMonths
                    || $residualCents !== $last->remainingBalanceCents
                    || $payoffMonth !== null
                    || $finalPaymentCents !== null
                ) {
                    throw new \InvalidArgumentException('Invalid fixation-limited residual evidence');
                }
                return;

            case 'infeasible':
                $this->verifyFailure($failure, $last, $entryCount, $horizon, $monthlyRate);
                $expectedEvaluatedMonth = $last?->month;
                if (
                    $residualCents !== null
                    || $payoffMonth !== null
                    || $finalPaymentCents !== null
                    || $evaluatedThroughMonth !== $expectedEvaluatedMonth
                ) {
                    throw new \InvalidArgumentException('Invalid infeasible residual metadata');
                }
                return;
        }
    }

    private function verifyEntry(
        AmortizationEntry $entry,
        int $expectedMonth,
        int $openingBalance,
        float $monthlyRate,
        bool $isFinal,
    ): void {
        if ($entry->month !== $expectedMonth || $openingBalance <= 0) {
            throw new \InvalidArgumentException('Mortgage entries must be sequential from the initial principal');
        }
        $expectedInterest = MonetaryMath::post($openingBalance * $monthlyRate);
        $settlement = MonetaryMath::add($openingBalance, $expectedInterest);
        if (
            $entry->interestCents !== $expectedInterest
            || MonetaryMath::add($entry->interestCents, $entry->principalCents) !== $entry->paymentCents
            || MonetaryMath::add($entry->remainingBalanceCents, $entry->principalCents) !== $openingBalance
        ) {
            throw new \InvalidArgumentException('Mortgage entry accounting or canonical interest mismatch');
        }

        if ($isFinal) {
            if (
                $entry->remainingBalanceCents !== 0
                || $entry->principalCents !== $openingBalance
                || $entry->paymentCents !== $settlement
                || $this->paymentCents < $settlement
            ) {
                throw new \InvalidArgumentException('Invalid adjusted final mortgage payment');
            }
            return;
        }

        if (
            $entry->remainingBalanceCents <= 0
            || $entry->paymentCents !== $this->paymentCents
            || $this->paymentCents <= $expectedInterest
            || $this->paymentCents >= $settlement
        ) {
            throw new \InvalidArgumentException('Invalid regular mortgage payment branch');
        }
    }

    private function verifyFailure(
        ?MortgageFailureEvidence $failure,
        ?AmortizationEntry $last,
        int $entryCount,
        int $horizon,
        float $monthlyRate,
    ): void {
        if (
            $failure === null
            || $failure->month !== $entryCount + 1
            || $failure->month > $horizon
        ) {
            throw new \InvalidArgumentException('Infeasible residual requires adjacent failure evidence');
        }
        $expectedOpening = $last?->remainingBalanceCents ?? $this->principalCents;
        $expectedInterest = MonetaryMath::post($expectedOpening * $monthlyRate);
        if (
            $failure->openingBalanceCents !== $expectedOpening
            || $failure->interestCents !== $expectedInterest
            || $this->paymentCents > $expectedInterest
        ) {
            throw new \InvalidArgumentException('Infeasible residual does not prove the payment guard');
        }
    }
}
