# OpenWealth Project Status

- **Updated:** 2026-12-31 (UTC)
- **Current milestone:** M1 — architecture and financial foundation, **in progress**
- **Branch:** `feat/milestone-1-foundation`

Tasks 1–8 are implemented and verified at their task level. Task 9 hardening and the
final M1 review/integration decision remain, so M1 is not yet declared complete.

## Task 8 commit and preceding history

Task 8 commit: `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45` (`1dd6f9c`),
“docs: independent reference fixtures, financial model doc, threat model draft, and
project state”. Its parent/BASE was
`a716ac3ab640744b4f74cbbcf594e4d2fa27aee6`.

| Commit | Change |
|---|---|
| `1dd6f9c` | docs: independent reference fixtures, financial model doc, threat model draft, and project state |
| `a716ac3` | docs: extend Task 9 non-finite guards to AcquisitionCostCalculator |
| `8766562` | feat: balance sheet net wealth invariant and acquisition cost calculator (fixture B) |
| `0c40f2d` | docs: extend Task 9 non-finite guards to all engine classes |
| `462babb` | feat: inflation adjustment (real return and real value, fixture C) |
| `ae843bc` | feat: investment compounding projector with end-of-month contributions |
| `30213ca` | docs: add Task 9 — amortisation engine hardening |
| `b9cb2a8` | feat: amortisation schedule generator with reconciliation invariants and negative-amortisation detection |

Task 9 plan amendments are recorded in `docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`.
The full Task 1–7 identifiers and per-task evidence are in `docs/execution-ledger.md`.

## Verification status

| Command / check | Observed result (2026-12-31 UTC) |
|---|---|
| Pre-Task-8 `php bin/test; echo "exit=$?"` | Tests 36, Assertions 785, Failures 0, Errors 0; exit 0 |
| `php bin/test tests/unit/Fixtures` | Tests 1, Assertions 14, Failures 0, Errors 0; exit 0 |
| Post-fixture `php bin/test; echo "exit=$?"` | Tests 37, Assertions 799, Failures 0, Errors 0; exit 0 |
| `/usr/bin/python3 tests/fixtures/derive_reference_values.py` | Expected values printed; explicit comparison matched 35/35 stored fixture fields, plus the zero-return identity 1600000 |

There are no outstanding test failures in the current suite. This is local PHP 8.6.0
evidence, not target-host verification.

## Completed tasks

| Task | State | Primary commit(s) |
|---|---|---|
| 1. Repository and test framework | Done, including runner fixes | `25a27a054d681bd42912375c5adaf0ebc0a541fa`, `b16c1e179a093ee6bc7a4fc83faccdc097ec5f0b` |
| 2. Versioning and rounding | Done | `231295e4308f68d8b22b0f440e99f8e72659a292` |
| 3. Annuity calculator | Done | `52e9e108dc09d06d0c8827c794b2934a05149082` |
| 4. Amortisation generator | Done | `b9cb2a8c43196bf85cb53ebdd2c03307fd035a94` |
| 5. Investment projector | Done | `ae843bcf0efcfdf5b00833afa99ed7d5b08f114d` |
| 6. Inflation adjuster | Done | `462babbdc0b42b81923e5711754a87957fe99f3f` |
| 7. Net wealth and acquisition costs | Done | `8766562835ce73e8dd1550581a88d6a0277c51d7` |
| 8. Fixtures, model documentation, project state | Done at task level | `1dd6f9c968ebeb7a0c6328b00b6ace2379431d45` |

## Exact next step

Implement **Task 9 — amortisation engine hardening (R1–R5)** as specified in
`docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`: RED-first non-finite
guards across all five float-input classes, early-payoff characterization, an explicit
posting-loop deduplication decision, known-limitations documentation, full regression,
and the required commit. Then perform the final M1 review/integration decision. Start
Milestone 2 planning only after those steps.

## Open risks and verification items

- ALL-INKL PHP, extensions, MariaDB, cron, document-root and HTTPS capabilities are unverified.
- Legacy `.xls` (BIFF8) effort requires an explicit M7 implement-or-limit decision.
- Local PHP 8.6 differs from the PHP 8.3 syntax floor and unverified production runtime.
- The design records a local/host MariaDB version risk; portable SQL and host verification remain required.
- The 75-section scope requires continued milestone and traceability control.
- Financial correctness needs the planned Task 9 hardening and independent M9 review; current fixtures are not a guarantee of accuracy.
- Native authenticated-encryption extension availability and key operations are unverified.
- Non-finite float rejection is not yet unified; Task 9 is the scheduled corrective work.

## Unresolved decisions and review state

- The master design file identifies itself as a draft submitted for product-owner review; approval is not claimed here.
- Task 9 R3 must choose safe posting-loop extraction or retained, documented duplication.
- M7 must choose genuine legacy `.xls` implementation or an explicit documented limitation.
- No Task 8 fixture-value or numerical-result decision is unresolved. No M8 security verification has been performed; absent M1 controls are listed in the draft threat model rather than treated as certified safeguards.
