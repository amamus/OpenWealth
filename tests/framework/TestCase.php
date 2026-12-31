<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Framework;

abstract class TestCase
{
    private int $assertionCount = 0;

    public function getAssertionCount(): int
    {
        return $this->assertionCount;
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertionCount++;
        if ($expected !== $actual) {
            $this->fail($message !== '' ? $message : 'Failed asserting that ' . var_export($actual, true) . ' is identical to ' . var_export($expected, true));
        }
    }

    protected function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertionCount++;
        if (!$condition) {
            $this->fail($message !== '' ? $message : 'Failed asserting that condition is true');
        }
    }

    protected function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertionCount++;
        if ($condition) {
            $this->fail($message !== '' ? $message : 'Failed asserting that condition is false');
        }
    }

    protected function assertNull(mixed $actual, string $message = ''): void
    {
        $this->assertSame(null, $actual, $message);
    }

    protected function assertCount(int $expected, array $actual, string $message = ''): void
    {
        $this->assertSame($expected, count($actual), $message);
    }

    protected function assertIntNear(int $expected, int $actual, int $tolerance, string $message = ''): void
    {
        $this->assertionCount++;
        if (abs($expected - $actual) > $tolerance) {
            $this->fail($message !== '' ? $message : "Failed asserting that {$actual} is within {$tolerance} of {$expected}");
        }
    }

    protected function assertFloatNear(float $expected, float $actual, float $tolerance, string $message = ''): void
    {
        $this->assertionCount++;
        if (!is_finite($expected) || !is_finite($actual) || !is_finite($tolerance) || $tolerance < 0) {
            $this->fail($message !== '' ? $message : 'Expected finite operands and a finite non-negative tolerance');
        }
        if (abs($expected - $actual) > $tolerance) {
            $this->fail($message !== '' ? $message : "Failed asserting that {$actual} is within {$tolerance} of {$expected}");
        }
    }

    protected function assertThrows(callable $fn, string $exceptionClass, string $message = ''): void
    {
        $this->assertionCount++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            $this->fail($message !== '' ? $message : 'Expected ' . $exceptionClass . ', got ' . get_class($e) . ': ' . $e->getMessage());
        }
        $this->fail($message !== '' ? $message : 'Expected ' . $exceptionClass . ' to be thrown, but nothing was thrown');
    }

    protected function fail(string $message): void
    {
        throw new AssertionFailedException($message);
    }
}
