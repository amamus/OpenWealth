<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Inflation;

use OpenWealth\Domain\Finance\Rounding;

/**
 * Inflation adjustment (MasterImplementationPrompt.md section 33):
 *   real_return   = (1 + nominal) / (1 + inflation) - 1
 *   real_value    = nominal / (1 + inflation)^years
 */
final class InflationAdjuster
{
    public function realReturn(float $nominalReturn, float $inflation): float
    {
        if (!is_finite($nominalReturn)) {
            throw new \InvalidArgumentException('nominalReturn must be finite');
        }
        if (!is_finite($inflation)) {
            throw new \InvalidArgumentException('inflation must be finite');
        }
        if ($nominalReturn <= -1.0) {
            throw new \InvalidArgumentException('nominalReturn must be > -1.0');
        }
        if ($inflation <= -1.0) {
            throw new \InvalidArgumentException('inflation must be > -1.0');
        }
        return (1 + $nominalReturn) / (1 + $inflation) - 1;
    }

    public function realValueCents(int $nominalCents, float $annualInflation, float $years): int
    {
        if (!is_finite($annualInflation)) {
            throw new \InvalidArgumentException('annualInflation must be finite');
        }
        if (!is_finite($years)) {
            throw new \InvalidArgumentException('years must be finite');
        }
        if ($annualInflation <= -1.0) {
            throw new \InvalidArgumentException('annualInflation must be > -1.0');
        }
        if ($years < 0.0) {
            throw new \InvalidArgumentException('years must be >= 0');
        }
        return Rounding::halfUpToCents($nominalCents / pow(1 + $annualInflation, $years));
    }
}
