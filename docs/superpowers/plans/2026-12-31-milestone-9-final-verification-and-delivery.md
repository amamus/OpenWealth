# Milestone 9 — Final Verification and Delivery Implementation Plan

> **Status:** Implementation plan, not implementation evidence or a declaration of
> production readiness. External reviews, hosting access, backup/restore drills, and
> product-owner confirmations must produce real evidence before any criterion is passed.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Verify the complete OpenWealth system, assess the actual ALL-INKL hosting target,
produce the deployment/operations package and bilingual documentation, test backup and
restoration, verify every requirement’s traceability evidence, and deliver an honest final
production-readiness assessment.

**Architecture:** Verification operates on the integrated M1–M8 release candidate in an
isolated worktree. Deployment artifacts are assembled from explicit allowlists; operational
procedures use CLI maintenance with M3's verified scheduling mechanism and operator-controlled configuration. No production
deployment occurs under this plan without separate explicit authorisation.

**Tech Stack:** PHP >= 8.3 target syntax, MariaDB, zero runtime dependencies, local test
framework, independent Python fixture derivations, external reviewers/readers where available,
and the product owner’s ALL-INKL.COM Premium KAS/hosting access for target verification.

**Spec:** `MasterImplementationPrompt.md` §63–§74; master design §13–§16;
`docs/requirements-traceability.md`, `THREAT_MODEL.md`, and all model/security documents.

**Entry conditions:** M2–M8 are integrated, full regression is green, and no known unresolved
critical/high security finding remains. External prerequisites are recorded as external
dependencies, not silently treated as failures or completed capabilities.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M9 planning baseline |
|----|----------|----------------------|
| D-M9.1 | Hosting access | Product owner provides authorised ALL-INKL KAS/hosting access and permits non-destructive verification; until then hosting compatibility is `blocked` or `requires-owner-confirmation`, not passed. |
| D-M9.2 | Independent reviewers | Engage independent financial, security, accessibility, and performance reviewers; record identity/scope/date/evidence or mark the relevant review blocked. Self-review does not satisfy independence. |
| D-M9.3 | Known limitations | Confirm the M7 legacy-XLS outcome, font/rendering limits, unverified legal/tax rules, network-DDoS boundary, and any lower-severity security limitations for final disclosure. |
| D-M9.4 | Release/deployment | Product owner separately authorises any merge, push, release, production deployment, or high-volume test; this planning document does not authorise those actions. |

## Global constraints

- Do not mark a §73 criterion passed without linked verification evidence. Distinguish
  implemented-verified, implemented-unverified-on-host, not-implemented, blocked by an
  external requirement, and requires-operator/product-owner-confirmation (§74).
- Never use unqualified claims such as fully secure, completely GDPR compliant, DDoS proof,
  guaranteed financial accuracy, or production-ready. Scope every statement to actual evidence.
- Target syntax remains PHP 8.3 even if local verification uses a newer PHP. Record exact
  PHP, MariaDB, OS, extension, reviewer, and host versions for each result.
- Do not run destructive/high-volume tests on shared production hosting without explicit
  authorisation. Backup/restore drills use authorised disposable targets and protect secrets.
- Final documentation is complete in German and English, contains no invented operator
  identities/contact details, and preserves licence/dependency notices.

## Execution checks

Use the master evidence procedure. An audit can finish with blocked items,
but public release requires verified §73 requirements, independent reviews,
reader validation of the M7 matrix, and successful authorised host checks.
Record the PHP 8.3 CLI test run separately from newer PHP linting. Compare web
and CLI integer width (64-bit required), PHP versions, extensions and effective
limits. Test the actual MariaDB version, transaction isolation, DDL interruption,
JSON support, restore, prior-schema reads and recovery after key rotation.
Recheck M3 scheduling in KAS, including restricted invocation, overlap,
cleanup failure and retry. Record measurements without user data.

## Task dependency graph

```text
Task 1 release-candidate inventory ──► Task 2 full regression/fixtures ──► Task 7 traceability
       │                                      │                              │
       ├─► Task 3 independent reviews ────────┤                              │
       ├─► Task 4 hosting assessment ─────────┤                              │
       ├─► Task 5 deployment/backup/restore ──┤                              │
       └─► Task 6 bilingual docs/operations ──┤                              │
                                              └─► Task 8 final assessment ───┘
                                              └─► Task 9 authorised delivery decision
```

