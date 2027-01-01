# OpenWealth Requirements Traceability

- **Baseline:** `MasterImplementationPrompt.md` (§ references below)
- **Design:** `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`
- **Updated:** 2027-01-01T20:19:42.103Z (UTC), correcting D1: Task 4 exact `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e` and Task 8 storage-increment exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` remain independently accepted/published feature-only; live feature is `d3a29b3`, main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` was D1-rejected and was not authorised as a tip; slice 20 is the new local correction pending fresh independent exact-SHA review/authorization. Task 4 and Task 8 ancestor reachability is stated separately and is not acceptance; whole Task 8/M2 remain unaccepted.

Status distinctions are deliberate: **Done (M1 scope)** applies only to the stated M1
artifact and its observed evidence; **planned** means no implementation or verification
claim is made. Main `5109e60` contains published P01 engine 0.1.1 and the reviewed
M2–M9 plans. M2 starts from that SHA with baseline 56/934 and owner-confirmed
D-M2.1–D-M2.5 at `2026-12-31T23:47:28.988Z`. Task 1 remediation candidate
`1644c0738ddfc8f803b1bbd01c7cb58e0734059c` was followed by whole-Task-1/documentation
acceptance at `b4452dcff6e38b3cc839a0cbb4fc93f4d941733c` (0 Critical / 0 Important /
0 new Minor; 220 tests/3972 assertions) and Task 2 handoff. Task 2 candidate
`09d40022931e9092b14d830bd807848cc0f0f3d7` then received ACCEPT TASK 2 CANDIDATE
(0 Critical / 0 Important / 0 new Minor; 251 tests/4496 assertions) and Task 4 handoff.
Publication HEAD `c57e852a0183d30df0fe1a3807af1fc18f538801` was published at the Task 2
increment and is historical, not the current live feature HEAD. Post-push Task 8 evidence now
verifies live feature exactly `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` and main unchanged at
`5109e60f3161a3ef1ad8be0257e1894a54e048df`; slice 20 did not re-query remote refs. Task 4 exact
`b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e` was independently accepted and published feature-only
before this redo. Task 4 rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held
`492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate HEADs/tips. Both are
reachable ancestors of the later authorised `d3a29b3` feature tip, with **27 and 19 later commits
respectively**; neither is reachable from main. `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and
`0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also reachable ancestors of `d3a29b3`, not main;
their historical candidate/review status is not tip acceptance. Ancestor reachability is not
acceptance. Earlier `fa43f5a` local-candidate evidence (**461 tests/5529 assertions**) and the
`4977260` rejection remain historical. Task 4 focused counts below are historical candidate
evidence, while current acceptance/publication applies to exact `b17ab7b` only.

Task 8 storage-increment exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` was independently
accepted for chronological TDD and storage only with **0 Critical/0 Important/0 Minor**, then
published feature-only after a non-force fast-forward from `b17ab7b`. Storage code/test HEAD was
`d0e90188aa47cf9fa52353f7442bd2e1487df024`; accepted documentation HEAD is `d3a29b3`, with full
suite **519 tests/6304 assertions**, exit 0/stderr 0. Task 8 rejected
`ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1`
were not authorised as candidate HEADs/tips. Both are reachable ancestors of the later authorised
`d3a29b3` feature tip, with **9 and 2 later commits respectively**; neither is reachable from main.
Ancestor reachability is not acceptance. Separate old-line
`8de2f7795556f6751b9856ac2a213570df61de5e`, `33dd1202481112440165636703129b5d23b1729e`, and
`d1d7100b511b5a554699340289153ddfa03f8c8a` are not reachable from live feature `d3a29b3` or main
and are not clean-redo ancestry. Evidence: `/tmp/openwealth-task8-redo-rejected-sha-reachability.txt`.
Whole Task 8 and whole M2 remain unaccepted; real
browser timer debounce, wire-cookie/real-browser behavior, and real end-to-end anonymous calculation
remain Tasks 3/5/9. M3 production controller-phase `WorkingStateException` → Response mapping is
unimplemented/unverified and mandatory before real Tasks 3/5 controllers. Non-array evidence is
direct composed-guard evidence only; expired-credential logout success is not claimed; local PHP
8.6.1 CLI is not target-host/external evidence. M4 entry remains blocked. Slice-19 exact
`f0922026e4babb08bb1d0862d6aa933227174787` was rejected for D1, received PUSH AUTHORIZATION: NO,
and was not authorised as a tip. Slice 20 is the new local documentation correction pending fresh
independent exact-SHA review/authorization. If a corrected descendant is later authorised and pushed,
`f0922026` will be reachable ancestry only, not acceptance. After the slice-20 review, next work is
Task 3 → 5 → 6 → 7 → 9 under strict TDD and exact-SHA independent review. No main,
whole-M2, M4, external/hosting, production-readiness, security-certification, or GDPR acceptance is
claimed. Six Task 1 Minor items, the Task 2 legacy-harness disclosure Minor, and external gates
remain explicit.
The [master plan](superpowers/plans/2026-12-31-milestones-2-9-master-plan.md)
maps P01–P13 to the individual tasks and acceptance checks. Later rows remain planned
until the execution ledger records their actual results.

| Finding | Requirement and integrated-candidate evidence |
|---|---|
| F1 | §§33, 57 — `MonetarySafetyTest` covers checked money, growth, settlement, and inflation failure paths. |
| F2 | §§33, 64 — `AnnuityCalculatorTest` and `verify_annuity.py` cover near-zero rates, half-cent ties, and full postings. |
| F3–F4 | §63 — `RunnerTest` covers non-finite comparisons, invalid tolerances, explicit empty-run opt-in, and the isolated FAIL-path/continuation meta-test at `13eeb3a`. |
| F5 | §§2.9, 72 — ADR-0007 and project status distinguish delivered calculations from the outstanding integrated simulation. Historical design approval remains unverified. |

## M1 requirement evidence

