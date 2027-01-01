# OpenWealth Execution Ledger

- **Historical M1 branch:** `feat/milestone-1-foundation`
- **Pre-Task-8 BASE:** `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6`
- **HEAD before cleanup commit `536c55ea1c91d48a4fb4607544a2bb276e5f8610`:** `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf`
- **Updated:** 2027-01-01T22:39:45.652Z (UTC) for M2 Task 3 slice 3D. Live feature is `e6f0f0e4d524b1350a05aa6bbf30943b49f30218`; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Tasks 1/2/4, Task 8 storage `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`, corrected documentation `d73930b43c5ac3a266bb431271df91b3e9267a68`, and Task 3 slice 3A `e6f0f0e` are accepted/published feature-only only in their reviewed scopes. Slice-19 `f0922026e4babb08bb1d0862d6aa933227174787` remains D1-rejected/PUSH AUTHORIZATION: NO and was not authorised as a tip; accepted descendant `d73930b` makes it reachable ancestry only. Local Task 3 3B/3C/3D candidate `7225c6ac8888f960b72911d90a899071033b460d` and its documentation increment are unaccepted/unpushed; whole Task 3/8/M2 remain unaccepted.

This is the committed project-state ledger required by master design section 15. Unless
stated otherwise, verification evidence below comes from `php bin/test` run in the isolated
worktree. Entries are chronological history: for M2 Task 1, **ADR-0015 and the round-5
entries below are the current contract**. ADR-0014 remains valid for request-scoped CSRF
but its temporal/rollback/online-budget wording is amended by ADR-0015; both supersede
earlier cleanup-only-budget, END-only-COMPLETE and pre-handle-token wording explicitly.
For the M2 Task 8 storage increment, **ADR-0019 as amended by slices 10–20 below is the
historical storage contract**; earlier storage entries are chronological history, and exact
`d3a29b3` acceptance/publication applies only to the storage increment, not whole Task 8/M2.
For current M2 Task 3, **ADR-0020 and the Task 3 entries appended below are the current contract**:
slice 3A `e6f0f0e` is published feature-only on its reviewed local-CLI mapping scope; local 3B/3C
`7225c6ac` and slice 3D evidence/documentation await fresh whole-Task-3 exact-SHA independent review.
No current production route reaches the new 3A catch; real store-driven controllers remain Task 5.

## Milestone 1 tasks

| Task | Status | Commit hash(es) | Verification evidence |
|---|---|---|---|
| 1 — Repository skeleton and self-contained test framework | [x] Done, including reviewed runner fixes | `25a27a054d681bd42912375c5adaf0ebc0a541fa`; plan amendment `30ef8f59ebcad1f8458b369a152e32add45bfc65`; runner fix `b16c1e179a093ee6bc7a4fc83faccdc097ec5f0b` | Initial smoke suite: 1 test/9 assertions. RED runner regressions: 3 errors for the expected missing/error-isolation behaviour; GREEN focused RunnerTest: 3 tests/9 assertions. Final full suite: **4 tests/18 assertions, 0 failures/errors, exit 0**. Deliberate-failure and bad-target checks exited 1 as required. |
| 2 — Engine version, schema version, and half-up rounding | [x] Done | `231295e4308f68d8b22b0f440e99f8e72659a292` | RED before classes: 4 tests/0 assertions/4 expected missing-class errors. GREEN focused: 4 tests/12 assertions. Full suite: **8 tests/30 assertions, 0 failures/errors, exit 0**. |
| 3 — Annuity and zero-interest mortgage calculator | [x] Done | `52e9e108dc09d06d0c8827c794b2934a05149082` | RED before implementation: 3 expected missing-class errors. GREEN focused: 3 tests/9 assertions. Full suite: **11 tests/39 assertions, 0 failures/errors, exit 0**. Fixture A payment verified independently. |
| 4 — Amortisation schedule, reconciliation, residual debt, negative-amortisation detection | [x] Done | Implementation `b9cb2a8c43196bf85cb53ebdd2c03307fd035a94`; later Task 9 plan amendment `30213cad2e55f0473c6dac7b0ed7761a9a8acda0` | RED before implementation: 6 expected missing-class errors. GREEN focused mortgage suite: 9 tests/714 assertions. Full suite: **17 tests/744 assertions, 0 failures/errors, exit 0**. |
| 5 — Investment compounding projector | [x] Done | `ae843bcf0efcfdf5b00833afa99ed7d5b08f114d` | RED before implementation: 8 expected missing-class errors. GREEN focused: 8 tests/17 assertions. Full suite: **25 tests/761 assertions, 0 failures/errors, exit 0**. |
| 6 — Inflation adjustment | [x] Done | Implementation `462babbdc0b42b81923e5711754a87957fe99f3f`; later Task 9 plan amendment `0c40f2d675211861bcb18f85f7d2184ba6868a24` | RED before implementation: 4 expected missing-class errors. GREEN focused: 4 tests/8 assertions. Full suite: **29 tests/769 assertions, 0 failures/errors, exit 0**. |
| 7 — Balance sheet and acquisition-cost calculator | [x] Done | Implementation `8766562835ce73e8dd1550581a88d6a0277c51d7`; later Task 9 plan amendment `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6` | RED observed for both new classes (BalanceSheet: 1 failure/2 errors; acquisition: 4 expected missing-class errors). GREEN focused: BalanceSheet 3 tests/5 assertions; acquisition 4 tests/11 assertions. Full suite: **36 tests/785 assertions, 0 failures/errors, exit 0**. |
| 8 — Independent fixtures, model documentation, and project state | [x] Done at task level; documentation review fixes applied | `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45`; doc review fix `cccd203687b4f5dc2d9556c60233925eef6b74ee` | Baseline: **36 tests/785 assertions, exit 0**. Focused ReferenceFixtureTest: **1 test/14 assertions, 0 failures/errors, exit 0** (characterization of existing engine behaviour; immediate PASS expected). Independent Python derivation: **35/35 stored fields matched**, plus zero-return identity 1600000. Post-fixture full suite: **37 tests/799 assertions, 0 failures/errors, exit 0**. At the doc-fix commit `cccd203`: **37 tests/799 assertions, exit 0** (re-verified by read-only `git archive` extraction in the cleanup pass). |
| 9 — Amortisation engine hardening (non-finite guards, early-payoff coverage, posting-loop decision, limitations) | [x] Done, review-clean after fix rounds 1–2 (review rulings 12–13, recorded in `docs/architecture-decisions.md`, "Review rulings log") | `d4dfe0c06be9afe3749b3a07a44adae1ee8ed3bf` (hardening); `4d0ab07b6636cf66167200c22e91ec1d2909ec63` (ruling-12 correction + reachability characterization test); `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf` (ruling-13 two-mechanism wording + underflow characterization case) | Baseline (pre-task): **37 tests/799 assertions, exit 0**. At `d4dfe0c`: **43 tests/848 assertions, 0 failures/errors, exit 0**. At `4d0ab07`: **44 tests/850 assertions, exit 0**. At `8cd6e3d`: **44 tests/851 assertions, 0 failures/errors, exit 0** (per-commit totals re-verified by read-only `git archive` extraction in the cleanup pass). R3 decision: retain and document the duplicated posting loops; all pre-existing tests unmodified. |

Task 8 commit `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45` has parent
`a716ac3ab640744b4f74cbbcf594e4d2fa27aee6` and this verified trailer:

```text
Generated by Mistral Vibe.
Co-Authored-By: Mistral Vibe <vibe@mistral.ai>
```

## Project-state cleanup pass (`536c55ea1c91d48a4fb4607544a2bb276e5f8610`)

One docs/comments-only commit on top of `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf`:
adds the in-repo "Review rulings log" to `docs/architecture-decisions.md`, repoints
unresolvable ruling references in the plan document and code comments to that log,
updates this ledger and `docs/project-status.md`, and applies five documentation
precision fixes in `FINANCIAL_MODEL.md` §10, the `AmortizationScheduleGenerator` class
docblock, and one test comment. No engine behavior change; no existing test method
modified. Full suite re-verified after the edits: **Tests: 44, Assertions: 851,
Failures: 0, Errors: 0, exit 0**.

## Planning and audit follow-up (2027-01-01)

| Item | Evidence | Remaining work |
|---|---|---|
| M1 baseline | `0d371d5` is part of main | Scope reconciliation under D-M2.1 |
| F1–F5 | Local 0.1.1 candidate `0254513` | Separate integration decision and P01 verification |
| M2–M9 plans | `f678997` and `1444141` | Apply each decision gate before execution |
| P01–P13 | [Roadmap audit mapping](superpowers/plans/2026-12-31-milestones-2-9-master-plan.md) | Collect actual implementation evidence per task |

No plan or historical test result substitutes for verification of the integrated engine.

## P01 — engine 0.1.1 integration and runner evidence (2026-12-31 UTC)

### Authority and scope

- **Base:** reviewed `origin/main` `c739290b6581ea63e91bf56bd0f9c15c3deb8aa9`.
- **Owner evidence:** the product-owner message received at controller time
  `2026-12-31T23:25:24Z` states: “review of all plans are done and pushed upstream.
  you can now implement now all plans and push it upstream into main in a hands-off
  session so I can go to bed and can review your work tomorrow.”
- **Ruling:** that message is separate authorisation for P01 integration and for pushing
  verified authorised increments to `origin/main`. Cost if wrong: remediation reaches
  shared main earlier than intended; the history remains reviewable and reversible.
- **Merge:** `42be3af0aadcb173ba434753c9b90b494a496af7`, parents `c739290` and `0254513`.
- **Follow-up:** `602fc60e8bd9dff8a9fdd8f1c0a18e2ad0d811fa` adds the isolated FAIL-path
  meta-test; `13eeb3ac2bd45ae2a02663e3cdd8b9548476dd28` guards its setup cleanup.
- **M2 remains gated:** D-M2.1–D-M2.5 and the short-lived private-session exception
  require row-specific owner confirmation before M2 Task 1. P01 does not confirm them.

### Verification evidence

| SHA / check | Observed result |
|---|---|
| Reviewed base `c739290` — `php bin/test` | 44 tests, 851 assertions, 0 failures/errors, exit 0 |
| Merge `42be3af` — `php bin/test` | 55 tests, 929 assertions, 0 failures/errors, exit 0 |
| Merge `42be3af` — `/usr/bin/python3 tests/fixtures/verify_annuity.py` | Exit 0; nine 80-digit decimal schedules and 1,359 postings matched |
| Merge `42be3af` — `php bin/test tests/fixtures` | `ERROR No executable tests discovered`; 0 tests/0 assertions/1 error; exit 1 |
| Merge `42be3af` — `php bin/test tests/fixtures --allow-empty` | 0 tests/0 assertions/0 errors; explicit empty run exit 0 |
| Candidate `13eeb3a` — `php bin/test` | 56 tests, 934 assertions, 0 failures/errors, exit 0; no warnings observed |
| Candidate `13eeb3a` — `verify_annuity.py` and both empty-target commands | Same nine schedules/1,359 postings; empty target exit 1; explicit opt-in exit 0 |
| Candidate `13eeb3a` — controller focused `php bin/test tests/unit/Framework/RunnerTest.php` | 6 tests, 39 assertions, exit 0; temporary fixture directory absent afterward; clean tree |

Count reconciliation: reviewed base 44/851 → merge 55/929 (+11 tests/+78 assertions)
from the remediated runner, monetary-safety, and mortgage regressions; merge 55/929 →
candidate 56/934 (+1 test/+5 assertions) from the isolated meta-test and its five outer
assertions. No unexpected omission or warning was observed.

The inner FAIL-path fixture independently produced `FAIL` for the deliberate assertion,
`PASS` for its sibling, exact `Tests: 2, Assertions: 2, Failures: 1, Errors: 0`, and exit 1.
It is immediate-pass characterization of existing Runner behavior, not claimed RED→GREEN.
The implementer supplied reverted mutation and real-binary sensitivity evidence; the
controller independently reproduced the focused result and cleanup at `602fc60` and `13eeb3a`.

### Review and rulings preserved for hand-off

- Independent task review at `602fc60` found an Important setup-cleanup gap. Fix round
  1/5 at `13eeb3a` pre-registers one guarded cleanup closure and encloses all setup in
  `try/finally`; scoped re-review returned **ADDRESSED** with no new Critical/Important
  breakage. Task quality is clean after that round.
- **Deferred Minor:** the exact inner summary assertion is not line-anchored. The whole-
  branch reviewer must triage it before publication; it is not silently discarded.
- **Conflict ruling:** preserve the reviewed P01–P13 roadmap/status/matrix as the base
  and add remediation evidence separately. Cost if wrong: newer audit gates or older
  remediation evidence could be lost; the merge diff makes the resolution reviewable.
- **Money-contract ruling:** `MonetaryMath::post` validates and delegates to canonical
  `Rounding::halfUpToCents`; `MonetaryMath::add` checks additions; envelope ±(2^53−1).
- **Runner-scope ruling:** no global assertion-count floor was added in the meta-test
  slice; counts are inspected in this evidence. Cost if wrong: a separate hardening
  task may still be needed for zero-assertion tests.
- **Platform limitation:** `agents.spawn` exposes no model parameter, so the skill's
  model-tier selection/escalation cannot be represented through this harness. Fresh
  generic implementers and read-only `explore` reviewers were used instead.
- **Time-qualified gate:** at this evidence commit, whole-branch review and authorised
  publication are next. Later git history records their outcome; this paragraph is not
  a claim that those gates have already passed.
- **External gates:** M9 independent external reviews and ALL-INKL hosting evidence are
  not supplied by this local P01 work and remain explicitly unverified/blocked.

## M2 entry gate and pre-flight (2026-12-31T23:47:28.988Z UTC)

