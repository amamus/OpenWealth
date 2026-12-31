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
        if ($r === 0.0) {
            // A positive subnormal annual rate can underflow on division by 12.
            return $this->monthlyPaymentZeroInterestCents($principalCents, $numberOfPayments);
        }
        if ($numberOfPayments === 1) {
            // Settle exactly as the schedule does, including half-cent interest.
            return MonetaryMath::add($principalCents, MonetaryMath::post($principalCents * $r));
        }
        $denominator = -expm1(-$numberOfPayments * log1p($r));
        $payment = $principalCents * $r / $denominator;
        // Each discounted instalment is worth no more than its face value.
        // This bound protects exact half-cent ties as r approaches zero.
        return MonetaryMath::post(max($principalCents / $numberOfPayments, $payment));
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
