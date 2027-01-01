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
   `Router::add()` accepts an optional `RouteWorkload` (default: non-calculation for
   backward compatibility). `RouteWorkload::nonCalculation()` declares a non-calculation
   route; `RouteWorkload::calculation($extractor)` declares a calculation route with a
   fail-closed `WorkDescriptorExtractor`. The router passes the matched metadata to the
   before-handler hook; unknown paths (404) and wrong methods (405) return before the
   hook and are never classified. Path-based classification (`non_calculation_paths`
   config) is removed.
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
