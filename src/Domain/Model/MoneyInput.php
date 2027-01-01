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
}
