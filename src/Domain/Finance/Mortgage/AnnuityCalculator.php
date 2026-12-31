<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

/**
 * Contractual annuity mortgage payments. Uses the NOMINAL annual interest rate
 * only (never the effective annual rate). Zero-interest loans are a separate,
 * explicit calculation path.
 */
final class AnnuityCalculator
{
    public function monthlyPaymentCents(int $principalCents, float $annualNominalRate, int $numberOfPayments): int
    {
        if (!is_finite($annualNominalRate)) {
            throw new \InvalidArgumentException('annualNominalRate must be finite');
        }
        MonetaryMath::validate($principalCents);
        if ($principalCents <= 0) {
            throw new \InvalidArgumentException('principalCents must be > 0');
        }
        if ($numberOfPayments <= 0) {
            throw new \InvalidArgumentException('numberOfPayments must be > 0');
        }
        if ($annualNominalRate <= 0.0) {
            throw new \InvalidArgumentException(
                'annualNominalRate must be > 0; use monthlyPaymentZeroInterestCents for zero-interest loans'
            );
        }
        $r = $annualNominalRate / 12;
        $payment = $principalCents * $r / (1 - pow(1 + $r, -$numberOfPayments));
        return MonetaryMath::post($payment);
    }

    public function monthlyPaymentZeroInterestCents(int $principalCents, int $numberOfPayments): int
    {
        MonetaryMath::validate($principalCents);
        if ($principalCents <= 0) {
            throw new \InvalidArgumentException('principalCents must be > 0');
        }
        if ($numberOfPayments <= 0) {
            throw new \InvalidArgumentException('numberOfPayments must be > 0');
        }
        return MonetaryMath::post($principalCents / $numberOfPayments);
    }
}