- **Base and baseline:** `5109e60f3161a3ef1ad8be0257e1894a54e048df` on branch
  `feat/milestone-2-initial-usable-application`; `php bin/test` passed **56 tests/934
  assertions, 0 failures/errors, exit 0**. P01 engine 0.1.1 is integrated on this base.
- **Owner evidence:** structured answers at `2026-12-31T23:47:28.988Z` confirmed
  D-M2.1 integrated M2 simulation; D-M2.2 month-end recurring flows, financially
  relevant event dates and dated source/destination transfers; D-M2.3 Quick+Expert in
  M2 and Guided in M7; D-M2.4 the bounded short-lived private PHP-session exception;
  and D-M2.5 actual closing debt, maturity/actual-payoff adjustment, explicit early
  payoff and visible infeasible gaps. ADR-0008 records the exact session boundary.
- **Publication authority:** the owner’s all-reviewed-plans implementation/push message
  applies to verified M2 increments after their own independent reviews. No increment
  is pushed merely because a task or checkbox exists.
- **Dependency ruling:** execute `1 → 2 → 4 → 8 → 3 → 5 → 6 → 7 → 9`; the explicit
  dependency graph overrides numeric order while task IDs remain stable.
- **File/interface ruling:** checkbox-added classes (`SessionConfig`,
  `SessionMiddleware`, `WorkloadLimitMiddleware`, `MortgageCapacity`, `Transfer`,
  `PortfolioFlow`, `TaxFlow`, and simulation fixtures) are authoritative alongside the
  initial file bullets. Each dispatch brief must name concrete files, interfaces,
  test methods, and expected outcomes before production code.
- **Slice ruling:** T5 runs EventProcessor → PortfolioFlow → TaxFlow → SurplusAllocator
  → MonthlySimulation with independent Decimal derivations first; T4 and T7 split into
  their listed behavior/module slices with one focused target per invocation.
- **Spec honesty:** the master design remains draft. M2 owner confirmation is not
  represented as master-design approval. M3+ decisions and M9 external review/hosting
  evidence remain separate gates.
- **Deferred Minor:** P01’s inner-summary line-anchoring observation remains deferred
  for final-review triage; unrelated runner code is not changed without an M2 requirement.
- **Next task:** Task 1 HTTP/session/security kernel, then Task 2 i18n. No M2 production
  task is marked complete by this gate commit.

## Standing hands-off rule (2026-12-31T23:49:47.596Z UTC)

- **Owner instruction:** “do not ask again, go allways with your recommanded option”.
- **Ruling:** do not ask further gate questions. At each remaining decision point choose
  the reviewed plan's recommended/first-recommended option, record the ruling and evidence
  in the ADR and this ledger before dependent work, and continue hands-off. ADR-0009 is
  the persistent record for compaction and hand-off.
- **Limits:** existing authorisation covers only verified, reviewed increments pushed to
  `origin/main`. Stop rather than guess for irreversible/destructive actions outside that
  scope, new security-sensitive actions not covered by a reviewed recommendation, or a
  plan defect where every path is a guess. External reviews, official-source verification,
  and ALL-INKL access remain blockers rather than inferred evidence.
- **Task 1 translation ruling:** Task 1 may create the minimal `Translator` and de/en
  dictionaries required by its own route/error text; Task 2 extends them instead of
  duplicating the API. Cost if wrong: the early translator contract may need refactoring.
- **Task 1 technical defaults:** the addendum records configurable session, request,
  workload, throttle, and storage defaults because the plan requires numeric limits but
  supplies no values. These are reversible technical abuse-prevention defaults, not
  financial-policy claims; boundary tests and later configuration changes remain required.

## M2 Task 1 fix round 1 (2027-01-01, FIX_BASE 5557240c326c88287d0a69469e5a09a48f18165e)

- Independent review round 1 returned **Needs fixes** (2 Critical, 9 Important, 3 Minor);
  verbatim report `task-1-review-round-1.md`. Fix round dispatched to the original
  implementer with the standing no-ask rule; no push/merge authorized.
- **Payload-contract ruling (Important 9):** under the standing owner instruction
  "do not ask again, go allways with your recommanded option", the reviewer's
  first/recommended option was chosen: a **route-specific, fail-closed descriptor
  contract** (ADR-0010) instead of owner acceptance of pass-through. Calculation routes
  (non-safe methods on paths not declared in `workload.non_calculation_paths`, committed
  default `['/logout']`) must present the `scenarios` descriptor contract; unknown,
  missing or nested calculation-shaped keys are rejected 422. GET/home and logout stay
  coherent; `_csrf` remains an allowed top-level key. Evidence: updated
  `WorkloadLimitTest` (pass-through pin replaced; direct unknown/nested/missing-scenario
  tests) and mutation check J.
- **HMAC-key ruling (Important 3):** reviewer-recommended fail-closed behavior adopted:
  production requires an explicit override (at the time: >= 32 chars, known-public keys
  refused); only explicit `app.environment === 'development'` may use the clearly labeled
  `DEV_WORKLOAD_HASH_KEY`. The committed public fallback key was removed from
  `config/app.php`. — **Wording corrected in fix round 3:** this round-1 description
  predates ADR-0012; the binding contract is now the 64-lowercase-hex CSPRNG encoding
  (format/length validation, NOT entropy measurement — see ADR-0012 and its fix-round-3
  amendment).
- **Error-rendering ruling (Important 8):** external equivalent de/en rendering chosen
  over a machine-only contract amendment; technical codes remain stable.
- **Minor findings:** all three fixed with explicit declaration and tests (Minor 1 session
  state discard + inclusive expiry boundary; Minor 2 HTTPS redirect query preservation;
  Minor 3 report wording correction + default pinning) — none silently deferred.
- Fix commits (each with the required Mistral Vibe trailer, focused RED/GREEN evidence and
  full-suite verification): session boundary `709d7489193158cc50ff3aab78efd6667c1aee4b`;
  bounded reads/in-stage JSON decode/error boundaries/list-atomic config
  `3d3451877d4c33a4efed763c0747bc4abbdb6c0d`; hash key/storage/corruption fail-closed
  `dbb096026e6871d306893a9374b6e09cf46b73b8`; payload contract + this ruling record
  (this commit). Full report: `task-1-fix-round-1-report.md` in the SDD workspace.

## M2 Task 1 fix round 2 (2027-01-01, FIX_BASE fbecf481cb2eaa1e925f9ef660cb8f2be2196441)

- Independent re-review round 2: **no Critical open, 7 Important open** — verbatim report
  `task-1-review-round-2.md`, controller probes `task-1-controller-probes-round-2.md`.
  Root cause ruled architectural: counter consumption, calculation validation, early
  rejection and route classification were coupled in one middleware sequence.
- **Admission/routing ruling (Important 1 + 6):** under the standing no-ask instruction,
  the reviewer's root-cause architecture adopted and recorded as **ADR-0011** (supersedes
  ADR-0010): every-request counter admission before ANY rejection (exactly one consume,
  no double counting; repeated early rejections → 429 + Retry-After; capacity 503; zero
  controller calls); route classification only via explicit MATCHED-ROUTE metadata
  (`RouteWorkload` + `WorkDescriptorExtractor`); routing 404/405 before validation; safe
  methods not exempt when metadata declares calculation; Task 1 defines only the
  integration boundary — Tasks 4/8 must supply and test the canonical extractor on every
  calculation method. Path-based `non_calculation_paths` classification removed.
- Slice R2-1 commit (architecture core): new `RouteWorkload`, `WorkDescriptorExtractor`,
  `WorkloadDescriptorValidator`; `WorkloadLimitMiddleware` reduced to admission;
  `Router` metadata + hook signature; `Kernel` pipeline reorder; `_translator` config key
  replaced by optional constructor dependencies (Minor 4). RED evidence: undefined
  metadata classes, 422-instead-of-404/405, repeated rejections never reaching 429,
  missing counter consumption. GREEN: RouterTest 5/40, WorkloadLimitTest 12/377,
  FrontControllerPipelineTest 11/229; full suite 133 tests/2077 assertions exit 0.
  Mutations L (admission bypassed) and M (validator removed) killed and restored.
- Remaining round-2 slices: session ini_set read-back + cleanup cap charging (Important
  2/3 + Minors 2/3), counter store bounded enumeration + fail-closed adverse paths
  (Important 4), last-resort error headers (Important 5), HMAC CSPRNG encoding contract
  (Important 7 + ADR-0012), remaining minors (body-read failure, malformed local.php,
  subprocess stderr evidence, deferred legacy-constructor note).
- Slice R2-2 committed (3 commits: 265a19f, 4763dff, f258aec): SessionConfig
  applyIniSetting() checks every ini_set() result AND reads the effective value back
  (fail closed before session_start; host-locked-setting branch exercised via the
  early-output probe, mismatch branch documented as not triggerable on PHP 8.6.1 CLI);
  cleanup charges EVERY traversed non-dot entry against the total cap BEFORE filtering
  (incl. non-session files/dirs and the own file), removed increments only after a
  successful unlink with explicit delete_failures telemetry; impossible future session
  timestamps are discarded and regenerated. RED/GREEN per target; mutations A-D, E, F, G
  killed and restored. Suite 137/2118 exit 0.
- Slice R2-3 committed (39cb1bc): WorkloadCounterStore bounded STREAMING enumeration
  (DirectoryIterator, no scandir) with a hard total-work cap of maxClientBuckets*4+16
  charged per traversed non-dot entry before filtering; enumeration failure, cap excess,
  listed-but-unreadable entries and failed expired-bucket unlinks all fail closed
  (503/error) — never a fresh budget; future-relative or misaligned stored windows
  (client and global independently) fail closed with evidence preserved; normal forward
  expiry preserved. Controller probes (scandir failure at 0300, clock rollback) turned
  into RED/GREEN regressions. Mutations H, I, J, K, L, M killed and restored (J/K needed
  isolating scenarios). Suite 141/2170 exit 0.
- Slice R2-4 committed (9087d33): last-resort safeErrorResponse() fallback now carries
  the COMPLETE fixed mandatory header set (CSP, Referrer-Policy, nosniff, X-Frame-Options
  DENY, no-store, HSTS on secure requests) via SecurityHeadersMiddleware constants — no
  config/dictionary/template required. Nonexistent-root probe extended into
  testLastResortFallbackCarriesTheCompleteMandatoryHeaderSet (secure + insecure).
  Mutation (CSP removed) killed and restored. Suite 142/2188 exit 0.
- Slice R2-5 committed (HMAC CSPRNG encoding contract, ADR-0012): WorkloadHashKey single
  source of truth (64 lowercase hex = 32 bytes from random_bytes(32)); zero-dependency
  bin/generate-workload-key; resolveWorkloadHashKey + WorkloadLimitMiddleware enforce the
  contract; missing/malformed/known-public fail closed; explicit development alone may use
  the labeled key; malformed development overrides throw. EXPLICIT RULING: format
  validation is NOT entropy verification — entropy cannot be proven from the encoded
  string; operators must use the CSPRNG generator. Controller's 32-char repeated-a probe
  rejected by the contract. New WorkloadHashKeyTest; BootstrapTest/WorkloadLimitTest
  adverse cases; recorded contract corrections (test keys updated to 64-hex). Mutations
  N, O, P killed and restored. Suite 146/2223 exit 0.
- Remaining round-2 slices: R2-6 remaining minors (body-read failure -> contained 500,
  malformed non-array config/local.php throws, subprocess stderr empty/classified on
  success across all harness runners, deferred legacy 5-arg counter constructor note with
  reason) + R2-7 final docs and report task-1-fix-round-2-report.md.
- Slice R2-6 committed (remaining minors): readBounded() runs the bounded read
  inside a scoped error handler so any read-time I/O fault throws RuntimeException
  (probed: PHP 8.6.1/macOS surfaces read faults as notice + empty string, never
  false) instead of silently becoming a valid empty body; readRawBody() throws on
  php://input open failure (CLI-not-triggerable, documented); config() throws on a
  non-array config/local.php instead of silently ignoring it; all four subprocess
  runners (pipeline, session, workload, csrf) now REQUIRE empty stderr on success
  (ini probe classifies its expected header-warning lines) — the zero-warning claim
  is continuously evidenced. Minor 5 (legacy 5-argument counter constructor without
  public root) DEFERRED with recorded reason: the addendum pins that compatibility
  contract and the composition root always supplies the public root; the pinning
  test carries the deferral note. Mutations Q (read errors ignored) and R (local.php
  silent ignore) killed and restored. Suite 148/2353 exit 0.
- Minor disposition summary (re-review round 2): Minor 1 body-read -> FIXED (R2-6);
  Minor 2 cleanup removed-count -> FIXED (R2-2b); Minor 3 future timestamps ->
  FIXED (R2-2c); Minor 4 _translator key -> FIXED (R2-1, optional constructor
  params); Minor 5 legacy constructor -> DEFERRED with reason (above); Minor 6
  malformed local.php -> FIXED (R2-6); Minor 7 subprocess stderr -> FIXED (R2-6,
  plus the R2-2a ini probe runner).
- Slice R3-1 committed (Risk B, re-review round 3 Important 2): omitted route metadata
  now defaults to RouteWorkload::unclassified() (distinct fail-closed state); the
  production WorkloadDescriptorValidator rejects unclassified with 422
  workload.unclassified_route on every method before CSRF/controller with zero
  controller calls (de/en entries added). Legacy direct Router dispatch without the
  production hook remains compatible (pinned). ADR-0011 amended. RED: undefined
  isUnclassified/unclassified, pipeline 200 on unclassified route. GREEN: RouterTest
  6/49, WorkloadLimitTest 16/447, pipeline 13/308; suite 150/2390 exit 0. Mutations S
  (default reverted) and T (validator branch removed) killed and restored.
