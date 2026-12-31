# Milestone 5 — Retirement Planning Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. Legal/tax automation and official-source verification
> are explicit entry gates; unverified rules remain labelled assumptions or incomplete.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Add multiple retirement contracts and entitlements, availability-aware
strategies, German Riester/Wohn-Riester, Ruerup and occupational-pension restrictions,
net-salary integration, property-versus-retirement comparisons, and retirement
affordability to the canonical model and monthly simulation.

**Architecture:** `src/Domain/Pension` contains pure contract, availability, strategy,
and rule-metadata models. Country-specific legal/tax adapters are separate from the
canonical engine and carry source/version/effective-date metadata. Application services
persist contracts through M3 and feed explicit dated flows into the M2/M4 simulation.

**Tech Stack:** PHP >= 8.3, zero dependencies, integer cents at boundaries, deterministic
engine, versioned JSON snapshots, bilingual server-rendered UI.

**Spec:** `MasterImplementationPrompt.md` §23–§35, §53–§58, §63–§64; master design
§4–§9, §15. Official references named by the prompt include
`https://riester.deutsche-rentenversicherung.de/`,
`https://www.gesetze-im-internet.de/estg/`,
`https://www.gesetze-im-internet.de/estg/__10.html`, and
`https://www.gesetze-im-internet.de/betravg/`.

**Entry conditions:** M2 simulation, M3 persistence, and M4 financing and collateral
interfaces are integrated. No legal or tax rule is described as officially verified until
its source and verification date have actually been checked and recorded.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M5 planning baseline |
|----|----------|----------------------|
| D-M5.1 | Automated versus manual rules | Automate only deterministic contract/cash-flow mechanics with recorded sources; unsupported legal, tax, provider, and authority decisions remain explicit manual assumptions and make affected results incomplete or pre-tax. |
| D-M5.2 | Official-source verification | Record jurisdiction, effective date, last verification date, official URL, rule version, and known limitations for every automated rule; verification is performed and evidenced during M5, not inferred from this plan. |
| D-M5.3 | Provider/authority approvals | Potential withdrawals, settlements, transfers, and Wohn-Riester eligibility remain separate from confirmed provider/authority approval; confirmation is required where the prompt demands it. |

## Global constraints

- Accumulated capital, surrender value, transferable value, available withdrawal amount,
  and available acquisition equity are distinct fields and never treated as synonyms.
- Restricted, conditional, unknown, or retirement-only capital is excluded from freely
  available equity. Actuarial pension values enter ordinary net wealth only under an
  explicitly enabled, documented valuation methodology.
- Wohnförderkonto is a notional tax-related balance, never cash or a separate asset.
  Ruerup and occupational pensions do not expose ordinary early capital withdrawal.
- Payroll deductions, net-income contributions, and employer-funded contributions are
  separate flows; gross salary conversion is never added to disposable income.
- Every automated rule carries source/version/effective/verification metadata. Unknown
  tax treatment produces pre-tax or incomplete labels, not unreliable tax advice.
- Calculation changes require independent fixtures, engine versioning, financial/pension
  model documentation, bilingual UI, M3 security controls, and no DB queries in loops.

## Task dependency graph

Execute in dependency order, preserving task IDs for traceability.

