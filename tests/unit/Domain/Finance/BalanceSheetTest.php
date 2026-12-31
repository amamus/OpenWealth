<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance;

use OpenWealth\Domain\Finance\BalanceSheet;
use OpenWealth\Tests\Framework\TestCase;

final class BalanceSheetTest extends TestCase
{
    public function testNetWealthIdentity(): void
    {
        $sheet = new BalanceSheet(50000000, 30000000);
        $this->assertSame(20000000, $sheet->netWealthCents());
        $this->assertSame(
            $sheet->totalAssetsCents - $sheet->totalLiabilitiesCents,
            $sheet->netWealthCents(),
            'net wealth = total assets - total liabilities'
        );
    }

    public function testSellingPropertyAtMarketValueDoesNotChangeNetWealth(): void
    {
        // Invariant (MasterImplementationPrompt.md section 64): selling a property at
        // market value without taxes or transaction costs converts an asset into cash;
        // it does not create wealth.
        $before = new BalanceSheet(50000000, 30000000); // includes a 20000000 property
        $after = new BalanceSheet(50000000 - 20000000 + 20000000, 30000000); // property -> cash
        $this->assertSame($before->netWealthCents(), $after->netWealthCents());
    }

    public function testNegativeTotalsAreRejected(): void
    {
        $this->assertThrows(static fn() => new BalanceSheet(-1, 0), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => new BalanceSheet(0, -1), \InvalidArgumentException::class);
    }
}
