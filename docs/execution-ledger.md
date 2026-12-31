# OpenWealth Execution Ledger

- **Branch:** `feat/milestone-1-foundation`
- **Pre-Task-8 BASE:** `a716ac3ab640744b4f74cbbcf594e4d2fa27aee6`
- **HEAD before cleanup commit `536c55ea1c91d48a4fb4607544a2bb276e5f8610`:** `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf`
- **Updated:** 2026-12-31 (UTC)

This is the committed project-state ledger required by master design section 15. Unless
stated otherwise, verification evidence below comes from `php bin/test` run in the isolated
worktree.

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

## Remaining M1 work

| Item | Status | Commit | Verification / next evidence |
|---|---|---|---|
| 9 — Amortisation engine hardening (non-finite guards, early-payoff coverage, posting-loop decision, limitations) | [x] Done (see tasks table above) | `d4dfe0c06be9afe3749b3a07a44adae1ee8ed3bf`, `4d0ab07b6636cf66167200c22e91ec1d2909ec63`, `8cd6e3d5855a75d441d1e06da6d7a19a761fbecf` | Suite 44 tests/851 assertions, exit 0 at HEAD; review-clean after fix rounds 1–2. |
| Final M1 whole-branch review and integration decision | [ ] Next | Not yet created | Review the complete branch diff, verify tests and documentation, then the product owner records the integration decision. No push/merge is authorised by this ledger. |
| M2 planning | [ ] Planned after final M1 review | Not yet created | Create the M2 specification/plan and update this ledger, status, ADRs, and traceability. |

**Current outstanding failures:** none in the observed 44-test suite (Tests: 44,
Assertions: 851, Failures: 0, Errors: 0, exit 0, re-verified in the cleanup pass). The
final whole-branch review and integration decision are incomplete work, not passing or
failed test claims.
