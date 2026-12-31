# Milestone 7 — Advisory Preparation and Reports Implementation Plan

> **Status:** Implementation plan, not implementation evidence. Execute with strict
> TDD in an isolated worktree. The legacy-XLS and PDF/spreadsheet policy baselines
> require explicit product-owner confirmation; no format may be disguised or claimed
> as verified without independent validation.
>
> **For agentic workers:** Use `superpowers:subagent-driven-development` (recommended)
> or `superpowers:executing-plans` to implement this plan task-by-task.

**Goal:** Complete the guided advisory-preparation workflow, public-funding models,
dynamic document checklist, financing dossier, dashboard/reporting completion, and
genuine bilingual PDF, Markdown, XLSX, XLS, CSV, and JSON reports reproducible from
saved versions.

**Architecture:** `src/Application/Advisory` builds canonical questionnaire/checklist/
dossier data. `src/Infrastructure/Reporting` contains zero-dependency format writers;
`src/Application/Report` assembles versioned report content and authorises generation.
Writers receive presentation-neutral report data and contain no financial formulas.

**Tech Stack:** PHP >= 8.3, zero dependencies, server-rendered bilingual UI, native
ZIP/XML for XLSX with pure-PHP stored-entry ZIP fallback, PDF 1.4 with core fonts,
BIFF8 for legacy XLS baseline, CSV/Markdown/JSON direct writers.

**Spec:** `MasterImplementationPrompt.md` §43–§52, §53–§63, §65–§66; master design
§8–§13, §15. Consultation references include the prompt's Interhyp pages and
`https://www.gesetze-im-internet.de/immokwplv/`.

**Entry conditions:** M3 saved versions and M6 analysis results are integrated. Report
generation is authorised per session, CSRF-protected, rate-limited, resource-bounded,
and never exposed through predictable public URLs.

## Planning baselines requiring product-owner confirmation

| ID | Decision | M7 planning baseline |
|----|----------|----------------------|
| D-M7.1 | Legacy `.xls` | Implement a genuine BIFF8 `.xls` writer and validate it with an independent reader where available. If the product owner instead accepts a limitation, record that explicit decision and mark §73 XLS acceptance incomplete/blocked; never rename XLSX/CSV/HTML as `.xls`. |
| D-M7.2 | PDF scope | Implement PDF 1.4 A4 cover, TOC, page numbers, tables, vector charts, core fonts, bilingual text handling, and documented font/Unicode limitations; do not claim universal rendering fidelity without evidence. |
| D-M7.3 | Spreadsheet formulas | Use executable formulas only where reliably supported and tested; otherwise write authoritative numeric static values explicitly labelled as snapshots. Preserve numeric types and prevent formula injection. |

## Global constraints

- OpenWealth prepares users for consultations; it does not submit applications, access
  proprietary lender processes, or provide a sensitive document vault.
- Do not request uploads of identity documents, salary slips, bank statements, credit
  reports, medical documents, or original bank application documents.
- Public-funding programmes are locally maintained and versioned with official source,
  verification date, validity, eligibility, limits, timing, and conditions. Potential or
  unapproved funding is never guaranteed; no external runtime API is required.
- Reports include creation date/language, non-secret reference, version references,
  app/engine/rule versions, inputs, assumptions, results, risks, missing information,
  exclusions, and limitations. Never include recovery credentials, keys, or secrets.
- CSV/XLSX cells beginning with `=`, `+`, `-`, or `@` after relevant whitespace/control
  handling must be neutralised against spreadsheet formula injection while preserving
  legitimate numeric types.
- Reports are generated on demand inside the hosting environment, session-authorised,
  bilingual where relevant, size/time bounded, and temporary files are removed.
- Every writer has genuine-format tests; independent-reader verification is recorded as
  such, and unavailable verification is labelled unverified rather than passed.

## Execution checks

Use the task dependency order. For each task run its primary target below
plus any additional cases in the task. These are planned files. Follow the
master RED/GREEN checks and record manual evidence separately.

| Task | Primary focused command |
|---|---|
| 1 | `php bin/test tests/unit/Application/Advisory/QuestionnaireRunnerTest.php` |
| 2 | `php bin/test tests/unit/Domain/Property/FundingProgrammeTest.php` |
| 3 | `php bin/test tests/unit/Application/Advisory/DocumentChecklistTest.php` |
| 4 | `php bin/test tests/integration/Reporting/ReportMatrixTest.php` |
| 5 | `php bin/test tests/integration/Reporting/ProjectionCsvTest.php` |
| 6 | `php bin/test tests/unit/Infrastructure/Reporting/XlsxWriterTest.php` |
| 7 | `php bin/test tests/unit/Infrastructure/Reporting/PdfWriterTest.php` |
| 8 | `php bin/test tests/unit/Infrastructure/Reporting/XlsWriterTest.php` |
| 9 | `php bin/test tests/integration/Reporting/ReportMatrixTest.php` |

