# OpenWealth Project Status

- **Updated:** 2027-01-01T22:39:45.652Z (UTC) for M2 Task 3 slice 3D evidence/documentation reconciliation. Live feature is `e6f0f0e4d524b1350a05aa6bbf30943b49f30218`; main remains `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` remains D1-rejected/PUSH AUTHORIZATION: NO and was not authorised as a tip. Its corrected descendant, slice-20 exact `d73930b43c5ac3a266bb431271df91b3e9267a68`, was subsequently independently accepted with zero findings and published feature-only; `f0922026` is reachable ancestry only, not acceptance. Task 3 slice 3A exact `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` was also independently accepted and published feature-only. Local 3B/3C/3D candidate `7225c6ac8888f960b72911d90a899071033b460d` and its documentation increment are not independently accepted or published; whole Task 3, whole Task 8 and whole M2 remain unaccepted.
- **Current refs:** post-push evidence at `2027-01-01T21:29:44.891Z` verifies live `feat/milestone-2-initial-usable-application` exactly `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` and main unchanged at `5109e60f3161a3ef1ad8be0257e1894a54e048df`. The authorised non-force 3A push at `2027-01-01T21:29:36.121Z` fast-forwarded feature `d73930b..e6f0f0e`. The local 3B/3C/3D candidate has not been pushed and does not claim main, whole-M2, external/hosting, production, security-certification, or GDPR acceptance.
- **M2 branch:** Tasks 1 and 2 were previously published **feature-branch-only** (Task 2 publication HEAD `c57e852a0183d30df0fe1a3807af1fc18f538801` is historical, not the current live HEAD). Task 4 exact `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e` and Task 8 storage-increment exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` were independently accepted and published feature-only within their stated scopes. Documentation correction `d73930b43c5ac3a266bb431271df91b3e9267a68` and Task 3 slice 3A `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` subsequently received their own exact-SHA independent acceptance and feature-only publication; neither is whole-Task-3/8/M2 acceptance.
- **Task 4 ancestry (D1):** rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held `492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate HEADs/tips. Both are reachable ancestors of the later authorised `d3a29b3` feature tip, with **27 and 19 later commits respectively**; neither is reachable from main. `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and `0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also reachable ancestors of `d3a29b3`, not main; their historical candidate/review status is not tip acceptance. Ancestor reachability is not acceptance.
- **Task 8 ancestry (D1):** rejected `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` were not authorised as candidate HEADs/tips. Both are reachable ancestors of the later authorised `d3a29b3` feature tip, with **9 and 2 later commits respectively**; neither is reachable from main. Ancestor reachability is not acceptance. Separate old-line `8de2f7795556f6751b9856ac2a213570df61de5e`, `33dd1202481112440165636703129b5d23b1729e`, and `d1d7100b511b5a554699340289153ddfa03f8c8a` are not reachable from live feature `d3a29b3` or main and are not clean-redo ancestry.
- **Task state:** Tasks 1/2/4, the Task 8 storage increment, documentation correction `d73930b`, and Task 3 slice 3A `e6f0f0e` are accepted/published feature-only only within their reviewed scopes. Task 3 slices 3B/3C are implemented locally through `7225c6ac8888f960b72911d90a899071033b460d` with **611 tests/7435 assertions**, exit 0/stderr 0; slice 3D turn-1 and bounded headed turn-2 scripted browser evidence are recorded with painted focus still NOT PERFORMED; final exact-HEAD verification and a fresh whole-Task-3 exact-SHA independent review are the current gate. Only after that gate do Tasks 5 → 6 → 7 → 9 begin; real store-driven controllers, browser timer debounce, wire-cookie/real-browser behavior, and real end-to-end anonymous calculation remain required. Whole Task 3/8/M2, M3–M9 and M4 entry remain unaccepted/blocked, with no whole-M2, `main`, external/hosting, production-readiness, security-certification, or GDPR acceptance claimed. Six Task 1 Minor items, the Task 2 legacy-harness disclosure Minor, and Task 3 deferred F-2/F-3/F-4 remain open. The original M2 baseline was **56 tests/934 assertions**, and D-M2.1–D-M2.5 were owner-confirmed at `2026-12-31T23:47:28.988Z`.
- **Historical Task 4 rejection/remediation:** reviewer `/root/m2-task4-final-reviewer` denied authorization to push exact `4977260b35ff8ecb73670489b541ac206f219e2a` as a candidate tip, with **0 Critical / 4 Important / 1 Minor** and **PUSH AUTHORIZATION: NO**; publication-held `492de7de9e27b4e12962edcb42f82a83f79ad2be` was likewise not authorised as a candidate tip. Their current reachability is separate: both are ancestors of `d3a29b3` (**27/19 later commits**), neither is reachable from main, and ancestor reachability is not acceptance. Important 1–3 and the Minor received focused remediations. Independent review of capacity commit `0db21403a77cb428eebaf33ea4ce3cdddb07a428` returned **CLOSURE: YES** with no Critical/Important findings; its two Minor contract observations were remediated at `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df`. Those historical candidate/review states are not tip acceptance.
- **Historical Task 4 local progress (pre-`b17ab7b`):** slices 4A–4E, interim C1/I1–I3/Minor remediations, and final-review fixes existed through `810be7f`, `6c00d2c`, `18503d1`, `0db2140`, `3440bac`, `06b0a1a`, and `fa43f5a`. That candidate full suite passed **461 tests/5529 assertions, exit 0, stderr 0**. Engine `0.3.1` and exact-HEAD review/publication wording from that candidate are historical. `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and `0db21403a77cb428eebaf33ea4ce3cdddb07a428` are reachable ancestors of `d3a29b3`, not main; their historical candidate/review status is not tip acceptance. Current Task 4 acceptance/publication applies to exact `b17ab7b`, not whole M2/main or target-host acceptance.
- **M2 Task 8 storage-only increment (historical scope):** exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` was independently accepted for chronological TDD and storage only with **0 Critical/0 Important/0 Minor**, then published feature-only; live feature was `d3a29b3` at that publication and main was unchanged. Focused integration was **44/643**, Task 1 boundary **20/448**, and full suite **519/6304**. Non-array evidence remains direct composed-guard evidence only, not a native-file/full-kernel route; expired-credential logout success is not claimed; local PHP 8.6.1 CLI is not target-host/external evidence. Production controller-phase `WorkingStateException` → Response mapping was deliberately deferred at that storage increment; it was subsequently implemented and independently accepted only on the local-CLI slice-3A scope at `e6f0f0e`, with no current production route reaching the new catch. Whole Task 8/M2 remain unaccepted. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` remains D1-rejected/not authorised as a tip; corrected slice-20 exact `d73930b43c5ac3a266bb431271df91b3e9267a68` was subsequently accepted with zero findings and published feature-only, making `f0922026` reachable ancestry only.
- **M2 Task 3 current candidate:** published slice 3A `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` adds the fixed working-state error mapper/kernel catch and exact security-proof predicates; independent review returned F-1/F-5 closure YES, chronological TDD YES, zero new Critical/Important/Minor findings, local-CLI slice/mapping increment YES, whole Task 3/8 NO. Its fresh archive passed **557 tests/6928 assertions** across 228 files/181 PHP. Local 3B renderer/partials, containment hardening, 3C1 semantic layout/migration and legacy compatibility, and 3C2 local assets/interaction now end at `7225c6ac8888f960b72911d90a899071033b460d`, full **611 tests/7435 assertions**, exit 0/stderr 0. These 3B/3C results are local candidate evidence, not independent acceptance or publication. Static contrast ratios are light text/link/focus **17.40/6.67/6.67:1** and dark **16.44/8.89/8.89:1** against 4.5/3.0 thresholds; they are mathematical checks, not real-browser or WCAG-certification evidence.
- **M2 Task 3 slice 3D scripted browser evidence (turns 1–2):** a fresh clean-commit archive of `7225c6ac` contained 246 files. Real headless Firefox 162.0.2 BiDi using PHP `cli-server` produced nine controller-inspected screenshots and sanitized logs; relative SDD records: `task-3d-browser-evidence.md` and `task-3d-focus-evidence.md`. PASS evidence is limited to readable light/dark slider/chart rendering at 320x800 and 1280x900, no measured horizontal overflow, matching computed theme colors, loaded local CSS/JS, visible chart table/caption/scoped headers/text cells, scripted keyboard Tab order on the synthetic slider and production `/`, real Enter skip-link activation to `MAIN#main-content`, real arrow/input two-way range/number synchronization with distinct names, and shared Translator/negotiator locale switching. **Painted focus visibility was NOT PERFORMED**: headless `document.hasFocus()` remained false, even `:focus` did not match, and raw `outlineStyle` was `none`; this is neither a proven candidate defect nor a pass. BiDi `emulation.setEmulatedMedia` was also NOT PERFORMED (`unknown command`); dark/light used a disclosed Firefox profile pref verified by `matchMedia`. Human manual/screen-reader/WCAG review was not performed. An open i18n review item remains: no dedicated slider/chart/rate-label key exists, so the synthetic slider reused `workload.rate_out_of_range` and displayed an error sentence as its label despite valid value 40; these were test-only routes and no current production slider/chart route exists. The independent reviewer must rule on that gap. The bounded turn-2 headed Firefox attempt (`moz:headless=false`, fresh profile/`--no-remote`) re-confirmed Tab operability but did not obtain OS focus after launch, pointer click, or one disclosed `open -a Firefox` activation; `:focus`/`:focus-visible` stayed false, `outlineStyle` stayed `none`, and all eight before/after screenshots were byte-identical SHA-256 `4e93790c28e6cc4ead87faf202da6f15b56bd56d0f77be99a5dcf28151437ba8` and controller-inspected. Further AppleScript/osascript was not attempted because of TCC/focus-theft risk, so painted focus remains NOT PERFORMED rather than a proven defect, pass, or universal limitation. Cleanup was verified with no Firefox/PHP listeners or processes remaining. All results are scripted browser/`cli-server` evidence with synthetic non-financial values, not human-manual, Apache/production-SAPI, ALL-INKL/external-hosting, WCAG-certification, or whole-Task-3/8/M2 acceptance.

