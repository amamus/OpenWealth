<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\Acquisition;
use OpenWealth\Tests\Framework\TestCase;

final class AcquisitionTest extends TestCase
{
    public function testItemisedPriceSourceRoundTripPreservesEveryCostAndProvenance(): void
    {
        $data = self::validData();

        $acquisition = Acquisition::fromArray($data);

        $this->assertSame($data, $acquisition->toArray());
        $this->assertSame(80000000, $acquisition->purchasePriceCents->requireKnownCents());
        $this->assertNull($acquisition->totalBudgetCents->cents);
        $this->assertSame(4000000, $acquisition->transferTaxCents->requireKnownCents());
        $this->assertSame(0, $acquisition->brokerFeesCents->requireKnownCents());
        $this->assertSame('itemised_fixed_cents', $acquisition->costBasis->requireKnown());
        $this->assertSame('purchase_price', $acquisition->sourceDirection->requireKnown());
    }

    public function testTotalBudgetSourceRemainsDistinctFromPriceSource(): void
    {
        $data = self::validData([
            'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
            'totalBudgetCents' => ['value' => 84300000, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
        ]);

        $acquisition = Acquisition::fromArray($data);

        $this->assertSame($data, $acquisition->toArray());
        $this->assertNull($acquisition->purchasePriceCents->cents);
        $this->assertSame(84300000, $acquisition->totalBudgetCents->requireKnownCents());
        $this->assertSame('total_budget', $acquisition->sourceDirection->requireKnown());
    }

    public function testZeroCostsAreValidButUnknownCostsAreNotConvertedToZero(): void
    {
        $zero = Acquisition::fromArray(self::validData());
        $unknown = Acquisition::fromArray(self::validData([
            'transferTaxCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->brokerFeesCents->requireKnownCents());
        $this->assertSame(0, $zero->renovationExpensesCents->requireKnownCents());
        $this->assertNull($unknown->transferTaxCents->cents);
        $this->assertSame('unknown', $unknown->transferTaxCents->provenance->value);
    }

    public function testPriceAndBudgetMustBePositiveWhenKnown(): void
    {
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'purchasePriceCents' => ['value' => 0, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
                'totalBudgetCents' => ['value' => 0, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testSourceDirectionMustMatchTheSuppliedSourceValues(): void
    {
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'totalBudgetCents' => ['value' => null, 'provenance' => 'not_applicable'],
                'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'totalBudgetCents' => ['value' => null, 'provenance' => 'not_applicable'],
                'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'sourceDirection' => ['value' => 'market_value', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testMixedOrContradictoryCostBasesAreRejected(): void
    {
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'costBasis' => ['value' => 'aggregate_rate', 'provenance' => 'confirmed'],
                'transactionCostRate' => ['value' => 0.08, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'transactionCostRate' => ['value' => 0.08, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'costBasis' => ['value' => 'guessed', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testAcquisitionRejectsNegativeMoneyRatesAndInvalidDates(): void
    {
        foreach (self::nonNegativeMoneyFields() as $field) {
            $this->assertThrows(
                static fn (): Acquisition => Acquisition::fromArray(self::validData([
                    $field => ['value' => -1, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'expectedPropertyAppreciation' => ['value' => -1.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'acquisitionDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalAcquisitionRejectsInvalidTypeMissingAndUnknownKeys(): void
    {
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData([
                'acquisitionType' => ['value' => 'certified_valuation', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['transferTaxCents']);
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Acquisition => Acquisition::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'acquisition-1',
            'acquisitionType' => ['value' => 'existing_property', 'provenance' => 'confirmed'],
            'acquisitionDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            'purchasePriceCents' => ['value' => 80000000, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => null, 'provenance' => 'unknown'],
            'sourceDirection' => ['value' => 'purchase_price', 'provenance' => 'confirmed'],
            'costBasis' => ['value' => 'itemised_fixed_cents', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => null, 'provenance' => 'not_applicable'],
            'transferTaxCents' => ['value' => 4000000, 'provenance' => 'estimated'],
            'notaryCostsCents' => ['value' => 200000, 'provenance' => 'estimated'],
            'landRegistryCostsCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'brokerFeesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'renovationExpensesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'constructionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'contingencyReservesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'otherAcquisitionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'availableEquityCents' => ['value' => 20000000, 'provenance' => 'estimated'],
            'retainedCashReservesCents' => ['value' => 5000000, 'provenance' => 'estimated'],
            'expectedMonthlyOwnershipCostsCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'expectedMonthlyMaintenanceCents' => ['value' => 50000, 'provenance' => 'estimated'],
            'expectedPropertyAppreciation' => ['value' => 0.02, 'provenance' => 'estimated'],
        ], $overrides);
    }

    /** @return list<string> */
    private static function nonNegativeMoneyFields(): array
    {
        return [
            'transferTaxCents', 'notaryCostsCents', 'landRegistryCostsCents', 'brokerFeesCents',
            'renovationExpensesCents', 'constructionCostsCents', 'contingencyReservesCents',
            'otherAcquisitionCostsCents', 'availableEquityCents', 'retainedCashReservesCents',
            'expectedMonthlyOwnershipCostsCents', 'expectedMonthlyMaintenanceCents',
        ];
    }
}
