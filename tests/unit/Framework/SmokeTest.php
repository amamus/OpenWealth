<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Framework;

use OpenWealth\Tests\Framework\AssertionFailedException;
use OpenWealth\Tests\Framework\TestCase;

final class SmokeTest extends TestCase
{
    public function testAssertionsAndAutoloadingWork(): void
    {
        $this->assertTrue(class_exists(AssertionFailedException::class));
        $this->assertSame(4, 2 + 2);
        $this->assertTrue(true);
        $this->assertFalse(false);
        $this->assertNull(null);
        $this->assertCount(2, [1, 2]);
        $this->assertIntNear(10, 11, 1);
        $this->assertFloatNear(0.5, 0.5 + 1e-12, 1e-9);
        $this->assertThrows(
            static function (): void {
                throw new \InvalidArgumentException('boom');
            },
            \InvalidArgumentException::class
        );
    }
}
