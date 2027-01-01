# Milestone 4 entry review

**Status:** Pre-flight entry review only — **entry conditions NOT SATISFIED; implementation blocked**.
**Review timestamp:** `2027-01-01T10:36:19.337Z` (UTC).
**Workspace:** `/Users/dw/git/amamus/OpenWealth/.worktrees/m4-advanced-financing`
**Branch:** `feat/milestone-4-advanced-financing`
**Base/main:** `5109e60f3161a3ef1ad8be0257e1894a54e048df`
**Initial review HEAD:** `f5014befe3b3688dfd1cbdce9c595a6625cb77cc` (superseded by documentation fixes; the current HEAD is the Git branch ref).

This document records actual entry evidence. It is not implementation evidence, a waiver of
security review, or a claim that Milestone 4 has started producing code.

## User directive and publication ruling

The user directive received for this review was:

> push and commit upstream and proceed with milestone 4

The directive is recorded as a request to preserve work upstream and begin M4 pre-flight. It is
not treated as evidence that M4 entry conditions are met, as independent acceptance of rejected
code, or as a reason to publish known-Critical code to `main`.

The existing M2 commits were already committed locally; there were no tracked M2 changes left to
commit. Under the explicit push request, those existing commits were preserved on the clearly
marked review branch `review/m2-task1-rejected-e33bf06`, **not on `main`**. Remote verification
showed:

```text
review/m2-task1-rejected-e33bf06 = e33bf0649453f84c0195a6fe1cca81c020a8749e
main                             = 5109e60f3161a3ef1ad8be0257e1894a54e048df
```

Review branch: https://github.com/amamus/OpenWealth/tree/review/m2-task1-rejected-e33bf06

This M4 entry document is a candidate for feature-branch publication only after independent
read-only review. `main` is not a publication target for the rejected M2 candidate or this entry
review.

## Binding M4 entry conditions

`docs/superpowers/plans/2026-12-31-milestone-4-advanced-financing.md` states:

> **Entry conditions:** M2 simulation and M3 versioned persistence are integrated and
> verified. Financing changes that alter calculation behavior receive a new engine
> version and independent fixtures before UI exposure.

The same plan requires M2 Transfer/event ordering and M3 SnapshotReader, M3-backed offer
persistence, session scoping, prepared statements, and immutable versions. Its planning
baselines D-M4.1–D-M4.3 require product-owner confirmation. Official-source verification applies
to rule-sourcing and methodology baselines, including D-M4.1 tariff rules and D-M4.2 IRR
methodology; it is not automatically applied here to the D-M4.3 offer workflow.

## Actual prerequisite evidence

| Required capability | Evidence at M4 base `5109e60` | Evidence at rejected M2 HEAD `e33bf06` | Entry result |
|---|---|---|---|
| M2 monthly simulation | `src/Domain/Finance/Simulation/MonthlySimulation.php` **missing** | **missing** | Not integrated |
| M2 Transfer/event ordering | `src/Domain/Finance/Simulation/Transfer.php` **missing** | **missing** | Not integrated |
| M2 canonical input model | `src/Domain/Model/InputSnapshot.php` **missing** | **missing** | Not integrated |
| M3 versioned persistence | `src/Infrastructure/Persistence/PdoPlanningSessionRepository.php` **missing** | **missing** | Not integrated |
| M3 SnapshotReader | `src/Application/Versioning/SnapshotReader.php` **missing** | **missing** | Not integrated |
| M4 first focused target | `tests/unit/Domain/Offer/FinancingOfferTest.php` **missing** | **missing** | No M4 implementation baseline |

Additional current-state evidence:

- M2 Task 1 was independently rejected after the final allowed fix round with **2 Critical**
  (C-1 logout false success and C-2 multipart request-size/resource-limit bypass), **1 Important**
  (I-2 post-unlink absence-proof defect), and **6 Minor** findings. Task 1 is not accepted.
- M2 Tasks 2/4/8/3/5/6/7/9 have not been completed; in particular, the M2 simulation required by
  M4 does not exist.
- M3 has not been started; no versioned persistence integration or verification evidence exists.
- No product-owner confirmation or official-source verification for M4 planning baselines was
  performed in this pre-flight review. In particular, D-M4.1 tariff rules and D-M4.2 IRR
  methodology remain unverified; D-M4.3 still requires owner confirmation of the offer workflow.

## Clean baseline actually run

From the new isolated M4 worktree at `5109e60f3161a3ef1ad8be0257e1894a54e048df`:

```bash
export PATH="/opt/homebrew/bin:$PATH"
php bin/test
```

Actual result:

```text
Tests: 56, Assertions: 934, Failures: 0, Errors: 0
exit=0
stderr_bytes=0
PASS lines=56
```

Log: `/tmp/openwealth-m4-entry-baseline/full-suite.txt`.

This proves only that the P01/`main` baseline is green. It does not prove M2, M3, or M4 entry
readiness.

## Entry decision and required next actions

**Decision: M4 implementation must not start on the current evidence.** Writing M4 offer,
persistence, simulation, or UI code now would require inventing the missing M2/M3 contracts and
would bypass the reviewed dependency and security gates.

Before M4 Task 1 can begin:

1. Remediate and independently re-review M2 Task 1 under explicit authority; do not publish the
   known-Critical candidate to `main` as accepted work.
2. Complete and verify the remaining M2 tasks in their binding order, including canonical input,
   working state, and deterministic monthly simulation with independent fixtures.
3. Complete and verify M3 versioned persistence, SnapshotReader, session scoping, prepared
   statements, and immutable versions.
4. Re-run this M4 entry review against the actual integrated HEAD. Obtain product-owner
   confirmation for D-M4.1–D-M4.3 and official-source evidence for applicable rule-sourcing and
   methodology baselines before presenting affected rules or methodologies as verified.
5. Only then start M4 Task 1 with strict TDD in this isolated worktree or a fresh isolated
   successor, followed by independent review and separately authorised publication.

No M4 production code was written in this pre-flight review.
