<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\Asset;
use OpenWealth\Tests\Framework\TestCase;

final class AssetTest extends TestCase
{
    public function testCanonicalRoundTripPreservesRecordedValueAndAvailability(): void
    {
        $data = [
            'id' => 'asset-1',
            'type' => ['value' => 'savings_account', 'provenance' => 'confirmed'],
            'recordedValueCents' => ['value' => 500000, 'provenance' => 'confirmed'],
            'availability' => ['value' => 'restricted', 'provenance' => 'confirmed'],
        ];

        $asset = Asset::fromArray($data);

        $this->assertSame($data, $asset->toArray());
        $this->assertSame(500000, $asset->recordedValueCents->requireKnownCents());
        $this->assertSame('excluded', $asset->acquisitionEquityEligibility());
    }

    public function testOnlyExplicitImmediateEquityWithKnownValueIsIncluded(): void
    {
        $immediate = Asset::fromArray(self::validData([
            'availability' => ['value' => 'immediately_available_acquisition_equity', 'provenance' => 'confirmed'],
        ]));
        $liquidOnly = Asset::fromArray(self::validData([
            'availability' => ['value' => 'liquid', 'provenance' => 'confirmed'],
        ]));
        $conditionalOptions = Asset::fromArray(self::validData([
            'type' => ['value' => 'employee_stock_options', 'provenance' => 'confirmed'],
            'availability' => ['value' => 'conditional_future', 'provenance' => 'estimated'],
        ]));
        $pension = Asset::fromArray(self::validData([
            'type' => ['value' => 'retirement_contract', 'provenance' => 'confirmed'],
            'availability' => ['value' => 'pension_entitlement', 'provenance' => 'confirmed'],
        ]));

        $this->assertSame('included', $immediate->acquisitionEquityEligibility());
        $this->assertSame('excluded', $liquidOnly->acquisitionEquityEligibility());
        $this->assertSame('excluded', $conditionalOptions->acquisitionEquityEligibility());
        $this->assertSame('excluded', $pension->acquisitionEquityEligibility());
    }

    public function testUnknownAvailabilityOrValueNeverBecomesZeroOrIncluded(): void
    {
        $unknownAvailability = Asset::fromArray(self::validData([
            'availability' => ['value' => null, 'provenance' => 'unknown'],
        ]));
        $unknownValue = Asset::fromArray(self::validData([
            'recordedValueCents' => ['value' => null, 'provenance' => 'unknown'],
            'availability' => ['value' => 'immediately_available_acquisition_equity', 'provenance' => 'confirmed'],
        ]));
        $notApplicable = Asset::fromArray(self::validData([
            'availability' => ['value' => null, 'provenance' => 'not_applicable'],
        ]));

        $this->assertSame('unknown', $unknownAvailability->acquisitionEquityEligibility());
        $this->assertSame(500000, $unknownAvailability->recordedValueCents->requireKnownCents());
        $this->assertSame('unknown', $unknownValue->acquisitionEquityEligibility());
        $this->assertNull($unknownValue->recordedValueCents->cents);
        $this->assertSame('not_applicable', $notApplicable->acquisitionEquityEligibility());
    }

    public function testImmediateEquityRejectsNotApplicableRecordedValue(): void
    {
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray(self::validData([
                'recordedValueCents' => ['value' => null, 'provenance' => 'not_applicable'],
                'availability' => [
                    'value' => 'immediately_available_acquisition_equity',
                    'provenance' => 'confirmed',
                ],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testZeroRecordedValueIsNotMissing(): void
    {
        $asset = Asset::fromArray(self::validData([
            'recordedValueCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));

        $this->assertSame(0, $asset->recordedValueCents->requireKnownCents());
        $this->assertSame('confirmed', $asset->recordedValueCents->provenance->value);
    }

    public function testAssetRejectsNegativeValuesAndUnsupportedClassifications(): void
    {
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray(self::validData([
                'recordedValueCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray(self::validData([
                'type' => ['value' => 'unlisted_security', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray(self::validData([
                'availability' => ['value' => 'probably_available', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalAssetRejectsMissingAndUnknownKeys(): void
    {
        $missing = self::validData();
        unset($missing['availability']);
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Asset => Asset::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'asset-1',
            'type' => ['value' => 'savings_account', 'provenance' => 'confirmed'],
            'recordedValueCents' => ['value' => 500000, 'provenance' => 'confirmed'],
            'availability' => ['value' => 'restricted', 'provenance' => 'confirmed'],
        ], $overrides);
    }
}
