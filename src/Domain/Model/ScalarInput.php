<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

/** Non-monetary scalar input; field-specific validation defines its expected type and range. */
final class ScalarInput
{
    public function __construct(
        public readonly int|float|string|null $value,
        public readonly Provenance $provenance,
    ) {
        if (is_float($value) && !is_finite($value)) {
            throw new \InvalidArgumentException('Scalar input must be finite');
        }
        if ($provenance->allowsValue() !== ($value !== null)) {
            throw new \InvalidArgumentException('Provenance and scalar value are inconsistent');
        }
    }

    public function isKnown(): bool
    {
        return $this->provenance->allowsValue();
    }

    public function requireKnown(): int|float|string
    {
        if ($this->value === null) {
            throw new IncompleteInputException('A confirmed or estimated scalar value is required');
        }
        return $this->value;
    }

    /** @return array{value: int|float|string|null, provenance: string} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'provenance' => $this->provenance->value];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $keys = array_keys($data);
        sort($keys);
        if ($keys !== ['provenance', 'value']) {
            throw new \InvalidArgumentException('Canonical scalar input requires exactly value and provenance');
        }
        $value = $data['value'];
        if ($value !== null && !is_int($value) && !is_float($value) && !is_string($value)) {
            throw new \InvalidArgumentException('Canonical scalar value has an invalid type');
        }
        $provenance = $data['provenance'];
        if (!is_string($provenance) || Provenance::tryFrom($provenance) === null) {
            throw new \InvalidArgumentException('Invalid scalar provenance');
        }
        return new self($value, Provenance::from($provenance));
    }
}