Tasks 3–6 may proceed in parallel after Tasks 1–2 where external access and files are
independent; Task 7 consumes all evidence and Task 8 cannot pass unresolved criteria.

---

### Task 1: Release-candidate inventory and verification plan

**Files:**
- Create `docs/verification/release-candidate.md`,
  `docs/verification/environment-matrix.md`, and
  `docs/verification/evidence-index.md`.
- Update `docs/project-status.md`, `docs/execution-ledger.md`, and
  `docs/requirements-traceability.md`.

**Behavior and interfaces:**
- Record the exact release-candidate commit, branch/worktree, changed files since M8,
  application/schema/engine/rule versions, PHP/MariaDB/OS/extensions, and open findings.
- Map every §63–§74 verification activity to commands, fixtures, reviewers, environments,
  evidence paths, external dependencies, and honest status categories.
- Freeze the candidate for review; any subsequent code change invalidates affected evidence
  and triggers the relevant regression/review scope again.

- [ ] Generate the inventory from Git and runtime commands rather than memory.
- [ ] Confirm all M2–M8 plan tasks have implementation/evidence links or explicit open items.
- [ ] Obtain product-owner confirmation of candidate scope and external-access arrangements.

**Acceptance evidence:** candidate identity and environment are reproducible; every verification
activity has an owner, command/method, evidence destination, and status.

### Task 2: Full regression and independent financial fixtures

**Files:**
- Extend `tests/`, `tests/fixtures/`, `bin/test`, and fixture-derivation scripts only where
  verification reveals a defect; record results under `docs/verification/`.

**Behavior and interfaces:**
- Run the complete unit/integration/security/report regression from a clean candidate
  worktree with `php bin/test`; verify exit 0 and inspect exact test/assertion counts.
- Re-run every independent Python/reference derivation, including mortgage, investment,
  inflation, acquisition, simulation, financing, Bauspar, pension, break-even, stress,
  sensitivity, and report fixtures introduced by M2–M8.
- Verify accounting invariants on every applicable engine run and investigate all differences;
  never update expected values merely to match implementation output.
- Run PHP syntax checks at the 8.3 syntax floor using the available tooling and record any
  newer-runtime-only verification limitation explicitly.

- [ ] Execute and save full-suite output, exit code, environment, and candidate SHA.
- [ ] Execute independent derivations and compare exact/toleranced results with documented tolerances.
- [ ] Fix any defect with a failing regression test first, then rerun affected and full suites.

**Acceptance evidence:** automated regression and independent fixtures pass on the recorded
candidate; any unrun platform/version check is labelled unverified rather than passed.

### Task 3: Independent financial, security, accessibility, and performance reviews

**Files:**
- Create `docs/reviews/financial-review.md`, `security-review.md`,
  `accessibility-review.md`, `performance-review.md`, and scoped re-review records.
- Update `KNOWN_LIMITATIONS.md` and traceability with findings and dispositions.

**Behavior and interfaces:**
- Financial reviewer independently checks formulas, rounding, reference fixtures, accounting
  invariants, financing/Bauspar/pension restrictions, break-even/root finding, and report values.
- Security reviewer attempts to bypass session/recovery/access/CSRF/rate/resource/privacy/
  report controls and verifies that no critical/high finding remains unresolved.
- Accessibility reviewer performs keyboard, screen-reader, contrast, focus, responsive, and
  chart-alternative review; scanners alone do not satisfy the review.
- Performance reviewer distinguishes local benchmarks from target-host measurements and checks
  bounded workloads/query behavior without unauthorised production load tests.

- [ ] Record reviewer independence, scope, date, candidate SHA, methods, findings, and evidence.
- [ ] Reproduce accepted findings, fix with tests, and obtain scoped independent re-review.
- [ ] Mark reviews not performed or externally blocked as such; self-review is not independent evidence.

**Acceptance evidence:** required independent reviews exist with findings/dispositions or are
explicitly blocked; no critical/high security issue remains open at final delivery.

### Task 4: ALL-INKL hosting compatibility assessment

**Files:**
- Create `docs/verification/all-inkl-assessment.md` and update `DEPLOYMENT.md`,
  `DEPLOYMENT.de.md`, `docs/requirements-traceability.md`, and known limitations.

