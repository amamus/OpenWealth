<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Tests\Framework\TestCase;

final class AcquisitionCostCalculatorTest extends TestCase
{
    public function testFixtureBPriceFromTotalBudget(): void
    {
        // Fixture B (MasterImplementationPrompt.md section 64): budget EUR 1,000,000,
        // acquisition costs 8% of the purchase price.
        $calculator = new AcquisitionCostCalculator();
        $result = $calculator->priceFromTotalBudget(100000000, 0.08);

        $this->assertSame(92592593, $result['priceCents']);   // EUR 925,925.93
        $this->assertSame(7407407, $result['costsCents']);    // EUR 74,074.07
        $this->assertSame(100000000, $result['priceCents'] + $result['costsCents'], 'price + costs must equal the budget exactly');
    }

    public function testFixtureBRoundTrip(): void
    {
        $calculator = new AcquisitionCostCalculator();
        $this->assertSame(100000000, $calculator->totalBudgetFromPrice(92592593, 0.08));
    }

    public function testTransactionCostsAreNotPartOfMarketValue(): void
    {
        // Section 14: transaction costs never count towards the property's market value.
        $calculator = new AcquisitionCostCalculator();
        $result = $calculator->priceFromTotalBudget(100000000, 0.08);
        $this->assertTrue($result['priceCents'] < 100000000);
        $zeroCosts = $calculator->priceFromTotalBudget(100000000, 0.0);
        $this->assertSame(100000000, $zeroCosts['priceCents']);
        $this->assertSame(0, $zeroCosts['costsCents']);
    }

    public function testInvalidInputsAreRejected(): void
    {
        $calculator = new AcquisitionCostCalculator();
        $this->assertThrows(static fn() => $calculator->priceFromTotalBudget(0, 0.08), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $calculator->priceFromTotalBudget(100000000, -0.01), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $calculator->totalBudgetFromPrice(0, 0.08), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $calculator->totalBudgetFromPrice(92592593, -0.01), \InvalidArgumentException::class);
    }

    public function testExtremeRateCannotUnderflowToAZeroPricedAcquisition(): void
    {
        $calculator = new AcquisitionCostCalculator();

        $this->assertThrows(
            static fn (): array => $calculator->priceFromTotalBudget(1, PHP_FLOAT_MAX),
            \InvalidArgumentException::class
        );
    }

    public function testNonFiniteCostRateIsRejected(): void
    {
        // Before the finite guards, a NAN costRate yielded a silent priceCents of 0
        // and INF a silent 0 as well. Both directions must throw InvalidArgumentException.
        $calculator = new AcquisitionCostCalculator();
        foreach ([NAN, INF, -INF] as $rate) {
            $this->assertThrows(
                static fn() => $calculator->priceFromTotalBudget(100000000, $rate),
                \InvalidArgumentException::class
            );
            $this->assertThrows(
                static fn() => $calculator->totalBudgetFromPrice(92592593, $rate),
                \InvalidArgumentException::class
            );
        }
    }
}
