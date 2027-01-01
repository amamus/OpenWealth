<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\Property;
use OpenWealth\Tests\Framework\TestCase;

final class PropertyTest extends TestCase
{
    public function testCanonicalRoundTripPreservesDistinctMarketValueAndSaleOffer(): void
    {
        $data = self::validData(['label' => 'Optional anonymous label']);

        $property = Property::fromArray($data);

        $this->assertSame($data, $property->toArray());
        $this->assertSame(10000000, $property->estimatedMarketValueCents->requireKnownCents());
        $this->assertSame(9500000, $property->achievableSaleOfferCents->requireKnownCents());
        $this->assertSame(140.5, $property->livingAreaSquareMetres->requireKnown());
        $this->assertSame(500.0, $property->landAreaSquareMetres->requireKnown());
        $this->assertSame('Optional anonymous label', $property->label);
    }

    public function testUnknownSaleOfferIsNotCopiedFromEstimatedMarketValue(): void
    {
        $property = Property::fromArray(self::validData([
            'achievableSaleOfferCents' => ['value' => null, 'provenance' => 'unknown'],
            'expectedSaleDate' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(10000000, $property->estimatedMarketValueCents->requireKnownCents());
        $this->assertNull($property->achievableSaleOfferCents->cents);
        $this->assertSame('unknown', $property->achievableSaleOfferCents->provenance->value);
        $this->assertNull($property->expectedSaleDate->value);
    }

    public function testMultipleMortgagesRemainDistinctAndMustReferenceTheirProperty(): void
    {
        $data = self::validData([
            'mortgages' => [
                self::mortgageData('mortgage-2', 'property-1', 50000000, 200000),
                self::mortgageData('mortgage-1', 'property-1', 40000000, 150000),
            ],
        ]);
        $property = Property::fromArray($data);

        $this->assertSame($data, $property->toArray());
        $this->assertCount(2, $property->mortgages);
        $this->assertSame('mortgage-2', $property->mortgages[0]->id);
        $this->assertSame(50000000, $property->mortgages[0]->outstandingPrincipalCents->requireKnownCents());
        $this->assertSame('mortgage-1', $property->mortgages[1]->id);
        $this->assertSame(40000000, $property->mortgages[1]->outstandingPrincipalCents->requireKnownCents());

        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'mortgages' => [self::mortgageData('mortgage-1', 'property-2')],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'mortgages' => [
                    self::mortgageData('duplicate', 'property-1'),
                    self::mortgageData('duplicate', 'property-1'),
                ],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testRentedPropertyRoundTripPreservesRentalAndSignedTaxFlows(): void
    {
        $data = self::validData([
            'usage' => ['value' => 'rented', 'provenance' => 'confirmed'],
            'rental' => self::rentalData(),
            'taxCashFlows' => [self::taxData('tax-2', 50000), self::taxData('tax-1', -120000)],
        ]);

        $property = Property::fromArray($data);

        $this->assertSame($data, $property->toArray());
        $this->assertSame(120000, $property->rental->totalRentalIncomeCents->requireKnownCents());
        $this->assertSame('tax-2', $property->taxCashFlows[0]->id);
        $this->assertSame(50000, $property->taxCashFlows[0]->amountCents->requireKnownCents());
        $this->assertSame(-120000, $property->taxCashFlows[1]->amountCents->requireKnownCents());
    }

    public function testPropertyRejectsNegativeMoneyAreasAndNonViableAppreciation(): void
    {
        foreach (self::moneyFields() as $field) {
            $this->assertThrows(
                static fn (): Property => Property::fromArray(self::validData([
                    $field => ['value' => -1, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        foreach (['livingAreaSquareMetres', 'landAreaSquareMetres'] as $field) {
            $this->assertThrows(
                static fn (): Property => Property::fromArray(self::validData([
                    $field => ['value' => -0.1, 'provenance' => 'estimated'],
                ])),
                \InvalidArgumentException::class
            );
        }
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'expectedAppreciation' => ['value' => -1.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'constructionYear' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testPropertyRejectsInvalidClassificationsDatesAndLeaseholdTerm(): void
    {
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'usage' => ['value' => 'street_address', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'type' => ['value' => 'not_a_property_type', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'acquisitionDate' => ['value' => '2027-02-29', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData([
                'remainingLeaseholdTermMonths' => ['value' => 12.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalPropertyRejectsMissingUnknownKeysAndNonListCollections(): void
    {
        $missing = self::validData();
        unset($missing['estimatedMarketValueCents']);
        $this->assertThrows(
            static fn (): Property => Property::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Property => Property::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
        $nonList = self::validData();
        $nonList['mortgages']['mortgage-1'] = self::mortgageData('mortgage-1', 'property-1');
        $this->assertThrows(
            static fn (): Property => Property::fromArray($nonList),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'property-1',
            'label' => null,
            'usage' => ['value' => 'owner_occupied', 'provenance' => 'confirmed'],
            'type' => ['value' => 'house', 'provenance' => 'confirmed'],
            'country' => ['value' => 'DE', 'provenance' => 'confirmed'],
            'region' => ['value' => 'BY', 'provenance' => 'confirmed'],
            'constructionYear' => ['value' => 1998, 'provenance' => 'estimated'],
            'livingAreaSquareMetres' => ['value' => 140.5, 'provenance' => 'estimated'],
            'landAreaSquareMetres' => ['value' => 500.0, 'provenance' => 'estimated'],
            'estimatedMarketValueCents' => ['value' => 10000000, 'provenance' => 'estimated'],
            'originalAcquisitionPriceCents' => ['value' => 8000000, 'provenance' => 'confirmed'],
            'acquisitionDate' => ['value' => '2010-01-01', 'provenance' => 'confirmed'],
            'achievableSaleOfferCents' => ['value' => 9500000, 'provenance' => 'estimated'],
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
            'taxCashFlows' => [],
            'mortgages' => [self::mortgageData('mortgage-1', 'property-1')],
        ], $overrides);
    }

    /** @return list<string> */
    private static function moneyFields(): array
    {
        return [
            'estimatedMarketValueCents', 'originalAcquisitionPriceCents',
            'achievableSaleOfferCents', 'sellingCostsCents',
            'plannedRenovationExpenditureCents', 'housingAssociationReservesCents',
            'possibleExtraordinaryAssessmentsCents',
        ];
    }

    /** @return array<string, mixed> */
    private static function mortgageData(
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
    private static function taxData(string $id, int $amount): array
    {
        return [
            'id' => $id,
            'type' => ['value' => $amount < 0 ? 'property_tax' : 'tax_refund', 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => $amount, 'provenance' => 'estimated'],
        ];
    }

    /** @return array<string, mixed> */
    private static function rentalData(): array
    {
        return [
            'baseRentalIncomeCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'tenantUtilityPaymentsCents' => ['value' => 20000, 'provenance' => 'confirmed'],
            'totalRentalIncomeCents' => ['value' => 120000, 'provenance' => 'confirmed'],
            'recoverableExpensesCents' => ['value' => 15000, 'provenance' => 'estimated'],
            'nonRecoverableExpensesCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'propertyManagementExpensesCents' => ['value' => 5000, 'provenance' => 'estimated'],
            'maintenanceExpensesCents' => ['value' => 8000, 'provenance' => 'estimated'],
            'maintenanceReserveContributionsCents' => ['value' => 3000, 'provenance' => 'estimated'],
            'expectedVacancy' => ['value' => 0.05, 'provenance' => 'estimated'],
            'rentalIncomeGrowth' => ['value' => 0.02, 'provenance' => 'estimated'],
            'operatingExpenseGrowth' => ['value' => 0.03, 'provenance' => 'estimated'],
        ];
    }

    /** @return array<string, mixed> */
    private static function notApplicableRentalData(): array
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
}