| Prompt section | Requirement | Task / files | Tests / verification evidence | Status |
|---|---|---|---|---|
| §6 | Deterministic, testable, versioned engine, no DB in loops | Tasks 2–7; `src/Domain/Finance/*`, `src/Domain/Property/AcquisitionCostCalculator.php` | Reviewed main 44/851 at `536c55e`; P01 candidate 56/934 at `13eeb3a`, exit 0 | M1 foundation done; P01 0.1.1 candidate locally verified; full application architecture planned M2–M7 |
| §33 | Annuity formula, zero-interest path, final payment adjustment, negative-amortisation detection | Tasks 3–4; `AnnuityCalculator.php`, `AmortizationScheduleGenerator.php` | `AnnuityCalculatorTest`, `AmortizationScheduleGeneratorTest`, `ReferenceFixtureTest` | Done (M1 scope) |
| §33 | Investment compounding `(1+a)^(1/12)-1`, end-of-month contributions | Task 5; `InvestmentProjector.php` | `InvestmentProjectorTest`, `ReferenceFixtureTest` | Done (M1 scope); full portfolios/fees/taxes planned M2 |
| §33 | Inflation adjustment formulas | Task 6; `InflationAdjuster.php` | `InflationAdjusterTest`, `ReferenceFixtureTest` | Done (M1 scope) |
| §33 | Net wealth identity | Task 7; `BalanceSheet.php` | `BalanceSheetTest` exact identity assertions | Done (M1 snapshot); every-month simulation planned M2–M6 |
| §14/§64 | Acquisition cost derivation both directions (fixture B) | Task 7; `AcquisitionCostCalculator.php` | `AcquisitionCostCalculatorTest`, `ReferenceFixtureTest`; exact price/cost/round-trip assertions | Done (M1 calculator); complete acquisition flows planned M2/M4 |
| §64 | Fixtures A, B, C with independent derivation | Tasks 3–8; `tests/fixtures/derive_reference_values.py`, `reference_values.php` | `ReferenceFixtureTest` 1 test/14 assertions; Python comparison 35/35 stored fields plus zero-return identity | Done (M1 fixtures); further fixtures planned M2–M6 |
| §64 | Accounting invariants (subset testable in M1) | Tasks 4, 7; schedule generator and `BalanceSheet.php` | Schedule reconciliation and sale-at-market-value tests pass | M1 partial; full set planned M2–M6 |
| §63 | PHP CLI test runner without external infrastructure | Task 1; `bin/test`, `tests/framework/*` | `SmokeTest`, `RunnerTest`; deliberate-failure/bad-target exit checks | Done (M1 runner); comprehensive test matrix planned M2–M9 |
| §57 | Integer minor units / documented precision | Tasks 2–7; `Rounding.php` and engine boundaries; Task 8 `FINANCIAL_MODEL.md` | `RoundingTest` and all engine tests | Done (M1 engine); MariaDB persistence planned M3 |
| §70 | Engine versioning, financial model documentation | Tasks 2, 8; `EngineVersion.php`, `FINANCIAL_MODEL.md` | `EngineVersionTest`; formula/limitation documentation self-review | Done (M1 scope); remaining documents planned M2–M9 |
| §2.9 | Persistent project state (status, ledger, traceability, ADRs) | Task 8; `docs/project-status.md`, `execution-ledger.md`, `requirements-traceability.md`, `architecture-decisions.md` | Committed document set and final diff/self-review | Done (M1 set); update continuously M2–M9 |
| §58 | Threat model draft | Task 8; `THREAT_MODEL.md` | All 16 separate §58 threat bullets have controls, M1 status, and owners | M1 draft; implement relevant controls M2/M3/M7; verify M8 |

## Complete prompt-section coverage and forward plan

Every top-level prompt section §1–§75 appears below. Planned tests are verification
requirements for the named milestone, not evidence that those tests already exist.

