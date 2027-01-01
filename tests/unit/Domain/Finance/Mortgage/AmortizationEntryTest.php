<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Finance\Mortgage\AmortizationEntry;
use OpenWealth\Tests\Framework\TestCase;

final class AmortizationEntryTest extends TestCase
{
    public function testLocalAccountingIdentityIsAccepted(): void
    {
        $entry = new AmortizationEntry(1, 2000, 1000, 1000, 99000);

        $this->assertSame(2000, $entry->paymentCents);
        $this->assertSame(99000, $entry->remainingBalanceCents);
    }

    public function testInvalidMonthsAndAmountsAreRejected(): void
    {
        foreach ([
            [0, 2000, 1000, 1000, 99000],
            [1, 0, 0, 0, 99000],
            [1, 2000, -1, 2001, 99000],
            [1, 2000, 1000, 0, 99000],
            [1, 2000, 1000, 1000, -1],
        ] as $arguments) {
            $this->assertThrows(
                static fn (): mixed => new AmortizationEntry(...$arguments),
                \InvalidArgumentException::class
            );
        }
    }

    public function testBrokenAndOverflowingPaymentIdentitiesAreRejected(): void
    {
        $this->assertThrows(
            static fn (): mixed => new AmortizationEntry(1, 2000, 1000, 999, 99000),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): mixed => new AmortizationEntry(
                1,
                MonetaryMath::MAX_CENTS,
                MonetaryMath::MAX_CENTS,
                1,
                0
            ),
            \InvalidArgumentException::class
        );
    }
}
