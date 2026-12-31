# Milestone 6 — Decision Analysis Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. Numerical policies and lender/grid defaults below are
> planning baselines requiring product-owner confirmation.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Add property-sale break-even, affordability, conservative lender perspective,
mortgage-repayment-versus-investment comparison, stress tests, and bounded sensitivity
analysis on top of the verified M2–M5 canonical models and simulation.

**Architecture:** `src/Domain/Finance/Analysis` contains pure deterministic analysis
services. They compose versioned simulation scenarios rather than duplicating financial
formulas. Application controllers orchestrate bounded workloads; no analysis service
queries the database or emits user-facing text.

**Tech Stack:** PHP >= 8.3, zero dependencies, deterministic float calculations inside
engine boundaries, integer cents at public money boundaries, bilingual server-rendered UI,
SVG charts with accessible tables.

**Spec:** `MasterImplementationPrompt.md` §37–§42, §32–§36, §58–§66; master design
§5–§6, §9–§10, §13–§15.

**Entry conditions:** M2 simulation, M4 financing, and M5 retirement models are integrated
with independent fixtures. Any analysis-driven engine behavior change is versioned and
documented before results are exposed.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M6 planning baseline |
|----|----------|----------------------|
| D-M6.1 | Root-finding policy | Use a bounded bracketing/bisection method with documented max iterations and cent/float tolerances; scan bounded feasible intervals and distinguish proven absence, inconclusive sampling, multiple crossings, non-monotonic outcomes, non-convergence, and infeasible regions explicitly. |
| D-M6.2 | Lender defaults | Provide transparent editable allowances, recognition factors, haircuts, liquidity requirements, debt-service and LTV thresholds; defaults are assumptions, not confidential bank underwriting or approval predictions. |
| D-M6.3 | Grid limits | Enforce configurable maximum dimensions, simulation count, horizon, execution budget, and early rejection before expensive work; exact defaults are recorded in config and verified under M8 resource-limit tests. |
| D-M6.4 | Opportunity cost | Include investment opportunity cost, relevant taxes/fees, lost rent/appreciation, avoided interest, and released equity as separate labelled components rather than a single unexplained adjustment. |

## Global constraints

- Do not assume a meaningful break-even always exists. Never silently clip a search to a
  bound and present the bound as a root.
- All outputs are simulations under stated assumptions, not mortgage approvals, credit
  scores, guaranteed returns, certified valuations, or confidential lender decisions.
- Reuse canonical simulation results and document every derived metric. Keep nominal and
  real values, contributions, performance, interest, principal, assets, and liquidity distinct.
- Bound every root search, grid, horizon, and workload. Return technical reason codes for
  translation; never expose stack traces or sensitive snapshots in errors/logs.
- Every new result has independent numerical fixtures and invariant/monotonicity tests.
  New UI, errors, charts, and tables are bilingual and accessible.

## Task dependency graph

Execute in dependency order, preserving task IDs for traceability.