1 → 2 → 4 → 5 → 6 → 3 → 8 → 7 → 9 → 10.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/unit/Domain/Pension/PensionContractTest.php` |
| 2 | `php bin/test tests/unit/Domain/Pension/AvailabilityClassifierTest.php` |
| 3 | `php bin/test tests/unit/Domain/Pension/StrategyPolicyTest.php` |
| 4 | `php bin/test tests/unit/Domain/Pension/Riester/RiesterContractTest.php` |
| 5 | `php bin/test tests/unit/Domain/Pension/Ruerup/RuerupContractTest.php` |
| 6 | `php bin/test tests/unit/Domain/Pension/Occupational/OccupationalPensionTest.php` |
| 7 | `php bin/test tests/unit/Domain/Pension/CapitalTransferTest.php` |
| 8 | `php bin/test tests/unit/Domain/Pension/PayrollTransferTest.php` |
| 9 | `php bin/test tests/unit/Domain/Pension/RetirementPropertyComparisonTest.php` |

Reuse M2 dated transfers and M3 snapshot compatibility checks. Run `php bin/test tests/unit/Domain/Pension` after each product slice and the full suite before commit. Complete payroll channel classification before integrating the monthly grid.

### Task 1: Retirement contract canonical model

**Files:**
- Create `src/Domain/Pension/PensionContract.php`, `ContractCategory.php`,
  `ContractStatus.php`, `PensionValueSet.php`, `PensionContractCollection.php`,
  validators, M3 repository mapping, and tests.

**Behavior and interfaces:**
- Support statutory, occupational, professional-scheme, Riester, Wohn-Riester, Ruerup,
  private/unit-linked/capital-life, building-society, investment-based, employer, and
  configurable contracts.
- Capture provider optional name, start/retirement dates, status, accumulated capital,
  surrender/transferable/withdrawal values, earliest withdrawal, own/employer/government
  contributions and subsidies, tax advantages, fees, cancellation costs, guaranteed and
  projected benefits/pensions, payout options, suspension effects, and restrictions.
- Distinguish confirmed provider values from estimates through provenance metadata.

- [ ] Write failing tests for every category, required field, value distinction,
  provenance, multiple contracts, validation, and versioned persistence.
- [ ] Implement immutable contract/value objects and repository mapping.
- [ ] Run focused tests and `php bin/test`.

**Acceptance evidence:** multiple contracts round-trip without conflating capital values;
confirmed and estimated inputs remain distinguishable; cross-session access is denied.

### Task 2: Availability classification and eligible-equity policy

**Files:**
- Create `src/Domain/Pension/AvailabilityClass.php`,
  `AvailabilityClassifier.php`, `EligibleCapitalPolicy.php`, and tests.
- Extend household asset/equity aggregation and simulation input mapping.

**Behavior and interfaces:**
- Classify contracts as freely available, available subject to costs, purpose-restricted,
  conditionally available, unavailable before retirement, pension entitlement without
  capital, or unknown availability.
- Compute immediately available acquisition equity only from explicitly eligible values
  net of known costs; restricted/unknown capital never defaults to available equity.
- Keep pension entitlements outside ordinary net wealth unless a documented valuation
  method is explicitly enabled.

- [ ] Write failing tests for every availability class, unknown values, costs,
  restricted-capital exclusion, and optional actuarial valuation.
- [ ] Implement classifier and eligible-capital policy; expose missing information in UI.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** restricted and unknown capital is never counted as free equity;
asset aggregation and acquisition-budget tests reconcile with the policy.

### Task 3: Product-restricted contract strategies

**Files:**
- Create `src/Domain/Pension/Strategy.php`, `StrategyPolicy.php`,
  `StrategyRequest.php`, `StrategyResult.php`, and tests.
- Extend contract controllers/templates/translations and simulation event mapping.

**Behavior and interfaces:**
- Support continue/increase/reduce/suspend contributions, paid-up status, eligible transfer,
  housing-related/partial/full withdrawal, surrender, and scheduled payout only where the
  product and contract permit them.
- Return allowed, provider-confirmation-required, and prohibited outcomes with technical
  reason codes; record effects on benefits, fees, subsidies, taxes, and cash flow.

- [ ] Write failing strategy-matrix tests for every product type, approval requirement,
  prohibited withdrawal, and contribution-suspension effect.
- [ ] Implement policy and explicit dated strategy events; expose reasons bilingually.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** invalid early withdrawals are rejected; approval-dependent actions
are not represented as confirmed; strategy cash flows match independent examples.

### Task 4: Riester and Wohn-Riester model

**Files:**
- Create `src/Domain/Pension/Riester/RiesterContract.php`,
  `WohnRiesterContract.php`, `Wohnfoerderkonto.php`, `RiesterRuleSet.php`,
  `RiesterWithdrawalEvaluator.php`, and tests.
- Add date-versioned rule records and `PENSION_MODEL.md` documentation.

**Behavior and interfaces:**
- Model allowances, tax benefits, eligible housing withdrawals, partial/full withdrawals,
  potentially harmful surrender, subsidy/tax repayments, existing/projected Wohnförderkonto,
  retirement taxation, end of owner occupation, sale, reinvestment, and exceptions.
- Keep Wohnförderkonto notional and outside cash/assets/net wealth. Represent potential
  withdrawal separately from provider/authority confirmation and do not infer eligibility
  solely from calculator inputs.
- Use officially sourced, date-versioned rules or label the affected result incomplete.

- [ ] Write failing tests for notional-balance exclusion, withdrawal/surrender repayment
  cases, property sale/end-of-owner-occupation, reinvestment exceptions, and missing rules.
- [ ] Implement rule adapters and cash-flow mechanics with source metadata.
- [ ] Run focused tests, independent derivations, and the full suite.

**Acceptance evidence:** Wohnförderkonto never appears as cash/asset; restricted withdrawal
and repayment examples reconcile; unverified eligibility or law is explicitly labelled.

### Task 5: Ruerup restrictions and contribution changes

**Files:**
- Create `src/Domain/Pension/Ruerup/RuerupContract.php`, `RuerupRuleSet.php`,
  `RuerupStrategyPolicy.php`, and tests.

**Behavior and interfaces:**
- Represent restrictions on capitalisation, transfer, pledging, and surrender; do not
  offer ordinary early capital withdrawal as an acquisition strategy.
- Support contractually permissible continued/reduced/suspended contributions and model
  resulting retirement income and relevant manually confirmed tax effects.

- [ ] Write failing tests prohibiting early withdrawal/pledge/transfer and verifying
  contribution-change effects on cash flow and projected retirement income.
- [ ] Implement restrictions and strategy policy with official-source metadata.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** Ruerup capital cannot enter available equity through ordinary
withdrawal; permissible contribution strategies and incomplete-tax labels are tested.

### Task 6: Occupational pension model

**Files:**
- Create `src/Domain/Pension/Occupational/OccupationalPension.php`,
  `VestingStatus.php`, `OccupationalStrategyPolicy.php`, and tests.

**Behavior and interfaces:**
- Model employee contributions/salary conversion, employer contributions/subsidies,
  vested/non-vested benefits, entitlements, suspension, exceptional settlement only with
  an identified legal/contractual basis, taxation, and relevant social/health insurance effects.
- Do not treat occupational capital as generally available for early withdrawal or
  employer contributions as disposable household income.

- [ ] Write failing tests for vesting, employer-flow exclusion, suspension, exceptional
  settlement approval, and unavailable early capital.
- [ ] Implement contract/strategy models and source-versioned rule metadata.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** occupational restrictions and employer flows are represented
correctly; exceptional settlements require explicit basis and confirmation.

### Task 7: Retirement-aware monthly simulation

**Files:**
- Extend `src/Domain/Finance/Simulation/` with pension contribution, suspension,
  withdrawal, payout, retirement-transition, and funding-gap adapters.
- Extend `SimulationResult`/monthly entries and independent fixtures/tests.

**Behavior and interfaces:**
- Add retirement contributions, pension payments, investment withdrawals, retirement
  income/expenses, remaining mortgage/rent, health/insurance costs, liquid retirement
  assets, property equity, and retirement funding gap to the monthly grid.
- Support configurable retirement ages/horizons and transition into retirement. Owner-
  occupied property equity is not automatically spendable income; sale/equity withdrawal
  occurs only when explicitly configured.
- Preserve all M2/M4 invariants and prevent transferred pension capital from being counted
  again after use as property equity.

- [ ] Re-run Task 8's `tests/unit/Domain/Pension/PayrollTransferTest.php`.
  A €200 gross suspension with €120 confirmed net relief frees only €120.
  Record lost employer benefits separately. Add manual contribution, withdrawal
  and retirement tax flows to M2 TaxFlow without taxing already-net amounts.
- [ ] In `tests/unit/Domain/Pension/CapitalTransferTest.php` combine sale,
  approved release, costs, settlement and pension revaluation on one date.
  Assert source depletion, no duplicate equity, and zero available proceeds
  for unconfirmed eligibility. Link any M4 Bauspar contract by stable ID so
  its savings cannot be duplicated as a retirement account.
- [ ] Write independent retirement-income, contribution-suspension, transition, funding-gap,
  and eligible-capital-release derivations before implementation.
- [ ] Add failing monthly/invariant tests, then implement minimal simulation adapters.
- [ ] Run focused tests, fixture derivation, full suite, and engine-version/doc checks.

**Acceptance evidence:** retirement cash flows and funding gaps match independent fixtures;
restricted/transferred capital is never double-counted; real and nominal results reconcile.

### Task 8: Net-salary integration

**Files:**
- Create `src/Domain/Pension/PayrollAdjustment.php`,
  `NetSalaryIntegrator.php`, `ContributionChannel.php`, and tests.
- Extend household income and simulation mapping/UI.

**Behavior and interfaces:**
- Distinguish payroll-deducted contributions, contributions paid from net income, and
  employer-funded contributions. Model actual net-income changes from salary conversion,
  with manually confirmed adjustments where accurate payroll modelling is unavailable.
- Never add gross contribution amounts to disposable income or count employer contributions
  as household income; prevent duplicate contribution flows.

- [ ] First pin €200 gross suspension yielding €120 confirmed net relief in
  `tests/unit/Domain/Pension/PayrollTransferTest.php`. Check lost employer benefits separately.
- [ ] Write failing tests for each contribution channel, salary-conversion changes,
  manual net adjustments, and double-counting prevention.
- [ ] Implement net-salary integration and bilingual assumption labels.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** payroll/net/employer flows reconcile exactly once; manual
adjustments are labelled assumptions rather than verified payroll calculations.

### Task 9: Retirement-versus-property comparisons and affordability

**Files:**
- Create `src/Domain/Pension/RetirementPropertyComparison.php`,
  `RetirementAffordability.php`, `RetirementFundingGap.php`, scenario templates G/H,
  controllers/templates, and tests.

**Behavior and interfaces:**
- Implement comparisons A–F: continue contributions; suspend eligible contributions and
  allocate actual disposable surplus; use eligible capital; surrender eligible contracts;
  use eligible funds for extraordinary repayment; retain retirement and finance independently.
- Calculate released net capital, mortgage-principal change, avoided interest, monthly cash
  flow, lost employer/government benefits, taxes/cancellation costs, foregone pension,
  retirement income/gap, nominal/real net wealth, and remaining liquidity.
- Extend retirement affordability across configurable ages/horizons and clearly label
  simulations, missing information, and provider-dependent outcomes.

- [ ] Write failing tests for all six comparisons, lost benefits, funding gaps, and
  double-counting prevention using independent fixtures.
- [ ] Implement comparison services and bilingual scenario/analysis UI.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** all comparison strategies reconcile and expose trade-offs;
retirement affordability works without treating property equity as automatic income.

### Task 10: Milestone fixtures, documentation, and independent review

**Files:**
- Add independent restricted-pension, Wohn-Riester, contribution-suspension,
  eligible-capital-release, occupational, net-salary, and retirement-income fixtures.
- Create `PENSION_MODEL.md`; update `FINANCIAL_MODEL.md`, `CHANGELOG.md`,
  `docs/requirements-traceability.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and rule-source records.

- [ ] Verify every automated rule's official source and record actual verification dates;
  leave unverified rules explicitly incomplete rather than implying legal confirmation.
- [ ] Run independent derivations, focused pension/simulation suites, and full `php bin/test`;
  record exact evidence and environment versions.
- [ ] Obtain independent read-only financial/legal-metadata/security reviews; fix and
  re-review findings, especially restricted-capital and double-counting issues.
- [ ] Update traceability with evidence links and honest categories; do not claim tax/
  legal advice, confirmed eligibility, GDPR compliance, or production readiness.
- [ ] Commit with the required trailer; integration/push requires separate authorisation.

## Milestone 5 definition of done

- [ ] Multiple retirement contracts and availability classes are persisted and validated.
- [ ] Riester/Wohn-Riester, Ruerup, occupational, strategy, and net-salary restrictions are
  represented without treating restricted capital as free equity or Wohnförderkonto as cash.
- [ ] Retirement-aware simulation and all A–F property comparisons match independent fixtures.
- [ ] Every automated rule has source/version/date/limitation metadata or is labelled unverified.
- [ ] Security, bilingual UI, full regression, documentation, and independent review evidence
  satisfy the milestone without unsupported legal, tax, or readiness claims.
