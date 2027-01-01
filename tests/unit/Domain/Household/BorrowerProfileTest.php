<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\BorrowerProfile;
use OpenWealth\Tests\Framework\TestCase;

final class BorrowerProfileTest extends TestCase
{
    public function testCanonicalRoundTripPreservesAnonymousEmploymentAndAges(): void
    {
        $data = [
            'id' => 'borrower-1',
            'currentAge' => ['value' => 45, 'provenance' => 'confirmed'],
            'expectedRetirementAge' => ['value' => 67, 'provenance' => 'estimated'],
            'employmentType' => ['value' => 'employed', 'provenance' => 'confirmed'],
            'employmentStatus' => ['value' => 'permanent', 'provenance' => 'confirmed'],
            'probationEndDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ];

        $profile = BorrowerProfile::fromArray($data);

        $this->assertSame($data, $profile->toArray());
        $this->assertSame(45, $profile->currentAge->requireKnown());
        $this->assertSame(67, $profile->expectedRetirementAge->requireKnown());
    }

    public function testAlreadyRetiredProfileDoesNotRequireFutureRetirementAge(): void
    {
        $profile = BorrowerProfile::fromArray(self::validData([
            'currentAge' => ['value' => 70, 'provenance' => 'confirmed'],
            'expectedRetirementAge' => ['value' => 65, 'provenance' => 'confirmed'],
            'employmentType' => ['value' => 'retired', 'provenance' => 'confirmed'],
            'employmentStatus' => ['value' => 'retired', 'provenance' => 'confirmed'],
        ]));

        $this->assertSame(70, $profile->currentAge->requireKnown());
        $this->assertSame(65, $profile->expectedRetirementAge->requireKnown());
    }

    public function testUnknownAgesAndProbationDateRemainNull(): void
    {
        $profile = BorrowerProfile::fromArray(self::validData([
            'currentAge' => ['value' => null, 'provenance' => 'unknown'],
            'expectedRetirementAge' => ['value' => null, 'provenance' => 'unknown'],
            'probationEndDate' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertNull($profile->currentAge->value);
        $this->assertNull($profile->expectedRetirementAge->value);
        $this->assertNull($profile->probationEndDate->value);
        $this->assertSame('unknown', $profile->currentAge->provenance->value);
    }

    public function testProfileRejectsNegativeOrNonIntegerAges(): void
    {
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray(self::validData([
                'currentAge' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray(self::validData([
                'expectedRetirementAge' => ['value' => 67.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testProfileRejectsInvalidEmploymentAndProbationDate(): void
    {
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray(self::validData([
                'employmentType' => ['value' => 'employer_name', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray(self::validData([
                'employmentStatus' => ['value' => 'permanent', 'provenance' => 'confirmed'],
                'probationEndDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalProfileRejectsMissingAndUnknownKeys(): void
    {
        $missing = self::validData();
        unset($missing['currentAge']);
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): BorrowerProfile => BorrowerProfile::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'borrower-1',
            'currentAge' => ['value' => 45, 'provenance' => 'confirmed'],
            'expectedRetirementAge' => ['value' => 67, 'provenance' => 'estimated'],
            'employmentType' => ['value' => 'employed', 'provenance' => 'confirmed'],
            'employmentStatus' => ['value' => 'permanent', 'provenance' => 'confirmed'],
            'probationEndDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
