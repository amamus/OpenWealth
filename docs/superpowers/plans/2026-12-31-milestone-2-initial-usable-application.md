# Milestone 2 — Initial Usable Application Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Tasks are
> checkbox-tracked and must be executed with strict TDD in an isolated worktree.
> D-M2.1–D-M2.5 were confirmed by the product owner at `2026-12-31T23:47:28.988Z`;
> evidence is recorded in `docs/execution-ledger.md` and ADR-0008. Checkbox state
> changes only with actual implementation and verification evidence.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Deliver a coherent, anonymous, bilingual OpenWealth web application with
HTTP routing, canonical household/property/investment inputs, an integrated monthly
simulation built on the M1 financial primitives, and interactive comparison of at
least three scenarios. No planning database is introduced in M2.

**Architecture:** Modular monolith. `public/index.php` dispatches through `src/Http`
to application controllers; controllers validate canonical input and call pure
`src/Domain` services; server-rendered `templates/` and external `translations/`
provide presentation. PHP sessions hold only anonymous working state until M3.
The PHP engine is authoritative; browser JavaScript is limited to previews and
must use shared reference fixtures for any duplicated formula.

**Tech Stack:** PHP >= 8.3 syntax floor, zero dependencies, no Composer/PHPUnit,
server-rendered PHP, local vanilla CSS/JavaScript, SVG charts, `intl` when available
with a documented pure-PHP fallback. Local verification uses `/opt/homebrew/bin/php`.

**Spec:** `MasterImplementationPrompt.md` §6–§15, §32–§36, §46, §53, §58–§63;
`docs/superpowers/specs/2026-12-31-openwealth-master-design.md` §3–§6, §10–§11, §15.

**Entry conditions:** Stop until the 0.1.1 remediation (0254513 or a verified
equivalent) is integrated and the master plan P01 checks pass on the integrated
SHA. There is no 0.1.0 exception. Confirm D-M2.1–5 and the privacy decision
below with the owner. Align AGENTS.md and FINANCIAL_MODEL.md on checked postings
through MonetaryMath::post, canonical Rounding::halfUpToCents and checked sums
through MonetaryMath::add. Keep the integer-cent envelope ±(2^53 − 1).

## Confirmed planning baselines (owner evidence: `2026-12-31T23:47:28.988Z`)

| ID | Decision | M2 planning baseline |
|----|----------|----------------------|
| D-M2.1 | §72 places a monthly simulation engine in M1, while M1 delivered primitives | M2 implements the integrated §32 household simulation on those primitives; record the scope reconciliation in traceability. |
| D-M2.2 | Posting and transfer accounting | Recurring income, expenses, and contributions post at month end; scheduled events post on their financially relevant date; every transfer has a dated source and destination reference so balances cannot be counted twice. |
| D-M2.3 | Interaction modes | Quick and Expert modes ship in M2; the adaptive Guided questionnaire is implemented in M7 (§43). All modes use the same canonical snapshot and mode switches preserve input. |
| D-M2.4 | Anonymous working state | Owner-confirmed exception for short-lived private PHP session files only, outside `public/`, with strict cookie-only sessions, Secure/HttpOnly/SameSite cookies, idle+absolute expiry, bounded cleanup and cross-client isolation. No durable unsaved planning records, MariaDB, backups, logs, URLs, browser storage or other copies. Explicit save arrives in M3. |
| D-M2.5 | Residual debt, early payoff, and shortfalls | Report the actual closing balance at the requested date. Adjust only at contractual maturity or actual payoff; model early payoff as an explicit event; show any funding gap and mark the scenario infeasible rather than silently creating negative contributions or unapproved borrowing. |

## Global constraints

- Every PHP file has `declare(strict_types=1);`; namespaces follow `AGENTS.md`.
- Money is integer cents at public boundaries. Use only the canonical rounding and
  checked-arithmetic API selected at entry; never silently overflow or round through
  ad-hoc `round()` calls.
- Domain classes contain no HTTP, database, session, or user-facing text. Engine
  loops contain no database queries. Calculation behaviour changes require an
  `EngineVersion::VERSION` bump and `FINANCIAL_MODEL.md` update.