1 → 2 → 3 → 4 → 5 → 7 → 8 → 6 → 9.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/unit/Domain/Finance/Analysis/BoundedRootFinderTest.php` |
| 2 | `php bin/test tests/unit/Domain/Finance/Analysis/SaleBreakEvenTest.php` |
| 3 | `php bin/test tests/unit/Domain/Finance/Analysis/AffordabilityTest.php` |
| 4 | `php bin/test tests/unit/Domain/Finance/Analysis/LenderPerspectiveTest.php` |
| 5 | `php bin/test tests/unit/Domain/Finance/Analysis/RepaymentVsInvestmentTest.php` |
| 6 | `php bin/test tests/integration/Application/AnalysisControllerTest.php` |
| 7 | `php bin/test tests/unit/Domain/Finance/Analysis/StressTestTest.php` |
| 8 | `php bin/test tests/unit/Domain/Finance/Analysis/SensitivityGridTest.php` |

Extend the M4 solver and M3 snapshot reader. Run `php bin/test tests/unit/Domain/Finance/Analysis` after each numerical slice. Integrate UI only after all result statuses are defined.

### Task 1: Analysis primitives and bounded numerical solver

**Files:**
- Extend the M4 search classes in `src/Domain/Finance/Analysis/`. Add `AnalysisContext.php`, `AnalysisResult.php`,
  `AnalysisStatus.php` and tests. Reuse M4's `BoundedRootFinder.php`,
  `RootSearchResult.php` and `NumericalPolicy.php`.

**Behavior and interfaces:**
- Define immutable analysis input/context containing canonical scenario references,
  horizons, assumptions, numerical tolerances, iteration/evaluation bounds, and engine/
  rule versions.
- Implement bounded bracket detection and bisection with deterministic iteration limits.
  Return root, no-root, multiple-crossing, non-monotonic, non-convergence, and
  infeasible-region statuses with evaluated-bound metadata.
- Ensure public money results return integer cents and intermediate tolerances are documented.

**Shared M4/M6 search contract**

- [ ] Start with `tests/unit/Domain/Finance/Analysis/BoundedRootFinderTest.php`.
  Test (x−2)², two roots within a sample interval, a sign-changing jump with
  no zero, a zero plateau, a feasibility gap and exhausted evaluation budget.
  Never bracket across infeasible regions. Check endpoints and exact samples,
  refine candidate intervals and validate residuals against the actual model.
- [ ] Record domain, day count where applicable, resolution, residual tolerance,
  budget, explored intervals and candidate ranges. Use integer-cent grids for
  prices. Return a plateau as a range. Report “none detected within bounds”
  or inconclusive for incomplete sampling. Reserve no-root and uniqueness
  claims for exhaustive finite coverage or a justified proof. Apply the same
  limits to maximum-budget search, including non-monotone eligibility changes.
- [ ] Write failing tests for linear/nonlinear roots, no sign change, multiple crossings,
  discontinuities, exact bounds, max iterations, invalid tolerances, and infeasible inputs.
- [ ] Implement numerical primitives without presentation or I/O.
- [ ] Run focused tests and `php bin/test`.

**Acceptance evidence:** solver tests demonstrate bounded deterministic behavior and honest
status reporting; no bound is misreported as a break-even root.

### Task 2: Property-sale break-even analysis

**Files:**
- Create `src/Domain/Finance/Analysis/SaleBreakEven.php`,
  `BreakEvenRequest.php`, `BreakEvenResult.php`, `ValuationAssumption.php`, and tests.
- Add independent sale-vs-retain fixtures and comparison UI result mapping.

**Behavior and interfaces:**
- Calculate initial annual economic-return and long-term net-wealth break-even sale prices
  for standard 5/10/15/20/25/30-year and custom horizons.
- Support coupled expected-sale/retained-value assumptions and a specific offer differing
  from retained market value.
- Include existing debt, early-repayment costs, selling costs/taxes, released equity,
  avoided interest, different mortgage conditions, lost rent/appreciation, and investment
  opportunity costs through canonical scenario simulations.
- Apply the shared evidence rules to absent break-even, multiple crossings, non-monotonic outcomes, and infeasible regions.

- [ ] Derive independent fixtures for existing, absent, and multiple break-even cases first.
- [ ] Write failing horizon/valuation/cost/infeasibility tests, then implement analysis.
- [ ] Run focused tests, fixture derivation, and the full suite.

**Acceptance evidence:** break-even results match independent calculations and expose all
non-root/outcome statuses; sale-versus-retain accounting preserves net-wealth invariants.

### Task 3: Affordability analysis

**Files:**
- Create `src/Domain/Finance/Analysis/Affordability.php`,
  `AffordabilityDefinition.php`, `AffordabilityRequest.php`,
  `AffordabilityResult.php`, and tests.

**Behavior and interfaces:**
- Calculate maximum acquisition budgets from income, expenses, liabilities, equity,
  reserves, rate/term, target repayment/investment, ownership costs, and required free cash flow.
- Support maintaining living standard, investment contribution, housing-cost ratio,
  minimum liquidity surplus, and retirement affordability definitions.
- Use bounded search over the canonical acquisition/mortgage model and return binding
  constraints plus infeasible/missing-information states.

- [ ] Write failing tests for each definition, binding-constraint changes, insufficient
  equity/income, retirement constraints, and solver bounds.
- [ ] Implement affordability service using M1/M2 calculation primitives.
- [ ] Run focused tests, independent budget derivations, and the full suite.

**Acceptance evidence:** maximum budgets reconcile to independent examples and every output
is labelled as a simulation rather than an approval prediction.

### Task 4: Conservative lender perspective

**Files:**
- Create `src/Domain/Finance/Analysis/LenderPerspective.php`,
  `LenderAssumptions.php`, `LenderAssessment.php`, and tests.
- Add bilingual assumption editors and result templates.

**Behavior and interfaces:**
- Keep actual household cash flow separate from configurable conservative lender simulation.
- Support expense allowances, rental/variable-income recognition, asset haircuts, minimum
  liquidity, existing debt, debt-service ratios, LTV, retirement and refinancing affordability.
- Make every assumption visible/editable and versioned in the scenario snapshot; return
  simulated indicators only, never an official score or automated approval decision.

- [ ] Write failing tests for recognition factors, haircuts, ratio boundaries, missing
  assumptions, retirement/refinancing cases, and actual-versus-lender separation.
- [ ] Implement lender model and transparent bilingual UI.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** lender outputs reproduce independent examples and documentation
states that confidential bank underwriting and credit decisions are not reproduced.

### Task 5: Mortgage repayment versus investment comparison

**Files:**
- Create `src/Domain/Finance/Analysis/RepaymentVsInvestment.php`,
  `AllocationStrategyComparison.php`, `ComparisonMetric.php`, and tests.

**Behavior and interfaces:**
- Compare regular repayment plus investing, increased contractual repayment, special
  repayments, mixed allocations, and cash-reserve accumulation under consistent assumptions.
- Account for avoided interest, investment performance/fees/taxes, liquidity requirements,
  special-repayment restrictions, debt-free dates, and nominal/real net wealth.
- Decompose outcomes into contributions, performance, interest, principal, and liquidity so
  principal repayment is never double-counted as investment performance.

- [ ] Write failing tests for each strategy, fees/taxes, restricted repayments, negative
  returns, liquidity constraints, and debt-free-date changes.
- [ ] Implement comparison using canonical simulation runs and shared allocation policies.
- [ ] Run focused tests, independent derivations, and the full suite.

**Acceptance evidence:** comparison metrics reconcile to monthly schedules and independent
fixtures; restrictions and liquidity effects remain visible.

### Task 6: Analysis application services and comparison UI

**Files:**
- Create analysis controllers under `src/Application/Controller/Analysis/`, result DTO
  mappers, `templates/analysis/`, translation keys, SVG/table partials, and integration tests.

**Behavior and interfaces:**
- Controllers validate analysis requests, enforce M6/M8 workload policies, call Domain
  services, and render results without embedding formulas.
- Provide monthly/annual/cumulative tables, accessible charts, assumption summaries,
  missing-information warnings, infeasible labels, and simulation-qualified conclusions.
- Persist analysis inputs as part of versioned scenario snapshots; derived results may be
  recalculated and must be labelled with engine/rule versions.

- [ ] Write failing route/validation/authorization/CSRF/rendering tests for every analysis.
- [ ] Implement controllers and bilingual accessible templates incrementally.
- [ ] Run focused integration tests and the full suite.

**Acceptance evidence:** every analysis is reachable only within the authenticated session
where required; results match Domain output and contain no misleading certainty language.

### Task 7: Stress-test catalog and execution

**Files:**
- Create `src/Domain/Finance/Analysis/StressTest.php`, `StressTestCatalog.php`,
  `StressScenario.php`, `StressTestResult.php`, and tests.

**Behavior and interfaces:**
- Implement higher refinancing rates, lower/negative returns, property depreciation,
  reduced/lost income, unemployment, parental leave, disability, separation, death,
  rental vacancy/reduction, higher maintenance/extraordinary expenditure, inflation,
  construction/sale/Bauspar delays, and retirement-income reductions.
- Support optional insurance premium/benefit inputs without collecting diagnoses or health documents.
- Apply each stress as an explicit scenario override and report cash-flow, liquidity,
  debt, funding-gap, and nominal/real wealth effects against a common baseline.

- [ ] Write failing tests for every catalog entry, baseline consistency, optional insurance,
  prohibited health-data fields, and infeasible outcomes.
- [ ] Implement stress definitions and execution using scenario overrides.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** all §41 stresses are represented and produce comparable, labelled
results without sensitive health-data collection or silent assumption changes.

### Task 8: Bounded sensitivity analysis

**Files:**
- Create `src/Domain/Finance/Analysis/SensitivityGrid.php`,
  `SensitivityAxis.php`, `SensitivityRunner.php`, `SensitivityResult.php`, and tests.

**Behavior and interfaces:**
- Support return/appreciation, sale-price/rate, purchase-price/income, inflation/
  refinancing-rate, repayment/investment-allocation, pension-withdrawal/retirement-income,
  and Bauspar-timing/interim-cost grids.
- Enforce configurable axis value counts, total simulation ceiling, horizon and execution
  bounds before running; return a technical limit error rather than partially silent grids.
- Identify the assumptions with greatest outcome influence using documented deterministic
  comparisons; do not imply causation or guaranteed future performance.

- [ ] Write failing tests for every grid type, dimension/simulation ceilings, invalid axes,
  deterministic ordering, early rejection, and driver identification.
- [ ] Implement bounded grid runner and accessible heatmap/table rendering.
- [ ] Run focused tests, performance smoke checks, and the full suite.

**Acceptance evidence:** grid limits are enforced before expensive work; results are
deterministic and accessible; shared-hosting resource bounds have test evidence.

### Task 9: Milestone fixtures, documentation, and independent review

**Files:**
- Add independent break-even, affordability, lender, invest-vs-repay, stress, and
  sensitivity derivations under `tests/fixtures/`.
- Update `FINANCIAL_MODEL.md`, analysis documentation, `CHANGELOG.md`,
  `docs/requirements-traceability.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and `docs/architecture-decisions.md`.

- [ ] Run independent numerical derivations and investigate every difference before changing
  expected values; never tune fixtures merely to match implementation output.
- [ ] Run focused analysis suites, bounded performance smoke tests, and full `php bin/test`;
  record exact counts, exit code, limits, and environment.
- [ ] Obtain independent read-only numerical/financial/security reviews; attempt to falsify
  root-finding and double-counting claims and re-review fixes.
- [ ] Update traceability with evidence links and explicit unverified/blocked categories;
  make no approval, guarantee, certification, or production-readiness claim.
- [ ] Commit with the required trailer; integration/push requires separate authorisation.

## Milestone 6 definition of done

- [ ] Sale break-even supports required horizons/valuations and honestly detects all non-root cases.
- [ ] Affordability, lender perspective, and invest-versus-repay comparisons match independent fixtures.
- [ ] Every §41 stress and §42 grid is implemented with explicit assumptions and bounded execution.
- [ ] Analysis UI is bilingual, accessible, session-scoped, and uses simulation-qualified language.
- [ ] Full regression, resource-limit smoke tests, documentation, traceability, and independent
  review provide evidence without unverified financial or security claims.
