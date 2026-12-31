<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

final class AmortizationEntry
{
    public function __construct(
        public readonly int $month,
        public readonly int $paymentCents,
        public readonly int $interestCents,
        public readonly int $principalCents,
        public readonly int $remainingBalanceCents,
    ) {
    }
}
