# OpenWealth Financial Model

**Status:** M1 foundation plus local M2 Task 4 candidate; engine `0.3.1`; input schema `1`.
**Requirements baseline:** `MasterImplementationPrompt.md` and `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`.

This document describes the calculations that exist in Tasks 2–7 and the rules for
later modules. Engine `0.2.0` added the local Task 4 acquisition-source derivation
described in §8; engine `0.3.0` adds capped-payment residual/capacity evaluation in §11.
Engine `0.3.1` is a local PATCH candidate for independent-review remediation; it is not
a published release. Task 4 remediation remains in progress, and no independent
acceptance or publication is claimed. The complete monthly planning engine, persistence,
and later-milestone accounting flows do not yet exist.

## 1. Scope and engine versioning

The M1 engine covers mortgage annuity payments and schedules, investment projection,
inflation adjustment, net-wealth snapshots, and acquisition-cost derivation. Engine
`0.2.0` adds canonical itemised/dual-source acquisition derivation and `0.3.0` adds
bounded mortgage residual/capacity calculations without changing the M1 formulas.
Local candidate `0.3.1` contains PATCH remediation only; it adds no new calculation.
The PHP domain engine is deterministic, presentation-free, and independent of the database.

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
- Monetary postings call `MonetaryMath::post`, which rejects non-finite and
  out-of-envelope results before delegating to `Rounding::halfUpToCents`.
  Checked integer additions call `MonetaryMath::add`; the supported envelope is
  ±(2^53 − 1) cents. Integer differences that are bounded by construction are
  identified explicitly in §10 rather than routed through ad-hoc arithmetic.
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
5. Aggregate-rate acquisition price is rounded half-up; costs are the exact budget
   residual. The reverse budget calculation is rounded half-up. Itemised fixed-cent
   acquisition costs use checked integer addition and require no rounding.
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
when the nominal rate is zero. A positive annual rate that underflows to zero
on division by 12 uses the same limit.

Engine 0.1.1 evaluates the denominator as `-expm1(-n * log1p(r))` to avoid
cancellation. For positive rates the present value of n equal payments cannot
exceed their undiscounted sum, so the payment is bounded below by `P / n`
before rounding. This preserves half-cent ties near zero without an epsilon.
For one period the quote equals principal plus posted interest, exactly as in
settlement. For longer terms the quote is the regular payment. The last
payment may differ to reconcile all posted cents.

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

Both aggregate-rate input directions are implemented. Deriving costs as the residual
makes the forward budget identity exact even after rounding. Transaction costs are never
included in market value. Fixture B also round-trips exactly; no claim is made that
independently rounded arbitrary inputs must always round-trip without a cent difference.

Engine `0.2.0` adds the canonical `AcquisitionDerivation` service. For itemised fixed
costs `C` (the checked sum of applicable transfer tax, notary, registry, broker,
renovation, construction, contingency, and other explicit costs), it uses:

```text
budget_from_price = MonetaryMath::add(X, C)
price_from_budget = B - C                 # requires B > C; bounded by construction
price + costs = total budget              # exact integer-cent identity
```

Confirmed or estimated itemised costs, including explicit zero, are added with checked
cent arithmetic. An unknown required cost or source raises `IncompleteInputException`
and is never replaced by zero. A `not_applicable` itemised cost skips only its own
arithmetic contribution and retains its original provenance. Unused alternate-basis
fields must be `not_applicable`: unknown remains incomplete and a known value is a
conflict. Itemised dual sources are accepted only at the exact integer-cent identity; a
conflict raises `AcquisitionConflictException` and neither source is overwritten.
Checked-sum overflow raises `OverflowException`.

An applicable derivation target marked `unknown` is derived only into the separate
result; the raw snapshot remains incomplete while the derivation can be calculable.
A `not_applicable` target is inconsistent and is rejected. A known target is compared
without being overwritten. `derivedField` is non-null only when an unknown target was
actually derived; null means that no missing value was derived, not that no consistency
calculation occurred. A single authoritative source with a known consistent counterpart
therefore retains its source direction, while two known consistent sources may use
`sourceDirection=both`.

For the aggregate-rate basis, the service composes `AcquisitionCostCalculator` rather
than duplicating its formula. Two known values are consistent when either canonical
rounded direction reproduces the supplied counterpart:

```text
forward_match = totalBudgetFromPrice(price, rate) === budget
reverse_match = priceFromTotalBudget(budget, rate).priceCents === price
consistent    = forward_match || reverse_match
```

This direction-independent relation lets derived outputs be revalidated even when the
opposite rounded direction differs by one cent. For example, price `92592594` and budget
`100000001` at rate `0.08` match in reverse although the forward result is `100000002`.
This is not a universal inverse round-trip claim. The exact identity
`price + costs = budget` is always enforced. Either proven match succeeds without
requiring the other direction to complete, including when that other direction overflows.
At rate `1.0`, price `4503599627370496` and budget `9007199254740991` match in reverse
while forward multiplication exceeds the envelope by one cent. If neither direction
matches, `AcquisitionConflictException` reports the conflict; an overflow instead remains
`OverflowException` rather than being hidden or reclassified, and the forward exception is
rethrown deterministically if both directions overflow. Invalid arguments are never
swallowed. Reverse overflow is unreachable for a valid positive budget and finite
non-negative rate; extreme rates can instead underflow the reverse quotient to a
nonpositive derived price. That distinct case is rejected rather than accepted as a
zero-priced acquisition, pinned by budget `1` at `PHP_FLOAT_MAX`. Derived results record
source direction, derived field, cost basis, engine
version, and input schema version separately from the original inputs. They have no
market-value field, so acquisition/transaction costs cannot become market value.

## 9. Independent reference fixtures

`tests/fixtures/reference_values.php` contains fixtures A/B/C from prompt section 64 and
additional M1 references. They were derived independently of the PHP implementation by
`tests/fixtures/derive_reference_values.py` using IEEE-754 doubles and Python
`Decimal`/`ROUND_HALF_UP`. Python is a development-only verification tool, not a runtime
dependency.

Re-derive and compare the values with:

```bash
python3 tests/fixtures/derive_reference_values.py
python3 tests/fixtures/derive_mortgage_capacity_reference_values.py
python3 tests/fixtures/verify_annuity.py
python3 tests/fixtures/verify_mortgage_capacity.py
php bin/test tests/unit/Fixtures
```

Key references include fixture A payment `487475` cents, final payment `487433`, total
interest `73791558`, and zero final balance; fixture B price `92592593` and costs
`7407407`; fixture C real return `0.0`. Additional references cover zero interest,
residual debt, positive/negative investment returns, and inflation-adjusted value.
The separate `derive_mortgage_capacity_reference_values.py` probe independently checks
five capacity references with `Decimal`: the 12-month/month-6 residuals, early payoff,
zero-rate one-cent boundary, positive-rate one-cent boundary, and infeasible one-cent
case. `verify_mortgage_capacity.py` separately invokes the actual PHP service and compares
those five outcomes with the independent Decimal schedules. On local PHP 8.6.1 the
12-month and month-6 residual deltas were both exactly `0`; every delta is printed, the
documented 12-cent cross-runtime tolerance applies only to those floating-derived
residuals, and states/payoff metadata/capacity boundaries must match exactly.
`ReferenceFixtureTest` consumes the shared M1 file so the engine and fixtures
cannot drift silently. The tolerances in section 2 apply; exact invariants remain exact.
The same independent derivation also checks aggregate consistency at budgets
`99999999`, `100000000`, and `100000001` with exact `Decimal` arithmetic, including the
reverse-only match at price `92592594` and the neither-direction conflict at price
`92592593` for budget `100000001`.

The second Python check independently sums discounted instalments at 80 decimal
digits and compares the PHP quote and every posted field, including near-zero
rates and values on both sides of a half-cent tie.

## 10. Numerical limits and failure behaviour

- Calculators accept integer money from −9,007,199,254,740,991 to
  +9,007,199,254,740,991 cents (±(2^53 − 1)), subject to each field's sign
  restrictions. The engine requires 64-bit PHP integers. This bound preserves
  integer representation. Binary floats still approximate fractional cents,
  especially at large magnitudes. M2 must set narrower product limits.
- Invalid input amounts and non-finite float arguments raise
  `InvalidArgumentException`. A computed non-finite value, a zero inflation
  divisor or an out-of-range monetary posting raises `OverflowException`.
  Direct calls to the rounding primitive reject non-finite arguments before
  casting. No projection returns partial results after an exception.
