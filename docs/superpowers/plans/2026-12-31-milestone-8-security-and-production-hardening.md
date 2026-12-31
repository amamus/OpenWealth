# Milestone 8 — Security and Production Hardening Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. Basic security controls were required in M2–M7; this
> milestone verifies and hardens the complete attack surface rather than introducing
> security for the first time.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Verify the implemented system against the threat model; complete session and
access-control review, abuse mitigation, rate limiting, resource bounds, privacy and
retention controls, dependency review, accessibility/performance evidence, and operational
response procedures without making unsupported security or compliance claims.

**Architecture:** Cross-cutting controls live in `src/Http`, `src/Infrastructure/Security`,
`src/Infrastructure/Persistence`, configuration, CLI maintenance, and operations docs.
Domain financial code remains presentation- and I/O-free. Tests exercise real middleware,
repositories, and application routes rather than only checking documentation.

**Tech Stack:** PHP >= 8.3, zero runtime dependencies, MariaDB/PDO, native sessions,
sodium/OpenSSL, local assets, configurable limits and rate buckets, bilingual UI/notices.

**Spec:** `MasterImplementationPrompt.md` §58–§66, §67–§71, §73–§74; master design
§9, §13–§16; `THREAT_MODEL.md` and `docs/architecture-decisions.md`.

**Entry conditions:** M2–M7 surfaces are integrated and their baseline security tests pass.
Open findings are recorded with severity and evidence. No destructive or high-volume test
is run against shared production hosting without separate explicit authorisation.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M8 planning baseline |
|----|----------|----------------------|
| D-M8.1 | ASVS scope | Map relevant OWASP ASVS Level 2 requirements to implemented controls and tests; do not claim ASVS certification or full coverage without an independent assessment. |
| D-M8.2 | Retention defaults | Record configurable defaults for inactive sessions, browser sessions, rate buckets, logs, temporary reports, and backups; privacy notices must match actual behavior and backup-expiry caveats. |
| D-M8.3 | Maintenance mode | Provide an operator-activated local configuration/CLI mechanism with no public admin interface, bilingual maintenance response, and documented recovery procedure. |

## Global constraints

- Never log recovery credentials, financial snapshots/results, private request bodies,
  report contents, keys, or secrets. Log growth is bounded and log tests scan for leakage.
- Production secrets, keys, DB credentials, source, backups, and private storage remain
  outside `public/`; deployment configuration is checked rather than assumed.
- Application-layer abuse mitigation is not network-level DDoS protection. Document the
  hosting provider boundary and do not claim “DDoS proof”, “fully secure”, or GDPR compliance.
- Every limit is configurable, enforced server-side, and tested at/below/above its boundary.
  Expensive work is rejected before simulation/export/database effort where feasible.
- No known unresolved critical/high-severity finding may remain at milestone completion;
  lower-severity findings require an explicit owner-approved limitation and traceability entry.
- All new/changed notices, errors, maintenance pages, and operational user text are bilingual.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/integration/Security/SurfacePolicyTest.php` |
| 2 | `php bin/test tests/integration/Security/SessionAccessTest.php` |
| 3 | `php bin/test tests/integration/Security/RateLimiterTest.php` |
| 4 | `php bin/test tests/integration/Security/ResourceLimitsTest.php` |
| 5 | `php bin/test tests/integration/Security/RetentionTest.php` |
| 6 | `php bin/test tests/integration/Security/HeadersTest.php` |
| 7 | `php bin/test tests/integration/Operations/MaintenanceModeTest.php` |

Re-run M2 workload and session tests, M3 recovery, migration and scheduling
tests, and the M7 report matrix before tuning. Add one failing case for each
uncovered boundary to `tests/integration/Security/SurfacePolicyTest.php`.
Run `php bin/test tests/integration/Security` and the master verification
procedure. Require each route to have a named owner, limits, rejection tests
and evidence of no private data in errors. Verify session-lock release,
stale-request rejection and authenticated scheduler replay handling.

## Task dependency graph

```text
Task 1 threat-model inventory ──► Task 2 access/session tests ──► Task 8 final review
       │                                  │                         │
       ├─► Task 3 rate/abuse controls ────┤                         │
       ├─► Task 4 resource limits ────────┤                         │
       ├─► Task 5 privacy/retention ──────┤                         │
       ├─► Task 6 headers/config/secrets ─┤                         │
       ├─► Task 7 dependency/ops/perf/a11y ┘                         │
       └─────────────────────────────────────────────────────────────┴─► Task 9 docs/delivery state
