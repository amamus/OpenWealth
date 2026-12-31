<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\Rounding;

/**
 * Monthly amortisation schedules with cent-exact accounting.
 *
 * Rules (documented in FINANCIAL_MODEL.md):
 * - Monthly interest = half-up cents of outstanding balance * (nominal rate / 12).
 * - Regular payment = interest + principal; the final payment is adjusted to
 *   clear the remaining balance exactly (balance can never go negative).
 * - generate() runs exactly $numberOfPayments months unless rounding causes an
 *   early payoff, in which case the schedule ends early (callers must handle
 *   count < $numberOfPayments).
 * - generateWithPayment() supports existing loans with a known payment and
 *   reports residual debt after $maxMonths; it throws NegativeAmortizationException
 *   when the payment does not cover interest.
 */
final class AmortizationScheduleGenerator
{
    /** @return list<AmortizationEntry> */
    public function generate(int $principalCents, float $annualNominalRate, int $numberOfPayments): array
    {
        $this->assertValidPrincipalAndRate($principalCents, $annualNominalRate);
        if ($numberOfPayments <= 0) {
            throw new \InvalidArgumentException('numberOfPayments must be > 0');
        }

        $calculator = new AnnuityCalculator();
        $paymentCents = $annualNominalRate == 0.0
            ? $calculator->monthlyPaymentZeroInterestCents($principalCents, $numberOfPayments)
            : $calculator->monthlyPaymentCents($principalCents, $annualNominalRate, $numberOfPayments);

        $r = $annualNominalRate / 12;
        $balance = $principalCents;
        $entries = [];

        for ($month = 1; $month <= $numberOfPayments; $month++) {
            $interestCents = Rounding::halfUpToCents($balance * $r);

            if ($month === $numberOfPayments || $paymentCents >= $balance + $interestCents) {
                // Final (adjusted) payment clears the balance exactly.
                $payCents = $balance + $interestCents;
                $entries[] = new AmortizationEntry($month, $payCents, $interestCents, $balance, 0);
                break;
            }
            if ($paymentCents <= $interestCents) {
                throw new NegativeAmortizationException(
                    "Payment {$paymentCents} does not cover interest {$interestCents} in month {$month}"
                );
            }
            $principalPart = $paymentCents - $interestCents;
            $balance -= $principalPart;
            $entries[] = new AmortizationEntry($month, $paymentCents, $interestCents, $principalPart, $balance);
        }

        return $entries;
    }

    /** @return list<AmortizationEntry> */
    public function generateWithPayment(int $principalCents, float $annualNominalRate, int $paymentCents, int $maxMonths): array
    {
        $this->assertValidPrincipalAndRate($principalCents, $annualNominalRate);
        if ($paymentCents <= 0) {
            throw new \InvalidArgumentException('paymentCents must be > 0');
        }
        if ($maxMonths <= 0) {
            throw new \InvalidArgumentException('maxMonths must be > 0');
        }

        $r = $annualNominalRate / 12;
        $balance = $principalCents;
        $entries = [];

        for ($month = 1; $month <= $maxMonths && $balance > 0; $month++) {
            $interestCents = Rounding::halfUpToCents($balance * $r);

            if ($paymentCents <= $interestCents) {
                throw new NegativeAmortizationException(
                    "Payment {$paymentCents} does not cover interest {$interestCents} in month {$month}"
                );
            }
            if ($paymentCents >= $balance + $interestCents) {
                $payCents = $balance + $interestCents;
                $entries[] = new AmortizationEntry($month, $payCents, $interestCents, $balance, 0);
                break;
            }
            $principalPart = $paymentCents - $interestCents;
            $balance -= $principalPart;
            $entries[] = new AmortizationEntry($month, $paymentCents, $interestCents, $principalPart, $balance);
        }

        return $entries;
    }

    private function assertValidPrincipalAndRate(int $principalCents, float $annualNominalRate): void
    {
        if ($principalCents <= 0) {
            throw new \InvalidArgumentException('principalCents must be > 0');
        }
        if ($annualNominalRate < 0.0) {
            throw new \InvalidArgumentException('annualNominalRate must be >= 0');
        }
    }
}