Task 4 focused evidence includes AcquisitionDerivation **18/87**, AcquisitionCostCalculator
**6/18**, InputSnapshotValidator **21/84**, MoneyInput **10/30**, MortgageCapacity **17/195**,
MortgageCapacityResult **12/75**, MortgageResidualResult **13/30**, and JSON codec **6/57**.
Directories: Household **44/163**, Property **56/264**, Investment **15/65**, Model **50/190**,
and Mortgage **61/1082**. Independent reference and capacity derivations, `verify_annuity.py`,
and `verify_mortgage_capacity.py` all exited 0 with empty stderr; the PHP/Decimal residual
and month-6 deltas were both exactly **0**. These are local PHP 8.6.1 CLI results, not
target-host evidence; exact-SHA independent acceptance/publication is recorded separately above.

M1 delivered monthly financial primitives. The §72 integrated household simulation
is confirmed for M2 under D-M2.1. The master design remains a draft; this decision
is not represented as master-design approval or as an M2 implementation claim.

## M1 audit remediation

- F3–F4, `84fcc34` — assertion and test-discovery safeguards.
- F1, `057fb65` — checked monetary arithmetic and finite results.
- F2, `df7da12` and `013eb55` — stable annuities and near-zero half-cent regressions.
- F5 — project-state, decision-history, and requirement-mapping reconciliation.
- Historical candidate evidence at `013eb55`: 55 tests/929 assertions and nine
  80-digit decimal schedules covering 1,359 postings. This is not integrated-SHA evidence.
