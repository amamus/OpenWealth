<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Property\Acquisition;
use OpenWealth\Domain\Property\AcquisitionConflictException;
use OpenWealth\Domain\Property\AcquisitionCostCalculator;
use OpenWealth\Domain\Property\AcquisitionDerivation;
use OpenWealth\Tests\Framework\TestCase;

final class AcquisitionDerivationTest extends TestCase
{
    public function testItemisedPriceDerivesExactBudgetCostsAndMetadata(): void
    {
        $result = $this->derivation()->derive(Acquisition::fromArray(self::validData()));

        $this->assertSame(80000000, $result->purchasePriceCents);
        $this->assertSame(84300000, $result->totalBudgetCents);
        $this->assertSame(4300000, $result->costsCents);
        $this->assertSame(84300000, $result->purchasePriceCents + $result->costsCents);
        $this->assertSame([
            'purchasePriceCents' => 80000000,
            'totalBudgetCents' => 84300000,
            'costsCents' => 4300000,
            'sourceDirection' => 'purchase_price',
            'derivedField' => 'totalBudgetCents',
            'costBasis' => 'itemised_fixed_cents',
            'engineVersion' => '0.3.1',
            'inputSchemaVersion' => 1,
        ], $result->toArray());
        $this->assertFalse(array_key_exists('estimatedMarketValueCents', $result->toArray()));
    }