- Slice R3-2 committed (re-review round 3 minors): malformed/wrong-typed/empty/
  missing-key config/secrets.php now throws RuntimeException instead of becoming
  null and silently selecting the labeled development key (BootstrapTest
  testMalformedSecretsFileThrowsInsteadOfSilentlySelectingDevelopmentKey);
  direct WorkloadLimitMiddleware construction refuses the labeled development
  key unless app.environment is explicitly 'development' (absent app section
  defaults to production); WorkloadCounterStore refuses max_client_buckets
  values whose work-cap multiplication (maxClientBuckets*4+16) would overflow
  (boundary test: largest safe accepted, +1 and PHP_INT_MAX refused);
  SessionMiddleware checks session_regenerate_id(true) and throws on false
  (harness output_before_handle trigger + result_file output path; classified
  stderr). Wording corrections: RequestLimitMiddleware "rest of the pipeline"
  claim replaced with the exact order statement; "high-entropy" wording removed
  from harness/test comments (ADR-0012 format-not-entropy ruling). Mutations U,
  V, W, X killed and restored. Suite 153/2414 exit 0.

## M2 Task 1 fix round 3 (2027-01-01, FIX_BASE 65a27cd0b9e836d5937a83839ab09a64ae3ac296)

- Independent re-review round 3: **no Critical open, 3 Important open, 5 Minor** —
  verbatim report `task-1-review-round-3.md`, reviewer clarification
  `task-1-review-round-3-clarification.md` (explicitly RE-SCOPES the cleanup
  prescription: persistent cursor/charged-seek and rotation/sharding withdrawn as not
  portable; explicit SATURATED + operator-invoked recovery adopted instead), controller
  probes `task-1-controller-probes-round-3.md`. Slices R3-1 (Risk B unclassified
  metadata) and R3-2 (round-3 minors) are recorded at the end of the round-2 section
  above; commits 072b536a2d7cfe59bd530f6e34e9ab440ee1777c and
  32cf3f903434ede2927e43f91b5ea10370c0045a.
- **Slice R3-3 committed** (8eaaa9b1cc66e884e60bd1274ef3b4d552fa30e9 — Important 3,
  clarified contract): new `SessionCleanup` — one explicit operation budget C
  (cleanup_batch × 16, checked multiplication; overflow refused at configuration
  validation), every iterator/stat/open/lock/unlink operation charged BEFORE it begins,
  release operations pre-reserved at open/lock (refunded on failure), COMPLETE only
  after the charged final unsuccessful read proves END and the deletion cap never bound,
  otherwise explicit SATURATED with truthful telemetry; iterator faults throw (fail
  closed), never zeroed success stats. Cleanup moved out of `SessionMiddleware` into the
  pre-session stage (harness 'cleanup' action). RED: 7 failures + 1 error (missing
  class/SATURATED semantics). GREEN: SessionBoundaryTest 18/392; suite 156/2523 exit 0.
  Mutations A (rewind charge removed), B (deletion-cap check removed), C (iterator fault
  returned success-looking COMPLETE), D (pre-filter stat charge removed) killed and
  restored. Test-design correction recorded: APFS readdir order is hash-based, so the
  starvation test asserts order-independent truthful telemetry instead of creation-order
  prefix assumptions.
- **Slice R3-4 committed** (e1071cceb86bf1845728f5af36cbc5b23070845f — Risk A): pipeline
  reordered per ADR-0013 — every-request admission is now OUTERMOST (before ANY session
  side effect); new `SessionBoundaryMiddleware` (bounded pre-session cleanup under the
  bounded nonblocking same-store coordination lock, then session_start, then session
  expiry); composition only validates (`validateStorage()`), `session_start()` no longer
  runs at composition time. Post-429 and saturation requests create NO session file and
  perform NO cleanup; saturation/unacquirable lock → contained localized 503
  `session.cleanup_saturated` (de/en) with mandatory headers before session_start.
  `run()` docblock now states the exact order and no longer claims request-limit
  rejections reach routing. TranslatorTest also pins `workload.unclassified_route`
  (coverage gap since R3-1). RED: 4 new pipeline tests failed for the intended reasons
  (missing lock, no saturation 503, silent capped cleanup returning 200). GREEN:
  pipeline 17/413; suite 160/2634 exit 0. Mutations E (admission/session order swap —
  post-429 session start detected), F (saturation ignored), G (lock ignored), I (lock
  mode 0644) killed and restored.
- **Slice R3-5 committed** (070289d356efda093d94c1a1c6d8ae534c92fc56 — recovery CLI):
  `bin/cleanup-sessions --max-work=B [--project-root=PATH]` — one bounded pass with the
  SAME validation/accounting/lock as online cleanup (lock logic extracted into shared
  `SessionCleanupLock`, used by both consumers). No cursor/seek/second store/planning
  copies/scheduler/hosting claim. **Historical R3-5 wording, superseded by ADR-0014:**
  exit 0 COMPLETE only after proven END (deletion cap
  unbounded so B is the only bound); exit 3 SATURATED (increase B and rerun — finite
  eventual recovery); exit 2 invalid invocation; exit 4 configuration error; exit 5 io
  error (implemented fail-closed, honestly labeled not deterministically triggerable on
  this host). Stable machine-readable JSON without paths/session IDs/financial data;
  exception messages never printed. GREEN: CleanupCliTest 4/82; suite 164/2716 exit 0.
  Mutations J (CLI saturation treated as success) and K (shared lock weakened — killed
  in BOTH the CLI and pipeline consumers) killed and restored. Live CLI evidence recorded
  in task-1-fix-round-3-report.md.
- **Slice R3-6 (this entry + ADR-0013)**: new ADR-0013 (admission before all session
  side effects; exact pipeline order; operation-budget C with COMPLETE/SATURATED
  semantics; coordination lock contract and threat-model limits; operator-invoked
  recovery with no automatic eventual-cleanup/scheduler/hosting/production-readiness
  claim; why-not-cursor rationale); ADR-0011 amended (unclassified default already
  recorded; stale "default: non-calculation" decision text corrected; Risk A pipeline
  amendment pointer); ADR-0012 amended (direct-construction dev-key refusal + secrets.php
  strictness); stale code docblocks corrected (bootstrap composition-root order,
  safeErrorResponse scope, SessionConfig cleanup references); round-1 ledger "high-
  entropy" wording corrected with a superseded-by-ADR-0012 note.
- **Minor dispositions (re-review round 3):** Minor 1 stale pipeline/"rest of
  pipeline"/"high-entropy" wording — FIXED (R3-2 + R3-4 + R3-6 sweeps; run() docblock now
  states the exact order); Minor 2 non-uniform HMAC enforcement (direct construction +
  secrets.php) — FIXED (R3-2); Minor 3 unchecked work-cap arithmetic — FIXED (R3-2
  counter store + R3-3 SessionConfig cleanup_batch bound, boundary tests); Minor 4
  session adverse-return paths (regenerate_id check + iterator-fault success-lookalike) —
  FIXED (R3-2 + R3-3); Minor 5 legacy optional publicRoot counter constructor —
  DEFERRED with the recorded reason (addendum-pinned compatibility contract; composition
  root always supplies the root; pinning test carries the note) — unchanged from round 2.
- **Deferred/host-limited (honest labeling):** CLI io_error exit 5 and the host-locked
  ini read-back mismatch branch are implemented fail-closed but not deterministically
  triggerable on PHP 8.6.1 CLI/macOS; PHP 8.3 runtime, real-SAPI behavior, Apache,
  cross-user/ACL, deployed php.ini locks and hosting properties remain UNVERIFIED.
- **Slice R3-7 committed** (`7d49b45362b46954d0493b946521ddf77646532e` — final round-3
  HEAD, correcting the stale R3-6 `ed7a49e804a884bf5dfa802d04632540f0f7069b` label):
  the historical round-3 locked-entry cost table was corrected to 8 with refund and
  pinned at C=16 SATURATED/C=17 COMPLETE by
  `SessionBoundaryTest::testCleanupLockedEntryAccountingIsExact`. Mutation L killed and
  restored. **Round-3 final suite: 165 tests/2735 assertions, exit 0**, warning scan 0;
  the controller independently reproduced 165/2735 and all seven trailers. These are
  historical R3-7 costs; round-4 cache-clear accounting below amends current boundaries.
- **Slice R4-1 committed (historical; post-start rollback wording superseded by ADR-0015)** (`dd4f5d4fe29ddeb2b6871e6f874e65a20be39936` — Risk A and
  release Minor): failed required stat/filemtime/open/unlink/unlock/close can no longer
  produce COMPLETE, online 200/successful session admission or CLI exit 0. Pre-start
  failures map to SATURATED/io_* → contained localized 503 before apply/start and CLI
  exit 3; expected fresh/foreign/locked/active preservation remains distinct. Portable
  operation-boundary faults replace any cross-platform uchg requirement. Coordination
  and per-file release returns are checked. Post-start coordination-release failure
  returns 503 and attempts destroy/close rollback; injected-fault tests verify no active
  session/file remains, while simultaneous native rollback failure is unverified and
  no pre-start claim is made. RED: SessionBoundary 20/409 (2F), pipeline 19/421 (2F), CLI
  6/87 (2F). GREEN: 20/437, 19/521, 6/132; full 170/2919 exit 0, stderr/adverse scan 0.
- **Slice R4-2 committed (historical; fixed 121 superseded by ADR-0015 fixed 166)** (`77abf4e1526510e691f8073d5c129eee0485d7ca` — Risk C): ONE
  `SessionOperationBudget` cost table now covers post-admission validation,
  coordination/attempts/sleeps/releases, cleanup/cache/stat operations, apply/ini
  read-back, conservative start reserve and releases online and in CLI. Online fixed
  cost 121 (validation 11 + coordination 6 + apply/start 104); CLI fixed 17 (no apply/
  start). Default online C = 121 + cleanup_batch×16; optional operation_budget selects
  the same C. Apply/start and release reserves precede side effects. Initial RED:
  SessionBoundary 20/433 (1 intended interface error), pipeline 20/524 (1F), CLI 7/137
  (1F); added cache-charge RED 20/419 (2F). GREEN: SessionBoundary 20/442, pipeline
  20/611, CLI 7/187; full 172/3069 exit 0. Online 120/121/132/133/134 and CLI
  10/16/28/29/30 prove reserve, final-read and exact C−1/C/C+1 boundaries with truthful
  remaining_work and no partial ini/session on pre-start saturation. Native start uses
  a documented conservative 64-unit reserve, not universal hardware measurement.
- **Slice R4-3 committed** (`c2e5b3cc754a77deb29157bedca294e1ea1a5fa9` — native stat
  adverse path): checked stat mode replaces ambiguous isFile handling at the same
  one-unit stat cost. RED in each target because injected stat failure still produced
  COMPLETE/200/exit 0: SessionBoundary 20/421 (1F), pipeline 20/554 (1F), CLI 7/158
  (1F). GREEN: 20/448, 20/623, 7/193; full 172/3093 exit 0, stderr/adverse scan 0.
- **Slice R4-4 committed** (`2981dda2cc27392bc681317b7496b709faa8d99b` — Risk B):
  ADR-0014 expressly amends the old pre-handle createKernel()->csrfToken expectation.
  One shared CsrfTokenProvider is injected into routes/controllers, middleware, boundary
  and kernel; scope begins only after admission/session startup/expiry and exits in
  finally. Pre/post-handle issuance fails closed without side effects; createKernel and
  CsrfMiddleware::token never start a session. The manual-session CSRF harness and token
  output hooks were replaced by full-pipeline workflows with local-only tokens and a
  disclosure guard. RED: CSRF 4/28 (3F), pipeline 20/542 (2F). GREEN: CSRF 4/102,
  pipeline 20/621; full **173 tests/3128 assertions, exit 0**, stderr/adverse scan 0.
  Tests prove admitted in-controller issuance/binding, valid header/body POSTs,
  cross-session rejection, logout/reuse, localization and pre/post-handle characterization.
- **Round-4 documentation (this entry + ADR-0014):** ADR-0011/0013 and the task addendum
  now record the explicit token/budget/COMPLETE amendments; ADR-0012 was reviewed and
  needs no HMAC change. The R3 report's final SHA is corrected to 7d49b453 and its old
  contract statements are labeled historical. **Round-4 Minor 1 release returns:**
  FIXED in R4-1/R4-3. **Round-4 Minor 2 stale evidence:** FIXED by the R3-7 entry above
  and the R3 report correction. **Original Minor 5 optional publicRoot:** EXPLICITLY
  DEFERRED — the addendum-pinned five-argument legacy constructor remains compatible;
  the composition root always supplies the public root, so only direct legacy consumers
  are exposed and changing that signature is outside the reviewed Task 1 rulings.
- **Round-4 unverified/excluded:** PHP 8.3 runtime, real SAPI, Apache, host ini locks,
  cross-user/ACL, trusted proxies, deployed HMAC entropy, Task 4/8 canonical extractors,
  arbitrary external mutation, universal hardware-level native-I/O measurement and
  remote/disk-exhaustion exploitability. No automatic recovery, scheduler, hosting or
  production-readiness claim. Task 2 remains blocked pending controller verification
  and fresh independent re-review; no push, merge or subagents.

## Task 1 fix round 5 (FINAL allowed fix round; FIX_BASE b5e94738957308a86eda2ec8a7d6d0c74678adff)

- **Authority/design:** round-5 review found no Critical, one Important (R5-1) and Minor
  residuals. Under the standing owner instruction "do not ask again, go allways with your
  recommanded option", ADR-0015 expressly adopts the reviewer's FINAL RECOMMENDATION:
  amend the temporal contract and RETAIN serialization with preservation-aware rollback.
  No P1/P2 recheck and no release-before-start shortcut. The verbatim amendment, phase
  taxonomy, classification rules, cost table, Minor dispositions and unverified gates are
  in `docs/architecture-decisions.md` ADR-0015; the SDD `task-1-addendum.md` carries the
  same binding amendment and labels round-4 temporal/budget wording historical.
