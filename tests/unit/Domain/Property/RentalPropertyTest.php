<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\RentalProperty;
use OpenWealth\Tests\Framework\TestCase;

final class RentalPropertyTest extends TestCase
{
    public function testCanonicalRoundTripPreservesRentalCashFlowsAndAssumptions(): void
    {
        $data = [
            'baseRentalIncomeCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'tenantUtilityPaymentsCents' => ['value' => 20000, 'provenance' => 'estimated'],
            'totalRentalIncomeCents' => ['value' => 120000, 'provenance' => 'estimated'],
            'recoverableExpensesCents' => ['value' => 15000, 'provenance' => 'estimated'],
            'nonRecoverableExpensesCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'propertyManagementExpensesCents' => ['value' => 5000, 'provenance' => 'estimated'],
            'maintenanceExpensesCents' => ['value' => 8000, 'provenance' => 'estimated'],
            'maintenanceReserveContributionsCents' => ['value' => 3000, 'provenance' => 'estimated'],
            'expectedVacancy' => ['value' => 0.05, 'provenance' => 'estimated'],
            'rentalIncomeGrowth' => ['value' => 0.02, 'provenance' => 'estimated'],
            'operatingExpenseGrowth' => ['value' => 0.03, 'provenance' => 'estimated'],
        ];

        $rental = RentalProperty::fromArray($data);

        $this->assertSame($data, $rental->toArray());
        $this->assertSame(120000, $rental->totalRentalIncomeCents->requireKnownCents());
        $this->assertSame(0.05, $rental->expectedVacancy->requireKnown());
    }

    public function testKnownRentalComponentsMustReconcileWithoutCopyingOrOverwriting(): void
    {
        $this->assertThrows(
            static fn (): RentalProperty => RentalProperty::fromArray(self::validData([
                'totalRentalIncomeCents' => ['value' => 120001, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $unknownTotal = RentalProperty::fromArray(self::validData([
            'totalRentalIncomeCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));
        $zero = RentalProperty::fromArray(self::validData([
            'baseRentalIncomeCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'tenantUtilityPaymentsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'totalRentalIncomeCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));

        $this->assertNull($unknownTotal->totalRentalIncomeCents->cents);
        $this->assertSame('unknown', $unknownTotal->totalRentalIncomeCents->provenance->value);
        $this->assertSame(0, $zero->totalRentalIncomeCents->requireKnownCents());
    }

    public function testRentalRejectsNegativeMoneyInvalidVacancyAndNonViableGrowth(): void
    {
        foreach (self::moneyFields() as $field) {
            $this->assertThrows(
                static fn (): RentalProperty => RentalProperty::fromArray(self::validData([
                    $field => ['value' => -1, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        foreach ([-0.01, 1.01] as $vacancy) {
            $this->assertThrows(
                static fn (): RentalProperty => RentalProperty::fromArray(self::validData([
                    'expectedVacancy' => ['value' => $vacancy, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        foreach (['rentalIncomeGrowth', 'operatingExpenseGrowth'] as $field) {
            $this->assertThrows(
                static fn (): RentalProperty => RentalProperty::fromArray(self::validData([
                    $field => ['value' => -1.0, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
    }

    public function testCanonicalRentalRejectsWrongTypesMissingAndUnknownKeys(): void
    {
        $this->assertThrows(
            static fn (): RentalProperty => RentalProperty::fromArray(self::validData([
                'expectedVacancy' => ['value' => 5, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['expectedVacancy']);
        $this->assertThrows(
            static fn (): RentalProperty => RentalProperty::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): RentalProperty => RentalProperty::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'baseRentalIncomeCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'tenantUtilityPaymentsCents' => ['value' => 20000, 'provenance' => 'confirmed'],
            'totalRentalIncomeCents' => ['value' => 120000, 'provenance' => 'confirmed'],
            'recoverableExpensesCents' => ['value' => 15000, 'provenance' => 'estimated'],
            'nonRecoverableExpensesCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'propertyManagementExpensesCents' => ['value' => 5000, 'provenance' => 'estimated'],
            'maintenanceExpensesCents' => ['value' => 8000, 'provenance' => 'estimated'],
            'maintenanceReserveContributionsCents' => ['value' => 3000, 'provenance' => 'estimated'],
            'expectedVacancy' => ['value' => 0.0, 'provenance' => 'estimated'],
            'rentalIncomeGrowth' => ['value' => 0.0, 'provenance' => 'estimated'],
            'operatingExpenseGrowth' => ['value' => 0.0, 'provenance' => 'estimated'],
        ], $overrides);
    }

    /** @return list<string> */
    private static function moneyFields(): array
    {
        return [
            'baseRentalIncomeCents', 'tenantUtilityPaymentsCents', 'totalRentalIncomeCents',
            'recoverableExpensesCents', 'nonRecoverableExpensesCents',
            'propertyManagementExpensesCents', 'maintenanceExpensesCents',
            'maintenanceReserveContributionsCents',
        ];
    }
}
