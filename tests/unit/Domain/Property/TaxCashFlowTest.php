<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Property\TaxCashFlow;
use OpenWealth\Tests\Framework\TestCase;

final class TaxCashFlowTest extends TestCase
{
    public function testCanonicalRoundTripPreservesSignedTaxCashFlows(): void
    {
        $outflow = [
            'id' => 'tax-1',
            'type' => ['value' => 'property_tax', 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2028-02-29', 'provenance' => 'estimated'],
            'amountCents' => ['value' => -120000, 'provenance' => 'estimated'],
        ];
        $inflow = [
            'id' => 'tax-2',
            'type' => ['value' => 'tax_refund', 'provenance' => 'estimated'],
            'effectiveDate' => ['value' => '2029-01-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => 50000, 'provenance' => 'estimated'],
        ];

        $this->assertSame($outflow, TaxCashFlow::fromArray($outflow)->toArray());
        $this->assertSame($inflow, TaxCashFlow::fromArray($inflow)->toArray());
        $this->assertSame(-120000, TaxCashFlow::fromArray($outflow)->amountCents->requireKnownCents());
        $this->assertSame(50000, TaxCashFlow::fromArray($inflow)->amountCents->requireKnownCents());
    }

    public function testZeroAndUnknownTaxAmountsRemainDistinct(): void
    {
        $zero = TaxCashFlow::fromArray(self::validData([
            'amountCents' => ['value' => 0, 'provenance' => 'confirmed'],
        ]));
        $unknown = TaxCashFlow::fromArray(self::validData([
            'amountCents' => ['value' => null, 'provenance' => 'unknown'],
        ]));

        $this->assertSame(0, $zero->amountCents->requireKnownCents());
        $this->assertNull($unknown->amountCents->cents);
        $this->assertSame('unknown', $unknown->amountCents->provenance->value);
    }

    public function testTaxCashFlowRejectsInvalidTypeDateAndCanonicalKeys(): void
    {
        $this->assertThrows(
            static fn (): TaxCashFlow => TaxCashFlow::fromArray(self::validData([
                'type' => ['value' => 'Property tax description', 'provenance' => 'confirmed'],
            ])),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): TaxCashFlow => TaxCashFlow::fromArray(self::validData([
                'effectiveDate' => ['value' => '2027-02-29', 'provenance' => 'estimated'],
            ])),
            \InvalidArgumentException::class
        );
        $missing = self::validData();
        unset($missing['amountCents']);
        $this->assertThrows(
            static fn (): TaxCashFlow => TaxCashFlow::fromArray($missing),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): TaxCashFlow => TaxCashFlow::fromArray(self::validData(['unexpected' => true])),
            \InvalidArgumentException::class
        );
    }

    /** @param array<string, mixed> $overrides
     *  @return array<string, mixed>
     */
    private static function validData(array $overrides = []): array
    {
        return array_merge([
            'id' => 'tax-1',
            'type' => ['value' => 'property_tax', 'provenance' => 'confirmed'],
            'effectiveDate' => ['value' => '2028-01-01', 'provenance' => 'estimated'],
            'amountCents' => ['value' => -120000, 'provenance' => 'estimated'],
        ], $overrides);
    }
}
