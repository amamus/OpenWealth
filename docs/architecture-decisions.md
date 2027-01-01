# Architecture Decision Records

The authoritative approved decisions D1–D5 are recorded in section 2 of
`docs/superpowers/specs/2026-12-31-openwealth-master-design.md`:

| ID | Decision |
|---|---|
| D1 | Install PHP and MariaDB locally via Homebrew for development and integration testing. |
| D2 | Deliver through a master design plus per-milestone specification, planning, implementation, and verification cycles. |
| D3 | Use zero-dependency hand-rolled PDF/XLSX writers. |
| D4 | Use a zero-dependency modular monolith, custom front controller, and self-contained test runner. |
| D5 | Preserve the existing Apache-2.0 licence. |

## M1 decisions

### ADR-0001 — Money as integer cents at all public boundaries

**Status:** Accepted for M1. **Source:** prompt §57; master design §§4–5.

**Decision:** Monetary public APIs and default persisted values use integer minor units
(cents), with floats confined to calculation internals. **Rationale:** deterministic
accounting, precision at boundaries, and database portability; money is never passed as
formatted strings. DECIMAL requires a later detailed-spec justification.

### ADR-0002 — Half-up rounding at documented posting checkpoints

**Status:** Accepted for M1. **Source:** prompt §§57, 70; master design §5.4.

**Decision:** All monetary rounding uses `Rounding::halfUpToCents` at the checkpoints in
`FINANCIAL_MODEL.md`, including monthly mortgage interest and investment growth.
**Rationale:** deterministic, explainable results and exact integer accounting identities.

### ADR-0003 — Self-contained test runner instead of PHPUnit

**Status:** Accepted for M1. **Source:** prompt §63; approved decision D4.

**Decision:** `bin/test` and `tests/framework/` provide discovery, assertions, reporting,
and exit codes without external packages. **Rationale:** the zero-dependency constraint
and identical local/CLI execution without Composer or PHPUnit.

### ADR-0004 — Separate zero-interest calculation path

**Status:** Accepted for M1. **Source:** prompt §33.

**Decision:** Zero-interest payments use an explicit `P/n` path rather than evaluating
the annuity formula at zero. **Rationale:** the prompt mandates it and the direct formula
avoids a zero denominator while making the special case visible and independently testable.

### ADR-0005 — PHP 8.3 syntax floor with local 8.6 runtime

**Status:** Accepted for M1. **Source:** prompt §5; master design §§14, 17.

**Decision:** Source remains PHP 8.3-syntax-compatible while local verification uses PHP
8.6.0. **Rationale:** ALL-INKL compatibility; post-8.3 syntax is avoided. Local runtime
success is not evidence of target-host compatibility, which remains an M9 verification item.

### ADR-0006 — Independent fixture derivation via Python

**Status:** Accepted for M1. **Source:** prompt §64.

**Decision:** `tests/fixtures/derive_reference_values.py` independently derives shared
reference values using IEEE-754 doubles and decimal `ROUND_HALF_UP`; PHP tests consume
`tests/fixtures/reference_values.php`. **Rationale:** independently calculated references
reduce the risk of the engine merely confirming its own formulas. Python is development-
only and adds no production dependency.

## ADR-0007 — Audit remediation in 0.1.1

This decision supersedes ruling 14's deferral. A principal cap alone cannot
prevent compounded growth from overflowing. Validate input money, intermediate
postings, signed additions and final values using the limits in
`FINANCIAL_MODEL.md` §10. Reject unrepresentable results before casting.
Use stable annuity evaluation and the same one-period settlement as the schedule.
Retain the guard from rulings 12–13. The original measurements and ruling 15
describe the earlier formula and do not prove accuracy for every binary input.

Rulings 6–7 now include a failure on zero executable tests unless explicitly
allowed. Invalid float comparisons fail. Python decimal discounted cash flows
supplement ADR-0006. The original numbered rulings below remain historical.

The audited baseline on main was `0d371d5`. M1 provides monthly financial
primitives. Integrated monthly simulation remains open against §72. The
repository does not establish historical approval of that scope split.

## ADR-0008 — M2 scope, accounting, modes, session privacy, and shortfall gates

**Status:** Accepted for M2 entry at `2026-12-31T23:47:28.988Z` (UTC).
**Base:** `5109e60f3161a3ef1ad8be0257e1894a54e048df` with engine 0.1.1 and P01 evidence.
**Source:** product-owner structured answers to D-M2.1–D-M2.5; baseline suite
56 tests/934 assertions, exit 0.

1. **D-M2.1 — simulation scope:** M2 implements the integrated §32 monthly household
   simulation on the M1/P01 primitives and records the §72 reconciliation.
2. **D-M2.2 — posting and transfers:** recurring income, expenses, and contributions
   post at month end; scheduled events use financially relevant dates; every transfer
   has a dated ID, source, destination, and cents to prevent double-counting.
3. **D-M2.3 — modes:** Quick and Expert ship in M2; adaptive Guided arrives in M7.
   All modes share the canonical snapshot and switches preserve information.
4. **D-M2.4 — private-session exception:** only short-lived private PHP session files
   outside `public/` are allowed for anonymous working state, with strict cookie-only
   sessions, Secure/HttpOnly/SameSite cookies, idle and absolute expiry, bounded
   cleanup, and cross-client isolation. No durable unsaved planning records, MariaDB,
   backups, logs, URLs, browser storage, or other copies are permitted. Explicit
   persistent save arrives in M3. This is a bounded exception, not a privacy-compliance claim.
5. **D-M2.5 — debt and shortfalls:** report actual closing balance at the requested
   date; adjust only at contractual maturity or actual payoff; early payoff is an
   explicit event; funding gaps are visible and scenarios infeasible rather than
   silently creating negative contributions or unapproved borrowing.

The owner’s implementation message also authorises verified increments of the reviewed
plans to be pushed to `origin/main` after their own reviews. The master design remains
a draft; these M2 decisions are not represented as master-design approval. Later
milestone decisions and M9 external review/hosting gates remain separate.

## ADR-0009 — Standing hands-off decision rule

**Status:** Accepted at `2026-12-31T23:49:47.596Z` (UTC).
**Source:** product-owner message: “do not ask again, go allways with your recommanded option”.

For every remaining plan or structured decision gate, do not ask again. Select the
reviewed plan's recommended option (the first recommended option when several are
presented), record the ruling and its evidence in the ADR/execution ledger before
dependent work, and continue the authorised hands-off implementation. Existing
authorisation covers only verified, reviewed increments pushed to `origin/main`.

Stop rather than guess only for an irreversible or destructive action outside that
authorisation, a new security-sensitive action not covered by the reviewed recommendation,
or a plan defect for which every path forward is a guess. External evidence requirements
— independent external reviews, official-source verification, and ALL-INKL hosting
access — remain explicit blockers and must never be manufactured or inferred.

## ADR-0010 — Route-specific fail-closed calculation payload contract (M2 Task 1 fix round 1)

**Status:** SUPERSEDED by ADR-0011 at `2027-01-01T00:49:32.000Z` (UTC). Retained for
history only — do not implement against this ADR. Independent re-review round 2 found
its path-only classification regressed required 404/405 responses (workload ran before
routing) and was not a viable Task 4/8 canonical/session integration contract.

**Source:** independent review round 1, Important finding 9 (additive workload payload
contract fail-open), resolved under the standing owner instruction "do not ask again, go
allways with your recommanded option" by choosing the reviewer's first/recommended option.

**Decision (superseded):** workload admission validates calculation input under a
route-specific, fail-closed descriptor contract instead of the previous additive
pass-through: safe methods skip body validation; paths declared in
`workload.non_calculation_paths` skip it on non-safe requests; every other non-safe
request had to present a universal `scenarios`/`_csrf` payload with six descriptor keys.

**Rationale (historical):** the previous additive contract passed unrecognized keys
through, so calculation-shaped bodies could bypass work validation. Superseded because
path-only classification runs before routing (breaking 404/405) and cannot express
Task 4/8 canonical/session input on every method.

**Evidence (historical):** review `task-1-review-round-1.md` (Important 9); fix-round
regressions and mutation check J (superseded by ADR-0011 evidence).

## ADR-0011 — Every-request admission before any rejection; matched-route metadata for calculation validation (M2 Task 1 fix round 2)

**Status:** Accepted at `2027-01-01T00:49:32.000Z` (UTC). **Supersedes ADR-0010.**
**Amended:** fix round 3 (Risk B — unclassified default, see amendment note at the end
of this ADR; pipeline order further amended by ADR-0013).
**Source:** independent re-review round 2, Important findings 1 and 6 (early rejections
bypass counters; ADR-0010 regresses 404/405 and does not fit Task 4/8), resolved under
the standing owner instruction "do not ask again, go allways with your recommanded
option" by adopting the reviewer's root-cause architecture.

**Decision:**

1. **Every-request admission is separated from calculation validation.**
   `WorkloadLimitMiddleware` is now purely the admission stage: exactly ONE client/global
   counter consume per request, placed in the kernel pipeline BEFORE any rejection —
   request limits (oversize/depth/malformed JSON), the HTTPS redirect, routing 404/405,
   matched-route descriptor validation and CSRF. No other stage consumes counters (no
   double counting). Repeated early rejections therefore eventually produce 429 with
   Retry-After; capacity remains 503; every early rejection still makes zero
   controller/engine calls. The kernel decorates admission rejections explicitly so they
   carry the mandatory security/no-store headers.
2. **Route classification comes only from explicit MATCHED-ROUTE metadata.**
   `Router::add()` accepts an optional `RouteWorkload`. `RouteWorkload::nonCalculation()`
   declares a non-calculation route; `RouteWorkload::calculation($extractor)` declares a
   calculation route with a fail-closed `WorkDescriptorExtractor`. (The omitted-metadata
   default was amended in fix round 3 — see the amendment note at the end of this ADR:
   it is now `unclassified()`, which the production hook rejects.) The router passes the
   matched metadata to the before-handler hook; unknown paths (404) and wrong methods
   (405) return before the hook and are never classified. Path-based classification
   (`non_calculation_paths` config) is removed.
3. **Descriptor validation is fail-closed on every method.** The
   `WorkloadDescriptorValidator` (invoked by the hook before CSRF) skips non-calculation
   routes; a calculation route whose extractor finds no required descriptor is rejected
   422 on ANY method — safe methods are not automatically exempt, so Task 8
   session-resident GET simulations can be bounded. Bounds checking (term/rate/amounts/
   dates/items/work, checked arithmetic) is unchanged.
4. **Task 1 defines only the integration boundary.** No production calculation route
   ships in Task 1 and no canonical schema is invented. Tasks 4/8 MUST supply and test
   the actual canonical `WorkDescriptorExtractor` on every calculation method; the
   validator checks work bounds only, while canonical schema validation (unknown input
   keys etc.) belongs to the Task 4 input model.

**Rationale:** the repeated status-specific patches shared one architectural cause —
counter consumption, calculation validation, early rejection and route classification
were coupled in one middleware sequence. Separating admission (before any rejection),
bounded request limits, explicit route matching, matched-route metadata validation and
CSRF satisfies the addendum's requests-per-window contract and the plan's 404/405
requirements simultaneously.

**Evidence:** controller probes `task-1-controller-probes-round-2.md` (oversize 413 with
no counter entries; POST /missing → 422 instead of 404; PUT / → 422 instead of 405);
fix-round regressions `FrontControllerPipelineTest::testEveryEarlyRejectionConsumesExactlyOneAdmissionBeforeAnyRejection`
(repeated 413s → 429 + Retry-After, counter state proves exactly one admission per
request), `::testUnknownRouteAndWrongMethodAre404And405AfterAdmission`,
`::testCalculationRouteMetadataFailsClosedInThePipeline` (missing descriptor → 422
before CSRF; valid descriptor + token → controller; GET calculation route → 422),
`RouterTest::testMatchedRouteMetadataReachesTheHookAndUnknownRoutesNeverDo`, reworked
`WorkloadLimitTest` (validator-driven bounds matrix, metadata semantics); mutation
checks L (admission bypassed) and M (validator removed) killed and restored.

**Amendment (fix round 3, Risk B — re-review round 3 Important 2):** the omitted-metadata
default is no longer `nonCalculation` (that fail-open default could silently disable
work-bound validation for a future calculation route). `Router::add()` now defaults to
`RouteWorkload::unclassified()` — a distinct state that `WorkloadDescriptorValidator`
rejects with 422 `workload.unclassified_route` on EVERY method, before CSRF and the
controller, with zero controller calls (external de/en dictionary entries added).
Explicit `nonCalculation()` and `calculation($extractor)` behavior is unchanged. Legacy
DIRECT `Router` dispatch without the production validation hook remains compatible (the
handler runs) — pinned by `RouterTest::testOmittedMetadataIsUnclassifiedAndLegacyDirectDispatchRemainsCompatible`;
the kernel always wires the production hook, so this compatibility cannot weaken the
kernel. Evidence: `FrontControllerPipelineTest::testOmittedRouteMetadataIsRejectedBeforeControllerOnEveryMethod`
(GET+POST, zero controller calls, admission still consumed), validator cases in
`WorkloadLimitTest::testMatchedRouteMetadataDrivesFailClosedValidation`; mutations S
(Router default reverted) and T (validator branch removed) killed and restored.

