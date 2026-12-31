# OpenWealth — Master Design Specification

- **Date:** 2026-12-31
- **Status:** Draft — submitted for product-owner review
- **Scope:** Master architecture and design for the whole system. Detailed per-milestone
  specs, plans and financial model documentation follow in separate cycles.
- **Requirements baseline:** `MasterImplementationPrompt.md` (authoritative product
  requirements). Reference convention: `§N` refers to a section of
  `MasterImplementationPrompt.md`; internal cross-references are written explicitly
  as "section N of this document".
- **Methodology:** Superpowers (brainstorming → writing-plans → git worktrees →
  subagent-driven development → TDD → review → verification).

---

## 1. Product summary and boundaries

OpenWealth is an independent, privacy-first, bilingual (de-DE / en-GB), open-source
financial planning and simulation platform for individuals and households. It models
household finances, assets/liabilities, real estate, mortgage financing, concrete bank
offers, investments, retirement contracts and long-term wealth development — nominal
and inflation-adjusted — across comparable scenarios.

**Product boundaries (non-goals):**

- No personalised investment, tax, legal or mortgage-approval advice; no product
  recommendations; no guaranteed-return claims (§3).
- No user registration, email, real names, passwords or external identity providers (§53).
- No document vault: no uploads of identity documents, salary slips, bank statements (§45).
- No automatic financing applications or external runtime APIs (§17, §44).
- No advertising, tracking, fingerprinting, third-party runtime assets (§62).
- Production runtime entirely on ALL-INKL.COM Premium shared hosting: PHP + MariaDB
  only; no Docker, Node.js, Python, Redis, external DBs or CDNs (§5).

## 2. Approved decision log

| # | Decision | Options considered | Rationale |
|---|----------|--------------------|-----------|
| D1 | Local dev environment: install PHP and MariaDB via Homebrew | PHP only / no installs | Spec mandates a PHP CLI test runner and MariaDB integration tests (§63); approved 2026-12-31 |
| D2 | Delivery: one master design + per-milestone spec/plan/implementation cycles | M1 only / everything at once | Project too large for a single plan; prompt mandates incremental delivery (§72) |
| D3 | Reports: zero-dependency hand-rolled PDF/XLSX writers | Bundled Dompdf/PhpSpreadsheet / defer | No supply-chain risk, guaranteed shared-hosting compatibility, no licence inventory burden (§5, §47) |
| D4 | Architecture: zero-dependency modular monolith, custom front controller, self-contained test runner | Bundled micro-libraries / SPA+API | Matches §5/§6; full control of determinism; approved 2026-12-31 |
| D5 | Licence: preserve existing Apache-2.0 (`LICENSE`) | — | §71: preserve existing repository licence |

Minor decisions use reasonable, reversible defaults and are recorded in
`docs/architecture-decisions.md` as they arise (§2.1).

## 3. Architecture

### 3.1 Style

Modular monolith, zero runtime dependencies, zero-build frontend. One deployable PHP
application; web root points to `public/`. All configuration, secrets, keys, logs,
backups and storage live outside the web root (§6).

### 3.2 Directory structure (per §6)

```
public/            index.php (front controller), .htaccess, assets/ (css, js, svg)
src/
  Application/     use-case orchestration (session, scenario, export services)
  Domain/
    Finance/       simulation engine (authoritative, deterministic)
    Household/  Mortgage/  Property/  Pension/
    Investment/  Scenario/  Offer/
  Infrastructure/
    Database/  Security/  Persistence/  Reporting/
  Http/            routing, request/response, middleware (CSRF, rate limit, headers)
templates/         server-rendered PHP templates
translations/      de/ en/ (external dictionaries, PHP array files)
config/            configuration + secrets (outside web root in production)
migrations/        executable SQL migrations + migration runner
bin/               CLI: test runner, migrations, maintenance, health checks
storage/           private runtime storage (outside web root in production)
tests/             unit/ integration/ fixtures/
docs/              specs, ADRs, model docs, traceability, ledger, status
```

### 3.3 Request lifecycle

