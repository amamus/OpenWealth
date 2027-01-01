<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\MortgageCapacity;
use OpenWealth\Domain\Finance\Mortgage\MortgageEvidenceLimits;
use OpenWealth\Tests\Framework\TestCase;

final class MortgageCapacityTest extends TestCase
{
    public function testTwelveMonthResidualUsesCappedPaymentsAndReferenceValues(): void
    {
        $result = $this->capacity()->evaluateResidual(90000000, 0.048, 487475, 12);

        $this->assertSame('beyond_horizon', $result->state);
        $this->assertIntNear(88436194, $result->residualCents, 12);
        $this->assertSame(12, $result->evaluatedThroughMonth);
        $this->assertNull($result->payoffMonth);
        $this->assertFalse($result->assumptionRequired);
        $this->assertSame('0.3.1', $result->engineVersion);
        $this->assertCount(12, $result->entries);
        $this->assertSame(360000, $result->entries[0]->interestCents);
        $this->assertSame(127475, $result->entries[0]->principalCents);
        $this->assertSame(89872525, $result->entries[0]->remainingBalanceCents);
        $this->assertSame(89227460, $result->entries[5]->remainingBalanceCents);
        foreach ($result->entries as $entry) {
            $this->assertSame(487475, $entry->paymentCents);
        }
    }

    public function testEarlyPayoffReturnsActualFinalPaymentAndFirstPayoffMonth(): void
    {
        $result = $this->capacity()->evaluateResidual(100000, 0.0, 60000, 12);

        $this->assertSame('repaid', $result->state);
        $this->assertSame(0, $result->residualCents);
        $this->assertSame(2, $result->payoffMonth);
        $this->assertSame(40000, $result->finalPaymentCents);
        $this->assertSame(2, $result->evaluatedThroughMonth);
        $this->assertCount(2, $result->entries);
        $this->assertSame(60000, $result->entries[0]->paymentCents);
        $this->assertSame(40000, $result->entries[0]->remainingBalanceCents);
        $this->assertSame(40000, $result->entries[1]->paymentCents);
        $this->assertSame(40000, $result->entries[1]->principalCents);
        $this->assertSame(0, $result->entries[1]->remainingBalanceCents);
    }

    public function testZeroInterestCapacityAndNextCentBoundaryAreExact(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3);

        $this->assertSame('optimal', $result->state);
        $this->assertSame(9999999, $result->maximumPrincipalCents);
        $this->assertSame(9999999, $result->upperBoundCents);
        $this->assertSame(10000000, $result->nextCentPrincipalCents);
        $this->assertSame('0.3.1', $result->engineVersion);
        $this->assertTrue($result->searchIterations > 0 && $result->searchIterations <= 64);

        $this->assertTrue($result->capacityEvaluation !== null);
        $best = $result->capacityEvaluation;
        $this->assertSame('repaid', $best->state);
        $this->assertSame(3, $best->payoffMonth);
        $this->assertSame(6666666, $best->entries[0]->remainingBalanceCents);
        $this->assertSame(3333333, $best->entries[1]->remainingBalanceCents);
        $this->assertSame(0, $best->entries[2]->remainingBalanceCents);

