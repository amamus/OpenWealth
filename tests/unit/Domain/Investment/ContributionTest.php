<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Investment;

use OpenWealth\Domain\Investment\Contribution;
use OpenWealth\Tests\Framework\TestCase;

final class ContributionTest extends TestCase
{
    public function testCanonicalRoundTripPreservesAmountTimingGrowthAndPause(): void
    {
        $data = [
            'id' => 'contribution-1',
            'monthlyAmountCents' => ['value' => 50000, 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'annualGrowthRate' => ['value' => 0.02, 'provenance' => 'estimated'],
            'pauseStartDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            'pauseEndDate' => ['value' => '2027-08-31', 'provenance' => 'estimated'],
        ];

        $contribution = Contribution::fromArray($data);

        $this->assertSame($data, $contribution->toArray());
        $this->assertSame(50000, $contribution->monthlyAmountCents->requireKnownCents());
        $this->assertSame('2027-06-01', $contribution->pauseStartDate->requireKnown());
        $this->assertSame('2027-08-31', $contribution->pauseEndDate->requireKnown());
    }

    public function testZeroAndUnknownContributionsRemainDistinct(): void
    {
        $zero = Contribution::fromArray(self::validData([
            'monthlyAmountCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $unknown = Contribution::fromArray(self::validData([
            'monthlyAmountCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->monthlyAmountCents->requireKnownCents());
        $this->assertNull($unknown->monthlyAmountCents->cents);
        $this->assertSame('unknown', $unknown->monthlyAmountCents->provenance->value);
    }

    public function testContributionRejectsNegativeAmountNonViableGrowthAndReversedPause(): void
    {
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData([
                'monthlyAmountCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData([
                'annualGrowthRate' => ['value' => -1.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData([
                'pauseStartDate' => ['value' => '2027-08-31', 'provenance' => 'estimated'],
                'pauseEndDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalContributionRejectsInvalidDatesTypesAndKeys(): void
    {
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData([
                'effectiveDate' => ['value' => '2027-02-29', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData([
                'annualGrowthRate' => ['value' => 2, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['monthlyAmountCents']);
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Contribution => Contribution::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'contribution-1',
            'monthlyAmountCents' => ['value' => 50000, 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2027-01-01', 'provenance' => 'confirmed'],
            'annualGrowthRate' => ['value' => 0.0, 'provenance' => 'estimated'],
            'pauseStartDate' => ['value' => null, 'provenance' => 'not_applicable'],
            'pauseEndDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
