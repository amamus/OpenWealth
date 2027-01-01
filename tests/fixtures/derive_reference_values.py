#!/usr/bin/env python3
"""Independent derivation of OpenWealth reference fixture values (M1).

Deliberately separate from the PHP engine implementation. Uses IEEE-754
doubles (same as PHP) and ROUND_HALF_UP decimation to integer cents.
Run: python3 tests/fixtures/derive_reference_values.py
"""
from decimal import Decimal, ROUND_HALF_UP
import sys


def rhu_cents(value: float) -> int:
    """Round half-up to integer cents (mirrors Rounding::halfUpToCents)."""
    return int(Decimal(repr(value)).quantize(Decimal("1"), rounding=ROUND_HALF_UP))


def annuity_payment_cents(principal_cents: int, annual_nominal_rate: float, n: int) -> int:
    r = annual_nominal_rate / 12.0
    return rhu_cents(principal_cents * r / (1.0 - (1.0 + r) ** (-n)))


def amortization_schedule(principal_cents: int, annual_nominal_rate: float, n: int):
    """Reference schedule: rounded payment, monthly cent rounding, final payment adjusted."""
    r = annual_nominal_rate / 12.0
    if annual_nominal_rate == 0.0:
        payment = rhu_cents(principal_cents / n)
    else:
        payment = annuity_payment_cents(principal_cents, annual_nominal_rate, n)
    balance = principal_cents
    rows = []
    for month in range(1, n + 1):
        interest = rhu_cents(balance * r)
        if month < n:
            principal_part = payment - interest
            pay = payment
        else:
            principal_part = balance
            pay = balance + interest
        balance -= principal_part
        rows.append((month, pay, interest, principal_part, balance))
    return payment, rows


def project_investment(initial_cents: int, contribution_cents: int, annual_return: float, months: int):
    """End-of-month contributions; monthly balance rounded half-up to cents after growth."""
    rm = (1.0 + annual_return) ** (1.0 / 12.0) - 1.0
    balance = initial_cents
    out = []
    for _ in range(months):
        balance = rhu_cents(balance * (1.0 + rm)) + contribution_cents
        out.append(balance)
    return rm, out


print("== Fixture A: mortgage 900000 EUR, 4.8% nominal, 336 months ==")
P, RATE, N = 90_000_000, 0.048, 336
pay, rows = amortization_schedule(P, RATE, N)
print("monthly payment cents:", pay, "=> EUR", pay / 100)
first = rows[0]
print("month 1: pay", first[1], "interest", first[2], "principal", first[3], "balance", first[4])
last = rows[-1]
print("final month:", last)
print("sum principal:", sum(r[3] for r in rows), "(must equal", P, ")")
print("final balance:", rows[-1][4])
print("total interest cents:", sum(r[2] for r in rows), "=> EUR", sum(r[2] for r in rows) / 100)
print("total paid cents:", sum(r[1] for r in rows))

print()
print("== Zero-interest: 100000 EUR over 3 months ==")
pay0, rows0 = amortization_schedule(10_000_000, 0.0, 3)
print("payment cents:", pay0)
for r0 in rows0:
    print("  month", r0[0], "pay", r0[1], "interest", r0[2], "principal", r0[3], "balance", r0[4])
print("sum principal:", sum(r[3] for r in rows0))

print()
print("== generateWithPayment residual: 900000 EUR, 4.8%, payment 4874.75, 12 months ==")
r = 0.048 / 12.0
balance = 90_000_000
payment = 487_475
for month in range(1, 13):
    interest = rhu_cents(balance * r)
    principal = payment - interest
    balance -= principal
print("residual after 12 months:", balance, "=> EUR", balance / 100)

print()
print("== Investment: 10000 EUR initial, 500 EUR/month, 5% effective annual, 12 months ==")
rm5, series5 = project_investment(1_000_000, 50_000, 0.05, 12)
print("monthly rate:", repr(rm5))
print("month 1 balance:", series5[0])
print("month 12 balance:", series5[-1], "=> EUR", series5[-1] / 100)

print()
print("== Investment single month, 12% effective annual, no contribution ==")
rm12, series12 = project_investment(1_000_000, 0, 0.12, 1)
print("monthly rate:", repr(rm12))
print("month 1 balance:", series12[0])

