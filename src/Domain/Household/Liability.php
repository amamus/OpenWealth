<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Household;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Outstanding liability and its explicit repayment assumptions. */
final class Liability
{
    private const TYPES = [
        'personal_loan', 'consumer_loan', 'credit_agreement',
        'leasing_obligation', 'mortgage', 'other',
    ];

    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $type,
        public readonly MoneyInput $outstandingCents,
        public readonly MoneyInput $monthlyRepaymentCents,
        public readonly ScalarInput $remainingTermMonths,
        public readonly ScalarInput $annualNominalRate,
    ) {
        CanonicalCodec::id($id);
        $typeValue = CanonicalCodec::knownString($type);
        if ($typeValue !== null && !in_array($typeValue, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported liability type');
        }
        if ($outstandingCents->cents !== null && $outstandingCents->cents < 0) {
            throw new \InvalidArgumentException('Outstanding liability must be >= 0');
        }
        if ($monthlyRepaymentCents->cents !== null && $monthlyRepaymentCents->cents < 0) {
            throw new \InvalidArgumentException('Monthly repayment must be >= 0');
        }
        $term = CanonicalCodec::knownInt($remainingTermMonths);
        if ($term !== null && $term < 0) {
            throw new \InvalidArgumentException('Remaining term must be >= 0');
        }
        $rate = CanonicalCodec::knownFloat($annualNominalRate);
        if ($rate !== null && $rate < 0.0) {
            throw new \InvalidArgumentException('Nominal rate must be >= 0');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->toArray(),
            'outstandingCents' => $this->outstandingCents->toArray(),
            'monthlyRepaymentCents' => $this->monthlyRepaymentCents->toArray(),
            'remainingTermMonths' => $this->remainingTermMonths->toArray(),
            'annualNominalRate' => $this->annualNominalRate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'type', 'outstandingCents', 'monthlyRepaymentCents',
            'remainingTermMonths', 'annualNominalRate',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            type: CanonicalCodec::scalar($data['type']),
            outstandingCents: CanonicalCodec::money($data['outstandingCents']),
            monthlyRepaymentCents: CanonicalCodec::money($data['monthlyRepaymentCents']),
            remainingTermMonths: CanonicalCodec::scalar($data['remainingTermMonths']),
            annualNominalRate: CanonicalCodec::scalar($data['annualNominalRate']),
        );
    }
}
