<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Investment;

use OpenWealth\Domain\Model\CanonicalCodec;
use OpenWealth\Domain\Model\MoneyInput;
use OpenWealth\Domain\Model\ScalarInput;

/** Monthly contribution stream with explicit growth and temporary pause dates. */
final class Contribution
{
    public function __construct(
        public readonly string $id,
        public readonly MoneyInput $monthlyAmountCents,
        public readonly ScalarInput $effectiveDate,
        public readonly ScalarInput $annualGrowthRate,
        public readonly ScalarInput $pauseStartDate,
        public readonly ScalarInput $pauseEndDate,
    ) {
        CanonicalCodec::id($id);
        if ($monthlyAmountCents->cents !== null && $monthlyAmountCents->cents < 0) {
            throw new \InvalidArgumentException('Contribution amount must be >= 0');
        }
        CanonicalCodec::knownDate($effectiveDate);
        $growth = CanonicalCodec::knownFloat($annualGrowthRate);
        if ($growth !== null && $growth <= -1.0) {
            throw new \InvalidArgumentException('Contribution growth must be > -1');
        }
        $pauseStart = CanonicalCodec::knownDate($pauseStartDate);
        $pauseEnd = CanonicalCodec::knownDate($pauseEndDate);
        if ($pauseStart !== null && $pauseEnd !== null && $pauseEnd < $pauseStart) {
            throw new \InvalidArgumentException('Contribution pause end must not precede its start');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'monthlyAmountCents' => $this->monthlyAmountCents->toArray(),
            'effectiveDate' => $this->effectiveDate->toArray(),
            'annualGrowthRate' => $this->annualGrowthRate->toArray(),
            'pauseStartDate' => $this->pauseStartDate->toArray(),
            'pauseEndDate' => $this->pauseEndDate->toArray(),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        CanonicalCodec::exactKeys($data, [
            'id', 'monthlyAmountCents', 'effectiveDate',
            'annualGrowthRate', 'pauseStartDate', 'pauseEndDate',
        ]);
        return new self(
            id: CanonicalCodec::id($data['id']),
            monthlyAmountCents: CanonicalCodec::money($data['monthlyAmountCents']),
            effectiveDate: CanonicalCodec::scalar($data['effectiveDate']),
            annualGrowthRate: CanonicalCodec::scalar($data['annualGrowthRate']),
            pauseStartDate: CanonicalCodec::scalar($data['pauseStartDate']),
            pauseEndDate: CanonicalCodec::scalar($data['pauseEndDate']),
        );
    }
}
