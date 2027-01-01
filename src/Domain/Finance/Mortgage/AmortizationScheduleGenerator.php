<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Finance\Mortgage;

use OpenWealth\Domain\Finance\MonetaryMath;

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
 * - Non-finite rates (NAN, INF, -INF) are rejected with InvalidArgumentException
 *   before any calculation (uniform contract; see FINANCIAL_MODEL.md section 10).
 *
 * DUPLICATED POSTING LOOPS - DELIBERATE (Task 9, R3 decision: retain and document).
 * generate() and generateWithPayment() intentionally keep separate posting loops
 * because their branch ordering differs semantically and the ordering is part of
 * each method's contract. A shared stepping helper would have to parameterize the
 * ordering (a flag), which hides the difference inside a boolean and invites future
 * misuse; in a cent-exact financial engine that extraction risk outweighs the small
 * duplication, so the loops remain separate and this warning documents why.
 *
 * GUARD-ORDERING WARNING - never reorder these branches or merge the loops without
 * re-proving behavior against the pinned test suite (the pre-existing tests are the
 * behavior net):
 * - generate(): the final-payment branch (including the month === numberOfPayments
 *   disjunct) MUST stay BEFORE the negative-amortisation guard, so the requested
 *   final month always clears the balance with an adjusted payment. The guard is
 *   REACHABLE. A small principal may round to zero repayment, and for
 *   large rate/term combinations the stable denominator can round to
 *   one. In either case payment can equal posted interest. No regular
 *   entry may be emitted without positive principal repayment.
 * - generateWithPayment(): the negative-amortisation guard MUST stay BEFORE the
 *   final-payment branch. Under the validated invariants (balance > 0 at loop
 *   start, rate >= 0, payment > 0) the two conditions are mutually exclusive
 *   (analytically: payment <= interest together with payment >= balance + interest
 *   implies balance <= 0, contradicting the balance > 0 loop invariant, so both
 *   branches can never fire in the same month), so swapping them changes no current
 *   behavior (verified by a 2016-combination differential probe with zero
 *   mismatches); the order is nevertheless fixed by contract and must be preserved
 *   exactly in any future refactor.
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
            $interestCents = MonetaryMath::post($balance * $r);
            $settlement = MonetaryMath::add($balance, $interestCents);

            if ($month === $numberOfPayments || $paymentCents >= $settlement) {
                // Final (adjusted) payment clears the balance exactly.
                $entries[] = new AmortizationEntry($month, $settlement, $interestCents, $balance, 0);
                break;
            }
            if ($paymentCents <= $interestCents) {
                throw new NegativeAmortizationException(
                    "Payment {$paymentCents} does not cover interest {$interestCents} in month {$month}",
                    new MortgageFailureEvidence($month, $balance, $interestCents),
                    $entries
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
        MonetaryMath::validate($paymentCents);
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
            $interestCents = MonetaryMath::post($balance * $r);
            $settlement = MonetaryMath::add($balance, $interestCents);

            if ($paymentCents <= $interestCents) {
                throw new NegativeAmortizationException(
                    "Payment {$paymentCents} does not cover interest {$interestCents} in month {$month}",
                    new MortgageFailureEvidence($month, $balance, $interestCents),
                    $entries
                );
            }
            if ($paymentCents >= $settlement) {
                $entries[] = new AmortizationEntry($month, $settlement, $interestCents, $balance, 0);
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
        if (!is_finite($annualNominalRate)) {
            throw new \InvalidArgumentException('annualNominalRate must be finite');
        }
        MonetaryMath::validate($principalCents);
        if ($principalCents <= 0) {
            throw new \InvalidArgumentException('principalCents must be > 0');
        }
        if ($annualNominalRate < 0.0) {
            throw new \InvalidArgumentException('annualNominalRate must be >= 0');
        }
    }
}
