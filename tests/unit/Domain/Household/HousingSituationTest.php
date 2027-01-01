<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\HousingSituation;
use OpenWealth\Tests\Framework\TestCase;

final class HousingSituationTest extends TestCase
{
    public function testRentingRoundTripPreservesCostsGrowthAndIncreaseDate(): void
    {
        $data = self::validData([
            'occupancy' => ['value' => 'renting', 'provenance' => 'confirmed'],
            'baseRentCents' => ['value' => 80000, 'provenance' => 'confirmed'],
            'utilityChargesCents' => ['value' => 20000, 'provenance' => 'estimated'],
            'totalRentCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'expectedRentalGrowth' => ['value' => 0.02, 'provenance' => 'estimated'],
            'rentalIncreaseDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'otherHousingCostsCents' => ['value' => 5000, 'provenance' => 'estimated'],
        ]);

        $housing = HousingSituation::fromArray($data);

        $this->assertSame($data, $housing->toArray());
        $this->assertSame(100000, $housing->totalRentCents->requireKnownCents());
        $this->assertSame(0.02, $housing->expectedRentalGrowth->requireKnown());
        $this->assertSame('2028-01-01', $housing->rentalIncreaseDate->requireKnown());
    }

    public function testOwnerCostsAndExplicitOverlapDatesRoundTripIndependently(): void
    {
        $data = self::validData([
            'occupancy' => ['value' => 'owner_occupied', 'provenance' => 'confirmed'],
            'baseRentCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'utilityChargesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'totalRentCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'expectedRentalGrowth' => ['value' => null, 'provenance' => 'not_applicable'],
            'rentalIncreaseDate' => ['value' => null, 'provenance' => 'not_applicable'],
            'mortgagePaymentsCents' => ['value' => 300000, 'provenance' => 'confirmed'],
            'operatingCostsCents' => ['value' => 40000, 'provenance' => 'estimated'],
            'managementCostsCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'maintenanceCostsCents' => ['value' => 20000, 'provenance' => 'estimated'],
            'insuranceCostsCents' => ['value' => 12000, 'provenance' => 'estimated'],
            'propertyTaxesCents' => ['value' => 15000, 'provenance' => 'estimated'],
            'extraordinaryMaintenanceCents' => ['value' => 50000, 'provenance' => 'estimated'],
            'rentRemovalDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            'overlapUntilDate' => ['value' => '2027-08-31', 'provenance' => 'estimated'],
        ]);

        $housing = HousingSituation::fromArray($data);

        $this->assertSame($data, $housing->toArray());
        $this->assertSame(300000, $housing->mortgagePaymentsCents->requireKnownCents());
        $this->assertSame('2027-06-01', $housing->rentRemovalDate->requireKnown());
        $this->assertSame('2027-08-31', $housing->overlapUntilDate->requireKnown());
        $this->assertNull($housing->totalRentCents->cents);
    }

    public function testKnownRentComponentsMustReconcileWithoutOverwritingTotal(): void
    {
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                'baseRentCents' => ['value' => 80000, 'provenance' => 'confirmed'],
                'utilityChargesCents' => ['value' => 20000, 'provenance' => 'confirmed'],
                'totalRentCents' => ['value' => 100001, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );

        $zero = HousingSituation::fromArray(self::validData([
            'baseRentCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'utilityChargesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'totalRentCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $unknownTotal = HousingSituation::fromArray(self::validData([
            'baseRentCents' => ['value' => 80000, 'provenance' => 'confirmed'],
            'utilityChargesCents' => ['value' => 20000, 'provenance' => 'confirmed'],
            'totalRentCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->totalRentCents->requireKnownCents());
        $this->assertNull($unknownTotal->totalRentCents->cents);
        $this->assertSame('unknown', $unknownTotal->totalRentCents->provenance->value);
    }

    public function testEveryHousingMoneyFieldRejectsNegativeValues(): void
    {
        $fields = [
            'baseRentCents', 'utilityChargesCents', 'totalRentCents', 'otherHousingCostsCents',
            'mortgagePaymentsCents', 'operatingCostsCents', 'managementCostsCents',
            'maintenanceCostsCents', 'insuranceCostsCents', 'propertyTaxesCents',
            'extraordinaryMaintenanceCents',
        ];
        foreach ($fields as $field) {
            $this->assertThrows(
                static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                    $field => ['value' => -1, 'provenance' => 'confirmed'],
                ])),
                \InvalidArgumentException::class
            );
        }
    }

    public function testHousingRejectsInvalidOccupancyDatesAndGrowthType(): void
    {
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                'occupancy' => ['value' => 'home_address', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                'rentRemovalDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                'expectedRentalGrowth' => ['value' => 2, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testExpectedRentalGrowthMustBeGreaterThanNegativeOne(): void
    {
        foreach ([-1.0, -1.5] as $growth) {
            $this->assertThrows(
                static fn (): HousingSituation => HousingSituation::fromArray(self::validData([
                    'expectedRentalGrowth' => ['value' => $growth, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }

        $valid = HousingSituation::fromArray(self::validData([
            'expectedRentalGrowth' => ['value' => -0.99, 'provenance' => 'estimated'],
        ]));
        $this->assertSame(-0.99, $valid->expectedRentalGrowth->requireKnown());
    }

    public function testCanonicalHousingRejectsMissingAndUnknownKeys(): void
    {
        $missing = self::validData();
        unset($missing['totalRentCents']);
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): HousingSituation => HousingSituation::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'occupancy' => ['value' => 'renting', 'provenance' => 'confirmed'],
            'baseRentCents' => ['value' => 80000, 'provenance' => 'confirmed'],
            'utilityChargesCents' => ['value' => 20000, 'provenance' => 'confirmed'],
            'totalRentCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'expectedRentalGrowth' => ['value' => 0.0, 'provenance' => 'estimated'],
            'otherHousingCostsCents' => ['value' => 0, 'provenance' => 'estimated'],
            'mortgagePaymentsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'operatingCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'managementCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'maintenanceCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'insuranceCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'propertyTaxesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'extraordinaryMaintenanceCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'rentalIncreaseDate' => ['value' => null, 'provenance' => 'not_applicable'],
            'rentRemovalDate' => ['value' => null, 'provenance' => 'not_applicable'],
            'overlapUntilDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
