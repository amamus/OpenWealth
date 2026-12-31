# OpenWealth Financial Model

**Status:** Milestone 1 foundation; engine `0.1.0`; input schema `1`.
**Requirements baseline:** `MasterImplementationPrompt.md` and `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`.

This document describes the calculations that exist in Tasks 2–7 and the rules for
later modules. It does not claim that the complete monthly planning engine, persistence,
or later-milestone accounting flows already exist.

## 1. Scope and engine versioning

The M1 engine covers mortgage annuity payments and schedules, investment projection,
inflation adjustment, net-wealth snapshots, and acquisition-cost derivation. The PHP
domain engine is deterministic, presentation-free, and independent of the database.

`EngineVersion::VERSION` follows semantic versioning independently of the application:

- bump **MAJOR** for breaking model changes;
- bump **MINOR** for new calculations;
- bump **PATCH** for bug fixes that change results.

Every saved result must record the engine version (together with the input schema and
application/rule versions when those exist). Persistence arrives in M3; no save format
is claimed in M1. Originally saved results and results recalculated with a current
engine must always be labelled distinctly; historical output must never be silently
presented as the original calculation (§56).

## 2. Money, precision, and test tolerances

- Monetary public boundaries use integer cents (`int`), never formatted strings.
- Calculation internals use IEEE-754 doubles (approximately 15 significant decimal
  digits). Binary floating-point is not exact decimal arithmetic.
- Every monetary rounding operation goes through
  `Rounding::halfUpToCents`: half-up to integer cents, with halves away from zero.
- Cross-language point values normally use absolute tolerances of 1–2 cents because
  `pow()` may differ by one ulp. The specified 12-month residual check allows 12 cents;
  the pre-existing aggregate full-schedule interest check allows 100 cents for
  accumulated drift. These exceptions are explicit in the tests.
- Accounting identities and invariants use exact integer assertions: principal sums,
  final zero balances, price + costs = budget, net-wealth identity, and fixture C's
  exact zero real return. Intermediate float checks use documented float tolerances.

## 3. Rounding checkpoints

1. Mortgage interest is rounded half-up to cents every month. Annuity and zero-interest
   payments are rounded when calculated. The adjusted final payment is the integer
   balance plus already-rounded integer interest, so it needs no second rounding.
2. Investment growth is rounded half-up to cents monthly after growth and before the
   end-of-month contribution is added.
3. Final mortgage payments are capped at balance + interest and clear the balance exactly.
4. Payout and sale-proceeds checkpoints must use the same canonical rounding primitive
   when those flows are introduced; they are not implemented in M1.
5. Acquisition price is rounded half-up; costs are the exact budget residual. The
   reverse budget calculation is rounded half-up.
6. Inflation-adjusted monetary values are rounded half-up to cents. Real return remains
   an unrounded float. Integer net-wealth addition/subtraction needs no rounding.

## 4. Mortgage annuity and amortisation

For principal `P` in cents, contractual **nominal** annual rate `a`, monthly rate
`r = a / 12`, and `n` monthly payments:

```text
payment = P * r / (1 - (1 + r)^(-n))
```

The nominal contractual rate is never replaced by an effective annual rate. A separate
zero-interest path calculates `payment = P / n`; `AnnuityCalculator` exposes that path
through `monthlyPaymentZeroInterestCents()`, while the schedule generator selects it
when the nominal rate is zero.

For each regular month, with opening balance `B`:

```text
interest          = halfUpToCents(B * r)
principal_part    = payment - interest
remaining_balance = B - principal_part
```

The final payment is adjusted to `B + interest`, with principal part `B` and remaining
balance zero. `generate()` stops at the requested final month or earlier when the rounded
payment can clear the balance; early payoff therefore returns fewer entries. Callers must
not assume the requested count is always returned.

`generateWithPayment()` accepts an existing integer-cent payment and returns entries up
to the selected month or early payoff. The last entry's remaining balance is the residual
debt. It checks for negative amortisation before its early-payoff branch and throws
`NegativeAmortizationException` when payment <= interest. `generate()` makes its
final-payment decision first; on non-final branches, payment <= interest throws the same
exception. This ordering difference is deliberate and is documented in the
`AmortizationScheduleGenerator` class docblock with an explicit guard-ordering warning;
Task 9 (R3) retained the duplication rather than extracting a shared helper (see §10).
Negative remaining balances are not allowed.

## 5. Investment compounding

The annual return is an **effective** annual assumption. Its monthly conversion is:

```text
monthly_return = (1 + annual_return)^(1/12) - 1
```

Contributions post at month end. For opening balance `B` and contribution `C`:

```text
new_balance = halfUpToCents(B * (1 + monthly_return)) + C
```

