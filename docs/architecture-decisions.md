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