    public function testItemisedBudgetDerivesExactPriceWithoutTreatingCostsAsMarketValue(): void
    {
        $result = $this->derivation()->derive(Acquisition::fromArray(self::validData([
            'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
            'totalBudgetCents' => ['value' => 84300000, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(80000000, $result->purchasePriceCents);
        $this->assertSame(84300000, $result->totalBudgetCents);
        $this->assertSame(4300000, $result->costsCents);
        $this->assertSame('purchasePriceCents', $result->derivedField);
        $this->assertSame('total_budget', $result->sourceDirection);
    }

    public function testDualItemisedSourcesMustBeExactlyConsistent(): void
    {
        $consistent = $this->derivation()->derive(Acquisition::fromArray(self::validData([
            'totalBudgetCents' => ['value' => 84300000, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(80000000, $consistent->purchasePriceCents);
        $this->assertSame(84300000, $consistent->totalBudgetCents);
        $this->assertNull($consistent->derivedField);
        $this->assertSame('both', $consistent->sourceDirection);

        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::validData([
                'totalBudgetCents' => ['value' => 84300001, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            ]))),
            AcquisitionConflictException::class
        );
    }

    public function testAggregateRateComposesFixtureBInBothDirections(): void
    {
        $fromBudget = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
            'totalBudgetCents' => ['value' => 100000000, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
        ])));
        $fromPrice = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => 92592593, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => null, 'provenance' => 'unknown'],
            'sourceDirection' => ['value' => 'purchase_price', 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(92592593, $fromBudget->purchasePriceCents);
        $this->assertSame(100000000, $fromBudget->totalBudgetCents);
        $this->assertSame(7407407, $fromBudget->costsCents);
        $this->assertSame('aggregate_rate', $fromBudget->costBasis);
        $this->assertSame(92592593, $fromPrice->purchasePriceCents);
        $this->assertSame(100000000, $fromPrice->totalBudgetCents);
        $this->assertSame(7407407, $fromPrice->costsCents);
    }

    public function testZeroAggregateRateIsNotTreatedAsMissing(): void
    {
        $result = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => 100000000, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => null, 'provenance' => 'unknown'],
            'sourceDirection' => ['value' => 'purchase_price', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(100000000, $result->purchasePriceCents);
        $this->assertSame(100000000, $result->totalBudgetCents);
        $this->assertSame(0, $result->costsCents);
    }

    public function testDualAggregateSourcesRejectACentConflict(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'purchasePriceCents' => ['value' => 92592593, 'provenance' => 'confirmed'],
                'totalBudgetCents' => ['value' => 100000001, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            ]))),
            AcquisitionConflictException::class
        );
    }

    public function testAggregateConsistencyAcceptsEitherCanonicalRoundingDirection(): void
    {
        $both = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => 92592594, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => 100000001, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(92592594, $both->purchasePriceCents);
        $this->assertSame(100000001, $both->totalBudgetCents);
        $this->assertSame(7407407, $both->costsCents);
        $this->assertSame(100000001, $both->purchasePriceCents + $both->costsCents);
        $this->assertNull($both->derivedField);

        $knownTarget = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => 92592594, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => 100000001, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'purchase_price', 'provenance' => 'confirmed'],
        ])));
        $this->assertNull($knownTarget->derivedField);
        $this->assertSame(92592594, $knownTarget->purchasePriceCents);
        $this->assertSame(100000001, $knownTarget->totalBudgetCents);
        $this->assertSame(7407407, $knownTarget->costsCents);
    }

    public function testAggregateDerivedOutputsRevalidateAtRoundingBoundaries(): void
    {
        foreach ([99999999, 100000000, 100000001] as $budget) {
            $derived = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
                'totalBudgetCents' => ['value' => $budget, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
            ])));
            $this->assertSame('purchasePriceCents', $derived->derivedField);

            $revalidated = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'purchasePriceCents' => [
                    'value' => $derived->purchasePriceCents,
                    'provenance' => 'confirmed',
                ],
                'totalBudgetCents' => ['value' => $budget, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            ])));

            $this->assertSame($derived->purchasePriceCents, $revalidated->purchasePriceCents);
            $this->assertSame($budget, $revalidated->totalBudgetCents);
            $this->assertSame($derived->costsCents, $revalidated->costsCents);
            $this->assertSame(
                $budget,
                $revalidated->purchasePriceCents + $revalidated->costsCents
            );
            $this->assertNull($revalidated->derivedField);
        }
    }

    public function testAggregateReverseMatchSurvivesForwardOverflow(): void
    {
        $result = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => 4503599627370496, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => 1.0, 'provenance' => 'confirmed'],
        ])));

        $this->assertSame(4503599627370496, $result->purchasePriceCents);
        $this->assertSame(MonetaryMath::MAX_CENTS, $result->totalBudgetCents);
        $this->assertSame(4503599627370495, $result->costsCents);
        $this->assertSame(
            MonetaryMath::MAX_CENTS,
            $result->purchasePriceCents + $result->costsCents
        );
        $this->assertNull($result->derivedField);
    }

    public function testAggregateDerivedEnvelopeOutputRevalidates(): void
    {
        $derived = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
            'totalBudgetCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => 1.0, 'provenance' => 'confirmed'],
        ])));
        $this->assertSame(4503599627370496, $derived->purchasePriceCents);
        $this->assertSame('purchasePriceCents', $derived->derivedField);

        $revalidated = $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
            'purchasePriceCents' => [
                'value' => $derived->purchasePriceCents,
                'provenance' => 'confirmed',
            ],
            'totalBudgetCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'confirmed'],
            'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => 1.0, 'provenance' => 'confirmed'],
        ])));
        $this->assertSame($derived->purchasePriceCents, $revalidated->purchasePriceCents);
        $this->assertSame($derived->totalBudgetCents, $revalidated->totalBudgetCents);
        $this->assertSame($derived->costsCents, $revalidated->costsCents);
        $this->assertNull($revalidated->derivedField);
    }

    public function testAggregateOverflowWinsWhenNeitherDirectionMatches(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'purchasePriceCents' => ['value' => 4503599627370497, 'provenance' => 'confirmed'],
                'totalBudgetCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'both', 'provenance' => 'confirmed'],
                'transactionCostRate' => ['value' => 1.0, 'provenance' => 'confirmed'],
            ]))),
            \OverflowException::class
        );
    }

    public function testAggregateReverseUnderflowNeverReturnsAZeroPricedAcquisition(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
                'totalBudgetCents' => ['value' => 1, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
                'transactionCostRate' => ['value' => PHP_FLOAT_MAX, 'provenance' => 'confirmed'],
            ]))),
            \InvalidArgumentException::class
        );
    }

    public function testUnknownSourceOrCostIsIncompleteInsteadOfZero(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::validData([
                'sourceDirection' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::validData([
                'transferTaxCents' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::validData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
                'totalBudgetCents' => ['value' => null, 'provenance' => 'unknown'],
                'sourceDirection' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
    }

    public function testNotApplicableItemisedCostsSkipOnlyTheirOwnContribution(): void
    {
        $acquisition = Acquisition::fromArray(self::validData());

        $result = $this->derivation()->derive($acquisition);

        $this->assertSame(4300000, $result->costsCents);
        $this->assertSame(84300000, $result->totalBudgetCents);
        $this->assertSame(
            ['value' => null, 'provenance' => 'not_applicable'],
            $acquisition->renovationExpensesCents->toArray()
        );
        $this->assertSame(
            ['value' => null, 'provenance' => 'not_applicable'],
            $acquisition->constructionCostsCents->toArray()
        );
    }

    public function testUnknownUnusedAlternateBasisValuesRemainIncomplete(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::aggregateData([
                'transferTaxCents' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::knownCostData([
                'transactionCostRate' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
    }

    public function testDerivationTargetsDistinguishUnknownNotApplicableAndKnownValues(): void
    {
        $unknownTarget = Acquisition::fromArray(self::knownCostData());
        $derived = $this->derivation()->derive($unknownTarget);
        $this->assertSame('unknown', $unknownTarget->totalBudgetCents->provenance->value);
        $this->assertSame('totalBudgetCents', $derived->derivedField);
        $this->assertSame(84300000, $derived->totalBudgetCents);

        $this->assertThrows(
            fn (): mixed => Acquisition::fromArray(self::knownCostData([
                'totalBudgetCents' => ['value' => null, 'provenance' => 'not_applicable'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            fn (): mixed => Acquisition::fromArray(self::knownCostData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'not_applicable'],
                'totalBudgetCents' => ['value' => 84300000, 'provenance' => 'confirmed'],
                'sourceDirection' => ['value' => 'total_budget', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );

        $knownTarget = $this->derivation()->derive(Acquisition::fromArray(self::knownCostData([
            'totalBudgetCents' => ['value' => 84300000, 'provenance' => 'confirmed'],
        ])));
        $this->assertNull($knownTarget->derivedField);
        $this->assertSame(80000000, $knownTarget->purchasePriceCents);
        $this->assertSame(84300000, $knownTarget->totalBudgetCents);

        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::knownCostData([
                'totalBudgetCents' => ['value' => 84300001, 'provenance' => 'confirmed'],
            ]))),
            AcquisitionConflictException::class
        );
    }

    public function testUnknownRequiredSourceIsIncompleteRatherThanInvalid(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::knownCostData([
                'purchasePriceCents' => ['value' => null, 'provenance' => 'unknown'],
            ]))),
            IncompleteInputException::class
        );
    }

    public function testItemisedCostSumUsesCheckedCentArithmetic(): void
    {
        $this->assertThrows(
            fn (): mixed => $this->derivation()->derive(Acquisition::fromArray(self::validData([
                'transferTaxCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'estimated'],
                'notaryCostsCents' => ['value' => MonetaryMath::MAX_CENTS, 'provenance' => 'estimated'],
            ]))),
            \OverflowException::class
        );
    }

    private function derivation(): AcquisitionDerivation
    {
        return new AcquisitionDerivation(new AcquisitionCostCalculator());
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function aggregateData(array $overrides = []): array
    {
        return self::validData(array_merge([
            'costBasis' => ['value' => 'aggregate_rate', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => 0.08, 'provenance' => 'estimated'],
            'transferTaxCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'notaryCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'landRegistryCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'brokerFeesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'renovationExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'constructionCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'contingencyReservesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'otherAcquisitionCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function knownCostData(array $overrides = []): array
    {
        return self::validData(array_merge([
            'renovationExpensesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'constructionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ], $overrides));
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
            'renovationExpensesCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'constructionCostsCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'contingencyReservesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'otherAcquisitionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'availableEquityCents' => ['value' => 20000000, 'provenance' => 'estimated'],
            'retainedCashReservesCents' => ['value' => 5000000, 'provenance' => 'estimated'],
            'expectedMonthlyOwnershipCostsCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'expectedMonthlyMaintenanceCents' => ['value' => 50000, 'provenance' => 'estimated'],
            'expectedPropertyAppreciation' => ['value' => 0.02, 'provenance' => 'estimated'],
        ], $overrides);
    }
}
