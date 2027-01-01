<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Anonymous income input; recognition and availability remain explicit assumptions. */
final class IncomeSource
{
    private const TYPES = [
        'fixed', 'variable', 'bonus', 'commission', 'self_employment', 'temporary',
        'rental', 'investment', 'pension', 'government', 'conditional_future', 'extraordinary',
    ];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $type,
        public readonly MoneyInput $monthlyAmountCents,
        public readonly ScalarInput $recognitionFactor,
        public readonly ScalarInput $availableFrom,
    ) {
        CanonicalCodec::id($id);
        $typeValue = CanonicalCodec::knownString($type);
        if ($typeValue !== null && !in_array($typeValue, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported income type');
        }
        if ($monthlyAmountCents->cents !== null && $monthlyAmountCents->cents < 0) {
            throw new \InvalidArgumentException('Income amount must be >= 0');
        }
        $factor = CanonicalCodec::knownFloat($recognitionFactor);
        if ($factor !== null && ($factor < 0.0 || $factor > 1.0)) {
            throw new \InvalidArgumentException('Recognition factor must be between 0 and 1');
        }
        CanonicalCodec::knownDate($availableFrom);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->toArray(),
            'monthlyAmountCents' => $this->monthlyAmountCents->toArray(),
            'recognitionFactor' => $this->recognitionFactor->toArray(),
            'availableFrom' => $this->availableFrom->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, ['id', 'type', 'monthlyAmountCents', 'recognitionFactor', 'availableFrom']);
        return new self(
            id: CanonicalCodec::id($data['id']),
            type: CanonicalCodec::scalar($data['type']),
            monthlyAmountCents: CanonicalCodec::money($data['monthlyAmountCents']),
            recognitionFactor: CanonicalCodec::scalar($data['recognitionFactor']),
            availableFrom: CanonicalCodec::scalar($data['availableFrom']),
        );
    }
}