| Prompt section | Requirement area | Task / source files | Tests / verification evidence | Status / milestone |
|---|---|---|---|---|
| §1 | Mission, product value, and boundaries | M2/M9 tasks; `templates/`, `translations/`, product documentation | M2 product acceptance checks; M9 final requirements review | Boundaries designed in M1; planned M2–M9 |
| §2 | Mandatory Superpowers methodology | All milestone specs/plans; `docs/execution-ledger.md` | M1 commit/test ledger; repeat evidence each milestone | M1 executed; continue M2–M9 |
| §2.1 | Brainstorming and validated architecture | `docs/superpowers/specs/2026-12-31-openwealth-master-design.md` | Design review record; product-owner decision | M1 draft exists; approval pending; revisit M2–M9 |
| §2.2 | Implementation planning | `docs/superpowers/plans/` | M1 plan with Tasks 1–9 plus reviewed M2–M9 master/milestone plans | Planning done through M9; M2 implementation in progress and later implementation planned |
| §2.3 | Git isolation | Isolated branch/worktree; `docs/project-status.md` | `git status`, branch and commit history | M1 done; continue M2–M9 |
| §2.4 | Controlled execution mode | M1 Tasks 1–9 plus cleanup `536c55e`; M2 Tasks 1/2 in ADR-0016/0017 and Task 4 in ADR-0018; `docs/execution-ledger.md` | M1 task commits/reports and M2 Task 1/2 publication plus Task 4 RED/GREEN/full-suite evidence summarized in ledger | M1 done; M2 Tasks 1/2/4 and the Task 8 storage increment are published feature-only at their exact accepted SHAs; later milestones remain planned |
| §2.5 | Test-driven development | M1 engine classes; M2 candidates `src/Http/`, `src/Infrastructure/`; `tests/unit/`, `tests/integration/` | M1 ledger evidence, M2 remediation and Task 2 focused RED/GREEN records; invalid original parser loading RED expressly withdrawn and replaced by isolated fresh-implementer redo `92ed327`; query/logout characterization explicitly labeled control | M1 done; Tasks 1/2/4 are published feature-only; Task 8 storage chronological TDD was accepted at exact `d3a29b3`; continue Tasks 3 → 5 → 6 → 7 → 9 under strict TDD |
| §2.6 | Systematic debugging | Task 1 runner fix; Task 9 known numerical guards | `RunnerTest`; Task 9 RED-first evidence in `docs/execution-ledger.md` (commits `d4dfe0c`, `4d0ab07`, `8cd6e3d`) | M1 examples done; apply as needed M2–M9 |
| §2.7 | Independent review | M1 audit F1–F5 and roadmap P01–P13; M2 Tasks 1/2 in ADR-0016/0017 and Task 4 in ADR-0018 | P01 review clean at `13eeb3a`; Task 1 turn 4 accepted `b4452dc`; Task 2 turn 1 rejected `64d7e4f` with 3 Important, turn 2 accepted remediated `09d4002` with 0 Critical / 0 Important / 0 new Minor and closed all three | Tasks 1/2/4 are published feature-only; Task 8 storage was independently accepted at exact `d3a29b3` with 0 Critical/0 Important/0 Minor; slice-19 exact `f0922026` was D1-rejected/not authorised as a tip and slice-20 docs await fresh exact-SHA review; six Task 1 Minors, the Task 2 disclosure Minor, and external reviews remain open |
| §2.8 | Verification | Master execution checks; M2 ADRs 0016–0018 | `42be3af` 55/929; `13eeb3a` 56/934 plus decimal schedules/1,359 postings and runner-exit checks; Task 1 candidate 220/3972; Task 2 publication 251/4496 plus isolated parser redo 229/4049, Task 4 historical candidate 461/5529, and labeled local evidence | P01 is verified/published on main `5109e60`; Tasks 1/2/4 and Task 8 storage are verified/published feature-only at exact SHAs; target-host and independent external verification remain open |
| §2.9 | Long-running persistent state | Task 8 `docs/` state files | Status, ledger, ADRs, traceability, model and limitations exist | M1 set done; maintain M2–M9 |
| §3 | Product positioning and non-goals | M2/M9 tasks; UI, translations, user documentation | M2 scope acceptance; M9 claims/content review | Designed in M1; planned M2–M9 |
| §4 | Fourteen-module product inventory | Module rows below; `src/Domain/`, `src/Application/` | Module-level acceptance tests in each named milestone | M1 foundations only; modules planned M2–M7 |
| §4 module 1 | Dashboard | M2; `src/Application/Reporting/`, `templates/` | Planned dashboard integration/accessibility tests | planned M2 |
| §4 module 2 | Household | M2; `src/Domain/Household/` | Planned household unit/integration tests | planned M2 |
| §4 module 3 | Assets & Liabilities | M2; `src/Domain/Household/` | Planned balance-sheet and valuation tests | M1 identity only; full module planned M2 |
| §4 module 4 | Real Estate | M2–M4; `src/Domain/Property/` | Planned property, rental, acquisition and sale tests | M1 acquisition calculator only; planned M2–M4 |
| §4 module 5 | Financing | M2–M4; `src/Domain/Finance/Mortgage/` | Planned multi-loan/event/invariant tests | M1 annuity foundation; planned M2–M4 |
| §4 module 6 | Financing Offers | M4; `src/Domain/Offer/` | Planned offer versioning/comparison tests | planned M4 |
| §4 module 7 | Investments | M2; `src/Domain/Investment/`, shared `src/Domain/Finance/Investment/` | Planned portfolio/fee/tax/withdrawal tests | M1 projector only; full module planned M2 |
| §4 module 8 | Pension & Retirement Assets | M5; `src/Domain/Pension/` | Planned contract/restriction/retirement tests | planned M5 |
| §4 module 9 | Life Planning | M2/M5; `src/Domain/Household/` | Planned scheduled-event tests | planned M2/M5 |
| §4 module 10 | Scenarios | M2–M6; `src/Domain/Scenario/` | Planned duplication/comparison/isolation tests | planned M2–M6 |
| §4 module 11 | Risk & Sensitivity Analysis | M6; `src/Domain/Finance/` sensitivity/stress classes | Planned stress/sensitivity reference tests | planned M6 |
| §4 module 12 | Advisory Preparation | M7; `src/Application/Advisory/` | Planned questionnaire/checklist/dossier tests | planned M7 |
| §4 module 13 | Reports | M7; `src/Infrastructure/Reporting/` | Planned genuine-format and content tests | planned M7 |
| §4 module 14 | Session & Version History | M3; `src/Infrastructure/Persistence/` | Planned session/recovery/immutability integration tests | planned M3 |
| §5 | Mandatory ALL-INKL production environment | M8/M9; `docs/hosting-verification.md`, `DEPLOYMENT.md` | Planned KAS capability checklist and target-host verification | Constraints adopted M1; verification planned M8/M9 |
| §6 | Modular architecture and authoritative PHP engine | M2–M7; `src/Http/`, `src/Application/`, `src/Infrastructure/` | Planned layering, integration, and no-DB-in-loop checks | M1 foundation done; full architecture planned M2–M7 |
| §7 | Responsive professional design | M2; `public/assets/`, `templates/` | Planned responsive, keyboard, contrast, and browser checks | planned M2; final review M9 |
| §8 Quick | Quick mode on the canonical model | M2; `src/Application/`, `templates/` | Planned mode-switch/data-preservation tests | planned M2 |
| §8 Guided | Adaptive Guided mode | M2 foundation/M7 questionnaire; `src/Application/` | Planned adaptive-flow and data-preservation tests | planned M2/M7 |
| §8 Expert | Expert mode on the canonical model | M2; `src/Application/`, `templates/` | Planned expert-input and mode-switch tests | planned M2 |
| §9 | Internationalisation and locale-aware parsing | M2 Task 2 `src/Infrastructure/I18n/`, `src/bootstrap.php`, `templates/page.php`, `translations/de/`, `translations/en/`; later M3/M7/M9 surfaces | NumberParser 9/77, NumberFormatter 3/35, LocaleNegotiator 8/35, Translator 7/175, pipeline 31/1029, full 251/4496; general precision/grouped integers, exact cents, intl/forced fallback, bounded headers, CSRF switch and exact dictionary parity | Task 2 published feature-only at `c57e852` after independent acceptance and clean-archive verification; current real-consumer dictionaries done, help/privacy/chart/checklist/report keys remain incremental with Task 3/7/M7 surfaces; actual no-intl/other-ICU, browser, ALL-INKL and external verification open |
| §10–§15 / M2 Task 4 | Schema-versioned canonical input snapshot, aggregate field-code validation, and JSON numeric boundary | M2 Task 4E `src/Domain/Model/`, `src/Infrastructure/Input/JsonSnapshotCodec.php`; application flows remain later tasks | Model directory **50 tests/190 assertions**, JSON integration **6/57**, full **461/5529**, all exit 0/stderr 0; exact canonical round-trip, missing versus zero/unknown/not-applicable, collection limits, deterministic issues, and integral/non-integral JSON floats | Task 4 increment accepted/published feature-only at exact `b17ab7b`; application integration remains later Tasks 3/5 and target-host/external verification remains open |
| §10 | Household finances | M2 Task 4 `src/Domain/Household/`; monthly flows remain Task 5 | Household directory **44 tests/163 assertions**, InputSnapshotValidator **21/84**, full **461/5529**, all exit 0/stderr 0; canonical inputs, provenance, zero/unknown and derived-expenditure labels | Task 4 input/validator increment accepted/published feature-only at exact `b17ab7b`; monthly cash flows remain Task 5 |
| §10.1 | Household and life planning | M2 Task 4 `BorrowerProfile.php`, `ScheduledEvent.php`, `Household.php`; behavior M2 Task 5/M5 | Anonymous profiles, ages, employment and dated events round-trip; duplicate IDs/references rejected in the **44/163** household directory | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; event behavior remains Tasks 5/M5 |
| §10.2 | Income classification | M2 Task 4 `IncomeSource.php`; cash flows Task 5 | `IncomeSourceTest` 6 tests/20 assertions, exit 0; all §10.2 types, recognition factors and availability dates; JSON integral-float round-trip covered in integration 6/57 | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; recognition/posting behavior remains Task 5 |
| §11 | Assets and liabilities | M2 Task 4 `Asset.php`, `Liability.php`; valuation/monthly identity later | `AssetTest` **7/20** and `LiabilityTest` 6/20, exit 0; restricted/conditional/pension exclusion, unknown states, and immediate-equity/not-applicable contradiction rejection tested | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; complete valuation/debt/net-wealth flows remain later work |
| §12 | Current housing situation | M2 Task 4 `HousingSituation.php`; scenario behavior Task 5 | `HousingSituationTest` **7 tests/32 assertions**, exit 0; rent identity, owner costs, explicit removal/overlap dates, and rental growth strictly > -1 | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; rent removal/overlap execution remains Task 5 |
| §13 | Existing real estate | M2 Task 4 `src/Domain/Property/`; advanced behavior M4 | Property directory **56 tests/264 assertions, exit 0/stderr 0**; multiple mortgages and distinct value/offer round-trip | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; valuation/sale/advanced property behavior remains M2/M4 and M4 entry is blocked |
| §14 | Complete property acquisition model | M2 Task 4 `Acquisition.php`, `AcquisitionDerivation.php`; construction/bridge/partial payments M4 | `AcquisitionTest` 8/40 and `AcquisitionDerivationTest` **18/87**, exit 0; full **461/5529, exit 0/stderr 0**; provenance matrix, non-applicable cost contributions, unknown/known targets, either-direction canonical aggregate rounding, conflicts and overflow; historical candidate metadata `0.3.1` | Task 4 derivation increment accepted/published feature-only at exact `b17ab7b`; construction/bridge/partial-payment behavior remains M4 and M4 entry is blocked |
| §15 | Complete investment model | M2 Task 4C `src/Domain/Investment/`; projection/comparison M2 Task 5/M6 | Investment directory **15 tests/65 assertions, exit 0/stderr 0**; full **461/5529**; multiple portfolios, explicit withdrawals/pauses, negative returns and nominal/effective separation round-trip | Task 4 input increment accepted/published feature-only at exact `b17ab7b`; fees/tax/posting/allocation/comparison behavior remains Tasks 5/M6 |
| §16 | Complete mortgage model | M2 Task 4 `src/Domain/Property/Mortgage.php`, `src/Domain/Finance/Mortgage/MortgageCapacity.php`; advanced behavior M4 | `MortgageTest` 6/30, `MortgageCapacityTest` **17/195**, `MortgageCapacityResultTest` **12/75**, and `MortgageResidualResultTest` **13/30**, exit 0; full **461/5529**; independent Decimal fixture 5/5 and PHP/Decimal cross-check 5/5 with residual/month-6 delta **0/0**; actual fixation probes, affirmative failure proof, canonical schedule verification, complete-log replay, and enforced work bounds | Task 4 engine increment accepted/published feature-only at exact `b17ab7b`; successor rates, refinancing/special repayments, and partial fixation periods remain M4 and M4 entry is blocked |
| §17 | Financing offer management | M4; `src/Domain/Offer/` | Planned offer CRUD/version/status/comparison tests | planned M4 |
| §18 | Financing components | M4; `src/Domain/Offer/`, `src/Domain/Finance/Financing/` | Planned linked-component and disbursement tests | planned M4 |
| §19 | Special repayment rights | M4; `src/Domain/Finance/Financing/` | Planned eligibility/limits/allocation tests | planned M4 |
| §20 | Building society combination financing | M4; `src/Domain/Offer/`, `src/Domain/Finance/` | Planned advance/allocation/settlement invariant tests | planned M4 |
| §21 | Financing offer comparison | M4/M7; `src/Domain/Offer/`, `src/Infrastructure/Reporting/` | Planned multi-offer references and report tests | planned M4/M7 |
| §22 | Collateral and securities | M4; `src/Domain/Offer/`, `src/Domain/Property/` | Planned collateral substitution/valuation tests | planned M4 |
| §23 | Supported retirement contracts | M5; `src/Domain/Pension/` | Planned contract-type coverage tests | planned M5 |
| §24 | Retirement contract data model | M5; `src/Domain/Pension/` | Planned schema/restriction/version tests | planned M5 |
| §25 | Retirement contract strategies | M5; `src/Domain/Pension/` | Planned contribution/suspension/strategy fixtures | planned M5 |
| §26 | Riester and Wohn-Riester | M5; `src/Domain/Pension/` rule adapters | Planned allowance/withdrawal/Wohnfoerderkonto tests with sources | planned M5 |
| §27 | Ruerup contracts | M5; `src/Domain/Pension/` rule adapters | Planned tax/cash-flow and restriction tests with sources | planned M5 |
| §28 | Occupational pensions | M5; `src/Domain/Pension/` rule adapters | Planned employer/contribution/restriction tests | planned M5 |
| §29 | Net salary integration | M5; `src/Domain/Pension/`, `src/Domain/Household/` | Planned salary-conversion and net-cash-flow tests | planned M5 |
| §30 | Retirement contracts vs property acquisition | M5; `src/Domain/Pension/`, `src/Domain/Property/` | Planned eligible-capital and no-double-counting tests | planned M5 |
| §31 | Retirement affordability | M5/M6; `src/Domain/Pension/`, `src/Domain/Finance/` | Planned retirement-income/affordability references | planned M5/M6 |
| §32 | Full deterministic monthly cash-flow simulation | M2–M6; `src/Domain/Finance/`, domain event adapters | Planned 1–50-year monthly flow/event/invariant tests | M1 formulas only; full engine planned M2–M6 |
| §33 Rental | Rental cash-flow formula and reserve separation | M2; `src/Domain/Property/`, `src/Domain/Finance/` | Planned rental/maintenance/reserve reference fixtures | planned M2 |
| §33 Property | Property transaction and debt-settlement rules | M2/M6; `src/Domain/Property/`, `src/Domain/Finance/` | Planned sale/cost/debt/net-wealth invariant tests | M1 simplified invariants only; planned M2/M6 |
| §34 | Surplus allocation and financing gaps | M2/M6; `src/Domain/Finance/`, `src/Application/` | Planned allocation/deficit/infeasibility tests | planned M2/M6 |
| §35 | Configurable tax modelling and sourced rules | M2–M6; `src/Domain/` tax-rule adapters | Planned pre/post-tax and rule-metadata tests | planned M2–M6; no tax-advice claim |
| §36 | Scenario management | M2/M6; `src/Domain/Scenario/` | Planned templates/duplication/comparison/common-baseline tests | planned M2/M6 |
| §37 | Property sale break-even | M6; `src/Domain/Finance/`, `src/Domain/Property/` | Planned break-even and non-existent-point fixtures | planned M6 |
| §38 | Affordability | M6; `src/Domain/Finance/`, `src/Application/` | Planned affordable/unaffordable/cash-deficit tests | planned M6 |
| §39 | Conservative lender perspective | M6; `src/Domain/Finance/` | Planned actual-vs-conservative comparison tests | planned M6 |
| §40 | Mortgage repayment vs investment | M6; `src/Domain/Finance/` | Planned independent comparison fixtures | planned M6 |
| §41 | Stress tests | M6; `src/Domain/Finance/` | Planned stressed-scenario and bounded-grid tests | planned M6 |
| §42 | Sensitivity analysis | M6; `src/Domain/Finance/` | Planned dimensions/results/resource-limit tests | planned M6 |
| §43 | Comprehensive financing consultation | M7; `src/Application/Advisory/` | Planned guided questionnaire/consultation preparation tests | planned M7 |
| §44 | Public development financing and grants | M4/M7; country-rule adapters, `src/Application/Advisory/` | Planned eligibility/source/version/limitation tests | planned M4/M7 |
| §45 | Document readiness checklist | M7; `src/Application/Advisory/` | Planned dynamic checklist/privacy tests | planned M7 |
| §46 | Dashboard | M2/M7; `src/Application/Controller/`, `templates/` | Planned dashboard figures/chart-alternative tests | planned M2/M7 |
| §47 | Professional report formats | M7; `src/Infrastructure/Reporting/` | M7 T4–T9 matrix of seven products × six genuine formats × two locales | planned M7 |
| §48 | Report content and reproducibility | M7; `src/Infrastructure/Reporting/` | Planned version/assumption/limitation/credential-exclusion tests | planned M7 |
| §49 | PDF reports | M7; `src/Infrastructure/Reporting/` | Planned independent PDF structure/readability checks | planned M7 |
| §50 | Markdown reports | M7; `src/Infrastructure/Reporting/` | Planned content/encoding/link and credential-exclusion tests | planned M7 |
| §51 | Spreadsheet reports | M7; `src/Infrastructure/Reporting/` | Planned XLSX/XLS reader checks and formula-injection tests | planned M7; legacy XLS decision explicit |
| §52 | JSON and CSV reports/imports | M3 foundations/M7 reports; `src/Infrastructure/` | M3 T7 session/version JSON and M7 T5 monthly/annual/comparison CSV tests | planned M3/M7 |
| §53 | Passwordless persistence core | M3; `src/Infrastructure/Persistence/`, `src/Http/` | Planned anonymous create/save/recover/delete integration tests | planned M3 |
| §54 | Persistent planning sessions | M3; `src/Infrastructure/Persistence/` | Planned recovery-ID/session/retention/deletion tests | planned M3 |
| §55 | Session recovery | M3; `src/Infrastructure/Security/`, `src/Http/` | Planned valid/invalid/expiry/fixation/cross-device tests | planned M3; verify M8 |
| §56 | Immutable version history | M3; `src/Infrastructure/Persistence/`; M1 policy in `FINANCIAL_MODEL.md` | Planned immutability/compare/restore/concurrency/labelling tests | M1 versioning policy documented; implementation planned M3 |
| §57 | MariaDB schema, migrations, and precision | M3; `migrations/`, `src/Infrastructure/Database/` | Planned portable SQL/migration/integrity/integration tests | M1 integer-cent rules done; database planned M3 |
| §58 | Security requirements and controls | M2 Task 1/2 implemented surfaces in `src/Http/`, `src/Infrastructure/Security/`, `src/Infrastructure/I18n/`, `src/bootstrap.php`; Task 4 input validation; Task 8 storage-only `src/Infrastructure/Session/WorkingState*` and redacted integration harness; M3/M7 surfaces; M8 verification | Task 2 pipeline 31/1029 and full 251/4496 cover bounded headers, CSRF switch rejection/persistence, session-key preservation, outer errors and redacted form tokens; Task 4 validator 21/84 and full 461/5529 cover canonical input issues; Task 8 remediated integration 44/643 and protocol 5/27 cover admission/CSRF ordering, strict native configuration, fixation resistance, isolation, generation-scoped close containment, expiry/logout precedence and recursive disclosure refusal; other injection/XSS/access/encryption coverage continues at relevant milestones | Tasks 1/2/4 and the Task 8 storage increment are published feature-only at exact `b17ab7b`/`d3a29b3`; whole Task 8/browser/wire acceptance is not claimed; legacy-harness disclosure Minor remains open; not M8, Apache, PHP 8.3, ALL-INKL, target-host, or external-review verification |
| §59 | Application-layer abuse/DDoS limits | M3/M8/M9; `src/Http/`, `OPERATIONS.md` | Planned abuse tests and separate provider-capability review | planned M3/M8/M9; no network-DDoS claim |
| §60 | Rate limiting | M2 Task 1 candidate `src/Http/Middleware/WorkloadLimitMiddleware.php`, `src/Infrastructure/Security/WorkloadCounterStore.php`; M3 `rate_limit_buckets`; M8 verification | `tests/integration/Http/WorkloadLimitTest.php` covers 429/`Retry-After`, expiry, 503/capacity, parallel atomicity, bounded counters, forwarding-header handling and raw-IP exclusion; candidate full suite 220/3972 | M2 file-backed foundation is in published feature history through `c57e852`; M3 database-backed/relevant-flow limits remain planned; M8 hardening and external verification remain open |
| §61 | Resource limits and maintenance mode | M2 Task 1 candidate in `config/host/php.ini`, `src/Http/`; remaining M2–M8 surfaces in `src/Application/`, `OPERATIONS.md` | M2 candidate request-framing/body-limit tests and 8M/64K local `cli-server` boundary probes; planned depth/item/horizon/report/time/concurrency limit tests | Request-body remediation is in published feature history through `c57e852`; host file is a template, native pre-application 413/header behavior and measured resource exhaustion remain open; other limits planned; verify M8/M9 |
| §62 | Privacy by design and retention | M2–M9; `templates/`, `translations/`, `src/Infrastructure/`, `PRIVACY.md`; Task 8 storage-only native-session graph | Task 8 isolated canary scans report zero outside hits/backups/public files and one agreed-store hit as counts only; idle/absolute expiry, logout and retired-cookie cleanup passed in remediated integration 44/643 (local CLI evidence); local-asset/log/retention/export/deletion/notice reviews remain planned | Storage-increment controls are independently accepted/published feature-only at exact `d3a29b3`, but evidence remains local CLI/direct tests; remaining privacy work is planned M2–M9, with no host-wide forensic, GDPR-compliance, real-browser, or expired-credential logout-success claim |
| §63 | Comprehensive automated verification | M2–M9; `tests/unit/`, `tests/integration/`, `tests/fixtures/` | Task 1/2 focused/integration/full-suite evidence, isolated parser redo 229/4049, Task 2 publication 251/4496, Task 4 historical candidate 461/5529 and labeled local SAPI evidence; Task 8 remediated protocol 5/27, codec 5/51, revision 4/52, integration 44/643, JSON 6/57, Task 1 boundary 20/448 and full 519/6304, all exit 0/stderr 0 on PHP 8.6.1 CLI; future feature/security/report/accessibility/performance evidence | Tasks 1/2/4 are published feature-only; Task 8 slices 01–18 have accepted chronological evidence at exact `d3a29b3`; slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; slice 20 is documentation-only and awaits fresh exact-SHA review; remaining M2–M9 verification and external review stay separate |
| §64 | Further independent fixtures and all invariants | M2–M6; `tests/fixtures/`, domain modules | Planned sale-vs-retain, multi-offer, bridge, Bauspar, restricted-pension, eligible-capital-release, contribution-suspension, and retirement-income derivations plus invariants; Task 8 storage redo reran all four existing scripts with exit 0/stderr 0, 5/5 derived capacity checks, nine zero-delta annuity rows, and 5/5 cross-runtime checks with 0/0 residual/month-6 deltas | A/B/C and M1 subset done; Task 8 rerun changed no engine/formula/fixture and proves no new financial behavior; remainder planned M2–M6; M9 review |
| §65 | Performance verification | M2–M9; `bin/`, `tests/`, benchmark documentation | Planned local benchmarks, query-count/loop checks, and distinct host measurements | No performance claim in M1; planned M2–M9 |
| §66 | Accessibility verification | M2/M7/M9; `templates/`, `public/assets/`, reports | Planned keyboard/screen-reader/contrast/mobile/report manual reviews | planned M2–M9; no scanner-only compliance claim |
| §67 | Operational maintenance | M3/M8/M9; `bin/`, `migrations/`, `OPERATIONS.md` | Planned CLI/migration/cleanup/integrity/backup/restore/cron tests | M1 test CLI only; remainder planned M3–M9 |
| §68 | Deployment package | M8/M9; deployment scripts and `DEPLOYMENT.md` | Planned package-content/secret-exclusion and installation checks | planned M8/M9 |
| §69 | Bilingual ALL-INKL deployment documentation | M9; `DEPLOYMENT.md`, `DEPLOYMENT.de.md` | Planned step-by-step bilingual and target-KAS verification | planned M9 |
| §70 | Complete project documentation set | M2–M9; root documentation and `docs/` | Task 1/2 ADR-0016/0017, Task 4 ADR-0018, and Task 8 storage-only ADR-0019 with review-remediation ledger, status, traceability, corrected `run()` PHPDoc, and explicit M3 deferral; planned formula/source/version/security/operations/release/known-limitation reviews | Task 4 exact `b17ab7b` and Task 8 storage documentation exact `d3a29b3` are published feature-only; slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; the slice-20 publication-documentation set remains local and requires fresh exact-HEAD independent review before any publication; remainder planned M2–M9 |
| §71 | Licensing and dependency inventory | M8/M9; `LICENSE`, dependency/licence inventory | Planned licence preservation and dependency review | Existing Apache-2.0 preserved in M1; inventory/review planned M8/M9 |
| §72 | Milestone delivery | M1/P01 primitives; M2 Tasks 1/2 published feature-only through historical `c57e852`; Task 4 exact `b17ab7b` accepted/published feature-only; Task 8 storage exact `d3a29b3` accepted/published feature-only; integrated M2 simulation remains planned under D-M2.1 (`2026-12-31T23:47:28.988Z`) | M2 branch from `5109e60`; baseline 56/934; Task 1 candidate 220/3972; Task 2 clean archive/publication 251/4496; Task 4 historical candidate 461/5529 and accepted base `b17ab7b`; Task 8 storage base 461/5529 and accepted full 519/6304; live feature `d3a29b3`, main `5109e60`; ADR-0016–0019 and execution ledger | Tasks 1/2/4 and the Task 8 storage increment are published feature-only only; whole Task 8/M2 remain unaccepted; slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; slice-20 publication docs are local pending exact-SHA review; next is that documentation review then Task 3 → 5 → 6 → 7 → 9; M4 entry remains blocked and later integrated work is unfinished |
| §73 | Final acceptance criteria | M9; complete source/tests/docs and this matrix | Planned criterion-by-criterion evidence with external-verification labels | Not claimed complete; planned M9 |
| §74 | Final delivery and honest readiness assessment | M9; complete delivery package and documentation | Planned implemented/verified/unverified/blocked/owner-confirmation assessment | M1 artifacts are partial only; final delivery planned M9 |
| §75 | Start-now instructions and authoritative baseline | M1 initiation; all later milestone plans | M1 skills/repository/design/plan evidence; future baseline-change review | Initiation done; complete delivery planned M2–M9 |

