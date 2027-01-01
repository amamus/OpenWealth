<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Rental-specific property inputs; non-rented use can mark every field not_applicable. */
final class RentalProperty
{
    public function __construct(
        public readonly MoneyInput $baseRentalIncomeCents,
        public readonly MoneyInput $tenantUtilityPaymentsCents,
        public readonly MoneyInput $totalRentalIncomeCents,
        public readonly MoneyInput $recoverableExpensesCents,
        public readonly MoneyInput $nonRecoverableExpensesCents,
        public readonly MoneyInput $propertyManagementExpensesCents,
        public readonly MoneyInput $maintenanceExpensesCents,
        public readonly MoneyInput $maintenanceReserveContributionsCents,
        public readonly ScalarInput $expectedVacancy,
        public readonly ScalarInput $rentalIncomeGrowth,
        public readonly ScalarInput $operatingExpenseGrowth,
    ) {
        foreach ($this->moneyInputs() as $money) {
            if ($money->cents !== null && $money->cents < 0) {
                throw new \InvalidArgumentException('Rental monetary inputs must be >= 0');
            }
        }
        $vacancy = CanonicalCodec::knownFloat($expectedVacancy);
        if ($vacancy !== null && ($vacancy < 0.0 || $vacancy > 1.0)) {
            throw new \InvalidArgumentException('Expected vacancy must be between 0 and 1');
        }
        foreach ([$rentalIncomeGrowth, $operatingExpenseGrowth] as $growth) {
            $value = CanonicalCodec::knownFloat($growth);
            if ($value !== null && $value <= -1.0) {
                throw new \InvalidArgumentException('Rental growth inputs must be > -1');
            }
        }
        if (
            $baseRentalIncomeCents->cents !== null
            && $tenantUtilityPaymentsCents->cents !== null
            && $totalRentalIncomeCents->cents !== null
        ) {
            $expected = MonetaryMath::add(
                $baseRentalIncomeCents->cents,
                $tenantUtilityPaymentsCents->cents
            );
            if ($totalRentalIncomeCents->cents !== $expected) {
                throw new \InvalidArgumentException('Known rental components do not reconcile with total rental income');
            }
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'baseRentalIncomeCents' => $this->baseRentalIncomeCents->toArray(),
            'tenantUtilityPaymentsCents' => $this->tenantUtilityPaymentsCents->toArray(),
            'totalRentalIncomeCents' => $this->totalRentalIncomeCents->toArray(),
            'recoverableExpensesCents' => $this->recoverableExpensesCents->toArray(),
            'nonRecoverableExpensesCents' => $this->nonRecoverableExpensesCents->toArray(),
            'propertyManagementExpensesCents' => $this->propertyManagementExpensesCents->toArray(),
            'maintenanceExpensesCents' => $this->maintenanceExpensesCents->toArray(),
            'maintenanceReserveContributionsCents' => $this->maintenanceReserveContributionsCents->toArray(),
            'expectedVacancy' => $this->expectedVacancy->toArray(),
            'rentalIncomeGrowth' => $this->rentalIncomeGrowth->toArray(),
            'operatingExpenseGrowth' => $this->operatingExpenseGrowth->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'baseRentalIncomeCents', 'tenantUtilityPaymentsCents', 'totalRentalIncomeCents',
            'recoverableExpensesCents', 'nonRecoverableExpensesCents',
            'propertyManagementExpensesCents', 'maintenanceExpensesCents',
            'maintenanceReserveContributionsCents', 'expectedVacancy',
            'rentalIncomeGrowth', 'operatingExpenseGrowth',
        ]);
        return new self(
            baseRentalIncomeCents: CanonicalCodec::money($data['baseRentalIncomeCents']),
            tenantUtilityPaymentsCents: CanonicalCodec::money($data['tenantUtilityPaymentsCents']),
            totalRentalIncomeCents: CanonicalCodec::money($data['totalRentalIncomeCents']),
            recoverableExpensesCents: CanonicalCodec::money($data['recoverableExpensesCents']),
            nonRecoverableExpensesCents: CanonicalCodec::money($data['nonRecoverableExpensesCents']),
            propertyManagementExpensesCents: CanonicalCodec::money($data['propertyManagementExpensesCents']),
            maintenanceExpensesCents: CanonicalCodec::money($data['maintenanceExpensesCents']),
            maintenanceReserveContributionsCents: CanonicalCodec::money($data['maintenanceReserveContributionsCents']),
            expectedVacancy: CanonicalCodec::scalar($data['expectedVacancy']),
            rentalIncomeGrowth: CanonicalCodec::scalar($data['rentalIncomeGrowth']),
            operatingExpenseGrowth: CanonicalCodec::scalar($data['operatingExpenseGrowth']),
        );
    }

    /** @return list<MoneyInput> */
    private function moneyInputs(): array
    {
        return [
            $this->baseRentalIncomeCents, $this->tenantUtilityPaymentsCents,
            $this->totalRentalIncomeCents, $this->recoverableExpensesCents,
            $this->nonRecoverableExpensesCents, $this->propertyManagementExpensesCents,
            $this->maintenanceExpensesCents, $this->maintenanceReserveContributionsCents,
        ];
    }
}
