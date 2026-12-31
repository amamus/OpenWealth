<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Finance\Inflation;

use OpenWealth\Domain\Finance\Inflation\InflationAdjuster;
use OpenWealth\Tests\Framework\TestCase;

final class InflationAdjusterTest extends TestCase
{
    public function testFixtureCRealReturnIsZero(): void
    {
        // Fixture C (MasterImplementationPrompt.md section 64): nominal 2%, inflation 2% -> real 0%.
        $adjuster = new InflationAdjuster();
        $this->assertSame(0.0, $adjuster->realReturn(0.02, 0.02));
    }

    public function testRealReturnReference(): void
    {
        $adjuster = new InflationAdjuster();
        $this->assertFloatNear(0.02941176470588247, $adjuster->realReturn(0.05, 0.02), 1e-15);
    }

    public function testRealValueReference(): void
    {
        $adjuster = new InflationAdjuster();
        // EUR 100,000 at 2% inflation over 10 years -> independently derived 8203483 cents.
        $this->assertIntNear(8203483, $adjuster->realValueCents(10000000, 0.02, 10.0), 1);
        $this->assertSame(10000000, $adjuster->realValueCents(10000000, 0.02, 0.0));
    }

    public function testInvalidInputsAreRejected(): void
    {
        $adjuster = new InflationAdjuster();
        $this->assertThrows(static fn() => $adjuster->realReturn(-1.0, 0.02), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $adjuster->realReturn(0.05, -1.0), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $adjuster->realValueCents(10000000, -1.0, 10.0), \InvalidArgumentException::class);
        $this->assertThrows(static fn() => $adjuster->realValueCents(10000000, 0.02, -1.0), \InvalidArgumentException::class);
    }

    public function testNonFiniteInputsAreRejected(): void
    {
        // All float inputs (nominalReturn, inflation, annualInflation, and the
        // float years) must throw InvalidArgumentException when non-finite.
        $adjuster = new InflationAdjuster();
        foreach ([NAN, INF, -INF] as $value) {
            $this->assertThrows(static fn() => $adjuster->realReturn($value, 0.02), \InvalidArgumentException::class);
            $this->assertThrows(static fn() => $adjuster->realReturn(0.05, $value), \InvalidArgumentException::class);
            $this->assertThrows(static fn() => $adjuster->realValueCents(10000000, $value, 10.0), \InvalidArgumentException::class);
            $this->assertThrows(static fn() => $adjuster->realValueCents(10000000, 0.02, $value), \InvalidArgumentException::class);
        }
    }
}
