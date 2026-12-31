# OpenWealth Architecture

The authoritative design is `docs/superpowers/specs/2026-12-31-openwealth-master-design.md`;
`MasterImplementationPrompt.md` is the requirements baseline. This is only a summary.

## Style and target

OpenWealth is a zero-runtime-dependency, zero-build modular monolith: one deployable PHP
application with server-rendered templates and local vanilla JS/CSS. The production target
is ALL-INKL.COM Premium shared hosting with PHP and MariaDB; target capabilities remain
subject to verification. The web root is `public/`; secrets, configuration, logs, backups,
and private storage stay outside it.

## Directory map

```text
public/       front controller and local assets
src/Http/     routing, request/response, middleware
src/Application/  use-case orchestration
src/Domain/   canonical model and deterministic financial engine
src/Infrastructure/  persistence, security, database, reporting adapters
templates/    server-rendered PHP views
translations/ de/ and en/ dictionaries
config/       configuration and secrets
migrations/   executable SQL migrations
bin/          CLI tests, migrations, and maintenance
storage/      private runtime storage
tests/        unit/, integration/, fixtures/
docs/         specs, plans, ADRs, status, ledger, traceability
```

## Layering and calculation rules

Dependency direction is `Http → Application → Domain`. Infrastructure implements
interfaces defined by Application/Domain. Domain code has no HTTP, database, presentation,
or hardcoded user-facing text. The engine performs no database queries inside simulation
loops: load inputs before the run and write results afterwards.

All modules share one canonical, schema-versioned model and one authoritative PHP engine.
Quick, Guided, and Expert modes edit that same model. Frontend formulas may provide only
interactive previews and must be checked against shared backend fixtures; independent
PHP and JavaScript financial models must not evolve.

The application has no Composer, PHPUnit, framework, CDN, or external runtime-service
dependency. Python is used only for independent development-time fixture derivation.

## Current M1 state

The repository skeleton, self-contained CLI test runner, version constants, rounding
primitive, and foundation finance/property classes exist. HTTP, application services,
persistence, migrations, templates, and translations remain placeholders for later milestones.
