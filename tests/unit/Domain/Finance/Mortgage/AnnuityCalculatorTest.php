<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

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