Thus a month-1 contribution earns no month-1 growth. Negative returns above -100% are
supported; returns at or below -100% are rejected. Negative contributions represent
withdrawals in the model, with full withdrawal workflows arriving in M2. Returns are
assumptions, not guarantees.

## 6. Inflation adjustment

```text
real_return = (1 + nominal_return) / (1 + inflation) - 1
real_value  = nominal_value / (1 + inflation)^years
```

`realValueCents()` applies canonical half-up rounding to the monetary result. Nominal
return and inflation must be greater than -100%; years must be non-negative.

## 7. Net wealth and accounting invariants

```text
net_wealth = total_assets - total_liabilities
```

`BalanceSheet` implements this identity for integer-cent snapshots. The master design
section 5.5 invariant set has the following actual status:

| Invariant | Current verification status |
|---|---|
| 1. Net wealth = assets - liabilities at every month | Snapshot identity tested in M1; every-month full simulation arrives with later engine milestones. |
| 2. Sale at market value without taxes/costs does not change net wealth | Simplified balance-sheet transformation tested in M1; complete property-sale flows arrive in M2/M6. |
| 3. Mortgage principal reduces liabilities and is never counted twice as wealth | Schedule principal/balance reconciliation tested in M1; full balance-sheet posting arrives in M2–M4. |
| 4. Pension capital transferred to property equity is not double-counted | Planned and testable in M5. |
| 5. Bauspar savings used to settle the advance loan leave available savings | Planned and testable in M4. |
| 6. Acquisition/selling costs reduce net wealth; costs are not market value | Acquisition price/cost separation tested in M1; full wealth postings and selling costs arrive in M2/M6. |
| 7. Debt settlement reduces cash and liabilities equally | Planned and testable in M2–M4. |

## 8. Acquisition costs

For total budget `B`, purchase price `X`, and cost rate `c` where costs are `c * X`:

```text
price = halfUpToCents(B / (1 + c))
costs = B - price                 # exact residual; price + costs = B
budget_from_price = halfUpToCents(X * (1 + c))
```

Both input directions are implemented. Deriving costs as the residual makes the forward
budget identity exact even after rounding. Transaction costs are never included in
market value. Fixture B also round-trips exactly; no claim is made that independently
rounded arbitrary inputs must always round-trip without a cent difference.

## 9. Independent reference fixtures

`tests/fixtures/reference_values.php` contains fixtures A/B/C from prompt section 64 and
additional M1 references. They were derived independently of the PHP implementation by
`tests/fixtures/derive_reference_values.py` using IEEE-754 doubles and Python
`Decimal`/`ROUND_HALF_UP`. Python is a development-only verification tool, not a runtime
dependency.

Re-derive and compare the values with:

```bash
python3 tests/fixtures/derive_reference_values.py
php bin/test tests/unit/Fixtures
```

Key references include fixture A payment `487475` cents, final payment `487433`, total
interest `73791558`, and zero final balance; fixture B price `92592593` and costs
`7407407`; fixture C real return `0.0`. Additional references cover zero interest,
residual debt, positive/negative investment returns, and inflation-adjusted value.
`ReferenceFixtureTest` consumes the shared file so the engine and fixtures cannot drift
silently. The tolerances in section 2 apply; exact invariants remain exact.

## 10. Known limitations and hardening decisions

- M1 is not the complete monthly cash-flow simulation; household, property, pension,
  tax, scenario, and later accounting flows remain assigned to M2–M6.
- Non-finite float inputs (`NAN`, `INF`, `-INF`) are rejected by a unified contract
  (Task 9, R1): every class with float inputs — `AnnuityCalculator`,
  `AmortizationScheduleGenerator`, `InvestmentProjector`, `InflationAdjuster`,
  `AcquisitionCostCalculator` — guards every float parameter with `is_finite()` at the
  top of validation and throws `InvalidArgumentException` before any calculation.
  `BalanceSheet` takes integers only and has no float exposure. `projectMonthly()`
  inherits the guard via its `monthlyRate()` call. This matters because NAN comparisons
  are false: before the guards, the existing range checks passed NAN/INF silently and
  produced wrong results (a NAN `costRate` yielded a silent `priceCents` of 0; a NAN
  schedule rate produced a `NegativeAmortizationException` or a silent zero-interest
  schedule). `-INF` was already rejected by the pre-existing range guards; the new
  guards close the NAN/INF holes and make the contract explicit and uniform.