`public/index.php` → bootstrap (config, error handling, session policy) → security
headers middleware → rate-limit middleware (early rejection before expensive work,
§60) → router → CSRF validation for state-changing requests → application service →
domain engine / persistence → template or export response. Private financial responses
always carry `Cache-Control: no-store` (§58).

### 3.4 Layering rules

- Dependency direction: `Http → Application → Domain`; `Infrastructure` implements
  interfaces defined by Application/Domain. Domain has no HTTP, database or presentation
  concerns (§6).
- The simulation engine performs **no database queries inside simulation loops** (§6, §65);
  all inputs are loaded before the run, results written after.
- No user-facing text hardcoded in Domain/Infrastructure classes (§9); all text comes
  from translation dictionaries.

## 4. Canonical financial data model

- One canonical, schema-versioned model (`INPUT_SCHEMA_VERSION`) shared by all 14
  modules (§4). Quick/Guided/Expert modes edit the same model; switching modes never
  discards information (§8).
- Every financial input carries a provenance state: **confirmed / estimated / unknown /
  not applicable** (§8). Unknown values are never silently substituted with zero where
  material; missing information is surfaced with its potential effect on results.
- Validation: single server-side schema validator (types, ranges, cross-field invariants,
  configurable item-count limits §61). Frontend validation is convenience only.
- Money: persisted as **integer minor units** (cents) or DECIMAL — never formatted
  strings (§57); integer minor units by default, DECIMAL only where a detailed spec
  justifies it. Engine-internal arithmetic uses IEEE-754 doubles with documented
  rounding checkpoints (section 5.4 of this document).
- Currency: EUR default; engine is currency-independent; no automatic conversion (§9).

## 5. Simulation engine (`src/Domain/Finance`)

### 5.1 Properties

Deterministic, independently testable, presentation-free, explicitly versioned
(`ENGINE_VERSION`, semantic versioning independent of app version for historical
reproducibility §70), reproducible from a saved input snapshot (§6, §56).

### 5.2 Monthly grid and accounting rules

- Horizon 1–50 years (§32); month index 0..N-1 with explicit month-start/month-end
  posting rules documented in `FINANCIAL_MODEL.md`:
  - Income/expenses/contributions post at month end (default; documented per flow).
  - Investment contributions end-of-month by default (§33).
  - Scheduled events (property sale, refinancing, Bauspar allocation, employment
    changes, contribution pauses) execute on their financially relevant date (§32).
- Per month the engine computes the full flow set of §32 (income, expenses, housing,
  rental, taxes, mortgage interest/repayment, disbursements, special repayments,
  balances, pension, investments, cash, property values, assets, liabilities, net
  wealth, inflation-adjusted net wealth).

### 5.3 Formulas (normative, §33)

- Annuity: `payment = P * r / (1 - (1+r)^-n)`, `r = nominal_annual/12`; separate
  zero-interest path (`payment = P/n`); per period `interest = balance*r`,
  `principal = payment - interest`; final payment adjusted; negative balances are
  impossible by construction and negative amortisation is detected and reported.
- **Nominal contractual rate only** in amortisation — never the effective annual rate (§16).
- Investment: `monthly_return = (1+annual)^(1/12) - 1` (effective annual → monthly).
- Inflation: `real_return = (1+nominal)/(1+inflation) - 1`;
  `real_net_wealth = nominal / (1+inflation)^years`.
- Net wealth: `net_wealth = total_assets - total_liabilities`.

### 5.4 Rounding and precision

- Persisted monetary amounts: integer cents. Engine: double precision; rounding
  half-up to cents at defined posting checkpoints (monthly balances, payouts, sale
  proceeds). All rounding rules documented in `FINANCIAL_MODEL.md` (§57, §70).
- Tests use documented tolerances (absolute 0.01 EUR or relative 1e-9 for
  intermediate values).

### 5.5 Accounting invariants (tested on every engine run, §64)

1. `net_wealth = total_assets - total_liabilities` at every month.
2. Selling a property at market value without taxes/costs does not change net wealth.
3. Mortgage principal repayment reduces liabilities; never counted twice as wealth.
4. Pension capital transferred into property equity is not double-counted.
5. A Bauspar savings balance used to settle the advance loan is no longer recorded
   as available savings.
