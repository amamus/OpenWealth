# OpenWealth Threat Model

**Draft — verification planned in Milestone 8.** Final independent review is planned for M9.

## Scope and honest current status

This draft covers every threat bullet in `MasterImplementationPrompt.md` section 58 and
uses the planned controls in master design section 9. The register below is the
**historical M1 baseline**: at that baseline none of these web, session, database,
rate-limiting, export, or infrastructure controls was implemented. The current M2
feature branch has a separately described Task 1 remediation candidate; the historical
“None (M1)” cells must not be read as its current status. M2 Task 1 already contains
temporary native-PHP-session, session-bound CSRF, and file-backed workload-counter
foundations. M3 adds persistent recovery/saved planning state and database-backed
controls, replacing the temporary counter backend where required; M8 verifies and
hardens the integrated controls. Earlier UI and report milestones must implement their
relevant controls when those surfaces are added, not wait until M8.

The target is relevant OWASP ASVS Level 2 requirements without claiming certification.
Application-layer mitigation is not network-level DDoS protection; no hosting-provider
capability is claimed without independent confirmation.

## M2 Task 1 remediation candidate — feature branch only

At code HEAD `1644c0738ddfc8f803b1bbd01c7cb58e0734059c`, independent review returned
**ACCEPT REMEDIATION** with 0 Critical, 0 Important, and 0 new Minor findings. That
remediation-only verdict was not whole-Task-1 acceptance. The subsequent whole-Task-1/
documentation review at `b4452dcff6e38b3cc839a0cbb4fc93f4d941733c` returned **ACCEPT
WHOLE TASK 1 CANDIDATE**, also with 0 Critical, 0 Important, and 0 new Minor findings;
D-1 was resolved and Task 2 handoff was approved. Six older Minor items remain deferred.
This is feature-branch candidate acceptance, not whole-M2, M8, M9, `main`, or external/
hosting acceptance.

Beyond the remediation delta, the Task 1 candidate includes strict cookie-only native
sessions with expiry and private file storage, session-bound CSRF, security-header and
safe-error boundaries, and bounded atomic file-backed client/global workload counters.
These are local candidate foundations, not M8 verification. Persistent recovery,
saved-version ownership, and database-backed rate limiting remain M3 work.

The remediation delta is:

- checked cookie/native logout destruction with contained localized 503 failure rather
  than false confirmation;
- fail-closed Content-Length/Transfer-Encoding and raw-versus-parsed request-body
  accounting, including rejection of unproven raw-empty parsed or multipart input;
- bounded rollback-absence proof requiring a matching native diagnostic and call path,
  with all unproven cases retained as UNKNOWN.

The candidate full suite passed **220 tests / 3972 assertions** on local PHP 8.6.1.
Fresh C-2 loopback `cli-server` probes passed at `1644c073`; C-1 control/fault probes
were captured at `0c022f75` and are not reattributed to the later HEAD. These are not
real-browser, Apache/production-SAPI, PHP 8.3, or ALL-INKL evidence. In particular,
native 64K `cli-server` rejection occurred before application admission and without
application security headers; that gate, deployed host limits, measured pre-SAPI
resource use, genuine streamed/ambiguous framing, other diagnostic environments, and
independent external reviews remain open. `config/host/php.ini` is a template, not
deployment evidence. This section records a remediation delta, not a completed
threat-by-threat M8 reassessment.

## M2 Task 2 candidate — feature branch only

Independent reviewer turn 2 accepted candidate `09d40022931e9092b14d830bd807848cc0f0f3d7`
with 0 Critical, 0 Important, and 0 new Minor findings and approved Task 4 handoff.
Publication remains exact-HEAD evidence/review gated. The candidate adds arbitrary-
precision decimal strings and checked-cent parsing, integer-safe EUR formatting with a
pure-PHP fallback, bounded session-free header negotiation (including outer errors),
read-only persisted-locale scope entry, and a CSRF-protected POST `/locale` that changes
only the session locale. Form tokens are redacted in test evidence; query input never
persists locale.

The candidate full suite passed **251 tests / 4496 assertions** on local PHP 8.6.1. This
is not real-browser, actual no-intl/other-ICU, Apache/real-SAPI, PHP 8.3, ALL-INKL, M8,
M9, or independent external verification. The Task 2 legacy-harness disclosure Minor
remains open: older pipeline/session harnesses still emit session IDs or whole-session
data and raw failure printers can disclose them. No comprehensive disclosure claim is
made. Current dictionary parity covers real Task 1/2 consumers; help, privacy, chart,
checklist, and report translations remain with their later real surfaces.

## Historical M1 threat register

“None (M1)” below means no implemented control beyond the M1 foundation and its
documentation at that historical baseline.

