<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance;

use OpenWealth\Domain\Finance\BalanceSheet;
use OpenWealth\Domain\Finance\Inflation\InflationAdjuster;
use OpenWealth\Domain\Finance\Investment\InvestmentProjector;
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\AnnuityCalculator;
use OpenWealth\Domain\Finance\Rounding;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Tests\Framework\TestCase;

final class MonetarySafetyTest extends TestCase
{
    private const MAX = 9_007_199_254_740_991;

    public function testUnsafeRoundingNeverCasts(): void
    {
        foreach ([NAN, INF, -INF] as $value) {
            $this->assertThrows(fn() => Rounding::halfUpToCents($value), \InvalidArgumentException::class);
        }
        foreach ([self::MAX + 1, -self::MAX - 1, 2 ** 63] as $value) {
            $this->assertThrows(fn() => Rounding::halfUpToCents($value), \OverflowException::class);
        }
        $this->assertSame(self::MAX, Rounding::halfUpToCents(self::MAX));
    }

    public function testCompoundGrowthCannotWrap(): void
    {
        $p = new InvestmentProjector();
        $this->assertThrows(fn() => $p->projectMonthly(100000000, 0, .75, 600), \OverflowException::class);
        $this->assertThrows(fn() => $p->projectMonthly(self::MAX, -100, .05, 1), \OverflowException::class);
    }

    public function testCheckedContributionsInBothDirections(): void
    {
        $p = new InvestmentProjector();
        $this->assertThrows(fn() => $p->projectMonthly(1, PHP_INT_MAX, 0, 1), \InvalidArgumentException::class);
        $this->assertThrows(fn() => $p->projectMonthly(self::MAX, 1, 0, 1), \OverflowException::class);
        $this->assertThrows(fn() => $p->projectMonthly(0, -self::MAX, 0, 2), \OverflowException::class);
        $this->assertSame([-1, -2], $p->projectMonthly(0, -1, 0, 2));
    }

    public function testFiniteInputsCannotYieldInvalidInflationResults(): void
    {
        $i = new InflationAdjuster();
        $this->assertThrows(fn() => $i->realReturn(PHP_FLOAT_MAX, -.5), \OverflowException::class);
        $this->assertThrows(fn() => $i->realValueCents(1, -.5, 2000), \OverflowException::class);
        $this->assertThrows(fn() => $i->realValueCents(1, 1, 2000), \OverflowException::class);
        $this->assertThrows(fn() => $i->realValueCents(10000000, -.5, 50), \OverflowException::class);
    }

    public function testMortgageLimitsApplyBeforePosting(): void
    {
        $g = new AmortizationScheduleGenerator();
        $a = new AnnuityCalculator();
        $this->assertThrows(fn() => $g->generate(4611686018427387903, 72, 3), \InvalidArgumentException::class);
        $this->assertThrows(fn() => $g->generateWithPayment(self::MAX, .12, self::MAX, 1), \OverflowException::class);
        $this->assertThrows(fn() => $a->monthlyPaymentCents(10000, PHP_FLOAT_MAX, 2), \OverflowException::class);
        $this->assertThrows(fn() => $a->monthlyPaymentZeroInterestCents(PHP_INT_MAX, 12), \InvalidArgumentException::class);
    }

    public function testAcquisitionAndBalanceSheetLimits(): void
    {
        $a = new AcquisitionCostCalculator();
        $this->assertThrows(fn() => $a->totalBudgetFromPrice(100, PHP_FLOAT_MAX), \OverflowException::class);
        $this->assertThrows(fn() => $a->priceFromTotalBudget(PHP_INT_MAX, .08), \InvalidArgumentException::class);
        $this->assertThrows(fn() => new BalanceSheet(0, PHP_INT_MAX), \InvalidArgumentException::class);
        $this->assertSame(-self::MAX, (new BalanceSheet(0, self::MAX))->netWealthCents());
    }
}