6. Acquisition/selling costs reduce net wealth when they occur; transaction costs are
   never part of market value (§14).
7. Debt settlement reduces both cash and liabilities equally.

### 5.6 Reference fixtures (§64)

- **Fixture A:** principal EUR 900,000; nominal 4.8%; 28 years; 336 payments →
  payment ≈ EUR 4,874.75; total principal repaid equals initial principal; final
  balance zero within tolerance; final payment adjusted; interest/principal reconcile.
- **Fixture B:** budget EUR 1,000,000; costs 8% of price → price ≈ 925,925.93,
  costs ≈ 74,074.07.
- **Fixture C:** nominal return 2%, inflation 2% → real return 0%.
- Further independently derived fixtures (sale-vs-retain, multi-offer, bridge
  financing, Bauspar, restricted pension, contribution suspension, retirement income)
  are added in the milestones that introduce those models. Expected values are
  calculated independently of the engine implementation (separate derivation script
  or hand calculation) and committed under `tests/fixtures/`.

## 6. Domain modules

Fourteen modules (§4) map to domain namespaces; all share the canonical model and the
one engine — no independent calculators:

| Module | Domain namespace | Milestone |
|--------|------------------|-----------|
| Dashboard | Application/Reporting (reads engine results) | M2 |
| Household | Domain/Household | M2 |
| Assets & Liabilities | Domain/Household (Asset, Liability) | M2 |
| Real Estate | Domain/Property | M2–M4 |
| Financing | Domain/Mortgage | M2–M4 |
| Financing Offers | Domain/Offer | M4 |
| Investments | Domain/Investment | M2 |
| Pension & Retirement | Domain/Pension | M5 |
| Life Planning | Domain/Household (scheduled events) | M2/M5 |
| Scenarios | Domain/Scenario | M2–M6 |
| Risk & Sensitivity | Domain/Finance (Sensitivity, StressTest) | M6 |
| Advisory Preparation | Application/Advisory | M7 |
| Reports | Infrastructure/Reporting | M7 |
| Session & Version History | Infrastructure/Persistence | M3 |

Country-specific models (Riester/Wohn-Riester, Ruerup, occupational pension, public
funding, tax cash flows) are isolated from the canonical engine behind rule interfaces
with versioned metadata: jurisdiction, effective date, last verification date, official
source, rule version, known limitations (§26–§28, §35, §44).

## 7. Persistence (MariaDB)

- InnoDB, utf8mb4, UTC timestamps, foreign keys, unique constraints, indexes,
  transactions (§57). Conservative SQL compatible with MariaDB 10.6+ (local dev
  runs 13.1.2; ALL-INKL version to be verified — see section 14 of this document). JSON columns are used
  only with `JSON_VALID` constraints (MariaDB JSON is a LONGTEXT alias); no
  MySQL-only features.
- Core tables (§57): `planning_sessions`, `planning_versions`,
  `application_schema_migrations`, `rate_limit_buckets`; further tables (e.g.
  `browser_session_auth`) only as justified by detailed specs.
- `planning_versions` stores immutable JSON snapshots (inputs, scenarios, offers,
  pension contracts, checklist status, assumptions, schema/engine/app/rule versions)
  plus optional saved output summaries for historical reproducibility (§56).
- Migrations: executable, versioned, CLI-only (`bin/migrate`); protected from public
  access (§57, §67).
- **Application-level authenticated encryption** of persistent financial snapshots:
  libsodium `crypto_aead_xchacha20poly1305_ietf` preferred; OpenSSL AES-256-GCM
  fallback. Availability of extensions is verified before public deployment (§58).
  Keys: random 32-byte keys in `config/` outside the web root; lifecycle, backup and
  recovery documented in `SECURITY.md`; key loss means data is unrecoverable
  (communicated openly).

## 8. Passwordless sessions and version history (§53–§56)

