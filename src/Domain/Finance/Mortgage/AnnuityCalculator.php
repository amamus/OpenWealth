<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\Rounding;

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
        return Rounding::halfUpToCents($payment);
    }

    public function monthlyPaymentZeroInterestCents(int $principalCents, int $numberOfPayments): int
    {
        if ($principalCents <= 0) {
            throw new \InvalidArgumentException('principalCents must be > 0');
        }
        if ($numberOfPayments <= 0) {
            throw new \InvalidArgumentException('numberOfPayments must be > 0');
        }
        return Rounding::halfUpToCents($principalCents / $numberOfPayments);
    }
}
