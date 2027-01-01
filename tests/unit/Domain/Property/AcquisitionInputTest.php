<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Domain\Property;

use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Property\Acquisition;
use OpenWealth\Domain\Property\AcquisitionInput;
use OpenWealth\Tests\Framework\TestCase;

final class AcquisitionInputTest extends TestCase
{
    public function testConfirmedAcquisitionRoundTripsAsNestedCanonicalValue(): void
    {
        $acquisition = self::acquisitionData();
        $data = ['value' => $acquisition, 'provenance' => 'confirmed'];

        $input = AcquisitionInput::fromArray($data);

        $this->assertTrue($input->isKnown());
        $this->assertSame($data, $input->toArray());
        $this->assertSame(80000000, $input->requireValue()->purchasePriceCents->requireKnownCents());
    }

    public function testUnknownAndNotApplicablePresenceRemainDistinct(): void
    {
        $unknown = AcquisitionInput::fromArray(['value' => null, 'provenance' => 'unknown']);
        $notApplicable = AcquisitionInput::fromArray(['value' => null, 'provenance' => 'not_applicable']);

        $this->assertFalse($unknown->isKnown());
        $this->assertFalse($notApplicable->isKnown());
        $this->assertSame(Provenance::Unknown, $unknown->provenance);
        $this->assertSame(Provenance::NotApplicable, $notApplicable->provenance);
        $this->assertSame(['value' => null, 'provenance' => 'unknown'], $unknown->toArray());
        $this->assertSame(['value' => null, 'provenance' => 'not_applicable'], $notApplicable->toArray());
        $this->assertThrows(
            static fn (): Acquisition => $unknown->requireValue(),
            IncompleteInputException::class
        );
    }

    public function testPresenceAndProvenanceMustAgree(): void
    {
        $this->assertThrows(
            static fn (): AcquisitionInput => AcquisitionInput::fromArray(['value' => null, 'provenance' => 'confirmed']),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): AcquisitionInput => AcquisitionInput::fromArray([
                'value' => self::acquisitionData(),
                'provenance' => 'unknown',
            ]),
            \InvalidArgumentException::class
        );
    }

    public function testCanonicalAcquisitionInputRejectsMalformedFields(): void
    {
        $this->assertThrows(
            static fn (): AcquisitionInput => AcquisitionInput::fromArray(['value' => null]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): AcquisitionInput => AcquisitionInput::fromArray([
                'value' => 'not-an-object',
                'provenance' => 'confirmed',
            ]),
            \InvalidArgumentException::class
        );
        $this->assertThrows(
            static fn (): AcquisitionInput => AcquisitionInput::fromArray([
                'value' => null,
                'provenance' => 'unknown',
                'unexpected' => true,
            ]),
            \InvalidArgumentException::class
        );
    }

    /** @return array<string, mixed> */
    private static function acquisitionData(): array
    {
        return [
            'id' => 'acquisition-1',
            'acquisitionType' => ['value' => 'existing_property', 'provenance' => 'confirmed'],
            'acquisitionDate' => ['value' => '2027-06-01', 'provenance' => 'estimated'],
            'purchasePriceCents' => ['value' => 80000000, 'provenance' => 'confirmed'],
            'totalBudgetCents' => ['value' => null, 'provenance' => 'not_applicable'],
            'sourceDirection' => ['value' => 'purchase_price', 'provenance' => 'confirmed'],
            'costBasis' => ['value' => 'itemised_fixed_cents', 'provenance' => 'confirmed'],
            'transactionCostRate' => ['value' => null, 'provenance' => 'not_applicable'],
            'transferTaxCents' => ['value' => 4000000, 'provenance' => 'estimated'],
            'notaryCostsCents' => ['value' => 200000, 'provenance' => 'estimated'],
            'landRegistryCostsCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'brokerFeesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'renovationExpensesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'constructionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'contingencyReservesCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'otherAcquisitionCostsCents' => ['value' => 0, 'provenance' => 'confirmed'],
            'availableEquityCents' => ['value' => 20000000, 'provenance' => 'estimated'],
            'retainedCashReservesCents' => ['value' => 5000000, 'provenance' => 'estimated'],
            'expectedMonthlyOwnershipCostsCents' => ['value' => 100000, 'provenance' => 'estimated'],
            'expectedMonthlyMaintenanceCents' => ['value' => 50000, 'provenance' => 'estimated'],
            'expectedPropertyAppreciation' => ['value' => 0.02, 'provenance' => 'estimated'],
        ];
    }
}