- **Recovery ID:** `random_bytes(32)` → base64url (256-bit bearer credential).
  Only a keyed **HMAC-SHA-256 digest** is stored for lookup; never plaintext, never
  sequential/short/user-chosen. Kept out of URLs, logs, referrers, reports, localStorage.
- **Browser session:** native PHP sessions, `session.use_strict_mode`, secure +
  HttpOnly + SameSite cookies, `session_regenerate_id(true)` on recovery, configurable
  absolute + idle expiry, explicit Close Session, CSRF tokens on all state-changing
  requests. Recovery via HTTPS POST only.
- **Authorisation:** every saved-version request is scoped to the currently
  authenticated planning session; internal/version IDs alone never grant access (§58).
  Deletion revokes access immediately.
- **Versions:** immutable; sequential per-session version numbers; parent pointers;
  restore = new version from an older snapshot; compare = snapshot diff plus
  originally-saved vs recalculated-with-current-engine results, always labelled
  distinctly (§56). Optimistic concurrency control (expected head version) inside
  transactions to prevent lost updates.
- Unsaved calculations are never persisted; saving requires an explicit user action;
  retention policy is displayed before saving (§53, §62).

## 9. Security architecture (§58–§61)

Threat model (full version in `THREAT_MODEL.md`, M1 draft, M8 verification): recovery
credential guessing/theft, session hijacking/fixation, cross-session access/IDOR,
SQLi, XSS, CSRF, request replay, concurrent saves, sensitive data exposure, export
abuse, infrastructure misconfiguration, DB/resource exhaustion.

Controls:

- PDO native prepared statements; server-side validation; context-aware output
  encoding; strict content-type validation; request body limits; safe JSON parsing
  with nesting-depth limits (§58, §61).
- Security headers: CSP, Referrer-Policy, X-Content-Type-Options, frame-ancestors,
  HTTPS enforcement; safe error handling (no stack traces/SQL errors/paths in
  production responses).
- **Rate limiting** (`rate_limit_buckets`, DB-backed, atomic upserts, fixed-window
  counters with expiry): per-client + per-session + endpoint-specific + global
  ceilings; differentiated by computational cost (simulations, sensitivity grids,
  report generation, exports, recovery attempts, session creation/deletion, imports).
  Early rejection before expensive work; HTTP 429 + Retry-After; 503 on capacity
  exhaustion. Client identifiers derived without needlessly storing raw IPs; no
  trust in arbitrary X-Forwarded-For (§60).
- **Resource limits** (configurable): body size, JSON depth, properties/scenarios,
  mortgage components, offers, pension contracts, scenarios/session, versions/session,
  simulation horizon, sensitivity grid dimensions, import/report/spreadsheet sizes,
  execution time (§61). Sensitivity grids bounded to protect shared hosting (§42).
- Logging: never recovery credentials, financial snapshots, results, private request
  bodies or report contents (§62). Bounded log growth.
- Emergency maintenance mode activatable by the operator without a public admin
  interface; abuse-response runbook in `OPERATIONS.md` (§61).
- Honest claims: application-layer mitigation only; network-level DDoS protection is
  the hosting provider's responsibility and is not claimed without independent
  confirmation (§59).

Target: relevant OWASP ASVS Level 2 requirements, without claiming certification (§58).

## 10. Frontend and interaction (§7–§9)

- Server-rendered PHP templates + zero-build vanilla JS/CSS, all assets local.
  Mobile-first, responsive, light/dark themes, WCAG 2.2 AA target (verified by review
  + keyboard/screen-reader/contrast checks, not scanners alone, §66).
- Data as primary visual content: SVG charts (stacked bars, lines, sensitivity
  heatmaps, amortisation schedules, cash flows, allocation) each with an accessible
  tabular alternative; no reliance on colour alone; every slider paired with an exact
  numerical input.
- Frontend JavaScript may compute **interactive previews only**; any duplicated
  formula is verified against shared backend reference fixtures (§6). The PHP engine
  remains authoritative; independent PHP/JS financial models are not allowed to evolve.
- Three modes — Quick, Guided (adaptive questionnaire §43), Expert — operate on the
  same canonical model (§8).

## 11. Internationalisation (§9)

