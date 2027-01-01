<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

use OpenWealth\Domain\Finance\MonetaryMath;

/** Integer-cent input with an explicit provenance; null is never numeric zero. */
final class MoneyInput
{
    public function __construct(
        public readonly ?int $cents,
        public readonly Provenance $provenance,
    ) {
        if ($cents !== null) {
            MonetaryMath::validate($cents);
        }
        if ($provenance->allowsValue() !== ($cents !== null)) {
            throw new \InvalidArgumentException('Provenance and monetary value are inconsistent');
        }
    }

    public function isKnown(): bool
    {
        return $this->provenance->allowsValue();
    }

    public function requireKnownCents(): int
    {
        if ($this->cents === null) {
            throw new IncompleteInputException('A confirmed or estimated monetary value is required');
        }
        return $this->cents;
    }

    /** @return array{value: int|null, provenance: string} */
    public function toArray(): array
    {
        return ['value' => $this->cents, 'provenance' => $this->provenance->value];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $keys = array_keys($data);
        sort($keys);
        if ($keys !== ['provenance', 'value']) {
            throw new \InvalidArgumentException('Canonical monetary input requires exactly value and provenance');
        }
        $value = $data['value'];
        if ($value !== null && !is_int($value)) {
            throw new \InvalidArgumentException('Canonical monetary value must be integer cents or null');
        }
        $provenance = $data['provenance'];
        if (!is_string($provenance) || Provenance::tryFrom($provenance) === null) {
            throw new \InvalidArgumentException('Invalid monetary provenance');
        }
        return new self($value, Provenance::from($provenance));
    }
}
