<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Investment;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Explicit non-negative withdrawal; available-funds checks belong to simulation. */
final class Withdrawal
{
    private const RECURRENCE = ['once', 'monthly', 'annual'];

    public function __construct(
        public readonly string $id,
        public readonly MoneyInput $amountCents,
        public readonly ScalarInput $effectiveDate,
        public readonly ScalarInput $recurrence,
        public readonly ScalarInput $endDate,
    ) {
        CanonicalCodec::id($id);
        if ($amountCents->cents !== null && $amountCents->cents < 0) {
            throw new \InvalidArgumentException('Withdrawal amount must be >= 0');
        }
        $effectiveDate = CanonicalCodec::knownDate($this->effectiveDate);
        $recurrence = CanonicalCodec::knownString($this->recurrence);
        if ($recurrence !== null && !in_array($recurrence, self::RECURRENCE, true)) {
            throw new \InvalidArgumentException('Unsupported withdrawal recurrence');
        }
        $endDate = CanonicalCodec::knownDate($this->endDate);
        if ($effectiveDate !== null && $endDate !== null && $endDate < $effectiveDate) {
            throw new \InvalidArgumentException('Withdrawal end must not precede its effective date');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'amountCents' => $this->amountCents->toArray(),
            'effectiveDate' => $this->effectiveDate->toArray(),
            'recurrence' => $this->recurrence->toArray(),
            'endDate' => $this->endDate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, ['id', 'amountCents', 'effectiveDate', 'recurrence', 'endDate']);
        return new self(
            id: CanonicalCodec::id($data['id']),
            amountCents: CanonicalCodec::money($data['amountCents']),
            effectiveDate: CanonicalCodec::scalar($data['effectiveDate']),
            recurrence: CanonicalCodec::scalar($data['recurrence']),
            endDate: CanonicalCodec::scalar($data['endDate']),
        );
    }
}
