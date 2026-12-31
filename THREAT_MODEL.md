# OpenWealth Threat Model

**Draft — verification planned in Milestone 8.** Final independent review is planned for M9.

## Scope and honest current status

This draft covers every threat bullet in `MasterImplementationPrompt.md` section 58 and
uses the planned controls in master design section 9. **M1 implements none of these
web, session, database, rate-limiting, export, or infrastructure controls yet**; M1 is a
financial/test foundation only. Session and database controls arrive in M3, with rate
limiting introduced for relevant M3 flows and verified/hardened in M8. Earlier UI and
report milestones must implement their relevant controls when those surfaces are added,
not wait until M8.

The target is relevant OWASP ASVS Level 2 requirements without claiming certification.
Application-layer mitigation is not network-level DDoS protection; no hosting-provider
capability is claimed without independent confirmation.

## Threat register

“None (M1)” below means no implemented control beyond this foundation and its documentation.

| Threat | Planned controls (master design §9) | Current status | Implementation / verification owner |
|---|---|---|---|
| Recovery credential guessing | Generate 256-bit random recovery IDs; store only keyed HMAC-SHA-256 digests; per-client, per-session, endpoint and global recovery-attempt limits; early rejection with 429/`Retry-After`; do not trust arbitrary forwarding headers. | None (M1) | M3 implement; M8 verify |
| Recovery credential theft | HTTPS POST recovery only; keep credentials out of URLs, logs, referrers, reports and localStorage; `Cache-Control: no-store`; secure cookies; explicit close/deletion and retention controls. | None (M1) | M3 implement; M8 verify |
| Session hijacking | Native PHP sessions with strict mode; Secure, HttpOnly and SameSite cookies; HTTPS; absolute/idle expiry; ID regeneration on recovery; no-store private responses. | None (M1) | M3 implement; M8 verify |
| Cross-session data access | Scope every saved-version request to the currently authorised planning session; enforce ownership server-side; revoke access immediately on deletion. | None (M1) | M3 implement; M8 access-control tests |
| Insecure direct object references (IDOR) | Internal/session/version IDs alone never grant access; authorise every object request against the authenticated session; avoid sequential or user-chosen bearer credentials. | None (M1) | M3 implement; M8 verify |
| SQL injection | PDO native prepared statements; server-side validation; conservative portable SQL; safe error handling that never exposes SQL errors or paths. | None (M1) | M3 implement; M8 verify |
| Cross-site scripting (XSS) | Context-aware output encoding; CSP and other security headers; strict content-type validation; safe JSON parsing; local runtime assets; safe error handling. | None (M1) | M2 UI controls; M8 verify |
| Cross-site request forgery (CSRF) | CSRF tokens on every state-changing request; SameSite cookies; HTTPS POST for recovery; server-side validation before application actions. | None (M1) | M2/M3 implement; M8 verify |
| Session fixation | `session.use_strict_mode`; `session_regenerate_id(true)` on recovery; secure cookie policy; absolute/idle expiry and explicit close. | None (M1) | M3 implement; M8 verify |
| Request replay | CSRF validation, HTTPS, SameSite cookies and session expiry; expected-head-version optimistic concurrency for saves; endpoint-specific rate limits and early rejection. | None (M1) | M3 implement; M8 verify |
| Concurrent saves | Transactions and optimistic concurrency control using the expected head version; immutable versions, sequential per-session numbers and uniqueness constraints to prevent lost updates. | None (M1) | M3 implement; M8 concurrency tests |
| Sensitive data exposure | No-store private responses; CSP, Referrer-Policy, X-Content-Type-Options, frame protection and HTTPS; safe errors; authenticated snapshot encryption using verified native extensions; keys outside web root; prohibit credential/snapshot/result/body/report logging; bounded logs. | None (M1) | M3 foundations; M8 verify; M9 hosting check |
| Export abuse | Authorise exports; rate-limit reports/exports; generate on demand at non-predictable URLs; validate content types and sizes; remove temporary files; protect CSV/XLSX against formula injection; never include recovery credentials. | None (M1) | M3 foundations, M7 reports; M8 verify |
| Infrastructure misconfiguration | Document root points to `public/`; config, secrets, keys, logs and backups outside it; verify PHP/extensions/MariaDB/cron/HTTPS; security-header checks; safe production errors; operator maintenance mode without public admin. | None (M1) | M8 hardening; M9 target-host verification |
| Database exhaustion | Configurable session/scenario/version/item limits; bounded atomic rate-limit buckets with expiry and global ceilings; early 429/503 rejection; cleanup jobs; bounded logs and no unbounded limiter inserts. | None (M1) | M3 foundations; M8 verify |
| Resource exhaustion | Limits for body size, JSON depth, properties, components, offers, contracts, scenarios, versions, horizon, sensitivity grids, imports, reports, spreadsheet rows, execution time and feasible concurrency; early rejection; safe session-lock release; maintenance mode and abuse runbook. | None (M1) | M2–M6 as surfaces arrive; M8 verify |

## Verification plan

- **M3:** integration tests for recovery, session ownership, fixation, CSRF, immutable
  versions, concurrent saves, prepared statements, encryption capability and deletion.
- **M7:** genuine export/report tests, including authorisation, temporary-file cleanup,
  credential exclusion and spreadsheet formula-injection cases.
- **M8:** threat-by-threat security review and tests for access control, injection, XSS,
  CSRF, replay, rate limits, resource ceilings, privacy, logging and retention. Record
  evidence and unresolved findings rather than asserting compliance.
- **M9:** independent security and target-hosting review; verify deployment configuration,
  backup/restoration and provider claims separately. Destructive or high-volume tests on
  shared production hosting require explicit authorisation.