- **R5-1 code:** presented identity is captured before mutation and actual post-start
  ID/dev/inode/hash/cookie/original data before release/expiry. RESUMED/UNCERTAIN use
  checked `session_abort()` without destroy/unlink/cookie/regeneration; PRESERVED requires
  re-verified identity/hash and UNCERTAIN remains UNKNOWN. PROVEN NEW waits for a valid
  single-attempt rollback lock and identity proof BEFORE cookie/file mutation, then checks
  newly issued cookie expiry, unlink, absence and release. Missing lock/identity forbids
  unlink. Simultaneous faults report FAILED/UNKNOWN without final-state claims; automatic
  shutdown and unconditional destruction are not success mechanisms.
- **Commit `14e530f9ec6c0464bb31d3a4929018e4fc454ac1`:** pre-side-effect identity/native-
  rollback/rollback-lock reserves and native start spy. Online fixed 166, default C 1766;
  CLI fixed 17 unchanged. RED SessionBoundary 20/440 (1F), pipeline 20/548 (1F at C=148)
  → GREEN 20/448, 20/678; full 173/3185 exit 0. Exact online 148/149/160/166/177/178/179
  boundaries pass, including C−1/C/C+1 = 177/178/179 and zero pre-start native starts.
- **Commit `9e3e9d84a054d0bd2066cc3ee75a51bc2ec5fb64`:** classification-aware rollback and
  post-start taxonomy. RED SessionRollback 8/102 (8F), pipeline 20/658 (1F) → GREEN 8/303,
  20/690; full 181/3500 exit 0. Actual native files prove resumed ID/dev/inode/hash/marker
  preservation and clear-fault reuse, UNCERTAIN→UNKNOWN, PROVEN NEW control-file safety,
  and simultaneous abort/unlink/lock-close FAILED/UNKNOWN matching observable reality.
- **Commit `042f8c1aa40e6a245829205afa383729dca9fde1`:** exact pre-start validation/
  cleanup/lock telemetry, expiry rollback, exceptional flock containment and ONE checked
  initial-release path (only budget refunds remain in `finally`). RED SessionRollback
  20/435 (12F), then 21/477 (12F including exceptional flock), pipeline 20/567 (1F) →
  GREEN 21/614, 20/704; SessionBoundary 20/448; full 194/3825 exit 0. A CLI compatibility
  regression (missing storage exit 3 instead of 4) was independently RED 7/191 (1F) and
  fixed at the CLI composition mapping → GREEN 7/193. A test-fixture LOCK_EX|LOCK_NB
  bitmask error was corrected and rerun to genuine 500→503 RED before the production fix.
- **Minor dispositions:** outer-finally release-reason residual FIXED with independent
  primary/release/rollback headers and combined-fault tests. Legacy direct APIs are
  documented and **Tasks 4/8 MUST NOT use `SessionCleanup::run()` or
  `SessionConfig::apply(null)` for admitted flows**; actual online uses
  `runWithBudget($budget)`/`apply($budget)` and CLI shares the object. Original Minor 5
  optional `publicRoot` remains an explicit deferral; wired composition supplies the root.
- **Documentation verification:** ADR-0015, ADR-0011/0013/0014 amendments, execution
  ledger, kernel/bootstrap/config/session docblocks, external de/en post-start text and
  the SDD addendum were updated without Domain/dependency/migration changes. `php bin/test`
  after the documentation slice → **194 tests/3825 assertions, exit 0**, stderr 0 and PHP
  adverse scan 0 (`/tmp/openwealth-t1-fix5-docs-full1/`). Final documentation/fix HEAD,
  every commit trailer and complete focused/full commands are recorded in the SDD
  `task-1-fix-round-5-report.md` and `progress.md` after the documentation commit.
- **Round-5 unverified/excluded:** PHP 8.3; real-SAPI input/cookies/headers/display_errors
  and `session_abort`; Apache; deployed ini locks/auto_start; host locks and cross-user/
  ACL; trusted proxies; deployed HMAC entropy; Task 4/8 canonical extractors; arbitrary
  external mutation; native flock-false cause discrimination; host-locked ini branches;
  deterministic CLI exit 5; universal hardware conservativeness of start/abort/expiry/
  hash accounting; simultaneous REAL-native rollback failure (distinct from injected
  double faults); remote exploitability and hosting/production readiness. Task 2 remains
  blocked. Nothing is ready to push without controller verification and fresh independent
  re-review; no push, merge or subagents.

## M2 Task 1 remediation candidate (2027-01-01; rejected base `e33bf06`, accepted candidate `1644c07`)

- **Authority and review:** after the user asked for an actual fix, the controller used the
  existing isolated M2 worktree and strict TDD. Fresh reviewer `m2-remediation-reviewer`
  first returned NEEDS FIXES for residual raw-empty request admission and suffix-only
  absence-warning matching. Both were fixed with new RED tests and re-reviewed. Turn 2:
  **ACCEPT REMEDIATION — Critical 0 open, Important 0 open, Minor 0 new**. The six older
  deferred Minor items remain unchanged; withdrawn I-1/M-1 rationale was not resurrected.
- **Commits:** `07a3e61575c3dd5893a616f6b202c10447368dc6` (checked logout),
  `718038d51186e488a0f935a1bd0abbb981b2763e` (request framing/host template),
  `0c022f750b6ebc0665edf0190b1102710cf57231` (bounded absence proof),
  `3098d6b96ba9d1dec9774de7c78222498a3884fb` (all raw-empty parsed/multipart rejection),
  and `1644c0738ddfc8f803b1bbd01c7cb58e0734059c` (native diagnostic/path validation).
- **TDD evidence:** intended RED cases covered admitted logout destroy failure, seven
  initial request-framing failures, silent post-unlink absence failure, three residual
  raw-empty request paths, and three residual diagnostic level/operation/path paths.
  Focused GREEN targets and fixture repairs are recorded in SDD files
  `task-1-c1-remediation.md`, `task-1-c2-remediation.md`, `task-1-i2-remediation.md`,
  and `task-1-residual-remediation.md`. Final full suite at `1644c07` content:
  **220 tests / 3972 assertions, exit 0, stderr 0**. The earlier 208/3937 to 220/3972
  delta is exactly twelve new tests and 35 assertions; no unexplained count change remains.
- **Real-SAPI evidence:** C-1 control/fault probes at `0c022f75` returned
  `C1_REAL_SAPI_CONTROL_VALID=true` and `C1_REAL_SAPI_FAULT_FIX_VALID=true`; the fault
  returned 503 `session.logout_failed`, UNKNOWN telemetry and preserved the file. Fresh
  C-2 probes at `1644c073` returned exit 0 under both 8M and 64K configurations:
  application contract/host bound/upload cleanup markers true and `failures=[]`.
  Native 64K cases are explicitly listed with zero admission and no application headers;
  `NATIVE_SAPI_ADMISSION_HEADER_GATE_OPEN=true`. Sanitized evidence directories are
  `/tmp/openwealth-c1-remediation-evidence/` and
  `/tmp/openwealth-c2-final-head-evidence/`; disposable snapshots and local keys were deleted.
- **Publication:** independent review approved the feature branch only. Live
  `feat/milestone-2-initial-usable-application` was verified at `1644c0738ddfc8f803b1bbd01c7cb58e0734059c`;
  live `main` remained `5109e60f3161a3ef1ad8be0257e1894a54e048df`, and the older rejected
  candidate remains isolated on `review/m2-task1-rejected-e33bf06`. Local upstream tracking
  was corrected from `origin/main` to the feature branch after publication.
- **Documentation candidate:** the package accompanying this entry adds ADR-0016 and
  reconciles README, project status, traceability, and the historical-M1 versus M2-candidate
  threat-model labels. It changes no PHP files. Pre-commit `git diff --check` returned exit
  0; the full-suite rerun returned **220 tests / 3972 assertions, exit 0, stderr 0** (log
  `/tmp/openwealth-m2-task1-docs-full.txt`). At that pre-review point this was controller
  verification, not the independent whole-Task-1/documentation verdict later recorded below.
- **Whole-task review turn 3:** at documentation HEAD `d6f5e33`, the independent reviewer
  returned NEEDS FIXES with 0 Critical, 0 Important, and one Minor (D-1): forward-looking
  threat-model/traceability wording still assigned existing M2 native-session and
  file-backed workload-counter foundations to M3. The replacement documentation candidate
  distinguishes those M2 foundations from M3 persistent recovery/saved-state/database
  controls, cites `WorkloadLimitTest` evidence in §60, and leaves the historical M1 cells
  unchanged. Fresh independent review was required; that verdict blocked publication of
  `d6f5e33` and Task 2 startup at that time.
- **Whole-task review turn 4 and accepted publication:** exact HEAD
  `b4452dcff6e38b3cc839a0cbb4fc93f4d941733c` received **ACCEPT WHOLE TASK 1 CANDIDATE**
  with 0 Critical, 0 Important, and 0 new Minor findings. D-1 was resolved; feature-branch
  publication and Task 2 handoff were both YES. The controller verified the clean exact
  HEAD, pushed it over SSH, and queried live refs: the feature branch was `b4452dc` and
  `main` remained `5109e60f3161a3ef1ad8be0257e1894a54e048df`. This verdict is recorded
  here and in project status before Task 2. Any later documentation HEAD requires separate
  exact-HEAD publication review; this is not `main`, whole-M2, M4, or external acceptance.
- **Still open / next gate:** Task 2 is next under the turn-4 handoff, with exact-HEAD
  review required for publication of any newer documentation HEAD. PHP 8.3,
  Apache/production SAPI, deployed host limits, real browsers/cookies, ALL-INKL, measured
  memory/pre-SAPI allocation and host-wide exhaustion, genuine omitted/false/duplicate/
  conflicting lengths and streamed chunks, native admission/header behavior, simultaneous
  real-native failures, other filesystems/locales/warning formats, and independent external
  reviews remain open. M2 simulation, M3 persistence, and M4 entry are not claimed.

## M2 Task 2 candidate (2027-01-01; base `2814f30`, accepted candidate `09d4002`)

- **Commits:** `807c4483cdf35b42cf06428e677d623865b9f5ff` (checked-cent parser),
  `9c7855ba9c1cbaace15def73943efc181a31cba2` (integer-safe formatter/fallback),
  `8019b0a306f359967d97680530b54d8e63e6ad5f` (pure locale negotiation),
  `3fcc0946fd51268242f39adcedcbe8a5b34ba2d3` (bounded request-scoped runtime),
  `64d7e4f0e9259b207d48ea895f3fb2a7a9e93bfd` (CSRF-protected switch), and
  `09d40022931e9092b14d830bd807848cc0f0f3d7` (review remediation).
- **Contract:** `parseDecimal()` returns arbitrary-precision canonical strings without
  floats or the monetary envelope; `parseToCents()` retains two-digit and exact-cent
  checks. Locale-valid grouped integers are accepted; only ungrouped single-decimal
  three-fraction ambiguity remains rejected. Formatter uses exact major-unit intl
  formatting plus a forced pure-PHP fallback. Locale precedence is explicit POST →
  persisted session → bounded header → default. Header processing is capped at 1024
  bytes/16 entries before admission; persisted scope entry is read-only inside the
  post-expiry boundary. POST `/locale` requires CSRF and changes only `$_SESSION['locale']`.
  Outer composition errors use the same bounded session-free negotiation when config and
  dictionaries exist; fixed last-resort behavior is unchanged.
- **TDD evidence:** each slice has focused RED/GREEN and full-suite records in local SDD
  `task-2-*.md`. The original parser loading RED was a missing-`<?php` artifact and is
  expressly INVALID, not proof of original order. Fresh independent redo commit
  `92ed327577f63c6428e21a39fb655218ade35133`, parent `2814f30`, provides valid replacement
  evidence: baseline 220/3972, nine class-absent RED errors, GREEN 9/77, full 229/4049,
  all stderr 0. Candidate contract remediation has separate RED/GREEN at 9/77.
- **Independent review:** fresh `/root/m2-task2-reviewer` turn 1 rejected `64d7e4f` with
  three Important findings (general parser/grouped integers, outer-error locale, invalid
  original RED) and one Minor disclosure observation. Turn 2 at `09d4002` returned
  **ACCEPT TASK 2 CANDIDATE — 0 Critical, 0 Important, 0 new Minor**, marked all three
  Important findings CLOSED, and approved Task 4 handoff. Publication still required
  current live-ref and clean-archive evidence.
- **Verification:** rejected candidate full suite was 246/4449; remediated candidate is
  **251 tests / 4496 assertions, exit 0, stderr 0** (`/tmp/openwealth-task2-remediation-full.txt`),
  exactly +5 tests/+47 assertions. Pipeline is 31/1029; parser 9/77; Translator 7/175.
  Form-token disclosure scan found zero unredacted values. Evidence is local PHP 8.6.1,
  not real-browser/Apache/PHP 8.3/actual no-intl/other-ICU/ALL-INKL proof.
- **Dictionary ruling:** current Task 2 navigation/options/validation and Task 1
  error/security/session consumers have exact de/en parity. Help, privacy, chart,
  checklist and report keys remain incremental with their real Task 3/7/M7 surfaces;
  no speculative keys were added.
- **Publication and next gate:** live refs checked before this record were feature
  `2814f30765fe3941b01196fa45751f5412166d6d` and main
  `5109e60f3161a3ef1ad8be0257e1894a54e048df`; Task 2 candidate `09d4002` was local at
  review time. Task 4 handoff is approved, with execution and publication requiring
  exact-HEAD clean-archive/live-ref verification and publication review.
- **Still open:** six Task 1 Minor items and the Task 2 legacy-harness disclosure Minor
  remain deferred. Legacy pipeline/session harnesses still emit session IDs or whole
  session data and raw failure printers can disclose them; no comprehensive disclosure
  claim is made. PHP 8.3, actual no-intl/other-ICU hosts, real browsers, Apache/real SAPI,
  ALL-INKL, native admission/header behavior, measured resource use, M2 simulation, M3
  persistence, M4 entry, and independent external reviews remain open.