- Integrated merge `42be3af`: 55 tests/929 assertions, exit 0; `verify_annuity.py`
  exit 0 with nine schedules/1,359 postings; empty fixture target exit 1 and
  explicit `--allow-empty` exit 0.
- Release candidate `13eeb3a`: 56 tests/934 assertions, exit 0; the same decimal
  and runner-exit checks pass. The isolated FAIL-path meta-test reports the exact
  inner result `Tests: 2, Assertions: 2, Failures: 1, Errors: 0`, exit 1, with
  sibling continuation and guarded setup cleanup.
- Task review is clean after fix round 1/5. The controller independently reproduced
  focused RunnerTest 6 tests/39 assertions and fixture cleanup at `602fc60` and
  `13eeb3a`. One Minor line-anchoring observation is deferred to whole-branch triage.

## M1 commit history (Task 8 onward)

Task 8 commit: `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45` (`1dd6f9c`),
“docs: independent reference fixtures, financial model doc, threat model draft, and
project state”. Its parent/BASE was
`a716ac3ab640744b4f74cbbcf594e4d2fa27aee6`.

| Commit | Change |
|---|---|
| `536c55ea1c91d48a4fb4607544a2bb276e5f8610` | docs: project-state self-containment — in-repo review rulings log, reference scrub, status update, five documentation precision fixes (docs/comments only) — the cleanup pass |
| `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf` | docs: state both guard-equality mechanisms (review ruling 13) + underflow characterization case |
| `4d0ab07b6636cf66167200c22e91ec1d2909ec63` | docs: correct generate() guard reachability claim (review ruling 12) + reachability characterization test |
| `d4dfe0c06be9afe3749b3a07a44adae1ee8ed3bf` | refactor: amortisation engine hardening (finite-rate guards, branch coverage, posting-logic dedup decision) — Task 9 |
| `cccd203687b4f5dc2d9556c60233925eef6b74ee` | docs: fix Task 8 documentation review findings |
| `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45` | docs: independent reference fixtures, financial model doc, threat model draft, and project state — Task 8 |
| `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6` | docs: extend Task 9 non-finite guards to AcquisitionCostCalculator |
| `8766562835ce73e8dd1550581a88d6a0277c51d7` | feat: balance sheet net wealth invariant and acquisition cost calculator (fixture B) |
| `0c40f2d675211861bcb18f85f7d2184ba6868a24` | docs: extend Task 9 non-finite guards to all engine classes |
| `462babbdc0b42b81923e5711754a87957fe99f3f` | feat: inflation adjustment (real return and real value, fixture C) |
| `ae843bcf0efcfdf5b00833afa99ed7d5b08f114d` | feat: investment compounding projector with end-of-month contributions |
| `30213cad2e55f0473c6dac7b0ed7761a9a8acda0` | docs: add Task 9 — amortisation engine hardening |
| `b9cb2a8c43196bf85cb53ebdd2c03307fd035a94` | feat: amortisation schedule generator with reconciliation invariants and negative-amortisation detection |