**Amendment (fix round 3, Risk A — re-review round 3 Important 1):** the pipeline order
is further amended by **ADR-0013**: admission is now the OUTERMOST kernel stage, before
ANY session side effect (session_start moved from composition time into the pipeline,
after admission, before CSRF). Decision point 1's "before any rejection" is retained and
strengthened to "before any rejection and before any session side effect"; the bounded
raw-body read still precedes admission (admission does not precede literally all work —
the exact order is documented in ADR-0013 and the bootstrap `run()` docblock).

**Amendment (fix round 4, ADR-0014):** the CSRF token-accessor contract is
explicitly amended. The old composition-time `createKernel()` → `csrfToken()`
expectation is NOT preserved as a pre-handle public operation. A shared
`CsrfTokenProvider` is injected into route/controllers and issues tokens only
inside the admitted request scope after session startup and expiry processing;
pre-handle and post-handle access fails closed without side effects. The same
ADR also places all post-admission pre-session work under ONE end-to-end
budget C and strengthens COMPLETE to require failure-free required I/O.

**Amendment (fix round 5, ADR-0015):** the impossible literal universal pre-start
rule is expressly replaced by the phase-aware temporal contract. Serialization is
retained; post-start identity/release/expiry failures use contained 503 and
classification-aware rollback. The online fixed reserve becomes 166 and the
outer-finally release path is removed. ADR-0015 is the controlling contract for
those topics; the CSRF request-scope ruling above is unchanged.

## ADR-0012 — Workload HMAC key: CSPRNG generation + strict 64-lowercase-hex encoding contract (M2 Task 1 fix round 2)

**Status:** Accepted at `2027-01-01T01:03:13.000Z` (UTC).
**Source:** independent re-review round 2, Important finding 7 (a length floor plus a
two-string blacklist was described as "high-entropy" validation; the controller's
`str_repeat('a', 32)` probe was accepted), resolved under the standing owner instruction
"do not ask again, go allways with your recommanded option" by adopting the reviewer's
recommended CSPRNG generation/encoding contract.

**Decision:**

1. **Production keys are exactly 64 lowercase hex characters** — the encoding of 32
   bytes generated with `random_bytes(32)`. `WorkloadHashKey` (src/Infrastructure/
   Security) is the single source of truth: `PATTERN`, `DEVELOPMENT_KEY`,
   `REFUSED_PUBLIC_KEYS`, `generate()`, `isProductionFormat()`,
   `isLabeledDevelopmentKey()`. Both `resolveWorkloadHashKey()` (bootstrap) and the
   `WorkloadLimitMiddleware` constructor enforce the contract; missing, malformed
   (wrong length, uppercase, non-hex, prefixed) and known-public keys fail closed.
   Only an explicit `app.environment = 'development'` configuration may use the
   clearly labeled `DEV-ONLY-NOT-FOR-PRODUCTION-...` key, and a malformed development
   override throws instead of silently falling back.
2. **A zero-dependency CSPRNG generator is provided and mandated:**
   `php bin/generate-workload-key` (or `WorkloadHashKey::generate()`), printing one
   64-lowercase-hex key. Operators install it via gitignored `config/local.php`,
   `config/secrets.php` or the `OPENWEALTH_WORKLOAD_HASH_KEY` environment variable.
3. **EXPLICIT CONTRACT RULING — entropy cannot be proven from the encoded string.**
   The format check is FORMAT/LENGTH validation only, NOT entropy verification:
   formatting alone does not prove entropy for every possible string (a 64-character
   repeated string satisfies the format). The entropy guarantee comes exclusively
   from the CSPRNG generation procedure, which is why the generator is provided,
   tested (`WorkloadHashKeyTest`) and mandated by this ADR and the config comments.
   No code, test or document may claim "verified entropy" or "high-entropy
   validation". The controller's 32-character repeated-a probe is rejected by the
   encoding contract (length), not by any entropy measurement.

**Evidence:** review `task-1-review-round-2.md` (Important 7); regressions
`WorkloadHashKeyTest` (generated keys satisfy the contract, two CSPRNG keys differ,
format accepts only exact 64 lowercase hex, the 32-char repeated-a probe rejected,
generation command output valid with empty stderr), `BootstrapTest`
`testResolveWorkloadHashKeyFailsClosedOutsideDevelopment` (repeated-a-32, 63/65-char,
uppercase, non-hex, prefixed keys all throw; contract-format key accepted) and
`testResolveWorkloadHashKeyHonoursDevelopmentAndOverrideSources` (malformed development
override throws; contract-format overrides honoured from config/env/secrets),
`WorkloadLimitTest::testShortHashKeysAreRejected` (40-char non-hex key that the old
>= 32 floor accepted is now refused); mutation checks N (middleware old floor), O
(resolution old floor) and P (constant generator output) killed and restored.
Recorded contract corrections: test override keys updated to 64 lowercase hex
(`WorkloadLimitTest` helper, `FrontControllerPipelineTest::override()`,
`BootstrapTest` dev/env/secrets overrides).

**Amendment (fix round 3, re-review round 3 Minor 2):** the contract is now enforced
uniformly across DIRECT consumers and override sources, not only the composition
resolver: direct `WorkloadLimitMiddleware` construction refuses the labeled development
key unless the config declares an explicit `app.environment === 'development'` (absent
app section defaults to production), and a malformed, wrong-typed or empty
`config/secrets.php` (or override candidate) THROWS instead of being converted to null
and silently selecting the development key in development. Production still fails closed
for a missing valid key. Evidence: `BootstrapTest::testMalformedSecretsFileThrowsInsteadOfSilentlySelectingDevelopmentKey`,
`WorkloadLimitTest::testShortHashKeysAreRejected` (direct-construction development-key
refusal outside explicit development); mutations U/V killed and restored.

**Review note (fix round 4):** ADR-0014 changes no HMAC-key generation,
resolution, format, or entropy contract, so no technical amendment to ADR-0012
is needed. Format validation remains distinct from deployed-key entropy proof.

## ADR-0013 — Admission before all session side effects; bounded pre-session cleanup with explicit COMPLETE/SATURATED semantics; operator-invoked same-store recovery (M2 Task 1 fix round 3)

**Status:** Accepted at `2027-01-01T02:30:00.000Z` (UTC). **Amended by ADR-0014**
in fix round 4 (failure-aware COMPLETE, request-scoped CSRF issuance, and ONE
end-to-end post-admission budget) and **ADR-0015** in fix round 5 (express
phase-aware temporal contract, preservation-aware rollback and enlarged online
reserves). **Amends ADR-0011** (pipeline
order) and implements the reviewer's clarified re-scope of the round-3 cleanup finding
(`task-1-review-round-3-clarification.md` — the earlier rotation/sharding/cursor
prescription was explicitly withdrawn as not portable under a fixed cap).
**Source:** independent re-review round 3, Important findings 1 (Risk A — session creation
and cleanup preceded admission) and 3 (capped cleanup passes could starve an expired tail
forever while reporting successful-looking statistics), resolved under the standing owner
instruction "do not ask again, go allways with your recommanded option" by adopting the
reviewer's clarified contract.

**Decision:**

1. **Exact pipeline order (authoritative; supersedes any other wording):**
   configuration load/merge + fail-closed composition validation (no side effects) →
   BOUNDED raw-body read (at most `http.max_body_bytes + 1` bytes; this read precedes
   admission — admission does not precede literally all work) → exactly ONE counter
   admission (`WorkloadLimitMiddleware`, outermost kernel stage) → ONE shared
   budget C covering storage revalidation, coordination, cleanup, apply/ini
   read-back, the session_start reserve, identity/maximum-rollback and all releases →
   coordinated `session_start` while holding the lock → checked release →
   session expiry (idle/absolute) → admitted CSRF request scope →
   HTTPS enforcement → request limits (size before parse, configured-depth JSON decode;
   these rejections return at that stage and do NOT reach routing) → route matching
   (404/405) → matched-route descriptor validation → CSRF validation → controller.
   Form/token issuance is available only inside that admitted controller scope.
2. **Admission precedes ALL session side effects.** `session_start()` no longer runs at
   composition time; composition only validates (`SessionConfig::validateStorage()`).
   A request rejected at admission (429/503) creates NO session file and performs NO
   cleanup; repeated early rejections still reach 429 with Retry-After; capacity remains
   503; every rejection makes zero controller/engine calls.
3. **ONE shared end-to-end operation budget C after admission**
   (`SessionOperationBudget`, amended by ADR-0014 and ADR-0015): request-time
   validation, coordination, every cleanup operation, apply revalidation/ini
   read-back, the native start reserve, presented/post-start identity checks,
   maximum classification-aware rollback and every release are charged or
   reserved BEFORE they begin. Apply/start, identity and maximum rollback
   packages are earmarked before validation/lock/cleanup side effects; no seek
   exists. Online C defaults to `166 + session.cleanup_batch × 16` with checked
   arithmetic; the optional `session.operation_budget` selects that SAME C.
   CLI uses the same object/cost table with operator-selected B and no
   apply/start, identity or rollback package (fixed 17). ADR-0015 records the
   exact cost table, boundaries, refunds and host-measurement limitation.
4. **COMPLETE requires proven END AND failure-free required work** (amended by
   ADR-0014 and ADR-0015): the charged final unsuccessful read must prove END,
   the deletion cap must never bind, every required I/O operation and release
   must succeed, and expiry must complete before CSRF/controller. PRE_START
   budget/deletion-cap/lock/validation/cleanup failures return SATURATED with
   truthful telemetry and localized 503 `session.cleanup_saturated` before
   apply/start; CLI retains its documented exit 3/4/5 mapping. POST_START
   identity/coordination-release/expiry failures return contained localized 503
   `session.post_start_failed`, prevent CSRF/controller and attempt
   classification-aware rollback. Pre-start iterator/concurrency exceptions map
   to SATURATED/`io_error` online; CLI exit 5 remains its contained exception
   taxonomy. Simultaneous rollback failure reports FAILED/UNKNOWN and makes no
   claim about final session/file state. Expected fresh, foreign, locked and
   active-file preservation remains distinct from I/O failure.
5. **Cleanup → session_start is serialized** with a bounded nonblocking same-store
   technical lock (`SessionCleanupLock`, file `.cleanup.lock` inside the already
   approved private store, forced owner-only 0600 on every acquisition, EMPTY — no
   session IDs, no planning data, no copies of session content; 5 attempts, 10 ms
   apart). The lock is held across cleanup + `session_start` and released immediately
   after; the native per-session file lock protects in-flight sessions from later
   passes (locked files are skipped and counted truthfully). Expected contention →
   SATURATED/`lock`; acquisition/release I/O failures have distinct `io_*` reasons,
   and both unlock/close returns are checked online and in CLI. Under ADR-0015,
   proven-new rollback reacquires ONE pre-reserved attempt before any cookie/file
   mutation; lock or identity verification failure forbids unlink and reports
   UNKNOWN. NO safety is claimed under arbitrary EXTERNAL mutation of the store;
   cooperating requests serialize via the lock, foreign processes are outside the
   threat model.
6. **Recovery is operator-invoked, never automatic:**
   `php bin/cleanup-sessions --max-work=B [--project-root=PATH]` runs ONE bounded pass
   with the SAME shared budget object/cost table, validation and coordination lock as
   the online stage; CLI has no apply/session_start package. It starts at the beginning
   — no cursor file, no seek, no second store, no planning-data copies, no scheduler,
   no hosting claim. Exit 0 requires proven END, no unresolved required-operation
   failure and successful release. Exit 3 covers budget/lock saturation and required
   I/O failure; increasing B repairs BUDGET EXHAUSTION ONLY, never a permanent I/O
   fault. Exit 2 means invalid invocation, exit 4 configuration error, and exit 5 the
   contained exception taxonomy. Output is stable machine-readable JSON without paths,
   session IDs or financial data; exception messages are never printed. Fresh, foreign,
   locked and active files are preserved but charged; expired unlocked own files may be
   removed. A further complete pass is idempotent. NO automatic eventual-cleanup,
   scheduler, hosting or production-readiness claim is made.
7. **Why not a cursor/rotation/sharding:** the reviewer's clarification showed a
   persistent cursor with charged O(offset) seek consumes the whole budget before any
   new entry once offset ≥ C (uncharged seek would make the total-work claim false; a
   cursor file would be an excluded second store), and native files sessions do not
   provide transparent time-shard lookup. Explicit saturation + operator-sized recovery
   is the portable contract.

**Rationale:** the controller probe reproduced five online passes with examined=100,
removed=0 and the entire 105-file expired tail remaining (silent permanent starvation),
and five requests where the two 429-rejected ones still created session files because
`session_start()` ran at composition time. Both defects shared one cause: cleanup and
session startup were coupled to the request path without an explicit completion
contract or an admission-first order.