## M2 Task 8 storage-only requirement evidence — accepted/published feature-only, not whole Task 8

Exact base `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e`; storage code/test HEAD
`d0e90188aa47cf9fa52353f7442bd2e1487df024`; accepted documentation HEAD
`d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`. Independent review accepted chronological TDD
and storage only with **0 Critical/0 Important/0 Minor** and authorised only that SHA. A
non-force push at pre-push verification timestamp `2027-01-01T19:55:16.240Z` (UTC)
fast-forwarded feature `b17ab7b..d3a29b3`; post-push live feature is exactly `d3a29b3` and main
remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Task 4 exact `b17ab7b` was already
accepted/published feature-only. Task 8 rejected `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e`
and `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` were not authorised as candidate HEADs/tips; both
are reachable ancestors of `d3a29b3` (**9/2 later commits**), neither is reachable from main, and
ancestor reachability is not acceptance. Old-line `8de2f779`, `33dd1202`, and `d1d7100b` are not
reachable from live feature `d3a29b3` or main and are not clean-redo ancestry. Evidence below is
local PHP 8.6.1 CLI/redacted-harness evidence, not target-host/external proof. Slice-19 exact
`f0922026e4babb08bb1d0862d6aa933227174787` was D1-rejected and was not authorised as a tip; slice
20 is the new local correction pending fresh independent exact-SHA review/authorization.