- External dictionaries `translations/de/*.php`, `translations/en/*.php`; locales
  de-DE and en-GB; language switch without data loss.
- Locale-aware number formatting and parsing (intl `NumberFormatter` when available,
  documented pure-PHP fallback otherwise); parsing accepts locale-correct separators.
- Translate navigation, terminology, labels, help, charts, errors, validation,
  security/privacy notices, checklists, reports and end-user docs.

## 12. Reporting (§47–§52)

- Formats: PDF, Markdown, XLSX, XLS, CSV, JSON — genuine files, generated on demand
  inside the hosting environment, never through predictable public URLs; temporary
  files removed after generation (§61).
- **Zero-dependency writers (D3):** Markdown/CSV/JSON directly; XLSX as ZIP+XML
  (ZipArchive when available; pure-PHP stored-entry ZIP writer as fallback); PDF 1.4
  with core fonts and a small layout engine (A4, cover, TOC, page numbers, tables,
  vector charts). Spreadsheet formula-injection protection for CSV/XLSX (§51).
- **Known risk:** genuine legacy `.xls` (BIFF8) is high-effort. Decision in M7:
  implement or explicitly record the limitation per §47 — never disguise another
  format as `.xls`.
- Every report includes creation date, language, non-secret reference, version
  references, app/engine versions, input snapshot, assumptions, results, risks,
  missing information, exclusions, model limitations, rule versions/sources (§48).
  **Never** the recovery credential. Reports reproducible from saved versions.
- XLSX: separate logical worksheets; executable formulas where reliable, otherwise
  authoritative static values labelled as snapshots; numeric types preserved (§51).

## 13. Testing strategy (§63–§66)

- **Self-contained PHP CLI test runner** (`bin/test`): discovery, assertions,
  fixtures, data providers, summary, non-zero exit on failure. No PHPUnit or other
  development dependency required (§63).
- Levels: unit (engine, domain, security primitives), integration (MariaDB persistence,
  migrations, session/recovery flows), fixtures (independent reference values),
  invariants (section 5.5 of this document), security (CSRF, rate limits, cross-session access, injection,
  concurrent saves, version immutability), reports (genuine PDF/XLSX/CSV/JSON
  validation with independent readers where available), i18n (localised number
  parsing), accessibility and performance checks.
- Strict TDD per feature: failing test → verify failure reason → minimal
  implementation → pass → refactor → regression run → commit (§2.5).
- Performance: measurable local benchmarks; no DB query inside simulation loops;
  PHP session lock released before long calculations where safe (§65). Local benchmarks
  are never presented as ALL-INKL production measurements.

## 14. Operations and deployment (ALL-INKL) (§67–§69)

- CLI maintenance (`bin/`): migrations, config validation, health checks, expired
  session/rate-limit cleanup, DB integrity checks, backup generation/verification/
  restoration, test execution. Verify KAS invocation before M3 scheduling. Use the protected
  M3 Task 9 HTTPS trigger only if required and approved. No anonymous
  maintenance endpoints. Backups outside the web root with restrictive permissions;
  restoration tested before claimed (§67).
- Deployment package: application code, local frontend assets, migrations, production
  config example, maintenance scripts, deployment instructions; excludes dev
  credentials, test databases, personal fixtures, dev-only artifacts (§68).
- Bilingual step-by-step ALL-INKL instructions (`DEPLOYMENT.md`, `DEPLOYMENT.de.md`)
  covering KAS database setup, PHP version/extension verification, document root →
  `public/`, HTTPS, uploads, permissions, migrations, cron, health checks, security
  header verification, save/recover verification, report downloads, backup/restore
  verification (§69). **No automatic production deployment; no access to the owner's
  real hosting account without explicit authorisation.**

### Hosting verification checklist (external dependency — cannot be verified from here)

PHP ≥ 8.3; extensions `pdo_mysql`, `sodium` (or `openssl`), `mbstring`, `json`,
`session`, `hash`, `zip` (or fallback path), `zlib`, `intl` (optional); MariaDB
version and JSON support; CronJob invocation method; document-root configuration;
HTTPS. Results recorded in `docs/hosting-verification.md`; unsupported capabilities
raise issues before public deployment (§5, §58).