print()
print("== Investment: 10000 EUR, -5% effective annual, 12 months, no contributions ==")
rmn, seriesn = project_investment(1_000_000, 0, -0.05, 12)
print("monthly rate:", repr(rmn))
print("month 12 balance:", seriesn[-1], "=> EUR", seriesn[-1] / 100, "(identity target 950000)")

print()
print("== Investment zero return identity ==")
rmz, seriesz = project_investment(1_000_000, 50_000, 0.0, 12)
print("month 12 balance:", seriesz[-1], "(identity target 1600000)")

print()
print("== Inflation ==")
print("realReturn(0.05, 0.02) =", repr(1.05 / 1.02 - 1.0))
print("realReturn(0.02, 0.02) =", repr(1.02 / 1.02 - 1.0))
rv = rhu_cents(10_000_000 / (1.02 ** 10))
print("realValue(100000 EUR, 2%, 10y) cents:", rv, "=> EUR", rv / 100)

print()
print("== Fixture B: budget 1000000 EUR, costs 8% of price ==")
price = rhu_cents(100_000_000 / 1.08)
costs = 100_000_000 - price
print("price cents:", price, "=> EUR", price / 100)
print("costs cents:", costs, "=> EUR", costs / 100)
print("round-trip budget from price:", rhu_cents(price * 1.08))

print()
print("== Aggregate canonical rounding consistency boundaries (exact Decimal) ==")
rate = Decimal("0.08")
factor = Decimal("1") + rate


def decimal_price_from_budget(budget: int) -> int:
    return int((Decimal(budget) / factor).quantize(Decimal("1"), rounding=ROUND_HALF_UP))


def decimal_budget_from_price(price: int) -> int:
    return int((Decimal(price) * factor).quantize(Decimal("1"), rounding=ROUND_HALF_UP))


def decimal_consistent(price: int, budget: int) -> bool:
    return decimal_budget_from_price(price) == budget or decimal_price_from_budget(budget) == price


boundary_values = {}
for budget in (99_999_999, 100_000_000, 100_000_001):
    reverse_price = decimal_price_from_budget(budget)
    forward_budget = decimal_budget_from_price(reverse_price)
    boundary_values[budget] = (reverse_price, forward_budget)
    print("budget", budget, "reverse price", reverse_price, "forward budget", forward_budget,
          "consistent", decimal_consistent(reverse_price, budget))
    assert decimal_consistent(reverse_price, budget)

assert boundary_values[99_999_999] == (92_592_592, 99_999_999)
assert boundary_values[100_000_000] == (92_592_593, 100_000_000)
assert boundary_values[100_000_001] == (92_592_594, 100_000_002)
assert decimal_budget_from_price(92_592_594) == 100_000_002
assert decimal_price_from_budget(100_000_001) == 92_592_594
assert decimal_consistent(92_592_594, 100_000_001)
assert not decimal_consistent(92_592_593, 100_000_001)
print("reverse-only match and neither-direction conflict references verified")

print()
print("== Aggregate forward-overflow/reverse-match envelope (exact Decimal) ==")
envelope = 9_007_199_254_740_991
envelope_price = 4_503_599_627_370_496
assert Decimal(envelope_price) * 2 == envelope + 1
assert int((Decimal(envelope) / 2).quantize(Decimal("1"), rounding=ROUND_HALF_UP)) == envelope_price
assert envelope - envelope_price == 4_503_599_627_370_495
print("price", envelope_price, "budget", envelope, "forward", envelope + 1,
      "reverse_match", True, "costs", envelope - envelope_price)
print("forward-overflow/reverse-match envelope reference verified")

print()
print("== Aggregate extreme-rate reverse-underflow boundary (exact Decimal) ==")
extreme_rate = sys.float_info.max
assert 1.0 + extreme_rate == extreme_rate
float_quotient = 1.0 / (1.0 + extreme_rate)
assert rhu_cents(float_quotient) == 0
exact_quotient = Decimal(1) / (Decimal(1) + Decimal(repr(extreme_rate)))
assert exact_quotient.quantize(Decimal("1"), rounding=ROUND_HALF_UP) == 0
print("budget 1 extreme-rate quotient rounds to zero; derived price must be rejected")
print("extreme-rate nonpositive-derived-price reference verified")