## M2 Task 2 publication reconciliation (2027-01-01T15:29:31.533Z)

- Fresh SSH live refs: feature `c57e852a0183d30df0fe1a3807af1fc18f538801`, main
  `5109e60f3161a3ef1ad8be0257e1894a54e048df`, M4 feature
  `f321d840844b7d13924f181baabdf7224666ff9b`. Log:
  `/tmp/openwealth-live-refs-task4-final-docs.txt`, exit 0/stderr 0.
- Task 2 content candidate `09d40022931e9092b14d830bd807848cc0f0f3d7` was independently
  accepted. Documentation/publication HEAD `c57e852a0183d30df0fe1a3807af1fc18f538801`
  then passed clean-archive **251 tests/4496 assertions**, 96-file PHP lint, disclosure
  scan, independent exact-HEAD review, and explicit **PUSH AUTHORIZATION: YES**. The
  controller pushed exactly that SHA over SSH and verified the live feature ref.
- Earlier statements that Task 2 was local or awaiting publication are historical
  pre-push records, not the current state. Publication is feature-branch-only; main did
  not change and no whole-M2/external/hosting acceptance is claimed. Full evidence:
  gitignored SDD `task-2-publication-evidence.md` and
  `/tmp/openwealth-task2-archive-full.txt`.

## M2 Task 4 historical publication and ancestry state — exact b17ab7b / D1

Exact Task 4 increment `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e` was independently
accepted and published **feature-branch-only** before this Task 8 redo. Task 4 rejected
`4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held
`492de7de9e27b4e12962edcb42f82a83f79ad2be` were **not authorised as candidate HEADs/tips**.
Both are reachable ancestors of the later authorised `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`
feature tip, with **27 and 19 later commits respectively**; neither is reachable from main.
`fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and
`0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also reachable ancestors of `d3a29b3`, not main;
their historical candidate/review status is not tip acceptance. **Ancestor reachability is not
acceptance.** Live feature was `d3a29b3` at that publication; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Current live feature is `e6f0f0e` (see the Task 3 entry below).
This is not whole-M2, main, M4, external/hosting, production-readiness, security-certification,
or GDPR acceptance. Evidence: `/tmp/openwealth-task8-redo-rejected-sha-reachability.txt`.

## Historical M2 Task 4 local candidate — pre-b17ab7, not accepted or published

**Historical boundary:** the candidate statuses, live refs, and next-gate statements below are
frozen pre-`b17ab7b` history, not current state. Current Task 4 acceptance/publication is exact
`b17ab7b`; rejected `4977260` and publication-held `492de7de` were not authorised as candidate
tips. Their current ancestor reachability is stated above and is not acceptance.

Historical status at code HEAD `0ec68dbc7eda165729a6b27aedec39721b931f11` was followed by a
then-unaccepted documentation candidate: slices 4A–4E and all interim-review remediations were
implemented locally. At that point, the then-current feature ref was the earlier one recorded
below; current Task 4 ancestor reachability is stated above. Engine `0.3.1` was then a local
PATCH candidate, not a released engine.

### Slice evidence

| Slice / commit | Focused RED → GREEN evidence | Full-suite evidence |
|---|---|---|
| 4A household/provenance through `24e2365` | Per-class RED/GREEN matrix in gitignored SDD `task-4-evidence.md`; household aggregate GREEN 7/39 and directory 42/159 at that increment | `task4-household-full.txt`: **312/4719**, exit 0/stderr 0 |
| 4B property/acquisition through `b1ef2e4` | Acquisition derivation RED 8 tests/3 failures/5 errors → GREEN 8/31; Property directory at increment 41/189 | `task4-acquisition-derivation-full.txt`: **348/4891**, exit 0/stderr 0 |
| 4C investments `58c62c1` | RED 15 tests/6 failures/9 errors → GREEN **15/65** | `task4-portfolio-full.txt`: **363/4956**, exit 0/stderr 0 |
| 4D capacity `552c780` | RED 11 tests/1 failure/10 errors → GREEN **11/130**; independent Decimal fixture 5/5 | `task4-capacity-final-full.txt`: **374/5086**, exit 0/stderr 0 |
| 4E primitives `4462c84` | AcquisitionInput 4/15 and InputLimits 3/7 GREEN | **381/5108**, exit 0/stderr 0 |
| 4E snapshot `7dff59b` | Focused GREEN **5/31**; nested canonical round-trip | `task4-snapshot-full.txt`: **386/5139**, exit 0/stderr 0 |
| 4E validator `01937b8` | Initial matrix GREEN **15/59** | `task4-validator-full.txt`: **401/5198**, exit 0/stderr 0 |
| Validator format order `71357d6` | RED proved `invalid_reference` instead of intended `invalid_value` → GREEN **16/60** | `task4-validator-id-format-full.txt`: **402/5199**, exit 0/stderr 0 |

Every log name in these tables is a suffix of the path prefix `/tmp/openwealth-`; the
complete per-class RED/GREEN log matrix is preserved in gitignored SDD
`task-4-evidence.md`. Every cited
full-suite stderr file is empty and every cited PHP test file linted before execution.

### Interim-review remediation evidence

The read-only interim reviewer examined only `c57e852..552c780` (4A–4D), excluded later
4E commits, and returned C1, I1–I3, and three Minor findings without acceptance. The
following controller-run remediation is **not** independent final acceptance:

| Finding / commit | Valid focused RED → GREEN | Full suite |
|---|---|---|
| C1 provenance `0860ca8` | Derivation RED 12 tests/21 assertions/3 failures/4 errors → GREEN **12/47**; validator RED 17/61/1 failure → GREEN **17/65**. Logs `task4-c1-derivation-red.txt`, `task4-c1-validator-red.txt` and corresponding GREEN files | `task4-c1-full-031.txt`: **407/5220**, exit 0/stderr 0 |
| I1 aggregate rounding `1bb5f1c` | Derivation RED **14/60/2 errors** → GREEN **14/74**; validator RED **18/66/1 failure** → GREEN **18/68**. Logs `task4-i1-derivation-red.txt`, `task4-i1-validator-red.txt` and GREEN files | `task4-i1-full-final.txt`: **410/5250**, exit 0/stderr 0 |
| I2 fixation/metadata `45ef3f6` | Capacity RED **16/136/7 failures** → GREEN **16/178**; result invariants RED **4/4/4 failures** → GREEN **4/17**. Logs `task4-i2-capacity-red.txt`, `task4-i2-result-red.txt` and GREEN files | `task4-i2-full.txt`: **419/5315**, exit 0/stderr 0 |
| I3 JSON boundary `504368d` | Four class-absent RED errors/0 assertions → GREEN **4/34**. Logs `task4-i3-json-red.txt` and `task4-i3-json-green.txt` | `task4-i3-full.txt`: **423/5349**, exit 0/stderr 0 |
| Minors `d4adb7e` | Housing RED **7/30/1 failure** → GREEN **7/32**; Asset RED **7/20/1 failure** → GREEN **7/20**; validator RED **19/69/1 failure** → GREEN **19/69** | `task4-minors-full.txt`: **426/5354**, exit 0/stderr 0 |

Engine `0.3.1` had a separate valid RED (`task4-engine-031-red.txt`: expected 0.3.1,
actual 0.3.0) and GREEN (`task4-engine-031-green.txt`: 1 test/2 assertions). C1 introduced
the provenance matrix; I1 accepts `forwardMatch || reverseMatch` without claiming a
universal inverse; I2 uses actual fixation probes and state-specific result evidence;
I3 keeps Domain types strict and normalizes only schema-declared JSON float fields.

### Historical candidate verification and then-remaining gate

- Focused directories: Household **44/163**, Property **51/247**, Investment **15/65**,
  Model **47/172**, Mortgage **36/965**, all exit 0/stderr 0. Logs:
  `/tmp/openwealth-task4-final-*-directory.txt`.
- `derive_reference_values.py`: exit 0/stderr 0, including exact Decimal aggregate
  reverse-only/neither-direction boundaries (`task4-minors-reference.txt`).
- `derive_mortgage_capacity_reference_values.py`: **5/5**, exit 0/stderr 0
  (`task4-minors-capacity-reference.txt`).
- `verify_annuity.py`: exit 0/stderr 0 (`task4-minors-verify-annuity.txt`).
- `verify_mortgage_capacity.py`: **5/5**, exit 0/stderr 0; PHP/Decimal residual delta **0**
  and month-6 delta **0** (`task4-minors-verify-capacity.txt`). The documented 12-cent
  cross-runtime tolerance remains for other runtimes and every delta is printed.
- Full working-tree suite: **426 tests/5354 assertions, exit 0/stderr 0**
  (`task4-minors-full.txt`). This is local PHP 8.6.1 CLI evidence only.

At that historical gate, a fresh independent final Task 4 reviewer still had to inspect the
exact documentation HEAD. Clean-archive lint/full-suite/fixture/disclosure checks and explicit
exact-SHA publication authorization were then outstanding. Only then could the reviewed feature
increment be pushed; Task 8 → 3 → 5 → 6 → 7 → 9 then followed acceptance. The six Task 1
Minors, Task 2 legacy-harness disclosure Minor, M3/M4 entry gates, and every external/hosting
gate remain open. Current Task 4 acceptance/publication is instead the exact `b17ab7b` fact above.

## Historical M2 Task 4 final-review remediation — local candidate `fa43f5a`, not accepted or published

**Historical boundary:** this rejection/remediation record is preserved as history. Exact
`b17ab7b` is the current accepted/published Task 4 increment. Rejected `4977260` and
publication-held `492de7de` were not authorised as candidate tips; both are reachable ancestors
of `d3a29b3` (**27/19 later commits**), neither is reachable from main, and reachability is not
acceptance. `fa43f5a` and `0db2140` are also reachable ancestors, not main; their historical
candidate/review status is not tip acceptance.

Fresh reviewer `/root/m2-task4-final-reviewer` inspected `c57e852..4977260` and actually ran
the archive suite **426/5354**, 158-file lint, all fixtures, 225 capacity searches/25,056
brute-force evaluations, 336 fixation searches, and 27 trailer checks. It rejected exact HEAD
`4977260b35ff8ecb73670489b541ac206f219e2a` with **0 Critical / 4 Important / 1 Minor**,
**TASK 4 ACCEPTANCE: NO**, and **PUSH AUTHORIZATION: NO**. The reviewer denied authorization
to push that exact candidate tip; current ancestor reachability is stated above and is not acceptance.

| Finding / local commit | Focused and independent evidence | Result |
|---|---|---|
| Important 1 forward-overflow/reverse-match `810be7f` | Valid RED derivation 17/77/2 errors and validator 20/70/1 failure → GREEN 17/86 and 20/72; full **430/5369**; independent Decimal envelope reference exit 0 | Either proven direction succeeds despite other-direction overflow; deterministic arithmetic precedence preserved |
| Important 2 null-byte date `6c00d2c` | Real-JSON RED 5/34/1 `ValueError` → GREEN 5/37; full **431/5372** | Shared date guard returns field `invalid_date`; direct restoration throws `InvalidArgumentException`, without payload disclosure |
| Important 3 residual-date provenance `18503d1` | RED Mortgage 6/25/1 error and validator 21/77/1 failure → GREEN 6/30 and 21/82; full **432/5385** | Known residual + unknown date is restorable/incomplete with one field issue; not-applicable remains a structural contradiction |
| Important 4 fabricated capacity evidence `0db2140` | Behavioral RED residual 3/3 failures and capacity result 4/16/1 failure; mortgage directory **60/1079**; independent reviewer ran full **456/5499**, **11,025** replay copies, and **225 searches/25,056 evaluations** with zero mismatches | Reviewer returned **IMPORTANT 4 CLOSURE: YES**, no Critical/Important findings; canonical schedule proof, failure evidence, complete-log replay, exact scenario/version, and work bounds verified |
| Capacity review Minor observations `fa43f5a` | CapacityResult GREEN **12/75**; full **461/5529**, exit 0/stderr 0 | Direct requested/term/configured-max caps documented; `searchIterations` defined as logged positions and identical deterministic immutable reuse pinned explicitly |
| Extreme-rate underflow and boundary Minor `3440bac`, `06b0a1a` | Calculator RED 6/18/1 failure → GREEN 6/18; derivation **18/87**; JSON **6/57**, MoneyInput **10/30**, validator **21/84**; combined full **460/5526** before the final capacity-documentation test | Public calculator rejects nonpositive derived price; exact replacement counts, real-JSON monetary envelope, above-PHP-integer, malformed-locale, and null-byte cases pinned |

At this historical candidate, code/test HEAD was `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df`;
its full suite was **461 tests/5529 assertions, exit 0/stderr 0**. Independent reference/capacity derivations,
`verify_annuity.py`, and `verify_mortgage_capacity.py` exit 0; PHP/Decimal residual and
month-6 deltas are **0/0**. These are local PHP 8.6.1 CLI results, not PHP 8.3, real-SAPI,
browser, ALL-INKL, final Task 4 acceptance, or independent external verification.

At that pre-`b17ab7b` point, live feature then remained
`c57e852a0183d30df0fe1a3807af1fc18f538801` and main remained
`5109e60f3161a3ef1ad8be0257e1894a54e048df`. The then-next step was to commit the status package,
verify its exact HEAD from a fresh clean archive (content, lint/strict tags, full suite, all
fixtures, trailers, diff/disclosure/diagnostic scans), and obtain fresh final acceptance plus
explicit exact-SHA push authorization. Task 8 → 3 → 5 → 6 → 7 → 9 then started only after
acceptance. Current Task 4 acceptance/publication is exact `b17ab7b`. Rejected `4977260` and
publication-held `492de7de` were not authorised as candidate tips; their current reachability is
stated in the current Task 4 section above and is not acceptance.

## M2 Task 8 anonymous working-state storage redo — accepted/published storage increment only

**Historical storage publication state:** independent generic execution review accepted chronological TDD
and the storage increment for exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` with **0
Critical/0 Important/0 Minor** and authorised only that SHA on the feature branch. Using pre-push
verification timestamp `2027-01-01T19:55:16.240Z` (UTC), a non-force push fast-forwarded feature
`b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e..d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`.
Live feature was exactly `d3a29b3` at that storage publication; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Current live feature is `e6f0f0e` (see the Task 3 entry below).