Run the master RED/GREEN procedure per product and writer component with
`php bin/test tests/integration/Reporting/ReportMatrixTest.php` and the
named test under `tests/unit/Infrastructure/Reporting/`. Reuse M3 historical
snapshot fixtures. Record independent reader versions and decoded results.

## Task dependency graph

```text
Task 1 questionnaire ──► Task 2 funding ──► Task 3 checklist ──► Task 4 dossier/report data
       │                                                              │
       └──────────────────────────────────────────────────────────────┤
                                                                      ├─► Task 5 Markdown/CSV/JSON
                                                                      ├─► Task 6 XLSX
                                                                      ├─► Task 7 PDF
                                                                      ├─► Task 8 XLS
                                                                      └─► Task 9 UI/security/docs/review
```

Tasks 5–8 may proceed in parallel after Task 4 because writers and fixtures are disjoint;
Task 9 integrates all formats and performs cross-format content/security verification.

---

### Task 1: Adaptive guided questionnaire

**Files:**
- Create `src/Application/Advisory/Questionnaire.php`, `Question.php`,
  `QuestionRule.php`, `QuestionnaireRunner.php`, controllers/templates/translations,
  and tests.

**Behavior and interfaces:**
- Cover household, employment/income, obligations, assets/equity, properties, retirement,
  financing needs, collateral, public funding, life changes, risk tolerance, liquidity,
  flexibility, retirement affordability, and missing information.
- Ask adaptive follow-ups from explicit versioned rules while writing answers into the
  same canonical model as Quick/Expert mode. Switching modes preserves all answers.
- Distinguish confirmed/estimated/unknown/not-applicable and identify material missing data.

- [ ] Write failing tests for adaptive branches, canonical mapping, mode switches,
  provenance, missing-information effects, validation, and both locales.
- [ ] Implement questionnaire rules, runner, and bilingual accessible UI.
- [ ] Run focused tests and `php bin/test`.

**Acceptance evidence:** guided and expert modes share one snapshot without data loss;
questionnaire coverage and adaptive behavior have test evidence.

### Task 2: Public development financing and grants

**Files:**
- Create `src/Domain/Property/FundingProgramme.php`, `FundingEligibility.php`,
  `FundingStatus.php`, `FundingApplication.php`, local programme catalogue/repository,
  and tests.

**Behavior and interfaces:**
- Model KfW, BAFA, regional/municipal, energy-efficiency, interest/repayment subsidy,
  grant, and repayment-free initial-period programmes as configurable local definitions.
- Record official source, last verification date, validity period, eligibility, maximum
  amount, application timing, expected disbursement, and loan conditions.
- Support potentially available → identified → applied for → approved → received status;
  only explicitly received/approved amounts enter relevant cash flows according to policy.

- [ ] Write failing tests for metadata completeness, expiry, eligibility, status transitions,
  unapproved-funding exclusion, disbursement timing, and missing official sources.
- [ ] Implement programme model, catalogue, and bilingual UI without runtime external APIs.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** potential/unapproved funding is never guaranteed or silently counted;
programme metadata and status workflows are versioned and tested.

### Task 3: Dynamic document readiness checklist

**Files:**
- Create `src/Application/Advisory/DocumentChecklist.php`, `ChecklistItem.php`,
  `ChecklistRule.php`, `DocumentStatus.php`, controllers/templates, and tests.

**Behavior and interfaces:**
- Generate situation-dependent items for income/employment/tax/pension/asset/loan/rental/
  property/land-register/energy/management/building/construction/funding evidence.
- Support available, requested, missing, not-applicable, and requires-updating statuses;
  include checklist state in immutable saved versions.
- Provide preparation guidance only; implement no sensitive document upload or vault.

- [ ] Write failing tests for rule-driven item inclusion, every status, version persistence,
  bilingual labels, and absence of upload endpoints/fields.
- [ ] Implement checklist services and accessible bilingual UI.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** checklist adapts to canonical inputs and persists with versions;
no sensitive upload surface exists.

### Task 4: Financing dossier and canonical report content

**Files:**
- Create `src/Application/Report/ReportData.php`, `ReportSection.php`,
  `ReportAssembler.php`, `FinancingDossier.php`, `ReportReference.php`, and tests.
- Create `src/Application/Advisory/DossierController.php` and bilingual dossier templates.

**Behavior and interfaces:**
- Assemble household/objective summary, assumptions/provenance, properties, financing offers
  and components, scenarios, M6 analyses, retirement, funding, checklist, risks, missing
  information, exclusions, and model/rule limitations from a saved version.
