<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Existing-property input. Areas are canonical square metres; no unit conversion is implicit. */
final class Property
{
    private const USAGE = ['owner_occupied', 'rented', 'vacant', 'other'];
    private const TYPES = ['house', 'apartment', 'land', 'commercial', 'other'];

    /**
     * @param list<TaxCashFlow> $taxCashFlows
     * @param list<Mortgage> $mortgages
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $label,
        public readonly ScalarInput $usage,
        public readonly ScalarInput $type,
        public readonly ScalarInput $country,
        public readonly ScalarInput $region,
        public readonly ScalarInput $constructionYear,
        public readonly ScalarInput $livingAreaSquareMetres,
        public readonly ScalarInput $landAreaSquareMetres,
        public readonly MoneyInput $estimatedMarketValueCents,
        public readonly MoneyInput $originalAcquisitionPriceCents,
        public readonly ScalarInput $acquisitionDate,
        public readonly MoneyInput $achievableSaleOfferCents,
        public readonly ScalarInput $expectedSaleDate,
        public readonly MoneyInput $sellingCostsCents,
        public readonly ScalarInput $expectedAppreciation,
        public readonly ScalarInput $energyPerformance,
        public readonly ScalarInput $heatingSystem,
        public readonly ScalarInput $modernisationStatus,
        public readonly MoneyInput $plannedRenovationExpenditureCents,
        public readonly MoneyInput $housingAssociationReservesCents,
        public readonly MoneyInput $possibleExtraordinaryAssessmentsCents,
        public readonly ScalarInput $leaseholdObligations,
        public readonly ScalarInput $remainingLeaseholdTermMonths,
        public readonly RentalProperty $rental,
        public readonly array $taxCashFlows,
        public readonly array $mortgages,
    ) {
        CanonicalCodec::id($id);
        if ($label !== null && strlen($label) > 200) {
            throw new \InvalidArgumentException('Optional property label is too long');
        }
        $usage = CanonicalCodec::knownString($this->usage);
        if ($usage !== null && !in_array($usage, self::USAGE, true)) {
            throw new \InvalidArgumentException('Unsupported property usage');
        }
        $type = CanonicalCodec::knownString($this->type);
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported property type');
        }
        CanonicalCodec::knownString($country);
        CanonicalCodec::knownString($region);
        $year = CanonicalCodec::knownInt($constructionYear);
        if ($year !== null && $year < 0) {
            throw new \InvalidArgumentException('Construction year must be >= 0');
        }
        foreach ([$livingAreaSquareMetres, $landAreaSquareMetres] as $area) {
            $value = CanonicalCodec::knownFloat($area);
            if ($value !== null && $value < 0.0) {
                throw new \InvalidArgumentException('Property areas must be >= 0');
            }
        }
        foreach ($this->moneyInputs() as $money) {
            if ($money->cents !== null && $money->cents < 0) {
                throw new \InvalidArgumentException('Property monetary inputs must be >= 0');
            }
        }
        CanonicalCodec::knownDate($acquisitionDate);
        CanonicalCodec::knownDate($expectedSaleDate);
        $appreciation = CanonicalCodec::knownFloat($expectedAppreciation);
        if ($appreciation !== null && $appreciation <= -1.0) {
            throw new \InvalidArgumentException('Expected appreciation must be > -1');
        }
        CanonicalCodec::knownString($energyPerformance);
        CanonicalCodec::knownString($heatingSystem);
        CanonicalCodec::knownString($modernisationStatus);
        CanonicalCodec::knownString($leaseholdObligations);
        $leaseholdTerm = CanonicalCodec::knownInt($remainingLeaseholdTermMonths);
        if ($leaseholdTerm !== null && $leaseholdTerm < 0) {
            throw new \InvalidArgumentException('Leasehold term must be >= 0');
        }

        foreach ($taxCashFlows as $taxCashFlow) {
            if (!$taxCashFlow instanceof TaxCashFlow) {
                throw new \InvalidArgumentException('Invalid tax cash-flow collection');
            }
        }
        foreach ($mortgages as $mortgage) {
            if (!$mortgage instanceof Mortgage) {
                throw new \InvalidArgumentException('Invalid mortgage collection');
            }
            if ($mortgage->propertyId !== $id) {
                throw new \InvalidArgumentException('Mortgage property reference does not match its owner');
            }
        }
        $this->assertUniqueIds($taxCashFlows);
        $this->assertUniqueIds($mortgages);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'usage' => $this->usage->toArray(),
            'type' => $this->type->toArray(),
            'country' => $this->country->toArray(),
            'region' => $this->region->toArray(),
            'constructionYear' => $this->constructionYear->toArray(),
            'livingAreaSquareMetres' => $this->livingAreaSquareMetres->toArray(),
            'landAreaSquareMetres' => $this->landAreaSquareMetres->toArray(),
            'estimatedMarketValueCents' => $this->estimatedMarketValueCents->toArray(),
            'originalAcquisitionPriceCents' => $this->originalAcquisitionPriceCents->toArray(),
            'acquisitionDate' => $this->acquisitionDate->toArray(),
            'achievableSaleOfferCents' => $this->achievableSaleOfferCents->toArray(),
            'expectedSaleDate' => $this->expectedSaleDate->toArray(),
            'sellingCostsCents' => $this->sellingCostsCents->toArray(),
            'expectedAppreciation' => $this->expectedAppreciation->toArray(),
            'energyPerformance' => $this->energyPerformance->toArray(),
            'heatingSystem' => $this->heatingSystem->toArray(),
            'modernisationStatus' => $this->modernisationStatus->toArray(),
            'plannedRenovationExpenditureCents' => $this->plannedRenovationExpenditureCents->toArray(),
            'housingAssociationReservesCents' => $this->housingAssociationReservesCents->toArray(),
            'possibleExtraordinaryAssessmentsCents' => $this->possibleExtraordinaryAssessmentsCents->toArray(),
            'leaseholdObligations' => $this->leaseholdObligations->toArray(),
            'remainingLeaseholdTermMonths' => $this->remainingLeaseholdTermMonths->toArray(),
            'rental' => $this->rental->toArray(),
            'taxCashFlows' => array_map(static fn (TaxCashFlow $item): array => $item->toArray(), $this->taxCashFlows),
            'mortgages' => array_map(static fn (Mortgage $item): array => $item->toArray(), $this->mortgages),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'label', 'usage', 'type', 'country', 'region', 'constructionYear',
            'livingAreaSquareMetres', 'landAreaSquareMetres', 'estimatedMarketValueCents',
            'originalAcquisitionPriceCents', 'acquisitionDate', 'achievableSaleOfferCents',
            'expectedSaleDate', 'sellingCostsCents', 'expectedAppreciation',
            'energyPerformance', 'heatingSystem', 'modernisationStatus',
            'plannedRenovationExpenditureCents', 'housingAssociationReservesCents',
            'possibleExtraordinaryAssessmentsCents', 'leaseholdObligations',
            'remainingLeaseholdTermMonths', 'rental', 'taxCashFlows', 'mortgages',
        ]);
        $label = $data['label'];
        if ($label !== null && !is_string($label)) {
            throw new \InvalidArgumentException('Optional property label must be a string or null');
        }
        return new self(
            id: CanonicalCodec::id($data['id']),
            label: $label,
            usage: CanonicalCodec::scalar($data['usage']),
            type: CanonicalCodec::scalar($data['type']),
            country: CanonicalCodec::scalar($data['country']),
            region: CanonicalCodec::scalar($data['region']),
            constructionYear: CanonicalCodec::scalar($data['constructionYear']),
            livingAreaSquareMetres: CanonicalCodec::scalar($data['livingAreaSquareMetres']),
            landAreaSquareMetres: CanonicalCodec::scalar($data['landAreaSquareMetres']),
            estimatedMarketValueCents: CanonicalCodec::money($data['estimatedMarketValueCents']),
            originalAcquisitionPriceCents: CanonicalCodec::money($data['originalAcquisitionPriceCents']),
            acquisitionDate: CanonicalCodec::scalar($data['acquisitionDate']),
            achievableSaleOfferCents: CanonicalCodec::money($data['achievableSaleOfferCents']),
            expectedSaleDate: CanonicalCodec::scalar($data['expectedSaleDate']),
            sellingCostsCents: CanonicalCodec::money($data['sellingCostsCents']),
            expectedAppreciation: CanonicalCodec::scalar($data['expectedAppreciation']),
            energyPerformance: CanonicalCodec::scalar($data['energyPerformance']),
            heatingSystem: CanonicalCodec::scalar($data['heatingSystem']),
            modernisationStatus: CanonicalCodec::scalar($data['modernisationStatus']),
            plannedRenovationExpenditureCents: CanonicalCodec::money($data['plannedRenovationExpenditureCents']),
            housingAssociationReservesCents: CanonicalCodec::money($data['housingAssociationReservesCents']),
            possibleExtraordinaryAssessmentsCents: CanonicalCodec::money($data['possibleExtraordinaryAssessmentsCents']),
            leaseholdObligations: CanonicalCodec::scalar($data['leaseholdObligations']),
            remainingLeaseholdTermMonths: CanonicalCodec::scalar($data['remainingLeaseholdTermMonths']),
            rental: RentalProperty::fromArray(CanonicalCodec::object($data['rental'])),
            taxCashFlows: CanonicalCodec::objects($data['taxCashFlows'], TaxCashFlow::class),
            mortgages: CanonicalCodec::objects($data['mortgages'], Mortgage::class),
        );
    }

    /** @return list<MoneyInput> */
    private function moneyInputs(): array
    {
        return [
            $this->estimatedMarketValueCents, $this->originalAcquisitionPriceCents,
            $this->achievableSaleOfferCents, $this->sellingCostsCents,
            $this->plannedRenovationExpenditureCents, $this->housingAssociationReservesCents,
            $this->possibleExtraordinaryAssessmentsCents,
        ];
    }

    /** @param list<object> $items */
    private function assertUniqueIds(array $items): void
    {
        $seen = [];
        foreach ($items as $item) {
            if (isset($seen[$item->id])) {
                throw new \InvalidArgumentException('Duplicate technical identifier');
            }
            $seen[$item->id] = true;
        }
    }
}