- The `generate()` negative-amortisation guard is reachable and load-bearing, not dead
  code. **Scope of the "never less than" claim:** it holds within the documented
  precision domain — amounts within the double exact-integer range (~2^53 cents, per
  §2's ~15-significant-digit precision); measured on PHP 8.6, a 576-combination sweep
  over in-domain principals (≤ 2^53 cents), rates 0–6.0 and terms 1–10000 found 0
  payment < interest cases (205 guard throws, all payment == interest). It is not
  claimed in the ≥2^63-cent int-cast wrap regime, which lies outside the documented
  domain: there `Rounding::halfUpToCents`'s `(int)` cast wraps with a PHP warning
  (measured: `halfUpToCents(2^63)` gives `PHP_INT_MIN`); at `P = PHP_INT_MAX, n = 1`
  the derived payment wraps below interest while the final-payment branch
  (`month === numberOfPayments`) pre-empts the guard (observed outcome: int-overflow
  `TypeError`), and a 288-combination `n ≥ 2` sweep over near-max principals
  (6 principals ≥ 9e18 cents × 6 rates × 8 terms) found zero payment < interest
  cases — but other wrap-regime inputs (e.g. `P = 2^62, a = 72, n ≥ 3`) do yield
  wrapped payment < interest guard throws, so wrap-regime behavior is undocumented and
  no claim is made there. Within the domain, equality is reachable via (at least)
  these measured mechanisms: (a) for tiny principals, half-up cent rounding
  collapses the derived payment to the same cent value as the rounded interest
  (measured on committed code: `generate(1, 0.0, 3)`, `generate(2, 0.0, 5)`,
  `generate(1, 0.05, 336)` and `generate(100, 0.072, 116)` all throw
  `NegativeAmortizationException` from this guard); (b) when `(1+r)^-n` is at or below
  2^-54 (≈ 5.55e-17 — half of the 2^-53 gap below 1.0; measured on PHP 8.6:
  `p ≤ 2^-54` gives denominator === `1.0`, `p` in (2^-54, 2^-53] gives
  1 − 2^-53) or underflows to 0.0, the denominator `1 - (1+r)^-n` rounds to
  exactly `1.0` and the payment equals the interest at any principal size (measured:
  `generate(100, 6.0, 100)`, `generate(100000000, 0.72, 1000)` and
  `generate(90000000, 6.0, 360)` all throw from this guard). Equality is also reachable
  in a transition band at non-tiny principals where the denominator is 1 − 2^-53 (not
  1.0) and the unrounded payment sits slightly above the unrounded interest, yet both
  collapse to the same cent value (measured: `generate(10000, 0.6, 760)` throws
  `NegativeAmortizationException` "Payment 500 does not cover interest 500 in month 1";
  denominator 0.99999999999999989, unrounded payment 500.0 vs unrounded interest
  499.99999999999994, both rounding to 500). Deleting the guard would
  allow silent zero-principal or zero-repayment entries, which the product spec
  forbids. The branch ordering around it is pinned: the final-payment branch
  (including the `month === numberOfPayments` disjunct) stays before the guard — see
  the `AmortizationScheduleGenerator` class docblock.
- `generate()` and `generateWithPayment()` intentionally retain separate posting loops
  (Task 9, R3 decision: document, do not extract). Their branch ordering differs; a
  shared stepping helper would need an ordering flag that hides the difference inside
  a boolean. The class docblock carries an explicit guard-ordering warning, and the
  pre-existing test suite is the behavior net for any future refactor.
- Extremely small positive nominal rates degrade through float cancellation in the
  annuity denominator `1 - (1 + r)^(-n)` with `r = a/12` (measured on PHP 8.6 IEEE-754
  doubles with principal `P = 90000000` cents (EUR 900,000) and term `n = 336`
  months): the rounded payment's relative deviation from the zero-rate limit `P/n`
  reaches 7.984e-4 at `a = 1e-12`, 1.237e-2 at `1e-13`, and 6.175e-2 at `1e-14`
  (unrounded payment: 7.999e-4 / 1.237e-2 / 6.175e-2); at or below
  `a ≈ 1.33e-15` nominal, `1 + r` rounds to exactly `1.0` and the denominator cancels
  to exactly `0.0`, so the payment formula's division by zero throws
  `DivisionByZeroError` (verified on PHP 8.6; it is not an `InvalidArgumentException`).
  All of these rates are far
  outside any realistic domain (`1.33e-15` nominal ≈ `1.3e-13` percent per year). No
  minimum-rate guard exists and none is claimed.
- Early payoff can return fewer entries than requested; the Task 9 characterization
  test pins `generate(3, 0.0, 5)` to exactly 3 entries, proving the early-payoff
  disjunct fires before `month === numberOfPayments`. The -5% investment reference is
  `950001` cents rather than the unrounded identity target `950000`, a documented
  +1-cent monthly-rounding drift. Cross-language `pow()` differences are handled only
  by the stated test tolerances, not by claiming bit-identical arithmetic.