Commit subjects above are paraphrased where the original subject referenced
git-ignored working notes; the git history itself is unchanged. The review rulings
referenced above are recorded in `docs/architecture-decisions.md`, "Review rulings log".
The full Task 1–9 identifiers and per-task evidence are in `docs/execution-ledger.md`.
Task 9 plan amendments are recorded in
`docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`.

## Verification status

| Command / check | Observed result (2026-12-31 UTC) |
|---|---|
| `php bin/test` (full suite at cleanup commit `536c55e`, re-run after the cleanup-pass edits) | Tests: 44, Assertions: 851, Failures: 0, Errors: 0; exit 0 |
| `php bin/test` at `8cd6e3d` (parent of cleanup commit `536c55e`) | Tests: 44, Assertions: 851, Failures: 0, Errors: 0; exit 0 |
| `php bin/test` at `4d0ab07` (ruling-12 correction) | Tests: 44, Assertions: 850, Failures: 0, Errors: 0; exit 0 |
| `php bin/test` at `d4dfe0c` (Task 9 hardening) | Tests: 43, Assertions: 848, Failures: 0, Errors: 0; exit 0 |
| `php bin/test` at `cccd203` (Task 8 doc fix) | Tests: 37, Assertions: 799, Failures: 0, Errors: 0; exit 0 |
| Pre-Task-8 `php bin/test; echo "exit=$?"` | Tests 36, Assertions 785, Failures 0, Errors 0; exit 0 |
| `php bin/test tests/unit/Fixtures` | Tests 1, Assertions 14, Failures 0, Errors 0; exit 0 |
| Post-fixture `php bin/test; echo "exit=$?"` | Tests 37, Assertions 799, Failures 0, Errors 0; exit 0 |
| `/usr/bin/python3 tests/fixtures/derive_reference_values.py` | Expected values printed; explicit comparison matched 35/35 stored fixture fields, plus the zero-return identity 1600000 |

Per-commit totals above were re-verified during the cleanup pass by read-only
`git archive` extraction of each commit. There are no outstanding test failures in the
current suite. This is local PHP 8.6 evidence (8.6.1 at cleanup-pass time), not
target-host verification.

## Completed M1 tasks (historical)

