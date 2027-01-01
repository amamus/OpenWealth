<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/** Opening balance and posted interest at a negative-amortisation guard. */
final class MortgageFailureEvidence
{
    public function __construct(
        public readonly int $month,
        public readonly int $openingBalanceCents,
        public readonly int $interestCents,
    ) {
        if ($month <= 0) {
            throw new \InvalidArgumentException('Failure month must be > 0');
        }
        MonetaryMath::validate($openingBalanceCents, $interestCents);
        if ($openingBalanceCents <= 0 || $interestCents < 0) {
            throw new \InvalidArgumentException('Invalid mortgage failure evidence');
        }
    }
}
