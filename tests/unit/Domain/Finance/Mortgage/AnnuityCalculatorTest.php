<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\AnnuityCalculator;
use OpenWealth\Tests\Framework\TestCase;

final class AnnuityCalculatorTest extends TestCase
{
    public function testFixtureAPayment(): void
    {
        // Fixture A (MasterImplementationPrompt.md section 64): EUR 900,000 at 4.8%
        // nominal over 336 months -> approximately EUR 4,874.75.
        // Reference value independently derived via tests/fixtures/derive_reference_values.py.
        $calculator = new AnnuityCalculator();
        $this->assertIntNear(487475, $calculator->monthlyPaymentCents(90000000, 0.048, 336), 1);
    }

    public function testZeroInterestIsASeparateCalculation(): void
    {
        $calculator = new AnnuityCalculator();
        $this->assertSame(500000, $calculator->monthlyPaymentZeroInterestCents(12000000, 24));
        $this->assertSame(3333333, $calculator->monthlyPaymentZeroInterestCents(10000000, 3));
    }

    public function testSmallPositiveRatesFollowDecimalReference(): void
    {
        $calculator = new AnnuityCalculator();
        $generator = new AmortizationScheduleGenerator();
        foreach ([1e-12, 1e-14, 1e-16, 5e-324] as $rate) {
            $this->assertSame(267857, $calculator->monthlyPaymentCents(90000000, $rate, 336));
            $rows = $generator->generate(90000000, $rate, 336);
            $this->assertCount(336, $rows);
            $this->assertSame(267857, $rows[0]->paymentCents);
            $this->assertSame(267905, $rows[335]->paymentCents);
            $this->assertSame(0, $rows[335]->remainingBalanceCents);
        }
    }

    public function testPositiveRateCannotUndercutZeroInterestHalfCent(): void
    {
        $calculator = new AnnuityCalculator();
        $this->assertSame(113, $calculator->monthlyPaymentCents(225, 1e-16, 2));
        $this->assertSame(100002, $calculator->monthlyPaymentCents(1000015, 1e-16, 10));
    }

    public function testSinglePeriodQuoteMatchesSettlementAcrossHalfCent(): void
    {
        $calculator = new AnnuityCalculator();
        $generator = new AmortizationScheduleGenerator();
        foreach ([10000049 => 10033382, 10000050 => 10033384, 10000051 => 10033385] as $principal => $expected) {
            $this->assertSame($expected, $calculator->monthlyPaymentCents($principal, .04, 1));
            $this->assertSame($expected, $generator->generate($principal, .04, 1)[0]->paymentCents);
        }
    }

    public function testInvalidInputsAreRejected(): void
    {
        $calculator = new AnnuityCalculator();
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentCents(0, 0.048, 336),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentCents(90000000, 0.048, 0),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentCents(90000000, -0.01, 336),
            \InvalidArgumentException::class
        );
        // Zero interest must use the separate zero-interest method, not the annuity formula.
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentCents(90000000, 0.0, 336),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentZeroInterestCents(0, 24),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $calculator->monthlyPaymentZeroInterestCents(12000000, 0),
            \InvalidArgumentException::class
        );
    }

    public function testNonFiniteAnnualNominalRateIsRejected(): void
    {
        // NAN comparisons are false, so range guards alone let NAN/INF through
        // silently; every non-finite rate must throw InvalidArgumentException.
        $calculator = new AnnuityCalculator();
        foreach ([NAN, INF, -INF] as $rate) {
            $this->assertThrows(
                static fn() => $calculator->monthlyPaymentCents(90000000, $rate, 336),
                \InvalidArgumentException::class
            );
        }
    }
}
