# OpenWealth

OpenWealth by amamus — *Your wealth. Your assumptions. Your decisions.*

Independent, privacy-first, bilingual (de-DE / en-GB), open-source financial
planning and simulation platform for individuals and households. PHP + MariaDB,
designed for ALL-INKL.COM Premium shared hosting. No registration, no tracking,
no external runtime dependencies.

Status: Milestone 1 (financial foundation) — see `docs/project-status.md`.

## Requirements

- PHP >= 8.3 (developed on PHP 8.6 CLI)
- MariaDB (production; integration tests from Milestone 3)
- No Composer, no npm, no build step

## Run the tests

```bash
php bin/test                  # full suite
php bin/test <file-or-dir>    # focused run
```

## Independent reference fixtures

Engine reference values are derived independently of the PHP implementation:

```bash
python3 tests/fixtures/derive_reference_values.py
```

## Documentation

- Master design: `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`
- Implementation plan: `docs/superpowers/plans/2026-12-31-milestone-1-foundation.md`
- Financial model: `FINANCIAL_MODEL.md`
- Architecture: `ARCHITECTURE.md`
- Threat model: `THREAT_MODEL.md`
- Project status / traceability / decisions: `docs/`
- Contributor/agent instructions: `AGENTS.md`

## License

Apache License 2.0 — see `LICENSE`.
