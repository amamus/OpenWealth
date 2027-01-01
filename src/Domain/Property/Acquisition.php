<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\Provenance;
use OpenWealth\Domain\Model\ScalarInput;

/** Acquisition source inputs and explicit cost basis; derived values are kept separate. */
final class Acquisition
{
    private const TYPES = ['existing_property', 'new_construction', 'modernisation', 'other'];
    private const SOURCE_DIRECTIONS = ['purchase_price', 'total_budget', 'both'];
    private const COST_BASES = ['itemised_fixed_cents', 'aggregate_rate'];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $acquisitionType,
        public readonly ScalarInput $acquisitionDate,
        public readonly MoneyInput $purchasePriceCents,
        public readonly MoneyInput $totalBudgetCents,
        public readonly ScalarInput $sourceDirection,
        public readonly ScalarInput $costBasis,
        public readonly ScalarInput $transactionCostRate,
        public readonly MoneyInput $transferTaxCents,
        public readonly MoneyInput $notaryCostsCents,
        public readonly MoneyInput $landRegistryCostsCents,
        public readonly MoneyInput $brokerFeesCents,
        public readonly MoneyInput $renovationExpensesCents,
        public readonly MoneyInput $constructionCostsCents,
        public readonly MoneyInput $contingencyReservesCents,
        public readonly MoneyInput $otherAcquisitionCostsCents,
        public readonly MoneyInput $availableEquityCents,
        public readonly MoneyInput $retainedCashReservesCents,
        public readonly MoneyInput $expectedMonthlyOwnershipCostsCents,
        public readonly MoneyInput $expectedMonthlyMaintenanceCents,
        public readonly ScalarInput $expectedPropertyAppreciation,
    ) {
        CanonicalCodec::id($id);
        $type = CanonicalCodec::knownString($acquisitionType);
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported acquisition type');
        }
        CanonicalCodec::knownDate($acquisitionDate);
        if ($purchasePriceCents->cents !== null && $purchasePriceCents->cents <= 0) {
            throw new \InvalidArgumentException('Known purchase price must be > 0');
        }
        if ($totalBudgetCents->cents !== null && $totalBudgetCents->cents <= 0) {
            throw new \InvalidArgumentException('Known total budget must be > 0');
        }

        $source = CanonicalCodec::knownString($sourceDirection);
        if ($source !== null && !in_array($source, self::SOURCE_DIRECTIONS, true)) {
            throw new \InvalidArgumentException('Unsupported acquisition source direction');
        }
        if ($source === 'purchase_price') {
            if ($purchasePriceCents->provenance === Provenance::NotApplicable) {
                throw new \InvalidArgumentException('Purchase-price source must be applicable');
            }
            if ($totalBudgetCents->provenance === Provenance::NotApplicable) {
                throw new \InvalidArgumentException('An applicable derivation target cannot be not applicable');
            }
        }
        if ($source === 'total_budget') {
            if ($totalBudgetCents->provenance === Provenance::NotApplicable) {
                throw new \InvalidArgumentException('Total-budget source must be applicable');
            }
            if ($purchasePriceCents->provenance === Provenance::NotApplicable) {
                throw new \InvalidArgumentException('An applicable derivation target cannot be not applicable');
            }
        }
        if (
            $source === 'both'
            && ($purchasePriceCents->provenance === Provenance::NotApplicable
                || $totalBudgetCents->provenance === Provenance::NotApplicable)
        ) {
            throw new \InvalidArgumentException('Dual acquisition sources must be applicable');
        }

        foreach ($this->nonNegativeMoneyInputs() as $money) {
            if ($money->cents !== null && $money->cents < 0) {
                throw new \InvalidArgumentException('Acquisition monetary inputs must be >= 0');
            }
        }
        $rate = CanonicalCodec::knownFloat($transactionCostRate);
        if ($rate !== null && $rate < 0.0) {
            throw new \InvalidArgumentException('Transaction cost rate must be >= 0');
        }
        $appreciation = CanonicalCodec::knownFloat($expectedPropertyAppreciation);
        if ($appreciation !== null && $appreciation <= -1.0) {
            throw new \InvalidArgumentException('Expected appreciation must be > -1');
        }

        $basis = CanonicalCodec::knownString($costBasis);
        if ($basis !== null && !in_array($basis, self::COST_BASES, true)) {
            throw new \InvalidArgumentException('Unsupported acquisition cost basis');
        }
        if ($basis === 'itemised_fixed_cents' && $rate !== null) {
            throw new \InvalidArgumentException('Itemised fixed costs cannot be mixed with an aggregate rate');
        }
        if ($basis === 'aggregate_rate') {
            if ($transactionCostRate->provenance === Provenance::NotApplicable) {
                throw new \InvalidArgumentException('Aggregate cost basis requires an applicable rate');
            }
            foreach ($this->itemisedCostInputs() as $cost) {
                if ($cost->cents !== null) {
                    throw new \InvalidArgumentException('Aggregate rate cannot be mixed with itemised costs');
                }
            }
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'acquisitionType' => $this->acquisitionType->toArray(),
            'acquisitionDate' => $this->acquisitionDate->toArray(),
            'purchasePriceCents' => $this->purchasePriceCents->toArray(),
            'totalBudgetCents' => $this->totalBudgetCents->toArray(),
            'sourceDirection' => $this->sourceDirection->toArray(),
            'costBasis' => $this->costBasis->toArray(),
            'transactionCostRate' => $this->transactionCostRate->toArray(),
            'transferTaxCents' => $this->transferTaxCents->toArray(),
            'notaryCostsCents' => $this->notaryCostsCents->toArray(),
            'landRegistryCostsCents' => $this->landRegistryCostsCents->toArray(),
            'brokerFeesCents' => $this->brokerFeesCents->toArray(),
            'renovationExpensesCents' => $this->renovationExpensesCents->toArray(),
            'constructionCostsCents' => $this->constructionCostsCents->toArray(),
            'contingencyReservesCents' => $this->contingencyReservesCents->toArray(),
            'otherAcquisitionCostsCents' => $this->otherAcquisitionCostsCents->toArray(),
            'availableEquityCents' => $this->availableEquityCents->toArray(),
            'retainedCashReservesCents' => $this->retainedCashReservesCents->toArray(),
            'expectedMonthlyOwnershipCostsCents' => $this->expectedMonthlyOwnershipCostsCents->toArray(),
            'expectedMonthlyMaintenanceCents' => $this->expectedMonthlyMaintenanceCents->toArray(),
            'expectedPropertyAppreciation' => $this->expectedPropertyAppreciation->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'acquisitionType', 'acquisitionDate', 'purchasePriceCents',
            'totalBudgetCents', 'sourceDirection', 'costBasis', 'transactionCostRate',
            'transferTaxCents', 'notaryCostsCents', 'landRegistryCostsCents',
            'brokerFeesCents', 'renovationExpensesCents', 'constructionCostsCents',
            'contingencyReservesCents', 'otherAcquisitionCostsCents', 'availableEquityCents',
            'retainedCashReservesCents', 'expectedMonthlyOwnershipCostsCents',
            'expectedMonthlyMaintenanceCents', 'expectedPropertyAppreciation',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            acquisitionType: CanonicalCodec::scalar($data['acquisitionType']),
            acquisitionDate: CanonicalCodec::scalar($data['acquisitionDate']),
            purchasePriceCents: CanonicalCodec::money($data['purchasePriceCents']),
            totalBudgetCents: CanonicalCodec::money($data['totalBudgetCents']),
            sourceDirection: CanonicalCodec::scalar($data['sourceDirection']),
            costBasis: CanonicalCodec::scalar($data['costBasis']),
            transactionCostRate: CanonicalCodec::scalar($data['transactionCostRate']),
            transferTaxCents: CanonicalCodec::money($data['transferTaxCents']),
            notaryCostsCents: CanonicalCodec::money($data['notaryCostsCents']),
            landRegistryCostsCents: CanonicalCodec::money($data['landRegistryCostsCents']),
            brokerFeesCents: CanonicalCodec::money($data['brokerFeesCents']),
            renovationExpensesCents: CanonicalCodec::money($data['renovationExpensesCents']),
            constructionCostsCents: CanonicalCodec::money($data['constructionCostsCents']),
            contingencyReservesCents: CanonicalCodec::money($data['contingencyReservesCents']),
            otherAcquisitionCostsCents: CanonicalCodec::money($data['otherAcquisitionCostsCents']),
            availableEquityCents: CanonicalCodec::money($data['availableEquityCents']),
            retainedCashReservesCents: CanonicalCodec::money($data['retainedCashReservesCents']),
            expectedMonthlyOwnershipCostsCents: CanonicalCodec::money($data['expectedMonthlyOwnershipCostsCents']),
            expectedMonthlyMaintenanceCents: CanonicalCodec::money($data['expectedMonthlyMaintenanceCents']),
            expectedPropertyAppreciation: CanonicalCodec::scalar($data['expectedPropertyAppreciation']),
        );
    }

    /** @return list<MoneyInput> */
    private function itemisedCostInputs(): array
    {
        return [
            $this->transferTaxCents, $this->notaryCostsCents, $this->landRegistryCostsCents,
            $this->brokerFeesCents, $this->renovationExpensesCents, $this->constructionCostsCents,
            $this->contingencyReservesCents, $this->otherAcquisitionCostsCents,
        ];
    }

    /** @return list<MoneyInput> */
    private function nonNegativeMoneyInputs(): array
    {
        return [
            ...$this->itemisedCostInputs(), $this->availableEquityCents,
            $this->retainedCashReservesCents, $this->expectedMonthlyOwnershipCostsCents,
            $this->expectedMonthlyMaintenanceCents,
        ];
    }
}
