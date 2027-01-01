<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\I18n;

use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Infrastructure\I18n\NumberFormatter as LocaleNumberFormatter;
use OpenWealth\Tests\Framework\TestCase;

final class NumberFormatterTest extends TestCase
{
    public function testFormatsZeroNegativeAndGroupedCentsIdenticallyInIntlAndFallback(): void
    {
        $cases = [
            ['de-DE', 0, "0,00\u{00A0}€"],
            ['en-GB', 0, '€0.00'],
            ['de-DE', -12345, "-123,45\u{00A0}€"],
            ['en-GB', -12345, '-€123.45'],
            ['de-DE', 123456789, "1.234.567,89\u{00A0}€"],
            ['en-GB', 123456789, '€1,234,567.89'],
        ];

        foreach ($this->modes() as $useIntl) {
            foreach ($cases as [$locale, $cents, $expected]) {
                $formatter = new LocaleNumberFormatter($locale, 'EUR', $useIntl);
                $this->assertSame($expected, $formatter->formatCents($cents));
            }
        }

        $this->assertSame('€0.00', (new LocaleNumberFormatter('en-GB'))->formatCents(0));
    }

    public function testFormatsExactEnvelopeBoundariesIdenticallyInIntlAndFallback(): void
    {
        $cases = [
            ['de-DE', MonetaryMath::MAX_CENTS, "90.071.992.547.409,91\u{00A0}€"],
            ['en-GB', MonetaryMath::MAX_CENTS, '€90,071,992,547,409.91'],
            ['de-DE', -MonetaryMath::MAX_CENTS, "-90.071.992.547.409,91\u{00A0}€"],
            ['en-GB', -MonetaryMath::MAX_CENTS, '-€90,071,992,547,409.91'],
        ];

        foreach ($this->modes() as $useIntl) {
            foreach ($cases as [$locale, $cents, $expected]) {
                $formatter = new LocaleNumberFormatter($locale, 'EUR', $useIntl);
                $this->assertSame($expected, $formatter->formatCents($cents));
            }
        }
    }

    public function testRejectsInvalidFormatterArguments(): void
    {
        $this->assertThrows(
            static fn() => (new LocaleNumberFormatter('de-DE'))->formatCents(MonetaryMath::MAX_CENTS + 1),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => (new LocaleNumberFormatter('de-DE'))->formatCents(-MonetaryMath::MAX_CENTS - 1),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => new LocaleNumberFormatter('fr-FR'),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn() => new LocaleNumberFormatter('de-DE', 'USD'),
            \InvalidArgumentException::class,
            'Task 2 introduces EUR presentation only; no FX conversion is implied'
        );
    }

    /** @return list<bool|null> */
    private function modes(): array
    {
        $modes = [null, false];
        if (extension_loaded('intl')) {
            $modes[] = true;
        }
        return $modes;
    }
}
