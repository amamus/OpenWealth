<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Finance\EngineVersion;
use OpenWealth\Domain\Finance\MonetaryMath;
use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\IncompleteInputException;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\SchemaVersion;

/** Derives price/budget from explicit costs without reclassifying costs as market value. */
final class AcquisitionDerivation
{
    public function __construct(private readonly AcquisitionCostCalculator $calculator)
    {
    }

    public function derive(Acquisition $acquisition): AcquisitionDerivationResult
    {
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
        $costs = 0;
        foreach ($this->itemisedCosts($acquisition) as $cost) {
            if ($cost->cents === null) {
                throw new IncompleteInputException('Every itemised acquisition cost must be known');
            }
            $costs = MonetaryMath::add($costs, $cost->cents);
        }

        $derivedField = null;
        if ($source === 'purchase_price') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = MonetaryMath::add($price, $costs);
            $this->assertConsistent($acquisition->totalBudgetCents->cents, $budget);
            $derivedField = 'totalBudgetCents';
        } elseif ($source === 'total_budget') {
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            if ($costs >= $budget) {
                throw new \InvalidArgumentException('Derived purchase price must be > 0');
            }
            // Both operands are non-negative and costs < budget, so this difference is in range.
            $price = $budget - $costs;
            $this->assertConsistent($acquisition->purchasePriceCents->cents, $price);
            $derivedField = 'purchasePriceCents';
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
        $rate = CanonicalCodec::knownFloat($acquisition->transactionCostRate);
        if ($rate === null) {
            throw new IncompleteInputException('Aggregate acquisition cost rate must be known');
        }

        $derivedField = null;
        if ($source === 'purchase_price') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = $this->calculator->totalBudgetFromPrice($price, $rate);
            // The M1 rate is non-negative and rounding is monotonic, so budget >= price.
            $costs = $budget - $price;
            $this->assertConsistent($acquisition->totalBudgetCents->cents, $budget);
            $derivedField = 'totalBudgetCents';
        } elseif ($source === 'total_budget') {
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            $derived = $this->calculator->priceFromTotalBudget($budget, $rate);
            $price = $derived['priceCents'];
            $costs = $derived['costsCents'];
            $this->assertConsistent($acquisition->purchasePriceCents->cents, $price);
            $derivedField = 'purchasePriceCents';
        } elseif ($source === 'both') {
            $price = $acquisition->purchasePriceCents->requireKnownCents();
            $budget = $acquisition->totalBudgetCents->requireKnownCents();
            if ($this->calculator->totalBudgetFromPrice($price, $rate) !== $budget) {
                throw new AcquisitionConflictException('Dual acquisition sources are inconsistent');
            }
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

    private function assertConsistent(?int $actual, int $expected): void
    {
        if ($actual !== null && $actual !== $expected) {
            throw new AcquisitionConflictException('Acquisition source values are inconsistent');
        }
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
