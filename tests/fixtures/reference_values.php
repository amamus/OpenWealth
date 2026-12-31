<?php
declare(strict_types=1);

/**
 * Independent reference values for OpenWealth engine tests.
 *
 * Derived with tests/fixtures/derive_reference_values.py (Python, IEEE-754
 * doubles, ROUND_HALF_UP to integer cents) — deliberately separate from the
 * PHP implementation. Provenance: MasterImplementationPrompt.md section 64
 * fixtures A/B/C plus additional Milestone 1 references.
 */
return [
    'fixture_A' => [
        'principalCents' => 90000000,
        'annualNominalRate' => 0.048,
        'payments' => 336,
        'monthlyPaymentCents' => 487475,
        'month1' => ['paymentCents' => 487475, 'interestCents' => 360000, 'principalCents' => 127475, 'remainingBalanceCents' => 89872525],
        'finalMonth' => ['month' => 336, 'paymentCents' => 487433, 'interestCents' => 1942, 'principalCents' => 485491, 'remainingBalanceCents' => 0],
        'totalInterestCents' => 73791558,
        'totalPaidCents' => 163791558,
    ],
    'zero_interest' => [
        'principalCents' => 10000000,
        'payments' => 3,
        'monthlyPaymentCents' => 3333333,
        'finalPaymentCents' => 3333334,
    ],
    'residual_after_12_months' => [
        'principalCents' => 90000000,
        'annualNominalRate' => 0.048,
        'paymentCents' => 487475,
        'months' => 12,
        'residualCents' => 88436194,
    ],
    'investment_5pct' => [
        'initialCents' => 1000000,
        'monthlyContributionCents' => 50000,
        'annualReturn' => 0.05,
        'months' => 12,
        'monthlyRate' => 0.0040741237836483535,
        'month1BalanceCents' => 1054074,
        'month12BalanceCents' => 1663628,
    ],
    'investment_12pct_single_month' => [
        'initialCents' => 1000000,
        'annualReturn' => 0.12,
        'monthlyRate' => 0.009488792934583046,
        'month1BalanceCents' => 1009489,
    ],
    'investment_minus5pct' => [
        'initialCents' => 1000000,
        'annualReturn' => -0.05,
        'months' => 12,
        'monthlyRate' => -0.004265318777560645,
        'month12BalanceCents' => 950001,
        'note' => 'Identity target 950000; +1 cent is documented monthly-rounding drift.',
    ],
    'fixture_C' => ['nominalReturn' => 0.02, 'inflation' => 0.02, 'realReturn' => 0.0],
    'inflation_real_return_5_2' => ['nominalReturn' => 0.05, 'inflation' => 0.02, 'realReturn' => 0.02941176470588247],
    'inflation_real_value' => ['nominalCents' => 10000000, 'annualInflation' => 0.02, 'years' => 10.0, 'realValueCents' => 8203483],
    'fixture_B' => [
        'totalBudgetCents' => 100000000,
        'costRate' => 0.08,
        'priceCents' => 92592593,
        'costsCents' => 7407407,
        'roundTripBudgetCents' => 100000000,
    ],
];