        $this->assertTrue($result->nextCentEvaluation !== null);
        $next = $result->nextCentEvaluation;
        $this->assertSame('beyond_horizon', $next->state);
        $this->assertSame(1, $next->residualCents);
        $this->assertSame(6666667, $next->entries[0]->remainingBalanceCents);
        $this->assertSame(3333334, $next->entries[1]->remainingBalanceCents);
        $this->assertSame(1, $next->entries[2]->remainingBalanceCents);
        foreach ($next->entries as $entry) {
            $this->assertSame(3333333, $entry->paymentCents);
        }
    }

    public function testPositiveRateOneCentCapacityBoundaryIsExact(): void
    {
        $result = $this->capacity()->largestPrincipal(10000, 0.12, 1);

        $this->assertSame('optimal', $result->state);
        $this->assertSame(9901, $result->maximumPrincipalCents);
        $this->assertSame(10000, $result->upperBoundCents);
        $this->assertSame(9902, $result->nextCentPrincipalCents);

        $this->assertTrue($result->capacityEvaluation !== null);
        $bestEntry = $result->capacityEvaluation->entries[0];
        $this->assertSame(10000, $bestEntry->paymentCents);
        $this->assertSame(99, $bestEntry->interestCents);
        $this->assertSame(9901, $bestEntry->principalCents);
        $this->assertSame(0, $bestEntry->remainingBalanceCents);

        $this->assertTrue($result->nextCentEvaluation !== null);
        $nextEntry = $result->nextCentEvaluation->entries[0];
        $this->assertSame('beyond_horizon', $result->nextCentEvaluation->state);
        $this->assertSame(10000, $nextEntry->paymentCents);
        $this->assertSame(99, $nextEntry->interestCents);
        $this->assertSame(9901, $nextEntry->principalCents);
        $this->assertSame(1, $nextEntry->remainingBalanceCents);
    }

    public function testReportingDateNeverForcesAMaturityBalloon(): void
    {
        $result = $this->capacity()->evaluateResidual(10000000, 0.0, 3333333, 3);

        $this->assertSame('beyond_horizon', $result->state);
        $this->assertSame(1, $result->residualCents);
        $this->assertCount(3, $result->entries);
        $this->assertSame(3333333, $result->entries[2]->paymentCents);
        $this->assertSame(1, $result->entries[2]->remainingBalanceCents);
    }

    public function testPaymentAtOrBelowInterestIsExplicitlyInfeasible(): void
    {
        foreach ([50000, 100000] as $payment) {
            $result = $this->capacity()->evaluateResidual(10000000, 0.12, $payment, 360);

            $this->assertSame('infeasible', $result->state);
            $this->assertNull($result->residualCents);
            $this->assertNull($result->payoffMonth);
            $this->assertNull($result->evaluatedThroughMonth);
            $this->assertCount(0, $result->entries);
            $this->assertSame(10000000, $result->principalCents);
            $this->assertSame(0.12, $result->annualNominalRate);
            $this->assertSame($payment, $result->paymentCents);
            $this->assertSame(1, $result->failure?->month);
            $this->assertSame(10000000, $result->failure?->openingBalanceCents);
            $this->assertSame(100000, $result->failure?->interestCents);
        }
    }

    public function testMonthOneInfeasibleEvidenceDoesNotEmitPhpDeprecations(): void
    {
        set_error_handler(
            static function (int $severity, string $message): never {
                throw new \ErrorException($message, 0, $severity);
            }
        );
        try {
            $result = $this->capacity()->evaluateResidual(10000000, 0.12, 50000, 360);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('infeasible', $result->state);
        $this->assertCount(0, $result->entries);
        $this->assertSame(1, $result->failure?->month);
        $this->assertNull($result->evaluatedThroughMonth);
    }

    public function testCapacityWithNoFeasiblePositivePrincipalIsNotReportedAsUnknownZero(): void
    {
        $result = $this->capacity()->largestPrincipal(1, 6.0, 1);

        $this->assertSame('infeasible', $result->state);
        $this->assertNull($result->maximumPrincipalCents);
        $this->assertNull($result->capacityEvaluation);
        $this->assertSame(1, $result->nextCentPrincipalCents);
        $this->assertTrue($result->nextCentEvaluation !== null);
        $this->assertSame('infeasible', $result->nextCentEvaluation->state);
        $this->assertTrue($result->searchIterations > 0);
    }

    public function testFixationStopsResidualAndCapacityWithoutSuccessorAssumption(): void
    {
        $residual = $this->capacity()->evaluateResidual(90000000, 0.048, 487475, 12, 6);

        $this->assertSame('fixation_limited', $residual->state);
        $this->assertSame(89227460, $residual->residualCents);
        $this->assertSame(12, $residual->requestedMonth);
        $this->assertSame(6, $residual->evaluatedThroughMonth);
        $this->assertTrue($residual->assumptionRequired);
        $this->assertCount(6, $residual->entries);
        $this->assertSame(6, $residual->entries[5]->month);

        $capacity = $this->capacity()->largestPrincipal(487475, 0.048, 336, null, 6);
        $this->assertSame('fixation_limited', $capacity->state);
        $this->assertNull($capacity->maximumPrincipalCents);
        $this->assertSame(163791600, $capacity->upperBoundCents);
        $this->assertNull($capacity->capacityEvaluation);
        $this->assertNull($capacity->nextCentEvaluation);
        $this->assertNull($capacity->nextCentPrincipalCents);
        $this->assertSame(1, $capacity->searchIterations);
        $this->assertSame(1, $capacity->evaluatedThroughMonth);
        $this->assertTrue($capacity->assumptionRequired);
    }

    public function testFixationCapacityPropagatesProvenOneCentInfeasibility(): void
    {
        $result = $this->capacity()->largestPrincipal(1, 6.0, 12, null, 6);

        $this->assertSame('infeasible', $result->state);
        $this->assertNull($result->maximumPrincipalCents);
        $this->assertSame(12, $result->upperBoundCents);
        $this->assertNull($result->capacityEvaluation);
        $this->assertSame(1, $result->nextCentPrincipalCents);
        $this->assertTrue($result->nextCentEvaluation !== null);
        $this->assertSame('infeasible', $result->nextCentEvaluation->state);
        $this->assertNull($result->nextCentEvaluation->evaluatedThroughMonth);
        $this->assertSame(1, $result->searchIterations);
        $this->assertNull($result->evaluatedThroughMonth);
        $this->assertFalse($result->assumptionRequired);
    }

    public function testFixationUpperBoundNotRepaidRetainsSuccessorAssumption(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 1000, 6);

        $this->assertSame('fixation_limited', $result->state);
        $this->assertNull($result->maximumPrincipalCents);
        $this->assertSame(1000, $result->upperBoundCents);
        $this->assertNull($result->capacityEvaluation);
        $this->assertNull($result->nextCentPrincipalCents);
        $this->assertNull($result->nextCentEvaluation);
        $this->assertSame(2, $result->searchIterations);
        $this->assertSame(6, $result->evaluatedThroughMonth);
        $this->assertTrue($result->assumptionRequired);
    }

    public function testFixationPolicyCapRepaidEarlyNeedsNoSuccessorAssumption(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 100, 6);

        $this->assertSame('policy_capped', $result->state);
        $this->assertSame(100, $result->maximumPrincipalCents);
        $this->assertSame(100, $result->upperBoundCents);
        $this->assertNull($result->nextCentPrincipalCents);
        $this->assertNull($result->nextCentEvaluation);
        $this->assertTrue($result->capacityEvaluation !== null);
        $this->assertSame('repaid', $result->capacityEvaluation->state);
        $this->assertSame(1, $result->capacityEvaluation->payoffMonth);
        $this->assertSame(2, $result->searchIterations);
        $this->assertSame(1, $result->evaluatedThroughMonth);
        $this->assertFalse($result->assumptionRequired);
    }

    public function testFixationMonetaryEnvelopeCapRepaidImmediatelyNeedsNoSuccessor(): void
    {
        $result = $this->capacity()->largestPrincipal(
            MonetaryMath::MAX_CENTS,
            0.0,
            2,
            null,
            1
        );

        $this->assertSame('envelope_capped', $result->state);
        $this->assertSame(MonetaryMath::MAX_CENTS, $result->maximumPrincipalCents);
        $this->assertSame(MonetaryMath::MAX_CENTS, $result->upperBoundCents);
        $this->assertNull($result->nextCentPrincipalCents);
        $this->assertNull($result->nextCentEvaluation);
        $this->assertTrue($result->capacityEvaluation !== null);
        $this->assertSame('repaid', $result->capacityEvaluation->state);
        $this->assertSame(1, $result->capacityEvaluation->payoffMonth);
        $this->assertSame(2, $result->searchIterations);
        $this->assertSame(1, $result->evaluatedThroughMonth);
        $this->assertFalse($result->assumptionRequired);
    }

    public function testCapacityEvaluatedThroughMonthUsesActualPostings(): void
    {
        $result = $this->capacity()->largestPrincipal(100, 0.0, 12, 100);

        $this->assertSame('policy_capped', $result->state);
        $this->assertSame(100, $result->maximumPrincipalCents);
        $this->assertTrue($result->capacityEvaluation !== null);
        $this->assertSame(1, $result->capacityEvaluation->payoffMonth);
        $this->assertSame(1, $result->evaluatedThroughMonth);
    }

    public function testPolicyCapPreventsTheNextCentCheckAndIsExplicit(): void
    {
        $result = $this->capacity()->largestPrincipal(3333333, 0.0, 3, 9999998);

        $this->assertSame('policy_capped', $result->state);
        $this->assertSame(9999998, $result->maximumPrincipalCents);
        $this->assertSame(9999998, $result->upperBoundCents);
        $this->assertNull($result->nextCentPrincipalCents);
        $this->assertNull($result->nextCentEvaluation);
        $this->assertTrue($result->capacityEvaluation !== null);
        $this->assertSame('repaid', $result->capacityEvaluation->state);
        $this->assertSame(3333332, $result->capacityEvaluation->finalPaymentCents);
    }

    public function testSearchIterationAndHorizonWorkBoundsAreEnforced(): void
    {
        $this->assertThrows(
            static fn (): mixed => new MortgageCapacity(
                new AmortizationScheduleGenerator(),
                MortgageEvidenceLimits::MAX_TERM_MONTHS + 1,
                1
            ),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->capacity()->largestPrincipal(100, 0.0, 601),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->capacity()->evaluateResidual(1000, 0.0, 100, 601),
            \InvalidArgumentException::class
        );

        $limited = new MortgageCapacity(new AmortizationScheduleGenerator(), 600, 2);
        $this->assertThrows(
            static fn (): mixed => $limited->largestPrincipal(3333333, 0.0, 3),
            \OverflowException::class
        );

        $oneProbe = new MortgageCapacity(new AmortizationScheduleGenerator(), 600, 1);
        $this->assertThrows(
            static fn (): mixed => $oneProbe->largestPrincipal(100, 0.0, 12, 100, 6),
            \OverflowException::class
        );
    }

    public function testInvalidAndNonFiniteInputsAreRejectedBeforeSearch(): void
    {
        $capacity = $this->capacity();
        $this->assertThrows(static fn (): mixed => $capacity->evaluateResidual(0, 0.0, 100, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->evaluateResidual(1000, -0.1, 100, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->evaluateResidual(1000, 0.0, 0, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->evaluateResidual(1000, 0.0, 100, 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->evaluateResidual(1000, 0.0, 100, 12, 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->largestPrincipal(0, 0.0, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->largestPrincipal(100, 0.0, 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn (): mixed => $capacity->largestPrincipal(100, 0.0, 12, 0), \InvalidArgumentException::class);
        foreach ([NAN, INF, -INF] as $rate) {
            $this->assertThrows(
                static fn (): mixed => $capacity->largestPrincipal(100, $rate, 12),
                \InvalidArgumentException::class
            );
        }
    }

    private function capacity(): MortgageCapacity
    {
        return new MortgageCapacity(new AmortizationScheduleGenerator());
    }
}