**Behavior and interfaces:**
- Using authorised KAS/hosting access, verify actual PHP version and 8.3 compatibility,
  required extensions (`hash`, `intl` or documented fallback, `json`, `mbstring`, `openssl`,
  `pdo_mysql`, `session`, `sodium` or documented fallback, `zip` or fallback, `zlib`),
  MariaDB version/sql mode, cron, TLS/HTTPS, document root, writable paths, and file limits.
- Run non-destructive migration, anonymous calculation, explicit save/recovery, report
  generation, cleanup, and backup/restore checks only within the authorisation scope.
- Record each capability as verified-on-host, unverified, blocked, or requiring owner action;
  local success never substitutes for host evidence.

- [ ] Complete the master-design §14 KAS checklist with actual screenshots/logs/config evidence
  that contains no secrets or financial snapshots.
- [ ] Execute authorised smoke tests and record exact host versions/results.
- [ ] Document network-level DDoS and other provider responsibilities without claiming proof.

**Acceptance evidence:** production requirements fit verified host capabilities or every gap
is explicit with owner action; no hosting criterion is inferred solely from local tests.

### Task 5: Deployment package and backup/restoration drills

**Files:**
- Create/update `bin/build-deployment-package`, `DEPLOYMENT.md`, `DEPLOYMENT.de.md`,
  `OPERATIONS.md`, `BACKUP.md` or equivalent operations sections, and verification records.
- Add package-content and restore-drill tests under `tests/integration/Operations/`.

**Behavior and interfaces:**
- Build an explicit-allowlist deployment package containing required application/public/
  migration/docs files while excluding secrets, local config, keys, logs, backups, storage,
  worktrees, development artifacts, and other §68 exclusions according to recorded policy.
- Document web-root pointing to `public/`, outside-web-root config/keys, DB creation,
  migrations, cron, TLS, permissions, maintenance mode, upgrade/rollback, and bilingual steps.
- Perform authorised backup and restoration drills on a disposable target: schema + encrypted
  snapshots + keys under documented custody, restore to a clean environment, verify recovery/
  versions/reports, and measure that no plaintext secret enters logs/package artifacts.
- Test key-loss and backup-expiry behavior honestly; key loss may make data unrecoverable.

- [ ] Write failing package exclusion, migration, backup, restore, and secret-scan tests first.
- [ ] Execute the drill and record commands, environment, candidate SHA, results, and limitations.
- [ ] Run the complete regression after any packaging/operations code change.

**Acceptance evidence:** package contents match §68 and restore is demonstrated on the recorded
target; untested production restoration remains explicitly unverified, not claimed successful.

### Task 6: Complete bilingual user, model, security, and operations documentation

**Files:**
- Complete `README.md`, `README.de.md`, `DEPLOYMENT.md`, `DEPLOYMENT.de.md`,
  `OPERATIONS.md`, `PRIVACY.md`, `SECURITY.md`, `CONTRIBUTING.md`, `CHANGELOG.md`,
  `KNOWN_LIMITATIONS.md`, `FINANCIAL_MODEL.md`, `PENSION_MODEL.md`, `FINANCING_MODEL.md`,
  `THREAT_MODEL.md`, licence/dependency notices, and German user documentation.

**Behavior and interfaces:**
- Document installation, anonymous use, sessions/recovery, versions, scenarios, financing,
  retirement, analyses, reports, privacy/retention, backup/restore, maintenance, and limitations.
- Include formulas, rounding/versioning, official rule sources/verification dates, security
  boundaries, operational responsibilities, and instructions for operator-provided identity/
  contact placeholders without inventing real identities.
- Check German and English terminology, links, commands, and report/UI text for equivalence;
  record any untranslated or externally blocked content explicitly.

- [ ] Run documentation link/command checks and bilingual completeness review.
- [ ] Have independent reviewers verify that claims match code and evidence.
- [ ] Update the documentation set and traceability links without marking unverified claims passed.

**Acceptance evidence:** §70/§74 documentation artifacts exist in required languages and are
consistent with implementation, evidence, and known limitations.

### Task 7: Requirement-by-requirement traceability verification

