#!/usr/bin/env python3
"""Cross-check PHP MortgageCapacity against independent Decimal references.

The 12-month and month-6 residuals retain the documented 12-cent cross-runtime
tolerance for binary-float posting differences; every delta is printed. States,
payoff metadata, and capacity boundaries must match exactly. Development only.
"""

from decimal import Decimal
import json
from pathlib import Path
import subprocess

from derive_mortgage_capacity_reference_values import schedule

ROOT = Path(__file__).resolve().parents[2]
PHP = r'''
require "src/autoload.php";
use OpenWealth\Domain\Finance\Mortgage\AmortizationScheduleGenerator;
use OpenWealth\Domain\Finance\Mortgage\MortgageCapacity;
$capacity = new MortgageCapacity(new AmortizationScheduleGenerator());
$residual = $capacity->evaluateResidual(90000000, 0.048, 487475, 12);
$early = $capacity->evaluateResidual(100000, 0.0, 60000, 12);
$zero = $capacity->largestPrincipal(3333333, 0.0, 3);
$positive = $capacity->largestPrincipal(10000, 0.12, 1);
$infeasible = $capacity->evaluateResidual(1, 6.0, 1, 1);
echo json_encode([
    "residualState" => $residual->state,
    "residual" => $residual->residualCents,
    "residualMonth" => $residual->evaluatedThroughMonth,
    "month6" => $residual->entries[5]->remainingBalanceCents,
    "earlyState" => $early->state,
    "earlyPayoff" => $early->payoffMonth,
    "earlyFinal" => $early->finalPaymentCents,
    "zeroMax" => $zero->maximumPrincipalCents,
    "zeroNext" => $zero->nextCentPrincipalCents,
    "zeroNextResidual" => $zero->nextCentEvaluation?->residualCents,
    "positiveMax" => $positive->maximumPrincipalCents,
    "positiveNext" => $positive->nextCentPrincipalCents,
    "positiveNextResidual" => $positive->nextCentEvaluation?->residualCents,
    "infeasibleState" => $infeasible->state,
    "infeasibleResidual" => $infeasible->residualCents,
], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
'''


def php_results():
    completed = subprocess.run(
        ["php", "-r", PHP], cwd=ROOT, text=True, capture_output=True, check=False
    )
    if completed.returncode != 0 or completed.stderr:
        raise ValueError(("PHP capacity probe failed", completed.returncode, completed.stderr))
    return json.loads(completed.stdout)


def main():
    actual = php_results()

    residual_state, residual_entries = schedule(90000000, Decimal("0.048"), 487475, 12)
    assert residual_state == "open" and len(residual_entries) == 12
    expected_residual = residual_entries[-1][4]
    expected_month6 = residual_entries[5][4]
    for key, expected in (("residual", expected_residual), ("month6", expected_month6)):
        delta = actual[key] - expected
        print(key, "PHP", actual[key], "Decimal", expected, "delta", delta)
        if abs(delta) > 12:
            raise ValueError((key, actual[key], expected, delta))

    early_state, early_entries = schedule(100000, Decimal("0"), 60000, 12)
    zero_next_state, zero_next_entries = schedule(10000000, Decimal("0"), 3333333, 3)
    feasible = [
        principal
        for principal in range(1, 10001)
        if schedule(principal, Decimal("0.12"), 10000, 1)[0] == "repaid"
    ]
    positive_max = max(feasible)
    positive_next_state, positive_next_entries = schedule(
        positive_max + 1, Decimal("0.12"), 10000, 1
    )
    infeasible_state, _ = schedule(1, Decimal("6.0"), 1, 1)
    assert early_state == "repaid" and zero_next_state == "open"
    assert positive_next_state == "open" and infeasible_state == "infeasible"

    expected_exact = {
        "residualState": "beyond_horizon",
        "residualMonth": 12,
        "earlyState": "repaid",
        "earlyPayoff": early_entries[-1][0],
        "earlyFinal": early_entries[-1][1],
        "zeroMax": 3333333 * 3,
        "zeroNext": 3333333 * 3 + 1,
        "zeroNextResidual": zero_next_entries[-1][4],
        "positiveMax": positive_max,
        "positiveNext": positive_max + 1,
        "positiveNextResidual": positive_next_entries[-1][4],
        "infeasibleState": "infeasible",
        "infeasibleResidual": None,
    }
    for key, expected in expected_exact.items():
        if actual[key] != expected:
            raise ValueError((key, actual[key], expected))

    print(
        "cross_runtime_capacity_checks=5 residual_delta=", actual["residual"] - expected_residual,
        "month6_delta=", actual["month6"] - expected_month6, "exit=0"
    )


if __name__ == "__main__":
    main()
