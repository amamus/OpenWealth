<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Household;

use OpenWealth\Domain\Household\Liability;
use OpenWealth\Tests\Framework\TestCase;

final class LiabilityTest extends TestCase
{
    public function testCanonicalRoundTripPreservesDebtTermsAndProvenance(): void
    {
        $data = [
            'id' => 'liability-1',
            'type' => ['value' => 'personal_loan', 'provenance' => 'confirmed'],
            'outstandingCents' => ['value' => 1000000, 'provenance' => 'confirmed'],
            'monthlyRepaymentCents' => ['value' => 25000, 'provenance' => 'estimated'],
            'remainingTermMonths' => ['value' => 36, 'provenance' => 'estimated'],
            'annualNominalRate' => ['value' => 0.079, 'provenance' => 'confirmed'],
        ];

        $liability = Liability::fromArray($data);

        $this->assertSame($data, $liability->toArray());
        $this->assertSame(1000000, $liability->outstandingCents->requireKnownCents());
        $this->assertSame(36, $liability->remainingTermMonths->requireKnown());
        $this->assertSame(0.079, $liability->annualNominalRate->requireKnown());
    }

    public function testZeroDebtPaymentAndTermAreValidKnownValues(): void
    {
        $liability = Liability::fromArray(self::validData([
            'outstandingCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'monthlyRepaymentCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'remainingTermMonths' => ['value' => 0, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.0, 'provenance' => 'confirmed'],
        ]));

        $this->assertSame(0, $liability->outstandingCents->requireKnownCents());
        $this->assertSame(0, $liability->monthlyRepaymentCents->requireKnownCents());
        $this->assertSame(0, $liability->remainingTermMonths->requireKnown());
        $this->assertSame(0.0, $liability->annualNominalRate->requireKnown());
    }

    public function testUnknownDebtValuesRemainNull(): void
    {
        $liability = Liability::fromArray(self::validData([
            'outstandingCents' => ['value' => null, 'provenance' => 'unknown'],
            'remainingTermMonths' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertNull($liability->outstandingCents->cents);
        $this->assertNull($liability->remainingTermMonths->value);
        $this->assertSame('unknown', $liability->outstandingCents->provenance->value);
        $this->assertSame('unknown', $liability->remainingTermMonths->provenance->value);
    }

    public function testLiabilityRejectsNegativeAmountsTermsAndRates(): void
    {
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'outstandingCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'monthlyRepaymentCents' => ['value' => -1, 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'remainingTermMonths' => ['value' => -1, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'annualNominalRate' => ['value' => -0.01, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testLiabilityRejectsWrongTermTypeAndUnsupportedType(): void
    {
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'remainingTermMonths' => ['value' => 36.0, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData([
                'type' => ['value' => 'informal_iou', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalLiabilityRejectsMissingAndUnknownKeys(): void
    {
        $missing = self::validData();
        unset($missing['monthlyRepaymentCents']);
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Liability => Liability::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'liability-1',
            'type' => ['value' => 'personal_loan', 'provenance' => 'confirmed'],
            'outstandingCents' => ['value' => 1000000, 'provenance' => 'confirmed'],
            'monthlyRepaymentCents' => ['value' => 25000, 'provenance' => 'confirmed'],
            'remainingTermMonths' => ['value' => 36, 'provenance' => 'confirmed'],
            'annualNominalRate' => ['value' => 0.079, 'provenance' => 'confirmed'],
        ], $overrides);
    }
}
