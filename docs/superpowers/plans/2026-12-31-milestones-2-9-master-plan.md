# Milestones 2–9 — Master Implementation Plan (Roadmap)

**Date:** 2026-12-31
**Status:** Master roadmap plus eight task-oriented milestone implementation plans.
These plans are not implementation evidence. D-M2.1–D-M2.5 were owner-confirmed at
`2026-12-31T23:47:28.988Z` (ADR-0008); later milestone decisions remain concrete
**planning baselines requiring confirmation**, not approved decisions. Before executing
each later milestone, confirm or amend its baselines and refine any task that needs a
detailed spec; implementation still follows the §15 cycle, strict TDD, isolated
worktrees, and independent review.

**Goal:** Decompose `MasterImplementationPrompt.md` milestones M2–M9 into planned
workstreams, dependencies, deliverables, decision gates, verification criteria, and
individual task-oriented implementation plans so no requirement is lost.

**Spec references (authoritative):**
- `MasterImplementationPrompt.md` — authoritative requirements baseline (§73 acceptance criteria, §74 claim honesty).
- `docs/superpowers/specs/2026-12-31-openwealth-master-design.md` — draft master design with recorded D1–D5 decisions (module-to-milestone mapping, §15 cycle).
- `docs/superpowers/plans/2026-12-31-milestone-1-foundation.md` — M1 plan (completed, merged).
- `docs/requirements-traceability.md` — live status matrix (updated every milestone).

## Individual milestone plans

1. [M2 — Initial usable application](2026-12-31-milestone-2-initial-usable-application.md)
2. [M3 — Persistent planning sessions](2026-12-31-milestone-3-persistent-sessions.md)
3. [M4 — Advanced financing](2026-12-31-milestone-4-advanced-financing.md)
4. [M5 — Retirement planning](2026-12-31-milestone-5-retirement-planning.md)
5. [M6 — Decision analysis](2026-12-31-milestone-6-decision-analysis.md)
6. [M7 — Advisory preparation and reports](2026-12-31-milestone-7-advisory-preparation-and-reports.md)
7. [M8 — Security and production hardening](2026-12-31-milestone-8-security-and-production-hardening.md)
8. [M9 — Final verification and delivery](2026-12-31-milestone-9-final-verification-and-delivery.md)

Each individual plan contains its entry conditions, planning baselines, global
constraints, task dependency graph, concrete file targets, TDD steps, verification
commands, and milestone definition of done.

**Audit baseline (2027-01-01)**

- GitHub main at `1444141` contains the M1 implementation from `0d371d5`
  and planning documents. Engine 0.1.0 remains the baseline there.
- Local candidate `0254513` contains F1–F5 and engine 0.1.1. Historical
  results (55 tests, 929 assertions) apply to that candidate only.
- **P01 blocks M2.** Obtain separate integration authorisation. Reconcile
  overlapping project-state documents, preserve this roadmap, then check the
  integrated SHA and engine version. Run `php bin/test` and
  `python3 tests/fixtures/verify_annuity.py`. Require all existing cases,
  nine decimal schedules, the overflow and half-cent regressions, invalid
  float assertions and empty-target failure. Verify `php bin/test tests/fixtures`
  exits 1 and `php bin/test tests/fixtures --allow-empty` exits 0. Investigate
  count changes. No waiver for 0.1.0.

## Execution checks for every plan

1. Confirm the applicable decision rows and record owner, date and evidence.
   Respect dependency order over task number. Before each slice, list concrete
   files, interface, test method and expected outcome in the execution ledger.
   A directory or generic “focused tests” instruction alone cannot start a task.
2. Write the named regression first. Run `php bin/test <test-file>` with
   one target per invocation. Confirm exit 1 for the intended missing behaviour,
   excluding empty discovery, syntax or environment failures. Implement minimally.
3. Re-run the same target and then `php bin/test`. Require exit 0, nonzero
   discovered tests and assertions, and no warnings or unexpected omissions.
   Compare financial postings to independently derived fixtures before acceptance.
   Record exact commands, counts, environment, evidence and SHA per slice.