- Include creation date/language, non-secret reference, app/engine/schema/rule versions,
  and original-versus-recalculated labels where applicable.
- Exclude recovery credentials, encryption keys, secrets, private logs, and unnecessary
  personal data by construction; add automated content scans.

**§47 acceptance matrix** for ReportMatrixTest. Each row requires PDF,
Markdown, XLSX, XLS, CSV and JSON in both de-DE and en-GB. Generate 84 cases
from one saved version. Retain any blocked cells explicitly.

| Product | Evidence in addition to §48 |
|---|---|
| Executive summary | Objectives, headline metrics, material caveats |
| Financing dossier | Equity, components, checklist and funding gaps |
| Financing offer comparison | Like-for-like costs, residuals and disclosed rates |
| Wealth projection | Monthly and annual nominal and real positions |
| Pension and retirement | Eligibility, benefits and retirement shortfalls |
| Stress and risk | Baseline deltas, stress assumptions and liquidity |
| Complete financial analysis | All applicable sections with common version IDs |

- [ ] At Task 4 exercise the matrix against assembled report data. Enable
  each binary or text writer's checks only in its own task, and test all
  cells through the download routes in Task 9.
- [ ] Write failing tests for required §48 sections, version reproducibility, bilingual
  content, non-secret references, and credential/secret omission.
- [ ] Implement assembler and dossier UI; all format writers consume this same data.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** every writer receives equivalent complete report data; dossier is
reproducible from saved versions and contains no recovery credential or secret.

### Task 5: Markdown, CSV, and JSON writers

**Files:**
- Create `src/Infrastructure/Reporting/MarkdownReportWriter.php`,
  `CsvReportWriter.php`, `JsonReportWriter.php`, `ReportWriterInterface.php`, and tests.
- Create application download controllers and format fixtures under `tests/fixtures/reports/`.

**Behavior and interfaces:**
- Produce genuine UTF-8 Markdown, RFC-compatible escaped CSV, and schema-versioned JSON
  from `ReportData`; preserve integer-cent numeric values and bilingual text.
- Apply CSV formula-injection neutralisation to untrusted text and document the encoding.
- Set correct content types/disposition, `Cache-Control: no-store`, CSRF/authorisation,
  size limits, and temporary-file cleanup.

- [ ] Add `tests/integration/Reporting/ProjectionCsvTest.php` for separate
  monthly, annual and scenario comparison CSV downloads. Sum flows but
  take closing stocks at period end. Check both locales and neutralise
  formula-like untrusted text including leading whitespace/control characters.
  Keep signed numbers numeric. Distinguish report JSON from restorable
  M3 exports. Only the latter enter the import workflow.
- [ ] Write failing golden-file, escaping, multiline/comma/quote, Unicode, numeric-type,
  injection-prefix, credential-scan, and authorisation tests.
- [ ] Implement writers and download flow; compare output to committed independent fixtures.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** outputs parse with independent tooling where available, match
fixtures, preserve data types, resist injection, and expose no credentials.

### Task 6: Genuine zero-dependency XLSX writer

**Files:**
- Create `src/Infrastructure/Reporting/Spreadsheet/XlsxWriter.php`, `ZipWriter.php`,
  `Worksheet.php`, `Cell.php`, `SpreadsheetStyle.php`, and tests/fixtures.

**Behavior and interfaces:**
- Generate valid Office Open XML ZIP packages with required content types, relationships,
  workbook, worksheets, styles, and shared/inline strings; use `ZipArchive` when available
  and a tested pure-PHP stored-entry ZIP fallback otherwise.
- Create separate logical worksheets, preserve numeric types, apply D-M7.3 formula/snapshot
  policy, neutralise formula injection in untrusted strings, and bound rows/cell text/size.
- Validate ZIP/XML structure and open with an independent spreadsheet reader where available;
  record any unverified rendering behavior honestly.

- [ ] Verify each component separately before the writer integration test.
  Use XlsxWriterTest.php for ZIP directory and CRC → relationships/XML →
  typed cells/styles → formulas or snapshot labels. Use PdfWriterTest.php
  in Task 7 for xref and page tree → bilingual glyphs → page breaks and
  repeated headers → TOC and charts. Use XlsWriterTest.php in Task 8 for
  OLE chains → BIFF offsets and record boundaries → shared strings → typed
  cells and formulas. Test truncation and size rejection in each, then
  independently decode a known-good fixture before claiming verification.
- [ ] Write failing package-structure, XML escaping, numeric/string/formula, injection,
  worksheet, fallback-ZIP, row-limit, and credential-scan tests first.
- [ ] Implement writer and integrate authorised download flow.
- [ ] Run focused tests, independent-reader validation where available, and full suite.