**Files:**
- Update `docs/requirements-traceability.md`, `docs/verification/evidence-index.md`,
  `docs/project-status.md`, and `docs/execution-ledger.md`.

**Behavior and interfaces:**
- Verify every mandatory prompt section and every §73 acceptance criterion maps to source,
  tests/fixtures/reviews, exact evidence links, candidate SHA, environment, and status.
- Check multiple properties/mortgages/offers/components, Bauspar, special repayments/
  refinancing, pensions/restrictions, scenarios, break-even, nominal/real simulation,
  stress/sensitivity, advisory/checklist, passwordless recovery/versions/deletion, all report
  formats, access/abuse/resource/privacy controls, migrations, backup/restore, responsive/
  accessibility, deployment, and documentation criteria individually.
- Mark external prerequisites and owner confirmations explicitly; an absent evidence link
  cannot be treated as a pass.

- [ ] Perform a two-person or independent read-only completeness audit of the matrix.
- [ ] Resolve or explicitly disposition every missing/stale evidence link.
- [ ] Generate the final criterion summary directly from the verified matrix.

**Acceptance evidence:** every mandatory requirement is represented and every passed criterion
has current evidence; incomplete verification is distinguishable from failure or capability.

### Task 8: Final production-readiness assessment and delivery decision

**Files:**
- Create `FINAL_ASSESSMENT.md` and `docs/verification/final-results.md`.
- Update `README.md`, `README.de.md`, `KNOWN_LIMITATIONS.md`, `CHANGELOG.md`, and
  `docs/project-status.md` with the actual final state.

**Behavior and interfaces:**
- Deliver the §74 artifact list or mark each missing item explicitly: source, approved design,
  schema/migrations, engine, tests/fixtures, deployment package, bilingual user docs, financial/
  retirement/financing models, threat/security docs, ALL-INKL instructions, operations,
  traceability, test/review results, known limitations, and final assessment.
- Classify every criterion using the five §74 categories and link evidence. State residual
  risks, external responsibilities, unverified host behavior, and owner actions plainly.
- Present the release candidate for product-owner integration/deployment decision; do not
  merge, push, deploy, or declare production readiness under this task’s own authority.

- [ ] Verify the assessment against the evidence index and independent review dispositions.
- [ ] Obtain product-owner review and record acceptance, requested changes, or blocked items.
- [ ] Commit documentation with the required trailer; any release action needs separate authorization.

**Acceptance evidence:** final assessment is evidence-based, complete about limitations, and
contains no unsupported security/compliance/accuracy/readiness claim.

### Task 9: Authorised final delivery and post-delivery verification

**Files:**
- Update `docs/execution-ledger.md`, `docs/project-status.md`, release notes, and deployment
  verification records only after the product owner authorises the specific action.

**Behavior and interfaces:**
- Execute only the authorised merge/push/package/deployment step; preserve the candidate SHA
  and verify the resulting remote/artifact identity matches the reviewed candidate.
- If deployment is authorised, repeat non-destructive smoke, migration, backup, recovery,
  report, and security-header checks on the target and record actual results.
- If any action is not authorised or externally blocked, leave the candidate intact and record
  the exact next action rather than implying delivery occurred.

- [ ] Confirm authorisation scope immediately before any external action.
- [ ] Verify remote/artifact SHA and post-action smoke evidence; roll back only under the
  authorised operations procedure.
- [ ] Record final status and remaining owner/external actions in persistent project state.

**Acceptance evidence:** delivered artifact identity and post-delivery checks match the reviewed
candidate, or the final record explicitly states that delivery remains unauthorised/blocked.

## Milestone 9 definition of done

- [ ] Full regression and all independent fixtures pass on the exact release-candidate SHA.
- [ ] Required independent financial/security/accessibility/performance reviews are recorded,
  with no unresolved critical/high security finding and explicit blocked reviews where applicable.
- [ ] ALL-INKL capabilities and production smoke tests are verified on the authorised host or
  explicitly marked unverified/blocked/requires-owner-confirmation.
- [ ] Deployment package exclusions and backup/restoration drills have executable evidence.
- [ ] German and English documentation, operations, models, security/privacy notices, and known
  limitations are complete and consistent with the implementation.
- [ ] Every §73 criterion has current evidence and an honest §74 status; the product owner makes
  the separate integration/deployment decision without any unsupported readiness claim.
