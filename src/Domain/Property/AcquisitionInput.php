<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\Provenance;

/** Optional acquisition presence with explicit unknown/not_applicable states. */
final class AcquisitionInput
{
    public function __construct(
        public readonly ?Acquisition $value,
        public readonly Provenance $provenance,
    ) {
        if ($provenance->allowsValue() !== ($value !== null)) {
            throw new \InvalidArgumentException('Acquisition presence and provenance are inconsistent');
        }
    }

    public function isKnown(): bool
    {
        return $this->provenance->allowsValue();
    }

    public function requireValue(): Acquisition
    {
        if ($this->value === null) {
            throw new IncompleteInputException('A confirmed or estimated acquisition is required');
        }
        return $this->value;
    }

    /** @return array{value: array<string, mixed>|null, provenance: string} */
    public function toArray(): array
    {
        return [
            'value' => $this->value?->toArray(),
            'provenance' => $this->provenance->value,
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, ['value', 'provenance']);
        $rawValue = $data['value'];
        if ($rawValue !== null && !is_array($rawValue)) {
            throw new \InvalidArgumentException('Acquisition value must be an object or null');
        }
        $rawProvenance = $data['provenance'];
        if (!is_string($rawProvenance) || Provenance::tryFrom($rawProvenance) === null) {
            throw new \InvalidArgumentException('Invalid acquisition provenance');
        }
        $value = $rawValue === null ? null : Acquisition::fromArray($rawValue);
        return new self($value, Provenance::from($rawProvenance));
    }
}