- Unknown, estimated, confirmed, and not-applicable inputs remain distinct. Unknown
  values are never silently replaced by zero when material.
- Every state-changing route requires CSRF validation; output is context-encoded;
  private responses send `Cache-Control: no-store`; production errors expose no
  stack traces, SQL, paths, secrets, or financial snapshots.
- German `de-DE` and English `en-GB` dictionaries cover all new UI, validation,
  errors, charts, and notices. Language and mode switches preserve the canonical input.
- Each task follows RED → GREEN → full-suite verification and receives a small commit
  ending with `Generated by Mistral Vibe.` and
  `Co-Authored-By: Mistral Vibe <vibe@mistral.ai>`.

## Task dependency graph

Keep task IDs stable. Execute 1 → 2 → 4 → 8 → 3 → 5 → 6 → 7 → 9.
Task 1 owns session startup. Task 8 adds snapshot storage after validation.
Finish each task's checks before starting its consumer.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/integration/Http/SessionBoundaryTest.php` |
| 2 | `php bin/test tests/unit/Infrastructure/I18n/NumberParserTest.php` |
| 3 | `php bin/test tests/unit/Http/ViewRendererTest.php` |
| 4 | `php bin/test tests/unit/Domain/Model/InputSnapshotTest.php` |
| 5 | `php bin/test tests/unit/Domain/Finance/Simulation/MonthlySimulationTest.php` |
| 6 | `php bin/test tests/unit/Domain/Scenario/ScenarioComparisonTest.php` |
| 7 | `php bin/test tests/integration/Application/DashboardControllerTest.php` |
| 8 | `php bin/test tests/integration/Http/WorkingStateTest.php` |

Use the master plan's RED/GREEN procedure for each named case below. Paths
under tests are single runner targets. Split Tasks 4, 5 and 7 by the listed
behaviours and commit each verified slice independently.

### Task 1: HTTP kernel and security baseline

**Files:**
- Create `public/index.php`, `public/.htaccess`, `config/app.php`,
  `src/bootstrap.php`.
- Create `src/Http/Router.php`, `Request.php`, `Response.php`,
  `Middleware/SecurityHeadersMiddleware.php`,
  `Middleware/CsrfMiddleware.php`, `Middleware/RequestLimitMiddleware.php`,
  and `src/Http/NotFoundHandler.php`.
- Create `src/Application/Controller/ErrorController.php` and error templates.
- Create `tests/unit/Http/` and `tests/integration/Http/` tests.

**Behavior and interfaces:**
- `Router` maps explicit method/path pairs to controllers; unknown routes return 404
  and unsupported methods return 405 without dispatching a controller.
- `Request` exposes validated method, path, query, headers, and a bounded body;
  `Response` centralises status, headers, and encoded body emission.
- Security middleware adds CSP, `Referrer-Policy`, `X-Content-Type-Options`,
  frame-ancestors, and HTTPS enforcement appropriate to the environment.
- CSRF tokens are session-bound and required for every non-GET state-changing route.
- Request-body and nesting limits reject excessive input before controller work.

- [ ] First test `tests/integration/Http/SessionBoundaryTest.php` against
  the actual save handler. In `src/Infrastructure/Session/SessionConfig.php`
  and `src/Http/Middleware/SessionMiddleware.php`, initialise strict cookie-only
  sessions before CSRF, enforce Secure/HttpOnly/SameSite, idle and absolute
  expiry, private storage outside web root, bounded cleanup and fail closed
  on unsafe configuration. Run the tests through two isolated cookie jars.
- [ ] Test `tests/integration/Http/WorkloadLimitTest.php` before implementing
  `src/Http/Middleware/WorkloadLimitMiddleware.php`. Set numeric limits in
  `config/app.php` before enabling routes. Bound amounts, rates, dates, terms,
  event/item counts, scenario count and total scenario × month × item work.
  Compute bounds by checked arithmetic before allocation. Require bounded
  shared, atomic client and global request counters outside public/ with
  expiry and a capacity ceiling until M3 replaces the backend. No raw IP logs.
  Test below/at/above limits, parallel requests and forged forwarding headers.
  Expect 413 for body size, 422 for invalid calculations, 429 with Retry-After
  for throttling, 503 for capacity and zero engine calls on early rejection.
