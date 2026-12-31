# Milestone 4 — Advanced Financing Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. Rule-sourcing and methodology baselines require
> product-owner confirmation and official-source verification before being described
> as verified.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Extend the canonical model, persistence, simulation, and UI with complete
bank-offer management, linked multi-component financing, special repayments,
refinancing, bridge financing, multi-phase Bauspar combinations, collateral, and
consistent offer comparison.

**Architecture:** `src/Domain/Offer` and `src/Domain/Finance/Financing` contain pure
contract/cash-flow models. Application services persist versioned offers through M3
repositories and pass canonical components into the deterministic simulation. No
offer is submitted to a bank and no original bank document upload is introduced.

**Tech Stack:** PHP >= 8.3, zero dependencies, integer cents at boundaries, existing
PDO/MariaDB persistence, deterministic PHP engine, bilingual server-rendered UI.

**Spec:** `MasterImplementationPrompt.md` §16–§22, §32–§36, §53–§58, §63–§64;
master design §5–§9, §15.

**Entry conditions:** M2 simulation and M3 versioned persistence are integrated and
verified. Financing changes that alter calculation behavior receive a new engine
version and independent fixtures before UI exposure.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M4 planning baseline |
|----|----------|----------------------|
| D-M4.1 | Bauspar tariff rules | Represent tariff-specific allocation/rating rules as date-versioned rule records with official source, effective/verification dates, and limitations; uncertain allocation is never labelled guaranteed. |
| D-M4.2 | IRR methodology | Calculate a clearly labelled application-specific cash-flow IRR with a bounded robust solver and undefined/multiple-root reporting; never present it as a statutory effective annual rate without verified methodology. |
| D-M4.3 | Offer workflow | Support draft/preliminary/binding and accepted/rejected/expired states plus open questions and missing conditions; no automatic application submission. |

## Global constraints

- Nominal contractual rates drive amortisation; disclosed effective rates remain separate metadata.
- Complex financing is never collapsed into a misleading average rate. Every component,
  drawdown, fee, savings flow, and repayment remains a separate dated cash flow.
- Permitted special repayments are distinct from hypothetical repayments requiring lender consent.
- Market value, purchase price, bank lending value, ownership, cash, collateral, and debt
  are independent concepts. Missing bank lending values remain unknown, never invented.
- Bauspar savings used at allocation cease to be available savings; advance-loan settlement
  and new mortgage recognition cannot double-count balances or proceeds.
- All calculations are deterministic, independently fixture-tested, free of DB queries in
  loops, and versioned. All new UI, errors, offer metadata labels, and reports are bilingual.
- Persistence uses M3 prepared statements, session scoping, immutable versions, CSRF,
  encryption, and resource limits from the first offer endpoint.

## Task dependency graph

Execute in dependency order, preserving task IDs for traceability.

