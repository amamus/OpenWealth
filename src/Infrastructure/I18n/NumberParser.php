<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Strict locale-aware decimal and monetary input parser (M2 Task 2).
 *
 * parseDecimal() returns an arbitrary-precision canonical decimal string;
 * parseToCents() is the checked integer-cent monetary adapter. Neither forms
 * a float or performs rounding. Locale-valid grouped integers are accepted.
 * In the general grammar, one decimal separator with exactly three fractional
 * digits and no grouping separator remains unresolved cross-locale ambiguity.
 * Exception messages never contain the submitted value.
 */
final class NumberParser
{
    private const MAX_INPUT_BYTES = 64;

    public function parseDecimal(string $input, string $locale): string
    {
        $parts = $this->parseParts($input, $locale);
        if ($parts['decimal_count'] === 1
            && $parts['group_count'] === 0
            && strlen($parts['fraction']) === 3
        ) {
            throw new \InvalidArgumentException('Ambiguous localized decimal input');
        }

        $integer = ltrim($parts['integer'], '0');
        if ($integer === '') {
            $integer = '0';
        }
        $fraction = $parts['fraction'];
        if ($integer === '0' && ($fraction === '' || trim($fraction, '0') === '')) {
            return '0';
        }
        $negative = $parts['negative'];

        $decimal = ($negative ? '-' : '') . $integer;
        if ($fraction !== '') {
            $decimal .= '.' . $fraction;
        }
        return $decimal;
    }

    public function parseToCents(string $input, string $locale): int
    {
        $parts = $this->parseParts($input, $locale);
        $fraction = $parts['fraction'];
        if (strlen($fraction) > 2) {
            throw new \InvalidArgumentException('Invalid localized monetary input');
        }

        $centDigits = ltrim($parts['integer'] . str_pad($fraction, 2, '0'), '0');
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
        if ($parts['negative']) {
            $cents = -$cents;
        }
        MonetaryMath::validate($cents);
        return $cents;
    }

    /**
     * @return array{negative: bool, integer: string, fraction: string, decimal_count: int, group_count: int}
     */
    private function parseParts(string $input, string $locale): array
    {
        [$decimalSeparator, $groupSeparator] = match ($locale) {
            'de-DE' => [',', '.'],
            'en-GB' => ['.', ','],
            default => throw new \InvalidArgumentException('Unsupported locale'),
        };

        if ($input === '' || strlen($input) > self::MAX_INPUT_BYTES) {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }

        $negative = str_starts_with($input, '-');
        $unsigned = $negative ? substr($input, 1) : $input;
        if ($unsigned === '') {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }

        // Only digits and the two locale separators may remain. Grammar checks
        // below determine their exact positions; this rejects signs, whitespace,
        // exponents, NAN/INF and every other byte sequence.
        $digitsOnly = str_replace([$decimalSeparator, $groupSeparator], '', $unsigned);
        if ($digitsOnly === '' || !ctype_digit($digitsOnly)) {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }

        $decimalCount = substr_count($unsigned, $decimalSeparator);
        $groupCount = substr_count($unsigned, $groupSeparator);
        if ($decimalCount > 1) {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }

        $fraction = '';
        if ($decimalCount === 1) {
            [$integerPart, $fraction] = explode($decimalSeparator, $unsigned);
            if ($fraction === '' || !ctype_digit($fraction)) {
                throw new \InvalidArgumentException('Invalid localized decimal input');
            }
            $integerDigits = $this->integerDigits($integerPart, $groupSeparator);
        } else {
            $integerDigits = $this->integerDigits($unsigned, $groupSeparator);
        }

        return [
            'negative' => $negative,
            'integer' => $integerDigits,
            'fraction' => $fraction,
            'decimal_count' => $decimalCount,
            'group_count' => $groupCount,
        ];
    }

    private function integerDigits(string $integerPart, string $groupSeparator): string
    {
        if ($integerPart === '') {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }
        if (!str_contains($integerPart, $groupSeparator)) {
            if (!ctype_digit($integerPart)) {
                throw new \InvalidArgumentException('Invalid localized decimal input');
            }
            return $integerPart;
        }

        $groups = explode($groupSeparator, $integerPart);
        if (preg_match('/^[0-9]{1,3}$/D', $groups[0]) !== 1) {
            throw new \InvalidArgumentException('Invalid localized decimal input');
        }
        foreach (array_slice($groups, 1) as $group) {
            if (preg_match('/^[0-9]{3}$/D', $group) !== 1) {
                throw new \InvalidArgumentException('Invalid localized decimal input');
            }
        }
        return implode('', $groups);
    }
}