- Growth is checked before signed contributions. Mortgage settlement is checked
  before posting. The other integer differences are bounded by construction,
  including net wealth as the difference of two non-negative totals.
- Both schedule loops retain their distinct final-payment rules. A tiny
  principal can produce zero repayment after rounding. At large rates and
  terms the denominator can round to one, leaving payment equal to interest.
  The guard in §4 rejects both on regular months. Early payoff can shorten
  the schedule.
- Monthly investment rounding explains the −5% fixture ending at 950001 cents.
  Signed withdrawals can produce negative balances. M2 must define how
  unavailable funds and deficits are reported before exposing withdrawals.
- Engine `0.2.0` itemised acquisition sums use `MonetaryMath::add` at every step.
  Unknown sources/costs are incomplete, dual-source conflicts are explicit, and
  overflow is never wrapped or silently truncated. Aggregate-rate calculations
  retain the M1 envelope and failure behavior.

## 11. Mortgage residual and capacity in 0.3.1

`MortgageCapacity::evaluateResidual()` composes `AmortizationScheduleGenerator::generateWithPayment()`.
It never calls `generate()` to force an adjusted maturity payment at a reporting date.
Regular payments remain capped; early payoff returns the actual adjusted final payment
and first zero-balance month. Positive residual states are `beyond_horizon`; payment at
or below interest returns `infeasible` with null residual rather than numeric zero.
Engine `0.3.0` introduced these calculations; the unpublished local `0.3.1` candidate
remediates fixation probes, result metadata, and self-contained evidence without adding
a successor-rate calculation.

Fixation input is limited to whole monthly posting periods, and no posting beyond
fixation is emitted. A loan repaid within fixation returns `repaid`. A positive residual
when fixation ends before the requested reporting month returns `fixation_limited` with
`assumptionRequired=true`. Successor-rate, refinancing, partial-period, and
special-repayment behavior remain M4 scope rather than an implicit Task 4 assumption.

Every residual result retains its initial principal, nominal rate, configured payment,
original fixation, exact supported engine version, and schedule entries. Public
construction recomputes canonical monthly interest and checked accounting identities.
Regular entries use exactly the configured payment, lie strictly between interest and
settlement, and leave a positive balance. A final entry equals opening balance plus
interest, clears the balance, and does not exceed the configured payment. `repaid`
requires clearance by the effective horizon; `beyond_horizon` must reach the requested
month; and `fixation_limited` must reach an original fixation shorter than that request.
Truncated or reclassified entries are rejected. Infeasibility retains the failure month,
opening balance, and canonical interest and proves `payment <= interest`; month-one
failure therefore has zero entries but still has affirmative evidence. Failure month is
not included in `evaluatedThroughMonth`, which describes posted entries only.

`largestPrincipal()` uses the checked upper bound `U = min(payment × term, policy cap,
MonetaryMath::MAX_CENTS)`. The product is guarded with integer division before multiply.
For non-negative nominal rates, posted interest and closing balances are monotonic in
opening principal, so binary search can find the largest fully repaid integer principal.
Every candidate uses the same capped `generateWithPayment()` path. In a full-term search
the next cent is also evaluated and must fail unless policy or the monetary envelope
prevents that check. Candidate negative amortisation makes only that candidate
infeasible; invalid arithmetic and work-bound overflow are not swallowed.

When `fixation < term`, capacity first evaluates a one-cent probe through fixation. If
that probe is infeasible, monotonic posted interest proves that no larger positive
principal is feasible, so the result is `infeasible` with `assumptionRequired=false`.
Otherwise, an unlowered natural bound `U = payment × term` needs no upper probe: actual
payments through fixation total at most `payment × fixation < U`, so U cannot be repaid
inside fixation and the result remains `fixation_limited`. If policy or the monetary
envelope lowers U, that upper bound is probed through fixation (reusing the one-cent
probe when `U = 1`). A repaid upper probe proves every smaller positive allowed principal
repaid by monotonicity, producing `policy_capped` or `envelope_capped` with maximum U and
no successor assumption. Policy takes deterministic precedence if both caps bind. An
unrepaid upper probe remains `fixation_limited`; no natural-bound `optimal` branch or
fabricated beyond-fixation next-cent evaluation exists.

