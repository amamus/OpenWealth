<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Framework;

/** Literal canonical fixtures shared by snapshot restoration and validator tests. */
final class CanonicalSnapshotFixtures
{
    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    public static function validData(array $overrides = []): array
    {
        return array_merge([
            'schemaVersion' => 1,
            'effectiveDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'household' => self::householdData(),
            'properties' => [
                self::propertyData('property-2', 20000000, 19000000),
                self::propertyData('property-1', 10000000, 9500000),
            ],
            'acquisition' => ['value' => self::acquisitionData(), 'provenance' => 'confirmed'],
            'portfolios' => [
                self::portfolioData('portfolio-2', 123456, 'estimated'),
                self::portfolioData('portfolio-1', 0, 'confirmed'),
            ],
        ], $overrides);
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    public static function householdData(array $overrides = []): array
    {
        return array_merge([
            'memberCount' => ['value' => 2, 'provenance' => 'confirmed'],
            'dependentCount' => ['value' => 1, 'provenance' => 'estimated'],
            'borrowerProfiles' => [self::profileData('borrower-1')],
            'incomeSources' => [
                self::incomeData('income-2', 200000, 'estimated'),
                self::incomeData('income-1', 100000, 'confirmed'),
            ],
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
    public static function profileData(string $id): array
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
    public static function incomeData(
        string $id,
        ?int $amount = 100000,
        string $amountProvenance = 'confirmed'
    ): array {
        return [
            'id' => $id,
            'type' => ['value' => 'fixed', 'provenance' => 'confirmed'],
            'monthlyAmountCents' => ['value' => $amount, 'provenance' => $amountProvenance],
            'recognitionFactor' => ['value' => 1.0, 'provenance' => 'confirmed'],
            'availableFrom' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    public static function assetData(
        string $id,
        ?string $availability = 'restricted',
        string $availabilityProvenance = 'confirmed',
        ?int $value = 500000,
        string $valueProvenance = 'confirmed'
    ): array {
        return [
            'id' => $id,
            'type' => ['value' => 'savings_account', 'provenance' => 'confirmed'],
            'recordedValueCents' => ['value' => $value, 'provenance' => $valueProvenance],
            'availability' => ['value' => $availability, 'provenance' => $availabilityProvenance],
        ];
    }

    /** @return array<string, mixed> */
    public static function liabilityData(string $id): array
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
    public static function eventData(string $id, string $relatedId = 'income-1'): array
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

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    public static function housingData(array $overrides = []): array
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

    /** @return array<string, mixed> */
    public static function propertyData(
        string $id,
        int $marketValue = 10000000,
        ?int $saleOffer = 9500000,
        string $saleOfferProvenance = 'estimated'
    ): array {
        return [
            'id' => $id,
            'label' => null,
            'usage' => ['value' => 'owner_occupied', 'provenance' => 'confirmed'],
            'type' => ['value' => 'house', 'provenance' => 'confirmed'],
            'country' => ['value' => 'DE', 'provenance' => 'confirmed'],
            'region' => ['value' => 'BY', 'provenance' => 'confirmed'],
            'constructionYear' => ['value' => 1998, 'provenance' => 'estimated'],
            'livingAreaSquareMetres' => ['value' => 140.5, 'provenance' => 'estimated'],
            'landAreaSquareMetres' => ['value' => 500.0, 'provenance' => 'estimated'],
            'estimatedMarketValueCents' => ['value' => $marketValue, 'provenance' => 'estimated'],
            'originalAcquisitionPriceCents' => ['value' => 8000000, 'provenance' => 'confirmed'],
            'acquisitionDate' => ['value' => '2010-01-01', 'provenance' => 'confirmed'],
            'achievableSaleOfferCents' => ['value' => $saleOffer, 'provenance' => $saleOfferProvenance],
            'expectedSaleDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'sellingCostsCents' => ['value' => 300000, 'provenance' => 'estimated'],
            'expectedAppreciation' => ['value' => 0.02, 'provenance' => 'estimated'],
            'energyPerformance' => ['value' => 'A', 'provenance' => 'estimated'],
            'heatingSystem' => ['value' => 'heat_pump', 'provenance' => 'estimated'],
            'modernisationStatus' => ['value' => 'modernised', 'provenance' => 'estimated'],
            'plannedRenovationExpenditureCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'housingAssociationReservesCents' => ['value' => 20000, 'provenance' => 'confirmed'],
            'possibleExtraordinaryAssessmentsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'leaseholdObligations' => ['value' => null, 'provenance' => 'not_applicable'],
            'remainingLeaseholdTermMonths' => ['value' => null, 'provenance' => 'not_applicable'],
            'rental' => self::notApplicableRentalData(),
            'taxCashFlows' => [self::taxData('tax-' . $id)],
            'mortgages' => [self::mortgageData('mortgage-' . $id, $id)],
        ];
    }

    /** @return array<string, mixed> */
    public static function mortgageData(
        string $id,
        string $propertyId,
        int $principal = 90000000,
        int $payment = 487475
    ): array {
        return [
            'id' => $id,
            'propertyId' => $propertyId,
            'outstandingPrincipalCents' => ['value' => $principal, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.048, 'provenance' => 'confirmed'],
            'disclosedEffectiveAnnualRate' => ['value' => 0.0497, 'provenance' => 'confirmed'],
            'initialRepaymentRate' => ['value' => 0.02, 'provenance' => 'estimated'],
            'currentRepaymentRate' => ['value' => 0.03, 'provenance' => 'estimated'],
            'monthlyPaymentCents' => ['value' => $payment, 'provenance' => 'confirmed'],
            'repaymentTermMonths' => ['value' => 336, 'provenance' => 'estimated'],
            'fixationStartDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'fixationEndDate' => ['value' => '2037-01-01', 'provenance' => 'confirmed'],
            'residualDebtCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'residualDebtDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    public static function taxData(string $id): array
    {
        return [
            'id' => $id,
            'type' => ['value' => 'property_tax', 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => -120000, 'provenance' => 'estimated'],
        ];
    }

    /** @return array<string, mixed> */
    public static function notApplicableRentalData(): array
    {
        return [
            'baseRentalIncomeCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'tenantUtilityPaymentsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'totalRentalIncomeCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'recoverableExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'nonRecoverableExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'propertyManagementExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'maintenanceExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'maintenanceReserveContributionsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'expectedVacancy' => ['value' => null, 'provenance' => 'not_applicable'],
            'rentalIncomeGrowth' => ['value' => null, 'provenance' => 'not_applicable'],
            'operatingExpenseGrowth' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    public static function acquisitionData(): array
    {
        return [
            'id' => 'acquisition-1',
            'acquisitionType' => ['value' => 'existing_property', 'provenance' => 'confirmed'],
            'acquisitionDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            'purchasePriceCents' => ['value' => 80000000, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => null, 'provenance' => 'not_applicable'],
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
        ];
    }

    /** @return array<string, mixed> */
    public static function portfolioData(
        string $id,
        ?int $balance = 100000,
        string $balanceProvenance = 'confirmed'
    ): array {
        return [
            'id' => $id,
            'existingBalanceCents' => ['value' => $balance, 'provenance' => $balanceProvenance],
            'annualReturn' => ['value' => 0.05, 'provenance' => 'estimated'],
            'returnBasis' => ['value' => 'effective', 'provenance' => 'confirmed'],
            'annualFeeRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'taxTreatment' => ['value' => 'pre_tax', 'provenance' => 'estimated'],
            'taxRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'defaultContributionGrowth' => ['value' => 0.0, 'provenance' => 'estimated'],
            'surplusReinvestment' => ['value' => 'disabled', 'provenance' => 'confirmed'],
            'contributions' => [self::contributionData('contribution-' . $id)],
            'withdrawals' => [self::withdrawalData('withdrawal-' . $id)],
        ];
    }

    /** @return array<string, mixed> */
    public static function contributionData(string $id, int $amount = 50000): array
    {
        return [
            'id' => $id,
            'monthlyAmountCents' => ['value' => $amount, 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'annualGrowthRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'pauseStartDate' => ['value' => null, 'provenance' => 'not_applicable'],
            'pauseEndDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }

    /** @return array<string, mixed> */
    public static function withdrawalData(string $id, int $amount = 10000): array
    {
        return [
            'id' => $id,
            'amountCents' => ['value' => $amount, 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'recurrence' => ['value' => 'once', 'provenance' => 'estimated'],
            'endDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ];
    }
}