**Task 8 ancestry is separate from Task 4:** rejected
`ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1`
were **not authorised as candidate HEADs/tips**. Both are reachable ancestors of the later
authorised `d3a29b3` feature tip, with **9 and 2 later commits respectively**; neither is reachable
from main. **Ancestor reachability is not acceptance.** Task 4 rejected/publication-held ancestry
(**27/19 later commits**) and `fa43f5a`/`0db2140` ancestry are stated separately in the Task 4
section above. Separate old-line `8de2f7795556f6751b9856ac2a213570df61de5e`,
`33dd1202481112440165636703129b5d23b1729e`, and `d1d7100b511b5a554699340289153ddfa03f8c8a`
are reachable from neither current live feature `e6f0f0e` nor main and are not clean-redo ancestry. Evidence:
`/tmp/openwealth-task8-redo-rejected-sha-reachability.txt` and
`/tmp/openwealth-task8-redo-independent-f0922026-20270101T200704Z/independent-review-verdict.md`.

**Historical review state at slice 20; subsequent outcome is recorded below:** slice-19 exact
`f0922026e4babb08bb1d0862d6aa933227174787` was rejected for documentation finding D1, received
**PUSH AUTHORIZATION: NO**, and was not authorised as a tip. At that historical point slice 20 was the new local documentation
correction pending fresh independent exact-SHA review/authorization; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication. `f0922026` is therefore
reachable ancestry only, not acceptance; that rejection remains recorded. Whole Task 3/8/M2 remain
unaccepted; real store-driven browser timer debounce, wire-cookie/real-browser behavior, and real
end-to-end anonymous calculation remain Tasks 5/9. M3 production controller-phase
`WorkingStateException` → Response mapping was unimplemented/unverified at that storage increment;
subsequent Task 3 slice-3A `e6f0f0e` mapping has only the scoped ADR-0020 status, no current
production route reaches its catch, and real store-driven controllers remain Task 5. Non-array evidence
is direct composed-guard evidence only; expired-credential logout success is not claimed; local PHP
8.6.1 CLI is not target-host/external evidence. M4 entry remains blocked. Six Task 1 Minors, the Task 2
legacy-harness disclosure Minor, and Task 3 F-2/F-3/F-4 remain open; external-review and ALL-INKL/
hosting limits are unchanged. Current work is Task 3 slice 3D and fresh whole-Task-3 exact-SHA review;
only after that gate does work proceed Task 5 → 6 → 7 → 9 under strict TDD and exact-SHA independent
review. No main, whole-M2, M4, external/hosting, production-readiness, security-certification, or GDPR
acceptance is claimed.

### Historical authority and scope

**Authority and scope:** assigned worktree `.worktrees/m2-task8-test-first-redo`, branch
`fix/m2-task8-test-first-redo`, exact base
`b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e`. Controller baseline: **461 tests/5529
assertions, exit 0/stderr 0**. Initial storage code/test HEAD:
`d75494770878abf27ed35d00f872d738fe42e931`; remediated code/test HEAD:
`d0e90188aa47cf9fa52353f7442bd2e1487df024` (slices 10–17 below), followed by the
slice-18 documentation-only increment. This is a clean implementation from the
written storage requirements and current base source, not whole Task 8 or whole M2.
During slices 01–18, no push, merge, deploy, history rewrite, engine formula, or `EngineVersion`
change occurred; the later authorised exact-`d3a29b3` feature push is recorded above.

### Chronological slice evidence

All log names below are under `/tmp/openwealth-task8-redo-`; corresponding stderr and exit
sidecars were preserved. Every cited GREEN/control/full run had exit 0 and empty stderr.
Earlier implementation attempts and harness-only corrections remain in the gitignored
`task-8-tdd-redo-evidence.md`; they are not substituted for final chronological evidence.

| Slice / behavior | RED or explicitly labeled control | GREEN and full suite | Local commit |
|---|---|---|---|
| 01 — recursive redacted harness protocol | `slice-01-red.txt`: **5 tests/2 assertions/2 failures/3 errors, exit 1**; protocol class absent | `slice-01-green.txt`: **5/26**; `slice-01-full.txt`: **466/5555** | `15f1817f41f2e6e7464e5a33245c39464bdc4794` |
| 02 — bounded canonical snapshot boundary | `slice-02-red.txt`: **5/6/2 failures/3 errors, exit 1**; `WorkingStateCodec` and decode-bound getter absent | `slice-02-green.txt`: **5/51**; existing JSON **6/57**; `slice-02-full.txt`: **471/5606** | `41a6c3e9caf7ce6695c3b323c6fa2d5bdbfd52d5` |
| 03 — checked revision/client sequence and pure freshness | `slice-03-red.txt`: **4/0/2 failures/2 errors, exit 1**; revision guard absent | `slice-03-green.txt`: **4/52**; `slice-03-full.txt`: **475/5658** | `a8e2b6efa81ecf93bfb229e8570138ee597efb00` |
| 04 — native store, CAS/mode/locale and shared composition | final `slice-04-red3.txt`: **11/11/11 failures, exit 1**; store API absent (earlier RED attempts also preserved) | `slice-04-green.txt`: **11/148**; `slice-04-full.txt`: **486/5806** | `7810db7004edee65d26800d4c58372b3ca1d1998` |
| 05 — pre-expiry rejection plus admission/cookie/expiry/isolation/logout/canary controls | `slice-05-red.txt`: **21/281/2 failures, exit 1**; intended activity-mutation ordering failures | `slice-05-green.txt`: **21/285**; protocol **5/27**; `slice-05-full.txt`: **496/5946** | `ae87f61fde41e690348c13c32be209e975e518d7` |
| 06 — simulation copy, checked close and failure containment | `slice-06-red.txt`: **29/325/8 failures, exit 1**; `readForSimulation` absent | `slice-06-green.txt`: **29/403**; protocol **5/27**; `slice-06-full.txt`: **504/6064** | `0b9f1b0dbc268f745e3fc153d19e3a36b5717510` |
| 07 — real separate-process stale-response proof | **Verification-only; no production change and no RED claimed.** `slice-07-control-attempt1.txt` and `slice-07-control.txt`: **30/432**, each exit 0/stderr 0 | `slice-07-full.txt`: **505/6093** | `256a297af668c1bce98ca7b4fa1dd173334501e3` |
| 08 — legacy registrar and default native-close compatibility | **Verification-only; no production change and no RED claimed.** `slice-08-control-attempt1.txt` and `slice-08-control.txt`: **32/451**, each exit 0/stderr 0 | `slice-08-full.txt`: **507/6112** | `d75494770878abf27ed35d00f872d738fe42e931` |

Slice 05 protocol evidence was `slice-05-protocol-red.txt` **5/25/1 error, exit 1** →
`slice-05-protocol-green.txt` **5/27**. Slice 06 protocol evidence was
`slice-06-protocol-red.txt` **5/25/1 error, exit 1** → `slice-06-protocol-green.txt`
**5/27**. No mutation testing was performed; chronological TDD is not represented as
mutation testing.

### Implemented and verified storage behavior

- Task 1 private native files sessions remain authoritative: private 0700 store outside
  `public/`, strict cookie-only mode, Secure/HttpOnly/SameSite=Strict configuration,
  idle 1800 seconds, absolute 28800 seconds, cleanup batch 100 and inclusive expiry.
  Top-level keys are limited to Task 1 timestamps/CSRF, locale and one working state;
  nested keys are exactly revision/mode/snapshot_json. The production store does not
  start/reopen sessions, change handlers or directly access session files.
- One shared validator/codec/store graph provides bounded 65,536-byte/depth-32 decode,
  aggregate `isValid()` validation, `InputSnapshot` restoration, strict canonical array
  and byte comparison, and encode → bounded decode before commit. Complete and valid-
  incomplete/unknown/provenanced input retain floats and provenance without zero
  substitution. Null snapshot/mode preserves; no clear exists; mode-only initial state
  is allowed. Structural, unknown-key, oversized and non-canonical writes fail closed.
- Non-GET CAS runs after CSRF middleware; the provider guard proves admission only.
  Expected revision is revalidated under the native lock. Actual snapshot OR mode
  mutation increments once with checked arithmetic; identical writes and locale-only
  switches preserve revision. Revision/client-sequence cap is 9007199254740991. The pure
  freshness predicate requires candidate revision AND client sequence equality with the
  latest-known pair; it is not server-currency proof across tabs.
- `readForSimulation()` copies validated request-local state and closes in `finally` on
  every admitted exit before the spy. CSRF admission is revoked before close; one shared
  store permits one explicit close per genuine kernel generation and rejects retry/manual
  reopen. Close
  false/throw/warning maps to fixed-safe UNKNOWN, prevents simulation and restores the
  scoped diagnostic handler without retaining raw text. Native close serializes the
  whole admitted session, including Task 1 activity/CSRF/locale changes.
- In the real separate-process proof, A remained blocked inside its simulation spy after
  checked close at revision 1 while B committed revision 2 with the same isolated
  cookie/CSRF. A's local response evaluated stale; only revision 2/canonical B bytes
  remained, with one session file and zero backups.
- The shared store is registrar argument four; legacy three-argument closures remain
  compatible and default composition uses real `NativeSessionClose`. Domain classes and
  engine code were not changed. New focused tests use the new redacted harness with
  private pipes, exact recursive stdout allowlist, sensitive-key defenses and count-only
  canary results. No new test directly invokes or relies on legacy `session_harness.php`
  or `pipeline_harness.php`; any indirect execution by pre-existing full-suite tests is
  not remediation evidence, and the Task 2 legacy-harness disclosure Minor remains open.

### Pre-documentation verification at 2027-01-01T18:30:14.438Z UTC

Local runtime was **PHP 8.6.1 CLI**. Every valid focused/full/fixture command below exited
0 with empty stderr; logs use the same redo prefix and have exit/stderr sidecars.

| Target | Result | Stdout log |
|---|---|---|
| `tests/integration/Http/WorkingStateHarnessProtocolTest.php` | **5 tests/27 assertions** | `final-pre-docs-protocol.txt` |
| `tests/integration/Infrastructure/Session/WorkingStateCodecTest.php` | **5/51** | `final-pre-docs-codec.txt` |
| `tests/unit/Infrastructure/Session/WorkingStateRevisionTest.php` | **4/52** | `final-pre-docs-revision.txt` |
| `tests/integration/Http/WorkingStateTest.php` | **32/451** | `final-pre-docs-working-state.txt` |
| `tests/integration/Infrastructure/Input/JsonSnapshotCodecTest.php` | **6/57** | `final-pre-docs-json.txt` |
| literal `php bin/test` | **507 tests/6112 assertions** | `final-pre-docs-full.txt` |

One wrapper attempt incorrectly ran `php bin/test bin/test`;
`final-pre-docs-full-invalid-target.txt` records the intended runner rejection **0 tests/
0 assertions/1 error, exit 1** because `bin/test` is outside `tests/`. It is preserved as
an invalid command attempt, not product RED/GREEN evidence. The corrected literal full
command above is the valid result.

| Fixture | Observed result | Stdout log |
|---|---|---|
| `python3 tests/fixtures/derive_reference_values.py` | Exit 0/stderr 0; printed reverse-only/neither-direction, forward-overflow/reverse-match and extreme-rate references verified | `final-pre-docs-fixture-derive-reference.txt` |
| `python3 tests/fixtures/derive_mortgage_capacity_reference_values.py` | **5/5** independent capacity checks; exit 0/stderr 0 | `final-pre-docs-fixture-derive-mortgage.txt` |
| `python3 tests/fixtures/verify_annuity.py` | Nine printed comparison rows, every printed delta **0**; exit 0/stderr 0 | `final-pre-docs-fixture-verify-annuity.txt` |
| `python3 tests/fixtures/verify_mortgage_capacity.py` | **5/5** cross-runtime capacity checks; residual/month-6 deltas **0/0**; exit 0/stderr 0 | `final-pre-docs-fixture-verify-mortgage.txt` |

These fixture reruns are regression evidence only; no engine behavior or fixture source
changed. They are local CLI results, not independent financial acceptance.

### Initial limits and current precedence notes

- Real browser timer debounce, wire-cookie/real-browser behavior and real end-to-end
  anonymous calculation remain deferred to Tasks 5/9. Whole Task 8 and whole M2 are not
  accepted. Task 4 exact `b17ab7b` was already accepted/published feature-only before this redo;
  this storage publication does not accept whole Task 8/M2.
- Task 1 pre-controller C/COMPLETE telemetry does not include controller-phase native
  close. `RouteWorkload` bounds simulation work, not native session I/O. Native close
  serializes the whole admitted session, not only working-state bytes.
- For array-valued state, the working-state guard applies to `/working-state/` and
  requests resuming `working_state` after expiry cleanup and before rechecked activity
  touch/CSRF/controller. Non-array rejection occurs BEFORE the exact `POST /logout` bypass;
  that route skips only array-valued working-state validation. Legacy Task 1 routes without
  working state keep their previous behavior. Canary scans are isolated and count-only, not host-wide
  forensic proof. Strict cookie evidence is native INI/configuration evidence, not actual
  wire/browser proof.
