<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\NegativeAmortizationException;
use OpenWealth\Tests\Framework\TestCase;

final class AmortizationScheduleGeneratorTest extends TestCase
{
    public function testFixtureAFullScheduleReconciles(): void
    {
        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generate(90000000, 0.048, 336);

        $this->assertCount(336, $entries);

        $first = $entries[0];
        $this->assertSame(1, $first->month);
        $this->assertIntNear(487475, $first->paymentCents, 1);
        $this->assertSame(360000, $first->interestCents); // 900000.00 * 0.004 exactly
        $this->assertSame($first->paymentCents - $first->interestCents, $first->principalCents);
        $this->assertIntNear(89872525, $first->remainingBalanceCents, 2);

        // Accounting invariants across the whole schedule.
        $sumPrincipal = 0;
        $sumInterest = 0;
        foreach ($entries as $entry) {
            $this->assertSame($entry->paymentCents, $entry->interestCents + $entry->principalCents);
            $this->assertTrue($entry->remainingBalanceCents >= 0, 'negative loan balance is not allowed');
            $sumPrincipal += $entry->principalCents;
            $sumInterest += $entry->interestCents;
        }
        $this->assertSame(90000000, $sumPrincipal, 'total principal repaid must equal initial principal');
        $this->assertSame(0, $entries[335]->remainingBalanceCents, 'final outstanding principal must be zero');

        // Final payment is adjusted (independently derived reference: 487433).
        $this->assertIntNear(487433, $entries[335]->paymentCents, 2);
        // Total interest reference: 73791558 cents (tolerance absorbs cross-language pow ulp drift).
        $this->assertIntNear(73791558, $sumInterest, 100);
    }

    public function testZeroInterestScheduleWithFinalAdjustment(): void
    {
        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generate(10000000, 0.0, 3);

        $this->assertCount(3, $entries);
        $this->assertSame(3333333, $entries[0]->paymentCents);
        $this->assertSame(0, $entries[0]->interestCents);
        $this->assertSame(6666667, $entries[0]->remainingBalanceCents);
        $this->assertSame(3333333, $entries[1]->paymentCents);
        $this->assertSame(3333334, $entries[1]->remainingBalanceCents);
        // Final payment adjusted so the schedule sums exactly to the principal.
        $this->assertSame(3333334, $entries[2]->paymentCents);
        $this->assertSame(0, $entries[2]->remainingBalanceCents);
        $this->assertSame(10000000, $entries[0]->principalCents + $entries[1]->principalCents + $entries[2]->principalCents);
    }

    public function testGenerateWithPaymentDetectsNegativeAmortisation(): void
    {
        $generator = new AmortizationScheduleGenerator();
        // EUR 100,000 at 12% nominal: month-1 interest is EUR 1,000; a EUR 500
        // payment does not cover interest -> negative amortisation must be detected.
        $this->assertThrows(
            static fn() => $generator->generateWithPayment(10000000, 0.12, 50000, 360),
            NegativeAmortizationException::class
        );
    }

    public function testGenerateWithPaymentReportsResidualDebtAtSelectedDate(): void
    {
        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generateWithPayment(90000000, 0.048, 487475, 12);

        $this->assertCount(12, $entries);
        // Independently derived reference: residual debt after 12 months is 88436194 cents.
        $this->assertIntNear(88436194, $entries[11]->remainingBalanceCents, 12);
        $this->assertTrue($entries[11]->remainingBalanceCents > 0);
    }

    public function testGenerateWithPaymentAdjustsFinalPaymentOnEarlyPayoff(): void
    {
        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generateWithPayment(100000, 0.0, 60000, 12);

        $this->assertCount(2, $entries);
        $this->assertSame(60000, $entries[0]->paymentCents);
        $this->assertSame(40000, $entries[0]->remainingBalanceCents);
        $this->assertSame(40000, $entries[1]->paymentCents, 'final payment is capped at balance + interest');
        $this->assertSame(0, $entries[1]->remainingBalanceCents);
    }

