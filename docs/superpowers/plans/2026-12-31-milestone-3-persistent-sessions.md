# Milestone 3 — Persistent Planning Sessions Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. Proposed configuration defaults below require
> product-owner confirmation and must be recorded as decisions, not represented as
> already approved.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Add explicit, passwordless persistent planning sessions to the M2 application:
MariaDB migrations and repositories, cryptographically secure recovery IDs, temporary
browser sessions, application-level encrypted snapshots, immutable versions, recovery,
deletion, import/export foundations, rate limiting, and retention controls.

**Architecture:** HTTP/application services call `src/Infrastructure/Persistence`
repositories using PDO prepared statements. Domain simulation remains independent of
the database. Persistent snapshots are encrypted before storage; only keyed digests of
recovery credentials are stored. Migrations remain CLI-only. Periodic cleanup follows the protected Task 9 scheduling contract.

**Tech Stack:** PHP >= 8.3, MariaDB 10.6+-compatible conservative SQL, InnoDB,
`utf8mb4`, UTC timestamps, PDO MySQL, sodium XChaCha20-Poly1305 with OpenSSL
AES-256-GCM fallback, zero dependencies.

**Spec:** `MasterImplementationPrompt.md` §53–§62, §67; master design §7–§9, §13–§15.

**Entry conditions:** M2 leaves a coherent anonymous application. Product owner has
confirmed the M2 working-state boundary and the canonical money API. Local MariaDB is
available for integration tests; target-host extension/version verification remains a
separate M9 evidence item.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M3 planning baseline |
|----|----------|----------------------|
| D-M3.1 | Encryption key lifecycle | Generate independent random 32-byte keys, store them in `config/` outside `public/`, document backup/rotation/loss behavior in `SECURITY.md`, and treat key loss as unrecoverable data loss. |
| D-M3.2 | Rate-limit defaults | Use configurable per-client, per-session, endpoint-cost, and global ceilings with atomic fixed-window buckets, early rejection, `429 + Retry-After`, and `503` on capacity exhaustion; exact values are configuration reviewed before release. |
| D-M3.3 | Expiry and retention | Make browser idle/absolute expiry, inactive-session retention, rate-limit retention, log retention, and backup retention configurable; display the applicable policy before saving and record chosen defaults in operations/privacy docs. |
| D-M3.4 | Host capabilities | Verify KAS invocation before scheduling. Verify sodium/OpenSSL/PDO MySQL/MariaDB capabilities on the target host before public deployment; lack of verification is reported as unverified-on-host, never as a failure or a passed criterion. |

## Global constraints

- Unsaved M2 calculations remain non-persistent. Saving requires an explicit user action.
- Recovery IDs are 256-bit bearer credentials generated with `random_bytes(32)` and
  base64url-encoded. Store only an HMAC-SHA-256 digest keyed by a server secret; never
  log, URL-encode, report, or persist the plaintext credential.
- Use native prepared statements, transactions, foreign keys, unique constraints, and
  optimistic concurrency. Internal version IDs never authorise cross-session access.
- Snapshots use authenticated encryption before storage. Keys, DB credentials, logs,
  backups, and private storage remain outside the public web root.
- Browser sessions use strict mode, secure/HttpOnly/SameSite cookies, regeneration on
  recovery, CSRF on every mutation, configurable idle/absolute expiry, and explicit Close Session.
- Versions are immutable. Restore creates a new version; comparison labels originally
  saved results separately from results recalculated with the current engine/rules.
- Never log recovery credentials, financial inputs/results, private request bodies, or
  report contents. All new UI and notices are bilingual.

## Task dependency graph

Execute in dependency order, preserving task IDs for traceability.