4. Commit after review. Re-test changes requested in review. For verification-only
   tasks, capture actual evidence or a blocker instead of manufacturing a failure.
   Before integration, obtain independent milestone review and resolve blockers.

| Audit item | Owning tasks and exit evidence |
|---|---|
| P01 | Entry checks above and M2 money contract |
| P02 | M2 T5 combined-event ledger and reserve reconciliation |
| P03 | M2 T1/T8 private session storage, deletion and isolation |
| P04 | M2 T4/T6 inverse and residual tests, M4 T8/T9 templates F and I |
| P05 | M2 T1 admission limits, M3 T8 replacement, M8 T3/T4 stress verification |
| P06 | M3 T3/T4/T5 two-device close, recovery and deletion |
| P07 | M3 T1/T6/T8/T5 restart, encryption and atomic first save |
| P08 | M3 T5 version readers, M4–M7 compatibility fixtures and M9 restore |
| P09 | M4 T5 and M5 T7 integration after component and payroll tests |
| P10 | M4 T7 and M6 T1 shared search evidence and uncertainty |
| P11 | M3 T7 exchange products and M7 T4–T9 report matrix |
| P12 | M3 T9 scheduling proof before automation, M8 T7 and M9 T4 recheck |
| P13 | Decision register, single-target checks and status reconciliation |

---

## Global constraints (apply to every milestone M2–M9)

Carried from the M1 plan, master design, and prompt — unchanged:

1. **Runtime:** PHP ≥ 8.3 syntax floor; zero dependencies (no Composer, no PHPUnit, no external libraries); `declare(strict_types=1)` in every PHP file.
2. **Namespaces:** `OpenWealth\` → `src/`; `OpenWealth\Tests\Unit\` → `tests/unit/`; `OpenWealth\Tests\Framework\` → `tests/framework/`; `OpenWealth\Tests\Integration\` → `tests/integration/`.
3. **Money:** integer cents (`int`) at all public boundaries; floats only inside calculations; ALL rounding through the single canonical rounding/checked-arithmetic API (see current-state note above); no silent overflow (engine 0.1.1 `MonetaryMath` semantics).
4. **Engine:** deterministic; no DB queries inside simulation loops; no user-facing text in Domain/Infrastructure classes; `EngineVersion::VERSION` bumped on any calculation-behaviour change plus `FINANCIAL_MODEL.md` update; reference fixtures independently derived (Python) and committed.
5. **Process:** strict TDD per task (RED → GREEN evidence recorded); small logical commits with trailer `Generated by Mistral Vibe.` / `Co-Authored-By: Mistral Vibe <vibe@mistral.ai>`; isolated worktrees, never direct commits to `main`; **no push/merge/deploy without explicit product-owner authorisation**; per-task reviews plus milestone-end review.
6. **Security from day one of each milestone** (prompt §72): CSRF on every state-changing route; output encoding; prepared statements once DB access exists (M3); `Cache-Control: no-store` on private responses; input validation and resource limits as each surface appears; never log secrets, recovery credentials, or financial snapshots.
7. **Bilingual de-DE/en-GB from the first UI surface (M2):** external translation dictionaries; no hardcoded user-facing text; locale-aware number/date parsing and formatting; EUR default; language switch without losing entered data.
8. **Documentation every milestone:** `docs/requirements-traceability.md`, `docs/project-status.md`, `docs/execution-ledger.md`; `FINANCIAL_MODEL.md` when engine behaviour changes; `CHANGELOG.md` (create in M2); honest claims only — distinguish *implemented-verified* / *implemented-unverified-on-host* / *not-implemented* / *blocked / requires-owner-confirmation* (prompt §74). No "secure", "GDPR-compliant", or "production-ready" claims without evidence.

## Dependency graph

```
remediation integration (engine 0.1.1) ──▶ M2 ──▶ M3 ──▶ M4 ──▶ M5 ──▶ M6 ──▶ M7 ──▶ M8 ──▶ M9
                                              │       │       │       │       │       │       │
                                    anonymous app  persistence  offers  pension  analysis  reports  hardening  delivery
