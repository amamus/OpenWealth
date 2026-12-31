<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance;

use OpenWealth\Domain\Finance\Rounding;
use OpenWealth\Tests\Framework\TestCase;

final class RoundingTest extends TestCase
{
    public function testHalfUpToCentsRoundsHalvesAwayFromZero(): void
    {
        $this->assertSame(0, Rounding::halfUpToCents(0.4));
        $this->assertSame(1, Rounding::halfUpToCents(0.5));
        $this->assertSame(2, Rounding::halfUpToCents(1.5));
        $this->assertSame(2, Rounding::halfUpToCents(2.4999));
        $this->assertSame(-1, Rounding::halfUpToCents(-0.5));
        $this->assertSame(-2, Rounding::halfUpToCents(-1.5));
    }

    public function testHalfUpToCentsHandlesFixtureScaleValues(): void
    {
        $this->assertSame(360000, Rounding::halfUpToCents(90000000 * 0.004));
        $this->assertSame(92592593, Rounding::halfUpToCents(100000000 / 1.08));
        $this->assertSame(3333333, Rounding::halfUpToCents(10000000 / 3));
    }
}