1 → 2 → 6 → 8 → 3 → 9 → 4 → 5 → 7 → 10. Keep routes disabled until their full chain passes.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/integration/Infrastructure/Database/MigrationRunnerTest.php` |
| 2 | `php bin/test tests/integration/Persistence/VersionRepositoryTest.php` |
| 3 | `php bin/test tests/unit/Domain/Session/RecoveryCredentialTest.php` |
| 4 | `php bin/test tests/integration/Session/RecoveryLifecycleTest.php` |
| 5 | `php bin/test tests/integration/Persistence/FirstSaveTest.php` |
| 6 | `php bin/test tests/integration/Persistence/KeyRotationTest.php` |
| 7 | `php bin/test tests/integration/Application/SessionExchangeTest.php` |
| 8 | `php bin/test tests/integration/Security/RateLimiterTest.php` |
| 9 | `php bin/test tests/integration/Operations/CleanupTriggerTest.php` |

Use the master RED/GREEN procedure for each named integration case. Task 2 uses synthetic ciphertext only. Task 6 supplies the encryption adapter before Task 5 connects version writes. Task 8 replaces M2 counters without a gap. Task 4 prepares browser authentication, Task 5 enables the first save and recovery routes only after end-to-end checks.

### Task 1: MariaDB schema and executable migrations

**Files:**
- Create `migrations/` versioned SQL/PHP migration definitions and `bin/migrate`.
- Create `src/Infrastructure/Database/MigrationRunner.php`, `ConnectionFactory.php`,
  and schema metadata; extend `src/Domain/Model/SchemaVersion.php` as required.
- Create `tests/integration/Infrastructure/Database/MigrationRunnerTest.php`.

**Behavior and interfaces:**
- Create `planning_sessions`, `planning_versions`, `application_schema_migrations`,
  and `rate_limit_buckets`; add only justified auth/metadata tables.
- Use InnoDB, `utf8mb4`, UTC timestamps, foreign keys, unique constraints, indexes,
  and `JSON_VALID` checks where JSON is stored. Avoid MySQL-only features.
- `bin/migrate` supports explicit up/down/status operations, is CLI-only, records each
  applied version atomically, and never exposes credentials or snapshot contents.

- [ ] First add `tests/integration/Persistence/MigrationRecoveryTest.php`.
  MariaDB DDL can commit implicitly. Serialize migrations, record pending
  steps, verify actual schema postconditions and mark a version complete
  only after all steps pass. Inject interruption after each DDL step and
  before final bookkeeping. Resume safely or stop on schema drift. Test
  explicit compensation or restore on disposable data before destructive down.
- [ ] Write migration discovery, ordering, up/down, duplicate-version, and failure
  recovery tests against a disposable local schema first.
- [ ] Implement the schema and runner with prepared statements and transactional
  migration bookkeeping.
- [ ] Run focused integration tests and `php bin/test`.

**Acceptance evidence:** clean migrate/status/re-run behavior is demonstrated locally;
migration failures leave no partially recorded version; no public migration route exists.

### Task 2: PDO persistence repositories

**Files:**
- Create `src/Infrastructure/Persistence/PdoPlanningSessionRepository.php`,
  `PdoPlanningVersionRepository.php`, `PdoRateLimitRepository.php`, repository
  interfaces, and `src/Infrastructure/Database/Transaction.php`.
- Create integration tests under `tests/integration/Infrastructure/Persistence/`.

**Behavior and interfaces:**
- Repositories expose session creation/lookup/deletion, version append/list/get/head,
  and rate-limit bucket operations required by later tasks.
- Every SQL value uses prepared statements; every version read/write is scoped by the
  authenticated planning-session identity.
- Transactions provide atomic head-version checks and appends; concurrent stale writes
  produce a conflict result rather than overwriting history.

- [ ] Write failing repository tests for CRUD, invalid IDs, cross-session scoping,
  transaction rollback, and concurrent head conflicts.
- [ ] Implement interfaces and PDO adapters; keep SQL out of Domain and controllers.
- [ ] Run focused integration tests and the full suite.

**Acceptance evidence:** repository tests pass against local MariaDB; cross-session
access and silent overwrite attempts are rejected by tests.

### Task 3: Secure recovery credential service

**Files:**
- Create `src/Domain/Session/RecoveryCredential.php`,
  `src/Infrastructure/Security/RecoveryCredentialService.php`, and key/digest config.
- Create `tests/unit/Domain/Session/` and security integration tests.

**Behavior and interfaces:**
- Generate `random_bytes(32)` credentials and display the base64url value exactly once.
- Store only `hash_hmac('sha256', $credential, $serverKey)`-style keyed digests with
  constant-time comparison; never store plaintext or unsalted general-purpose hashes.
- Recovery uses HTTPS POST only; credentials stay out of URLs, referrers, logs,
  reports, analytics, and localStorage. Close Session ends only the current browser session.

- [ ] Write failing tests for entropy/length/encoding, digest-only storage, wrong
  credential rejection, constant-time lookup behavior, revocation, and log/reporter scans.
- [ ] Implement generation, digest lookup, recovery, and revocation services.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** tests demonstrate 256-bit generation, no plaintext persistence,
wrong-credential rejection, cross-device recovery, and immediate revocation on deletion.

### Task 4: Temporary browser-session authentication

**Files:**
- Create `src/Application/Session/BrowserSessionService.php`,
  `src/Http/Middleware/SessionAuthMiddleware.php`, recovery/close-session controllers,
  templates, and translations.
- Create `tests/integration/Application/Session/` tests.

**Behavior and interfaces:**
- Upgrade the M2 anonymous session on first save or explicit recovery. Apply
  strict mode, secure cookie flags, idle/absolute expiry, and `session_regenerate_id(true)`
  on privilege/change transitions.
- Scope every saved-version request to the authenticated session; deletion revokes all
  associated access. CSRF protects recovery, save, restore, export, and deletion.
- Recovery and session-management text is available in German and English and never
  exposes whether unrelated sessions exist.

- [ ] Test `tests/integration/Session/RecoveryLifecycleTest.php` with two devices.
  Close A, clear its CSRF and private state, verify B and fresh recovery still
  work. On deletion revoke all browser grants and recovery access immediately,
  including stale cookies. Recheck ownership and revocation on each request.
  Credential rotation, if offered, requires separate explicit confirmation,
  atomic replacement and tests for rejection of the old credential.
- [ ] Write failing tests for fixation, expiry, cookie flags, CSRF, recovery across a
  fresh browser session, cross-session denial, and Close Session.
- [ ] Implement authentication middleware, controllers, and bilingual templates.
- [ ] Run focused integration tests and the full suite.

**Acceptance evidence:** session security tests pass; recovery works from a fresh session;
IDOR/cross-session attempts and revoked credentials are denied.

### Task 5: Immutable versions and optimistic concurrency

**Files:**
- Create `src/Application/Version/VersionService.php`,
  `VersionComparator.php`, `VersionConflict.php`, controllers/templates, and tests.
- Extend persistence repositories from Task 2.

**Behavior and interfaces:**
- Append immutable, sequentially numbered versions with parent pointers and a complete
  versioned input snapshot plus schema/engine/app/rule versions and optional output summary.
- Save uses an expected head version inside a transaction; stale saves return a conflict
  and require reload/merge rather than silent overwrite.
- Restore copies an older snapshot into a new head version. Compare shows snapshot
  differences and distinctly labels original saved output versus current-engine output.

- [ ] In `tests/integration/Persistence/FirstSaveTest.php` interrupt each
  first-save step. Session, recovery digest and encrypted version 1 must
  commit together or leave no records. Display the ID only after success,
  with secure copy/download, confidentiality, full-access and no-email-recovery
  warnings. Regenerate browser identity. Enforce visible session, scenario and
  version quotas transactionally, including concurrent last-slot saves.
- [ ] In `tests/integration/Persistence/SnapshotCompatibilityTest.php` pin
  fixtures under `tests/fixtures/snapshots/` for each input schema. Implement
  `src/Application/Versioning/SnapshotReader.php` with explicit version
  dispatch, immutable original bytes and transformations on working copies.
  Keep DB migration versions separate from input, app, rule and engine versions.
  Preserve assumptions, source dates, scenario/offer/contract/checklist data
  and encrypted original results needed for historical reports. When absent,
  label originals unavailable. Never silently default newly required fields.
  Reject unknown schemas without writes. M4–M7 must add old/new round-trip,
  compare, restore-as-new and export tests before each schema change ships.
- [ ] Write failing tests for immutability, sequencing, parent links, stale-write
  conflicts, restore-as-new, comparison labels, and per-session version limits.
- [ ] Implement version services and bilingual history/compare/restore UI.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** multiple immutable versions remain accessible under one recovery
ID; concurrent saves cannot lose updates; restoration never mutates history.

### Task 6: Application-level snapshot encryption and key management

**Files:**
- Create `src/Infrastructure/Security/SnapshotEncryptor.php`,
  `SodiumSnapshotEncryptor.php`, `OpensslSnapshotEncryptor.php`, `KeyRing.php`,
  `config/` local-key loading, and `SECURITY.md` lifecycle documentation.
- Create unit/integration encryption tests.

**Behavior and interfaces:**
- Encrypt canonical JSON snapshots before repository storage using sodium
  XChaCha20-Poly1305; use OpenSSL AES-256-GCM only as an explicit fallback.
- Generate random 32-byte keys, identify key versions without exposing key material,
  authenticate associated session/version metadata, and reject tampering or wrong keys.
- Document generation, storage outside `public/`, backup, rotation, recovery, and the
  honest consequence of key loss. Never commit real keys or secrets.

- [ ] Test key-version selection and rotation with old ciphertext in
  `tests/integration/Persistence/KeyRotationTest.php`. Bind session, version,
  schema and algorithm metadata. Reject unsupported algorithms and missing
  keys without plaintext fallback. Retain protected old lookup keys while
  existing recovery IDs depend on them. Test lookup after key changes.
- [ ] Write failing round-trip, tamper, wrong-key, nonce-uniqueness, fallback, and
  missing-extension tests before implementation.
- [ ] Implement encryptor selection and key loading; integrate with version writes/reads.
- [ ] Run focused tests and the full suite; inspect stored test rows to confirm ciphertext.

**Acceptance evidence:** plaintext snapshots are absent from test storage; tampering and
wrong keys fail closed; key lifecycle documentation contains no invented operational claims.

### Task 7: JSON export and validated import foundations

**Files:**
- Create `src/Application/Export/SnapshotExporter.php`,
  `src/Application/Import/SnapshotImporter.php`, controllers, and tests.

**Behavior and interfaces:**
- Export the authenticated user's decrypted canonical snapshot as versioned JSON with
  schema/engine/app/rule versions and no recovery credential or encryption key.
- Import enforces content type, file-size and JSON-depth limits, schema compatibility,
  field validation, item-count limits, and explicit conflict handling; invalid input
  creates no partial session/version.
- Exports are generated on demand, use non-predictable response handling, send
  `Cache-Control: no-store`, and are removed from temporary storage after generation.

- [ ] Test `tests/integration/Application/SessionExchangeTest.php` with two
  versions and two owners. Offer distinct whole-session history and single
  version exports including export timestamp, versions, assumptions and
  scenarios. Preserve lineage with session-local references. Import into
  a fresh session by default, generating new IDs and credentials. Only an
  explicit authorised append may create a new version on an existing head.
  Validate all entries before committing. Imported results are untrusted.
- [ ] Write failing tests for round-trip, credential omission, malicious depth/size,
  unknown fields/versions, invalid money values, CSRF, and cross-session import.
- [ ] Implement exporter/importer and bilingual UI; reuse M2 Task 4 canonical validation.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** valid round-trips preserve data; malformed/hostile imports are
rejected atomically; exports contain no secrets and are not publicly predictable URLs.

### Task 8: Database-backed rate limiting

**Files:**
- Create `src/Infrastructure/Security/RateLimiter.php`,
  `RateLimitMiddleware.php`, `RateLimitPolicy.php`, repository methods, config, and tests.

**Behavior and interfaces:**
- Apply configurable per-client, per-session, endpoint-cost, and global limits to
  recovery attempts, session creation/deletion, saves, imports, exports, simulations,
  and other expensive routes as they appear.
- Use atomic bucket updates with expiry and bounded storage; reject before expensive
  work where possible. Return `429` with `Retry-After`, or `503` when capacity is exhausted.
- Do not trust arbitrary `X-Forwarded-For`; minimise raw IP retention and never use long
  sleeps or unbounded log/file creation as abuse controls.

- [ ] Write failing tests for atomic increments, expiry, endpoint differentiation,
  global ceilings, proxy handling, 429/503 responses, and bounded bucket growth.
- [ ] Implement limiter, middleware, policies, and bilingual error responses.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** abuse tests demonstrate early rejection and bounded storage;
rate limiting does not itself create unbounded resource consumption.

### Task 9: Retention and maintenance CLI

**Files:**
- Create `bin/cleanup`, `src/Infrastructure/Maintenance/RetentionService.php`,
  configurable retention policies, and integration tests.
- Update `OPERATIONS.md` and privacy notice templates.

**Behavior and interfaces:**
- Delete or anonymise expired inactive sessions, associated versions, rate-limit buckets,
  and temporary files according to configurable policies and transactional batch bounds.
- Explain that deleted records may remain in restricted backups until backup expiry;
  never claim immediate erasure from backups.
- CLI commands are authenticated by local operator access, produce no financial content
  in logs, and support dry-run/reporting without exposing snapshots.

- [ ] Before scheduling, verify the authorised account's KAS invocation
  method in `docs/hosting-verification.md`. [KAS CronJobs](https://all-inkl.com/en/support/tutorials/kas/tools/cronjobs/setup_479.html)
  use web requests. Keep CLI cleanup and, only if required and approved,
  add a fixed-purpose HTTPS scheduler adapter with dedicated authentication
  outside URLs, no arbitrary arguments, bounded batches, single-run locking,
  idempotent retry, safe failure reporting and no public admin functions.
  In `tests/integration/Operations/CleanupTriggerTest.php` reject anonymous
  calls, exercise repeated/concurrent invocation and resume after failure.
  Block scheduling if secure invocation is unavailable. Never expose migrations.
- [ ] Write failing tests for expiry boundaries, associated-version deletion, batch
  limits, dry-run behavior, backup caveat text, and log scanning.
- [ ] Implement cleanup service and CLI; add bilingual retention notices before save.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** retention tests pass; user-facing policy matches implementation;
cleanup is bounded and excludes secrets/financial snapshots from output.

### Task 10: Milestone verification, documentation, and review

**Files:**
- Update `README.md`, `README.de.md`, `SECURITY.md`, `PRIVACY.md`, `CHANGELOG.md`,
  `docs/requirements-traceability.md`, `docs/project-status.md`,
  `docs/execution-ledger.md`, and `THREAT_MODEL.md` where evidence changes it.

- [ ] Run the complete unit/integration suite against a fresh disposable MariaDB schema;
  record exact counts, exit code, PHP/MariaDB versions, and any unverified host items.
- [ ] Exercise migrate → anonymous calculate → explicit save → recovery from a fresh
  session → version compare/restore → export/import → deletion → retention cleanup.
- [ ] Obtain independent read-only security and persistence reviews; fix and re-review
  findings without weakening tests to make them pass.
- [ ] Update traceability with evidence links and honest categories; do not claim
  target-host verification, GDPR compliance, or production readiness.
- [ ] Commit with the required trailer; merge/push remains a separate authorised action.

## Milestone 3 definition of done

- [ ] Migrations and repositories work against local MariaDB with prepared statements and transactions.
- [ ] Users can explicitly save, recover across devices, compare/restore immutable versions,
  export/import validated JSON, and delete all associated data.
- [ ] Recovery credentials are cryptographically secure, digest-only at rest, revoked on deletion,
  and absent from logs/reports/URLs.
- [ ] Snapshots are authenticated-encrypted; keys and credentials remain outside the web root.
- [ ] Browser-session, CSRF, cross-session, concurrency, rate-limit, and retention tests pass.
- [ ] Full regression exits 0; independent review and traceability records reflect actual evidence.
