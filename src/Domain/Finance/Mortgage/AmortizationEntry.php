<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

final class AmortizationEntry
{
    public function __construct(
        public readonly int $month,
        public readonly int $paymentCents,
        public readonly int $interestCents,
        public readonly int $principalCents,
        public readonly int $remainingBalanceCents,
    ) {
        if ($month <= 0) {
            throw new \InvalidArgumentException('Amortization month must be > 0');
        }
        MonetaryMath::validate(
            $paymentCents,
            $interestCents,
            $principalCents,
            $remainingBalanceCents
        );
        if (
            $paymentCents <= 0
            || $interestCents < 0
            || $principalCents <= 0
            || $remainingBalanceCents < 0
        ) {
            throw new \InvalidArgumentException('Invalid amortization entry amounts');
        }
        try {
            $payment = MonetaryMath::add($interestCents, $principalCents);
        } catch (\OverflowException $error) {
            throw new \InvalidArgumentException('Amortization payment exceeds the cent envelope', 0, $error);
        }
        if ($payment !== $paymentCents) {
            throw new \InvalidArgumentException('Amortization payment must equal interest plus principal');
        }
    }
}
