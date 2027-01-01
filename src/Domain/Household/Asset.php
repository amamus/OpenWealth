<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\ScalarInput;

/** Recorded asset with an explicit availability classification. */
final class Asset
{
    private const TYPES = [
        'cash', 'savings_account', 'investment_portfolio', 'etf', 'investment_fund',
        'shares', 'bonds', 'private_company_holding', 'employee_stock_options',
        'life_insurance', 'retirement_contract', 'building_society_savings',
        'existing_real_estate', 'other',
    ];
    private const AVAILABILITY = [
        'liquid', 'immediately_available_acquisition_equity', 'restricted',
        'conditional_future', 'pension_entitlement', 'other',
    ];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $type,
        public readonly MoneyInput $recordedValueCents,
        public readonly ScalarInput $availability,
    ) {
        CanonicalCodec::id($id);
        $typeValue = CanonicalCodec::knownString($type);
        if ($typeValue !== null && !in_array($typeValue, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported asset type');
        }
        if ($recordedValueCents->cents !== null && $recordedValueCents->cents < 0) {
            throw new \InvalidArgumentException('Recorded asset value must be >= 0');
        }
        $availabilityValue = CanonicalCodec::knownString($availability);
        if ($availabilityValue !== null && !in_array($availabilityValue, self::AVAILABILITY, true)) {
            throw new \InvalidArgumentException('Unsupported asset availability');
        }
        if (
            $availabilityValue === 'immediately_available_acquisition_equity'
            && $recordedValueCents->provenance === Provenance::NotApplicable
        ) {
            throw new \InvalidArgumentException('Immediate acquisition equity requires an applicable recorded value');
        }
    }

    /** Returns a technical state, not a derived or reclassified monetary input. */
    public function acquisitionEquityEligibility(): string
    {
        if ($this->availability->provenance === Provenance::NotApplicable) {
            return 'not_applicable';
        }
        $availability = CanonicalCodec::knownString($this->availability);
        if ($availability === null) {
            return 'unknown';
        }
        if ($availability !== 'immediately_available_acquisition_equity') {
            return 'excluded';
        }
        return $this->recordedValueCents->isKnown() ? 'included' : 'unknown';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->toArray(),
            'recordedValueCents' => $this->recordedValueCents->toArray(),
            'availability' => $this->availability->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, ['id', 'type', 'recordedValueCents', 'availability']);
        return new self(
            id: CanonicalCodec::id($data['id']),
            type: CanonicalCodec::scalar($data['type']),
            recordedValueCents: CanonicalCodec::money($data['recordedValueCents']),
            availability: CanonicalCodec::scalar($data['availability']),
        );
    }
}
