<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Finance\MonetaryMath;

/** Derived acquisition values with separate source and version metadata. */
final class AcquisitionDerivationResult
{
    public function __construct(
        public readonly int $purchasePriceCents,
        public readonly int $totalBudgetCents,
        public readonly int $costsCents,
        public readonly string $sourceDirection,
        public readonly ?string $derivedField,
        public readonly string $costBasis,
        public readonly string $engineVersion,
        public readonly int $inputSchemaVersion,
    ) {
        MonetaryMath::validate($purchasePriceCents, $totalBudgetCents, $costsCents);
        if ($purchasePriceCents <= 0 || $totalBudgetCents <= 0 || $costsCents < 0) {
            throw new \InvalidArgumentException('Invalid derived acquisition amounts');
        }
        if (MonetaryMath::add($purchasePriceCents, $costsCents) !== $totalBudgetCents) {
            throw new \InvalidArgumentException('Derived acquisition identity does not reconcile');
        }
        if (!in_array($sourceDirection, ['purchase_price', 'total_budget', 'both'], true)) {
            throw new \InvalidArgumentException('Invalid derivation source direction');
        }
        if ($derivedField !== null && !in_array($derivedField, ['purchasePriceCents', 'totalBudgetCents'], true)) {
            throw new \InvalidArgumentException('Invalid derived field metadata');
        }
        if (!in_array($costBasis, ['itemised_fixed_cents', 'aggregate_rate'], true)) {
            throw new \InvalidArgumentException('Invalid derivation cost basis');
        }
        if ($engineVersion === '' || $inputSchemaVersion < 1) {
            throw new \InvalidArgumentException('Invalid derivation version metadata');
        }
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'purchasePriceCents' => $this->purchasePriceCents,
            'totalBudgetCents' => $this->totalBudgetCents,
            'costsCents' => $this->costsCents,
            'sourceDirection' => $this->sourceDirection,
            'derivedField' => $this->derivedField,
            'costBasis' => $this->costBasis,
            'engineVersion' => $this->engineVersion,
            'inputSchemaVersion' => $this->inputSchemaVersion,
        ];
    }
}
