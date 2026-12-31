<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance;

/**
 * Canonical rounding primitive. Half-up (halves away from zero) to integer
 * cents, applied at the documented posting checkpoints (see FINANCIAL_MODEL.md).
 */
final class Rounding
{
    public static function halfUpToCents(float $value): int
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException('Rounding requires a finite value');
        }
        if (abs($value) > MonetaryMath::MAX_CENTS) {
            throw new \OverflowException('Amount outside supported cent range');
        }
        return (int) round($value, 0, PHP_ROUND_HALF_UP);
    }
}