| Task | State | Primary commit(s) |
|---|---|---|
| 1. Repository and test framework | Done, including runner fixes (review rulings 6–7) | `25a27a054d681bd42912375c5adaf0ebc0a541fa`, `b16c1e179a093ee6bc7a4fc83faccdc097ec5f0b` |
| 2. Versioning and rounding | Done | `231295e4308f68d8b22b0f440e99f8e72659a292` |
| 3. Annuity calculator | Done | `52e9e108dc09d06d0c8827c794b2934a05149082` |
| 4. Amortisation generator | Done | `b9cb2a8c43196bf85cb53ebdd2c03307fd035a94` |
| 5. Investment projector | Done | `ae843bcf0efcfdf5b00833afa99ed7d5b08f114d` |
| 6. Inflation adjuster | Done | `462babbdc0b42b81923e5711754a87957fe99f3f` |
| 7. Net wealth and acquisition costs | Done | `8766562835ce73e8dd1550581a88d6a0277c51d7` |
| 8. Fixtures, model documentation, project state | Done at task level; documentation review fixes applied | `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45`, fix `cccd203687b4f5dc2d9556c60233925eef6b74ee` |
| 9. Amortisation engine hardening | Done, review-clean after fix rounds 1–2 (review rulings 12–13) | `d4dfe0c06be9afe3749b3a07a44adae1ee8ed3bf`, `4d0ab07b6636cf66167200c22e91ec1d2909ec63`, `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf` |

## M2 Task 8 anonymous working-state storage redo — accepted/published storage increment only