1 → 2 → 3 → 4 → 6 → 8 → 5 → 7 → 9.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/unit/Domain/Offer/FinancingOfferTest.php` |
| 2 | `php bin/test tests/unit/Domain/Finance/Financing/ComponentScheduleTest.php` |
| 3 | `php bin/test tests/unit/Domain/Finance/Financing/SpecialRepaymentRuleTest.php` |
| 4 | `php bin/test tests/unit/Domain/Finance/Financing/RefinancingEventTest.php` |
| 5 | `php bin/test tests/unit/Domain/Finance/Simulation/ComponentPostingTest.php` |
| 6 | `php bin/test tests/unit/Domain/Finance/Financing/BausparSettlementTest.php` |
| 7 | `php bin/test tests/unit/Domain/Offer/IrrSolverTest.php` |
| 8 | `php bin/test tests/unit/Domain/Property/CollateralTest.php` |

Use M2 Transfer and event ordering, M3 SnapshotReader and the master verification procedure. Run each case separately under `tests/unit/Domain/Finance/Financing/` for components, `tests/unit/Domain/Offer/` for offers and `tests/unit/Domain/Property/` for collateral before the full suite. Require the previous snapshot schema to remain readable.

### Task 1: Financing offer model and management

**Files:**
- Create `src/Domain/Offer/FinancingOffer.php`, `OfferStatus.php`,
  `OfferMetadata.php`, `OfferQuestion.php`, `OfferCollection.php`, and validators.
- Create M3-backed `src/Infrastructure/Persistence/PdoOfferRepository.php`,
  application controllers/templates/translations, and Domain/integration tests.

**Behavior and interfaces:**
- Capture lender/intermediary, optional reference, offer/expiration dates,
  preliminary/binding and accepted/rejected/expired status, total amount, equity,
  securities, disbursement/contract conditions, notes, open questions, and missing terms.
- Support create, duplicate, edit, revised immutable versions, compare, delete according
  to policy, and assign offers to scenarios. Never submit applications automatically.

- [ ] Write failing tests for metadata validation, status transitions, duplication
  isolation, revised-version immutability, scenario assignment, and cross-session denial.
- [ ] Implement Domain model, repository, controllers, and bilingual offer UI.
- [ ] Run focused tests and `php bin/test`.

**Acceptance evidence:** multiple real offers can be captured and versioned; no endpoint
submits an application or requires sensitive document upload; persistence is session-scoped.

### Task 2: Linked financing components and drawdowns

**Files:**
- Create `src/Domain/Finance/Financing/FinancingComponent.php`, component-type value
  objects, `Drawdown.php`, `Fee.php`, `ComponentCollection.php`, and validators.
- Extend offer repositories, simulation input mapping, templates, and tests.

**Behavior and interfaces:**
- Support standard/full-repayment/variable/interest-only/bullet/forward/bridge/
  modernisation/development/employer/private/building-society and configurable components.
- Each component has principal, actual disbursement, rates/fixation, repayment schedule,
  start/end dates, fees, collateral references, special-repayment rules, and refinancing
  assumptions. Support partial drawdowns, commitment interest/free periods, closing and
  running fees, balloons, and mandatory savings contributions.

- [ ] Split `ComponentScheduleTest.php` by rate, drawdown, holiday and
  balloon rules. For repayment holidays distinguish interest paid, explicitly
  capitalised or waived. Verify the resumed schedule, fixation and residual
  month by month. Block unsupported terms before comparison.
- [ ] Write failing tests for every component type, linked-offer integrity, partial
  drawdown dates, fee cash flows, balloons, and invalid date/rate/principal combinations.
- [ ] Implement component value objects and canonical mapping without averaging rates.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** complex offers retain separate contractual cash flows; component
validation and persistence tests pass; no misleading aggregate rate is produced.

### Task 3: Special repayment rights engine

**Files:**
- Create `src/Domain/Finance/Financing/SpecialRepaymentRule.php`,
  `SpecialRepaymentRequest.php`, `SpecialRepaymentEvaluator.php`, and tests.
- Extend component/offer models, simulation events, UI, and translations.

**Behavior and interfaces:**
- Evaluate annual percentage/absolute limits, reference principal, minimum amount,
  earliest date, permitted periods, carry-forward, fees, repayment-rate changes, and
  effects on duration/payment.
- Return distinct permitted, consent-required, and ineligible outcomes with technical
  reason codes; never silently treat a hypothetical repayment as contractually allowed.

- [ ] Write boundary tests for exact limits, minimums, dates, periods, carry-forward,
  fees, zero/negative amounts, and consent-required cases before implementation.
- [ ] Implement evaluator and explicit simulation events; expose results in bilingual UI.
- [ ] Run focused tests, independent boundary derivations, and the full suite.

**Acceptance evidence:** eligibility boundaries match independently calculated cases;
consent-required repayments are labelled; payment/duration effects reconcile in schedules.

### Task 4: Refinancing and bridge financing events

**Files:**
- Create `src/Domain/Finance/Financing/RefinancingEvent.php`,
  `BridgeFinancing.php`, `EarlyRepaymentCost.php`, event validators, and tests.
- Extend mortgage/simulation models, offer components, scenario templates, and UI.

**Behavior and interfaces:**
- Model fixation end, residual debt, refinancing rate/term, early-repayment fees, and
  explicit rate assumptions beyond fixation; never silently extend a fixed rate.
- Model bridge drawdowns/repayment, delayed property sale/completion, temporary rental
  overlap, and settlement of old/new debt with dated cash flows and no double counting.

- [ ] Write failing tests for fixation boundaries, residual-debt handover, early-repayment
  costs, delayed sale/completion, bridge settlement, and explicit refinancing assumptions.
- [ ] Implement events and simulation integration using M1 residual-debt services.
- [ ] Run focused tests, independent fixtures, and the full suite.

**Acceptance evidence:** old debt is settled exactly once; new debt/disbursements and
costs reconcile; delayed-event scenarios remain deterministic and feasible/infeasible flags are explicit.

### Task 5: Financing-aware monthly simulation integration

**Files:**
- Extend `src/Domain/Finance/Simulation/` with component/event adapters and financing
  result fields; add `FinancingCashFlow.php` where needed.
- Extend independent fixture scripts and `tests/unit/Domain/Finance/Simulation/`.

**Behavior and interfaces:**
- Post every component drawdown, interest, repayment, fee, special repayment, savings
  contribution, allocation, and settlement on its documented date.
- Preserve §32 monthly flows and §5.5 invariants; distinguish interest, principal,
  mandatory savings, fees, liquidity, assets, liabilities, and net wealth.
- Detect negative amortisation, funding gaps, and unsupported component combinations as
  explicit technical/result states rather than silent clipping.

- [ ] Add independent multi-component and dated-cash-flow derivations before coding.
- [ ] Write failing integration/invariant tests, then implement the minimal adapters.
- [ ] Run focused tests, fixture derivation, full suite, and engine-version/doc checks.

**Acceptance evidence:** complete contractual cash flows reconcile to balances and net
wealth; no DB access occurs in loops; all new behavior has independent reference evidence.

### Task 6: Multi-phase Bauspar combination financing

**Files:**
- Create `src/Domain/Finance/Financing/BausparContract.php`,
  `BausparPhase.php`, `BausparAllocationRule.php`, `BausparSimulator.php`,
  rule-metadata value objects, and tests.
- Extend offer/simulation/persistence/UI and add `FINANCING_MODEL.md` sections.

**Behavior and interfaces:**
- Support existing/new contracts, immediate financing, advance loans, savings phase,
  expected/delayed allocation, mortgage phase, tariff criteria/rating value, fees,
  minimum savings ratio, and interim refinancing.
- During savings, advance loan remains a liability and interest-only payments do not
  reduce principal. At allocation, apply savings once, recognise the actual new mortgage,
  settle the relevant advance loan, account for fees, and expose any remaining gap.
- Record jurisdiction/effective date/verification date/official source/rule version/
  limitations for automated tariff rules; uncertain dates are assumptions, not guarantees.

- [ ] In `BausparSettlementTest.php` derive and test the savings ledger,
  then allocation, then delayed/interim financing separately. For €100,000
  advance debt with €35,000 savings and €60,000 new borrowing expect €5,000
  unfunded before fees. Never clear unpaid debt or reuse consumed savings.
  Test a funded settlement and count subsequent interest on surviving debt only.
- [ ] Write failing phase-transition, delayed-allocation, gap, fee, and double-counting
  tests with independently derived expected balances.
- [ ] Implement the multi-phase simulator and versioned rule metadata; integrate UI and snapshots.
- [ ] Run focused tests, fixture derivation, and the full suite.

**Acceptance evidence:** Bauspar balances and loan proceeds are never double-counted;
delayed allocation and interim refinancing work; unverified tariff rules are labelled incomplete.

### Task 7: Complete offer comparison and robust IRR

**Files:**
- Create `src/Domain/Offer/OfferComparison.php`, `FinancingCostCalculator.php`,
  `IrrSolver.php`, `IrrResult.php`, comparison controllers/templates, and tests.

**Behavior and interfaces:**
- Compare initial/maximum/average burden, payment development, total interest/fees/
  repayments/savings/outflows, residual debt, net financing cost, debt-free date,
  refinancing exposure, flexibility, LTV, liquidity, and long-term net wealth under
  consistent assumptions.
- Use bounded dated-cash-flow IRR solving with explicit no-solution, multiple-solution,
  non-convergence, and infeasible-region results. Keep disclosed effective interest
  separate from application-calculated measures.

- [ ] First implement the shared numerical policy in
  `src/Domain/Finance/Analysis/NumericalPolicy.php` and `src/Domain/Finance/Analysis/RootSearchResult.php`, with bounded search in
  `src/Domain/Finance/Analysis/BoundedRootFinder.php` under M6 Task 1's
  contract. Test `tests/unit/Domain/Finance/Analysis/BoundedRootFinderTest.php`.
  Layer `IrrSolver.php` on top. Pin borrower cash-flow signs, actual dates,
  annualisation basis, financed fees and terminal balances in FINANCING_MODEL.md.
  Verify independent dated NPV residuals before displaying any IRR.
- [ ] Write failing tests for known IRR cases, no/multiple roots, bounds, inconsistent
  principals/timing, and comparison-metric reconciliation.
- [ ] Implement calculators/solver and bilingual comparison tables with accessible charts.
- [ ] Run focused tests, independent numerical derivations, and the full suite.

**Acceptance evidence:** metrics reconcile to component cash flows; IRR limitations are
visible; no output claims a verified statutory effective rate without methodology evidence.

### Task 8: Collateral and securities model

**Files:**
- Create `src/Domain/Property/Collateral.php`, `LandCharge.php`,
  `CollateralLink.php`, `CollateralValidator.php`, and tests.
- Extend property/offer/simulation persistence and bilingual UI.

**Behavior and interfaces:**
- Represent multiple properties, first/subordinated land charges, bank-specific lending
  values, additional collateral, guarantees, pledged investments, substitution, and release.
- Keep collateral independent of market value, ownership, available cash, and debt;
  calculate only approximate LTV from explicitly supplied values.
- Require lender approval for substitution and prevent transferred principal from being
  counted as both new cash and existing financing.

- [ ] Write failing tests for unknown lending value, multiple liens, LTV boundaries,
  conditional substitution/release, and principal double-counting prevention.
- [ ] Implement collateral model and links; expose missing approvals as unresolved conditions.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** collateral tests pass; no bank value or approval is invented;
transferred principal and released equity reconcile exactly once.

### Task 9: Milestone fixtures, documentation, and independent review

**Files:**
- Add independent multi-offer, bridge, special-repayment, Bauspar, delayed-allocation,
  IRR, and collateral derivations under `tests/fixtures/`.
- Create/update `FINANCING_MODEL.md`, `FINANCIAL_MODEL.md`, `CHANGELOG.md`,
  `docs/requirements-traceability.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and `docs/architecture-decisions.md`.

- [ ] Run every independent derivation and compare exact/toleranced results before acceptance.
- [ ] Run focused financing suites and the complete `php bin/test` regression; record evidence.
- [ ] Perform independent read-only financial, security, and persistence reviews; fix and
  re-review all findings, especially double-counting and IRR/rule claims.
- [ ] Verify template F with lender-approved substitution, block missing consent, verify template I with assigned offers and update traceability; mark unverified legal,
  tariff, tax, or host behavior explicitly rather than claiming completion.
- [ ] Commit with the required trailer; integration/push requires separate authorisation.

## Milestone 4 definition of done

- [ ] Multiple versioned bank offers and linked complex components can be captured and assigned.
- [ ] Special repayments, refinancing, bridge financing, Bauspar phases, and collateral are
  represented as explicit dated contractual cash flows.
- [ ] Independent fixtures and accounting invariants verify balances, fees, settlements,
  and absence of double counting.
- [ ] Offer comparison metrics and robust IRR behavior are tested with transparent limitations.
- [ ] Security, session scoping, encryption, bilingual UI, full regression, documentation,
  and independent review evidence satisfy the milestone without unverified claims.
