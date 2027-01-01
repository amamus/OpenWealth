<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Current housing inputs; dates are explicit and no scenario removal is implicit. */
final class HousingSituation
{
    private const OCCUPANCY = ['renting', 'owner_occupied', 'living_with_others', 'other'];

    public function __construct(
        public readonly ScalarInput $occupancy,
        public readonly MoneyInput $baseRentCents,
        public readonly MoneyInput $utilityChargesCents,
        public readonly MoneyInput $totalRentCents,
        public readonly ScalarInput $expectedRentalGrowth,
        public readonly MoneyInput $otherHousingCostsCents,
        public readonly MoneyInput $mortgagePaymentsCents,
        public readonly MoneyInput $operatingCostsCents,
        public readonly MoneyInput $managementCostsCents,
        public readonly MoneyInput $maintenanceCostsCents,
        public readonly MoneyInput $insuranceCostsCents,
        public readonly MoneyInput $propertyTaxesCents,
        public readonly MoneyInput $extraordinaryMaintenanceCents,
        public readonly ScalarInput $rentalIncreaseDate,
        public readonly ScalarInput $rentRemovalDate,
        public readonly ScalarInput $overlapUntilDate,
    ) {
        $occupancy = CanonicalCodec::knownString($this->occupancy);
        if ($occupancy !== null && !in_array($occupancy, self::OCCUPANCY, true)) {
            throw new \InvalidArgumentException('Unsupported housing occupancy');
        }
        foreach ($this->moneyInputs() as $money) {
            self::assertNonNegative($money);
        }
        $expectedRentalGrowth = CanonicalCodec::knownFloat($this->expectedRentalGrowth);
        if ($expectedRentalGrowth !== null && $expectedRentalGrowth <= -1.0) {
            throw new \InvalidArgumentException('Expected rental growth must be > -1');
        }
        CanonicalCodec::knownDate($this->rentalIncreaseDate);
        CanonicalCodec::knownDate($this->rentRemovalDate);
        CanonicalCodec::knownDate($this->overlapUntilDate);

        if (
            $this->baseRentCents->cents !== null
            && $this->utilityChargesCents->cents !== null
            && $this->totalRentCents->cents !== null
        ) {
            $expectedTotal = MonetaryMath::add(
                $this->baseRentCents->cents,
                $this->utilityChargesCents->cents
            );
            if ($this->totalRentCents->cents !== $expectedTotal) {
                throw new \InvalidArgumentException('Known rent components do not reconcile with total rent');
            }
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'occupancy' => $this->occupancy->toArray(),
            'baseRentCents' => $this->baseRentCents->toArray(),
            'utilityChargesCents' => $this->utilityChargesCents->toArray(),
            'totalRentCents' => $this->totalRentCents->toArray(),
            'expectedRentalGrowth' => $this->expectedRentalGrowth->toArray(),
            'otherHousingCostsCents' => $this->otherHousingCostsCents->toArray(),
            'mortgagePaymentsCents' => $this->mortgagePaymentsCents->toArray(),
            'operatingCostsCents' => $this->operatingCostsCents->toArray(),
            'managementCostsCents' => $this->managementCostsCents->toArray(),
            'maintenanceCostsCents' => $this->maintenanceCostsCents->toArray(),
            'insuranceCostsCents' => $this->insuranceCostsCents->toArray(),
            'propertyTaxesCents' => $this->propertyTaxesCents->toArray(),
            'extraordinaryMaintenanceCents' => $this->extraordinaryMaintenanceCents->toArray(),
            'rentalIncreaseDate' => $this->rentalIncreaseDate->toArray(),
            'rentRemovalDate' => $this->rentRemovalDate->toArray(),
            'overlapUntilDate' => $this->overlapUntilDate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'occupancy', 'baseRentCents', 'utilityChargesCents', 'totalRentCents',
            'expectedRentalGrowth', 'otherHousingCostsCents', 'mortgagePaymentsCents',
            'operatingCostsCents', 'managementCostsCents', 'maintenanceCostsCents',
            'insuranceCostsCents', 'propertyTaxesCents', 'extraordinaryMaintenanceCents',
            'rentalIncreaseDate', 'rentRemovalDate', 'overlapUntilDate',
        ]);
        return new self(
            occupancy: CanonicalCodec::scalar($data['occupancy']),
            baseRentCents: CanonicalCodec::money($data['baseRentCents']),
            utilityChargesCents: CanonicalCodec::money($data['utilityChargesCents']),
            totalRentCents: CanonicalCodec::money($data['totalRentCents']),
            expectedRentalGrowth: CanonicalCodec::scalar($data['expectedRentalGrowth']),
            otherHousingCostsCents: CanonicalCodec::money($data['otherHousingCostsCents']),
            mortgagePaymentsCents: CanonicalCodec::money($data['mortgagePaymentsCents']),
            operatingCostsCents: CanonicalCodec::money($data['operatingCostsCents']),
            managementCostsCents: CanonicalCodec::money($data['managementCostsCents']),
            maintenanceCostsCents: CanonicalCodec::money($data['maintenanceCostsCents']),
            insuranceCostsCents: CanonicalCodec::money($data['insuranceCostsCents']),
            propertyTaxesCents: CanonicalCodec::money($data['propertyTaxesCents']),
            extraordinaryMaintenanceCents: CanonicalCodec::money($data['extraordinaryMaintenanceCents']),
            rentalIncreaseDate: CanonicalCodec::scalar($data['rentalIncreaseDate']),
            rentRemovalDate: CanonicalCodec::scalar($data['rentRemovalDate']),
            overlapUntilDate: CanonicalCodec::scalar($data['overlapUntilDate']),
        );
    }

    /** @return list<MoneyInput> */
    private function moneyInputs(): array
    {
        return [
            $this->baseRentCents, $this->utilityChargesCents, $this->totalRentCents,
            $this->otherHousingCostsCents, $this->mortgagePaymentsCents,
            $this->operatingCostsCents, $this->managementCostsCents,
            $this->maintenanceCostsCents, $this->insuranceCostsCents,
            $this->propertyTaxesCents, $this->extraordinaryMaintenanceCents,
        ];
    }

    private static function assertNonNegative(MoneyInput $money): void
    {
        if ($money->cents !== null && $money->cents < 0) {
            throw new \InvalidArgumentException('Housing monetary inputs must be >= 0');
        }
    }
}
