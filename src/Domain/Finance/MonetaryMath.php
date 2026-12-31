<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance;

/** Supported integer-cent envelope for calculations using IEEE-754 doubles. */
final class MonetaryMath
{
    public const MAX_CENTS = 9_007_199_254_740_991;

    public static function validate(int ...$amounts): void
    {
        foreach ($amounts as $amount) {
            if ($amount < -self::MAX_CENTS || $amount > self::MAX_CENTS) {
                throw new \InvalidArgumentException('Amount outside supported cent range');
            }
        }
    }

    public static function add(int $left, int $right): int
    {
        self::validate($left, $right);
        if ($left > self::MAX_CENTS - $right || $left < -self::MAX_CENTS - $right) {
            throw new \OverflowException('Cent sum outside supported range');
        }
        return $left + $right;
    }

    public static function finite(float $result): float
    {
        if (!is_finite($result)) {
            throw new \OverflowException('Non-finite calculation result');
        }
        return $result;
    }

    public static function post(float $result): int
    {
        return Rounding::halfUpToCents(self::finite($result));
    }
}