**Publication state at the storage increment:** independent generic execution review accepted chronological TDD and the storage increment for exact `d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241` with **0 Critical/0 Important/0 Minor** and authorised only that SHA on the feature branch. The non-force push fast-forwarded `b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e..d3a29b3dc31d2a2fc9244e7d6201d7e5ce7f3241`; post-push live feature was exactly `d3a29b3`, and main remained `5109e60f3161a3ef1ad8be0257e1894a54e048df`. Task 4 exact `b17ab7b` was already independently accepted/published feature-only before this redo. These are not whole-Task-8/M2, main, M4, external/hosting, production-readiness, security-certification, or GDPR acceptance. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` remains D1-rejected/PUSH AUTHORIZATION: NO and was not authorised as a tip. Corrected slice-20 exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding acceptance and feature-only publication; Task 3 slice 3A exact `e6f0f0e4d524b1350a05aa6bbf30943b49f30218` is the current live feature as recorded above.

**Current D1 ancestry correction:** Task 4 rejected `4977260b35ff8ecb73670489b541ac206f219e2a` and publication-held `492de7de9e27b4e12962edcb42f82a83f79ad2be` were not authorised as candidate tips; both are reachable ancestors of `d3a29b3` (**27/19 later commits**), neither is reachable from main. Task 8 rejected `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` and `aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` were not authorised as candidate tips; both are reachable ancestors of `d3a29b3` (**9/2 later commits**), neither is reachable from main. Ancestor reachability is not acceptance. `fa43f5ad1c1bf5bad34c14d6c7be619b4fdad2df` and `0db21403a77cb428eebaf33ea4ce3cdddb07a428` are also Task 4 ancestors of `d3a29b3`, not main; their historical candidate/review status is not tip acceptance. Old-line `8de2f7795556f6751b9856ac2a213570df61de5e`, `33dd1202481112440165636703129b5d23b1729e`, and `d1d7100b511b5a554699340289153ddfa03f8c8a` are reachable from neither current live feature `e6f0f0e` nor main. Evidence: Task 8 reachability history in `docs/execution-ledger.md`.

### Historical implementation and verification evidence

The assigned clean worktree started at exact base
`b17ab7bd55be24ca6d8e671ae3a3735d1fc0775e`; the controller baseline was **461
tests/5529 assertions**. Original storage code/test HEAD was
`d75494770878abf27ed35d00f872d738fe42e931`; remediated code/test HEAD was
`d0e90188aa47cf9fa52353f7442bd2e1487df024`, followed by accepted documentation HEAD `d3a29b3`.
ADR-0019 and the execution ledger record the
actual behavior and chronological evidence. The implementation reuses Task 1 private
native files sessions and strict cookie configuration, restricts session keys, composes
one canonical validator/codec/store graph, and leaves Domain and engine code unchanged.

Verified behavior includes complete and valid-incomplete canonical round trips; float,
provenance and unknown-value preservation; mode/locale switches and mode-only initial
state; null-preserve/no-clear semantics; stale CAS and no-op revisions; checked revision
and client-sequence caps; oversized/non-canonical/unknown-key rejection; admission/CSRF
ordering; cross-client isolation; inclusive idle/absolute expiry; logout and retired-
cookie cleanup; count-only canary/no-backup scans; close-on-stale/corrupt exits; fixed-
safe close failure/warning UNKNOWN outcomes; failed-close retry and manual-reopen
rejection; legacy three-argument registrar compatibility; and default native-close
composition. A real separate-process proof commits revision 2 while revision-1 process
A is blocked after its checked close inside the simulation spy; A's response is stale
and only revision 2 remains.

Pre-documentation verification on local **PHP 8.6.1 CLI** at
`2027-01-01T18:30:14.438Z` (UTC):

- Focused protocol **5 tests/27 assertions**, working-state codec **5/51**, revision
  **4/52**, native integration **32/451**, and existing JSON codec **6/57**; every target
  exited 0 with empty stderr.
- Full `php bin/test`: **507 tests/6112 assertions, exit 0/stderr 0**. An earlier wrapper
  mistakenly supplied `bin/test` as a test target; that invalid 0-test runner error is
  preserved separately and is not counted as product evidence.
- All four fixture scripts exited 0 with empty stderr. Mortgage derivation reported
  **5/5** independent capacity checks; annuity verification printed **nine zero-delta
  rows**; mortgage verification reported **5/5** cross-runtime checks with residual and
  month-6 deltas **0/0**. Reference derivation verified its printed reverse-only/
  neither-direction, forward-overflow/reverse-match, and extreme-rate boundaries.

### Historical independent-review remediation — slices 10–18 before d3a29b3 acceptance

The independent verdict on `ab80dfc72c67b2122aa8112bfa6a3279aba4f20e` was chronological
TDD **YES**, storage **NO**, whole Task 8 **NO**, push **NO**, with two Important and four
Minor findings. Each finding was verified against current source; none was disputed.
The reviewer denied authorization to push exact `ab80dfc` as a candidate tip; it is nevertheless a reachable ancestor of `d3a29b3` (**9 later commits**), not main, and reachability is not acceptance. A subsequent independent execution review of
`aa5883dfe39cee5cbd4c09cbb7b76b3d4d62a3f1` returned chronological TDD **YES** with
**0 Critical/0 Important/1 Minor**; storage and push remained NO for its sole exact-logout
non-array guard-ordering finding. The reviewer likewise denied authorization to push exact `aa5883d` as a candidate tip; it is a reachable ancestor of `d3a29b3` (**2 later commits**), not main, and reachability is not acceptance. That finding was confirmed against source at the time and
was remediated locally by slice 17 before the later exact `d3a29b3` acceptance.

- **I1 / slice 10 (`cd40f32`):** closure markers now use a `WeakMap` keyed by the shared
  CSRF provider generation rotated only at genuine `Kernel::handle()` start. A manual
  reopen plus provider restoration and a distinct `Request::fromGlobals()` in the same
  generation is rejected with one close. Two genuine kernel handles in one PHP process
  prove rotation and allow a later same-cookie/CSRF/revision write at revision 2.
- **I2 / slices 11–12 (`451b1ef`, `52d2a04`):** no-touch expiry cleanup now precedes
  working-state validation; a rechecked activity touch follows it. Idle/absolute
  expired-corrupt state regenerates before validation, while surviving unexpired corrupt
  state is rejected with timestamps preserved. For array-valued state, exact `POST /logout`
  alone skips working-state validation: surviving UNEXPIRED corrupt ARRAY state with valid
  CSRF can be destroyed, invalid/missing CSRF remains a 403 without destruction, and retired cookies cannot
  resurrect state. Expiry regeneration precedes CSRF and can clear expired credentials;
  successful logout is not promised for expired credentials.
- **M1 / slice 13 (`2214b7d`):** non-array superglobals map to fixed `invalid_state` in
  the real store and composed bootstrap guards. These are direct real guard probes, not
  a claimed native-file/full-kernel non-array route; no production fault hook was added.
- **M2 / slice 14 (`eb69901`):** public results no longer expose raw `snapshot_json`.
  Canonical evidence uses the private native/test boundary and boolean exclusion checks;
  restored InputSnapshot, float, and provenance round trips remain green.
- **M1 exact-logout ordering / slice 17 (`d0e9018`):** the actual-composed-closure RED was
  **44 tests/631 assertions/1 failure, exit 1**, because exact logout returned instead of
  rejecting non-array state. Moving only the existing `is_array($_SESSION)` guard before
  that return produced GREEN **44/643**. Scalar/integer/object values now receive fixed
  `invalid_state`/`REJECTED` on exact logout and ordinary GET; array-valued corrupt-logout,
  CSRF, retired-cookie, expiry, and lookalike behavior is unchanged. This is direct real
  composed-guard evidence only, not a native-file/full-kernel non-array route.

Remediated focused integration is **44 tests/643 assertions**, the separate Task 1
SessionBoundaryTest control is **20/448**, and full suite is **519 tests/6304 assertions**,
all exit 0/stderr 0 on local PHP 8.6.1 CLI. **M3 is deliberately deferred:** production
controller-phase `WorkingStateException` → Response mapping for CAS/admission/close UNKNOWN
is not implemented or verified here and is mandatory before Tasks 3/5 expose real
controllers. Harness catches and pre-expiry headers do not prove that mapping. Slice 15
corrects the `run()` registrar PHPDoc (review M4); slices 16 and 18 are documentation-only.
At slice 18, fresh exact-SHA review remained required; exact `d3a29b3` subsequently received
independent storage-increment acceptance and feature-only publication. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787` was D1-rejected and was not authorised as a tip; corrected slice-20 exact `d73930b43c5ac3a266bb431271df91b3e9267a68` subsequently received zero-finding independent acceptance and feature-only publication, so `f0922026` is reachable ancestry only, not acceptance.

