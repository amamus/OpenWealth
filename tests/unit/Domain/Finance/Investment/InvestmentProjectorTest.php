<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Investment;

use OpenWealth\Domain\Finance\Investment\InvestmentProjector;
use OpenWealth\Tests\Framework\TestCase;

final class InvestmentProjectorTest extends TestCase
{
    public function testMonthlyRateConversion(): void
    {
        $projector = new InvestmentProjector();
        // Independently derived references (tests/fixtures/derive_reference_values.py).
        $this->assertFloatNear(0.0040741237836483535, $projector->monthlyRate(0.05), 1e-15);
        $this->assertFloatNear(0.009488792934583046, $projector->monthlyRate(0.12), 1e-15);
        $this->assertFloatNear(-0.004265318777560645, $projector->monthlyRate(-0.05), 1e-15);
        $this->assertSame(0.0, $projector->monthlyRate(0.0));
    }

    public function testMonthlyRateRejectsReturnsAtOrBelowMinus100Percent(): void
    {
        $projector = new InvestmentProjector();
        $this->assertThrows(static fn() => $projector->monthlyRate(-1.0), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $projector->monthlyRate(-1.5), \InvalidArgumentException::class);
    }

    public function testZeroReturnIdentity(): void
    {
        $projector = new InvestmentProjector();
        $balances = $projector->projectMonthly(1000000, 50000, 0.0, 12);
        $this->assertCount(12, $balances);
        $this->assertSame(1600000, $balances[11], 'zero return: balance = initial + contributions');
    }

    public function testFivePercentReferenceProjection(): void
    {
        $projector = new InvestmentProjector();
        // EUR 10,000 initial, EUR 500/month, 5% effective annual, 12 months.
        $balances = $projector->projectMonthly(1000000, 50000, 0.05, 12);
        $this->assertIntNear(1054074, $balances[0], 1);
        $this->assertIntNear(1663628, $balances[11], 2);
    }

    public function testSingleMonthGrowthReference(): void
    {
        $projector = new InvestmentProjector();
        $balances = $projector->projectMonthly(1000000, 0, 0.12, 1);
        $this->assertIntNear(1009489, $balances[0], 1);
    }

    public function testNegativeReturnsReduceBalance(): void
    {
        $projector = new InvestmentProjector();
        $balances = $projector->projectMonthly(1000000, 0, -0.05, 12);
        // Identity target is 950000; +1 cent is documented monthly-rounding drift.
        $this->assertIntNear(950001, $balances[11], 2);
        $this->assertTrue($balances[11] < 1000000);
    }

    public function testContributionsAreEndOfMonth(): void
    {
        $projector = new InvestmentProjector();
        // A contribution made in month 1 earns no interest during month 1.
        $balances = $projector->projectMonthly(0, 100000, 0.12, 1);
        $this->assertSame(100000, $balances[0]);
    }

    public function testInvalidInputsAreRejected(): void
    {
        $projector = new InvestmentProjector();
        $this->assertThrows(static fn() => $projector->projectMonthly(-1, 0, 0.05, 12), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $projector->projectMonthly(1000000, 0, 0.05, -1), \InvalidArgumentException::class);
        $this->assertSame([], $projector->projectMonthly(1000000, 0, 0.05, 0));
    }

    public function testNonFiniteEffectiveAnnualReturnIsRejected(): void
    {
        // NAN comparisons are false, so the <= -1.0 range guard alone let NAN/INF
        // through silently; projectMonthly inherits the guard via its monthlyRate() call.
        $projector = new InvestmentProjector();
        foreach ([NAN, INF, -INF] as $return) {
            $this->assertThrows(
                static fn() => $projector->monthlyRate($return),
                \InvalidArgumentException::class
            );
            $this->assertThrows(
                static fn() => $projector->projectMonthly(1000000, 50000, $return, 12),
                \InvalidArgumentException::class
            );
        }
    }
}