## 15. Delivery decomposition and traceability (D2, §72)

Per-milestone cycle: detailed spec (if needed) → `writing-plans` plan → git worktree
isolation → subagent-driven TDD implementation → code review → verification →
integration decision. Each milestone leaves a coherent, testable application state;
security controls are built from the start of each relevant milestone, not deferred
to M8 (§72).

| Milestone | Focus |
|-----------|-------|
| M1 | Architecture & financial foundation: repo structure, test runner, canonical model core, engine (annuity, zero-interest, investment, inflation), fixtures A/B/C, invariants, threat model draft, CI-less local test workflow |
| M2 | Initial usable application: HTTP structure, bilingual UI, household, assets, real estate, mortgage calculator, investments, scenario comparison |
| M3 | Persistent sessions: schema, recovery IDs, browser sessions, immutable versions, recovery, deletion, import/export foundations |
| M4 | Advanced financing: offers, multi-component financing, special repayments, refinancing, bridge, Bauspar, collateral |
| M5 | Retirement planning: contract model, Riester/Wohn-Riester, Ruerup, occupational pension, strategies, retirement affordability |
| M6 | Decision analysis: sale break-even, affordability, invest-vs-repay, lender perspective, stress tests, sensitivity |
| M7 | Advisory preparation & reports: questionnaire, document checklist, dossier, all report formats |
| M8 | Security & production hardening: threat model verification, access-control tests, rate limiting verification, resource limits, privacy controls, dependency review |
| M9 | Final verification: full regression, independent financial/security/accessibility/performance reviews, hosting assessment, deployment package, bilingual docs, traceability verification |

**Persistent project state (maintained continuously, §2.9):** this spec;
`docs/superpowers/plans/` (per-milestone plans); `docs/requirements-traceability.md` (every
mandatory prompt section → task, files, tests, evidence, status);
`docs/execution-ledger.md`; `docs/architecture-decisions.md`;
`docs/project-status.md` (concise, continuously updated); model docs
(`FINANCIAL_MODEL.md`, `PENSION_MODEL.md`, `FINANCING_MODEL.md`); test results;
open security findings; known limitations; remaining tasks. Before any context
compaction or hand-off: persist state, record branch/commits, outstanding failures,
unresolved decisions and the exact next step; resume from persisted state.

## 16. Git workflow (§2.3)

Implementation happens in isolated branches/worktrees per the `using-git-worktrees`
skill — never uncontrolled changes on `main`. Small logical commits. No push, merge,
release or production deployment without explicit authorisation. Existing uncommitted
user changes are preserved.

## 17. Risks and open verification items

| Risk | Handling |
|------|----------|
| ALL-INKL capabilities unverified (PHP/extensions/MariaDB/cron) | Checklist in section 14 of this document; verify in KAS before deployment; raise blockers early |
| Legacy `.xls` (BIFF8) effort | M7 decision; explicit limitation recorded if infeasible (§47) |
| Local PHP 8.6 vs production minimum 8.3 | Code avoids post-8.3 features; compatibility enforced in review; minimum raised only if verified on host |
| Local MariaDB 13.1 vs host version | Conservative SQL; integration tests use portable features only |
| Scope size (75 sections) | Milestone cycles + traceability matrix prevent requirement loss (§2.9) |
| Financial correctness | Independent fixtures, invariants, independent review at M1/M9 (§64, §72) |
| Extension-dependent encryption | sodium/openssl capability verified before deployment (§58) |

## 18. Definition of done (per milestone and final)

A milestone is done only with current verification evidence: tests pass, acceptance
criteria in its plan verified, traceability matrix updated, project status updated
(§73, §2.8). Final completion requires every §73 acceptance criterion verified or
explicitly marked *implemented-but-unverified-on-target-host*, *not implemented*,
*blocked by external requirement*, or *requires owner confirmation* — with evidence.
Unverified claims ("fully secure", "GDPR compliant", "DDoS proof", "production-ready")
are never made (§74).