Whole Task 8/M2 remain unaccepted; browser timer debounce, wire-cookie/real-browser behavior,
and real end-to-end anonymous calculation remain Tasks 3/5/9. M3 controller-phase mapping is
mandatory before real Tasks 3/5 controllers. Non-array evidence is direct composed-guard only;
expired-credential logout success is not claimed; M4 entry remains blocked. Next is the slice-20
D1-correction review, then Task 3 → 5 → 6 → 7 → 9 under strict TDD and exact-SHA review.

| Storage requirement | Source / focused evidence | Observed result and boundary |
|---|---|---|
| Private native anonymous session, strict cookies, limited keys | `SessionConfig`, `SessionBoundaryMiddleware`, `WorkingStateStore`; `WorkingStateTest::testStrictCookieParametersPrivateStoreAndFixationResistance` and surviving-state unknown-key tests | Private 0700 store outside `public/`; cookie-only strict mode and Secure/HttpOnly/SameSite=Strict INI configuration; fixation ID regenerated; top-level/nested unknown keys rejected after expiry cleanup but before working-state/activity mutation. Actual wire headers/browsers remain deferred |
| Defaults, expiry, logout, isolation, no durable copy | Reused Task 1 configuration/tests plus `testIdleExpiryAndInsideWindowControl`, `testAbsoluteExpiryWithFreshIdleActivity`, `testLogoutCleanupAndRetiredCookieNonResurrection`, `testCrossClientIsolation`, `testCanaryScansReportNoOutsideCopyAndNoBackups` | Idle 1800/absolute 28800/cleanup 100 and inclusive boundaries verified; retired files stay absent; two clients remain isolated; isolated canary scans report counts only with zero outside/backup/public copies. No host-wide or MariaDB/forensic claim |
| Canonical complete/incomplete snapshot and switching | `WorkingStateCodec`, `JsonSnapshotCodec`, shared bootstrap graph; codec 5/51 and integration round-trip/mode/locale tests | Bounded 65,536-byte/depth-32 decode, aggregate `isValid()`, `InputSnapshot` restoration and strict array/byte comparison; floats/provenance/unknown values survive; valid incomplete input is not forced complete; null preserves and no clear exists; mode-only initial state passes |
| Rejection before mutation | Codec structural/non-canonical/bound tests; integration stale CAS, oversized, invalid sequence/mode/locale, revision overflow and unknown-key tests | Fixed-safe categories; original canonical bytes/mode/revision remain unchanged in the store operation; oversized otherwise-valid input and codec-accepted non-canonical bytes fail closed |
| Revision/CAS/pure freshness | `WorkingStateRevision` unit 4/52; integration CAS/no-op/overflow and separate-process proof | Actual snapshot OR mode mutation increments once; identical writes/locale-only switches preserve revision; cap 9007199254740991; expected revision revalidated under the native lock; freshness requires revision AND client-sequence equality with latest-known pair, not cross-tab server currency |
| Generation-scoped simulation close containment | `readForSimulation`, kernel-owned `CsrfTokenProvider` generation, `SessionClosePort`, `NativeSessionClose`; distinct-Request reopen and two-handle/one-process controls plus stale/corrupt/close-failure tests | Validated request-local copy; CSRF admission revoked before one checked close per genuine kernel generation in `finally`; spy starts only after lock release; false/throw/warning produces fixed-safe UNKNOWN; distinct Request objects cannot bypass a closed generation, while a later genuine generation can write with the same cookie/CSRF/revision |
| Separate-process stale response | `testSeparateProcessCommitWinsWhileSimulationResponseIsStale` and interactive redacted harness | A revision 1 remains blocked after close; B commits revision 2; A evaluates stale and final read contains only revision 2/canonical B bytes, one session file and zero backups. Real browser debounce/E2E remains deferred |
| Composition and legacy compatibility | `src/bootstrap.php`; `testLegacyThreeArgumentRouteRegistrarRemainsCompatible`, `testDefaultNativeCloseCompositionNeedsNoTestSubstitution` | One shared validator/codec/store graph is registrar argument four; three-argument closures still run; default real native close persists canonical bytes; no Domain/engine/`EngineVersion` change |
| Disclosure controls | `WorkingStateHarnessProtocol` shared child/parent schema; protocol 5/27; private-pipe clients and count-only scans | Exact recursive allowlist, sensitive-key recursion, fixed values/bounds and private credentials/canaries; raw stderr is not printed. New tests do not directly invoke/rely on legacy harnesses; their existing disclosure Minor remains open |
| Verification and fixtures | Chronological slices 01–19 plus documentation-only slice 20; focused integration 44/643, Task 1 boundary 20/448, full 519/6304, independent exact-`d3a29b3` review, D1 reachability evidence, and fixture scripts | Focused/full commands exited 0 with empty stderr; slices 07/08 are immediate-pass controls, not RED; slices 10–14 and 17 have intended RED/GREEN evidence; slices 18/19/20 are documentation-only. Exact `d3a29b3` chronological TDD/storage was independently accepted with 0 Critical/0 Important/0 Minor and published feature-only. Slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; slice 20 pre-edit full passed 519/6304 and its post-edit/final sidecars are recorded in slice-20 evidence. No mutation testing or whole-task acceptance claim |
| Expiry cleanup and activity-touch precedence | `SessionMiddleware::enforceExpiry(false)`, `touchActivity()`, `SessionBoundaryMiddleware`; idle/absolute expired-corrupt probes and original unexpired invalid-state controls | Fresh/corrupt/future/expired cleanup runs before validation without touching valid unexpired activity; surviving corrupt state is rejected before activity/CSRF/controller with timestamps preserved; expiry is rechecked before the legacy touch. Expired-corrupt state regenerates with old file absent and no snapshot resurrection |
| Exact logout and CSRF precedence | Bootstrap non-array guard BEFORE the exact `POST /logout` early return; only array-valued working-state validation is bypassed. Surviving unexpired corrupt top-level/nested logout, invalid/missing CSRF, retired-cookie, lookalike-path, and non-array composed-closure tests | Scalar/integer/object state receives fixed `invalid_state`/`REJECTED` on exact logout and ordinary GET. Surviving UNEXPIRED corrupt ARRAY state with valid CSRF can still be destroyed and retired cookies cannot resurrect it; invalid/missing CSRF remains 403 without destruction; POST `/logout/` and GET `/logout` remain guarded. Expiry regeneration precedes CSRF and can clear expired credentials, so expired-credential logout success is not promised. Expiry, CSRF, and checked destruction are never bypassed |
| Non-array fixed-safe categorization (M1) | Explicit bootstrap/store `is_array` guards, with the bootstrap guard before the exact-logout return; direct real store validation and actual composed bootstrap closure probes with scalar/integer/object values on ordinary GET and exact POST `/logout` | Fixed `invalid_state`/`REJECTED` on both paths, no session start or native file; array-valued corrupt-logout behavior is unchanged. **Limit:** direct real guard invocations only; no native-file/full-kernel non-array route was established and no production fault hook was added |
| Public result data minimization (M2) | `WorkingStateStore` public result shapes/result helper; private native/test-boundary harness evidence and `publicSnapshotJsonExcluded` boolean | Public write/read results exclude raw `snapshot_json`; restored InputSnapshot, canonical bytes, floats, and provenance still round-trip. Raw JSON is retained only for private CAS/storage and is not emitted in stdout |
| Controller-phase exception mapping (M3) | Production `WorkingStateException` → Response mapping for CAS/admission/close UNKNOWN | **NOT IMPLEMENTED OR VERIFIED / DEFERRED to Tasks 3/5.** Mandatory before real controllers are exposed. Harness catches and pre-expiry headers are not proof of production controller-phase mapping |
| Whole Task 8 acceptance | Real anonymous calculation, real browser timer debounce, wire-cookie/real-browser behavior | **NOT IMPLEMENTED / DEFERRED to Tasks 3/5/9.** Exact `d3a29b3` storage-only feature publication does not accept whole Task 8/M2, main, M4, production readiness, hosting, external verification, security certification, or GDPR. Slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; slice 20 remains local pending fresh independent exact-SHA review/authorization |

Task 1 pre-controller C/COMPLETE telemetry does not include controller-phase native
close; `RouteWorkload` bounds simulation work, not native session I/O. Native close
serializes the whole admitted session, including Task 1 activity/CSRF changes. The
array-valued working-state guard is opt-in for `/working-state/` and resumed `working_state`,
runs after expiry cleanup and before rechecked activity touch/CSRF/controller, and is skipped
only for exact `POST /logout`. Non-array rejection occurs BEFORE that bypass and is never
skipped. Expiry regeneration precedes CSRF and can clear expired credentials; valid-CSRF
corrupt-logout evidence applies to surviving unexpired ARRAY state; expired-credential logout
success is not claimed. Legacy Task 1 routes without working state retain their previous behavior.
Production controller-phase exception mapping remains deferred (M3), M4 entry remains blocked,
and local PHP 8.6.1 CLI evidence is not target-host/external evidence.

## Traceability maintenance rule

Each milestone must replace planned rows with links to actual tasks, source files, test
classes, commands, results, and commit hashes. External or target-host verification must
be labelled separately from local evidence. No row may be marked done solely because a
document or placeholder exists.
