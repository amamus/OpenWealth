# OpenWealth

OpenWealth by amamus — *Your wealth. Your assumptions. Your decisions.*

Independent, privacy-first, bilingual (de-DE / en-GB), open-source financial
planning and simulation platform for individuals and households. PHP + MariaDB,
designed for ALL-INKL.COM Premium shared hosting. No registration, no tracking,
no external runtime dependencies.

Status: `main` remains at Milestone 1 / P01 engine 0.1.1. The M2 feature branch has
independently accepted Task 1 and Task 2 candidates (Task 2 baseline `09d4002`) and a
Task 4 handoff; whole M2 and external/hosting verification remain incomplete. See
`docs/project-status.md`.

## Requirements

- 64-bit PHP >= 8.3 (developed on PHP 8.6 CLI)
- MariaDB (production; integration tests from Milestone 3)
- No Composer, no npm, no build step

## Run the tests

```bash
php bin/test                  # full suite
php bin/test <file-or-dir>    # focused run, fails if no tests execute
php bin/test --allow-empty <dir>  # permit an empty target, still fail on errors
```

## Independent reference fixtures

Engine reference values are derived independently of the PHP implementation:

```bash
python3 tests/fixtures/derive_reference_values.py
python3 tests/fixtures/derive_mortgage_capacity_reference_values.py
python3 tests/fixtures/verify_annuity.py
python3 tests/fixtures/verify_mortgage_capacity.py
```

## Documentation

- Master design: `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`
- Implementation plan: `docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`
- Financial model: `FINANCIAL_MODEL.md`
- Architecture: `ARCHITECTURE.md`
- Threat model: `THREAT_MODEL.md`
- Hosting request limits and SAPI boundaries: `docs/hosting-security.md`
- Project status / traceability / decisions: `docs/`
- Contributor/agent instructions: `AGENTS.md`

## License

Apache License 2.0 — see `LICENSE`.
