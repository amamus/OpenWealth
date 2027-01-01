<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Strict locale-aware monetary input parser (M2 Task 2).
 *
 * The public boundary is integer cents; no float is formed and no rounding is
 * performed. At most two decimal digits are accepted. A single separator
 * followed by exactly three digits is rejected as cross-locale ambiguous when
 * no explicit decimal separator disambiguates the token. Exception messages
 * never contain the submitted financial value.
 */
final class NumberParser
{
    private const MAX_INPUT_BYTES = 64;

    public function parseToCents(string $input, string $locale): int
    {
        [$decimalSeparator, $groupSeparator] = match ($locale) {
            'de-DE' => [',', '.'],
            'en-GB' => ['.', ','],
            default => throw new \InvalidArgumentException('Unsupported locale'),
        };

        if ($input === '' || strlen($input) > self::MAX_INPUT_BYTES) {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }

        $negative = str_starts_with($input, '-');
        $unsigned = $negative ? substr($input, 1) : $input;
        if ($unsigned === '') {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }

        // Only digits and the two locale separators may remain. Grammar checks
        // below determine their exact positions; this check rejects signs,
        // whitespace, exponents, NAN/INF and every other byte sequence.
        $digitsOnly = str_replace([$decimalSeparator, $groupSeparator], '', $unsigned);
        if ($digitsOnly === '' || !ctype_digit($digitsOnly)) {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }

        $decimalCount = substr_count($unsigned, $decimalSeparator);
        $groupCount = substr_count($unsigned, $groupSeparator);
        if ($decimalCount > 1) {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }

        $fraction = '';
        if ($decimalCount === 1) {
            [$integerPart, $fraction] = explode($decimalSeparator, $unsigned);
            if (preg_match('/^[0-9]{1,2}$/D', $fraction) !== 1) {
                throw new \InvalidArgumentException('Invalid localized monetary input');
            }
            $integerDigits = $this->integerDigits($integerPart, $groupSeparator);
        } elseif ($groupCount === 1) {
            $groups = explode($groupSeparator, $unsigned);
            if (strlen($groups[1]) === 3) {
                throw new \InvalidArgumentException('Ambiguous localized monetary input');
            }
            $integerDigits = $this->integerDigits($unsigned, $groupSeparator);
        } else {
            $integerDigits = $this->integerDigits($unsigned, $groupSeparator);
        }

        $centDigits = ltrim($integerDigits . str_pad($fraction, 2, '0'), '0');
        if ($centDigits === '') {
            $centDigits = '0';
        }

        // Compare decimal strings before casting so an overflowing value can
        // never become a float or wrap at the PHP integer boundary.
        $maximum = (string)MonetaryMath::MAX_CENTS;
        if (strlen($centDigits) > strlen($maximum)
            || (strlen($centDigits) === strlen($maximum) && strcmp($centDigits, $maximum) > 0)
        ) {
            throw new \OverflowException('Amount outside supported cent range');
        }

        $cents = (int)$centDigits;
        if ($negative) {
            $cents = -$cents;
        }
        MonetaryMath::validate($cents);
        return $cents;
    }

    private function integerDigits(string $integerPart, string $groupSeparator): string
    {
        if ($integerPart === '') {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }
        if (!str_contains($integerPart, $groupSeparator)) {
            if (!ctype_digit($integerPart)) {
                throw new \InvalidArgumentException('Invalid localized monetary input');
            }
            return $integerPart;
        }

        $groups = explode($groupSeparator, $integerPart);
        if (preg_match('/^[0-9]{1,3}$/D', $groups[0]) !== 1) {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }
        foreach (array_slice($groups, 1) as $group) {
            if (preg_match('/^[0-9]{3}$/D', $group) !== 1) {
                throw new \InvalidArgumentException('Invalid localized monetary input');
            }
        }
        return implode('', $groups);
    }
}