- [ ] Write router, response, header, CSRF, and body-limit tests first; confirm the
  expected class/method failures.
- [ ] Implement the minimal kernel and front controller; keep all route text in
  translation dictionaries rather than Domain/Infrastructure classes.
- [ ] Verify rejection of missing/invalid CSRF tokens, oversized bodies, unknown
  routes, and production error disclosure.
- [ ] Run `php bin/test tests/unit/Http`, then `php bin/test tests/integration/Http`, then `php bin/test`.

**Acceptance evidence:** focused and full suites exit 0; HTTP tests demonstrate
security headers, CSRF rejection, bounded requests, and safe error responses.

### Task 2: Internationalisation and locale-aware numbers

**Files:**
- Create `src/Infrastructure/I18n/Translator.php`, `LocaleNegotiator.php`,
  `NumberParser.php`, and `NumberFormatter.php`.
- Create `translations/de/` and `translations/en/` dictionaries for navigation,
  labels, validation, errors, help, security, and privacy text.
- Create `tests/unit/Infrastructure/I18n/` tests.

**Behavior and interfaces:**
- `Translator` loads external dictionaries, supports `de-DE` and `en-GB`, and fails
  loudly in development for a missing key rather than displaying raw key names in
  production.
- `NumberParser` accepts locale-correct decimal/group separators and rejects ambiguous
  or non-finite values; `NumberFormatter` formats cents without floats at boundaries.
- Locale selection is explicit and persistent in the anonymous working state; the
  general financial engine remains currency-independent and performs no FX conversion.

- [ ] Add failing tests for both locales, missing keys, valid/invalid separators,
  negative values, and currency formatting.
- [ ] Implement dictionaries and services; translate every string introduced by Task 1.
- [ ] Run focused i18n tests and the full suite.

**Acceptance evidence:** both locales render equivalent flows; parsing/formatting
tests pass; no user-facing string is hardcoded in Domain or Infrastructure classes.

### Task 3: Accessible presentation foundation

**Files:**
- Create `templates/layout.php`, `templates/partials/`, `public/assets/app.css`,
  `public/assets/app.js`, and local theme assets.
- Create `src/Http/ViewRenderer.php` and presentation smoke tests.

**Behavior and interfaces:**
- Mobile-first, responsive layout with light/dark themes, visible keyboard focus,
  labelled controls, and no third-party runtime assets.
- Every slider has an exact numerical input; charts have tabular alternatives and do
  not rely on colour alone.
- JavaScript provides interaction/previews only; authoritative results come from PHP.

- [ ] Add rendering tests for escaping, locale switching, labels, and chart table
  alternatives before implementing templates.
- [ ] Build the base layout and local assets; remove inert controls and decorative
  content prohibited by §7.
- [ ] Run focused tests, `php bin/test`, and a keyboard/mobile manual checklist;
  record manual evidence separately from automated results.

**Acceptance evidence:** escaped server-rendered pages, responsive layout checks,
keyboard operability, local-only assets, and accessible chart alternatives are recorded.

### Task 4: Canonical input model and validation

**Files:**
- Extend `src/Domain/Model/` with `InputSnapshot.php`, `Provenance.php`,
  `ValidationResult.php`, and schema-versioned validation support.
- Create `src/Domain/Household/Household.php`, `IncomeSource.php`,
  `ScheduledEvent.php`, `Asset.php`, and `Liability.php`.
- Create `src/Domain/Property/Property.php`, `Acquisition.php`, and related value
  objects; create `src/Domain/Investment/Portfolio.php` and contribution/withdrawal
  value objects.
- Create corresponding `tests/unit/Domain/` tests.

**Behavior and interfaces:**
- One versioned snapshot represents household members/ages/retirement ages, anonymous
  income sources and recognition factors, expenses, assets/liabilities, housing,
  multiple properties and mortgages, acquisition costs, and multiple portfolios.
