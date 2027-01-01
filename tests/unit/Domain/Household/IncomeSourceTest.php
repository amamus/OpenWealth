<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\IncomeSource;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Tests\Framework\TestCase;

final class IncomeSourceTest extends TestCase
{
    public function testCanonicalRoundTripPreservesAmountFactorDateAndProvenance(): void
    {
        $data = [
            'id' => 'income-1',
            'type' => ['value' => 'conditional_future', 'provenance' => 'confirmed'],
            'monthlyAmountCents' => ['value' => 123456, 'provenance' => 'estimated'],
            'recognitionFactor' => ['value' => 0.5, 'provenance' => 'estimated'],
            'availableFrom' => ['value' => '2028-02-29', 'provenance' => 'estimated'],
        ];

        $income = IncomeSource::fromArray($data);

        $this->assertSame($data, $income->toArray());
        $this->assertSame(123456, $income->monthlyAmountCents->requireKnownCents());
        $this->assertSame(0.5, $income->recognitionFactor->requireKnown());
    }

    public function testZeroAndUnknownAmountsRemainDistinct(): void
    {
        $zero = IncomeSource::fromArray($this->validData([
            'monthlyAmountCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $unknown = IncomeSource::fromArray($this->validData([
            'monthlyAmountCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->monthlyAmountCents->requireKnownCents());
        $this->assertNull($unknown->monthlyAmountCents->cents);
        $this->assertThrows(
            static fn (): int => $unknown->monthlyAmountCents->requireKnownCents(),
            IncompleteInputException::class
        );
    }

    public function testRecognitionFactorMustBeBetweenZeroAndOneWhenKnown(): void
    {
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'recognitionFactor' => ['value' => -0.01, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'recognitionFactor' => ['value' => 1.01, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testAvailabilityDateMustBeARealIsoCalendarDateWhenKnown(): void
    {
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'availableFrom' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'availableFrom' => ['value' => 20270229, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testUnknownTypeAndAvailabilityRemainNullInsteadOfDefaulting(): void
    {
        $income = IncomeSource::fromArray(self::validData([
            'type' => ['value' => null, 'provenance' => 'unknown'],
            'availableFrom' => ['value' => null, 'provenance' => 'not_applicable'],
        ]));

        $this->assertNull($income->type->value);
        $this->assertSame('unknown', $income->type->provenance->value);
        $this->assertNull($income->availableFrom->value);
        $this->assertSame('not_applicable', $income->availableFrom->provenance->value);
    }

    public function testCanonicalIncomeRejectsMissingUnknownAndMalformedFields(): void
    {
        $missing = self::validData();
        unset($missing['monthlyAmountCents']);
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray($missing),
            \InvalidArgumentException::class
        );

        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'type' => ['value' => 'not_a_real_income_type', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'monthlyAmountCents' => ['value' => '123456', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData([
                'monthlyAmountCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): IncomeSource => IncomeSource::fromArray(self::validData(['id' => 'bad id'])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'income-1',
            'type' => ['value' => 'fixed', 'provenance' => 'confirmed'],
            'monthlyAmountCents' => ['value' => 100000, 'provenance' => 'confirmed'],
            'recognitionFactor' => ['value' => 1.0, 'provenance' => 'confirmed'],
            'availableFrom' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
