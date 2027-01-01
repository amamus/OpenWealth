<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Dated household change; event behavior is applied later by the simulation. */
final class ScheduledEvent
{
    private const TYPES = [
        'household_change', 'employment_change', 'parental_leave',
        'part_time', 'retirement', 'other',
    ];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $type,
        public readonly ScalarInput $effectiveDate,
        public readonly MoneyInput $amountCents,
        public readonly ScalarInput $factor,
        public readonly ScalarInput $relatedEntityId,
    ) {
        CanonicalCodec::id($id);
        $typeValue = CanonicalCodec::knownString($type);
        if ($typeValue !== null && !in_array($typeValue, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported scheduled event type');
        }
        CanonicalCodec::knownDate($effectiveDate);
        if ($amountCents->cents !== null && $amountCents->cents < 0) {
            throw new \InvalidArgumentException('Scheduled event amount must be >= 0');
        }
        $factorValue = CanonicalCodec::knownFloat($factor);
        if ($factorValue !== null && ($factorValue < 0.0 || $factorValue > 1.0)) {
            throw new \InvalidArgumentException('Scheduled event factor must be between 0 and 1');
        }
        $relatedId = CanonicalCodec::knownString($relatedEntityId);
        if ($relatedId !== null) {
            CanonicalCodec::id($relatedId);
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->toArray(),
            'effectiveDate' => $this->effectiveDate->toArray(),
            'amountCents' => $this->amountCents->toArray(),
            'factor' => $this->factor->toArray(),
            'relatedEntityId' => $this->relatedEntityId->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'type', 'effectiveDate', 'amountCents', 'factor', 'relatedEntityId',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            type: CanonicalCodec::scalar($data['type']),
            effectiveDate: CanonicalCodec::scalar($data['effectiveDate']),
            amountCents: CanonicalCodec::money($data['amountCents']),
            factor: CanonicalCodec::scalar($data['factor']),
            relatedEntityId: CanonicalCodec::scalar($data['relatedEntityId']),
        );
    }
}