This is **not whole Task 8 or whole M2**. Real browser timer debounce, wire-cookie/
real-browser behavior, and real end-to-end anonymous calculation remain required in
Tasks 5/9; Task 3 slice 3D supplies only its actual presentation-browser evidence and
does not close those store-driven flows. The freshness predicate is not server-currency proof across tabs. Task 1
pre-controller C/COMPLETE telemetry excludes controller-phase native close; `RouteWorkload`
bounds simulation work, not native session I/O. Native close serializes the whole
admitted session, including Task 1 activity/CSRF changes. Canary evidence is limited to
isolated count-only scans, not a host-wide forensic proof. New focused tests use the new
redacted harness; the existing legacy-harness disclosure Minor remains open.

No mutation testing was performed. Initial implementer self-review was not independent
acceptance. Task 8 review denials for `ab80dfc` and `aa5883d` were exact-tip denials, not
current reachability claims: both are reachable ancestors of `d3a29b3` (**9/2 later commits**),
neither is reachable from main, and ancestor reachability is not acceptance. Exact `d3a29b3`
is independently accepted and published feature-only. Slice-19 exact `f0922026e4babb08bb1d0862d6aa933227174787`
was rejected for D1 and was not authorised as a tip; corrected descendant `d73930b43c5ac3a266bb431271df91b3e9267a68`
was subsequently accepted and pushed feature-only, so `f0922026` is reachable ancestry only,
not acceptance. Non-array evidence is direct composed-guard evidence only, expired-credential
logout success is not claimed, and these local CLI results are not PHP 8.3, real-SAPI, browser,
Apache, ALL-INKL, target-host, production-readiness, hosting, security-certification, or GDPR evidence.

## Next action

Task 3 slice-3D turn-1 and bounded headed turn-2 artifacts have been inspected and recorded with
their actual limits. OS focus was not obtained through safe bounded scripted means, so painted focus
remains **NOT PERFORMED**; no further focus-stealing automation will be attempted. Complete the final
documentation reconciliation, including the open synthetic translation-key gap and unsupported BiDi
media-emulation item, then run the
literal full suite, all four fixtures, lint/strict-header, clean-archive, asset/disclosure and diff
checks. Obtain a fresh independent whole-Task-3 exact-SHA review that rules on chronological TDD,
scripted keyboard operability versus unconfirmed painted focus, the meaningful-label/i18n gap,
deferred F-2/F-3/F-4, whole Task 8 (expected NO), and exact-SHA feature-only push authorization.
No push occurs without a fresh explicit YES for the exact final HEAD and live-ref/fast-forward
verification. Slice-19 `f0922026` remains D1-rejected; its accepted/published corrected descendant
`d73930b` makes it reachable ancestry only, not acceptance.