- Local PHP 8.6.1 CLI evidence is not PHP 8.3, real-SAPI, Apache, ALL-INKL, target-host,
  production-readiness, security-certification or GDPR evidence. Initial implementer self-review
  was not independent acceptance. Task 8 `ab80dfc`/`aa5883d` were not authorised as candidate tips;
  both are reachable ancestors of `d3a29b3` (**9/2 later commits**), neither is reachable from main,
  and reachability is not acceptance. Exact `d3a29b3` received independent storage-increment
  acceptance and feature-only publication. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787`
  was D1-rejected/not authorised as a tip; slice 20 was then local pending fresh exact-SHA review/authorization; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication.

## Historical M2 Task 8 independent-review remediation — slices 10–18 before d3a29b3 acceptance

**Verdict and disposition:** independent review of
`ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` returned chronological TDD **YES**, storage
**NO**, whole Task 8 **NO**, push **NO**, with two Important and four Minor findings.
Every finding was verified against current source and reproduced where feasible; none was
disputed. The reviewer denied authorization to push exact `ab80dfc` as a candidate tip; it is
a reachable ancestor of `d3a29b3` (**9 later commits**), not main, and reachability is not
acceptance. A subsequent independent execution review of
`aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` freshly reproduced the archive/tests/diffs/
fixtures/chronology/live-ref checks and returned chronological TDD **YES** with **0 Critical/
0 Important/1 Minor**; storage and push remained **NO** solely for the exact-logout M1
ordering gap. The reviewer likewise denied authorization to push exact `aa5883d` as a candidate
tip; it is a reachable ancestor of `d3a29b3` (**2 later commits**), not main, and reachability is
not acceptance. Its direct composed-closure probe showed ordinary GET rejecting non-array
state while exact POST `/logout` returned before the guard. Current source matched that
finding; it was not disputed. Remediated code/test HEAD is now
`d0e90188aa47cf9fa52353f7442bd2e1487df024`; slice 18 is documentation-only. At that point,
fresh exact-SHA independent execution review and push authorization remained required. Exact
`d3a29b3` subsequently received storage-increment acceptance and feature-only publication.
Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` was D1-rejected/not authorised as a tip;
slice 20 was then the new local correction pending fresh independent exact-SHA review/authorization; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication.

### Chronological remediation evidence

All log stems are under `/tmp/openwealth-task8-redo-` and have stdout/stderr/exit
sidecars. Every final RED exited 1 for the intended behavior/feature reason with empty
stderr; every GREEN/full run exited 0 with empty stderr. Earlier setup corrections remain
preserved and are not substituted for final RED evidence.

| Slice / finding | Intended RED or documentation status | GREEN / independent control | Full suite | Local commit |
|---|---|---|---|---|
| 10 — I1 generation identity | Protocol `slice-10-protocol-red`: **5/25/1E** → GREEN **5/27**. Final `slice-10-red`: **33/451/2F**; distinct-Request bypass and missing `beginRequest` | `slice-10-green`: **33/474**. Distinct Request in one generation rejected; two genuine `Kernel::handle()` generations in one process rotate and allow revision 2 | `slice-10-full`: **508/6135** | `cd40f32bb12d5b1a39b0a9b5bfd41a49e1163b6e` |
| 11 — I2 expiry precedence | `slice-11-red`: **35/488/2F**; idle and absolute expired-corrupt state returned 422 before cleanup | `slice-11-green`: **35/508**. Both regenerate with old file absent/no resurrection; original unexpired timestamp controls stay green. `slice-11-session-boundary`: **20/448** | `slice-11-full`: **510/6169** | `451b1efbf2a894b1a586fb656f1975d36de53c39` |
| 12 — I2 logout/CSRF precedence | `slice-12-red`: **40/550/4F**; surviving unexpired valid-CSRF corrupt logout blocked and invalid/missing CSRF received working-state 422 | `slice-12-green`: **40/596**. Surviving unexpired valid-CSRF corrupt logout destroys; invalid/missing CSRF remains 403 without destruction; retired cookie and exact-path controls pass | `slice-12-full`: **515/6257** | `52d2a0475d5c3399ebd764fc662eee5961ac180e` |
| 13 — M1 non-array category | Final `slice-13-red`: **42/599/2F**; store and composed bootstrap guard escaped fixed category. Attempt1 setup and attempt2 deprecation stderr are preserved separately | `slice-13-green`: **42/614**. Scalar/integer/object values map to `invalid_state` through direct real store and actual composed guard paths | `slice-13-full`: **517/6275** | `2214b7d2659acf7cb4d2106849edeaafdf216766` |
| 14 — M2 public DTO | Protocol `slice-14-protocol-red`: **5/25/1E** → GREEN **5/27**. `slice-14-red`: **43/622/1F**; public write DTO exposed raw JSON while private canonical evidence passed | `slice-14-green`: **43/627**. Public write/read exclude `snapshot_json`; private canonical/float/provenance evidence remains green | `slice-14-full`: **518/6288** | `eb699012c5757f9a3a806bdec4877445d029f5be` |
| 15 — M3 deferral + M4 PHPDoc + documents | Documentation-only; no fabricated RED | `slice-15-full`: **518/6288**, exit 0/stderr 0 before this ledger entry; final post-ledger verification is recorded below | **518/6288** | `08f9cb125ce52a2bf18c1bbccb560bd8bb898bba` |
| 16 — expiry/CSRF precedence clarification | Documentation-only; no fabricated RED or behavior change | `slice-16-full`: **518/6288**, exit 0/stderr 0. Documents now limit valid-CSRF corrupt-logout proof to surviving unexpired state and state that expiry regeneration can clear expired credentials before CSRF | **518/6288** | `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` |
| 17 — exact-logout M1 guard ordering | `slice-17-red`: **44/631/1F**, exit 1/stderr 0. Ordinary GET rejection passed first; exact logout failed intended assertion `exact logout must reject non-array state before its array-only bypass: non-array state was not rejected` | `slice-17-green`: **44/643**. Scalar/integer/object values now map to fixed `invalid_state`/`REJECTED` on exact logout and GET through the actual composed closure. `slice-17-session-boundary`: **20/448**. Array-valued logout/CSRF/lookalike controls unchanged | `slice-17-full`: **519/6304**, exit 0/stderr 0 | `d0e90188aa47cf9fa52353f7442bd2e1487df024` |
| 18 — exact-logout closure documentation | Documentation-only; no fabricated RED or production change | `slice-18-full`: **519/6304**, exit 0/stderr 0. ADR-0019/status/traceability/ledger recorded the guard order, verified counts, direct-guard-only limit, M3 deferral, and the then-current fresh-review requirement | **519/6304** | `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` |
| 19 — publication reconciliation | Documentation-only; no fabricated RED or production/test change | `slice-19-pre-full`: **519/6304**, exit 0/stderr 0 before edits; post-edit `slice-19-full` and post-commit `final-publication-doc-full` are recorded in gitignored evidence/final return | **519/6304** | `f0922026e4babb08bb1d0862d6aa933227174787` — D1-rejected, PUSH AUTHORIZATION: NO, not authorised as a tip |
| 20 — D1 ancestry correction | Documentation-only; no fabricated RED or production/test change | `slice-20-pre-full`: **519/6304**, exit 0/stderr 0 before edits; post-edit `slice-20-full` and post-commit `slice-20-final-full` are recorded in slice-20 evidence/final return | **519/6304** | This local correction; exact SHA is recorded after commit in `task-8-redo-slice-20-evidence.md` and the final return |

### Current remediated contract and limits

- **I1:** `CsrfTokenProvider` owns one generation object rotated only by genuine
  `Kernel::handle()` start. Scope entry/exit and manual reopen do not rotate it.
  `WorkingStateStore` captures that object at admission and uses `WeakMap<object,true>`
  for closure markers. Distinct Request instances cannot bypass a closed generation;
  a later genuine generation can write with the same cookie/CSRF/revision. No unbounded
  generation-history array exists.
- **I2 expiry:** `enforceExpiry(false)` performs fresh/corrupt/future/expired cleanup
  without touching valid unexpired activity. The working-state guard runs next, then
  `touchActivity()` rechecks inclusive boundaries through legacy default
  `enforceExpiry()` before mutation. Expired-corrupt state is regenerated before
  validation; surviving unexpired corrupt state is rejected with timestamps preserved.
- **I2 logout:** non-array state is rejected before the exact `POST /logout` early return;
  only that route's array-valued working-state validation is skipped. Expiry cleanup,
  CSRF validation, and checked `destroyCurrentSession()` remain mandatory. Surviving
  UNEXPIRED corrupt ARRAY state with valid CSRF can be destroyed; invalid/missing CSRF is
  rejected without destruction; retired cookies cannot resurrect it. Expiry regeneration
  precedes CSRF and can clear expired credentials, so successful logout is NOT promised
  for expired credentials. Lookalike paths and wrong methods remain guarded.
- **M1:** non-array superglobals map to fixed `invalid_state` before bootstrap
  `array_key_exists` and store `array_keys`/`validateBeforeExpiry()`. In the composed
  bootstrap closure the guard now precedes the exact `POST /logout` return, so scalar/
  integer/object values are rejected on exact logout AND ordinary GET; only array-valued
  working-state validation is bypassed for logout. Evidence uses direct real store validation
  and the actual composed closure. **No native-file/full-kernel non-array route was
  established**, no production fault hook was added, and no such end-to-end claim is made.
- **M2:** public store results contain restored InputSnapshot and fixed metadata only,
  not raw `snapshot_json`. Private CAS/storage retains canonical bytes; the harness uses
  private native/test-boundary comparisons and boolean exclusion evidence, never raw JSON
  in stdout.
- **M3 (historical storage-increment limit):** production controller-phase
  `WorkingStateException` → Response mapping for CAS/admission/close UNKNOWN was **NOT implemented
  or verified** in this storage-only increment and was a mandatory entry item before real controllers.
  Subsequent Task 3 slice-3A `e6f0f0e` mapping has only the scoped ADR-0020 status; no current
  production route reaches its catch and real store-driven controllers remain Task 5. Harness catches
  and pre-expiry headers are not proof of production mapping; the original explicit deferral was the
  chosen safe disposition at that increment.
- **M4:** `run()` registrar PHPDoc now includes argument four `WorkingStateStore` and
  retains the legacy three-argument compatibility note. ADR-0019, status, traceability,
  and this ledger describe only actual local evidence and remaining deferrals.
- Real browser timer debounce, wire-cookie/real-browser behavior, and real end-to-end
  anonymous calculation remain deferred to Tasks 5/9. Exact `d3a29b3` storage-increment
  acceptance/publication is feature-only; whole Task 8/M2, target-host evidence, and M4 entry are
  not claimed. Slice-19 exact `f0922026` was D1-rejected/not authorised as a tip; slice 20 was then
  local pending fresh exact-SHA review/authorization; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication. No mutation testing was performed.

### Post-ledger verification

- `/tmp/openwealth-task8-redo-slice-15-final-full.txt`: **518 tests/6288 assertions**,
  exit 0/stderr 0 after the remediation matrix was appended.
- All four `slice-15-fixture-*` scripts exited 0 with empty stderr and explicit exit
  sidecars: reference derivation printed three verified boundary markers; mortgage
  derivation reported **5/5** capacity checks; annuity verification printed **9/9**
  zero-delta rows; mortgage verification reported **5/5** cross-runtime checks with
  residual/month-6 deltas **0/0**. These are regression checks only; no engine or fixture
  source changed. A final commit-time full run and post-commit focused/fixture repeats
  are preserved in the gitignored evidence and final return.

### Slice 17/18 exact-logout closure verification

- `/tmp/openwealth-task8-redo-slice-17-red.txt`: **44 tests/631 assertions/1 failure/
  0 errors, exit 1/stderr 0**. The actual-composed-closure test proved ordinary GET
  rejection first, then failed for the intended reason: exact logout returned instead of
  rejecting non-array state. This was not a setup error.
- `/tmp/openwealth-task8-redo-slice-17-green.txt`: **44/643, exit 0/stderr 0** after moving
  only the existing bootstrap `is_array($_SESSION)` guard before the exact-logout return.
  `/tmp/openwealth-task8-redo-slice-17-session-boundary.txt`: **20/448, exit 0/stderr 0**.
  `/tmp/openwealth-task8-redo-slice-17-full.txt`: **519/6304, exit 0/stderr 0**.
- Scalar/integer/object probes now prove fixed `invalid_state`/`REJECTED` on exact logout
  and GET. Existing surviving-unexpired valid-CSRF ARRAY-corrupt logout, invalid/missing
  CSRF, retired-cookie, expiry, and lookalike controls remain green. The evidence is direct
  real composed-guard evidence only; no native-file/full-kernel non-array route is claimed.
- Slice 18 changes documentation only and has no fabricated RED. Its literal full-suite log
  is `/tmp/openwealth-task8-redo-slice-18-full.txt`: **519/6304, exit 0/stderr 0**. The exact
  documentation commit SHA and final exact-HEAD focused/fixture repeats are recorded in the
  gitignored evidence and final return. At slice 18, M3 controller-phase mapping, whole Task
  8/M2, browser/wire/end-to-end calculation, independent acceptance, target-host evidence, and
  push authorization remained unclaimed. Exact `d3a29b3` subsequently received storage-only
  acceptance/publication. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` was
  D1-rejected/not authorised as a tip; slice 20 was then the new local correction requiring fresh review; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication.

### Slice 19 D1 rejection and historical slice 20 correction (subsequent publication recorded below)

- Live feature was `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` at that storage publication; current live feature is `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` (see below); main remains
  `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Exact `d3a29b3` storage-increment acceptance and
  feature-only publication remain limited to that SHA; whole Task 8/M2 remain unaccepted.
- **Task 4 separately:** rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held
  `492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate HEADs/tips. Both are
  reachable ancestors of `d3a29b3` (**27/19 later commits**), neither is reachable from main.
  `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and `0db21403a77cb428eebaf33ea4ce3cdddb07a428`
  are also reachable ancestors of `d3a29b3`, not main; their historical candidate/review status is
  not tip acceptance.
