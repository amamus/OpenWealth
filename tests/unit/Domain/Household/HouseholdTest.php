<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\Household;
use OpenWealth\Tests\Framework\TestCase;

final class HouseholdTest extends TestCase
{
    public function testCanonicalRoundTripPreservesMultipleCollectionsAndTheirOrder(): void
    {
        $data = self::validData([
            'incomeSources' => [self::incomeData('income-2', 2000), self::incomeData('income-1', 1000)],
            'assets' => [self::assetData('asset-2'), self::assetData('asset-1')],
        ]);

        $household = Household::fromArray($data);

        $this->assertSame($data, $household->toArray());
        $this->assertCount(2, $household->incomeSources);
        $this->assertSame('income-2', $household->incomeSources[0]->id);
        $this->assertSame('income-1', $household->incomeSources[1]->id);
        $this->assertSame('asset-2', $household->assets[0]->id);
        $this->assertSame('asset-1', $household->assets[1]->id);
    }

    public function testDerivedExpenditureIsAlwaysLabelledAsAnEstimatedAssumption(): void
    {
        $derived = Household::fromArray(self::validData([
            'regularLivingExpensesCents' => ['value' => 120000, 'provenance' => 'estimated'],
            'expenditureBasis' => ['value' => 'derived_assumption', 'provenance' => 'confirmed'],
        ]));
        $actual = Household::fromArray(self::validData());

        $this->assertTrue($derived->isDerivedExpenditureAssumption());
        $this->assertFalse($actual->isDerivedExpenditureAssumption());
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData([
                'regularLivingExpensesCents' => ['value' => 120000, 'provenance' => 'confirmed'],
                'expenditureBasis' => ['value' => 'derived_assumption', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testUnknownMaterialValuesRemainNullInsteadOfBecomingZero(): void
    {
        $household = Household::fromArray(self::validData([
            'memberCount' => ['value' => null, 'provenance' => 'unknown'],
            'regularLivingExpensesCents' => ['value' => null, 'provenance' => 'unknown'],
            'liquidCashCents' => ['value' => null, 'provenance' => 'unknown'],
            'expenditureBasis' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertNull($household->memberCount->value);
        $this->assertNull($household->regularLivingExpensesCents->cents);
        $this->assertNull($household->liquidCashCents->cents);
        $this->assertNull($household->expenditureBasis->value);
        $this->assertFalse($household->isDerivedExpenditureAssumption());
        $this->assertSame('unknown', $household->liquidCashCents->provenance->value);
    }

    public function testZeroAmountsAndDependentsAreValidWithoutInvalidCountRules(): void
    {
        $household = Household::fromArray(self::validData([
            'memberCount' => ['value' => 1, 'provenance' => 'confirmed'],
            'dependentCount' => ['value' => 0, 'provenance' => 'confirmed'],
            'regularLivingExpensesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'otherRecurringExpensesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'maintenanceObligationsCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $dependentsOutsideHousehold = Household::fromArray(self::validData([
            'memberCount' => ['value' => 1, 'provenance' => 'confirmed'],
            'dependentCount' => ['value' => 2, 'provenance' => 'estimated'],
        ]));

        $this->assertSame(0, $household->dependentCount->requireKnown());
        $this->assertSame(0, $household->regularLivingExpensesCents->requireKnownCents());
        $this->assertSame(0, $household->otherRecurringExpensesCents->requireKnownCents());
        $this->assertSame(2, $dependentsOutsideHousehold->dependentCount->requireKnown());
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData([
                'memberCount' => ['value' => 0, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testHouseholdRejectsNegativeMoneyCountsAndNonViableGrowth(): void
    {
        $moneyFields = [
            'regularLivingExpensesCents', 'otherRecurringExpensesCents',
            'existingMonthlySavingsCents', 'currentInvestmentContributionsCents',
            'liquidCashCents', 'emergencyReserveCents', 'childcareExpensesCents',
            'maintenanceObligationsCents', 'expectedRetirementIncomeCents',
        ];
        foreach ($moneyFields as $field) {
            $this->assertThrows(
                static fn (): Household => Household::fromArray(self::validData([
                    $field => ['value' => -1, 'provenance' => 'confirmed'],
                ])),
                \InvalidArgumentException::class
            );
        }
        foreach (['incomeGrowth', 'expenseGrowth', 'inflation'] as $field) {
            $this->assertThrows(
                static fn (): Household => Household::fromArray(self::validData([
                    $field => ['value' => -1.0, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData([
                'dependentCount' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );

        $deflation = Household::fromArray(self::validData([
            'inflation' => ['value' => -0.05, 'provenance' => 'estimated'],
        ]));
        $this->assertSame(-0.05, $deflation->inflation->requireKnown());
    }

    public function testHouseholdRejectsDuplicateIdsAndBrokenEventReferences(): void
    {
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData([
                'incomeSources' => [self::incomeData('duplicate'), self::incomeData('duplicate')],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData([
                'scheduledEvents' => [self::eventData('event-1', 'missing-income')],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalHouseholdRejectsMissingUnknownKeysAndNonListCollections(): void
    {
        $missing = self::validData();
        unset($missing['housing']);
        $this->assertThrows(
            static fn (): Household => Household::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Household => Household::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );

        $nonList = self::validData();
        $nonList['incomeSources']['income-1'] = self::incomeData('income-1');
        $this->assertThrows(
            static fn (): Household => Household::fromArray($nonList),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'memberCount' => ['value' => 2, 'provenance' => 'confirmed'],
            'dependentCount' => ['value' => 1, 'provenance' => 'estimated'],
            'borrowerProfiles' => [self::profileData('borrower-1')],
            'incomeSources' => [self::incomeData('income-1')],
            'regularLivingExpensesCents' => ['value' => 150000, 'provenance' => 'confirmed'],
            'expenditureBasis' => ['value' => 'actual', 'provenance' => 'confirmed'],
            'otherRecurringExpensesCents' => ['value' => 20000, 'provenance' => 'estimated'],
            'existingMonthlySavingsCents' => ['value' => 50000, 'provenance' => 'confirmed'],
            'currentInvestmentContributionsCents' => ['value' => 30000, 'provenance' => 'estimated'],
            'liquidCashCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'emergencyReserveCents' => ['value' => 60000, 'provenance' => 'confirmed'],
            'incomeGrowth' => ['value' => 0.02, 'provenance' => 'estimated'],
            'expenseGrowth' => ['value' => 0.03, 'provenance' => 'estimated'],
            'inflation' => ['value' => 0.02, 'provenance' => 'estimated'],
            'childcareExpensesCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'maintenanceObligationsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'expectedRetirementIncomeCents' => ['value' => 200000, 'provenance' => 'estimated'],
            'assets' => [self::assetData('asset-1')],
            'liabilities' => [self::liabilityData('liability-1')],
            'scheduledEvents' => [self::eventData('event-1')],
            'housing' => self::housingData(),
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private static function profileData(string $id): array
    {
        return [
            'id' => $id,
            'currentAge' => ['value' => 45, 'provenance' => 'confirmed'],
            'expectedRetirementAge' => ['value' => 67, 'provenance' => 'estimated'],
            'employmentType' => ['value' => 'employed', 'provenance' => 'confirmed'],
            'employmentStatus' => ['value' => 'permanent', 'provenance' => 'confirmed'],
            'probationEndDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    private static function incomeData(string $id, int $amount = 100000): array
    {
        return [
            'id' => $id,
            'type' => ['value' => 'fixed', 'provenance' => 'confirmed'],
            'monthlyAmountCents' => ['value' => $amount, 'provenance' => 'confirmed'],
            'recognitionFactor' => ['value' => 1.0, 'provenance' => 'confirmed'],
            'availableFrom' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    private static function assetData(string $id): array
    {
        return [
            'id' => $id,
            'type' => ['value' => 'savings_account', 'provenance' => 'confirmed'],
            'recordedValueCents' => ['value' => 500000, 'provenance' => 'confirmed'],
            'availability' => ['value' => 'restricted', 'provenance' => 'confirmed'],
        ];
    }

    /** @return array<string, mixed> */
    private static function liabilityData(string $id): array
    {
        return [
            'id' => $id,
            'type' => ['value' => 'personal_loan', 'provenance' => 'confirmed'],
            'outstandingCents' => ['value' => 1000000, 'provenance' => 'confirmed'],
            'monthlyRepaymentCents' => ['value' => 25000, 'provenance' => 'confirmed'],
            'remainingTermMonths' => ['value' => 36, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.079, 'provenance' => 'confirmed'],
        ];
    }

    /** @return array<string, mixed> */
    private static function eventData(string $id, string $relatedId = 'income-1'): array
    {
        return [
            'id' => $id,
            'type' => ['value' => 'employment_change', 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2027-07-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'factor' => ['value' => 0.8, 'provenance' => 'estimated'],
            'relatedEntityId' => ['value' => $relatedId, 'provenance' => 'confirmed'],
        ];
    }

    /** @return array<string, mixed> */
    private static function housingData(): array
    {
        return [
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
        ];
    }
}