    public function testInvalidInputsAreRejected(): void
    {
        $generator = new AmortizationScheduleGenerator();
        $this->assertThrows(static fn() => $generator->generate(0, 0.048, 336), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $generator->generate(90000000, -0.01, 336), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $generator->generate(90000000, 0.048, 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $generator->generateWithPayment(90000000, 0.048, 0, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $generator->generateWithPayment(90000000, 0.048, 487475, 0), \InvalidArgumentException::class);
    }

    public function testNonFiniteAnnualNominalRateIsRejected(): void
    {
        // Both public methods validate the rate via assertValidPrincipalAndRate();
        // non-finite rates must throw InvalidArgumentException before any calculation.
        $generator = new AmortizationScheduleGenerator();
        foreach ([NAN, INF, -INF] as $rate) {
            $this->assertThrows(
                static fn() => $generator->generate(90000000, $rate, 336),
                \InvalidArgumentException::class
            );
            $this->assertThrows(
                static fn() => $generator->generateWithPayment(90000000, $rate, 487475, 12),
                \InvalidArgumentException::class
            );
        }
    }

    public function testGenerateEarlyPayoffFiresBeforeRequestedFinalMonth(): void
    {
        // Characterization of generate()'s early-payoff disjunct: the zero-interest
        // payment is halfUpToCents(3/5) = halfUpToCents(0.6) = 1, so at month 3 the
        // payment (1) reaches balance (1) + interest (0) and the final adjusted
        // payment fires BEFORE month === numberOfPayments (5). The schedule ends
        // early with exactly 3 entries.
        $generator = new AmortizationScheduleGenerator();
        $entries = $generator->generate(3, 0.0, 5);

        $this->assertCount(3, $entries);

        $this->assertSame(1, $entries[0]->month);
        $this->assertSame(1, $entries[0]->paymentCents);
        $this->assertSame(0, $entries[0]->interestCents);
        $this->assertSame(1, $entries[0]->principalCents);
        $this->assertSame(2, $entries[0]->remainingBalanceCents);

        $this->assertSame(2, $entries[1]->month);
        $this->assertSame(1, $entries[1]->paymentCents);
        $this->assertSame(0, $entries[1]->interestCents);
        $this->assertSame(1, $entries[1]->principalCents);
        $this->assertSame(1, $entries[1]->remainingBalanceCents);

        $this->assertSame(3, $entries[2]->month);
        $this->assertSame(1, $entries[2]->paymentCents);
        $this->assertSame(0, $entries[2]->interestCents);
        $this->assertSame(1, $entries[2]->principalCents);
        $this->assertSame(0, $entries[2]->remainingBalanceCents);
    }

    public function testGenerateGuardIsReachableViaRoundingAndUnderflow(): void
    {
        // Review rulings 12-13 (see docs/architecture-decisions.md, "Review
        // rulings log"): generate()'s negative-amortisation guard is reachable,
        // not dead code. Within the documented precision domain (amounts within
        // the double exact-integer range, ~2^53 cents; measured scope and the
        // out-of-domain int-cast wrap regime are recorded in FINANCIAL_MODEL.md
        // section 10) the computed payment is never less than the computed
        // interest, but equality is reachable via (at least) these measured
        // mechanisms: (a) for tiny principals, half-up cent rounding collapses
        // the derived payment to the same cent value as the rounded interest
        // (zero-interest payment halfUpToCents(1/3) = 0; annuity payment
        // halfUpToCents(1.199...) = 1 while rounded interest halfUpToCents(0.6)
        // = 1); (b) when (1+r)^-n is at or below 2^-54 (~5.55e-17, half of the
        // 2^-53 gap below 1.0; measured: p <= 2^-54 gives denominator === 1.0,
        // p in (2^-54, 2^-53] gives 1 - 2^-53) or underflows to 0.0, the
        // denominator rounds to exactly 1.0 and payment equals interest at any
        // principal size (generate(100, 6.0, 100): payment 50 = interest 50).
        // Equality is also reachable in a transition band at non-tiny principals
        // where the denominator is 1 - 2^-53 (not 1.0) and the unrounded payment
        // sits slightly above the unrounded interest, yet both collapse to the
        // same cent value (measured: generate(10000, 0.6, 760) throws "Payment
        // 500 does not cover interest 500 in month 1"; denominator
        // 0.99999999999999989). Deleting the guard would allow silent
        // zero-principal or zero-repayment entries instead of this exception.
        $generator = new AmortizationScheduleGenerator();
        $this->assertThrows(
            static fn() => $generator->generate(1, 0.0, 3),
            NegativeAmortizationException::class
        );
        $this->assertThrows(
            static fn() => $generator->generate(100, 0.072, 116),
            NegativeAmortizationException::class
        );
        $this->assertThrows(
            static fn() => $generator->generate(100, 6.0, 100),
            NegativeAmortizationException::class
        );
    }
}
