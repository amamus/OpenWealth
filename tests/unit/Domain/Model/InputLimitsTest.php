<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Model;

use OpenWealth\Domain\Model\InputLimits;
use OpenWealth\Tests\Framework\TestCase;

final class InputLimitsTest extends TestCase
{
    public function testExplicitCollectionAndTotalLimitsArePreserved(): void
    {
        $limits = new InputLimits(maxItemsPerCollection: 2, maxTotalItems: 5);

        $this->assertSame(2, $limits->maxItemsPerCollection);
        $this->assertSame(5, $limits->maxTotalItems);
    }

    public function testTighterTotalLimitIsAllowed(): void
    {
        $limits = new InputLimits(maxItemsPerCollection: 10, maxTotalItems: 3);

        $this->assertSame(10, $limits->maxItemsPerCollection);
        $this->assertSame(3, $limits->maxTotalItems);
    }

    public function testNonPositiveLimitsAreRejected(): void
    {
        $this->assertThrows(
            static fn (): InputLimits => new InputLimits(maxItemsPerCollection: 0, maxTotalItems: 5),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): InputLimits => new InputLimits(maxItemsPerCollection: 2, maxTotalItems: 0),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): InputLimits => new InputLimits(maxItemsPerCollection: -1, maxTotalItems: 5),
            \InvalidArgumentException::class
        );
    }
}