**Evidence (historical round 3; current cost/COMPLETE/token contracts are amended by
ADR-0014 and ADR-0015):** reviews `task-1-review-round-3.md`, clarification
`task-1-review-round-3-clarification.md`, controller probes
`task-1-controller-probes-round-3.md`; regressions
`SessionBoundaryTest::testCleanupOperationBudgetBoundariesAreExact` (C−1/C/C+1 incl. the
charged final read), `::testCleanupChargesEveryTraversedEntryBeforeFiltering`,
`::testCleanupStarvationIsExplicitSaturationNotSilentSuccess` (five capped passes
explicit SATURATED with truthful order-independent telemetry; sufficient budget removes
the tail; idempotent), `::testCleanupIteratorFaultFailsClosed`,
`::testOperationBudgetArithmeticIsChecked` (renamed/expanded in fix round 4),
`FrontControllerPipelineTest::testAdmissionPrecedesAllSessionSideEffects` (post-429: no
session file, no cleanup, lock file 0600/empty), `::testCleanupSaturationRejectsContainedBeforeSessionStart`
(503 + headers + localized text + no session start; recovery),
`::testCleanupLockContentionSaturates`, `::testAdmissionRejectionPrecedesCleanupSaturation`
(429 beats would-be 503), `CleanupCliTest` (small-B saturation exit 3, sufficient-B tail
removal exit 0, preservation of fresh/foreign/locked/active, idempotence, concurrent-lock
saturation, stable path-free output, exit 2/4 errors); mutation checks A–D (accounting),
E (pipeline order swap), F (saturation ignored), G/K (lock weakened — killed in BOTH
online and CLI consumers), I (lock mode), J (CLI exit code) killed and restored.
Honest host limitations: the io_error CLI exit (5) and the host-locked ini read-back
mismatch branch are implemented fail-closed but not deterministically triggerable on the
development host (PHP 8.6.1 CLI, macOS/APFS); PHP 8.3, real-SAPI, Apache, cross-user/ACL
and hosting properties remain unverified.

## ADR-0014 — Failure-aware session completion, admitted request-scoped CSRF issuance, and ONE end-to-end operation budget (M2 Task 1 fix round 4)

**Status:** Accepted at `2027-01-01T02:07:17.150Z` (UTC). **Amends ADR-0011,
ADR-0013 and the M2 Task 1 addendum. Amended by ADR-0015** in fix round 5;
ADR-0015 controls the temporal, rollback and online-budget topics where they
differ. The request-scoped CSRF ruling is unchanged.
**Source:** independent re-review round 4 (`task-1-review-round-4.md`): no Critical,
three Important findings (A/B/C) and three Minor findings, resolved under the standing
owner instruction "do not ask again, go allways with your recommanded option" by
selecting the controller-specified first option for each finding.

### 1. Risk A — truthful I/O status and COMPLETE contract

1. **COMPLETE requires BOTH** a charged final unsuccessful read proving END **AND**
   no unresolved failed required operation. The deletion cap must not bind and all
   required releases must succeed. Failed `stat`, `filemtime`, open, unlink, unlock or
   close returns `SATURATED` with a stable `io_*` reason and truthful `io_failures` /
   delete telemetry; it never returns COMPLETE, online 200/successful session admission,
   or CLI exit 0.
2. Pre-start required failures map to contained localized 503
   `session.cleanup_saturated` BEFORE `SessionConfig::apply()`/`session_start`, with
   mandatory security/no-store headers and safe status/reason/examined/END/remaining/
   max telemetry headers. CLI maps the same result to exit 3. Expected fresh, foreign,
   locked and active-file preservation is not an I/O failure and remains distinct.
   Under ADR-0015, pre-start iterator/concurrency exceptions map to SATURATED/`io_error`
   online; CLI exit-5 `ERROR/io_error` remains the separate contained exception taxonomy.
3. Coordination-lock acquisition and per-file/coordination unlock/close returns are
   checked. Expected lock contention remains `lock`, not an I/O failure. **ADR-0015
   supersedes the former destroy/close rollback wording:** a post-start identity or
   coordination-release failure returns contained 503 `session.post_start_failed`,
   prevents CSRF/controller and attempts classification-aware rollback. RESUMED and
   UNCERTAIN sessions are preserved with checked `session_abort()`; only PROVEN NEW
   files may be unlinked after identity verification under a valid rollback lock.
   Simultaneous native rollback failure reports FAILED/UNKNOWN and makes no universal
   final-state claim. Real PHP 8.3/real-SAPI simultaneous native failure remains
   unverified; injected operation-boundary double faults are the committed evidence.
4. Committed adverse tests use portable operation-boundary fault injection through
   `tests/fixtures/session_operation_faults.php`; the controller's reversible macOS
   `uchg` probe is external evidence, not a cross-platform test requirement. Operator
   documentation states that increasing B repairs **budget exhaustion only**, never a
   permanent I/O fault. No remote exploit, arbitrary-external-mutation safety, automatic
   recovery, scheduler, hosting or production-readiness claim is made.

### 2. Risk B — explicit request-scoped CSRF contract amendment

1. The old addendum/composition expectation `createKernel()` → `csrfToken()` as a
   pre-handle public issuance operation is **expressly withdrawn and amended**, not
   silently re-scoped. `session_start()` is not moved back into `createKernel()`, and
   `CsrfMiddleware::token()` never starts a session externally.
