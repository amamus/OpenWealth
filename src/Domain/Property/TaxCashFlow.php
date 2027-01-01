<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Property;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Signed configurable tax cash flow: positive inflow, negative outflow. */
final class TaxCashFlow
{
    public function __construct(
        public readonly string $id,
        public readonly ScalarInput $type,
        public readonly ScalarInput $effectiveDate,
        public readonly MoneyInput $amountCents,
    ) {
        CanonicalCodec::id($id);
        $type = CanonicalCodec::knownString($this->type);
        if ($type !== null && preg_match('/^[a-z][a-z0-9_]*$/D', $type) !== 1) {
            throw new \InvalidArgumentException('Tax cash-flow type must be a technical token');
        }
        CanonicalCodec::knownDate($effectiveDate);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->toArray(),
            'effectiveDate' => $this->effectiveDate->toArray(),
            'amountCents' => $this->amountCents->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, ['id', 'type', 'effectiveDate', 'amountCents']);
        return new self(
            id: CanonicalCodec::id($data['id']),
            type: CanonicalCodec::scalar($data['type']),
            effectiveDate: CanonicalCodec::scalar($data['effectiveDate']),
            amountCents: CanonicalCodec::money($data['amountCents']),
        );
    }
}