- Validation returns field-specific technical error codes for translation at the
  application boundary; it never silently converts unknown values to zero.
- Acquisition price and total budget derive from explicit costs; transaction costs
  never become market value. Estimated market value and an achievable sale offer are
  separate inputs.

- [ ] Split validation into household/provenance, property/debt and portfolio
  tests in `tests/unit/Domain/Model/InputSnapshotTest.php`. Include missing
  versus zero, malformed locale amounts and supported monetary boundaries.
- [ ] In `tests/unit/Domain/Finance/Mortgage/MortgageCapacityTest.php` test
  zero interest, early payoff, payment ≤ interest, and a one-cent capacity
  boundary before implementing `src/Domain/Finance/Mortgage/MortgageCapacity.php`.
  Use generateWithPayment for dated residuals and first payoff month. Search
  bounded integer principals for the largest fully repaid by the capped
  payments in term, verifying the next cent fails unless capped by policy.
  Never force a balloon at a reporting date. For €900,000 at 4.8% with
  €4,874.75 payments expect €884,361.94 after 12 months. Return explicit
  infeasible or beyond-horizon states. Stop at fixation unless a successor
  rate or explicit scenario assumption exists.
- [ ] Write validation and provenance tests for every required input group, including
  multiple properties/portfolios and unknown restricted assets.
- [ ] Implement immutable/value-object inputs and validator; keep persistence and HTTP
  concerns outside Domain.
- [ ] Run focused Domain tests and the full suite.

**Acceptance evidence:** canonical snapshot round-trips without data loss; validation
covers §10–§15; provenance and derivation tests pass.

### Task 5: Integrated deterministic monthly simulation

**Files:**
- Create `src/Domain/Finance/Simulation/MonthlySimulation.php`,
  `SimulationInput.php`, `SimulationResult.php`, `MonthlyEntry.php`,
  `EventProcessor.php`, `SurplusAllocator.php`, and technical exception types.
- Create `tests/fixtures/derive_simulation_reference_values.py` and committed PHP reference values.
- Create `tests/unit/Domain/Finance/Simulation/` tests.

**Behavior and interfaces:**
- `MonthlySimulation::run(SimulationInput $input): SimulationResult` supports 1–50
  years and returns monthly income, expenses, housing/rental flows, configured taxes,
  mortgage interest/principal/balances, disbursements, special repayments, pension and
  investment flows, cash, property values, assets, liabilities, net wealth, and real
  net wealth.
- Compose M1 annuity/amortisation, investment, inflation, balance-sheet, and
  acquisition services; do not duplicate their formulas in the simulation.
- Apply D-M2.2 posting rules and D-M2.5 shortfall behavior. Surplus allocation supports
  cash, fixed investment, minimum reserve, mortgage acceleration, expensive-debt
  priority, and mixed strategies; freed mortgage cash follows the selected strategy.
- Assert net-wealth and transaction invariants on every result. A property sale converts
  asset to cash; debt settlement reduces cash and liabilities equally; principal
  repayment is never also counted as wealth creation.

**Posting contract for D-M2.2 (owner-confirmed `2026-12-31T23:47:28.988Z`)**

1. Copy the same dated opening balance sheet into every scenario before
   scenario-specific transactions. Reconcile each account to its prior close.
2. Process effective dates chronologically. Record opening balances and accrue
   contractual interest and investment growth on eligible opening amounts
   before end-of-period payments or contributions. Use M1 posting checkpoints.
   Require explicit contract rules for partial periods. Reject unsupported
   proration instead of inventing interest or charging twice.
3. On the same date, apply income and confirmed disbursements, then obligations
   (including interest, principal, fees and taxes), then discretionary surplus.
   Group dependent sale, payoff, refinancing and equity transfers atomically.
   Use stable event IDs for ties. Reject duplicate IDs and ambiguous ordering.
4. Each transfer records ID, effective date, source, destination and cents.
   Moving €100 from cash to an owned reserve changes wealth by €0. Paying a
   €60 repair from it reduces wealth by €60 and leaves €40. Distinguish
   non-owned fees. Keep recoverable rental costs and reimbursements separate.
