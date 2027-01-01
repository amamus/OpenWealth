# OpenWealth Requirements Traceability

- **Baseline:** `MasterImplementationPrompt.md` (§ references below)
- **Design:** `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`
- **Updated:** 2027-01-01T14:56:09.777Z (UTC), M2 Task 4 local slices 4A–4D verified at 374 tests/5086 assertions; engine `0.3.0` candidate documented; no Task 4 acceptance or publication claimed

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
Every later task remains uncompleted. Local Task 4 slices 4A–4D now contain canonical
household/property/investment inputs, acquisition derivation, and bounded MortgageCapacity
with engine `0.3.0` metadata; the aggregate InputSnapshot validator, independent review,
and publication remain outstanding. These local slices are not whole-Task-4 evidence.
Six Task 1 Minor items, the Task 2 legacy-harness disclosure Minor, and all external
gates remain explicit.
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
| §2.4 | Controlled execution mode | M1 Tasks 1–9 plus cleanup `536c55e`; M2 Task 1/2 candidates in ADR-0016/0017; `docs/execution-ledger.md` | M1 task commits/reports and M2 remediation/Task 2 RED/GREEN, full-suite, review, and publication evidence summarized in ledger | M1 done; M2 Task 1 and Task 2 candidates accepted for the feature branch with Task 4 handoff; later milestones planned |
| §2.5 | Test-driven development | M1 engine classes; M2 candidates `src/Http/`, `src/Infrastructure/`; `tests/unit/`, `tests/integration/` | M1 ledger evidence, M2 remediation and Task 2 focused RED/GREEN records; invalid original parser loading RED expressly withdrawn and replaced by isolated fresh-implementer redo `92ed327`; query/logout characterization explicitly labeled control | M1 done; Task 1/2 candidates have focused/full-suite evidence and honest corrected records; continue remaining M2–M9 tasks |
| §2.6 | Systematic debugging | Task 1 runner fix; Task 9 known numerical guards | `RunnerTest`; Task 9 RED-first evidence in `docs/execution-ledger.md` (commits `d4dfe0c`, `4d0ab07`, `8cd6e3d`) | M1 examples done; apply as needed M2–M9 |
| §2.7 | Independent review | M1 audit F1–F5 and roadmap P01–P13; M2 Task 1/2 candidates in ADR-0016/0017 | P01 review clean at `13eeb3a`; Task 1 turn 4 accepted `b4452dc`; Task 2 turn 1 rejected `64d7e4f` with 3 Important, turn 2 accepted remediated `09d4002` with 0 Critical / 0 Important / 0 new Minor and closed all three | Task 1 and Task 2 feature-branch candidate gates passed with Task 4 handoff; six Task 1 Minors plus the Task 2 disclosure Minor remain deferred and external reviews open |
| §2.8 | Verification | Master execution checks; M2 candidates ADR-0016/0017 | `42be3af` 55/929; `13eeb3a` 56/934 plus decimal schedules/1,359 postings and runner-exit checks; Task 1 candidate 220/3972; Task 2 candidate 251/4496 plus isolated parser redo 229/4049 and labeled local evidence | P01 verified/published on main `5109e60`; Task 1/2 candidates verified locally and independently accepted; exact-HEAD clean-archive/live-ref publication evidence, target hosts and independent external verification remain open |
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
| §9 | Internationalisation and locale-aware parsing | M2 Task 2 `src/Infrastructure/I18n/`, `src/bootstrap.php`, `templates/page.php`, `translations/de/`, `translations/en/`; later M3/M7/M9 surfaces | NumberParser 9/77, NumberFormatter 3/35, LocaleNegotiator 8/35, Translator 7/175, pipeline 31/1029, full 251/4496; general precision/grouped integers, exact cents, intl/forced fallback, bounded headers, CSRF switch and exact dictionary parity | Task 2 candidate `09d4002` independently accepted; current real-consumer dictionaries done, help/privacy/chart/checklist/report keys remain incremental with Task 3/7/M7 surfaces; actual no-intl/other-ICU, browser, ALL-INKL and external verification open |
| §10 | Household finances | M2 Task 4 local `src/Domain/Household/`; monthly flows remain Task 5 | Household directory 42 tests/159 assertions, exit 0; canonical inputs, provenance, zero/unknown and derived-expenditure labels | Local input candidate only; aggregate validator and monthly cash flows unfinished |
| §10.1 | Household and life planning | M2 Task 4 local `BorrowerProfile.php`, `ScheduledEvent.php`, `Household.php`; behavior M2 Task 5/M5 | Anonymous profiles, ages, employment and dated events round-trip; duplicate IDs/references rejected in the 42/159 household directory | Local input candidate only; event behavior planned M2 Task 5/M5 |
| §10.2 | Income classification | M2 Task 4 local `IncomeSource.php`; cash flows Task 5 | `IncomeSourceTest` 6 tests/20 assertions, exit 0; all §10.2 types, recognition factors and availability dates | Local input candidate only; recognition/posting behavior planned Task 5 |
| §11 | Assets and liabilities | M2 Task 4 local `Asset.php`, `Liability.php`; valuation/monthly identity later | `AssetTest` 6/19 and `LiabilityTest` 6/20, exit 0; restricted/conditional/pension exclusion and unknown states tested | Local input candidate only; complete valuation/debt/net-wealth flows planned |
| §12 | Current housing situation | M2 Task 4 local `HousingSituation.php`; scenario behavior Task 5 | `HousingSituationTest` 6 tests/29 assertions, exit 0; rent identity, owner costs and explicit removal/overlap dates | Local input candidate only; rent removal/overlap execution planned Task 5 |
| §13 | Existing real estate | M2 Task 4 local `src/Domain/Property/`; advanced behavior M4 | Complete Property directory **41 tests/189 assertions, exit 0/stderr 0**; multiple mortgages and distinct value/offer round-trip | Local input candidate only; valuation/sale/advanced property behavior planned M2/M4 |
| §14 | Complete property acquisition model | M2 Task 4 local `Acquisition.php`, `AcquisitionDerivation.php`; construction/bridge/partial payments M4 | `AcquisitionTest` 8/40 and `AcquisitionDerivationTest` 8/31, exit 0; working-tree full suite **374/5086, exit 0/stderr 0**; fixed-cent and M1 aggregate-rate directions, conflicts, unknowns and overflow; introduced in local `0.2.0`, current result metadata `0.3.0` | Local derivation candidate only; Task 4 acceptance and M4 behavior remain open |
| §15 | Complete investment model | M2 Task 4C local `src/Domain/Investment/`; projection/comparison M2 Task 5/M6 | Investment directory **15 tests/65 assertions, exit 0/stderr 0**; working-tree full suite **374/5086**; multiple portfolios, explicit withdrawals/pauses, negative returns and nominal/effective separation round-trip | Local input candidate only; fees/tax/posting/allocation/comparison behavior remains planned M2/M6 |
| §16 | Complete mortgage model | M2 Task 4 local `src/Domain/Property/Mortgage.php`, `src/Domain/Finance/Mortgage/MortgageCapacity.php`; advanced behavior M4 | `MortgageTest` 6/27 and `MortgageCapacityTest` **11/130**, exit 0; working-tree full suite **374/5086**; independent Decimal capacity fixture 5/5; capped residuals, early payoff, one-cent boundaries, infeasible/fixation/policy states and work bounds | Local engine `0.3.0` candidate only; successor rates, refinancing/special repayments and partial fixation periods remain open M4 |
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
| §58 | Security requirements and controls | M2 Task 1/2 candidates in `src/Http/`, `src/Infrastructure/Security/`, `src/Infrastructure/I18n/`, `src/bootstrap.php`; M3/M7 surfaces; M8 verification | Task 2 pipeline 31/1029 and full 251/4496 cover bounded headers, CSRF switch rejection/persistence, session-key preservation, outer errors and redacted form tokens; other injection/XSS/access/encryption coverage continues at relevant milestones | Task 1/2 candidates independently accepted for the feature branch only; legacy-harness disclosure Minor remains open; not M8, browser, Apache, PHP 8.3, ALL-INKL or external-review verification |
| §59 | Application-layer abuse/DDoS limits | M3/M8/M9; `src/Http/`, `OPERATIONS.md` | Planned abuse tests and separate provider-capability review | planned M3/M8/M9; no network-DDoS claim |
| §60 | Rate limiting | M2 Task 1 candidate `src/Http/Middleware/WorkloadLimitMiddleware.php`, `src/Infrastructure/Security/WorkloadCounterStore.php`; M3 `rate_limit_buckets`; M8 verification | `tests/integration/Http/WorkloadLimitTest.php` covers 429/`Retry-After`, expiry, 503/capacity, parallel atomicity, bounded counters, forwarding-header handling and raw-IP exclusion; candidate full suite 220/3972 | M2 file-backed foundation is included in whole-Task-1 candidate `b4452dc`; M3 database-backed/relevant-flow limits remain planned; M8 hardening and external verification remain open |
| §61 | Resource limits and maintenance mode | M2 Task 1 candidate in `config/host/php.ini`, `src/Http/`; remaining M2–M8 surfaces in `src/Application/`, `OPERATIONS.md` | M2 candidate request-framing/body-limit tests and 8M/64K local `cli-server` boundary probes; planned depth/item/horizon/report/time/concurrency limit tests | Request-body remediation candidate accepted at `1644c07`; host file is a template, native pre-application 413/header behavior and measured resource exhaustion remain open; other limits planned; verify M8/M9 |
| §62 | Privacy by design and retention | M2–M9; `templates/`, `translations/`, `src/Infrastructure/`, `PRIVACY.md` | Planned local-asset/log/retention/export/deletion/notice reviews | planned M2–M9; no GDPR-compliance claim |
| §63 | Comprehensive automated verification | M2–M9; `tests/unit/`, `tests/integration/`, `tests/fixtures/` | Task 1/2 focused/integration/full-suite evidence, isolated parser redo 229/4049, current candidate 251/4496 and labeled local SAPI evidence; future feature/security/report/accessibility/performance evidence | M1 runner/foundation tests done; M2 Task 1/2 candidates are partial evidence only; remainder planned M2–M9 with external verification separate |
| §64 | Further independent fixtures and all invariants | M2–M6; `tests/fixtures/`, domain modules | Planned sale-vs-retain, multi-offer, bridge, Bauspar, restricted-pension, eligible-capital-release, contribution-suspension, and retirement-income derivations plus invariants | A/B/C and M1 subset done; remainder planned M2–M6; M9 review |
| §65 | Performance verification | M2–M9; `bin/`, `tests/`, benchmark documentation | Planned local benchmarks, query-count/loop checks, and distinct host measurements | No performance claim in M1; planned M2–M9 |
| §66 | Accessibility verification | M2/M7/M9; `templates/`, `public/assets/`, reports | Planned keyboard/screen-reader/contrast/mobile/report manual reviews | planned M2–M9; no scanner-only compliance claim |
| §67 | Operational maintenance | M3/M8/M9; `bin/`, `migrations/`, `OPERATIONS.md` | Planned CLI/migration/cleanup/integrity/backup/restore/cron tests | M1 test CLI only; remainder planned M3–M9 |
| §68 | Deployment package | M8/M9; deployment scripts and `DEPLOYMENT.md` | Planned package-content/secret-exclusion and installation checks | planned M8/M9 |
| §69 | Bilingual ALL-INKL deployment documentation | M9; `DEPLOYMENT.md`, `DEPLOYMENT.de.md` | Planned step-by-step bilingual and target-KAS verification | planned M9 |
| §70 | Complete project documentation set | M2–M9; root documentation and `docs/` | Task 1/2 ADR-0016/0017, ledger, status, traceability, README, and threat-model reconciliation; planned formula/source/version/security/operations/release/known-limitation reviews | M1 set done; Task 1/2 candidate documentation accepted at their reviewed heads; this Task 2 status package requires exact-HEAD publication review; remainder planned M2–M9 |
| §71 | Licensing and dependency inventory | M8/M9; `LICENSE`, dependency/licence inventory | Planned licence preservation and dependency review | Existing Apache-2.0 preserved in M1; inventory/review planned M8/M9 |
| §72 | Milestone delivery | M1/P01 primitives; M2 Task 1 candidate `b4452dc` and Task 2 candidate `09d4002`; integrated M2 simulation remains planned under D-M2.1 (`2026-12-31T23:47:28.988Z`) | M2 branch from `5109e60`; baseline 56/934; Task 1 candidate 220/3972; Task 2 candidate 251/4496; ADR-0016/0017, execution ledger, and independent reviews | M2 entry and Task 1/2 feature-branch candidate gates passed with Task 4 handoff; later tasks remain unfinished and live main remains `5109e60` |
| §73 | Final acceptance criteria | M9; complete source/tests/docs and this matrix | Planned criterion-by-criterion evidence with external-verification labels | Not claimed complete; planned M9 |
| §74 | Final delivery and honest readiness assessment | M9; complete delivery package and documentation | Planned implemented/verified/unverified/blocked/owner-confirmation assessment | M1 artifacts are partial only; final delivery planned M9 |
| §75 | Start-now instructions and authoritative baseline | M1 initiation; all later milestone plans | M1 skills/repository/design/plan evidence; future baseline-change review | Initiation done; complete delivery planned M2–M9 |

## Traceability maintenance rule

Each milestone must replace planned rows with links to actual tasks, source files, test
classes, commands, results, and commit hashes. External or target-host verification must
be labelled separately from local evidence. No row may be marked done solely because a
document or placeholder exists.
