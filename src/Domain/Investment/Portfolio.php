<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Investment;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Portfolio assumptions and explicit flows; returns are assumptions, never guarantees. */
final class Portfolio
{
    private const RETURN_BASES = ['nominal', 'effective'];
    private const TAX_TREATMENTS = ['pre_tax', 'post_tax', 'deferred', 'other'];
    private const REINVESTMENT = ['enabled', 'disabled'];

    /**
     * @param list<Contribution> $contributions
     * @param list<Withdrawal> $withdrawals
     */
    public function __construct(
        public readonly string $id,
        public readonly MoneyInput $existingBalanceCents,
        public readonly ScalarInput $annualReturn,
        public readonly ScalarInput $returnBasis,
        public readonly ScalarInput $annualFeeRate,
        public readonly ScalarInput $taxTreatment,
        public readonly ScalarInput $taxRate,
        public readonly ScalarInput $defaultContributionGrowth,
        public readonly ScalarInput $surplusReinvestment,
        public readonly array $contributions,
        public readonly array $withdrawals,
    ) {
        CanonicalCodec::id($id);
        if ($existingBalanceCents->cents !== null && $existingBalanceCents->cents < 0) {
            throw new \InvalidArgumentException('Portfolio balance must be >= 0');
        }
        $basis = CanonicalCodec::knownString($returnBasis);
        if ($basis !== null && !in_array($basis, self::RETURN_BASES, true)) {
            throw new \InvalidArgumentException('Unsupported portfolio return basis');
        }
        $return = CanonicalCodec::knownFloat($annualReturn);
        if ($basis === 'effective' && $return !== null && $return <= -1.0) {
            throw new \InvalidArgumentException('Effective annual return must be > -1');
        }
        $fee = CanonicalCodec::knownFloat($annualFeeRate);
        if ($fee !== null && $fee < 0.0) {
            throw new \InvalidArgumentException('Annual fee rate must be >= 0');
        }
        $taxTreatment = CanonicalCodec::knownString($this->taxTreatment);
        if ($taxTreatment !== null && !in_array($taxTreatment, self::TAX_TREATMENTS, true)) {
            throw new \InvalidArgumentException('Unsupported portfolio tax treatment');
        }
        $taxRate = CanonicalCodec::knownFloat($taxRate);
        if ($taxRate !== null && ($taxRate < 0.0 || $taxRate > 1.0)) {
            throw new \InvalidArgumentException('Portfolio tax rate must be between 0 and 1');
        }
        $growth = CanonicalCodec::knownFloat($defaultContributionGrowth);
        if ($growth !== null && $growth <= -1.0) {
            throw new \InvalidArgumentException('Default contribution growth must be > -1');
        }
        $reinvestment = CanonicalCodec::knownString($surplusReinvestment);
        if ($reinvestment !== null && !in_array($reinvestment, self::REINVESTMENT, true)) {
            throw new \InvalidArgumentException('Unsupported surplus reinvestment setting');
        }

        foreach ($contributions as $contribution) {
            if (!$contribution instanceof Contribution) {
                throw new \InvalidArgumentException('Invalid contribution collection');
            }
        }
        foreach ($withdrawals as $withdrawal) {
            if (!$withdrawal instanceof Withdrawal) {
                throw new \InvalidArgumentException('Invalid withdrawal collection');
            }
        }
        $this->assertUniqueIds($contributions);
        $this->assertUniqueIds($withdrawals);
    }

    public function hasDirectEffectiveAnnualAssumption(): bool
    {
        return CanonicalCodec::knownString($this->returnBasis) === 'effective'
            && CanonicalCodec::knownFloat($this->annualReturn) !== null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'existingBalanceCents' => $this->existingBalanceCents->toArray(),
            'annualReturn' => $this->annualReturn->toArray(),
            'returnBasis' => $this->returnBasis->toArray(),
            'annualFeeRate' => $this->annualFeeRate->toArray(),
            'taxTreatment' => $this->taxTreatment->toArray(),
            'taxRate' => $this->taxRate->toArray(),
            'defaultContributionGrowth' => $this->defaultContributionGrowth->toArray(),
            'surplusReinvestment' => $this->surplusReinvestment->toArray(),
            'contributions' => array_map(static fn (Contribution $item): array => $item->toArray(), $this->contributions),
            'withdrawals' => array_map(static fn (Withdrawal $item): array => $item->toArray(), $this->withdrawals),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'existingBalanceCents', 'annualReturn', 'returnBasis',
            'annualFeeRate', 'taxTreatment', 'taxRate', 'defaultContributionGrowth',
            'surplusReinvestment', 'contributions', 'withdrawals',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            existingBalanceCents: CanonicalCodec::money($data['existingBalanceCents']),
            annualReturn: CanonicalCodec::scalar($data['annualReturn']),
            returnBasis: CanonicalCodec::scalar($data['returnBasis']),
            annualFeeRate: CanonicalCodec::scalar($data['annualFeeRate']),
            taxTreatment: CanonicalCodec::scalar($data['taxTreatment']),
            taxRate: CanonicalCodec::scalar($data['taxRate']),
            defaultContributionGrowth: CanonicalCodec::scalar($data['defaultContributionGrowth']),
            surplusReinvestment: CanonicalCodec::scalar($data['surplusReinvestment']),
            contributions: CanonicalCodec::objects($data['contributions'], Contribution::class),
            withdrawals: CanonicalCodec::objects($data['withdrawals'], Withdrawal::class),
        );
    }

    /** @param list<object> $items */
    private function assertUniqueIds(array $items): void
    {
        $seen = [];
        foreach ($items as $item) {
            if (isset($seen[$item->id])) {
                throw new \InvalidArgumentException('Duplicate technical identifier');
            }
            $seen[$item->id] = true;
        }
    }
}