5. Apply signed withdrawals only against available balances. Report unmet
   amounts and infeasibility before any unapproved borrowing. Reconcile cash,
   restricted balances, debt and net wealth monthly, then calculate real values.

- [ ] Before any Task 5 production code, derive ordinary, zero-rate, sale,
  refinancing-event, surplus and infeasible cases using Python Decimal.
  Commit expected values in `tests/fixtures/simulation_reference_values.php`.

**Task 5 slices** under `src/Domain/Finance/Simulation/` with tests under
`tests/unit/Domain/Finance/Simulation/`, in order

- [ ] `EventProcessorTest.php` → `EventProcessor.php` and `Transfer.php`.
  Verify common opening state, ordered postings and reserve example above.
- [ ] `PortfolioFlowTest.php` → `PortfolioFlow.php`. Test effective annual
  growth, fees, contribution growth/pauses, withdrawals, negative returns
  and reinvestment. Keep mortgage nominal rates separate.
- [ ] `TaxFlowTest.php` → `TaxFlow.php`. Accept dated manual §35 assumptions
  for rental, depreciation, financing deductions, acquisition, sale and
  investments. M5 adds pension channels. Expose pre-tax/incomplete when
  unknown. Keep sourced jurisdiction-specific rules outside core accounting.
- [ ] `SurplusAllocatorTest.php` → `SurplusAllocator.php`. Pin priority,
  reserve floor, freed instalments and shortfall amounts.
- [ ] `MonthlySimulationTest.php` → `MonthlySimulation.php`. Compare every
  account and flow to 80-digit Decimal fixtures from
  `tests/fixtures/derive_simulation_reference_values.py`, including a combined
  sale, reserve repair, refinance and contribution month. Require exact posted
  cents, 12/600-month boundaries and rejection of over-budget work. M4 and M5
  implement their event adapters before claiming product-specific coverage.
- [ ] Re-run the independent Python schedules for ordinary, zero-rate, sale,
  refinancing-event, surplus and infeasible cases.
- [ ] Write failing tests for monthly flows, event dates, horizon boundaries, invariants,
  and shortfall flagging; verify the expected failure reason.
- [ ] Implement the minimal simulation and allocation services with no I/O or DB calls.
- [ ] Run focused tests, independent fixture derivation, and `php bin/test`.

**Acceptance evidence:** independent fixtures match within documented cent/float
tolerances; all invariants pass; infeasible scenarios expose a gap and are never
silently funded; engine version and financial documentation are updated if behavior changes.

### Task 6: Scenario model and comparison

**Files:**
- Create `src/Domain/Scenario/Scenario.php`, `ScenarioSet.php`,
  `ScenarioComparison.php`, and `ScenarioTemplateCatalog.php`.
- Create `tests/unit/Domain/Scenario/` tests.

**Behavior and interfaces:**
- Scenarios support create, rename, duplicate, delete, independent editing, shared
  assumptions, per-scenario overrides, and derived results kept distinct from inputs.
- Comparison evaluates at least three scenarios simultaneously and exposes monthly,
  annual, and cumulative nominal/real results plus infeasibility flags.
- Implement A–E and J. Mark F and I unavailable until M4 collateral and offer assignment, G and H until M5. Test direct requests cannot bypass eligibility.

- [ ] Write failing tests for CRUD, duplication isolation, override precedence,
  three-scenario comparison, and template applicability.
- [ ] Implement scenario services and comparison DTOs without presentation text.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** scenario operations and comparison tests pass; shared versus
override data is unambiguous; deferred template dependencies are explicitly linked.

### Task 7: Application controllers and bilingual UI modules

**Files:**
- Create controllers under `src/Application/Controller/` for Dashboard, Household,
  Assets, RealEstate, Financing, Investments, and Scenarios.
- Create corresponding `templates/` pages, form partials, SVG/chart partials, and
  translation keys; add `public/assets/` behavior only where needed.
- Create `tests/integration/Application/` and template tests.

**Behavior and interfaces:**
- Controllers accept validated canonical input, call Domain services, and select
  templates; they contain no financial formulas.
