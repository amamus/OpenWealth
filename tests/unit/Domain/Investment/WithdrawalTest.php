<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Investment;

use OpenWealth\Domain\Investment\Withdrawal;
use OpenWealth\Tests\Framework\TestCase;

final class WithdrawalTest extends TestCase
{
    public function testCanonicalRoundTripPreservesExplicitRecurringWithdrawal(): void
    {
        $data = [
            'id' => 'withdrawal-1',
            'amountCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'recurrence' => ['value' => 'monthly', 'provenance' => 'estimated'],
            'endDate' => ['value' => '2028-12-31', 'provenance' => 'estimated'],
        ];

        $withdrawal = Withdrawal::fromArray($data);

        $this->assertSame($data, $withdrawal->toArray());
        $this->assertSame(10000, $withdrawal->amountCents->requireKnownCents());
        $this->assertSame('monthly', $withdrawal->recurrence->requireKnown());
        $this->assertSame('2028-12-31', $withdrawal->endDate->requireKnown());
    }

    public function testOneOffZeroAndUnknownWithdrawalsRemainDistinct(): void
    {
        $zero = Withdrawal::fromArray(self::validData([
            'amountCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $unknown = Withdrawal::fromArray(self::validData([
            'amountCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->amountCents->requireKnownCents());
        $this->assertSame('once', $zero->recurrence->requireKnown());
        $this->assertSame('not_applicable', $zero->endDate->provenance->value);
        $this->assertNull($unknown->amountCents->cents);
        $this->assertSame('unknown', $unknown->amountCents->provenance->value);
    }

    public function testWithdrawalRejectsNegativeAmountsAndInvalidSchedule(): void
    {
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray(self::validData([
                'amountCents' => ['value' => -10000, 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray(self::validData([
                'recurrence' => ['value' => 'negative_contribution', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray(self::validData([
                'recurrence' => ['value' => 'monthly', 'provenance' => 'estimated'],
                'effectiveDate' => ['value' => '2028-12-31', 'provenance' => 'estimated'],
                'endDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalWithdrawalRejectsInvalidDatesAndKeys(): void
    {
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray(self::validData([
                'effectiveDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['amountCents']);
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): Withdrawal => Withdrawal::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'withdrawal-1',
            'amountCents' => ['value' => 10000, 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'recurrence' => ['value' => 'once', 'provenance' => 'estimated'],
            'endDate' => ['value' => null, 'provenance' => 'not_applicable'],
        ], $overrides);
    }
}
