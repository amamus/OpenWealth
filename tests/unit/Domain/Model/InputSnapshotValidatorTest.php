<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Domain\Model\InputSnapshot;
use OpenWealth\Domain\Model\InputSnapshotValidator;
use OpenWealth\Domain\Model\ValidationResult;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Tests\Framework\CanonicalSnapshotFixtures;
use OpenWealth\Tests\Framework\TestCase;

final class InputSnapshotValidatorTest extends TestCase
{
    public function testValidFullSnapshotIsValidCompleteAndRestorable(): void
    {
        $data = CanonicalSnapshotFixtures::validData();

        $result = $this->validator()->validate($data);

        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isComplete());
        $this->assertSame([], $result->issues());
        $this->assertSame($data, InputSnapshot::fromArray($data)->toArray());
    }

    public function testSchemaVersionIssuesAreSpecific(): void
    {
        $missing = CanonicalSnapshotFixtures::validData();
        unset($missing['schemaVersion']);
        $this->assertSingleIssue(
            $this->validator()->validate($missing),
            'schemaVersion',
            'validation.schema_version.required'
        );

        $this->assertSingleIssue(
            $this->validator()->validate(CanonicalSnapshotFixtures::validData(['schemaVersion' => '1'])),
            'schemaVersion',
            'validation.schema_version.invalid_type'
        );
        $this->assertSingleIssue(
            $this->validator()->validate(CanonicalSnapshotFixtures::validData(['schemaVersion' => 2])),
            'schemaVersion',
            'validation.schema_version.unsupported'
        );
    }

    public function testMissingIncomeAmountIsDistinctFromConfirmedAndEstimatedZero(): void
    {
        $missing = CanonicalSnapshotFixtures::validData();
        unset($missing['household']['incomeSources'][0]['monthlyAmountCents']);
        $this->assertSingleIssue(
            $this->validator()->validate($missing),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.required'
        );

        foreach (['confirmed', 'estimated'] as $provenance) {
            $zero = CanonicalSnapshotFixtures::validData();
            $zero['household']['incomeSources'][0]['monthlyAmountCents'] = [
                'value' => 0,
                'provenance' => $provenance,
            ];
            $result = $this->validator()->validate($zero);
            $this->assertTrue($result->isValid());
            $this->assertTrue($result->isComplete());
            $this->assertSame(0, InputSnapshot::fromArray($zero)->household->incomeSources[0]->monthlyAmountCents->requireKnownCents());
            $this->assertSame($provenance, InputSnapshot::fromArray($zero)->household->incomeSources[0]->monthlyAmountCents->provenance->value);
        }
    }

    public function testUnknownNotApplicableAndMismatchedIncomeAmountsAreDistinct(): void
    {
        $unknown = CanonicalSnapshotFixtures::validData();
        $unknown['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => null,
            'provenance' => 'unknown',
        ];
        $unknownResult = $this->validator()->validate($unknown);
        $this->assertSingleIssue(
            $unknownResult,
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.unknown',
            'missing_information'
        );
        $this->assertTrue($unknownResult->isValid());
        $this->assertFalse($unknownResult->isComplete());
        $this->assertNull(InputSnapshot::fromArray($unknown)->household->incomeSources[0]->monthlyAmountCents->cents);

        $notApplicable = CanonicalSnapshotFixtures::validData();
        $notApplicable['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => null,
            'provenance' => 'not_applicable',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($notApplicable),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.not_applicable'
        );

        $mismatch = CanonicalSnapshotFixtures::validData();
        $mismatch['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => 0,
            'provenance' => 'unknown',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($mismatch),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.value_mismatch'
        );
    }

    public function testCanonicalMoneyTypeEnvelopeAndPortfolioSignIssuesAreSpecific(): void
    {
        $string = CanonicalSnapshotFixtures::validData();
        $string['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => '200000',
            'provenance' => 'estimated',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($string),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.invalid_type'
        );

        $malformedLocale = CanonicalSnapshotFixtures::validData();
        $malformedLocale['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => '1.234,56',
            'provenance' => 'estimated',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($malformedLocale),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.invalid_type'
        );
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray($malformedLocale),
            \InvalidArgumentException::class
        );

        $overflow = CanonicalSnapshotFixtures::validData();
        $overflow['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => MonetaryMath::MAX_CENTS + 1,
            'provenance' => 'estimated',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($overflow),
            'household.incomeSources[0].monthlyAmountCents',
            'validation.household.income_sources.monthly_amount_cents.out_of_range'
        );

        $negative = CanonicalSnapshotFixtures::validData();
        $negative['portfolios'][1]['existingBalanceCents'] = ['value' => -1, 'provenance' => 'confirmed'];
        $this->assertSingleIssue(
            $this->validator()->validate($negative),
            'portfolios[1].existingBalanceCents',
            'validation.portfolios.existing_balance_cents.out_of_range'
        );
    }

    public function testUnknownSaleOfferIsNotCopiedFromEitherPropertyValue(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['properties'][1]['achievableSaleOfferCents'] = ['value' => null, 'provenance' => 'unknown'];

        $result = $this->validator()->validate($data);

        $this->assertSingleIssue(
            $result,
            'properties[1].achievableSaleOfferCents',
            'validation.properties.achievable_sale_offer_cents.unknown',
            'missing_information'
        );
        $snapshot = InputSnapshot::fromArray($data);
        $this->assertSame(20000000, $snapshot->properties[0]->estimatedMarketValueCents->requireKnownCents());
        $this->assertSame(19000000, $snapshot->properties[0]->achievableSaleOfferCents->requireKnownCents());
        $this->assertSame(10000000, $snapshot->properties[1]->estimatedMarketValueCents->requireKnownCents());
        $this->assertNull($snapshot->properties[1]->achievableSaleOfferCents->cents);
    }

    public function testUnknownRestrictedAssetAvailabilityAndValueStayVisible(): void
    {
        $unknownAvailability = CanonicalSnapshotFixtures::validData();
        $unknownAvailability['household']['assets'][0]['availability'] = ['value' => null, 'provenance' => 'unknown'];
        $availabilityResult = $this->validator()->validate($unknownAvailability);
        $this->assertSingleIssue(
            $availabilityResult,
            'household.assets[0].availability',
            'validation.household.assets.availability.unknown',
            'missing_information'
        );
        $this->assertSame(500000, InputSnapshot::fromArray($unknownAvailability)->household->assets[0]->recordedValueCents->requireKnownCents());
        $this->assertSame('unknown', InputSnapshot::fromArray($unknownAvailability)->household->assets[0]->acquisitionEquityEligibility());

        $unknownValue = CanonicalSnapshotFixtures::validData();
        $unknownValue['household']['assets'][0]['recordedValueCents'] = ['value' => null, 'provenance' => 'unknown'];
        $this->assertSingleIssue(
            $this->validator()->validate($unknownValue),
            'household.assets[0].recordedValueCents',
            'validation.household.assets.recorded_value_cents.unknown',
            'missing_information'
        );
        $this->assertSame('restricted', InputSnapshot::fromArray($unknownValue)->household->assets[0]->availability->requireKnown());
    }

    public function testResidualDateProvenanceSeparatesMissingInformationFromContradiction(): void
    {
        $known = CanonicalSnapshotFixtures::validData();
        $known['properties'][0]['mortgages'][0]['residualDebtCents'] = [
            'value' => 88436194,
            'provenance' => 'estimated',
        ];
        $known['properties'][0]['mortgages'][0]['residualDebtDate'] = [
            'value' => '2037-01-01',
            'provenance' => 'estimated',
        ];
        $knownResult = $this->validator()->validate($known);
        $this->assertTrue($knownResult->isValid());
        $this->assertTrue($knownResult->isComplete());
        $this->assertSame([], $knownResult->issues());
        $this->assertSame($known, InputSnapshot::fromArray($known)->toArray());

        $unknown = $known;
        $unknown['properties'][0]['mortgages'][0]['residualDebtDate'] = [
            'value' => null,
            'provenance' => 'unknown',
        ];
        $unknownResult = $this->validator()->validate($unknown);
        $this->assertSingleIssue(
            $unknownResult,
            'properties[0].mortgages[0].residualDebtDate',
            'validation.properties.mortgages.residual_debt_date.unknown',
            'missing_information'
        );
        $this->assertTrue($unknownResult->isValid());
        $this->assertFalse($unknownResult->isComplete());
        $this->assertSame($unknown, InputSnapshot::fromArray($unknown)->toArray());

        $notApplicable = $known;
        $notApplicable['properties'][0]['mortgages'][0]['residualDebtDate'] = [
            'value' => null,
            'provenance' => 'not_applicable',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($notApplicable),
            'properties[0].mortgages[0].residualDebtDate',
            'validation.properties.mortgages.residual_debt_date.cross_field_invariant'
        );
        $this->assertThrows(
            static fn (): InputSnapshot => InputSnapshot::fromArray($notApplicable),
            \InvalidArgumentException::class
        );
    }

    public function testUnknownKeysAreRejectedWithoutEchoingSubmittedKeyNames(): void
    {
        $root = CanonicalSnapshotFixtures::validData(['secret-root-key' => 'secret-value']);
        $this->assertSingleIssue(
            $this->validator()->validate($root),
            'input',
            'validation.input.unknown_key'
        );

        $nested = CanonicalSnapshotFixtures::validData();
        $nested['portfolios'][1]['secret-nested-key'] = 'secret-value';
        $this->assertSingleIssue(
            $this->validator()->validate($nested),
            'portfolios[1]',
            'validation.input.unknown_key'
        );
    }

    public function testDuplicateIdsAndBrokenReferencesHaveExactPaths(): void
    {
        $duplicate = CanonicalSnapshotFixtures::validData([
            'properties' => [
                CanonicalSnapshotFixtures::propertyData('duplicate'),
                CanonicalSnapshotFixtures::propertyData('duplicate'),
            ],
        ]);
        $this->assertSingleIssue(
            $this->validator()->validate($duplicate),
            'properties[1].id',
            'validation.properties.id.duplicate_id'
        );

        $mortgage = CanonicalSnapshotFixtures::validData();
        $mortgage['properties'][0]['mortgages'][0]['propertyId'] = 'missing-property';
        $this->assertSingleIssue(
            $this->validator()->validate($mortgage),
            'properties[0].mortgages[0].propertyId',
            'validation.properties.mortgages.property_id.invalid_reference'
        );

        $event = CanonicalSnapshotFixtures::validData();
        $event['household']['scheduledEvents'][0]['relatedEntityId'] = [
            'value' => 'missing-income',
            'provenance' => 'confirmed',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($event),
            'household.scheduledEvents[0].relatedEntityId',
            'validation.household.scheduled_events.related_entity_id.invalid_reference'
        );
    }

    public function testCollectionTotalLimitsAndNonListCollectionsFailClosed(): void
    {
        $perCollection = CanonicalSnapshotFixtures::validData();
        $perCollection['household']['incomeSources'] = [$perCollection['household']['incomeSources'][0]];
        $perCollection['portfolios'] = [$perCollection['portfolios'][0]];
        $this->assertSingleIssue(
            $this->validator(new InputLimits(maxItemsPerCollection: 1, maxTotalItems: 1000))->validate($perCollection),
            'properties',
            'validation.properties.too_many_items'
        );

        $this->assertSingleIssue(
            $this->validator(new InputLimits(maxItemsPerCollection: 1000, maxTotalItems: 1))->validate(
                CanonicalSnapshotFixtures::validData()
            ),
            'input',
            'validation.input.total_items_out_of_range'
        );

        $nonList = CanonicalSnapshotFixtures::validData();
        $nonList['portfolios']['portfolio-1'] = CanonicalSnapshotFixtures::portfolioData('portfolio-1');
        $this->assertSingleIssue(
            $this->validator()->validate($nonList),
            'portfolios',
            'validation.portfolios.invalid_type'
        );
    }

    public function testRecognitionFactorAndAvailabilityDateIssuesAreSpecific(): void
    {
        $factor = CanonicalSnapshotFixtures::validData();
        $factor['household']['incomeSources'][0]['recognitionFactor'] = ['value' => 1.5, 'provenance' => 'estimated'];
        $this->assertSingleIssue(
            $this->validator()->validate($factor),
            'household.incomeSources[0].recognitionFactor',
            'validation.household.income_sources.recognition_factor.out_of_range'
        );

        $date = CanonicalSnapshotFixtures::validData();
        $date['household']['incomeSources'][0]['availableFrom'] = ['value' => '2027-02-29', 'provenance' => 'estimated'];
        $this->assertSingleIssue(
            $this->validator()->validate($date),
            'household.incomeSources[0].availableFrom',
            'validation.household.income_sources.available_from.invalid_date'
        );
    }

    public function testHousingAndRentalCrossFieldIssuesTargetTheTotalField(): void
    {
        $housing = CanonicalSnapshotFixtures::validData();
        $housing['household']['housing']['totalRentCents'] = ['value' => 100001, 'provenance' => 'confirmed'];
        $this->assertSingleIssue(
            $this->validator()->validate($housing),
            'household.housing.totalRentCents',
            'validation.household.housing.total_rent_cents.cross_field_invariant'
        );

        $rental = CanonicalSnapshotFixtures::validData();
        $rental['properties'][0]['rental'] = CanonicalSnapshotFixtures::notApplicableRentalData();
        $rental['properties'][0]['rental']['baseRentalIncomeCents'] = ['value' => 100000, 'provenance' => 'confirmed'];
        $rental['properties'][0]['rental']['tenantUtilityPaymentsCents'] = ['value' => 20000, 'provenance' => 'confirmed'];
        $rental['properties'][0]['rental']['totalRentalIncomeCents'] = ['value' => 120001, 'provenance' => 'confirmed'];
        $this->assertSingleIssue(
            $this->validator()->validate($rental),
            'properties[0].rental.totalRentalIncomeCents',
            'validation.properties.rental.total_rental_income_cents.cross_field_invariant'
        );
    }

    public function testHousingRentalGrowthLowerBoundIsValidated(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['household']['housing']['expectedRentalGrowth'] = [
            'value' => -1.0,
            'provenance' => 'estimated',
        ];

        $this->assertSingleIssue(
            $this->validator()->validate($data),
            'household.housing.expectedRentalGrowth',
            'validation.household.housing.expected_rental_growth.out_of_range'
        );
    }

    public function testAcquisitionRequiredUnknownAndDualSourceConflictsBecomeIssues(): void
    {
        $missing = CanonicalSnapshotFixtures::validData();
        unset($missing['acquisition']['value']['sourceDirection']);
        $this->assertSingleIssue(
            $this->validator()->validate($missing),
            'acquisition.value.sourceDirection',
            'validation.acquisition.value.source_direction.required'
        );

        $unknown = CanonicalSnapshotFixtures::validData();
        $unknown['acquisition']['value']['sourceDirection'] = ['value' => null, 'provenance' => 'unknown'];
        $this->assertSingleIssue(
            $this->validator()->validate($unknown),
            'acquisition.value.sourceDirection',
            'validation.acquisition.value.source_direction.unknown',
            'missing_information'
        );

        $fixedConflict = CanonicalSnapshotFixtures::validData();
        $fixedConflict['acquisition']['value']['totalBudgetCents'] = ['value' => 84300001, 'provenance' => 'confirmed'];
        $fixedConflict['acquisition']['value']['sourceDirection'] = ['value' => 'both', 'provenance' => 'confirmed'];
        $this->assertSingleIssue(
            $this->validator()->validate($fixedConflict),
            'acquisition.value.totalBudgetCents',
            'validation.acquisition.value.total_budget_cents.cross_field_invariant'
        );

        $aggregateConflict = CanonicalSnapshotFixtures::validData();
        $aggregateConflict['acquisition']['value'] = $this->aggregateAcquisition(100000001);
        $this->assertSingleIssue(
            $this->validator()->validate($aggregateConflict),
            'acquisition.value.totalBudgetCents',
            'validation.acquisition.value.total_budget_cents.cross_field_invariant'
        );
    }

    public function testAggregateValidatorAcceptsCanonicalReverseRoundingMatch(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['acquisition']['value'] = $this->aggregateAcquisition(100000001, 92592594);

        $result = $this->validator()->validate($data);

        $this->assertSame([], $result->issues());
        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isComplete());
    }

    public function testAggregateValidatorAcceptsReverseMatchWhenForwardOverflows(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['acquisition']['value'] = $this->aggregateAcquisition(
            MonetaryMath::MAX_CENTS,
            4503599627370496,
            1.0
        );

        $result = $this->validator()->validate($data);

        $this->assertSame([], $result->issues());
        $this->assertTrue($result->isValid());
        $this->assertTrue($result->isComplete());
    }

    public function testAcquisitionTargetProvenanceAndConflictFieldAreValidated(): void
    {
        $notApplicableTarget = CanonicalSnapshotFixtures::validData();
        $notApplicableTarget['acquisition']['value']['sourceDirection'] = [
            'value' => 'purchase_price',
            'provenance' => 'confirmed',
        ];
        $notApplicableTarget['acquisition']['value']['totalBudgetCents'] = [
            'value' => null,
            'provenance' => 'not_applicable',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($notApplicableTarget),
            'acquisition.value.totalBudgetCents',
            'validation.acquisition.value.total_budget_cents.cross_field_invariant'
        );

        $unknownTarget = CanonicalSnapshotFixtures::validData();
        $unknownTarget['acquisition']['value']['sourceDirection'] = [
            'value' => 'purchase_price',
            'provenance' => 'confirmed',
        ];
        $unknownTarget['acquisition']['value']['totalBudgetCents'] = [
            'value' => null,
            'provenance' => 'unknown',
        ];
        $unknownResult = $this->validator()->validate($unknownTarget);
        $this->assertSingleIssue(
            $unknownResult,
            'acquisition.value.totalBudgetCents',
            'validation.acquisition.value.total_budget_cents.unknown',
            'missing_information'
        );
        $this->assertTrue($unknownResult->isValid());
        $this->assertFalse($unknownResult->isComplete());

        $reverseConflict = CanonicalSnapshotFixtures::validData();
        $reverseConflict['acquisition']['value']['sourceDirection'] = [
            'value' => 'total_budget',
            'provenance' => 'confirmed',
        ];
        $reverseConflict['acquisition']['value']['purchasePriceCents'] = [
            'value' => 80000001,
            'provenance' => 'confirmed',
        ];
        $this->assertSingleIssue(
            $this->validator()->validate($reverseConflict),
            'acquisition.value.purchasePriceCents',
            'validation.acquisition.value.purchase_price_cents.cross_field_invariant'
        );
    }

    public function testPortfolioReturnWithdrawalAndPauseRulesAreValidated(): void
    {
        $effectiveLoss = CanonicalSnapshotFixtures::validData();
        $effectiveLoss['portfolios'][0]['annualReturn'] = ['value' => -1.0, 'provenance' => 'estimated'];
        $this->assertSingleIssue(
            $this->validator()->validate($effectiveLoss),
            'portfolios[0].annualReturn',
            'validation.portfolios.annual_return.out_of_range'
        );

        $nominalLoss = CanonicalSnapshotFixtures::validData();
        $nominalLoss['portfolios'][0]['annualReturn'] = ['value' => -1.0, 'provenance' => 'estimated'];
        $nominalLoss['portfolios'][0]['returnBasis'] = ['value' => 'nominal', 'provenance' => 'confirmed'];
        $nominalResult = $this->validator()->validate($nominalLoss);
        $this->assertTrue($nominalResult->isValid());
        $this->assertTrue($nominalResult->isComplete());
        $this->assertFalse(InputSnapshot::fromArray($nominalLoss)->portfolios[0]->hasDirectEffectiveAnnualAssumption());

        $withdrawal = CanonicalSnapshotFixtures::validData();
        $withdrawal['portfolios'][0]['withdrawals'][0]['amountCents'] = ['value' => -1, 'provenance' => 'estimated'];
        $this->assertSingleIssue(
            $this->validator()->validate($withdrawal),
            'portfolios[0].withdrawals[0].amountCents',
            'validation.portfolios.withdrawals.amount_cents.out_of_range'
        );

        $pause = CanonicalSnapshotFixtures::validData();
        $pause['portfolios'][0]['contributions'][0]['pauseStartDate'] = ['value' => '2027-08-31', 'provenance' => 'estimated'];
        $pause['portfolios'][0]['contributions'][0]['pauseEndDate'] = ['value' => '2027-06-01', 'provenance' => 'estimated'];
        $this->assertSingleIssue(
            $this->validator()->validate($pause),
            'portfolios[0].contributions[0].pauseEndDate',
            'validation.portfolios.contributions.pause_end_date.cross_field_invariant'
        );
    }

    public function testRelatedEntityIdFormatIsRejectedBeforeReferenceChecking(): void
    {
        $data = CanonicalSnapshotFixtures::validData();
        $data['household']['scheduledEvents'][0]['relatedEntityId'] = [
            'value' => 'bad id',
            'provenance' => 'confirmed',
        ];

        $this->assertSingleIssue(
            $this->validator()->validate($data),
            'household.scheduledEvents[0].relatedEntityId',
            'validation.household.scheduled_events.related_entity_id.invalid_value'
        );
    }

    public function testIssueOrderIsDeterministicAcrossRepeatedValidation(): void
    {
        $data = CanonicalSnapshotFixtures::validData(['schemaVersion' => 2]);
        $data['household']['incomeSources'][0]['monthlyAmountCents'] = [
            'value' => '200000',
            'provenance' => 'estimated',
        ];
        $data['portfolios'][1]['existingBalanceCents'] = ['value' => -1, 'provenance' => 'confirmed'];

        $first = $this->validator()->validate($data);
        $second = $this->validator()->validate($data);

        $this->assertSame($first->issues(), $second->issues());
        $this->assertSame([
            ['fieldPath' => 'schemaVersion', 'code' => 'validation.schema_version.unsupported', 'severity' => 'error'],
            [
                'fieldPath' => 'household.incomeSources[0].monthlyAmountCents',
                'code' => 'validation.household.income_sources.monthly_amount_cents.invalid_type',
                'severity' => 'error',
            ],
            [
                'fieldPath' => 'portfolios[1].existingBalanceCents',
                'code' => 'validation.portfolios.existing_balance_cents.out_of_range',
                'severity' => 'error',
            ],
        ], $first->issues());
    }

    private function validator(?InputLimits $limits = null): InputSnapshotValidator
    {
        return new InputSnapshotValidator(
            $limits ?? new InputLimits(),
            new AcquisitionDerivation(new AcquisitionCostCalculator())
        );
    }

    private function assertSingleIssue(
        ValidationResult $result,
        string $fieldPath,
        string $code,
        string $severity = 'error'
    ): void {
        $this->assertSame([
            ['fieldPath' => $fieldPath, 'code' => $code, 'severity' => $severity],
        ], $result->issues());
    }

    /** @return array<string, mixed> */
    private function aggregateAcquisition(
        int $budget,
        int $price = 92592593,
        float $rate = 0.08
    ): array {
        $data = CanonicalSnapshotFixtures::acquisitionData();
        $data['purchasePriceCents'] = ['value' => $price, 'provenance' => 'confirmed'];
        $data['totalBudgetCents'] = ['value' => $budget, 'provenance' => 'confirmed'];
        $data['sourceDirection'] = ['value' => 'both', 'provenance' => 'confirmed'];
        $data['costBasis'] = ['value' => 'aggregate_rate', 'provenance' => 'confirmed'];
        $data['transactionCostRate'] = ['value' => $rate, 'provenance' => 'estimated'];
        foreach ([
            'transferTaxCents', 'notaryCostsCents', 'landRegistryCostsCents', 'brokerFeesCents',
            'renovationExpensesCents', 'constructionCostsCents', 'contingencyReservesCents',
            'otherAcquisitionCostsCents',
        ] as $field) {
            $data[$field] = ['value' => null, 'provenance' => 'not_applicable'];
        }
        return $data;
    }
}
