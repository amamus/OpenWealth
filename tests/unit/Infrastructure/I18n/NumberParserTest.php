<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\I18n;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Infrastructure\I18n\NumberParser;
use OpenWealth\Tests\Framework\TestCase;

final class NumberParserTest extends TestCase
{
    public function testParsesLocaleCorrectGroupedDecimalsAndNegativeValuesToCents(): void
    {
        $parser = new NumberParser();

        $this->assertSame(123456789, $parser->parseToCents('1.234.567,89', 'de-DE'));
        $this->assertSame(123456789, $parser->parseToCents('1,234,567.89', 'en-GB'));
        $this->assertSame(-123456, $parser->parseToCents('-1.234,56', 'de-DE'));
        $this->assertSame(-123456, $parser->parseToCents('-1,234.56', 'en-GB'));
    }

    public function testParsesUngroupedZeroAndSingleFractionDigitValues(): void
    {
        $parser = new NumberParser();

        $this->assertSame(0, $parser->parseToCents('0,00', 'de-DE'));
        $this->assertSame(0, $parser->parseToCents('0.00', 'en-GB'));
        $this->assertSame(123450, $parser->parseToCents('1234,5', 'de-DE'));
        $this->assertSame(123450, $parser->parseToCents('1234.5', 'en-GB'));
        $this->assertSame(-1, $parser->parseToCents('-0,01', 'de-DE'));
        $this->assertSame(-1, $parser->parseToCents('-0.01', 'en-GB'));
    }

    public function testRejectsWrongSeparatorsMalformedGroupsAndAmbiguousTokens(): void
    {
        $parser = new NumberParser();
        $cases = [
            'de-DE' => ['1,234.56', '12.34', '1,234', '1.23.456', '1234.567', '1.234,567'],
            'en-GB' => ['1.234,56', '12,34', '1.234', '1,23,456', '1234,567', '1,234.567'],
        ];

        foreach ($cases as $locale => $inputs) {
            foreach ($inputs as $input) {
                $this->assertThrows(
                    static fn() => $parser->parseToCents($input, $locale),
                    \InvalidArgumentException::class,
                    "Expected {$locale} input to be rejected: {$input}"
                );
            }
        }
    }

    public function testRejectsNonFiniteExponentWhitespaceSignAndEmptyInputs(): void
    {
        $parser = new NumberParser();

        foreach (['de-DE', 'en-GB'] as $locale) {
            foreach (['NAN', 'INF', '-INF', '1e309', '1e2', '', '-', '+1', ' 1', '1 '] as $input) {
                $this->assertThrows(
                    static fn() => $parser->parseToCents($input, $locale),
                    \InvalidArgumentException::class,
                    "Expected {$locale} input to be rejected: {$input}"
                );
            }
        }
    }

    public function testRejectsUnsupportedLocalesAndOverlongInput(): void
    {
        $parser = new NumberParser();

        $this->assertThrows(
            static fn() => $parser->parseToCents('1.00', 'fr-FR'),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $parser->parseToCents(str_repeat('1', 65), 'de-DE'),
            \InvalidArgumentException::class,
            'overlong input must be rejected before numeric conversion'
        );
    }

    public function testAcceptsLocaleValidGroupedIntegersAsCents(): void
    {
        $parser = new NumberParser();

        $this->assertSame(123400, $parser->parseToCents('1.234', 'de-DE'));
        $this->assertSame(123400, $parser->parseToCents('1,234', 'en-GB'));
        $this->assertSame(1234500, $parser->parseToCents('12.345', 'de-DE'));
        $this->assertSame(1234500, $parser->parseToCents('12,345', 'en-GB'));
    }

    public function testParsesGeneralDecimalPrecisionAndGroupedIntegersWithoutFloats(): void
    {
        $parser = new NumberParser();

        $this->assertSame('1234', $parser->parseDecimal('1.234', 'de-DE'));
        $this->assertSame('1234', $parser->parseDecimal('1,234', 'en-GB'));
        $this->assertSame('1234567.8900', $parser->parseDecimal('1.234.567,8900', 'de-DE'));
        $this->assertSame('1234567.8900', $parser->parseDecimal('1,234,567.8900', 'en-GB'));
        $this->assertSame('0.0000000000000000001', $parser->parseDecimal('0,0000000000000000001', 'de-DE'));
        $this->assertSame('-1234.56789', $parser->parseDecimal('-1234.56789', 'en-GB'));
        $this->assertSame('123456789012345678901234567890.12345', $parser->parseDecimal('123456789012345678901234567890,12345', 'de-DE'));
        $this->assertSame('90071992547409.92', $parser->parseDecimal('90071992547409.92', 'en-GB'), 'general decimals are not narrowed to the monetary envelope');
        $this->assertSame('0', $parser->parseDecimal('-0,00', 'de-DE'), 'canonical decimal output normalizes negative zero');

        foreach (['NAN', 'INF', '-INF', '1e309', '1e2'] as $input) {
            $this->assertThrows(
                static fn() => $parser->parseDecimal($input, 'en-GB'),
                \InvalidArgumentException::class
            );
        }
    }

    public function testGeneralDecimalParserRejectsOnlyUnresolvedSingleSeparatorAmbiguity(): void
    {
        $parser = new NumberParser();

        $this->assertSame('1234.567', $parser->parseDecimal('1.234,567', 'de-DE'));
        $this->assertSame('1234.567', $parser->parseDecimal('1,234.567', 'en-GB'));
        $this->assertThrows(
            static fn() => $parser->parseDecimal('1,234', 'de-DE'),
            \InvalidArgumentException::class,
            'a single decimal comma with three digits remains cross-locale ambiguous'
        );
        $this->assertThrows(
            static fn() => $parser->parseDecimal('1.234', 'en-GB'),
            \InvalidArgumentException::class,
            'a single decimal point with three digits remains cross-locale ambiguous'
        );
        $this->assertThrows(
            static fn() => $parser->parseDecimal('1,234.56', 'de-DE'),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => $parser->parseDecimal('12.34', 'de-DE'),
            \InvalidArgumentException::class
        );
    }

    public function testEnforcesTheExactIntegerCentEnvelopeWithoutFloatConversion(): void
    {
        $parser = new NumberParser();

        $this->assertSame(MonetaryMath::MAX_CENTS, $parser->parseToCents('90.071.992.547.409,91', 'de-DE'));
        $this->assertSame(MonetaryMath::MAX_CENTS, $parser->parseToCents('90,071,992,547,409.91', 'en-GB'));
        $this->assertSame(-MonetaryMath::MAX_CENTS, $parser->parseToCents('-90.071.992.547.409,91', 'de-DE'));
        $this->assertSame(-MonetaryMath::MAX_CENTS, $parser->parseToCents('-90,071,992,547,409.91', 'en-GB'));

        foreach (['90.071.992.547.409,92', '-90.071.992.547.409,92'] as $input) {
            $this->assertThrows(
                static fn() => $parser->parseToCents($input, 'de-DE'),
                \OverflowException::class
            );
        }
        foreach (['90,071,992,547,409.92', '-90,071,992,547,409.92', '90071992547409.92'] as $input) {
            $this->assertThrows(
                static fn() => $parser->parseToCents($input, 'en-GB'),
                \OverflowException::class
            );
        }
    }
}
