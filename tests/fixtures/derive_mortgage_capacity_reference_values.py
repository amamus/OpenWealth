#!/usr/bin/env python3
"""Independent Decimal references for MortgageCapacity (development only).

Run with: python3 tests/fixtures/derive_mortgage_capacity_reference_values.py
This probe does not call PHP or the production capacity service. It uses integer
cents and Decimal ROUND_HALF_UP to check the hand-derived boundary expectations.
"""

from decimal import Decimal, ROUND_HALF_UP


def post(value):
    return int(value.quantize(Decimal("1"), rounding=ROUND_HALF_UP))


def schedule(principal, rate, payment, months):
    balance = principal
    entries = []
    monthly = rate / Decimal(12)
    for month in range(1, months + 1):
        if balance <= 0:
            break
        interest = post(Decimal(balance) * monthly)
        settlement = balance + interest
        if payment <= interest:
            return "infeasible", entries
        if payment >= settlement:
            entries.append((month, settlement, interest, balance, 0))
            break
        principal_part = payment - interest
        balance -= principal_part
        entries.append((month, payment, interest, principal_part, balance))
    state = "repaid" if entries and entries[-1][4] == 0 else "open"
    return state, entries


def main():
    state, entries = schedule(90000000, Decimal("0.048"), 487475, 12)
    assert state == "open" and len(entries) == 12
    assert entries[-1][4] == 88436194
    assert entries[0][2:] == (360000, 127475, 89872525)
    assert entries[5][4] == 89227460
    print("12-month residual:", entries[-1][4], "month-6 residual:", entries[5][4])

    state, entries = schedule(100000, Decimal("0"), 60000, 12)
    assert state == "repaid" and len(entries) == 2
    assert entries[-1][0] == 2 and entries[-1][1] == 40000
    print("early payoff month/final payment:", entries[-1][0], entries[-1][1])

    best_state, best = schedule(9999999, Decimal("0"), 3333333, 3)
    next_state, next_entries = schedule(10000000, Decimal("0"), 3333333, 3)
    assert best_state == "repaid"
    assert [entry[4] for entry in best] == [6666666, 3333333, 0]
    assert next_state == "open"
    assert [entry[4] for entry in next_entries] == [6666667, 3333334, 1]
    assert 3333333 * 3 == 9999999
    print("zero-rate capacity/next residual:", 9999999, next_entries[-1][4])

    feasible = []
    for principal in range(1, 10001):
        state, _ = schedule(principal, Decimal("0.12"), 10000, 1)
        if state == "repaid":
            feasible.append(principal)
    assert max(feasible) == 9901
    next_state, next_entries = schedule(9902, Decimal("0.12"), 10000, 1)
    assert next_state == "open" and next_entries[-1][4] == 1
    print("positive-rate capacity/next residual:", max(feasible), next_entries[-1][4])

    state, _ = schedule(1, Decimal("6.0"), 1, 1)
    assert state == "infeasible"
    print("independent_capacity_checks=5 exit=0")


if __name__ == "__main__":
    main()