| Threat | Planned controls (master design §9) | M1 baseline status | Implementation / verification owner |
|---|---|---|---|
| Recovery credential guessing | Generate 256-bit random recovery IDs; store only keyed HMAC-SHA-256 digests; per-client, per-session, endpoint and global recovery-attempt limits; early rejection with 429/`Retry-After`; do not trust arbitrary forwarding headers. | None (M1) | M3 implement; M8 verify |
| Recovery credential theft | HTTPS POST recovery only; keep credentials out of URLs, logs, referrers, reports and localStorage; `Cache-Control: no-store`; secure cookies; explicit close/deletion and retention controls. | None (M1) | M3 implement; M8 verify |
| Session hijacking | Native PHP sessions with strict mode; Secure, HttpOnly and SameSite cookies; HTTPS; absolute/idle expiry; ID regeneration on recovery; no-store private responses. | None (M1) | M2 temporary native-session/cookie/expiry foundation; M3 recovery ID regeneration and persistent controls; M8 verify |
| Cross-session data access | Scope every saved-version request to the currently authorised planning session; enforce ownership server-side; revoke access immediately on deletion. | None (M1) | M2 temporary-file cross-client isolation; M3 saved-version ownership/revocation; M8 access-control tests |
| Insecure direct object references (IDOR) | Internal/session/version IDs alone never grant access; authorise every object request against the authenticated session; avoid sequential or user-chosen bearer credentials. | None (M1) | M3 implement; M8 verify |
| SQL injection | PDO native prepared statements; server-side validation; conservative portable SQL; safe error handling that never exposes SQL errors or paths. | None (M1) | M3 implement; M8 verify |
| Cross-site scripting (XSS) | Context-aware output encoding; CSP and other security headers; strict content-type validation; safe JSON parsing; local runtime assets; safe error handling. | None (M1) | M2 UI controls; M8 verify |
| Cross-site request forgery (CSRF) | CSRF tokens on every state-changing request; SameSite cookies; HTTPS POST for recovery; server-side validation before application actions. | None (M1) | M2 session-bound CSRF foundation; M3 recovery/persistent flows; M8 verify |
| Session fixation | `session.use_strict_mode`; `session_regenerate_id(true)` on recovery; secure cookie policy; absolute/idle expiry and explicit close. | None (M1) | M2 strict cookie/secure policy/expiry/close; M3 recovery ID regeneration; M8 verify |
| Request replay | CSRF validation, HTTPS, SameSite cookies and session expiry; expected-head-version optimistic concurrency for saves; endpoint-specific rate limits and early rejection. | None (M1) | M2 CSRF/session/counter foundations; M3 save concurrency/recovery and endpoint-specific limits; M8 verify |
| Concurrent saves | Transactions and optimistic concurrency control using the expected head version; immutable versions, sequential per-session numbers and uniqueness constraints to prevent lost updates. | None (M1) | M3 implement; M8 concurrency tests |
| Sensitive data exposure | No-store private responses; CSP, Referrer-Policy, X-Content-Type-Options, frame protection and HTTPS; safe errors; authenticated snapshot encryption using verified native extensions; keys outside web root; prohibit credential/snapshot/result/body/report logging; bounded logs. | None (M1) | M2 header/session/error/key foundations; M3 snapshot encryption/persistence; M8 verify; M9 hosting check |
| Export abuse | Authorise exports; rate-limit reports/exports; generate on demand at non-predictable URLs; validate content types and sizes; remove temporary files; protect CSV/XLSX against formula injection; never include recovery credentials. | None (M1) | M3 foundations, M7 reports; M8 verify |
| Infrastructure misconfiguration | Document root points to `public/`; config, secrets, keys, logs and backups outside it; verify PHP/extensions/MariaDB/cron/HTTPS; security-header checks; safe production errors; operator maintenance mode without public admin. | None (M1) | M8 hardening; M9 target-host verification |
| Database exhaustion | Configurable session/scenario/version/item limits; bounded atomic rate-limit buckets with expiry and global ceilings; early 429/503 rejection; cleanup jobs; bounded logs and no unbounded limiter inserts. | None (M1) | M2 bounded file-counter pattern; M3 database buckets/limits/cleanup; M8 verify |
| Resource exhaustion | Limits for body size, JSON depth, properties, components, offers, contracts, scenarios, versions, horizon, sensitivity grids, imports, reports, spreadsheet rows, execution time and feasible concurrency; early rejection; safe session-lock release; maintenance mode and abuse runbook. | None (M1) | M2–M6 as surfaces arrive; M8 verify |

## Verification plan

- **M2 Task 1 candidate:** local integration tests already cover the temporary native-
  session boundary, CSRF, request limits, security/error boundaries, and file-backed
  workload counters. Remediation review acceptance is not whole-task or M8 verification.
- **M3:** integration tests for persistent recovery, saved-session ownership, recovery
  fixation/ID regeneration, recovery CSRF, immutable versions, concurrent saves, prepared
  statements, database-backed limits, encryption capability and deletion.
- **M7:** genuine export/report tests, including authorisation, temporary-file cleanup,
  credential exclusion and spreadsheet formula-injection cases.
- **M8:** threat-by-threat security review and tests for access control, injection, XSS,
  CSRF, replay, rate limits, resource ceilings, privacy, logging and retention. Record
  evidence and unresolved findings rather than asserting compliance.
- **M9:** independent security and target-hosting review; verify deployment configuration,
  backup/restoration and provider claims separately. Destructive or high-volume tests on
  shared production hosting require explicit authorisation.
