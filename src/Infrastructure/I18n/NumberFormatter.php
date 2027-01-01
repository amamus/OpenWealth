<?php
declare(strict_types=1);

namespace OpenWealth\Infrastructure\I18n;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Locale-aware EUR presentation of integer cents (M2 Task 2).
 *
 * No fractional-cent float is ever formed. When intl is available it formats
 * only the absolute major-unit integer with zero fraction digits; that integer
 * is below 2^53 throughout the supported envelope, so the internal conversion
 * is exact. Sign, two-digit fraction, currency placement and the documented
 * pure-PHP fallback use integer/string operations only. The optional boolean
 * selects required intl (true), forced fallback (false), or auto-detection
 * (null), which also gives hosts an explicit portability control.
 */
final class NumberFormatter
{
    private readonly ?\NumberFormatter $intl;

    public function __construct(
        private readonly string $locale,
        string $currency = 'EUR',
        ?bool $useIntl = null,
    ) {
        if (!in_array($locale, ['de-DE', 'en-GB'], true)) {
            throw new \InvalidArgumentException('Unsupported locale');
        }
        if ($currency !== 'EUR') {
            throw new \InvalidArgumentException('Task 2 supports EUR presentation only');
        }

        $intlAvailable = extension_loaded('intl') && class_exists(\NumberFormatter::class);
        $selected = $useIntl ?? $intlAvailable;
        if ($selected && !$intlAvailable) {
            throw new \RuntimeException('intl NumberFormatter is required but unavailable');
        }

        $intl = null;
        if ($selected) {
            $intl = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
            if (!$intl->setAttribute(\NumberFormatter::FRACTION_DIGITS, 0)
                || !$intl->setAttribute(\NumberFormatter::GROUPING_USED, 1)
            ) {
                throw new \RuntimeException('Unable to configure integer number formatting');
            }
        }
        $this->intl = $intl;
    }

    public function formatCents(int $cents): string
    {
        MonetaryMath::validate($cents);

        $negative = $cents < 0;
        $absolute = $negative ? -$cents : $cents;
        $major = intdiv($absolute, 100);
        $fraction = str_pad((string)($absolute % 100), 2, '0', STR_PAD_LEFT);
        $sign = $negative ? '-' : '';
        $groupedMajor = $this->formatMajor($major);
        $decimal = $this->decimalSeparator();

        return match ($this->locale) {
            'de-DE' => $sign . $groupedMajor . $decimal . $fraction . "\u{00A0}€",
            'en-GB' => $sign . '€' . $groupedMajor . $decimal . $fraction,
        };
    }

    private function formatMajor(int $major): string
    {
        if ($this->intl !== null) {
            $formatted = $this->intl->format((float)$major);
            if (!is_string($formatted)) {
                throw new \RuntimeException('Integer number formatting failed');
            }
            return $formatted;
        }

        $separator = match ($this->locale) {
            'de-DE' => '.',
            'en-GB' => ',',
        };
        $digits = (string)$major;
        $firstLength = strlen($digits) % 3;
        if ($firstLength === 0) {
            $firstLength = 3;
        }
        $groups = [substr($digits, 0, $firstLength)];
        for ($offset = $firstLength; $offset < strlen($digits); $offset += 3) {
            $groups[] = substr($digits, $offset, 3);
        }
        return implode($separator, $groups);
    }

    private function decimalSeparator(): string
    {
        if ($this->intl !== null) {
            $separator = $this->intl->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
            if (!is_string($separator) || $separator === '') {
                throw new \RuntimeException('Locale decimal separator is unavailable');
            }
            return $separator;
        }

        return match ($this->locale) {
            'de-DE' => ',',
            'en-GB' => '.',
        };
    }
}