The service retains every completed candidate evaluation in an ordered log, including
discarded binary-search candidates and duplicate evaluations. The public evidence
contract treats these as ordered candidate positions; immutable evidence may be reused
for identical deterministic steps. A `middle === 0` correction consumes no candidate;
full-term infeasibility evaluates one cent again; and fixation with `U = 1` reuses the
minimum probe. `MortgageCapacityResult` retains the complete rate, payment, term,
original fixation, policy-cap, and exact engine-version scenario. It recomputes the
guarded upper bound and replays the deterministic search, deriving the state, best/next
evaluation object identity, position count, maximum evaluated month, and assumption
metadata. Missing, extra, reordered, detached, or different-scenario evidence is rejected.
Original fixation is passed through even when it is at least the term. The next-cent
addition is checked, and `optimal` cannot be constructed at the monetary envelope. This
proves a mathematically valid schedule/search path, not distinct physical executions.

`searchIterations` counts logged candidate positions, including discarded and duplicate
positions; reused immutable evidence still counts once per position and per aggregate
work allowance. `evaluatedThroughMonth` is the maximum entry-derived month across every
logged position, including discarded candidates; it is not a claim that every candidate
reached that month, and null means no evaluation retained an entry. Caps require a repaid
proven maximum, `optimal` an actual failed next-cent evaluation, `infeasible` failed
one-cent evidence, and `fixation_limited` the retained minimum and any required upper
probe without a maximum/next-cent claim.

The default configured horizon is 600 months with at most 64 candidates. The absolute
month cap is `floor(1_000_000 / (64 × 2)) = 7_812`: requested month, capacity term, and
configured maximum term are each independently capped at that value. Separately, retained
entries plus a failure marker may not exceed the effective horizon
`min(requested month, original fixation)`. Original fixation is preserved as metadata and
may be longer, but it neither raises the direct requested/term caps nor increases work.
Candidate count is checked before iteration, and aggregate retained entries plus failure
markers are checked before replay. The 1,000,000 limit covers canonical
interest/posting calculations for **both generation and verification** (the factor two),
including failure interest once in each pass. Identity checks, comparisons, and replay
arithmetic are additional constant-factor work and are not included in that exact operation
count. Configured service bounds use division guards rather than overflowing products.

Reference checks include zero-rate capacity `9999999` with next-cent residual `1`,
positive-rate capacity `9901` with next cent `9902` and residual `1`, early payoff month
`2`/final payment `40000`, and the 12-month residual `88436194` cents. The automated
PHP/Decimal comparison recorded exact delta `0` on local PHP 8.6.1; the section-2
tolerance remains for other runtimes.

## 12. Canonical snapshot JSON boundary

Canonical Domain PHP arrays retain strict field types. The outer
`OpenWealth\Infrastructure\Input\JsonSnapshotCodec` handles JSON without relaxing those
Domain contracts: on decode, an integer JSON token is converted to float only for a field
whose `InputSchema` rule declares `float`. Integer scalars and integer-cent money fields
remain strict, and semantic validation stays in `InputSnapshotValidator`. Unknown keys
and malformed values are not silently discarded. The default decode bound is 65,536
bytes and the decode/encode depth bound is 32; malformed, excessive, deep, non-object,
and unencodable inputs fail with technical exceptions that do not include the payload.

Encoding uses `JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION`, so integral floats such
as `0.0`, `1.0`, and `500.0` remain floats on a round-trip instead of becoming JSON
integer tokens. Integration tests exercise real PHP JSON encoding/decoding, canonical
`InputSnapshot` restoration, and aggregate validation with integral and non-integral
values. They pin exact per-fragment replacement counts, accepted `MonetaryMath::MAX_CENTS`
round-trip, next-integer `out_of_range`, above-PHP-integer and float-token `invalid_type`,
and malformed-locale strings without numeric relaxation. Shared ISO-date validation
rejects null bytes before parsing: aggregate validation returns the field-specific
`invalid_date` issue and direct restoration throws `InvalidArgumentException`, never an
uncaught `ValueError` or payload disclosure. These are local CLI tests, not evidence for
Apache, a production SAPI, ALL-INKL, or independent external verification.