- Dashboard shows §46 income, housing, expenses, contributions, free cash flow,
  assets/liquidity/restricted assets, property equity, debt, net wealth, and retirement
  expectations where M2 inputs exist.
- Financing UI exposes payment/term/loan-amount/residual-debt calculations using M1
  services; investment UI exposes multiple portfolios and assumption-labelled returns.
- Scenario pages provide accessible comparison tables and charts, clearly identifying
  unfunded scenarios and using simulation-qualified language.

- [ ] Work one module at a time in the order listed above. For each module X
  use `src/Application/Controller/XController.php`, `templates/X/index.php`
  and `tests/integration/Application/XControllerTest.php` substituting the
  listed name. Test valid POST, invalid input, CSRF, escaped output, both
  locales and state preservation before connecting the next module.
- [ ] Write controller/template tests for validation errors, escaping, locale switching,
  mode switching, and calculation dispatch before implementing each module.
- [ ] Implement modules incrementally, keeping Quick and Expert on the same snapshot.
- [ ] Run focused integration tests and the full suite after each module.

**Acceptance evidence:** all M2 modules are reachable through explicit routes; bilingual
forms preserve data; calculations match Domain results; no controller contains formulas.

### Task 8: Anonymous PHP-session working state

**Files:**
- Create `src/Infrastructure/Session/WorkingStateStore.php`,
  using the session middleware from Task 1.
- Create `tests/integration/Http/WorkingStateTest.php`. Reuse Task 1 session configuration.

**Behavior and interfaces:**
- Store only the current anonymous canonical snapshot, locale, mode, and CSRF state in
  the native PHP session; use strict mode and secure HttpOnly SameSite cookie settings.
- Under confirmed D-M2.4, allow only the private temporary session store. No
  other files, backups, MariaDB, logs, URLs or browser storage. Verify expiry,
  logout cleanup, cross-client isolation and no remaining durable copy.
  Release the session lock after copying validated state before simulations.
  Debounce previews and discard stale responses by snapshot revision.
- Switching language or mode serialises and restores the same snapshot without loss.

- [ ] Write failing tests for state round-trip, mode/locale switches, cookie flags,
  session fixation resistance, and absence of writes outside the agreed store.
- [ ] Implement the store and connect it to Task 1 middleware; document session expiry configuration.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** anonymous calculations work across requests without registration;
state survives mode/locale switches; tests demonstrate no planning-database persistence.

### Task 9: Milestone verification, documentation, and review

**Files:**
- Update `README.md`, `CHANGELOG.md`, `FINANCIAL_MODEL.md`,
  `docs/requirements-traceability.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and `docs/architecture-decisions.md`.
- Add any missing unit/integration/fixture tests under `tests/`.

- [ ] Run independent fixture derivation and inspect differences before accepting them.
- [ ] Run `php bin/test` from a clean worktree and record the exact test/assertion
  counts and exit code; run focused HTTP, i18n, simulation, and scenario suites.
- [ ] Perform an independent read-only review of security, accounting invariants,
  bilingual completeness, and honest documentation claims; fix findings with scoped
  re-review.
- [ ] Mark each M2 traceability row with implemented/verified evidence or an explicit
  incomplete/blocked category. Do not claim hosting verification, production readiness,
  security certification, or GDPR compliance.
- [ ] Commit the milestone documentation with the required trailer; integration and
  push require separate product-owner authorisation.

## Milestone 2 definition of done

- [ ] Anonymous users can complete bilingual Quick and Expert workflows without a database.
- [ ] Canonical household, asset/liability, property, acquisition, mortgage, and investment
  inputs validate without silent unknown-to-zero substitution.
- [ ] The integrated 1–50-year monthly simulation matches independent fixtures and satisfies
  accounting invariants, including explicit infeasibility handling.
- [ ] At least three scenarios can be compared with accessible tables/charts and nominal/real results.
- [ ] CSRF, headers, request limits, output encoding, safe errors, and session cookie controls
  have passing tests from the beginning of the milestone.
- [ ] Full regression exits 0; documentation and traceability reflect actual evidence;
  independent review has no unresolved critical/high findings.