2. One shared `CsrfTokenProvider` is injected into route/controllers (the route
   registrar's third argument), `CsrfMiddleware`, `SessionBoundaryMiddleware` and the
   kernel accessor. The boundary enters request scope only after counter admission,
   session startup and idle/absolute expiry processing, and exits in `finally` around
   the downstream pipeline. A form controller can therefore obtain a session-bound
   token DURING an admitted request.
3. `Kernel::csrfToken()` remains only as a documented request-scoped accessor.
   Pre-handle and post-handle issuance intentionally fail closed with `LogicException`
   before reading, generating, rotating or logging a token and without session/file
   side effects. Direct middleware construction without the shared provider also fails
   closed rather than creating an external session flow.
4. `tests/integration/Http/Fixtures/csrf_pipeline_harness.php` replaces the isolated
   manual-`SessionConfig::apply()` harness. Every form and POST establishes its session
   through `createKernel()->handle()` and exactly one counter admission. Output contains
   only statuses, booleans, counts and file-existence maps; a disclosure guard aborts
   rather than printing an issued token. Full-pipeline tests prove issuance, stability,
   native session binding, valid header/body validation, cross-session rejection,
   logout/reuse, localization and pre/post-handle no-side-effect behavior.

### 3. Risk C — ONE shared post-admission end-to-end budget

1. Composition validation and the bounded raw read remain the explicit pre-admission
   prefix. C begins immediately AFTER counter admission. There are not separate
   validation, coordination-lock, cleanup, apply, identity or rollback budgets.
2. `SessionOperationBudget` is the shared object/cost table for online middleware and
   CLI. **Under ADR-0015**, online C defaults to `166 + session.cleanup_batch × 16`
   with checked arithmetic (1766 at batch 100); optional `session.operation_budget`
   selects the SAME C for exact boundaries/tuning. CLI uses operator-selected B with
   the same validation/coordination/cleanup accounting and no apply/start, identity
   or rollback package because CLI never starts a session (fixed 17).
3. Successful-path fixed reserve table (work units, not hardware measurements):

   | Package | Cost | Included operations |
   |---|---:|---|
   | Storage validation | 11 | clearstatcache 1, realpath 2, is_link 2, is_dir 1, fileperms 1, runtime uid 1, fileowner 1, is_writable 1, ini_get 1 |
   | Initial coordination acquire + release reserve | 6 | attempt 1, open 1, close reserve 1, unlock reserve 1, chmod 1, flock 1; retries/sleeps charged separately |
   | Apply/start reserve | 104 | revalidation 11 + session_status 1 + ini_set/ini_get/read-back 28 + native session_start reserve 64 |
   | Presented/post-start/rollback identity maximum | 20 | presented 6 + actual post-start 7 + rollback verification/post-unlink 7 |
   | Native rollback maximum | 19 | session_abort reserve 16 + headers_sent 1 + setcookie 1 + unlink 1 |
   | Single-attempt rollback coordination lock | 6 | attempt/open/chmod/flock plus checked unlock/close reserves |
   | **Online fixed total** | **166** | validation 11 + initial coordination 6 + apply/start 104 + identity 20 + native rollback 19 + rollback lock 6 |
   | **CLI fixed total** | **17** | validation 11 + coordination 6; no apply/start, identity or rollback |

   Direct cleanup reference totals are empty store 9 and lock-only store 12. Per-entry
   costs are foreign 3, fresh session 6, expired unlocked 13 and expired locked 9
   (unlock reserve refunded). Cache clears are charged: the expired unlocked path has
   two; the locked path fails before recheck and has one. Direct one-file totals are
   therefore fresh 15, expired 22 and locked 18. `WORK_UNITS_PER_BATCH = 16` remains
   headroom over the maximum 13-unit entry.
4. **Under ADR-0015**, apply/start 104, identity 20, native rollback 19 and rollback
   lock 6 are reserved before validation/lock/cleanup side effects (149 total).
   Initial validation brings 160 and initial coordination 166; lock-only cleanup 12
   gives exact COMPLETE C=178, with C−1/C/C+1 = 177/178/179. Coordination release is
   reserved before fopen; per-file close/unlock is pre-charged before open/lock. No
   operation begins without sufficient budget. `consumeReserved()` prevents double
   charging; unused reserves are refunded only after decision-point telemetry.
   SATURATED/COMPLETE/POST_START telemetry therefore reports truthful remaining_work
   at its documented decision point. Online budget exhaustion before startup cannot
   partially apply ini settings or start a session.
5. **Measurement limitation:** PHP native `session_start`, `session_abort`, expiry and
   file-hash internals cannot be instrumented exactly and portably. The 64-unit start
   value, 16-unit abort value and identity/hash charges are documented accounting
   conventions, not universal hardware-level measurement or proof of conservativeness.
   Pure arithmetic/string operations are not separately metered. No universal native-
   I/O or hosting-bound claim is made.

### 4. Minor dispositions and explicit deferral

- **Round-4 Minor 1 (release returns): normal paths FIXED; the round-5 outer-finally
  combined-path residual is FIXED by ADR-0015.** Coordination and per-file unlock/close
  returns are checked, one explicit initial-release path replaces the ignored outer-
  finally fallback, and primary/release/rollback reasons have independent headers.
- **Round-5 Minor 2 (legacy direct APIs): DOCUMENTED AND PROHIBITED FOR ADMITTED
  FLOWS.** Tasks 4/8 must not use `SessionCleanup::run()` or `SessionConfig::apply(null)`.
  Those wrappers remain only for isolated compatibility tests; actual online composition
  uses `runWithBudget($budget)` and `apply($budget)`, and CLI uses the shared object.
  This is a direct-consumer exposure, not a wired composition-root exploit.
- **Round-4 Minor 2 (stale evidence): FIXED.** `task-1-fix-round-3-report.md` now names
  R3-7/final HEAD `7d49b45362b46954d0493b946521ddf77646532e` rather than R3-6
  `ed7a49e804a884bf5dfa802d04632540f0f7069b`; `docs/execution-ledger.md` records R3-7
  and the final 165 tests/2735 assertions state.
- **Original Minor 5 (legacy optional `publicRoot`): EXPLICITLY DEFERRED, not fixed or
  silently dropped.** The addendum-pinned five-argument `WorkloadCounterStore`
  compatibility constructor still defaults the optional root to null for direct legacy
  consumers. The actual composition root always supplies `$projectRoot . '/public'`
  (`src/bootstrap.php`, `buildWorkloadCounterStore`), so this is not a composition-root
  exploit. Changing that legacy signature is outside the reviewed Task 1 rulings.

### 5. Historical round-4 RED/GREEN and boundary evidence (superseded by ADR-0015)

The counts and 120/121/132/133/134 online boundaries below are historical round-4
evidence, not the current contract. ADR-0015 supersedes them with
148/149/160/166/177/178/179 and classification-aware rollback. Old single-fault "no remaining session
file" statements are not evidence of resumed-session preservation or simultaneous
rollback failure; current evidence is listed in ADR-0015 and the round-5 report.

All execution used Homebrew PHP 8.6.1 CLI on macOS/APFS with zero dependencies. Every
listed GREEN target exited 0 with nonzero tests/assertions, empty captured stderr and a
zero-match warning/deprecated/notice/fatal/parse-error scan.

| Slice | Intended live RED before production | Live GREEN after the minimal change |
|---|---|---|
| R4-1 `dd4f5d4fe29ddeb2b6871e6f874e65a20be39936` — I/O status/releases | SessionBoundary 20/409, 2 failures; pipeline 19/421, 2 failures; CLI 6/87, 2 failures | SessionBoundary 20/437; pipeline 19/521; CLI 6/132; full 170/2919 |
| R4-2 `77abf4e1526510e691f8073d5c129eee0485d7ca` — shared C | SessionBoundary 20/433, 1 intended interface error; pipeline 20/524, 1 failure; CLI 7/137, 1 failure. Added cache-charge RED: 20/419, 2 failures | SessionBoundary 20/442; pipeline 20/611; CLI 7/187; full 172/3069 |
| R4-3 `c2e5b3cc754a77deb29157bedca294e1ea1a5fa9` — native stat failure | SessionBoundary 20/421, pipeline 20/554, CLI 7/158; each 1 failure because stat failure still produced COMPLETE/200/exit 0 | SessionBoundary 20/448; pipeline 20/623; CLI 7/193; full 172/3093 |
| R4-4 `2981dda2cc27392bc681317b7496b709faa8d99b` — admitted CSRF scope | CSRF 4/28, 3 failures; pipeline 20/542, 2 failures: no injected provider and post-handle issuance still worked | CSRF 4/102; pipeline 20/621; full **173 tests/3128 assertions** |

Exact end-to-end boundaries are exercised through the real online pipeline and CLI, not
only direct cleanup:

- **Online:** C=120 leaves 5 and creates no lock file; C=121 reserves lock/release and
  creates the lock file but cannot construct cleanup or apply ini/start a session;
  C=132 (C−1) examines the lock entry, cannot afford the final END read, reports
  remaining 0 and creates no session/applies no ini; C=133 is COMPLETE with remaining 0;
  C=134 is COMPLETE with remaining 1. Mandatory headers are present throughout.
- **CLI:** B=10 exhausts validation with no lock file; B=16 leaves 5 and cannot reserve
  lock/release, again with no lock file; B=28 (C−1) examines the lock entry and fails the
  final read with remaining 0; B=29 is COMPLETE/remaining 0/exit 0; B=30 is
  COMPLETE/remaining 1/exit 0. CLI output includes validation/coordination work.
- **I/O matrix:** direct, online and CLI tests inject stat, filemtime, per-file open,
  unlink, unlock and close faults, plus coordination open/chmod/unlock/close faults.
  Required failures produce `SATURATED/io_*`, online localized 503 with no controller or
  remaining session file, and CLI exit 3. Expected locked/active preservation tests stay
  separate and green.

### 6. Unverified and excluded claims

PHP 8.3 execution; real-web-SAPI input/multipart/header emission/display_errors and
`session_abort`/cookie behavior; Apache rewrites/access controls; deployed php.ini
locks/session.auto_start; ownership/modes/ACLs and cross-user refusal; trusted-proxy
topology; deployed HMAC entropy; Task 4/8 canonical extractors; arbitrary concurrent
external mutation; universal hardware-level native-I/O measurement/conservativeness;
simultaneous REAL-native rollback failure (as distinct from injected operation-boundary
faults); and remote/disk-exhaustion exploitability remain **unverified**. Nothing here
claims automatic recovery, a scheduler, hosting readiness or production readiness.
At that earlier review point, Task 2 remained blocked pending controller verification and
fresh independent re-review. Later Task 2/4/8 publication and ancestor-reachability facts are
recorded in their current status sections.

## ADR-0015 — Express phase-aware temporal contract and preservation-aware session rollback (M2 Task 1 fix round 5)

**Status:** Accepted at `2027-01-01T02:44:16.263Z` (UTC). **Amends ADR-0011,
ADR-0013, ADR-0014 and the M2 Task 1 addendum.** It supersedes the literal
universal pre-start rule, unconditional destroy/close rollback, the old 121-unit
online fixed reserve, and the ignored outer-finally release path. ADR-0014's
request-scoped CSRF ruling is unchanged.
**Source:** independent re-review round 5 (`task-1-review-round-5.md`) and the
reviewer's bounded design clarification (`task-1-review-round-5-clarification.md`).
No Critical issue was confirmed; R5-1 and the Minor residuals are addressed here.
Under the standing owner instruction "do not ask again, go allways with your
recommanded option", the reviewer's FINAL RECOMMENDATION is selected.

### 1. Authority and selected design

The temporal contract is **expressly amended**, not silently re-scoped:

> Failures detected before the first native session_start—including validation, budget reservation, initial cleanup, lock acquisition, and any required pre-start lock release—return SATURATED before apply/start. Failures inherent to post-start recheck, coordination release, expiry, or rollback return a contained 503, prevent controller execution, and attempt classification-aware rollback. COMPLETE requires every required pass, I/O operation, and release to succeed. Simultaneous native rollback failure produces explicit FAILED/UNKNOWN rollback telemetry and no claim about final session/file state.

The reviewer proved that continuous serialization and a literal universal
pre-start release-result rule are mutually exclusive: an actual unlock/close
result exists only after those operations occur, and a post-start recheck cannot
make its own future failure known before start. The selected design is therefore:

```text
counter admission
  -> ONE shared budget with apply/start + identity + maximum rollback reserves
  -> validate storage
  -> acquire coordination lock
  -> classify presented session ID/file identity BEFORE mutation
  -> bounded initial cleanup
  -> native session_start while STILL holding the coordination lock
  -> capture actual post-start ID/file/cookie identity and original $_SESSION
  -> checked coordination unlock AND close
  -> expiry -> CSRF request scope -> downstream/controller
```

The larger P1/P2 full-recheck design is **not** implemented. Release is **not**
merely moved before `session_start()`. Post-start recheck is mentioned in the
amendment only to define the taxonomy if a future design introduces it; this
design needs no P2 for the cooperating-request cleanup→start race.

### 2. Response and COMPLETE taxonomy

| Phase | Response and stable telemetry | Controller/session effect |
|---|---|---|
| PRE_START failure | Localized 503 `session.cleanup_saturated`; `X-Session-Cleanup-Status: SATURATED`; `X-Session-Failure-Phase: PRE_START`; `X-Session-Rollback-Status: NOT_REQUIRED`; truthful reason/examined/END/remaining/max headers | Validation, budget, initial-cleanup and lock-acquisition failures occur before the native start spy: no apply/start, new session or controller. A required pre-start release fault retains its primary and release reasons. |
| POST_START failure | Localized 503 `session.post_start_failed`; cleanup status `FAILED`; phase `POST_START`; explicit rollback status/classification/reason(s) | Identity, coordination-release and expiry failures prevent CSRF scope and controller execution and attempt classification-aware rollback. Zero controller calls are mandatory on these boundary paths. |
| COMPLETE | Initial cleanup status `COMPLETE`; proven END; no binding cap or required I/O/release failure; expiry succeeded; `X-Session-Rollback-Status: NOT_REQUIRED` | Downstream may continue. COMPLETE is the session-boundary status, not a promise of controller HTTP 200; an admitted 403/404/413 can still carry it. |

`X-Session-Release-Reason` and `X-Session-Release-Reasons` retain initial-release
faults independently of the primary cleanup reason. `X-Session-Rollback-Reason`
and `X-Session-Rollback-Reasons` independently retain rollback faults. A combined
primary+release+rollback failure therefore cannot collapse into COMPLETE or lose
the secondary reason. External de/en dictionaries carry both localized codes.

### 3. Identity classification and rollback rulings

Presented identity is captured after coordination acquisition and BEFORE cleanup,
apply/start, expiry, regeneration or other mutation. Actual post-start ID, file
dev/inode/SHA-256, cookie name/parameters and original `$_SESSION` are captured
before release, expiry or controller work. Only validated native-shaped IDs are
mapped to `sess_` paths. Hashes remain in memory and are never logged or emitted.

| Classification | Required behavior | Truthful success telemetry |
|---|---|---|
| **RESUMED pre-existing** | Never call `session_destroy()`, unlink, expire the cookie, regenerate the ID or write request-local changes. Use checked `session_abort()` to discard request-local changes and close. Re-verify original ID/dev/inode/hash. | `PRESERVED` only when that identity and content hash actually match; otherwise `UNKNOWN`. |
| **UNCERTAIN** | Treat as resumed/preserve. Never destroy unless newness is proven. Missing post-start identity follows the same abort-only path. | Always `UNKNOWN`; never claim PRESERVED or final file state. |
| **PROVEN NEW** | Checked `session_abort()`; acquire ONE pre-reserved rollback coordination attempt and verify identity/dev/inode/hash under that valid lock BEFORE any cookie/file mutation; expire only the newly issued cookie; checked unlink and post-unlink absence; checked rollback unlock/close. | `ROLLED_BACK` only when abort, cookie, lock, identity, unlink, absence and every release all succeed. |

PROVEN NEW relies on the configured strict native files handler and cooperating
coordination lock: no presented ID, or an absent presented file followed by a
different native ID. Arbitrary external mutation and ID replacement are outside
the proven threat model. If a valid coordination lock or identity cannot be
verified, the implementation does not unlink and reports UNKNOWN. Cookie expiry
and unlink both wait for lock and identity verification.

`FAILED` means a native abort/close/cookie/unlink/unlock operation returned false
or threw. `UNKNOWN` means identity, lock or final state could not be proven.
Simultaneous native rollback failure retains the contained 503, zero controller,
no COMPLETE and explicit FAILED/UNKNOWN telemetry; it never claims “preserved,”
“no active session” or “no session file” without proof. After abort failure the
captured original data is restored in memory so test teardown/last-resort
shutdown cannot write the request-local probe back. Automatic shutdown is only a
last-resort safety net after the response is already FAILED/UNKNOWN, never a
checked release or success mechanism. PHP 8.3/real-SAPI `session_abort` and
cookie/header behavior remain explicit verification gates.

### 4. ONE shared budget, reserves/refunds and exact boundaries

`SessionOperationBudget` remains the only post-admission online/CLI budget.
Tasks 4/8 must use the wired composition rather than creating direct legacy
budgets. The current fixed reserve table is:

| Package | Units | Contents |
|---|---:|---|
| Storage validation | 11 | clearstatcache 1, realpath 2, is_link 2, is_dir 1, fileperms 1, runtime uid 1, fileowner 1, is_writable 1, ini_get 1 |
| Initial coordination acquire/release | 6 | attempt/open/chmod/flock plus close/unlock reserves; retries/sleeps charged separately |
| Apply/start | 104 | revalidation 11 + session_status 1 + ini/read-back 28 + native start reserve 64 |
| Identity maximum | 20 | presented 6 + actual post-start 7 + rollback verification/post-unlink absence 7 |
| Native rollback maximum | 19 | session_abort reserve 16 + headers_sent 1 + setcookie 1 + unlink 1 |
| Rollback coordination lock | 6 | ONE attempt/open/chmod/flock plus checked unlock/close |
| **Online fixed** | **166** | 11 + 6 + 104 + 20 + 19 + 6 |
| **CLI fixed** | **17** | validation 11 + initial coordination 6; no apply/start, identity or rollback because CLI never starts a session |

Online default C is `166 + cleanup_batch × 16`, hence **1766** at batch 100;
`session.operation_budget` selects the same C. Reserve order is apply/start 104,
identity 20, native rollback 19 and rollback lock 6 = **149 before validation**.
Validation brings 160 and initial coordination 166. Lock-only cleanup costs 12,
so exact COMPLETE C = **178**. Actual paths spend earmarked operations with
`consumeReserved()` (no double charge); unused reserves are refunded only after
decision-point telemetry, so `remaining_work` describes that decision point.

| Online C | Result at the real native pipeline boundary | Remaining | Lock file | Native starts |
|---:|---|---:|---|---:|
| 148 | SATURATED/budget before validation; rollback lock cannot be reserved | 5 | no | 0 |
| 149 | SATURATED/budget before validation | 0 | no | 0 |
| 160 | SATURATED/budget before initial coordination | 0 | no | 0 |
| 166 | lock created; cleanup iterator cannot be constructed | 0 | yes | 0 |
| **177 (C−1)** | lock entry examined; final END read unaffordable | 0 | yes | 0 |
| **178 (C)** | COMPLETE, exact fit | 0 | yes | 1 |
| **179 (C+1)** | COMPLETE on a fresh lock-only store | 1 | yes | 1 |

Additional exact adverse evidence at C=1000 includes request validation
realpath/is_dir/fileperms/fileowner/is_writable/ini_get remaining
849/845/844/842/841/840; lock-open remaining 838 after four unused refunds;
exceptional flock remaining 835 after checked close and one unused refund; and
lock+expired-entry failed-unlink remaining 809 with examined=2 and END=true.
CLI boundaries remain **10/16/28/29/30**: fixed 17, lock-only cleanup 12, exact
COMPLETE B=29 and B=30 remaining 1. No online identity/rollback reserve is
charged to CLI.

The 64-unit native start reserve, 16-unit abort reserve and identity/hash charges
are accounting conventions, not universal hardware measurement or proof of
conservativeness. Native start/abort/expiry/hash internals are not portably
itemized; pure arithmetic/string work is not separately metered. Actual
post-start I/O faults use the amended taxonomy rather than being misreported as
pre-start budget exhaustion.

### 5. Single checked path and finding dispositions

- **R5-1:** addressed by the express temporal amendment plus retained
  serialization and preservation-aware rollback. The implementation does not
  claim the impossible literal universal pre-start release-result guarantee.
- **Round-5 Minor 1 (outer-finally release reason):** fixed. One explicit initial
  release follows the guarded pre/start phase; only unused-budget refunds remain
  in `finally`. Combined primary/release/rollback tests retain all reasons,
  contained failure, zero controller and no COMPLETE.
- **Round-5 Minor 2 (legacy direct APIs):** documented and prohibited for
  admitted flows. **Tasks 4/8 MUST NOT use `SessionCleanup::run()` or
  `SessionConfig::apply(null)`**. Actual online composition uses
  `runWithBudget($budget)` and `apply($budget)`; CLI uses the same shared object
  and cost table. Legacy wrappers remain only for isolated compatibility tests;
  this is direct-consumer exposure, not a wired composition-root exploit.
- **Original Minor 5 (optional `publicRoot`): EXPLICITLY DEFERRED.** The legacy
  five-argument `WorkloadCounterStore` compatibility constructor is unchanged;
  the wired composition always supplies the public root. No silent fix or removal
  of the deferral is claimed.
- **Native-start reserve:** accepted only as the documented accounting convention
  above, not as measured universal proof.

### 6. Live evidence

All execution used Homebrew PHP 8.6.1 CLI on macOS/APFS with zero dependencies,
actual native session files and portable operation-boundary fault injection.
Every GREEN target had nonzero tests/assertions, exit 0, empty captured stderr
and a zero-match PHP warning/deprecated/notice/fatal/parse-error scan.

| Code commit | Intended live RED | Live GREEN |
|---|---|---|
| `14e530f9ec6c0464bb31d3a4929018e4fc454ac1` — reserves/start spy | SessionBoundary 20/440 (1F); pipeline 20/548 (1F at C=148) | SessionBoundary 20/448; pipeline 20/678; full 173/3185 |
| `9e3e9d84a054d0bd2066cc3ee75a51bc2ec5fb64` — classification-aware rollback | SessionRollback 8/102 (8F); pipeline 20/658 (1F) | SessionRollback 8/303; pipeline 20/690; full 181/3500 |
| `042f8c1aa40e6a245829205afa383729dca9fde1` — pre-start/expiry/combined paths | SessionRollback 20/435 (12F), then 21/477 (12F including exceptional flock); pipeline 20/567 (1F); CLI 7/191 (1F compatibility regression) | SessionRollback 21/614; pipeline 20/704; SessionBoundary 20/448; CLI 7/193; full **194/3825** |

`SessionRollbackTest` proves separate resumed unlock/close preservation with
unchanged ID/dev/inode/hash/marker and no probe write; clear-fault reuse;
UNCERTAIN→UNKNOWN; PROVEN NEW cookie/file rollback with a control file untouched;
simultaneous abort/unlink/lock-close FAILED/UNKNOWN matching observable reality;
validation/budget/cleanup/lock faults before the start spy; expiry rollback; and
combined primary/release/abort reasons. One test-fixture bitmask error
(`LOCK_EX | LOCK_NB`) was corrected and rerun to a genuine 500→503 RED before the
production fix; it is not counted as product evidence. Full commands, logs,
commit trailers and final HEAD are recorded in `task-1-fix-round-5-report.md` in
the SDD directory.

### 7. Unverified and excluded claims

PHP 8.3 execution; real-web-SAPI input, multipart, cookies, header emission,
`display_errors` and `session_abort` behavior; Apache rewrites/access controls;
deployed ini locks/`session.auto_start`; ownership/modes/ACLs and cross-user
refusal; trusted-proxy topology; deployed HMAC-key entropy; Task 4/8 canonical
extractors; arbitrary concurrent external mutation; native `flock()`-false cause
discrimination; host-locked ini branches; CLI exit-5 deterministic triggering;
universal hardware-level conservativeness of start/abort/expiry/hash accounting;
simultaneous REAL-native rollback failure (distinct from injected double faults);
remote exploitability and hosting/production readiness all remain **unverified**.
No automatic recovery, scheduler, unconditional session destruction or automatic
shutdown release is accepted as a success mechanism. Task 2 remains blocked.
Nothing is ready to push unless controller verification and fresh independent
re-review pass; no push, merge or subagent was performed.

## ADR-0016 — Checked logout, fail-closed request framing, and proven rollback absence (M2 Task 1 remediation)

**Status:** Remediation candidate accepted by independent review at
`1644c0738ddfc8f803b1bbd01c7cb58e0734059c` on 2027-01-01. That remediation-only
verdict was feature-branch publication only, not whole-Task-1, M2, or `main` acceptance.
Subsequent whole-Task-1/documentation candidate acceptance at
`b4452dcff6e38b3cc839a0cbb4fc93f4d941733c` and its Task 2 handoff are recorded in
execution-ledger review turn 4; they remain feature-branch-only. **Amends the
evidence/publication status of ADR-0013–0015, not their technical contracts.**

**Source:** fresh read-only reviewer `m2-remediation-reviewer`, turn 2:
`ACCEPT REMEDIATION`, Critical 0 open, Important 0 open, Minor 0 new. Turn 1 had
rejected the first remediation for one residual C-2 and one residual I-2; those
findings were fixed with new RED/GREEN evidence before this acceptance. The six
previously deferred Minor items remain tracked and unchanged. Withdrawn I-1 and
the M-1 held-lock rationale remain withdrawn.

**Authority:** the user's explicit go-ahead for a focused local fix after the
C-1/C-2/I-2 explanation, under the standing rule "do not ask again, go allways
with your recommanded option". No authority to merge to `main` was inferred.

1. **Logout (C-1):** cookie expiration and native `session_destroy()` results are
   checked and retained as path-free reasons. Request data is cleared only after
   successful destruction, so failed destruction cannot write cleared logout data
   during automatic teardown. `SessionLogoutException` is contained inside the
   session boundary as localized 503 `session.logout_failed` with FAILED/UNKNOWN
   telemetry, never a 200 confirmation or COMPLETE response. Normal logout remains
   covered by control tests.
2. **Request bodies (C-2):** Content-Length is strictly parsed and checked against
   available raw bytes; Transfer-Encoding/Content-Length conflicts fail closed.
   Streamed max+1 enforcement remains authoritative where raw bytes exist. Every
   raw-empty request with parsed fields/files and every raw-empty multipart request
   is rejected with 413 `http.body_too_large` / `raw_body_unavailable`; only a
   genuinely empty non-multipart request with consistent zero/absent framing may
   proceed. More specific declared overflow and mismatch reasons remain distinct.
   An untrusted length never substitutes for unavailable raw bytes. No current
   production form requires multipart; future multipart needs a separately reviewed
   bounded parser. `config/host/php.ini` is a template, not deployment evidence.
3. **Rollback absence (I-2):** a bounded one-byte read replaces unconditional
   `is_file === false` success. Proven absence requires exactly one native
   `E_WARNING`, an entirely anchored `file_get_contents` operation/reason message,
   and a matching call frame whose first argument is the identical path. Silent
   false, wrong level/operation/path, missing arguments, multiple or unrecognized/
   localized diagnostics, readable files, and exceptions remain UNKNOWN. Warning
   text and trace arguments are never logged. The operation replaces the final
   `is_file` reserve at equal cost, leaving the reserve total unchanged.
4. **Evidence:** five remediation commits are `07a3e615`, `718038d5`, `0c022f75`,
   `3098d6b9`, and `1644c073`. Final-content full suite: **220 tests / 3972
   assertions, exit 0, stderr 0**. Fresh C-2 real-SAPI evidence at `1644c073`
   covers 8M application responses and 64K native host rejection, exact field/file
   boundaries, valid-CSRF logout, and upload cleanup. C-1 real-SAPI control/fault
   evidence was captured at `0c022f75` and is labeled with that HEAD, not silently
   reattributed to `1644c073`. Evidence is PHP 8.6.1 loopback `cli-server` with
   manual cookie replay, not browser/Apache/PHP 8.3/ALL-INKL proof.
5. **Publication and open gates:** the reviewed candidate at `1644c073` was pushed
   to `feat/milestone-2-initial-usable-application`; live `main` remained
   `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Native 64K `cli-server` 413 responses
   have zero application admission and no application security headers; that gate
   remains open. PHP 8.3, Apache/production SAPI, deployed host limits, real
   browsers/cookies, ALL-INKL, measured memory/pre-SAPI allocation and host-wide
   exhaustion, genuine omitted/false/duplicate/conflicting lengths and streamed
   chunks, simultaneous real-native failures, other filesystems/locales/warning
   formats, and independent external reviews also remain open. Task 2 and M4 are
   not automatically started by this remediation acceptance.

## ADR-0017 — General decimal parsing and request-scoped locale negotiation (M2 Task 2)

**Status:** Content candidate `09d40022931e9092b14d830bd807848cc0f0f3d7` was accepted by
independent reviewer turn 2 with 0 Critical, 0 Important, and 0 new Minor findings.
Documentation/publication HEAD `c57e852a0183d30df0fe1a3807af1fc18f538801` subsequently
passed clean-archive **251 tests/4496 assertions** and 96-file PHP lint, received independent
exact-HEAD acceptance and explicit push authorization, and was pushed feature-only. Live
feature `c57e852` and main `5109e60f3161a3ef1ad8be0257e1894a54e048df` were re-verified at
2027-01-01T15:29:31.533Z. This is not `main`, whole-M2, M4, or external/hosting acceptance.

1. **General decimals and money are distinct boundaries.** `parseDecimal()` returns an
   arbitrary-precision canonical string without floats or the monetary envelope.
   `parseToCents()` is the monetary adapter: at most two fraction digits, exact
   ±`MonetaryMath::MAX_CENTS`, digit-string comparison before casting, and no rounding.
   Locale-valid grouped integers are accepted. Only an ungrouped single decimal separator
   with exactly three fractional digits remains cross-locale ambiguous; a grouped integer
   plus explicit decimal separator is disambiguated. All-zero canonical output is `0`.
2. **Formatter preserves integer cents.** EUR is the only Task 2 presentation currency;
   no FX conversion or engine currency dependency is introduced. intl formats only the
   absolute major-unit integer with zero fraction digits. That integer is below 2^53 over
   the supported envelope, so the internal conversion is exact. Sign, fraction, currency
   placement, and the documented pure-PHP fallback use integer/string operations.
3. **Locale precedence and bounds.** Explicit canonical POST selection → valid persisted
   session locale → supported Accept-Language by quality/order → configured default.
   Header processing is capped at 1024 bytes/16 entries before any explode/regex work and
   falls back without rejection. `beginRequest()` is session-free and resets reused
   kernels before admission. Persisted scope entry is read-only inside SessionBoundary's
   post-expiry downstream scope; invalid persisted values are ignored without rewrite.
4. **One shared request graph and truthful exit behavior.** Kernel derives its scope from
   the exact negotiator-backed Translator shared by consumers; mismatched optional mutable
   graphs are not accepted. Scope exit is idempotent and session-free. `trans()`/`locale()`
   retain the current locale after exit/destruction for logout and error rendering; only
   the next `beginRequest()` resets it. Outer composition errors use bounded negotiation
   when config/dictionaries exist, while total-failure last resorts remain fixed.
5. **Explicit switching is CSRF-protected and locale-only.** POST `/locale` reaches the
   controller only after existing CSRF validation, validates mixed input, and changes only
   `$_SESSION['locale']`; marker, CSRF token, and created_at are preserved. GET/query never
   persists. Home issues a form token only inside admitted scope; logout passes no form
   variables and issues no fresh token. Test harnesses redact form tokens and retain
   disclosure guards.
6. **Evidence and review history.** Task 2 commits are `807c448`, `9c7855b`, `8019b0a`,
   `3fcc094`, `64d7e4f`, and `09d4002`. Reviewer turn 1 rejected `64d7e4f` with three
   Important findings; turn 2 closed all three at `09d4002`. Full candidate suite:
   **251 tests / 4496 assertions, exit 0, stderr 0**. The original parser loading RED was
   invalid and is expressly withdrawn; isolated fresh-implementer redo `92ed327` provides
   valid replacement evidence (baseline 220/3972, nine class-absent RED errors, GREEN 9/77,
   full 229/4049), not a claim about original order.
7. **Incremental dictionaries and open gates.** Current navigation/options/validation and
   Task 1 error/security/session consumers have exact de/en parity. Help, privacy, chart,
   checklist, and report keys belong to their real Task 3/7/M7 surfaces. Six Task 1 Minor
   items and the Task 2 legacy-harness disclosure Minor remain deferred; legacy session-ID
   /whole-session output and raw failure printers are not claimed fixed. PHP 8.3, actual
   no-intl/other-ICU hosts, real browsers, Apache/real SAPI, ALL-INKL, and independent
   external reviews remain open.

## ADR-0018 — Canonical input provenance, aggregate rounding, fixation capacity, and JSON boundary (M2 Task 4)

**Status:** Exact Task 4 increment `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e` was
independently accepted and published **feature-branch-only** before this Task 8 redo. Task 4
rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held
`492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate HEADs/tips. Both
are reachable ancestors of the later authorised `d3a29b3` feature tip, with **27 and 19 later
commits respectively**; neither is reachable from main. `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df`
and `0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also reachable ancestors of `d3a29b3`, not
main; their historical candidate/review status is not tip acceptance. Ancestor reachability is
not acceptance. The earlier local-candidate **461 tests/5529 assertions** PHP 8.6.1 CLI run,
engine `0.3.1` candidate wording, and rejection/remediation details below remain historical
evidence, not tip acceptance. Subsequent Task 8 storage `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`,
documentation `d73930b43c5ac3a266bb431271df91b3e9267a68`, and Task 3 slice-3A
`e6f0f0e4d524b1350a05aa6bbf30943b49f30218` publications advanced live feature to `e6f0f0e`; main remains
`5109e60f3161a3ef1ad8be0257e1894a54e048df`. None is whole-M2, main, external/hosting,
production-readiness, security-certification, or GDPR acceptance. Slice-19 exact
`f0922026e4babb08bb1d0862d6aa933227174787` remains rejected for D1 and was not authorised as a tip;
corrected slice-20 `d73930b` subsequently received zero-finding acceptance/feature-only publication,
so `f0922026` is reachable ancestry only. Current Task 3 status is in ADR-0020.

1. **Canonical snapshot and completeness are explicit.** Schema version 1 preserves exact
   keys, collection order, technical identities, integer-cent money, and four provenance
   states. Structural errors and missing information remain distinct. Raw `isComplete()`
   describes the submitted snapshot, not calculation readiness: an unknown derivation
   target keeps the raw snapshot incomplete even when a separate deterministic derivation
   succeeds. Derived values never overwrite or reclassify original provenance. A known
   residual debt with an `unknown` residual date remains restorable raw input with one
   field-level `missing_information` issue; `not_applicable` is instead a field-specific
   structural contradiction. Calculation readiness remains separate from raw restoration.
2. **Acquisition provenance follows field role.** Confirmed/estimated required costs are
   added with checked integer arithmetic; unknown required values remain incomplete;
   `not_applicable` itemised costs skip only their own contribution. Unused alternate-basis
   fields must be `not_applicable`: unknown is incomplete and a known value conflicts.
   An applicable target may be unknown (derive separately), or known (compare without
   overwrite), but not `not_applicable`. `derivedField` is non-null only when an unknown
   target was actually derived. Two unknown values under `sourceDirection=both` do not
   permit unilateral derivation.
3. **Aggregate consistency is directional but not a universal inverse.** Two known values
   are accepted when `totalBudgetFromPrice(price) === budget` OR
   `priceFromTotalBudget(budget).priceCents === price`. The exact integer identity
   `price + costs = budget` remains mandatory and a pair matching neither direction
   conflicts. At rate `0.08`, price `92592594` and budget `100000001` match in reverse
   although forward gives `100000002`; derived outputs at `99999999`, `100000000`, and
   `100000001` were revalidated and independently checked with exact Decimal arithmetic.
   Either proven match also succeeds when the other direction overflows: at rate `1.0`,
   price `4503599627370496` and budget `9007199254740991` match in reverse while forward
   exceeds the envelope by one cent. If neither direction matches, overflow remains
   `OverflowException` rather than becoming a conflict; simultaneous overflow rethrows the
   forward exception deterministically, and invalid arguments are never swallowed. Reverse
   overflow is unreachable under valid input bounds; extreme-rate reverse underflow to a
   nonpositive price is separate and is rejected at the public calculator boundary.
4. **Fixation capacity uses proofs, not implied successor rates.** A one-cent probe through
   fixation propagates proven infeasibility by monotonicity. An unlowered natural
   `payment × term` bound cannot be repaid within shorter fixation because actual payments
   total at most `payment × fixation`; it therefore remains `fixation_limited` after the
   one-cent probe. A policy/envelope-lowered upper bound is also probed: if repaid,
   monotonicity proves all smaller allowed principals and returns `policy_capped` or
   `envelope_capped` without a successor assumption; policy has deterministic precedence.
   Otherwise the result remains fixation-limited. No natural-bound optimal or fabricated
   beyond-fixation next-cent branch exists. Original fixation is retained on every
   candidate, including full-term searches where fixation is at least the term.
5. **Capacity metadata has replayable mathematical evidence.** Every residual retains its
   scenario, entries, exact engine version, and affirmative failure evidence when
   infeasible. Constructors recompute canonical interest and checked accounting branches;
   empty payoff evidence, truncated horizons, and missing failure guards are rejected.
   Every completed capacity candidate, including discarded and duplicate evaluations, is
   retained in order by the service. Public replay counts logged positions; immutable
   evidence may be reused for identical deterministic steps, not claimed as distinct
   physical executions. The capacity result recomputes the guarded upper bound and replays
   the search to derive state, best/next object identity, iterations, maximum entry-derived
   month, and assumption metadata. Missing, extra, reordered, detached, or different-scenario
   evidence fails; best/next metadata must reference identical log objects. This proves a
   valid mathematical path, not physical execution.
   `searchIterations` counts logged candidate positions; an over-bound service attempt
   throws before incrementing. Requested month, capacity term, and configured maximum term
   are each independently capped at 7,812 months; entries plus failure markers must also
   fit the effective horizon. The 64-candidate limit bounds generation plus verification
   canonical interest/posting calculations to 1,000,000, and aggregate evidence is bounded
   before replay. Identity/replay primitives are additional constant-factor work.
6. **JSON normalization stays outside Domain.** `Infrastructure\Input\JsonSnapshotCodec`
   converts integer JSON tokens to float only for schema-declared float fields; integer
   scalars and money remain strict. Encoding uses `JSON_THROW_ON_ERROR |
   JSON_PRESERVE_ZERO_FRACTION`, preserving `0.0`, `1.0`, and `500.0`. Default decode
   bounds are 65,536 bytes and depth 32; malformed, oversized, deep, non-object, and
   unencodable inputs fail without echoing payloads. Semantic validation remains in
   `InputSnapshotValidator`. Shared ISO-date validation rejects null bytes before parsing:
   aggregate validation returns the field-specific `invalid_date` issue and direct Domain
   restoration throws `InvalidArgumentException`, never an uncaught `ValueError`.
7. **Minor invariants and evidence limits.** Expected rental growth is strictly greater
   than `-1.0`; immediate acquisition equity rejects a `not_applicable` recorded value,
   while unknown remains unknown. Focused evidence includes AcquisitionDerivation 18/87,
   InputSnapshotValidator 21/84, MoneyInput 10/30, MortgageCapacity 17/195,
   CapacityResult 12/75, ResidualResult 13/30, and JSON integration 6/57. Independent
   capacity review actually ran 11,025 successful replay copies and 225 brute-force searches/
   25,056 evaluations with zero mismatches before returning Important 4 CLOSURE: YES; its
   two Minor documentation/contract observations were then pinned at `fa43f5a`. Independent
   derivations and annuity/capacity verification exited 0; PHP/Decimal residual and month-6
   deltas were both 0. Those historical candidate runs are not PHP 8.3, real-SAPI, browser,
   ALL-INKL, target-host, or independent external results. Exact `b17ab7b` Task 4 acceptance
   and feature-only publication are separate current-state facts, not target-host evidence.
   Six Task 1 Minors and the Task 2 legacy-harness disclosure Minor remain open.

## ADR-0019 — Anonymous native-session working-state storage only (M2 Task 8 storage increment)

**Status:** Exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` was independently accepted
for chronological TDD and the **storage increment only** with 0 Critical/0 Important/0 Minor,
then published **feature-branch-only**. Storage code/test commits end at
`d0e90188aa47cf9fa52353f7442bd2e1487df024`; accepted documentation HEAD is `d3a29b3`.
Focused integration passed **44 tests/643 assertions** and the full suite passed
**519 tests/6304 assertions**, exit 0/stderr 0 on local PHP 8.6.1 CLI. Post-push live feature
was exactly `d3a29b3` at this storage publication; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`.
Whole Task 8 and whole M2 remain unaccepted. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787`
remains rejected for D1 and was not authorised as a tip; corrected slice-20 `d73930b43c5ac3a266bb431271df91b3e9267a68`
subsequently received zero-finding acceptance/feature-only publication. Current live feature is
Task 3 slice-3A `e6f0f0e4d524b1350a05aa6bbf30943b49f30218`; see ADR-0020 for current scope and limits.

1. **Scope is deliberately storage-only.** The increment adds anonymous working-state
   storage, canonical restoration, revision/CAS guards, a pure response-freshness
   predicate, and simulation-lock release. It does not claim the plan's whole Task 8
   acceptance evidence: real anonymous end-to-end calculation, real store-driven browser timer
   debounce, and wire-cookie/real-browser behavior remain required in Tasks 5/9; Task 3 presentation
   evidence does not close them. No engine formula or `EngineVersion` changed.
2. **Task 1 remains the native-session authority.** The store reuses the private native
   files store outside `public/`, mode 0700, strict cookie-only mode, and
   Secure/HttpOnly/SameSite=Strict configuration. Reused defaults are idle 1800 seconds,
   absolute 28800 seconds, cleanup batch 100, with inclusive expiry boundaries. Session
   top-level keys are limited to `created_at`, `last_activity`, `csrf_token`, `locale`,
   and one `working_state`; the nested value is exactly `revision`, `mode`, and
   `snapshot_json`. Task 1 owns timestamps, expiry, logout and CSRF admission;
   `CsrfTokenProvider` owns CSRF and `LocaleNegotiator` owns locale. The production store
   never starts/reopens a session, changes handlers, or directly accesses session files.
   Unknown top-level/nested keys fail before working-state mutation. A read-only
   guard opts in `/working-state/` and requests resuming `working_state`. For array-valued
   state it runs AFTER fresh/corrupt/future/expired cleanup but BEFORE activity touch,
   CSRF, or controller execution. Non-array `$_SESSION` is rejected with fixed
   `invalid_state` BEFORE the exact-logout bypass on every path. Exact `POST /logout`
   then skips only array-valued working-state validation so valid-CSRF destruction can
   clean surviving UNEXPIRED corrupt array state; expiry, CSRF, and destruction checks
   remain. Expiry regeneration precedes CSRF and may clear expired credentials; successful
   logout for expired credentials is NOT claimed. Legacy Task 1 routes without that state
   retain their previous path.
3. **Canonical bytes and missing information are distinct.** One shared
   `InputSnapshotValidator` / `InputLimits` / `AcquisitionDerivation` /
   `JsonSnapshotCodec` / `WorkingStateCodec` / `WorkingStateStore` graph is composed in
   `src/bootstrap.php`. JSON defaults remain 65,536 bytes and depth 32. Every nonempty
   snapshot read performs bounded decode, aggregate `isValid()` validation (not
   `isComplete()`), `InputSnapshot` restoration, and strict canonical array plus byte
   comparison. Encoding is checked by encode → bounded decode → strict comparison before
   commit. Complete and valid-incomplete/unknown/provenanced inputs retain float types
   and provenance without unknown-to-zero substitution. Structural errors, unknown keys,
   oversized otherwise-valid writes, and codec-accepted non-canonical bytes fail closed.
   Null snapshot/mode preserves rather than clears; mode-only initial state with a null
   snapshot is allowed.
4. **CAS and freshness have separate meanings.** Snapshot/mode CAS belongs to non-GET
   controllers after `CsrfMiddleware`; the provider guard proves Task 1 admission, not
   CSRF validation. Expected revision is revalidated while the admitted native lock is
   held and mismatch returns a fixed-safe conflict before working-state mutation. Every
   actual snapshot OR mode mutation increments revision exactly once with checked
   arithmetic; identical writes and locale-only switches preserve it. Revision and
   client sequence are capped at 9007199254740991 for exact JavaScript transport;
   overflow and invalid values fail closed. The pure freshness predicate requires both
   candidate revision AND client sequence to equal the client's latest known pair. It is
   not server-currency proof across tabs and does not implement browser debounce.
5. **Simulation receives a copy only after checked close.** `readForSimulation()`
   validates and copies request-local state, optionally rejects a stale expected
   revision, and closes in `finally` on every admitted exit before any simulation spy.
   CSRF request admission is revoked before every close attempt. A generation-scoped
   `WeakMap<object,true>` is keyed by the shared provider generation rotated only at
   genuine `Kernel::handle()` start. It permits at most one explicit close per generation
   and rejects retry/write with any Request object in that generation, even after manual
   native reopen or provider restoration. A later genuine kernel generation may write
   with the same cookie/CSRF/expected revision; obsolete generations are not retained in
   an unbounded history.
   Close false/throw/warning maps to fixed-safe `close_failed` or `close_warning` with
   UNKNOWN outcome, prevents simulation, and never reflects raw diagnostic text; the
   scoped diagnostic handler is restored in `finally`. Native close serializes the WHOLE
   admitted session, including Task 1 activity/CSRF/locale changes, not only
   `working_state` bytes.
6. **The concurrency proof is real but bounded.** In isolated native files, process A
   emitted `simulation_entered` at revision 1 only after its checked close and remained
   blocked inside the simulation spy. Separate process B used the same isolated
   cookie/CSRF and committed revision 2 while A remained blocked. A's request-local
   revision-1 response evaluated `fresh=false` against latest-known revision 2/sequence
   3; a final independent read proved that only revision 2 and its canonical bytes
   remained, with one session file and zero backups. This proves lock release and the
   pure stale-response predicate across PHP processes, not real-browser behavior.
7. **Telemetry and I/O limits remain explicit.** Task 1 pre-controller C/COMPLETE
   telemetry does not include controller-phase native close. `RouteWorkload` bounds
   simulation work, not native session I/O. No measured native-I/O, real-SAPI, Apache,
   PHP 8.3, ALL-INKL, or production-host claim follows from these CLI tests.
8. **Composition and disclosure controls are part of the increment.** The shared store
   is registrar argument four; existing three-argument closure registrars remain
   compatible, and default composition uses the real `NativeSessionClose`. Domain
   classes remain free of HTTP/session/persistence/user-facing text. New focused tests
   use only the new redacted child/parent harness: private jobs, credentials and canaries
   travel over private pipes; stdout uses one exact recursive allowlist; sensitive keys,
   arbitrary strings, oversized lines and invalid integers are refused; raw stderr is
   never printed, only byte counts and fixed categories. Canary scans report counts only,
   never paths or content. No new test directly invokes or relies on legacy
   `session_harness.php` or `pipeline_harness.php`; any indirect execution by pre-existing
   full-suite tests is not remediation evidence, and the Task 2 legacy-harness disclosure
   Minor remains open.
9. **Initial evidence is chronological and locally bounded.** Initial pre-remediation focused results
   were protocol **5/27**, working-state codec **5/51**, revision **4/52**, native
   integration **32/451**, and existing JSON codec **6/57**, all exit 0/stderr 0; full
   suite **507/6112**, exit 0/stderr 0. All four independent fixture scripts exited 0
   with empty stderr: reference derivations verified their printed boundary references;
   mortgage derivation reported 5/5 capacity checks; annuity verification printed nine
   zero-delta rows; mortgage verification reported 5/5 cross-runtime checks with zero
   residual and month-6 deltas. Logs use `/tmp/openwealth-task8-redo-` and chronological
   RED/GREEN/control evidence is recorded in the gitignored Task 8 redo evidence file.
   Slices 07 and 08 were immediate-pass verification controls, not fabricated RED runs.
   No mutation testing was performed. The initial implementer self-review was not
   independent acceptance. Independent review of `ab80dfc` subsequently accepted the
   chronology but rejected storage with two Important and four Minor findings; item 10
   records the historical remediation. At that initial pre-publication point, no feature
   publication had yet occurred; item 11 records the later exact-SHA feature publication and
   the D1-corrected ancestry distinction.

10. **Historical independent-review remediation before d3a29b3 acceptance.** The `ab80dfc`
    verdict was chronological TDD YES, storage NO, whole Task 8 NO, push NO. All six
    findings were reproduced or confirmed against current source; none was disputed.
    Slice 10 (`cd40f32`) binds closure to a kernel-owned generation and proves both a
    distinct-Request same-generation bypass RED and a two-handle/one-process later-
    generation GREEN control. Slice 11 (`451b1ef`) makes expiry cleanup precede
    validation without an activity touch, then rechecks expiry before touching activity;
    idle/absolute expired-corrupt state regenerates while surviving unexpired corrupt
    state is still rejected with timestamps preserved. Slice 12 (`52d2a04`) skips only
    the working-state guard for exact `POST /logout`: surviving UNEXPIRED corrupt state
    with valid CSRF can be destroyed, retired cookies cannot resurrect it, and
    invalid/missing CSRF remains a 403 without destruction. Expiry regeneration precedes
    CSRF and can clear expired credentials, so successful logout is NOT promised for
    expired credentials. Slice 13 (`2214b7d`) maps non-array superglobals to fixed
    `invalid_state` in the real store and composed bootstrap guards; these direct guard
    probes are not claimed as a native-file/full-kernel non-array route. Slice 14
    (`eb69901`) removes raw `snapshot_json` from public results and uses private
    native/test-boundary canonical evidence plus boolean exclusion proofs. Slice 15
    corrects `run()` registrar PHPDoc and records these limits; slice 16 is a
    documentation-only expiry/CSRF precedence clarification. A fresh execution review of
    `aa5883d` then returned 0 Critical/0 Important/1 Minor; its sole finding was that exact
    POST `/logout` returned before the non-array guard. Slice 17 (`d0e9018`) preserved the
    intended actual-composed-closure RED at **44 tests/631 assertions/1 failure, exit 1**:
    `exact logout must reject non-array state before its array-only bypass: non-array state
    was not rejected`. Moving only the existing `is_array($_SESSION)` guard before that
    early return produced focused GREEN **44/643**, a separate Task 1 SessionBoundaryTest
    control **20/448**, and full suite **519/6304**, all exit 0/stderr 0. Scalar, integer,
    and object values now receive fixed `invalid_state`/`REJECTED` on exact logout AND
    ordinary GET. Array-valued
    corrupt-logout, invalid/missing-CSRF, retired-cookie, expiry, and lookalike controls are
    unchanged. This remains direct real composed-guard evidence only; no native-file/
    full-kernel non-array route is claimed. Slice 18 records this closure without changing
    production code.
    **M3 was explicitly deferred at this storage increment:** production controller-phase
    `WorkingStateException` → Response mapping for CAS/admission/close UNKNOWN was NOT
    implemented or verified here and was a mandatory entry item before real controllers.
    Subsequent Task 3 slice-3A mapping has only the scoped status in ADR-0020; no current
    production route reaches its catch and real store-driven controllers remain Task 5.
    Harness catches and pre-expiry headers are not proof of that mapping. At slice 18, fresh exact-SHA independent review
    and push authorization remained required; item 11 records the subsequent acceptance and
    publication of exact `d3a29b3` only. Whole-Task-8/M2, browser/wire/end-to-end calculation,
    and target-host evidence remain unclaimed.

11. **Historical D1-corrected storage publication state; current Task 3 state is ADR-0020.** Independent generic execution
    review accepted chronological TDD and the storage increment for exact
    `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` with **0 Critical/0 Important/0 Minor** and
    authorised only that SHA on `feat/milestone-2-initial-usable-application`. Using pre-push
    verification timestamp `2027-01-01T19:55:16.240Z` (UTC), a non-force push fast-forwarded
    feature `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e..d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`.
    Live feature was exactly `d3a29b3` at that storage publication; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`.
    Subsequent documentation `d73930b` and Task 3 slice-3A `e6f0f0e` publications are separate exact-SHA scopes.

    **Task 4 history is separate:** rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and
    publication-held `492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate
    HEADs/tips. Both are reachable ancestors of the later authorised `d3a29b3` feature tip, with
    **27 and 19 later commits respectively**; neither is reachable from main.
    `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and
    `0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also reachable ancestors of `d3a29b3`, not
    main; their historical candidate/review status is not tip acceptance.

    **Task 8 history is separate:** rejected `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and
    `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` were not authorised as candidate HEADs/tips. Both
    are reachable ancestors of the later authorised `d3a29b3` feature tip, with **9 and 2 later
    commits respectively**; neither is reachable from main. For both tasks, ancestor reachability
    is not acceptance. Separate old-line `8de2f7795556f6751b9856ac2a213570df61de5e`,
    `33dd1202481112440165636703129b5d23b1729e`, and `d1d7100b511b5a554699340289153ddfa03f8c8a`
    are reachable from neither current live feature `e6f0f0e` nor main and are not clean-redo ancestry.
    Evidence: `/tmp/openwealth-task8-redo-rejected-sha-reachability.txt` and
    `/tmp/openwealth-task8-redo-independent-f0922026-20270101T200704Z/independent-review-verdict.md`.

    Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` remains rejected for documentation
    finding D1, received **PUSH AUTHORIZATION: NO**, and was not authorised as a tip. Corrected
    slice-20 exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding
    independent acceptance and feature-only publication; `f0922026` is reachable ancestry only,
    not acceptance, and the D1 rejection remains recorded.

    Whole Task 3/8/M2 remain unaccepted. Real store-driven browser timer debounce, wire-cookie/
    real-browser behavior, and real end-to-end anonymous calculation remain Tasks 5/9. Production
    controller-phase `WorkingStateException` → Response mapping was unimplemented at this storage
    increment, then implemented/published only on the reviewed local-CLI Task 3 slice-3A scope at
    `e6f0f0e`; no current production route reaches the new catch and real store-driven controllers
    remain Task 5. Non-array evidence remains direct composed-guard evidence only; expired-credential
    logout success is not claimed; local PHP 8.6.1 CLI is not target-host/external evidence. M4 entry
    remains blocked. Six Task 1 Minors, the Task 2 legacy-harness disclosure Minor, and Task 3
    F-2/F-3/F-4 remain open; external-review and ALL-INKL/hosting limits are unchanged. No main,
    whole-M2, M4, external/hosting, production-readiness, security-certification, or GDPR acceptance
    is claimed. Current next gate and local 3B/3C evidence are recorded in ADR-0020: finish Task 3
    slice 3D actual evidence/documentation and fresh whole-Task-3 exact-SHA review before Tasks
    5 → 6 → 7 → 9.

## ADR-0020 — Accessible presentation foundation and scoped working-state error mapping (M2 Task 3)

**Status:** Slice 3A exact `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` was independently accepted
and published **feature-branch-only**; live feature is `e6f0f0e`, main remains
`5109e60f3161a3ef1ad8be0257e1894a54e048df`. Slices 3B/3C are local candidate history through
`7225c6ac8888f960b72911d90a899071033b460d`, not independently accepted or pushed. Slice 3D turn-1
scripted browser evidence is recorded in `task-3d-browser-evidence.md` and `task-3d-focus-evidence.md`;
the bounded headed turn-2 attempt also left painted focus NOT PERFORMED. Final exact-HEAD verification
and a fresh whole-Task-3 exact-SHA independent review are the current gate. Whole Task 3, whole Task 8 and whole M2 are not accepted. Evidence references are relative to
`.superpowers/sdd/2026-12-31-milestone-2-initial-usable-application/`.

1. **Slice 3A has a deliberately narrow acceptance scope.** `WorkingStateErrorResponse` maps
   `revision_conflict`/`revision_overflow`/`session_closed` to 409, `method_not_allowed` to 405 with
   fixed `Allow: POST`, `admission_required` to 403, `close_failed`/`close_warning` to 500, and other
   allowlisted reasons to 422. Body codes are `working_state.<reason>` with equivalent non-empty de/en
   entries; `X-Working-State-Reason` is fixed and `X-Working-State-Outcome` passes the explicit outcome
   through exactly. `Kernel::handle()` catches `WorkingStateException` before generic `Throwable` and
   applies security decoration once. Independent review returned F-1/F-5 closure YES, chronological
   TDD YES, zero new Critical/Important/Minor findings, local-CLI slice/mapping increment YES, whole
   Task 3/8 NO, and exact-SHA feature-only push YES. Fresh archive evidence was 228 files/181 PHP and
   **557 tests/6928 assertions**, exit 0/stderr 0. **No current production route reaches the new catch**;
   current `GET /`, `POST /locale`, and `POST /logout` do not call `WorkingStateStore`, and pre-expiry
   exceptions remain inside unchanged `SessionBoundaryMiddleware`. Real store-driven controllers are
   Task 5, not an accepted consequence of this mapper.
2. **The security proof is fail-closed, not a substring check.** It rejects commas, counts
   `frame-ancestors` case-insensitively with `/^frame-ancestors(?=\s|$)/i`, requires exactly one
   directive, and requires its original trimmed value to equal exactly lowercase
   `frame-ancestors 'none'`. Other exact checks are `no-referrer`, `nosniff`, `DENY`, exact `no-store`,
   and secure HSTS `max-age=31536000`. Adversarial evidence covered 60+ predicate cases and 17
   real-kernel cases with zero false positives. Weaker substring, case-sensitive-name,
   duplicate-permitting, or comma-permitting predicates are rejected decisions.
3. **Rendering is contained and locale-aware.** `ViewRenderer` accepts only contained relative template
   paths; absolute paths, traversal, backslashes, null bytes, missing/non-file/unreadable targets and
   symlink/realpath escapes are rejected. It uses `EXTR_SKIP`, output-buffer cleanup and UTF-8
   `htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`; `trans()`/`locale()` delegate to the shared
   Translator at render time. During `require`, only the three fixed slider-contract messages may
   propagate; every other Throwable and every unsuppressed warning/notice/deprecation becomes fixed,
   unchained `template rendering failed`, with buffer cleanup and previous-handler restoration in
   `finally`. `@` suppression is respected. Templates must not install/remove error handlers or
   manipulate output buffers; the fixed-message allowlist must remain synchronized with future partials.
   Fatal-class errors are outside user-handler containment and fail closed; realpath-then-require
   TOCTOU is explicitly out of scope.
4. **Accessible alternatives are semantic HTML, not colour or JavaScript.** `chart-table.php` renders
   a real escaped table/caption with `scope="col"` columns and `scope="row"` labels. `slider-field.php`
   pairs every range with an exact `type="number"` input using identical min/max/step/value, a matching
   label/`for`, range `aria-labelledby`, and distinct preview/authoritative submitted names. `layout.php`
   provides UTF-8, mobile viewport, renderer-locale `<html lang>`, escaped title, exactly one escaped
   `h1`, translation-backed skip link to `#main-content`, and `<main id="main-content" tabindex="-1">`.
   Nested content is rendered through the same contained renderer; there is no raw-HTML `content`
   channel. Primary navigation remains in `page.php`, where navigation actually exists.
5. **Legacy error rendering compatibility is explicit.** `templates/error.php` is dual-context: the
   original full legacy document outside `ViewRenderer`, and an escaped message partial inside it.
   Legacy `ErrorController` direct-require behavior is restored; custom full-document `templatePath`
   templates pass through untouched and must never be wrapped in a new controller shell. Default legacy
   output is structurally equivalent but not byte-pinned. Optional renderer arguments are ErrorController
   argument four and NotFoundHandler argument three; `safeErrorResponse()` and the empty-body/complete-
   header last-resort fallback are pinned. Any future non-ViewRenderer rendering scope is legacy and
   must be chosen deliberately.
6. **Assets are local and JavaScript is progressive only.** `app.css` is mobile-first with a 40rem
   enhancement, `:focus-visible` outline rules, a keyboard-visible skip-link rule and reduced-motion guard; painted focus remains subject to point 8's evidence limit.
   `theme.css` uses `color-scheme: light dark` and `prefers-color-scheme: dark`, with no toggle or
   storage. Deferred `app.js` synchronizes range/number values on `input` within each slider field;
   number-to-range synchronization is skipped while the number field is empty. Native constraints and
   distinct submitted names remain intact, and authoritative results remain PHP-only. No external
   runtime assets, network, storage, eval, HTML-injection or financial-calculation APIs are permitted.
   Static computed contrast is light text/link/focus **17.40/6.67/6.67:1** and dark
   **16.44/8.89/8.89:1** against normal-text 4.5:1 and focus/large-indicator 3:1 thresholds. These are
   mathematical checks, not real-browser or WCAG-certification evidence.
7. **Chronological evidence is preserved by slice.** Local 3B `c7c3bca3bfaa4cc041484d788a7a87d37ddfd08a`
   passed **577/7059**; containment hardening `00d0d3630d325c6c5580a99109dacc2ff45d15c2` passed
   **583/7103**; 3C1 `9694a7383fe13fd28bf02e5e6d0a3f53c26b9cc0` passed **601/7291**; legacy compatibility
   `f0b2bce908cc49103e1aebb3d85f0be5c204965f` passed **604/7323**; 3C2 `7225c6ac8888f960b72911d90a899071033b460d`
   passed **611 tests/7435 assertions**. All were literal local PHP 8.6.1 CLI runs with exit 0/stderr 0.
   The latest PASS-set diff was exactly +7 methods with zero pre-existing result changes. RED/GREEN
   logs, intended failure reasons, focused counts and honest intermediate test-expectation corrections
   are in `task-3-report.md` and the slice addenda. Post-hoc mutation testing is not a substitute for
   this chronology. Documentation-only 3D must not fabricate RED.
8. **Turn-1 and bounded headed turn-2 scripted browser evidence keep operability separate from painted
   visibility.** A fresh clean-commit archive of `7225c6ac` contained 246 files; relative SDD records are
   `task-3d-browser-evidence.md` and `task-3d-focus-evidence.md`. Turn-1 real headless Firefox 162.0.2 BiDi
   using PHP `cli-server` produced nine controller-inspected screenshots and sanitized logs. Observed PASS
   evidence is limited to readable light/dark slider/chart rendering at 320x800 and 1280x900, no measured
   horizontal overflow, computed theme colors, local CSS/JS loading, visible chart table/caption/scoped
   headers/text cells, scripted Tab order on the synthetic slider and production `/`, real Enter skip-link
   activation to `MAIN#main-content`, real arrow/input two-way range/number synchronization with distinct
   names, and shared Translator/negotiator locale switching. **Painted focus visibility was NOT PERFORMED
   in either mode.** Headless `document.hasFocus()` stayed false and even `:focus` failed. Bounded headed
   turn 2 (`moz:headless=false`, fresh profile/`--no-remote`) re-confirmed Tab operability but did not
   obtain OS focus after launch, pointer click, or one disclosed `open -a Firefox` activation; `:focus`/
   `:focus-visible` stayed false, `outlineStyle` stayed `none`, and all eight before/after screenshots were
   byte-identical SHA-256 `4e93790c28e6cc4ead87faf202da6f15b56bd56d0f77be99a5dcf28151437ba8` and
   controller-inspected. Further AppleScript/osascript was not attempted because of TCC/focus-theft risk.
   This is neither a proven candidate defect nor a pass/universal limitation. BiDi
   `emulation.setEmulatedMedia` was NOT PERFORMED (`unknown command`); dark/light used a disclosed Firefox
   profile pref verified by `matchMedia`. Human manual/screen-reader/WCAG review was NOT PERFORMED. Cleanup
   was verified with no Firefox/PHP processes or listeners remaining. These are scripted browser/`cli-server`
   results with synthetic non-financial values, not human-manual, Apache/production-SAPI, ALL-INKL/
   external-hosting, WCAG-certification, or whole-Task-3/8/M2 acceptance.
9. **Synthetic translation-key coverage is an open independent-review item.** The candidate de/en
   dictionaries have 53-key parity but no dedicated slider/chart/rate-label key. The temporary slider
   reused existing `workload.rate_out_of_range`, so its label displayed an error sentence even though
   value 40 was within 0–100; chart rows also reused general locale/navigation keys. These were test-only
   routes and no current production slider/chart route exists. No key was invented or dictionary modified
   by the evidence agent. The whole-Task-3 reviewer must decide whether meaningful-label key coverage
   blocks foundation acceptance or belongs to the real Task 5/7 surfaces; no unreviewed demo-only key may
   be added to make the evidence look better.
10. **Deferred findings and residual limits remain visible.** F-2: non-store-natural outcome/reason
   combinations are transported rather than rejected and localized text/status can overclaim under
   `UNKNOWN`; no current production path produces them, and any future path needs a new reviewed
   domain/status/message contract. F-3: the reason→status map exists in both the production mapper and
   pre-existing harness `working_state_status()` and is pinned to agree; any future status change must
   update and verify both. F-4: fixed `Allow: POST` is honest for current POST-only routes but narrower
   than store capability; future method expansion needs a reviewed contract. Six Task 1 Minors and the
   Task 2 legacy-harness disclosure Minor also remain open. Non-array evidence remains direct
   composed-guard evidence only; expired-credential logout success is not claimed.
11. **No financial behavior or later-milestone acceptance follows.** Task 3 changed no store/session/
    CAS/expiry/logout/engine/financial behavior, so `EngineVersion::VERSION` and `FINANCIAL_MODEL.md`
    remain unchanged. Local PHP 8.6.1 CLI, intl/forced fallback, static CSS and `cli-server` results are
    not PHP 8.3, actual no-intl/other-ICU, real-SAPI/Apache, ALL-INKL or independent external evidence.
    After the turn-1/turn-2 evidence records, final 3D documentation reconciliation, full/fixture/lint/
    archive/disclosure checks and fresh whole-Task-3 independent exact-SHA review, only an explicitly authorised exact SHA may be
    pushed feature-only. Tasks 5 → 6 → 7 → 9 follow that gate; M4 remains blocked pending integrated/
    verified M2 simulation, M3 versioned persistence and a fresh entry review. No main, whole-M2,
    production-readiness, security-certification, GDPR, external-hosting or ALL-INKL acceptance is claimed.

## Review rulings log

M1 was executed task-by-task under review; review and dispatch decisions were recorded
as numbered rulings. This section is the committed, self-contained record of those
rulings — what was decided, why, and the evidence. Other documents refer to them as
"review ruling N — see docs/architecture-decisions.md, Review rulings log". (The rulings
were originally tracked in git-ignored working notes; this log is the resolvable
in-repo record.)

1. **Ruling 1 (pre-flight, plan Task 8):** the plan's Task 8 fixture-loading snippet used `dirname(__DIR__, 3)` (the repository root) where `dirname(__DIR__, 2)` (`tests/`) was correct. Corrected in the plan before execution; the committed plan and `tests/unit/Fixtures/ReferenceFixtureTest.php` use `dirname(__DIR__, 2)`.
2. **Ruling 2 (pre-flight, plan Task 1):** the plan's Task 1 step hardcoded the main-checkout path; corrected to run from the worktree root. No absolute machine-local paths remain in committed files.
3. **Ruling 3 (workspace safety):** the root `.gitignore` was pre-created during workspace setup with the workspace-isolation entries (the git-worktrees directory and the local agent-artifacts directory — see the top of `.gitignore`), so Task 1's `.gitignore` step became verify/merge rather than create.
4. **Ruling 4 (process):** tasks executed sequentially — the subagent-driven-development skill forbids parallel implementers — even though the plan notes Tasks 5–7 are file-disjoint.
5. **Ruling 5 (platform):** the agent platform exposes no per-subagent model selection; all implementer and reviewer roles ran on the session default model.
6. **Ruling 6 (Task 1 review):** the test runner's default discovery target changed from `tests/unit` to the `tests/` root via `Runner::defaultTarget()`, so `php bin/test` can never silently skip `tests/integration`.
7. **Ruling 7 (Task 1 review):** runner error isolation — discovery failures print an ERROR line and exit 1; per-file load/parse errors become per-file ERROR lines while the run continues; constructor throwables become per-test ERRORs; the 0/1 exit-code contract holds on all paths. Regression tests added in `tests/unit/Framework/RunnerTest.php`.
8. **Ruling 8 (Task 4 dispatch):** the dispatch anchors were miscalculated (743 vs the correct 744 total assertions; "4 production files" vs the correct 3 production files + 1 test file); the plan brief was authoritative and correct, and the implementer's NEEDS_CONTEXT was resolved by correcting the anchors, not the brief.
9. **Ruling 9 (Task 4 review):** the Important finding on the duplicated posting loops (plan-mandated, with load-bearing branch-ordering differences) was scheduled as plan Task 9 (hardening) instead of a mid-milestone hotfix.
10. **Ruling 10 (Task 6 review):** Task 9's non-finite-input guards were extended from the mortgage classes to all engine classes with float inputs.
11. **Ruling 11 (Task 7 review):** extended further to `AcquisitionCostCalculator` (`costRate`) — all five M1 float-input classes covered; `BalanceSheet` is int-only.
12. **Ruling 12 (Task 9 review):** the claim "generate()'s negative-amortisation guard is unreachable via annuity-derived payments" was verified FALSE by measurement — `generate(1, 0.0, 3)`, `generate(2, 0.0, 5)`, `generate(1, 0.05, 336)` and `generate(100, 0.072, 116)` all throw `NegativeAmortizationException` (half-up cent rounding collapses the derived payment to ≤ the rounded interest for tiny principals). The record was corrected in the class docblock and `FINANCIAL_MODEL.md` §10; the guard is documented as reachable and load-bearing, with a characterization test. The original wording was a planning error; the implementer complied faithfully.
13. **Ruling 13 (Task 9 re-review):** the rewording "unrounded payment always exceeds unrounded interest" was verified FALSE as well (probes: `generate(100, 6.0, 100)`, `generate(100000000, 0.72, 1000)`, `generate(90000000, 6.0, 360)` — the denominator rounds to exactly 1.0 and payment == interest). The record was corrected to the verified truth: the computed payment is never less than the computed interest within the documented precision domain, and equality is reachable via (a) tiny-principal cent-rounding collapse and (b) denominator rounding to exactly 1.0 at extreme rate×term (any principal). An equality-regime characterization case was added. Again a planning wording error, not an implementer deviation.
14. **Ruling 14 (cleanup adjudication, confirmed at final whole-branch review):** the ≥2^63-cent int-cast wrap regime was verified to produce PHP warnings plus `TypeError` / wrapped negative payments instead of a clean `InvalidArgumentException` (probes on committed code: `generate(4611686018427387903, 72, 3)` → `NegativeAmortizationException` with wrapped negative payment "Payment -9142465264601665536 does not cover interest 8737931403336114176 in month 2"; `generate(4611686018427387903, 72, 2)` → PHP warnings + `TypeError` from `AmortizationEntry`). The cleanup implementer's broader sweep grid found n ≥ 2 counterexamples that an earlier narrow sweep missed; the documentation (`FINANCIAL_MODEL.md` §10) therefore records measured facts with grid parameters and claims nothing universal in the wrap regime. **Recommendation for M2 (final-review verdict: accept-for-M2):** upper-bound input validation — e.g. principal ≤ 2^53 cents (the documented precision domain) — so out-of-domain inputs fail cleanly with `InvalidArgumentException`. Deferred to M2 because the amounts involved are absurd for real inputs (the documented ~2^53-cent domain already tops out at ≈ EUR 90 trillion; the wrap regime starts at ≥2^63 cents ≈ EUR 92 quadrillion), the regime lies outside the documented domain, and M1 exposes no untrusted input surface yet (no HTTP/DB); in-domain failures are loud, never silent.
15. **Ruling 15 (cleanup adjudication, confirmed at final review):** the ulp-boundary wording "at or below 2^-54" was accepted as more precise than "below 2^-54" — under IEEE round-to-nearest-ties-to-even, p == 2^-54 is the exact midpoint between 1.0 and 1 − 2^-53 and rounds to 1.0 (implementer measurement agreed; final review independently verified `1.0 − 2^-54 === 1.0` and `1.0 − 2^-53 = 0.99999999999999989`).
16. **Ruling 16 (cleanup adjudication, final-review triage):** the bare "SDD artifacts" functional comments (`.gitignore:1` and the plan file's Task 1 `.gitignore` code block, line 79) were left in place; final review triaged ACCEPTED-AS-IS (functional and resolvable in-repo).