```

Mostly linear: M4/M5 entities need M3 persistence; M6 needs the M2 simulation
plus M4/M5 models; M7 needs M3 saved versions plus M6 results; M8 hardens the
M2–M7 surfaces; M9 verifies everything. Within-milestone parallelisation is
possible where workstreams touch disjoint files (noted per milestone).

---

## M2 — Initial usable application

**Prompt scope:** §72 M2 ("PHP application structure, bilingual interface,
household data model, real estate model, mortgage calculator, investment model,
interactive scenario comparison"); sections §6–§9 (architecture, design, modes,
i18n), §10–§15 (household/income/assets/housing/properties/acquisition/
investments), §32–§36 (monthly simulation, surplus allocation, scenarios,
templates), §46 (dashboard), §53 (calculation without persistent storage).

**Depends on:** M1 + remediation-branch integration; gate **D-M2** below.

**Deliverables:** runnable anonymous web application (no database), bilingual
UI, input modules for household / assets & liabilities / real estate /
financing / investments, integrated monthly simulation, scenario comparison of
at least three scenarios, dashboard.

**Planned workstreams** (file paths are planned targets, finalised in the
detailed M2 plan):

1. **HTTP foundation** — `public/index.php` front controller, `public/.htaccess`,
   `src/Http/` (router, request/response value objects, middleware: security
   headers, CSRF token check, request-body size limits), `config/` +
   `src/bootstrap.php`, central error handling (no stack traces to clients).
2. **i18n foundation** — `translations/de/`, `translations/en/` dictionary
   files, locale negotiation + explicit switch, locale-aware number
   parsing/formatting (`intl` with documented fallback), EUR default currency.
3. **Presentation foundation** — `templates/` base layout, mobile-first CSS,
   light/dark themes, local assets only, accessibility basics (labels,
   keyboard operability, focus visibility).
4. **Canonical input model** — `src/Domain/Model/` schema-versioned
   structures + validator for household (§10), income classification with
   reliability and end dates (§10.2), assets/liabilities (§11), housing
   situation (§12), properties (§13), acquisition costs (§14), investments
   (§15); provenance states `confirmed/estimated/unknown/not_applicable` (§8)
   with no silent zero substitution.
5. **Integrated monthly simulation** — `src/Domain/Finance/Simulation/`
   composing the M1 primitives (annuity, amortisation, investment projection,
   inflation adjustment, balance sheet) into the §32 monthly cash-flow grid
   over 1–50 years: scheduled events (§10.1), month-start/end posting rules
   (gate D-M2.2), surplus-allocation basics (§34), infeasible-scenario
   flagging (gap shown, scenario marked infeasible — never silent negative
   contributions), nominal + inflation-adjusted net wealth. Invariants from
   master design §5.5 extended to flows (asset sale recorded at market value;
   repayment principal never double-counted). No DB access inside loops.
6. **Scenario model** — `src/Domain/Scenario/`: create / rename / duplicate /
   delete; shared assumptions plus per-scenario overrides; comparison of ≥ 3
   scenarios (§36); scenario templates A–J sequenced against M4/M5 model
   availability (A–E and J in M2, F and I in M4, G and H in M5).
7. **UI modules** — Dashboard (§46 metrics), Household, Assets & Liabilities,
   Real Estate, Financing (mortgage calculator UI bound to the M1 engine),
   Investments, Scenario comparison tables plus SVG charts with tabular
   alternatives (§7). Mode scope per gate D-M2.3.
8. **Anonymous working state** — session-held working state, **no database**
   before M3 (gate D-M2.4; prompt §53 permits calculation without persistent
   storage; explicit save arrives with M3).
9. **Tests** — unit tests for model/validator/simulation/scenarios;
   HTTP-level tests for routing, CSRF rejection, security headers, locale
   switching, number parsing; new independently derived (Python) fixtures for
   simulation flows incl. sale-vs-retain invariants; performance smoke check
   that no DB access occurs inside loops.

**Decision gate D-M2 (blocks M2 implementation):**

| ID | Decision | Recommendation |
|----|----------|----------------|
| D-M2.1 | §72 scope reconciliation: prompt §72 lists "monthly simulation engine" under M1, but M1 delivered calculation primitives only. Does the integrated monthly household simulation (§32) belong to M2? | **Yes** — M2 builds it on the M1 primitives; record the reconciliation in the traceability matrix. |
| D-M2.2 | Monthly posting order, event timing, and **transfer identities** (how movements between cash/assets/debt are recorded so nothing is double-counted). | End-of-month posting for recurring flows; events on financially relevant dates; explicit dated transfer records with source and destination references (master design §5.2). |
| D-M2.3 | Interaction-mode scope in M2 (quick / guided / expert, §8). | Quick + Expert in M2; Guided questionnaire in M7 (§43), matching the master-design module mapping. |
| D-M2.4 | Where anonymous working state lives before M3 persistence. | Confirm temporary protected session files and expiry under M2 Task 1 before startup. No durable planning storage before explicit M3 save. |
| D-M2.5 | Residual debt, early payoff, and withdrawal-shortfall conventions. | Actual closing debt via M1 `generateWithPayment` at the selected date, adjusted settlement only at payoff; early payoff as explicit event; shortfalls flagged infeasible with the gap shown, never silent (§34). |

**Verification / acceptance:** full suite green; new fixtures independently
derived; HTTP security checks pass (headers present, CSRF rejection, body
limits); i18n parsing tests pass; every M2 row in
`docs/requirements-traceability.md` marked with its evidence category.

---

## M3 — Persistent planning sessions

**Prompt scope:** §53–§57 (browser sessions, recovery IDs, storage, versions,
import/export), §60 (rate limiting), §67 (backup/restore, prepared in M3,
tested in M9).

**Depends on:** M2 (application surfaces that need saving).

**Deliverables:**

1. **Schema + migrations** — `migrations/` + `bin/migrate`:
   `planning_sessions`, `planning_versions`, `application_schema_migrations`,
   `rate_limit_buckets` (master design §13); track DB versions separately from input schema changes.
2. **Persistence layer** — `src/Infrastructure/Persistence/` PDO repositories
   (prepared statements only), transaction handling, connection config outside
   the web root.
3. **Recovery IDs** — `random_bytes(32)` → base64url displayed once; only an
   HMAC-SHA-256 digest stored server-side; recovery screen; Close Session ends browser access only. Deletion revokes the ID and all grants (§54–§55).
4. **Application-level encryption** — snapshot encryption before storage:
   sodium `XChaCha20-Poly1305` preferred, openssl `AES-256-GCM` fallback;
   keys in `config/` outside the web root (master design §13); key lifecycle
   documented (gate D-M3.1).
5. **Browser session auth** — strict session settings, ID regeneration on
   recovery, CSRF binding, cross-session access denial.
6. **Version history** — immutable saved versions, optimistic concurrency
   (conflict → reload/merge, never silent overwrite), restore-as-new,
   side-by-side compare with **original vs recalculated results labelled
   distinctly** (§56).
7. **Export/import foundation** — session and version JSON exports, validated new-session import by default with full
   validation and limits (§52 foundations; full report formats in M7).
8. **Rate limiting** — DB-backed buckets per endpoint class with
   `429 + Retry-After` (§60); defaults per gate D-M3.2.
9. **Retention** — cleanup CLI (`bin/`) implementing the retention policy
   (gate D-M3.3); no financial data in logs.
10. **Integration tests** — against the local MariaDB instance:
    recovery from a fresh session, wrong-credential rejection, cross-session
    denial, version immutability, concurrent-save conflict, deletion
    revocation, CSRF, rate limiting, migration up/down.

**Decision gate D-M3:** D-M3.1 key lifecycle (generation, backup, rotation,
loss consequences); D-M3.2 rate-limit defaults per endpoint class;
D-M3.3 session expiry + retention period defaults; D-M3.4 verification that
the target host provides the required extensions (sodium/openssl/pdo_mysql) —
check extension support in M9 and verify the KAS invocation method before M3 scheduling.

**Verification / acceptance:** integration suite green against local MariaDB;
migration up/down tested; recovery and concurrency behaviour demonstrated by
tests; traceability rows updated.

---

## M4 — Advanced financing

**Prompt scope:** §16–§22 (refinancing, offers, components, special
repayments, Bauspar, comparison, collateral).

**Depends on:** M3 (offer persistence), M2 simulation.

**Deliverables:**

1. **Offer management** — `src/Domain/Offer/`: create / duplicate /
   edit / version / compare / status workflow; required metadata (§17) incl.
   fees and special-repayment terms; "calculated cost" vs "disclosed
   effective rate" kept distinct.
2. **Financing components** — component types (§18): annuity, variable,
   interest-only, bullet, forward, bridge, modernisation, employer loan,
   private loan, building-society loan; partial drawdowns; commitment
   interest; disbursement/closing/running fees; balloon payments.
3. **Special repayment engine** — §19 rules: percentage / absolute /
   reference-principal bases, minimum amounts, earliest dates, permitted
   periods, carry-forward, processing fees; "permitted" vs "consent-required"
   distinction; eligibility boundary tests.
4. **Refinancing events** — explicit events feeding the §32 simulation;
   residual-debt handover without double counting.
5. **Bauspar multi-phase model** — §20: savings phase, allocation, mortgage
   phase, advance-loan settlement, funding-gap detection, delayed allocation
   with interim refinancing; Bauspar balance never double-counted after
   settlement.
6. **Collateral model** — §22: market value vs bank lending value
   (never invented; missing lending value marked unknown), LTV per lender
   definition, substitution conditional on lender approval; transferred
   principal not double-counted.
7. **Offer comparison metrics** — §21 incl. cash-flow IRR with a robust
   solver and transparent handling of undefined / multiple IRRs; never
   present a calculated IRR as a statutory effective annual rate.

**Decision gate D-M4:** D-M4.1 Bauspar tariff rules — sourcing, versioning,
official references (prompt §35 rule metadata); D-M4.2 IRR methodology
verification status; D-M4.3 component schema and offer status workflow.

**Verification / acceptance:** independently derived fixtures (multi-offer
comparison, bridge financing, Bauspar allocation and delayed allocation,
special-repayment eligibility boundaries, collateral substitution); invariant
tests for double-counting; traceability updated.

---

## M5 — Retirement planning

**Prompt scope:** §23–§31 (pension contracts, availability, strategies,
Riester/Wohn-Riester, Ruerup, occupational pension, net salary, comparisons,
retirement affordability).

**Depends on:** M3, M4 financing interfaces, M2 simulation and country-specific rule adapters (§35).

**Deliverables:**

1. **Contract model** — `src/Domain/Pension/`: §24 fields incl.
   availability classification (`available_now / restricted /
   retirement_only / conditional / unknown`).
2. **Strategies** — §25 contribution / suspension / reallocation / withdrawal
   sequencing, restricted by product type.
3. **Riester + Wohn-Riester** — §26 incl. Wohnförderkonto treated as a
   **notional tax balance, never as cash or asset value**.
4. **Ruerup** — §27 payout restrictions modelled explicitly.
5. **Occupational pension** — §28 incl. vesting and employer contributions.
6. **Net-salary integration** — §29 without double counting gross/net flows.
7. **Comparisons** — §30 retirement-vs-property strategies A–F; §31
   retirement affordability incl. transition into retirement.
8. **Rule metadata** — every automated legal/tax rule records jurisdiction,
   effective date, verification date, official source, rule version, and
   limitations (§35); rules not automated are manual assumptions, clearly
   labelled.

**Decision gate D-M5:** D-M5.1 which legal/tax rules are automated vs manual
assumptions; D-M5.2 official-source verification (e.g.
riester.deutsche-rentenversicherung.de, gesetze-im-internet.de EStG/BetravG)
and verification dates; D-M5.3 provider-confirmation requirements for
withdrawals.

**Verification / acceptance:** fixtures proving restricted capital is never
counted as equity, Wohnförderkonto never treated as cash, contribution
suspension affects cash flow correctly, retirement funding gap computed;
rule-metadata completeness tests; traceability updated.

---

## M6 — Decision analysis

**Prompt scope:** §37–§42 (break-even, affordability, lender perspective,
invest-vs-repay, stress tests, sensitivity).

**Depends on:** M2 simulation, M4 financing models, M5 retirement models.

**Deliverables:**

1. **Sale break-even** — §37: initial annual economic return and long-term
   net-wealth comparison; horizons 5/10/15/20/25/30 years + custom; two
   valuation assumptions; **bounded numerical root-finding** with explicit
   detection of no-break-even, multiple crossings, non-monotonic regions, and
   infeasible regions (never silently clipped).
2. **Affordability** — §38 definitions and checks.
3. **Lender perspective** — §39 conservative, transparent, editable
   assumptions; no credit-score or approval-probability claims.
4. **Mortgage-vs-investment comparison** — §40.
5. **Stress tests** — §41 listed scenarios (rate rises, income loss,
   repair shocks, rental loss, delayed retirement).
6. **Sensitivity analysis** — §42 bounded grids (dimension limits per gate
   D-M6.3, sized for shared hosting).

**Decision gate D-M6:** D-M6.1 root-finding algorithm, tolerances, and
crossing-detection policy; D-M6.2 lender-model default assumption set;
D-M6.3 grid dimension/count limits; D-M6.4 opportunity-cost treatment.

**Verification / acceptance:** fixtures for break-even existence,
non-existence, and multiple crossings; monotonicity checks; infeasible-region
flagging; grid bound enforcement tests; traceability updated.

---

## M7 — Advisory preparation and reports

**Prompt scope:** §43–§52 (guided questionnaire, public funding, document
checklist, dashboard completion, report formats, content, injection
protection, reproducibility).

**Depends on:** M3 (saved versions as report source), M6 (analysis results).

**Deliverables:**

1. **Guided questionnaire** — §43, bilingual, feeding the canonical input
   model.
2. **Public funding models** — §44 with status workflow
   (`potentially_available → applied → approved → received`); no external
   APIs.
3. **Document readiness checklist** — §45 dynamic statuses; no sensitive
   document uploads.
4. **Report engine** — `src/Application/Report/` and `src/Infrastructure/Reporting/`: Markdown, CSV, JSON first; then a
   **zero-dependency XLSX writer** (ZIP + XML, genuine format, numeric types
   preserved, formula-injection protection §51) and a **PDF 1.4 writer**
   (A4, cover, table of contents, page numbers, tables, vector charts,
   core fonts); bilingual reports.
5. **Report content** — §48 completeness incl. assumptions, scenarios,
   risks, and data-quality notes; **never recovery credentials or secrets**;
   reproducible from saved versions (§52).
6. **Legacy XLS** — per gate D-M7.1 (explicit product-owner decision:
   implement genuine BIFF8 or record the limitation per prompt §47).

**Decision gate D-M7:** D-M7.1 **legacy .xls — implement genuine BIFF8 or
record an explicit limitation** (prompt §47 requires this decision to be
explicit); D-M7.2 PDF layout scope; D-M7.3 spreadsheet policy: formulas vs
static snapshots per worksheet.

**Verification / acceptance:** format validation with independent readers
where available; CSV/XLSX formula-injection tests (`=`, `+`, `-`, `@`
prefixes); report-content checklist tests; credential-leak scan tests;
bilingual output tests; traceability updated.

---

## M8 — Security and production hardening

**Prompt scope:** §58–§62, §65–§66 (threat model, access control, rate
limiting, resource limits, privacy, benchmarks, accessibility).

**Depends on:** M2–M7 surfaces (hardening verifies what exists).

**Deliverables:**

1. **Threat-model verification** — `THREAT_MODEL.md` (currently draft)
   verified against every implemented surface; gaps fixed or recorded.
2. **Access-control test suite** — cross-session access, IDOR on every
   object id, version scoping, recovery-ID revocation.
3. **Rate-limit verification and tuning** — per-endpoint cost classes;
   `429`/`503` behaviour tests (§60).
4. **Resource-limit enforcement** — request body size, JSON depth, item
   counts, grid dimensions, horizon bounds, execution-time budgets (§61);
   verify the M2/M3 controls including the checked 0.1.1 monetary range
   and cumulative work limits. Block release on missing controls.
5. **Privacy controls** — retention policies, cleanup jobs, no-logging rules
   verified by test (§62).
6. **Headers/CSP** — verification tests for all security headers.
7. **Abuse response** — runbook + emergency maintenance mode (operator
   activated, no public admin surface).
8. **Performance benchmarks** — §65 measured locally and **labelled as
   local-only** until M9 hosting verification.
9. **Accessibility review** — §66 keyboard, screen-reader labels, contrast,
   chart table alternatives; not scanner-only.

**Decision gate D-M8:** D-M8.1 ASVS L2 mapping scope (map relevant
requirements without claiming certification); D-M8.2 retention period
defaults; D-M8.3 maintenance-mode activation mechanism.

**Verification / acceptance:** security test suite green; header scans clean;
rate-limit and resource-limit behaviour tests pass; retention cleanup tests
pass; benchmark report explicitly labelled local-only; traceability updated.

---

## M9 — Final verification and delivery

**Prompt scope:** §63–§74 (verification, hosting compatibility, backup,
deployment, documentation, final assessment).

**Depends on:** all prior milestones.

**Deliverables:**

1. **Full regression** of the entire suite plus all fixtures.
2. **Independent reviews** — financial (external reviewer), security,
   accessibility, performance (prompt §2.7/§73).
3. **Hosting compatibility assessment** — ALL-INKL.COM Premium KAS checklist
   (master design §14): PHP version/extensions, MariaDB, cron, TLS, writable
   paths; **requires product-owner hosting access** (gate D-M9.1); results
   recorded as verified-on-host or blocked.
4. **Deployment package** — §68 exclusions enforced (no secrets, no local
   config, no tests required in the package decision recorded);
   `DEPLOYMENT.md` + `DEPLOYMENT.de.md` step-by-step (§69).
5. **Operations** — `OPERATIONS.md`: CLI maintenance commands, cron setup,
   **backup/restore tested** (§67), restore drill evidence.
6. **Documentation** — `PRIVACY.md`, legal-notice templates (no invented
   operator identities), `README.de.md`, `CHANGELOG.md` complete.
7. **Final traceability verification** — every §73 acceptance criterion
   marked with its evidence category (*implemented-verified* /
   *implemented-unverified-on-host* / *not-implemented* / *blocked* /
   *requires-owner-confirmation*) and an evidence link.
8. **Final production-readiness assessment** — §74 honest claim categories;
   no unverified claims anywhere in the documentation.

**Decision gate D-M9:** D-M9.1 hosting-account access authorisation;
D-M9.2 external reviewer engagement; D-M9.3 final status of the M7 legacy-XLS
limitation.

**Verification / acceptance:** every §73 criterion carries an evidence link;
deployment package contents verified against §68; restore drill demonstrated;
final assessment document reviewed by the product owner.

---

## Consolidated decision register

Product-owner input required; "blocking" = blocks implementation of the affected
milestone until the baseline is confirmed or the individual plan is amended.
D-M2.1–D-M2.5 are confirmed at `2026-12-31T23:47:28.988Z` (ADR-0008) and retained
here as the historical gate register. Later rows remain pending. Recommendations
are planning defaults and can be overridden.

| ID | Milestone | Decision | Blocking |
|----|-----------|----------|----------|
| D-M2.1 | M2 | §72 scope: integrated monthly simulation in M2? (rec: yes) | **Yes** |
| D-M2.2 | M2 | Posting order, event timing, transfer identities (rec: end-of-month flows, dated events, explicit source/destination transfers) | **Yes** |
| D-M2.3 | M2 | Mode scope (rec: Quick + Expert in M2, Guided in M7) | **Yes** |
| D-M2.4 | M2 | Anonymous working-state storage (rec: PHP session, no DB) | **Yes** |
| D-M2.5 | M2 | Residual debt / early payoff / shortfall conventions (rec: flag infeasible, never silent) | **Yes** |
| D-M3.1 | M3 | Encryption key lifecycle | Yes |
| D-M3.2 | M3 | Rate-limit defaults per endpoint class | Yes |
| D-M3.3 | M3 | Session expiry + retention defaults | Yes |
| D-M3.4 | M3 | Host capabilities | KAS before scheduling, full evidence M9 |
| D-M4.1 | M4 | Bauspar tariff rule sourcing/versioning | Yes |
| D-M4.2 | M4 | IRR methodology verification status | Yes |
| D-M4.3 | M4 | Offer lifecycle and component schema | Yes |
| D-M5.1 | M5 | Automated vs manual legal/tax rules | Yes |
| D-M5.2 | M5 | Official-source verification + dates | Yes |
| D-M5.3 | M5 | Provider and authority confirmations | Yes |
| D-M6.1 | M6 | Root-finding policy and tolerances | Yes |
| D-M6.2 | M6 | Lender-model default assumptions | Yes |
| D-M6.3 | M6 | Sensitivity grid limits | Yes |
| D-M6.4 | M6 | Opportunity cost | Yes |
| D-M7.1 | M7 | **Legacy .xls: implement BIFF8 or record limitation** | Yes |
| D-M7.2 | M7 | PDF layout scope | Before PDF work |
| D-M7.3 | M7 | Formulas and worksheet snapshots | Yes |
| D-M8.1 | M8 | ASVS L2 mapping scope | Before mapping |
| D-M8.2 | M8 | Retention period defaults | Yes |
| D-M8.3 | M8 | Operator maintenance activation | Yes |
| D-M9.1 | M9 | Hosting-account access authorisation | Yes |
| D-M9.2 | M9 | External reviewer engagement | Yes |
| D-M9.3 | M9 | Known limitations and acceptance impact | Yes |
| D-M9.4 | M9 | Separate release and deployment authority | Before action |

## Deferred items carried forward (from M1 review and remediation)

Track these items in the execution ledger as their owning tasks run.

- Checked engine arithmetic and non-finite assertion/empty-run fixes → P01.
  The remediation does not implement a global assertion-count floor or an
  isolated FAIL-path meta-test. Before M2 add a deliberately failing isolated
  case in `tests/unit/Framework/RunnerTest.php` checking FAIL, continued
  execution and exit 1. Check assertion counts in the evidence procedure.
- Application input limits and admission controls → M2 T1, rechecked in M8.
- Negative investment contributions pin-or-guard → M2 simulation workstream.
- Record sweep grids and commit reproducible probes in the M2 fixtures workstream.
- Legacy .xls decision → **M7 gate D-M7.1**.
- ALL-INKL KAS verification checklist → **M9 gate D-M9.1**.
- Independent final review → **M9**.

## Next actions

1. P01 is integrated, reviewed, and published at `5109e60`; MonetaryMath checks
   amounts and delegates rounding to Rounding. Its publication merge records the evidence.
2. M2 decisions **D-M2.1–D-M2.5** are owner-confirmed at `2026-12-31T23:47:28.988Z`
   in ADR-0008 and the execution ledger, including the bounded private-session exception.
3. Execute the confirmed M2 plan in an isolated worktree with strict TDD, per-task
   review, full regression, and milestone-end independent review; publish only verified
   reviewed increments under the owner's existing authorisation.
4. Repeat per later milestone: confirm/amend baselines → refine detailed spec where needed
   → implement the individual plan → review/verify → update traceability/status/ledger.
5. M9 external reviews, hosting access, backup/restore drills, and release/deployment
   remain explicit product-owner/external gates; plan publication is not delivery evidence.
