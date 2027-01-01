<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/** One completed candidate evaluation in the ordered capacity-search log. */
final class MortgageCapacityCandidate
{
    public function __construct(
        public readonly int $principalCents,
        public readonly MortgageResidualResult $evaluation,
    ) {
        MonetaryMath::validate($principalCents);
        if ($principalCents <= 0 || $evaluation->principalCents !== $principalCents) {
            throw new \InvalidArgumentException('Capacity candidate principal contradicts its evaluation');
        }
    }
}