Task 4 and Task 8 history remain separate. Task 4 rejected `4977260` and publication-held
`492de7de` were not authorised as candidate tips; both are reachable ancestors of `d3a29b3`
(**27/19 later commits**), neither is reachable from main. Task 8 rejected `ab80dfc` and `aa5883d`
were not authorised as candidate tips; both are reachable ancestors of `d3a29b3` (**9/2 later
commits**), neither is reachable from main. Ancestor reachability is not acceptance. Old-line
`8de2f779`, `33dd1202`, and `d1d7100b` are reachable from neither live feature `e6f0f0e` nor main
and are not clean-redo ancestry.

Only after the whole-Task-3 gate does work proceed **Task 5 → 6 → 7 → 9** under strict TDD,
focused RED/GREEN evidence, full regression, and exact-SHA independent review. Slice-3A controller-
phase `WorkingStateException` → Response mapping is published only on its reviewed local-CLI scope;
no current production route reaches the new catch, and real store-driven controllers remain Task 5.
Whole Task 3/8/M2, real browser timer debounce, wire-cookie/real-browser behavior, and real
end-to-end anonymous calculation remain unaccepted/required as documented. Non-array proof remains
direct composed-guard only; expired-credential logout success is not claimed. **M4 entry remains
blocked** until integrated/verified M2 simulation and M3 versioned persistence exist. Six Task 1
Minors, the Task 2 legacy-harness disclosure Minor, and Task 3 F-2/F-3/F-4 remain open; external
review and ALL-INKL/hosting limits are unchanged. Feature-branch publication is not `main`,
whole-M2, external/hosting, production, security-certification, or GDPR acceptance.

### M2 entry requirements

Before starting integrated simulation, explicitly reconcile §72 scope with the
product owner and define monthly posting order, transfer identities, residual
debt, early payoff and withdrawal shortfalls. Keep a single authoritative model.
Before accepting untrusted application input, enforce server-side amount, rate,
term and item limits. Bound cumulative workloads across scenarios and loans,
including the 1–50 year planning horizon. Test rejection before large allocations.
Map calculation failures to safe localised errors, suppress public diagnostics,
keep financial data out of logs, and implement the applicable `THREAT_MODEL.md`
controls when each surface is introduced.

## Open risks and verification items

- ALL-INKL PHP, extensions, MariaDB, cron, document-root and HTTPS capabilities are unverified.
- Actual no-intl/other-ICU hosts and real-browser locale/CSRF/session flows are unverified; forced local fallback evidence is not separate-host proof.
- Legacy pipeline/session harnesses still emit session IDs or whole-session data and raw failure output can disclose them. The Task 2 disclosure Minor remains open; no comprehensive disclosure claim is made before opaque references, sanitized failure printers, and expanded scans.
- Native SAPI request rejection can occur before application admission/security headers; real-SAPI omitted/false/duplicate/conflicting lengths, genuine streamed chunks, deployed host limits, and measured pre-SAPI resource use remain open despite the accepted Task 1 remediation candidate.
- Legacy `.xls` (BIFF8) effort requires an explicit M7 implement-or-limit decision.
- Local PHP 8.6 differs from the PHP 8.3 syntax floor and unverified production runtime.
- The design records a local/host MariaDB version risk; portable SQL and host verification remain required.
- The 75-section scope requires continued milestone and traceability control.
- Financial correctness received the Task 9 hardening (unified non-finite guards, early-payoff branch coverage, documented known limitations); independent M9 review remains, and current fixtures are not a guarantee of accuracy.
- Native authenticated-encryption extension availability and key operations are unverified.
- Non-finite float rejection is now unified across all five float-input classes (Task 9 R1; `BalanceSheet` is int-only); target-host behavior remains unverified.
- The audited 0.1.0 baseline can wrap monetary results. Checked arithmetic
  is a prerequisite for M2. Product bounds and throttling start in M2.

## Unresolved decisions and review state

- The master design file identifies itself as a draft submitted for product-owner review; approval is not claimed here.
- Task 9 R3 was decided: the duplicated posting loops are retained and documented (explicit guard-ordering warning in the `AmortizationScheduleGenerator` class docblock); no extraction was performed.
- M7 must choose genuine legacy `.xls` implementation or an explicit documented limitation.
- No Task 8 fixture-value or numerical-result decision is unresolved. No M8 security verification has been performed; absent M1 controls are listed in the draft threat model rather than treated as certified safeguards.
- No later milestone starts solely because its plan exists.
