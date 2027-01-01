<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** @internal Fixed canonical schema used by the server-side input validator. */
final class InputSchema
{
    /** @return array<string, array<string, mixed>> */
    public static function household(): array
    {
        return [
            'memberCount' => self::scalar('int', ['min' => 1, 'allowNotApplicable' => false]),
            'dependentCount' => self::scalar('int', ['min' => 0, 'allowNotApplicable' => false]),
            'borrowerProfiles' => self::list(self::borrowerProfile()),
            'incomeSources' => self::list(self::incomeSource()),
            'regularLivingExpensesCents' => self::money(0, null, false),
            'expenditureBasis' => self::scalar('string', [
                'values' => ['actual', 'derived_assumption'],
                'allowNotApplicable' => false,
            ]),
            'otherRecurringExpensesCents' => self::money(0),
            'existingMonthlySavingsCents' => self::money(0),
            'currentInvestmentContributionsCents' => self::money(0),
            'liquidCashCents' => self::money(0),
            'emergencyReserveCents' => self::money(0),
            'incomeGrowth' => self::scalar('float', ['minExclusive' => -1.0, 'allowNotApplicable' => false]),
            'expenseGrowth' => self::scalar('float', ['minExclusive' => -1.0, 'allowNotApplicable' => false]),
            'inflation' => self::scalar('float', ['minExclusive' => -1.0, 'allowNotApplicable' => false]),
            'childcareExpensesCents' => self::money(0),
            'maintenanceObligationsCents' => self::money(0),
            'expectedRetirementIncomeCents' => self::money(0),
            'assets' => self::list(self::asset()),
            'liabilities' => self::list(self::liability()),
            'scheduledEvents' => self::list(self::scheduledEvent()),
            'housing' => self::object(self::housingSituation()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function property(): array
    {
        return [
            'id' => self::id(),
            'label' => ['kind' => 'nullable_string', 'maxLength' => 200],
            'usage' => self::scalar('string', [
                'values' => ['owner_occupied', 'rented', 'vacant', 'other'],
                'allowNotApplicable' => false,
            ]),
            'type' => self::scalar('string', [
                'values' => ['house', 'apartment', 'land', 'commercial', 'other'],
                'allowNotApplicable' => false,
            ]),
            'country' => self::scalar('string', ['allowNotApplicable' => false]),
            'region' => self::scalar('string', ['allowNotApplicable' => false]),
            'constructionYear' => self::scalar('int', ['min' => 0]),
            'livingAreaSquareMetres' => self::scalar('float', ['min' => 0.0]),
            'landAreaSquareMetres' => self::scalar('float', ['min' => 0.0]),
            'estimatedMarketValueCents' => self::money(0, null, false),
            'originalAcquisitionPriceCents' => self::money(0),
            'acquisitionDate' => self::scalar('date'),
            'achievableSaleOfferCents' => self::money(0),
            'expectedSaleDate' => self::scalar('date'),
            'sellingCostsCents' => self::money(0),
            'expectedAppreciation' => self::scalar('float', ['minExclusive' => -1.0]),
            'energyPerformance' => self::scalar('string'),
            'heatingSystem' => self::scalar('string'),
            'modernisationStatus' => self::scalar('string'),
            'plannedRenovationExpenditureCents' => self::money(0),
            'housingAssociationReservesCents' => self::money(0),
            'possibleExtraordinaryAssessmentsCents' => self::money(0),
            'leaseholdObligations' => self::scalar('string'),
            'remainingLeaseholdTermMonths' => self::scalar('int', ['min' => 0]),
            'rental' => self::object(self::rentalProperty()),
            'taxCashFlows' => self::list(self::taxCashFlow()),
            'mortgages' => self::list(self::mortgage()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function portfolio(): array
    {
        return [
            'id' => self::id(),
            'existingBalanceCents' => self::money(0, null, false),
            'annualReturn' => self::scalar('float', ['allowNotApplicable' => false]),
            'returnBasis' => self::scalar('string', [
                'values' => ['nominal', 'effective'],
                'allowNotApplicable' => false,
            ]),
            'annualFeeRate' => self::scalar('float', ['min' => 0.0]),
            'taxTreatment' => self::scalar('string', [
                'values' => ['pre_tax', 'post_tax', 'deferred', 'other'],
            ]),
            'taxRate' => self::scalar('float', ['min' => 0.0, 'max' => 1.0]),
            'defaultContributionGrowth' => self::scalar('float', ['minExclusive' => -1.0]),
            'surplusReinvestment' => self::scalar('string', [
                'values' => ['enabled', 'disabled'],
                'allowNotApplicable' => false,
            ]),
            'contributions' => self::list(self::contribution()),
            'withdrawals' => self::list(self::withdrawal()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function acquisition(): array
    {
        return [
            'id' => self::id(),
            'acquisitionType' => self::scalar('string', [
                'values' => ['existing_property', 'new_construction', 'modernisation', 'other'],
                'allowNotApplicable' => false,
            ]),
            'acquisitionDate' => self::scalar('date', ['allowNotApplicable' => false]),
            'purchasePriceCents' => self::money(null, null, true, 0),
            'totalBudgetCents' => self::money(null, null, true, 0),
            'sourceDirection' => self::scalar('string', [
                'values' => ['purchase_price', 'total_budget', 'both'],
                'allowNotApplicable' => false,
            ]),
            'costBasis' => self::scalar('string', [
                'values' => ['itemised_fixed_cents', 'aggregate_rate'],
                'allowNotApplicable' => false,
            ]),
            'transactionCostRate' => self::scalar('float', ['min' => 0.0]),
            'transferTaxCents' => self::money(0),
            'notaryCostsCents' => self::money(0),
            'landRegistryCostsCents' => self::money(0),
            'brokerFeesCents' => self::money(0),
            'renovationExpensesCents' => self::money(0),
            'constructionCostsCents' => self::money(0),
            'contingencyReservesCents' => self::money(0),
            'otherAcquisitionCostsCents' => self::money(0),
            'availableEquityCents' => self::money(0),
            'retainedCashReservesCents' => self::money(0),
            'expectedMonthlyOwnershipCostsCents' => self::money(0),
            'expectedMonthlyMaintenanceCents' => self::money(0),
            'expectedPropertyAppreciation' => self::scalar('float', ['minExclusive' => -1.0]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function borrowerProfile(): array
    {
        return [
            'id' => self::id(),
            'currentAge' => self::scalar('int', ['min' => 0, 'allowNotApplicable' => false]),
            'expectedRetirementAge' => self::scalar('int', ['min' => 0, 'allowNotApplicable' => false]),
            'employmentType' => self::scalar('string', [
                'values' => ['employed', 'self_employed', 'civil_service', 'retired', 'other'],
                'allowNotApplicable' => false,
            ]),
            'employmentStatus' => self::scalar('string', [
                'values' => [
                    'permanent', 'temporary', 'probation', 'part_time',
                    'parental_leave', 'not_employed', 'retired', 'other',
                ],
                'allowNotApplicable' => false,
            ]),
            'probationEndDate' => self::scalar('date'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function incomeSource(): array
    {
        return [
            'id' => self::id(),
            'type' => self::scalar('string', [
                'values' => [
                    'fixed', 'variable', 'bonus', 'commission', 'self_employment', 'temporary',
                    'rental', 'investment', 'pension', 'government', 'conditional_future', 'extraordinary',
                ],
                'allowNotApplicable' => false,
            ]),
            'monthlyAmountCents' => self::money(0, null, false),
            'recognitionFactor' => self::scalar('float', [
                'min' => 0.0,
                'max' => 1.0,
                'allowNotApplicable' => false,
            ]),
            'availableFrom' => self::scalar('date'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function asset(): array
    {
        return [
            'id' => self::id(),
            'type' => self::scalar('string', [
                'values' => [
                    'cash', 'savings_account', 'investment_portfolio', 'etf', 'investment_fund',
                    'shares', 'bonds', 'private_company_holding', 'employee_stock_options',
                    'life_insurance', 'retirement_contract', 'building_society_savings',
                    'existing_real_estate', 'other',
                ],
                'allowNotApplicable' => false,
            ]),
            'recordedValueCents' => self::money(0, null, false),
            'availability' => self::scalar('string', [
                'values' => [
                    'liquid', 'immediately_available_acquisition_equity', 'restricted',
                    'conditional_future', 'pension_entitlement', 'other',
                ],
            ]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function liability(): array
    {
        return [
            'id' => self::id(),
            'type' => self::scalar('string', [
                'values' => [
                    'personal_loan', 'consumer_loan', 'credit_agreement',
                    'leasing_obligation', 'mortgage', 'other',
                ],
                'allowNotApplicable' => false,
            ]),
            'outstandingCents' => self::money(0, null, false),
            'monthlyRepaymentCents' => self::money(0),
            'remainingTermMonths' => self::scalar('int', ['min' => 0]),
            'annualNominalRate' => self::scalar('float', ['min' => 0.0]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function scheduledEvent(): array
    {
        return [
            'id' => self::id(),
            'type' => self::scalar('string', [
                'values' => [
                    'household_change', 'employment_change', 'parental_leave',
                    'part_time', 'retirement', 'other',
                ],
                'allowNotApplicable' => false,
            ]),
            'effectiveDate' => self::scalar('date', ['allowNotApplicable' => false]),
            'amountCents' => self::money(0),
            'factor' => self::scalar('float', ['min' => 0.0, 'max' => 1.0]),
            'relatedEntityId' => self::scalar('string', ['pattern' => 'id']),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function housingSituation(): array
    {
        return [
            'occupancy' => self::scalar('string', [
                'values' => ['renting', 'owner_occupied', 'living_with_others', 'other'],
                'allowNotApplicable' => false,
            ]),
            'baseRentCents' => self::money(0),
            'utilityChargesCents' => self::money(0),
            'totalRentCents' => self::money(0),
            'expectedRentalGrowth' => self::scalar('float', ['minExclusive' => -1.0]),
            'otherHousingCostsCents' => self::money(0),
            'mortgagePaymentsCents' => self::money(0),
            'operatingCostsCents' => self::money(0),
            'managementCostsCents' => self::money(0),
            'maintenanceCostsCents' => self::money(0),
            'insuranceCostsCents' => self::money(0),
            'propertyTaxesCents' => self::money(0),
            'extraordinaryMaintenanceCents' => self::money(0),
            'rentalIncreaseDate' => self::scalar('date'),
            'rentRemovalDate' => self::scalar('date'),
            'overlapUntilDate' => self::scalar('date'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function rentalProperty(): array
    {
        return [
            'baseRentalIncomeCents' => self::money(0),
            'tenantUtilityPaymentsCents' => self::money(0),
            'totalRentalIncomeCents' => self::money(0),
            'recoverableExpensesCents' => self::money(0),
            'nonRecoverableExpensesCents' => self::money(0),
            'propertyManagementExpensesCents' => self::money(0),
            'maintenanceExpensesCents' => self::money(0),
            'maintenanceReserveContributionsCents' => self::money(0),
            'expectedVacancy' => self::scalar('float', ['min' => 0.0, 'max' => 1.0]),
            'rentalIncomeGrowth' => self::scalar('float', ['minExclusive' => -1.0]),
            'operatingExpenseGrowth' => self::scalar('float', ['minExclusive' => -1.0]),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function mortgage(): array
    {
        return [
            'id' => self::id(),
            'propertyId' => self::id(),
            'outstandingPrincipalCents' => self::money(0, null, false),
            'annualNominalRate' => self::scalar('float', ['min' => 0.0, 'allowNotApplicable' => false]),
            'disclosedEffectiveAnnualRate' => self::scalar('float', ['min' => 0.0]),
            'initialRepaymentRate' => self::scalar('float', ['min' => 0.0]),
            'currentRepaymentRate' => self::scalar('float', ['min' => 0.0]),
            'monthlyPaymentCents' => self::money(0, null, false),
            'repaymentTermMonths' => self::scalar('int', ['min' => 0, 'allowNotApplicable' => false]),
            'fixationStartDate' => self::scalar('date'),
            'fixationEndDate' => self::scalar('date'),
            'residualDebtCents' => self::money(0),
            'residualDebtDate' => self::scalar('date'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function taxCashFlow(): array
    {
        return [
            'id' => self::id(),
            'type' => self::scalar('string', [
                'pattern' => 'token',
                'allowNotApplicable' => false,
            ]),
            'effectiveDate' => self::scalar('date', ['allowNotApplicable' => false]),
            'amountCents' => self::money(null, null, false),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function contribution(): array
    {
        return [
            'id' => self::id(),
            'monthlyAmountCents' => self::money(0, null, false),
            'effectiveDate' => self::scalar('date', ['allowNotApplicable' => false]),
            'annualGrowthRate' => self::scalar('float', ['minExclusive' => -1.0]),
            'pauseStartDate' => self::scalar('date'),
            'pauseEndDate' => self::scalar('date'),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function withdrawal(): array
    {
        return [
            'id' => self::id(),
            'amountCents' => self::money(0, null, false),
            'effectiveDate' => self::scalar('date', ['allowNotApplicable' => false]),
            'recurrence' => self::scalar('string', [
                'values' => ['once', 'monthly', 'annual'],
                'allowNotApplicable' => false,
            ]),
            'endDate' => self::scalar('date'),
        ];
    }

    /** @return array<string, mixed> */
    private static function money(
        ?int $min = null,
        ?int $max = null,
        bool $allowNotApplicable = true,
        ?int $minExclusive = null
    ): array {
        $rule = ['kind' => 'money', 'allowNotApplicable' => $allowNotApplicable];
        if ($min !== null) {
            $rule['min'] = $min;
        }
        if ($max !== null) {
            $rule['max'] = $max;
        }
        if ($minExclusive !== null) {
            $rule['minExclusive'] = $minExclusive;
        }
        return $rule;
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private static function scalar(string $type, array $extra = []): array
    {
        return array_merge([
            'kind' => 'scalar',
            'type' => $type,
            'allowNotApplicable' => true,
        ], $extra);
    }

    /** @param array<string, array<string, mixed>> $schema @return array<string, mixed> */
    private static function object(array $schema): array
    {
        return ['kind' => 'object', 'schema' => $schema];
    }

    /** @param array<string, array<string, mixed>> $schema @return array<string, mixed> */
    private static function list(array $schema): array
    {
        return ['kind' => 'list', 'schema' => $schema];
    }

    /** @return array<string, mixed> */
    private static function id(): array
    {
        return ['kind' => 'id'];
    }
}
