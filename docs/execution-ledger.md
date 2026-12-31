# OpenWealth Execution Ledger

- **Branch:** `feat/milestone-1-foundation`
- **Pre-Task-8 BASE:** `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6`
- **Updated:** 2026-12-31 (UTC)

This is the committed project-state ledger required by master design section 15. It does
not reproduce the git-ignored SDD controller bookkeeping. Unless stated otherwise,
verification evidence below comes from `php bin/test` run in the isolated worktree.

## Milestone 1 tasks

| Task | Status | Commit hash(es) | Verification evidence |
|---|---|---|---|
| 1 — Repository skeleton and self-contained test framework | [x] Done, including reviewed runner fixes | `25a27a054d681bd42912375c5adaf0ebc0a541fa`; plan amendment `30ef8f59ebcad1f8458b369a152e32add45bfc65`; runner fix `b16c1e179a093ee6bc7a4fc83faccdc097ec5f0b` | Initial smoke suite: 1 test/9 assertions. RED runner regressions: 3 errors for the expected missing/error-isolation behaviour; GREEN focused RunnerTest: 3 tests/9 assertions. Final full suite: **4 tests/18 assertions, 0 failures/errors, exit 0**. Deliberate-failure and bad-target checks exited 1 as required. |
| 2 — Engine version, schema version, and half-up rounding | [x] Done | `231295e4308f68d8b22b0f440e99f8e72659a292` | RED before classes: 4 tests/0 assertions/4 expected missing-class errors. GREEN focused: 4 tests/12 assertions. Full suite: **8 tests/30 assertions, 0 failures/errors, exit 0**. |
| 3 — Annuity and zero-interest mortgage calculator | [x] Done | `52e9e108dc09d06d0c8827c794b2934a05149082` | RED before implementation: 3 expected missing-class errors. GREEN focused: 3 tests/9 assertions. Full suite: **11 tests/39 assertions, 0 failures/errors, exit 0**. Fixture A payment verified independently. |
| 4 — Amortisation schedule, reconciliation, residual debt, negative-amortisation detection | [x] Done after controller ruling 8 resolved dispatch arithmetic | Implementation `b9cb2a8c43196bf85cb53ebdd2c03307fd035a94`; later Task 9 plan amendment `30213cad2e55f0473c6dac7b0ed7761a9a8acda0` | RED before implementation: 6 expected missing-class errors. GREEN focused mortgage suite: 9 tests/714 assertions. Full suite: **17 tests/744 assertions, 0 failures/errors, exit 0**. The earlier NEEDS_CONTEXT report state was expressly superseded by ruling 8's final DONE note. |
| 5 — Investment compounding projector | [x] Done | `ae843bcf0efcfdf5b00833afa99ed7d5b08f114d` | RED before implementation: 8 expected missing-class errors. GREEN focused: 8 tests/17 assertions. Full suite: **25 tests/761 assertions, 0 failures/errors, exit 0**. |
| 6 — Inflation adjustment | [x] Done | Implementation `462babbdc0b42b81923e5711754a87957fe99f3f`; later Task 9 plan amendment `0c40f2d675211861bcb18f85f7d2184ba6868a24` | RED before implementation: 4 expected missing-class errors. GREEN focused: 4 tests/8 assertions. Full suite: **29 tests/769 assertions, 0 failures/errors, exit 0**. |
| 7 — Balance sheet and acquisition-cost calculator | [x] Done | Implementation `8766562835ce73e8dd1550581a88d6a0277c51d7`; later Task 9 plan amendment `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6` | RED observed for both new classes (BalanceSheet: 1 failure/2 errors; acquisition: 4 expected missing-class errors). GREEN focused: BalanceSheet 3 tests/5 assertions; acquisition 4 tests/11 assertions. Full suite: **36 tests/785 assertions, 0 failures/errors, exit 0**. |
| 8 — Independent fixtures, model documentation, and project state | [x] Done at task level | `HEAD` — this Task 8 commit; resulting full SHA is recorded in the Task 8 dispatch report after commit | Baseline: **36 tests/785 assertions, exit 0**. Focused ReferenceFixtureTest: **1 test/14 assertions, 0 failures/errors, exit 0** (characterization of existing engine behaviour; immediate PASS expected). Independent Python derivation: **35/35 stored fields matched**, plus zero-return identity 1600000. Post-fixture full suite: **37 tests/799 assertions, 0 failures/errors, exit 0**. |

A commit cannot embed its own eventual cryptographic hash. Task 8 therefore uses `HEAD`
in this committed ledger rather than a false or self-referential value; the actual full
SHA and trailer verification are recorded in `.superpowers/sdd/2026-12-31-milestone-1-foundation/task-8-report.md`.

## Remaining M1 work

| Item | Status | Commit | Verification / next evidence |
|---|---|---|---|
| 9 — Amortisation engine hardening (non-finite guards, early-payoff coverage, posting-loop decision, limitations) | [ ] Next | Not yet created | Execute R1–R5 in the Task 9 section of `docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`; capture RED/GREEN and full-suite evidence. |
| Final M1 review and integration decision | [ ] Pending after Task 9 | Not yet created | Review the complete branch diff, verify tests and documentation, then record the integration decision. No push/merge is authorised by this ledger. |
| M2 planning | [ ] Planned after final M1 review | Not yet created | Create the M2 specification/plan and update this ledger, status, ADRs, and traceability. |

**Current outstanding failures:** none in the observed 37-test suite. Task 9 and final
review are incomplete work, not passing or failed test claims.