```

Tasks 3–7 may proceed in parallel after Task 1 where files are disjoint; Task 2 supplies
cross-cutting authorization tests and Task 8 integrates the complete security evidence.

---

### Task 1: Threat-model verification and attack-surface inventory

**Files:**
- Update `THREAT_MODEL.md`, `SECURITY.md`, `docs/architecture-decisions.md`, and
  `docs/requirements-traceability.md`.
- Create `docs/security/attack-surface-inventory.md` and security test mapping.

**Behavior and interfaces:**
- Enumerate every public route, CLI command, session/recovery flow, version/export/import/
  report endpoint, database table, temporary storage location, log, and operational process.
- Map each threat—credential theft/guessing, hijacking/fixation, IDOR, SQLi, XSS, CSRF,
  replay, concurrent saves, data exposure, export abuse, misconfiguration, and exhaustion—
  to implemented controls and executable tests.
- Record unverified controls, external responsibilities, and limitations explicitly; do not
  mark a threat mitigated solely because a document mentions it.

- [ ] Inventory actual routes/files/config from the integrated code before writing claims.
- [ ] Add missing threat/control/test mappings and severity-ranked findings.
- [ ] Review the inventory independently and link every finding to a fix or accepted limitation.

**Acceptance evidence:** every implemented surface and §58 threat has a control/test/evidence
link or an explicit unresolved finding; no unsupported mitigation claim remains.

### Task 2: Session security and access-control test suite

**Files:**
- Extend `tests/integration/Security/` with session, recovery, authorization, IDOR,
  CSRF, replay, concurrency, and deletion-revocation tests.
- Fix defects in `src/Http`, `src/Application`, and `src/Infrastructure` discovered by tests.

**Behavior and interfaces:**
- Verify strict sessions, cookie flags, idle/absolute expiry, regeneration, recovery across
  devices, wrong-credential rejection, CSRF on every mutation, and safe error responses.
- Attempt cross-session access to every session/version/offer/contract/scenario/report/
  export/import identifier; internal IDs alone must never grant access.
- Verify concurrent-save conflicts, restore-as-new, immediate deletion revocation, and
  recovery-credential absence from URLs/logs/reports/referrers/localStorage.

- [ ] Write attack-shaped tests before fixing each discovered defect; preserve the failing
  evidence and expected reason in the execution ledger.
- [ ] Implement minimal fixes without weakening or deleting the attack tests.
- [ ] Run focused security tests and full `php bin/test` after every fix group.

**Acceptance evidence:** the complete access-control matrix passes; no critical/high session
or authorization finding remains open; evidence identifies the tested routes and environment.

### Task 3: Rate limiting and application-layer abuse mitigation

**Files:**
- Extend `src/Infrastructure/Security/RateLimiter.php`, policies, middleware,
  `rate_limit_buckets` repository, configuration, translations, and security tests.
- Update `OPERATIONS.md` with the abuse-response runbook.

**Behavior and interfaces:**
- Tune and verify per-client/session/endpoint-cost/global limits for recovery, session
  creation/deletion, saves, imports, exports, simulations, sensitivity grids, and reports.
- Test atomic updates, expiry, bounded bucket growth, early rejection, `429 + Retry-After`,
  `503` capacity behavior, and configured-proxy-only forwarded-address handling.
- Ensure the limiter creates no unbounded files, DB rows, memory, storage, or logs and uses
  no long sleep calls. Document that network DDoS protection remains a provider responsibility.

- [ ] Write failing boundary/atomicity/expiry/proxy/capacity/resource-growth tests first.
- [ ] Implement minimal fixes and configurable policies; add bilingual rejection responses.
- [ ] Run focused abuse tests, bounded local load smoke tests, and the full suite.

**Acceptance evidence:** abuse controls work under local tests with bounded resources;
production/load behavior not tested on the host is labelled unverified-on-host.

### Task 4: Resource-consumption limits and extreme-input handling

**Files:**
- Create/extend `config/limits.php`, `src/Http/Middleware/ResourceLimitMiddleware.php`,
  `src/Application/Validation/LimitValidator.php`, workload guards, and tests.
- Update `FINANCIAL_MODEL.md` with measured extreme-input behavior and accepted domain bounds.

**Behavior and interfaces:**
- Enforce request body size, JSON depth, properties/components/offers/contracts/scenarios/
  versions per session, simulation horizon, sensitivity dimensions/count, import/report/
  spreadsheet sizes, spreadsheet rows, execution time, and feasible concurrency limits.
- Revalidate M2 application limits and the 0.1.1 monetary envelope at both
  signs of 2^53 − 1 cents and one cent beyond. Include compounded overflow,
  oversized intermediates, invalid floats and impossible aggregate workloads.
  Verify rejection before unsafe casts and before expensive work where possible.
- Return safe bilingual validation/capacity errors and reject before expensive work; never
  silently clip a requested horizon/grid or partially execute an over-limit workload.

- [ ] Write failing below/at/above-boundary tests for every limit and regression tests for
  the measured ≥2^63-cent wrap regime and tiny/underflow mortgage cases.
- [ ] Implement central limit enforcement and domain input bounds with checked arithmetic.
- [ ] Run focused tests, resource smoke checks, and the full suite.

**Acceptance evidence:** all limits have boundary evidence; extreme inputs fail cleanly;
no over-limit workload silently runs or returns misleading partial results.

### Task 5: Privacy, retention, and data-leakage verification

**Files:**
- Extend `src/Infrastructure/Maintenance/RetentionService.php`, cleanup CLI, configuration,
  `PRIVACY.md`, bilingual privacy/legal-notice templates, and privacy tests.

**Behavior and interfaces:**
- Verify data minimisation and absence of advertising, tracking, fingerprinting, third-party
  fonts/scripts/analytics, unnecessary personal fields, and sensitive document uploads.
- Test configurable retention for inactive saved sessions, browser sessions, rate buckets,
  logs, temporary reports, and backups; display policy before saving and support export/deletion.
- Explain restricted-backup expiry after deletion and avoid invented operator identities or
  contact details. Scan logs, exports, reports, errors, and templates for prohibited data.

- [ ] Write failing retention-boundary, deletion/export, local-asset, prohibited-field,
  backup-caveat, and log/report leakage tests first.
- [ ] Implement fixes and bilingual notices; align documentation with measured behavior.
- [ ] Run focused privacy tests and the full suite.

**Acceptance evidence:** privacy controls and retention behavior have executable evidence;
docs state actual responsibilities and do not claim GDPR compliance merely from hosting location.

### Task 6: Security headers, deployment configuration, and secret boundaries

**Files:**
- Extend security-header middleware, `public/.htaccess`, config loaders, deployment checks,
  `SECURITY.md`, and header/configuration tests.

**Behavior and interfaces:**
- Verify CSP, frame-ancestors, Referrer-Policy, X-Content-Type-Options, HTTPS enforcement,
  content-type validation, cache policy for private/public responses, and safe production errors.
- Test that secrets/keys/config/source/logs/backups/private storage are outside the web root
  and that sample deployment packages exclude local secrets, tests/dev artifacts according to
  the recorded package policy, and runtime writable paths are minimally scoped.
- Ensure CSP and headers do not break required local assets or bilingual report downloads;
  record any host-level control that cannot be verified locally.

- [ ] Write failing header, cache, content-type, error-disclosure, secret-path, and package-
  content tests before implementation.
- [ ] Implement minimal configuration/middleware/package fixes.
- [ ] Run focused tests and the full suite; record host-only checks as pending M9 evidence.

**Acceptance evidence:** local header/config/package tests pass; target-host TLS/KAS behavior
is explicitly separated as external verification rather than claimed from local tests.

### Task 7: Dependency, operations, performance, and accessibility review

**Files:**
- Update `DEPENDENCIES.md` or licence inventory, `OPERATIONS.md`, `CHANGELOG.md`,
  benchmark scripts/results under `tests/` or `docs/performance/`, and accessibility checklists.
- Extend maintenance mode and CLI tests.

**Behavior and interfaces:**
- Inventory every runtime/dev tool and licence; verify the application remains zero-external-
  dependency and preserves Apache-2.0/license notices. Python is dev-only fixture tooling.
- Implement/test operator-only emergency maintenance mode, CLI maintenance/cleanup/migration
  commands, cron documentation, bounded logs, and abuse response without a public admin surface.
- Measure local simulation/report/query workloads with bounded benchmarks labelled local-only;
  distinguish them from M9 target-host measurements.
- Review keyboard operation, screen-reader labels, contrast, focus, responsive layouts,
  exact inputs for sliders, and chart table alternatives manually plus with automated checks.

- [ ] Add failing maintenance/CLI/dependency-inventory/performance-guard/accessibility checks.
- [ ] Implement fixes and record manual review evidence separately from scanner output.
- [ ] Run focused tests, local benchmarks, full suite, and independent accessibility review.

**Acceptance evidence:** dependency and operations inventories are complete; benchmarks are
labelled local-only; accessibility findings are fixed or explicitly recorded, not scanner-waved.

### Task 8: Consolidated security regression and independent review

**Files:**
- Create `docs/security/verification-results.md`, update `THREAT_MODEL.md`, `SECURITY.md`,
  `KNOWN_LIMITATIONS.md`, and `docs/requirements-traceability.md`.
- Add any missing regression tests under `tests/integration/Security/`.

- [ ] Run the complete security/access-control/abuse/resource/privacy/header suite from a
  clean worktree and record exact counts, exit code, environment, and test scope.
- [ ] Run the full application regression and independent fixture derivation to detect
  security-fix regressions in financial behavior.
- [ ] Commission an independent read-only security review that attempts to prove controls
  bypassable; triage findings by severity and reproduce each accepted finding locally.
- [ ] Fix critical/high findings with failing tests first and obtain scoped re-review; record
  owner-approved lower-severity limitations explicitly.
- [ ] Mark each §58–§62 and related §73 criterion with evidence or unverified/blocked status.

**Acceptance evidence:** no known unresolved critical/high finding remains; all claims are
scoped to executed tests and independent review; external/host verification remains distinct.

### Task 9: Milestone documentation and coherent delivery state

**Files:**
- Update `README.md`, `README.de.md`, `SECURITY.md`, `PRIVACY.md`, `OPERATIONS.md`,
  `KNOWN_LIMITATIONS.md`, `CHANGELOG.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and `docs/requirements-traceability.md`.

- [ ] Document implemented controls, test evidence, operational responsibilities, network-
  level DDoS boundaries, retention, maintenance mode, and known limitations in both languages
  where user-facing.
- [ ] Verify the application remains coherent and testable after hardening; run `php bin/test`
  one final time and record the result before committing.
- [ ] Commit small logical changes with the required trailer; merge/push/deployment requires
  separate explicit product-owner authorisation.

**Acceptance evidence:** documentation matches code/test evidence and contains no unqualified
“secure”, “DDoS proof”, “GDPR compliant”, or “production-ready” claim.

## Milestone 8 definition of done

- [ ] Threat model and attack-surface inventory map every surface to controls and tests.
- [ ] Session, access-control, CSRF, rate-limit, abuse, resource, privacy, header, and secret-
  boundary suites pass, including extreme-input regressions.
- [ ] Retention, maintenance mode, operations runbook, dependency inventory, local benchmarks,
  and accessibility review have recorded evidence.
- [ ] Independent security review finds no unresolved critical/high issue; lower-severity
  limitations are explicit and owner-approved.
- [ ] Full regression exits 0 and all documentation/traceability claims match actual evidence.
