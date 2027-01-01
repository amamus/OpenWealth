<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\SchemaVersion;

/** Derives price/budget from explicit costs without reclassifying costs as market value. */
final class AcquisitionDerivation
{
    public function __construct(private readonly AcquisitionCostCalculator $calculator)
    {
    }

    public function derive(Acquisition $acquisition): AcquisitionDerivationResult
    {
        if (
            $acquisition->sourceDirection->provenance === Provenance::NotApplicable
            || $acquisition->costBasis->provenance === Provenance::NotApplicable
        ) {
            throw new \InvalidArgumentException('Acquisition source and cost basis must be applicable');
        }
        $basis = CanonicalCodec::knownString($acquisition->costBasis);
        $source = CanonicalCodec::knownString($acquisition->sourceDirection);
        if ($basis === null || $source === null) {
            throw new IncompleteInputException('Acquisition source and cost basis must be known');
        }

        return match ($basis) {
            'itemised_fixed_cents' => $this->deriveItemised($acquisition, $source),
            'aggregate_rate' => $this->deriveAggregate($acquisition, $source),
            default => throw new \InvalidArgumentException('Unsupported acquisition cost basis'),
        };
    }

    private function deriveItemised(Acquisition $acquisition, string $source): AcquisitionDerivationResult
    {
        if ($acquisition->transactionCostRate->provenance === Provenance::Unknown) {
            throw new IncompleteInputException('Unused alternate-basis values must not be unknown');
        }
        if (CanonicalCodec::knownFloat($acquisition->transactionCostRate) !== null) {
            throw new \InvalidArgumentException('Itemised fixed costs cannot be mixed with an aggregate rate');
        }

        $costs = 0;
        foreach ($this->itemisedCosts($acquisition) as $cost) {
            if ($cost->provenance === Provenance::Unknown) {
                throw new IncompleteInputException('Unknown itemised acquisition costs remain incomplete');
            }
            if ($cost->provenance === Provenance::NotApplicable) {
                continue;
            }
            $costs = MonetaryMath::add($costs, $cost->requireKnownCents());
        }

        $derivedField = null;
        if ($source === 'purchase_price') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = MonetaryMath::add($price, $costs);
            $derivedField = $this->derivedFieldForTarget(
                $acquisition->totalBudgetCents,
                $budget,
                'totalBudgetCents'
            );
        } elseif ($source === 'total_budget') {
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            if ($costs >= $budget) {
                throw new \InvalidArgumentException('Derived purchase price must be > 0');
            }
            // Both operands are non-negative and costs < budget, so this difference is in range.
            $price = $budget - $costs;
            $derivedField = $this->derivedFieldForTarget(
                $acquisition->purchasePriceCents,
                $price,
                'purchasePriceCents'
            );
        } elseif ($source === 'both') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            if (MonetaryMath::add($price, $costs) !== $budget) {
                throw new AcquisitionConflictException('Dual acquisition sources are inconsistent');
            }
        } else {
            throw new \InvalidArgumentException('Unsupported acquisition source direction');
        }

        return new AcquisitionDerivationResult(
            purchasePriceCents: $price,
            totalBudgetCents: $budget,
            costsCents: $costs,
            sourceDirection: $source,
            derivedField: $derivedField,
            costBasis: 'itemised_fixed_cents',
            engineVersion: EngineVersion::VERSION,
            inputSchemaVersion: SchemaVersion::INPUT_SCHEMA_VERSION,
        );
    }

    private function deriveAggregate(Acquisition $acquisition, string $source): AcquisitionDerivationResult
    {
        foreach ($this->itemisedCosts($acquisition) as $cost) {
            if ($cost->provenance === Provenance::Unknown) {
                throw new IncompleteInputException('Unused alternate-basis values must not be unknown');
            }
            if ($cost->cents !== null) {
                throw new \InvalidArgumentException('Aggregate rate cannot be mixed with itemised costs');
            }
        }
        if ($acquisition->transactionCostRate->provenance === Provenance::NotApplicable) {
            throw new \InvalidArgumentException('Aggregate cost basis requires an applicable rate');
        }
        $rate = CanonicalCodec::knownFloat($acquisition->transactionCostRate);
        if ($rate === null) {
            throw new IncompleteInputException('Aggregate acquisition cost rate must be known');
        }

        $derivedField = null;
        if ($source === 'purchase_price') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $target = $acquisition->totalBudgetCents;
            $this->assertApplicableTarget($target);
            if ($target->provenance === Provenance::Unknown) {
                $budget = $this->calculator->totalBudgetFromPrice($price, $rate);
                $derivedField = 'totalBudgetCents';
            } else {
                $budget = $target->requireKnownCents();
                $this->assertAggregateConsistent($price, $budget, $rate);
            }
            // The M1 rate is non-negative and rounding is monotonic, so budget >= price.
            $costs = $budget - $price;
        } elseif ($source === 'total_budget') {
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            $target = $acquisition->purchasePriceCents;
            $this->assertApplicableTarget($target);
            if ($target->provenance === Provenance::Unknown) {
                $derived = $this->calculator->priceFromTotalBudget($budget, $rate);
                $price = $derived['priceCents'];
                $costs = $derived['costsCents'];
                $derivedField = 'purchasePriceCents';
            } else {
                $price = $target->requireKnownCents();
                $this->assertAggregateConsistent($price, $budget, $rate);
                $costs = $budget - $price;
            }
        } elseif ($source === 'both') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            $this->assertAggregateConsistent($price, $budget, $rate);
            $costs = $budget - $price;
        } else {
            throw new \InvalidArgumentException('Unsupported acquisition source direction');
        }

        return new AcquisitionDerivationResult(
            purchasePriceCents: $price,
            totalBudgetCents: $budget,
            costsCents: $costs,
            sourceDirection: $source,
            derivedField: $derivedField,
            costBasis: 'aggregate_rate',
            engineVersion: EngineVersion::VERSION,
            inputSchemaVersion: SchemaVersion::INPUT_SCHEMA_VERSION,
        );
    }

    private function assertAggregateConsistent(int $price, int $budget, float $rate): void
    {
        $forwardOverflow = null;
        try {
            if ($this->calculator->totalBudgetFromPrice($price, $rate) === $budget) {
                return;
            }
        } catch (\OverflowException $error) {
            $forwardOverflow = $error;
        }

        try {
            $reverse = $this->calculator->priceFromTotalBudget($budget, $rate);
            if ($reverse['priceCents'] === $price) {
                return;
            }
        } catch (\OverflowException $error) {
            if ($forwardOverflow !== null) {
                throw $forwardOverflow;
            }
            throw $error;
        }

        if ($forwardOverflow !== null) {
            throw $forwardOverflow;
        }
        throw new AcquisitionConflictException('Acquisition source values are inconsistent');
    }

    private function assertApplicableTarget(MoneyInput $target): void
    {
        if ($target->provenance === Provenance::NotApplicable) {
            throw new \InvalidArgumentException('An applicable derivation target cannot be not applicable');
        }
    }

    private function derivedFieldForTarget(
        MoneyInput $target,
        int $expectedCents,
        string $field
    ): ?string {
        $this->assertApplicableTarget($target);
        if ($target->provenance === Provenance::Unknown) {
            return $field;
        }
        if ($target->cents !== $expectedCents) {
            throw new AcquisitionConflictException('Acquisition source values are inconsistent');
        }
        return null;
    }

    /** @return list<MoneyInput> */
    private function itemisedCosts(Acquisition $acquisition): array
    {
        return [
            $acquisition->transferTaxCents, $acquisition->notaryCostsCents,
            $acquisition->landRegistryCostsCents, $acquisition->brokerFeesCents,
            $acquisition->renovationExpensesCents, $acquisition->constructionCostsCents,
            $acquisition->contingencyReservesCents, $acquisition->otherAcquisitionCostsCents,
        ];
    }
}