- **Task 8 separately:** rejected `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and
  `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` were not authorised as candidate HEADs/tips. Both are
  reachable ancestors of `d3a29b3` (**9/2 later commits**), neither is reachable from main.
  **Ancestor reachability is not acceptance.** Old-line `8de2f7795556f6751b9856ac2a213570df61de5e`,
  `33dd1202481112440165636703129b5d23b1729e`, and `d1d7100b511b5a554699340289153ddfa03f8c8a`
  are reachable from neither current live feature `e6f0f0e` nor main and are not clean-redo ancestry.
- Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` was rejected for D1, received
  **PUSH AUTHORIZATION: NO**, and was not authorised as a tip. At that historical point slice 20 was the new local documentation
  correction pending fresh independent exact-SHA review/authorization; corrected exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication. Therefore `f0922026` is reachable ancestry only, not acceptance; the D1 rejection remains recorded.
- Whole Task 8/M2, real browser timer debounce, wire-cookie/real-browser behavior, and real
  end-to-end anonymous calculation remain unaccepted/deferred to Tasks 5/9. M3 production
  controller-phase `WorkingStateException` → Response mapping was unimplemented/unverified at that storage increment; subsequent Task 3 slice-3A `e6f0f0e` mapping has only the scoped ADR-0020 status, no current production route reaches its catch, and real store-driven controllers remain Task 5. Non-array evidence is direct composed-guard only;
  expired-credential logout success is not claimed; local PHP 8.6.1 CLI is not target-host/external
  evidence. M4 entry remains blocked. Six Task 1 Minors and the Task 2 legacy-harness disclosure
  Minor remain open; external-review and ALL-INKL/hosting limits are unchanged. No main, whole-M2,
  M4, external/hosting, production-readiness, security-certification, or GDPR acceptance is claimed.
- Slice 20 changes only the four tracked documents and has no fabricated RED. Pre-edit
  `/tmp/openwealth-task8-redo-slice-20-pre-full.txt` passed **519 tests/6304 assertions**, exit
  0/stderr 0 using `export PATH="/opt/homebrew/bin:$PATH"` and `php bin/test`. Post-edit
  `slice-20-full` and post-commit `slice-20-final-full` sidecars, the exact publication diff and its
  SHA-256, runtime-tree equality, grep results, new HEAD, and clean status are recorded in
  `.superpowers/sdd/2026-12-31-milestone-2-initial-usable-application/task-8-redo-slice-20-evidence.md`
  and appended to `task-8-tdd-redo-evidence.md` after commit.
- Slice 20 subsequently received fresh independent exact-SHA review with zero findings and explicit
  exact-SHA feature-only push authorization for `d73930b43c5ac3a266bb431271df91b3e9267a68`; that SHA
  was pushed and verified. Current work is Task 3 slice 3D and whole-Task-3 review as recorded in the
  current Task 3 entry below, followed only after that gate by **Task 5 → 6 → 7 → 9**.

## M2 Task 3 accessible presentation — current scoped entry (3A published; 3B/3C local; 3D in progress)

- **Current refs:** Task 3 slice 3A exact `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` was independently accepted and pushed feature-only at `2027-01-01T21:29:36.121Z`; post-push verification at `2027-01-01T21:29:44.891Z` found live feature exactly `e6f0f0e` and main unchanged at `5109e60f3161a3ef1ad8be0257e1894a54e048df`. The push fast-forwarded `d73930b..e6f0f0e`. Documentation correction `d73930b43c5ac3a266bb431271df91b3e9267a68` had previously been accepted with zero findings and pushed feature-only; rejected slice-19 `f0922026e4babb08bb1d0862d6aa933227174787` is reachable ancestry only, not acceptance. The local implementation HEAD through 3C2 is `7225c6ac8888f960b72911d90a899071033b460d`; the 3D documentation increment is additional local history, unpushed and not independently accepted for 3B/3C/3D.
- **Evidence location:** chronological details and log names are in `.superpowers/sdd/2026-12-31-milestone-2-initial-usable-application/task-3-report.md`; slice contracts are in `task-3-addendum.md`, `task-3b-addendum.md`, `task-3c1-addendum.md`, and `task-3c2-addendum.md`; 3A acceptance/publication records are `task-3-slice-3a-independent-acceptance.md` and `task-3-slice-3a-publication.md`. These are local evidence records, not independent external evidence.

### Slice 3A review/remediation history — older tips were not authorised

| Candidate | Observed result and review state |
|---|---|
| `5a4deddd448e7cf977a1b4a9c6f58ae581ec32bf` | Initial local mapper/Kernel/translations/probe; full **525/6698**. Controller found reason-derived outcome could downgrade non-close `UNKNOWN` or rewrite close `REJECTED`; not authorised. Fixed by explicit outcome passthrough in `566c4b2`. |
| `566c4b2f1ed96ba9e5db57dd4e7fcce7ade29a32` | Full **527/6798**. Independent turn 1 accepted production/mapping/TDD scope but returned Important F-1 for loose security-header evidence and deferred Minors F-2/F-3/F-4; whole Task 3/8 NO and PUSH NO. |
| `48f76b886ce54771a93dc058483b29c8251ab6c9` | Test-only exact header predicate/negative controls; full **541/6866**. Independent turn 2 closed original F-1 but found residual Important F-5 duplicate `frame-ancestors` false positive; PUSH NO. |
| `941e210264d17b5a2827e302658462b3ced8d71e` | Exactly-one duplicate rejection; full **548/6895**. Controller then found mixed-case duplicate bypass and comma/multi-policy ambiguity; not sent for acceptance and not authorised. |
| `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` | Case-insensitive directive-name counting, exactly one original trimmed lowercase `frame-ancestors 'none'`, comma rejection and all other exact header checks; full **557 tests/6928 assertions**, exit 0/stderr 0. Fresh independent archive: 228 files/181 PHP; focused proof 16/60, WorkingState 60/793, mapper unit 5/321, translator 7/252, protocol 6/45, SessionBoundary 20/448. F-1/F-5 YES, chronological TDD YES, zero new Critical/Important/Minor, local-CLI slice/mapping increment YES, whole Task 3/8 NO, exact-SHA feature-only push YES. Published as current live feature. |

The production 3A contract maps conflict/overflow/closed to 409, method to 405 with fixed `Allow: POST`,
admission to 403, close failure/warning to 500, and other allowlisted reasons to 422; codes are
`working_state.<reason>` with de/en parity, outcome passes through exactly, and the kernel decorates
once. **No current production route reaches the new catch.** Deferred F-2 non-store-natural
outcome/reason text, F-3 duplicated production/harness status map, and F-4 fixed `Allow: POST` scope
remain open. Do not push older 3A tips as candidates.

### Local 3B/3C implementation evidence — not independent acceptance

| Slice / exact HEAD | Literal full-suite result | Scope and evidence boundary |
|---|---|---|
| 3B renderer/partials `c7c3bca3bfaa4cc041484d788a7a87d37ddfd08a` | **577 tests/7059 assertions**, exit 0/stderr 0 | New contained `ViewRenderer`, chart-table and slider-field partials; chronological RED/GREEN and +20 PASS methods with zero prior changes recorded. Initial arbitrary-`InvalidArgumentException` disclosure and uncontained diagnostics were subsequently fixed, not retained as accepted behavior. |
| 3B containment hardening `00d0d3630d325c6c5580a99109dacc2ff45d15c2` | **583 tests/7103 assertions**, exit 0/stderr 0 | Only three fixed slider-contract messages propagate; other Throwables and unsuppressed diagnostics become fixed unchained `template rendering failed`, with buffer cleanup/handler restoration. +6 PASS methods, zero prior changes. Fatal-class errors, handler discipline, allowlist synchronization and realpath-require TOCTOU remain explicit limits. |
| 3C1 semantic layout/migration `9694a7383fe13fd28bf02e5e6d0a3f53c26b9cc0` | **601 tests/7291 assertions**, exit 0/stderr 0 | Semantic layout, content partials, de/en navigation keys, shared production renderer and optional ErrorController/NotFoundHandler paths. Initial custom-full-document wrapping defect was subsequently fixed. |
| 3C1 legacy compatibility `f0b2bce908cc49103e1aebb3d85f0be5c204965f` | **604 tests/7323 assertions**, exit 0/stderr 0 | Legacy direct-require behavior restored; custom full-document templates pass through untouched; `error.php` is dual-context. Default legacy output is structurally equivalent but not byte-pinned. +3 PASS methods, zero prior changes. |
| 3C2 local assets/interaction `7225c6ac8888f960b72911d90a899071033b460d` | **611 tests/7435 assertions**, exit 0/stderr 0 | Local mobile-first/focus/dark CSS and deferred value-only slider JS; no external/network/storage/eval/HTML-injection/financial authority. Focused LocalAssets 6/93, ViewRenderer 38/277, PresentationSmoke 3/38, ErrorController 9/117, NotFoundHandler 2/18, unit Http 114/1147, I18n 27/403, integration Http 176/3577. PASS-set diff exactly +7 methods, zero pre-existing changes. Static contrast light text/link/focus **17.40/6.67/6.67:1**, dark **16.44/8.89/8.89:1** against 4.5/3.0 thresholds; mathematical evidence only. |

### Slice 3D current evidence and next gate

- **Turn-1 scripted browser evidence is recorded** in relative SDD record `task-3d-browser-evidence.md`:
  exact candidate `7225c6ac`, fresh clean-commit archive 246 files, real headless Firefox 162.0.2 BiDi
  with loopback PHP `cli-server`, nine controller-inspected PNGs and sanitized logs. PASS is limited to
  readable light/dark slider/chart rendering at 320x800/1280x900, no measured horizontal overflow,
  computed theme colors, local CSS/JS loading, visible chart table/caption/scoped headers/text cells,
  scripted Tab order on synthetic slider and production `/`, real Enter skip-link activation to
  `MAIN#main-content`, real arrow/input two-way range/number sync with distinct names, and shared
  Translator/negotiator locale switching. **Painted focus visibility was NOT PERFORMED** because headless
  `document.hasFocus()` stayed false and even `:focus` failed (raw `outlineStyle:none`); this is neither
  a proven defect nor a pass. BiDi `emulation.setEmulatedMedia` was NOT PERFORMED (`unknown command`);
  dark/light used a disclosed profile pref verified by `matchMedia`. Human manual/screen-reader/WCAG
  review was NOT PERFORMED. Bounded headed turn 2 (`moz:headless=false`, fresh profile/`--no-remote`)
  re-confirmed Tab operability but OS focus was not obtained after launch, pointer click, or one disclosed
  `open -a Firefox` activation; `:focus`/`:focus-visible` stayed false, `outlineStyle` stayed `none`, and
  all eight before/after PNGs were byte-identical SHA-256 `4e93790c28e6cc4ead87faf202da6f15b56bd56d0f77be99a5dcf28151437ba8`
  and controller-inspected (`task-3d-focus-evidence.md`). Further AppleScript/osascript was not attempted
  due TCC/focus-theft risk; painted focus remains NOT PERFORMED, neither proven defect nor pass/universal limitation.
- **Open i18n review item:** candidate de/en dictionaries have no dedicated slider/chart/rate-label key;
  the synthetic slider reused `workload.rate_out_of_range` and displayed an error sentence as label despite
  valid value 40. These were test-only routes and no current production slider/chart route exists. The
  independent reviewer must decide whether meaningful-label coverage blocks foundation acceptance or belongs
  to real Task 5/7 surfaces; no unreviewed key was added. Chart cells have no visible borders and wrap at
  320px but remain readable without overflow. Cleanup was verified with no Firefox/PHP processes/listeners.
  All results are scripted browser/`cli-server` evidence with synthetic non-financial values, not human-
  manual, PHP 8.3/actual no-intl/other-ICU, Apache/production-SAPI, ALL-INKL/external-hosting,
  WCAG-certification, or whole-Task-3/8/M2 evidence.
- This 3D increment reconciles `docs/project-status.md`, `docs/execution-ledger.md`,
  `docs/requirements-traceability.md`, and `docs/architecture-decisions.md` (ADR-0020), including the
  subsequently accepted/published slice-20 `d73930b` and slice-3A `e6f0f0e` refs while preserving all
  historical rejection/ancestry facts. It is documentation-only and has no fabricated RED. Turn-1 and
  bounded headed turn-2 browser evidence is now incorporated, with painted focus still NOT PERFORMED.
  Final exact 3D HEAD and full-suite/fixture/lint/strict-header/clean-archive/asset/disclosure/diff
  results must be recorded in relative SDD evidence before review; no acceptance is claimed here.
- **Next:** finish honest 3D records with the headed OS-focus limitation and open i18n review item;
  commit the documentation
  increment with the required trailer; run literal full `php bin/test`, all four fixtures, changed/all-
  PHP lint and strict headers as applicable, clean-archive integrity, asset/disclosure checks and
  `git diff --check`; generate a review package from published `e6f0f0e` to final HEAD; obtain fresh
  independent whole-Task-3 exact-SHA review covering chronological TDD, scripted keyboard operability
  versus unconfirmed painted focus, the synthetic meaningful-label/i18n gap, actual browser/manual limits,
  F-2/F-3/F-4, whole Task 8 (expected NO), and exact-SHA feature-only push authorization. Push only if
  that review explicitly authorises the exact final SHA after clean/live-ref/fast-forward checks.
- Only after that gate: **Task 5 → 6 → 7 → 9**. Real store-driven controllers, browser timer debounce,
  wire-cookie/real-browser behavior and real end-to-end anonymous calculation remain required. Six
  Task 1 Minors and the Task 2 legacy-harness disclosure Minor remain open. M4 entry remains blocked
  pending integrated/verified M2 simulation, M3 versioned persistence and fresh entry review. No engine
  behavior/`EngineVersion`/`FINANCIAL_MODEL.md` change, main, whole-M2, external/hosting, production,
  security-certification, GDPR or ALL-INKL acceptance is claimed.
