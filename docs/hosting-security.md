# Hosting security configuration

## Request-body limits are two layers

`http.max_body_bytes` (default **65,536**) bounds the application-owned raw read
to `max + 1` bytes and drives request-limit rejection. It does **not** prevent a
SAPI from parsing and allocating form or multipart input before
`public/index.php` executes.

`config/host/php.ini` is a **template**, not deployment evidence. Install its
`post_max_size = 65536` and `upload_max_filesize = 65536` through the actual
PHP-FPM pool, SAPI, or hosting control panel, then verify the effective values.
Keep the host values aligned with `http.max_body_bytes` whenever that application
limit changes.

A native SAPI rejection can occur before the router. In the local PHP 8.6.1
`cli-server` check with `post_max_size = 65536`, over-limit requests received a
native `413` with **zero application admission delta, no controller, no
application error code, and no application security headers**. Configure and
verify equivalent web-server error handling and mandatory headers separately;
do not claim that the application decorated a response it never executed.

## Raw-body fail-closed contract

When automatic post parsing consumes input, `php://input` can be empty. An
untrusted `Content-Length` cannot prove the actual size in that state. Parsed
input proves that a body existed, so OpenWealth rejects **every** raw-empty
request with parsed fields or files. It also rejects every raw-empty multipart
request, even when the SAPI discarded the parsed values and none remain.
Rejections use `413` `http.body_too_large` with
`X-Request-Body-Rejection: raw_body_unavailable`; more specific declared
overflow/framing mismatches retain their distinct reasons. Only a genuinely
empty non-multipart request with consistent zero/absent framing may proceed.
The localized message covers both known overflow and size that cannot be
verified. No current production form requires multipart or file upload.

Do not enable multipart features merely by changing host settings. A future
multipart feature needs a separately reviewed bounded parser, exact field/file
boundary tests, upload cleanup evidence, and raw-byte accounting. Disabling
automatic post parsing also requires coordinated replacement of the existing
urlencoded `$_POST` handling.

## Evidence boundary

The C-2 remediation checks used disposable PHP **8.6.1 loopback `cli-server`**
snapshots with manual cookie replay. They covered application responses under
`post_max_size = 8M`, native host rejection under `post_max_size = 65536`, exact
field/file boundaries, valid-CSRF logout rejection, and upload-directory cleanup.
They are not PHP 8.3, Apache, production-SAPI, real-browser, ALL-INKL, measured
memory, or host-wide exhaustion evidence. Real-SAPI omitted/false/duplicate
length behavior and native admission/header handling remain explicit verification
gates.
