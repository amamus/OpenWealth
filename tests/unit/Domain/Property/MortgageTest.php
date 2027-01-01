<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\Mortgage;
use OpenWealth\Tests\Framework\TestCase;

final class MortgageTest extends TestCase
{
    public function testCanonicalRoundTripKeepsNominalEffectiveAndResidualInputsSeparate(): void
    {
        $data = [
            'id' => 'mortgage-1',
            'propertyId' => 'property-1',
            'outstandingPrincipalCents' => ['value' => 90000000, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.048, 'provenance' => 'confirmed'],
            'disclosedEffectiveAnnualRate' => ['value' => 0.0497, 'provenance' => 'confirmed'],
            'initialRepaymentRate' => ['value' => 0.02, 'provenance' => 'estimated'],
            'currentRepaymentRate' => ['value' => 0.03, 'provenance' => 'estimated'],
            'monthlyPaymentCents' => ['value' => 487475, 'provenance' => 'confirmed'],
            'repaymentTermMonths' => ['value' => 336, 'provenance' => 'estimated'],
            'fixationStartDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'fixationEndDate' => ['value' => '2037-01-01', 'provenance' => 'confirmed'],
            'residualDebtCents' => ['value' => 88436194, 'provenance' => 'estimated'],
            'residualDebtDate' => ['value' => '2027-12-31', 'provenance' => 'estimated'],
        ];

        $mortgage = Mortgage::fromArray($data);

        $this->assertSame($data, $mortgage->toArray());
        $this->assertSame(0.048, $mortgage->annualNominalRate->requireKnown());
        $this->assertSame(0.0497, $mortgage->disclosedEffectiveAnnualRate->requireKnown());
        $this->assertSame(88436194, $mortgage->residualDebtCents->requireKnownCents());
        $this->assertSame('2027-12-31', $mortgage->residualDebtDate->requireKnown());
    }

    public function testZeroPrincipalPaymentTermAndRatesAreValidKnownInputs(): void
    {
        $mortgage = Mortgage::fromArray(self::validData([
            'outstandingPrincipalCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
            'disclosedEffectiveAnnualRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
            'initialRepaymentRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
            'currentRepaymentRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
            'monthlyPaymentCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'repaymentTermMonths' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));

        $this->assertSame(0, $mortgage->outstandingPrincipalCents->requireKnownCents());
        $this->assertSame(0, $mortgage->monthlyPaymentCents->requireKnownCents());
        $this->assertSame(0, $mortgage->repaymentTermMonths->requireKnown());
        $this->assertSame(0.0, $mortgage->annualNominalRate->requireKnown());
        $this->assertSame(0.0, $mortgage->disclosedEffectiveAnnualRate->requireKnown());
    }

    public function testUnknownRatesAndResidualAreNotDefaultedOrCrossSubstituted(): void
    {
        $mortgage = Mortgage::fromArray(self::validData([
            'annualNominalRate' => ['value' => null, 'provenance' => 'unknown'],
            'disclosedEffectiveAnnualRate' => ['value' => 0.0497, 'provenance' => 'confirmed'],
            'residualDebtCents' => ['value' => null, 'provenance' => 'unknown'],
            'residualDebtDate' => ['value' => '2027-12-31', 'provenance' => 'estimated'],
        ]));

        $this->assertNull($mortgage->annualNominalRate->value);
        $this->assertSame(0.0497, $mortgage->disclosedEffectiveAnnualRate->requireKnown());
        $this->assertNull($mortgage->residualDebtCents->cents);
        $this->assertSame('unknown', $mortgage->residualDebtCents->provenance->value);
    }

    public function testResidualDateProvenanceAndFixationOrderingAreDistinct(): void
    {
        $unknownDate = self::validData([
            'residualDebtCents' => ['value' => 88436194, 'provenance' => 'estimated'],
            'residualDebtDate' => ['value' => null, 'provenance' => 'unknown'],
        ]);
        $mortgage = Mortgage::fromArray($unknownDate);
        $this->assertSame($unknownDate, $mortgage->toArray());
        $this->assertSame(88436194, $mortgage->residualDebtCents->requireKnownCents());
        $this->assertNull($mortgage->residualDebtDate->value);

        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'residualDebtCents' => ['value' => 88436194, 'provenance' => 'estimated'],
                'residualDebtDate' => ['value' => null, 'provenance' => 'not_applicable'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'fixationStartDate' => ['value' => '2037-01-01', 'provenance' => 'confirmed'],
                'fixationEndDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testMortgageRejectsNegativeAmountsRatesAndTerms(): void
    {
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'outstandingPrincipalCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'monthlyPaymentCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        foreach (['annualNominalRate', 'disclosedEffectiveAnnualRate', 'initialRepaymentRate', 'currentRepaymentRate'] as $field) {
            $this->assertThrows(
                static fn (): Mortgage => Mortgage::fromArray(self::validData([
                    $field => ['value' => -0.01, 'provenance' => 'confirmed'],
                ])),
                \InvalidArgumentException::class
            );
        }
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'repaymentTermMonths' => ['value' => -1, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData([
                'repaymentTermMonths' => ['value' => 336.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalMortgageRejectsInvalidIdsMissingAndUnknownKeys(): void
    {
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData(['propertyId' => 'bad id'])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['annualNominalRate']);
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Mortgage => Mortgage::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'mortgage-1',
            'propertyId' => 'property-1',
            'outstandingPrincipalCents' => ['value' => 90000000, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.048, 'provenance' => 'confirmed'],
            'disclosedEffectiveAnnualRate' => ['value' => 0.0497, 'provenance' => 'confirmed'],
            'initialRepaymentRate' => ['value' => 0.02, 'provenance' => 'estimated'],
            'currentRepaymentRate' => ['value' => 0.03, 'provenance' => 'estimated'],
            'monthlyPaymentCents' => ['value' => 487475, 'provenance' => 'confirmed'],
            'repaymentTermMonths' => ['value' => 336, 'provenance' => 'estimated'],
            'fixationStartDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'fixationEndDate' => ['value' => '2037-01-01', 'provenance' => 'confirmed'],
            'residualDebtCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'residualDebtDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