**Acceptance evidence:** XLSX is a genuine readable workbook, not renamed CSV/ZIP; numeric
and bilingual content survive; formula-injection and resource-limit tests pass.

### Task 7: PDF 1.4 report writer

**Files:**
- Create `src/Infrastructure/Reporting/Pdf/PdfWriter.php`, `PdfPage.php`,
  `PdfFont.php`, `PdfTable.php`, `PdfChart.php`, `PdfLayoutEngine.php`, and tests/fixtures.

**Behavior and interfaces:**
- Generate genuine PDF 1.4 files with A4 pages, cover, TOC, page numbers, headings,
  paragraphs, tables, vector charts, core fonts, and deterministic document metadata.
- Implement D-M7.2 bilingual text scope and explicitly document core-font/Unicode limits;
  do not silently corrupt unsupported characters or claim universal fidelity.
- Bound pages, table rows, chart complexity, memory, execution time, and output size;
  remove temporary files and protect downloads with session authorisation/CSRF/no-store.

- [ ] Write failing header/xref/object-offset, page-tree, text-escaping, table/chart,
  pagination, limit, bilingual, and credential-scan tests before implementation.
- [ ] Implement writer and layout engine; validate structure with an independent PDF parser
  where available and record the actual verification scope.
- [ ] Run focused tests and the full suite.

**Acceptance evidence:** generated files are structurally valid PDFs with required sections;
layout limits and font limitations are documented; no credential or secret appears.

### Task 8: Genuine legacy XLS writer or explicit approved limitation

**Files:**
- Create `src/Infrastructure/Reporting/Spreadsheet/Biff8Writer.php`, BIFF record/value
  objects, `XlsWriter.php`, and tests/fixtures for the implementation baseline.
- If D-M7.1 is changed to a limitation, update this plan, traceability, `KNOWN_LIMITATIONS.md`,
  and final acceptance evidence instead of adding a disguised writer.

**Behavior and interfaces:**
- Implement genuine BIFF8/OLE Compound File structure and required workbook/worksheet/
  string/number/bool/formula records with correct lengths, offsets, encoding, and numeric types.
- Apply formula-injection protection, bilingual encoding scope, worksheet/row/size bounds,
  and the same authorised no-store download flow as other formats.
- Validate with an independent legacy-spreadsheet reader where available; otherwise mark
  independent verification as unavailable, not passed.

- [ ] Write failing OLE/BIFF structure, record-boundary, string/number/date/formula,
  injection, worksheet, size-limit, and credential-scan tests first.
- [ ] Implement the smallest genuine writer satisfying report requirements; never substitute
  HTML, CSV, or XLSX bytes with an `.xls` extension.
- [ ] Run focused tests, independent-reader validation where available, and full suite.

**Acceptance evidence:** either a genuine validated BIFF8 file exists or an explicit
product-owner limitation is recorded with §73 XLS marked incomplete/blocked; no disguise.

### Task 9: Report UI, security verification, documentation, and review

**Files:**
- Complete `src/Application/Controller/ReportController.php`, report templates/translations,
  dashboard completion, `KNOWN_LIMITATIONS.md`, `CHANGELOG.md`, `README.md`,
  `README.de.md`, and requirements/status/ledger documents.
- Add cross-format fixtures and security/integration tests.

- [ ] Verify every format from the same saved version for equivalent sections, assumptions,
  results, risks, missing data, versions, language, and non-secret references.
- [ ] Test session scoping, IDOR, CSRF, rate limits, body/report/row/page limits, predictable
  URL resistance, temporary-file cleanup, formula injection, and log/credential scans.
- [ ] Run all focused writer suites, independent readers/parsers where available, and full
  `php bin/test`; record exact evidence and unverified rendering/host behavior separately.
- [ ] Obtain independent read-only security/report/financial reviews; fix and re-review findings.
- [ ] Update traceability for §43–§52 and §73 report criteria with honest evidence categories;
  do not claim all formats verified if a reader or external prerequisite was unavailable.
- [ ] Commit with the required trailer; integration/push requires separate authorisation.

## Milestone 7 definition of done

- [ ] Guided questionnaire, funding workflow, dynamic checklist, dossier, and dashboard are
  bilingual and operate on canonical saved data.
- [ ] Markdown, CSV, JSON, XLSX, PDF, and XLS outputs are genuine and correctly generated;
  any approved XLS limitation is explicit and reflected in acceptance status.
- [ ] Reports are reproducible, complete per §48, formula-injection resistant, resource-bounded,
  and free of recovery credentials/secrets/sensitive logs.
- [ ] Independent format readers and security/financial reviews provide recorded evidence or
  explicit unverified/blocked categories; full regression exits 0.
