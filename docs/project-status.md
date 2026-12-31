# OpenWealth Project Status

- **Updated:** 2026-12-31 (UTC)

## M1 audit remediation

The audited GitHub `main` was `0d371d5`. The original nine tasks are present
there. The independent audit found F1–F5. The local remediation branch
`fix/m1-audit-remediation` contains engine `0.1.1` and schema `1`. Its publication
and integration require separate authorisation.

M1 supplies monthly mortgage and investment calculations, inflation, acquisition
costs, snapshot net wealth, reference fixtures and the test runner. The integrated
monthly household simulation requested in §72 remains outstanding under the
detailed design's milestone split. Historical approval of that split or of the
draft design has not been established.

### Remediation evidence

- F3–F4, `84fcc34` — assertion and test discovery safeguards.
- F1, `057fb65` — checked monetary arithmetic and finite results.
- F2, `df7da12` and `013eb55` — stable annuities and the additional near-zero
  half-cent regression found during independent review.
- F5 — reconciled project state, decision history and requirement mapping.
- Local PHP 8.6.1 verification passed 55 tests and 929 assertions. Nine
  80-digit decimal reference schedules matched all 1,359 postings.

## Commit history (Task 8 onward)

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

## Completed tasks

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

## M2 entry requirements

Before starting integrated simulation, explicitly reconcile §72 scope with the
product owner and define monthly posting order, transfer identities, residual
debt, early payoff and withdrawal shortfalls. Keep a single authoritative model.

Before accepting untrusted application input, enforce server-side amount,
rate, term and item limits. Bound cumulative workloads across scenarios and
loans, including the 1–50 year planning horizon. Test rejection before large
allocations. Map calculation failures to safe localised errors, suppress public
diagnostics and keep financial data out of logs. Implement the applicable
M2 controls in `THREAT_MODEL.md` when each surface is introduced.

## Open risks and verification items

- ALL-INKL PHP, extensions, MariaDB, cron, document-root and HTTPS capabilities are unverified.
- Legacy `.xls` (BIFF8) effort requires an explicit M7 implement-or-limit decision.
- Local PHP 8.6 differs from the PHP 8.3 syntax floor and unverified production runtime.
- The design records a local/host MariaDB version risk; portable SQL and host verification remain required.
- The 75-section scope requires continued milestone and traceability control.
- Financial correctness received the Task 9 hardening (unified non-finite guards, early-payoff branch coverage, documented known limitations); independent M9 review remains, and current fixtures are not a guarantee of accuracy.
- Native authenticated-encryption extension availability and key operations are unverified.
- Non-finite float rejection is now unified across all five float-input classes (Task 9 R1; `BalanceSheet` is int-only); target-host behavior remains unverified.

## Unresolved decisions and review state

- The master design file identifies itself as a draft submitted for product-owner review; approval is not claimed here.
- Task 9 R3 was decided: the duplicated posting loops are retained and documented (explicit guard-ordering warning in the `AmortizationScheduleGenerator` class docblock); no extraction was performed.
- M7 must choose genuine legacy `.xls` implementation or an explicit documented limitation.
- No Task 8 fixture-value or numerical-result decision is unresolved. No M8 security verification has been performed; absent M1 controls are listed in the draft threat model rather than treated as certified safeguards.
